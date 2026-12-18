<?php

namespace Tests\Feature\FunnelV2;

use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Setting;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Embudo de Venta v2: endpoints JSON propios (asignar lead, convertir en negocio, configuración) y los clásicos que reutiliza. */
class ActionsTest extends TestCase
{
    use RefreshDatabase;
    use FunnelV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
        $this->makeFunnel();
        $this->enableFunnelV2();
    }

    private function dealsPipeline(): Pipeline
    {
        $p = Pipeline::create(['name' => 'Negocios B2B', 'channel' => Pipeline::CHANNEL_DEALS, 'is_default' => true, 'is_active' => true]);
        PipelineStage::create(['pipeline_id' => $p->id, 'name' => 'Calificación', 'slug' => 'calificacion', 'order' => 0]);

        return $p;
    }

    public function test_asignar_lead_mueve_tambien_la_conversacion(): void
    {
        $admin = $this->makeAdmin();
        $agent = $this->makeAdmin();
        $lead = $this->whatsappLead();

        $this->actingAs($admin)->postJson(route('admin.funnel-v2.lead.assign', $lead), ['assigned_to' => $agent->id])
            ->assertOk()->assertJson(['success' => true, 'assigned_to' => $agent->id]);

        $this->assertSame($agent->id, $lead->fresh()->assigned_to);
        $this->assertSame($agent->id, WhatsappConversation::find($lead->whatsapp_conversation_id)->assigned_user_id);

        $this->actingAs($admin)->postJson(route('admin.funnel-v2.lead.assign', $lead), ['assigned_to' => null])->assertOk();
        $this->assertNull($lead->fresh()->assigned_to);
    }

    public function test_asignar_valida_el_usuario(): void
    {
        $lead = $this->emailLead();
        $this->actingAs($this->makeAdmin())->postJson(route('admin.funnel-v2.lead.assign', $lead), ['assigned_to' => 999999])
            ->assertStatus(422)->assertJsonValidationErrors('assigned_to');
    }

    public function test_escrituras_exigen_sales_funnel_edit(): void
    {
        $lead = $this->emailLead();
        $viewer = $this->userWith([['sales-funnel', 'view'], ['sales-funnel-v2', 'view']]);

        $this->actingAs($viewer)->postJson(route('admin.funnel-v2.lead.assign', $lead), ['assigned_to' => null])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('admin.funnel-v2.lead.deal', $lead), ['name' => 'X', 'pipeline_id' => 1])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('admin.funnel-v2.settings'), [])->assertForbidden();

        $editor = $this->userWith([['sales-funnel', 'view'], ['sales-funnel', 'edit'], ['sales-funnel-v2', 'view']], 'Editor');
        $this->actingAs($editor)->postJson(route('admin.funnel-v2.lead.assign', $lead), ['assigned_to' => null])->assertOk();
    }

    public function test_convertir_lead_en_negocio_con_nombre_embudo_y_monto(): void
    {
        $pipe = $this->dealsPipeline();
        $lead = $this->whatsappLead();

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.funnel-v2.lead.deal', $lead), [
            'name' => 'Caldera 50 BHP · Hotel Sierra', 'pipeline_id' => $pipe->id, 'amount' => '486000',
        ])->assertOk()->assertJson(['success' => true]);

        $deal = Deal::findOrFail($res->json('deal.id'));
        $this->assertSame('Caldera 50 BHP · Hotel Sierra', $deal->name);
        $this->assertEquals(486000, (float) $deal->amount);
        $this->assertSame($lead->id, (int) $deal->lead_id);
        $this->assertSame($deal->id, (int) $lead->fresh()->deal_id);
        $this->assertSame($deal->id, (int) WhatsappConversation::find($lead->whatsapp_conversation_id)->deal_id);
        $this->assertNotEmpty($res->json('redirect'));

        // Segunda vez: ya tiene negocio.
        $this->actingAs($this->makeAdmin())->postJson(route('admin.funnel-v2.lead.deal', $lead->fresh()), [
            'name' => 'Otro', 'pipeline_id' => $pipe->id,
        ])->assertStatus(422);
    }

    public function test_convertir_valida_nombre_y_embudo_de_negocios(): void
    {
        $lead = $this->emailLead();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->postJson(route('admin.funnel-v2.lead.deal', $lead), ['pipeline_id' => $this->dealsPipeline()->id])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        // El embudo de WhatsApp no es de Negocios.
        $this->actingAs($admin)->postJson(route('admin.funnel-v2.lead.deal', $lead), ['name' => 'X', 'pipeline_id' => $this->pipeline->id])
            ->assertStatus(422)->assertJsonValidationErrors('pipeline_id');
        $this->assertNull($lead->fresh()->deal_id);
    }

    public function test_configuracion_guarda_la_cuenta_preferida(): void
    {
        $acc = $this->metaAccount();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->postJson(route('admin.funnel-v2.settings'), ['whatsapp_account_id' => $acc->id])
            ->assertOk()->assertJson(['success' => true]);
        $this->resetSettingCache();
        $this->assertSame((string) $acc->id, (string) Setting::get('funnel.whatsapp_account_id'));
        $this->assertSame($acc->id, WhatsappAccount::funnelDefault()?->id);

        $off = WhatsappAccount::create(['name' => 'Vieja', 'phone_number' => '+1 555 999 0000', 'connection_type' => 'cloud_api', 'is_active' => false]);
        $this->actingAs($admin)->postJson(route('admin.funnel-v2.settings'), ['whatsapp_account_id' => $off->id])
            ->assertStatus(422)->assertJsonValidationErrors('whatsapp_account_id');

        $this->actingAs($admin)->postJson(route('admin.funnel-v2.settings'), ['whatsapp_account_id' => null])->assertOk();
        $this->resetSettingCache();
        $this->assertNull(WhatsappAccount::funnelDefault());
    }

    public function test_mover_la_tarjeta_usa_los_endpoints_clasicos(): void
    {
        $admin = $this->makeAdmin();
        $mail = $this->emailLead();
        $wa = $this->whatsappLead();

        $items = collect($this->actingAs($admin)->getJson(route('admin.funnel-v2.data'))->json('items'))->keyBy('key');

        $this->actingAs($admin)->postJson($items['l' . $mail->id]['moveUrl'], ['to_stage_id' => $this->stage['calificado']->id])->assertOk();
        $this->actingAs($admin)->postJson($items['c' . $wa->whatsapp_conversation_id]['moveUrl'], ['to_stage_id' => $this->stage['ganada']->id])->assertOk();

        $items = collect($this->actingAs($admin)->getJson(route('admin.funnel-v2.data'))->json('items'))->keyBy('key');
        $this->assertSame($this->stage['calificado']->id, $items['l' . $mail->id]['stageId']);
        $this->assertSame($this->stage['ganada']->id, $items['c' . $wa->whatsapp_conversation_id]['stageId']);
    }
}
