<?php

namespace Tests\Feature\Products;

use App\Models\Brand;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Products;
use App\Models\Setting;
use App\Models\ShippingRule;
use App\Services\Products\ProductObjectPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/** Una pieza que ya alcanza el mínimo de envío gratis: ficha, tarjeta y panel dicen lo mismo que el carrito. */
class FreeShippingByPriceTest extends TestCase
{
    use RefreshDatabase;
    use CreatesCatalogFixtures;

    private const FREE = 'Este producto tiene envío gratis a toda la República Mexicana.';
    private const WARNING = 'Este producto no cuenta con envío gratis';

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        $this->withoutVite();
    }

    /** Producto de una marca cuyo envío se cotiza aparte y es gratis desde $100,000. */
    private function rinnai(float $price, array $extra = [], array $rule = []): Products
    {
        $brand = Brand::create(['name' => 'Rinnai ' . uniqid(), 'slug' => 'rinnai-' . uniqid()]);
        ShippingRule::create($rule + ['brand_id' => $brand->id, 'quote_separately' => true, 'free_shipping_threshold' => 100000, 'is_active' => true]);

        return $this->product(['brand_id' => $brand->id, 'price' => $price] + $extra);
    }

    private function product(array $attrs): Products
    {
        // Las reglas activas se memorizan por request.
        Cache::driver('array')->forget('shipping_rules.active');

        return $this->makeProduct(null, $attrs)->fresh();
    }

    private function cartWith(Products $p, int $qty = 1): Cart
    {
        $cart = Cart::create(['session_id' => uniqid(), 'status' => 'active']);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $p->id, 'quantity' => $qty, 'unit_price_snapshot' => $p->base_price]);

        return $cart->fresh();
    }

    /** Cargo del carrito con una pieza y si queda algún envío por cotizar. */
    private function assertCartFree(Products $p, bool $free): void
    {
        $cart = $this->cartWith($p);
        $isFree = $cart->shippingTotal() <= 0 && ! $cart->hasPendingShippingQuote();
        $this->assertSame($free, $isFree, 'El carrito con una pieza');
    }

    private function ficha(Products $p): string
    {
        $html = $this->get(route('product.show', $p->slug))->assertOk()->getContent();
        $start = strpos($html, '<div class="eq-shop-product">');
        $this->assertNotFalse($start);

        return substr($html, $start, (strpos($html, '<footer', $start) ?: strlen($html)) - $start);
    }

    private function card(Products $p): string
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags(Blade::render('<x-frontend.shop.shipping-line :product="$p" />', ['p' => $p]))));
    }

    public function test_precio_mayor_al_minimo_de_la_marca_es_gratis_en_todos_lados(): void
    {
        $p = $this->rinnai(103020);

        $info = $p->shippingInfo();
        $this->assertTrue($info['qualifies']);
        // Las claves anteriores conservan su significado.
        $this->assertSame([0.0, 100000.0, 'brand', true], [$info['cost'], $info['threshold'], $info['source'], $info['quoted']]);

        $html = $this->ficha($p);
        $this->assertStringContainsString(self::FREE, $html);
        $this->assertStringContainsString('<p>Envío gratis a toda la República Mexicana.</p>', $html);
        $this->assertStringNotContainsString(self::WARNING, $html);
        $this->assertStringNotContainsString('se cotiza aparte', $html);
        $this->assertSame('Envío gratis', $this->card($p));
        $this->assertCartFree($p, true);
    }

    public function test_precio_menor_al_minimo_conserva_el_aviso(): void
    {
        $p = $this->rinnai(99999.99);

        $this->assertFalse($p->shippingInfo()['qualifies']);
        $html = $this->ficha($p);
        $this->assertStringContainsString(self::WARNING, $html);
        $this->assertStringContainsString('$100,000.00 MXN', $html);
        $this->assertStringNotContainsString(self::FREE, $html);
        $this->assertSame('Envío gratis desde $100,000.00 MXN', $this->card($p));
        $this->assertCartFree($p, false);
    }

    public function test_precio_igual_al_minimo_es_gratis(): void
    {
        $p = $this->rinnai(100000);

        $this->assertTrue($p->shippingInfo()['qualifies']);
        $this->assertCartFree($p, true);
    }

    public function test_compara_sin_iva_y_en_pesos(): void
    {
        Setting::set('ecommerce.usd_to_mxn_rate', 20);
        Setting::set('ecommerce.iva_rate', 16);

        // $110,000 con IVA incluido son $94,827.59 sin IVA: no alcanza.
        $taxed = $this->rinnai(110000, ['price_includes_tax' => true]);
        $this->assertFalse($taxed->shippingInfo()['qualifies']);
        $this->assertCartFree($taxed, false);

        // 5,000 USD x 20 = $100,000 MXN: alcanza.
        $usd = $this->rinnai(5000, ['currency' => 'USD']);
        $this->assertTrue($usd->shippingInfo()['qualifies']);
        $this->assertCartFree($usd, true);
    }

    public function test_costo_y_minimo_propios_ganan_a_la_regla_de_la_marca(): void
    {
        $over = $this->rinnai(3000, ['shipping_cost' => 250, 'free_shipping_threshold' => 3000]);
        $this->assertSame('product', $over->shippingInfo()['source']);
        $this->assertTrue($over->shippingInfo()['qualifies']);
        $this->assertSame('Envío gratis', $this->card($over));
        $this->assertCartFree($over, true);

        // Alcanza el mínimo de la marca, pero no el suyo.
        $under = $this->rinnai(150000, ['shipping_cost' => 250, 'free_shipping_threshold' => 200000]);
        $this->assertFalse($under->shippingInfo()['qualifies']);
        $this->assertSame('Envío gratis desde $200,000.00 MXN', $this->card($under));
        $this->assertCartFree($under, false);
    }

    public function test_costo_sin_minimo_sigue_mostrando_su_costo(): void
    {
        $p = $this->product(['price' => 500000, 'shipping_cost' => 250]);

        $this->assertFalse($p->shippingInfo()['qualifies']);
        $this->assertStringContainsString('Costo de envío: $250.00 MXN.', $this->ficha($p));
        $this->assertSame('Envío: $250.00 MXN', $this->card($p));
        $this->assertCartFree($p, false);
    }

    public function test_regla_con_costo_fijo_tambien_respeta_el_minimo(): void
    {
        $rule = ['quote_separately' => false, 'shipping_cost' => 300];
        $this->assertTrue($this->rinnai(100000, [], $rule)->shippingInfo()['qualifies']);
        $this->assertFalse($this->rinnai(50000, [], $rule)->shippingInfo()['qualifies']);
    }

    public function test_sin_costo_ni_regla_sigue_diciendo_envio_gratis(): void
    {
        $p = $this->product(['price' => 100]);

        $this->assertFalse($p->shippingInfo()['qualifies']);
        $this->assertSame('Envío gratis', $this->card($p));
        $html = $this->ficha($p);
        $this->assertStringNotContainsString(self::WARNING, $html);
        $this->assertStringNotContainsString(self::FREE, $html);
        $this->assertCartFree($p, true);
    }

    public function test_panel_no_contradice_a_la_ficha(): void
    {
        $freight = function (Products $p): array {
            $page = ProductObjectPage::build($p, ['canSeeCosts' => true, 'ivaRate' => 16.0, 'gateway' => null]);
            $found = null;
            array_walk_recursive($page, function ($v, $k) use (&$found) {
                $found = $v === 'Requiere flete' ? true : $found;
            });
            $this->assertTrue($found);

            return [str_contains(json_encode($page, JSON_UNESCAPED_UNICODE), 'su precio alcanza el mínimo'), str_contains(json_encode($page), 'se cotiza aparte')];
        };

        $this->assertSame([true, false], $freight($this->rinnai(103020)));
        $this->assertSame([false, true], $freight($this->rinnai(50000)));
    }

    public function test_descontinuado_no_habla_de_envio_gratis(): void
    {
        $html = $this->ficha($this->rinnai(150000, ['availability' => 'discontinued']));

        $this->assertStringNotContainsString(self::FREE, $html);
        $this->assertStringNotContainsString('Envío gratis a toda la República Mexicana.', $html);
    }
}
