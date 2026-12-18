<?php

namespace Tests\Feature\FunnelV2;

use App\Models\Lead;
use App\Models\Task;
use App\Models\WhatsappConversation;
use App\Support\LeadStages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Embudo de Venta v2 · Vista general: acceso, datos del tablero y la Ficha del lead en modal. */
class BoardTest extends TestCase
{
    use RefreshDatabase;
    use FunnelV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    private function config(string $html): array
    {
        $this->assertSame(1, preg_match('/<script type="application\/json" data-funnel-config>(.*?)<\/script>/s', $html, $m));

        return json_decode($m[1], true);
    }

    public function test_admin_ve_el_tablero_con_conversaciones_y_leads_de_otros_canales(): void
    {
        $this->makeFunnel();
        $this->enableFunnelV2();
        $wa = $this->whatsappLead();
        $mail = $this->emailLead();
        LeadStages::move($mail, $this->stage['calificado']);

        $html = $this->actingAs($this->makeAdmin())->get(route('admin.funnel-v2.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Embudo de Venta', $html);
        $this->assertStringContainsString('VALOR EN EMBUDO', $html);
        $this->assertStringContainsString('Ficha del lead', $html);
        // Diálogo «Crear cotización»: la entrega general es una fecha (diseño «Fecha de entrega general»).
        $this->assertStringContainsString('<span id="fv2-qt-lead-l">Fecha de entrega general</span>', $html);
        $this->assertStringNotContainsString('Tiempo de entrega general', $html);
        $this->assertStringContainsString('funnel-board.js', $html);
        $cfg = $this->config($html);
        $this->assertSame(['unansweredHours' => 48, 'redHours' => 48, 'rules' => ['sinresp' => true, 'vencidas' => true, 'ventana' => false, 'sin_responsable' => false]], $cfg['sla'], 'el tablero usa los tiempos de Configuración (48 h)');
        $this->assertCount(4, $cfg['stages']);
        $this->assertSame(10, $cfg['stages'][0]['prob']);
        $this->assertTrue($cfg['stages'][2]['won']);

        $items = collect($cfg['items'])->keyBy('key');
        $conv = $items->get('c' . $wa->whatsapp_conversation_id);
        $this->assertNotNull($conv);
        $this->assertSame('api', $conv['ch']);
        $this->assertSame($wa->id, $conv['leadId']);
        $this->assertNotNull($conv['unansAt'], 'el último mensaje es del cliente: «sin responder»');
        $this->assertGreaterThan(1400, $conv['winMin'], 'la ventana de 24 h de la API está abierta');
        $this->assertSame('Hola, quiero cotizar una caldera', $conv['preview']);
        $this->assertFalse($conv['prevOut']);

        $lead = $items->get('l' . $mail->id);
        $this->assertNotNull($lead);
        $this->assertSame('correo', $lead['ch']);
        $this->assertSame($this->stage['calificado']->id, $lead['stageId']);
        $this->assertNull($lead['winMin']);
        $this->assertStringContainsString('Necesito cotizar una caldera', $lead['preview']);
        $this->assertSame(route('admin.whatsapp-funnel.move-lead', $mail->id), $lead['moveUrl']);
        // El lead de WhatsApp no se duplica como tarjeta de lead.
        $this->assertFalse($items->has('l' . $wa->id));
    }

    public function test_rol_limitado_con_los_dos_modulos_ve_el_tablero_sin_acciones_de_edicion(): void
    {
        $this->makeFunnel();
        $this->enableFunnelV2();
        $user = $this->userWith([['sales-funnel', 'view'], ['sales-funnel-v2', 'view']]);

        $html = $this->actingAs($user)->get(route('admin.funnel-v2.index'))->assertOk()->getContent();

        $cfg = $this->config($html);
        $this->assertFalse($cfg['canEdit']);
        $this->assertFalse($cfg['canQuote']);
        // «Configuración» exige sales-funnel,edit: no se pinta.
        $this->assertStringNotContainsString('data-sap-action="settings"', $html);
        $this->assertStringContainsString('data-sap-action="new-chat"', $html);
    }

    public function test_crear_cotizacion_va_a_cotizaciones_v2_si_aplica_y_si_no_a_la_clasica(): void
    {
        $this->enableFunnelV2();
        $admin = $this->makeAdmin();
        \App\Models\Setting::set('ui.sap_quotes', '0');
        $cfg = $this->config($this->actingAs($admin)->get(route('admin.funnel-v2.index'))->assertOk()->getContent());
        $this->assertSame(route('admin.quotes.create'), $cfg['urls']['quote']);

        \App\Models\Setting::set('ui.sap_quotes', '1');
        $cfg = $this->config($this->actingAs($admin)->get(route('admin.funnel-v2.index'))->assertOk()->getContent());
        $this->assertSame(route('admin.quotes-v2.create'), $cfg['urls']['quote']);
    }

    public function test_404_con_el_interruptor_apagado_o_sin_el_modulo_v2(): void
    {
        $this->makeFunnel();
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.funnel-v2.index'))->assertNotFound();
        $this->actingAs($admin)->getJson(route('admin.funnel-v2.data'))->assertNotFound();

        $this->enableFunnelV2();
        $noV2 = $this->userWith([['sales-funnel', 'view']], 'Sin v2');
        $this->actingAs($noV2)->get(route('admin.funnel-v2.index'))->assertNotFound();
    }

    public function test_403_sin_el_permiso_de_datos(): void
    {
        $this->makeFunnel();
        $this->enableFunnelV2();
        $user = $this->userWith([['sales-funnel-v2', 'view']], 'Solo v2');

        $this->actingAs($user)->getJson(route('admin.funnel-v2.data'))->assertForbidden();
    }

    public function test_sin_embudo_la_pantalla_se_pinta_con_avisos_y_guiones(): void
    {
        $this->enableFunnelV2();

        $html = $this->actingAs($this->makeAdmin())->get(route('admin.funnel-v2.index'))->assertOk()->getContent();

        $this->assertStringContainsString('No hay embudos de WhatsApp configurados', $html);
        $this->assertStringContainsString('Sin embudos configurados', $html);
        $this->assertStringContainsString('<span class="fv2-kpi__v">—</span>', $html);
        $cfg = $this->config($html);
        $this->assertSame([], $cfg['items']);
        $this->assertSame([], $cfg['stages']);
        $this->assertNull($cfg['pipelineId']);
    }

    public function test_embudo_sin_etapas(): void
    {
        $this->enableFunnelV2();
        \App\Models\Pipeline::create(['name' => 'Vacío', 'channel' => 'whatsapp', 'is_default' => true, 'is_active' => true]);

        $this->actingAs($this->makeAdmin())->get(route('admin.funnel-v2.index'))->assertOk()
            ->assertSee('Este embudo no tiene etapas');
    }

    public function test_datos_json_tareas_prioridad_y_responsable(): void
    {
        $this->makeFunnel();
        $this->enableFunnelV2();
        $admin = $this->makeAdmin();
        $mail = $this->emailLead();
        $mail->forceFill(['assigned_to' => $admin->id])->save();
        Task::create([
            'title' => 'Llamar para levantar requerimiento', 'taskable_type' => Lead::class, 'taskable_id' => $mail->id,
            'due_at' => now()->subDays(2), 'priority' => 'alta', 'status' => 'open',
        ]);

        $json = $this->actingAs($admin)->getJson(route('admin.funnel-v2.data'))->assertOk()->json();

        $item = collect($json['items'])->firstWhere('key', 'l' . $mail->id);
        $this->assertSame('vencida', $item['task']['due']);
        $this->assertSame('Llamar para levantar requerimiento', $item['task']['t']);
        $this->assertTrue($item['overdue']);
        $this->assertTrue($item['prio']);
        $this->assertSame($admin->id, $item['agentId']);
        $agent = collect($json['agents'])->firstWhere('id', $admin->id);
        $this->assertSame(1, $agent['load']);
    }

    public function test_la_ficha_del_lead_abre_la_bandeja_clasica_o_la_v2(): void
    {
        $this->makeFunnel();
        $this->enableFunnelV2();
        $admin = $this->makeAdmin();
        $mail = $this->emailLead();

        $item = collect($this->actingAs($admin)->getJson(route('admin.funnel-v2.data'))->json('items'))->firstWhere('key', 'l' . $mail->id);
        $this->assertSame(route('admin.leads-inbox.index', ['lead' => $mail->id, 'from' => 'embudo']), $item['openUrl']);

        if (! Route::has('admin.leads-v2.inbox')) {
            $this->markTestIncomplete('La ruta admin.leads-v2.inbox (agente INBOX) aún no existe en esta rama.');
        }
        \App\Models\Setting::set('ui.sap_leads_mail', '1');
        $this->resetSettingCache();
        $item = collect($this->actingAs($admin)->getJson(route('admin.funnel-v2.data'))->json('items'))->firstWhere('key', 'l' . $mail->id);
        $this->assertSame(route('admin.leads-v2.inbox', ['box' => 'correo', 'lead' => $mail->id]), $item['openUrl']);
    }

    public function test_conversacion_sin_lead_abre_la_ficha_por_open_lead(): void
    {
        $this->makeFunnel();
        $this->enableFunnelV2();
        $conv = WhatsappConversation::create([
            'account_id' => $this->metaAccount()->id, 'pipeline_id' => $this->pipeline->id, 'pipeline_stage_id' => $this->stage['prospectos']->id,
            'contact_phone' => '5218112345678', 'status' => 'open', 'started_at' => now(), 'unread_count' => 2, 'last_message_at' => now(),
        ]);

        $item = collect($this->actingAs($this->makeAdmin())->getJson(route('admin.funnel-v2.data'))->json('items'))->firstWhere('key', 'c' . $conv->id);

        $this->assertNull($item['leadId']);
        $this->assertSame(2, $item['unread']);
        $this->assertSame(0, $item['winMin'], 'sin mensajes del cliente la ventana está cerrada');
        $this->assertSame(route('admin.whatsapp-funnel.open-lead', $conv->id), $item['openUrl']);
        $this->assertSame(route('admin.whatsapp-funnel.move-stage', $conv->id), $item['moveUrl']);
    }
}
