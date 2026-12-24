<?php

namespace Tests\Feature\ProductsV2;

use App\Http\Controllers\Backend\ProductsV2\ListController;
use App\Models\SapCatalogOption;
use App\Support\SapCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Unidades de medida editables desde la lupa de la ficha del producto (23 dic 2026). */
class StockUnitsTest extends TestCase
{
    use RefreshDatabase;
    use Ficha6Helpers;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableSap();
        SapCatalogOption::flushTableCache();
    }

    public function test_la_lupa_trae_crear_editar_activar_y_eliminar(): void
    {
        $r = $this->actingAs($this->admin())->getJson(route('admin.products-v2.f4', 'units'))->assertOk()
            ->assertJsonPath('allowCreate', true)->assertJsonPath('meta.title', 'Seleccionar unidad de medida')
            ->assertJsonPath('meta.default.id', 'pieza')->assertJsonMissingPath('meta.locked');
        foreach (['createUrl', 'editUrl', 'toggleUrl', 'deleteUrl', 'createFields', 'editFields'] as $k) {
            $this->assertNotNull($r->json($k), $k);
        }
        $this->assertSame('Peso', collect($r->json('rows'))->keyBy('id')['kg']['description']);
    }

    public function test_crear_y_guardar_un_producto_con_la_unidad_nueva(): void
    {
        $this->actingAs($this->admin());
        $this->postJson(route('admin.sap-catalogs.store', 'stock-units'), ['code' => 'Caja', 'name' => 'Caja', 'description' => 'Empaque'])
            ->assertOk()->assertJsonPath('row.id', 'caja')->assertJsonPath('row.label', 'Caja');
        $this->postJson(route('admin.sap-catalogs.store', 'stock-units'), ['code' => 'caja', 'name' => 'Otra'])->assertStatus(422);
        $this->postJson(route('admin.sap-catalogs.store', 'stock-units'), ['code' => 'a, b', 'name' => 'Otra'])->assertStatus(422);

        $p = $this->product();
        $this->postJson(route('admin.products.update', $p->id), $this->fichaPayload($p, ['stock_unit' => 'caja']))->assertOk();
        $this->assertSame('caja', $p->fresh()->stock_unit);
        $this->postJson(route('admin.products.update', $p->id), $this->fichaPayload($p, ['stock_unit' => 'inventada']))
            ->assertStatus(422)->assertJsonValidationErrors('stock_unit');
        $this->assertSame('CAJA', ListController::stockUnits()['caja']);

        // En uso: ni se elimina ni cambia de clave; el nombre sí.
        $args = ['stock-units', 'caja'];
        $this->deleteJson(route('admin.sap-catalogs.destroy', $args))->assertStatus(422);
        $this->putJson(route('admin.sap-catalogs.update', $args), ['code' => 'cajas', 'name' => 'Caja'])->assertStatus(422);
        $this->putJson(route('admin.sap-catalogs.update', $args), ['code' => 'caja', 'name' => 'Caja de 12'])->assertOk();
        $this->assertSame('Caja de 12', SapCatalog::stockUnits()['caja']);
        $this->assertStringContainsString('1 producto', collect($this->getJson(route('admin.products-v2.f4', 'units'))->json('rows'))->keyBy('id')['caja']['inUse']);

        // Desactivada: ya no se ofrece, pero el producto que la tiene se puede volver a guardar.
        $this->postJson(route('admin.sap-catalogs.toggle', $args))->assertOk();
        $this->assertNotContains('caja', SapCatalog::stockUnitCodes(true));
        $this->postJson(route('admin.products.update', $p->id), $this->fichaPayload($p, ['stock_unit' => 'caja']))->assertOk();

        // Sin productos ya se elimina.
        $p->fresh()->forceFill(['stock_unit' => 'pieza'])->save();
        $this->deleteJson(route('admin.sap-catalogs.destroy', $args))->assertOk()->assertJsonPath('deleted', true);
    }

    public function test_pieza_no_se_desactiva_y_el_permiso_es_de_productos(): void
    {
        $this->actingAs($this->admin());
        $this->postJson(route('admin.sap-catalogs.toggle', ['stock-units', 'pieza']))->assertStatus(422);
        $this->deleteJson(route('admin.sap-catalogs.destroy', ['stock-units', 'pieza']))->assertStatus(422);
        $this->assertContains('pieza', SapCatalog::stockUnitCodes(true));

        $ventas = $this->userWithRole('Ventas unidades', [['quotes', 'view'], ['quotes', 'create'], ['quotes', 'edit']]);
        $this->actingAs($ventas)->postJson(route('admin.sap-catalogs.store', 'stock-units'), ['code' => 'bolsa', 'name' => 'Bolsa'])->assertForbidden();
        $this->actingAs($this->editor())->postJson(route('admin.sap-catalogs.store', 'stock-units'), ['code' => 'bolsa', 'name' => 'Bolsa'])->assertOk();
    }
}
