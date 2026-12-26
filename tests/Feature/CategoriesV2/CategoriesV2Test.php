<?php

namespace Tests\Feature\CategoriesV2;

use App\Models\Category;
use App\Models\CategoryFilterGroup;
use App\Models\Products;
use App\Models\Redirect;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Categorías (aprobado el 26 dic 2026): hoja en árbol, ficha, editor en vivo, lote y eliminar. */
class CategoriesV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);
        $this->admin = User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
        $this->actingAs($this->admin);
    }

    private function cat(string $name, ?Category $parent = null, array $over = []): Category
    {
        $own = \Illuminate\Support\Str::slug($name);

        return Category::create($over + ['name' => $name, 'slug' => $parent ? $parent->slug . '/' . $own : $own, 'parent_id' => $parent?->id, 'is_active' => true, 'sort_order' => 1]);
    }

    private function body(array $over = []): array
    {
        return $over + ['name' => 'Bombas', 'slug' => 'bombas', 'level' => '1', 'parent_id' => '', 'sort_order' => '1', 'is_active' => '1'];
    }

    public function test_hoja_en_arbol_con_filtros_e_indicadores(): void
    {
        $a = $this->cat('Zeta calderas', null, ['sort_order' => 1]);
        $sub = $this->cat('De vapor', $a);
        $this->cat('Pirotubulares', $sub);
        $this->cat('Alberca', null, ['sort_order' => 2, 'is_active' => false]);
        $p = $this->makeProduct(['category_id' => $a->id]);
        $p->syncAdditionalCategories([$sub->id]);

        $this->get(route('admin.categories-v2.index'))->assertOk()->assertSee('Índice de categorías');
        $res = $this->getJson(route('admin.categories-v2.data'))->assertOk();
        $rows = collect($res->json('rows'))->whereIn('name', ['Zeta calderas', 'De vapor', 'Pirotubulares', 'Alberca'])->values();
        $this->assertSame(['Zeta calderas', 'De vapor', 'Pirotubulares', 'Alberca'], $rows->pluck('name')->all());
        $this->assertSame([0, 1, 2, 0], $rows->pluck('indent')->all());
        $this->assertSame(['Principal', 'Subcategoría', 'Hija', 'Principal'], $rows->pluck('lvl_label')->all());
        $this->assertSame([1, 1, 0, 0], $rows->pluck('prods')->all());
        $this->assertSame('1', $res->json('kpis.2.value'));

        $this->assertSame(['Alberca'], collect($this->getJson(route('admin.categories-v2.data', ['est' => 'off']))->json('rows'))->pluck('name')->all());
        $this->assertSame(['Pirotubulares'], collect($this->getJson(route('admin.categories-v2.data', ['q' => 'pirotub']))->json('rows'))->pluck('name')->all());
    }

    public function test_ficha_en_los_tres_modos(): void
    {
        $a = $this->cat('Calderas', null, ['faqs' => [['question' => '¿Instalan?', 'answer' => 'Sí']]]);
        $sub = $this->cat('De vapor', $a);
        $this->makeProduct(['category_id' => $sub->id, 'name' => 'Caldera 15 HP']);

        $this->get(route('admin.categories-v2.create'))->assertOk()->assertSee('Ir a editor en vivo')->assertDontSee('data-sap-tab="productos"', false);
        $this->get(route('admin.categories-v2.create', ['copy' => $a->id]))->assertOk()->assertSee('Calderas (copia)')->assertSee('calderas-copia');
        $this->get(route('admin.categories-v2.show', $a->id))->assertOk()->assertSee('¿Instalan?')->assertSee('De vapor')->assertSee(route('admin.categories.live-editor', $a->id));
        $this->get(route('admin.categories-v2.show', $sub->id))->assertOk()->assertSee('Caldera 15 HP')->assertSee('CATEGORÍA · NIVEL 2');
        $this->get(route('admin.categories-v2.edit', $sub->id))->assertOk()->assertSee('value="de-vapor"', false);
    }

    public function test_crear_y_validaciones(): void
    {
        $a = $this->cat('Calderas');
        $hija = $this->cat('Tres', $this->cat('Dos', $a));

        $this->postJson(route('admin.categories-v2.store'), $this->body(['level' => '2', 'parent_id' => $a->id, 'name' => 'De vapor', 'slug' => 'De vapor',
            'faq_items' => [['question' => 'P', 'answer' => 'R']]]))->assertOk();
        $c = Category::where('slug', 'calderas/de-vapor')->firstOrFail();
        $this->assertEquals([['question' => 'P', 'answer' => 'R']], $c->faqs);

        $this->postJson(route('admin.categories-v2.store'), $this->body(['name' => '', 'slug' => '']))->assertStatus(422)->assertJsonValidationErrors(['name', 'slug']);
        $this->postJson(route('admin.categories-v2.store'), $this->body(['slug' => 'calderas']))->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->postJson(route('admin.categories-v2.store'), $this->body(['level' => '2']))->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->postJson(route('admin.categories-v2.store'), $this->body(['level' => '3', 'parent_id' => $a->id]))->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->postJson(route('admin.categories-v2.store'), $this->body(['level' => '3', 'parent_id' => $hija->id]))->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->postJson(route('admin.categories-v2.store'), $this->body(['seo_title' => str_repeat('a', 61)]))->assertStatus(422)->assertJsonValidationErrors('seo_title');
        $this->postJson(route('admin.categories-v2.store'), $this->body(['faq_items' => [['question' => 'Sola', 'answer' => '']]]))->assertStatus(422)->assertJsonValidationErrors('faq_items');
    }

    public function test_ir_a_editor_en_vivo_al_crear_guarda_inactiva(): void
    {
        $res = $this->postJson(route('admin.categories-v2.store'), $this->body(['then' => 'editor']))->assertOk();
        $c = Category::where('slug', 'bombas')->firstOrFail();
        $this->assertFalse($c->is_active);
        $this->assertSame(route('admin.categories.live-editor', $c->id), $res->json('redirect'));
        $this->get($res->json('redirect'))->assertOk()->assertSee('data-stb-bar', false)->assertSee(route('admin.categories-v2.edit', $c->id))->assertSee('leSaveBtn');
    }

    public function test_editar_mueve_redirige_y_ordena_subcategorias(): void
    {
        $a = $this->cat('Calderas');
        $b = $this->cat('Bombas');
        $s1 = $this->cat('Uno', $a, ['sort_order' => 1]);
        $s2 = $this->cat('Dos', $a, ['sort_order' => 2]);

        $this->putJson(route('admin.categories-v2.update', $a->id), $this->body(['name' => 'Calderas', 'slug' => 'calderas-nuevas', 'children_order' => [$s2->id, $s1->id]]))->assertOk();
        $this->assertSame([2, 1], [$s1->fresh()->sort_order, $s2->fresh()->sort_order]);
        $this->assertSame('calderas-nuevas/uno', $s1->fresh()->slug);
        $this->assertSame('/catalogo/calderas-nuevas', Redirect::where('old_path', '/catalogo/calderas')->value('new_path'));

        // Con subcategorías no cabe en el tercer nivel, ni puede colgar de una propia.
        $this->putJson(route('admin.categories-v2.update', $a->id), $this->body(['level' => '2', 'parent_id' => $s1->id]))->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $sb = $this->cat('Sub b', $b);
        $this->putJson(route('admin.categories-v2.update', $a->id), $this->body(['level' => '3', 'parent_id' => $sb->id]))->assertStatus(422)->assertJsonValidationErrors('parent_id');
    }

    public function test_lote_activar_y_mover(): void
    {
        $a = $this->cat('Calderas');
        $b = $this->cat('Bombas', null, ['is_active' => false]);
        $sub = $this->cat('De vapor', $a);

        $this->postJson(route('admin.categories-v2.bulk'), ['action' => 'activate', 'ids' => [$b->id]])->assertOk();
        $this->assertTrue($b->fresh()->is_active);
        $this->postJson(route('admin.categories-v2.bulk'), ['action' => 'move', 'ids' => [$sub->id]])->assertStatus(422);
        $this->postJson(route('admin.categories-v2.bulk'), ['action' => 'move', 'ids' => [$sub->id], 'motivo' => (string) $b->id])->assertOk()->assertJson(['done' => 1]);
        $this->assertSame('bombas/de-vapor', $sub->fresh()->slug);
        $this->assertNotNull(Redirect::where('old_path', '/catalogo/calderas/de-vapor')->first());
        $this->postJson(route('admin.categories-v2.bulk'), ['action' => 'move', 'ids' => [$sub->id], 'motivo' => 'raiz'])->assertOk();
        $this->assertNull($sub->fresh()->parent_id);
        $this->postJson(route('admin.categories-v2.bulk'), ['action' => 'move', 'ids' => [$a->id], 'motivo' => (string) $a->id])->assertStatus(422);
    }

    public function test_quitar_producto_adicional_pero_no_el_principal(): void
    {
        $a = $this->cat('Calderas');
        $b = $this->cat('Bombas');
        $p = $this->makeProduct(['category_id' => $a->id]);
        $p->syncAdditionalCategories([$b->id]);

        $this->deleteJson(route('admin.categories-v2.products.detach', [$a->id, $p->id]))->assertStatus(422);
        $this->deleteJson(route('admin.categories-v2.products.detach', [$b->id, $p->id]))->assertOk();
        $this->assertSame([], $p->additionalCategories()->pluck('product_categories.id')->all());
    }

    public function test_eliminar_bloquea_avisa_y_pide_el_slug(): void
    {
        $a = $this->cat('Calderas');
        $sub = $this->cat('De vapor', $a);
        $p = $this->makeProduct(['category_id' => $sub->id]);
        CategoryFilterGroup::create(['category_id' => $sub->id, 'name' => 'Potencia', 'sort_order' => 0, 'is_active' => true]);

        $deps = $this->postJson(route('admin.categories-v2.dependencies'), ['ids' => [$a->id]])->assertOk();
        $this->assertStringContainsString('1 subcategoría (De vapor)', $deps->json('items.0.blockers.0'));
        $this->assertSame('calderas', $deps->json('confirm'));
        $this->deleteJson(route('admin.categories-v2.destroy'), ['ids' => [$sub->id], 'confirm' => 'calderas/de-vapor'])->assertStatus(422);

        // En la papelera también bloquea (la base de datos lo impide), con aviso claro.
        $p->delete();
        $this->assertStringContainsString('papelera', $this->postJson(route('admin.categories-v2.dependencies'), ['ids' => [$sub->id]])->json('items.0.blockers.0'));
        Products::withTrashed()->find($p->id)->update(['category_id' => $this->cat('Otra')->id]);

        $this->assertStringContainsString('1 grupo de filtros técnicos', implode('|', $this->postJson(route('admin.categories-v2.dependencies'), ['ids' => [$sub->id]])->json('items.0.warnings')));
        $this->deleteJson(route('admin.categories-v2.destroy'), ['ids' => [$sub->id], 'confirm' => 'otra'])->assertStatus(422);
        $this->deleteJson(route('admin.categories-v2.destroy'), ['ids' => [$sub->id], 'confirm' => 'calderas/de-vapor'])->assertOk();
        $this->assertNull(Category::find($sub->id));
        $this->assertSame(0, CategoryFilterGroup::where('category_id', $sub->id)->count());
    }

    public function test_sin_permiso_no_entra(): void
    {
        $role = Role::create(['name_role' => 'Vendedor', 'name_role_es' => 'Vendedor']);
        $u = $this->admin->replicate()->fill(['email' => 'v-' . uniqid() . '@example.com', 'rfc' => 'XAXX010101001', 'role_id' => $role->id]);
        $u->save();
        $this->actingAs($u)->getJson(route('admin.categories-v2.data'))->assertStatus(403);
    }
}
