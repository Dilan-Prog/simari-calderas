<?php

namespace Tests\Feature\WarehouseTransfersV2;

use App\Models\WarehouseTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Traspasos v2 · Vista general: hoja ALV, filtros, KPIs, variantes, menú de fila y lote. */
class ListTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;
    use TransfersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTransfers();
    }

    public function test_index_pinta_la_hoja_con_kpis_filtros_f4_y_variantes(): void
    {
        $this->draft();
        $res = $this->get(route('admin.warehouse-transfers-v2.index'))->assertOk();
        $res->assertSee('data-sdl', false)->assertSee('Traspasos de almacén')->assertSee('EN TRÁNSITO')->assertSee('RECIBIDOS');
        $res->assertSee('sap-f4-selects', false); // filtros Origen / Destino con lupa F4
        $res->assertSee('Salen de Almacén Principal')->assertSee('Por recibir');
        $res->assertSee('stock-docs-list.js', false);
    }

    public function test_data_filtra_por_estado_origen_destino_y_folio(): void
    {
        $t1 = $this->draft();
        $t2 = $this->draft([['product_id' => $this->p2->id, 'quantity' => 1]]);
        $this->svc()->ship($t2, $this->admin->id);
        $other = app(\App\Services\WarehouseTransferService::class)->create($this->b->id, $this->a->id, [['product_id' => $this->p1->id, 'quantity' => 1]], null, $this->admin->id);

        $all = $this->getJson(route('admin.warehouse-transfers-v2.data'))->assertOk()->json();
        $this->assertSame(3, $all['total']);
        $this->assertSame('3', $all['kpis'][0]['value']);
        $this->assertSame('2', $all['kpis'][1]['value']); // borradores
        $this->assertSame('1', $all['kpis'][2]['value']); // en tránsito

        $this->assertSame([$t2->id], array_column($this->getJson(route('admin.warehouse-transfers-v2.data', ['est' => 'en_transito']))->json('rows'), 'id'));
        $this->assertSame([$other->id], array_column($this->getJson(route('admin.warehouse-transfers-v2.data', ['from' => $this->b->id]))->json('rows'), 'id'));
        $this->assertCount(2, $this->getJson(route('admin.warehouse-transfers-v2.data', ['to' => $this->b->id]))->json('rows'));
        $this->assertSame([$t1->id], array_column($this->getJson(route('admin.warehouse-transfers-v2.data', ['q' => $t1->number]))->json('rows'), 'id'));
        $this->assertCount(1, $this->getJson(route('admin.warehouse-transfers-v2.data', ['cf' => ['status' => 'en_transito']]))->json('rows'));

        $row = collect($all['rows'])->firstWhere('id', $t1->id);
        $this->assertSame('Almacén Principal → Bodega Monterrey', $row['route']);
        $this->assertSame(1, $row['lines']);
        $this->assertSame('Mariana Ruiz', $row['who']);
        $this->assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4}$#', $row['date']);
        $this->assertSame('Borrador', $row['status_label']);
    }

    public function test_menu_de_fila_segun_estado(): void
    {
        $t = $this->draft();
        $menu = fn () => collect(collect($this->getJson(route('admin.warehouse-transfers-v2.data'))->json('rows'))->firstWhere('id', $t->id)['menu'])->keyBy('id');

        $m = $menu();
        $this->assertNull($m['edit']['disabled']);
        $this->assertNull($m['ship']['disabled']);
        $this->assertNotNull($m['receive']['disabled']);
        $this->assertNull($m['delete']['disabled']);

        $this->svc()->ship($t, $this->admin->id);
        $m = $menu();
        $this->assertNotNull($m['edit']['disabled']);
        $this->assertNotNull($m['ship']['disabled']);
        $this->assertNull($m['receive']['disabled']);
        $this->assertNull($m['cancel']['disabled']);
        $this->assertNotNull($m['delete']['disabled']); // eliminar solo en borrador

        $this->svc()->receive($t->fresh(), [], null, $this->admin->id);
        $m = $menu();
        $this->assertNotNull($m['cancel']['disabled']);
        $this->assertNotNull($m['receive']['disabled']);
    }

    public function test_lote_enviar_borradores_usa_el_servicio_y_reporta_los_que_no(): void
    {
        $ok = $this->draft([['product_id' => $this->p1->id, 'quantity' => 3]]);
        $noStock = $this->draft([['product_id' => $this->p2->id, 'quantity' => 99]]);
        $sent = $this->draft([['product_id' => $this->p1->id, 'quantity' => 1]]);
        $this->svc()->ship($sent, $this->admin->id);

        $res = $this->postJson(route('admin.warehouse-transfers-v2.bulk'), ['action' => 'enviar', 'ids' => [$ok->id, $noStock->id, $sent->id]])->assertOk();
        $this->assertSame([$ok->id], $res->json('done'));
        $this->assertCount(2, $res->json('skipped'));
        $this->assertStringContainsString('Saldo insuficiente', $res->json('message'));
        $this->assertSame('en_transito', $ok->fresh()->status);
        $this->assertSame('borrador', $noStock->fresh()->status);
        $this->assertSame(10 - 3 - 1, $this->bal($this->a, $this->p1));
    }

    public function test_lote_cancelar_regresa_el_stock_en_transito(): void
    {
        $t = $this->draft([['product_id' => $this->p1->id, 'quantity' => 6]]);
        $this->svc()->ship($t, $this->admin->id);
        $this->assertSame(4, $this->bal($this->a, $this->p1));

        $this->postJson(route('admin.warehouse-transfers-v2.bulk'), ['action' => 'cancelar', 'ids' => [$t->id]])->assertOk()->assertJsonPath('done', [$t->id]);
        $this->assertSame('cancelado', $t->fresh()->status);
        $this->assertSame(10, $this->bal($this->a, $this->p1));
    }

    public function test_lote_sin_nada_que_hacer_responde_422(): void
    {
        $t = $this->draft();
        $this->svc()->cancel($t, $this->admin->id);
        $this->postJson(route('admin.warehouse-transfers-v2.bulk'), ['action' => 'enviar', 'ids' => [$t->id]])->assertStatus(422);
    }

    public function test_permisos(): void
    {
        $viewer = $this->userWithPerms([['warehouse-transfers', 'view']]);
        $this->actingAs($viewer);
        $this->get(route('admin.warehouse-transfers-v2.index'))->assertOk()->assertDontSee('data-sap-action="create"', false);
        $t = $this->draft();
        $this->postJson(route('admin.warehouse-transfers-v2.bulk'), ['action' => 'enviar', 'ids' => [$t->id]])->assertForbidden();
        $this->assertContains($this->get(route('admin.warehouse-transfers-v2.create'))->status(), [302, 403]);
        $this->deleteJson(route('admin.warehouse-transfers-v2.delete.destroy'), ['ids' => [$t->id]])->assertForbidden();

        $nobody = $this->userWithPerms([['inventory', 'view']], 'Otro');
        $this->actingAs($nobody);
        $this->assertContains($this->get(route('admin.warehouse-transfers-v2.index'))->status(), [302, 403]);
    }

    public function test_variantes_guardadas_usan_la_tabla_compartida(): void
    {
        $this->postJson(route('admin.warehouse-transfers-v2.layouts.store') . '?grid=warehouse-transfers-v2', [
            'grid' => 'warehouse-transfers-v2', 'name' => 'Mis envíos', 'is_default' => false, 'config' => ['query' => ['est' => 'en_transito']],
        ])->assertSuccessful();
        $this->assertDatabaseHas('sap_grid_layouts', ['grid_key' => 'warehouse-transfers-v2', 'name' => 'Mis envíos']);
        $this->getJson(route('admin.warehouse-transfers-v2.layouts.index') . '?grid=warehouse-transfers-v2')->assertOk()->assertJsonPath('layouts.0.name', 'Mis envíos');
    }
}
