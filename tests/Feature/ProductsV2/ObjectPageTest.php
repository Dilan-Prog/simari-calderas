<?php

namespace Tests\Feature\ProductsV2;

use App\Http\Controllers\Backend\ProductsV2\FichaController;
use App\Models\HomeSection;
use App\Models\ProductDocument;
use App\Models\ProductImage;
use App\Models\ProductSectionAssignment;
use App\Models\Products;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Models\WarehouseProductStock;
use App\Services\Products\ProductObjectPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos v2: producto en modo ver (página de objeto SAP, tablero 15) — servicio ProductObjectPage y ruta. */
class ObjectPageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;
    use Ficha6Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
    }

    private function viewReady(): void
    {
        if (!view()->exists(FichaController::OBJECT_PAGE_VIEW)) {
            $this->markTestSkipped('La vista ' . FichaController::OBJECT_PAGE_VIEW . ' aún no existe (la escribe VER-UI).');
        }
    }

    private function row(array $rows, string $label): array
    {
        foreach ($rows as $r) {
            if ($r['l'] === $label) {
                return $r;
            }
        }
        $this->fail('No hay fila «' . $label . '»');
    }

    private function tile(array $page, string $label): array
    {
        foreach ($page['tiles'] as $t) {
            if ($t['l'] === $label) {
                return $t;
            }
        }
        $this->fail('No hay mosaico «' . $label . '»');
    }

    /** Producto con todo lo que tiene fuente real. */
    private function fullProduct(): Products
    {
        $p = $this->product([
            'sku' => 'CAL-0001', 'model' => 'BC-20', 'stock_unit' => 'pieza', 'currency' => 'MXN',
            'price' => 9500, 'compare_price' => 11000, 'price_includes_tax' => true, 'cost' => 6000,
            'short_description' => 'Bomba para caldera', 'description' => '<p>Bomba centrífuga de alta eficiencia.</p>',
            'seo_title' => 'Bomba 20 HP', 'seo_description' => 'Bomba centrífuga industrial',
            'tags' => ['bomba', 'industrial'], 'reorder_point' => 2, 'weight' => 35.5,
            'shipping_cost' => 450, 'free_shipping_threshold' => 20000,
            'is_featured' => true, 'is_new' => false, 'accepts_msi' => true, 'show_in_merchant_center' => true,
        ]);
        $p->forceFill([
            'availability' => 'on_order', 'lead_time_text' => '3 a 5 días hábiles',
            'specifications' => json_encode([['key' => 'Potencia', 'value' => '20 HP'], ['key' => 'Voltaje', 'value' => '']]),
        ])->save();

        $sup = Supplier::create([
            'company_name' => 'Proveedora Norte', 'status' => 'active', 'rfc' => 'PNO010101AAA',
            'contact_name' => 'Luis Pérez', 'phone' => '8112345678',
        ]);
        $p->suppliers()->attach($sup->id, ['sku' => 'PN-778', 'cost' => 5800, 'lead_time_days' => 7, 'is_primary' => true]);

        $qro = Warehouse::create(['name' => 'Querétaro', 'is_active' => true]);
        $mty = Warehouse::create(['name' => 'Monterrey', 'is_active' => true]);
        WarehouseProductStock::create(['warehouse_id' => $qro->id, 'product_id' => $p->id, 'quantity' => 8]);
        WarehouseProductStock::create(['warehouse_id' => $mty->id, 'product_id' => $p->id, 'quantity' => 4]);
        if (Schema::hasTable('stock_reservations')) {
            DB::table('stock_reservations')->insert(['product_id' => $p->id, 'warehouse_id' => $qro->id, 'quantity' => 3, 'status' => 'activa', 'created_at' => now(), 'updated_at' => now()]);
        }

        ProductImage::create(['product_id' => $p->id, 'image_url' => 'https://cdn.example.test/img/bomba-frente.jpg', 'alt_text' => 'Bomba vista frontal', 'sort_order' => 0]);
        ProductImage::create(['product_id' => $p->id, 'image_url' => 'https://cdn.example.test/img/bomba-lado.jpg', 'sort_order' => 1]);
        ProductDocument::create(['product_id' => $p->id, 'type' => 'ficha', 'path' => 'docs/ficha-bomba.pdf', 'original_name' => 'ficha-bomba.pdf', 'created_at' => now()]);

        $tpl = HomeSection::create(['type' => 'faq', 'page' => HomeSection::PAGE_PRODUCT_TEMPLATE, 'zone' => HomeSection::ZONE_STACK, 'name' => 'Preguntas frecuentes', 'sort_order' => 1, 'is_active' => true]);
        $own = HomeSection::create(['type' => 'text', 'page' => HomeSection::PAGE_PRODUCT_CUSTOM, 'zone' => HomeSection::ZONE_SIDEBAR, 'name' => 'Envío y entrega', 'sort_order' => 1, 'is_active' => true]);
        ProductSectionAssignment::create(['product_id' => $p->id, 'home_section_id' => $tpl->id, 'sort_order' => 1, 'is_visible' => true]);
        ProductSectionAssignment::create(['product_id' => $p->id, 'home_section_id' => $own->id, 'sort_order' => 2, 'is_visible' => false]);

        $col = $this->makeCollection(['name' => 'Calderas industriales']);
        DB::table('collection_products')->insert(['collection_id' => $col->id, 'product_id' => $p->id, 'sort_order' => 1]);

        return $p->fresh();
    }

    private function bareProduct(): Products
    {
        $p = Products::create([
            'category_id' => $this->makeCategory()->id, 'name' => 'Producto sin datos', 'slug' => 'vacio-' . uniqid(), 'sku' => 'VAC-1', 'price' => 0, 'stock' => 0,
            'is_active' => false, 'publish_on_website' => false,
        ]);

        return $p->fresh();
    }

    // ------------------------------------------------------------------ servicio

    public function test_el_servicio_arma_el_contrato_con_datos_reales(): void
    {
        $this->actingAs($this->admin());
        $p = $this->fullProduct();

        $page = ProductObjectPage::build($p, ['canSeeCosts' => true, 'ivaRate' => 16.0, 'gateway' => ['name' => 'MP', 'percent' => 3.49, 'fixed' => 4.0]]);

        foreach (['header', 'tiles', 'tabs', 'statePill', 'info', 'images', 'price', 'org', 'specs', 'blocks', 'log', 'perm', 'gaps'] as $k) {
            $this->assertArrayHasKey($k, $page);
        }

        // Encabezado y pestañas
        $this->assertSame('CAL-0001', $page['header']['sku']);
        $this->assertStringContainsString('modo=editar', $page['header']['editUrl']);
        $this->assertStringContainsString('/producto/' . $p->slug, $page['header']['storeUrl']);
        $this->assertSame('bomba-frente.jpg', $page['header']['cover']['file']);
        $this->assertSame(['informacion', 'imagenes', 'precio', 'organizacion', 'especificaciones', 'bloques', 'registro'], array_column($page['tabs'], 'key'));
        $tabs = array_column($page['tabs'], 'count', 'key');
        $this->assertSame('2', $tabs['imagenes']);
        $this->assertSame('1', $tabs['especificaciones']);
        $this->assertCount(6, $page['tiles']);

        // Mosaicos: precio, costo, margen (9,500 con IVA → 8,189.66 sin IVA; costo 6,000 → 26.7 % = medio)
        $this->assertSame('$9,500.00', $this->tile($page, 'Precio')['v']);
        $this->assertSame('$6,000.00', $this->tile($page, 'Costo')['v']);
        $this->assertStringContainsString('proveedor $5,800.00', $this->tile($page, 'Costo')['s']);
        $mg = $this->tile($page, 'Margen');
        $this->assertSame('26.7 %', $mg['v']);
        $this->assertSame('warn', $mg['tone']);
        $this->assertStringStartsWith('Margen medio', $mg['s']);
        $this->assertSame('12 piezas', $this->tile($page, 'Existencia total')['v']);
        $this->assertSame('Sobre pedido', $this->tile($page, 'Disponibilidad')['v']);
        $this->assertSame('Entrega 3 a 5 días hábiles', $this->tile($page, 'Disponibilidad')['s']);
        $this->assertSame('Activo', $this->tile($page, 'Estado')['v']);

        // Información básica + proveedor principal
        $this->assertSame('Bomba centrífuga 20 HP', $this->row($page['info']['gen'], 'Nombre')['v']);
        $this->assertSame('Siemens', $this->row($page['info']['gen'], 'Marca')['v']);
        $this->assertSame('PN-778', $this->row($page['info']['gen'], 'SKU del proveedor')['v']);
        $this->assertSame('Pieza', $this->row($page['info']['gen'], 'Unidad de medida')['v']);
        $this->assertNotEmpty($this->row($page['info']['gen'], 'Categoría principal')['chips']);
        $this->assertSame('Bomba para caldera', $page['info']['desc']['short']);
        $this->assertNotNull($page['info']['supplier']);
        $sup = $page['info']['supplier']['rows'];
        $this->assertSame('Proveedora Norte', $this->row($sup, 'Razón social')['v']);
        $this->assertSame('Activo', $this->row($sup, 'Estado')['v']);
        $this->assertSame('Luis Pérez', $this->row($sup, 'Contacto')['v']);
        $this->assertSame('8112345678', $this->row($sup, 'Contacto')['sub']);
        $this->assertSame('$5,800.00 MXN', $this->row($sup, 'Costo del proveedor')['v']);
        $this->assertSame('7 días', $this->row($sup, 'Días de entrega')['v']);

        // Imágenes
        $this->assertSame([1, 2], array_column($page['images']['items'], 'pos'));
        $this->assertTrue($page['images']['items'][0]['cover']);
        $this->assertSame('Bomba vista frontal', $page['images']['items'][0]['alt']);
        $this->assertNull($page['images']['items'][1]['alt']);

        // Precio e inventario
        $this->assertSame('$9,500.00 MXN', $this->row($page['price']['rows'], 'Precio de venta')['v']);
        $this->assertTrue($this->row($page['price']['rows'], 'Precio de comparación')['strike']);
        $this->assertSame('Peso mexicano', $this->row($page['price']['rows'], 'Moneda')['sub']);
        $this->assertSame(2, $page['price']['margin']['level']);
        $mgRows = array_column($page['price']['margin']['rows'], 'v', 'l');
        $this->assertSame('$8,189.66 MXN', $mgRows['Precio de venta (sin IVA)']);
        $this->assertSame('− $6,000.00 MXN', $mgRows['Costo']);
        $this->assertSame('$2,189.66 MXN', $mgRows['Utilidad bruta por pieza']);
        $this->assertSame('− $335.55 MXN', $mgRows['Comisión de pasarela']); // 9,500 × 3.49 % + 4
        $wh = $page['price']['warehouses'];
        $this->assertSame(['Querétaro', 'Monterrey'], array_column($wh['rows'], 'name'));
        $this->assertEquals(12, $wh['total']['qty']);
        if (Schema::hasTable('stock_reservations')) {
            $this->assertSame('3', $wh['rows'][0]['reserved']);
            $this->assertEquals(9, $wh['total']['available']);
        }
        $this->assertStringContainsString('product_id=' . $p->id, (string) $wh['movementsHref']);
        $this->assertSame('2 piezas', $this->row($page['price']['replenish'], 'Punto de reorden')['v']);
        $this->assertSame('$450.00 MXN', $this->row($page['price']['shipping'], 'Costo de envío adicional')['v']);
        $this->assertSame('35.5 kg', $this->row($page['price']['shipping'], 'Peso de envío')['v']);

        // Organización
        $this->assertSame(['bomba', 'industrial'], array_column($page['org']['tags'], 't'));
        $this->assertSame(['Calderas industriales'], array_column($this->row($page['org']['cls'], 'Colecciones')['chips'], 't'));
        $this->assertSame(5, $page['org']['visAll']);
        $this->assertSame(4, $page['org']['visOn']); // web, merchant, destacado, MSI
        $this->assertSame('Completo', $page['org']['seoState']);

        // Especificaciones y documentos
        $this->assertSame('1 de 2 con valor', $page['specs']['sub']);
        $this->assertSame('20 HP', $page['specs']['groups'][0]['rows'][0]['v']);
        $this->assertNull($page['specs']['groups'][0]['rows'][1]['v']);
        $this->assertCount(count(FichaController::DOCUMENT_SLOTS), $page['specs']['docs']);
        $this->assertTrue($page['specs']['docs'][0]['has']);
        $this->assertSame('ficha-bomba.pdf', $page['specs']['docs'][0]['file']);
        $this->assertFalse($page['specs']['docs'][1]['has']);

        // Bloques por zona
        [$stack, $side] = $page['blocks']['zones'];
        $this->assertSame('Pila principal', $stack['t']);
        $this->assertSame('1 de 1 visibles', $stack['cnt']);
        $this->assertSame('Plantilla', $stack['items'][0]['kind']);
        $this->assertSame('0 de 1 visibles', $side['cnt']);
        $this->assertSame('own', $side['items'][0]['kindTone']);

        // Registro
        $this->assertSame((string) $p->id, $this->row($page['log']['rows'], 'ID interno')['v']);
        $this->assertNotNull($page['log']['historyHref']);

        $this->assertNotEmpty($page['gaps']);
        $this->assertTrue($page['perm']['canSeeCosts']);
    }

    public function test_sin_datos_todo_queda_en_null_para_pintar_raya(): void
    {
        $this->actingAs($this->admin());
        $page = ProductObjectPage::build($this->bareProduct(), ['canSeeCosts' => true, 'gateway' => null]);

        $gen = $page['info']['gen'];
        foreach (['Marca', 'Modelo', 'Proveedor', 'SKU del proveedor'] as $l) {
            $this->assertNull($this->row($gen, $l)['v'], $l);
        }
        $this->assertSame([], $this->row($gen, 'Tipo de material')['chips']);
        $this->assertNull($page['info']['supplier']);
        $this->assertNull($page['info']['desc']['short']);
        $this->assertNull($page['info']['desc']['longHtml']);
        $this->assertNull($page['header']['cover']);
        $this->assertSame([], $page['images']['items']);

        $this->assertNull($this->tile($page, 'Costo')['v']);
        $this->assertNull($this->tile($page, 'Margen')['v']);
        $this->assertNull($page['price']['margin']['pct']);
        $this->assertSame('Inactivo', $this->tile($page, 'Estado')['v']);
        $this->assertSame('No publicado', $this->tile($page, 'Estado')['s']);
        $this->assertNull($this->row($page['price']['rows'], 'Precio de comparación')['v']);
        $this->assertNull($this->row($page['price']['rows'], 'Precio de comparación')['pill']);
        $this->assertSame([], $page['price']['warehouses']['rows']);
        $this->assertNull($this->row($page['price']['replenish'], 'Tiempo de entrega')['v']);
        $this->assertSame('Revisar', $page['org']['seoState']);
        $this->assertNull($this->row($page['org']['seo'], 'Título SEO')['v']);
        $this->assertSame([], $page['specs']['groups']);
        $this->assertFalse(collect($page['specs']['docs'])->contains('has', true));
        $this->assertSame('0 de 0 visibles', $page['blocks']['zones'][0]['cnt']);
        $this->assertSame('0', array_column($page['tabs'], 'count', 'key')['imagenes']);
    }

    public function test_sin_permiso_de_costos_el_costo_y_el_margen_no_se_ven(): void
    {
        $user = $this->userWithRole('Ventas', [['products', 'view'], ['products-v2', 'view']]);
        $this->actingAs($user);
        $p = $this->fullProduct();

        $page = ProductObjectPage::build($p); // permisos tomados del usuario en sesión

        $this->assertFalse($page['perm']['canSeeCosts']);
        $this->assertFalse($page['perm']['canEdit']);
        $this->assertFalse($page['perm']['canDelete']);
        $this->assertNull($this->tile($page, 'Costo')['v']);
        $this->assertSame('Sin permiso para ver costos', $this->tile($page, 'Costo')['s']);
        $this->assertNull($this->tile($page, 'Margen')['v']);
        $this->assertNull($this->row($page['price']['rows'], 'Costo')['v']);
        $this->assertNull($this->row($page['info']['supplier']['rows'], 'Costo del proveedor')['v']);
        $this->assertNull($page['price']['margin']['pct']);
        $this->assertStringNotContainsString('6,000', json_encode($page, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('5,800', json_encode($page, JSON_UNESCAPED_UNICODE));
    }

    public function test_registro_lee_la_bitacora_del_historial(): void
    {
        $admin = $this->admin('Ana', 'Ruiz');
        $this->actingAs($admin);
        $p = $this->product();
        $p->forceFill(['name' => 'Bomba 25 HP'])->save();

        $page = ProductObjectPage::build($p->fresh(), ['canSeeCosts' => true]);

        if (!Schema::hasTable('system_logs') || \App\Models\SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)->doesntExist()) {
            $this->markTestSkipped('La bitácora de productos no registra en este entorno.');
        }
        $this->assertNotEmpty($page['log']['changes']);
        $this->assertLessThanOrEqual(8, count($page['log']['changes']));
        $this->assertContains('Nombre', array_column($page['log']['changes'], 'field'));
        $this->assertSame('Ana Ruiz', $page['header']['updatedBy']);
    }

    // ------------------------------------------------------------------ ruta

    public function test_sin_el_ajuste_encendido_no_se_ve(): void
    {
        $p = $this->product();
        $res = $this->actingAs($this->admin())->get(route('admin.products-v2.show', $p->id));
        $this->assertContains($res->status(), [302, 403, 404]);
    }

    public function test_sin_permiso_de_productos_no_entra(): void
    {
        $this->enableSap();
        $p = $this->product();
        $user = $this->userWithRole('Contabilidad', [['quotes', 'view']]);
        $res = $this->actingAs($user)->get(route('admin.products-v2.show', $p->id));
        $this->assertContains($res->status(), [302, 403]);
    }

    public function test_modo_editar_sigue_en_la_ficha(): void
    {
        $this->enableSap();
        $p = $this->product();

        $this->actingAs($this->editor())->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar', 'tab' => 'precio']))
            ->assertOk()
            ->assertViewIs('admin.products-v2.ficha.show')
            ->assertViewMissing('page')
            ->assertSee('data-mode="editar"', false);
    }

    public function test_la_pestana_borrador_sigue_en_la_ficha(): void
    {
        $this->enableSap();
        $p = $this->product();

        $this->actingAs($this->editor())->get(route('admin.products-v2.show', ['id' => $p->id, 'tab' => 'borrador']))
            ->assertOk()
            ->assertViewIs('admin.products-v2.ficha.show');
    }

    public function test_modo_ver_pinta_la_pagina_de_objeto(): void
    {
        $this->viewReady();
        $this->enableSap();
        $p = $this->fullProduct();

        $res = $this->actingAs($this->admin())->get(route('admin.products-v2.show', $p->id));
        $res->assertOk()
            ->assertViewIs(FichaController::OBJECT_PAGE_VIEW)
            ->assertViewHas('page', fn ($page) => $page['header']['sku'] === 'CAL-0001')
            ->assertViewHas('activeTab', 'informacion')
            ->assertSee('Bomba centrífuga 20 HP')
            ->assertSee('CAL-0001')
            ->assertSee('Proveedora Norte');
    }

    public function test_respeta_la_pestana_de_la_url(): void
    {
        $this->viewReady();
        $this->enableSap();
        $p = $this->product();
        $admin = $this->admin();

        foreach (['precio', 'registro', 'bloques'] as $tab) {
            $this->actingAs($admin)->get(route('admin.products-v2.show', ['id' => $p->id, 'tab' => $tab]))
                ->assertOk()->assertViewIs(FichaController::OBJECT_PAGE_VIEW)->assertViewHas('activeTab', $tab);
        }
        $this->actingAs($admin)->get(route('admin.products-v2.show', ['id' => $p->id, 'tab' => 'no-existe']))
            ->assertOk()->assertViewHas('activeTab', 'informacion');
    }

    public function test_sin_permiso_de_costos_la_pagina_no_muestra_el_costo(): void
    {
        $this->viewReady();
        $this->enableSap();
        $p = $this->product(['cost' => 6123.45]);
        $user = $this->userWithRole('Ventas', [['products', 'view'], ['products-v2', 'view']]);

        $this->actingAs($user)->get(route('admin.products-v2.show', $p->id))
            ->assertOk()
            ->assertViewIs(FichaController::OBJECT_PAGE_VIEW)
            ->assertViewHas('page', fn ($page) => $page['perm']['canSeeCosts'] === false)
            ->assertDontSee('6,123.45');
    }

    public function test_un_campo_vacio_se_pinta_como_raya(): void
    {
        $this->viewReady();
        $this->enableSap();
        $p = $this->bareProduct();

        $this->actingAs($this->admin())->get(route('admin.products-v2.show', $p->id))
            ->assertOk()
            ->assertViewIs(FichaController::OBJECT_PAGE_VIEW)
            ->assertSee('—');
    }
}
