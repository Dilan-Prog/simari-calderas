<?php

namespace Tests\Feature\Mail;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailLabel;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Services\Mail\ImapActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/** Gestión de correos: bandeja de 3 paneles, filtros, lectura, acciones y permisos (sin IMAP). */
class UiMailboxTest extends TestCase
{
    use RefreshDatabase;
    use MailUiFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMailbox();
    }

    private function imapMock(): Mockery\MockInterface
    {
        $mock = $this->mock(ImapActions::class);
        $mock->shouldReceive('pendingOps')->andReturn([])->byDefault();

        return $mock;
    }

    public function test_sin_buzon_muestra_aviso_con_enlace_a_integraciones(): void
    {
        EmailAccount::query()->delete();

        $this->actingAs($this->admin)->get(route('admin.emails.index'))->assertOk()
            ->assertSee('Aún no hay un buzón conectado')
            ->assertSee(route('admin.integrations.index'), false);
    }

    public function test_la_bandeja_muestra_carpetas_en_espanol_con_conteos(): void
    {
        $this->imapMock();
        $this->thread('Cotización caldera', [['is_read' => false], ['is_read' => true]]);
        $this->thread('Pedido 55', [['is_read' => true]]);
        $this->thread('Respuesta enviada', [['folder' => 'sent', 'direction' => 'out', 'from_email' => 'ventas@equiterm.test', 'is_read' => true,
            'to' => [['email' => 'proveedor@fab.test', 'name' => 'Fabricante SA']]]]);
        $this->thread('Borrador pendiente', [['folder' => 'drafts', 'direction' => 'out', 'is_draft' => true, 'is_read' => true]]);

        $html = $this->actingAs($this->admin)->get(route('admin.emails.index'))->assertOk()->getContent();

        foreach (['Bandeja de entrada', 'Borradores', 'Enviados', 'Archivo', 'Spam', 'Papelera', 'Clientes VIP', 'Destacados', 'Sin leer', 'Con adjuntos', 'Prospecto'] as $txt) {
            $this->assertStringContainsString($txt, $html, "Falta «{$txt}»");
        }
        // Entrada: 3 correos, 1 sin leer. Enviados: 1. Borradores: 1.
        $this->assertMatchesRegularExpression('/data-mx-count="' . $this->folders['inbox']->id . '">\s*<b>1<\/b>\s*<span>3<\/span>/', $html);
        $this->assertMatchesRegularExpression('/data-mx-count="' . $this->folders['sent']->id . '">\s*<span>1<\/span>/', $html);
        $this->assertMatchesRegularExpression('/data-mx-count="' . $this->folders['drafts']->id . '">\s*<span>1<\/span>/', $html);
        $this->assertStringContainsString('Cotización caldera', $html);
        $this->assertStringNotContainsString('Respuesta enviada', $html);
    }

    public function test_en_enviados_se_muestran_los_destinatarios(): void
    {
        $this->imapMock();
        $this->thread('Respuesta enviada', [['folder' => 'sent', 'direction' => 'out', 'from_email' => 'ventas@equiterm.test', 'is_read' => true,
            'to' => [['email' => 'proveedor@fab.test', 'name' => 'Fabricante SA']]]]);

        $this->actingAs($this->admin)->get(route('admin.emails.index', ['folder' => $this->folders['sent']->id]))->assertOk()
            ->assertSee('Para: Fabricante SA')->assertSee('Respuesta enviada');
    }

    public function test_filtros_y_busqueda(): void
    {
        $this->imapMock();
        $label = EmailLabel::create(['name' => 'Urgente', 'color' => '#dc2626']);
        $a = $this->thread('Cotización caldera industrial', [['is_read' => false, 'has_attachments' => true]], ['category' => 'cliente']);
        $b = $this->thread('Factura de proveedor', [['is_read' => true, 'from_email' => 'facturas@banco.test', 'text_body' => 'Adjuntamos su factura CFDI']], ['category' => 'banco', 'assigned_to' => $this->admin->id]);
        $a->labels()->attach($label->id);
        $u = fn (array $p) => $this->actingAs($this->admin)->get(route('admin.emails.index', $p))->assertOk();

        $u(['unread' => 1])->assertSee('Cotización caldera industrial')->assertDontSee('Factura de proveedor');
        $u(['attach' => 1])->assertSee('Cotización caldera industrial')->assertDontSee('Factura de proveedor');
        $u(['cat' => 'banco'])->assertSee('Factura de proveedor')->assertDontSee('Cotización caldera industrial');
        $u(['mine' => 1])->assertSee('Factura de proveedor')->assertDontSee('Cotización caldera industrial');
        $u(['q' => 'CFDI'])->assertSee('Factura de proveedor')->assertDontSee('Cotización caldera industrial');
        $u(['q' => 'facturas@banco'])->assertSee('Factura de proveedor');
        $u(['label' => $label->id])->assertSee('Cotización caldera industrial')->assertDontSee('Factura de proveedor');
        $u(['category' => 'cliente'])->assertSee('Cotización caldera industrial')->assertDontSee('Factura de proveedor');
        $u(['view' => 'unread'])->assertSee('Cotización caldera industrial')->assertDontSee('Factura de proveedor');
    }

    public function test_la_papelera_y_el_spam_no_salen_en_la_entrada(): void
    {
        $this->imapMock();
        $this->thread('Correo borrado', [['folder' => 'trash']]);
        $this->thread('Oferta milagrosa', [['folder' => 'spam']]);

        $this->actingAs($this->admin)->get(route('admin.emails.index'))->assertOk()
            ->assertDontSee('Correo borrado')->assertDontSee('Oferta milagrosa');
        $this->actingAs($this->admin)->get(route('admin.emails.index', ['folder' => $this->folders['trash']->id]))->assertOk()
            ->assertSee('Correo borrado')->assertSee('Restaurar');
        $this->actingAs($this->admin)->get(route('admin.emails.index', ['view' => 'unread']))->assertOk()
            ->assertDontSee('Oferta milagrosa');
    }

    public function test_abrir_una_conversacion_la_marca_como_leida(): void
    {
        $t = $this->thread('Cotización caldera', [['is_read' => false, 'html_body' => '<p>Hola <b>equipo</b></p>']]);
        $mock = $this->imapMock();
        $mock->shouldReceive('markRead')->once()->withArgs(fn ($target, $read) => $target instanceof EmailThread && $target->id === $t->id && $read === true)->andReturn(1);

        $this->actingAs($this->admin)->get(route('admin.emails.index', ['thread' => $t->id]))->assertOk()
            ->assertSee('Cotización caldera')
            ->assertSee(route('admin.emails.messages.body', $t->messages()->first()), false)
            ->assertSee('Responder a todos')->assertSee('Reenviar');
    }

    public function test_una_conversacion_ya_leida_no_vuelve_a_marcarse(): void
    {
        $t = $this->thread('Leído', [['is_read' => true]]);
        $this->imapMock()->shouldNotReceive('markRead');

        $this->actingAs($this->admin)->get(route('admin.emails.index', ['thread' => $t->id]))->assertOk();
    }

    public function test_el_cuerpo_se_limpia_y_va_aislado(): void
    {
        $t = $this->thread('Peligroso', [['html_body' => '<p onclick="alert(1)">Hola</p><script>alert("x")</script><img src="https://rastreo.test/p.gif"><a href="javascript:alert(2)">clic</a>']]);
        $m = $t->messages()->first();

        $r = $this->actingAs($this->admin)->get(route('admin.emails.messages.body', $m))->assertOk();
        $body = $r->getContent();
        $csp = (string) $r->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('Hola', $body);
        $this->assertStringNotContainsString('<script>alert', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('javascript:', $body);
        $this->assertStringNotContainsString(' src="https://rastreo.test', $body);
        $this->assertStringContainsString('sandbox', $csp);
        $this->assertStringContainsString("script-src 'none'", $csp);
        $this->assertStringNotContainsString('https:', explode(';', $csp)[1]); // img-src sin remotas
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));

        // «Mostrar imágenes»: la imagen remota se permite.
        $r2 = $this->actingAs($this->admin)->get(route('admin.emails.messages.body', ['message' => $m->id, 'images' => 1]))->assertOk();
        $this->assertStringContainsString('rastreo.test/p.gif', $r2->getContent());
        $this->assertStringContainsString('https:', (string) $r2->headers->get('Content-Security-Policy'));
    }

    public function test_cuerpo_de_texto_plano_se_escapa(): void
    {
        $t = $this->thread('Texto', [['html_body' => null, 'text_body' => "Línea 1\n<b>no es html</b> https://equiterm.test"]]);

        $body = $this->actingAs($this->admin)->get(route('admin.emails.messages.body', $t->messages()->first()))->assertOk()->getContent();
        $this->assertStringContainsString('&lt;b&gt;no es html&lt;/b&gt;', $body);
        $this->assertStringContainsString('href="https://equiterm.test"', $body);
    }

    public function test_aviso_de_rebote(): void
    {
        $this->imapMock()->shouldReceive('markRead')->andReturn(1);
        $t = $this->thread('Undelivered Mail', [['is_bounce' => true, 'bounce_recipient' => 'malo@nodomain.test', 'bounce_status' => '5.1.1 usuario inexistente']]);

        $this->actingAs($this->admin)->get(route('admin.emails.index', ['thread' => $t->id]))->assertOk()
            ->assertSee('No entregado a malo@nodomain.test')->assertSee('5.1.1 usuario inexistente');
    }

    public function test_acciones_en_lote_usan_imap_actions(): void
    {
        $a = $this->thread('Uno', [['is_read' => false]]);
        $b = $this->thread('Dos', [['is_read' => false], ['folder' => 'sent', 'direction' => 'out', 'is_read' => true]]);
        $mock = $this->imapMock();
        $mock->shouldReceive('markRead')->twice()->andReturn(1);
        // Mover desde Entrada solo mueve lo que está en Entrada (no la respuesta de Enviados).
        $mock->shouldReceive('move')->twice()->withArgs(fn ($m, $f) => $m instanceof EmailMessage && $m->folder_id === $this->folders['inbox']->id && $f->id === $this->folders['archive']->id)->andReturn(1);

        $this->actingAs($this->admin)->postJson(route('admin.emails.threads.bulk'), ['ids' => [$a->id, $b->id], 'action' => 'read'])
            ->assertOk()->assertJson(['ok' => true]);
        $this->actingAs($this->admin)->postJson(route('admin.emails.threads.bulk'), ['ids' => [$a->id, $b->id], 'action' => 'archive', 'ctx_folder' => $this->folders['inbox']->id])
            ->assertOk()->assertJsonPath('message', '2 conversaciones movida(s) a Archivo.');
    }

    public function test_papelera_no_toca_lo_que_ya_esta_en_la_papelera(): void
    {
        $t = $this->thread('Mixto', [['folder' => 'inbox'], ['folder' => 'trash']]);
        $mock = $this->imapMock();
        $mock->shouldReceive('trash')->once()->withArgs(fn ($m) => $m->folder_id === $this->folders['inbox']->id)->andReturn(1);

        $this->actingAs($this->admin)->postJson(route('admin.emails.threads.bulk'), ['ids' => [$t->id], 'action' => 'trash', 'ctx_folder' => $this->folders['inbox']->id])
            ->assertOk();
    }

    public function test_etiquetas_categoria_asignacion_y_liga(): void
    {
        $t = $this->thread('Clasificar', [['is_read' => true]]);
        $label = EmailLabel::create(['name' => 'Seguimiento', 'color' => '#2563eb']);
        $customer = \App\Models\Customer::forceCreate(['first_name' => 'Ana', 'last_name' => 'López', 'email' => 'ana@acme.test', 'company' => 'ACME', 'phone' => '', 'document_type' => '', 'source' => 'admin', 'status' => 'active']);

        $this->actingAs($this->admin)->postJson(route('admin.emails.threads.labels', $t), ['label_ids' => [$label->id]])->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.emails.threads.category', $t), ['category' => 'proveedor'])->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.emails.threads.assign', $t), ['assigned_to' => $this->admin->id])->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.emails.threads.link', $t), ['type' => 'cliente', 'id' => $customer->id])->assertOk();

        $t->refresh();
        $this->assertSame([$label->id], $t->labels()->pluck('email_labels.id')->all());
        $this->assertSame('proveedor', $t->category);
        $this->assertSame($this->admin->id, (int) $t->assigned_to);
        $this->assertSame($customer->id, (int) $t->customer_id);

        $this->imapMock();
        $this->actingAs($this->admin)->get(route('admin.emails.index', ['thread' => $t->id]))->assertOk()
            ->assertSee('Ana López')->assertSee('ACME');
    }

    public function test_crear_cliente_desde_el_correo(): void
    {
        $t = $this->thread('Nuevo prospecto', [['from_email' => 'pedro@nuevo.test', 'from_name' => 'Pedro Pérez']]);

        $this->actingAs($this->admin)->postJson(route('admin.emails.threads.create-customer', $t), ['name' => 'Pedro Pérez', 'email' => 'pedro@nuevo.test', 'company' => 'Nuevo SA'])
            ->assertOk()->assertJson(['ok' => true]);

        $this->assertDatabaseHas('customers', ['email' => 'pedro@nuevo.test', 'company' => 'Nuevo SA']);
        $this->assertNotNull($t->fresh()->customer_id);
        $this->assertSame('cliente', $t->fresh()->category);
    }

    public function test_huella_en_vivo(): void
    {
        $this->thread('Uno', [['is_read' => false]]);
        $first = $this->actingAs($this->admin)->getJson(route('admin.emails.live'))->assertOk()
            ->assertJsonStructure(['fp', 'folders', 'synced', 'importing'])->json();
        $this->assertSame(1, $first['folders'][$this->folders['inbox']->id]['unread']);

        $this->thread('Dos', [['is_read' => false]]);
        $second = $this->actingAs($this->admin)->getJson(route('admin.emails.live'))->json();
        $this->assertNotSame($first['fp'], $second['fp']);
    }

    public function test_sincronizar_llama_al_servicio(): void
    {
        $this->mock(\App\Services\Mail\MailSyncService::class)->shouldReceive('syncAccount')->once()
            ->withArgs(fn ($acc, $max) => $acc->id === $this->account->id && $max === 50)
            ->andReturn(['folders' => 7, 'imported' => 3, 'updated' => 0, 'errors' => []]);

        $this->actingAs($this->admin)->postJson(route('admin.emails.sync'))->assertOk()
            ->assertJson(['ok' => true, 'imported' => 3, 'message' => '3 correos nuevos.']);
    }

    public function test_primera_importacion_muestra_progreso(): void
    {
        $this->imapMock();
        $this->account->forceFill(['last_synced_at' => null])->save();
        $this->thread('Uno', [['is_read' => true]]);

        $this->actingAs($this->admin)->get(route('admin.emails.index'))->assertOk()->assertSee('Importando tus correos');
    }

    public function test_imprimir_conversacion(): void
    {
        $t = $this->thread('Para imprimir', [['html_body' => '<p>Contenido</p><script>alert(1)</script>']]);

        $r = $this->actingAs($this->admin)->get(route('admin.emails.threads.print', $t))->assertOk();
        $this->assertStringContainsString('Contenido', $r->getContent());
        $this->assertStringNotContainsString('alert(1)', $r->getContent());
        $this->assertStringContainsString("script-src 'nonce-", (string) $r->headers->get('Content-Security-Policy'));
    }

    public function test_sin_permiso_emails_no_entra(): void
    {
        $user = $this->userWithEmails([]);
        $t = $this->thread('Secreto', [['is_read' => true]]);

        $this->actingAs($user)->get(route('admin.emails.index'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($user)->getJson(route('admin.emails.live'))->assertForbidden();
        $this->actingAs($user)->getJson(route('admin.emails.messages.body', $t->messages()->first()))->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.emails.threads.bulk'), ['ids' => [$t->id], 'action' => 'read'])->assertForbidden();
    }

    public function test_solo_ver_no_puede_organizar_ni_eliminar(): void
    {
        $this->imapMock();
        $user = $this->userWithEmails(['view']);
        $t = $this->thread('Solo lectura', [['is_read' => true]]);

        $this->actingAs($user)->get(route('admin.emails.index'))->assertOk()->assertSee('Solo lectura')->assertDontSee('data-mx-check aria-label', false);
        $this->actingAs($user)->postJson(route('admin.emails.threads.bulk'), ['ids' => [$t->id], 'action' => 'trash'])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.emails.threads.destroy'), ['ids' => [$t->id]])->assertForbidden();
        $this->actingAs($user)->getJson(route('admin.emails.compose'))->assertForbidden();
    }

    public function test_el_menu_lateral_tiene_gestion_de_correos(): void
    {
        $this->imapMock();
        $this->actingAs($this->admin)->get(route('admin.emails.index'))->assertOk();
        // El menú lateral se retiró: el módulo sale en el menú del encabezado SAP (árbol de navegación).
        $tree = json_encode($this->getJson(route('admin.nav.tree'))->assertOk()->json('sections'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('"label":"Gestión de correos"', $tree);
        $this->assertStringContainsString('"url":"' . route('admin.emails.index') . '"', $tree);
    }
}
