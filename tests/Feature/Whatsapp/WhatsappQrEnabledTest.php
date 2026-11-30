<?php

namespace Tests\Feature\Whatsapp;

use App\Models\Role;
use App\Models\User;
use App\Models\WhatsappAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * La vía WhatsApp QR (Baileys) está activa junto a la API oficial de Meta: rutas del QR
 * registradas, el webhook exige el secreto, el panel de Integraciones muestra ambas
 * tarjetas, se pueden crear cuentas QR sin credenciales de Meta, y el webhook de Meta
 * sigue funcionando.
 */
class WhatsappQrEnabledTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Config::set('services.whatsapp_qr.url', 'https://qr.example.test');
        Config::set('services.whatsapp_qr.secret', 'qr-shared-secret');
    }

    private function adminUser(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin',
            'last_name'  => 'Test',
            'position'   => 'Administrador',
            'phone'      => '5555555555',
            'email'      => 'admin-' . uniqid() . '@example.com',
            'password'   => bcrypt('password'),
            'status'     => 'active',
            'rfc'        => 'XAXX010101000',
            'role_id'    => $role->id,
        ]);
    }

    private function qrAccount(array $overrides = []): WhatsappAccount
    {
        return WhatsappAccount::create(array_merge([
            'name' => 'Ventas QR', 'phone_number' => '', 'connection_type' => 'baileys_qr',
            'session_id' => 'sess-1', 'session_status' => 'connected', 'is_active' => true,
        ], $overrides));
    }

    public function test_las_rutas_del_qr_existen(): void
    {
        foreach (['whatsapp.qr.webhook', 'admin.whatsapp-accounts.qr-status', 'admin.whatsapp-accounts.qr-reconnect',
            'admin.whatsapp-accounts.qr-logout', 'admin.whatsapp-accounts.qr-health'] as $name) {
            $this->assertTrue(Route::has($name), "Falta la ruta {$name}");
        }
    }

    public function test_el_webhook_del_qr_exige_el_secreto(): void
    {
        $this->postJson('/whatsapp-qr/webhook', ['event' => 'status'])->assertStatus(401);

        $this->withHeaders(['Authorization' => 'Bearer otro'])
            ->postJson('/whatsapp-qr/webhook', ['event' => 'status'])->assertStatus(401);

        $this->withHeaders(['Authorization' => 'Bearer qr-shared-secret'])
            ->postJson('/whatsapp-qr/webhook', ['session_id' => 'nada', 'event' => 'status'])
            ->assertOk()->assertJson(['received' => true]);
    }

    public function test_el_webhook_oficial_de_meta_sigue_activo(): void
    {
        $this->assertTrue(Route::has('whatsapp.webhook.verify'));
        $this->assertTrue(Route::has('whatsapp.webhook.receive'));

        // Verificación de Meta sin token válido: responde (no 404) rechazando.
        $this->get('/whatsapp/webhook?hub_mode=subscribe&hub_verify_token=x&hub_challenge=123')
            ->assertStatus(403);
    }

    public function test_el_panel_de_integraciones_muestra_api_y_qr(): void
    {
        $this->qrAccount();

        $html = $this->actingAs($this->adminUser())
            ->get(route('admin.integrations.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-panel="whatsapp-api"', $html);
        $this->assertStringContainsString('data-panel="whatsapp-web"', $html);
        $this->assertStringContainsString('id="integrPanel-whatsapp-web"', $html);
        $this->assertStringContainsString('id="whatsappQrFormModal"', $html);
        $this->assertStringContainsString('id="whatsappQrScanModal"', $html);
        $this->assertStringContainsString('WhatsApp QR', $html);
        $this->assertStringContainsString('Ventas QR', $html);
        $this->assertStringContainsString('btn-logout-whatsapp-account', $html);
    }

    public function test_se_crean_cuentas_qr_solo_con_nombre_y_las_de_meta_siguen_exigiendo_numero(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)->postJson(route('admin.whatsapp-accounts.store'), [
            'name'            => 'QR',
            'connection_type' => 'baileys_qr',
        ])->assertSuccessful();

        $qr = WhatsappAccount::where('name', 'QR')->firstOrFail();
        $this->assertTrue($qr->isQr());
        $this->assertNull($qr->encrypted_access_token);

        $this->actingAs($admin)->postJson(route('admin.whatsapp-accounts.store'), [
            'name'            => 'API sin número',
            'connection_type' => 'meta_cloud_api',
        ])->assertStatus(422)->assertJsonValidationErrors('phone_number');

        $this->actingAs($admin)->postJson(route('admin.whatsapp-accounts.store'), [
            'name'            => 'API oficial',
            'phone_number'    => '5214491234567',
            'connection_type' => 'meta_cloud_api',
        ])->assertSuccessful();

        $this->actingAs($admin)->postJson(route('admin.whatsapp-accounts.store'), [
            'name'            => 'Otro tipo',
            'phone_number'    => '5214491234567',
            'connection_type' => 'twilio',
        ])->assertStatus(422)->assertJsonValidationErrors('connection_type');
    }

    public function test_sondeo_del_qr_inicia_la_sesion_y_devuelve_el_codigo(): void
    {
        $account = $this->qrAccount(['session_id' => null, 'session_status' => 'disconnected']);

        Http::fake(['qr.example.test/*' => Http::response(['status' => 'qr_pending', 'qr' => 'AAAA'], 200)]);

        $this->actingAs($this->adminUser())
            ->getJson(route('admin.whatsapp-accounts.qr-status', $account))
            ->assertOk()
            ->assertJson(['status' => 'qr_pending', 'qr' => 'data:image/png;base64,AAAA', 'reachable' => true]);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/start'));
        $this->assertNotNull($account->fresh()->session_id);
    }

    public function test_sondeo_avisa_si_el_servicio_no_corre(): void
    {
        $account = $this->qrAccount(['session_status' => 'disconnected']);

        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('refused');
        });

        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->getJson(route('admin.whatsapp-accounts.qr-status', $account))
            ->assertOk()
            ->assertJson(['reachable' => false, 'message' => 'El servicio de WhatsApp QR no está corriendo.']);

        $this->actingAs($admin)
            ->getJson(route('admin.whatsapp-accounts.qr-health'))
            ->assertOk()->assertJson(['ok' => false]);
    }

    public function test_desvincular_cierra_la_sesion(): void
    {
        $account = $this->qrAccount();

        Http::fake(['qr.example.test/*' => Http::response(['success' => true, 'status' => 'logged_out'], 200)]);

        $this->actingAs($this->adminUser())
            ->postJson(route('admin.whatsapp-accounts.qr-logout', $account))
            ->assertOk()->assertJson(['status' => 'logged_out']);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sessions/sess-1/logout'));
        $this->assertSame('logged_out', $account->fresh()->session_status);
    }

    public function test_borrar_cuenta_qr_cierra_sesion_y_borra_sus_archivos(): void
    {
        Storage::fake('public');
        $account = $this->qrAccount();
        $other = $this->qrAccount(['session_id' => 'sess-2']);
        Storage::disk('public')->put('whatsapp-media/' . $account->id . '/2026/11/a.jpg', 'x');
        Storage::disk('public')->put('whatsapp-media/' . $other->id . '/2026/11/b.jpg', 'y');

        Http::fake(['qr.example.test/*' => Http::response(['success' => true], 200)]);

        $this->actingAs($this->adminUser())
            ->deleteJson(route('admin.whatsapp-accounts.destroy', $account))
            ->assertOk()->assertJson(['success' => true])->assertJsonMissing(['warning']);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sessions/sess-1/logout'));
        $this->assertNull(WhatsappAccount::find($account->id));
        $this->assertSame([], Storage::disk('public')->allFiles('whatsapp-media/' . $account->id));
        $this->assertCount(1, Storage::disk('public')->allFiles('whatsapp-media/' . $other->id));
    }

    public function test_borrar_cuenta_qr_con_servicio_caido_borra_y_avisa(): void
    {
        Storage::fake('public');
        $account = $this->qrAccount();

        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('refused');
        });

        $response = $this->actingAs($this->adminUser())
            ->deleteJson(route('admin.whatsapp-accounts.destroy', $account))
            ->assertOk()->assertJson(['success' => true]);

        $this->assertStringContainsString('Dispositivos vinculados', (string) $response->json('warning'));
        $this->assertNull(WhatsappAccount::find($account->id));
    }
}
