<?php

namespace Tests\Feature\PayablesV2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Endpoint de datos de la hoja: filtros (M.filters), variantes (M.variants), indicadores (M.kpis), fila vencida y orden. */
class ListDataTest extends TestCase
{
    use RefreshDatabase;
    use ListPayablesHelpers;

    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enablePayablesV2();
        $this->admin = $this->adminUser();
    }

    /** Escenario: pendiente al día, parcial que vence en 5 días, vencida (cron sin correr), pagada, cancelada, USD +90. */
    private function seedDocs(): array
    {
        $a = $this->supplier('Químicos Industriales del Norte SA de CV');
        $b = $this->supplier('Thermal Controls Supply Inc.');

        return [
            'pend' => $this->payable($a, ['number' => 'CXP-2026-0001', 'total' => 1000], 40),
            'parc' => $this->payable($a, ['number' => 'CXP-2026-0002', 'total' => 2000, 'paid_amount' => 500, 'status' => 'parcial'], 5),
            'venc' => $this->payable($a, ['number' => 'CXP-2026-0003', 'total' => 3000], -10),        // estatus guardado «pendiente»
            'pag' => $this->payable($b, ['number' => 'CXP-2026-0004', 'total' => 400, 'paid_amount' => 400, 'balance' => 0, 'status' => 'pagada'], -20),
            'canc' => $this->payable($b, ['number' => 'CXP-2026-0005', 'total' => 700, 'balance' => 0, 'status' => 'cancelada'], 10),
            'usd' => $this->payable($b, ['number' => 'CXP-2026-0006', 'total' => 100, 'currency' => 'USD', 'exchange_rate' => 18, 'status' => 'vencida', 'supplier_invoice' => 'INV-20931'], -120),
            'a' => $a, 'b' => $b,
        ];
    }

    public function test_filas_con_forma_del_diseno_y_fila_vencida(): void
    {
        $d = $this->seedDocs();
        $json = $this->dataJson($this->admin, ['per_page' => 50]);
        $this->assertSame(6, $json['total']);
        $rows = collect($json['rows'])->keyBy('number');

        $v = $rows['CXP-2026-0003'];
        $this->assertSame('vencida', $v['status']);                // estatus efectivo
        $this->assertSame('Vencida', $v['status_label']);
        $this->assertTrue($v['late']);
        $this->assertSame('Vencida hace 10 d', $v['plazo']);
        $this->assertSame('d30', $v['age']);
        $this->assertSame('1-30 días', $v['age_label']);
        $this->assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4}$#', $v['due_date']);   // DD/MM/AAAA

        $this->assertFalse($rows['CXP-2026-0001']['late']);
        $this->assertSame('Faltan 40 d', $rows['CXP-2026-0001']['plazo']);
        $this->assertSame('Vigente', $rows['CXP-2026-0001']['age_label']);
        $this->assertSame('warn', $rows['CXP-2026-0002']['plazo_tone']);
        $this->assertFalse($rows['CXP-2026-0004']['late']);           // pagada: sin saldo
        $this->assertSame('—', $rows['CXP-2026-0004']['plazo']);
        $this->assertFalse($rows['CXP-2026-0005']['cancellable']);
        $this->assertTrue($rows['CXP-2026-0006']['late']);
        $this->assertSame('d90p', $rows['CXP-2026-0006']['age']);
        $this->assertSame(1800.0, (float) $rows['CXP-2026-0006']['balance_mxn']);

        // Vista estándar: vencidas primero.
        $this->assertSame('vencida', $json['rows'][0]['status']);
        $this->assertSame('vencida', $json['rows'][1]['status']);
    }

    public function test_filtros_del_diseno(): void
    {
        $d = $this->seedDocs();
        $u = $this->admin;
        $this->assertEqualsCanonicalizing(['CXP-2026-0003', 'CXP-2026-0006'], $this->numbers($this->dataJson($u, ['st' => 'vencida'])));
        $this->assertSame(['CXP-2026-0001'], $this->numbers($this->dataJson($u, ['st' => 'pendiente'])));
        $this->assertEqualsCanonicalizing(['CXP-2026-0001', 'CXP-2026-0002', 'CXP-2026-0003', 'CXP-2026-0006'], $this->numbers($this->dataJson($u, ['open' => 'si'])));
        $this->assertEqualsCanonicalizing(['CXP-2026-0004', 'CXP-2026-0005'], $this->numbers($this->dataJson($u, ['open' => 'no'])));
        $this->assertSame(['CXP-2026-0006'], $this->numbers($this->dataJson($u, ['cur' => 'USD'])));
        $this->assertEqualsCanonicalizing(['CXP-2026-0004', 'CXP-2026-0005', 'CXP-2026-0006'], $this->numbers($this->dataJson($u, ['sup' => $d['b']->id])));
        $this->assertSame(['CXP-2026-0002'], $this->numbers($this->dataJson($u, ['due' => '30'])));
        $this->assertSame(['CXP-2026-0001'], $this->numbers($this->dataJson($u, ['due' => 'mas'])));
        $this->assertEqualsCanonicalizing(['CXP-2026-0003', 'CXP-2026-0006'], $this->numbers($this->dataJson($u, ['due' => 'vencida'])));
        $this->assertEqualsCanonicalizing(['CXP-2026-0004', 'CXP-2026-0005'], $this->numbers($this->dataJson($u, ['due' => 'cerrada'])));
        $this->assertSame(['CXP-2026-0006'], $this->numbers($this->dataJson($u, ['age' => 'd90p'])));
        $this->assertSame(['CXP-2026-0003'], $this->numbers($this->dataJson($u, ['age' => 'd30'])));
        $this->assertEqualsCanonicalizing(['CXP-2026-0001', 'CXP-2026-0002'], $this->numbers($this->dataJson($u, ['age' => 'current'])));
        // Búsqueda: folio, proveedor y factura del proveedor.
        $this->assertSame(['CXP-2026-0006'], $this->numbers($this->dataJson($u, ['q' => 'INV-209'])));
        $this->assertCount(3, $this->dataJson($u, ['q' => 'Thermal'])['rows']);
        $this->assertSame(['CXP-2026-0002'], $this->numbers($this->dataJson($u, ['q' => '0002'])));
        // Filtro por columna (barra ALV).
        $this->assertSame(['CXP-2026-0005'], $this->numbers($this->dataJson($u, ['cf' => ['status' => 'cancelada']])));
        $this->assertCount(3, $this->dataJson($u, ['cf' => ['supplier' => 'Químicos']])['rows']);
    }

    public function test_busqueda_y_columna_por_orden_de_compra(): void
    {
        $s = $this->supplier();
        $po = $this->purchaseOrder($s, 'OC-2026-0179');
        $this->payable($s, ['number' => 'CXP-2026-0088', 'purchase_order_id' => $po->id]);
        $this->payable($s, ['number' => 'CXP-2026-0089']);
        $json = $this->dataJson($this->admin, ['q' => 'OC-2026-0179']);
        $this->assertSame(['CXP-2026-0088'], $this->numbers($json));
        $this->assertSame('OC-2026-0179', $json['rows'][0]['po_number']);
        $this->assertSame(['CXP-2026-0088'], $this->numbers($this->dataJson($this->admin, ['cf' => ['po_number' => '0179']])));
    }

    public function test_variantes_e_indicadores_con_valores_reales_en_mxn(): void
    {
        $this->seedDocs();
        $res = $this->actingAs($this->admin)->get(route('admin.payables-v2.index'))->assertOk();
        $config = $res->viewData('config');
        $this->assertSame(['Todas', 'Abiertas', 'Vencidas', 'Pagadas', 'Por pagar en 30 días'], array_column($config['variants'], 'name'));
        $this->assertSame(['payables-v2'], [$config['gridKey']]);
        $this->assertSame(['FOLIO', 'PROVEEDOR', 'FACTURA PROV.', 'ORDEN DE COMPRA', 'EMISIÓN', 'VENCIMIENTO', 'PLAZO', 'TOTAL', 'PAGADO', 'SALDO', 'ANTIGÜEDAD', 'ESTATUS'],
            array_map(fn ($c) => mb_strtoupper($c['label']), $config['columns']));
        $hidden = collect($config['columns'])->where('visible', false)->pluck('key')->all();
        $this->assertSame(['supplier_invoice', 'po_number'], $hidden);

        $kpis = collect($this->dataJson($this->admin)['kpis'])->keyBy('key');
        // Por pagar: 1000 + 1500 + 3000 + 100×18 = 7300 (4 abiertos con saldo).
        $this->assertSame(7300.0, (float) $kpis['porpagar']['amount']);
        $this->assertSame('$7,300', $kpis['porpagar']['value']);
        $this->assertSame('4 documentos abiertos', $kpis['porpagar']['desc']);
        $this->assertSame(['open' => 'si'], $kpis['porpagar']['filter']);
        $this->assertSame(4800.0, (float) $kpis['vencido']['amount']);
        $this->assertSame('2 documentos', $kpis['vencido']['desc']);
        $this->assertSame(['st' => 'vencida'], $kpis['vencido']['filter']);
        $this->assertSame(1500.0, (float) $kpis['flujo30']['amount']);
        $this->assertSame(['due' => '30'], $kpis['flujo30']['filter']);
        $this->assertSame(1800.0, (float) $kpis['mas90']['amount']);
        $this->assertSame(['age' => 'd90p'], $kpis['mas90']['filter']);

        // Cada indicador filtra lo mismo que cuenta (filtro de su chip).
        foreach (['vencido' => 2, 'flujo30' => 1, 'mas90' => 1] as $k => $n) {
            $this->assertSame($n, $this->dataJson($this->admin, $kpis[$k]['filter'])['total'], $k);
        }
        // Saldo filtrado en MXN equivalente del pie.
        $this->assertSame(4800.0, (float) $this->dataJson($this->admin, ['st' => 'vencida'])['totals']['balance_mxn']);
    }

    public function test_orden_y_paginacion(): void
    {
        $this->seedDocs();
        $j = $this->dataJson($this->admin, ['sort_col' => 'number', 'sort_dir' => 'desc', 'per_page' => 2, 'page' => 2]);
        $this->assertSame(['CXP-2026-0004', 'CXP-2026-0003'], $this->numbers($j));
        $this->assertSame(3, $j['last_page']);
        $j = $this->dataJson($this->admin, ['sort_col' => 'balance', 'sort_dir' => 'desc', 'per_page' => 1]);
        $this->assertSame(['CXP-2026-0003'], $this->numbers($j));
    }
}
