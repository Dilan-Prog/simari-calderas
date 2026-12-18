<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\SupplierCatalogItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/** Lupa «SKU del proveedor» de Crear producto: lista el catálogo del proveedor, alta y edición. */
class SupplierSkuValueHelpTest extends TestCase
{
    use RefreshDatabase;
    use CreatesCatalogFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = User::create([
            'first_name' => 'U', 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);
        Setting::set('ui.sap_products', '1');
    }

    private function supplier(string $name): Supplier
    {
        return Supplier::create(['company_name' => $name, 'status' => 'active']);
    }

    public function test_lista_solo_los_sku_del_proveedor_elegido(): void
    {
        $a = $this->supplier('Hidráulica del Norte');
        $b = $this->supplier('Bombas del Bajío');
        SupplierCatalogItem::create(['supplier_id' => $a->id, 'sku' => 'HN-100', 'name' => 'Bomba 1 HP', 'cost' => 9350]);
        SupplierCatalogItem::create(['supplier_id' => $b->id, 'sku' => 'BB-200', 'name' => 'Motor 5 HP']);

        $this->actingAs($this->admin);
        $r = $this->getJson(route('admin.products-v2.f4', ['entity' => 'supplier-skus', 'supplier_id' => $a->id]))->assertOk();
        $this->assertSame(['HN-100'], collect($r->json('rows'))->pluck('id')->all());
        $this->assertSame('$9,350.00', $r->json('rows.0.cost_txt'));
        $this->assertTrue($r->json('allowCreate'));
        $this->assertNotEmpty($r->json('editUrl'));

        // Sin proveedor: lista vacía y sin alta.
        $none = $this->getJson(route('admin.products-v2.f4', 'supplier-skus'))->assertOk();
        $this->assertSame([], $none->json('rows') ?? []);
        $this->assertFalse($none->json('allowCreate'));
    }

    public function test_alta_y_edicion_desde_la_lupa(): void
    {
        $s = $this->supplier('Hidráulica del Norte');
        $this->actingAs($this->admin);
        $create = $this->getJson(route('admin.products-v2.f4', ['entity' => 'supplier-skus', 'supplier_id' => $s->id]))->json('createUrl');

        $this->postJson($create, ['sku' => ' HN-100 ', 'name' => 'Bomba 1 HP', 'cost' => '9,350.50'])
            ->assertCreated()->assertJsonPath('row.id', 'HN-100');
        $this->postJson($create, ['sku' => 'HN-100', 'name' => 'Otra'])->assertStatus(422)->assertJsonValidationErrors('sku');
        $this->assertSame('9350.50', (string) SupplierCatalogItem::where('sku', 'HN-100')->value('cost'));

        // Un producto ya ligado con ese SKU se actualiza al renombrarlo.
        DB::table('suppliers_products')->insert(['supplier_id' => $s->id, 'product_id' => $this->makeProduct()->id, 'sku' => 'HN-100', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->putJson(route('admin.products-v2.f4.supplier-sku.update', ['supplier' => $s->id, 'sku' => 'HN-100']), ['sku' => 'HN-101', 'name' => 'Bomba 1 HP monofásica', 'cost' => ''])
            ->assertOk()->assertJsonPath('row.id', 'HN-101')->assertJsonPath('row.cost_txt', '—');
        $this->assertSame('HN-101', DB::table('suppliers_products')->where('supplier_id', $s->id)->value('sku'));
    }

    public function test_crear_producto_muestra_la_lupa_del_sku_del_proveedor(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('admin.products-v2.create'))->assertOk()
            ->assertSee('data-entity="supplier-skus"', false)
            ->assertSee('name="primary_supplier_sku"', false);
    }
}
