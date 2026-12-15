<?php

namespace Tests\Feature\OrdersV2;

use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\Supplier;
use App\Services\Orders\OrderObjectPage;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Requisición: Revisión → Aprobada / Rechazada → En orden de compra → entregas parciales (ENT) → Entregada. */
class RequisitionFlowTest extends TestCase
{
    use RefreshDatabase;
    use OrdersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableOrdersV2();
    }

    private function requisition(): array
    {
        $admin = $this->makeAdmin();
        [$quote, $p1, $p2, $qro, $mty] = $this->acceptedQuote($admin);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);

        return [$admin, $order, $qro, $mty];
    }

    public function test_aprobar_en_lote_aprueba_las_de_revision_y_omite_las_demas(): void
    {
        [$admin, $a, $qro] = $this->requisition();
        $b = SalesOrder::create(['order_number' => 'REQ-2026-0900', 'customer_id' => $a->customer_id, 'status' => 'pendiente']);
        $c = SalesOrder::create(['order_number' => 'REQ-2026-0901', 'customer_id' => $a->customer_id, 'status' => 'aprobado']);
        $d = SalesOrder::create(['order_number' => 'REQ-2026-0902', 'customer_id' => $a->customer_id, 'status' => 'cancelado']);

        $res = $this->postJson(route('admin.orders-v2.approve-many'), ['ids' => [$a->id, $b->id, $c->id, $d->id]])->assertOk()->json();
        $this->assertTrue($res['ok']);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($res['approved'], 'id'));
        $this->assertCount(2, $res['skipped']);
        $this->assertStringContainsString('2 aprobadas', $res['message']);
        $this->assertStringContainsString('2 omitidas', $res['message']);
        $this->assertSame('aprobado', $a->fresh()->status);
        $this->assertNotNull($a->fresh()->approved_at);
        $this->assertSame($admin->id, (int) $a->fresh()->approved_by_user_id);
        $this->assertSame('cancelado', $d->fresh()->status);

        // Lista: Aprobada (ok) y variante «aprobado» incluye las viejas «en_preparacion».
        SalesOrder::create(['order_number' => 'PED-2026-0010', 'customer_id' => $a->customer_id, 'status' => 'en_preparacion']);
        $rows = $this->getJson(route('admin.orders-v2.data', ['status' => 'aprobado']))->assertOk()->json('rows');
        $this->assertCount(4, $rows);
        $this->assertSame(['Aprobada'], array_values(array_unique(array_column($rows, 'status_label'))));
    }

    public function test_aprobar_solo_desde_revision(): void
    {
        [, $order] = $this->requisition();
        $this->postJson(route('admin.orders-v2.approve', $order))->assertOk()->assertJsonPath('status', 'aprobado')->assertJsonPath('status_label', 'Aprobada');
        $this->postJson(route('admin.orders-v2.approve', $order))->assertStatus(422);
    }

    public function test_rechazar_exige_motivo_del_catalogo(): void
    {
        [, $order] = $this->requisition();
        $url = route('admin.orders-v2.reject', $order);

        $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors(['reason_code']);
        $this->postJson($url, ['reason_code' => '99'])->assertStatus(422)->assertJsonValidationErrors(['reason_code']);
        $this->postJson($url, ['reason_code' => '02', 'comment' => 'Revisar con el cliente'])->assertOk()
            ->assertJsonPath('status', 'rechazado')->assertJsonPath('status_tone', 'bad');
        $order->refresh();
        $this->assertSame('rechazado', $order->status);
        $this->assertStringStartsWith('02 · ', $order->reject_reason);
        $this->assertStringContainsString('Revisar con el cliente', $order->reject_reason);

        // Rechazada: ya no se aprueba; la ficha muestra el flujo detenido.
        $this->postJson(route('admin.orders-v2.approve', $order))->assertStatus(422);
        $page = $this->get(route('admin.orders-v2.show', $order))->assertOk()->viewData('page');
        $this->assertSame(['pendiente', 'rechazado'], array_column($page['flow']['steps'], 'key'));
        $this->assertNull($page['urls']['approve']);
        $this->assertNull($page['urls']['purchaseOrder']);
    }

    public function test_entrega_parcial_por_folio_ent_y_columna_orden_de_compra(): void
    {
        [$admin, $order, $qro] = $this->requisition();
        [$l1, $l2] = $order->items()->get()->all();
        $url = route('admin.orders-v2.deliveries', $order);
        $body = fn (array $lines) => ['delivered_on' => today()->toDateString(), 'warehouse_id' => $qro->id, 'remision' => 'REM-77', 'lines' => $lines];

        // En Revisión no hay entregas.
        $this->postJson($url, $body([['item_id' => $l1->id, 'quantity' => 1]]))->assertStatus(422);

        // Aprobada + OC al proveedor ⇒ En orden de compra.
        $order->update(['status' => SalesOrder::ST_APPROVED]);
        $supplier = Supplier::create(['company_name' => 'Proveedor Uno', 'status' => 'active']);
        $po = PurchaseOrder::create(['po_number' => 'OC-2026-0001', 'supplier_id' => $supplier->id, 'created_by_user_id' => $admin->id, 'sales_order_id' => $order->id, 'status' => 'pending',
            'order_date' => today(), 'subtotal' => 0, 'tax' => 0, 'total' => 0, 'currency' => 'MXN']);
        $order->update(['status' => SalesOrder::ST_PURCHASE]);

        $page = $this->get(route('admin.orders-v2.show', $order))->assertOk()->viewData('page');
        $this->assertSame('ordenes', $page['tabs'][2]['key']);
        $this->assertSame(1, $page['tabs'][2]['count']);
        $this->assertSame('OC-2026-0001', $page['flow']['cards'][2]['f']);
        $this->assertSame('Pendiente (proveedor)', $page['flow']['cards'][2]['st']);
        $this->assertSame('Siguiente paso: Crear entrega (parcial)', $page['flow']['note']);
        $this->assertTrue($page['deliveries']['canRegister']);

        // Más que el pendiente: error por posición, nada guardado.
        $this->postJson($url, $body([['item_id' => $l1->id, 'quantity' => 1], ['item_id' => $l2->id, 'quantity' => 99]]))
            ->assertStatus(422)->assertJsonValidationErrors(['lines.1.quantity']);
        $this->assertSame(0, SalesOrderDelivery::count());
        // Sin almacén: 422.
        $this->postJson($url, array_merge($body([['item_id' => $l1->id, 'quantity' => 1]]), ['warehouse_id' => null]))->assertStatus(422)->assertJsonValidationErrors(['warehouse_id']);

        $res = $this->postJson($url, $body([['item_id' => $l1->id, 'quantity' => 1], ['item_id' => $l2->id, 'quantity' => 2]]))->assertOk()->json();
        $ent = 'ENT-' . substr($order->order_number, 4) . '-1';
        $this->assertSame($ent, $res['number']);
        $this->assertSame('parcialmente_entregado', $res['status']);
        $this->assertSame(2, SalesOrderDelivery::where('delivery_number', $ent)->count());
        $this->assertSame([$qro->id], SalesOrderDelivery::pluck('warehouse_id')->map(fn ($x) => (int) $x)->unique()->values()->all());

        // Segunda parcialidad completa ⇒ Entregada.
        $res = $this->postJson($url, $body([['item_id' => $l1->id, 'quantity' => 1], ['item_id' => $l2->id, 'quantity' => 1]]))->assertOk()->json();
        $this->assertStringEndsWith('-2', $res['number']);
        $this->assertSame('entregado', $order->fresh()->status);
        $page = OrderObjectPage::build($order->fresh(), ['user' => $admin]);
        $this->assertSame(2, $page['deliveries']['count']);
        $this->assertSame('Flujo completo', $page['flow']['note']);
        // La OC sigue sin recibirse en Compras: v2 lo dice tal cual y sugiere aceptarla allá.
        $this->assertSame('Sin recepción · requisición entregada', $page['flow']['cards'][2]['st']);
        $this->assertStringContainsString('Compras', $page['flow']['cards'][2]['tip']);
        $this->assertSame('Sin recepción · requisición entregada', $page['purchase']['rows'][0]['status_label']);
        // Aceptada en Compras (= recepción con entrada al inventario) ⇒ Recibida.
        $po->forceFill(['status' => 'accepted'])->save();
        $page = OrderObjectPage::build($order->fresh(), ['user' => $admin]);
        $this->assertSame(['Recibida', 'ok'], [$page['flow']['cards'][2]['st'], $page['flow']['cards'][2]['tone']]);

        // Lista: columna «Orden de compra» con el folio de la OC.
        $row = collect($this->getJson(route('admin.orders-v2.data'))->assertOk()->json('rows'))->firstWhere('id', $order->id);
        $this->assertSame(['id' => $po->id, 'number' => 'OC-2026-0001', 'count' => 1], $row['purchase_order']);
        $this->assertSame('Entregada', $row['status_label']);
    }
}
