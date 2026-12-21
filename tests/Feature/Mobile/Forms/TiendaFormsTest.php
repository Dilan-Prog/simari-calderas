<?php

namespace Tests\Feature\Mobile\Forms;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Models\GalleryImage;
use App\Models\GoogleConversionUpload;
use App\Models\HomeSection;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\PaymentMethod;
use App\Models\ProductImage;
use App\Models\Products;
use App\Models\Redirect;
use App\Models\Role;
use App\Models\ServicePage;
use App\Models\ShippingRule;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\Mobile\Forms\Adapters\Tienda\TiendaAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesBadgeFixtures;
use Tests\TestCase;

/**
 * Escrituras de la app móvil — grupo «Tienda, sitio web y marketing»
 * (config/mobile_forms/tienda.php). Los adaptadores se prueban directo; las
 * reglas son las del panel (llaman a sus controladores).
 */
class TiendaFormsTest extends TestCase
{
    use CreatesBadgeFixtures;
    use RefreshDatabase;

    private User $user;

    private string $uploads;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();

        $this->uploads = storage_path('framework/testing/tienda-uploads-' . uniqid());
        File::ensureDirectoryExists($this->uploads);
        config(['uploads.base_path' => $this->uploads]);

        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->user = User::create([
            'first_name' => 'Admin', 'last_name' => 'Tienda', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'tienda-' . uniqid() . '@example.com', 'password' => 'secret-123', 'status' => 'active',
            'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->uploads);
        parent::tearDown();
    }

    private function adapter(string $module): TiendaAdapter
    {
        $def = config("mobile_forms.tienda.{$module}");
        $this->assertIsArray($def, "Falta {$module} en config/mobile_forms/tienda.php");
        $def['model'] ??= collect(config('mobile_modules'))->collapse()->get($module)['model'];

        return app($def['adapter'])->setDefinition($module, $def);
    }

    private function ctx(array $files = []): WriteContext
    {
        return WriteContext::for($this->user, ['files' => $files]);
    }

    private function brand(array $over = []): Brand
    {
        return Brand::create(array_merge(['name' => 'Marca ' . uniqid(), 'slug' => 'marca-' . uniqid(), 'is_active' => true], $over));
    }

    private function productData(array $over = []): array
    {
        return array_merge([
            'name' => 'Caldera Prueba', 'sku' => 'SKU-' . uniqid(), 'model' => 'CP-100',
            'category_id' => $this->makeCategory()->id, 'brand_id' => $this->brand()->id,
            'price' => 1500, 'cost' => 900, 'currency' => 'MXN', 'stock_unit' => 'pieza',
            'availability' => 'available', 'is_active' => true,
        ], $over);
    }

    // ── Definiciones ───────────────────────────────────────────────────────

    public function test_todos_los_modulos_son_solo_con_internet_y_sus_adaptadores_existen(): void
    {
        $defs = config('mobile_forms.tienda');
        $this->assertNotEmpty($defs);
        $read = collect(config('mobile_modules'))->collapse();

        foreach ($defs as $key => $def) {
            $this->assertTrue($def['online_only'] ?? false, "{$key} debe ser online_only");
            $this->assertTrue(class_exists($def['adapter']), "{$key}: adaptador inexistente");
            $this->assertTrue($read->has($key), "{$key} no existe en config/mobile_modules");
            foreach (['create', 'update', 'delete'] as $op) {
                if (isset($def[$op])) {
                    $this->assertSame('online', $def[$op]['offline'], "{$key}.{$op}");
                }
            }
            foreach ($def['actions'] ?? [] as $name => $action) {
                $this->assertSame('online', $action['offline'], "{$key}.actions.{$name}");
            }
        }

        foreach (['blog', 'seo', 'carriers', 'email-marketing', 'ad-tracking'] as $absent) {
            $this->assertArrayNotHasKey($absent, $defs);
        }
    }

    // ── Productos ──────────────────────────────────────────────────────────

    public function test_producto_alta_guarda_campos_fuera_de_fillable_y_adicionales(): void
    {
        $extra = $this->makeCategory(['name' => 'Ofertas']);
        $data = $this->productData([
            'availability' => 'on_order', 'lead_time_text' => '3 a 5 semanas', 'warranty_text' => '1 año',
            'additional_category_ids' => [$extra->id],
            'tags' => ['caldera', 'gas'],
            'specifications' => [['key' => 'Potencia', 'value' => '50 HP']],
            'faqs' => [['question' => '¿Incluye instalación?', 'answer' => 'No.'], ['question' => 'incompleta', 'answer' => '']],
            'is_featured' => true, 'reorder_point' => 3, 'compare_price' => 1800,
        ]);

        $p = $this->adapter('products')->create($data, $this->ctx());

        $this->assertSame('on_order', $p->availability);
        $this->assertSame('3 a 5 semanas', $p->lead_time_text);
        $this->assertSame('1 año', $p->warranty_text);
        $this->assertSame('900.00', $p->cost);
        $this->assertSame(['caldera', 'gas'], $p->tags);
        $this->assertSame([['key' => 'Potencia', 'value' => '50 HP']], json_decode($p->specifications, true));
        $this->assertCount(1, $p->faqs);
        $this->assertSame('caldera-prueba', $p->slug);
        $this->assertTrue($p->is_featured);
        $this->assertSame([$extra->id], $p->additionalCategories()->pluck('product_categories.id')->all());
    }

    public function test_producto_values_nunca_devuelve_costo(): void
    {
        $p = $this->adapter('products')->create($this->productData(), $this->ctx());
        $values = $this->adapter('products')->values($p);

        $this->assertArrayNotHasKey('cost', $values);
        $this->assertSame((float) 1500, $values['price']);
        $this->assertSame([], $values['images']);
    }

    public function test_producto_edicion_conserva_lo_no_enviado_limpia_lead_time_y_redirige_slug(): void
    {
        $adapter = $this->adapter('products');
        $p = $adapter->create($this->productData([
            'availability' => 'on_order', 'lead_time_text' => '2 semanas',
            'faqs' => [['question' => 'P', 'answer' => 'R']], 'specifications' => [['key' => 'A', 'value' => 'B']],
        ]), $this->ctx());
        $p->forceFill(['og_title' => 'OG propio', 'stock' => 7])->saveQuietly();
        $oldSlug = $p->slug;

        $p = $adapter->update($p, ['price' => 2000, 'cost' => '', 'availability' => 'available', 'slug' => 'caldera-nueva'], $this->ctx());

        $this->assertSame('2000.00', $p->price);
        $this->assertSame('900.00', $p->cost, 'costo vacío = conservar');
        $this->assertNull($p->lead_time_text, 'lead_time_text solo con sobre pedido');
        $this->assertSame('OG propio', $p->og_title);
        $this->assertSame(7, (int) $p->stock);
        $this->assertCount(1, $p->faqs);
        $this->assertSame([['key' => 'A', 'value' => 'B']], json_decode($p->specifications, true));
        $this->assertSame('caldera-nueva', $p->slug);
        $this->assertTrue(Redirect::where('old_path', '/producto/' . $oldSlug)->where('new_path', '/producto/caldera-nueva')->exists());
    }

    public function test_producto_validacion_del_panel(): void
    {
        $this->expectException(ValidationException::class);
        $this->adapter('products')->create($this->productData(['category_id' => null]), $this->ctx());
    }

    public function test_producto_borrado_bloqueado_por_lista_de_materiales_y_borrado_normal(): void
    {
        $adapter = $this->adapter('products');
        $component = $adapter->create($this->productData(), $this->ctx());
        $parent = $adapter->create($this->productData(['name' => 'Ensamble']), $this->ctx());
        $bomId = DB::table('boms')->insertGetId(['product_id' => $parent->id, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bom_lines')->insert(['bom_id' => $bomId, 'component_product_id' => $component->id, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);

        try {
            $adapter->delete($component, $this->ctx());
            $this->fail('Debió bloquear el borrado');
        } catch (DomainException $e) {
            $this->assertStringContainsString('renglones de listas de materiales', $e->getMessage());
        }
        $this->assertNotNull($component->fresh());

        $free = $adapter->create($this->productData(['name' => 'Libre']), $this->ctx());
        $adapter->delete($free, $this->ctx());
        $this->assertNull(Products::find($free->id));
    }

    public function test_producto_acciones_agregar_y_borrar_foto(): void
    {
        $adapter = $this->adapter('products');
        $p = $adapter->create($this->productData(), $this->ctx(['images' => [UploadedFile::fake()->image('a.jpg', 200, 200)]]));
        $this->assertSame(1, $p->images()->count());

        $p = $adapter->action('add_photos', $p, [], $this->ctx(['images' => [UploadedFile::fake()->image('b.png', 200, 200)]]));
        $this->assertSame(2, $p->images()->count());

        $first = $p->images()->first();
        $p = $adapter->action('delete_photo', $p, ['image_id' => $first->id], $this->ctx());
        $this->assertSame(1, $p->images()->count());
        $this->assertNull(ProductImage::find($first->id));
        $this->assertSame('900.00', $p->cost);

        $this->expectException(DomainException::class);
        $adapter->action('delete_photo', $p, ['image_id' => 999999], $this->ctx());
    }

    // ── Categorías ─────────────────────────────────────────────────────────

    public function test_categoria_alta_edicion_y_borrados_bloqueados(): void
    {
        $adapter = $this->adapter('categories');
        $parent = $adapter->create(['name' => 'Calderas', 'faqs' => [['question' => 'P', 'answer' => 'R']]], $this->ctx());
        $this->assertSame('calderas', $parent->slug);

        $child = $adapter->create(['name' => 'De paso', 'slug' => 'de-paso', 'parent_id' => $parent->id], $this->ctx());
        $this->assertSame('calderas/de-paso', $child->slug);

        $parent->forceFill(['image_url' => 'uploads/cat.jpg'])->saveQuietly();
        $parent = $adapter->update($parent, ['name' => 'Calderas industriales', 'slug' => 'calderas-ind'], $this->ctx());
        $this->assertSame('calderas-ind', $parent->slug);
        $this->assertSame('uploads/cat.jpg', $parent->getRawOriginal('image_url'), 'la imagen se conserva');
        $this->assertCount(1, $parent->faqs, 'las FAQ se conservan');
        $this->assertTrue(Redirect::where('old_path', '/catalogo/calderas')->exists());

        try {
            $adapter->delete($parent, $this->ctx());
            $this->fail('Con subcategorías no se borra');
        } catch (DomainException $e) {
            $this->assertStringContainsString('subcategorías', $e->getMessage());
        }

        $this->makeProduct(['category_id' => $child->id]);
        try {
            $adapter->delete($child, $this->ctx());
            $this->fail('Con productos principales no se borra');
        } catch (DomainException $e) {
            $this->assertStringContainsString('categoría principal', $e->getMessage());
        }

        $this->expectException(ValidationException::class);
        $adapter->update($parent, ['parent_id' => $child->id], $this->ctx()); // ciclo
    }

    // ── Marcas ─────────────────────────────────────────────────────────────

    public function test_marca_alta_edicion_y_borrado_bloqueado_con_productos(): void
    {
        $adapter = $this->adapter('brands');
        $brand = $adapter->create(['name' => 'Masstercal', 'redirect_url' => '/catalogo/calderas'], $this->ctx());
        $this->assertSame('masstercal', $brand->slug);

        $brand->forceFill(['logo_url' => 'uploads/logo.png', 'logo_alt' => 'Logo'])->saveQuietly();
        $brand = $adapter->update($brand, ['is_active' => false], $this->ctx());
        $this->assertFalse($brand->is_active);
        $this->assertSame('uploads/logo.png', $brand->getRawOriginal('logo_url'));
        $this->assertSame('Logo', $brand->logo_alt);

        try {
            $adapter->update($brand, ['redirect_url' => 'javascript:alert(1)'], $this->ctx());
            $this->fail('URL peligrosa aceptada');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('redirect_url', $e->errors());
        }

        $this->makeProduct(['brand_id' => $brand->id]);
        $this->expectException(DomainException::class);
        $adapter->delete($brand, $this->ctx());
    }

    // ── Reglas de envío ────────────────────────────────────────────────────

    public function test_regla_de_envio_alta_unica_por_marca_edicion_y_borrado(): void
    {
        $adapter = $this->adapter('shipping-rules');
        $brand = $this->brand();
        $rule = $adapter->create(['scope_type' => 'brand', 'brand_id' => $brand->id, 'shipping_cost' => 500, 'category_id' => 99], $this->ctx());
        $this->assertNull($rule->category_id);

        try {
            $adapter->create(['scope_type' => 'brand', 'brand_id' => $brand->id], $this->ctx());
            $this->fail('Dos reglas para la misma marca');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('brand_id', $e->errors());
        }

        $rule = $adapter->update($rule, ['quote_separately' => true], $this->ctx());
        $this->assertTrue((bool) $rule->quote_separately);
        $this->assertSame('500.00', (string) $rule->shipping_cost);

        $adapter->delete($rule, $this->ctx());
        $this->assertNull(ShippingRule::find($rule->id));
    }

    // ── Menú ───────────────────────────────────────────────────────────────

    public function test_menu_alta_con_elementos_edicion_que_reemplaza_y_borrado(): void
    {
        $adapter = $this->adapter('menu');
        $cat = $this->makeCategory();
        $menu = $adapter->create([
            'name' => 'Principal', 'location' => 'header-main',
            'items' => [
                ['title' => 'Calderas', 'link_type' => 'category', 'category_id' => $cat->id],
                ['title' => 'Privacidad', 'link_type' => 'static_page', 'static_page_route' => 'privacy-notice'],
            ],
        ], $this->ctx());

        $items = $menu->items()->orderBy('sort_order')->get();
        $this->assertCount(2, $items);
        $this->assertSame($cat->id, (int) $items[0]->linked_entity_id);
        $this->assertSame('privacy-notice', $items[1]->url);

        $values = $adapter->values($menu);
        $first = $values['items'][0];
        $menu = $adapter->update($menu, ['items' => [
            array_merge($first, ['title' => 'Calderas y boilers']),
            ['title' => 'Externo', 'link_type' => 'custom_url', 'url' => 'https://example.com', 'parent_id' => $first['id']],
        ]], $this->ctx());

        $this->assertSame(2, $menu->items()->count());
        $this->assertSame('Calderas y boilers', MenuItem::find($first['id'])->title);
        $this->assertSame($first['id'], (int) MenuItem::where('title', 'Externo')->value('parent_id'));

        try {
            $adapter->update($menu, ['items' => [['title' => 'Sin destino', 'link_type' => 'category']]], $this->ctx());
            $this->fail('Falta el destino');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.linked_entity_id', $e->errors());
        }

        $adapter->delete($menu, $this->ctx());
        $this->assertNull(Menu::find($menu->id));
        $this->assertSame(0, MenuItem::where('menu_id', $menu->id)->count());
    }

    // ── Colecciones ────────────────────────────────────────────────────────

    public function test_coleccion_manual_y_automatica_con_reglas(): void
    {
        $adapter = $this->adapter('collections');
        $a = $this->makeProduct();
        $b = $this->makeProduct();
        $col = $adapter->create(['name' => 'Ofertas', 'type' => 'manual', 'manual_product_ids' => [$b->id, $a->id],
                                 'faqs' => [['question' => 'P', 'answer' => 'R']]], $this->ctx());
        $this->assertSame('ofertas', $col->slug);
        $this->assertSame([$b->id, $a->id], $adapter->values($col)['manual_product_ids']);

        $col->forceFill(['og_image_url' => 'uploads/og.jpg'])->saveQuietly();
        $col = $adapter->update($col, ['manual_product_ids' => [$a->id], 'description' => 'Nueva'], $this->ctx());
        $this->assertSame([$a->id], $adapter->values($col)['manual_product_ids']);
        $this->assertSame('uploads/og.jpg', $col->og_image_url, 'se conserva lo que la app no edita');
        $this->assertCount(1, $col->faqs);

        $brand = $this->brand();
        $col = $adapter->update($col, ['type' => 'automatic', 'match_type' => 'any', 'rules' => [
            ['field' => 'brand_id', 'brand_id' => $brand->id],
            ['field' => 'price', 'operator' => 'greater_than', 'value' => '1000'],
        ]], $this->ctx());
        $this->assertSame('automatic', $col->type);
        $rules = $col->rules()->orderBy('id')->get();
        $this->assertSame((string) $brand->id, (string) $rules[0]->value);
        $this->assertSame('greater_than', $rules[1]->operator);

        // Editar la información general no borra las reglas.
        $col = $adapter->update($col, ['name' => 'Ofertas 2'], $this->ctx());
        $this->assertSame(2, $col->rules()->count());
        $this->assertSame('any', $col->match_type);

        // match_type vacío (campo oculto / default del formulario) conserva el guardado.
        $col = $adapter->update($col, ['name' => 'Ofertas 3', 'match_type' => null], $this->ctx());
        $this->assertSame('any', $col->match_type);
        $this->assertSame(2, $col->rules()->count());

        try {
            $adapter->update($col, ['rules' => [['field' => 'cost', 'value' => '1']]], $this->ctx());
            $this->fail('Campo de regla inválido aceptado');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        $adapter->delete($col, $this->ctx());
        $this->assertNull(Collection::find($col->id));
    }

    // ── Páginas de servicio ────────────────────────────────────────────────

    public function test_pagina_de_servicio_alta_edicion_galeria_y_un_solo_hub(): void
    {
        $adapter = $this->adapter('service-pages');
        $cat = $adapter->create(['name' => 'Mantenimiento', 'page_type' => 'category', 'is_active' => true], $this->ctx());
        $this->assertSame('mantenimiento', $cat->slug);
        $this->assertTrue($cat->is_active);

        $svc = $adapter->create(['name' => 'Limpieza de caldera', 'page_type' => 'service', 'parent_id' => $cat->id,
                                 'price' => 2500, 'faqs' => [['question' => 'P', 'answer' => 'R']]], $this->ctx());
        $this->assertSame($cat->id, (int) $svc->parent_id);
        $svc->forceFill(['rating_total_rated' => 40, 'canonical_url' => 'https://example.com/x'])->saveQuietly();

        $svc = $adapter->update($svc, ['short_description' => 'Servicio anual'], $this->ctx());
        $this->assertSame('Servicio anual', $svc->short_description);
        $this->assertSame(40, (int) $svc->rating_total_rated, 'estadísticas conservadas');
        $this->assertSame('https://example.com/x', $svc->canonical_url, 'canónica conservada');
        $this->assertCount(1, $svc->faqs);

        $svc = $adapter->action('add_image', $svc, ['alt_text' => 'Caldera'], $this->ctx(['photo' => UploadedFile::fake()->image('c.jpg', 200, 200)]));
        $images = $svc->images()->get();
        $this->assertCount(1, $images);
        $this->assertSame($images[0]->image_url, $svc->getRawOriginal('cover_image_url'));
        $this->assertSame(1, GalleryImage::count(), 'la foto queda registrada en la Galería');

        $svc = $adapter->action('remove_image', $svc, ['image_id' => $images[0]->id], $this->ctx());
        $this->assertSame(0, $svc->images()->count());

        $adapter->create(['name' => 'Servicios', 'page_type' => 'hub'], $this->ctx());
        try {
            $adapter->create(['name' => 'Otro hub', 'page_type' => 'hub'], $this->ctx());
            $this->fail('Dos hubs');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('page_type', $e->errors());
        }

        $adapter->delete($cat, $this->ctx());
        $this->assertNull(ServicePage::find($cat->id));
        $this->assertNull($svc->fresh()->parent_id);
        $this->assertNotEmpty($adapter->warnings());
    }

    // ── Galería ────────────────────────────────────────────────────────────

    public function test_galeria_subir_y_borrar_solo_si_no_se_usa(): void
    {
        $adapter = $this->adapter('gallery');
        $img = $adapter->create([], $this->ctx(['files' => [UploadedFile::fake()->image('g.jpg', 200, 200)]]));
        $this->assertSame($this->user->id, (int) $img->uploaded_by);
        $path = $img->getRawOriginal('path');
        $this->assertFileExists($this->uploads . '/' . $path);

        $brand = $this->brand();
        $brand->forceFill(['logo_url' => $path])->saveQuietly();
        try {
            $adapter->delete($img, $this->ctx());
            $this->fail('Imagen en uso borrada');
        } catch (DomainException $e) {
            $this->assertStringContainsString('se usa', $e->getMessage());
        }
        $this->assertNotNull($img->fresh());

        $brand->forceFill(['logo_url' => null])->saveQuietly();
        $adapter->delete($img, $this->ctx());
        $this->assertNull(GalleryImage::find($img->id));
    }

    // ── Inicio — secciones ─────────────────────────────────────────────────

    public function test_secciones_activar_desactivar_y_orden(): void
    {
        $adapter = $this->adapter('home-sections');
        $make = fn (int $order) => HomeSection::create(['type' => 'banner', 'page' => 'home', 'zone' => 'stack',
            'title' => "S{$order}", 'config' => ['image_url' => 'x.jpg', 'keep' => 'yes'], 'sort_order' => $order, 'is_active' => true]);
        $s1 = $make(0);
        $s2 = $make(1);

        $s1 = $adapter->action('deactivate', $s1, [], $this->ctx());
        $this->assertFalse((bool) $s1->is_active);
        $this->assertSame('yes', $s1->config['keep'], 'el contenido no se toca');
        $this->assertTrue($adapter->actionEnabled('activate', $s1));

        $this->assertFalse($adapter->actionEnabled('move_up', $s1));
        $adapter->action('move_down', $s1, [], $this->ctx());
        $this->assertSame(1, (int) $s1->fresh()->sort_order);
        $this->assertSame(0, (int) $s2->fresh()->sort_order);

        $this->expectException(DomainException::class);
        $adapter->action('move_down', $s1->fresh(), [], $this->ctx());
    }

    // ── Métodos de pago ────────────────────────────────────────────────────

    public function test_metodo_de_pago_edicion_reglas_bancarias_y_desactivar_mercado_pago(): void
    {
        $adapter = $this->adapter('payment-methods');
        $transfer = PaymentMethod::create(['type' => 'transferencia', 'name' => 'Transferencia', 'is_active' => true,
            'bank_name' => 'BBVA', 'clabe' => '012345678901234567', 'details' => ['moneda' => 'MXN', 'swift_aba' => null]]);

        $transfer = $adapter->update($transfer, ['beneficiary_name' => 'Equiterm SA', 'detail_moneda' => 'USD'], $this->ctx());
        $this->assertSame('Equiterm SA', $transfer->beneficiary_name);
        $this->assertSame('USD', $transfer->details['moneda']);
        $this->assertTrue($transfer->is_active);

        try {
            $adapter->update($transfer, ['bank_name' => null, 'clabe' => null, 'account_number' => null], $this->ctx());
            $this->fail('Transferencia sin datos bancarios');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('clabe', $e->errors());
        }

        $mp = PaymentMethod::create(['type' => 'pasarela', 'name' => 'Tarjeta', 'is_active' => true,
            'details' => ['processor' => 'mercadopago', 'llave_publica' => 'APP_USR-pub', 'msi' => ['3', '6']]]);
        $values = $adapter->values($mp);
        $this->assertTrue($values['is_mercadopago']);
        $this->assertArrayNotHasKey('detail_llave_publica', $values);

        $mp = $adapter->update($mp, ['name' => 'Tarjeta de crédito', 'is_active' => false], $this->ctx());
        $this->assertTrue($mp->is_active, 'is_active solo cambia con las acciones');
        $this->assertSame('APP_USR-pub', $mp->details['llave_publica'], 'la llave pública se conserva');

        $mp = $adapter->action('deactivate', $mp, [], $this->ctx());
        $this->assertFalse($mp->is_active);
        $this->assertStringContainsString('Mercado Pago', implode(' ', $adapter->warnings()));
        $this->assertSame('mercadopago', $mp->details['processor']);
    }

    // ── Conversiones a Google ──────────────────────────────────────────────

    public function test_conversion_reintentar_solo_pendiente_o_fallida(): void
    {
        Queue::fake();
        $adapter = $this->adapter('google-conversions');
        $up = GoogleConversionUpload::create([
            'action' => 'cotizado', 'operation' => 'upload', 'order_id' => 'deal-1-cotizado', 'identifier_type' => 'user_data',
            'user_data' => ['email_sha256' => 'aa'], 'conversion_date_time' => now(), 'status' => 'fallida', 'attempts' => 5,
        ]);

        $this->assertTrue($adapter->actionEnabled('retry', $up));
        $up = $adapter->action('retry', $up, [], $this->ctx());
        $this->assertSame('pendiente', $up->status);
        $this->assertSame(0, $up->attempts);

        $up->update(['status' => 'enviada']);
        $this->assertFalse($adapter->actionEnabled('retry', $up));
        $this->expectException(DomainException::class);
        $adapter->action('retry', $up, [], $this->ctx());
    }

    // ── HTTP (motor) ───────────────────────────────────────────────────────

    private function staffWith(array $permissions): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Catalogo'], ['name_role_es' => 'Catálogo']);
        foreach ($permissions as [$module, $action]) {
            $perm = \App\Models\Permission::firstOrCreate(
                ['code' => "$module.$action"],
                ['name' => "$module $action", 'module' => $module, 'action' => $action]
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Staff', 'last_name' => 'Catalogo', 'position' => 'Catalogo', 'phone' => '5555555555',
            'email' => 'cat-' . uniqid() . '@example.com', 'password' => 'secret-123', 'status' => 'active',
            'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    private function h(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer ' . $user->createToken('t', ['mobile'])->plainTextToken,
                'Idempotency-Key' => 'k-' . uniqid('', true), 'Accept' => 'application/json'];
    }

    public function test_http_producto_alta_multipart_edicion_y_borrado_bloqueado(): void
    {
        $user = $this->staffWith([['products', 'view'], ['products', 'create'], ['products', 'edit'], ['products', 'delete']]);
        $data = $this->productData();

        $res = $this->post('/api/mobile/v1/modulos/products', [
            'payload' => json_encode(['data' => $data]),
            'files'   => ['images' => [UploadedFile::fake()->image('a.jpg', 100, 100)]],
        ], $this->h($user))->assertCreated();
        $id = $res->json('data.id');
        $p = Products::findOrFail($id);
        $this->assertSame(1, $p->images()->count());

        $values = $this->getJson("/api/mobile/v1/modulos/products/{$id}/valores", $this->h($user))->assertOk();
        $this->assertArrayNotHasKey('cost', $values->json('values'));

        $this->putJson("/api/mobile/v1/modulos/products/{$id}", ['data' => ['price' => 1999], 'base_version' => $values->json('version')], $this->h($user))
            ->assertOk();
        $this->assertSame('1999.00', $p->fresh()->price);
        $this->assertSame('900.00', $p->fresh()->cost);

        DB::table('production_orders')->insert(['number' => 'PRD-2026-0001', 'product_id' => $id, 'status' => 'borrador',
            'created_at' => now(), 'updated_at' => now()]);
        $this->deleteJson("/api/mobile/v1/modulos/products/{$id}", [], $this->h($user))
            ->assertStatus(422)->assertJsonFragment(['message' => "No se puede eliminar \"{$p->name}\" porque tiene órdenes de producción asociados."]);
        $this->assertNotNull(Products::find($id));
    }

    public function test_http_accion_de_seccion_y_metodo_de_pago(): void
    {
        $user = $this->staffWith([['home-sections', 'view'], ['home-sections', 'edit'], ['payment-methods', 'view'], ['payment-methods', 'edit']]);
        $s = HomeSection::create(['type' => 'banner', 'page' => 'home', 'zone' => 'stack', 'title' => 'S', 'config' => [], 'sort_order' => 0, 'is_active' => true]);

        $this->postJson("/api/mobile/v1/modulos/home-sections/{$s->id}/acciones/deactivate", ['data' => []], $this->h($user))->assertOk();
        $this->assertFalse((bool) $s->fresh()->is_active);

        $mp = PaymentMethod::create(['type' => 'pasarela', 'name' => 'Tarjeta', 'is_active' => true, 'details' => ['processor' => 'mercadopago']]);
        $res = $this->postJson("/api/mobile/v1/modulos/payment-methods/{$mp->id}/acciones/deactivate", ['data' => []], $this->h($user))->assertOk();
        $this->assertNotEmpty($res->json('warnings'));
        $this->assertFalse($mp->fresh()->is_active);

        // Sin alta ni borrado de métodos de pago desde la app.
        $this->deleteJson("/api/mobile/v1/modulos/payment-methods/{$mp->id}", [], $this->h($user))->assertStatus(404);
    }

    // ── WhatsApp ───────────────────────────────────────────────────────────

    public function test_whatsapp_reconectar_qr_sin_devolver_qr_y_probar_conexion(): void
    {
        config(['services.whatsapp_qr.url' => 'http://qr.test', 'services.whatsapp_qr.secret' => 's']);
        Http::fake([
            'qr.test/sessions/*/start' => Http::response(['status' => 'qr_pending', 'qr' => 'RAW-QR'], 200),
            'qr.test/health' => Http::response(['ok' => true, 'auth' => true], 200),
            'qr.test/sessions/*/status' => Http::response(['status' => 'connected'], 200),
        ]);
        $adapter = $this->adapter('whatsapp');
        $qr = WhatsappAccount::create(['name' => 'QR', 'phone_number' => '', 'provider' => 'baileys_qr',
            'connection_type' => 'baileys_qr', 'session_status' => 'disconnected', 'is_active' => true]);
        $conv = WhatsappConversation::create(['account_id' => $qr->id, 'contact_phone' => '5215512345678',
            'status' => 'open', 'started_at' => now(), 'unread_count' => 0]);

        $this->assertTrue($adapter->actionEnabled('reconnect', $conv));
        $adapter->action('reconnect', $conv, [], $this->ctx());
        $warnings = implode(' ', $adapter->warnings());
        $this->assertStringContainsString('panel web', $warnings);
        $this->assertStringNotContainsString('RAW-QR', $warnings);

        $adapter->action('test_connection', $conv, [], $this->ctx());
        $this->assertStringContainsString('Conexión correcta', implode(' ', $adapter->warnings()));

        $meta = WhatsappAccount::create(['name' => 'Meta', 'phone_number' => '+5255', 'provider' => 'meta_cloud_api',
            'connection_type' => 'meta_cloud_api', 'is_active' => true]);
        $conv2 = WhatsappConversation::create(['account_id' => $meta->id, 'contact_phone' => '5215500000000',
            'status' => 'open', 'started_at' => now(), 'unread_count' => 0]);
        $this->assertFalse($adapter->actionEnabled('reconnect', $conv2));
        $this->expectException(DomainException::class);
        $adapter->action('reconnect', $conv2, [], $this->ctx());
    }
}
