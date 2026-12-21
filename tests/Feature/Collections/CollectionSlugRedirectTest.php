<?php

namespace Tests\Feature\Collections;

use App\Models\Collection;
use App\Models\Redirect;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Casilla «Redirigir la URL anterior (301)» del editor de colecciones:
 * al cambiar el slug, /coleccion/{viejo} manda 301 a la nueva URL
 * (sin cadenas); desmarcada, no se crea redirección.
 */
class CollectionSlugRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'admin-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'XAXX010101000',
            'role_id' => $role->id,
        ]);
    }

    public function test_cambiar_slug_deja_301_sin_cadenas(): void
    {
        $admin = $this->adminUser();
        $c = Collection::create(['name' => 'Calentador Rinnai', 'slug' => 'boiler-de-paso-rinnai', 'type' => 'manual', 'is_active' => true]);

        $this->actingAs($admin)->putJson(route('admin.collections.live-editor.general', $c->id), [
            'name' => 'Calentador Rinnai', 'slug' => 'calentadores-rinnai', 'redirect_old_slug' => true,
        ])->assertOk();

        $this->get('/coleccion/boiler-de-paso-rinnai')
            ->assertStatus(301)
            ->assertRedirect('/coleccion/calentadores-rinnai');

        // Segundo cambio: la URL original va directo a la final.
        $this->actingAs($admin)->putJson(route('admin.collections.live-editor.general', $c->id), [
            'name' => 'Calentador Rinnai', 'slug' => 'calentadores-de-paso-rinnai',
        ])->assertOk();

        $this->get('/coleccion/boiler-de-paso-rinnai')->assertRedirect('/coleccion/calentadores-de-paso-rinnai');
        $this->get('/coleccion/calentadores-rinnai')->assertRedirect('/coleccion/calentadores-de-paso-rinnai');
    }

    public function test_casilla_desmarcada_no_crea_redireccion(): void
    {
        $c = Collection::create(['name' => 'Calderas', 'slug' => 'calderas', 'type' => 'manual', 'is_active' => true]);

        $this->actingAs($this->adminUser())->putJson(route('admin.collections.live-editor.general', $c->id), [
            'name' => 'Calderas', 'slug' => 'calderas-industriales', 'redirect_old_slug' => false,
        ])->assertOk();

        $this->assertSame(0, Redirect::where('old_path', '/coleccion/calderas')->count());
    }

    public function test_el_editor_muestra_la_casilla(): void
    {
        $c = Collection::create(['name' => 'Calderas', 'slug' => 'calderas', 'type' => 'manual', 'is_active' => true]);

        $this->actingAs($this->adminUser())->get(route('admin.collections.live-editor', $c->id))
            ->assertOk()
            ->assertSee('redirectsUrl', false);
    }
}
