<?php

namespace Tests\Feature\Api;

use App\Models\AdVisit;
use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Services\LeadService;
use App\Services\WhatsappService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrafficChannelTest extends TestCase
{
    use RefreshDatabase;

    private const UUID = '33333333-3333-4333-8333-333333333333';

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/143.0 Safari/537.36';

    private function visit(array $data = [], string $ua = self::CHROME): \Illuminate\Testing\TestResponse
    {
        return $this->withHeader('User-Agent', $ua)->postJson('/api/v1/ad-tracking/visit', $data + [
            'visitor_uuid' => self::UUID, 'landing_url' => 'https://equiterm.test/producto/caldera?x=1',
        ])->assertOk();
    }

    private function whatsapp(string $text, string $phone = '5215598765432'): Lead
    {
        $account = WhatsappAccount::firstOrCreate(['name' => 'QR'], ['phone_number' => '+52 55 9876 0000', 'connection_type' => 'baileys_qr', 'is_active' => true]);
        app(WhatsappService::class)->ingestInboundMessage($account, $phone, ['content' => $text]);

        return Lead::latest('id')->first();
    }

    public function test_visita_organica_se_registra_y_llega_al_lead_de_whatsapp(): void
    {
        $ref = $this->visit(['referrer' => 'https://www.google.com.mx/'])->json('ref');

        $this->assertMatchesRegularExpression(AdVisit::REF_PATTERN, $ref);
        $visit = AdVisit::first();
        $this->assertSame('google_organico', $visit->channel);
        $this->assertSame('google.com.mx', $visit->referrer);
        $this->assertSame('https://equiterm.test/producto/caldera', $visit->page_url);
        $this->assertNull($visit->landing_url);

        $lead = $this->whatsapp("Hola, me interesa cotizar este producto\n\nRef: {$ref}");

        $this->assertSame('whatsapp', $lead->source);
        $this->assertSame('google_organico', $lead->channel);
        $this->assertSame('google_organico', $lead->first_channel);
        $this->assertSame('https://equiterm.test/producto/caldera', $lead->channel_page);
        $this->assertSame(self::UUID, $lead->visitor_uuid);
        $this->assertNull($lead->last_click);
    }

    public function test_whatsapp_directo_o_con_folio_inventado_queda_sin_dato(): void
    {
        $this->assertNull($this->whatsapp('Hola, buenas tardes')->channel);
        $this->assertNull($this->whatsapp('Ref: WEB-ZZZZZZ', '5215511112222')->channel);
    }

    public function test_volver_directo_no_borra_el_canal(): void
    {
        $ref = $this->visit(['referrer' => 'https://www.google.com/'])->json('ref');
        $this->assertSame($ref, $this->visit()->json('ref'));

        $this->assertSame(1, AdVisit::count());
        $this->assertSame('google_organico', AdVisit::first()->channel);
    }

    public function test_organico_despues_de_anuncio_conserva_el_clic_y_su_fecha(): void
    {
        $this->travelTo(now()->subDays(10)->startOfSecond());
        $clickAt = now();
        $this->visit(['gclid' => 'G-1', 'utm_campaign' => 'calderas']);
        $this->travelBack();
        $ref = $this->visit(['referrer' => 'https://www.google.com/', 'landing_url' => 'https://equiterm.test/otra'])->json('ref');

        $visit = AdVisit::first();
        $this->assertSame(['google_ads', 'google_organico'], [$visit->first_channel, $visit->channel]);
        $this->assertSame('G-1', $visit->gclid);
        $this->assertStringContainsString('/producto/caldera', $visit->landing_url);

        $lead = $this->whatsapp("Ref: {$ref}");
        $this->assertSame('G-1', $lead->gclid);
        $this->assertTrue($clickAt->equalTo($lead->click_at));
        $this->assertSame(['google_ads', 'google_organico'], [$lead->first_channel, $lead->channel]);
    }

    public function test_anuncio_despues_de_organico_guarda_el_primer_clic(): void
    {
        $this->visit(['referrer' => 'https://www.google.com/']);
        $ref = $this->visit(['gclid' => 'G-2'])->json('ref');

        $lead = $this->whatsapp("Ref: {$ref}");
        $this->assertSame('G-2', $lead->first_click['gclid']);
        $this->assertSame('G-2', $lead->gclid);
        $this->assertSame(['google_organico', 'google_ads'], [$lead->first_channel, $lead->channel]);
    }

    public function test_clics_de_otras_redes_llegan_al_lead(): void
    {
        $this->travelTo(now()->startOfSecond());
        $at = now()->toIso8601String();
        $this->visit(['fbclid' => 'FB-1']);
        $visit = AdVisit::first();
        $this->assertSame(['redes', 'Facebook / Instagram'], [$visit->channel, $visit->referrer]);
        $this->assertNull($visit->ad_click_at);

        $this->travel(1)->hours();
        $ref = $this->visit(['fbclid' => 'FB-1', 'ttclid' => 'TT-1'])->json('ref');
        $lead = $this->whatsapp("Ref: {$ref}");

        $this->assertSame('FB-1', $lead->click_ids['fbclid']['value']);
        $this->assertSame($at, $lead->click_ids['fbclid']['at']);
        $this->assertSame('TT-1', $lead->click_ids['ttclid']['value']);
        $this->assertSame(['redes', 'redes_ads'], [$lead->first_channel, $lead->channel]);
        $this->assertNull($lead->gclid);
    }

    public function test_calculadora_conserva_el_canal(): void
    {
        $this->visit(['referrer' => 'https://www.google.com/']);
        $this->postJson('/api/v1/pool-calculator/leads', ['visitor_uuid' => self::UUID, 'payload' => ['datos' => ['ciudad' => 'León']]])->assertOk();

        $this->assertSame('google_organico', Lead::first()->channel);
    }

    public function test_los_robots_no_se_registran(): void
    {
        $this->visit(['referrer' => 'https://www.google.com/'], 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');

        $this->assertSame(0, AdVisit::count());
    }

    public function test_el_panel_muestra_y_filtra_por_canal(): void
    {
        $this->withoutVite();
        $ref = $this->visit(['referrer' => 'https://www.google.com/'])->json('ref');
        $this->whatsapp("Ref: {$ref}");
        $this->whatsapp('Hola', '5215511112222');
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);
        $admin = User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555', 'email' => 'admin@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);

        $this->actingAs($admin)->get(route('admin.ad-tracking.index'))->assertOk()->assertSee('Google orgánico')->assertSee('Sin dato')->assertSee($ref);
        $this->actingAs($admin)->get(route('admin.ad-tracking.index', ['channel' => 'redes']))->assertOk()->assertDontSee($ref);
        $this->actingAs($admin)->get(route('admin.ad-tracking.show', AdVisit::first()))->assertOk()->assertSee('Google orgánico')->assertSee($ref);
    }

    public function test_captura_manual_sin_visita_no_inventa_canal(): void
    {
        $this->assertNull(app(LeadService::class)->capture(['source' => 'manual', 'name' => 'Ana', 'phone' => '5512345678'])->channel);
    }
}
