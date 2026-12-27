<?php

namespace Tests\Feature\MenusV2;

use App\Http\Controllers\Backend\MenusV2\MenuCatalog;
use App\Models\Brand;
use App\Models\Collection;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ServicePage;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Menús y Elementos del menú en vista SAP: hojas, fichas, copiar, mover, anidar, eliminar, bitácora y sitio. */
class MenusV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private function admin(string $role = 'Administrador'): User
    {
        $role = Role::firstOrCreate(['name_role' => $role], ['name_role_es' => $role]);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'admin-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX' . random_int(100000000, 999999999), 'role_id' => $role->id,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Menu::query()->delete(); // los que siembren las migraciones no cuentan
        $this->actingAs($this->admin());
    }

    private function menu(string $name = 'header-main', string $loc = 'header-main', array $o = []): Menu
    {
        return Menu::create($o + ['name' => $name, 'location' => $loc, 'sort_order' => 1, 'is_active' => true]);
    }

    private function item(Menu $m, string $title, array $o = []): MenuItem
    {
        return MenuItem::create($o + ['menu_id' => $m->id, 'title' => $title, 'url' => '/' . \Str::slug($title), 'target' => '_self', 'sort_order' => 0, 'is_active' => true, 'linked_entity_type' => 'custom_url']);
    }

    private function form(array $o = []): array
    {
        return $o + ['title' => 'Catálogo', 'link_type' => 'custom_url', 'linked_entity_id' => '', 'static_page_route' => '', 'url' => '/catalogo', 'parent_id' => '', 'target' => '_self', 'is_active' => '1'];
    }

    private function r(string $name, $p = []): string
    {
        return route('admin.menus-v2.' . $name, $p);
    }

    private function titles(Menu $m, array $q = []): array
    {
        return array_column($this->getJson($this->r('items.data', [$m->id] + $q))->assertOk()->json('rows'), 'title');
    }

    // ── Menús ─────────────────────────────────────────────────────────────

    public function test_hoja_de_menus_lista_filtra_y_lote(): void
    {
        $h = $this->menu();
        $s = $this->menu('mega-servicios', 'header-servicios', ['sort_order' => 2]);
        $f = $this->menu('Pie Productos', 'footer', ['sort_order' => 3, 'is_active' => false]);
        $p = $this->item($f, 'Productos');
        $this->item($f, 'Calderas', ['parent_id' => $p->id]);

        $this->get($this->r('index'))->assertOk()->assertSee('Índice de menús');
        $only = fn (array $q = []) => array_column($this->getJson($this->r('data', $q))->assertOk()->json('rows'), 'name');
        $this->assertSame(['header-main', 'mega-servicios', 'Pie Productos'], $only());
        $this->assertSame(['header-main', 'mega-servicios'], $only(['loc' => 'header']));
        $this->assertSame(['header-main'], $only(['loc' => 'header-main']));
        $this->assertSame(['Pie Productos'], $only(['est' => 'off']));
        $this->assertSame(['Pie Productos'], $only(['q' => 'produc']));
        $this->assertSame(['Pie Productos'], $only(['cf' => ['items' => '>1']]));
        $row = $this->getJson($this->r('data', ['est' => 'off']))->json('rows.0');
        $this->assertSame([2, 3, 'Pie de página — Columna'], [$row['items'], $row['ord'], $row['loc_label']]);
        $this->assertContains('Editar elementos', array_column($row['menu'], 'label'));

        $this->postJson($this->r('bulk'), ['action' => 'activate', 'ids' => [$h->id, $f->id]])->assertOk()->assertJson(['done' => 1]);
        $this->assertTrue($f->fresh()->is_active);
        $this->assertStringContainsString('Páginas de servicio', $this->postJson($this->r('bulk'), ['action' => 'activate', 'ids' => [$s->id]])->json('message'));
        $this->postJson($this->r('bulk'), ['action' => 'x', 'ids' => [$h->id]])->assertStatus(422);
        $this->postJson($this->r('bulk'), ['action' => 'activate', 'ids' => [999999]])->assertStatus(422);
    }

    public function test_crear_y_editar_menu_con_la_regla_de_espacios(): void
    {
        $post = fn (array $o) => $this->postJson($this->r('store'), $o + ['name' => 'pie-legal', 'location' => 'footer', 'sort_order' => '5', 'is_active' => '1']);
        $post(['name' => ''])->assertJsonValidationErrors(['name' => 'obligatorio']);
        $post(['name' => 'menu principal', 'location' => 'header-main'])->assertJsonValidationErrors(['name' => 'sin espacios']);
        $post(['name' => str_repeat('a', 101)])->assertJsonValidationErrors('name');
        $post(['location' => 'lateral'])->assertJsonValidationErrors('location');
        $post(['sort_order' => '-1'])->assertJsonValidationErrors('sort_order');
        $post(['sort_order' => '99999999999'])->assertJsonValidationErrors('sort_order');
        $id = $post([])->assertOk()->json('id');
        $post([])->assertJsonValidationErrors(['name' => 'Ya existe']);
        $this->assertSame(['pie-legal', 'footer', 5, true], array_values(Menu::find($id)->only(['name', 'location', 'sort_order', 'is_active'])));

        // En el pie el nombre es el título público: admite espacios.
        $post(['name' => 'Nuestra Compañía'])->assertOk();
        // En el encabezado, uno de antes con espacios se guarda igual mientras no se le cambie el nombre.
        $old = $this->menu('Nuestra Empresa', 'header-main');
        $put = fn (array $o) => $this->putJson($this->r('update', $old->id), $o + ['name' => 'Nuestra Empresa', 'location' => 'header-main', 'sort_order' => '9', 'is_active' => '0']);
        $put([])->assertOk();
        $this->assertSame([9, false], [$old->fresh()->sort_order, $old->fresh()->is_active]);
        $put(['name' => 'Otra Empresa'])->assertJsonValidationErrors(['name' => 'sin espacios']);
        $put(['name' => 'pie-legal'])->assertJsonValidationErrors(['name' => 'Ya existe']);
        $put(['name' => 'Empresa'])->assertOk();
        $this->assertSame('Empresa', $old->fresh()->name);
    }

    public function test_ficha_de_menu_y_copia_con_sus_elementos(): void
    {
        $m = $this->menu('Pie Productos', 'footer');
        $p = $this->item($m, 'Productos <b>', ['sort_order' => 0]);
        $this->item($m, 'Calderas', ['parent_id' => $p->id, 'target' => '_blank', 'is_active' => false]);
        $this->item($m, 'Ofertas', ['sort_order' => 1]);

        $this->get($this->r('show', $m->id))->assertOk()->assertSee('MENU-' . $m->id)->assertSee('Productos &lt;b&gt;', false)->assertDontSee('Productos <b>', false)
            ->assertSee('Calderas')->assertSee('data-mnx-sort', false)->assertSee('Creó el menú');
        $this->get($this->r('edit', $m->id))->assertOk()->assertSee('value="Pie Productos"', false);
        $this->get($this->r('create'))->assertOk();
        $this->get($this->r('create', ['copy' => $m->id]))->assertOk()->assertSee('value="Pie-Productos-copia"', false)->assertSee('name="copy_from"', false);

        $id = $this->postJson($this->r('store'), ['name' => 'Pie-Productos-copia', 'location' => 'footer', 'sort_order' => '2', 'is_active' => '0', 'copy_from' => $m->id])->assertOk()->json('id');
        $copy = MenuCatalog::tree(Menu::find($id))->values()->map(fn ($n) => [$n->item->title, $n->parent?->title, $n->item->target, $n->item->is_active])->all();
        $this->assertSame([['Productos <b>', null, '_self', true], ['Calderas', 'Productos <b>', '_blank', false], ['Ofertas', null, '_self', true]], $copy);
        $this->assertSame(3, $m->items()->count());
        $this->get($this->r('create', ['copy' => $m->id]))->assertSee('value="Pie-Productos-copia-2"', false);
    }

    public function test_eliminar_menu_dice_lo_que_pasa_y_pide_el_nombre(): void
    {
        $m = $this->menu();
        $p = $this->item($m, 'Productos');
        $c = $this->item($m, 'Calderas', ['parent_id' => $p->id]);
        $d = $this->postJson($this->r('dependencies'), ['ids' => [$m->id]])->assertOk();
        $this->assertSame('2 elementos (con 1 subelemento bajo «Productos») se borran con el menú', $d->json('items.0.warnings.0'));
        $this->assertStringContainsString('menú activo del encabezado: el sitio se quedaría sin', $d->json('items.0.warnings.1'));
        $this->assertSame(['header-main', 'deactivate'], [$d->json('confirm'), $d->json('alternative.body.action')]);

        $other = $this->menu('header-2');
        $this->assertStringContainsString('pasaría a usar «header-2»', $this->postJson($this->r('dependencies'), ['ids' => [$m->id]])->json('items.0.warnings.1'));
        $this->assertSame('Hoy no se ve en el sitio', $this->postJson($this->r('dependencies'), ['ids' => [$other->id]])->json('items.0.warnings.0'));

        $this->deleteJson($this->r('destroy'), ['ids' => [$m->id]])->assertStatus(422);
        $this->deleteJson($this->r('destroy'), ['ids' => [$m->id], 'confirm' => 'otro'])->assertStatus(422);
        $this->assertNotNull($m->fresh());
        $this->deleteJson($this->r('destroy'), ['ids' => [$m->id], 'confirm' => 'header-main'])->assertOk();
        $this->assertNull($m->fresh());
        $this->assertSame(0, MenuItem::count());
        $this->assertSame(2, SystemLog::where('entity_type', 'menu_item')->where('action', 'deleted')->whereIn('entity_id', [$p->id, $c->id])->count());
        $this->assertTrue(SystemLog::where('entity_type', 'menu')->where('entity_id', $m->id)->where('action', 'deleted')->exists());
    }

    // ── Elementos ─────────────────────────────────────────────────────────

    public function test_tipos_de_destino_reales_y_url_igual_a_la_del_sitio(): void
    {
        $m = $this->menu();
        $cat = $this->makeCategory(['name' => 'Calderas']);
        $prod = $this->makeProduct(['name' => 'Bomba 100%']);
        $prod->update(['is_active' => true, 'publish_on_website' => true]);
        $this->makeProduct(['name' => 'Bomba 1000']);
        $ids = [
            'category' => $cat->id,
            'collection' => Collection::create(['name' => 'Más vendidos', 'slug' => 'mas-vendidos', 'type' => 'manual', 'is_active' => true])->id,
            'brand' => Brand::create(['name' => 'Hach', 'slug' => 'hach', 'is_active' => true])->id,
            'product' => $prod->id,
            'service_page' => ServicePage::create(['name' => 'Mantenimiento', 'slug' => 'mantenimiento', 'page_type' => 'category', 'is_active' => true])->id,
        ];
        foreach ($ids as $type => $id) {
            $f4 = $this->getJson($this->r('targets', $type))->assertOk();
            $this->assertContains($id, array_column($f4->json('rows'), 'id'), $type);
            $this->postJson($this->r('items.store', $m->id), $this->form(['title' => $type, 'link_type' => $type, 'linked_entity_id' => '']))->assertJsonValidationErrors('linked_entity_id');
            $this->postJson($this->r('items.store', $m->id), $this->form(['title' => $type, 'link_type' => $type, 'linked_entity_id' => 999999]))->assertJsonValidationErrors('linked_entity_id');
            $this->postJson($this->r('items.store', $m->id), $this->form(['title' => $type, 'link_type' => $type, 'linked_entity_id' => $id]))->assertOk();
        }
        $this->postJson($this->r('items.store', $m->id), $this->form(['title' => 'Aviso', 'link_type' => 'static_page', 'static_page_route' => 'login']))->assertJsonValidationErrors('static_page_route');
        $this->postJson($this->r('items.store', $m->id), $this->form(['title' => 'Aviso', 'link_type' => 'static_page', 'static_page_route' => 'privacy-notice']))->assertOk();
        $this->postJson($this->r('items.store', $m->id), $this->form(['title' => 'Blog', 'url' => 'https://blog.equiterm.mx', 'target' => '_blank']))->assertOk();
        $this->getJson($this->r('targets', 'usuarios'))->assertNotFound();
        $this->assertSame(['Bomba 100%'], array_column($this->getJson($this->r('targets', ['product', 'q' => '100%']))->json('rows'), 'label'), 'El % se busca literal');

        $items = $m->items()->orderBy('sort_order')->get();
        $this->assertSame(range(0, 6), $items->pluck('sort_order')->all(), 'Cada nuevo queda al final');
        $res = MenuCatalog::resolve($items);
        foreach ($items as $i) {
            $this->assertSame(MenuCatalog::path($i->resolved_url), $res[$i->id]['url'], $i->title);
            $this->assertNull($res[$i->id]['issue'], $i->title);
            $this->get($this->r('items.show', [$m->id, $i->id]))->assertOk()->assertSee($res[$i->id]['url']);
            $this->get($this->r('items.edit', [$m->id, $i->id]))->assertOk()->assertSee('Tipo de destino');
        }
        $this->assertNull($items->firstWhere('title', 'category')->url);

        Collection::whereKey($ids['collection'])->delete();
        $row = collect($this->getJson($this->r('items.data', $m->id))->json('rows'))->firstWhere('title', 'collection');
        $this->assertStringContainsString('ya no existe', $row['dest']);
        $this->get($this->r('items.show', [$m->id, $row['id']]))->assertOk()->assertSee('El destino ya no existe');
        $this->get($this->r('items.edit', [$m->id, $row['id']]))->assertOk();
    }

    public function test_validaciones_de_elemento(): void
    {
        $m = $this->menu();
        $bad = fn (array $o, string $k) => $this->postJson($this->r('items.store', $m->id), $this->form($o))->assertStatus(422)->assertJsonValidationErrors($k);
        $bad(['title' => ' '], 'title');
        $bad(['title' => str_repeat('a', 121)], 'title');
        $bad(['link_type' => 'post'], 'link_type');
        $bad(['url' => ''], 'url');
        $bad(['url' => 'javascript:alert(1)'], 'url');
        $bad(['url' => 'catalogo'], 'url');
        $bad(['url' => '/' . str_repeat('a', 255)], 'url');
        $bad(['target' => '_top'], 'target');
        $bad(['parent_id' => 999999], 'parent_id');
        $bad(['parent_id' => $this->item($this->menu('otro', 'footer'), 'Ajeno')->id], 'parent_id');
        $this->assertSame(0, $m->items()->count());
    }

    public function test_elementos_de_antes_sin_tipo_se_ven_y_se_guardan(): void
    {
        $m = $this->menu();
        $a = $this->item($m, 'Viejo', ['linked_entity_type' => null, 'url' => 'catalogo?x=1']);
        $b = $this->item($m, 'Sin URL', ['linked_entity_type' => null, 'url' => null, 'sort_order' => 1]);
        $this->assertSame(['URL personalizada', 'URL personalizada'], array_column($this->getJson($this->r('items.data', $m->id))->json('rows'), 'type_label'));
        $this->get($this->r('items.show', [$m->id, $a->id]))->assertOk()->assertSee('catalogo?x=1');
        $this->get($this->r('items.edit', [$m->id, $b->id]))->assertOk()->assertSee('value="#"', false);

        $this->putJson($this->r('items.update', [$m->id, $a->id]), $this->form(['title' => 'Viejo 2', 'url' => 'catalogo?x=1']))->assertOk();
        $this->assertSame(['Viejo 2', 'catalogo?x=1', 'custom_url'], array_values($a->fresh()->only(['title', 'url', 'linked_entity_type'])));
        $this->putJson($this->r('items.update', [$m->id, $a->id]), $this->form(['url' => 'otra']))->assertJsonValidationErrors('url');
        $this->putJson($this->r('items.update', [$m->id, $b->id]), $this->form(['title' => 'Sin URL', 'url' => '#']))->assertOk();
        $this->assertSame('#', $b->fresh()->resolved_url);
    }

    public function test_solo_dos_niveles_y_sin_ciclos(): void
    {
        $m = $this->menu();
        $p = $this->item($m, 'Productos');
        $c = $this->item($m, 'Calderas', ['parent_id' => $p->id]);
        $o = $this->item($m, 'Ofertas', ['sort_order' => 1]);
        $nest = fn (MenuItem $i, $to) => $this->postJson($this->r('items.nest', [$m->id, $i->id]), ['parent_id' => $to]);

        $nest($p, $o->id)->assertStatus(422)->assertJsonValidationErrors(['parent_id' => 'dos niveles']);
        $nest($p, $p->id)->assertStatus(422);
        $nest($p, $c->id)->assertStatus(422);
        $nest($o, $c->id)->assertStatus(422);
        $this->putJson($this->r('items.update', [$m->id, $p->id]), $this->form(['parent_id' => $o->id]))->assertJsonValidationErrors(['parent_id' => 'tiene 1 subelemento']);
        $this->postJson($this->r('items.store', $m->id), $this->form(['parent_id' => $c->id]))->assertJsonValidationErrors('parent_id');

        $this->assertSame(['Ofertas'], array_column($this->getJson($this->r('items.parents', [$m->id, $p->id]))->json('rows'), 'label'));
        $nest($o, $p->id)->assertOk();
        $this->assertSame([$p->id, 1], [$o->fresh()->parent_id, $o->fresh()->sort_order]);
        $this->assertSame(['Productos', 'Calderas', 'Ofertas'], $this->titles($m));
        $nest($o, null)->assertOk();
        $this->assertNull($o->fresh()->parent_id);
        // Editar sin cambiar de padre conserva su lugar; al cambiar, queda al final.
        $this->putJson($this->r('items.update', [$m->id, $o->id]), $this->form(['title' => 'Ofertas', 'parent_id' => $p->id]))->assertOk();
        $this->assertSame(1, $o->fresh()->sort_order);

        $ajeno = $this->menu('otro', 'footer');
        $this->getJson($this->r('items.show', [$ajeno->id, $p->id]))->assertNotFound();
        $this->postJson($this->r('items.nest', [$ajeno->id, $p->id]), ['parent_id' => null])->assertNotFound();
    }

    public function test_reordenar_en_el_mismo_nivel(): void
    {
        $m = $this->menu();
        [$a, $b, $c, $d] = array_map(fn ($t, $n) => $this->item($m, $t, ['sort_order' => $n]), ['A', 'B', 'C', 'D'], [0, 0, 5, 9]);
        $x = $this->item($m, 'X', ['parent_id' => $a->id]);
        $this->assertSame(['A', 'X', 'B', 'C', 'D'], $this->titles($m));

        $this->postJson($this->r('items.reorder', $m->id), ['order' => [$d->id, $a->id, $b->id, $c->id]])->assertOk();
        $this->assertSame(['D', 'A', 'X', 'B', 'C'], $this->titles($m));
        // Con la hoja filtrada llegan solo los visibles: los demás no cambian de lugar.
        $this->postJson($this->r('items.reorder', $m->id), ['order' => [$c->id, $d->id]])->assertOk();
        $this->assertSame(['C', 'A', 'X', 'B', 'D'], $this->titles($m));
        $this->postJson($this->r('items.reorder', $m->id), ['order' => [$a->id, $x->id]])->assertStatus(422);
        $this->postJson($this->r('items.reorder', $m->id), ['order' => [$a->id, $this->item($this->menu('otro'), 'Ajeno')->id]])->assertStatus(422);

        $bulk = fn (string $act, array $ids) => $this->postJson($this->r('items.bulk', $m->id), ['action' => $act, 'ids' => $ids])->assertOk();
        $bulk('up', [$b->id, $d->id])->assertJson(['done' => 2]);
        $this->assertSame(['C', 'B', 'D', 'A', 'X'], $this->titles($m));
        $bulk('up', [$c->id, $b->id])->assertJson(['done' => 0]);
        $bulk('down', [$c->id, $b->id])->assertJson(['done' => 2]);
        $this->assertSame(['D', 'C', 'B', 'A', 'X'], $this->titles($m));
        $this->assertSame([1, 2, 3, 4, 1], array_column($this->getJson($this->r('items.data', $m->id))->json('rows'), 'ord'));
        $this->assertSame(['D', 'C', 'B', 'A', 'X'], $this->titles($m, ['sort_col' => 'ord', 'sort_dir' => 'asc']));
    }

    public function test_hoja_de_elementos_filtra_activa_y_copia(): void
    {
        $m = $this->menu('pie', 'footer');
        $p = $this->item($m, 'Productos');
        $c = $this->item($m, 'Calderas', ['parent_id' => $p->id, 'is_active' => false]);
        $this->get($this->r('items.index', $m->id))->assertOk()->assertSee('Elementos de «pie»');
        $this->assertSame(['Calderas'], $this->titles($m, ['est' => 'off']));
        $this->assertSame(['Calderas'], $this->titles($m, ['q' => '/calderas']));
        $this->assertSame([], $this->titles($m, ['type' => 'brand']));

        $this->assertStringContainsString('ya se ve', $this->postJson($this->r('items.bulk', $m->id), ['action' => 'activate', 'ids' => [$c->id]])->assertOk()->json('message'));
        $this->assertStringContainsString('con todo y sus subelementos', $this->postJson($this->r('items.bulk', $m->id), ['action' => 'deactivate', 'ids' => [$p->id]])->json('message'));
        $this->get($this->r('items.show', [$m->id, $c->id]))->assertOk()->assertSee('Su elemento padre está inactivo');
        $this->get($this->r('items.create', ['menu' => $m->id, 'copy' => $c->id]))->assertOk()->assertSee('value="Calderas (copia)"', false)->assertSee('Inactivo');
        $this->get($this->r('items.create', ['menu' => $m->id, 'parent' => $p->id]))->assertOk()->assertSee('<option value="' . $p->id . '" selected', false);
    }

    public function test_eliminar_elemento_sube_sus_subelementos(): void
    {
        $m = $this->menu();
        $p = $this->item($m, 'Productos');
        $a = $this->item($m, 'Calderas', ['parent_id' => $p->id]);
        $b = $this->item($m, 'Bombas', ['parent_id' => $p->id, 'sort_order' => 1]);
        $this->item($m, 'Ofertas', ['sort_order' => 1]);

        $d = $this->postJson($this->r('items.dependencies', $m->id), ['ids' => [$p->id]])->assertOk();
        $this->assertSame('2 subelementos (Calderas, Bombas): no se borran, suben a la raíz del menú, al final', $d->json('items.0.warnings.0'));
        $this->assertStringContainsString('en la raíz sí se verán', $d->json('items.0.warnings.1'));
        $this->assertSame('deactivate', $d->json('alternative.body.action'));

        $this->deleteJson($this->r('items.destroy', $m->id), ['ids' => [$p->id]])->assertOk()->assertJsonFragment(['message' => 'Elemento eliminado. 2 subelementos subieron a la raíz del menú.']);
        $this->assertSame(['Ofertas', 'Calderas', 'Bombas'], $this->titles($m));
        $this->assertNull($a->fresh()->parent_id);

        // Lo que hace la base por sí sola (pantalla clásica): también suben a la raíz.
        $this->postJson($this->r('items.nest', [$m->id, $a->id]), ['parent_id' => $b->id])->assertOk();
        $this->deleteJson(route('admin.menus.items.destroy', [$m->id, $b->id]))->assertOk();
        $this->assertNull($a->fresh()->parent_id);

        // Padre e hijo juntos: se borran los dos.
        $this->postJson($this->r('items.nest', [$m->id, $a->id]), ['parent_id' => $m->items()->where('title', 'Ofertas')->value('id')])->assertOk();
        $this->deleteJson($this->r('items.destroy', $m->id), ['ids' => $m->items()->pluck('id')->all()])->assertOk();
        $this->assertSame(0, $m->items()->count());
    }

    public function test_historial_del_menu_y_de_sus_elementos(): void
    {
        $m = $this->menu('pie', 'footer');
        $id = $this->postJson($this->r('items.store', $m->id), $this->form(['title' => 'Blog']))->assertOk()->json('id');
        $gone = $this->postJson($this->r('items.store', $m->id), $this->form(['title' => 'Temporal', 'parent_id' => $id]))->assertOk()->json('id');
        $this->postJson($this->r('items.bulk', $m->id), ['action' => 'deactivate', 'ids' => [$id]])->assertOk();
        // El clásico también deja bitácora ahora.
        $this->putJson(route('admin.menus.items.update', [$m->id, $id]), ['title' => 'Blog técnico', 'link_type' => 'custom_url', 'url' => '/catalogo', 'is_active' => 0])->assertOk();
        $this->deleteJson($this->r('items.destroy', $m->id), ['ids' => [$gone]])->assertOk();

        $this->get($this->r('show', $m->id))->assertOk()->assertSee('Creó el menú')->assertSee('Agregó «Temporal» bajo «Blog técnico»')
            ->assertSee('Ocultó «Blog técnico»')->assertSee('Cambió el título de «Blog técnico»')->assertSee('Eliminó «Temporal»');
        $this->get($this->r('items.show', [$m->id, $id]))->assertOk()->assertSee('Creó el elemento')->assertSee('Desactivó el elemento')->assertSee('Cambió el título');
    }

    public function test_el_sitio_se_entera_al_momento(): void
    {
        $m = $this->menu();
        $f = $this->menu('Empresa', 'footer');
        $id = $this->postJson($this->r('items.store', $m->id), $this->form(['title' => 'EnlaceDePrueba']))->assertOk()->json('id');
        $this->postJson($this->r('items.store', $f->id), $this->form(['title' => 'EnlaceDelPie']))->assertOk();
        $this->get('/aviso-privacidad')->assertOk()->assertSee('EnlaceDePrueba')->assertSee('EnlaceDelPie')->assertSee('<span>Empresa</span>', false);
        $this->postJson($this->r('items.bulk', $m->id), ['action' => 'deactivate', 'ids' => [$id]])->assertOk();
        $this->postJson($this->r('bulk'), ['action' => 'deactivate', 'ids' => [$f->id]])->assertOk();
        $this->get('/aviso-privacidad')->assertOk()->assertDontSee('EnlaceDePrueba')->assertDontSee('<span>Empresa</span>', false);
    }

    public function test_permisos(): void
    {
        $m = $this->menu();
        $i = $this->item($m, 'Inicio');
        $u = $this->admin('Vendedor');
        $this->actingAs($u)->getJson($this->r('data'))->assertForbidden();
        $this->getJson($this->r('items.data', $m->id))->assertForbidden();

        $perm = Permission::firstOrCreate(['module' => 'menu', 'action' => 'view'], ['name' => 'menu.view']);
        $u->role->permissions()->syncWithoutDetaching([$perm->id]);
        cache()->flush();
        $this->actingAs($u->fresh());
        $this->assertSame(['Ver', 'Ver elementos'], array_values(array_filter(array_column($this->getJson($this->r('data'))->assertOk()->json('rows.0.menu'), 'label'))));
        $this->assertSame(['view'], array_column($this->getJson($this->r('items.data', $m->id))->json('rows.0.menu'), 'id'));
        $this->get($this->r('show', $m->id))->assertOk()->assertDontSee('data-mnx-sort', false)->assertDontSee('+ Nuevo elemento');
        $this->get($this->r('items.index', $m->id))->assertOk();
        $this->get($this->r('items.show', [$m->id, $i->id]))->assertOk();
        $this->assertNull($this->postJson($this->r('items.dependencies', $m->id), ['ids' => [$i->id]])->json('alternative'));

        $one = ['ids' => [$i->id]];
        foreach ([['get', 'create', []], ['post', 'store', []], ['get', 'edit', $m->id], ['put', 'update', $m->id], ['post', 'bulk', []], ['delete', 'destroy', []],
            ['get', 'items.create', $m->id], ['post', 'items.store', $m->id], ['get', 'items.edit', [$m->id, $i->id]], ['put', 'items.update', [$m->id, $i->id]],
            ['post', 'items.bulk', $m->id], ['post', 'items.reorder', $m->id], ['post', 'items.nest', [$m->id, $i->id]], ['delete', 'items.destroy', $m->id]] as [$verb, $name, $p]) {
            $this->json($verb, $this->r($name, $p), $one)->assertForbidden();
        }
        $this->assertNotNull($i->fresh());
    }

    public function test_la_pantalla_clasica_sigue_igual(): void
    {
        $m = $this->menu();
        $this->item($m, 'Inicio');
        $this->get(route('admin.menus.index'))->assertOk();
        $this->get(route('admin.menus.edit', $m->id))->assertOk()->assertSee('Inicio');
        $this->postJson(route('admin.menus.store'), ['name' => 'Con Espacios', 'location' => 'footer'])->assertOk();
    }
}
