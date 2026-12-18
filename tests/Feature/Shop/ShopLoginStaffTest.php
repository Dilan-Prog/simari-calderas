<?php

namespace Tests\Feature\Shop;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Una sola pantalla de inicio de sesión («Bienvenido de nuevo», /cuenta/iniciar-sesion): el equipo Equiterm
 * entra con su correo y contraseña del panel y va directo al panel; ya no hay enlace aparte en el footer.
 */
class ShopLoginStaffTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Mariana', 'last_name' => 'Ruiz', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'equipo-' . uniqid() . '@example.test',
            'password' => bcrypt('secreto-de-prueba'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);
    }

    public function test_el_equipo_entra_por_la_pantalla_de_la_tienda_y_va_al_panel(): void
    {
        $user = $this->staff();

        $this->post(route('shop.login.store'), ['email' => $user->email, 'password' => 'secreto-de-prueba'])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_contrasena_incorrecta_sigue_rechazandose(): void
    {
        $user = $this->staff();

        $this->from(route('shop.login'))
            ->post(route('shop.login.store'), ['email' => $user->email, 'password' => 'otra'])
            ->assertRedirect(route('shop.login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_el_footer_ya_no_trae_el_inicio_de_sesion_del_panel(): void
    {
        $this->get(route('shop.login'))->assertOk()
            ->assertDontSee('Entrar al panel')
            ->assertDontSee('Panel Admin');
    }
}
