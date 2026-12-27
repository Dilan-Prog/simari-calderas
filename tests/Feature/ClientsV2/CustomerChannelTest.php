<?php

namespace Tests\Feature\ClientsV2;

use App\Models\AdVisit;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Setting;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «Llegó por» se puede corregir a mano en leads y clientes, y pasa del lead al cliente. */
class CustomerChannelTest extends TestCase
{
    use ClientsV2Helpers;
    use RefreshDatabase;

    private const UUID = '44444444-4444-4444-8444-444444444444';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        \Illuminate\Support\Facades\Cache::flush();
        Setting::set('ui.sap_clients', '1');
        Setting::set('ui.sap_leads', '1');
    }

    private function visit(string $channel = 'google_organico'): AdVisit
    {
        return AdVisit::create(['visitor_uuid' => self::UUID, 'channel' => $channel, 'first_channel' => $channel, 'page_url' => 'https://e.test/nosotros',
            'first_seen_at' => now(), 'last_seen_at' => now(), 'expires_at' => now()->addDays(90)]);
    }

    private function lead(array $data = []): Lead
    {
        return app(LeadService::class)->capture($data + ['name' => 'Ana López', 'phone' => '4491112233', 'source' => 'whatsapp', 'skip_arrival_task' => true]);
    }

    public function test_el_origen_pasa_del_lead_al_cliente_y_sobrevive_a_la_visita(): void
    {
        $visit = $this->visit();
        $lead = $this->lead(['visitor_uuid' => self::UUID]);
        $customer = app(LeadService::class)->convertToCustomer($lead);
        $visit->delete();

        $customer = $customer->fresh();
        $this->assertSame('google_organico', $customer->channel);
        $this->assertSame('https://e.test/nosotros', $customer->channel_page);
        $this->assertFalse($customer->channel_manual);
    }

    public function test_corregir_el_lead_corrige_al_cliente_y_una_visita_nueva_no_lo_cambia(): void
    {
        $lead = $this->lead();
        $customer = app(LeadService::class)->convertToCustomer($lead);
        $this->assertNull($customer->fresh()->channel);

        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.cells'), ['changes' => [
            ['id' => $lead->id, 'field' => 'channel', 'value' => 'whatsapp'],
        ]])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('WhatsApp orgánico', $lead->fresh()->channel_label);
        $this->assertSame('whatsapp', $customer->fresh()->channel);

        $this->visit('google_ads');
        $again = $this->lead(['visitor_uuid' => self::UUID]);
        $this->assertSame($lead->id, $again->id);
        $this->assertSame('whatsapp', $again->fresh()->channel);
        $this->assertSame('google_ads', $again->fresh()->first_channel);

        $this->postJson(route('admin.leads-v2.cells'), ['changes' => [['id' => $lead->id, 'field' => 'channel', 'value' => 'inventado']]])
            ->assertOk()->assertJsonPath('ok', false);
    }

    public function test_correccion_en_un_lead_ligado_a_la_misma_visita_reemplaza_lo_detectado(): void
    {
        $this->visit();
        $lead = $this->lead(['visitor_uuid' => self::UUID]);
        $lead->update(['channel' => 'recomendacion', 'channel_manual' => true]);

        $this->assertSame('recomendacion', app(LeadService::class)->convertToCustomer($lead)->fresh()->channel);
    }

    public function test_se_conserva_el_primer_origen_y_lo_corregido_en_el_cliente(): void
    {
        $customer = $this->makeCustomer(['channel' => 'google_ads']);
        $lead = $this->lead(['customer_id' => $customer->id]);
        $lead->update(['channel' => 'whatsapp', 'channel_manual' => true]);
        $this->assertSame('google_ads', $customer->fresh()->channel);

        $other = $this->makeCustomer();
        $lead2 = $this->lead(['phone' => '4490000000', 'customer_id' => $other->id]);
        $lead2->update(['channel' => 'redes']);
        $this->assertSame('redes', $other->fresh()->channel);

        $this->actingAs($this->makeAdmin())->postJson(route('admin.clients-v2.cells'), ['changes' => [
            ['id' => $other->id, 'field' => 'channel', 'value' => 'llamada'],
        ]])->assertOk()->assertJsonPath('ok', true);
        $lead2->update(['channel' => 'correo', 'channel_manual' => true]);
        $this->assertSame('llamada', $other->fresh()->channel);
        $this->assertTrue($other->fresh()->channel_manual);
    }

    public function test_alta_en_la_tienda_toma_su_visita_pero_un_cliente_viejo_no(): void
    {
        $this->visit('redes');
        $new = $this->makeCustomer();
        $new->update(['visitor_uuid' => self::UUID]);
        $this->assertSame('redes', $new->fresh()->channel);

        $old = $this->makeCustomer(['created_at' => now()->subYear()]);
        $old->update(['visitor_uuid' => self::UUID]);
        $this->assertNull($old->fresh()->channel);
    }

    public function test_ficha_lista_y_filtro_de_clientes(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer(['channel' => 'google_organico', 'channel_page' => 'https://e.test/x']);
        $this->makeCustomer(['company' => 'Otra']);

        $this->actingAs($admin)->getJson(route('admin.clients-v2.data', ['channel' => 'google_organico', 'sort_col' => 'channel']))
            ->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.channel_label', 'Google orgánico');
        $this->getJson(route('admin.clients-v2.data', ['cf' => ['channel' => '__null__']]))->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson(route('admin.clients-v2.f4', 'channel'))->assertOk()->assertSee('WhatsApp org');
        $this->get(route('admin.clients-v2.show', $c->id))->assertOk()->assertSee('Llegó por')->assertSee('https://e.test/x');
        $this->get(route('admin.clients-v2.show', [$c->id, 'modo' => 'editar']))->assertOk();
        $this->get(route('admin.clients-v2.export', ['cols' => ['company', 'channel']]))->assertOk();

        $form = ['name' => 'Ana L', 'company' => 'ACME', 'phone' => '4491112233', 'src' => 'web', 'status' => 'active', 'same' => true];
        $this->putJson(route('admin.clients-v2.update', $c->id), $form)->assertOk();
        $this->assertFalse($c->fresh()->channel_manual);
        $this->putJson(route('admin.clients-v2.update', $c->id), $form + ['channel' => 'whatsapp'])->assertOk()->assertJsonPath('values.channel', 'whatsapp');
        $this->assertTrue($c->fresh()->channel_manual);
        $this->putJson(route('admin.clients-v2.update', $c->id), $form + ['channel' => 'nada'])->assertStatus(422);
    }

    public function test_ficha_del_lead_guarda_la_correccion(): void
    {
        $this->actingAs($this->makeAdmin());
        $lead = $this->lead();
        $this->get(route('admin.leads-v2.edit', $lead))->assertOk()->assertSee('WhatsApp orgánico')->assertSee('fld-channel', false);
        $this->putJson(route('admin.leads-v2.update', $lead), ['name' => 'Ana', 'phone' => '4491112233', 'channel' => 'whatsapp'])->assertOk();
        $this->assertTrue($lead->fresh()->channel_manual);
        $this->get(route('admin.leads-v2.show', $lead))->assertOk()->assertSee('corregido a mano');
        $this->putJson(route('admin.leads-v2.update', $lead), ['name' => 'Ana', 'phone' => '4491112233', 'channel' => null])->assertOk();
        $this->assertNull($lead->fresh()->channel);
        $this->assertFalse($lead->fresh()->channel_manual);
    }
}
