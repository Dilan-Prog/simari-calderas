<?php

namespace Tests\Feature\EmailTemplatesV2;

use App\Mail\MarketingEmailMailable;
use App\Models\EmailSend;
use App\Models\EmailTemplate;
use App\Models\Quote;
use App\Models\Setting;
use App\Services\EmailTemplateService;
use App\Services\StoreOrderMailService;
use App\Support\EmailTemplates\Blocks;
use App\Support\EmailTemplates\Catalog;
use App\Support\EmailTemplates\Renderer;
use App\Support\EmailTemplates\Starters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Tests\Feature\QuotesV2\QuotesV2Helpers;
use Tests\TestCase;

/** Plantillas de correo (27 dic 2026): módulo, envío de cotizaciones y Correos de pedidos. El correo va a «array». */
class EmailTemplatesV2Test extends TestCase
{
    use QuotesV2Helpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freshSettings();
        config(['mail.default' => 'array', 'mail.from.address' => 'administracion@equiterm.test', 'mail.from.name' => 'Equiterm', 'order_emails.staff.enabled' => false]);
    }

    private function freshSettings(): void
    {
        (new ReflectionProperty(Setting::class, 'cache'))->setValue(null, []);
    }

    private function sent(): array
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
    }

    private function tpl(string $name): EmailTemplate
    {
        return EmailTemplate::where('name', $name)->firstOrFail();
    }

    private function form(array $over = []): array
    {
        return $over + ['name' => 'Mi plantilla', 'purpose' => 'cotizacion', 'subject' => 'Cotización {{quote.quote_number}}', 'is_active' => '1', 'mode' => 'blocks',
            'blocks_json' => json_encode(Starters::basic('cotizacion'))];
    }

    public function test_migracion_deja_plantillas_disponibles_sin_asignar_ninguna(): void
    {
        $this->assertSame('cotizacion', EmailTemplate::where('system_key', 'quote_manual_send')->value('purpose'));
        $this->assertSame(6, EmailTemplate::available('pedido')->count());
        foreach (Starters::seeds() as [$name, $use, $subject, $blocks]) {
            $html = Blocks::html($blocks, $use);
            $this->assertSame([], Catalog::unknown($subject . ' ' . preg_replace('/<!--.*?-->/s', '', $html), $use), $name);
            $mail = Renderer::sample($this->tpl($name));
            $this->assertStringNotContainsString('{{', $mail['subject'] . $mail['html'], $name);
            $this->assertStringNotContainsString('<!--', $mail['html'], $name);
        }
        $this->actingAs($this->makeAdmin());
        $est = collect($this->getJson(route('admin.email-templates-v2.data'))->assertOk()->json('rows'))->pluck('est', 'name');
        $this->assertSame('disp', $est['Pedido · En camino']);
        foreach (StoreOrderMailService::EVENTS as $event) {
            $this->assertNull(app(StoreOrderMailService::class)->customTemplate($event));
        }
    }

    public function test_pantallas_permisos_y_alta(): void
    {
        $this->actingAs($this->userWith([['quotes', 'view']]));
        $this->getJson(route('admin.email-templates-v2.index'))->assertForbidden();
        $this->actingAs($this->userWith([['email-marketing', 'view']], 'Lector'));
        $this->get(route('admin.email-templates-v2.index'))->assertOk();
        $this->postJson(route('admin.email-templates-v2.store'), $this->form())->assertForbidden();

        $this->actingAs($this->makeAdmin());
        $this->get(route('admin.email-templates-v2.create'))->assertOk()->assertSee('Empezar desde');
        foreach (EmailTemplate::pluck('id') as $id) {
            $this->get(route('admin.email-templates-v2.show', $id))->assertOk();
            $this->get(route('admin.email-templates-v2.edit', $id))->assertOk();
            $this->get(route('admin.email-templates-v2.preview', $id))->assertOk()->assertHeader('Content-Security-Policy');
        }
        $this->postJson(route('admin.email-templates-v2.store'), $this->form(['name' => '', 'subject' => 'x {{order.number}}']))->assertStatus(422)->assertJsonValidationErrors(['name', 'purpose']);
        $bad = [['tipo' => 'boton', 'props' => ['texto' => 'x', 'url' => 'javascript:alert(1)']]];
        $this->postJson(route('admin.email-templates-v2.store'), $this->form(['blocks_json' => json_encode($bad)]))->assertStatus(422)->assertJsonValidationErrors('design');
        $this->postJson(route('admin.email-templates-v2.store'), $this->form(['blocks_json' => '[]']))->assertStatus(422)->assertJsonValidationErrors('design');

        $id = $this->postJson(route('admin.email-templates-v2.store'), $this->form())->assertOk()->json('id');
        $t = EmailTemplate::find($id);
        $this->assertSame('code', $t->builder_mode, 'Lleva bloques del sistema: el armador anterior no los conoce');
        $this->assertStringContainsString('{{block.quote_summary}}', $t->html_body);
        $this->get(route('admin.email-templates-v2.create', ['copy' => $id]))->assertOk()->assertSee('Mi plantilla (copia)');
        $this->getJson(route('admin.email-templates-v2.starter', ['purpose' => 'pedido']))->assertOk()->assertJsonPath('blocks.0.tipo', 'logo');
        $this->postJson(route('admin.email-templates-v2.blocks'), ['purpose' => 'pedido', 'blocks' => [['tipo' => 'texto', 'props' => ['texto' => 'Hola <script>x</script>']], ['tipo' => 'd_part']]])
            ->assertOk()->assertJsonCount(2, 'rows')->assertDontSee('<script>', false);
        $this->postJson(route('admin.email-templates-v2.test', $id), ['to' => 'yo@equiterm.test', 'with' => 'ej'])->assertOk();
        $this->assertStringContainsString('[PRUEBA] Cotización COT-EJEMPLO-0001', $this->sent()[0]->getOriginalMessage()->getSubject());
    }

    public function test_en_uso_o_del_sistema_no_se_desactiva_ni_se_elimina(): void
    {
        $this->actingAs($this->makeAdmin());
        $sys = EmailTemplate::where('system_key', 'quote_manual_send')->first();
        $used = $this->tpl('Pedido · En camino');
        $free = $this->tpl('Pedido · Entregado');
        app(StoreOrderMailService::class)->saveSetting('shipped.template', 'tpl:' . $used->id, 'string', null);
        $this->freshSettings();

        foreach ([$sys, $used] as $t) {
            $this->postJson(route('admin.email-templates-v2.bulk'), ['action' => 'deactivate', 'ids' => [$t->id]])->assertStatus(422);
            $this->assertNotEmpty($this->postJson(route('admin.email-templates-v2.dependencies'), ['ids' => [$t->id]])->assertOk()->json('items.0.blockers'));
            $this->deleteJson(route('admin.email-templates-v2.destroy'), ['ids' => [$t->id], 'confirm' => $t->name])->assertStatus(422);
        }
        $this->deleteJson(route('admin.email-templates.destroy', $used))->assertStatus(422);
        $this->postJson(route('admin.email-templates-v2.bulk'), ['action' => 'deactivate', 'ids' => [$free->id]])->assertOk();
        $this->assertFalse($free->fresh()->is_active);
        $this->deleteJson(route('admin.email-templates-v2.destroy'), ['ids' => [$free->id], 'confirm' => $free->name])->assertOk();
        $this->assertModelMissing($free);
        $this->assertSame(0, EmailTemplate::general()->where('purpose', 'pedido')->count());
    }

    public function test_enviar_cotizacion_con_plantilla_y_cambios_de_un_solo_envio(): void
    {
        $this->enableQuotesV2();
        $this->actingAs($admin = $this->makeAdmin());
        $c = $this->makeCustomer(['email' => 'cliente@empresa.test']);
        $q = $this->makeQuote(['status' => 'draft'], $admin, $c);
        $t = $this->tpl('Cotización · Con productos');
        $sys = EmailTemplate::where('system_key', 'quote_manual_send')->first();

        $this->get(route('admin.quotes-v2.email.show', $q))->assertOk()->assertSee('cliente@empresa.test')->assertSee('Predeterminada')->assertSee($t->name);
        // Sin tocar nada sale lo mismo que el envío de siempre.
        $classic = app(EmailTemplateService::class)->render($sys, $c, null, $q);
        $this->postJson(route('admin.quotes-v2.email.preview', $q), ['template_id' => $sys->id])->assertOk()->assertJsonPath('subject', $classic['subject'])->assertJsonPath('html', $classic['html']);

        $r = $this->postJson(route('admin.quotes-v2.email.preview', $q), ['template_id' => $t->id, 'changes' => ['name' => 'Ana <b>', 'message' => 'Hola & adiós']])->assertOk()->json();
        $this->assertStringContainsString('Ana &lt;b&gt;, este es el equipo', $r['html']);
        $this->assertStringContainsString('Hola &amp; adiós', $r['html']);
        $this->assertStringContainsString('2 × Caldera vertical 15 CC', $r['html']);
        $this->assertStringNotContainsString('Ver cotización', $r['html'], 'Sin acceso al portal el botón no sale');
        $c->forceFill(['portal_access' => true])->save();
        $this->assertStringContainsString(route('customer.quotes.show', $q), $this->postJson(route('admin.quotes-v2.email.preview', $q), ['template_id' => $t->id])->json('html'));

        $this->postJson(route('admin.quotes-v2.email.send', $q), ['template_id' => $t->id, 'to' => 'malo', 'cc' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['to', 'cc']);
        $this->postJson(route('admin.quotes-v2.email.send', $q), ['template_id' => $this->tpl('Pedido · Entregado')->id, 'to' => 'a@b.mx'])->assertStatus(422);
        $this->postJson(route('admin.quotes-v2.email.test', $q), ['template_id' => $t->id])->assertOk();
        $this->assertSame('draft', $q->fresh()->status);
        $this->assertSame(0, EmailSend::count());

        $this->postJson(route('admin.quotes-v2.email.send', $q), ['template_id' => $t->id, 'to' => 'otra@empresa.test', 'cc' => 'jefe@empresa.test', 'changes' => ['name' => 'Ana']])->assertOk();
        $m = $this->sent()[1]->getOriginalMessage();
        $this->assertSame('otra@empresa.test', $m->getTo()[0]->getAddress());
        $this->assertSame('jefe@empresa.test', $m->getCc()[0]->getAddress());
        $this->assertStringStartsWith('Ana, tu cotización', $m->getSubject());
        $this->assertCount(1, $m->getAttachments());
        $this->assertSame('sent', $q->fresh()->status);
        $this->assertSame('Gabriela Ortiz', $q->fresh()->guest_name);

        $q->forceFill(['status' => 'accepted'])->save();
        $this->postJson(route('admin.quotes-v2.email.send', $q), ['template_id' => $t->id, 'to' => 'a@b.mx'])->assertStatus(422);
        $this->assertSame('accepted', $q->fresh()->status);
        $this->actingAs($this->userWith([['quotes', 'view'], ['quotes-v2', 'view']], 'Consulta'));
        $this->getJson(route('admin.quotes-v2.email.show', $q))->assertForbidden();
    }

    public function test_envio_clasico_no_cambia(): void
    {
        $this->actingAs($admin = $this->makeAdmin());
        $q = $this->makeQuote(['status' => 'draft'], $admin, $this->makeCustomer(['email' => 'cliente@empresa.test']));
        $this->postJson(route('admin.quotes.send-email', $q))->assertOk()->assertJsonPath('recipient', 'cliente@empresa.test');
        $m = $this->sent()[0]->getOriginalMessage();
        $this->assertStringContainsString($q->quote_number, $m->getSubject());
        $this->assertCount(1, $m->getAttachments());
        $this->assertSame([], $m->getCc());
        $this->assertSame('sent', Quote::find($q->id)->status);
    }

    public function test_correo_de_pedido_con_plantilla_guarda_solo_lo_cambiado(): void
    {
        $this->actingAs($this->makeAdmin());
        $mail = app(StoreOrderMailService::class);
        $t = $this->tpl('Pedido · En camino');
        $id = 1 + array_search('shipped', StoreOrderMailService::EVENTS, true);
        $before = $mail->eventSettings('shipped');
        $url = route('admin.order-emails-v2.update', $id);
        $base = ['event_enabled' => '1', 'all_enabled' => '1', 'template' => 'tpl:' . $t->id] + $mail->templateTexts($t);

        $this->get(route('admin.order-emails-v2.edit', $id))->assertOk()->assertSee('Pedido · En camino');
        $this->putJson($url, ['template' => 'tpl:' . $this->tpl('Cotización · Recordatorio')->id] + $base)->assertStatus(422);
        $this->putJson($url, ['subject' => 'Va en camino {{order.number}}'] + $base)->assertOk();
        $this->freshSettings();
        $this->assertSame('', (string) Setting::get('order_emails.shipped.tpl_heading'));
        $this->assertSame($before['heading'], $mail->designTexts('shipped')['heading'], 'Los textos del diseño de siempre se conservan');

        $t->update(['blocks_json' => Blocks::withText($t->blocks_json, 'titulo', 'Ya salió <hoy>')]);
        $d = $mail->viewData($mail->sampleOrder('shipped'), 'shipped');
        $this->assertSame('Va en camino PW-EJEMPLO-0001', $d['subject']);
        $this->assertStringContainsString('Ya salió &lt;hoy&gt;', $d['custom_html']);
        $this->assertStringNotContainsString('{{', $d['custom_html']);
        $mail->sendSample('shipped', 'yo@equiterm.test');
        $this->assertStringContainsString('Ya salió', $this->sent()[0]->getOriginalMessage()->getHtmlBody());
        $this->getJson(route('admin.order-emails-v2.preview', $id))->assertOk()->assertJsonPath('subject', 'Va en camino PW-EJEMPLO-0001');

        // Si la desactivan por fuera, el correo vuelve a su diseño y no deja de salir.
        $t->update(['is_active' => false]);
        $d = $mail->viewData($mail->sampleOrder('shipped'), 'shipped');
        $this->assertArrayNotHasKey('custom_html', $d);
        $this->assertSame($before['template'], $mail->eventSettings('shipped')['template']);
    }

    public function test_sin_la_migracion_todo_sigue_como_antes(): void
    {
        $this->enableQuotesV2();
        $this->actingAs($admin = $this->makeAdmin());
        $q = $this->makeQuote(['status' => 'draft'], $admin);
        $ready = new ReflectionProperty(EmailTemplate::class, 'ready');
        \Illuminate\Support\Facades\Schema::shouldReceive('hasColumn')->andReturn(false);
        $ready->setValue(null, null);
        try {
            $this->get(route('admin.quotes-v2.email.show', $q))->assertOk()->assertSee('Predeterminada');
            $this->get(route('admin.order-emails-v2.edit', 1))->assertOk();
            $this->get(route('admin.email-templates-v2.index'))->assertStatus(503);
        } finally {
            $ready->setValue(null, null);
        }
    }
}
