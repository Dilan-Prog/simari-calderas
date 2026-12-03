<?php

namespace Tests\Feature\Mobile\Forms;

use App\Models\Credential;
use App\Models\Permission;
use App\Models\QuoteTerm;
use App\Models\Role;
use App\Models\ServiceReportType;
use App\Models\ServiceType;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\DatabaseBackupService;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\DevopsConsole;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\ErpSettingsForm;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\SettingsForm;
use App\Services\Mobile\Forms\FormDefinitionValidator;
use App\Services\Mobile\Forms\ModuleFormAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Grupo «Sistema» de escrituras de la app: users, roles, credentials, settings,
 * erp-settings y devops (config/mobile_forms/sistema.php).
 *
 * Correr: DB_DATABASE=laravel_test_sistema php artisan test --filter=SistemaFormsTest
 */
class SistemaFormsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/mobile/v1';

    private array $tokens = [];

    // ── Utilidades ──────────────────────────────────────────────────────────

    private function role(string $name, array $permissions = []): Role
    {
        $role = Role::firstOrCreate(['name_role' => $name], ['name_role_es' => $name]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(
                ['module' => $module, 'action' => $action],
                ['name' => "$module $action", 'code' => "$module.$action"]
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return $role;
    }

    private function user(Role $role, array $over = []): User
    {
        return User::create($over + [
            'first_name' => 'Staff', 'last_name' => 'Prueba', 'position' => 'Oficina', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => 'secret-123', 'status' => 'active',
            'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    private function admin(): User
    {
        return $this->user($this->role('Administrador'));
    }

    private function hr(): User
    {
        return $this->user($this->role('Recursos humanos', [
            ['users', 'view'], ['users', 'create'], ['users', 'edit'],
            ['roles', 'view'], ['roles', 'create'], ['roles', 'edit'], ['roles', 'delete'],
        ]));
    }

    private function adapter(string $module): ModuleFormAdapter
    {
        $def = config("mobile_forms.sistema.$module");

        return app($def['adapter'])->setDefinition($module, $def);
    }

    private function ctx(User $user): WriteContext
    {
        $this->actingAs($user);

        return WriteContext::for($user);
    }

    private function h(User $user): array
    {
        $this->app['auth']->forgetGuards();
        $this->tokens[$user->id] ??= $user->createToken('tel', ['mobile'], now()->addDays(90))->plainTextToken;

        return ['Authorization' => 'Bearer ' . $this->tokens[$user->id], 'Idempotency-Key' => 'k-' . uniqid('', true)];
    }

    private function newUser(int $roleId, array $over = []): array
    {
        return $over + [
            'first_name' => 'Nuevo', 'last_name' => 'Técnico', 'email' => 'n-' . uniqid() . '@example.com',
            'phone' => '5551112222', 'position' => 'Técnico', 'status' => 'active', 'role_id' => $roleId,
            'password' => 'clave-segura-1', 'rfc' => 'ABCD' . random_int(100000, 999999) . 'XY1',
        ];
    }

    // ── Config ──────────────────────────────────────────────────────────────

    public function test_config_is_valid(): void
    {
        $errors = array_intersect_key(
            app(FormDefinitionValidator::class)->validate(),
            array_flip(['users', 'roles', 'credentials', 'settings', 'erp-settings', 'devops'])
        );

        $this->assertSame([], $errors, json_encode($errors, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->assertNull(config('mobile_forms.sistema.seo'));
        foreach (['credentials', 'settings', 'erp-settings', 'devops'] as $key) {
            $this->assertTrue(config("mobile_forms.sistema.$key.admin_only"), $key);
            $this->assertTrue(config("mobile_forms.sistema.$key.online_only"), $key);
        }
    }

    public function test_virtual_records_behave_like_rows(): void
    {
        $this->assertSame([1, 2, 3], SettingsForm::query()->orderBy('id')->pluck('id')->all());
        $smtp = SettingsForm::query()->whereKey(2)->lockForUpdate()->firstOrFail();
        $this->assertSame('smtp', $smtp->formKey());
        $this->assertSame('Correo (SMTP)', $smtp->title);
        $this->assertSame(1, ErpSettingsForm::query()->count());
        $this->assertSame('sql', DevopsConsole::query()->findOrFail(1)->formKey());
        $this->assertNull(SettingsForm::query()->find(9));

        $this->expectException(\LogicException::class);
        $smtp->save();
    }

    // ── Usuarios ────────────────────────────────────────────────────────────

    public function test_admin_creates_user_and_values_never_expose_secrets(): void
    {
        $admin = $this->admin();
        $tech = $this->role('Tecnico');
        $copy = $this->user($tech);

        $user = $this->adapter('users')->create($this->newUser($tech->id, [
            'email' => 'nuevo@example.com', 'curp' => 'ABCD010101HDFRRN09',
            'notification_copies' => [$copy->id],
            'emergency_contacts' => [['name' => 'Mamá', 'phone' => '5550000000', 'relationship' => 'Madre']],
        ]), $this->ctx($admin));

        $this->assertSame('nuevo@example.com', $user->email);
        $this->assertTrue(Hash::check('clave-segura-1', $user->password));
        $this->assertSame([$copy->id], $user->notificationCopies()->pluck('users.id')->all());
        $this->assertSame('Mamá', $user->contactEmergency()->first()->name);

        $values = $this->adapter('users')->values($user);
        $this->assertSame(['has_value' => true], $values['rfc']);
        $this->assertSame(['has_value' => true], $values['curp']);
        $this->assertSame(['has_value' => false], $values['social_segurity_number']);
        $this->assertSame(['has_value' => true], $values['password']);
        $this->assertStringNotContainsString($user->rfc, json_encode($values));
        $this->assertSame([['name' => 'Mamá', 'phone' => '5550000000', 'relationship' => 'Madre']], $values['emergency_contacts']);
    }

    public function test_update_keeps_secrets_contacts_and_copies_when_not_sent(): void
    {
        $admin = $this->admin();
        $tech = $this->role('Tecnico');
        $u = $this->adapter('users')->create($this->newUser($tech->id, [
            'emergency_contacts' => [['name' => 'Papá', 'phone' => '1', 'relationship' => 'Padre']],
            'notification_copies' => [$admin->id],
        ]), $this->ctx($admin));
        $rfc = $u->rfc;
        $hash = $u->password;

        $u = $this->adapter('users')->update($u, ['first_name' => 'Renombrado', 'rfc' => '', 'password' => ''], $this->ctx($admin));

        $this->assertSame('Renombrado', $u->first_name);
        $this->assertSame($rfc, $u->rfc);
        $this->assertSame($hash, $u->password);
        $this->assertSame('Papá', $u->contactEmergency()->first()?->name);
        $this->assertSame([$admin->id], $u->notificationCopies()->pluck('users.id')->all());
    }

    public function test_non_admin_cannot_create_or_promote_admins_from_the_app(): void
    {
        $hr = $this->hr();
        $adminRole = $this->role('Administrador');

        try {
            $this->adapter('users')->create($this->newUser($adminRole->id, ['email' => 'escala@example.com']), $this->ctx($hr));
            $this->fail('Debió rechazar el rol administrador.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('role_id', $e->errors());
        }
        $this->assertDatabaseMissing('users', ['email' => 'escala@example.com']);

        $tech = $this->user($this->role('Tecnico'));
        $this->expectException(ValidationException::class);
        $this->adapter('users')->update($tech, ['role_id' => $adminRole->id], $this->ctx($hr));
    }

    public function test_non_admin_cannot_edit_an_admin_from_the_app(): void
    {
        $target = $this->admin();

        $this->expectException(AuthorizationException::class);
        $this->adapter('users')->update($target, ['password' => 'tomada-1234'], $this->ctx($this->hr()));
    }

    public function test_password_change_and_suspension_revoke_app_tokens(): void
    {
        $admin = $this->admin();
        $u = $this->user($this->role('Tecnico'));
        $u->createToken('tel', ['mobile']);

        $this->adapter('users')->update($u, ['password' => 'otra-clave-99'], $this->ctx($admin));
        $this->assertSame(0, $u->tokens()->count());

        $u->createToken('tel', ['mobile']);
        $suspended = $this->adapter('users')->action('suspend', $u->fresh(), [], $this->ctx($admin));
        $this->assertSame('suspended', $suspended->status);
        $this->assertSame(0, $u->tokens()->count());
        $this->assertTrue($this->adapter('users')->actionEnabled('activate', $suspended));
        $this->assertFalse($this->adapter('users')->actionEnabled('suspend', $suspended));

        $this->assertSame('active', $this->adapter('users')->action('activate', $suspended, [], $this->ctx($admin))->status);
    }

    public function test_cannot_suspend_yourself(): void
    {
        $admin = $this->admin();

        $this->expectException(DomainException::class);
        $this->adapter('users')->action('suspend', $admin, [], $this->ctx($admin));
    }

    public function test_http_users_create_and_escalation(): void
    {
        $hr = $this->hr();
        $tech = $this->role('Tecnico');

        $payload = $this->newUser($tech->id, ['email' => 'http@example.com']);
        $res = $this->postJson(self::BASE . '/modulos/users', ['data' => $payload], $this->h($hr))
            ->assertCreated();
        $this->assertStringNotContainsString('clave-segura-1', $res->getContent());
        $this->assertStringNotContainsString($payload['rfc'], $res->getContent());
        $this->assertDatabaseHas('users', ['email' => 'http@example.com']);

        $this->postJson(self::BASE . '/modulos/users', ['data' => $this->newUser($this->role('Administrador')->id)], $this->h($hr))
            ->assertStatus(422)->assertJsonValidationErrors('role_id');

        $admin = $this->admin();
        $this->putJson(self::BASE . "/modulos/users/{$admin->id}", ['data' => ['first_name' => 'X']], $this->h($hr))
            ->assertForbidden();

        $values = $this->getJson(self::BASE . "/modulos/users/{$admin->id}/valores", $this->h($hr))->assertOk();
        $this->assertSame(['has_value' => true], $values->json('values.rfc'));
        $this->assertStringNotContainsString($admin->rfc, $values->getContent());
    }

    // ── Roles ───────────────────────────────────────────────────────────────

    public function test_role_create_and_update_use_panel_rules(): void
    {
        $admin = $this->admin();
        $role = $this->adapter('roles')->create([
            'name_role' => 'Almacén', 'description_role' => 'Inventario',
            'perm_view' => ['inventory'], 'perm_edit' => ['inventory', 'suppliers'], // suppliers sin view: se descarta
        ], $this->ctx($admin));

        $this->assertSame('Almacén', $role->name_role);
        $values = $this->adapter('roles')->values($role);
        $this->assertSame(['inventory'], $values['perm_view']);
        $this->assertSame(['inventory'], $values['perm_edit']);

        $u = $this->user($role);
        $this->assertFalse($u->hasPermission('quotes')); // queda en caché

        $this->adapter('roles')->update($role, ['perm_view' => ['inventory', 'quotes']], $this->ctx($admin));
        $this->assertTrue(User::find($u->id)->hasPermission('quotes'));
        $this->assertSame('Inventario', $role->fresh()->description_role); // lo no enviado se conserva
    }

    public function test_non_admin_cannot_reserve_admin_name_or_touch_admin_role(): void
    {
        $hr = $this->hr();

        try {
            $this->adapter('roles')->create(['name_role' => 'Administrador '], $this->ctx($hr));
            $this->fail('Debió rechazar el nombre reservado.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name_role', $e->errors());
        }

        $adminRole = $this->role('Administrador');
        try {
            $this->adapter('roles')->update($adminRole, ['name_role' => 'Otro'], $this->ctx($hr));
            $this->fail('Debió rechazar la edición del rol administrador.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->expectException(DomainException::class);
        $this->adapter('roles')->delete($adminRole, $this->ctx($this->admin()));
    }

    public function test_role_delete_leaves_users_without_role(): void
    {
        $role = $this->role('Temporal', [['quotes', 'view']]);
        $u = $this->user($role);
        $u->createToken('tel', ['mobile']);

        $this->adapter('roles')->delete($role, $this->ctx($this->admin()));

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $this->assertNull($u->fresh()->role_id);
        $this->assertSame(0, $u->tokens()->count());
    }

    // ── Credenciales ────────────────────────────────────────────────────────

    public function test_credentials_are_admin_only_and_payload_never_returned(): void
    {
        $boss = $this->user($this->role('Gerente', [
            ['credentials', 'view'], ['credentials', 'create'], ['credentials', 'edit'], ['credentials', 'delete'],
        ]));
        $data = ['name' => 'BD externa', 'type' => 'mysql', 'payload' => '{"host":"db.local","password":"s3creto"}'];

        $this->postJson(self::BASE . '/modulos/credentials', ['data' => $data], $this->h($boss))->assertForbidden();

        $admin = $this->admin();
        $res = $this->postJson(self::BASE . '/modulos/credentials', ['data' => $data], $this->h($admin))->assertCreated();
        $this->assertStringNotContainsString('s3creto', $res->getContent());

        $cred = Credential::firstOrFail();
        $this->assertSame('s3creto', $cred->payload['password']);
        $values = $this->adapter('credentials')->values($cred);
        $this->assertSame(['has_value' => true], $values['payload']);

        // Vacío = conservar.
        $cred = $this->adapter('credentials')->update($cred, ['name' => 'Renombrada', 'payload' => ''], $this->ctx($admin));
        $this->assertSame('Renombrada', $cred->name);
        $this->assertSame('s3creto', $cred->payload['password']);

        // JSON inválido: regla del panel.
        $this->expectException(ValidationException::class);
        $this->adapter('credentials')->update($cred, ['payload' => 'no-es-json'], $this->ctx($admin));
    }

    public function test_credential_test_connection_and_delete(): void
    {
        $admin = $this->admin();
        $cred = $this->adapter('credentials')->create(['name' => 'Webhook', 'type' => 'api', 'payload' => '{"token":"x"}'], $this->ctx($admin));

        $this->assertFalse($this->adapter('credentials')->actionEnabled('test_connection', $cred));
        try {
            $this->adapter('credentials')->action('test_connection', $cred, [], $this->ctx($admin));
            $this->fail('Solo mysql se puede probar.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('mysql', $e->getMessage());
        }

        $this->adapter('credentials')->delete($cred, $this->ctx($admin));
        $this->assertDatabaseMissing('credentials', ['id' => $cred->id]);
    }

    // ── Configuración del sitio e integraciones ────────────────────────────

    public function test_settings_sitio_uses_panel_validation(): void
    {
        $admin = $this->admin();
        Setting::updateOrCreate(['key' => 'footer.phone'], ['value' => '81 0000 0000', 'type' => 'string', 'group_name' => 'footer']);
        Setting::updateOrCreate(['key' => 'mail.password'], ['value' => Crypt::encryptString('real'), 'type' => 'string', 'group_name' => 'integraciones']);
        $record = SettingsForm::make(SettingsForm::SITIO);
        $adapter = $this->adapter('settings');

        $values = $adapter->values($record);
        $this->assertSame('sitio', $values['form']);
        $this->assertEquals(16, $values['ecommerce__iva_rate']);
        $this->assertContains(['key' => 'footer.phone', 'value' => '81 0000 0000'], $values['otros']);
        $this->assertNotContains('mail.password', array_column($values['otros'], 'key'));

        $adapter->update($record, [
            'ecommerce__iva_rate' => 8, 'ecommerce__usd_to_mxn_rate' => 0, // 0 se descarta (regla del panel)
            'catalog__badge_enabled_new' => false,
            'otros' => [['key' => 'footer.phone', 'value' => '81 1111 1111']],
        ], $this->ctx($admin));

        $this->assertSame('8', Setting::where('key', 'ecommerce.iva_rate')->value('value'));
        $this->assertSame('17.50', Setting::where('key', 'ecommerce.usd_to_mxn_rate')->value('value'));
        $this->assertSame('0', Setting::where('key', 'catalog.badge_enabled_new')->value('value'));
        $this->assertSame('81 1111 1111', Setting::where('key', 'footer.phone')->value('value'));
        $this->assertStringContainsString('ecommerce.usd_to_mxn_rate', implode(' ', $adapter->warnings()));

        // Una clave de integraciones nunca se escribe desde «Otras claves».
        try {
            $adapter->update($record, ['otros' => [['key' => 'mail.password', 'value' => 'en-claro']]], $this->ctx($admin));
            $this->fail('Debió rechazar la clave de integraciones.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('otros.0.key', $e->errors());
        }
        $this->assertSame('real', Crypt::decryptString(Setting::where('key', 'mail.password')->value('value')));

        // Catálogo inválido: error del panel junto al campo.
        $this->expectException(ValidationException::class);
        $adapter->update($record, ['catalog__badge_color_new' => 'rojo'], $this->ctx($admin));
    }

    public function test_settings_smtp_and_mercadopago_secrets(): void
    {
        $admin = $this->admin();
        $adapter = $this->adapter('settings');
        $smtp = SettingsForm::make(SettingsForm::SMTP);

        $adapter->update($smtp, [
            'mail_host' => 'smtp.example.com', 'mail_port' => 465, 'mail_encryption' => 'ssl',
            'mail_username' => 'avisos@example.com', 'mail_password' => 'clave-smtp', 'mail_from_address' => 'avisos@example.com',
        ], $this->ctx($admin));

        $this->assertSame('smtp.example.com', Setting::where('key', 'mail.host')->value('value'));
        $this->assertSame('clave-smtp', Crypt::decryptString(Setting::where('key', 'mail.password')->value('value')));
        $values = $adapter->values($smtp);
        $this->assertSame(['has_value' => true], $values['mail_password']);
        $this->assertSame(465, $values['mail_port']);
        $this->assertStringNotContainsString('clave-smtp', json_encode($values));

        // Vacío = conservar; lo no enviado se conserva.
        $adapter->update($smtp, ['mail_from_name' => 'Equiterm', 'mail_password' => ''], $this->ctx($admin));
        $this->assertSame('clave-smtp', Crypt::decryptString(Setting::where('key', 'mail.password')->value('value')));
        $this->assertSame('smtp.example.com', Setting::where('key', 'mail.host')->value('value'));

        $mp = SettingsForm::make(SettingsForm::MERCADOPAGO);
        $adapter->update($mp, ['mp_api_mode' => 'live', 'mp_api_live_access_token' => 'APP_USR-123', 'mp_api_live_public_key' => 'PK-1'], $this->ctx($admin));
        $this->assertSame('live', Setting::where('key', 'mercadopago.api.mode')->value('value'));
        $this->assertSame('APP_USR-123', Crypt::decryptString(Setting::where('key', 'mercadopago.api.live_access_token')->value('value')));
        $mpValues = $adapter->values($mp);
        $this->assertSame(['has_value' => true], $mpValues['mp_api_live_access_token']);
        $this->assertSame(['has_value' => false], $mpValues['mp_checkout_pro_webhook_secret']);
        $this->assertSame('sandbox', $mpValues['mp_checkout_pro_mode']);
    }

    public function test_settings_test_mail_action(): void
    {
        $admin = $this->admin();
        $adapter = $this->adapter('settings');

        $adapter->action('test_mail', SettingsForm::make(SettingsForm::SMTP), ['test_email' => 'prueba@example.com'], $this->ctx($admin));

        $this->assertStringContainsString('prueba@example.com', implode(' ', $adapter->warnings()));
        $this->assertTrue($adapter->result()['ok']);
        $this->assertFalse($adapter->actionEnabled('test_mail', SettingsForm::make(SettingsForm::SITIO)));
    }

    public function test_http_settings_are_admin_only(): void
    {
        $boss = $this->user($this->role('Gerente', [['settings', 'view'], ['settings', 'edit']]));
        $this->getJson(self::BASE . '/modulos/settings/2/valores', $this->h($boss))->assertForbidden();
        $this->putJson(self::BASE . '/modulos/settings/2', ['data' => ['mail_host' => 'x']], $this->h($boss))->assertForbidden();

        $admin = $this->admin();
        Setting::updateOrCreate(['key' => 'mail.password'], ['value' => Crypt::encryptString('oculta'), 'type' => 'string', 'group_name' => 'integraciones']);
        $values = $this->getJson(self::BASE . '/modulos/settings/2/valores', $this->h($admin))->assertOk();
        $values->assertJsonPath('values.form', 'smtp')->assertJsonPath('values.mail_password.has_value', true);
        $this->assertStringNotContainsString('oculta', $values->getContent());

        $this->putJson(self::BASE . '/modulos/settings/2', ['data' => ['mail_host' => 'smtp.http.test']], $this->h($admin))
            ->assertOk()->assertJsonPath('data.id', 2);
        $this->assertSame('smtp.http.test', Setting::where('key', 'mail.host')->value('value'));
    }

    // ── Configuración ERP ───────────────────────────────────────────────────

    public function test_erp_settings_values_and_catalog_actions(): void
    {
        $admin = $this->admin();
        $adapter = $this->adapter('erp-settings');
        $record = ErpSettingsForm::make(ErpSettingsForm::ERP);
        Setting::updateOrCreate(['key' => 'erp.folio_prefix'], ['value' => 'EQ', 'type' => 'string', 'group_name' => 'erp']);

        $adapter->update($record, [
            'erp_values' => [['key' => 'erp.folio_prefix', 'value' => 'EQT']],
            'quote_terms' => "Vigencia 15 días.\nPrecios en MXN.",
        ], $this->ctx($admin));
        $this->assertSame('EQT', Setting::where('key', 'erp.folio_prefix')->value('value'));
        $values = $adapter->values($record);
        $this->assertSame("Vigencia 15 días.\nPrecios en MXN.", $values['quote_terms']);
        $this->assertSame([['key' => 'erp.folio_prefix', 'value' => 'EQT']], $values['erp_values']);

        try {
            $adapter->update($record, ['erp_values' => [['key' => 'ecommerce.iva_rate', 'value' => '0']]], $this->ctx($admin));
            $this->fail('Solo claves erp.*');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('erp_values.0.key', $e->errors());
        }

        // Tipos de servicio (alta/edición: ver test_erp_service_type_create_and_update)
        $typeId = DB::table('service_types')->insertGetId(['name' => 'Sin uso', 'is_active' => true]);
        $adapter->action('service_type_delete', $record, ['service_type_id' => $typeId], $this->ctx($admin));
        $this->assertDatabaseMissing('service_types', ['id' => $typeId]);

        // Tipos de reporte
        $adapter->action('report_type_create', $record, ['key' => 'inspeccion', 'label' => 'Inspección', 'form_behavior' => 'activity'], $this->ctx($admin));
        $rt = ServiceReportType::where('key', 'inspeccion')->firstOrFail();
        $adapter->action('report_type_update', $record, ['service_report_type_id' => $rt->id, 'label' => 'Inspección visual'], $this->ctx($admin));
        $this->assertSame('Inspección visual', $rt->fresh()->label);
        $this->assertTrue($rt->fresh()->is_active);

        // Términos de cotización
        $adapter->action('quote_term_create', $record, ['title' => 'Garantía', 'body' => '12 meses.', 'applies_to' => 'both'], $this->ctx($admin));
        $adapter->action('quote_term_create', $record, ['title' => 'Pago', 'body' => '50% anticipo.', 'applies_to' => 'both'], $this->ctx($admin));
        $pago = QuoteTerm::where('title', 'Pago')->firstOrFail();
        $adapter->action('quote_term_move', $record, ['quote_term_id' => $pago->id, 'direction' => 'up'], $this->ctx($admin));
        $this->assertSame('Pago', QuoteTerm::ordered()->first()->title);
        $adapter->action('quote_term_delete', $record, ['quote_term_id' => $pago->id], $this->ctx($admin));
        $this->assertDatabaseMissing('quote_terms', ['id' => $pago->id]);

        $this->expectException(ValidationException::class);
        $adapter->action('service_type_delete', $record, ['service_type_id' => 999999], $this->ctx($admin));
    }

    public function test_erp_service_type_create_and_update(): void
    {
        // service_types no tiene created_at/updated_at: ServiceType::$timestamps = false
        // (antes «Agregar/Editar tipo de servicio» daba 500 también en el panel).
        $this->assertFalse((new ServiceType())->usesTimestamps());

        $admin = $this->admin();
        $adapter = $this->adapter('erp-settings');
        $record = ErpSettingsForm::make(ErpSettingsForm::ERP);

        $adapter->action('service_type_create', $record, ['name' => 'Mantenimiento de caldera'], $this->ctx($admin));
        $type = ServiceType::where('name', 'Mantenimiento de caldera')->firstOrFail();
        $adapter->action('service_type_update', $record, ['service_type_id' => $type->id, 'state' => 'inactive'], $this->ctx($admin));
        $this->assertFalse($type->fresh()->is_active);
        $this->assertSame('Mantenimiento de caldera', $type->fresh()->name);
    }

    // ── DevOps ──────────────────────────────────────────────────────────────

    public function test_devops_read_returns_rows_in_result_and_logs(): void
    {
        $admin = $this->admin();
        $adapter = $this->adapter('devops');
        $console = DevopsConsole::make(DevopsConsole::CONSOLE);

        $adapter->action('execute_sql', $console, ['sql' => 'SELECT 1 AS uno, 2 AS dos'], $this->ctx($admin));

        $result = $adapter->result();
        $this->assertTrue($result['ok']);
        $this->assertSame('read', $result['type']);
        $this->assertSame(['uno', 'dos'], $result['columns']);
        $this->assertEquals([[1, 2]], $result['rows']);
        $this->assertFalse($result['truncated']);
        $this->assertTrue(SystemLog::where('entity_type', 'sql')->where('action', 'select')->exists());
    }

    public function test_devops_rejects_multiple_statements_and_unconfirmed_writes(): void
    {
        $admin = $this->admin();
        $console = DevopsConsole::make(DevopsConsole::CONSOLE);

        $adapter = $this->adapter('devops');
        $adapter->action('execute_sql', $console, ['sql' => 'SELECT 1; DELETE FROM users'], $this->ctx($admin));
        $this->assertFalse($adapter->result()['ok']);
        $this->assertTrue(SystemLog::where('action', 'rejected_multi_statement')->exists());

        $adapter = $this->adapter('devops');
        $adapter->action('execute_sql', $console, ['sql' => "UPDATE settings SET value = 'x' WHERE id = 0"], $this->ctx($admin));
        $this->assertFalse($adapter->result()['ok']);
        $this->assertTrue($adapter->result()['requires_confirmation']);
        $this->assertTrue(SystemLog::where('action', 'rejected_unconfirmed_write')->exists());
    }

    public function test_devops_confirmed_write_makes_backup_first(): void
    {
        $backup = $this->mock(DatabaseBackupService::class);
        $backup->shouldReceive('createBackup')->once()->andReturn(storage_path('app/devops-backups/prueba.sql'));
        $admin = $this->admin();
        Setting::updateOrCreate(['key' => 'devops.prueba'], ['value' => 'a', 'type' => 'string', 'group_name' => 'pruebas']);

        $adapter = $this->adapter('devops');
        $adapter->action('execute_sql', DevopsConsole::make(1), [
            'sql' => "UPDATE settings SET value = 'b' WHERE `key` = 'devops.prueba'", 'confirmed' => true,
        ], $this->ctx($admin));

        $result = $adapter->result();
        $this->assertSame('write', $result['type']);
        $this->assertSame(1, $result['affected']);
        $this->assertSame('prueba.sql', $result['backup_file']);
        $this->assertSame('b', Setting::where('key', 'devops.prueba')->value('value'));
    }

    public function test_http_devops_admin_only_and_rejection_is_logged(): void
    {
        $boss = $this->user($this->role('Gerente', [['settings', 'view']]));
        $this->postJson(self::BASE . '/modulos/devops/1/acciones/execute_sql', ['data' => ['sql' => 'SELECT 1']], $this->h($boss))
            ->assertForbidden();

        $admin = $this->admin();
        $this->postJson(self::BASE . '/modulos/devops/1/acciones/execute_sql', ['data' => ['sql' => 'SELECT 1']], $this->h($admin))
            ->assertOk()->assertJsonPath('data.id', 1)->assertJsonPath('warnings.0', '1 fila(s).')
            // El motor incluye `result` del adaptador (§ 3).
            ->assertJsonPath('result.ok', true)->assertJsonPath('result.type', 'read')
            ->assertJsonPath('result.row_count', 1)->assertJsonPath('result.truncated', false);

        // El rechazo responde 200 con ok:false y su bitácora sobrevive a la transacción del motor.
        $this->postJson(self::BASE . '/modulos/devops/1/acciones/execute_sql', ['data' => ['sql' => 'DROP TABLE x; SELECT 1']], $this->h($admin))
            ->assertOk()->assertJsonPath('result.ok', false);
        $this->assertTrue(SystemLog::where('action', 'rejected_multi_statement')->exists());
    }
}
