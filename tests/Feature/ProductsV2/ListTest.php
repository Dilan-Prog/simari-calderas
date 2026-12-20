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

    public function test_extra_columns_exist_hidden_by_default(): void
    {
        $this->actingAs($this->admin());
        $cols = collect(app(\App\Http\Controllers\Backend\ProductsV2\ListController::class)->columns(true))->keyBy('key');

        // Los visibles de siempre no cambian.
        foreach (['sku', 'name', 'updated_at', 'category_id', 'brand_id', 'stock_unit', 'stock', 'price', 'currency', 'cost', 'is_active', 'updated_by'] as $k) {
            $this->assertTrue($cols[$k]['visible'], $k);
        }
        $extra = ['model', 'supplier_sku', 'slug', 'short_description', 'description', 'compare_price', 'price_includes_tax', 'shipping_cost',
            'free_shipping_threshold', 'units_sold', 'lead_time_text', 'category_sub', 'category_child', 'tags', 'specifications',
            'publish_on_website', 'is_featured', 'is_new', 'is_recommended', 'show_in_merchant_center', 'accepts_msi',
            'seo_title', 'seo_description', 'seo_keywords', 'og_title', 'og_description', 'og_image', 'og_image_alt',
            'cover_image_alt', 'gallery_alts', 'canonical_url', 'faqs'];
        foreach ($extra as $k) {
            $this->assertTrue($cols->has($k), "falta la columna $k");
            $this->assertFalse($cols[$k]['visible'], "$k debe venir oculta");
        }
        $this->assertSame('Título SEO', $cols['seo_title']['label']);
        $this->assertSame('Precio Comp.', $cols['compare_price']['label']);
        $this->assertSame([['value' => '1', 'label' => 'Sí'], ['value' => '0', 'label' => 'No']], $cols['is_featured']['options']);
        foreach (['units_sold', 'category_sub', 'category_child', 'gallery_alts'] as $k) {
            $this->assertFalse($cols[$k]['sortable'], $k);
            $this->assertFalse($cols[$k]['filterable'], $k);
            $this->assertFalse($cols[$k]['editable'], $k);
        }
        $this->assertLessThanOrEqual(120, $cols->count()); // tope de columnas de un layout guardado
    }

    public function test_extra_columns_values_in_rows(): void
    {
        $root = $this->makeCategory(['name' => 'Calefacción']);
        $sub = $this->makeCategory(['name' => 'Calderas', 'parent_id' => $root->id]);
        $child = $this->makeCategory(['name' => 'De gas', 'parent_id' => $sub->id]);
        $p = $this->makeProduct([
            'category_id' => $child->id, 'sku' => 'X-1', 'model' => 'MX-200', 'compare_price' => 150.5,
            'is_featured' => true, 'is_new' => false, 'seo_title' => 'Caldera MX', 'tags' => ['gas', 'hogar'],
            'description' => '<p>Caldera <strong>eficiente</strong></p>' . str_repeat(' texto', 60),
        ]);
        DB::table('products')->where('id', $p->id)->update(['specifications' => json_encode([['key' => 'Potencia', 'value' => '20 kW']])]);
        \App\Models\ProductImage::create(['product_id' => $p->id, 'image_url' => 'https://x.test/a.jpg', 'alt_text' => 'Vista frontal', 'sort_order' => 1]);
        $quoteId = DB::table('quotes')->insertGetId([
            'quote_number' => 'COT-0009', 'created_by_user_id' => $this->admin()->id, 'status' => \App\Support\QuoteSales::STATUS,
            'guest_name' => 'Cliente', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('quote_items')->insert([
            'quote_id' => $quoteId, 'product_id' => $p->id, 'product_name' => $p->name, 'quantity' => 3,
            'unit_price' => 100, 'line_total' => 300, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = $this->data($this->admin())->assertOk()->json('rows.0');
        $this->assertSame('MX-200', $row['model']);
        $this->assertSame('Caldera MX', $row['seo_title']);
        $this->assertSame('1', $row['is_featured']);
        $this->assertSame('0', $row['is_new']);
        $this->assertEquals(150.5, $row['compare_price']);
        $this->assertSame(3, $row['units_sold']);
        $this->assertSame('Calderas', $row['category_sub']);
        $this->assertSame('De gas', $row['category_child']);
        $this->assertSame('gas · hogar', $row['tags']);
        $this->assertSame('Potencia: 20 kW', $row['specifications']);
        $this->assertSame('Vista frontal', $row['gallery_alts']);
        $this->assertStringStartsWith('Caldera eficiente texto', $row['description']);
        $this->assertLessThanOrEqual(123, mb_strlen($row['description']));
    }

    public function test_extra_columns_sort_and_filter(): void
    {
        $admin = $this->admin();
        $this->makeProduct(['sku' => 'B-1', 'is_featured' => true, 'seo_title' => 'Beta', 'compare_price' => 50]);
        $this->makeProduct(['sku' => 'B-2', 'is_featured' => false, 'seo_title' => 'Alfa', 'compare_price' => 500]);

        // Columnas reales: se ordenan y filtran en SQL.
        $this->data($admin, ['sort_col' => 'seo_title', 'sort_dir' => 'asc'])->assertOk()->assertJsonPath('rows.0.sku', 'B-2');
        $this->data($admin, ['cf' => ['is_featured' => '1']])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'B-1');
        $this->data($admin, ['cf' => ['is_featured' => '0']])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'B-2');
        $this->data($admin, ['cf' => ['compare_price' => '>100']])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'B-2');
        $this->data($admin, ['cf' => ['seo_title' => 'alf']])->assertJsonPath('total', 1);

        // Edición en celda de las nuevas columnas editables: misma ruta del editor en lote.
        $b1 = Products::where('sku', 'B-1')->first();
        $this->actingAs($admin)->postJson(route('admin.products.bulk.save'), ['changes' => [
            ['id' => $b1->id, 'field' => 'is_featured', 'value' => '0'],
            ['id' => $b1->id, 'field' => 'seo_title', 'value' => 'Gamma'],
        ]])->assertOk();
        $b1->refresh();
        $this->assertFalse($b1->is_featured);
        $this->assertSame('Gamma', $b1->seo_title);

        // Calculadas: no truenan (se ignora el orden/filtro).
        foreach (['units_sold', 'category_sub', 'category_child', 'gallery_alts', 'updated_by'] as $k) {
            $this->data($admin, ['sort_col' => $k, 'sort_dir' => 'desc'])->assertOk();
            $this->data($admin, ['cf' => [$k => '>1']])->assertOk()->assertJsonPath('total', 2);
        }
    }

    public function test_sku_proveedor_sale_del_proveedor_principal_y_si_no_del_campo_viejo(): void
    {
        $admin = $this->admin();
        $sup = \App\Models\Supplier::create(['company_name' => 'Rinnai - Industrias Mass', 'contact_name' => 'X', 'phone' => '1', 'email' => 'r@example.com']);
        // Producto importado: SKU en su proveedor principal; el campo viejo trae el modelo.
        $a = $this->makeProduct(['sku' => 'SP-1', 'model' => '1129-368 GAS LP', 'supplier_sku' => '1129-368 GAS LP']);
        DB::table('suppliers_products')->insert(['supplier_id' => $sup->id, 'product_id' => $a->id, 'sku' => '1129-328', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
        // Sin proveedor: se queda el campo viejo.
        $this->makeProduct(['sku' => 'SP-2', 'supplier_sku' => 'OLD-9']);

        $rows = collect($this->data($admin)->assertOk()->json('rows'))->keyBy('sku');
        $this->assertSame('1129-328', $rows['SP-1']['supplier_sku']);
        $this->assertSame('OLD-9', $rows['SP-2']['supplier_sku']);

        $this->data($admin, ['cf' => ['supplier_sku' => '1129-328']])->assertJsonPath('total', 1)->assertJsonPath('rows.0.sku', 'SP-1');
        $this->data($admin, ['cf' => ['supplier_sku' => 'GAS LP']])->assertJsonPath('total', 0);
        $this->data($admin, ['sort_col' => 'supplier_sku', 'sort_dir' => 'asc'])->assertOk()->assertJsonPath('rows.0.sku', 'SP-1');
    }

    public function test_edicion_en_celda_pide_permiso_editar_en_datatable(): void
    {
        $p = $this->makeProduct(['sku' => 'C-1', 'name' => 'Uno']);
        $change = ['changes' => [['id' => $p->id, 'field' => 'name', 'value' => 'Dos']]];

        // Con «Productos: editar» pero sin «editar en DataTable»: la hoja queda de solo lectura y la ruta responde 403.
        $editor = $this->userWithRole('Capturista', [['products', 'view'], ['products', 'edit'], ['products-v2', 'view']]);
        $this->actingAs($editor)->postJson(route('admin.products-v2.cells'), $change)->assertForbidden();
        $this->assertSame('Uno', $p->fresh()->name);

        $editor->role->permissions()->syncWithoutDetaching([
            \App\Models\Permission::firstOrCreate(['module' => 'products-grid-edit', 'action' => 'edit'], ['name' => 'x', 'code' => 'products-grid-edit.edit'])->id,
        ]);
        $editor->clearPermissionsCache();
        $this->actingAs($editor)->postJson(route('admin.products-v2.cells'), $change)->assertOk()->assertJsonPath('results.0.ok', true);
        $this->assertSame('Dos', $p->fresh()->name);
    }

    public function test_edicion_en_celda_de_sku_sku_proveedor_reorden_y_medidas(): void
    {
        $admin = $this->admin();
        $sup = \App\Models\Supplier::create(['company_name' => 'Prov', 'contact_name' => 'X', 'phone' => '1', 'email' => 'p@example.com']);
        $a = $this->makeProduct(['sku' => 'E-1']);
        $b = $this->makeProduct(['sku' => 'E-2']);
        $c = $this->makeProduct(['sku' => 'E-3']);
        DB::table('suppliers_products')->insert(['supplier_id' => $sup->id, 'product_id' => $a->id, 'sku' => 'OLD', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);

        $res = $this->actingAs($admin)->postJson(route('admin.products-v2.cells'), ['changes' => [
            ['id' => $a->id, 'field' => 'sku', 'value' => 'E-1A'],
            ['id' => $a->id, 'field' => 'supplier_sku', 'value' => '1129-328'],
            ['id' => $a->id, 'field' => 'reorder_point', 'value' => '4'],
            ['id' => $a->id, 'field' => 'weight', 'value' => '12.5'],
            ['id' => $a->id, 'field' => 'warranty_text', 'value' => '1 año'],
            ['id' => $b->id, 'field' => 'sku', 'value' => 'E-3'],      // ya lo usa otro
            ['id' => $b->id, 'field' => 'supplier_sku', 'value' => 'SIN-PROV'],
            ['id' => $c->id, 'field' => 'reorder_point', 'value' => '-1'],
        ]])->assertOk();
        $ok = collect($res->json('results'))->mapWithKeys(fn ($r) => [$r['id'] . ':' . $r['field'] => $r['ok']]);
        $this->assertFalse($ok[$b->id . ':sku']);
        $this->assertFalse($ok[$c->id . ':reorder_point']);

        $a->refresh();
        $this->assertSame('E-1A', $a->sku);
        $this->assertSame(4, (int) $a->reorder_point);
        $this->assertEquals(12.5, (float) $a->weight);
        $this->assertSame('1 año', $a->warranty_text);
        $this->assertSame('1129-328', DB::table('suppliers_products')->where('product_id', $a->id)->value('sku'));
        $this->assertSame('SIN-PROV', $b->fresh()->supplier_sku);
        $this->assertSame('E-2', $b->fresh()->sku);

        // Dos filas con el mismo SKU nuevo en un guardado: se rechazan las dos.
        $res = $this->actingAs($admin)->postJson(route('admin.products-v2.cells'), ['changes' => [
            ['id' => $b->id, 'field' => 'sku', 'value' => 'DUP'],
            ['id' => $c->id, 'field' => 'sku', 'value' => 'DUP'],
        ]])->assertOk();
        $this->assertSame([false, false], array_column($res->json('results'), 'ok'));
        $this->assertSame(0, Products::where('sku', 'DUP')->count());

        // La hoja marca las columnas editables y explica las que no.
        $cols = collect($this->actingAs($admin)->get(route('admin.products-v2.index'))->viewData('gridConfig')['columns'])->keyBy('key');
        foreach (['sku', 'supplier_sku', 'supplier_id', 'slug', 'warranty_text', 'reorder_point', 'weight', 'canonical_url'] as $k) {
            $this->assertTrue($cols[$k]['editable'], $k);
        }
        $this->assertFalse($cols['inventory_value']['editable']);
        $this->assertNotEmpty($cols['inventory_value']['lockReason']);
    }

    public function test_descripcion_completa_se_edita_en_la_hoja_con_texto_completo(): void
    {
        $admin = $this->admin();
        $full = '<p>Caldera <strong>eficiente</strong></p>' . str_repeat(' texto', 60);
        $p = $this->makeProduct(['description' => $full]);

        $cols = collect($this->actingAs($admin)->get(route('admin.products-v2.index'))->viewData('gridConfig')['columns'])->keyBy('key');
        $this->assertTrue($cols['description']['editable']);
        $this->assertTrue($cols['description']['longText']);

        // El editor grande pide el texto completo (la hoja solo trae un resumen de 120 caracteres).
        $this->actingAs($admin)->getJson(route('admin.products-v2.cells.text', ['id' => $p->id, 'key' => 'description']))
            ->assertOk()->assertJsonPath('value', $full);
        $this->actingAs($admin)->getJson(route('admin.products-v2.cells.text', ['id' => $p->id, 'key' => 'cost']))->assertStatus(422);

        $this->actingAs($admin)->postJson(route('admin.products-v2.cells'), ['changes' => [
            ['id' => $p->id, 'field' => 'description', 'value' => "Nueva descripción\nlarga"],
        ]])->assertOk()->assertJsonPath('results.0.ok', true);
        $this->assertSame("Nueva descripción\nlarga", $p->fresh()->description);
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
