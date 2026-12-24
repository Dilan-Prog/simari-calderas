<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\MaterialType;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/**
 * Ayuda F4 («lupa») de la vista SAP de Productos: listas por entidad, filas
 * inactivas, altas rápidas y el interruptor ui.sap_products.
 */
class ValueHelpTest extends TestCase
{
    use RefreshDatabase;
    use CreatesCatalogFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);
        $this->admin = User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'a-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
        Setting::set('ui.sap_products', '1');
    }

    public function test_sin_interruptor_la_ayuda_no_existe(): void
    {
        Setting::set('ui.sap_products', '0');
        $this->actingAs($this->admin)->getJson(route('admin.products-v2.f4', 'brands'))->assertNotFound();
    }

    public function test_entidad_desconocida_es_404(): void
    {
        $this->actingAs($this->admin)->getJson(route('admin.products-v2.f4', 'nada'))->assertNotFound();
    }

    public function test_marcas_con_conteo_y_inactivas(): void
    {
        $activa = Brand::create(['name' => 'Grundfos', 'slug' => 'grundfos', 'is_active' => true]);
        Brand::create(['name' => 'Vieja', 'slug' => 'vieja', 'is_active' => false]);
        $this->makeProduct(null, ['brand_id' => $activa->id]);
        $this->makeProduct(null, ['brand_id' => $activa->id]);

        $res = $this->actingAs($this->admin)->getJson(route('admin.products-v2.f4', 'brands'))->assertOk();
        $rows = collect($res->json('rows'))->keyBy('label');
        $this->assertSame(2, $rows['Grundfos']['products']);
        $this->assertFalse($rows['Grundfos']['inactive']);
        $this->assertTrue($rows['Vieja']['inactive']);
        $this->assertSame('Marca', $res->json('columns.0.label'));
        $this->assertNotEmpty($res->json('createFields'));
    }

    public function test_categorias_con_ruta(): void
    {
        $padre = $this->makeCategory('Bombas');
        $hija = $this->makeCategory('Centrífugas', $padre);

        $rows = collect($this->actingAs($this->admin)->getJson(route('admin.products-v2.f4', 'categories'))->assertOk()->json('rows'))->keyBy('id');
        $this->assertSame('Bombas › Centrífugas', $rows[$hija->id]['label']);
        $this->assertSame('Bombas', $rows[$hija->id]['parent']);
    }

    public function test_etiquetas_distintas_sin_mayusculas_repetidas(): void
    {
        $this->makeProduct(null, ['tags' => ['Bombas', 'Agua']]);
        $this->makeProduct(null, ['tags' => ['bombas']]);

        $rows = collect($this->actingAs($this->admin)->getJson(route('admin.products-v2.f4', 'tags'))->assertOk()->json('rows'))->keyBy('label');
        $this->assertCount(2, $rows);
        $this->assertSame(2, $rows['Bombas']['products']);
    }

    public function test_listas_fijas_monedas_unidades_disponibilidad(): void
    {
        Setting::set('ecommerce.usd_to_mxn_rate', '18.25');
        $this->actingAs($this->admin);
        $cur = collect($this->getJson(route('admin.products-v2.f4', 'currencies'))->assertOk()->json('rows'))->keyBy('id');
        $this->assertSame('18.25 MXN', $cur['USD']['rate']);
        $this->assertSame(['pieza', 'juego', 'kit', 'metro', 'kg', 'litro'], collect($this->getJson(route('admin.products-v2.f4', 'units'))->json('rows'))->pluck('id')->all());
        $this->assertSame(['draft', 'available', 'on_order', 'out_of_stock', 'discontinued'], collect($this->getJson(route('admin.products-v2.f4', 'availability'))->json('rows'))->pluck('id')->all());
        $av = $this->getJson(route('admin.products-v2.f4', 'availability'))->json();
        $this->assertSame('draft', $av['meta']['default']['id']);
        $this->assertSame('Seleccionar disponibilidad', $av['meta']['title']);
    }

    public function test_proveedores_inactivos_no_elegibles_y_alta_rapida(): void
    {
        Supplier::create(['company_name' => 'Hidro Norte', 'status' => 'active']);
        Supplier::create(['company_name' => 'Suspendido SA', 'status' => 'suspended']);
        $rows = collect($this->actingAs($this->admin)->getJson(route('admin.products-v2.f4', 'suppliers'))->json('rows'))->keyBy('label');
        $this->assertFalse($rows['Hidro Norte']['inactive']);
        $this->assertTrue($rows['Suspendido SA']['inactive']);
        $this->assertSame('Suspendido', $rows['Suspendido SA']['status']);

        $res = $this->postJson(route('admin.products-v2.f4.store', 'suppliers'), ['company_name' => 'Nuevo Prov', 'rfc' => 'abc010101xyz'])->assertCreated();
        $this->assertSame('ABC010101XYZ', $res->json('row.rfc'));
        $this->assertDatabaseHas('suppliers', ['company_name' => 'Nuevo Prov', 'status' => 'active']);
    }

    public function test_alta_rapida_de_marca_valida_duplicados(): void
    {
        Brand::create(['name' => 'Pentair', 'slug' => 'pentair', 'is_active' => true]);
        $this->actingAs($this->admin)->postJson(route('admin.products-v2.f4.store', 'brands'), ['name' => 'Pentair'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson(route('admin.products-v2.f4.store', 'brands'), ['name' => 'Pedrollo'])->assertCreated()->assertJsonPath('row.label', 'Pedrollo');
        $this->assertDatabaseHas('brands', ['name' => 'Pedrollo', 'slug' => 'pedrollo']);
    }

    public function test_listas_fijas_no_admiten_alta(): void
    {
        // Categorías y unidades ya admiten alta (ValueHelpCrudTest, StockUnitsTest); las listas fijas del sistema no.
        $this->actingAs($this->admin)->postJson(route('admin.products-v2.f4.store', 'availability'), ['name' => 'X'])->assertStatus(405);
        $this->postJson(route('admin.products-v2.f4.store', 'units'), ['name' => 'X'])->assertStatus(405);
    }

    public function test_tipos_de_material_y_alta_con_codigo(): void
    {
        $res = $this->actingAs($this->admin)->getJson(route('admin.products-v2.f4', 'material-types'))->assertOk();
        $codes = collect($res->json('rows'))->pluck('code')->all();
        foreach (['FERT', 'ERSA', 'ROH', 'QUIM', 'HIBE', 'DIEN', 'RENT'] as $c) {
            $this->assertContains($c, $codes);
        }
        $this->postJson(route('admin.products-v2.f4.store', 'material-types'), ['code' => 'fert', 'name' => 'Otro'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson(route('admin.products-v2.f4.store', 'material-types'), ['code' => 'a b', 'name' => 'Otro'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson(route('admin.products-v2.f4.store', 'material-types'), ['code' => 'herr', 'name' => 'Herramienta'])
            ->assertCreated()->assertJsonPath('row.code', 'HERR');
        $this->assertTrue(MaterialType::where('code', 'HERR')->where('is_active', true)->exists());
    }

    public function test_productos_excluye_y_busca(): void
    {
        $a = $this->makeProduct(null, ['name' => 'Bomba centrífuga', 'sku' => 'ALMC-0001']);
        $b = $this->makeProduct(null, ['name' => 'Filtro', 'sku' => 'ALMC-0002']);
        $rows = collect($this->actingAs($this->admin)->getJson(route('admin.products-v2.f4', ['entity' => 'products', 'exclude' => [$a->id]]))->json('rows'));
        $this->assertSame([$b->id], $rows->pluck('id')->all());
        $rows = collect($this->getJson(route('admin.products-v2.f4', ['entity' => 'products', 'q' => 'centr']))->json('rows'));
        $this->assertSame([$a->id], $rows->pluck('id')->all());
    }
}
