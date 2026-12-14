<?php

namespace Tests\Feature\OrdersV2;

use App\Models\SalesOrder;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Requisiciones: prellenado desde cotización (from-quote) y sin Crear ni Editar a mano en v2. */
class DocumentTest extends TestCase
{
    use RefreshDatabase;
    use OrdersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableOrdersV2();
    }

    public function test_desde_cotizacion_prellena_precios_almacen_y_fechas_sin_servicios(): void
    {
        $admin = $this->makeAdmin();
        [$quote, $p1, $p2, $qro, $mty] = $this->acceptedQuote($admin);

        $res = $this->actingAs($admin)->getJson(route('admin.orders-v2.from-quote', $quote))->assertOk()->json('order');
        $this->assertSame($quote->id, $res['quote_id']);
        $this->assertCount(2, $res['items']);
        $this->assertSame(1, $res['service_items']);
        [$a, $b] = $res['items'];
        $this->assertSame($p1->id, $a['product_id']);
        $this->assertEquals(18450, $a['unit_price']);
        $this->assertEquals(5, $a['discount_percent']);
        $this->assertSame($mty->id, $a['warehouse_id']);       // almacén de la partida
        $this->assertSame('2027-01-06', $a['delivery_date']);
        $this->assertSame($qro->id, $b['warehouse_id']);       // sin almacén en la partida → el de la cabecera
        $this->assertSame('juego', $b['unit']);
        $this->assertSame($qro->id, $res['warehouse_id']);
        $this->assertSame('2027-01-06', $res['delivery_date']);

        // Crear ya no existe en v2: regresa a la lista con el aviso.
        $this->actingAs($admin)->get(route('admin.orders-v2.create', ['cotizacion' => $quote->id]))
            ->assertRedirect(route('admin.orders-v2.index'))->assertSessionHas('status', fn ($m) => str_contains($m, 'cotización aceptada'));
    }

    public function test_la_requisicion_sale_de_la_cotizacion_en_revision_con_folio_req(): void
    {
        $admin = $this->makeAdmin();
        [$quote] = $this->acceptedQuote($admin);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);

        $this->assertMatchesRegularExpression('/^REQ-' . now()->year . '-\d{4}$/', $order->order_number);
        $this->assertSame('pendiente', $order->status); // Revisión
        $this->assertTrue(DB::table('document_links')->where('from_type', 'quote')->where('from_id', $quote->id)->where('to_type', 'sales_order')->where('to_id', $order->id)->exists());
        $this->getJson(route('admin.orders-v2.from-quote', $quote))->assertStatus(409);

        // El consecutivo sigue después de los folios PED- de antes (no se tocan).
        SalesOrder::create(['order_number' => 'PED-' . now()->year . '-0040', 'customer_id' => $quote->customer_id, 'status' => 'entregado']);
        $this->assertSame('REQ-' . now()->year . '-0041', SalesOrder::generateOrderNumber());
    }

    public function test_sin_crear_ni_editar_a_mano(): void
    {
        $admin = $this->makeAdmin();
        [$quote] = $this->acceptedQuote($admin);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);
        $count = SalesOrder::count();

        $this->postJson(route('admin.orders-v2.store'), ['customer_id' => $quote->customer_id, 'items' => [['name' => 'X', 'qty_ordered' => 1]]])
            ->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, 'cotización aceptada'));
        $this->putJson(route('admin.orders-v2.update', $order), ['customer_id' => $order->customer_id, 'items' => []])->assertStatus(409);
        $this->get(route('admin.orders-v2.edit', $order))->assertRedirect(route('admin.orders-v2.show', $order));
        $this->assertSame($count, SalesOrder::count());
        $this->assertSame(2, $order->items()->count());
    }
}
