<?php

namespace Tests\Feature\RedirectsV2;

use App\Models\Redirect;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Redirecciones (20 dic 2026): hoja, ficha (crear, editar, validar ciclos) y eliminar. */
class RedirectsV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private function resetSettingCache(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
    }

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

    public function test_hoja_y_ficha_se_muestran(): void
    {
        $admin = $this->admin();
        $r = Redirect::record('/producto/viejo', '/producto/nuevo');

        $this->actingAs($admin)->get(route('admin.redirects-v2.index'))->assertOk()->assertSee('Redirecciones');
        $rows = $this->actingAs($admin)->getJson(route('admin.redirects-v2.data', ['tipo' => 'producto']))->assertOk()->json('rows');
        $this->assertSame('/producto/viejo', $rows[0]['old_path']);
        $this->assertSame('Producto', $rows[0]['tipo_label']);

        $this->actingAs($admin)->get(route('admin.redirects-v2.show', $r->id))->assertOk()->assertSee('/producto/nuevo');
        $this->actingAs($admin)->get(route('admin.redirects-v2.edit', $r->id))->assertOk();
        $this->actingAs($admin)->get(route('admin.redirects-v2.create', ['copy' => $r->id]))->assertOk();
    }

    public function test_crear_editar_y_funciona_en_el_sitio(): void
    {
        $admin = $this->admin();
        $p = $this->makeProduct(['name' => 'Destino', 'slug' => 'destino-' . uniqid(), 'is_active' => true]);

        $id = $this->actingAs($admin)->postJson(route('admin.redirects-v2.store'), [
            'old_path' => url('/producto/promo-vieja/'), 'new_path' => 'producto/' . $p->slug, 'status_code' => '301',
        ])->assertOk()->json('id');
        $r = Redirect::find($id);
        $this->assertSame('/producto/promo-vieja', $r->old_path);   // se quita el dominio propio y la «/» final
        $this->assertSame('/producto/' . $p->slug, $r->new_path);
        $this->get('/producto/promo-vieja')->assertStatus(301)->assertRedirect('/producto/' . $p->slug);

        $this->actingAs($admin)->putJson(route('admin.redirects-v2.update', $id), [
            'old_path' => '/producto/promo-vieja', 'new_path' => 'https://equiterm.example/externa', 'status_code' => '302',
        ])->assertOk();
        $this->get('/producto/promo-vieja')->assertStatus(302)->assertRedirect('https://equiterm.example/externa');

        // Duplicado, misma URL y ciclo se rechazan.
        $this->actingAs($admin)->postJson(route('admin.redirects-v2.store'), ['old_path' => '/producto/promo-vieja', 'new_path' => '/x', 'status_code' => 301])
            ->assertStatus(422)->assertJsonValidationErrors('old_path');
        $this->actingAs($admin)->postJson(route('admin.redirects-v2.store'), ['old_path' => '/a', 'new_path' => '/a', 'status_code' => 301])
            ->assertStatus(422)->assertJsonValidationErrors('new_path');
        Redirect::record('/b', '/c');
        $this->actingAs($admin)->postJson(route('admin.redirects-v2.store'), ['old_path' => '/c', 'new_path' => '/b', 'status_code' => 301])
            ->assertStatus(422)->assertJsonValidationErrors('new_path');
    }

    public function test_crear_colapsa_cadenas_y_eliminar(): void
    {
        $admin = $this->admin();
        $a = Redirect::record('/viejo-1', '/viejo-2');
        $this->actingAs($admin)->postJson(route('admin.redirects-v2.store'), ['old_path' => '/viejo-2', 'new_path' => '/final', 'status_code' => 301])->assertOk();
        $this->assertSame('/final', $a->fresh()->new_path);

        $this->actingAs($admin)->postJson(route('admin.redirects-v2.dependencies'), ['ids' => [$a->id]])->assertOk()->assertJsonPath('items.0.label', '/viejo-1');
        $this->actingAs($admin)->deleteJson(route('admin.redirects-v2.destroy'), ['ids' => [$a->id]])->assertOk();
        $this->assertNull($a->fresh());
        $this->get('/viejo-1')->assertNotFound();
    }

    public function test_la_ficha_del_producto_muestra_la_casilla_y_las_urls_anteriores(): void
    {
        $this->resetSettingCache();
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        $this->resetSettingCache();
        $admin = $this->admin();
        $p = $this->makeProduct(['name' => 'Con historia', 'slug' => 'con-historia-' . uniqid()]);
        Redirect::record('/producto/nombre-viejo', '/producto/' . $p->slug);

        $html = $this->actingAs($admin)->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']))->assertOk()->getContent();
        $this->assertStringContainsString('name="redirect_old_slug"', $html);
        $this->assertStringContainsString('/producto/nombre-viejo', $html);
        $this->assertStringContainsString('redirecciones-v2?q=', $html);
    }
}
