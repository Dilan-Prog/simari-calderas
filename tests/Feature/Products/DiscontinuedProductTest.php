<?php

namespace Tests\Feature\Products;

use App\Exports\ProductsExport;
use App\Imports\ProductsImport;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\MercadoPagoPayment;
use App\Models\PaymentMethod;
use App\Models\Products;
use App\Models\Role;
use App\Models\StoreOrder;
use App\Models\User;
use App\Services\CartRecoveryService;
use App\Services\Catalog\BadgeResolver;
use App\Services\Products\ProductExportColumns;
use App\Support\Brochures\Brochure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/** Estado «Descontinuado»: la ficha se publica y se indexa, pero sin precio, carrito ni anuncios. */
class DiscontinuedProductTest extends TestCase
{
    use RefreshDatabase;
    use CreatesCatalogFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        $this->withoutVite();
        // Misma sesión en todas las peticiones: el carrito se busca por session_id.
        $this->withCredentials()->withCookie(config('session.cookie'), str_repeat('a', 40));
    }

    private function gone(array $extra = [], ?Category $category = null): Products
    {
        return $this->makeProduct($category, $extra + [
            'name' => 'Rinnai RL94', 'price' => 0, 'stock' => 0, 'availability' => 'discontinued',
            'accepts_msi' => true, 'short_description' => 'Calentador de paso',
        ]);
    }

    private function admin(): User
    {
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function method(array $details = []): PaymentMethod
    {
        return PaymentMethod::forceCreate(['name' => 'Tarjeta de prueba', 'type' => 'pasarela', 'is_active' => true, 'details' => $details, 'sort_order' => 1]);
    }

    /** Solo la ficha (sin megamenú ni pie, que muestran otros productos). */
    private function ficha(string $html): string
    {
        $start = strpos($html, '<div class="eq-shop-product">');
        $this->assertNotFalse($start);

        return substr($html, $start, (strpos($html, '<footer', $start) ?: strlen($html)) - $start);
    }

    public function test_ficha_sin_precio_ni_carrito_con_precio_cero_y_con_precio_guardado(): void
    {
        $this->method(['msi' => [3, 6]]);

        foreach ([[0, null, 0], [8765, 9999, 7]] as [$price, $compare, $stock]) {
            $p = $this->gone(['price' => $price, 'compare_price' => $compare, 'stock' => $stock, 'is_new' => true]);
            $full = $this->get(route('product.show', $p->slug))->assertOk()->getContent();
            $html = $this->ficha($full);

            foreach (['$0.00', '8,765', '9,999', '% OFF', 'MXN', 'Precio + IVA', 'tipo de cambio', 'Agregar al carrito', 'No disponible', 'disponibles',
                'Disponibles:', 'Envío', 'meses', 'MEDIOS DE PAGO', 'Compra 100% protegida', 'Solicitar cotización', 'product-price-box__flag--'] as $no) {
                $this->assertStringNotContainsString($no, $html, "«{$no}» con precio {$price}");
            }
            foreach (['Descontinuado', 'Cotizar reemplazo', 'Este modelo ya no se fabrica. Te ayudamos a elegir su reemplazo.',
                urlencode('Hola, busco el reemplazo de este equipo descontinuado: Rinnai RL94 (SKU: ' . $p->sku . ')'),
                'data-ad-track="quote_start"', 'Calentador de paso', 'SKU ' . $p->sku] as $yes) {
                $this->assertStringContainsString($yes, $html);
            }

            $this->assertStringNotContainsString('"@type": "Product"', $full);
            $this->assertStringContainsString('"@type": "BreadcrumbList"', $full);
            $this->assertMatchesRegularExpression('/<meta name="robots" content="index, ?follow/i', $full);
        }
    }

    public function test_con_existencia_tampoco_se_vende(): void
    {
        $p = $this->gone(['price' => 500, 'stock' => 9]);

        $this->assertTrue($p->is_discontinued);
        $this->assertFalse($p->is_purchasable);
        $this->assertSame('Descontinuado', $p->availability_label);
        $this->assertSame('https://schema.org/Discontinued', $p->schema_availability);
        $this->assertSame('out_of_stock', $p->google_merchant_availability);
        $this->postJson('/carrito/agregar', ['product_id' => $p->id, 'quantity' => 1])->assertStatus(422);
    }

    public function test_los_otros_estados_no_cambian(): void
    {
        $expected = [
            'available' => [true, 'Disponible', 'InStock', 'in_stock'],
            'on_order' => [true, 'Sobre pedido', 'PreOrder', 'backorder'],
            'out_of_stock' => [false, 'Agotado', 'OutOfStock', 'out_of_stock'],
            'draft' => [false, 'Borrador', 'OutOfStock', 'out_of_stock'],
        ];
        foreach ($expected as $state => [$buy, $label, $schema, $google]) {
            $p = $this->makeProduct(null, ['availability' => $state]);
            $this->assertSame([false, $buy, $label, 'https://schema.org/' . $schema, $google],
                [$p->is_discontinued, $p->is_purchasable, $p->availability_label, $p->schema_availability, $p->google_merchant_availability], $state);
        }

        $agotado = $this->makeProduct(null, ['availability' => 'out_of_stock', 'price' => 1234]);
        $html = $this->ficha($this->get(route('product.show', $agotado->slug))->assertOk()->getContent());
        foreach (['$1,234.00', 'No disponible', 'Envío e instalación', 'Solicitar cotización'] as $yes) {
            $this->assertStringContainsString($yes, $html);
        }
        $this->assertStringNotContainsString('Cotizar reemplazo', $html);
    }

    public function test_tarjetas_sin_precio_ni_carrito_ni_etiquetas(): void
    {
        $p = $this->gone(['price' => 777, 'compare_price' => 999, 'stock' => 2, 'is_new' => true]);
        $this->assertSame([], BadgeResolver::for($p));

        foreach (['<x-frontend.shop.product-card :product="$p" />', '<x-frontend.shop.product-carousel-compact :products="[$p]" />', '<x-frontend.shop.product-carousel :products="[$p]" />'] as $tpl) {
            $html = Blade::render($tpl, ['p' => $p]);
            foreach (['777', '999', 'Precio + IVA', 'Envío', 'Agregar al carrito', 'add-btn', 'product-card__badge'] as $no) {
                $this->assertStringNotContainsString($no, $html, $tpl);
            }
            $this->assertStringContainsString('Descontinuado', $html);
            $this->assertStringContainsString('Cotizar reemplazo', $html);
        }
    }

    public function test_catalogo_lo_deja_al_final_y_fuera_de_los_precios(): void
    {
        $cat = $this->makeCategory('Calentadores');
        $gone = $this->gone(['price' => 1, 'compare_price' => 50, 'is_featured' => true, 'stock' => 5], $cat);
        $a = $this->makeProduct($cat, ['price' => 100]);
        $b = $this->makeProduct($cat, ['price' => 900]);

        foreach (['relevancia', 'precio_asc', 'precio_desc', 'descuento', 'nuevos', 'vendidos'] as $order) {
            $ids = $this->pageIds($this->runCatalog(['orden' => $order], $cat));
            $this->assertCount(3, $ids);
            $this->assertSame($gone->id, end($ids), $order);
        }

        $all = $this->runCatalog([], $cat);
        $this->assertSame([100, 900], [$all->facets['price']['min'], $all->facets['price']['max']]);
        $this->assertSame([$a->id], $this->pageIds($this->runCatalog(['precio_max' => 500], $cat)));

        $live = $this->getJson('/buscar-en-vivo?q=RL94')->assertOk()->json('productsHtml');
        $this->assertStringContainsString('Cotizar reemplazo', $live);
        $this->assertStringNotContainsString('Agregar al carrito', $live);
    }

    public function test_fuera_de_merchant_y_folletos_pero_en_el_sitemap(): void
    {
        $brand = $this->makeBrand('Rinnai');
        $photo = ['brand_id' => $brand->id, 'cover_image_url' => 'https://example.com/a.jpg', 'show_in_merchant_center' => true];
        $gone = $this->gone($photo + ['price' => 300]);
        $live = $this->makeProduct(null, $photo);
        $null = $this->makeProduct(null, $photo);
        $ids = Products::notDiscontinued()->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$live->id, $null->id], $ids);

        $feed = $this->get(route('feed.google-merchant'))->assertOk()->getContent();
        $this->assertStringContainsString($live->sku, $feed);
        $this->assertStringNotContainsString($gone->sku . '<', $feed);

        $items = (new \ReflectionMethod(Brochure::class, 'publicItems'))->invoke(null, $brand);
        $this->assertSame([$live->sku, $null->sku], $items->pluck('sku')->all());

        $this->assertStringContainsString('/' . $gone->slug . '<', $this->get('/sitemap.xml')->assertOk()->getContent());
    }

    // ── Carrito y pago ───────────────────────────────────────────────────────

    private function cartWith(Products $p): Cart
    {
        $this->postJson('/carrito/agregar', ['product_id' => $p->id, 'quantity' => 1])->assertOk();

        return Cart::whereHas('items')->latest('id')->firstOrFail();
    }

    private const SHIPPING = [
        'contact_name' => 'Ana', 'contact_email' => 'ana@example.com', 'contact_phone' => '4491234567',
        'shipping_address_line1' => 'Calle 1', 'shipping_address_line2' => 'Centro', 'shipping_city' => 'Aguascalientes',
        'shipping_state' => 'Aguascalientes', 'shipping_postal_code' => '20000',
    ];

    private function discontinue(Products $p): void
    {
        Products::whereKey($p->id)->update(['availability' => 'discontinued']);
    }

    public function test_no_se_paga_si_se_descontinua_estando_en_el_carrito(): void
    {
        $method = $this->method();
        $p = $this->makeProduct();
        $cart = $this->cartWith($p);
        $this->discontinue($p);

        $this->get(route('checkout.index'))->assertOk()->assertSee('Ya no se fabrica y no se puede comprar');
        $this->withSession(['checkout.shipping' => self::SHIPPING])
            ->postJson(route('checkout.confirm'), ['payment_method_id' => $method->id])->assertStatus(422)->assertJsonFragment(['message' => Products::discontinuedNotice($cart->load('items.product')->items)]);
        $this->withSession(['checkout.shipping' => self::SHIPPING])
            ->post(route('checkout.confirm'), ['payment_method_id' => $method->id])->assertRedirect(route('checkout.index'));

        $this->assertSame(0, StoreOrder::count());
        $this->assertSame(1, CartItem::where('cart_id', $cart->id)->count());

        // Un carrito abandonado tampoco lo revive.
        $target = Cart::create(['session_id' => 'otra']);
        app(CartRecoveryService::class)->mergeInto($cart->fresh(), $target);
        $this->assertSame(0, $target->items()->count());
    }

    public function test_un_producto_vigente_si_se_paga(): void
    {
        $method = $this->method();
        $this->cartWith($this->makeProduct());
        $this->withSession(['checkout.shipping' => self::SHIPPING])
            ->post(route('checkout.confirm'), ['payment_method_id' => $method->id])->assertOk();
        $this->assertSame(1, StoreOrder::count());
    }

    public function test_tampoco_se_cobra_el_pedido_ya_abierto_en_mercado_pago(): void
    {
        config(['services.mercadopago.api.access_token' => 'TEST-a', 'services.mercadopago.api.public_key' => 'TEST-p', 'services.mercadopago.checkout_pro.access_token' => 'TEST-c']);
        $method = $this->method(['processor' => 'mercadopago']);
        $p = $this->makeProduct();
        $this->cartWith($p);
        $this->withSession(['checkout.shipping' => self::SHIPPING])
            ->postJson(route('checkout.confirm'), ['payment_method_id' => $method->id, 'mp_payment_flow' => 'checkout_pro'])->assertOk();
        $order = StoreOrder::firstOrFail();
        $payment = MercadoPagoPayment::firstOrFail();
        $this->discontinue($p);

        $session = ['checkout.mp_order_id' => $order->id];
        foreach (['checkout.payment.mercadopago.checkout-pro', 'checkout.payment.mercadopago.charge'] as $route) {
            $res = $this->withSession($session)->postJson(route($route, [$order->order_number, $payment->id]), [])->assertStatus(422);
            $this->assertStringContainsString('Ya no se fabrica', $res->json('message'), $route);
        }
        $this->withSession($session)->postJson(route('checkout.confirm'), ['payment_method_id' => $method->id])->assertStatus(422);
        $this->assertSame('pending', $payment->fresh()->status);
    }

    // ── Administración ───────────────────────────────────────────────────────

    public function test_se_guarda_en_masa_se_filtra_y_aparece_en_el_pdf_sin_precio(): void
    {
        $this->actingAs($this->admin());
        $p = $this->makeProduct(null, ['name' => 'Equipo viejo', 'price' => 4321]);
        $this->makeProduct(null, ['name' => 'Equipo vigente']);

        $this->postJson(route('admin.products.bulk.save'), ['changes' => [['id' => $p->id, 'field' => 'availability', 'value' => 'discontinued']]])->assertOk();
        $this->assertSame('discontinued', $p->fresh()->availability);
        $this->assertTrue((bool) $p->fresh()->is_active);

        $req = \Illuminate\Http\Request::create('/', 'GET', ['availability' => 'discontinued']);
        $query = Products::query();
        \App\Services\Products\ProductFilters::apply($query, $req);
        $this->assertSame([$p->id], $query->pluck('id')->all());

        $pdf = view('admin.products.pdf.catalog', ['products' => Products::whereKey($p->id)->with('brand', 'category')->get()])->render();
        $this->assertStringContainsString('Descontinuado', $pdf);
        $this->assertStringNotContainsString('4,321', $pdf);
    }

    public function test_se_guarda_desde_el_formulario(): void
    {
        $this->actingAs($this->admin());
        $p = $this->makeProduct();
        $this->get(route('admin.products.edit', $p->id))->assertOk();
        $this->put(route('admin.products.update', $p->id), [
            'name' => $p->name, 'sku' => $p->sku, 'price' => 0, 'stock' => 0, 'category_id' => $p->category_id, 'brand_id' => $this->makeBrand()->id, 'currency' => 'MXN',
            'stock_unit' => 'pieza', 'availability' => 'discontinued', 'slug' => $p->slug, 'is_active' => '1', 'publish_on_website' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('discontinued', $p->fresh()->availability);
    }

    public function test_exporta_e_importa_el_estado(): void
    {
        $p = $this->gone();
        $this->assertContains('Descontinuado', (new ProductsExport([$p->id]))->map($p->load('brand', 'category')));

        $normalize = new \ReflectionMethod(ProductsImport::class, 'normalizeProductAvailability');
        $normalize->setAccessible(true);
        $import = new ProductsImport();
        foreach (['Descontinuado' => 'discontinued', 'discontinued' => 'discontinued', 'Agotado' => 'out_of_stock', 'Sobre Pedido' => 'on_order', 'Disponible' => 'available', '' => 'available'] as $in => $out) {
            $this->assertSame($out, $normalize->invoke($import, $in), $in);
        }
    }
}
