<?php

namespace Tests\Feature\Collections;

use App\Models\Collection;
use App\Models\HomeSection;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\User;
use App\Support\InternalLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Al cambiar el slug de una colección, el editor en vivo informa cuántos
 * enlaces internos apuntan aún a /coleccion/{viejo} y «Actualizar enlaces»
 * los reescribe a la URL nueva.
 */
class CollectionInternalLinksTest extends TestCase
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

    /** Enlaces en 3 tablas (menú, sección de inicio JSON, descripción de otra colección) + ruido. */
    private function seedLinks(): array
    {
        $menu = Menu::create(['name' => 'Principal', 'location' => 'header', 'sort_order' => 0, 'is_active' => true]);
        $item = MenuItem::create(['menu_id' => $menu->id, 'title' => 'Calderas', 'url' => '/coleccion/calderas', 'sort_order' => 0, 'is_active' => true]);
        // Slug parcial: NO debe contarse.
        $partial = MenuItem::create(['menu_id' => $menu->id, 'title' => 'Extra', 'url' => '/coleccion/calderas-extra', 'sort_order' => 1, 'is_active' => true]);

        $section = HomeSection::create([
            'type' => 'banner', 'page' => 'home', 'zone' => 'stack', 'title' => 'Banner calderas',
            'config' => ['button_url' => 'https://equitermindustries.com.mx/coleccion/calderas?ref=home', 'other' => '/coleccion/calderasx'],
            'heading_link' => ['url' => '/coleccion/calderas/'],
            'sort_order' => 0, 'is_active' => true,
        ]);

        $other = Collection::create([
            'name' => 'Accesorios', 'slug' => 'accesorios', 'type' => 'manual', 'is_active' => true,
            'description' => '<p>Ver <a href="/coleccion/calderas">calderas</a> y '
                . '<a href="https://www.equitermindustries.com.mx/coleccion/calderas#top">aquí</a>; '
                . 'no <a href="https://otro-sitio.com/coleccion/calderas">externo</a> ni /blog/coleccion/calderas.</p>',
        ]);

        return compact('item', 'partial', 'section', 'other');
    }

    public function test_cuenta_enlaces_en_varias_tablas_y_omite_slug_parcial(): void
    {
        $this->seedLinks();

        $r = InternalLinks::find('/coleccion/calderas');

        // menú (1) + sección (config 1 + heading_link 1) + colección (2)
        $this->assertSame(5, $r['links']);
        $this->assertSame(3, $r['pages']);
        $types = collect($r['items'])->pluck('type')->sort()->values()->all();
        $this->assertSame(['Colección', 'Menú', 'Sección de página'], $types);
        $this->assertNotNull(collect($r['items'])->firstWhere('type', 'Menú')['edit_url']);
    }

    public function test_guardar_slug_devuelve_conteo_y_actualizar_reescribe(): void
    {
        $admin = $this->adminUser();
        $seed = $this->seedLinks();
        $c = Collection::create(['name' => 'Calderas', 'slug' => 'calderas', 'type' => 'manual', 'is_active' => true]);

        $res = $this->actingAs($admin)->putJson(route('admin.collections.live-editor.general', $c->id), [
            'name' => 'Calderas', 'slug' => 'calderas-industriales',
        ])->assertOk();
        $res->assertJsonPath('internal_links.links', 5)
            ->assertJsonPath('internal_links.pages', 3)
            ->assertJsonPath('internal_links.old_slug', 'calderas')
            ->assertJsonPath('internal_links.new_path', '/coleccion/calderas-industriales');

        $this->getJson(route('admin.collections.internal-links', [$c->id, 'old' => 'calderas']))
            ->assertOk()->assertJsonPath('links', 5);

        $this->postJson(route('admin.collections.internal-links.update', $c->id), ['old' => 'calderas'])
            ->assertOk()
            ->assertJsonPath('updated', 5)
            ->assertJsonPath('pages', 3)
            ->assertJsonPath('remaining', 0);

        $this->assertSame('/coleccion/calderas-industriales', $seed['item']->fresh()->url);
        $this->assertSame('/coleccion/calderas-extra', $seed['partial']->fresh()->url);

        $section = $seed['section']->fresh();
        $this->assertSame('https://equitermindustries.com.mx/coleccion/calderas-industriales?ref=home', $section->config['button_url']);
        $this->assertSame('/coleccion/calderasx', $section->config['other']);
        $this->assertSame('/coleccion/calderas-industriales/', $section->heading_link['url']);

        $desc = $seed['other']->fresh()->description;
        $this->assertStringContainsString('href="/coleccion/calderas-industriales"', $desc);
        $this->assertStringContainsString('https://www.equitermindustries.com.mx/coleccion/calderas-industriales#top', $desc);
        $this->assertStringContainsString('https://otro-sitio.com/coleccion/calderas"', $desc);
        $this->assertStringContainsString('/blog/coleccion/calderas.', $desc);

        // Segundo conteo: ya no queda nada.
        $this->getJson(route('admin.collections.internal-links', [$c->id, 'old' => 'calderas']))
            ->assertOk()->assertJsonPath('links', 0)->assertJsonPath('pages', 0);
    }

    public function test_sin_cambio_de_slug_no_hay_conteo(): void
    {
        $c = Collection::create(['name' => 'Calderas', 'slug' => 'calderas', 'type' => 'manual', 'is_active' => true]);

        $this->actingAs($this->adminUser())->putJson(route('admin.collections.live-editor.general', $c->id), [
            'name' => 'Calderas 2', 'slug' => 'calderas',
        ])->assertOk()->assertJsonPath('internal_links', null);
    }

    public function test_rechaza_slug_anterior_igual_al_actual_o_de_otra_coleccion(): void
    {
        $admin = $this->adminUser();
        $c = Collection::create(['name' => 'Calderas', 'slug' => 'calderas', 'type' => 'manual', 'is_active' => true]);
        Collection::create(['name' => 'Bombas', 'slug' => 'bombas', 'type' => 'manual', 'is_active' => true]);

        $this->actingAs($admin)->postJson(route('admin.collections.internal-links.update', $c->id), ['old' => 'calderas'])
            ->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.collections.internal-links.update', $c->id), ['old' => 'bombas'])
            ->assertStatus(422);
    }

    public function test_forma_json_escapada(): void
    {
        [$text, $n] = InternalLinks::replaceIn('{"u":"\/coleccion\/calderas","v":"\/coleccion\/calderas-x"}', '/coleccion/calderas', '/coleccion/nueva');

        $this->assertSame(1, $n);
        $this->assertSame('{"u":"\/coleccion\/nueva","v":"\/coleccion\/calderas-x"}', $text);
    }
}
