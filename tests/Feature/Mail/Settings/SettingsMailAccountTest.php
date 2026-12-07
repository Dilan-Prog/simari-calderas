<?php

namespace Tests\Feature\Mail\Settings;

use App\Http\Controllers\Backend\Integrations\MailAccountController;
use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailFolder;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SettingsMailAccountTest extends MailSettingsTestCase
{
    public function test_el_panel_se_muestra_con_permiso_de_configuracion(): void
    {
        $user = $this->userWithRole('Ventas', [['settings', 'view']]);

        $this->actingAs($user)
            ->get(route('admin.integrations.index'))
            ->assertOk()
            ->assertSee('Correo (buzón IMAP)')
            ->assertSee('Correo · Buzón (IMAP)')
            ->assertSee('imap.hostinger.com')
            ->assertSee('Modo de recepción')
            // Sin permiso de edición: solo lectura, sin botón Guardar del buzón.
            ->assertSee('Solo lectura')
            ->assertDontSee('id="mailTestBtn"', false);
    }

    public function test_sin_permiso_de_configuracion_no_entra(): void
    {
        $user = $this->userWithRole('Sin permisos', [['customers', 'view']]);

        $this->actingAs($user)->get(route('admin.integrations.index'))
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($user)->getJson(route('admin.integrations.index'))->assertForbidden();
    }

    public function test_sin_permiso_de_edicion_no_puede_guardar_ni_probar(): void
    {
        $user = $this->userWithRole('Lectura', [['settings', 'view']]);

        $this->actingAs($user)->postJson(route('admin.integrations.mail-account.store'), $this->accountPayload())->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.integrations.mail-account.test'), $this->accountPayload())->assertForbidden();
        $this->assertSame(0, EmailAccount::count());
    }

    public function test_panel_prellenado_con_el_buzon_de_leads_sin_mostrar_la_contrasena(): void
    {
        Setting::create(['key' => 'mail.inbox.username', 'value' => 'leads@example.com', 'type' => 'string', 'group_name' => 'integraciones']);
        Setting::create(['key' => 'mail.inbox.from_name', 'value' => 'Equiterm Leads', 'type' => 'string', 'group_name' => 'integraciones']);
        Setting::create(['key' => 'mail.inbox.password', 'value' => Crypt::encryptString('clave-plana-xyz'), 'type' => 'string', 'group_name' => 'integraciones']);

        $this->actingAs($this->admin())
            ->get(route('admin.integrations.index', ['panel' => 'mail-imap']))
            ->assertOk()
            ->assertSee('leads@example.com')
            ->assertSee('Equiterm Leads')
            ->assertSee('Usar los datos del buzón de leads')
            ->assertDontSee('clave-plana-xyz');
    }

    public function test_crear_buzon_guarda_contrasena_cifrada(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.integrations.mail-account.store'), $this->accountPayload() + ['_panel' => 'mail-imap', '_tab' => 'buzon'])
            ->assertRedirect(route('admin.integrations.index', ['panel' => 'mail-imap', 'tab' => 'buzon']))
            ->assertSessionHas('success');

        $account = EmailAccount::firstOrFail();
        $this->assertSame('secreta-123', $account->password);
        $this->assertSame(90, $account->import_days);
        $this->assertTrue($account->sync_enabled);
        $this->assertSame('n8n', $account->intake_mode);

        $raw = DB::table('email_accounts')->where('id', $account->id)->value('password');
        $this->assertNotSame('secreta-123', $raw);
        $this->assertStringNotContainsString('secreta-123', $raw);

        // Nunca se re-imprime en la pantalla.
        $this->actingAs($this->admin())->get(route('admin.integrations.index'))
            ->assertOk()->assertDontSee('secreta-123')->assertSee('Sincronizar ahora');
    }

    public function test_crear_valida_en_espanol(): void
    {
        $this->actingAs($this->admin())
            ->from(route('admin.integrations.index'))
            ->post(route('admin.integrations.mail-account.store'), $this->accountPayload([
                'email' => 'no-es-correo', 'password' => '', 'imap_port' => 99999, 'intake_mode' => 'otro',
            ]))
            ->assertSessionHasErrors(['email', 'password', 'imap_port', 'intake_mode']);

        $errors = session('errors')->getBag('default');
        $this->assertSame('El correo no es un correo válido.', $errors->first('email'));
        $this->assertSame('El campo contraseña es obligatorio.', $errors->first('password'));
        $this->assertSame(0, EmailAccount::count());
    }

    public function test_actualizar_conserva_la_contrasena_si_va_vacia(): void
    {
        $account = $this->account();
        $user = $this->admin();

        $this->actingAs($user)
            ->put(route('admin.integrations.mail-account.update', $account), $this->accountPayload([
                'password' => '', 'name' => 'Ventas', 'import_days' => 'all', 'intake_mode' => 'system',
                'sync_enabled' => '0', 'default_assignee_id' => $user->id,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $account->refresh();
        $this->assertSame('Ventas', $account->name);
        $this->assertSame('secreta-123', $account->password);
        $this->assertNull($account->import_days);
        $this->assertSame('system', $account->intake_mode);
        $this->assertFalse($account->sync_enabled);
        $this->assertSame($user->id, $account->default_assignee_id);

        $this->actingAs($user)
            ->put(route('admin.integrations.mail-account.update', $account), $this->accountPayload(['password' => 'nueva-456']))
            ->assertSessionHasNoErrors();
        $this->assertSame('nueva-456', $account->fresh()->password);
    }

    public function test_probar_conexion_usa_los_datos_del_formulario_sin_guardar(): void
    {
        $fake = new class {
            public array $received = [];

            public function test(EmailAccount|array $cfg): array
            {
                $this->received = is_array($cfg) ? $cfg : $cfg->toArray();

                return [
                    'ok' => true, 'message' => 'Conectado a INBOX', 'smtp_ok' => false, 'smtp_message' => 'Auth failed',
                    'folders' => [
                        ['path' => 'INBOX', 'name' => 'INBOX', 'role' => 'inbox'],
                        ['path' => 'INBOX.Sent', 'name' => 'Sent', 'role' => 'sent'],
                        ['path' => 'INBOX.Proyectos', 'name' => 'Proyectos', 'role' => 'custom'],
                    ],
                ];
            }
        };
        $this->app->instance(MailAccountController::CONNECTOR, $fake);

        $this->actingAs($this->admin())
            ->postJson(route('admin.integrations.mail-account.test'), $this->accountPayload(['password' => 'de-formulario']))
            ->assertOk()
            ->assertJson([
                'ok' => true, 'message' => 'Conectado a INBOX', 'smtp_ok' => false, 'smtp_message' => 'Auth failed',
                'folders' => [
                    ['path' => 'INBOX', 'role' => 'inbox', 'role_label' => 'Bandeja de entrada'],
                    ['path' => 'INBOX.Sent', 'role' => 'sent', 'role_label' => 'Enviados'],
                    ['path' => 'INBOX.Proyectos', 'role' => 'custom', 'role_label' => 'Personalizada'],
                ],
            ]);

        $this->assertSame('de-formulario', $fake->received['password']);
        $this->assertSame(993, $fake->received['imap_port']);
        $this->assertSame(0, EmailAccount::count());
    }

    public function test_probar_conexion_con_contrasena_vacia_usa_la_guardada(): void
    {
        $account = $this->account();
        $fake = new class {
            public ?string $password = null;

            public function test($cfg): array
            {
                $this->password = $cfg['password'];

                return ['ok' => false, 'message' => 'Login failed', 'folders' => [], 'smtp_ok' => true, 'smtp_message' => 'OK'];
            }
        };
        $this->app->instance(MailAccountController::CONNECTOR, $fake);

        $this->actingAs($this->admin())
            ->postJson(route('admin.integrations.mail-account.test'), $this->accountPayload(['password' => '', 'account_id' => $account->id]))
            ->assertOk()
            ->assertJson(['ok' => false, 'message' => 'Login failed', 'smtp_ok' => true]);

        $this->assertSame('secreta-123', $fake->password);
    }

    public function test_probar_conexion_captura_excepciones(): void
    {
        $this->app->instance(MailAccountController::CONNECTOR, new class {
            public function test($cfg): array
            {
                throw new \RuntimeException('timeout');
            }
        });

        $this->actingAs($this->admin())
            ->postJson(route('admin.integrations.mail-account.test'), $this->accountPayload())
            ->assertOk()
            ->assertJson(['ok' => false, 'smtp_ok' => false])
            ->assertJsonPath('message', 'No se pudo conectar: timeout');
    }

    public function test_sincronizar_ahora_devuelve_resumen_y_estado(): void
    {
        $account = $this->account();
        EmailFolder::create(['account_id' => $account->id, 'path' => 'INBOX', 'name' => 'INBOX', 'role' => 'inbox', 'total_count' => 10, 'unread_count' => 3]);

        $fake = new class {
            public ?int $max = null;

            public function syncAccount(EmailAccount $acc, int $max = 200): array
            {
                $this->max = $max;
                $acc->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();

                return ['folders' => 1, 'imported' => 4, 'updated' => 2, 'errors' => []];
            }
        };
        $this->app->instance(MailAccountController::SYNC_SERVICE, $fake);

        $this->actingAs($this->admin())
            ->postJson(route('admin.integrations.mail-account.sync', $account))
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'summary' => ['folders' => 1, 'imported' => 4, 'updated' => 2, 'errors' => []],
                'status' => ['server_total' => 10, 'folders' => [['path' => 'INBOX', 'total' => 10, 'unread' => 3, 'role_label' => 'Bandeja de entrada']]],
            ])
            ->assertJsonPath('message', 'Sincronización terminada: 1 carpeta(s), 4 correo(s) nuevo(s), 2 actualizado(s).');

        $this->assertSame(100, $fake->max);
    }

    public function test_sincronizar_registra_el_error(): void
    {
        $account = $this->account();
        $this->app->instance(MailAccountController::SYNC_SERVICE, new class {
            public function syncAccount(EmailAccount $acc, int $max = 200): array
            {
                throw new \RuntimeException('IMAP caído');
            }
        });

        $this->actingAs($this->admin())
            ->postJson(route('admin.integrations.mail-account.sync', $account))
            ->assertStatus(500)
            ->assertJson(['ok' => false, 'status' => ['last_error' => 'IMAP caído']]);

        $this->assertSame('IMAP caído', $account->fresh()->last_error);
    }

    public function test_estado_json_con_permiso_de_lectura(): void
    {
        $account = $this->account();
        $this->actingAs($this->userWithRole('Lectura', [['settings', 'view']]))
            ->getJson(route('admin.integrations.mail-account.status', $account))
            ->assertOk()
            ->assertJson(['imported' => 0, 'server_total' => 0, 'folders' => []]);
    }

    public function test_boton_usar_datos_del_buzon_de_leads(): void
    {
        Setting::create(['key' => 'mail.inbox.username', 'value' => 'leads@example.com', 'type' => 'string', 'group_name' => 'integraciones']);
        Setting::create(['key' => 'mail.inbox.password', 'value' => Crypt::encryptString('pw-leads'), 'type' => 'string', 'group_name' => 'integraciones']);

        $this->actingAs($this->admin())
            ->post(route('admin.integrations.mail-account.import-legacy'))
            ->assertRedirect(route('admin.integrations.index', ['panel' => 'mail-imap', 'tab' => 'buzon']))
            ->assertSessionHas('success');

        $account = EmailAccount::firstOrFail();
        $this->assertSame('leads@example.com', $account->email);
        $this->assertSame('pw-leads', $account->password);

        // Segunda vez: no duplica.
        $this->actingAs($this->admin())->post(route('admin.integrations.mail-account.import-legacy'))->assertSessionHas('error');
        $this->assertSame(1, EmailAccount::count());
    }
}
