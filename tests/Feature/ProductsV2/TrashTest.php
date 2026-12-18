<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Permission;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/**
 * Papelera de Productos (vista SAP, fase 6): mandar a la papelera, restaurar con el estatus
 * anterior, borrar en definitivo (con bloqueos), purga de 30 días, SKU reservado y que el panel
 * clásico siga borrando en duro.
 */
class TrashTest extends TestCase
{
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        $this->resetSettingCache();
        Setting::set(SapUi::SETTING_KEY, '1');
        $this->admin = $this->makeUser('Administrador');
    }

    private function resetSettingCache(): void
    {
        $r = new \ReflectionProperty(Setting::class, 'cache');
        $r->setAccessible(true);
        $r->setValue(null, []);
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

    private function trash(array $ids)
    {
        return $this->actingAs($this->admin)->postJson(route('admin.products-v2.destroy'), ['ids' => $ids]);
    }

    public function test_eliminar_manda_a_la_papelera_y_lo_quita_de_la_tienda(): void
    {
        $p = $this->makeProduct(null, ['is_active' => true, 'publish_on_website' => true]);

        $this->trash([$p->id])->assertOk()->assertJsonPath('in_trash', true);

        $this->assertNull(Products::find($p->id));
        $row = DB::table('products')->where('id', $p->id)->first();
        $this->assertNotNull($row->deleted_at);
        $this->assertSame($this->admin->id, (int) $row->deleted_by);
        $this->assertSame(0, (int) $row->is_active);
        $this->assertSame(0, (int) $row->publish_on_website);

        $log = SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)->where('action', 'trashed')->first();
        $this->assertNotNull($log);
        $this->assertSame('papelera', $log->source);
        $this->assertTrue($log->old_value['is_active']);

        // La ficha pública ya no existe.
        $this->get(route('product.show', $p->slug))->assertNotFound();
    }

    public function test_papelera_lista_y_restaurar_regresa_el_estatus_anterior(): void
    {
        $activo = $this->makeProduct(null, ['is_active' => true, 'publish_on_website' => true]);
        $inactivo = $this->makeProduct(null, ['is_active' => false, 'publish_on_website' => false]);
        $this->trash([$activo->id, $inactivo->id])->assertOk();

        $this->actingAs($this->admin)->get(route('admin.products-v2.trash'))->assertOk()->assertSee('Papelera de productos');
        $data = $this->actingAs($this->admin)->getJson(route('admin.products-v2.trash.data'))->assertOk()->json();
        $this->assertSame(2, $data['total']);
        $this->assertSame(30, $data['rows'][0]['days_left']);
        $this->assertSame('Administrador Test', $data['rows'][0]['deleted_by']);

        $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.trash.restore'), ['ids' => [$activo->id, $inactivo->id]])
            ->assertOk()->assertJsonPath('count', 2);

        $a = Products::find($activo->id);
        $b = Products::find($inactivo->id);
        $this->assertTrue((bool) $a->is_active);
        $this->assertTrue((bool) $a->publish_on_website);
        $this->assertFalse((bool) $b->is_active);
        $this->assertNull($a->deleted_by);
    }

    public function test_restaurar_todos(): void
    {
        $a = $this->makeProduct();
        $b = $this->makeProduct();
        $this->trash([$a->id, $b->id])->assertOk();

        $this->actingAs($this->admin)->postJson(route('admin.products-v2.trash.restore'), ['all' => 1])
            ->assertOk()->assertJsonPath('count', 2);
        $this->assertSame(0, Products::onlyTrashed()->count());
    }

    public function test_eliminar_definitivamente_desde_la_papelera_revisa_bloqueos(): void
    {
        $libre = $this->makeProduct();
        $bloq = $this->makeProduct();
        $this->trash([$libre->id, $bloq->id])->assertOk();
        // Algo empezó a usar al producto mientras estaba en la papelera.
        DB::table('boms')->insert(['product_id' => $bloq->id, 'version' => 1, 'is_active' => false, 'created_at' => now(), 'updated_at' => now()]);

        $json = $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.trash.purge'), ['ids' => [$libre->id, $bloq->id]])
            ->assertOk()->json();

        $this->assertSame([$libre->id], array_column($json['deleted'], 'id'));
        $this->assertSame([$bloq->id], array_column($json['skipped'], 'id'));
        $this->assertSame(0, DB::table('products')->where('id', $libre->id)->count());
        $this->assertSame(1, DB::table('products')->where('id', $bloq->id)->count());
    }

    public function test_permisos_de_restaurar_y_eliminar_definitivamente(): void
    {
        $p = $this->makeProduct();
        $this->trash([$p->id])->assertOk();
        $viewer = $this->makeUser('Ventas', [['products', 'view'], ['products-v2', 'view']]);

        $this->actingAs($viewer)->getJson(route('admin.products-v2.trash.data'))->assertOk();
        $this->actingAs($viewer)->postJson(route('admin.products-v2.trash.restore'), ['ids' => [$p->id]])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('admin.products-v2.trash.purge'), ['ids' => [$p->id]])->assertForbidden();
    }

    public function test_purga_borra_solo_los_de_mas_de_30_dias_y_omite_bloqueados(): void
    {
        $viejo = $this->makeProduct();
        $nuevo = $this->makeProduct();
        $bloq = $this->makeProduct();
        $this->trash([$viejo->id, $nuevo->id, $bloq->id])->assertOk();
        DB::table('products')->whereIn('id', [$viejo->id, $bloq->id])->update(['deleted_at' => now()->subDays(31)]);
        DB::table('boms')->insert(['product_id' => $bloq->id, 'version' => 1, 'is_active' => false, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('products:purge-trash')->assertSuccessful();

        $this->assertSame(0, DB::table('products')->where('id', $viejo->id)->count());
        $this->assertNotNull(Products::onlyTrashed()->find($nuevo->id));
        $this->assertNotNull(Products::onlyTrashed()->find($bloq->id));
        $this->assertTrue(SystemLog::where('entity_id', $bloq->id)->where('action', 'purge_skipped')->exists());
    }

    public function test_sku_en_la_papelera_sigue_reservado_con_mensaje_claro(): void
    {
        $p = $this->makeProduct(null, ['sku' => 'PAP-001']);
        $this->trash([$p->id])->assertOk();

        $res = $this->actingAs($this->admin)->postJson(route('admin.products.store'), [
            'name' => 'Otro', 'sku' => 'PAP-001', 'category_id' => $p->category_id, 'price' => 10,
        ]);
        $res->assertStatus(422);
        $this->assertStringContainsString('Ese SKU está en la papelera', implode(' ', $res->json('errors.sku')));
    }

    public function test_panel_clasico_sigue_borrando_en_duro(): void
    {
        $p = $this->makeProduct();

        $this->actingAs($this->admin)->delete(route('admin.products.destroy', $p->id));

        $this->assertSame(0, DB::table('products')->where('id', $p->id)->count());
        $this->assertSame(0, Products::withTrashed()->where('id', $p->id)->count());
    }

    public function test_en_la_papelera_no_aparece_en_el_catalogo_ni_en_el_listado_v2(): void
    {
        $p = $this->makeProduct(null, ['name' => 'Bomba papelera']);
        $this->trash([$p->id])->assertOk();

        $this->assertFalse(Products::where('name', 'Bomba papelera')->exists());
        $list = $this->actingAs($this->admin)->getJson(route('admin.products-v2.data', ['q' => 'Bomba papelera']))->assertOk()->json();
        $this->assertSame([], array_column($list['rows'] ?? $list['data'] ?? [], 'id'));
    }

    public function test_cotizacion_conserva_el_producto_en_la_papelera(): void
    {
        $p = $this->makeProduct();
        $item = new \App\Models\QuoteItem();
        $item->setRawAttributes(['product_id' => $p->id]);
        $this->trash([$p->id])->assertOk();

        $this->assertNotNull($item->product);
        $this->assertSame($p->id, $item->product->id);
    }
}
