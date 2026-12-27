<?php

namespace Tests\Feature\HomeSectionsV2;

use App\Http\Controllers\Backend\HomeSectionsV2\ClassicSections;
use App\Http\Controllers\Backend\HomeSectionsV2\Sections;
use App\Models\Brand;
use App\Models\HomeSection;
use App\Models\HomeSectionSlide;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Inicio - Secciones y slides en vista SAP: abrir y guardar sin tocar nada no altera ningún tipo; hoja, ficha, orden, eliminar y slides. */
class HomeSectionsV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        HomeSection::query()->delete(); // la migración deja dos secciones globales de producto
        $this->login('Administrador');
    }

    private function login(string $role): User
    {
        $r = Role::firstOrCreate(['name_role' => $role], ['name_role_es' => $role]);
        $u = User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => $role, 'phone' => '5555555555', 'email' => 'u-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'XAXX' . random_int(100000000, 999999999), 'role_id' => $r->id,
        ]);
        $this->actingAs($u);

        return $u;
    }

    private function sec(string $type, ?array $config = [], array $over = []): HomeSection
    {
        return HomeSection::create($over + ['type' => $type, 'page' => 'home', 'zone' => 'stack', 'title' => 'Título', 'config' => $config, 'sort_order' => HomeSection::where('page', $over['page'] ?? 'home')->count(), 'is_active' => true]);
    }

    private function hero(int $slides = 3): HomeSection
    {
        $s = $this->sec('hero_slider', null, ['title' => 'Portada']);
        for ($i = 0; $i < $slides; $i++) {
            $s->slides()->create(['image_url' => 'https://img.test/s' . $i . '.jpg', 'title' => 'Slide ' . $i, 'sort_order' => $i, 'is_active' => true]);
        }

        return $s;
    }

    private function row(int $id): array
    {
        return (array) DB::table('home_sections')->where('id', $id)->first();
    }

    /** Campos que mandaría el navegador con la ficha recién abierta. */
    private function form(string $html): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $x = new \DOMXPath($dom);
        $pairs = [];
        foreach ($x->query('//form[@id="lgxForm"]//*[(self::input or self::select or self::textarea) and @name and not(@disabled) and not(ancestor::template)]') as $n) {
            if ($n->nodeName === 'select') {
                $o = $x->query('.//option[@selected]', $n)->item(0) ?? $x->query('.//option', $n)->item(0);
                $v = $o?->getAttribute('value') ?? '';
            } elseif ($n->nodeName === 'textarea') {
                $v = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $n->textContent)); // así manda los saltos el navegador
            } elseif ($n->getAttribute('type') === 'checkbox' && ! $n->hasAttribute('checked')) {
                continue;
            } else {
                $v = $n->getAttribute('value');
            }
            $pairs[] = urlencode($n->getAttribute('name')) . '=' . urlencode($v);
        }
        parse_str(implode('&', $pairs), $out);

        return $out;
    }

    private function openForm(HomeSection $s): array
    {
        return $this->form($this->get(route('admin.home-sections-v2.edit', $s->id))->assertOk()->getContent());
    }

    /** Una configuración real por tipo, con claves que el editor no conoce, valores antiguos y referencias que ya no existen. */
    private function realConfigs(): array
    {
        $cat = $this->makeCategory(['name' => 'Bombas']);
        $off = $this->makeCategory(['name' => 'Vieja', 'is_active' => false]);
        $brand = Brand::create(['name' => 'Pentair', 'slug' => 'pentair', 'is_active' => true]);
        $col = $this->makeCollection(['is_active' => false]);
        $many = array_map(fn () => $this->makeProduct()->id, range(1, 23));
        $link = ['type' => 'category', 'id' => $cat->id, 'url' => null, 'new_tab' => true];
        $card = fn ($i, $l) => ['image_url' => "/img/c$i.png", 'text' => "Ficha $i", 'link' => $l];

        return [
            'hero' => ['hero_slider', null],
            'carrusel destacados' => ['product_carousel', ['source' => 'featured', 'limit' => 12]],
            'carrusel sin límite' => ['product_carousel', ['limit' => null, 'source' => 'new', 'futuro' => ['a' => 1]]],
            'carrusel categoría texto' => ['product_carousel', ['source' => 'category', 'category_id' => (string) $off->id, 'limit' => '8']],
            'carrusel marca' => ['product_carousel', ['source' => 'brand', 'brand_id' => $brand->id, 'limit' => 60]],
            'carrusel colección inactiva' => ['product_carousel', ['source' => 'collection', 'collection_id' => $col->id, 'limit' => 6]],
            'carrusel colección borrada' => ['product_carousel', ['source' => 'collection', 'collection_id' => 999999, 'limit' => 6]],
            'carrusel más vendidos' => ['product_carousel', ['source' => 'best_sellers', 'sort' => 'price_asc', 'limit' => 6]],
            'carrusel etiqueta' => ['product_carousel', ['source' => 'tag', 'tag' => 'calor & frío "x"', 'limit' => 6]],
            'carrusel manual largo' => ['product_carousel', ['source' => 'manual', 'product_ids' => [...array_reverse($many), 888888], 'limit' => 20]],
            'carrusel relacionado' => ['product_carousel', ['source' => 'related_brand', 'exclude_current' => false, 'eyebrow' => 'MISMA MARCA', 'limit' => 5], ['page' => 'product_template', 'zone' => 'sidebar', 'name' => 'Marca']],
            'carrusel con banner' => ['product_carousel_banner', ['source' => 'manual', 'product_ids' => [$many[2], $many[0]], 'limit' => 4, 'banner_image_url' => '/img/b.jpg', 'banner_link' => $link, 'banner_link_url' => null, 'banner_alt' => 'Alt']],
            'carrusel con banner antiguo' => ['product_carousel_banner', ['source' => 'recommended', 'limit' => 4, 'banner_image_url' => 'https://x.test/b.jpg', 'banner_link_url' => '/categoria/x']],
            'banner' => ['banner', ['image_url' => '/img/a.jpg', 'link' => $link, 'link_url' => null, 'alt' => 'Ñandú <b>']],
            'banner antiguo' => ['banner', ['image_url' => 'https://x.test/a.jpg', 'link_url' => 'categoria/relativa', 'alt' => null]],
            'banner doble' => ['dual_banner', ['left' => ['image_url' => '/l.jpg', 'link_url' => '/uno', 'alt' => 'I'], 'right' => ['image_url' => '/r.jpg', 'link' => $link, 'link_url' => null, 'alt' => null, 'extra' => 1]]],
            'fichas' => ['card_carousel', ['items' => [$card(1, $link), $card(2, null), $card(3, ['type' => 'custom', 'id' => null, 'url' => 'https://x.test', 'new_tab' => false])]], ['page' => 'product_template', 'zone' => 'sidebar', 'name' => 'Fichas']],
            'categorías' => ['category_grid', ['category_ids' => [$off->id, 777777, $cat->id]]],
            'categorías todas' => ['category_grid', ['category_ids' => []]],
            'marcas' => ['brand_carousel', []],
            'marcas null' => ['brand_carousel', null],
            'html' => ['html_block', ['html' => "  <div class=\"a\">\n  <script>var a = '&amp;';</script>\r\n</div>\n\n"]],
            'faq' => ['faq', ['description' => "Uno\nDos"], ['page' => 'product_template', 'name' => 'FAQ']],
            'calculadora colección' => ['pool_calculator', ['source' => 'collection', 'collection_id' => $col->id, 'product_ids' => []]],
            'calculadora manual' => ['pool_calculator', ['source' => 'manual', 'product_ids' => $many, 'collection_id' => null]],
        ];
    }

    public function test_abrir_y_guardar_sin_cambios_no_altera_ningun_tipo(): void
    {
        $links = [null, ['type' => 'custom', 'id' => null, 'url' => '/algo', 'new_tab' => true], ['type' => 'collection', 'id' => 55555, 'url' => null, 'new_tab' => false]];
        $n = 0;
        $seen = [];
        foreach ($this->realConfigs() as $label => $c) {
            $s = $this->sec($c[0], $c[1], ($c[2] ?? []) + ['heading_link' => $links[$n++ % 3], 'title' => $n % 2 ? 'Título {marca} ' . $n : null, 'is_active' => $n % 4 !== 0]);
            $seen[] = $c[0];
            DB::table('home_sections')->update(['updated_at' => '2026-01-01 00:00:00']);
            $before = $this->row($s->id);
            $logs = \App\Models\SystemLog::query()->count();
            $this->putJson(route('admin.home-sections-v2.update', $s->id), $this->openForm($s))->assertOk();
            $this->assertSame($before, $this->row($s->id), $label);
            $this->assertSame($logs, \App\Models\SystemLog::query()->count(), $label . ': no debe registrar cambios');
        }
        $this->assertEqualsCanonicalizing(array_keys(Sections::TYPES), array_values(array_unique($seen)), 'Falta probar un tipo real');
        foreach (array_keys(Sections::PAGES) as $page) {
            $this->assertSame([], array_diff(ClassicSections::types($page), array_keys(Sections::TYPES)), 'Hay un tipo sin etiqueta ni campos');
        }
    }

    public function test_cambiar_un_campo_solo_toca_ese_campo(): void
    {
        $s = $this->sec('dual_banner', ['left' => ['image_url' => '/l.jpg', 'link_url' => '/uno', 'alt' => 'I'], 'right' => ['image_url' => '/r.jpg', 'extra' => 1], 'otra' => 'x']);
        $this->putJson(route('admin.home-sections-v2.update', $s->id), ['right_alt' => 'Nuevo'] + $this->openForm($s))->assertOk();
        $this->assertEquals(['left' => ['image_url' => '/l.jpg', 'link_url' => '/uno', 'alt' => 'I'], 'right' => ['image_url' => '/r.jpg', 'extra' => 1, 'alt' => 'Nuevo'], 'otra' => 'x'], $s->fresh()->config);

        $f = $this->openForm($s);
        $f['left_link'] = ['type' => 'home', 'id' => '', 'url' => '', 'new_tab' => '0'];
        $this->putJson(route('admin.home-sections-v2.update', $s->id), $f)->assertOk();
        $this->assertSame('home', $s->fresh()->config['left']['link']['type']);
        $this->assertNull($s->fresh()->config['left']['link_url'], 'El enlace antiguo no debe quedar detrás del nuevo');

        // Cambiar el tipo deja solo la configuración del nuevo.
        $this->putJson(route('admin.home-sections-v2.update', $s->id), ['type' => 'html_block', 'html' => '<p>Hola</p>'] + $this->openForm($s))->assertOk();
        $this->assertSame(['html' => '<p>Hola</p>'], $s->fresh()->config);
    }

    public function test_configuracion_editable_de_la_calculadora_y_orden_de_categorias(): void
    {
        [$a, $b] = [$this->makeProduct(), $this->makeProduct()];
        $s = $this->sec('pool_calculator', ['source' => 'collection', 'collection_id' => $this->makeCollection()->id, 'product_ids' => []]);
        $this->putJson(route('admin.home-sections-v2.update', $s->id), ['pc_source' => 'manual', 'pc_product_ids' => [$b->id, $a->id]] + $this->openForm($s))->assertOk();
        $this->assertSame('manual', $s->fresh()->config['source']);
        $this->assertEquals([$b->id, $a->id], $s->fresh()->config['product_ids']);

        [$c, $d] = [$this->makeCategory(), $this->makeCategory()];
        $g = $this->sec('category_grid', ['category_ids' => [$c->id, $d->id]]);
        $this->putJson(route('admin.home-sections-v2.update', $g->id), ['category_ids' => [$d->id, $c->id]] + $this->openForm($g))->assertOk();
        $this->assertEquals([$d->id, $c->id], $g->fresh()->config['category_ids']);
    }

    public function test_validaciones_en_espanol(): void
    {
        $base = ['type' => 'product_carousel', 'page' => 'home', 'source' => 'manual', 'limit' => '90', 'is_active' => '1'];
        $r = $this->postJson(route('admin.home-sections-v2.store'), $base)->assertStatus(422);
        $this->assertSame('Agrega al menos un producto.', $r->json('errors.product_ids.0'));
        $this->assertSame('El límite de productos es de 50 como máximo.', $r->json('errors.limit.0'));
        $this->postJson(route('admin.home-sections-v2.store'), ['type' => 'faq'] + $base)->assertJsonValidationErrors('type');
        $this->postJson(route('admin.home-sections-v2.store'), ['type' => 'banner', 'page' => 'product_template'] + $base)->assertJsonValidationErrors('name');
        $this->postJson(route('admin.home-sections-v2.store'), ['type' => 'banner', 'page' => 'product_custom'] + $base)->assertJsonValidationErrors('product_id');
        $this->postJson(route('admin.home-sections-v2.store'), ['type' => 'banner', 'banner_link' => ['type' => 'custom', 'url' => 'javascript:alert(1)']] + $base)->assertJsonValidationErrors('banner_link');
        $this->assertSame(0, HomeSection::count());
    }

    public function test_crear_en_posicion_y_seccion_propia_de_un_producto(): void
    {
        $a = $this->sec('brand_carousel');
        $b = $this->sec('brand_carousel');
        $form = $this->form($this->get(route('admin.home-sections-v2.create'))->assertOk()->getContent());
        $id = $this->postJson(route('admin.home-sections-v2.store'), ['type' => 'html_block', 'html' => '<p>x</p>', 'position' => '2', 'name' => 'Aviso'] + $form)->assertOk()->json('id');
        $this->assertSame([$a->id, $id, $b->id], Sections::order('home'));
        $this->assertSame('Aviso', HomeSection::find($id)->name);

        $p = $this->makeProduct();
        $id = $this->postJson(route('admin.home-sections-v2.store'), ['type' => 'html_block', 'html' => '<p>x</p>', 'page' => 'product_custom', 'product_id' => $p->id] + $form)->assertOk()->json('id');
        $this->assertSame([$id], $this->orderOf($p));
    }

    public function test_hoja_filtros_y_variante_inicial(): void
    {
        $a = $this->sec('product_carousel', ['source' => 'featured', 'eyebrow' => 'OFERTA'], ['title' => 'Más vendidos', 'heading_link' => ['type' => 'home', 'id' => null, 'url' => null, 'new_tab' => false]]);
        $h = $this->hero(2);
        $t = $this->makeTemplate(['name' => 'Fichas de garantía', 'zone' => 'sidebar', 'is_active' => false]);
        $this->assign($this->makeProduct(), $t);

        $this->get(route('admin.home-sections-v2.index'))->assertOk()->assertSee('Índice de secciones')->assertSee('"initialVariant":"inicio"', false);
        $names = fn (array $q = []) => array_column($this->getJson(route('admin.home-sections-v2.data', $q))->assertOk()->json('rows'), 'name');
        $this->assertSame(['Más vendidos', 'Portada', 'Fichas de garantía'], $names());
        $this->assertSame(['Más vendidos', 'Portada'], $names(['pagina' => 'home', 'page' => 1]));
        $this->assertSame(['Fichas de garantía'], $names(['zone' => 'sidebar']));
        $this->assertSame(['Portada'], $names(['type' => 'hero_slider']));
        $this->assertSame(['Fichas de garantía'], $names(['est' => 'off']));
        $this->assertSame(['Más vendidos'], $names(['q' => 'oferta']));

        $rows = collect($this->getJson(route('admin.home-sections-v2.data'))->json('rows'))->keyBy('id');
        $this->assertSame([1, 2, null], [$rows[$a->id]['ord'], $rows[$h->id]['ord'], $rows[$t->id]['ord']]);
        $this->assertSame('1 producto', $rows[$t->id]['use']);
        $this->assertStringContainsString('Más vendidos → ', $rows[$a->id]['dest']);
        $this->assertSame('Slides del slider (2)', collect($rows[$h->id]['menu'])->firstWhere('id', 'slides')['label']);
        $this->assertNull(collect($rows[$a->id]['menu'])->firstWhere('id', 'slides'));
    }

    public function test_lote_estado_y_orden_solo_dentro_de_la_pagina(): void
    {
        [$a, $b, $c] = [$this->sec('brand_carousel'), $this->sec('brand_carousel'), $this->sec('brand_carousel')];
        $x = $this->sec('brand_carousel', [], ['page' => 'collection']);
        $go = fn (string $act, array $ids) => $this->postJson(route('admin.home-sections-v2.bulk'), ['action' => $act, 'ids' => $ids]);

        $go('up', [$b->id, $c->id])->assertOk();
        $this->assertSame([$b->id, $c->id, $a->id], Sections::order('home'));
        $go('down', [$b->id])->assertOk()->assertJsonPath('message', 'Ahora está en la posición 2 de 3 en Inicio.');
        $this->assertSame([$c->id, $b->id, $a->id], Sections::order('home'));
        $go('up', [$a->id, $x->id])->assertStatus(422);
        $go('up', [$this->makeTemplate()->id])->assertStatus(422);
        $go('deactivate', [$a->id, $x->id])->assertOk()->assertJsonPath('done', 2);
        $this->assertFalse((bool) $a->fresh()->is_active);
    }

    public function test_ficha_en_ver_editar_y_copiar(): void
    {
        $p = $this->makeProduct(['name' => 'Bomba 1 HP', 'is_featured' => true]);
        foreach ($this->realConfigs() as $label => $c) {
            $s = $this->sec($c[0], $c[1], $c[2] ?? []);
            $this->assertStringNotContainsString('propuesta', mb_strtolower(strip_tags($this->get(route('admin.home-sections-v2.show', $s->id))->assertOk()->getContent())), $label);
            $id = $this->postJson(route('admin.home-sections-v2.store'), $this->form($this->get(route('admin.home-sections-v2.create', ['copy' => $s->id]))->assertOk()->getContent()))->assertOk()->json('id');
            $this->assertSame($this->row($s->id)['config'], $this->row($id)['config'], $label);
            $this->assertFalse((bool) HomeSection::find($id)->is_active);
        }
        $m = $this->sec('product_carousel', ['source' => 'manual', 'product_ids' => [$p->id], 'limit' => 5]);
        $this->get(route('admin.home-sections-v2.show', $m->id))->assertSee('Bomba 1 HP')->assertSee('Productos que mostrará');
        $this->postJson(route('admin.home-sections-v2.products'), ['type' => 'product_carousel', 'page' => 'home', 'source' => 'manual', 'product_ids' => [$p->id]])->assertOk()->assertJsonPath('items.0.name', 'Bomba 1 HP');

        $h = $this->hero(2);
        $id = $this->postJson(route('admin.home-sections-v2.store'), $this->form($this->get(route('admin.home-sections-v2.create', ['copy' => $h->id]))->getContent()))->assertOk()->json('id');
        $this->assertSame(['Slide 0', 'Slide 1'], HomeSection::find($id)->slides()->pluck('title')->all());
        $this->assertSame(2, $h->slides()->count());
    }

    public function test_eliminar_plantilla_en_uso_pide_su_nombre(): void
    {
        $t = $this->makeTemplate(['name' => 'Garantía']);
        $p = $this->makeProduct();
        $this->assign($p, $t);
        $deps = $this->postJson(route('admin.home-sections-v2.dependencies'), ['ids' => [$t->id]])->assertOk();
        $deps->assertJsonPath('confirm', 'Garantía')->assertJsonPath('alternative.label', 'Desactivar en su lugar');
        $this->assertStringContainsString('1 producto usa', implode(' ', $deps->json('items.0.warnings')));

        $this->deleteJson(route('admin.home-sections-v2.destroy'), ['ids' => [$t->id], 'confirm' => 'otra'])->assertStatus(422);
        $other = $this->sec('brand_carousel');
        $this->deleteJson(route('admin.home-sections-v2.destroy'), ['ids' => [$t->id, $other->id]])->assertOk()->assertJsonPath('deleted', [$other->id])->assertJsonPath('skipped.0.id', $t->id);
        $this->deleteJson(route('admin.home-sections-v2.destroy'), ['ids' => [$t->id], 'confirm' => 'Garantía'])->assertOk();
        $this->assertSame([], $this->orderOf($p));
        $this->assertNull(HomeSection::find($t->id));
    }

    public function test_eliminar_slider_borra_y_registra_sus_slides(): void
    {
        $h = $this->hero(2);
        $w = implode(' ', $this->postJson(route('admin.home-sections-v2.dependencies'), ['ids' => [$h->id]])->json('items.0.warnings'));
        $this->assertStringContainsString('posición 1 de 1', $w);
        $this->assertStringContainsString('Sus 2 slides se borran', $w);
        $this->deleteJson(route('admin.home-sections-v2.destroy'), ['ids' => [$h->id], 'confirm' => null])->assertOk();
        $this->assertSame(0, HomeSectionSlide::count());
        $this->assertSame(2, \App\Models\SystemLog::query()->where('entity_type', 'home_section_slide')->where('action', 'like', '%delete%')->count());
    }

    public function test_slides_hoja_orden_y_estado(): void
    {
        $h = $this->hero(3);
        [$a, $b, $c] = $h->slides()->pluck('id')->all();
        $this->get(route('admin.home-sections-v2.slides.index', $h->id))->assertOk()->assertSee('Slides de «Portada»', false);
        $this->get(route('admin.home-sections-v2.slides.index', $this->sec('banner')->id))->assertNotFound();
        $rows = $this->getJson(route('admin.home-sections-v2.slides.data', $h->id))->assertOk()->json('rows');
        $this->assertSame([1, 2, 3], array_column($rows, 'ord'));

        $bulk = route('admin.home-sections-v2.slides.bulk', $h->id);
        $this->postJson($bulk, ['action' => 'up', 'ids' => [$c]])->assertOk()->assertJsonPath('message', 'Ahora es el slide 2 de 3.');
        $this->assertSame([$a, $c, $b], $h->slides()->pluck('id')->all());
        $this->postJson(route('admin.home-sections-v2.slides.reorder', $h->id), ['order' => [$b, $a, $c]])->assertOk();
        $this->assertSame([$b, $a, $c], $h->slides()->pluck('id')->all());
        $this->postJson(route('admin.home-sections-v2.slides.reorder', $h->id), ['order' => [$b, $a]])->assertStatus(422);

        // Un slide desactivado deja de salir en la portada pública.
        $this->get(route('home'))->assertOk()->assertSee('s0.jpg');
        $this->postJson($bulk, ['action' => 'deactivate', 'ids' => [$a]])->assertOk();
        $this->get(route('home'))->assertOk()->assertDontSee('s0.jpg')->assertSee('s1.jpg');
        $this->assertCount(2, $this->getJson(route('admin.home-sections-v2.slides.data', ['section' => $h->id, 'est' => 'on']))->json('rows'));
    }

    public function test_slides_crear_editar_sin_perder_nada_copiar_y_eliminar(): void
    {
        $h = $this->hero(1);
        $new = ['title' => 'Nuevo', 'image_url' => '/img/z.jpg', 'description' => 'Hola', 'link_url' => '/ofertas', 'is_active' => '1'];
        $id = $this->postJson(route('admin.home-sections-v2.slides.store', $h->id), $new)->assertOk()->json('id');
        $this->assertSame(1, HomeSectionSlide::find($id)->sort_order);
        $this->postJson(route('admin.home-sections-v2.slides.store', $h->id), ['title' => '', 'image_url' => ''] + $new)->assertJsonValidationErrors(['title', 'image_url']);
        $this->postJson(route('admin.home-sections-v2.slides.store', $h->id), ['link_url' => 'javascript:alert(1)'] + $new)->assertJsonValidationErrors('link_url');

        DB::table('home_section_slides')->where('id', $id)->update(['image_url' => 'home/vieja.jpg', 'description' => "a\nb", 'link_url' => 'relativo', 'updated_at' => '2026-01-01 00:00:00']);
        $before = (array) DB::table('home_section_slides')->where('id', $id)->first();
        $url = route('admin.home-sections-v2.slides.edit', [$h->id, $id]);
        $this->putJson(route('admin.home-sections-v2.slides.update', [$h->id, $id]), $this->form($this->get($url)->assertOk()->getContent()))->assertOk();
        $this->assertSame($before, (array) DB::table('home_section_slides')->where('id', $id)->first());

        $this->putJson(route('admin.home-sections-v2.slides.update', [$h->id, $id]), ['title' => 'Otro'] + $this->form($this->get($url)->getContent()))->assertOk();
        $this->get(route('admin.home-sections-v2.slides.show', [$h->id, $id]))->assertOk()->assertSee('2 de 2')->assertSee('el título');
        $this->get(route('admin.home-sections-v2.slides.create', [$h->id, 'copy' => $id]))->assertOk()->assertSee('Otro (copia)');
        $this->get(route('admin.home-sections-v2.slides.show', [$this->hero(0)->id, $id]))->assertNotFound();

        $this->postJson(route('admin.home-sections-v2.slides.dependencies', $h->id), ['ids' => [$id]])->assertOk()->assertJsonPath('alternative.label', 'Desactivar en su lugar');
        $this->deleteJson(route('admin.home-sections-v2.slides.destroy', $h->id), ['ids' => [$id]])->assertOk();
        $this->assertNull(HomeSectionSlide::find($id));
    }

    public function test_permisos_y_escape(): void
    {
        $s = $this->sec('product_carousel', ['source' => 'tag', 'tag' => '</script><img src=x>'], ['title' => '<script>alert(1)</script>']);
        $this->get(route('admin.home-sections-v2.edit', $s->id))->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('</script><img src=x>', false);
        $h = $this->hero(1);
        $this->login('Sin permisos ' . uniqid());
        foreach (['index', 'create', 'data'] as $r) {
            $this->assertNotSame(200, $this->getJson(route('admin.home-sections-v2.' . $r))->getStatusCode(), $r);
        }
        $this->assertNotSame(200, $this->deleteJson(route('admin.home-sections-v2.destroy'), ['ids' => [$s->id]])->getStatusCode());
        $this->assertNotSame(200, $this->postJson(route('admin.home-sections-v2.slides.bulk', $h->id), ['action' => 'deactivate', 'ids' => $h->slides()->pluck('id')->all()])->getStatusCode());
        $this->assertNotNull(HomeSection::find($s->id));
    }
}
