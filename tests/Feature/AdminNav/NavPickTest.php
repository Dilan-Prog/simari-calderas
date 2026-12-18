<?php

namespace Tests\Feature\AdminNav;

use App\Models\Brand;
use App\Models\Permission;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\AdminNav;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/** Directorios › Editar / Eliminar: la lupa para elegir el registro y a dónde lleva. */
class NavPickTest extends TestCase
{
    use RefreshDatabase;
    use CreatesCatalogFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        Setting::set(SapUi::SETTING_KEY, '1');
        AdminNav::flush();
    }

    private function user(string $role, array $perms = []): User
    {
        $r = Role::firstOrCreate(['name_role' => $role], ['name_role_es' => $role]);
        foreach ($perms as [$m, $a]) {
            $p = Permission::firstOrCreate(['module' => $m, 'action' => $a], ['name' => "$m $a", 'code' => "$m.$a"]);
            $r->permissions()->syncWithoutDetaching([$p->id]);
        }

        return User::create([
            'first_name' => 'U', 'last_name' => 'T', 'position' => $role, 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $r->id,
        ]);
    }

    public function test_editar_lista_productos_y_lleva_a_la_ficha_en_modo_editar(): void
    {
        $p = $this->makeProduct();
        $this->actingAs($this->user('Administrador'));

        $this->get(route('admin.nav.pick', ['products', 'editar']))->assertOk()
            ->assertSee('data-nav-pick', false)->assertSee('Abrir en Editar', false)
            // Pantalla en la misma ventana: pregunta + campo con lupa F4 (sin ventana flotante al entrar).
            ->assertSee('¿Qué producto quieres editar?', false)->assertSee('data-sap-f4', false)
            ->assertSee('__ID__?modo=editar', false);

        $r = $this->getJson(route('admin.nav.pick.rows', ['products', 'editar']))->assertOk();
        $row = collect($r->json('rows'))->firstWhere('id', (string) $p->id);
        $this->assertSame(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']), $row['go']);
        $this->assertSame('Editar producto · Elige el registro', $r->json('meta.title'));

        // Búsqueda en el servidor (?q=) por SKU.
        $q = $this->getJson(route('admin.nav.pick.rows', ['products', 'editar', 'q' => $p->sku]))->json('rows');
        $this->assertSame([(string) $p->id], array_column($q, 'id'));
    }

    public function test_eliminar_lleva_a_la_ficha_con_accion_eliminar(): void
    {
        $p = $this->makeProduct();
        $this->actingAs($this->user('Administrador'));
        $row = collect($this->getJson(route('admin.nav.pick.rows', ['products', 'eliminar']))->json('rows'))->firstWhere('id', (string) $p->id);
        $this->assertSame(route('admin.products-v2.show', ['id' => $p->id, 'accion' => 'eliminar']), $row['go']);
    }

    public function test_sin_permiso_no_hay_eliminar_ni_pantalla(): void
    {
        $u = $this->user('Capturista', [['products', 'view'], ['products', 'edit'], ['products-v2', 'view']]);
        $this->actingAs($u);
        $this->get(route('admin.nav.pick', ['products', 'eliminar']))->assertNotFound();
        $this->get(route('admin.nav.pick', ['products', 'editar']))->assertOk();

        $mods = collect(app(AdminNav::class)->tree($u)[0]['modules'] ?? []);
        $keys = array_column($mods->firstWhere('key', 'ecommerce.products')['actions'] ?? [], 'key');
        $this->assertContains('ecommerce.products.edit', $keys);
        $this->assertNotContains('ecommerce.products.delete', $keys);
    }

    public function test_pagos_solo_eliminar_y_requisiciones_solo_editar(): void
    {
        $this->actingAs($this->user('Administrador'));
        $this->get(route('admin.nav.pick', ['payments', 'editar']))->assertNotFound();
        $this->get(route('admin.nav.pick', ['sales-orders', 'eliminar']))->assertNotFound();
        $this->get(route('admin.nav.pick', ['no-existe', 'editar']))->assertNotFound();
    }
}
