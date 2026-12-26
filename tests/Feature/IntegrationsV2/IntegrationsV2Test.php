<?php

namespace Tests\Feature\IntegrationsV2;

use App\Http\Controllers\Backend\IntegrationsV2\IntegrationsCatalog;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Providers\MercadoPagoSettingsServiceProvider;
use App\Services\MercadoPago\MercadoPagoPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\Feature\DealsV2\DealsV2Helpers;
use Tests\TestCase;

/** Integraciones v2: hoja, ficha, guardado de Mercado Pago y SMTP, probar conexión y quitar claves. */
class IntegrationsV2Test extends TestCase
{
    use DealsV2Helpers, RefreshDatabase;

    private const TOKEN = 'TEST-token-secreto-7c02';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->resetSettingCache();
        foreach (['api', 'checkout_pro'] as $role) {
            config(["services.mercadopago.{$role}.env" => ['access_token' => null, 'public_key' => null, 'webhook_secret' => null]]);
        }
    }

    private function mp(array $api = [], array $pro = []): array
    {
        $empty = ['mode' => 'sandbox', 'sandbox_public_key' => '', 'sandbox_access_token' => '', 'live_public_key' => '', 'live_access_token' => '', 'webhook_secret' => ''];

        return ['api' => $api + $empty, 'checkout_pro' => $pro + $empty];
    }

    private function save(array $body, string $slug = 'mercadopago')
    {
        $res = $this->putJson(route('admin.integrations-v2.update', $slug), $body);
        $this->resetSettingCache();

        return $res;
    }

    private function goodKeys(): array
    {
        return ['sandbox_public_key' => 'TEST-publica', 'sandbox_access_token' => self::TOKEN];
    }

    public function test_permisos(): void
    {
        $this->actingAs($this->userWith([['deals', 'view']], 'SinAjustes'));
        $this->getJson(route('admin.integrations-v2.data'))->assertForbidden();

        $this->actingAs($this->userWith([['settings', 'view']], 'SoloVe'));
        $this->get(route('admin.integrations-v2.show', 'mercadopago'))->assertOk()->assertDontSee('data-iv2-test', false);
        $this->putJson(route('admin.integrations-v2.update', 'mercadopago'), $this->mp($this->goodKeys()))->assertForbidden();
        $this->postJson(route('admin.integrations-v2.test', 'mercadopago'), ['role' => 'api'])->assertForbidden();
        $this->deleteJson(route('admin.integrations-v2.clear-keys'), ['role' => 'api', 'which' => 'live'])->assertForbidden();
        $this->assertSame(0, Setting::where('key', 'like', 'mercadopago.%')->count());
    }

    public function test_hoja_y_todas_las_fichas_se_pintan(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->get(route('admin.integrations-v2.index'))->assertOk()->assertSee('integrations-list.js', false)->assertDontSee('Lista de almacenes')->assertDontSee('data-warehouses-list', false);
        $this->getJson(route('admin.integrations-v2.data'))->assertOk()->assertJsonPath('total', 7)->assertJsonPath('rows.0.status', 'off');
        $this->getJson(route('admin.integrations-v2.data', ['q' => 'whatsapp']))->assertJsonPath('total', 2);
        $this->getJson(route('admin.integrations-v2.data', ['grupo' => 'Correo', 'sort_col' => 'name', 'sort_dir' => 'desc']))
            ->assertJsonPath('total', 2)->assertJsonPath('rows.0.slug', 'correo-smtp');
        foreach (array_keys(IntegrationsCatalog::ITEMS) as $slug) {
            $this->get(route('admin.integrations-v2.show', $slug))->assertOk();
            $edit = $this->get(route('admin.integrations-v2.edit', $slug));
            in_array($slug, IntegrationsCatalog::EDITABLE, true) ? $edit->assertOk() : $edit->assertRedirect(IntegrationsCatalog::classicUrl($slug));
        }
        $this->get('/admin/integraciones-v2/no-existe')->assertNotFound();
    }

    public function test_guarda_cifrado_y_nunca_muestra_la_clave(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->save($this->mp($this->goodKeys()))->assertOk()->assertJsonPath('changed', 2);

        $raw = Setting::where('key', 'mercadopago.api.sandbox_access_token')->value('value');
        $this->assertNotSame(self::TOKEN, $raw);
        $this->assertSame(self::TOKEN, Crypt::decryptString($raw));
        foreach (['show', 'edit'] as $page) {
            $this->get(route("admin.integrations-v2.{$page}", 'mercadopago'))->assertOk()
                ->assertSee('termina en 7c02')->assertDontSee(self::TOKEN)->assertDontSee($raw);
        }
        $log = SystemLog::where('entity_type', 'integration')->sole();
        $this->assertStringContainsString('Access Token de prueba de Tarjeta', $log->description);
        $this->assertStringNotContainsString('secreto', json_encode($log->toArray()));

        // La tienda lee lo mismo: Tarjeta lista, Checkout Pro no.
        (new MercadoPagoSettingsServiceProvider($this->app))->boot();
        $this->assertTrue(MercadoPagoPaymentService::isReady('api'));
        $this->assertFalse(MercadoPagoPaymentService::isReady('checkout_pro'));
        $this->getJson(route('admin.integrations-v2.data'))->assertJsonPath('rows.0.status', 'warn')->assertJsonPath('rows.0.detail', 'Tarjeta lista · falta Checkout Pro');
    }

    public function test_vacio_conserva_la_clave_y_sin_cambios_no_escribe(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->save($this->mp($this->goodKeys()));
        $this->save($this->mp(['sandbox_public_key' => 'TEST-publica']))->assertOk()->assertJsonPath('changed', 0);
        $this->assertSame(self::TOKEN, IntegrationsCatalog::secret('mercadopago.api.sandbox_access_token'));
        $this->assertSame(1, SystemLog::where('entity_type', 'integration')->count());
    }

    public function test_validaciones_de_mercado_pago(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->save($this->mp(['sandbox_access_token' => self::TOKEN]))->assertStatus(422)->assertJsonValidationErrors('api.sandbox_public_key');
        $this->save($this->mp(['mode' => 'live']))->assertStatus(422)->assertJsonValidationErrors('api.live_access_token');
        $this->save($this->mp(['live_access_token' => self::TOKEN]))->assertStatus(422)->assertJsonValidationErrors('api.live_access_token');
        $this->save($this->mp(['mode' => 'otro']))->assertStatus(422)->assertJsonPath('errors', ['api.mode' => ['Elige Pruebas o Producción.']]);
        $this->assertSame(0, Setting::where('key', 'like', 'mercadopago.%')->count());

        // Tarjeta sin configurar no impide guardar Checkout Pro, que no necesita Public Key.
        $this->save($this->mp([], ['sandbox_access_token' => self::TOKEN]))->assertOk();
    }

    public function test_quitar_claves_apaga_el_pago_aunque_la_configuracion_este_en_cache(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->save($this->mp($this->goodKeys()));
        (new MercadoPagoSettingsServiceProvider($this->app))->boot(); // deja la clave en config, como config:cache

        $this->deleteJson(route('admin.integrations-v2.clear-keys'), ['role' => 'api', 'which' => 'sandbox'])->assertOk();
        $this->resetSettingCache();
        (new MercadoPagoSettingsServiceProvider($this->app))->boot();
        $this->assertFalse(MercadoPagoPaymentService::isReady('api'));
        $this->assertNull(IntegrationsCatalog::secret('mercadopago.api.sandbox_access_token'));
        $this->deleteJson(route('admin.integrations-v2.clear-keys'), ['role' => 'api', 'which' => 'todo'])->assertStatus(422);
    }

    public function test_el_env_sigue_de_respaldo(): void
    {
        config(['services.mercadopago.checkout_pro.env' => ['access_token' => 'APP_USR-servidor', 'public_key' => null, 'webhook_secret' => null]]);
        (new MercadoPagoSettingsServiceProvider($this->app))->boot();
        $this->assertTrue(MercadoPagoPaymentService::isReady('checkout_pro'));
        $this->assertTrue(IntegrationsCatalog::mpRole('checkout_pro')['from_env']);
    }

    public function test_una_sola_firma_avisa_que_la_otra_se_rechaza(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->assertSame(['warn', 'warn'], array_values(array_column(IntegrationsCatalog::mpWebhookState(IntegrationsCatalog::mp()), 1)));
        $this->save($this->mp($this->goodKeys() + ['webhook_secret' => 'firma-larga-de-prueba'], ['sandbox_access_token' => self::TOKEN]))->assertOk();
        $this->assertSame(['ok', 'bad'], array_values(array_column(IntegrationsCatalog::mpWebhookState(IntegrationsCatalog::mp()), 1)));
        $this->get(route('admin.integrations-v2.show', 'mercadopago'))->assertSee('sus avisos se rechazan');
    }

    public function test_probar_conexion_de_mercado_pago(): void
    {
        $this->actingAs($this->makeAdmin());
        $url = route('admin.integrations-v2.test', 'mercadopago');
        $this->postJson($url, ['role' => 'api'])->assertOk()->assertJsonPath('ok', false);
        Http::assertNothingSent();

        $this->save($this->mp($this->goodKeys()));
        Http::fake(['api.mercadopago.com/users/me' => Http::sequence()->push(['site_id' => 'MLM'])->push([], 401)]);
        $this->postJson($url, ['role' => 'api'])->assertJsonPath('ok', true);
        $this->postJson($url, ['role' => 'api'])->assertJsonPath('ok', false)->assertDontSee(self::TOKEN);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->hasHeader('Authorization', 'Bearer ' . self::TOKEN));
    }

    public function test_smtp_guarda_valida_y_no_muestra_la_contrasena(): void
    {
        $this->actingAs($this->makeAdmin());
        $ok = ['mail_host' => 'smtp.example.com', 'mail_port' => '465', 'mail_encryption' => 'ssl', 'mail_username' => 'u@example.com',
            'mail_password' => 'clave-muy-larga-99', 'mail_from_address' => 'u@example.com'];
        $this->save(['mail_port' => '99999', 'mail_from_address' => 'x'] + $ok, 'correo-smtp')->assertStatus(422)->assertJsonValidationErrors(['mail_port', 'mail_from_address']);
        $this->save($ok, 'correo-smtp')->assertOk();
        $this->assertSame('clave-muy-larga-99', IntegrationsCatalog::secret('mail.password'));
        $this->assertSame(465, Setting::get('mail.port'));
        $this->get(route('admin.integrations-v2.edit', 'correo-smtp'))->assertOk()->assertDontSee('clave-muy-larga')->assertDontSee('ga-99');
        $this->save(['mail_password' => ''] + $ok, 'correo-smtp')->assertOk()->assertJsonPath('changed', 0);
        $this->assertSame(['ok', 'u@example.com'], IntegrationsCatalog::state('correo-smtp'));
    }

    public function test_el_menu_abre_la_nueva_y_la_clasica_sigue(): void
    {
        $this->actingAs($this->makeAdmin());
        // Directorios: abre la vista nueva y ya no lleva la etiqueta «Pendiente».
        Setting::set('ui.sap_nav_only_v2', '1');
        $this->resetSettingCache();
        $tree = $this->getJson(route('admin.nav.tree'))->assertOk()->json();
        $found = null;
        $walk = function ($node) use (&$walk, &$found) {
            if (! is_array($node)) {
                return;
            }
            if (($node['key'] ?? null) === 'ecommerce.integrations' || ($node['key'] ?? null) === 'integrations') {
                $found = $node;
            }
            array_map($walk, $node);
        };
        $walk($tree);
        $this->assertNotNull($found);
        $this->assertNull($found['status'] ?? null);
        $this->assertStringContainsString('integraciones-v2', json_encode($found));
        $this->get(route('admin.integrations.index', ['panel' => 'mercadopago']))->assertOk();
        $this->put(route('admin.integrations.update-mercadopago'), ['mercadopago' => $this->mp()])->assertRedirect();
        $this->assertSame(1, SystemLog::where('entity_type', 'integration')->count());
    }

    public function test_recorrido_a_la_izquierda_de_las_notificaciones(): void
    {
        $this->actingAs($this->makeAdmin());
        foreach ([['admin.integrations-v2.index', []], ['admin.integrations-v2.show', ['mercadopago']], ['admin.integrations-v2.show', ['correo-smtp']], ['admin.integrations-v2.show', ['api']]] as [$name, $args]) {
            $this->get(route($name, $args))->assertOk()->assertSeeInOrder(['data-sap-tour', 'id="eqNotifBtn"', 'id="sapTourData"', 'sap-tour.js'], false);
        }
        $this->get(route('admin.dashboard'))->assertDontSee('data-sap-tour', false);
    }
}
