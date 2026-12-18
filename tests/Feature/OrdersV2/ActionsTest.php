<?php

namespace Tests\Feature\OrdersV2;

use App\Models\CustomerAddress;
use App\Models\DocumentLink;
use App\Models\MaterialRequirement;
use App\Models\Pickup;
use App\Models\Receivable;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pedidos v2 · Ver: Crear envío, Crear recolección, MRP y Generar CxC (ActionsController). */
class ActionsTest extends TestCase
{
    use RefreshDatabase;
    use OrdersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableOrdersV2();
    }

    /** @return array{0: \App\Models\User, 1: SalesOrder} */
    private function order(): array
    {
        $admin = $this->makeAdmin();
        [$quote] = $this->acceptedQuote($admin);
        CustomerAddress::create(['customer_id' => $quote->customer_id, 'country' => 'MX', 'address_line1' => 'Blvd. Adolfo López Mateos 200',
            'city' => 'León', 'state' => 'Guanajuato', 'postal_code' => '37000', 'is_default' => true]);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);

        return [$admin, $order];
    }

    public function test_ver_incluye_las_acciones_y_el_estado_trae_prellenado(): void
    {
        [$admin, $order] = $this->order();

        $this->get(route('admin.orders-v2.show', $order))->assertOk()
            ->assertSee('js/admin/sap/orders-actions.js', false)
            ->assertSee(str_replace('/', '\/', route('admin.orders-v2.actions', $order)), false);

        $this->getJson(route('admin.orders-v2.actions', $order))->assertOk()
            ->assertJsonPath('shipment.enabled', true)
            ->assertJsonPath('shipment.prefill.recipient_name', 'Gabriela Ortiz Ramírez')
            ->assertJsonPath('shipment.prefill.delivery_address', 'Blvd. Adolfo López Mateos 200, León, Guanajuato, 37000')
            ->assertJsonPath('pickup.prefill.address', 'Blvd. Adolfo López Mateos 200, León, Guanajuato, 37000')
            ->assertJsonPath('pickup.prefill.lines', 2)
            ->assertJsonPath('mrp.existing', null)
            ->assertJsonPath('receivable.existing', null)
            ->assertJsonPath('receivable.preview.source', 'order')
            ->assertJsonPath('receivable.preview.total', 44143.8);
    }

    public function test_crear_envio_usa_el_flujo_b2b_de_logistica_y_pide_confirmar_otro(): void
    {
        [$admin, $order] = $this->order();
        $url = route('admin.orders-v2.actions.shipment', $order);

        $this->postJson($url, ['recipient_name' => 'Gabriela', 'fecha_envio' => today()->toDateString(), 'bultos' => 1])
            ->assertStatus(422)->assertJsonValidationErrors(['guia', 'delivery_address']);

        $res = $this->postJson($url, ['guia' => 'EST-778899', 'recipient_name' => 'Gabriela Ortiz', 'delivery_address' => 'León, Gto.',
            'fecha_envio' => today()->toDateString(), 'bultos' => 2])->assertOk()->json();

        $s = Shipment::findOrFail($res['id']);
        $this->assertSame('sales_order', $s->shippable_type);
        $this->assertSame($order->id, (int) $s->shippable_id);
        $this->assertSame($order->customer_id, (int) $s->customer_id);
        $this->assertSame($order->order_number, $s->order_number_ref);
        $this->assertSame('preparando', $s->status);
        $this->assertSame(1, $s->statusLogs()->count());
        $this->assertSame(route('admin.shipments.show', $s), $res['href']);
        $this->assertTrue(DocumentLink::where(['from_type' => 'sales_order', 'from_id' => $order->id, 'to_type' => 'shipment', 'to_id' => $s->id])->exists());

        // Envío abierto: 409 con el existente; con force=1 registra otro (parcial).
        $payload = ['guia' => 'EST-2', 'recipient_name' => 'G', 'delivery_address' => 'León', 'fecha_envio' => today()->toDateString(), 'bultos' => 1];
        $this->postJson($url, $payload)->assertStatus(409)->assertJsonPath('existing.id', $s->id);
        $this->postJson($url, $payload + ['force' => 1])->assertOk();
        $this->assertSame(2, Shipment::where('shippable_id', $order->id)->count());
        $this->getJson(route('admin.orders-v2.actions', $order))->assertJsonCount(2, 'shipment.existing');
    }

    public function test_crear_recoleccion_usa_pickup_service_con_partidas_pendientes(): void
    {
        [$admin, $order] = $this->order();
        $url = route('admin.orders-v2.actions.pickup', $order);

        $res = $this->postJson($url, ['scheduled_date' => today()->addDay()->toDateString(), 'time_window' => '9:00-13:00'])->assertOk()->json();
        $p = Pickup::with('items')->findOrFail($res['id']);
        $this->assertStringStartsWith('REC-', $p->number);
        $this->assertSame('pedidos', $p->type);
        $this->assertSame('programada', $p->status);
        $this->assertSame($order->customer_id, (int) $p->customer_id);
        $this->assertSame('Blvd. Adolfo López Mateos 200, León, Guanajuato, 37000', $p->address);
        $this->assertCount(2, $p->items);
        $this->assertSame([$order->id], $p->items->pluck('sales_order_id')->unique()->map(fn ($v) => (int) $v)->values()->all());
        $this->assertTrue(DocumentLink::where(['from_type' => 'sales_order', 'from_id' => $order->id, 'to_type' => 'pickup', 'to_id' => $p->id])->exists());

        $this->postJson($url, ['scheduled_date' => today()->addDays(2)->toDateString()])->assertStatus(409)->assertJsonPath('existing.id', $p->id);
        $this->assertSame(1, Pickup::count());
    }

    public function test_mrp_calcula_el_requerimiento_del_pedido_sin_duplicar(): void
    {
        [$admin, $order] = $this->order();
        $url = route('admin.orders-v2.actions.mrp', $order);

        $first = $this->postJson($url)->assertOk()->assertJsonPath('created', true)->json();
        $req = MaterialRequirement::findOrFail($first['id']);
        $this->assertSame('sales_order', $req->origin_type);
        $this->assertSame($order->id, (int) $req->origin_id);
        $this->assertGreaterThan(0, $req->lines()->count());
        $this->assertSame(route('admin.mrp.show', $req), $first['href']);

        $this->postJson($url)->assertOk()->assertJsonPath('created', false)->assertJsonPath('id', $req->id);
        $this->assertSame(1, MaterialRequirement::count());
        $this->getJson(route('admin.orders-v2.actions', $order))->assertJsonPath('mrp.existing.id', $req->id);
    }

    public function test_generar_cxc_con_el_total_del_pedido_mas_iva_y_una_sola_vez(): void
    {
        [$admin, $order] = $this->order();
        $url = route('admin.orders-v2.actions.receivable', $order);

        $res = $this->postJson($url, ['credit_days' => 30])->assertOk()->json();
        $r = Receivable::findOrFail($res['id']);
        // (2 × 18,450 − 5 %) + (3 × 1,000) = 38,055 → IVA 16 % 6,088.80 → 44,143.80
        $this->assertEquals(38055.00, (float) $r->subtotal);
        $this->assertEquals(6088.80, (float) $r->tax_total);
        $this->assertEquals(44143.80, (float) $r->total);
        $this->assertSame('sales_order', $r->source_type);
        $this->assertSame($order->id, (int) $r->source_id);
        $this->assertSame(30, $r->credit_days);
        $this->assertTrue(DocumentLink::where(['from_type' => 'sales_order', 'from_id' => $order->id, 'to_type' => 'receivable', 'to_id' => $r->id])->exists());

        $this->postJson($url)->assertStatus(409)->assertJsonPath('existing.id', $r->id);
        $this->assertSame(1, Receivable::count());
        $this->getJson(route('admin.orders-v2.actions', $order))
            ->assertJsonPath('receivable.enabled', false)->assertJsonPath('receivable.existing.number', $r->number);
    }

    public function test_pedido_cancelado_deshabilita_y_rechaza_las_acciones(): void
    {
        [$admin, $order] = $this->order();
        $order->update(['status' => 'cancelado', 'cancel_reason' => 'Cliente desistió']);

        $state = $this->getJson(route('admin.orders-v2.actions', $order))->assertOk()->json();
        foreach (['shipment', 'pickup', 'mrp', 'receivable'] as $k) {
            $this->assertFalse($state[$k]['enabled'], $k);
            $this->assertSame('La requisición está cancelada', $state[$k]['reason']);
        }
        $this->postJson(route('admin.orders-v2.actions.shipment', $order), ['guia' => 'X'])->assertStatus(409);
        $this->postJson(route('admin.orders-v2.actions.pickup', $order))->assertStatus(409);
        $this->postJson(route('admin.orders-v2.actions.mrp', $order))->assertStatus(409);
        $this->postJson(route('admin.orders-v2.actions.receivable', $order))->assertStatus(409);
        $this->assertSame(0, Shipment::count() + Pickup::count() + MaterialRequirement::count() + Receivable::count());
    }

    public function test_requisicion_rechazada_deshabilita_y_rechaza_las_acciones(): void
    {
        [$admin, $order] = $this->order();
        $order->update(['status' => 'rechazado', 'reject_reason' => '02 · El cliente canceló o pospuso la compra']);

        $state = $this->getJson(route('admin.orders-v2.actions', $order))->assertOk()->json();
        foreach (['shipment', 'pickup', 'mrp', 'receivable'] as $k) {
            $this->assertFalse($state[$k]['enabled'], $k);
            $this->assertStringContainsString('rechazada', $state[$k]['reason']);
        }
        $this->postJson(route('admin.orders-v2.actions.receivable', $order))->assertStatus(409);
        $this->postJson(route('admin.orders-v2.actions.shipment', $order), ['guia' => 'X'])->assertStatus(409);
        $this->assertSame(0, Shipment::count() + Receivable::count());
    }

    public function test_permisos_del_modulo_destino(): void
    {
        [$admin, $order] = $this->order();
        $user = $this->userWith([['orders-v2', 'view'], ['sales-orders', 'view'], ['sales-orders', 'edit'], ['shipments', 'view']]);
        $this->actingAs($user);

        $this->getJson(route('admin.orders-v2.actions', $order))->assertOk()
            ->assertJsonPath('shipment.enabled', false)->assertJsonPath('shipment.can', false)
            ->assertJsonPath('receivable.reason', 'No tienes permiso para esta acción');
        $this->postJson(route('admin.orders-v2.actions.receivable', $order))->assertStatus(403);
        $this->postJson(route('admin.orders-v2.actions.mrp', $order))->assertStatus(403);
        $this->assertSame(0, Receivable::count() + MaterialRequirement::count());
    }
}
