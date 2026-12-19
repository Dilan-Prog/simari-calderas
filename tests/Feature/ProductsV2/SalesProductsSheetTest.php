<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Products;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\Feature\QuotesV2\QuotesV2Helpers;
use Tests\TestCase;

/** Ventas › Listado de Productos con la hoja del Índice de productos: un vendedor sin permiso de catálogo la usa y exporta. */
class SalesProductsSheetTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Setting::updateOrCreate(['key' => 'ui.sap_products'], ['value' => '1', 'type' => 'string']);
    }

    public function test_vendedor_sin_permiso_de_catalogo_ve_filtra_y_exporta(): void
    {
        $user = $this->userWith([['sales-products', 'view'], ['products-v2', 'view']]);
        $this->assertFalse($user->hasPermission('products', 'view'));

        $this->actingAs($user)->get(route('admin.sales-products.index'))->assertOk()
            ->assertViewIs('admin.products-v2.index')
            ->assertViewHas('gridConfig', fn ($c) => $c['gridKey'] === 'sales-products' && str_contains($c['urls']['data'], '/ventas/productos/datos'));
        $this->actingAs($user)->get(route('admin.sales-products.index', ['clasica' => 1]))->assertOk()->assertViewIs('admin.sales-products.index');

        $this->actingAs($user)->getJson(route('admin.sales-products.data'))->assertOk();
        $this->actingAs($user)->getJson(route('admin.sales-products.kpis'))->assertOk();
        $this->actingAs($user)->getJson(route('admin.sales-products.layouts.index'))->assertOk();
        $this->actingAs($user)->getJson(route('admin.sales-products.export.columns'))->assertOk();
        // El catálogo sigue cerrado para él.
        $this->assertContains($this->actingAs($user)->getJson(route('admin.products-v2.data'))->status(), [302, 403, 404]);
    }

    public function test_filtro_por_varios_valores_y_exportar_filtrados_lo_respeta(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeProduct(['currency' => 'MXN']);
        $b = $this->makeProduct(['currency' => 'USD']);
        $this->makeProduct(['currency' => 'MXN', 'is_active' => 0]);

        $rows = $this->actingAs($admin)->getJson(route('admin.products-v2.data', ['cf' => ['currency' => 'MXN,USD', 'is_active' => '1']]))->assertOk()->json('rows');
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($rows, 'id'));

        $filters = http_build_query(['cf' => ['currency' => 'USD']]);
        $this->actingAs($admin)->getJson(route('admin.products-v2.export.columns', ['filters' => $filters]))->assertOk()->assertJsonPath('counts.filtered', 1);
    }
}
