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

    public function test_la_ficha_dice_que_acepta_tarjeta_solo_si_mercado_pago_esta_configurado(): void
    {
        $url = route('product.show', $this->makeProduct()->slug);
        $this->get($url)->assertOk()->assertDontSee('Tarjeta de crédito o débito');

        $this->keys(null, null, 'TEST-c');
        $this->get($url)->assertOk()->assertSee('Tarjeta de crédito o débito')->assertSee('product-price-box__method-logo--mp', false);

        // A meses: el mismo cuadro del checkout, 3 sin intereses con monto y los demás con intereses y sin monto.
        $this->mp->update(['details' => ['processor' => 'mercadopago', 'msi' => [3]]]);
        $msi = $this->makeProduct(null, ['accepts_msi' => true]);
        $this->get(route('product.show', $msi->slug))->assertOk()->assertSee('2 · Paga a meses con Mercado Pago')
            ->assertSeeInOrder(['3 pagos de', '$' . number_format($msi->final_price / 3, 2), 'sin intereses', '6 meses', 'con intereses', '18 meses', 'con intereses'])
            ->assertDontSee('6 pagos de');

        // Un producto que no acepta meses sin intereses muestra el cuadro con todos los plazos con intereses.
        $this->get($url)->assertOk()->assertSee('2 · Paga a meses con Mercado Pago')
            ->assertSeeInOrder(['3 meses', 'con intereses', '18 meses', 'con intereses'])
            ->assertDontSee('sin intereses')->assertDontSee('3 pagos de')->assertDontSee('tarjetas de crédito participantes');

        // Solo con las claves de Tarjeta, sin meses sin intereses se cobra en 1 pago: no se anuncian plazos.
        $this->keys('TEST-a', 'TEST-p');
        $this->get($url)->assertOk()->assertSee('Tarjeta de crédito o débito')->assertDontSee('Paga a meses');
        $this->keys(null, null, 'TEST-c');
        $this->assertSame([3 => true, 6 => false, 9 => false, 12 => false, 18 => false], $this->mp->fresh()->installmentPlans());
    }

    public function test_la_cuenta_de_la_transferencia_va_junto_al_banco(): void
    {
        $this->cart();
        $spei = PaymentMethod::where('type', 'transferencia')->first();
        $spei->update(['clabe' => '000000000000000001', 'bank_name' => 'Banco X', 'beneficiary_name' => 'Ana', 'account_number' => '55-001']);
        $this->get(route('checkout.index'))->assertOk()->assertSeeInOrder(['Beneficiario', 'Cuenta</div>', '55-001'], false)->assertDontSee('Cuenta: 55-001');

        // Sin CLABE no hay cuadro: la cuenta sale como texto.
        $spei->update(['clabe' => null]);
        $this->get(route('checkout.index'))->assertOk()->assertSee('Cuenta: 55-001');
    }

    public function test_meses_sin_intereses_salen_de_la_configuracion(): void
    {
        $this->keys(null, null, 'TEST-c');
        $this->cart(true);
        $product = \App\Models\Products::first();
        $see = function (array $months, ?string $label) use ($product) {
            $this->mp->update(['details' => ['processor' => 'mercadopago', 'msi' => $months]]);
            $shop = $this->get(route('checkout.index'))->assertOk()->assertSee(self::PRO, false);
            $page = $this->get(route('product.show', $product->slug))->assertOk();
            foreach ([$shop, $page] as $res) {
                $label ? $res->assertSee($label) : $res->assertDontSee('sin intereses')->assertDontSee('Meses sin intereses');
            }

            return $shop;
        };

        $see([], null);
        $see(['6', '3'], 'Hasta 6 meses sin intereses')->assertSeeInOrder(['3 pagos de', '6 pagos de'])->assertDontSee('9 pagos de')->assertDontSee('12 pagos de');
        $see([3], '3 meses sin intereses')->assertDontSee('Hasta 3 meses');

        $product->forceFill(['accepts_msi' => false])->save();
        $see([3, 6], null);
    }

    public function test_contacto_valida_telefono_correo_y_estado(): void
    {
        $this->cart();
        $send = fn (array $d) => $this->postJson(route('checkout.shipping.store'), $d + self::SHIPPING);

        foreach (['7341036410asdasd', '123456789', '1234567890123456'] as $phone) {
            $send(['contact_phone' => $phone])->assertStatus(422)->assertJsonValidationErrors('contact_phone');
        }
        foreach (['ana garcia@example.com', 'ana#1@example.com', 'ana@example', 'ana@@example.com'] as $email) {
            $send(['contact_email' => $email])->assertStatus(422)->assertJsonValidationErrors('contact_email');
        }
        $send(['shipping_state' => 'Morelos1'])->assertStatus(422)->assertJsonValidationErrors('shipping_state');

        $send(['contact_phone' => '+52 (734) 103-6410', 'contact_email' => 'ana.garcia+web@example.com.mx', 'shipping_state' => 'Morelos'])->assertOk();
        $this->assertSame('527341036410', session('checkout.shipping.contact_phone'));
    }

    public function test_respeta_canales(): void
    {
        $this->cart();
        foreach ([[null, true], [[], true], [['online', 'mostrador'], true], [['mostrador'], false], [['cotizaciones'], false]] as [$channels, $shown]) {
            PaymentMethod::where('type', 'transferencia')->first()->update(['channels' => $channels]);
            $this->assertSame($shown, PaymentMethod::availableInShop()->contains('type', 'transferencia'));
            $res = $this->get(route('checkout.index'))->assertOk();
            $shown ? $res->assertSee('Transferencia SPEI') : $res->assertDontSee('Transferencia SPEI')->assertSee('No hay métodos de pago disponibles');
        }
    }

    public function test_respeta_montos_y_los_revisa_al_confirmar(): void
    {
        $this->cart();
        $cart = \App\Models\Cart::first()->load('items.product');
        $total = round($cart->subtotal() + $cart->taxTotal() + $cart->shippingTotal(), 2);
        $spei = PaymentMethod::where('type', 'transferencia')->first();
        $confirm = fn () => $this->withSession(['checkout.shipping' => self::SHIPPING])->postJson(route('checkout.confirm'), ['payment_method_id' => $spei->id]);

        foreach ([[$total + 0.01, null], [null, $total - 0.01]] as [$min, $max]) {
            $spei->forceFill(['min_amount' => $min, 'max_amount' => $max])->save();
            $this->get(route('checkout.index'))->assertDontSee('Transferencia SPEI');
            $this->assertTrue(PaymentMethod::availableInShop()->contains('id', $spei->id), 'La ficha del producto no conoce el total');
            $confirm()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'no está disponible para tu pedido'));
        }
        $spei->forceFill(['min_amount' => null, 'max_amount' => null, 'is_active' => false])->save();
        $confirm()->assertStatus(422);
        $this->assertSame(0, StoreOrder::count());
        $this->assertSame(1, CartItem::count());

        // En el límite exacto sí se puede pagar.
        $spei->forceFill(['min_amount' => $total, 'max_amount' => $total, 'is_active' => true])->save();
        $this->get(route('checkout.index'))->assertSee('Transferencia SPEI');
        $confirm()->assertOk();
        $this->assertSame(1, StoreOrder::count());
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
