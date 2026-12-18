<?php

namespace Tests\Feature\PaymentsV2;

use App\Models\Payment;
use App\Models\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Vista general: filas, filtros del diseño, filtro por columna, indicadores y acciones en lote. */
class ListTest extends TestCase
{
    use RefreshDatabase;
    use PaymentsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enablePaymentsV2();
    }

    public function test_filas_con_columnas_del_diseno_y_filtros(): void
    {
        $admin = $this->adminUser();
        $c = $this->customer('Textiles del Bajío');
        $s = $this->supplier('Aceros del Centro SA');
        $m = PaymentMethod::create(['name' => 'SPEI QA']);
        $r = $this->receivable($c);
        $in = $this->incoming($c, 1160, [['id' => $r->id, 'amount' => 1160]], ['payment_method_id' => $m->id, 'reference' => 'SPEI-778']);
        $out = $this->outgoing($s, 500, [], ['currency' => 'USD', 'exchange_rate' => 17.5]);
        $old = $this->outgoing($s, 80, [], ['payment_date' => now()->startOfMonth()->subMonths(3)->toDateString()]);

        $all = $this->dataJson($admin);
        $this->assertSame(3, $all['total']);
        $row = collect($all['rows'])->firstWhere('id', $in->id);
        $this->assertSame('Cobro', $row['direction_label']);
        $this->assertSame('Textiles del Bajío', $row['party']);
        $this->assertSame('SPEI QA · SPEI-778', $row['method_ref']);
        $this->assertSame('aplicado', $row['status']);
        $this->assertEquals(0, $row['unapplied']);
        $this->assertTrue($row['can_reconcile']);
        $o = collect($all['rows'])->firstWhere('id', $out->id);
        $this->assertSame('Pago a proveedor', $o['direction_label']);
        $this->assertEquals(500, $o['unapplied']);
        $this->assertEquals(8750, $o['amount_mxn']);
        $this->assertTrue($o['deletable']);

        $this->assertSame([$in->number], $this->numbers($this->dataJson($admin, ['dir' => 'in'])));
        $this->assertEqualsCanonicalizing([$out->number, $old->number], $this->numbers($this->dataJson($admin, ['st' => 'pendiente'])));
        $this->assertSame([$out->number], $this->numbers($this->dataJson($admin, ['cur' => 'USD'])));
        $this->assertSame([$in->number], $this->numbers($this->dataJson($admin, ['method' => (string) $m->id])));
        $this->assertSame([$old->number], $this->numbers($this->dataJson($admin, ['mon' => 'prev'])));
        $this->assertSame([$in->number], $this->numbers($this->dataJson($admin, ['q' => 'SPEI-778'])));
        $this->assertSame([$in->number], $this->numbers($this->dataJson($admin, ['q' => 'Bajío'])));
        $this->assertSame([$in->number], $this->numbers($this->dataJson($admin, ['cf' => ['party' => 'Textiles']])));
        $this->assertSame([$out->number, $old->number], $this->numbers($this->dataJson($admin, ['cf' => ['direction' => 'out'], 'sort_col' => 'amount', 'sort_dir' => 'desc'])));
    }

    public function test_indicadores_del_mes_en_mxn_equivalente_sin_cancelados(): void
    {
        $admin = $this->adminUser();
        $c = $this->customer();
        $s = $this->supplier();
        $this->incoming($c, 1000);
        $this->incoming($c, 100, [], ['currency' => 'USD', 'exchange_rate' => 20]);
        $x = $this->incoming($c, 999);
        $this->fin()->cancelPayment($x);
        $this->outgoing($s, 300);
        $k = collect($this->dataJson($admin)['kpis'])->keyBy('key');
        $this->assertEquals(3000, $k['cobrado']['amount']);
        $this->assertSame(['dir' => 'in', 'mon' => 'este'], $k['cobrado']['filter']);
        $this->assertEquals(300, $k['pagado']['amount']);
        $this->assertSame('3', $k['sinaplicar']['value']);
        $this->assertSame('0', $k['porconciliar']['value']);
    }

    public function test_lote_conciliar_quitar_y_cancelar_con_reglas_de_finanzas(): void
    {
        $admin = $this->adminUser();
        $s = $this->supplier();
        $d1 = $this->payable($s);
        $d2 = $this->payable($s);
        $a = $this->outgoing($s, 1160, [['id' => $d1->id, 'amount' => 1160]]);
        $b = $this->outgoing($s, 500, [['id' => $d2->id, 'amount' => 500]]);
        $pend = $this->outgoing($s, 50);

        $r = $this->actingAs($admin)->postJson(route('admin.payments-v2.bulk'), ['action' => 'conciliar', 'ids' => [$a->id, $b->id, $pend->id]])->assertOk()->json();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $r['done']);
        $this->assertSame('Solo se concilian pagos aplicados.', $r['skipped'][0]['reason']);
        $this->assertSame('conciliado', $a->fresh()->status);

        $this->actingAs($admin)->postJson(route('admin.payments-v2.bulk'), ['action' => 'desconciliar', 'ids' => [$b->id]])->assertOk();
        $this->assertSame('aplicado', $b->fresh()->status);

        // Cancelar: el conciliado primero se desconcilia; los documentos recuperan su saldo.
        $r = $this->actingAs($admin)->postJson(route('admin.payments-v2.bulk'), ['action' => 'cancelar', 'ids' => [$a->id, $b->id]])->assertOk()->json();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $r['done']);
        $this->assertSame('cancelado', $a->fresh()->status);
        $this->assertEquals(1160, (float) $d1->fresh()->balance);
        $this->assertEquals(1160, (float) $d2->fresh()->balance);
        $this->assertSame(0, Payment::find($a->id)->applications()->count());
    }

    public function test_config_de_la_pagina_trae_variantes_y_filtros_del_diseno(): void
    {
        $html = $this->actingAs($this->adminUser())->get(route('admin.payments-v2.index'))->assertOk()->getContent();
        foreach (['Recibidos', 'Emitidos', 'Por conciliar', 'Sin aplicar', 'Buscar por folio, referencia, cliente o proveedor…', 'Cobros (recibidos)', 'Pagos a proveedor (emitidos)', 'Mes anterior'] as $t) {
            $this->assertStringContainsString($t, html_entity_decode($html), $t);
        }
    }
}
