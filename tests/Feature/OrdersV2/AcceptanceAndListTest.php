<?php

namespace Tests\Feature\OrdersV2;

use App\Models\SalesOrder;
use App\Services\QuoteService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** processAcceptance usa createFromQuote (con precios) y la Vista general (filas, KPIs, filtros). */
class AcceptanceAndListTest extends TestCase
{
    use RefreshDatabase;
    use OrdersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableOrdersV2();
    }

    public function test_aceptar_la_cotizacion_crea_el_pedido_con_precios_y_no_duplica(): void
    {
        $admin = $this->makeAdmin();
        [$quote, $p1, $p2, $qro, $mty] = $this->acceptedQuote($admin);
        $quote->forceFill(['status' => 'sent', 'accepted_at' => null])->save();

        $this->actingAs($admin)->patchJson(route('admin.quotes.update-status', $quote), ['status' => 'accepted'])->assertOk();
        $orders = SalesOrder::with('items')->where('quote_id', $quote->id)->get();
        $this->assertCount(1, $orders);
        $items = $orders[0]->items;
        $this->assertCount(2, $items); // solo partidas de producto
        $this->assertEquals(18450, (float) $items[0]->unit_price);
        $this->assertEquals(5, (float) $items[0]->discount_percent);
        $this->assertSame($mty->id, (int) $items[0]->warehouse_id);
        $this->assertSame($qro->id, (int) $items[1]->warehouse_id);
        $this->assertSame('2026-12-20', $items[1]->delivery_date->toDateString());
        $this->assertSame($qro->id, (int) $orders[0]->warehouse_id);

        // Llamarlo otra vez no crea un segundo pedido.
        $again = app(QuoteService::class)->processAcceptance($quote->fresh());
        $this->assertSame($orders[0]->id, $again->id);
        $this->assertSame(1, SalesOrder::where('quote_id', $quote->id)->count());
    }

    public function test_vista_general_filas_kpis_y_filtros(): void
    {
        $admin = $this->makeAdmin();
        [$quote] = $this->acceptedQuote($admin);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);
        app(SalesOrderService::class)->registerDelivery($order->items()->first(), 1);
        $manual = app(SalesOrderService::class)->createManual(['customer_id' => $quote->customer_id, 'items' => [['name' => 'Refacción libre', 'qty_ordered' => 1]]]);

        $json = $this->getJson(route('admin.orders-v2.data'))->assertOk()->json();
        $this->assertSame(2, $json['total']);
        $row = collect($json['rows'])->firstWhere('id', $order->id);
        $this->assertSame($order->order_number, $row['order_number']);
        $this->assertSame('parcialmente_entregado', $row['status']);
        $this->assertSame('brand', $row['status_tone']); // Entregada parcialmente (naranja)
        $this->assertSame(['id' => $quote->id, 'number' => $quote->quote_number], $row['quote']);
        $this->assertSame('Lácteos del Bajío', $row['customer']['name']);
        $this->assertSame('QRO', $row['warehouse_code']);
        $this->assertSame(2, $row['lines']);
        $this->assertSame(5, $row['qty_ordered']);
        $this->assertSame(1, $row['qty_delivered']);
        $this->assertSame(4, $row['qty_pending']);
        $this->assertSame(20, $row['progress_pct']);
        $this->assertEquals(round((2 * 18450 * 0.95 + 3000) * 1.16, 2), $row['total']);
        $this->assertSame('MXN', $row['currency']);
        $this->assertSame('2027-01-06', $row['delivery_date']);
        $manualRow = collect($json['rows'])->firstWhere('id', $manual->id);
        $this->assertNull($manualRow['quote']);
        $this->assertNull($manualRow['total']);

        $this->assertSame(1, $json['kpis']['parcialmente_entregado']);
        $this->assertSame(1, $json['kpis']['pendiente']);
        $this->assertSame(1, $json['kpis']['por_entregar']); // En orden de compra + Entregada parcialmente
        $this->assertSame(2, $json['kpis']['total']);

        $this->assertSame([$order->id], array_column($this->getJson(route('admin.orders-v2.data', ['q' => $quote->quote_number]))->json('rows'), 'id'));
        $this->assertSame([$manual->id], array_column($this->getJson(route('admin.orders-v2.data', ['kpi' => 'pendiente']))->json('rows'), 'id'));
        $this->assertSame([$order->id], array_column($this->getJson(route('admin.orders-v2.data', ['status' => ['parcialmente_entregado']]))->json('rows'), 'id'));
    }

    public function test_f4_de_pedidos(): void
    {
        $admin = $this->makeAdmin();
        [$quote] = $this->acceptedQuote($admin);
        $this->actingAs($admin);
        foreach (['quotes', 'customers', 'warehouses', 'units', 'materials'] as $e) {
            $this->getJson(route('admin.orders-v2.f4', ['entity' => $e]))->assertOk()->assertJsonStructure(['columns', 'rows']);
        }
        $this->getJson(route('admin.orders-v2.f4', ['entity' => 'contacts', 'customer_id' => $quote->customer_id]))->assertOk();
        $this->getJson(route('admin.orders-v2.f4', ['entity' => 'purchase-orders', 'customer_id' => $quote->customer_id]))->assertOk();
        $this->getJson(route('admin.orders-v2.f4', ['entity' => 'nada']))->assertNotFound();
        $row = collect($this->getJson(route('admin.orders-v2.f4', ['entity' => 'quotes']))->json('rows'))->firstWhere('id', $quote->id);
        $this->assertFalse($row['inactive']);
        $this->assertTrue(collect($this->getJson(route('admin.orders-v2.f4', ['entity' => 'materials']))->json('rows'))->every(fn ($r) => $r['kind'] === 'producto'));
    }
}
