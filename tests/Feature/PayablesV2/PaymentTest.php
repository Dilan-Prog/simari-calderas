<?php

namespace Tests\Feature\PayablesV2;

use App\Models\DocumentLink;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Cuentas por pagar v2 · «Registrar pago · CXP-…»: pago saliente aplicado a la cuenta, con los mensajes del diseño. */
class PaymentTest extends TestCase
{
    use RefreshDatabase, PayablesV2FichaHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enablePayablesV2();
    }

    public function test_registrar_pago_applies_and_updates_balance(): void
    {
        $admin = $this->admin();
        $s = $this->supplier();
        $doc = $this->payable($s);
        $m = $this->method();

        $r = $this->actingAs($admin)->postJson(route('admin.payables-v2.payments.store', $doc), [
            'payment_date' => now()->toDateString(), 'amount' => '400', 'payment_method_id' => $m->id,
            'account' => 'BBVA ·· 4821', 'reference' => 'SPEI 99812',
        ])->assertCreated();

        $doc->refresh();
        $this->assertSame(400.0, (float) $doc->paid_amount);
        $this->assertSame(760.0, (float) $doc->balance);
        $this->assertSame('parcial', $doc->status);
        $pay = Payment::findOrFail($r->json('payment.id'));
        $this->assertSame('out', $pay->direction);
        $this->assertSame($s->id, $pay->supplier_id);
        $this->assertSame('aplicado', $pay->status);
        $this->assertSame('Cuenta / banco: BBVA ·· 4821', $pay->notes);
        $this->assertSame('Pago ' . $pay->number . ' por $400.00 aplicado a ' . $doc->number . ' · saldo $760.00 · Parcial', $r->json('message'));
        $this->assertTrue(DocumentLink::where(['from_type' => 'payable', 'from_id' => $doc->id, 'to_type' => 'payment', 'to_id' => $pay->id])->exists());

        // La ficha lo muestra en Pagos aplicados, flujo e historial.
        $html = $this->get(route('admin.payables-v2.show', $doc))->getContent();
        $this->assertStringContainsString($pay->number, $html);
        $this->assertStringContainsString('Transferencia SPEI · SPEI 99812', $html);
        $this->assertStringContainsString('Total pagado', $html);
        $this->assertStringContainsString('Se aplicó el pago ' . $pay->number . ' por $400.00', $html);

        // Saldo completo → Pagada; después ya no admite pagos.
        $this->postJson(route('admin.payables-v2.payments.store', $doc), [
            'payment_date' => now()->toDateString(), 'amount' => '760', 'payment_method_id' => $m->id, 'account' => 'BBVA ·· 4821',
            'proof' => UploadedFile::fake()->create('comprobante.pdf', 20, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('payable.status', 'pagada');
        $this->assertNotNull(Payment::latest('id')->first()->proof_path);
        $this->postJson(route('admin.payables-v2.payments.store', $doc), ['payment_date' => now()->toDateString(), 'amount' => '1'])
            ->assertStatus(422)->assertJsonPath('message', $doc->number . ' no tiene saldo pendiente');
    }

    public function test_registrar_pago_validation_messages(): void
    {
        $s = $this->supplier();
        $doc = $this->payable($s);
        $this->method();

        $r = $this->actingAs($this->admin())->postJson(route('admin.payables-v2.payments.store', $doc), [
            'payment_date' => '', 'amount' => '', 'payment_method_id' => '', 'account' => '',
            'proof' => UploadedFile::fake()->create('virus.exe', 5),
        ])->assertStatus(422);
        $this->assertSame('La fecha del pago es obligatoria.', $r->json('errors.payment_date.0'));
        $this->assertSame('El monto es obligatorio.', $r->json('errors.amount.0'));
        $this->assertSame('Elige el método de pago (F4).', $r->json('errors.payment_method_id.0'));
        $this->assertSame('Elige la cuenta o banco (F4).', $r->json('errors.account.0'));
        $this->assertSame('«virus.exe»: tipo no permitido. Usa PDF, JPG, PNG, XML.', $r->json('errors.proof.0'));

        $r = $this->postJson(route('admin.payables-v2.payments.store', $doc), [
            'payment_date' => now()->addDay()->toDateString(), 'amount' => '5000',
        ])->assertStatus(422);
        $this->assertStringStartsWith('La fecha del pago no puede ser posterior a hoy', $r->json('errors.payment_date.0'));
        $this->assertSame('El monto no puede ser mayor al saldo ($1,160.00).', $r->json('errors.amount.0'));

        $r = $this->postJson(route('admin.payables-v2.payments.store', $doc), ['payment_date' => now()->toDateString(), 'amount' => 'abc'])->assertStatus(422);
        $this->assertSame('Monto: «abc» no es un número.', $r->json('errors.amount.0'));
        $r = $this->postJson(route('admin.payables-v2.payments.store', $doc), ['payment_date' => now()->toDateString(), 'amount' => '0'])->assertStatus(422);
        $this->assertSame('El monto debe ser mayor a 0.', $r->json('errors.amount.0'));
        $this->assertSame(0, Payment::count());
    }

    public function test_cancelled_payable_rejects_payments(): void
    {
        $s = $this->supplier();
        $doc = $this->payable($s);
        $doc->update(['status' => 'cancelada', 'balance' => 0]);
        $this->actingAs($this->admin())->postJson(route('admin.payables-v2.payments.store', $doc), ['payment_date' => now()->toDateString(), 'amount' => '10'])
            ->assertStatus(422)->assertJsonPath('message', $doc->number . ' está cancelada: no admite pagos');
    }

    public function test_registrar_pago_needs_payments_create(): void
    {
        $s = $this->supplier();
        $doc = $this->payable($s);
        $u = $this->userWithPerms([['payables', 'view'], ['payables-v2', 'view'], ['payables', 'edit']]);
        $this->actingAs($u)->postJson(route('admin.payables-v2.payments.store', $doc), ['payment_date' => now()->toDateString(), 'amount' => '10'])->assertForbidden();

        $u2 = $this->userWithPerms([['payables', 'view'], ['payables-v2', 'view'], ['payments', 'create']], 'Pagos');
        $html = $this->actingAs($u2)->get(route('admin.payables-v2.show', $doc))->getContent();
        $this->assertStringContainsString('data-sap-action="pay"', $html);
        $this->actingAs($u2)->postJson(route('admin.payables-v2.payments.store', $doc), ['payment_date' => now()->toDateString(), 'amount' => '10'])->assertCreated();
    }
}
