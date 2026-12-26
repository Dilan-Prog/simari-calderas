<?php

namespace Tests\Feature\CollectionsV2;

use App\Models\Brand;
use App\Models\Collection;
use App\Models\HomeSection;
use App\Models\Redirect;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Colecciones (aprobado el 26 dic 2026): hoja, ficha con condiciones y productos, editor en vivo, lote y eliminar. */
class CollectionsV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Collection::setSchemaSupport(null, null);
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);
        $this->actingAs(User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]));
    }

    private function col(string $slug, array $over = []): Collection
    {
        return Collection::create($over + ['name' => ucfirst($slug), 'slug' => $slug, 'type' => 'manual', 'is_active' => true, 'sort_order' => 1]);
    }

    private function body(array $over = []): array
    {
        return $over + ['name' => 'Ofertas', 'slug' => 'ofertas', 'type' => 'manual', 'show_products' => '1', 'sort_order' => '1', 'is_active' => '1'];
    }

    private function ruleSet(array ...$rules): array
    {
        return [['match' => 'all', 'rules' => $rules]];
    }

    private function price(string $op, string $value): array
    {
        return ['field' => 'price', 'operator' => $op, 'value' => $value];
    }

    public function test_hoja_filtros_e_indicadores(): void
    {
        $m = $this->col('manual-uno');
        $m->manualProducts()->attach($this->makeProduct(['price' => 50])->id, ['sort_order' => 0]);
        $this->makeProduct(['price' => 500]);
        $a = $this->col('auto-uno', ['type' => 'automatic', 'match_type' => 'all', 'is_active' => false, 'sort_order' => 2]);
        $a->rules()->create($this->price('greater_than', '100'));

        $this->get(route('admin.collections-v2.index'))->assertOk()->assertSee('Índice de colecciones');
        $res = $this->getJson(route('admin.collections-v2.data'))->assertOk();
        $this->assertSame(['Manual-uno', 'Auto-uno'], array_column($res->json('rows'), 'name'));
        $this->assertSame([1, 1], array_column($res->json('rows'), 'prods'));
        $this->assertSame(['2', '1', '1', '1'], array_column($res->json('kpis'), 'value'));
        $this->assertSame(['Auto-uno'], array_column($this->getJson(route('admin.collections-v2.data', ['type' => 'automatic']))->json('rows'), 'name'));
        $this->assertSame(['Manual-uno'], array_column($this->getJson(route('admin.collections-v2.data', ['est' => 'on']))->json('rows'), 'name'));
    }

    public function test_ficha_en_los_tres_modos(): void
    {
        $p = $this->makeProduct(['name' => 'Bomba 1 HP', 'price' => 500]);
        $m = $this->col('manual-uno', ['faqs' => [['question' => '¿Envían?', 'answer' => 'Sí']]]);
        $m->manualProducts()->attach($p->id, ['sort_order' => 0]);
        $a = $this->col('auto-uno', ['type' => 'automatic', 'match_type' => 'all']);
        $a->rules()->create($this->price('greater_than', '100'));

        $this->get(route('admin.collections-v2.create'))->assertOk()->assertSee('Ir a editor en vivo')->assertSee('Agregar grupo');
        $this->get(route('admin.collections-v2.create', ['copy' => $a->id]))->assertOk()->assertSee('Auto-uno (copia)')->assertSee('auto-uno-copia');
        $this->get(route('admin.collections-v2.show', $m->id))->assertOk()->assertSee('COLECCIÓN MANUAL')->assertSee('Bomba 1 HP')->assertSee('¿Envían?')
            ->assertDontSee('data-sap-tab="condiciones"', false)->assertSee(route('admin.collections.live-editor', $m->id));
        $this->get(route('admin.collections-v2.show', $a->id))->assertOk()->assertSee('COLECCIÓN AUTOMÁTICA')->assertSee('Precio · mayor que · $100.00')->assertSee('Bomba 1 HP');
        $this->get(route('admin.collections-v2.edit', $m->id))->assertOk()->assertSee('id="colData"', false);
        $this->get(route('admin.collections-v2.edit', $a->id))->assertOk();
    }

    public function test_crear_manual_con_productos_en_orden(): void
    {
        [$p1, $p2] = [$this->makeProduct(), $this->makeProduct()];
        $this->postJson(route('admin.collections-v2.store'), $this->body(['slug' => 'Mis Ofertas', 'products_touched' => '1', 'product_ids' => [$p2->id, $p1->id],
            'faq_items' => [['question' => 'P', 'answer' => 'R']]]))->assertOk();
        $c = Collection::where('slug', 'mis-ofertas')->firstOrFail();
        $this->assertTrue($c->is_active);
        $this->assertSame([$p2->id, $p1->id], $c->manualProducts()->pluck('products.id')->all());
        $this->assertEquals([['question' => 'P', 'answer' => 'R']], $c->faqs);
    }

    public function test_crear_automatica_y_validaciones(): void
    {
        $brand = Brand::create(['name' => 'Rinnai', 'slug' => 'rinnai', 'is_active' => true]);
        $url = route('admin.collections-v2.store');
        $auto = ['type' => 'automatic', 'conditions_touched' => '1'];
        $this->postJson($url, $this->body($auto + ['match_type' => 'any', 'groups' => [
            ['match' => 'any', 'rules' => [['field' => 'brand_id', 'operator' => 'equals', 'value' => (string) $brand->id], $this->price('less_than', '100')]],
            ['match' => 'all', 'rules' => [$this->price('greater_than', '900')]],
        ]]))->assertOk();
        $c = Collection::where('slug', 'ofertas')->firstOrFail();
        $this->assertSame('any', $c->match_type);
        $this->assertSame([2, 1], array_map(fn ($g) => count($g['rules']), $c->editorConditionsState()['groups']));

        $this->postJson($url, $this->body())->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->postJson($url, $this->body(['name' => '', 'slug' => '', 'sort_order' => '']))->assertStatus(422)->assertJsonValidationErrors(['name', 'slug', 'sort_order']);
        $this->postJson($url, $this->body(['slug' => 'x', 'og_image_url' => '/a.jpg']))->assertStatus(422)->assertJsonValidationErrors('og_image_alt');
        $this->postJson($url, $this->body(['slug' => 'x', 'seo_title' => str_repeat('a', 161)]))->assertStatus(422)->assertJsonValidationErrors('seo_title');
        $this->postJson($url, $this->body(['slug' => 'x'] + $auto))->assertStatus(422)->assertJsonValidationErrors('groups');
        $this->postJson($url, $this->body(['slug' => 'x', 'groups' => $this->ruleSet(['field' => 'tag', 'operator' => 'equals', 'value' => ''])] + $auto))->assertStatus(422)->assertJsonValidationErrors('groups');
        $this->postJson($url, $this->body(['slug' => 'x', 'groups' => $this->ruleSet($this->price('equals', 'abc'))] + $auto))->assertStatus(422)->assertJsonValidationErrors('groups');
        $this->assertSame(1, Collection::count());
    }

    public function test_ir_a_editor_en_vivo_al_crear_guarda_inactiva(): void
    {
        $res = $this->postJson(route('admin.collections-v2.store'), $this->body(['then' => 'editor']))->assertOk();
        $c = Collection::where('slug', 'ofertas')->firstOrFail();
        $this->assertFalse($c->is_active);
        $this->assertSame(route('admin.collections.live-editor', $c->id), $res->json('redirect'));
        $this->get($res->json('redirect'))->assertOk()->assertSee('data-stb-bar', false)->assertSee(route('admin.collections-v2.edit', $c->id))->assertSee('leSaveBtn');
    }

    public function test_editar_datos_no_toca_condiciones_ni_productos(): void
    {
        $p = $this->makeProduct(['price' => 500]);
        $a = $this->col('auto-uno', ['type' => 'automatic', 'match_type' => 'any']);
        $a->rules()->create($this->price('greater_than', '100'));
        $m = $this->col('manual-uno');
        $m->manualProducts()->attach($p->id, ['sort_order' => 0]);

        $this->putJson(route('admin.collections-v2.update', $a->id), $this->body(['type' => 'automatic', 'name' => 'Nueva', 'slug' => 'auto-dos', 'conditions_touched' => '0', 'match_type' => 'all', 'groups' => []]))->assertOk();
        $a = $a->fresh();
        $this->assertSame(['Nueva', 'auto-dos', 'any', 1], [$a->name, $a->slug, $a->match_type, $a->rules()->count()]);
        $this->assertSame('/coleccion/auto-dos', Redirect::where('old_path', '/coleccion/auto-uno')->value('new_path'));

        $this->putJson(route('admin.collections-v2.update', $m->id), $this->body(['slug' => 'manual-uno', 'products_touched' => '0', 'product_ids' => []]))->assertOk();
        $this->assertSame(1, $m->manualProducts()->count());
        $this->putJson(route('admin.collections-v2.update', $m->id), $this->body(['slug' => 'manual-uno', 'products_touched' => '1', 'product_ids' => []]))->assertOk();
        $this->assertSame(0, $m->manualProducts()->count());
    }

    public function test_editar_condiciones_y_cambiar_de_tipo(): void
    {
        $a = $this->col('auto-uno', ['type' => 'automatic', 'match_type' => 'all']);
        $a->rules()->create($this->price('greater_than', '100'));
        $this->putJson(route('admin.collections-v2.update', $a->id), $this->body(['slug' => 'auto-uno', 'type' => 'automatic', 'match_type' => 'all', 'conditions_touched' => '1',
            'groups' => $this->ruleSet($this->price('less_than', '80'))]))->assertOk();
        $this->assertSame(['80'], $a->rules()->pluck('value')->map(fn ($v) => (string) (float) $v)->all());

        $m = $this->col('manual-uno');
        $this->putJson(route('admin.collections-v2.update', $m->id), $this->body(['slug' => 'manual-uno', 'type' => 'automatic', 'conditions_touched' => '0']))->assertStatus(422)->assertJsonValidationErrors('groups');
        $this->putJson(route('admin.collections-v2.update', $m->id), $this->body(['slug' => 'manual-uno', 'type' => 'automatic', 'match_type' => 'all', 'conditions_touched' => '1',
            'groups' => $this->ruleSet($this->price('less_than', '80'))]))->assertOk();
        $this->assertSame(['automatic', 1], [$m->fresh()->type, $m->rules()->count()]);
        $this->putJson(route('admin.collections-v2.update', $a->id), $this->body(['slug' => 'auto-uno', 'type' => 'manual', 'conditions_touched' => '0']))->assertOk();
        $this->assertSame('manual', $a->fresh()->type);
    }

    public function test_conteo_en_vivo(): void
    {
        $this->makeProduct(['price' => 50]);
        $this->makeProduct(['price' => 500]);
        $this->postJson(route('admin.collections-v2.count'), ['match_type' => 'all', 'groups' => $this->ruleSet($this->price('greater_than', '100'))])->assertOk()->assertJson(['count' => 1]);
        $this->assertSame(0, Collection::count());
    }

    public function test_lote_y_eliminar(): void
    {
        $p = $this->makeProduct();
        $c = $this->col('manual-uno');
        $c->manualProducts()->attach($p->id, ['sort_order' => 0]);
        HomeSection::create(['type' => 'product_carousel', 'title' => 'X', 'config' => ['source' => 'collection', 'collection_id' => $c->id], 'is_active' => true, 'sort_order' => 1]);

        $this->postJson(route('admin.collections-v2.bulk'), ['action' => 'deactivate', 'ids' => [$c->id]])->assertOk()->assertJson(['done' => 1]);
        $this->assertFalse($c->fresh()->is_active);

        $dep = $this->postJson(route('admin.collections-v2.dependencies'), ['ids' => [$c->id]])->assertOk();
        $this->assertSame('manual-uno', $dep->json('confirm'));
        $this->assertSame([], $dep->json('items.0.blockers'));
        $txt = implode(' | ', $dep->json('items.0.warnings'));
        $this->assertStringContainsString('1 producto agrupado', $txt);
        $this->assertStringContainsString('1 sección del sitio muestra', $txt);

        $this->deleteJson(route('admin.collections-v2.destroy'), ['ids' => [$c->id], 'confirm' => 'otro'])->assertStatus(422);
        $this->deleteJson(route('admin.collections-v2.destroy'), ['ids' => [$c->id], 'confirm' => 'manual-uno'])->assertOk();
        $this->assertNull(Collection::find($c->id));
        $this->assertNotNull($p->fresh());
    }
}
