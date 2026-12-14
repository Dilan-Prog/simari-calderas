<?php

namespace Tests\Feature\OrdersV2;

use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Registrar entrega (v2 y clásica) y cambio de estado con motivo. */
class DeliveryStatusTest extends TestCase
{
    use RefreshDatabase;
    use OrdersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableOrdersV2();
    }

    public function test_registrar_entrega_valida_cantidad_fecha_y_guarda_remision_y_movimiento(): void
    {
        $admin = $this->makeAdmin();
        [$quote, $p1, $p2, $qro, $mty] = $this->acceptedQuote($admin);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);
        [$l1, $l2] = $order->items()->get()->all();
        $url = fn ($item) => route('admin.orders-v2.delivery', ['order' => $order->id, 'item' => $item->id]);

        // Requisición en Revisión: todavía no se entrega (primero Aprobada y con orden de compra).
        $this->postJson($url($l1), ['quantity' => 1, 'delivered_on' => today()->toDateString()])->assertStatus(422);
        $order->update(['status' => SalesOrder::ST_PURCHASE]);

        $this->postJson($url($l1), ['quantity' => 3, 'delivered_on' => today()->toDateString()])
            ->assertStatus(422)->assertJsonPath('errors.quantity.0', fn ($m) => str_contains($m, 'pendiente (2)'));
        $this->postJson($url($l1), ['quantity' => 1, 'delivered_on' => today()->addDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors(['delivered_on']);

        $stockBefore = (int) $p1->fresh()->stock;
        $res = $this->postJson($url($l1), ['quantity' => 1, 'delivered_on' => today()->subDay()->toDateString(), 'remision' => 'REM-2026-0311', 'notes' => 'Recibió almacén'])
            ->assertOk()->json();
        $this->assertSame('parcialmente_entregado', $res['status']);
        $this->assertSame(1, $res['item']['qty_delivered']);
        $this->assertSame('REM-2026-0311', $res['item']['deliveries'][0]['remision']);
        $this->assertSame('MTY', $res['item']['deliveries'][0]['warehouse_code']);
        $d = SalesOrderDelivery::firstOrFail();
        $this->assertSame(today()->subDay()->toDateString(), $d->delivered_on->toDateString());
        $this->assertSame($mty->id, (int) $d->warehouse_id); // almacén de la línea
        $this->assertSame($admin->id, (int) $d->user_id);
        $this->assertSame($stockBefore - 1, (int) $p1->fresh()->stock);
        $this->assertTrue(DB::table('inventory_movements')->where('warehouse_id', $mty->id)->where('product_id', $p1->id)->where('movement_type', 'salida')->exists());

        // Almacén elegido en el diálogo manda sobre el de la línea; completar todo → Entregado.
        $this->postJson($url($l1), ['quantity' => 1, 'delivered_on' => today()->toDateString(), 'warehouse_id' => $qro->id])->assertOk();
        $this->assertSame($qro->id, (int) SalesOrderDelivery::orderByDesc('id')->first()->warehouse_id);
        $this->postJson($url($l2), ['quantity' => 3, 'delivered_on' => today()->toDateString()])->assertOk()->assertJsonPath('status', 'entregado');
        $this->assertSame('entregado', $order->fresh()->status);

        // La página Ver muestra las entregas.
        $page = \App\Services\Orders\OrderObjectPage::build($order->fresh(), ['user' => $admin]);
        $this->assertCount(3, $page['deliveries']['rows']);
        $this->assertSame(0, $page['deliveries']['legacy']);
        $this->assertSame(100, $page['items']['total']['progress_pct']);
    }

    public function test_la_ruta_clasica_sigue_con_su_firma_y_escribe_la_entrega(): void
    {
        $admin = $this->makeAdmin();
        [$quote] = $this->acceptedQuote($admin);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);
        $l2 = $order->items()->get()[1];

        $this->patchJson(route('admin.sales-orders.register-delivery', [$order, $l2]), ['quantity' => 2])->assertOk()->assertJsonPath('success', true);
        $this->assertSame(2, $l2->fresh()->quantity_delivered);
        $d = SalesOrderDelivery::firstOrFail();
        $this->assertSame(today()->toDateString(), $d->delivered_on->toDateString());
        $this->assertSame((int) $order->warehouse_id, (int) $d->warehouse_id); // sin almacén en la línea copiada → el de la cabecera
        $this->assertSame('parcialmente_entregado', $order->fresh()->status);
    }

    public function test_entregas_viejas_sin_registro_y_precio_de_la_cotizacion(): void
    {
        $admin = $this->makeAdmin();
        [$quote, $p1] = $this->acceptedQuote($admin);
        // Pedido «viejo»: sin precio en las líneas y con entregado sin filas de entrega.
        $order = SalesOrder::create(['order_number' => 'PED-2026-0001', 'quote_id' => $quote->id, 'customer_id' => $quote->customer_id, 'status' => 'parcialmente_entregado']);
        $order->items()->create(['product_id' => $p1->id, 'product_name' => $p1->name, 'quantity_ordered' => 2, 'quantity_delivered' => 1, 'sort_order' => 0]);

        $row = collect($this->actingAs($admin)->getJson(route('admin.orders-v2.data'))->assertOk()->json('rows'))->firstWhere('id', $order->id);
        $this->assertEquals(round(2 * 18450 * 0.95 * 1.16, 2), $row['total']);
        $this->assertSame(50, $row['progress_pct']);
        $page = \App\Services\Orders\OrderObjectPage::build($order, ['user' => $admin]);
        $this->assertSame(1, $page['deliveries']['legacy']);
        $this->assertEquals(18450, $page['items']['rows'][0]['unit_price']);
    }

    public function test_cambio_de_estado_cancelar_exige_motivo(): void
    {
        $admin = $this->makeAdmin();
        [$quote] = $this->acceptedQuote($admin);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);
        $url = route('admin.orders-v2.status', $order);

        $this->postJson($url, ['status' => 'cancelado'])->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->postJson($url, ['status' => 'entregado'])->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->postJson($url, ['status' => 'en_preparacion'])->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->postJson(route('admin.orders-v2.approve', $order))->assertOk()->assertJsonPath('status', 'aprobado');
        $this->postJson($url, ['status' => 'pendiente'])->assertOk()->assertJsonPath('status', 'pendiente')->assertJsonPath('status_label', 'Revisión');
        $this->postJson($url, ['status' => 'cancelado', 'reason' => 'El cliente canceló la compra'])->assertOk()->assertJsonPath('status', 'cancelado');
        $order->refresh();
        $this->assertSame('cancelado', $order->status);
        $this->assertSame('El cliente canceló la compra', $order->cancel_reason);

        // Cancelado: no se registran entregas ni se edita.
        $item = $order->items()->first();
        $this->postJson(route('admin.orders-v2.delivery', ['order' => $order->id, 'item' => $item->id]), ['quantity' => 1, 'delivered_on' => today()->toDateString()])->assertStatus(422);
        $this->putJson(route('admin.orders-v2.update', $order), ['customer_id' => $order->customer_id, 'items' => []])->assertStatus(409);
        $this->get(route('admin.orders-v2.edit', $order))->assertRedirect(route('admin.orders-v2.show', $order));
    }
}
