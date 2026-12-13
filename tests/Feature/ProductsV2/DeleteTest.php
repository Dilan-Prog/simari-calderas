<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Permission;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/**
 * Eliminar de la vista SAP de Productos (v2): dependencias, borrado definitivo de los que no
 * tienen bloqueos y «Desactivar en su lugar» con Deshacer.
 */
class DeleteTest extends TestCase
{
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        Setting::set(SapUi::SETTING_KEY, '1');
        $this->admin = $this->makeUser('Administrador');
    }

    private function makeUser(string $roleName, array $perms = []): User
    {
        $role = Role::create(['name_role' => $roleName, 'name_role_es' => $roleName]);
        foreach ($perms as [$module, $action]) {
            $perm = Permission::firstOrCreate(
                ['module' => $module, 'action' => $action],
                ['name' => "$action $module", 'code' => "$module.$action"]
            );
            $role->permissions()->attach($perm->id);
        }

        return User::create([
            'first_name' => $roleName, 'last_name' => 'Test', 'position' => $roleName,
            'phone' => '5555555555', 'email' => strtolower($roleName) . '-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAX' . str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT), 'role_id' => $role->id,
        ]);
    }

    private function warehouse(string $name = 'GDL1'): int
    {
        return DB::table('warehouses')->insertGetId(['name' => $name, 'is_active' => true, 'created_at' => now()]);
    }

    private function deps(array $ids): array
    {
        return $this->actingAs($this->admin)
            ->getJson(route('admin.products-v2.dependencies', ['ids' => $ids]))
            ->assertOk()
            ->json();
    }

    public function test_producto_sin_dependencias_se_puede_eliminar(): void
    {
        $p = $this->makeProduct();

        $json = $this->deps([$p->id]);

        $this->assertTrue($json['products'][0]['deletable']);
        $this->assertSame([], $json['products'][0]['blockers']);
        $this->assertSame(1, $json['summary']['deletable']);
    }

    public function test_existencia_en_almacen_y_lista_de_materiales_bloquean(): void
    {
        $p = $this->makeProduct();
        DB::table('warehouse_product_stock')->insert([
            'warehouse_id' => $this->warehouse(), 'product_id' => $p->id, 'quantity' => 5,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $bomId = DB::table('boms')->insertGetId([
            'product_id' => $p->id, 'version' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $entry = $this->deps([$p->id])['products'][0];

        $this->assertFalse($entry['deletable']);
        $types = array_column($entry['blockers'], 'type');
        $this->assertContains('stock', $types);
        $this->assertContains('own_bom', $types);
        $stock = collect($entry['blockers'])->firstWhere('type', 'stock');
        $this->assertStringContainsString('GDL1: 5', $stock['detail']);
        $bom = collect($entry['blockers'])->firstWhere('type', 'own_bom');
        $this->assertSame(route('admin.boms.show', $bomId), $bom['links'][0]['url']);
    }

    public function test_componente_de_otra_lista_de_materiales_bloquea(): void
    {
        $padre = $this->makeProduct();
        $componente = $this->makeProduct();
        $bomId = DB::table('boms')->insertGetId([
            'product_id' => $padre->id, 'version' => 2, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('bom_lines')->insert([
            'bom_id' => $bomId, 'component_product_id' => $componente->id, 'quantity' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $entry = $this->deps([$componente->id])['products'][0];

        $this->assertFalse($entry['deletable']);
        $line = collect($entry['blockers'])->firstWhere('type', 'bom_component');
        $this->assertSame($padre->sku . ' v2', $line['links'][0]['text']);
    }

    public function test_cotizacion_abierta_y_coleccion_solo_avisan(): void
    {
        $p = $this->makeProduct();
        $quoteId = DB::table('quotes')->insertGetId([
            'quote_number' => 'COT-0001', 'created_by_user_id' => $this->admin->id, 'status' => 'sent',
            'guest_name' => 'Cliente', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('quote_items')->insert([
            'quote_id' => $quoteId, 'product_id' => $p->id, 'product_name' => $p->name, 'quantity' => 1,
            'unit_price' => 100, 'line_total' => 100, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $colId = DB::table('collections')->insertGetId([
            'name' => 'Ofertas', 'slug' => 'ofertas', 'type' => 'manual', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('collection_products')->insert([
            'collection_id' => $colId, 'product_id' => $p->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $entry = $this->deps([$p->id])['products'][0];

        $this->assertTrue($entry['deletable']);
        $this->assertSame(['quote', 'collection'], array_column($entry['warnings'], 'type'));
        $this->assertSame('COT-0001', $entry['warnings'][0]['links'][0]['text']);
    }

    public function test_eliminar_manda_a_la_papelera_los_libres_y_omite_los_bloqueados(): void
    {
        $libre = $this->makeProduct();
        $bloqueado = $this->makeProduct();
        $wh = $this->warehouse();
        // Renglón de existencia en cero (no bloquea): se conserva en la papelera y se limpia al purgar.
        DB::table('warehouse_product_stock')->insert([
            'warehouse_id' => $wh, 'product_id' => $libre->id, 'quantity' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('warehouse_product_stock')->insert([
            'warehouse_id' => $wh, 'product_id' => $bloqueado->id, 'quantity' => 3,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $json = $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.destroy'), ['ids' => [$libre->id, $bloqueado->id]])
            ->assertOk()
            ->json();

        $this->assertSame([$libre->id], array_column($json['deleted'], 'id'));
        $this->assertSame([$bloqueado->id], array_column($json['skipped'], 'id'));
        // Fase 6: va a la papelera (borrado suave), no se borra en duro.
        $this->assertNull(Products::find($libre->id));
        $this->assertNotNull(Products::onlyTrashed()->find($libre->id));
        $this->assertNotNull(Products::find($bloqueado->id));
        $this->assertTrue($json['in_trash']);
    }

    public function test_eliminar_solo_bloqueados_responde_422(): void
    {
        $p = $this->makeProduct();
        DB::table('boms')->insert([
            'product_id' => $p->id, 'version' => 1, 'is_active' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.destroy'), ['ids' => [$p->id]])
            ->assertStatus(422)
            ->assertJsonPath('deleted', []);

        $this->assertNotNull(Products::find($p->id));
        $this->assertSame(1, DB::table('boms')->where('product_id', $p->id)->count());
    }

    public function test_desactivar_y_deshacer_regresan_el_estatus_anterior(): void
    {
        $activo = $this->makeProduct(null, ['is_active' => true, 'publish_on_website' => true]);
        $inactivo = $this->makeProduct(null, ['is_active' => false, 'publish_on_website' => false]);

        $json = $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.deactivate'), ['ids' => [$activo->id, $inactivo->id]])
            ->assertOk()
            ->json();

        $this->assertFalse((bool) $activo->fresh()->is_active);
        $this->assertFalse((bool) $activo->fresh()->publish_on_website);

        $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.reactivate'), ['token' => $json['token']])
            ->assertOk()
            ->assertJsonPath('count', 2);

        $this->assertTrue((bool) $activo->fresh()->is_active);
        $this->assertTrue((bool) $activo->fresh()->publish_on_website);
        $this->assertFalse((bool) $inactivo->fresh()->is_active);

        // El token se usa una sola vez.
        $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.reactivate'), ['token' => $json['token']])
            ->assertStatus(410);
    }

    public function test_deshacer_de_otro_usuario_no_se_permite(): void
    {
        $p = $this->makeProduct();
        $token = $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.deactivate'), ['ids' => [$p->id]])
            ->json('token');

        $otro = $this->makeUser('Gerente', [['products', 'view'], ['products', 'edit'], ['products-v2', 'view']]);

        $this->actingAs($otro)
            ->postJson(route('admin.products-v2.reactivate'), ['token' => $token])
            ->assertStatus(410);

        $this->assertFalse((bool) $p->fresh()->is_active);
    }

    public function test_sin_permiso_de_eliminar_responde_403_y_con_el_interruptor_apagado_404(): void
    {
        $p = $this->makeProduct();
        $vendedor = $this->makeUser('Vendedor', [['products', 'view'], ['products', 'edit'], ['products-v2', 'view']]);

        $this->actingAs($vendedor)
            ->getJson(route('admin.products-v2.dependencies', ['ids' => [$p->id]]))
            ->assertOk();
        $this->actingAs($vendedor)
            ->postJson(route('admin.products-v2.destroy'), ['ids' => [$p->id]])
            ->assertForbidden();
        $this->assertNotNull(Products::find($p->id));

        Setting::set(SapUi::SETTING_KEY, '0');
        $this->resetCatalogState();
        $this->actingAs($this->admin)
            ->getJson(route('admin.products-v2.dependencies', ['ids' => [$p->id]]))
            ->assertNotFound();
    }

    public function test_el_partial_del_dialogo_renderiza_la_configuracion(): void
    {
        $this->actingAs($this->admin);
        $p = $this->makeProduct();

        $html = view('admin.products-v2.partials.delete-dialog', ['deleteProduct' => $p])->render();

        $this->assertStringContainsString('id="sapDeleteConfig"', $html);
        $this->assertStringContainsString('data-product-id="' . $p->id . '"', $html);
        $this->assertStringContainsString('data-can-delete="1"', $html);
        $this->assertStringContainsString(route('admin.products-v2.destroy'), $html);
    }

    public function test_valida_ids(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.destroy'), ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('ids');
    }
}
