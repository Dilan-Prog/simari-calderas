<?php

namespace Tests\Feature\PayablesV2;

use App\Models\FinanceAttachment;
use App\Models\Payment;
use App\Models\PaymentApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Cuentas por pagar v2 · «Registrar pago» en lote desde la Vista general: un pago al proveedor aplicado a varias
 * cuentas del mismo proveedor, la más antigua primero, monto ≤ suma de saldos. Nunca abre la pantalla clásica.
 */
class BatchPaymentTest extends TestCase
{
    use RefreshDatabase, PayablesV2FichaHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enablePayablesV2();
    }

    public function test_un_pago_se_aplica_a_varias_cuentas_la_mas_antigua_primero(): void
    {
        $s = $this->supplier();
        $m = $this->method();
        // Orden de creación ≠ orden de antigüedad: se aplica por vencimiento.
        $new = $this->payable($s, ['issue_date' => now()->subDays(5)->toDateString(), 'credit_days' => 30]);   // vence en 25 días
        $old = $this->payable($s, ['issue_date' => now()->subDays(60)->toDateString(), 'credit_days' => 30]);  // venció hace 30
        $mid = $this->payable($s, ['issue_date' => now()->subDays(40)->toDateString(), 'credit_days' => 30]);  // venció hace 10

        $r = $this->actingAs($this->admin())->post(route('admin.payables-v2.payments.batch'), [
            'ids' => [$new->id, $old->id, $mid->id],
            'payment_date' => now()->toDateString(), 'amount' => '1500', 'payment_method_id' => $m->id, 'account' => 'BBVA ·· 4821',
            'reference' => 'SPEI 5512', 'proof' => UploadedFile::fake()->create('comprobante.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $pay = Payment::findOrFail($r->json('payment.id'));
        $this->assertSame('out', $pay->direction);
        $this->assertSame($s->id, $pay->supplier_id);
        $this->assertEquals(1500, (float) $pay->amount);
        $this->assertSame(1, Payment::count());

        $this->assertSame('pagada', $old->fresh()->status);           // 1,160 completos
        $this->assertEquals(820, (float) $mid->fresh()->balance);     // 340 del resto
        $this->assertEquals(1160, (float) $new->fresh()->balance);    // no le toca nada
        $this->assertSame([[$old->id, 1160.0], [$mid->id, 340.0]], PaymentApplication::where('payment_id', $pay->id)->orderBy('id')->get()
            ->map(fn ($a) => [(int) $a->applicable_id, (float) $a->amount_applied])->all());
        $this->assertSame([$old->number, $mid->number], array_column($r->json('applied'), 'number'));
        $this->assertSame('Pago ' . $pay->number . ' por $1,500.00 aplicado a 2 cuentas: ' . $old->number . ' $1,160.00 (Pagada), ' . $mid->number . ' $340.00 (Parcial)', $r->json('message'));

        // El comprobante queda en «Archivos» de cada cuenta que recibió parte del pago, ligado al pago.
        $this->assertSame([$old->id, $mid->id], FinanceAttachment::where('payment_id', $pay->id)->where('kind', 'comprobante')->orderBy('attachable_id')->pluck('attachable_id')->map(fn ($v) => (int) $v)->sort()->values()->all());
        foreach (FinanceAttachment::where('payment_id', $pay->id)->get() as $att) {
            $this->assertFileExists($att->absolutePath());
        }
    }

    public function test_monto_hasta_la_suma_de_saldos_y_proveedor_unico(): void
    {
        $s = $this->supplier();
        $other = $this->supplier('Bombas y Motores del Bajío SA de CV');
        $a = $this->payable($s);
        $b = $this->payable($s);
        $c = $this->payable($other);
        $admin = $this->admin();

        $r = $this->actingAs($admin)->postJson(route('admin.payables-v2.payments.batch'), [
            'ids' => [$a->id, $b->id], 'payment_date' => now()->toDateString(), 'amount' => '2320.01',
        ])->assertStatus(422);
        $this->assertSame('El monto no puede ser mayor a la suma de los saldos ($2,320.00).', $r->json('errors.amount.0'));

        $this->postJson(route('admin.payables-v2.payments.batch'), [
            'ids' => [$a->id, $c->id], 'payment_date' => now()->toDateString(), 'amount' => '100',
        ])->assertStatus(422)->assertJsonPath('message', 'Selecciona cuentas de un solo proveedor.');

        $usd = $this->payable($s, ['currency' => 'USD', 'exchange_rate' => 17]);
        $this->postJson(route('admin.payables-v2.payments.batch'), [
            'ids' => [$a->id, $usd->id], 'payment_date' => now()->toDateString(), 'amount' => '100',
        ])->assertStatus(422)->assertJsonPath('message', 'Las cuentas elegidas están en monedas distintas: registra un pago por moneda.');

        $b->update(['status' => 'cancelada', 'balance' => 0]);
        $this->postJson(route('admin.payables-v2.payments.batch'), [
            'ids' => [$a->id, $b->id], 'payment_date' => now()->toDateString(), 'amount' => '100',
        ])->assertStatus(422)->assertJsonPath('message', 'Sin saldo por pagar o canceladas: ' . $b->number . '. Quítalas de la selección.');

        $this->postJson(route('admin.payables-v2.payments.batch'), ['payment_date' => now()->toDateString(), 'amount' => '100'])
            ->assertStatus(422)->assertJsonPath('message', 'Elige las cuentas por pagar a las que se aplica el pago.');
        $this->assertSame(0, Payment::count());

        // Exactamente la suma: todas quedan pagadas.
        $d = $this->payable($s);
        $this->postJson(route('admin.payables-v2.payments.batch'), [
            'ids' => [$a->id, $d->id], 'payment_date' => now()->toDateString(), 'amount' => '2320',
        ])->assertCreated();
        $this->assertSame(['pagada', 'pagada'], [$a->fresh()->status, $d->fresh()->status]);
    }

    public function test_lote_exige_payments_create(): void
    {
        $s = $this->supplier();
        $a = $this->payable($s);
        $u = $this->userWithPerms([['payables', 'view'], ['payables-v2', 'view'], ['payables', 'edit']]);
        $this->actingAs($u)->postJson(route('admin.payables-v2.payments.batch'), ['ids' => [$a->id], 'payment_date' => now()->toDateString(), 'amount' => '10'])->assertForbidden();
    }

    public function test_la_vista_general_usa_el_dialogo_nuevo_y_no_la_pantalla_clasica(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.payables-v2.index'))->getContent();
        $this->assertStringContainsString('js/admin/sap/payables-payment.js', $html);
        $this->assertStringNotContainsString(route('admin.payments.create'), $html);
        preg_match('/<script type="application\/json" data-payables-config>(.*?)<\/script>/s', $html, $m);
        $cfg = json_decode($m[1] ?? '{}', true);
        $this->assertSame(route('admin.payables-v2.payments.batch'), $cfg['urls']['payBatch'] ?? null);
        $this->assertArrayNotHasKey('payment', $cfg['urls'] ?? []);
        $this->assertSame(now()->toDateString(), $cfg['pay']['today'] ?? null);

        $js = file_get_contents(public_path('js/admin/sap/payables-list.js'));
        $this->assertStringContainsString("'Selecciona cuentas de un solo proveedor'", $js);
        $this->assertStringContainsString('SAP.payablesPayment.open', $js);
        $this->assertStringNotContainsString('U.payment', $js);
        $ficha = file_get_contents(public_path('js/admin/sap/payables-ficha.js'));
        $this->assertStringContainsString('SAP.payablesPayment.open', $ficha);
    }
}
