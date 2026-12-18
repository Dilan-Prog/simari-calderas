<?php

namespace Tests\Feature\Products;

use App\Models\Products;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/**
 * P-01 (12 dic 2026): borrar un producto desde el panel (uno o en lote) no
 * revisaba BOM, producción, traspasos, conteos, existencias por almacén ni la
 * tienda. Reventaba con un 500 (FK restrict) o borraba en cascada las listas
 * de materiales del producto. Ahora bloquea con un mensaje claro, igual que
 * la app móvil.
 */
class ProductDeleteBlockersTest extends TestCase
{
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();

        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);
        $this->admin = User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'admin-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function warehouse(): int
    {
        return DB::table('warehouses')->insertGetId(['name' => 'Almacén ' . uniqid(), 'is_active' => true, 'created_at' => now()]);
    }

    private function bom(Products $product): int
    {
        return DB::table('boms')->insertGetId([
            'product_id' => $product->id, 'version' => 1, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function productionOrder(Products $product): int
    {
        return DB::table('production_orders')->insertGetId([
            'number' => 'PRD-' . uniqid(), 'product_id' => $product->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Cada caso: [nombre, closure que liga al producto, texto esperado en el mensaje]. */
    public static function blockerCases(): array
    {
        return [
            'tiene lista de materiales' => [
                fn (self $t, Products $p) => $t->bom($p),
                'listas de materiales',
            ],
            'es componente de una lista de materiales' => [
                function (self $t, Products $p) {
                    $bomId = $t->bom($t->makeProduct());
                    DB::table('bom_lines')->insert(['bom_id' => $bomId, 'component_product_id' => $p->id, 'created_at' => now(), 'updated_at' => now()]);
                },
                'renglones de listas de materiales',
            ],
            'tiene orden de producción' => [
                fn (self $t, Products $p) => $t->productionOrder($p),
                'órdenes de producción',
            ],
            'es componente de una orden de producción' => [
                function (self $t, Products $p) {
                    $orderId = $t->productionOrder($t->makeProduct());
                    DB::table('production_order_components')->insert(['production_order_id' => $orderId, 'component_product_id' => $p->id, 'created_at' => now(), 'updated_at' => now()]);
                },
                'componentes de órdenes de producción',
            ],
            'está en un traspaso de almacén' => [
                function (self $t, Products $p) {
                    $transferId = DB::table('warehouse_transfers')->insertGetId([
                        'number' => 'TRA-' . uniqid(), 'from_warehouse_id' => $t->warehouse(), 'to_warehouse_id' => $t->warehouse(),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('warehouse_transfer_lines')->insert(['transfer_id' => $transferId, 'product_id' => $p->id, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
                },
                'traspasos de almacén',
            ],
            'tiene existencias en almacén' => [
                function (self $t, Products $p) {
                    DB::table('warehouse_product_stock')->insert(['warehouse_id' => $t->warehouse(), 'product_id' => $p->id, 'quantity' => 3, 'created_at' => now(), 'updated_at' => now()]);
                },
                'existencias en almacén',
            ],
        ];
    }

    /** @dataProvider blockerCases */
    public function test_borrar_uno_se_bloquea(\Closure $link, string $expected): void
    {
        $product = $this->makeProduct();
        $link($this, $product);

        $response = $this->actingAs($this->admin)->deleteJson(route('admin.products.destroy', $product->id));

        $response->assertStatus(422)->assertJson(['success' => false]);
        $this->assertStringContainsString($expected, $response->json('message'));
        $this->assertDatabaseHas('products', ['id' => $product->id]);
        if ($expected === 'listas de materiales') {
            $this->assertDatabaseHas('boms', ['product_id' => $product->id]);
        }
    }

    /** @dataProvider blockerCases */
    public function test_borrar_en_lote_se_bloquea_y_sigue_con_los_demas(\Closure $link, string $expected): void
    {
        $blocked = $this->makeProduct();
        $link($this, $blocked);
        $free = $this->makeProduct();

        $response = $this->actingAs($this->admin)->postJson(route('admin.products.bulk'), [
            'action' => 'delete',
            'ids' => [$blocked->id, $free->id],
        ]);

        $response->assertOk();
        $this->assertSame([$free->id], $response->json('deleted'));
        $this->assertSame($blocked->id, $response->json('blocked.0.id'));
        $this->assertContains($expected, $response->json('blocked.0.reasons'));
        $this->assertDatabaseHas('products', ['id' => $blocked->id]);
        $this->assertDatabaseMissing('products', ['id' => $free->id]);
    }

    public function test_existencia_en_cero_no_bloquea_y_se_limpia(): void
    {
        $product = $this->makeProduct();
        DB::table('warehouse_product_stock')->insert(['warehouse_id' => $this->warehouse(), 'product_id' => $product->id, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->admin)->deleteJson(route('admin.products.destroy', $product->id))
            ->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('warehouse_product_stock', ['product_id' => $product->id]);
    }

    public function test_producto_sin_dependencias_se_borra(): void
    {
        $product = $this->makeProduct();

        $this->actingAs($this->admin)->deleteJson(route('admin.products.destroy', $product->id))
            ->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_lote_sin_dependencias_borra_todos(): void
    {
        $a = $this->makeProduct();
        $b = $this->makeProduct();

        $response = $this->actingAs($this->admin)->postJson(route('admin.products.bulk'), [
            'action' => 'delete',
            'ids' => [$a->id, $b->id],
        ]);

        $response->assertOk();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $response->json('deleted'));
        $this->assertSame([], $response->json('blocked'));
    }
}
