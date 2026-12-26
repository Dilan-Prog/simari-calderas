<?php

namespace Tests\Feature\Shop;

use App\Models\Cart;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Products;
use App\Models\StoreOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/** «Comprar ahora»: checkout solo con ese producto, sin mezclarse con el carrito. */
class BuyNowTest extends TestCase
{
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    private const SHIPPING = [
        'contact_name' => 'Ana', 'contact_email' => 'ana@example.com', 'contact_phone' => '4491234567',
        'shipping_address_line1' => 'Calle 1', 'shipping_address_line2' => 'Centro', 'shipping_city' => 'Aguascalientes',
        'shipping_state' => 'Aguascalientes', 'shipping_postal_code' => '20000',
    ];

    private Products $inCart;
    private Products $direct;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        $this->withoutVite();
        $this->withCredentials()->withCookie(config('session.cookie'), str_repeat('b', 40));
        config([
            'services.mercadopago.api.access_token' => null, 'services.mercadopago.api.public_key' => null,
            'services.mercadopago.checkout_pro.access_token' => 'TEST-c',
        ]);
        $this->inCart = $this->makeProduct(null, ['name' => 'Producto del carrito']);
        $this->direct = $this->makeProduct(null, ['name' => 'Producto directo']);
        $this->postJson('/carrito/agregar', ['product_id' => $this->inCart->id, 'quantity' => 2])->assertOk();
    }

    private function buyNow(int $quantity = 3, array $extra = [])
    {
        return $this->post('/carrito/comprar-ahora', ['product_id' => $this->direct->id, 'quantity' => $quantity] + $extra);
    }

    private function method(?string $processor = null): PaymentMethod
    {
        return PaymentMethod::forceCreate($processor
            ? ['name' => 'Mercado Pago', 'type' => 'pasarela', 'is_active' => true, 'details' => ['processor' => $processor], 'sort_order' => 1]
            : ['name' => 'Transferencia', 'type' => 'transferencia', 'is_active' => true, 'details' => [], 'sort_order' => 2]);
    }

    private function mainCart(): Cart
    {
        return Cart::where('session_id', 'not like', 'directo-%')->firstOrFail();
    }

    private function assertMainCartUntouched(): void
    {
        $this->assertSame([[$this->inCart->id, 2]], $this->mainCart()->items->map(fn ($i) => [$i->product_id, $i->quantity])->all());
    }

    public function test_the_checkout_only_has_that_product_and_the_cart_stays(): void
    {
        $this->method();
        $this->buyNow()->assertRedirect(route('checkout.index', ['directo' => 1]));

        $this->get('/finalizar-pedido?directo=1')->assertOk()
            ->assertSee('item__name">Producto directo', false)->assertDontSee('item__name">Producto del carrito', false)
            ->assertSee('data-direct-purchase="1"', false)
            ->assertSee(route('checkout.confirm', ['directo' => 1]), false);
        $this->get('/finalizar-pedido')->assertOk()
            ->assertSee('item__name">Producto del carrito', false)->assertDontSee('item__name">Producto directo', false);
        $this->getJson('/carrito/mini')->assertJson(['cartCount' => 2]);
    }

    public function test_a_guest_pays_by_transfer_and_keeps_the_cart(): void
    {
        $transfer = $this->method();
        $this->buyNow();
        $this->postJson('/finalizar-pedido/envio?directo=1', self::SHIPPING)->assertOk();
        $this->post('/finalizar-pedido/confirmar?directo=1', ['payment_method_id' => $transfer->id])->assertOk();

        $order = StoreOrder::with('items')->sole();
        $this->assertSame([[$this->direct->id, 3]], $order->items->map(fn ($i) => [$i->product_id, (int) $i->quantity])->all());
        $this->assertMainCartUntouched();
    }

    public function test_logging_in_halfway_returns_to_the_direct_purchase(): void
    {
        Customer::forceCreate(['first_name' => 'Ana', 'last_name' => 'Prueba', 'phone' => '4491234567', 'email' => 'ana@example.com', 'password_hash' => bcrypt('secreto-de-prueba'), 'document_type' => 'ine', 'source' => 'web', 'company' => 'Prueba', 'status' => 'active']);
        $back = route('checkout.index', ['directo' => 1]);
        $this->buyNow();
        $this->get($back)->assertSee(e(route('shop.login', ['redirect' => $back])), false);

        $this->get(route('shop.login', ['redirect' => $back]))->assertOk();
        $this->post(route('shop.login.store'), ['email' => 'ana@example.com', 'password' => 'secreto-de-prueba'])->assertRedirect($back);

        $cart = Cart::where('session_id', 'like', 'directo-%')->sole();
        $this->assertSame($cart->id, session('checkout.direct_cart_id'));
        $this->assertNull($cart->dismissed_at);
        $this->assertSame([$this->direct->id], $cart->items->pluck('product_id')->all());
    }

    public function test_each_click_replaces_the_previous_direct_purchase(): void
    {
        $this->buyNow(3);
        $this->buyNow(1, ['visitor_uuid' => (string) Str::uuid()])->assertRedirect(route('checkout.index', ['directo' => 1]));

        $cart = Cart::where('session_id', 'like', 'directo-%')->sole();
        $this->assertSame([1], $cart->items->pluck('quantity')->all());
    }

    public function test_quantity_and_removal_act_on_the_direct_purchase(): void
    {
        $this->buyNow();
        $this->patchJson('/carrito/actualizar?directo=1', ['product_id' => $this->direct->id, 'quantity' => 5])->assertOk()->assertJson(['cartCount' => 5]);
        $this->deleteJson('/carrito/eliminar?directo=1', ['product_id' => $this->direct->id])->assertOk();

        $this->get('/finalizar-pedido?directo=1')->assertRedirect(route('checkout.index'));
        $this->assertMainCartUntouched();
    }

    public function test_without_a_direct_purchase_nothing_from_the_cart_is_charged(): void
    {
        $transfer = $this->method();
        $this->withSession(['checkout.shipping' => self::SHIPPING])
            ->post('/finalizar-pedido/confirmar?directo=1', ['payment_method_id' => $transfer->id])->assertRedirect();

        $this->assertSame(0, StoreOrder::count());
        $this->assertMainCartUntouched();
    }

    public function test_paying_the_cart_never_reuses_the_direct_order(): void
    {
        $mp = $this->method('mercadopago');
        $pay = ['payment_method_id' => $mp->id, 'mp_payment_flow' => 'checkout_pro'];
        $this->buyNow();
        $this->postJson('/finalizar-pedido/envio?directo=1', self::SHIPPING)->assertOk();
        $this->postJson('/finalizar-pedido/confirmar?directo=1', $pay)->assertOk();
        // El mismo pedido se reutiliza al reintentar la misma compra...
        $this->postJson('/finalizar-pedido/confirmar?directo=1', $pay)->assertOk();
        $this->assertSame(1, StoreOrder::count());

        // ...pero el carrito, en otra pestaña, crea el suyo.
        $this->postJson('/finalizar-pedido/envio', self::SHIPPING)->assertOk();
        $this->postJson('/finalizar-pedido/confirmar', $pay)->assertOk();
        $this->assertSame([$this->direct->id, $this->inCart->id], StoreOrder::orderBy('id')->get()->map(fn ($o) => $o->items->sole()->product_id)->all());
    }

    public function test_changing_the_method_returns_to_the_direct_purchase(): void
    {
        $mp = $this->method('mercadopago');
        $this->method();
        $this->buyNow();
        $this->postJson('/finalizar-pedido/envio?directo=1', self::SHIPPING)->assertOk();
        $this->postJson('/finalizar-pedido/confirmar?directo=1', ['payment_method_id' => $mp->id, 'mp_payment_flow' => 'checkout_pro'])->assertOk();

        $this->post(route('checkout.payment.mercadopago.change-method', StoreOrder::sole()->order_number))
            ->assertRedirect(route('checkout.index', ['directo' => 1]));
        $this->get('/finalizar-pedido?directo=1')->assertOk()->assertSee('item__name">Producto directo', false)->assertDontSee('item__name">Producto del carrito', false);
        $this->assertMainCartUntouched();
    }

    public function test_an_order_waiting_for_its_oxxo_payment_is_not_cancelled(): void
    {
        $mp = $this->method('mercadopago');
        $this->postJson('/finalizar-pedido/envio', self::SHIPPING)->assertOk();
        $this->postJson('/finalizar-pedido/confirmar', ['payment_method_id' => $mp->id, 'mp_payment_flow' => 'checkout_pro'])->assertOk();
        $order = StoreOrder::sole();
        $order->payments()->first()->forceFill(['raw_last_response' => ['status' => 'action_required', 'status_detail' => 'waiting_payment']])->save();

        $this->buyNow()->assertRedirect();
        $this->postJson('/carrito/agregar', ['product_id' => $this->direct->id, 'quantity' => 1])->assertOk();

        $this->assertSame('pendiente_pago', $order->fresh()->status);
        $this->assertSame(1, $order->payments()->count());
    }

    public function test_buying_another_product_returns_the_unpaid_items_to_the_cart(): void
    {
        $mp = $this->method('mercadopago');
        $this->postJson('/finalizar-pedido/envio', self::SHIPPING)->assertOk();
        $this->postJson('/finalizar-pedido/confirmar', ['payment_method_id' => $mp->id, 'mp_payment_flow' => 'checkout_pro'])->assertOk();

        $this->buyNow()->assertRedirect();

        $this->assertSame('cancelado', StoreOrder::sole()->status);
        $this->assertMainCartUntouched();
    }

    public function test_the_product_page_ranks_the_three_buttons(): void
    {
        $html = $this->get(route('product.show', $this->direct->slug))->assertOk()
            ->assertSeeInOrder(['Comprar ahora', 'Agregar al carrito', 'Solicitar cotización'])->getContent();
        $this->assertStringContainsString('product-price-box__quote-link', $html);
        $this->assertStringNotContainsString('product-price-box__quote-btn', $html);
    }
}
