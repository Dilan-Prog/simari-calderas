<?php

namespace Tests\Feature\ServicePagesV2;

use App\Models\Permission;
use App\Models\Redirect;
use App\Models\ServicePage;
use App\Models\ServicePageReview;
use App\Models\ServiceSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ecommerce › Páginas de Servicio: hoja en árbol, ficha, validaciones, galería, editor en vivo, lote y eliminar. */
class ServicePagesV2Test extends TestCase
{
    use RefreshDatabase;
    use ServicePagesFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = $this->login();
    }

    private function tree(): array
    {
        $hub = $this->page('servicios', ['page_type' => 'hub']);
        $cat = $this->page('calderas', ['page_type' => 'category']);
        $svc = $this->page('preventivo', ['parent_id' => $cat->id, 'price' => 8500, 'show_price' => true]);

        return [$hub, $cat, $svc];
    }

    public function test_hoja_en_arbol_filtros_y_menu(): void
    {
        [, $cat, $svc] = $this->tree();
        $this->page('suelto', ['is_active' => false]);
        $this->review($svc);
        $this->rating($svc);

        $this->get(route('admin.service-pages-v2.index'))->assertOk()->assertSee('Índice de páginas de servicio')->assertSee('service-pages-list.js');
        $rows = $this->getJson(route('admin.service-pages-v2.data'))->assertOk()->json('rows');
        $this->assertSame(['Servicios', 'Calderas', 'Preventivo', 'Suelto'], array_column($rows, 'name'));
        $this->assertSame([0, 1, 2, 0], array_column($rows, 'indent'));
        $this->assertSame(['—', 'Servicios', 'Calderas', '—'], array_column($rows, 'parent'));
        $this->assertSame('Desde $8,500', $rows[2]['price']);
        $this->assertSame(2, $rows[2]['revs']);
        $this->assertSame(['view', 'edit', 'copy', '-', 'live', 'rating', 'site', '-', 'toggle', 'delete'], array_column($rows[2]['menu'], 'id'));

        $names = fn (array $q) => array_column($this->getJson(route('admin.service-pages-v2.data', $q))->json('rows'), 'name');
        $this->assertSame(['Preventivo', 'Suelto'], $names(['type' => 'service']));
        $this->assertSame(['Suelto'], $names(['est' => 'off']));
        $this->assertSame([$cat->name], $names(['q' => 'calder']));
    }

    public function test_ficha_en_los_tres_modos_y_copia(): void
    {
        [$hub, $cat, $svc] = $this->tree();
        ServiceSection::create(['service_page_id' => $svc->id, 'type' => 'rich_header', 'title' => 'Hola', 'config' => [], 'sort_order' => 0, 'is_active' => true]);
        $svc->images()->create(['image_url' => 'https://x.test/a.jpg', 'alt_text' => 'Quemador', 'sort_order' => 0]);

        $this->get(route('admin.service-pages-v2.create'))->assertOk()->assertSee('Ir a editor en vivo')->assertSee('Guarda la página para poder asociarle reseñas');
        $this->get(route('admin.service-pages-v2.show', $svc->id))->assertOk()->assertSee('SERVICIO · CALDERAS')->assertSee('/servicios/calderas/preventivo')
            ->assertSee('Encabezado enriquecido')->assertSee('ALT: Quemador')->assertSee('Asociar reseñas')->assertSee(route('admin.service-pages.live-editor', $svc->id));
        $this->get(route('admin.service-pages-v2.edit', $svc->id))->assertOk()->assertSee('name="images[0][url]"', false)->assertSee('data-f4', false);
        $this->get(route('admin.service-pages-v2.show', $hub->id))->assertOk();
        $this->get(route('admin.service-pages-v2.edit', $cat->id))->assertOk();
        $this->get(route('admin.service-pages-v2.create', ['copy' => $svc->id]))->assertOk()->assertSee('Preventivo (copia)')->assertSee('preventivo-copia')->assertSee('https://x.test/a.jpg');
        $this->get(route('admin.service-pages.live-editor', $svc->id))->assertOk()->assertSee('live-editor-stb')
            ->assertSee(route('admin.service-pages-v2.edit', $svc->id))->assertSee(route('admin.service-pages-v2.index'));
    }

    public function test_crear_con_galeria_y_portada(): void
    {
        [, $cat] = $this->tree();
        $this->postJson(route('admin.service-pages-v2.store'), $this->body(['slug' => 'Mi Servicio', 'parent_id' => $cat->id, 'price' => '1,200.50', 'show_price' => '1', 'cover_image_url' => 'https://x.test/b.jpg',
            'images_touched' => '1', 'images' => [3 => ['url' => 'https://x.test/a.jpg', 'alt' => 'A'], 9 => ['url' => 'https://x.test/b.jpg', 'alt' => 'B']],
            'faq_items' => [['question' => 'P', 'answer' => 'R']]]))->assertOk();
        $p = ServicePage::where('slug', 'mi-servicio')->firstOrFail();
        $this->assertSame(['https://x.test/b.jpg', 'https://x.test/a.jpg'], $p->images()->pluck('image_url')->all());
        $this->assertSame('https://x.test/b.jpg', $p->cover_image_url);
        $this->assertSame('1200.50', $p->price);
        $this->assertTrue($p->is_active && $p->show_price && $p->isAutoRating());
        $this->assertEquals([['question' => 'P', 'answer' => 'R']], $p->faqs);
    }

    public function test_ir_al_editor_al_crear_guarda_inactiva(): void
    {
        $res = $this->postJson(route('admin.service-pages-v2.store'), $this->body(['then' => 'editor']))->assertOk();
        $p = ServicePage::where('slug', 'limpieza')->firstOrFail();
        $this->assertFalse($p->is_active);
        $res->assertJson(['redirect' => route('admin.service-pages.live-editor', $p->id)]);
    }

    public function test_validaciones(): void
    {
        [, $cat, $svc] = $this->tree();
        $url = route('admin.service-pages-v2.store');
        $bad = fn (array $b, string $k, string $m) => $this->postJson($url, $this->body($b + ['parent_id' => $cat->id]))->assertStatus(422)->assertJsonPath("errors.$k.0", $m);
        $bad(['name' => ''], 'name', 'El nombre es obligatorio.');
        $bad(['slug' => 'preventivo'], 'slug', 'Este slug ya lo usa otra página.');
        $bad(['parent_id' => ''], 'parent_id', 'Elige a qué página pertenece.');
        $bad(['parent_id' => $svc->id], 'parent_id', 'Un servicio solo puede pertenecer a una categoría que exista.');
        $bad(['show_price' => '1'], 'price', '«Mostrar precio» está activo: captura un precio mayor que 0.');
        $bad(['canonical_url' => 'equiterm.mx/x'], 'canonical_url', 'La URL canónica debe empezar con https://');
        $bad(['rating_source' => 'manual'], 'rating_average_displayed', 'Captura un promedio de 1 a 5.');
        $bad(['rating_source' => 'manual', 'rating_average_displayed' => '7'], 'rating_average_displayed', 'Captura un promedio de 1 a 5.');
        $bad(['page_type' => 'hub'], 'page_type', 'Ya existe un hub de servicios y solo puede haber uno.');
        $bad(['faq_items' => [['question' => 'P', 'answer' => '']]], 'faq_items', 'Cada pregunta frecuente necesita su pregunta y su respuesta.');

        // Una categoría con servicios no puede volverse servicio (ni quedar dentro de sí misma).
        $this->putJson(route('admin.service-pages-v2.update', $cat->id), $this->body(['slug' => 'calderas', 'parent_id' => $cat->id]))->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $other = $this->page('agua', ['page_type' => 'category']);
        $this->putJson(route('admin.service-pages-v2.update', $cat->id), $this->body(['slug' => 'calderas', 'parent_id' => $other->id]))->assertStatus(422)
            ->assertJsonPath('errors.page_type.0', 'Tiene 1 servicio: muévelo a otra categoría antes de cambiar el tipo.');
        // Una categoría ignora cualquier padre que se mande.
        $this->putJson(route('admin.service-pages-v2.update', $cat->id), $this->body(['name' => 'Calderas', 'slug' => 'calderas', 'page_type' => 'category', 'parent_id' => $other->id]))->assertOk();
        $this->assertNull($cat->fresh()->parent_id);
    }

    public function test_actualizar_conserva_lo_que_no_se_toca_y_redirige(): void
    {
        [, $cat, $svc] = $this->tree();
        $svc->update(['rating_average_displayed' => 4.8, 'rating_total_rated' => 126, 'rating_distribution' => ['5' => 100], 'description' => 'Texto largo']);
        $this->assertFalse($svc->fresh()->isAutoRating(), 'escribir un promedio fuera de la ficha deja la página en «A mano»');
        $img = $svc->images()->create(['image_url' => 'https://x.test/a.jpg', 'sort_order' => 0]);
        $svc->update(['cover_image_url' => 'https://x.test/a.jpg']);

        $this->putJson(route('admin.service-pages-v2.update', $svc->id), $this->body(['name' => 'Preventivo', 'slug' => 'nuevo', 'parent_id' => $cat->id, 'cover_image_url' => 'https://x.test/a.jpg']))
            ->assertOk()->assertJsonFragment(['message' => 'Página de servicio actualizada. La URL anterior redirige a la nueva.']);
        $svc->refresh();
        $this->assertTrue($svc->isAutoRating());
        $this->assertSame('4.80', $svc->rating_average_displayed);
        $this->assertEquals(['5' => 100], $svc->rating_distribution);
        $this->assertSame('Texto largo', $svc->description);
        $this->assertSame([$img->id], $svc->images()->pluck('id')->all());
        $this->assertTrue(Redirect::query()->get()->contains(fn ($r) => str_contains(json_encode($r->getAttributes(), JSON_UNESCAPED_SLASHES), '/servicios/calderas/preventivo')));

        // El servicio que ya estaba suelto se puede guardar sin categoría.
        $flat = $this->page('suelto');
        $this->putJson(route('admin.service-pages-v2.update', $flat->id), $this->body(['slug' => 'suelto']))->assertOk();
    }

    public function test_lote_y_eliminar_deja_las_resenas_sin_servicio(): void
    {
        [, $cat, $svc] = $this->tree();
        $this->postJson(route('admin.service-pages-v2.bulk'), ['action' => 'deactivate', 'ids' => [$cat->id, $svc->id]])->assertOk()->assertJson(['done' => 2]);
        $this->assertFalse($svc->fresh()->is_active);
        $this->postJson(route('admin.service-pages-v2.bulk'), ['action' => 'activate', 'ids' => [$svc->id]])->assertOk();

        $manual = $this->review($svc);
        $rating = $this->rating($svc);
        $this->postJson(route('admin.service-pages-v2.dependencies'), ['ids' => [$svc->id]])->assertOk()->assertJson(['confirm' => 'preventivo'])
            ->assertSee('Sus 2 rese')->assertSee('404');
        $this->deleteJson(route('admin.service-pages-v2.destroy'), ['ids' => [$svc->id], 'confirm' => 'otro'])->assertStatus(422);
        $this->deleteJson(route('admin.service-pages-v2.destroy'), ['ids' => [$svc->id], 'confirm' => 'preventivo'])->assertOk();
        $this->assertNull(ServicePage::find($svc->id));
        $this->assertNull($manual->fresh()->service_page_id);
        $this->assertFalse($manual->fresh()->is_visible);
        $this->assertNull($rating->fresh()->service_page_id);

        // Al borrar la categoría sus servicios sobreviven sin padre.
        $kid = $this->page('hijo', ['parent_id' => $cat->id]);
        $this->deleteJson(route('admin.service-pages-v2.destroy'), ['ids' => [$cat->id], 'confirm' => 'calderas'])->assertOk();
        $this->assertNull($kid->fresh()->parent_id);
    }

    public function test_permisos(): void
    {
        [, , $svc] = $this->tree();
        $r = $this->review($svc);
        $this->login('SinPermisos');
        $this->getJson(route('admin.service-pages-v2.data'))->assertForbidden();
        $this->getJson(route('admin.service-pages-v2.reviews.index', $svc->id))->assertForbidden();
        $this->postJson(route('admin.service-pages-v2.store'), $this->body())->assertForbidden();
        $this->putJson(route('admin.service-pages-v2.update', $svc->id), $this->body())->assertForbidden();
        $this->deleteJson(route('admin.service-pages-v2.destroy'), ['ids' => [$svc->id], 'confirm' => 'preventivo'])->assertForbidden();
        foreach (['attach', 'detach', 'visibility', 'reorder'] as $a) {
            $this->postJson(route('admin.service-pages-v2.reviews.' . $a, $svc->id), ['ids' => [$r->id]])->assertForbidden();
        }
        $this->assertSame($svc->id, ServicePageReview::find($r->id)->service_page_id);

        // Solo ver: abre lista y ficha, sin botones ni rutas para cambiar.
        cache()->flush(); // los permisos del rol se guardan 60 minutos
        $perm = Permission::firstOrCreate(['code' => 'service-pages.view'], ['name' => 'view', 'module' => 'service-pages', 'action' => 'view']);
        auth()->user()->role->permissions()->syncWithoutDetaching([$perm->id]);
        $this->actingAs(auth()->user()->fresh());
        $this->get(route('admin.service-pages-v2.show', $svc->id))->assertOk()->assertDontSee('+ Asociar reseñas')->assertDontSee('data-rv="off"', false);
        $menu = $this->getJson(route('admin.service-pages-v2.data'))->assertOk()->json('rows.2.menu');
        $this->assertSame(['view', '-', 'rating', 'site'], array_column($menu, 'id'));
        $this->getJson(route('admin.service-pages-v2.reviews.index', $svc->id))->assertOk();
        $this->getJson(route('admin.service-pages-v2.edit', $svc->id))->assertForbidden();
        $this->postJson(route('admin.service-pages-v2.reviews.visibility', $svc->id), ['ids' => [$r->id], 'visible' => false])->assertForbidden();
    }
}
