<?php

namespace Tests\Feature\AdminNav;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserNavItem;
use App\Support\AdminNav;
use App\Support\SapNav;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Header SAP — registro de navegación (config/admin_nav.php), filtro por permisos, Favoritos,
 * Recientes, resumen del módulo y preferencias por usuario.
 */
class AdminNavTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
        AdminNav::flush();
    }

    private function resetSettingCache(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
    }

    private function userWithRole(string $roleName, array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(
                ['module' => $module, 'action' => $action],
                ['name' => "$module $action", 'code' => "$module.$action"]
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Ana', 'last_name' => 'López', 'position' => $roleName,
            'phone' => '5555555555', 'email' => 'u-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);
    }

    private function admin(): User
    {
        return $this->userWithRole('Administrador');
    }

    /** Rol tipo «Vendedor»: solo Ventas y Estadísticas, sin eliminar. */
    private function vendedor(): User
    {
        return $this->userWithRole('Vendedor', [
            ['quotes', 'view'], ['quotes', 'create'], ['quotes', 'edit'],
            ['deals', 'view'], ['deals', 'create'],
            ['clients', 'view'],
            ['leads-inbox', 'view'],
            ['statistics', 'view'],
        ]);
    }

    private function keys(array $tree): array
    {
        $out = [];
        $walk = function (array $modules) use (&$walk, &$out) {
            foreach ($modules as $m) {
                $out[] = $m['key'];
                foreach ($m['actions'] as $a) {
                    $out[] = $a['key'];
                }
                $walk($m['children']);
            }
        };
        foreach ($tree as $s) {
            $out[] = $s['key'];
            $walk($s['modules']);
        }

        return $out;
    }

    public function test_cada_ruta_del_registro_existe(): void
    {
        $missing = [];
        $check = function (array $node) use (&$check, &$missing) {
            foreach ([$node, $node['sap'] ?? []] as $variant) {
                if (!empty($variant['route']) && empty($variant['optional']) && !Route::has($variant['route'])) {
                    $missing[] = $variant['route'];
                }
                foreach ($variant['actions'] ?? [] as $a) {
                    if (empty($a['optional']) && !Route::has($a['route'])) {
                        $missing[] = $a['route'];
                    }
                }
            }
            foreach ($node['children'] ?? [] as $child) {
                $check($child);
            }
        };
        foreach (config('admin_nav.sections') as $section) {
            foreach ($section['modules'] as $module) {
                $check($module);
            }
        }

        $this->assertSame([], $missing, 'Rutas del registro que no existen: ' . implode(', ', $missing));
    }

    public function test_claves_unicas_y_secciones_del_diseno(): void
    {
        $tree = app(AdminNav::class)->tree($this->admin());
        $keys = $this->keys($tree);

        $this->assertSame(count($keys), count(array_unique($keys)), 'Hay claves repetidas en el árbol.');
        $this->assertSame(
            ['ecommerce', 'ventas', 'comunicacion', 'marketing', 'erp', 'planeacion', 'logistica', 'finanzas', 'administracion'],
            array_column($tree, 'key')
        );
        $this->assertContains('ecommerce.products.create', $keys);
        $this->assertContains('ventas.leads-inbox.entrada', $keys);
        $this->assertContains('administracion.roles', $keys);
    }

    public function test_produccion_es_submenu_de_planeacion(): void
    {
        $tree = app(AdminNav::class)->tree($this->admin());
        $planeacion = collect($tree)->firstWhere('key', 'planeacion');
        $this->assertSame('Planeación', $planeacion['label']);
        $this->assertContains('planeacion.chemical-planning', array_column($planeacion['modules'], 'key'));
        $produccion = collect($planeacion['modules'])->firstWhere('key', 'planeacion.produccion');
        $this->assertNotNull($produccion, 'Falta la carpeta Producción dentro de Planeación.');
        $this->assertSame([
            'planeacion.produccion.production-orders', 'planeacion.produccion.technical-services',
            'planeacion.produccion.service-reports', 'planeacion.produccion.monitoring', 'planeacion.produccion.service-calendar',
        ], array_column($produccion['children'], 'key'));
        $erpKeys = array_column(collect($tree)->firstWhere('key', 'erp')['modules'], 'key');
        $this->assertSame([], array_intersect($erpKeys, ['erp.chemical-planning', 'erp.monitoring', 'erp.service-calendar', 'erp.service-reports', 'erp.technical-services']));
    }

    public function test_vendedor_solo_ve_sus_modulos_y_sin_eliminar(): void
    {
        $tree = app(AdminNav::class)->tree($this->vendedor());
        $keys = $this->keys($tree);

        // Como el sidebar: «Operaciones» aparece si tiene algún módulo de config/erp_nav.php (aquí, Bandeja de leads).
        $this->assertSame(['ventas', 'marketing', 'erp'], array_column($tree, 'key'));
        $this->assertSame(['erp.launchpad'], array_column($tree[2]['modules'], 'key'));
        $ventas = array_column($tree[0]['modules'], 'key');
        $this->assertEqualsCanonicalizing(
            ['ventas.tasks', 'ventas.quotes', 'ventas.deals', 'ventas.leads-inbox', 'ventas.clients'],
            $ventas
        );
        $this->assertSame(['marketing.statistics'], array_column($tree[1]['modules'], 'key'));
        $this->assertContains('ventas.quotes.create', $keys);
        foreach ($keys as $k) {
            $this->assertStringNotContainsString('.delete', $k);
        }
        $this->assertNotContains('administracion.roles', $keys);
        $this->assertNotContains('ecommerce', $keys);
    }

    public function test_modulo_sin_acciones_desaparece_y_solo_admin_ve_roles(): void
    {
        // El permiso de editar el embudo es el que abre «Configuración del embudo».
        $user = $this->userWithRole('Embudo', [['sales-funnel', 'view']]);
        $keys = $this->keys(app(AdminNav::class)->tree($user));
        $this->assertContains('ventas.sales-funnel', $keys);
        $this->assertNotContains('ventas.sales-funnel.funnel-settings', $keys);

        $user2 = $this->userWithRole('Embudo2', [['sales-funnel', 'view'], ['sales-funnel', 'edit']]);
        $this->assertContains('ventas.sales-funnel.funnel-settings', $this->keys(app(AdminNav::class)->tree($user2)));

        $roles = $this->userWithRole('ConRoles', [['roles', 'view']]);
        $this->assertNotContains('administracion.roles', $this->keys(app(AdminNav::class)->tree($roles)));
    }

    public function test_productos_apunta_a_v2_con_el_interruptor(): void
    {
        $admin = $this->admin();
        $products = fn () => collect(app(AdminNav::class)->tree($admin)[0]['modules'])->firstWhere('key', 'ecommerce.products');

        $this->assertSame(route('admin.products.index'), $products()['url']);

        Setting::set(SapUi::SETTING_KEY, '1');
        $this->resetSettingCache();
        AdminNav::flush();
        $this->assertSame(route('admin.products-v2.index'), $products()['url']);
        // 18 dic 2026: Crear, Editar y Eliminar (abren la lupa para elegir el registro) y, al final, Visualización
        // (Importar, Papelera, Tipos de material y Plantillas quedan dentro de Productos).
        $this->assertSame(
            ['ecommerce.products.create', 'ecommerce.products.edit', 'ecommerce.products.delete', 'ecommerce.products.view'],
            array_column($products()['actions'], 'key')
        );
        $this->assertSame(route('admin.nav.pick', ['products', 'editar']), $products()['actions'][1]['url']);
        $this->assertSame('Visualización', $products()['actions'][3]['label']);
    }

    public function test_solo_modulos_sap_con_ui_sap_nav_only_v2(): void
    {
        $admin = $this->admin();
        Setting::set(SapUi::SETTING_KEY, '1');
        Setting::set('ui.sap_quotes', '1');
        Setting::set('ui.sap_clients', '0');
        $this->resetSettingCache();
        AdminNav::flush();
        $before = $this->keys(app(AdminNav::class)->tree($admin));
        $this->assertContains('ecommerce.categories', $before);

        Setting::set(SapNav::ONLY_V2_KEY, '1');
        $this->resetSettingCache();
        AdminNav::flush();
        $tree = app(AdminNav::class)->tree($admin);
        $modules = [];
        foreach ($tree as $s) {
            foreach ($s['modules'] as $m) {
                $modules[] = $m['key'];
            }
        }
        // Desde el 18 dic 2026 todos los módulos se siguen mostrando; los que no tienen vista SAP van marcados
        // «pendiente» (Directorios les pone la etiqueta Pendiente de maquetación) y sin acciones extra.
        $this->assertContains('ecommerce.products', $modules);
        $this->assertContains('ecommerce.categories', $modules);
        $byKey = [];
        foreach ($tree as $s) {
            foreach ($s['modules'] as $m) {
                $byKey[$m['key']] = $m;
            }
        }
        $this->assertNull($byKey['ecommerce.products']['status']);
        $this->assertNull($byKey['ventas.quotes']['status']);
        $this->assertNull($byKey['ventas.sales-products']['status']);
        $this->assertNull($byKey['ecommerce.redirects']['status']);
        $this->assertNull($byKey['ecommerce.product-reviews']['status']);
        $this->assertNull($byKey['ecommerce.categories']['status']);
        $this->assertNull($byKey['ecommerce.brands']['status']);
        $this->assertNull($byKey['ecommerce.collections']['status']);
        $this->assertNull($byKey['ecommerce.gallery']['status']);
        $this->assertNull($byKey['ecommerce.orders']['status']);
        $this->assertNull($byKey['ecommerce.abandoned-carts']['status']);
        $this->assertNull($byKey['ecommerce.home-sections']['status']);
        $this->assertNull($byKey['ecommerce.menus']['status']);
        $this->assertNull($byKey['ecommerce.blog']['status']);
        $this->assertNull($byKey['ecommerce.service-pages']['status']);
        $this->assertNull($byKey['ecommerce.seo']['status']);
        $this->assertSame('pendiente', $byKey['ventas.clients']['status']);
        $flat = array_column(app(AdminNav::class)->flat($admin), 'key');
        $this->assertContains('ventas.quotes.create', $flat);
        $this->assertContains('ecommerce.redirects.create', $flat);
        $this->assertContains('ecommerce.categories.create', $flat);
        $this->assertNotContains('ventas.clients.create', $flat, 'Un módulo pendiente no ofrece acciones extra');

        // Al encender Clientes v2, Clientes vuelve a ofrecerse (apuntando a la vista nueva).
        Setting::set('ui.sap_clients', '1');
        $this->resetSettingCache();
        AdminNav::flush();
        $clients = app(AdminNav::class)->findModule($admin, 'ventas.clients');
        $this->assertNotNull($clients);
        $this->assertSame(route('admin.clients-v2.index'), $clients['url']);
    }

    public function test_flat_tiene_ruta_completa(): void
    {
        $flat = collect(app(AdminNav::class)->flat($this->admin()))->keyBy('key');

        $this->assertSame('Ecommerce › Productos › Crear', $flat['ecommerce.products.create']['path']);
        $this->assertSame('action', $flat['ecommerce.products.create']['kind']);
        $this->assertSame('module', $flat['ventas.leads-inbox.correo']['kind']);
        $this->assertSame('Ventas y CRM › Bandeja de leads › Inbox de correo', $flat['ventas.leads-inbox.correo']['path']);
        $this->assertNotNull($flat['ecommerce']['url']);
    }

    public function test_arbol_por_api(): void
    {
        $this->actingAs($this->vendedor())->getJson(route('admin.nav.tree'))
            ->assertOk()
            ->assertJsonStructure(['sections' => [['key', 'label', 'icon', 'modules' => [['key', 'label', 'icon', 'url', 'summary', 'actions', 'children']]]], 'favorites', 'recents', 'prefs'])
            ->assertJsonPath('prefs', ['iconStyle' => 'carpetas', 'navMode' => 'arbol', 'position' => 'inicio']);

        $this->getJson(route('admin.nav.tree'))->assertStatus(200);
        auth()->logout();
        $this->get(route('admin.nav.tree'))->assertRedirect();
    }

    public function test_favoritos_se_alternan_y_rechazan_lo_que_no_ve(): void
    {
        $user = $this->vendedor();
        $this->actingAs($user);

        $this->postJson(route('admin.nav.favorite'), ['key' => 'ventas.quotes.create'])->assertOk()->assertJson(['fav' => true]);
        $this->getJson(route('admin.nav.tree'))->assertJsonPath('favorites', ['ventas.quotes.create']);
        $this->postJson(route('admin.nav.favorite'), ['key' => 'ventas.quotes.create'])->assertOk()->assertJson(['fav' => false]);
        $this->assertSame(0, UserNavItem::query()->where('user_id', $user->id)->where('kind', 'fav')->count());

        $this->postJson(route('admin.nav.favorite'), ['key' => 'administracion.roles'])->assertStatus(422);
        $this->postJson(route('admin.nav.favorite'), ['key' => 'no.existe'])->assertStatus(422);

        // Son personales: otro usuario no los ve.
        $this->postJson(route('admin.nav.favorite'), ['key' => 'ventas.deals'])->assertOk();
        $this->actingAs($this->vendedor())->getJson(route('admin.nav.tree'))->assertJsonPath('favorites', []);
    }

    public function test_recientes_guardan_solo_ocho_y_el_ultimo_primero(): void
    {
        $user = $this->admin();
        $this->actingAs($user);
        $keys = ['ecommerce.products', 'ecommerce.categories', 'ecommerce.brands', 'ecommerce.collections', 'ecommerce.gallery',
            'ventas.quotes', 'ventas.deals', 'ventas.clients', 'finanzas.payments', 'logistica.shipments'];
        foreach ($keys as $i => $k) {
            $this->travelTo(now()->addSeconds($i + 1));
            $this->postJson(route('admin.nav.recent'), ['key' => $k])->assertOk();
        }
        // Repetir uno lo sube al inicio sin duplicarlo.
        $this->travelTo(now()->addSeconds(30));
        $this->postJson(route('admin.nav.recent'), ['key' => 'ecommerce.gallery'])->assertOk();

        $this->assertSame(8, UserNavItem::query()->where('user_id', $user->id)->where('kind', 'recent')->count());
        $recents = $this->getJson(route('admin.nav.tree'))->json('recents');
        $this->assertCount(8, $recents);
        $this->assertSame('ecommerce.gallery', $recents[0]['key']);
        $this->assertSame('Ecommerce › Galería', $recents[0]['path']);
        $this->assertNotContains('ecommerce.products', array_column($recents, 'key'));

        $this->postJson(route('admin.nav.recent'), ['key' => 'no.existe'])->assertStatus(422);
    }

    public function test_preferencias_se_validan_y_guardan(): void
    {
        $user = $this->vendedor();
        $this->actingAs($user);

        $this->putJson(route('admin.nav.preferences.update'), ['iconStyle' => 'carpetas', 'navMode' => 'columnas', 'position' => 'final'])
            ->assertOk()->assertJsonPath('prefs', ['iconStyle' => 'carpetas', 'navMode' => 'columnas', 'position' => 'final']);
        $this->getJson(route('admin.nav.tree'))->assertJsonPath('prefs.navMode', 'columnas');

        $this->putJson(route('admin.nav.preferences.update'), ['iconStyle' => 'emoji', 'navMode' => 'arbol', 'position' => 'inicio'])
            ->assertStatus(422)->assertJsonValidationErrors(['iconStyle']);

        // No afecta a otros usuarios.
        $this->actingAs($this->vendedor())->getJson(route('admin.nav.tree'))->assertJsonPath('prefs.navMode', 'arbol');
    }

    public function test_resumen_del_modulo_respeta_permisos(): void
    {
        $this->actingAs($this->vendedor());
        $this->getJson(route('admin.nav.summary', 'ecommerce.products'))->assertStatus(403);

        $this->getJson(route('admin.nav.summary', 'ventas.quotes'))
            ->assertOk()
            ->assertJsonPath('title', 'Ventas y CRM › Cotizaciones')
            ->assertJsonCount(4, 'figures')
            ->assertJsonStructure(['title', 'description', 'figures' => [['label', 'value']], 'latest', 'url', 'favorite']);

        $this->getJson(route('admin.nav.summary', 'ventas.leads-inbox.correo'))->assertOk()->assertJsonCount(4, 'figures');
        $this->getJson(route('admin.nav.summary', 'ventas.tasks'))->assertOk()->assertJsonPath('figures', []);
    }

    public function test_resumenes_propios_responden_para_admin(): void
    {
        $this->actingAs($this->admin());
        foreach (['ecommerce.products', 'ventas.deals', 'ventas.clients', 'ventas.leads-inbox', 'ecommerce.orders',
            'planeacion.produccion.production-orders', 'logistica.inventory'] as $key) {
            $res = $this->getJson(route('admin.nav.summary', $key))->assertOk();
            $this->assertCount(4, $res->json('figures'), "Resumen de $key");
        }
    }

    public function test_interruptor_sap_nav(): void
    {
        // El header SAP es el único modo: encendido aunque el ajuste esté apagado.
        $this->assertTrue(SapNav::enabled());
        Setting::set(SapNav::SETTING_KEY, '0');
        $this->resetSettingCache();
        $this->assertTrue(SapNav::enabled());
    }
}
