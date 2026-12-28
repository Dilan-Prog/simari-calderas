<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Setting;
use App\Support\TrafficChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «Llegó por»: agregar y renombrar opciones, y lo que venía de «¿Cómo nos conoció?». */
class ClientSourcesTest extends TestCase
{
    use ClientsV2Helpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettings();
        Setting::set('ui.sap_clients', '1');
    }

    protected function tearDown(): void
    {
        $this->resetSettings(); // la caché estática vive entre pruebas
        parent::tearDown();
    }

    private function resetSettings(): void
    {
        (new \ReflectionClass(Setting::class))->setStaticPropertyValue('cache', []);
        \Illuminate\Support\Facades\Cache::flush();
    }

    public function test_rechaza_repetidas_vacias_y_la_lista_vieja(): void
    {
        $this->actingAs($this->makeAdmin());
        $url = route('admin.clients-v2.f4.store', 'channel');
        $this->postJson($url, ['name' => 'llamada'])->assertStatus(422)->assertJsonPath('errors.name.0', 'Ya existe la opción «Llamada».');
        $this->postJson($url, ['name' => ''])->assertStatus(422);
        $this->postJson($url, ['name' => '2026'])->assertCreated()->assertJsonPath('row.id', 'op_2026');
        $this->putJson(route('admin.clients-v2.f4.update', ['channel', 'nada']), ['name' => 'X'])->assertNotFound();
        $this->postJson(route('admin.clients-v2.f4.store', 'doc'), ['name' => 'X'])->assertStatus(405);
        $this->getJson(route('admin.clients-v2.f4', 'src'))->assertNotFound();
    }

    /** «¿Cómo nos conoció?» se unió a «Llegó por»: pasan opciones y datos sin pisar lo que ya tenía origen. */
    public function test_la_migracion_pasa_las_opciones_y_los_datos(): void
    {
        Setting::set('clients.sources', ['google_organico' => 'Google Organico', 'cliente_existente' => 'Cliente existente']);
        $ids = [];
        foreach (['web', 'whatsapp', 'admin', 'correo', 'campaña', 'referido', 'google_organico', 'cliente_existente', 'lead:formulario', 'lead:manual'] as $source) {
            $ids[$source] = $this->makeCustomer(['source' => $source, 'rfc' => null])->id;
        }
        $known = $this->makeCustomer(['source' => 'referido', 'channel' => 'google_ads', 'rfc' => null])->id;

        $migration = require database_path('migrations/2026_12_29_100000_move_customer_source_to_channel.php');
        $migration->up();
        $migration->up(); // repetirla no duplica nada

        $got = array_map(fn ($id) => Customer::find($id)->channel, $ids);
        $this->assertSame(['web' => 'web', 'whatsapp' => 'whatsapp', 'admin' => null, 'correo' => 'correo', 'campaña' => 'campana', 'referido' => 'recomendacion',
            'google_organico' => 'google_organico', 'cliente_existente' => 'cliente_existente', 'lead:formulario' => 'web', 'lead:manual' => null], $got);
        $this->assertSame('google_ads', Customer::find($known)->channel);
        $this->assertSame('referido', Customer::find($ids['referido'])->source);
        $this->assertSame(1, count(array_keys(TrafficChannel::all(), 'Cliente existente')));
        $this->assertNotContains('Google Organico', TrafficChannel::all());
    }

    public function test_al_convertir_un_lead_sin_visita_llego_por_sale_de_su_medio(): void
    {
        $wa = app(\App\Services\LeadService::class)->convertToCustomer(Lead::create(['source' => 'whatsapp', 'status' => 'nuevo', 'contact_name' => 'Ana']));
        $this->assertSame('whatsapp', $wa->fresh()->channel);
        $ads = app(\App\Services\LeadService::class)->convertToCustomer(Lead::create(['source' => 'whatsapp', 'status' => 'nuevo', 'contact_name' => 'Eva', 'channel' => 'google_ads']));
        $this->assertSame('google_ads', $ads->fresh()->channel);

        $this->actingAs($this->makeAdmin());
        $lead = Lead::create(['source' => 'whatsapp', 'status' => 'nuevo', 'contact_name' => 'Luis', 'channel' => 'google_ads']);
        $this->get(route('admin.leads-inbox.customer.form', $lead))->assertOk()->assertSee('Llegó por')->assertDontSee('Origen del cliente');
        $this->postJson(route('admin.leads-inbox.customer.store', $lead), ['full_name' => 'Luis R', 'channel' => 'recomendacion'])->assertOk();
        $c = Customer::latest('id')->first();
        $this->assertSame(['recomendacion', true], [$c->channel, $c->channel_manual]);
    }

    public function test_agregar_renombrar_y_usar_una_opcion(): void
    {
        $this->actingAs($this->makeAdmin());
        $code = $this->postJson(route('admin.clients-v2.f4.store', 'channel'), ['name' => 'Feria Industrial de Calderas y Vapor León'])->assertCreated()->json('row.id');
        $this->assertLessThanOrEqual(30, strlen($code)); // tamaño de la columna
        $this->postJson(route('admin.clients-v2.f4.store', 'channel'), ['name' => 'google ads'])->assertStatus(422);

        $c = $this->makeCustomer();
        $this->postJson(route('admin.clients-v2.cells'), ['changes' => [['id' => $c->id, 'field' => 'channel', 'value' => $code]]])->assertOk();
        $this->assertSame($code, $c->fresh()->channel);
        $this->putJson(route('admin.clients-v2.f4.update', ['channel', $code]), ['name' => 'Expo León'])->assertOk();
        $this->putJson(route('admin.clients-v2.f4.update', ['channel', 'google_ads']), ['name' => 'Anuncio de Google'])->assertOk();
        $this->assertSame('Expo León', $c->fresh()->channel_label);
        $this->assertSame('google_ads', TrafficChannel::classify(['gclid' => 'x'], null));
        $this->assertSame('Anuncio de Google', TrafficChannel::detected()['google_ads']);
        $this->assertArrayNotHasKey($code, TrafficChannel::detected());

        $this->getJson(route('admin.clients-v2.f4', 'channel'))->assertOk()->assertJsonPath('allowCreate', true)->assertJsonPath('rows.0.label', 'Expo León');
        $this->getJson(route('admin.clients-v2.data', ['channel' => $code]))->assertOk()->assertJsonCount(1, 'rows');

        Lead::create(['source' => 'manual', 'status' => 'nuevo', 'contact_name' => 'Lead', 'channel' => $code, 'last_activity_at' => now()]);
        $this->get(route('admin.ad-tracking.index'))->assertOk()->assertSee('Expo León');

        $reader = $this->userWith([['clients', 'view'], ['clients-v2', 'view']]);
        $this->actingAs($reader)->getJson(route('admin.clients-v2.f4', 'channel'))->assertOk()->assertJsonMissingPath('allowCreate');
        $this->postJson(route('admin.clients-v2.f4.store', 'channel'), ['name' => 'Otra'])->assertForbidden();
    }
}
