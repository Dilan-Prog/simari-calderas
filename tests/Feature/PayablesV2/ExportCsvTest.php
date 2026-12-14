<?php

namespace Tests\Feature\PayablesV2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Exportar (M.exportar): solo CSV, grupos Documento / Importes, alcance Todas / Filtradas / Seleccionadas. */
class ExportCsvTest extends TestCase
{
    use RefreshDatabase;
    use ListPayablesHelpers;

    private function csv($response): array
    {
        $body = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $lines = array_values(array_filter(preg_split('/\r?\n/', substr($body, 3))));

        return array_map('str_getcsv', $lines);
    }

    public function test_catalogo_de_columnas_y_conteos(): void
    {
        $this->enablePayablesV2();
        $s = $this->supplier();
        $this->payable($s);
        $this->payable($s, ['status' => 'pagada', 'paid_amount' => 1160, 'balance' => 0]);
        $j = $this->actingAs($this->adminUser())->getJson(route('admin.payables-v2.export.columns', ['filters' => ['st' => 'pagada']]))->assertOk()->json();

        $this->assertSame(['Documento', 'Importes'], array_column($j['groups'], 'label'));
        $this->assertSame(['Folio', 'Proveedor', 'Emisión', 'Vencimiento', 'Días crédito', 'Estatus', 'Moneda', 'T. cambio', 'Total', 'Pagado', 'Saldo'], array_column($j['columns'], 'label'));
        $this->assertSame(['csv'], array_column($j['formats'], 'id'));
        $this->assertSame(2, $j['counts']['all']);
        $this->assertSame(1, $j['counts']['filtered']);
    }

    public function test_csv_todas_filtradas_y_seleccionadas(): void
    {
        $this->enablePayablesV2();
        $admin = $this->adminUser();
        $s = $this->supplier('Fletes Rápidos del Bajío SA de CV');
        $a = $this->payable($s, ['number' => 'CXP-2026-0201', 'total' => 18560], 15);
        $b = $this->payable($s, ['number' => 'CXP-2026-0202', 'currency' => 'USD', 'exchange_rate' => 17.92], -3);

        $rows = $this->csv($this->actingAs($admin)->get(route('admin.payables-v2.export'))->assertOk());
        $this->assertSame(['Folio', 'Proveedor', 'Emisión', 'Vencimiento', 'Días crédito', 'Estatus', 'Moneda', 'T. cambio', 'Total', 'Pagado', 'Saldo'], $rows[0]);
        $this->assertCount(3, $rows);
        $byNum = collect(array_slice($rows, 1))->keyBy(0);
        $this->assertSame('Vencida', $byNum['CXP-2026-0202'][5]);
        $this->assertSame('17.9200', $byNum['CXP-2026-0202'][7]);
        $this->assertSame('18560.00', $byNum['CXP-2026-0201'][8]);
        $this->assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4}$#', $byNum['CXP-2026-0201'][2]);

        $res = $this->actingAs($admin)->get(route('admin.payables-v2.export', ['scope' => 'filtrados', 'filters' => ['cur' => 'USD'], 'columns' => ['folio', 'saldo'], 'filename' => 'mis cxp']));
        $this->assertStringContainsString('mis_cxp.csv', $res->headers->get('Content-Disposition'));
        $rows = $this->csv($res);
        $this->assertSame([['Folio', 'Saldo'], ['CXP-2026-0202', '1160.00']], $rows);

        $rows = $this->csv($this->actingAs($admin)->get(route('admin.payables-v2.export', ['scope' => 'seleccionados', 'ids' => (string) $a->id, 'columns' => ['folio']])));
        $this->assertSame([['Folio'], ['CXP-2026-0201']], $rows);
    }

    public function test_errores(): void
    {
        $this->enablePayablesV2();
        $admin = $this->adminUser();
        $this->actingAs($admin)->getJson(route('admin.payables-v2.export', ['scope' => 'seleccionados']))->assertStatus(422);
        $this->actingAs($admin)->getJson(route('admin.payables-v2.export', ['format' => 'xlsx']))->assertStatus(422);
        $this->actingAs($admin)->getJson(route('admin.payables-v2.export', ['columns' => ['nada']]))->assertStatus(422);
    }
}
