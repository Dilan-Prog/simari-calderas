<?php

namespace Tests\Feature\OrdersV2;

use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Services\Orders\RequisitionPurchaseService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «Crear orden de compra» desde la requisición Aprobada (OrdenCompra-crear.dc.html). */
class PurchaseOrderFromRequisitionTest extends TestCase
{
    use RefreshDatabase;
    use OrdersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableOrdersV2();
    }

    /** @return array{0: SalesOrder, 1: \App\Models\User, 2: \App\Models\Warehouse, 3: Supplier, 4: \App\Models\Products} */
    private function approvedRequisition(): array
    {
        $admin = $this->makeAdmin();
        [$quote, $p1, $p2, $qro] = $this->acceptedQuote($admin);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);
        $order->update(['status' => SalesOrder::ST_APPROVED]);
        $supplier = Supplier::create(['company_name' => 'Calderas y Quemadores del Norte S.A.', 'contact_name' => 'Ing. Patricia Garza', 'status' => 'active']);
        DB::table('suppliers_products')->insert(['supplier_id' => $supplier->id, 'product_id' => $p1->id, 'cost' => 15000, 'lead_time_days' => 21, 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);

        return [$order->fresh(), $admin, $qro, $supplier, $p1];
    }

    private function payload(SalesOrder $order, Supplier $s, $wh, array $qty, array $over = []): array
    {
        $items = $order->items()->get()->values()->map(fn ($it, $k) => [
            'sales_order_item_id' => $it->id, 'quantity' => $qty[$k] ?? 0, 'unit_price' => $k === 0 ? 15000 : 800,
        ])->all();

        return array_merge([
            'supplier_id' => $s->id, 'expected_delivery_date' => today()->addDays(7)->format('d/m/Y'),
            'warehouse_id' => $wh->id, 'payment_terms' => 'NT30', 'notes' => 'Entregar en andén 2', 'items' => $items,
        ], $over);
    }

    public function test_la_pantalla_se_pinta_para_una_requisicion_aprobada(): void
    {
        [$order, , , $supplier] = $this->approvedRequisition();

        $html = $this->get(route('admin.orders-v2.po.create', $order))->assertOk()->getContent();
        $this->assertStringContainsString($order->order_number, $html);
        $this->assertStringContainsString('Proveedor', $html);
        $this->assertStringContainsString('Posiciones', $html);
        $this->assertStringContainsString('Datos de la orden de compra', $html);
        $this->assertStringContainsString('Al guardar, la requisición pasa a «En orden de compra»', $html);
        $this->assertStringContainsString('orders-oc.js', $html);
        $this->assertStringContainsString($supplier->company_name, $html); // ayuda F4 embebida
    }

    public function test_en_revision_redirige_a_la_requisicion(): void
    {
        [$order] = $this->approvedRequisition();
        $order->update(['status' => SalesOrder::ST_REVISION]);

        $this->get(route('admin.orders-v2.po.create', $order))->assertRedirect(route('admin.orders-v2.show', $order));
        $this->postJson(route('admin.orders-v2.po.store', $order), [])->assertStatus(422)->assertJsonValidationErrors(['status']);
    }

    public function test_guardar_crea_la_oc_ligada_y_la_requisicion_pasa_a_en_orden_de_compra(): void
    {
        [$order, $admin, $qro, $supplier, $p1] = $this->approvedRequisition();
        [$l1, $l2] = $order->items()->get()->all();

        $res = $this->postJson(route('admin.orders-v2.po.store', $order), $this->payload($order, $supplier, $qro, [2, 1]))
            ->assertOk()->assertJsonPath('ok', true)->json();

        $po = PurchaseOrder::with('items')->findOrFail($res['id']);
        $this->assertSame($res['po_number'], $po->po_number);
        $this->assertSame(route('admin.purchase-orders.show', $po->id), $res['url_po']);
        $this->assertSame(route('admin.orders-v2.show', $order->id), $res['url_order']);
        $this->assertSame($order->id, (int) $po->sales_order_id);
        $this->assertSame($qro->id, (int) $po->warehouse_id);
        $this->assertSame('NT30 · 30 días netos', $po->payment_terms);
        $this->assertSame('pending', $po->status);
        $this->assertSame($admin->id, (int) $po->created_by_user_id);
        $this->assertSame($order->order_number, $po->internal_reference);
        $this->assertSame(today()->addDays(7)->toDateString(), $po->expected_delivery_date->toDateString());
        $this->assertSame(today()->toDateString(), $po->order_date->toDateString());
        $this->assertEquals(30800.00, (float) $po->subtotal);
        $this->assertEquals(4928.00, (float) $po->tax_total);
        $this->assertEquals(35728.00, (float) $po->total);
        $this->assertCount(2, $po->items);
        $this->assertSame($l1->id, (int) $po->items[0]->sales_order_item_id);
        $this->assertSame($p1->id, (int) $po->items[0]->product_id);
        $this->assertEquals(30000.00, (float) $po->items[0]->line_total);
        $this->assertSame($l2->id, (int) $po->items[1]->sales_order_item_id);
        $this->assertSame(1, (int) $po->items[1]->quantity);
        $this->assertSame(SalesOrder::ST_PURCHASE, $order->fresh()->status);
    }

    public function test_errores_422_por_campo(): void
    {
        [$order, , $qro, $supplier] = $this->approvedRequisition();
        $url = route('admin.orders-v2.po.store', $order);

        // Pos. 10 pide 2: no se puede ordenar 5.
        $this->postJson($url, $this->payload($order, $supplier, $qro, [5, 0]))->assertStatus(422)
            ->assertJsonFragment(['items.0.quantity' => ['Pos. 10: la cantidad (5) no puede ser mayor a la pendiente (2).']]);
        // Sin proveedor y fecha pasada.
        $this->postJson($url, $this->payload($order, $supplier, $qro, [1, 0], ['supplier_id' => null, 'expected_delivery_date' => today()->subDay()->format('d/m/Y')]))
            ->assertStatus(422)->assertJsonValidationErrors(['supplier_id', 'expected_delivery_date']);
        // Fecha que no existe, condiciones fuera del catálogo y almacén inexistente.
        $this->postJson($url, $this->payload($order, $supplier, $qro, [1, 0], ['expected_delivery_date' => '31/02/2030', 'payment_terms' => 'X', 'warehouse_id' => 99999]))
            ->assertStatus(422)->assertJsonValidationErrors(['expected_delivery_date', 'payment_terms', 'warehouse_id']);
        // Todo en 0.
        $this->postJson($url, $this->payload($order, $supplier, $qro, [0, 0]))->assertStatus(422)->assertJsonValidationErrors(['items']);

        $this->assertSame(0, PurchaseOrder::count());
        $this->assertSame(SalesOrder::ST_APPROVED, $order->fresh()->status);
    }

    public function test_la_segunda_oc_solo_toma_lo_pendiente(): void
    {
        [$order, , $qro, $supplier] = $this->approvedRequisition();
        $url = route('admin.orders-v2.po.store', $order);
        $this->postJson($url, $this->payload($order, $supplier, $qro, [1, 3]))->assertOk();
        $this->assertSame(SalesOrder::ST_PURCHASE, $order->fresh()->status);

        $pending = app(RequisitionPurchaseService::class)->pendingToOrder($order->fresh());
        $this->assertSame([1, 0], array_column($pending, 'pending'));

        // Aún hay pendiente: la pantalla sigue abierta en «En orden de compra».
        $this->get(route('admin.orders-v2.po.create', $order))->assertOk();
        $this->postJson($url, $this->payload($order, $supplier, $qro, [2, 0]))->assertStatus(422)
            ->assertJsonFragment(['items.0.quantity' => ['Pos. 10: la cantidad (2) no puede ser mayor a la pendiente (1).']]);
        $this->postJson($url, $this->payload($order, $supplier, $qro, [1, 0]))->assertOk();
        $this->assertSame(2, PurchaseOrder::where('sales_order_id', $order->id)->count());
        $this->assertSame(SalesOrder::ST_PURCHASE, $order->fresh()->status);

        // Ya no queda nada: redirige y no deja guardar otra.
        $this->get(route('admin.orders-v2.po.create', $order))->assertRedirect(route('admin.orders-v2.show', $order));
        $this->postJson($url, $this->payload($order, $supplier, $qro, [1, 0]))->assertStatus(422)->assertJsonValidationErrors(['status']);

        // Una OC rechazada libera su cantidad.
        PurchaseOrder::where('sales_order_id', $order->id)->orderByDesc('id')->first()->update(['status' => 'rejected']);
        $this->assertSame([1, 0], array_column(app(RequisitionPurchaseService::class)->pendingToOrder($order->fresh()), 'pending'));
    }
}
