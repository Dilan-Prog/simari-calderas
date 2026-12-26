<?php

namespace Tests\Feature\Shop;

use App\Models\MercadoPagoPayment;
use App\Models\PaymentMethod;
use App\Models\StoreOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use MercadoPago\Http\HttpRequest;
use MercadoPago\SDK;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/** Regreso de Checkout Pro: solo se confirma lo que Mercado Pago dice que se pagó. */
class MercadoPagoReturnTest extends TestCase
{
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    private StoreOrder $order;
    private MercadoPagoPayment $payment;
    /** @var string[] URLs que se le pidieron a Mercado Pago. */
    public static array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        $this->withoutVite();
        $this->withCredentials()->withCookie(config('session.cookie'), str_repeat('a', 40));
        config([
            'services.mercadopago.api.access_token' => null, 'services.mercadopago.api.public_key' => null,
            'services.mercadopago.checkout_pro.access_token' => 'TEST-c',
        ]);
        $mp = PaymentMethod::forceCreate(['name' => 'Mercado Pago', 'type' => 'pasarela', 'is_active' => true, 'details' => ['processor' => 'mercadopago'], 'sort_order' => 1]);
        $this->postJson('/carrito/agregar', ['product_id' => $this->makeProduct()->id, 'quantity' => 1])->assertOk();
        $this->withSession(['checkout.shipping' => [
            'contact_name' => 'Ana', 'contact_email' => 'ana@example.com', 'contact_phone' => '4491234567',
            'shipping_address_line1' => 'Calle 1', 'shipping_address_line2' => 'Centro', 'shipping_city' => 'Aguascalientes',
            'shipping_state' => 'Aguascalientes', 'shipping_postal_code' => '20000',
        ]])->postJson(route('checkout.confirm'), ['payment_method_id' => $mp->id, 'mp_payment_flow' => 'checkout_pro'])->assertOk();
        $this->order = StoreOrder::firstOrFail();
        $this->payment = MercadoPagoPayment::firstOrFail();
    }

    protected function tearDown(): void
    {
        SDK::initialize(); // quita el transporte simulado
        parent::tearDown();
    }

    /** Lo que contesta GET /v1/orders/{id}. country_id: el SDK consulta antes la cuenta del token. */
    private function mercadoPagoSays(array $body): void
    {
        $body += ['id' => 'ORD01', 'country_id' => 'MX', 'external_reference' => $this->order->order_number . '_1'];
        SDK::initialize();
        // El cliente REST es protegido: se lee por reflexión.
        $client = (new \ReflectionClass(SDK::class))->getStaticPropertyValue('_restClient');
        $client->setHttpRequest(new class(json_encode($body)) implements HttpRequest {
            public function __construct(private string $body) {}
            public function setOption($name, $value) { if ($name === CURLOPT_URL) { MercadoPagoReturnTest::$calls[] = $value; } }
            public function execute() { return $this->body; }
            public function getInfo($name) { return 200; }
            public function close() {}
            public function error() { return ''; }
        });
    }

    private function thanks(array $query = ['payment_id' => 'null', 'collection_id' => 'null', 'order_id' => 'ORD01']): string
    {
        return route('checkout.payment.mercadopago.thanks', [$this->order->order_number] + $query);
    }

    private function assertNotPaid(): void
    {
        $this->getJson($this->thanks())->assertOk()->assertJson(['failed' => true]);
        $this->get($this->thanks())->assertRedirect(route('checkout.payment.mercadopago.incomplete', $this->order->order_number));
        $this->assertSame('pendiente_pago', $this->order->fresh()->status);
    }

    public function test_volver_a_la_tienda_sin_pagar_no_confirma_el_pedido(): void
    {
        $this->mercadoPagoSays(['status' => 'created']); // así llega la orden real, sin status_detail
        $this->assertNotPaid();
        $this->mercadoPagoSays(['status' => 'created', 'status_detail' => 'created', 'transactions' => ['payments' => []]]);
        $this->assertNotPaid();
        $this->mercadoPagoSays(['status' => 'action_required', 'status_detail' => 'waiting_retry']);
        $this->assertNotPaid();
    }

    public function test_el_pedido_sin_pagar_se_puede_reintentar(): void
    {
        $incomplete = route('checkout.payment.mercadopago.incomplete', $this->order->order_number);
        $retry = route('checkout.payment.mercadopago.checkout-pro', [$this->order->order_number, $this->payment->id]);
        $this->get($incomplete)->assertOk()->assertSee('Tu pago no se completó')->assertSee($retry, false);

        // El botón es un formulario normal: lleva directo a Mercado Pago.
        $this->mercadoPagoSays(['status' => 'created', 'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01']);
        $this->post($retry)->assertRedirect('https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01');
        $this->postJson($retry)->assertOk()->assertJsonStructure(['redirectUrl']);

        // «Atrás» del navegador: el carrito ya está vacío, se le pregunta a Mercado Pago.
        $this->get(route('checkout.index'))->assertRedirect($this->thanks(['order_id' => 'ORD01']));

        // El primer intento falló; el segundo, aprobado, sí cuenta.
        $this->payment->refresh()->forceFill(['status' => 'rejected'])->save();
        $this->get($incomplete)->assertOk();
        $this->mercadoPagoSays(['status' => 'processed', 'status_detail' => 'accredited']);
        $this->get($this->thanks())->assertOk()->assertSee('Tu pago fue aprobado');
        $this->assertSame('pagado', $this->order->fresh()->status);
        $this->get($incomplete)->assertRedirect(route('checkout.index'));
        $this->get(route('checkout.index'))->assertOk();
    }

    public function test_cambiar_metodo_de_pago_regresa_al_checkout_con_los_datos(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $incomplete = route('checkout.payment.mercadopago.incomplete', $this->order->order_number);
        $change = route('checkout.payment.mercadopago.change-method', $this->order->order_number);

        // Sin otra forma de pago activa no se ofrece.
        $this->get($incomplete)->assertOk()->assertSee('Intentar de nuevo')->assertDontSee('Cambiar método de pago');
        $spei = PaymentMethod::forceCreate(['name' => 'Transferencia SPEI', 'type' => 'transferencia', 'is_active' => true, 'sort_order' => 2]);
        $this->get($incomplete)->assertOk()->assertSeeInOrder(['Intentar de nuevo', 'Cambiar método de pago', 'Volver al catálogo']);

        $this->payment->update(['mp_preference_id' => 'ORD01']);
        $this->mercadoPagoSays(['status' => 'created']);
        self::$calls = [];
        $this->post($change)->assertRedirect(route('checkout.index'));

        $this->assertStringEndsWith('/v1/orders/ORD01/cancel', end(self::$calls), 'La orden anterior ya no se puede pagar');
        $this->assertSame('cancelado', $this->order->fresh()->status);
        $this->assertSame('cancelled', $this->payment->fresh()->status, 'El cobro se conserva como registro');
        $this->assertSame(1, \App\Models\CartItem::count());
        $this->assertSame(0, \App\Models\StoreOrderEmail::count());
        $this->get(route('checkout.index'))->assertOk()->assertSee('data-shipping-completed="1"', false);

        // Repetir el envío no duplica los artículos.
        $this->post($change)->assertNotFound();
        $this->assertSame(1, (int) \App\Models\CartItem::sum('quantity'));

        $this->post(route('checkout.confirm'), ['payment_method_id' => $spei->id])->assertOk();
        $new = StoreOrder::latest('id')->first();
        $this->assertNotSame($this->order->id, $new->id);
        $this->assertSame([$spei->id, 'Ana', 'Calle 1', $this->order->total], [$new->payment_method_id, $new->contact_name, $new->shipping_address_line1, $new->total]);
    }

    public function test_cambiar_metodo_de_pago_no_cancela_un_pedido_que_ya_se_pago(): void
    {
        $change = route('checkout.payment.mercadopago.change-method', $this->order->order_number);
        $this->payment->update(['mp_preference_id' => 'ORD01']);

        foreach ([['processed', 'accredited'], ['action_required', 'waiting_payment'], ['processing', 'in_review']] as [$status, $detail]) {
            $this->mercadoPagoSays(['status' => $status, 'status_detail' => $detail]);
            $this->post($change)->assertRedirect($this->thanks(['order_id' => 'ORD01']));
            $this->assertSame('pendiente_pago', $this->order->fresh()->status);
        }
        $this->assertSame(0, \App\Models\CartItem::count());

        session()->flush();
        $this->withCookie(config('session.cookie'), str_repeat('b', 40)); // otra sesión
        $this->post($change)->assertNotFound();
    }

    public function test_agregar_otro_producto_cancela_el_pedido_sin_pagar_sin_mandar_correo(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->postJson('/carrito/agregar', ['product_id' => $this->makeProduct()->id, 'quantity' => 1])->assertOk();
        $this->assertSame('cancelado', $this->order->fresh()->status);
        $this->assertSame(2, \App\Models\CartItem::count(), 'Los artículos del pedido vuelven al carrito');
        $this->assertSame(0, \App\Models\StoreOrderEmail::count());
    }

    public function test_otra_persona_no_ve_el_pedido_sin_pagar(): void
    {
        session()->flush();
        $this->withCookie(config('session.cookie'), str_repeat('b', 40)); // otra sesión
        $this->get(route('checkout.payment.mercadopago.incomplete', $this->order->order_number))->assertNotFound();
        $this->mercadoPagoSays(['status' => 'created']);
        $this->get($this->thanks())->assertRedirect(route('checkout.index'));
    }

    public function test_pago_aprobado_confirma_y_marca_pagado(): void
    {
        $this->mercadoPagoSays(['status' => 'processed', 'status_detail' => 'accredited']);
        $this->getJson($this->thanks())->assertJson(['failed' => false]);
        $this->get($this->thanks())->assertOk()->assertSee('¡Pedido confirmado!')->assertSee('Tu pago fue aprobado');
        $this->assertSame('pagado', $this->order->fresh()->status);
    }

    public function test_pago_en_oxxo_queda_registrado_pero_no_confirmado(): void
    {
        $this->mercadoPagoSays(['status' => 'action_required', 'status_detail' => 'waiting_payment']);
        $this->getJson($this->thanks())->assertJson(['failed' => false]);
        $this->get($this->thanks())->assertOk()->assertSee('Pedido registrado, falta tu pago')->assertDontSee('¡Pedido confirmado!');
        $this->assertSame('pendiente_pago', $this->order->fresh()->status);
        $this->assertFalse($this->order->fresh()->canRetryCheckoutPro(), 'No se le debe ofrecer pagar dos veces');
    }

    public function test_el_pago_de_otro_pedido_no_sirve(): void
    {
        $this->mercadoPagoSays(['status' => 'processed', 'status_detail' => 'accredited', 'external_reference' => 'PW-2020-0001_1']);
        $this->assertNotPaid();
        $this->assertSame('pending', $this->payment->fresh()->status);
    }

    public function test_tarjeta_en_revision_no_se_da_por_fallida(): void
    {
        $this->payment->forceFill(['status' => 'in_process'])->save();
        $this->get($this->thanks([]))->assertOk()->assertSee('Pedido registrado, falta tu pago');
    }
}
