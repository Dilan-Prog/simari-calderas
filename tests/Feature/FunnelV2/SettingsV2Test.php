<?php

namespace Tests\Feature\FunnelV2;

use App\Http\Controllers\Backend\FunnelV2\SettingsController;
use App\Models\Setting;
use App\Models\WhatsappAccount;
use App\Support\SapFunnelUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Embudo de Venta · Configuración v2 (Embudo-configuracion.dc.html): interruptor, permisos, guardar, probar correo y SLA. */
class SettingsV2Test extends TestCase
{
    use RefreshDatabase;
    use FunnelV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    private function enableSettings(bool $on = true): void
    {
        Setting::set(SapFunnelUi::SETTINGS_SETTING_KEY, $on ? '1' : '0');
        $this->resetSettingCache();
    }

    private function editor(): \App\Models\User
    {
        return $this->userWith([['sales-funnel', 'view'], ['sales-funnel', 'edit'], ['sales-funnel-v2', 'view']], 'Gerente de ventas');
    }

    public function test_404_con_el_interruptor_apagado_o_sin_el_modulo_v2(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.funnel-v2.settings.edit'))->assertNotFound();
        $this->actingAs($admin)->putJson(route('admin.funnel-v2.settings.update'), [])->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.funnel-v2.settings.test-mail'), ['test_to' => 'a@b.test'])->assertNotFound();

        $this->enableSettings();
        $sinV2 = $this->userWith([['sales-funnel', 'view'], ['sales-funnel', 'edit']], 'Ventas sin v2');
        $this->actingAs($sinV2)->get(route('admin.funnel-v2.settings.edit'))->assertNotFound();
    }

    public function test_abre_con_el_interruptor_encendido_para_admin_y_rol_con_editar(): void
    {
        $this->enableSettings();
        $this->makeFunnel();
        $this->metaAccount();

        $html = $this->actingAs($this->makeAdmin())->get(route('admin.funnel-v2.settings.edit'))->assertOk()->getContent();
        $this->assertStringContainsString('Embudo de Venta · Configuración', $html);
        $this->assertStringContainsString('WhatsApp para atender', $html);
        $this->assertStringContainsString('Correo para responder', $html);
        $this->assertStringContainsString('Roles y visibilidad', $html);
        $this->assertStringContainsString('Ventas WhatsApp', $html);       // pipeline predeterminado
        $this->assertStringContainsString('Cliente Calificado', $html);    // etapas
        $this->assertStringContainsString('Equiterm', $html);              // cuenta activa
        $this->assertStringContainsString('data-sap-action="save"', $html);

        $this->actingAs($this->editor())->get(route('admin.funnel-v2.settings.edit'))->assertOk();
    }

    public function test_sin_pipeline_ni_cuentas_muestra_vacios(): void
    {
        $this->enableSettings();
        $html = $this->actingAs($this->makeAdmin())->get(route('admin.funnel-v2.settings.edit'))->assertOk()->getContent();
        $this->assertStringContainsString('Automático', $html);
        $this->assertStringContainsString('—', $html);
    }

    public function test_rol_sin_editar_no_entra_ni_escribe(): void
    {
        $this->enableSettings();
        $viewer = $this->userWith([['sales-funnel', 'view'], ['sales-funnel-v2', 'view']], 'Atención');

        $this->actingAs($viewer)->get(route('admin.funnel-v2.settings.edit'))->assertRedirect();
        $this->actingAs($viewer)->putJson(route('admin.funnel-v2.settings.update'), ['whatsapp_account_id' => null])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('admin.funnel-v2.settings.test-mail'), ['test_to' => 'a@b.test'])->assertForbidden();
    }

    public function test_guarda_whatsapp_y_correo_con_la_contrasena_cifrada(): void
    {
        $this->enableSettings();
        $acc = $this->metaAccount();
        $user = $this->editor();

        // Primera vez sin contraseña: no se guarda nada.
        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), [
            'whatsapp_account_id' => $acc->id, 'mail_from_address' => 'administracion@example.com',
        ])->assertStatus(422)->assertJsonValidationErrors('mail_password');
        $this->resetSettingCache();
        $this->assertEmpty(Setting::get('mail.inbox.from_address'));

        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), [
            'whatsapp_account_id' => $acc->id,
            'mail_from_address' => 'administracion@example.com',
            'mail_from_name' => 'Equiterm Industries',
            'mail_username' => '',
            'mail_password' => 'secreta-123',
        ])->assertOk()->assertJson(['success' => true]);

        $this->resetSettingCache();
        $this->assertSame((string) $acc->id, (string) Setting::get('funnel.whatsapp_account_id'));
        $this->assertSame('administracion@example.com', Setting::get('mail.inbox.from_address'));
        $this->assertSame('administracion@example.com', Setting::get('mail.inbox.username')); // vacío = el mismo correo
        $stored = (string) Setting::get('mail.inbox.password');
        $this->assertNotSame('secreta-123', $stored);
        $this->assertSame('secreta-123', Crypt::decryptString($stored));
        $this->assertNotNull(Setting::get(SettingsController::LAST_SAVED));

        // Con contraseña guardada, vacío = conservar.
        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), [
            'mail_from_address' => 'ventas@example.com', 'mail_password' => null,
        ])->assertOk();
        $this->resetSettingCache();
        $this->assertSame('secreta-123', Crypt::decryptString((string) Setting::get('mail.inbox.password')));
        $this->assertSame('ventas@example.com', Setting::get('mail.inbox.from_address'));
        $this->assertNull(Setting::get('funnel.whatsapp_account_id')); // null = Automático

        // Quitar el buzón.
        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), ['clear_mailbox' => 1])->assertOk();
        $this->resetSettingCache();
        $this->assertNull(Setting::get('mail.inbox.from_address'));
        $this->assertNull(Setting::get('mail.inbox.password'));
    }

    public function test_valida_cuenta_inactiva_y_correo(): void
    {
        $this->enableSettings();
        $user = $this->editor();
        $off = WhatsappAccount::create(['name' => 'Vieja', 'phone_number' => '+1 555 999', 'connection_type' => 'cloud_api', 'is_active' => false]);

        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), ['whatsapp_account_id' => $off->id])
            ->assertStatus(422)->assertJsonValidationErrors('whatsapp_account_id');
        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), ['mail_from_address' => 'no-es-correo'])
            ->assertStatus(422)->assertJsonValidationErrors('mail_from_address');
    }

    public function test_tiempos_de_respuesta_se_guardan_y_validan(): void
    {
        $this->enableSettings();
        $user = $this->editor();
        // Aprobado 13 dic 2026: un solo umbral de 48 h para «Sin responder» y para el rojo.
        $this->assertSame(48, SettingsController::slaHours());
        $this->assertSame(48, SettingsController::redHours());
        $this->assertSame(['sinresp' => true, 'vencidas' => true, 'ventana' => false, 'sin_responsable' => false], SettingsController::rules());

        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), [
            'sla_unanswered_hours' => 36, 'sla_red_hours' => 24, 'sla_rules' => ['sinresp'],
        ])->assertStatus(422)->assertJsonValidationErrors('sla_red_hours');
        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), [
            'sla_unanswered_hours' => 0, 'sla_red_hours' => 24, 'sla_rules' => [],
        ])->assertStatus(422)->assertJsonValidationErrors(['sla_unanswered_hours', 'sla_rules']);
        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), [
            'sla_unanswered_hours' => 12, 'sla_red_hours' => 30, 'sla_rules' => ['bogus'],
        ])->assertStatus(422)->assertJsonValidationErrors('sla_rules.0');

        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), [
            'sla_unanswered_hours' => 12, 'sla_red_hours' => 30, 'sla_rules' => ['sinresp', 'sin_responsable'],
        ])->assertOk();

        $this->resetSettingCache();
        $this->assertSame(12, SettingsController::slaHours());
        $this->assertSame(30, SettingsController::redHours());
        $this->assertSame(['sinresp' => true, 'vencidas' => false, 'ventana' => false, 'sin_responsable' => true], SettingsController::rules());

        // Rojo igual a «Sin responder» es válido (un solo umbral).
        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), [
            'sla_unanswered_hours' => 30, 'sla_red_hours' => 30, 'sla_rules' => ['sinresp'],
        ])->assertOk();
        $this->actingAs($user)->putJson(route('admin.funnel-v2.settings.update'), [
            'sla_unanswered_hours' => 12, 'sla_red_hours' => 30, 'sla_rules' => ['sinresp', 'sin_responsable'],
        ])->assertOk();
        $this->resetSettingCache();

        $html = $this->actingAs($user)->get(route('admin.funnel-v2.settings.edit'))->assertOk()->getContent();
        $this->assertStringNotContainsString('el tablero todavía cuenta', $html);
        $this->assertStringContainsString('value="12"', $html);
        $this->assertStringContainsString('value="30"', $html);
    }

    public function test_probar_correo_usa_el_remitente_y_valida_el_destino(): void
    {
        Mail::fake();
        $this->enableSettings();
        $user = $this->editor();

        $this->actingAs($user)->postJson(route('admin.funnel-v2.settings.test-mail'), ['test_to' => 'dueno@example.com'])
            ->assertOk()->assertJson(['success' => true])
            ->assertJsonPath('last.ok', true);
        $this->resetSettingCache();
        $this->assertStringContainsString('dueno@example.com', (string) Setting::get(SettingsController::LAST_TEST));

        $this->actingAs($user)->postJson(route('admin.funnel-v2.settings.test-mail'), ['test_to' => 'no-es-correo'])
            ->assertStatus(422)->assertJsonValidationErrors('test_to');
    }

    public function test_el_tablero_v2_enlaza_a_la_configuracion_v2_solo_si_esta_encendida(): void
    {
        $this->makeFunnel();
        $this->enableFunnelV2();
        $admin = $this->makeAdmin();

        $html = $this->actingAs($admin)->get(route('admin.funnel-v2.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('admin.whatsapp-funnel.settings'), $html);
        $this->assertStringNotContainsString('href="' . route('admin.funnel-v2.settings.edit') . '"', $html);

        $this->enableSettings();
        $html = $this->actingAs($admin)->get(route('admin.funnel-v2.index'))->assertOk()->getContent();
        $this->assertStringContainsString('href="' . route('admin.funnel-v2.settings.edit') . '"', $html);

        $viewer = $this->userWith([['sales-funnel', 'view'], ['sales-funnel-v2', 'view']], 'Atención');
        $html = $this->actingAs($viewer)->get(route('admin.funnel-v2.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('href="' . route('admin.funnel-v2.settings.edit') . '"', $html);
    }
}
