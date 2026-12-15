<?php

namespace Tests\Feature\PaymentsV2;

use App\Models\FinanceAttachment;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Ficha Crear / Ver: validación del diseño, FIFO o montos, Aplicación, Conciliación y Comprobante. */
class FichaTest extends TestCase
{
    use RefreshDatabase;
    use PaymentsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enablePaymentsV2();
    }

    public function test_crear_con_prefill_desde_un_documento(): void
    {
        $c = $this->customer('Textiles del Bajío');
        $r = $this->receivable($c);
        $this->actingAs($this->adminUser())->get(route('admin.payments-v2.create', ['direction' => 'in', 'customer_id' => $c->id, 'doc' => $r->id]))
            ->assertOk()
            ->assertSee('COBRO DE CLIENTE · FIN4 · APLICACIÓN Y CONCILIACIÓN')
            ->assertSee('Distribuir automáticamente')
            ->assertSee('"prefillDoc":' . $r->id, false)
            ->assertSee('payments-ficha.js', false);
    }

    public function test_validacion_con_los_mensajes_del_diseno(): void
    {
        $r = $this->actingAs($this->adminUser())->postJson(route('admin.payments-v2.store'), [
            'direction' => 'out', 'supplier_id' => '', 'payment_date' => '', 'amount' => '0', 'currency' => 'USD', 'exchange_rate' => '',
            'reference' => str_repeat('x', 121), 'proof' => UploadedFile::fake()->create('a.docx', 10),
        ])->assertStatus(422)->json('errors');
        $this->assertSame('Selecciona un proveedor.', $r['supplier_id'][0]);
        $this->assertSame('La fecha de pago es obligatoria.', $r['payment_date'][0]);
        $this->assertSame('El monto del pago debe ser mayor a cero.', $r['amount'][0]);
        $this->assertSame('Captura el tipo de cambio para operar en USD.', $r['exchange_rate'][0]);
        $this->assertSame('La referencia admite hasta 120 caracteres.', $r['reference'][0]);
        $this->assertStringContainsString('no es JPG, PNG, WEBP ni PDF', $r['proof'][0]);
        $this->assertSame(0, Payment::count());
    }

    public function test_guardar_con_fifo_aplica_primero_el_vencimiento_mas_antiguo(): void
    {
        $s = $this->supplier();
        $older = $this->payable($s, ['issue_date' => now()->subDays(40)->toDateString()]);
        $newer = $this->payable($s);
        $res = $this->actingAs($this->adminUser())->postJson(route('admin.payments-v2.store'), [
            'direction' => 'out', 'supplier_id' => $s->id, 'payment_date' => now()->format('d/m/Y'), 'amount' => '1,500.00',
            'currency' => 'MXN', 'reference' => 'SPEI-1', 'fifo' => '1', 'proof' => UploadedFile::fake()->create('c.pdf', 20, 'application/pdf'),
        ])->assertCreated()->json();
        $p = Payment::findOrFail($res['payment']['id']);
        $this->assertSame(route('admin.payments-v2.show', $p), $res['redirect']);
        $this->assertSame('aplicado', $p->status);
        $this->assertEquals(0, (float) $older->fresh()->balance);
        $this->assertEquals(820, (float) $newer->fresh()->balance);
        $this->assertNotNull($p->proof_path);
    }

    public function test_guardar_con_montos_manuales_y_sin_aplicar(): void
    {
        $c = $this->customer();
        $r1 = $this->receivable($c);
        $r2 = $this->receivable($c);
        $admin = $this->adminUser();
        $id = $this->actingAs($admin)->postJson(route('admin.payments-v2.store'), [
            'direction' => 'in', 'customer_id' => $c->id, 'payment_date' => now()->toDateString(), 'amount' => '1000', 'currency' => 'MXN',
            'alloc' => [$r2->id => '300', $r1->id => ''],
        ])->assertCreated()->json('payment.id');
        $p = Payment::find($id);
        $this->assertEquals(700, $p->unappliedAmount());
        $this->assertEquals(860, (float) $r2->fresh()->balance);
        $this->assertEquals(1160, (float) $r1->fresh()->balance);

        // Montos que exceden el pago: mensaje de FinanceService, nada se guarda.
        $this->actingAs($admin)->postJson(route('admin.payments-v2.store'), [
            'direction' => 'in', 'customer_id' => $c->id, 'payment_date' => now()->toDateString(), 'amount' => '100', 'currency' => 'MXN',
            'alloc' => [$r1->id => '500'],
        ])->assertStatus(422)->assertJsonPath('errors.alloc.0', 'Los montos aplicados exceden el monto disponible del pago (100.00 MXN).');
        $this->assertSame(1, Payment::count());
    }

    public function test_ver_aplicar_desaplicar_conciliar_y_quitar(): void
    {
        $admin = $this->adminUser();
        $c = $this->customer('Textiles del Bajío');
        $r1 = $this->receivable($c);
        $r2 = $this->receivable($c);
        $p = $this->incoming($c, 2000);

        $this->actingAs($admin)->get(route('admin.payments-v2.show', $p))->assertOk()
            ->assertSee($p->number)->assertSee('Documentos abiertos de')->assertSee($r1->number)
            ->assertSee('Complemento de pago')->assertSee('Distribuir FIFO ahora');

        $this->actingAs($admin)->postJson(route('admin.payments-v2.apply', $p), ['alloc' => [$r1->id => '1160']])->assertOk();
        $this->assertEquals(840, $p->fresh()->unappliedAmount());
        $this->actingAs($admin)->postJson(route('admin.payments-v2.apply', $p), ['fifo' => 1])->assertOk();
        $this->assertEquals(0, $p->fresh()->unappliedAmount());
        $this->assertEquals(320, (float) $r2->fresh()->balance);

        $this->actingAs($admin)->patchJson(route('admin.payments-v2.reconcile', $p))->assertOk()->assertJsonPath('payment.status', 'conciliado');
        $app = $p->applications()->first();
        $this->actingAs($admin)->deleteJson(route('admin.payments-v2.unapply', [$p->id, $app->id]))->assertStatus(422)
            ->assertJsonPath('message', 'El pago está conciliado; quita la conciliación primero.');
        $this->actingAs($admin)->get(route('admin.payments-v2.show', $p))->assertSee('Bloqueado por conciliación');

        $this->actingAs($admin)->patchJson(route('admin.payments-v2.unreconcile', $p))->assertOk();
        $this->actingAs($admin)->deleteJson(route('admin.payments-v2.unapply', [$p->id, $app->id]))->assertOk();
        $this->assertEquals(1160, (float) $r1->fresh()->balance);
    }

    public function test_pago_a_proveedor_sin_complemento_y_comprobante_compartido(): void
    {
        $admin = $this->adminUser();
        $s = $this->supplier();
        $doc = $this->payable($s);
        $p = $this->outgoing($s, 100, [['id' => $doc->id, 'amount' => 100]]);
        FinanceAttachment::create(['attachable_type' => 'payable', 'attachable_id' => $doc->id, 'kind' => 'comprobante', 'payment_id' => $p->id,
            'path' => 'finance/payable/' . $doc->id . '/x.pdf', 'original_name' => 'transferencia.pdf', 'mime' => 'application/pdf', 'extension' => 'pdf', 'size' => 1000]);
        $html = $this->actingAs($admin)->get(route('admin.payments-v2.show', $p))->assertOk()
            ->assertSee('PAGO A PROVEEDOR · FIN4')->assertDontSee('Complemento de pago (REP)')->getContent();
        $this->assertStringContainsString('transferencia.pdf', $html);
    }
}
