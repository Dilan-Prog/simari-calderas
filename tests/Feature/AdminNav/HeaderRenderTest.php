<?php

namespace Tests\Feature\AdminNav;

use App\Http\Controllers\Backend\Nav\NavPagesController;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Header único (sin menú lateral) detrás del ajuste `ui.sap_nav`: master pinta el header en lugar del
 * sidebar, Inicio y Preferencias responden, y las páginas incrustadas nunca llevan header.
 */
class HeaderRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCaches();
    }

    private function resetCaches(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
        NavPagesController::flushPayload();
        if (class_exists(\App\Support\AdminNav::class) && method_exists(\App\Support\AdminNav::class, 'flush')) {
            \App\Support\AdminNav::flush();
        }
    }

    private function navOn(bool $on): void
    {
        Setting::set('ui.sap_nav', $on ? '1' : '0');
        $this->resetCaches();
    }

    private function user(string $roleName = 'Administrador', array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(['module' => $module, 'action' => $action]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Mariana', 'last_name' => 'Ruiz', 'position' => $roleName,
            'phone' => '5555555555', 'email' => 'u-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);
    }

    public function test_con_el_ajuste_encendido_master_pinta_el_header_y_no_el_menu_lateral(): void
    {
        $this->navOn(true);

        $res = $this->actingAs($this->user())->get(route('admin.nav.home'))->assertOk();

        $res->assertSee('id="sapNav"', false)
            ->assertSee('data-sapnav-input', false)
            ->assertSee('Buscar módulo o acción…')
            ->assertSee('Directorios')
            ->assertSee('id="sapNavData"', false)
            ->assertSee('id="sapNavConfig"', false)
            ->assertSee('sap-nav.js', false)
            ->assertSee('sap-nav-on', false)
            ->assertDontSee('id="adminSidebar"', false)
            ->assertDontSee('admin-mobile-bar', false);
    }

    public function test_el_header_trae_el_arbol_en_linea_y_las_preferencias(): void
    {
        $this->navOn(true);

        $html = $this->actingAs($this->user())->get(route('admin.nav.home'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<script type="application\/json" id="sapNavData">(.*?)<\/script>/s', $html);
        preg_match('/<script type="application\/json" id="sapNavData">(.*?)<\/script>/s', $html, $m);
        $payload = json_decode($m[1], true);
        $this->assertIsArray($payload);
        $this->assertArrayHasKey('sections', $payload);
        $this->assertArrayHasKey('favorites', $payload);
        $this->assertArrayHasKey('recents', $payload);
        $this->assertSame(['iconStyle' => 'carpetas', 'navMode' => 'arbol', 'position' => 'inicio'], $payload['prefs']);
        $this->assertStringContainsString('data-pos="inicio"', $html);
        $this->assertStringContainsString('Preferencias de navegación', $html);
        $this->assertStringContainsString('Cerrar sesión', $html);
    }

    public function test_con_el_ajuste_apagado_sigue_el_menu_lateral(): void
    {
        $this->navOn(false);

        $res = $this->actingAs($this->user())->get(route('admin.nav.home'))->assertOk();

        $res->assertSee('id="adminSidebar"', false)
            ->assertDontSee('id="sapNav"', false)
            ->assertDontSee('sap-nav-on', false)
            // El buscador sigue disponible para las páginas SAP (botón Buscar), sin header.
            ->assertSee('id="sapNavConfig"', false);
    }

    public function test_inicio_y_preferencias_responden(): void
    {
        $this->navOn(true);
        $user = $this->user();

        $this->actingAs($user)->get(route('admin.nav.home'))->assertOk()->assertSee('aria-label="Inicio"', false);

        $this->actingAs($user)->get(route('admin.nav.preferences'))->assertOk()
            ->assertSee('Preferencias de navegación')
            ->assertSee('1. Estilo de íconos')
            ->assertSee('2. Modo de navegación')
            ->assertSee('3. Posición del buscador')
            ->assertSee('Guardar preferencias')
            ->assertSee('Restablecer');
    }

    public function test_un_usuario_sin_permisos_especiales_tambien_ve_el_header(): void
    {
        $this->navOn(true);
        $seller = $this->user('Vendedor', [['quotes', 'view']]);

        $this->actingAs($seller)->get(route('admin.nav.home'))->assertOk()
            ->assertSee('id="sapNav"', false)
            ->assertSee('Vendedor');
    }

    public function test_las_paginas_incrustadas_nunca_llevan_header(): void
    {
        $this->navOn(true);

        $res = $this->actingAs($this->user())->get(route('admin.nav.home', ['embed' => 1]))->assertOk();

        $res->assertDontSee('id="sapNav"', false)
            ->assertDontSee('id="sapNavConfig"', false)
            ->assertDontSee('sap-nav.js', false);
    }

    public function test_la_carga_inicial_respeta_las_preferencias_guardadas(): void
    {
        if (! class_exists(\App\Models\UserPreference::class) || ! \Illuminate\Support\Facades\Schema::hasTable('user_preferences')) {
            $this->markTestSkipped('Las preferencias las guarda NAV-BE (user_preferences).');
        }
        $this->navOn(true);
        $user = $this->user();
        \App\Models\UserPreference::put($user->id, 'nav', ['iconStyle' => 'carpetas', 'navMode' => 'columnas', 'position' => 'final']);
        $this->resetCaches();

        $this->actingAs($user)->get(route('admin.nav.home'))->assertOk()
            ->assertSee('data-pos="final"', false)
            ->assertSee('data-mode="columnas"', false)
            ->assertSee('data-icons="carpetas"', false)
            ->assertSee('Columnas · Carpetas');
    }

    public function test_las_paginas_sap_no_repiten_el_buscador_cuando_hay_header(): void
    {
        if (! \Illuminate\Support\Facades\Route::has('admin.products-v2.index')) {
            $this->markTestSkipped('Sin la vista v2 de Productos.');
        }
        Setting::set('ui.sap_products', '1');
        $admin = $this->user();

        $this->navOn(false);
        $this->actingAs($admin)->get(route('admin.products-v2.index'))->assertOk()->assertSee('data-sap-search', false);

        $this->navOn(true);
        $this->actingAs($admin)->get(route('admin.products-v2.index'))->assertOk()
            ->assertSee('id="sapNav"', false)
            ->assertDontSee('data-sap-search', false);
    }
}
