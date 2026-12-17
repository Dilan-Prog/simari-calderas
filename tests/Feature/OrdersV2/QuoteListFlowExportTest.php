<?php

namespace Tests\Feature\OrdersV2;

use App\Models\CustomerAddress;
use App\Models\PurchaseOrder;
use App\Models\Quote;
use App\Models\SalesOrderDelivery;
use App\Models\Supplier;
use App\Services\SalesOrderService;
use App\Support\SapDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cotizaciones v2 · Vista general: panel lateral «Flujo de documentos» de la fila activa
 * (Cotización → Requisición → OC → Entrega → Factura/CxC) y «Exportar» (Excel/CSV, filtradas o seleccionadas).
 */
class QuoteListFlowExportTest extends TestCase
{
    use RefreshDatabase;
    use OrdersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableOrdersV2();
        $this->enableQuotesV2();
    }

    public function test_la_vista_general_trae_el_panel_de_flujo_y_exportar(): void
    {
        $admin = $this->makeAdmin();
        $html = $this->actingAs($admin)->get(route('admin.quotes-v2.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-flow aria-label="Flujo de documentos', $html);
        $this->assertStringContainsString('data-sap-action="flow"', $html);
        $this->assertMatchesRegularExpression('/data-sap-action="export"[^>]*data-sap-menu="[^"]*xlsx[^"]*csv/', $html);
        $this->assertStringContainsString('cotizaciones-v2\/__ID__\/flujo', $html);
        $this->assertStringContainsString('cotizaciones-v2\/exportar', $html);
    }

    public function test_flujo_de_una_cotizacion_sin_documentos_siguientes(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['status' => 'sent'], $admin);

        $d = $this->actingAs($admin)->getJson(route('admin.quotes-v2.flow', $q))->assertOk()->json();
        $this->assertSame(['quote', 'order', 'po', 'delivery', 'receivable'], array_column($d['steps'], 'key'));
        $this->assertSame($q->quote_number, $d['steps'][0]['nodes'][0]['number']);
        $this->assertTrue($d['steps'][0]['nodes'][0]['current']);
        $this->assertSame(route('admin.quotes-v2.show', $q), $d['steps'][0]['nodes'][0]['url']);
        $this->assertSame([], $d['steps'][1]['nodes']);
        $this->assertSame('Se genera al aceptar', $d['steps'][1]['empty']);
    }

    public function test_flujo_completo_con_ligas_a_requisicion_oc_entregas_y_cxc(): void
    {
        $admin = $this->makeAdmin();
        [$quote] = $this->acceptedQuote($admin);
        CustomerAddress::create(['customer_id' => $quote->customer_id, 'country' => 'MX', 'address_line1' => 'Blvd. 200',
            'city' => 'León', 'state' => 'Guanajuato', 'postal_code' => '37000', 'is_default' => true]);
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote);
        $order->update(['status' => 'aprobado']);

        $supplier = Supplier::create(['company_name' => 'Proveedor Uno', 'status' => 'active']);
        PurchaseOrder::create(['po_number' => 'OC-2026-0007', 'supplier_id' => $supplier->id, 'created_by_user_id' => $admin->id, 'sales_order_id' => $order->id,
            'status' => 'pending', 'order_date' => '2026-12-14', 'subtotal' => 0, 'tax' => 0, 'total' => 0, 'currency' => 'MXN']);
        $item = $order->items()->first();
        SalesOrderDelivery::create(['sales_order_item_id' => $item->id, 'quantity' => 1, 'delivered_on' => '2026-12-15', 'delivery_number' => 'ENT-TEST-1']);
        $this->postJson(route('admin.orders-v2.actions.receivable', $order), ['credit_days' => 30])->assertOk();

        $d = $this->getJson(route('admin.quotes-v2.flow', $quote))->assertOk()->json();
        $steps = collect($d['steps'])->keyBy('key');

        $req = $steps['order']['nodes'][0];
        $this->assertSame($order->order_number, $req['number']);
        $this->assertSame('Aprobada', $req['status']);
        $this->assertSame(route('admin.orders-v2.show', $order), $req['url']);

        $this->assertSame('OC-2026-0007', $steps['po']['nodes'][0]['number']);
        $this->assertSame('Pendiente (proveedor)', $steps['po']['nodes'][0]['status']);
        $this->assertSame(route('admin.orders-v2.show', $order) . '?tab=ordenes', $steps['po']['nodes'][0]['url']);

        $ent = $steps['delivery']['nodes'][0];
        $this->assertSame('ENT-TEST-1', $ent['number']);
        $this->assertSame(route('admin.orders-v2.show', $order) . '?tab=entregas', $ent['url']);
        $this->assertStringStartsWith(SapDate::d('2026-12-15'), $ent['sub']);

        $cxc = $steps['receivable']['nodes'][0];
        $this->assertStringStartsWith('CXC-', $cxc['number']);
        $this->assertNotNull($cxc['url']);
        $this->assertSame('Sin factura', $cxc['sub']);
        $this->assertSame('Pendiente', $cxc['status']);
    }

    public function test_flujo_respeta_el_permiso_de_cotizaciones(): void
    {
        $q = $this->makeQuote([], $this->makeAdmin());
        $nobody = $this->userWith([]);
        $this->actingAs($nobody)->getJson(route('admin.quotes-v2.flow', $q))->assertForbidden();
        $this->actingAs($nobody)->getJson(route('admin.quotes-v2.export'))->assertForbidden();
    }

    public function test_exportar_excel_y_csv_con_columnas_visibles_filtradas_o_seleccionadas(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeQuote(['status' => 'sent', 'guest_name' => 'Ana Exporta', 'valid_until' => '2027-01-20'], $admin);
        $b = $this->makeQuote(['status' => 'draft', 'guest_name' => 'Beto Borrador'], $admin);
        $this->actingAs($admin);

        // Excel: todas las filtradas (status=sent) con las columnas pedidas.
        $res = $this->get(route('admin.quotes-v2.export', ['status' => 'sent', 'cols' => ['quote_number', 'guest_name']]))->assertOk();
        $this->assertStringContainsString('.xlsx', $res->headers->get('content-disposition'));

        // CSV: columnas en su orden, encabezados legibles, estado y fechas como en la hoja.
        $csv = $this->get(route('admin.quotes-v2.export', ['format' => 'csv', 'status' => 'sent', 'cols' => ['quote_number', 'guest_name', 'status', 'valid_until', 'nope']]))
            ->assertOk();
        $this->assertStringContainsString('cotizaciones_hoja_', $csv->headers->get('content-disposition'));
        $body = $this->csvBody($csv);
        $head = strtok(ltrim($body, "\u{FEFF}"), "\n");
        $this->assertSame(['Folio', 'Receptor', 'Estado', 'Válido hasta'], str_getcsv(trim($head)));
        $this->assertStringContainsString('En tratamiento', $body);
        $this->assertStringContainsString('Ana Exporta', $body);
        $this->assertStringContainsString('20/01/2027', $body);
        $this->assertStringNotContainsString('Beto Borrador', $body);

        // Seleccionadas: ids[] manda sobre los filtros.
        $sel = $this->csvBody($this->get(route('admin.quotes-v2.export', ['format' => 'csv', 'status' => 'sent', 'ids' => [$b->id], 'cols' => ['guest_name']]))->assertOk());
        $this->assertStringContainsString('Beto Borrador', $sel);
        $this->assertStringNotContainsString('Ana Exporta', $sel);
        $this->assertInstanceOf(Quote::class, $a);
    }

    private function csvBody($res): string
    {
        $file = $res->baseResponse->getFile();

        return file_get_contents($file->getPathname());
    }
}
