<?php

namespace Tests\Feature\Shop;

use App\Models\CartItem;
use App\Models\PaymentMethod;
use App\Models\StoreOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/** La tienda solo ofrece las opciones de Mercado Pago que tienen credenciales. */
class MercadoPagoAvailabilityTest extends TestCase
{
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    private const CARD = 'data-mp-flow="card"';
    private const PRO = 'data-mp-flow="checkout_pro"';
    private const SHIPPING = [
        'contact_name' => 'Ana', 'contact_email' => 'ana@example.com', 'contact_phone' => '4491234567',
        'shipping_address_line1' => 'Calle 1', 'shipping_address_line2' => 'Centro', 'shipping_city' => 'Aguascalientes',
        'shipping_state' => 'Aguascalientes', 'shipping_postal_code' => '20000',
    ];

    private PaymentMethod $mp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        $this->withoutVite();
        $this->withCredentials()->withCookie(config('session.cookie'), str_repeat('a', 40));
        $this->keys();
        $this->mp = PaymentMethod::forceCreate(['name' => 'MP pasarela', 'type' => 'pasarela', 'is_active' => true, 'details' => ['processor' => 'mercadopago'], 'sort_order' => 1]);
        PaymentMethod::forceCreate(['name' => 'Transferencia SPEI', 'type' => 'transferencia', 'is_active' => true, 'sort_order' => 2]);
    }

    private function keys(?string $token = null, ?string $public = null, ?string $pro = null): void
    {
        config([
            'services.mercadopago.api.access_token' => $token,
            'services.mercadopago.api.public_key' => $public,
            'services.mercadopago.checkout_pro.access_token' => $pro,
        ]);
    }

    private function cart(bool ...$msi): void
    {
        foreach ($msi ?: [false] as $accepts) {
            $this->postJson('/carrito/agregar', ['product_id' => $this->makeProduct(null, ['accepts_msi' => $accepts])->id, 'quantity' => 1])->assertOk();
        }
    }

    public function test_sin_claves_no_aparece_ninguna_opcion_de_mercado_pago(): void
    {
        $this->cart();
        $this->get(route('checkout.index'))->assertOk()->assertDontSee(self::CARD, false)->assertDontSee(self::PRO, false)->assertSee('Transferencia SPEI');
        $this->assertSame(['Transferencia SPEI'], PaymentMethod::availableInShop()->pluck('name')->all());

        $this->keys('TEST-a'); // falta la Public Key
        $this->get(route('checkout.index'))->assertOk()->assertDontSee(self::CARD, false);
    }

    public function test_solo_aparece_la_opcion_configurada(): void
    {
        $this->cart();
        $this->keys('TEST-a', 'TEST-p');
        $this->get(route('checkout.index'))->assertOk()->assertSee(self::CARD, false)->assertDontSee(self::PRO, false);

        $this->keys(null, null, 'TEST-c');
        $html = $this->get(route('checkout.index'))->assertOk()->assertDontSee(self::CARD, false)->assertSee(self::PRO, false)->getContent();
        $this->assertStringContainsString('id="mpPaymentFlow" value="checkout_pro"', $html);
        $this->assertMatchesRegularExpression('/checked required data-mp-radio data-mp-flow="checkout_pro"/', $html);
    }

    public function test_carrito_mezclado_sin_tarjeta_no_ofrece_mercado_pago(): void
    {
        $this->cart(true, false);
        $this->keys(null, null, 'TEST-c');
        $this->get(route('checkout.index'))->assertOk()->assertDontSee(self::PRO, false)->assertSee('Transferencia SPEI');
    }

    public function test_sin_claves_confirmar_no_crea_el_pedido_ni_vacia_el_carrito(): void
    {
        $this->cart();
        foreach (['card', 'checkout_pro'] as $flow) {
            $data = ['payment_method_id' => $this->mp->id, 'mp_payment_flow' => $flow];
            $this->withSession(['checkout.shipping' => self::SHIPPING])->postJson(route('checkout.confirm'), $data)->assertStatus(503);
            $this->withSession(['checkout.shipping' => self::SHIPPING])->post(route('checkout.confirm'), $data)->assertRedirect(route('checkout.index'));
        }
        $this->assertSame(0, StoreOrder::count());
        $this->assertSame(1, CartItem::count());
    }
}
