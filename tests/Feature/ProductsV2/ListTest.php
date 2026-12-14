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
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/**
 * Productos v2 — Vista general: datos del grid, KPI, copiar, favoritos,
 * variantes de layout y tipos de material.
 */
class ListTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set(SapUi::SETTING_KEY, '1');
    }

    private function userWithRole(string $roleName, array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(
                ['module' => $module, 'action' => $action],
                ['name' => "$module $action", 'code' => "$module.$action"]
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Ana', 'last_name' => 'López', 'position' => $roleName,
            'phone' => '5555555555', 'email' => 'u-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);
    }

    private function admin(): User
    {
        return $this->userWithRole('Administrador');
    }

    private function data(User $user, array $params = [])
    {
        return $this->actingAs($user)->getJson(route('admin.products-v2.data', $params));
    }

    public function test_flag_off_returns_404(): void
    {
        Setting::set(SapUi::SETTING_KEY, '0');
        $this->actingAs($this->admin())->getJson(route('admin.products-v2.data'))->assertNotFound();
    }

    public function test_user_without_products_v2_module_gets_404(): void
    {
        $user = $this->userWithRole('Ventas', [['products', 'view']]);
        $this->actingAs($user)->getJson(route('admin.products-v2.data'))->assertNotFound();
    }

    public function test_data_returns_rows_totals_and_paginates(): void
    {
        $cat = $this->makeCategory(['name' => 'Calderas']);
        foreach (range(1, 25) as $i) {
            $this->makeProduct(['category_id' => $cat->id, 'sku' => sprintf('ALMC-%04d', $i), 'price' => 10, 'stock' => 2]);
        }

        $res = $this->data($this->admin(), ['per_page' => 10, 'page' => 3, 'sort_col' => 'sku', 'sort_dir' => 'asc'])->assertOk();

        $res->assertJsonPath('total', 25)->assertJsonPath('last_page', 3)->assertJsonPath('page', 3);
        $this->assertCount(5, $res->json('rows'));
        $this->assertSame('ALMC-0021', $res->json('rows.0.sku'));
        $this->assertSame('Calderas', $res->json('rows.0.category_label'));
        $res->assertJsonPath('totals.stock', 50);
        $this->assertEquals(500.0, $res->json('totals.inventory_value'));
        $this->assertStringEndsWith('/admin/productos-v2/' . $res->json('rows.0.id'), $res->json('rows.0.url'));
    }

    public function test_reuses_product_filters_and_column_filters(): void
    {
        $this->makeProduct(['sku' => 'A-1', 'name' => 'Bomba centrífuga', 'stock' => 0, 'price' => 50]);
        $this->makeProduct(['sku' => 'A-2', 'name' => 'Caldera vertical', 'stock' => 8, 'price' => 900]);
        $this->makeProduct(['sku' => 'A-3', 'name' => 'Caldera horizontal', 'stock' => 3, 'price' => 1500, 'is_active' => false]);
        $admin = $this->admin();

        $this->data($admin, ['stock' => 'out_of_stock'])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'A-1');
        $this->data($admin, ['status' => 'active', 'search' => 'Caldera'])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'A-2');
        $this->data($admin, ['cf' => ['name' => 'caldera']])->assertJsonPath('total', 2);
        $this->data($admin, ['cf' => ['price' => '>1000']])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'A-3');
        $this->data($admin, ['cf' => ['stock' => '1-5']])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'A-3');
        $this->data($admin, ['cf' => ['is_active' => '0']])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'A-3');
        $this->data($admin, ['cf' => ['bogus' => 'x']])->assertJsonPath('total', 3);
    }

    public function test_filtro_de_fecha_acepta_dd_mm_aaaa_y_la_fila_la_muestra_asi(): void
    {
        $old = $this->makeProduct(['sku' => 'F-1']);
        $new = $this->makeProduct(['sku' => 'F-2']);
        \Illuminate\Support\Facades\DB::table('products')->where('id', $old->id)->update(['updated_at' => '2026-11-05 10:00:00']);
        \Illuminate\Support\Facades\DB::table('products')->where('id', $new->id)->update(['updated_at' => '2026-12-10 10:00:00']);
        $admin = $this->admin();

        $this->data($admin, ['cf' => ['updated_at' => '>=01/12/2026']])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'F-2');
        $this->data($admin, ['cf' => ['updated_at' => '01/11/2026 .. 30/11/2026']])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'F-1');
        $this->data($admin, ['cf' => ['updated_at' => '05/11/2026']])->assertJsonPath('total', 1)->assertJsonPath('rows.0.updated_at', '05/11/2026');
        $this->data($admin, ['cf' => ['updated_at' => '>=2026-12-01']])->assertJsonPath('total', 1);
    }

    public function test_sorts_by_inventory_value_and_category_name(): void
    {
        $b = $this->makeCategory(['name' => 'Bombas']);
        $z = $this->makeCategory(['name' => 'Zeolitas']);
        $this->makeProduct(['sku' => 'S-1', 'category_id' => $z->id, 'price' => 10, 'stock' => 1]);
        $this->makeProduct(['sku' => 'S-2', 'category_id' => $b->id, 'price' => 10, 'stock' => 100]);
        $admin = $this->admin();

        $this->data($admin, ['sort_col' => 'inventory_value', 'sort_dir' => 'desc'])->assertJsonPath('rows.0.sku', 'S-2');
        $r = $this->data($admin, ['sort_col' => 'category_id', 'sort_dir' => 'asc']);
        $r->assertJsonPath('rows.0.sku', 'S-2');
        $this->data($admin, ['sort_col' => 'category_id', 'sort_dir' => 'desc'])->assertJsonPath('rows.0.sku', 'S-1');
        $this->data($admin, ['sort_col' => 'brand_id'])->assertOk();
    }

    public function test_cost_hidden_without_costs_permission(): void
    {
        $this->makeProduct(['cost' => 40]);
        $user = $this->userWithRole('Ventas', [['products', 'view'], ['products-v2', 'view']]);

        $res = $this->data($user)->assertOk();
        $this->assertArrayNotHasKey('cost', $res->json('rows.0'));
        $this->assertArrayNotHasKey('cost', $res->json('totals'));
        $this->data($user, ['sort_col' => 'cost'])->assertOk();

        $this->data($this->admin())->assertJsonPath('rows.0.cost', 40);
    }

    public function test_kpis(): void
    {
        $this->makeProduct(['stock' => 0]);
        $this->makeProduct(['stock' => 2, 'reorder_point' => 5, 'publish_on_website' => false]);
        $this->makeProduct(['stock' => 10, 'is_active' => false, 'price' => 3]);

        $this->actingAs($this->admin())->getJson(route('admin.products-v2.kpis'))->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonPath('active', 2)
            ->assertJsonPath('published_pct', 50)
            ->assertJsonPath('out_of_stock', 1)
            ->assertJsonPath('low', 1);
    }

    public function test_favorites_toggle_and_filter(): void
    {
        $a = $this->makeProduct(['sku' => 'F-1']);
        $this->makeProduct(['sku' => 'F-2']);
        $admin = $this->admin();

        $this->actingAs($admin)->postJson(route('admin.products-v2.favorites.toggle'), ['id' => $a->id])->assertOk()->assertJsonPath('fav', true);
        $this->data($admin, ['fav' => 1])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'F-1')->assertJsonPath('rows.0.fav', true);

        // Idempotente con fav explícito; otro usuario no ve el favorito.
        $this->actingAs($admin)->postJson(route('admin.products-v2.favorites.toggle'), ['id' => $a->id, 'fav' => true])->assertJsonPath('fav', true);
        $this->assertSame(1, DB::table('user_favorites')->count());
        $this->data($this->admin(), ['fav' => 1])->assertJsonPath('total', 0);

        $this->actingAs($admin)->postJson(route('admin.products-v2.favorites.toggle'), ['id' => $a->id])->assertJsonPath('fav', false);
        $this->data($admin, ['fav' => 1])->assertJsonPath('total', 0);
    }

    public function test_copy_creates_inactive_draft_with_new_sku(): void
    {
        $this->makeProduct(['sku' => 'ALMC-0007']);
        $src = $this->makeProduct(['sku' => 'ALMC-0008', 'name' => 'Caldera 50 HP', 'slug' => 'caldera-50-hp', 'stock' => 9, 'price' => 1234]);

        $res = $this->actingAs($this->admin())->postJson(route('admin.products-v2.copy'), ['id' => $src->id])->assertOk();

        $copy = Products::findOrFail($res->json('id'));
        $this->assertSame('Caldera 50 HP (copia)', $copy->name);
        $this->assertSame('ALMC-0009', $copy->sku);
        $this->assertSame('caldera-50-hp-copia', $copy->slug);
        $this->assertSame(0, (int) $copy->stock);
        $this->assertFalse((bool) $copy->is_active);
        $this->assertEquals(1234, (float) $copy->price);
        $this->assertStringEndsWith('/admin/productos-v2/' . $copy->id, $res->json('redirect'));

        $again = $this->actingAs($this->admin())->postJson(route('admin.products-v2.copy'), ['id' => $src->id])->assertOk();
        $this->assertSame('caldera-50-hp-copia-2', Products::find($again->json('id'))->slug);
    }

    public function test_copy_requires_create_permission(): void
    {
        $src = $this->makeProduct();
        $user = $this->userWithRole('Ventas', [['products', 'view'], ['products-v2', 'view']]);
        $this->actingAs($user)->postJson(route('admin.products-v2.copy'), ['id' => $src->id])->assertForbidden();
    }

    public function test_grid_layouts_are_per_user(): void
    {
        $admin = $this->admin();
        $config = ['columns' => [['key' => 'sku', 'visible' => true, 'width' => 120], ['key' => 'name', 'visible' => false, 'width' => 600]], 'sums' => true];

        $id = $this->actingAs($admin)->postJson(route('admin.products-v2.layouts.store'), ['name' => 'Compras', 'config' => $config, 'is_default' => true])
            ->assertOk()->json('id');
        $this->actingAs($admin)->postJson(route('admin.products-v2.layouts.store'), ['name' => 'compras', 'config' => $config])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.products-v2.layouts.store'), ['name' => 'Ancha', 'config' => ['columns' => [['key' => 'sku', 'width' => 900]]]])->assertStatus(422);

        $this->actingAs($admin)->getJson(route('admin.products-v2.layouts.index'))->assertOk()
            ->assertJsonPath('layouts.0.name', 'Compras')
            ->assertJsonPath('layouts.0.is_default', true)
            ->assertJsonPath('layouts.0.config.columns.1.width', 600);

        $other = $this->admin();
        $this->actingAs($other)->getJson(route('admin.products-v2.layouts.index'))->assertJsonCount(0, 'layouts');
        $this->actingAs($other)->deleteJson(route('admin.products-v2.layouts.destroy', $id))->assertNotFound();

        $this->actingAs($admin)->putJson(route('admin.products-v2.layouts.update', $id), ['name' => 'Compras 2'])->assertOk();
        $this->actingAs($admin)->deleteJson(route('admin.products-v2.layouts.destroy', $id))->assertOk();
        $this->assertSame(0, DB::table('sap_grid_layouts')->count());
    }

    public function test_material_types_crud_and_standard_rules(): void
    {
        $admin = $this->admin();
        $fert = DB::table('material_types')->where('code', 'FERT')->first();
        $this->assertNotNull($fert, 'CORE siembra los 7 tipos estándar');
        $this->makeProduct(['material_type_id' => $fert->id]);

        $types = $this->actingAs($admin)->getJson(route('admin.products-v2.material-types.index'))->assertOk()->json('types');
        $row = collect($types)->firstWhere('code', 'FERT');
        $this->assertSame(1, $row['products']);
        $this->assertTrue($row['is_standard']);

        // Estándar: solo descripción.
        $this->actingAs($admin)->putJson(route('admin.products-v2.material-types.update', $fert->id), ['name' => 'Otro', 'description' => 'Nueva desc'])->assertOk();
        $fresh = DB::table('material_types')->find($fert->id);
        $this->assertSame($fert->name, $fresh->name);
        $this->assertSame('Nueva desc', $fresh->description);
        $this->actingAs($admin)->postJson(route('admin.products-v2.material-types.toggle-active', $fert->id))->assertStatus(422);

        // Propios.
        $this->actingAs($admin)->postJson(route('admin.products-v2.material-types.store'), ['code' => 'x', 'name' => 'Malo'])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.products-v2.material-types.store'), ['code' => 'fert', 'name' => 'Duplicado'])->assertStatus(422);
        $id = $this->actingAs($admin)->postJson(route('admin.products-v2.material-types.store'), ['code' => 'kitp', 'name' => 'Kit promocional'])->assertOk()->json('id');
        $this->assertSame('KITP', DB::table('material_types')->find($id)->code);

        $this->actingAs($admin)->postJson(route('admin.products-v2.material-types.toggle-active', $id))->assertOk()->assertJsonPath('is_active', false);
        $this->actingAs($admin)->putJson(route('admin.products-v2.material-types.update', $id), ['name' => 'Kit promo', 'description' => null])->assertOk();
        $this->assertSame('Kit promo', DB::table('material_types')->find($id)->name);
    }

    public function test_material_type_column_in_data(): void
    {
        $roh = DB::table('material_types')->where('code', 'ROH')->first();
        $this->makeProduct(['material_type_id' => $roh->id]);

        $res = $this->data($this->admin())->assertOk();
        $this->assertSame($roh->id, $res->json('rows.0.material_type_id'));
        $this->assertSame($roh->name, $res->json('rows.0.material_type_label')); // la hoja muestra solo el nombre (diseño)
        $this->data($this->admin(), ['cf' => ['material_type_id' => (string) $roh->id]])->assertJsonPath('total', 1);
        $this->data($this->admin(), ['sort_col' => 'material_type_id'])->assertOk();
    }

    public function test_index_renders(): void
    {
        if (!file_exists(resource_path('views/components/sap/page.blade.php'))) {
            $this->markTestSkipped('El componente <x-sap.page> (SHELL) aún no existe.');
        }
        $this->makeProduct();

        $this->actingAs($this->admin())->get(route('admin.products-v2.index'))->assertOk()
            ->assertSee('data-products-list', false)
            ->assertSee('Vista general')
            ->assertSee('Tipo de material')
            ->assertSee('sap-grid.js', false);
    }
}
