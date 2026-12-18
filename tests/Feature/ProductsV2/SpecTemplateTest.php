<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Category;
use App\Models\CategorySpecTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos v2, fase 6: plantillas de especificaciones por categoría (obligatorias = solo aviso). */
class SpecTemplateTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;
    use Ficha6Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
        $this->enableSap();
    }

    public function test_crud_de_la_plantilla_requiere_editar_categorias(): void
    {
        $cat = $this->makeCategory();
        $admin = $this->admin();
        $editor = $this->editor();   // edita productos, no categorías

        $this->actingAs($admin)->get(route('admin.products-v2.spec-templates', ['categoria' => $cat->id]))
            ->assertOk()->assertSee('Plantillas de especificaciones')->assertSee($cat->name);

        $this->actingAs($editor)->postJson(route('admin.products-v2.spec-templates.store'), ['category_id' => $cat->id, 'name' => 'Potencia'])
            ->assertForbidden();

        $id = $this->actingAs($admin)->postJson(route('admin.products-v2.spec-templates.store'), [
            'category_id' => $cat->id, 'name' => ' Potencia ', 'unit' => 'HP', 'is_required' => 1,
        ])->assertOk()->json('row.id');
        $this->actingAs($admin)->postJson(route('admin.products-v2.spec-templates.store'), ['category_id' => $cat->id, 'name' => 'potencia'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson(route('admin.products-v2.spec-templates.store'), ['category_id' => $cat->id, 'name' => 'Alimentación', 'unit' => 'V'])
            ->assertOk();

        $this->actingAs($admin)->putJson(route('admin.products-v2.spec-templates.update', $id), ['name' => 'Potencia', 'unit' => 'kW', 'is_required' => 0])->assertOk();
        $this->assertSame('kW', CategorySpecTemplate::find($id)->unit);
        $this->assertFalse(CategorySpecTemplate::find($id)->is_required);

        $this->actingAs($admin)->deleteJson(route('admin.products-v2.spec-templates.destroy', $id))->assertOk();
        $this->assertSame(1, CategorySpecTemplate::where('category_id', $cat->id)->count());
    }

    public function test_la_plantilla_efectiva_hereda_de_los_padres(): void
    {
        $parent = $this->makeCategory();
        $child = Category::create(['name' => 'Bombas centrífugas', 'slug' => 'bombas-c-' . uniqid(), 'parent_id' => $parent->id, 'is_active' => true]);
        CategorySpecTemplate::create(['category_id' => $parent->id, 'name' => 'Alimentación', 'unit' => 'V', 'is_required' => true]);
        CategorySpecTemplate::create(['category_id' => $child->id, 'name' => 'Potencia', 'unit' => 'HP', 'is_required' => true]);
        CategorySpecTemplate::create(['category_id' => $child->id, 'name' => 'Alimentación', 'unit' => 'VCA']);   // la hija gana

        $eff = collect(CategorySpecTemplate::forCategory($child->id))->keyBy('name');
        $this->assertSame(['Alimentación', 'Potencia'], $eff->keys()->sort()->values()->all());
        $this->assertSame('VCA', $eff['Alimentación']['unit']);
        $this->assertFalse($eff['Alimentación']['required']);

        $this->actingAs($this->editor())->getJson(route('admin.products-v2.spec-templates.category', $child->id))
            ->assertOk()->assertJsonCount(2, 'own')->assertJsonCount(2, 'effective');
    }

    public function test_la_ficha_ofrece_aplicar_la_plantilla_y_avisa_obligatorias(): void
    {
        $cat = $this->makeCategory();
        CategorySpecTemplate::create(['category_id' => $cat->id, 'name' => 'Potencia', 'unit' => 'HP', 'is_required' => true]);
        $p = $this->product(['category_id' => $cat->id]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar', 'tab' => 'especificaciones']))
            ->assertOk()
            ->assertSee('Aplicar plantilla de la categoría')
            ->assertSee('obligatorios: Potencia (solo aviso)')
            ->assertSee('Administrar plantillas')
            ->assertSee('"specTemplates":[{"name":"Potencia","unit":"HP","required":true', false);

        // Obligatoria = solo aviso: guardar sin esa especificación sigue funcionando.
        $this->actingAs($admin)->postJson(route('admin.products.update', $p->id), $this->fichaPayload($p, ['spec_key' => [], 'spec_value' => []]))
            ->assertOk();
    }
}
