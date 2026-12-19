<?php

namespace Tests\Feature\InventoryV2;

use App\Models\StockCount;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;


/** Almacenes v2 — hoja, ficha (Ver / Crear / Editar), lote y Eliminar con dependencias. */
class WarehousesV2Test extends TestCase
{
    use RefreshDatabase;
    use InventoryV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_sin_permiso_inventory_no_entra(): void
    {
        $u = $this->userWith([['deals', 'view']], 'SinInventario');
        $this->actingAs($u)->get(route('admin.warehouses-v2.index'))->assertRedirect();
        $this->actingAs($u)->getJson(route('admin.warehouses-v2.data'))->assertForbidden();
    }

    public function test_la_pagina_se_pinta_con_el_diseno(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.warehouses-v2.index'))->assertOk()
            ->assertSee('Almacenes')
            ->assertSee('Catálogo de almacenes donde se guarda el stock')
            ->assertSee('Sin movimientos')
            ->assertSee('Activar')
            ->assertSee('Desactivar')
            ->assertSee('warehouses-list.js', false);
    }

    public function test_datos_cifras_filtros_y_orden(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $a = $this->makeWarehouse('Almacén Principal', ['location' => 'Querétaro, Nave 4']);
        $b = $this->makeWarehouse('Bodega Monterrey', ['location' => 'Guadalupe, N.L.']);
        $c = $this->makeWarehouse('Bodega temporal', ['is_active' => false]);
        $p = $this->makeProduct(['name' => 'Bomba', 'stock' => 0]);
        $this->stockIn($a, $p, 10);
        $this->stockIn($a, $p, 2, 'salida');
        WarehouseLocation::create(['warehouse_id' => $a->id, 'code' => 'A-01', 'name' => 'Pasillo A']);

        $r = $this->getJson(route('admin.warehouses-v2.data'))->assertOk();
        $rows = collect($r->json('rows'))->keyBy('id');
        $this->assertSame(Warehouse::count(), $r->json('total')); // incluye el almacén sembrado por la migración
        $this->assertSame(2, $rows[$a->id]['movements']);
        $this->assertSame(1, $rows[$a->id]['locations']);
        $this->assertSame(1, $rows[$a->id]['skus']);
        $this->assertSame(str_pad((string) $a->id, 2, '0', STR_PAD_LEFT), $rows[$a->id]['code']);
        $this->assertSame('Inactivo', $rows[$c->id]['status_label']);
        $this->assertStringContainsString('warehouse_id=' . $a->id, $rows[$a->id]['links']['bulk']);

        $this->assertSame([$a->id], collect($this->getJson(route('admin.warehouses-v2.data', ['q' => 'queretaro']))->json('rows'))->pluck('id')->all());
        $this->assertSame([$c->id], collect($this->getJson(route('admin.warehouses-v2.data', ['est' => 'off']))->json('rows'))->pluck('id')->all());
        $sin = collect($this->getJson(route('admin.warehouses-v2.data', ['uso' => 'sin']))->json('rows'))->pluck('id')->all();
        $this->assertContains($b->id, $sin);
        $this->assertContains($c->id, $sin);
        $this->assertNotContains($a->id, $sin);
        $this->assertSame([$a->id], collect($this->getJson(route('admin.warehouses-v2.data', ['cf' => ['movements' => '>0']]))->json('rows'))->pluck('id')->all());
        $names = collect($this->getJson(route('admin.warehouses-v2.data', ['sort_col' => 'name', 'sort_dir' => 'desc']))->json('rows'))->pluck('name')->all();
        $sorted = $names;
        usort($sorted, fn ($x, $y) => strcmp(mb_strtolower($y), mb_strtolower($x)));
        $this->assertSame($sorted, $names);
    }

    public function test_crear_editar_y_validaciones(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $this->get(route('admin.warehouses-v2.create'))->assertOk()->assertSee('Nuevo almacén')->assertSee('Datos del almacén');

        $this->postJson(route('admin.warehouses-v2.store'), ['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->postJson(route('admin.warehouses-v2.store'), ['name' => str_repeat('x', 101)])->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'El nombre admite máximo 100 caracteres.');

        $r = $this->postJson(route('admin.warehouses-v2.store'), ['name' => 'Bodega Guadalajara', 'location' => 'Tlaquepaque', 'is_active' => true])->assertOk();
        $w = Warehouse::findOrFail($r->json('id'));
        $this->assertSame('Tlaquepaque', $w->location);
        $this->assertNotNull($w->created_at);

        $this->postJson(route('admin.warehouses-v2.store'), ['name' => 'bodega guadalajara'])->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'Ya existe un almacén llamado «bodega guadalajara».');

        $this->get(route('admin.warehouses-v2.show', $w))->assertOk()->assertSee('Bodega Guadalajara')->assertSee('Ubicaciones')->assertSee('Existencias')->assertSee('Historial');
        $this->get(route('admin.warehouses-v2.edit', $w))->assertOk()->assertSee('Editando');

        $this->putJson(route('admin.warehouses-v2.update', $w), ['name' => 'Bodega GDL', 'location' => '', 'is_active' => false])->assertOk();
        $w->refresh();
        $this->assertSame('Bodega GDL', $w->name);
        $this->assertNull($w->location);
        $this->assertFalse($w->is_active);

        // Copiar: Crear con « (copia)» e inactivo.
        $this->get(route('admin.warehouses-v2.create', ['copiar' => $w->id]))->assertOk()->assertSee('Bodega GDL (copia)');

        // Historial desde Auditoría.
        $this->getJson(route('admin.warehouses-v2.history', $w))->assertOk()->assertJsonFragment(['what' => 'Desactivó el almacén']);
    }

    public function test_permisos_de_crear_editar_y_eliminar(): void
    {
        $w = $this->makeWarehouse('Solo ver');
        $u = $this->invUser(['view']);
        $this->actingAs($u)->get(route('admin.warehouses-v2.show', $w))->assertOk();
        $this->actingAs($u)->get(route('admin.warehouses-v2.create'))->assertRedirect();
        $this->actingAs($u)->putJson(route('admin.warehouses-v2.update', $w), ['name' => 'X'])->assertForbidden();
        $this->actingAs($u)->postJson(route('admin.warehouses-v2.bulk'), ['action' => 'deactivate', 'ids' => [$w->id]])->assertForbidden();
        $this->actingAs($u)->deleteJson(route('admin.warehouses-v2.destroy', $w), ['confirm' => 'Solo ver'])->assertForbidden();
    }

    public function test_celdas_y_lote(): void
    {
        $this->actingAs($this->makeAdmin());
        $a = $this->makeWarehouse('Uno');
        $b = $this->makeWarehouse('Dos');

        $r = $this->postJson(route('admin.warehouses-v2.cells'), ['changes' => [
            ['id' => $a->id, 'field' => 'name', 'value' => 'Dos'],
            ['id' => $a->id, 'field' => 'location', 'value' => 'Nave 1'],
            ['id' => $b->id, 'field' => 'is_active', 'value' => '0'],
            ['id' => $b->id, 'field' => 'movements', 'value' => '3'],
        ]])->assertOk();
        $this->assertFalse($r->json('results.0.ok'));
        $this->assertTrue($r->json('results.1.ok'));
        $this->assertTrue($r->json('results.2.ok'));
        $this->assertFalse($r->json('results.3.ok'));
        $this->assertSame('Nave 1', $a->fresh()->location);
        $this->assertFalse($b->fresh()->is_active);

        $this->postJson(route('admin.warehouses-v2.bulk'), ['action' => 'activate', 'ids' => [$a->id, $b->id]])->assertOk()->assertJsonPath('updated', 2);
        $this->assertTrue($b->fresh()->is_active);
    }

    public function test_eliminar_bloqueado_por_movimientos_traspasos_y_conteos(): void
    {
        $this->actingAs($this->makeAdmin());
        $a = $this->makeWarehouse('Con movimientos');
        $b = $this->makeWarehouse('Destino');
        $p = $this->makeProduct(['stock' => 0]);
        $this->stockIn($a, $p, 5);
        WarehouseTransfer::create(['number' => 'TRA-2026-0031', 'from_warehouse_id' => $b->id, 'to_warehouse_id' => $a->id, 'status' => 'en_transito']);
        StockCount::create(['number' => 'CNT-2026-0001', 'warehouse_id' => $b->id, 'status' => 'abierto']);
        WarehouseLocation::create(['warehouse_id' => $b->id, 'code' => 'R2-N1']);

        $d = $this->getJson(route('admin.warehouses-v2.dependencies', $a))->assertOk();
        $this->assertFalse($d->json('can_delete'));
        $this->assertEqualsCanonicalizing(['movements', 'transfers'], collect($d->json('blockers'))->pluck('key')->all());
        $this->assertStringContainsString('TRA-2026-0031', collect($d->json('blockers'))->firstWhere('key', 'transfers')['label']);

        $d2 = $this->getJson(route('admin.warehouses-v2.dependencies', $b))->assertOk();
        $this->assertEqualsCanonicalizing(['transfers', 'counts'], collect($d2->json('blockers'))->pluck('key')->all());
        $this->assertSame(['locations'], collect($d2->json('warnings'))->pluck('key')->all());

        $this->deleteJson(route('admin.warehouses-v2.destroy', $a), ['confirm' => 'Con movimientos'])->assertStatus(422);
        $this->assertNotNull(Warehouse::find($a->id));
    }

    public function test_eliminar_pide_el_nombre_y_borra_ubicaciones_en_cascada(): void
    {
        $this->actingAs($this->makeAdmin());
        $w = $this->makeWarehouse('Bodega temporal Obra Cancún');
        WarehouseLocation::create(['warehouse_id' => $w->id, 'code' => 'PATIO']);

        $d = $this->getJson(route('admin.warehouses-v2.dependencies', $w))->assertOk();
        $this->assertTrue($d->json('can_delete'));

        $this->deleteJson(route('admin.warehouses-v2.destroy', $w), ['confirm' => 'otro'])->assertStatus(422)->assertJsonValidationErrors(['confirm']);
        $this->deleteJson(route('admin.warehouses-v2.destroy', $w), ['confirm' => 'Bodega temporal Obra Cancún'])->assertOk()->assertJsonPath('ok', true);
        $this->assertNull(Warehouse::find($w->id));
        $this->assertSame(0, WarehouseLocation::where('warehouse_id', $w->id)->count());
    }

    public function test_rutas_clasicas_de_la_lupa_de_cotizaciones_siguen_igual(): void
    {
        $this->actingAs($this->makeAdmin());
        $r = $this->postJson(route('admin.inventory.warehouses.store'), ['name' => 'Desde lupa', 'quote_f4' => 1])->assertOk();
        $this->assertTrue($r->json('success'));
        $id = $r->json('warehouse.id');
        $this->putJson(route('admin.inventory.warehouses.update', $id), ['name' => 'Desde lupa 2'])->assertOk()->assertJsonPath('message', 'Almacén actualizado.');
        $this->postJson(route('admin.inventory.warehouses.toggle', $id))->assertOk()->assertJsonPath('message', 'Almacén desactivado.');
    }
}
