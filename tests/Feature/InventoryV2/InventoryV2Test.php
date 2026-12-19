<?php

namespace Tests\Feature\InventoryV2;

use App\Models\PurchaseOrder;
use App\Models\WarehouseProductStock;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Inventario v2 — hoja de existencias (producto × almacén), ficha con kárdex y exportación de movimientos. */
class InventoryV2Test extends TestCase
{
    use RefreshDatabase;
    use InventoryV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function seedStock(): array
    {
        $a = $this->makeWarehouse('Almacén Principal');
        $b = $this->makeWarehouse('Bodega Monterrey');
        $bomba = $this->makeProduct(['name' => 'Bomba centrífuga 3 HP', 'sku' => 'BOM-CEN-3HP', 'stock' => 0, 'cost' => 11250, 'reorder_point' => 5]);
        $valv = $this->makeProduct(['name' => 'Válvula de seguridad 1"', 'sku' => 'VAL-SEG-100', 'stock' => 0]);
        $this->stockIn($a, $bomba, 10, 'entrada', 'Recepción inicial');
        $this->stockIn($a, $bomba, 3, 'salida', 'Surtido');
        $this->stockIn($b, $bomba, 4);
        $this->stockIn($b, $valv, 2, 'ajuste', 'Encontrado en devoluciones');

        return [$a, $b, $bomba, $valv];
    }

    public function test_sin_permiso_inventory_no_entra(): void
    {
        $u = $this->userWith([['deals', 'view']], 'SinInventario');
        $this->actingAs($u)->get(route('admin.inventory-v2.index'))->assertRedirect();
        $this->actingAs($u)->getJson(route('admin.inventory-v2.data'))->assertForbidden();
        $this->actingAs($u)->getJson(route('admin.inventory-v2.export.columns'))->assertForbidden();
    }

    public function test_la_pagina_se_pinta_con_el_diseno(): void
    {
        [$a] = $this->seedStock();
        $this->actingAs($this->invUser(['view']))->get(route('admin.inventory-v2.index'))->assertOk()
            ->assertSee('Inventario')
            ->assertSee('Exportar selección')
            ->assertSee('Exportar movimientos de inventario')
            ->assertSee('Entradas')
            ->assertSee('Ajustes')
            ->assertSee(str_pad((string) $a->id, 2, '0', STR_PAD_LEFT) . ' · Almacén Principal')
            ->assertSee('inventory-v2-list.js', false);
    }

    public function test_datos_libre_utilizacion_y_filtros(): void
    {
        [$a, $b, $bomba, $valv] = $this->seedStock();
        $this->actingAs($this->makeAdmin());
        DB::table('stock_reservations')->insert([
            ['product_id' => $bomba->id, 'warehouse_id' => $a->id, 'quantity' => 2, 'status' => 'activa', 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => $bomba->id, 'warehouse_id' => null, 'quantity' => 1, 'status' => 'activa', 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => $bomba->id, 'warehouse_id' => $a->id, 'quantity' => 50, 'status' => 'liberada', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $r = $this->getJson(route('admin.inventory-v2.data'))->assertOk();
        $this->assertSame(3, $r->json('total'));
        $rows = collect($r->json('rows'));
        $ba = $rows->first(fn ($x) => $x['product_id'] === $bomba->id && $x['warehouse_id'] === $a->id);
        $this->assertSame(7, $ba['stock']);
        $this->assertSame(3, $ba['reserved']);
        $this->assertSame(4, $ba['free']);
        $this->assertSame(0, $ba['quality']);
        $this->assertSame('Surtido', $ba['notes']);
        $this->assertSame(str_pad((string) $a->id, 2, '0', STR_PAD_LEFT), $ba['wh_code']);
        $this->assertStringContainsString('warehouse_id=' . $a->id, $ba['links']['bulk']);
        $this->assertSame(4 + 3 + 2, $r->json('totals.free')); // b: 4−1 reservado sin almacén = 3; válvula 2
        $this->assertSame(2, $r->json('totals.products'));

        $ids = fn ($q) => collect($this->getJson(route('admin.inventory-v2.data', $q))->json('rows'))->map(fn ($x) => [$x['product_id'], $x['warehouse_id']])->all();
        $this->assertSame([[$bomba->id, $a->id], [$bomba->id, $b->id]], $ids(['q' => 'bom-cen']));
        $this->assertEqualsCanonicalizing([[$bomba->id, $b->id], [$valv->id, $b->id]], $ids(['wh' => $b->id]));
        $this->assertSame([[$bomba->id, $a->id]], $ids(['type' => 'salida']));
        $this->assertSame([[$valv->id, $b->id]], $ids(['type' => 'ajuste']));
        $this->assertCount(3, $ids(['ref' => 'manual', 'per' => 'hoy']));
        $this->assertSame([], $ids(['ref' => 'PurchaseOrder']));
        $this->assertSame([[$bomba->id, $a->id]], $ids(['cf' => ['free' => '4']]));
        $this->assertSame('VAL-SEG-100', $this->getJson(route('admin.inventory-v2.data', ['sort_col' => 'sku', 'sort_dir' => 'desc']))->json('rows.0.sku'));
    }

    public function test_ficha_con_kardex_saldo_y_referencia(): void
    {
        [$a, $b, $bomba] = $this->seedStock();
        $user = $this->invUser(['view']);
        $this->actingAs($user);
        app(InventoryService::class)->applyMovement($a->id, $bomba->id, 'entrada', 5, PurchaseOrder::class, 999999, 'Recepción OC');
        $stock = WarehouseProductStock::where('warehouse_id', $a->id)->where('product_id', $bomba->id)->firstOrFail();

        $res = $this->get(route('admin.inventory-v2.show', $stock->id))->assertOk()
            ->assertSee('Bomba centrífuga 3 HP')
            ->assertSee('Valor del inventario')
            ->assertSee('$11,250.00')
            ->assertSee('$135,000.00')
            ->assertSee('Movimientos del producto')
            ->assertSee('Stock por inventario')
            ->assertSee('Orden de compra');

        $k = \App\Http\Controllers\Backend\InventoryV2\InventoryCatalog::kardex($bomba->id);
        $this->assertCount(4, $k);
        $first = $k->first(); // más reciente
        $this->assertSame('entrada', $first['type']);
        $this->assertSame(12, $first['balance']);
        $this->assertSame('PurchaseOrder', $first['ref_key']);
        $this->assertSame(-3, $k->firstWhere('type', 'salida')['qty']);

        $this->get(route('admin.inventory-v2.show', 999999))->assertNotFound();
        // Pestaña Existencias de la ficha del almacén: liga a la ficha de existencias.
        $this->get(route('admin.warehouses-v2.show', $a))->assertOk()->assertSee('Bomba centrífuga 3 HP')->assertSee(\App\Http\Controllers\Backend\InventoryV2\InventoryCatalog::showUrl($stock->id), false);
        $this->get(route('admin.inventory-v2.go', ['product_id' => $bomba->id, 'wh' => $b->id]))
            ->assertRedirect(\App\Http\Controllers\Backend\InventoryV2\InventoryCatalog::showUrl(
                WarehouseProductStock::where('warehouse_id', $b->id)->where('product_id', $bomba->id)->value('id')) . '?tab=kardex');
        $this->getJson(route('admin.inventory-v2.f4.products', ['q' => 'VAL-SEG']))->assertOk()->assertJsonPath('rows.0.sku', 'VAL-SEG-100');
    }

    public function test_exportar_movimientos_csv(): void
    {
        [$a, $b, $bomba] = $this->seedStock();
        $this->actingAs($this->makeAdmin());

        $cols = $this->getJson(route('admin.inventory-v2.export.columns', ['filters' => ['wh' => $a->id]]))->assertOk();
        $this->assertSame(4, $cols->json('counts.all'));
        $this->assertSame(2, $cols->json('counts.filtered'));
        $this->assertSame(['movimiento', 'producto', 'referencia'], collect($cols->json('groups'))->pluck('id')->all());

        $res = $this->get(route('admin.inventory-v2.export', ['scope' => 'filtrados', 'format' => 'csv', 'filters' => ['wh' => $a->id], 'columns' => ['sku', 'tipo', 'cantidad', 'tipo_referencia', 'notas']]));
        $res->assertOk();
        $csv = file_get_contents($res->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('"Tipo","Cantidad","Notas","SKU","Tipo de referencia"', $csv); // orden del diseño
        $this->assertStringContainsString('"Salida","-3","Surtido","BOM-CEN-3HP","Manual"', $csv);
        $this->assertStringNotContainsString('VAL-SEG-100', $csv);

        $stockB = WarehouseProductStock::where('warehouse_id', $b->id)->where('product_id', $bomba->id)->value('id');
        $sel = $this->get(route('admin.inventory-v2.export', ['scope' => 'seleccionados', 'format' => 'csv', 'ids' => (string) $stockB, 'columns' => ['sku', 'cantidad']]))->baseResponse->getFile()->getContent();
        $this->assertSame(2, count(preg_split("/\r?\n/", trim($sel)))); // encabezado + 1 movimiento

        $this->getJson(route('admin.inventory-v2.export', ['scope' => 'seleccionados', 'format' => 'csv']))->assertStatus(422);
        $this->getJson(route('admin.inventory-v2.export', ['format' => 'pdf']))->assertStatus(422);
    }
}
