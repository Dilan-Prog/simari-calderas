<?php

namespace Tests\Feature\Mobile;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\ModuleCatalogValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Correcciones de seguridad del panel y la API móvil:
 *  - R-01: quien no es administrador no crea/edita/borra administradores ni asigna ese rol.
 *  - R-08: cambiar el rol limpia la caché de permisos al momento.
 *  - W-01/MOV-01: los tokens de la app caducan y se revocan al cambiar
 *    contraseña, rol o suspender al usuario.
 *  - FORBIDDEN de ModuleCatalogValidator: configuración sensible solo admin_only.
 *
 * Correr: DB_DATABASE=laravel_test_sistema php artisan test --filter=MobileSecurityFixesTest
 */
class MobileSecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/mobile/v1';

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
            'rfc' => strtoupper(substr(md5(uniqid('', true)), 0, 13)), 'role_id' => $role->id,
        ]);
    }

    private function adminRole(): Role
    {
        return $this->role('Administrador');
    }

    private function manager(): User
    {
        return $this->user($this->role('Recursos humanos', [
            ['users', 'view'], ['users', 'create'], ['users', 'edit'], ['users', 'delete'],
            ['roles', 'view'], ['roles', 'create'], ['roles', 'edit'], ['roles', 'delete'],
        ]));
    }

    private function newUserPayload(int $roleId, array $over = []): array
    {
        return $over + [
            'first_name' => 'Nuevo', 'last_name' => 'Usuario', 'email' => 'n-' . uniqid() . '@example.com',
            'position' => 'Técnico', 'phone' => '5551112222', 'status' => 'active',
            'rfc' => 'ABCD' . random_int(100000, 999999) . 'XY1', 'role_id' => $roleId,
            'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1',
        ];
    }

    private function editPayload(User $u, array $over = []): array
    {
        return $over + [
            'first_name' => $u->first_name, 'last_name' => $u->last_name, 'email' => $u->email,
            'position' => $u->position, 'phone' => $u->phone, 'status' => $u->status,
            'rfc' => $u->rfc, 'role_id' => $u->role_id,
        ];
    }

    private function token(User $u): string
    {
        return $u->createToken('tel', ['mobile'], now()->addDays(90))->plainTextToken;
    }

    // ── R-01 ────────────────────────────────────────────────────────────────

    public function test_non_admin_cannot_create_an_admin_in_the_panel(): void
    {
        $admin = $this->adminRole();
        $manager = $this->manager();

        $this->actingAs($manager)
            ->postJson(route('admin.users.store'), $this->newUserPayload($admin->id, ['email' => 'escalada@example.com']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('role_id');

        $this->assertDatabaseMissing('users', ['email' => 'escalada@example.com']);
    }

    public function test_non_admin_can_still_create_regular_users(): void
    {
        $tech = $this->role('Tecnico');

        $this->actingAs($this->manager())
            ->postJson(route('admin.users.store'), $this->newUserPayload($tech->id, ['email' => 'normal@example.com']))
            ->assertOk();

        $this->assertDatabaseHas('users', ['email' => 'normal@example.com', 'role_id' => $tech->id]);
    }

    public function test_admin_can_create_an_admin(): void
    {
        $role = $this->adminRole();
        $admin = $this->user($role);

        $this->actingAs($admin)
            ->postJson(route('admin.users.store'), $this->newUserPayload($role->id, ['email' => 'otro-admin@example.com']))
            ->assertOk();

        $this->assertDatabaseHas('users', ['email' => 'otro-admin@example.com', 'role_id' => $role->id]);
    }

    public function test_non_admin_cannot_promote_a_user_to_admin(): void
    {
        $tech = $this->user($this->role('Tecnico'));

        $this->actingAs($this->manager())
            ->putJson(route('admin.users.update', $tech->id), $this->editPayload($tech, ['role_id' => $this->adminRole()->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('role_id');

        $this->assertNotSame($this->adminRole()->id, $tech->fresh()->role_id);
    }

    public function test_non_admin_cannot_edit_or_change_password_of_an_admin(): void
    {
        $admin = $this->user($this->adminRole());
        $hash = $admin->password;

        $this->actingAs($this->manager())
            ->putJson(route('admin.users.update', $admin->id), $this->editPayload($admin, [
                'first_name' => 'Cambiado', 'password' => 'tomada-123', 'password_confirmation' => 'tomada-123',
            ]))
            ->assertForbidden();

        $this->assertSame($hash, $admin->fresh()->password);
        $this->assertNotSame('Cambiado', $admin->fresh()->first_name);
    }

    public function test_non_admin_cannot_delete_an_admin(): void
    {
        $admin = $this->user($this->adminRole());

        $this->actingAs($this->manager())
            ->delete(route('admin.users.destroy', $admin->id))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_non_admin_cannot_edit_the_admin_role(): void
    {
        $role = $this->adminRole();

        $this->actingAs($this->manager())
            ->put(route('admin.roles.update', $role->id), ['name_role' => 'Ex administrador'])
            ->assertForbidden();

        $this->assertSame('Administrador', $role->fresh()->name_role);
    }

    // ── R-08 ────────────────────────────────────────────────────────────────

    public function test_changing_the_role_clears_the_permission_cache_immediately(): void
    {
        $viewer = $this->role('Ventas', [['quotes', 'view']]);
        $other = $this->role('Compras', [['suppliers', 'view']]);
        $u = $this->user($viewer);

        $this->assertTrue($u->hasPermission('quotes'));   // queda en caché 60 min

        $this->actingAs($this->user($this->adminRole()))
            ->putJson(route('admin.users.update', $u->id), $this->editPayload($u, ['role_id' => $other->id]))
            ->assertOk();

        $fresh = User::find($u->id);
        $this->assertFalse($fresh->hasPermission('quotes'));
        $this->assertTrue($fresh->hasPermission('suppliers'));
    }

    public function test_deleting_a_role_clears_cache_and_tokens_of_its_users(): void
    {
        $role = $this->role('Temporal', [['quotes', 'view']]);
        $u = $this->user($role);
        $this->assertTrue($u->hasPermission('quotes'));
        $this->token($u);

        $this->actingAs($this->user($this->adminRole()))
            ->delete(route('admin.roles.destroy', $role->id))
            ->assertRedirect();

        $fresh = User::find($u->id);
        $this->assertNull($fresh->role_id);
        $this->assertFalse($fresh->hasPermission('quotes'));
        $this->assertSame(0, $fresh->tokens()->count());
    }

    // ── W-01 / MOV-01: caducidad ────────────────────────────────────────────

    public function test_login_issues_a_token_that_expires(): void
    {
        $u = $this->user($this->role('Tecnico'), ['email' => 'tec@example.com']);

        $res = $this->postJson(self::BASE . '/login', [
            'email' => 'tec@example.com', 'password' => 'secret-123', 'device_name' => 'Pixel',
        ])->assertOk()->assertJsonStructure(['token', 'expires_at', 'user']);

        $token = PersonalAccessToken::findToken($res->json('token'));
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->between(now()->addDays(89), now()->addDays(91)));
        $this->assertSame(['mobile'], $token->abilities);
    }

    public function test_expired_token_is_rejected_with_401(): void
    {
        $u = $this->user($this->role('Tecnico'));
        $plain = $u->createToken('tel', ['mobile'], now()->subMinute())->plainTextToken;

        $this->getJson(self::BASE . '/me', ['Authorization' => "Bearer $plain"])->assertUnauthorized();
    }

    // ── W-01 / MOV-01: revocación ───────────────────────────────────────────

    public function test_password_change_revokes_mobile_tokens(): void
    {
        $u = $this->user($this->role('Tecnico'));
        $plain = $this->token($u);
        $other = $this->user($this->role('Tecnico'));
        $this->token($other);

        $this->getJson(self::BASE . '/me', ['Authorization' => "Bearer $plain"])->assertOk();

        $this->actingAs($this->user($this->adminRole()))
            ->putJson(route('admin.users.update', $u->id), $this->editPayload($u, [
                'password' => 'nueva-clave-1', 'password_confirmation' => 'nueva-clave-1',
            ]))->assertOk();

        $this->assertSame(0, $u->tokens()->count());
        $this->assertSame(1, $other->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->getJson(self::BASE . '/me', ['Authorization' => "Bearer $plain"])->assertUnauthorized();
    }

    public function test_role_change_and_suspension_revoke_tokens_but_plain_edits_do_not(): void
    {
        $u = $this->user($this->role('Tecnico'));
        $this->token($u);

        // Editar el nombre no corta la sesión.
        $u->update(['first_name' => 'Otro']);
        $this->assertSame(1, $u->tokens()->count());

        // Pasar a inactivo tampoco (los inactivos sí entran a la app).
        $u->update(['status' => 'inactive']);
        $this->assertSame(1, $u->tokens()->count());

        $u->update(['role_id' => $this->role('Ventas')->id]);
        $this->assertSame(0, $u->tokens()->count());

        $this->token($u);
        $u->update(['status' => 'suspended']);
        $this->assertSame(0, $u->tokens()->count());
    }

    // ── Configuración sensible (ModuleCatalogValidator::FORBIDDEN) ──────────

    public function test_sensitive_modules_are_allowed_only_when_declared_admin_only(): void
    {
        foreach (['credentials', 'settings', 'erp-settings', 'devops'] as $key) {
            $this->assertTrue(ModuleCatalogValidator::isSensitive($key));
            $this->assertTrue(ModuleCatalogValidator::isAllowed($key), $key);
        }
        $this->assertFalse(ModuleCatalogValidator::isAllowed('seo'));
        $this->assertTrue(ModuleCatalogValidator::isAllowed('suppliers'));

        $admin = $this->user($this->adminRole());
        $boss = $this->user($this->role('Gerente', [['credentials', 'view'], ['settings', 'view']]));

        $this->assertTrue(ModuleCatalogValidator::allowedFor('credentials', $admin));
        $this->assertFalse(ModuleCatalogValidator::allowedFor('credentials', $boss));
        $this->assertFalse(ModuleCatalogValidator::allowedFor('settings', $boss));
        $this->assertFalse(ModuleCatalogValidator::allowedFor('seo', $admin));
        $this->assertTrue(ModuleCatalogValidator::allowedFor('suppliers', $boss));

        // Sin admin_only en mobile_forms vuelve a estar prohibido.
        config(['mobile_forms.sistema.credentials.admin_only' => false]);
        $this->assertFalse(ModuleCatalogValidator::isAllowed('credentials'));
    }

    public function test_validator_flags_a_sensitive_read_module_without_admin_only(): void
    {
        config(['mobile_modules.zz_prueba' => [
            'seo' => ['model' => \App\Models\Setting::class, 'list' => ['title' => 'key']],
        ]]);

        $errors = app(ModuleCatalogValidator::class)->validate();

        $this->assertArrayHasKey('seo', $errors);
        $this->assertStringContainsString('prohibido', implode(' ', $errors['seo']));
    }
}
