<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/**
 * Alta, edición, activación y baja desde la lupa F4 de Productos v2 (Marcas,
 * Categorías, Proveedores), con los permisos de cada módulo.
 */
class ValueHelpCrudTest extends TestCase
{
    use RefreshDatabase;
    use CreatesCatalogFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        $this->admin = $this->userWith('Administrador', []);
        Setting::set('ui.sap_products', '1');
    }

    private function userWith(string $role, array $perms): User
    {
        $r = Role::firstOrCreate(['name_role' => $role], ['name_role_es' => $role]);
        foreach ($perms as [$module, $action]) {
            $p = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $r->permissions()->syncWithoutDetaching([$p->id]);
        }

        return User::create([
            'first_name' => 'U', 'last_name' => 'Test', 'position' => $role, 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $r->id,
        ]);
    }

    private function catalogEditor(): User
    {
        return $this->userWith('Catálogo', [['products', 'view'], ['products', 'edit'], ['products', 'create'], ['products-v2', 'view']]);
    }

    // ------------------------------------------------------------ marcas

    public function test_marca_alta_edicion_activacion_y_baja(): void
    {
        $this->actingAs($this->admin);
        $id = $this->postJson(route('admin.products-v2.f4.store', 'brands'), ['name' => 'Pentair'])->assertCreated()->json('row.id');

        $list = $this->getJson(route('admin.products-v2.f4', 'brands'))->assertOk();
        $this->assertTrue($list->json('allowCreate'));
        $this->assertNotEmpty($list->json('editUrl'));
        $this->assertNotEmpty($list->json('toggleUrl'));
        $this->assertNotEmpty($list->json('deleteUrl'));

        $this->putJson(route('admin.products-v2.f4.update', ['entity' => 'brands', 'id' => $id]), ['name' => 'Pentair Water'])
            ->assertOk()->assertJsonPath('row.label', 'Pentair Water');
        $slug = Brand::find($id)->slug;
        $this->assertSame('pentair', $slug, 'El slug no cambia al renombrar desde la lupa.');

        $this->postJson(route('admin.products-v2.f4.toggle', ['entity' => 'brands', 'id' => $id]))->assertOk()->assertJsonPath('row.inactive', true);
        $this->assertFalse((bool) Brand::find($id)->is_active);
        $this->postJson(route('admin.products-v2.f4.toggle', ['entity' => 'brands', 'id' => $id]))->assertOk()->assertJsonPath('row.inactive', false);

        $this->deleteJson(route('admin.products-v2.f4.destroy', ['entity' => 'brands', 'id' => $id]))->assertOk()->assertJsonPath('deleted', true);
        $this->assertNull(Brand::find($id));
    }

    public function test_marca_en_uso_no_se_elimina(): void
    {
        $b = Brand::create(['name' => 'Grundfos', 'slug' => 'grundfos', 'is_active' => true]);
        $this->makeProduct(null, ['brand_id' => $b->id]);

        $rows = collect($this->actingAs($this->admin)->getJson(route('admin.products-v2.f4', 'brands'))->json('rows'))->keyBy('id');
        $this->assertStringContainsString('solo desactivar', $rows[$b->id]['inUse']);

        $this->deleteJson(route('admin.products-v2.f4.destroy', ['entity' => 'brands', 'id' => $b->id]))
            ->assertStatus(422)->assertJsonPath('deleted', false);
        $this->assertNotNull(Brand::find($b->id));
    }

    public function test_marca_en_producto_en_papelera_tampoco_se_elimina(): void
    {
        $b = Brand::create(['name' => 'Vieja', 'slug' => 'vieja', 'is_active' => true]);
        $this->makeProduct(null, ['brand_id' => $b->id])->delete();

        $this->actingAs($this->admin)->deleteJson(route('admin.products-v2.f4.destroy', ['entity' => 'brands', 'id' => $b->id]))->assertStatus(422);
    }

    public function test_marca_nombre_duplicado_al_editar(): void
    {
        Brand::create(['name' => 'Siemens', 'slug' => 'siemens', 'is_active' => true]);
        $b = Brand::create(['name' => 'ABB', 'slug' => 'abb', 'is_active' => true]);
        $this->actingAs($this->admin)->putJson(route('admin.products-v2.f4.update', ['entity' => 'brands', 'id' => $b->id]), ['name' => 'Siemens'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
    }

    // ------------------------------------------------------------ categorías

    public function test_categoria_alta_con_padre_y_edicion(): void
    {
        $padre = $this->makeCategory('Bombas');
        $this->actingAs($this->admin);

        $res = $this->postJson(route('admin.products-v2.f4.store', 'categories'), ['name' => 'Sumergibles', 'parent_id' => $padre->id])->assertCreated();
        $this->assertSame('Bombas › Sumergibles', $res->json('row.label'));
        $cat = Category::find($res->json('row.id'));
        $this->assertSame($padre->slug . '/sumergibles', $cat->slug);
        $this->assertTrue((bool) $cat->is_active);

        // Opciones del padre en el formulario.
        $fields = collect($this->getJson(route('admin.products-v2.f4', 'categories'))->json('createFields'))->keyBy('key');
        $this->assertNotEmpty($fields['parent_id']['options']);

        // Renombrar no cambia la URL.
        $this->putJson(route('admin.products-v2.f4.update', ['entity' => 'categories', 'id' => $cat->id]), ['name' => 'Bombas sumergibles', 'parent_id' => $padre->id])
            ->assertOk()->assertJsonPath('row.name', 'Bombas sumergibles');
        $this->assertSame($padre->slug . '/sumergibles', $cat->fresh()->slug);

        // Pasar a raíz rearma la URL.
        $this->putJson(route('admin.products-v2.f4.update', ['entity' => 'categories', 'id' => $cat->id]), ['name' => 'Bombas sumergibles', 'parent_id' => ''])
            ->assertOk()->assertJsonPath('row.parent', '—');
        $this->assertSame('sumergibles', $cat->fresh()->slug);
    }

    public function test_categoria_no_puede_colgar_de_si_misma_ni_pasar_de_3_niveles(): void
    {
        $a = $this->makeCategory('A');
        $b = $this->makeCategory('B', $a);
        $c = $this->makeCategory('C', $b);
        $this->actingAs($this->admin);

        $this->putJson(route('admin.products-v2.f4.update', ['entity' => 'categories', 'id' => $a->id]), ['name' => 'A', 'parent_id' => $c->id])
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->postJson(route('admin.products-v2.f4.store', 'categories'), ['name' => 'D', 'parent_id' => $c->id])
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');
    }

    public function test_categoria_activacion_y_baja_bloqueada_si_tiene_hijas_o_productos(): void
    {
        $padre = $this->makeCategory('Padre');
        $hija = $this->makeCategory('Hija', $padre);
        $conProductos = $this->makeCategory('Con productos');
        $this->makeProduct($conProductos);
        $adicional = $this->makeCategory('Adicional');
        $p = $this->makeProduct();
        $p->additionalCategories()->attach($adicional->id);
        $libre = $this->makeCategory('Libre');
        $this->actingAs($this->admin);

        $this->postJson(route('admin.products-v2.f4.toggle', ['entity' => 'categories', 'id' => $libre->id]))->assertOk()->assertJsonPath('row.inactive', true);

        $this->deleteJson(route('admin.products-v2.f4.destroy', ['entity' => 'categories', 'id' => $padre->id]))->assertStatus(422)
            ->assertJsonPath('message', '«Padre» tiene subcategorías: no se puede eliminar.');
        $this->deleteJson(route('admin.products-v2.f4.destroy', ['entity' => 'categories', 'id' => $conProductos->id]))->assertStatus(422);
        $this->deleteJson(route('admin.products-v2.f4.destroy', ['entity' => 'categories', 'id' => $adicional->id]))->assertStatus(422);
        $this->deleteJson(route('admin.products-v2.f4.destroy', ['entity' => 'categories', 'id' => $libre->id]))->assertOk();
        $this->assertNull(Category::find($libre->id));
        $this->assertNotNull(Category::find($hija->id));
    }

    // ------------------------------------------------------------ proveedores

    public function test_proveedor_edicion_y_activacion_sin_baja(): void
    {
        $s = Supplier::create(['company_name' => 'Hidro SA', 'status' => 'suspended']);
        $this->actingAs($this->admin);

        $list = $this->getJson(route('admin.products-v2.f4', 'suppliers'))->assertOk();
        $this->assertNull($list->json('deleteUrl'));

        $this->putJson(route('admin.products-v2.f4.update', ['entity' => 'suppliers', 'id' => $s->id]), [
            'company_name' => 'Hidro Bombas SA', 'rfc' => 'hbs010101abc', 'contact_name' => 'Ana Ruiz', 'phone' => '4421234567',
        ])->assertOk()->assertJsonPath('row.rfc', 'HBS010101ABC');
        $this->assertSame('Hidro Bombas SA', $s->fresh()->company_name);

        // Suspendido → Activo → Inactivo.
        $this->postJson(route('admin.products-v2.f4.toggle', ['entity' => 'suppliers', 'id' => $s->id]))->assertOk()->assertJsonPath('row.status', 'Activo');
        $this->postJson(route('admin.products-v2.f4.toggle', ['entity' => 'suppliers', 'id' => $s->id]))->assertOk()->assertJsonPath('row.status', 'Inactivo');

        $this->deleteJson(route('admin.products-v2.f4.destroy', ['entity' => 'suppliers', 'id' => $s->id]))->assertStatus(405);
        $this->assertNotNull(Supplier::find($s->id));
    }

    // ------------------------------------------------------------ permisos

    public function test_sin_permiso_del_modulo_403_y_sin_botones(): void
    {
        $b = Brand::create(['name' => 'Siemens', 'slug' => 'siemens', 'is_active' => true]);
        $c = $this->makeCategory('Bombas');
        $s = Supplier::create(['company_name' => 'Hidro SA', 'status' => 'active']);
        $u = $this->catalogEditor();
        $this->actingAs($u);

        $list = $this->getJson(route('admin.products-v2.f4', 'brands'))->assertOk();
        $this->assertNull($list->json('createFields'));
        $this->assertNull($list->json('editUrl'));
        $this->assertNull($list->json('deleteUrl'));
        $this->assertFalse($list->json('allowCreate'));
        $this->assertStringContainsString('permiso', $list->json('meta.locked.new'));

        $this->postJson(route('admin.products-v2.f4.store', 'brands'), ['name' => 'Nueva'])->assertForbidden();
        $this->postJson(route('admin.products-v2.f4.store', 'categories'), ['name' => 'Nueva'])->assertForbidden();
        $this->postJson(route('admin.products-v2.f4.store', 'suppliers'), ['company_name' => 'Nuevo'])->assertForbidden();
        $this->putJson(route('admin.products-v2.f4.update', ['entity' => 'brands', 'id' => $b->id]), ['name' => 'X'])->assertForbidden();
        $this->postJson(route('admin.products-v2.f4.toggle', ['entity' => 'categories', 'id' => $c->id]))->assertForbidden();
        $this->putJson(route('admin.products-v2.f4.update', ['entity' => 'suppliers', 'id' => $s->id]), ['company_name' => 'X'])->assertForbidden();
        $this->deleteJson(route('admin.products-v2.f4.destroy', ['entity' => 'brands', 'id' => $b->id]))->assertForbidden();

        // Las etiquetas solo piden permiso de productos.
        $this->postJson(route('admin.products-v2.f4.store', 'tags'), ['name' => 'Industrial'])->assertCreated();
    }

    public function test_permisos_por_accion(): void
    {
        $b = Brand::create(['name' => 'Siemens', 'slug' => 'siemens', 'is_active' => true]);
        $u = $this->userWith('Marcas', [['products', 'view'], ['products', 'edit'], ['products-v2', 'view'], ['brands', 'view'], ['brands', 'create'], ['brands', 'edit']]);
        $this->actingAs($u);

        $list = $this->getJson(route('admin.products-v2.f4', 'brands'))->assertOk();
        $this->assertTrue($list->json('allowCreate'));
        $this->assertNotEmpty($list->json('editUrl'));
        $this->assertNull($list->json('deleteUrl'));

        $this->postJson(route('admin.products-v2.f4.store', 'brands'), ['name' => 'ABB'])->assertCreated();
        $this->putJson(route('admin.products-v2.f4.update', ['entity' => 'brands', 'id' => $b->id]), ['name' => 'Siemens AG'])->assertOk();
        $this->deleteJson(route('admin.products-v2.f4.destroy', ['entity' => 'brands', 'id' => $b->id]))->assertForbidden();
    }

    public function test_listas_fijas_explican_por_que_no_se_editan(): void
    {
        $this->actingAs($this->admin);
        foreach (['availability', 'units', 'currencies'] as $entity) {
            $res = $this->getJson(route('admin.products-v2.f4', $entity))->assertOk();
            $this->assertStringContainsString('Lista fija', $res->json('meta.locked.edit'));
            $this->assertFalse($res->json('allowCreate'));
        }
        $tags = $this->getJson(route('admin.products-v2.f4', 'tags'))->assertOk();
        $this->assertStringContainsString('Sin editar ni eliminar', $tags->json('meta.locked.edit'));
        $this->assertTrue($tags->json('allowCreate'));
    }
}
