<?php

namespace Tests\Feature\PaymentsV2;

use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Panel Exportar (columnas del diseño, CSV) y diálogo Eliminar (modo cancelar / eliminar definitivo). */
class ExportDeleteTest extends TestCase
{
    use RefreshDatabase;
    use PaymentsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enablePaymentsV2();
    }

    public function test_columnas_y_formatos_del_panel(): void
    {
        $this->incoming($this->customer(), 10);
        $j = $this->actingAs($this->adminUser())->getJson(route('admin.payments-v2.export.columns', ['filters' => ['dir' => 'out']]))->assertOk()->json();
        $this->assertSame(['pago', 'importes', 'conciliacion'], array_column($j['groups'], 'id'));
        $this->assertSame(['Folio', 'Tipo', 'Contraparte', 'Fecha', 'Método', 'Referencia', 'Estatus', 'Monto', 'Moneda', 'T. cambio', 'Aplicado', 'Conciliado'], array_column($j['columns'], 'label'));
        $this->assertSame(['xlsx', 'csv'], array_column($j['formats'], 'id'));
        $this->assertSame(1, $j['counts']['all']);
        $this->assertSame(0, $j['counts']['filtered']);
    }

    public function test_csv_de_los_seleccionados_con_las_columnas_elegidas(): void
    {
        $c = $this->customer('Textiles del Bajío');
        $a = $this->incoming($c, 1500);
        $this->incoming($c, 20);
        $res = $this->actingAs($this->adminUser())->get(route('admin.payments-v2.export', [
            'scope' => 'seleccionados', 'format' => 'csv', 'ids' => (string) $a->id, 'columns' => ['folio', 'tipo', 'contraparte', 'monto'],
        ]))->assertOk();
        $csv = file_get_contents($res->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('"Folio","Tipo","Contraparte","Monto"', $csv);
        $this->assertStringContainsString('"' . $a->number . '","Cobro","Textiles del Bajío","1500"', $csv);
        $this->assertSame(2, substr_count(trim($csv), "\n") + 1, $csv);
    }

    public function test_eliminar_pendiente_definitivo_y_aplicado_se_cancela(): void
    {
        $admin = $this->adminUser();
        $s = $this->supplier();
        $doc = $this->payable($s);
        $applied = $this->outgoing($s, 400, [['id' => $doc->id, 'amount' => 400]]);
        $this->fin()->reconcile($applied);
        $pend = $this->outgoing($s, 30);

        $deps = $this->actingAs($admin)->postJson(route('admin.payments-v2.delete.dependencies'), ['ids' => [$applied->id, $pend->id]])->assertOk()->json('items');
        $byId = collect($deps)->keyBy('id');
        $this->assertSame('cancelar', $byId[$applied->id]['mode']);
        $this->assertSame(['apps', 'rec', 'final'], array_column($byId[$applied->id]['warnings'], 'key'));
        $this->assertStringContainsString($doc->number, $byId[$applied->id]['warnings'][0]['label']);
        $this->assertSame('eliminar', $byId[$pend->id]['mode']);

        $r = $this->actingAs($admin)->deleteJson(route('admin.payments-v2.delete.destroy'), ['ids' => [$applied->id, $pend->id]])->assertOk()->json();
        $this->assertSame([$pend->id], $r['deleted']);
        $this->assertSame([$applied->id], $r['cancelled']);
        $this->assertNull(Payment::find($pend->id));
        $this->assertSame('cancelado', $applied->fresh()->status);
        $this->assertEquals(1160, (float) $doc->fresh()->balance);

        // Ya cancelado: ahora sí se elimina definitivamente.
        $this->assertSame('eliminar', $this->actingAs($admin)->postJson(route('admin.payments-v2.delete.dependencies'), ['ids' => [$applied->id]])->json('items.0.mode'));
        $this->actingAs($admin)->deleteJson(route('admin.payments-v2.delete.destroy'), ['ids' => [$applied->id]])->assertOk()->assertJsonPath('deleted', [$applied->id]);
    }
}
