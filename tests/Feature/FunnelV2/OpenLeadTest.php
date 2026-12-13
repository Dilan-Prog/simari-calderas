<?php

namespace Tests\Feature\FunnelV2;

use App\Models\Lead;
use App\Models\Setting;
use App\Models\WhatsappConversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * WhatsappFunnelController::openLead (la «Ficha del lead» de una conversación): con el Inbox v2 encendido para
 * la bandeja del lead redirige a admin.leads-v2.inbox; si no, a la bandeja clásica como siempre.
 */
class OpenLeadTest extends TestCase
{
    use RefreshDatabase;
    use FunnelV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
        $this->makeFunnel();
    }

    public function test_sin_inbox_v2_va_a_la_bandeja_clasica(): void
    {
        $lead = $this->whatsappLead();
        $conv = WhatsappConversation::findOrFail($lead->whatsapp_conversation_id);

        $this->actingAs($this->makeAdmin())->get(route('admin.whatsapp-funnel.open-lead', ['conversation' => $conv->id, 'embed' => 1]))
            ->assertRedirect(route('admin.leads-inbox.index', ['lead' => $lead->id, 'from' => 'embudo', 'embed' => 1]));
    }

    public function test_conversacion_sin_lead_crea_el_lead_y_abre_la_ficha(): void
    {
        $conv = WhatsappConversation::create([
            'account_id' => $this->metaAccount()->id, 'pipeline_id' => $this->pipeline->id, 'pipeline_stage_id' => $this->stage['prospectos']->id,
            'contact_phone' => '5218112345678', 'status' => 'open', 'started_at' => now(), 'unread_count' => 0,
        ]);

        $res = $this->actingAs($this->makeAdmin())->get(route('admin.whatsapp-funnel.open-lead', $conv->id));

        $lead = Lead::where('whatsapp_conversation_id', $conv->id)->firstOrFail();
        $res->assertRedirect(route('admin.leads-inbox.index', ['lead' => $lead->id, 'from' => 'embudo']));
    }

    public function test_con_inbox_v2_de_entrada_encendido_va_al_inbox_v2(): void
    {
        if (! Route::has('admin.leads-v2.inbox')) {
            $this->markTestIncomplete('La ruta admin.leads-v2.inbox (agente INBOX) aún no existe en esta rama.');
        }
        Setting::set('ui.sap_leads_entry', '1');
        $this->resetSettingCache();
        $lead = $this->whatsappLead();

        $this->actingAs($this->makeAdmin())->get(route('admin.whatsapp-funnel.open-lead', ['conversation' => $lead->whatsapp_conversation_id, 'embed' => 1]))
            ->assertRedirect(route('admin.leads-v2.inbox', ['box' => 'entrada', 'lead' => $lead->id, 'embed' => 1]));
    }

    public function test_el_inbox_v2_de_correo_no_aplica_a_un_lead_de_whatsapp(): void
    {
        Setting::set('ui.sap_leads_mail', '1');
        $this->resetSettingCache();
        $lead = $this->whatsappLead();

        $this->actingAs($this->makeAdmin())->get(route('admin.whatsapp-funnel.open-lead', $lead->whatsapp_conversation_id))
            ->assertRedirect(route('admin.leads-inbox.index', ['lead' => $lead->id, 'from' => 'embudo']));
    }
}
