<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Un usuario interno suspendido no entra al panel ni conserva la sesión que ya tenía abierta. */
class SuspendedUserAccessTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'Tu cuenta está suspendida. Contacta al administrador.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $status, string $role = 'Ventas'): User
    {
        $role = Role::firstOrCreate(['name_role' => $role], ['name_role_es' => $role]);

        return User::factory()->create(['status' => $status, 'role_id' => $role->id]);
    }

    /** @dataProvider logins */
    public function test_un_suspendido_no_inicia_sesion(string $route): void
    {
        $user = $this->user('suspended');

        $this->post(route($route), ['email' => $user->email, 'password' => 'password', 'remember' => '1'])
            ->assertSessionHasErrors(['email' => self::MESSAGE]);
        $this->assertGuest('web');
    }

    /** @dataProvider logins */
    public function test_con_otra_contrasena_no_se_revela_la_suspension(string $route): void
    {
        $user = $this->user('suspended');

        $this->post(route($route), ['email' => $user->email, 'password' => 'otra'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    /** @dataProvider logins */
    public function test_activo_e_inactivo_siguen_entrando(string $route): void
    {
        foreach (['active', 'inactive'] as $status) {
            $user = $this->user($status);
            $this->post(route($route), ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route('admin.dashboard'));
            $this->assertAuthenticatedAs($user, 'web');
            auth('web')->logout();
        }
    }

    public static function logins(): array
    {
        return ['pantalla del equipo' => ['login'], 'pantalla de la tienda' => ['shop.login']];
    }

    public function test_al_suspender_se_cierra_la_sesion_abierta(): void
    {
        $user = $this->user('active');
        $this->actingAs($user);
        $user->update(['status' => 'suspended']);

        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => self::MESSAGE]);
        $this->assertGuest('web');
    }

    public function test_una_peticion_json_de_un_suspendido_recibe_401(): void
    {
        $this->actingAs($this->user('suspended'))
            ->getJson(route('admin.dashboard'))
            ->assertStatus(401)->assertJson(['message' => self::MESSAGE]);
    }

    public function test_nadie_se_suspende_a_si_mismo(): void
    {
        $admin = $this->user('active', 'admin');

        $this->actingAs($admin)->putJson(route('admin.users.update', $admin->id), [
            'first_name' => 'A', 'last_name' => 'B', 'email' => $admin->email, 'position' => 'Dir',
            'phone' => '5555555555', 'status' => 'suspended', 'rfc' => $admin->rfc, 'role_id' => $admin->role_id,
        ])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame('active', $admin->fresh()->status);
    }
}
