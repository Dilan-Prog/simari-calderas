<?php

namespace Tests\Feature\ShipmentsV2;

use App\Models\DocumentLink;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Services\Erp\DocumentFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Envíos v2 (Logistica-shipments.dc.html): hoja, filtros, KPIs, ficha, guardar, cambiar estatus, eliminar y exportar. */
class ShipmentsV2Test extends TestCase
{
    use RefreshDatabase;
    use LogisticsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_listado_y_datos_con_filtros_del_diseno(): void
    {
        $u = $this->admin();
        $car = $this->carrier('Castores QA');
        $b2b = $this->b2bShipment($u, ['carrier_id' => $car->id, 'status' => 'en_transito']);
        $shop = $this->storeShipment($u);

        $this->actingAs($u)->get(route('admin.shipments-v2.index'))->assertOk()
            ->assertSee('Índice de envíos')->assertSee('data-lgx-list', false)->assertSee('Envío B2B');

        $d = $this->getJson(route('admin.shipments-v2.data'))->assertOk()->json();
        $this->assertSame(2, $d['total']);
        $row = collect($d['rows'])->firstWhere('id', $b2b->id);
        $this->assertSame($b2b->order_number_ref . ' · B2B', $row['order']);
        $this->assertSame('Castores QA', $row['carrier_label']);
        $this->assertSame('En tránsito', $row['status_label']);
        $this->assertSame('brand', $row['status_tone']);
        $this->assertSame('08/12/2026 / 11/12/2026', $row['dates']);
        $this->assertSame('https://rastreo.test/?guia=CAS-771204', $row['track_url']);
        $this->assertArrayNotHasKey('_search', $row);
        $this->assertSame(['view', 'edit', 'track', 'source', 'mail', 'status', '-', 'delete'], array_column($row['menu'], 'id'));

        $this->assertSame([$b2b->id], collect($this->getJson(route('admin.shipments-v2.data', ['kind' => 'b2b']))->json('rows'))->pluck('id')->all());
        $this->assertSame([$shop->id], collect($this->getJson(route('admin.shipments-v2.data', ['car' => 'none']))->json('rows'))->pluck('id')->all());
        $this->assertSame([$b2b->id], collect($this->getJson(route('admin.shipments-v2.data', ['est' => 'en_transito']))->json('rows'))->pluck('id')->all());
        $this->assertSame([$shop->id], collect($this->getJson(route('admin.shipments-v2.data', ['q' => 'f.ortiz']))->json('rows'))->pluck('id')->all());
        $this->assertSame([$b2b->id], collect($this->getJson(route('admin.shipments-v2.data', ['q' => 'costa azul']))->json('rows'))->pluck('id')->all());

        $kpis = collect($d['kpis'])->keyBy('key');
        $this->assertSame('2', $kpis['activos']['value']);
        $this->assertSame('1', $kpis['transito']['value']);
    }

    public function test_crear_envio_b2b_valida_y_enlaza_flujo(): void
    {
        $u = $this->admin();
        $order = $this->salesOrder($u, 'REQ-2026-0412');
        $this->actingAs($u)->get(route('admin.shipments-v2.create', ['sales_order' => $order->id]))->assertOk()
            ->assertSee('Nuevo envío B2B')->assertSee('REQ-2026-0412');

        $this->postJson(route('admin.shipments-v2.store'), ['source' => '', 'guia' => '', 'fecha_envio' => '10/12/2026', 'eta' => '09/12/2026', 'bultos' => 0])
            ->assertStatus(422)->assertJsonValidationErrors(['source', 'guia', 'eta', 'bultos', 'recipient_name', 'delivery_address'])
            ->assertJsonFragment(['eta' => ['La entrega estimada no puede ser antes de la fecha de envío.']]);

        $res = $this->postJson(route('admin.shipments-v2.store'), [
            'source' => 'sales_order:' . $order->id, 'guia' => 'CAS-1', 'fecha_envio' => '10/12/2026', 'eta' => '12/12/2026', 'bultos' => 2,
            'recipient_name' => 'Ana', 'delivery_address' => 'Calle 1', 'recipient_email' => 'ana@example.com', 'order_number_ref' => '',
        ])->assertOk()->json();

        $s = Shipment::findOrFail($res['id']);
        $this->assertSame('REQ-2026-0412', $s->order_number_ref);
        $this->assertSame('preparando', $s->status);
        $this->assertSame('2026-12-10', $s->fecha_envio->toDateString());
        $this->assertSame(1, ShipmentStatusLog::where('shipment_id', $s->id)->count());
        $this->assertTrue(DocumentLink::where(['from_type' => 'sales_order', 'to_type' => 'shipment', 'to_id' => $s->id])->exists());
        $this->assertSame(route('admin.shipments-v2.show', $s->id), $res['redirect']);

        $this->get(route('admin.shipments-v2.show', $s->id))->assertOk()->assertSee('CAS-1')->assertSee('Bitácora de estatus')->assertSee('Envío registrado');
        $this->get(route('admin.shipments-v2.edit', $s->id))->assertOk()->assertSee('Editando');
    }

    public function test_editar_tienda_solo_cambia_paqueteria_y_paquete(): void
    {
        $u = $this->admin();
        $car = $this->carrier('FedEx QA');
        $s = $this->storeShipment($u);
        $this->actingAs($u)->putJson(route('admin.shipments-v2.update', $s->id), [
            'carrier_id' => $car->id, 'guia' => 'FX-99', 'fecha_envio' => '2026-12-02', 'bultos' => 3, 'recipient_name' => 'Otro',
        ])->assertOk();
        $s->refresh();
        $this->assertSame('FX-99', $s->guia);
        $this->assertSame($car->id, $s->carrier_id);
        $this->assertSame(3, (int) $s->bultos);
        $this->assertNull($s->recipient_name);
        $this->get(route('admin.shipments-v2.show', $s->id))->assertOk()->assertSee('Fernando Ortiz')->assertSee('FX-99');
        $this->get(route('admin.shipments-v2.edit', $s->id))->assertOk();
    }

    public function test_cambiar_estatus_en_lote_con_reglas_e_incidencia(): void
    {
        $u = $this->admin();
        $a = $this->b2bShipment($u);
        $b = $this->b2bShipment($u, ['status' => 'entregado']);

        $this->actingAs($u)->postJson(route('admin.shipments-v2.status'), ['ids' => [$a->id], 'status' => 'incidencia'])
            ->assertStatus(422)->assertJsonValidationErrors(['motivo', 'note']);

        $r = $this->postJson(route('admin.shipments-v2.status'), ['ids' => [$a->id, $b->id], 'status' => 'enviado'])->assertOk()->json();
        $this->assertSame([$a->id], $r['done']);
        $this->assertCount(1, $r['skipped']);
        $this->assertSame('enviado', $a->fresh()->status);
        $this->assertSame(2, ShipmentStatusLog::where('shipment_id', $a->id)->count());

        $this->postJson(route('admin.shipments-v2.status'), ['ids' => [$a->id], 'status' => 'incidencia', 'motivo' => 'domicilio', 'note' => 'Dirección incompleta'])->assertOk();
        $this->assertSame('domicilio', $a->fresh()->motivo);

        $this->postJson(route('admin.shipments-v2.status'), ['ids' => [$b->id], 'status' => 'enviado'])->assertStatus(422);
    }

    public function test_eliminar_respeta_estatus_y_quita_flujo(): void
    {
        $u = $this->admin();
        $ok = $this->b2bShipment($u);
        DocumentFlow::link($ok->salesOrder, $ok);
        $bad = $this->b2bShipment($u, ['status' => 'incidencia']);

        $d = $this->actingAs($u)->postJson(route('admin.shipments-v2.dependencies'), ['ids' => [$ok->id, $bad->id]])->assertOk()->json();
        $items = collect($d['items'])->keyBy('id');
        $this->assertSame([], $items[$ok->id]['blockers']);
        $this->assertStringContainsString('Incidencia', $items[$bad->id]['blockers'][0]);

        $r = $this->deleteJson(route('admin.shipments-v2.destroy'), ['ids' => [$ok->id, $bad->id]])->assertOk()->json();
        $this->assertSame([$ok->id], $r['deleted']);
        $this->assertNull(Shipment::find($ok->id));
        $this->assertNotNull(Shipment::find($bad->id));
        $this->assertSame(0, ShipmentStatusLog::where('shipment_id', $ok->id)->count());
        $this->assertFalse(DocumentLink::where(['to_type' => 'shipment', 'to_id' => $ok->id])->exists());

        $this->deleteJson(route('admin.shipments-v2.destroy'), ['ids' => [$bad->id]])->assertStatus(422);
    }

    public function test_exportar_csv_filtrado_y_seleccionado(): void
    {
        $u = $this->admin();
        $a = $this->b2bShipment($u);
        $this->storeShipment($u);

        $csv = $this->actingAs($u)->get(route('admin.shipments-v2.export', ['scope' => 'filtrados', 'kind' => 'b2b', 'columns' => ['orden', 'guia', 'estatus', 'costo']]))
            ->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim(preg_replace('/^\xEF\xBB\xBF/', '', $csv)))));
        $this->assertSame('Orden,Guía,Estatus,Costo', $lines[0]);
        $this->assertCount(2, $lines);
        $this->assertStringContainsString('CAS-771204,Preparando,2380.00', $lines[1]);

        $csv = $this->get(route('admin.shipments-v2.export', ['scope' => 'seleccionados', 'ids' => (string) $a->id]))->streamedContent();
        $this->assertCount(2, array_filter(explode("\n", trim($csv))));
    }

    public function test_permisos(): void
    {
        $viewer = $this->userWith(['shipments' => ['view']]);
        $s = $this->b2bShipment($this->admin());
        $this->actingAs($viewer)->get(route('admin.shipments-v2.index'))->assertOk();
        $this->get(route('admin.shipments-v2.show', $s->id))->assertOk();
        $this->postJson(route('admin.shipments-v2.status'), ['ids' => [$s->id], 'status' => 'enviado'])->assertForbidden();
        $this->deleteJson(route('admin.shipments-v2.destroy'), ['ids' => [$s->id]])->assertForbidden();
        $this->get(route('admin.shipments-v2.create'))->assertRedirect();
        $row = $this->getJson(route('admin.shipments-v2.data'))->json('rows.0');
        $this->assertNotContains('delete', array_column($row['menu'], 'id'));

        $none = $this->userWith([], 'Sin permisos');
        $this->actingAs($none)->getJson(route('admin.shipments-v2.data'))->assertForbidden();
    }
}
