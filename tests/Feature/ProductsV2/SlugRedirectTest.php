<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\Products;
use App\Models\Redirect;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/**
 * Cambiar el slug desde la ficha SAP deja un 301 de /producto/{viejo} a /producto/{nuevo}; con la casilla
 * «redirigir la URL anterior» desmarcada no se crea; y los cambios encadenados (A→B→C) quedan en un salto.
 */
class SlugRedirectTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private function admin(): User
    {
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'admin-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function save(User $admin, Products $p, string $slug, string $redirect = '1'): void
    {
        $brand = $p->brand_id ?: Brand::create(['name' => 'Marca ' . uniqid(), 'slug' => 'marca-' . uniqid(), 'is_active' => true])->id;
        $this->actingAs($admin)->put(route('admin.products.update', $p->id), [
            'name' => $p->name, 'sku' => $p->sku, 'category_id' => $p->category_id, 'brand_id' => $brand,
            'price' => 100, 'slug' => $slug, 'redirect_old_slug' => $redirect,
        ])->assertSessionHasNoErrors();
    }

    public function test_cambiar_slug_redirige_la_url_vieja_con_301(): void
    {
        $admin = $this->admin();
        $p = $this->makeProduct(['name' => 'Boiler Redir', 'slug' => 'boiler-viejo', 'is_active' => true]);

        $this->save($admin, $p, 'boiler-nuevo');
        $this->assertSame('boiler-nuevo', $p->fresh()->slug);

        $this->get('/producto/boiler-viejo')->assertStatus(301)->assertRedirect('/producto/boiler-nuevo');

        // Segundo cambio: la URL original salta directo a la última (sin cadena).
        $this->save($admin, $p->fresh(), 'boiler-final');
        $this->get('/producto/boiler-viejo')->assertStatus(301)->assertRedirect('/producto/boiler-final');
        $this->get('/producto/boiler-nuevo')->assertStatus(301)->assertRedirect('/producto/boiler-final');
    }

    public function test_sin_la_casilla_no_se_crea_redireccion(): void
    {
        $admin = $this->admin();
        $p = $this->makeProduct(['name' => 'Boiler Sin', 'slug' => 'sin-viejo', 'is_active' => true]);

        $this->save($admin, $p, 'sin-nuevo', '0');
        $this->assertSame(0, Redirect::count());
        $this->get('/producto/sin-viejo')->assertNotFound();
    }
}
