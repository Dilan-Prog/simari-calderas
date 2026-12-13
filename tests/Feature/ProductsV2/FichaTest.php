<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos v2 (vista SAP): ficha del producto en Ver, Editar y Crear. */
class FichaTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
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

    private function enableSap(): void
    {
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        $this->resetSettingCache();
    }

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function brand(string $name = 'Siemens'): Brand
    {
        return Brand::create(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name) . '-' . uniqid(), 'is_active' => true]);
    }

    private function fullProduct(): Products
    {
        $p = $this->makeProduct([
            'name' => 'Bomba centrífuga 20 HP', 'brand_id' => $this->brand()->id, 'cost' => 6000, 'price' => 9500,
            'model' => 'BC-20', 'short_description' => 'Bomba para caldera', 'seo_title' => 'Bomba 20 HP',
            'seo_description' => 'Bomba centrífuga industrial', 'tags' => ['bomba', 'industrial'],
            'faqs' => [['question' => '¿Incluye motor?', 'answer' => 'Sí']],
            'warranty_text' => '1 año',
        ]);
        // specifications no es asignable en masa: se guarda como lo hace ProductController (JSON en texto).
        $p->forceFill(['specifications' => json_encode([['key' => 'Potencia', 'value' => '20 HP']])])->save();

        return $p->fresh();
    }

    public function test_sin_el_ajuste_encendido_la_ficha_no_se_ve(): void
    {
        $p = $this->fullProduct();
        $res = $this->actingAs($this->admin())->get(route('admin.products-v2.show', $p->id));
        $this->assertContains($res->status(), [302, 403, 404]);
    }

    public function test_ficha_en_modo_ver(): void
    {
        $this->enableSap();
        $p = $this->fullProduct();

        $res = $this->actingAs($this->admin())->get(route('admin.products-v2.show', $p->id));

        $res->assertOk()
            ->assertSee('Bomba centrífuga 20 HP')
            ->assertSee('data-mode="ver"', false)
            ->assertSee('sapf-is-view', false)
            ->assertSee('Potencia')
            ->assertSee('¿Incluye motor?')
            ->assertSee('Existencias por almacén')
            ->assertSee('Proveedores')
            ->assertSee('products-ficha.js', false);
        // El formulario en Ver lleva igual _method=PUT (no se envía) y la versión para el 409.
        $res->assertSee('name="expected_updated_at"', false);
    }

    public function test_ficha_en_modo_editar_apunta_a_update(): void
    {
        $this->enableSap();
        $p = $this->fullProduct();

        $res = $this->actingAs($this->admin())->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar', 'tab' => 'precio']));

        $res->assertOk()
            ->assertSee('data-mode="editar"', false)
            ->assertDontSee('sapf-is-view', false)
            ->assertSee(route('admin.products.update', $p->id), false)
            ->assertSee('name="_method" value="PUT"', false)
            ->assertSee('name="weight"', false)
            ->assertSee('name="warranty_text"', false)
            ->assertSee('name="og_title"', false)
            ->assertSee('name="is_recommended"', false)
            ->assertSee('name="redirect_old_slug"', false)
            ->assertSee('name="spec_key[]"', false)
            ->assertSee('name="doc_ficha"', false);
    }

    public function test_ficha_en_modo_crear(): void
    {
        $this->enableSap();

        $res = $this->actingAs($this->admin())->get(route('admin.products-v2.create'));

        $res->assertOk()
            ->assertSee('Nuevo producto')
            ->assertSee('data-mode="crear"', false)
            ->assertSee(route('admin.products.store'), false)
            ->assertDontSee('name="_method" value="PUT"', false)
            ->assertSee('name="primary_supplier_sku"', false)
            ->assertSee('Usar SKU interno')
            ->assertSee('Guardar como borrador');
    }

    public function test_crear_desde_otro_producto_copia_datos_pero_no_nombre_ni_sku(): void
    {
        $this->enableSap();
        $src = $this->fullProduct();
        $supplier = Supplier::create(['company_name' => 'Proveedora Norte', 'status' => 'active']);
        DB::table('suppliers_products')->insert([
            'supplier_id' => $supplier->id, 'product_id' => $src->id, 'sku' => 'PN-1', 'is_primary' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $res = $this->actingAs($this->admin())->get(route('admin.products-v2.create', ['from' => $src->id]));

        $res->assertOk()
            ->assertSee('Plantilla aplicada desde')
            ->assertSee('Siemens')                 // marca copiada
            ->assertSee('Bomba para caldera')      // descripción corta copiada
            ->assertSee('Potencia')                // especificaciones copiadas
            ->assertSee('Proveedora Norte')        // proveedor principal copiado
            ->assertDontSee('value="Bomba centrífuga 20 HP"', false)
            ->assertDontSee('value="' . $src->sku . '"', false)
            ->assertDontSee('value="PN-1"', false);
    }

    public function test_revisar_slug(): void
    {
        $this->enableSap();
        $p = $this->makeProduct(['slug' => 'valvula-de-bola', 'name' => 'Válvula de bola']);
        $admin = $this->admin();

        $this->actingAs($admin)->getJson(route('admin.products-v2.slug-check', ['slug' => 'Válvula de Bola']))
            ->assertOk()
            ->assertJson(['slug' => 'valvula-de-bola', 'available' => false, 'used_by' => ['id' => $p->id]]);

        $this->actingAs($admin)->getJson(route('admin.products-v2.slug-check', ['slug' => 'valvula-de-bola', 'ignore' => $p->id]))
            ->assertOk()->assertJson(['available' => true]);

        $this->actingAs($admin)->getJson(route('admin.products-v2.slug-check', ['slug' => 'otro-slug']))
            ->assertOk()->assertJson(['available' => true, 'used_by' => null]);
    }

    /** Lo que manda products-ficha.js: los mismos nombres de campo de la vista clásica, casillas 0/1. */
    private function fichaPayload(Products $p, array $overrides = []): array
    {
        return array_merge([
            'name' => $p->name, 'sku' => $p->sku, 'slug' => $p->slug, 'model' => $p->model,
            'brand_id' => $p->brand_id, 'category_id' => $p->category_id,
            'additional_categories_present' => '1',
            'short_description' => $p->short_description, 'description' => $p->description,
            'availability' => 'available', 'lead_time_text' => '',
            'price' => '9500.00', 'cost' => '6000.00', 'currency' => 'MXN', 'price_includes_tax' => '1',
            'stock' => '5', 'stock_unit' => 'pieza',
            'seo_title' => 'Bomba 20 HP', 'seo_description' => 'Bomba centrífuga industrial', 'seo_keywords' => '',
            'tags' => json_encode(['bomba']),
            'is_active' => '1', 'publish_on_website' => '1', 'show_in_merchant_center' => '1', 'is_featured' => '0',
            'is_new' => '0', 'is_recommended' => '0', 'accepts_msi' => '0', 'is_canonical' => '1', 'redirect_old_slug' => '1',
            'spec_key' => ['Potencia', 'Voltaje'], 'spec_value' => ['20 HP', '220 V'],
            'faq_items' => [['question' => '¿Incluye motor?', 'answer' => 'Sí']],
            'warranty_text' => '2 años',
            'expected_updated_at' => $p->updated_at->toIso8601String(),
            '_method' => 'PUT',
        ], $overrides);
    }

    public function test_guardar_por_json_ida_y_vuelta(): void
    {
        $this->enableSap();
        $p = $this->fullProduct();
        $admin = $this->admin();

        $res = $this->actingAs($admin)->postJson(route('admin.products.update', $p->id), $this->fichaPayload($p, [
            'name' => 'Bomba centrífuga 25 HP', 'weight' => '12.5', 'is_recommended' => '1',
        ]));

        $res->assertOk()->assertJsonPath('ok', true)->assertJsonPath('id', $p->id);
        $this->assertStringContainsString('productos-v2/' . $p->id, (string) $res->json('redirect'));

        $fresh = $p->fresh();
        $this->assertSame('Bomba centrífuga 25 HP', $fresh->name);
        $this->assertSame('2 años', $fresh->warranty_text);
        $this->assertTrue((bool) $fresh->is_recommended);
        $this->assertFalse((bool) $fresh->is_featured);
        $specs = is_string($fresh->specifications) ? json_decode($fresh->specifications, true) : $fresh->specifications;
        $this->assertSame('220 V', $specs[1]['value']);
        if (Schema::hasColumn('products', 'weight')) {
            $this->assertEquals(12.5, (float) $fresh->weight);
        }

        // La ficha recargada muestra lo guardado.
        $this->actingAs($admin)->get(route('admin.products-v2.show', $p->id))
            ->assertOk()->assertSee('Bomba centrífuga 25 HP')->assertSee('220 V');

        // Con la versión vieja, el servidor responde 409 y no pisa el cambio.
        $stale = $this->fichaPayload($p, ['name' => 'No debe entrar', 'expected_updated_at' => $p->updated_at->copy()->subMinutes(5)->toIso8601String()]);
        $this->actingAs($admin)->postJson(route('admin.products.update', $p->id), $stale)->assertStatus(409);
        $this->assertSame('Bomba centrífuga 25 HP', $p->fresh()->name);
    }

    public function test_guardar_como_borrador_crea_inactivo(): void
    {
        $this->enableSap();
        $cat = $this->makeCategory();
        $brand = $this->brand('Grundfos');

        $res = $this->actingAs($this->admin())->postJson(route('admin.products.store'), [
            'name' => 'Válvula de prueba', 'sku' => 'VAL-' . random_int(1000, 9999), 'brand_id' => $brand->id,
            'category_id' => $cat->id, 'price' => '350', 'stock' => '0', 'is_active' => '0',
            'publish_on_website' => '1', 'show_in_merchant_center' => '1', 'availability' => 'available',
        ]);

        $res->assertOk()->assertJsonPath('ok', true);
        $this->assertFalse((bool) Products::find($res->json('id'))->is_active);
    }

    public function test_errores_de_validacion_regresan_422_con_nombres_de_campo(): void
    {
        $this->enableSap();
        $p = $this->fullProduct();

        $this->actingAs($this->admin())->postJson(route('admin.products.update', $p->id), $this->fichaPayload($p, ['name' => '', 'price' => 'abc']))
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'price']);
    }
}
