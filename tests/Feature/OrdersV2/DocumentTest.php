<?php

namespace Tests\Feature\OrdersV2;

use App\Models\SalesOrder;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Crear desde cotización / manual / borrador y reglas de Editar. */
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

        // Crear con ?cotizacion= precarga lo mismo.
        $this->actingAs($admin)->get(route('admin.orders-v2.create', ['cotizacion' => $quote->id]))
            ->assertOk()->assertViewHas('doc', fn ($d) => $d['order']['quote_id'] === $quote->id && count($d['order']['items']) === 2);
    }

    public function test_guardar_desde_cotizacion_copia_todo_y_bloquea_un_segundo_pedido(): void
    {
        $admin = $this->makeAdmin();
        [$quote, $p1, $p2, $qro, $mty] = $this->acceptedQuote($admin);
        $state = $this->actingAs($admin)->getJson(route('admin.orders-v2.from-quote', $quote))->json('order');

        $payload = [
            'customer_id' => $quote->customer_id, 'quote_id' => $quote->id, 'warehouse_id' => $qro->id,
            'delivery_date' => '2027-01-10', 'internal_note' => 'Surtir de MTY', 'notes' => 'Recibe Ing. Saúl', 'draft' => 0,
            'items' => array_map(fn ($i) => collect($i)->only(['quote_item_id', 'product_id', 'name', 'unit', 'qty_ordered', 'warehouse_id', 'delivery_date', 'unit_price', 'discount_percent'])->all(), $state['items']),
        ];
        $res = $this->actingAs($admin)->postJson(route('admin.orders-v2.store'), $payload)->assertCreated()
            ->assertJsonStructure(['ok', 'id', 'order_number', 'redirect', 'message'])->json();

        $order = SalesOrder::with('items')->findOrFail($res['id']);
        $this->assertSame($quote->id, $order->quote_id);
        $this->assertFalse($order->is_draft);
        $this->assertSame('pendiente', $order->status);
        $this->assertSame('Surtir de MTY', $order->internal_note);
        $this->assertSame('2027-01-10', $order->delivery_date->toDateString());
        $this->assertCount(2, $order->items);
        $first = $order->items[0];
        $this->assertEquals(18450, (float) $first->unit_price);
        $this->assertEquals(5, (float) $first->discount_percent);
        $this->assertSame($mty->id, (int) $first->warehouse_id);
        $this->assertSame('2027-01-06', $first->delivery_date->toDateString());
        $this->assertNotNull($first->quote_item_id);
        $this->assertTrue(DB::table('document_links')->where('from_type', 'quote')->where('from_id', $quote->id)->where('to_type', 'sales_order')->where('to_id', $order->id)->exists());

        // Segundo pedido de la misma cotización: 409 (guardar y prellenar) y F4 la muestra inactiva.
        $this->actingAs($admin)->postJson(route('admin.orders-v2.store'), $payload)->assertStatus(409)->assertJsonPath('order.id', $order->id);
        $this->actingAs($admin)->getJson(route('admin.orders-v2.from-quote', $quote))->assertStatus(409);
        $rows = collect($this->actingAs($admin)->getJson(route('admin.orders-v2.f4', ['entity' => 'quotes']))->assertOk()->json('rows'));
        $row = $rows->firstWhere('id', $quote->id);
        $this->assertTrue($row['inactive']);
        $this->assertStringContainsString($order->order_number, $row['note']);
        $this->assertSame(1, SalesOrder::where('quote_id', $quote->id)->count());
    }

    public function test_alta_manual_y_borrador(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $p = $this->makeProduct();
        $wh = $this->makeWarehouse();

        // Sin cliente ni partidas: 422 con errores por campo.
        $this->actingAs($admin)->postJson(route('admin.orders-v2.store'), ['draft' => 0, 'items' => []])
            ->assertStatus(422)->assertJsonValidationErrors(['customer_id', 'items']);
        // Cantidad 0: mensaje por posición.
        $this->actingAs($admin)->postJson(route('admin.orders-v2.store'), ['customer_id' => $c->id, 'items' => [['product_id' => $p->id, 'qty_ordered' => 0]]])
            ->assertStatus(422)->assertJsonPath('errors', fn ($e) => str_starts_with($e['items.0.qty_ordered'][0], 'Pos. 10:'));

        $res = $this->actingAs($admin)->postJson(route('admin.orders-v2.store'), [
            'customer_id' => $c->id, 'warehouse_id' => $wh->id,
            'items' => [['product_id' => $p->id, 'qty_ordered' => 4, 'unit_price' => 1500, 'discount_percent' => 10]],
        ])->assertCreated()->json();
        $order = SalesOrder::with('items')->find($res['id']);
        $this->assertNull($order->quote_id);
        $this->assertSame($p->name, $order->items[0]->product_name);
        $this->assertSame('pieza', $order->items[0]->unit);

        // Borrador: sin cliente se permite; se lista como «borrador».
        $draft = $this->actingAs($admin)->postJson(route('admin.orders-v2.store'), ['draft' => 1, 'items' => []])->assertCreated()->json();
        $this->assertTrue(SalesOrder::find($draft['id'])->is_draft);
        $rows = $this->actingAs($admin)->getJson(route('admin.orders-v2.data', ['status' => 'borrador']))->assertOk()->json('rows');
        $this->assertSame([$draft['id']], array_column($rows, 'id'));
        $this->assertSame('borrador', $rows[0]['status']);
    }

    public function test_reglas_de_editar_con_entregas(): void
    {
        $admin = $this->makeAdmin();
        [$quote, $p1, $p2, $qro, $mty] = $this->acceptedQuote($admin);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);
        [$l1, $l2] = $order->items()->get()->all();
        app(SalesOrderService::class)->registerDelivery($l1, 2, ['remision' => 'REM-1']);
        $order->refresh();
        $other = $this->makeProduct(['name' => 'Otra']);

        $base = fn () => [
            'customer_id' => $order->customer_id, 'expected_updated_at' => $order->fresh()->updated_at->toIso8601String(),
            'items' => [
                ['id' => $l1->id, 'product_id' => $p1->id, 'qty_ordered' => 2, 'warehouse_id' => $mty->id, 'unit_price' => 18450],
                ['id' => $l2->id, 'product_id' => $p2->id, 'qty_ordered' => 3, 'warehouse_id' => $qro->id, 'unit_price' => 1000],
            ],
        ];
        $put = fn (array $p) => $this->putJson(route('admin.orders-v2.update', $order), $p);

        // Borrar la línea con entregas.
        $p = $base();
        array_shift($p['items']);
        $put($p)->assertStatus(422)->assertJsonPath('errors.items.0', fn ($m) => str_contains($m, 'Pos. 10') && str_contains($m, 'no se puede eliminar'));
        // Cambiar material / almacén / bajar de lo entregado.
        $p = $base();
        $p['items'][0]['product_id'] = $other->id;
        $put($p)->assertStatus(422)->assertJsonValidationErrors(['items.0.product_id']);
        $p = $base();
        $p['items'][0]['warehouse_id'] = $qro->id;
        $put($p)->assertStatus(422)->assertJsonValidationErrors(['items.0.warehouse_id']);
        $p = $base();
        $p['items'][0]['qty_ordered'] = 1;
        $put($p)->assertStatus(422)->assertJsonPath('errors', fn ($e) => str_contains($e['items.0.qty_ordered'][0], 'menor a lo entregado (2)'));
        $this->actingAs($admin);
        $this->assertSame(2, $l1->fresh()->quantity_ordered);

        // Cambio válido: subir la cantidad de la 1, quitar la 2 (sin entregas) y agregar una nueva.
        $p = $base();
        $p['items'][0]['qty_ordered'] = 5;
        $p['items'][1] = ['product_id' => $other->id, 'qty_ordered' => 1, 'unit_price' => 99];
        $put($p)->assertOk()->assertJsonPath('ok', true);
        $items = $order->items()->get();
        $this->assertCount(2, $items);
        $this->assertSame(5, $items[0]->quantity_ordered);
        $this->assertNull(\App\Models\SalesOrderItem::find($l2->id));
        $this->assertSame($other->id, $items[1]->product_id);
        $this->assertSame('parcialmente_entregado', $order->fresh()->status);

        // expected_updated_at viejo → 409.
        $p = $base();
        $p['expected_updated_at'] = now()->subYear()->toIso8601String();
        $put($p)->assertStatus(409);
    }
}
