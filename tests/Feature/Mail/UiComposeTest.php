<?php

namespace Tests\Feature\Mail;

use App\Models\Mail\EmailMessage;
use App\Services\Mail\ContactMatcher;
use App\Services\Mail\MailDraftService;
use App\Services\Mail\MailSender;
use App\Services\Mail\MailSendException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Gestión de correos: redactar / responder / reenviar, borradores, autocompletado y envío (servicios simulados). */
class UiComposeTest extends TestCase
{
    use RefreshDatabase;
    use MailUiFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMailbox();
    }

    public function test_pantalla_de_nuevo_correo(): void
    {
        $this->actingAs($this->admin)->get(route('admin.emails.compose', ['to' => 'cliente@acme.test']))->assertOk()
            ->assertSee('Nuevo correo')->assertSee('Ventas Equiterm &lt;ventas@equiterm.test&gt;', false)
            ->assertSee('value="cliente@acme.test"', false)
            ->assertSee('Adjuntar archivo')->assertSee('Insertar datos');
    }

    public function test_responder_a_todos_prellena_destinatarios_sin_mi_direccion(): void
    {
        $t = $this->thread('Cotización', [[
            'from_email' => 'juan@acme.test', 'from_name' => 'Juan',
            'to' => [['email' => 'ventas@equiterm.test', 'name' => 'Ventas'], ['email' => 'compras@acme.test', 'name' => 'Compras']],
            'cc' => [['email' => 'jefe@acme.test', 'name' => 'Jefe']],
        ]]);
        $m = $t->messages()->first();

        $html = $this->actingAs($this->admin)->get(route('admin.emails.compose', ['mode' => 'reply_all', 'message' => $m->id]))->assertOk()->getContent();

        $this->assertStringContainsString('name="to[]" value="Juan &lt;juan@acme.test&gt;"', $html);
        $this->assertStringContainsString('name="cc[]" value="Compras &lt;compras@acme.test&gt;"', $html);
        $this->assertStringContainsString('name="cc[]" value="Jefe &lt;jefe@acme.test&gt;"', $html);
        $this->assertStringNotContainsString('name="cc[]" value="Ventas', $html);
        $this->assertStringContainsString('value="RE: Cotización"', $html);
        $this->assertStringContainsString('name="in_reply_to_message_id" value="' . $m->id . '"', $html);
        $this->assertStringContainsString('Incluir el mensaje original', $html);
    }

    public function test_reenviar_incluye_los_adjuntos_originales(): void
    {
        $t = $this->thread('Planos', [['has_attachments' => true]]);
        $m = $t->messages()->first();
        $att = $m->attachments()->create(['filename' => 'plano.pdf', 'mime' => 'application/pdf', 'size' => 1200, 'path' => 'mail-attachments/x/plano.pdf']);

        $this->actingAs($this->admin)->get(route('admin.emails.compose', ['mode' => 'forward', 'message' => $m->id]))->assertOk()
            ->assertSee('value="RV: Planos"', false)
            ->assertSee('name="keep_attachment_ids[]" value="' . $att->id . '"', false)
            ->assertSee('plano.pdf');
    }

    public function test_reabrir_borrador_separa_firma_y_cita(): void
    {
        $t = $this->thread('Borrador', [['folder' => 'drafts', 'is_draft' => true, 'direction' => 'out', 'is_read' => true,
            'html_body' => '<p>Mi texto</p><br><div class="mail-signature"><!--mail-signature--><p>Firma</p></div><div class="mail-quote"><!--mail-quote--><p>Original</p></div>']]);
        $d = $t->messages()->first();

        $html = $this->actingAs($this->admin)->get(route('admin.emails.compose', ['draft' => $d->id]))->assertOk()->getContent();
        $this->assertStringContainsString('name="draft_id" value="' . $d->id . '"', $html);
        $this->assertMatchesRegularExpression('/<template data-mx-initial><p>Mi texto<\/p><\/template>/', $html);
        $this->assertStringContainsString('Quitar texto citado', $html);
    }

    public function test_enviar_llama_a_mail_sender_con_el_contrato(): void
    {
        $t = $this->thread('Cotización', [['from_email' => 'juan@acme.test']]);
        $orig = $t->messages()->first();
        $sent = new EmailMessage(['thread_id' => $t->id, 'send_status' => 'sent']);
        $sent->id = 999;

        $this->mock(MailSender::class)->shouldReceive('send')->once()->withArgs(function ($account, array $data, $user) use ($orig) {
            return $account->id === $this->account->id && $user->id === $this->admin->id
                && $data['to'] === [['email' => 'juan@acme.test', 'name' => 'Juan Cliente']]
                && $data['cc'] === [['email' => 'otro@acme.test', 'name' => '']]
                && $data['subject'] === 'RE: Cotización'
                && str_contains($data['html'], 'Gracias')
                && $data['in_reply_to_message_id'] === $orig->id
                && $data['include_quote'] === true
                && count($data['attachments']) === 1 && $data['attachments'][0] instanceof UploadedFile;
        })->andReturn($sent);

        $this->actingAs($this->admin)->post(route('admin.emails.send'), [
            'to' => ['Juan Cliente <juan@acme.test>'], 'cc' => ['otro@acme.test'], 'subject' => 'RE: Cotización',
            'html' => '<p>Gracias</p>', 'in_reply_to_message_id' => $orig->id, 'include_quote' => '1',
            'attachments' => [UploadedFile::fake()->create('ficha.pdf', 100, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertOk()->assertJson(['ok' => true, 'message' => 'Correo enviado.']);
    }

    public function test_direccion_con_acento_da_error_en_espanol(): void
    {
        $this->mock(MailSender::class)->shouldNotReceive('send');

        $this->actingAs($this->admin)->postJson(route('admin.emails.send'), ['to' => ['josé@acme.test'], 'subject' => 'Hola', 'html' => '<p>x</p>'])
            ->assertStatus(422)
            ->assertJsonPath('errors.to.0', 'La dirección «josé@acme.test» no es válida: no puede llevar acentos, ñ ni otros caracteres especiales.');
        $this->actingAs($this->admin)->postJson(route('admin.emails.send'), ['subject' => 'Hola', 'html' => '<p>x</p>'])
            ->assertStatus(422)->assertJsonPath('errors.to.0', 'Agrega al menos un destinatario en Para.');
    }

    public function test_adjuntos_de_mas_de_25_mb_se_rechazan(): void
    {
        $this->mock(MailSender::class)->shouldNotReceive('send');

        $this->actingAs($this->admin)->post(route('admin.emails.send'), [
            'to' => ['a@acme.test'], 'subject' => 'Pesado',
            'attachments' => [UploadedFile::fake()->create('a.zip', 15000), UploadedFile::fake()->create('b.zip', 15000)],
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('attachments');
    }

    public function test_error_del_servidor_de_correo_se_muestra_tal_cual(): void
    {
        $this->mock(MailSender::class)->shouldReceive('send')->andThrow(new MailSendException('El servidor de correo rechazó la contraseña.'));

        $this->actingAs($this->admin)->postJson(route('admin.emails.send'), ['to' => ['a@acme.test'], 'subject' => 'x', 'html' => '<p>x</p>'])
            ->assertStatus(422)->assertJson(['ok' => false, 'message' => 'El servidor de correo rechazó la contraseña.']);
    }

    public function test_adjuntar_cotizacion_requiere_permiso_de_cotizaciones(): void
    {
        $user = $this->userWithEmails(['view', 'create']);
        $this->mock(MailSender::class)->shouldNotReceive('send');
        $quote = \App\Models\Quote::create(['quote_number' => 'COT-1', 'created_by_user_id' => $this->admin->id, 'status' => 'draft', 'guest_name' => 'Cliente', 'currency' => 'MXN', 'tax_rate' => 16.00, 'exchange_rate' => 1.0]);

        $this->actingAs($user)->postJson(route('admin.emails.send'), ['to' => ['a@acme.test'], 'subject' => 'x', 'html' => '<p>x</p>', 'quote_ids' => [$quote->id]])
            ->assertStatus(422)->assertJsonPath('errors.quote_ids.0', 'No tienes permiso para adjuntar cotizaciones.');
        $this->actingAs($user)->getJson(route('admin.emails.compose.quotes', ['q' => 'COT']))->assertForbidden();
    }

    public function test_autoguardado_de_borrador(): void
    {
        $draft = new EmailMessage(['is_draft' => true]);
        $draft->id = 77;
        $this->mock(MailDraftService::class)->shouldReceive('save')->once()
            ->withArgs(fn ($acc, $data, $user, $existing) => $data['subject'] === 'A medias' && $data['to'] === [['email' => 'a@acme.test', 'name' => '']] && $existing === null)
            ->andReturn($draft);

        $this->actingAs($this->admin)->postJson(route('admin.emails.drafts.save'), ['to' => ['a@acme.test'], 'subject' => 'A medias', 'html' => '<p>hola</p>'])
            ->assertOk()->assertJson(['ok' => true, 'id' => 77]);
    }

    public function test_busqueda_de_contactos_agrupada(): void
    {
        $this->mock(ContactMatcher::class)->shouldReceive('search')->once()->with('acm', 12)->andReturn([
            ['email' => 'ana@acme.test', 'name' => 'Ana', 'type' => 'cliente', 'id' => 5, 'company' => 'ACME'],
            ['email' => 'ventas@acmeprov.test', 'name' => 'Prov', 'type' => 'proveedor', 'id' => 9, 'company' => 'ACME Prov'],
            ['email' => 'x@acme.test', 'name' => '', 'type' => 'contacto', 'id' => null, 'company' => null],
        ]);

        $this->actingAs($this->admin)->getJson(route('admin.emails.contacts', ['q' => 'acm']))->assertOk()
            ->assertJsonPath('groups.0.label', 'Clientes')->assertJsonPath('groups.0.items.0.email', 'ana@acme.test')
            ->assertJsonPath('groups.1.label', 'Proveedores')
            ->assertJsonPath('groups.2.label', 'Contactos');
        $this->actingAs($this->admin)->getJson(route('admin.emails.contacts', ['q' => 'a']))->assertOk()->assertJson(['groups' => []]);
    }

    public function test_redactar_requiere_permiso_create(): void
    {
        $user = $this->userWithEmails(['view']);
        $this->actingAs($user)->postJson(route('admin.emails.send'), ['to' => ['a@acme.test']])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.emails.drafts.save'), [])->assertForbidden();
    }
}
