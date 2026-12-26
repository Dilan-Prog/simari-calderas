<?php

namespace App\Http\Controllers\Frontend\Shop;

use App\Actions\AdvanceMercadoPagoPaymentStatus;
use App\Actions\ReconcileStoreOrderPaymentStatus;
use App\Actions\ReturnStoreOrderToCart;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Frontend\Shop\Concerns\ResolvesShopCart;
use App\Models\MercadoPagoPayment;
use App\Models\PaymentMethod;
use App\Models\Products;
use App\Models\StoreOrder;
use App\Services\MercadoPago\MercadoPagoPaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Flujo de pago público de Mercado Pago (Payment Brick), consumido después
 * de CheckoutController::confirm() para pedidos cuyo método de pago es un
 * procesador 'mercadopago'. Cada StoreOrder puede tener 1 o 2 filas en
 * mercado_pago_payments (split MSI / no-MSI, ver
 * CheckoutController::createMercadoPagoPaymentSlots()) -- este controller
 * solo cobra cada fila, nunca decide cómo se agruparon.
 */
class MercadoPagoCheckoutController extends Controller
{
    use ResolvesShopCart;

    /**
     * Muestra el/los Payment Brick(s) pendientes de un pedido. Guardado por
     * sesión (checkout.mp_order_id, fijado en CheckoutController::confirm()
     * justo antes del redirect a esta ruta) para que adivinar un
     * order_number ajeno en la URL no exponga el pedido de otro cliente.
     */
    public function show(StoreOrder $order)
    {
        abort_unless(session('checkout.mp_order_id') === $order->id, 404);

        $payments = $order->payments()->orderBy('charge_group')->get();

        return view('frontend.shop.checkout.pay-mercadopago', [
            'order'     => $order,
            'payments'  => $payments,
            // Página de reintento de Tarjeta (CardForm) -- siempre rol 'api'.
            'publicKey' => MercadoPagoPaymentService::publicKeyFor('api'),
            'retryOnly' => null,
        ]);
    }

    /**
     * Cobra UN slot de pago (charge_group) con el token que ya generó el
     * SDK JS del Brick client-side. Nunca recibe ni ve número de
     * tarjeta/CVV/expiración -- solo el token tokenizado.
     */
    public function charge(Request $request, StoreOrder $order, MercadoPagoPayment $payment)
    {
        abort_unless($payment->store_order_id === $order->id, 404);

        // Este endpoint lo consumen 2 páginas con modelos de acceso
        // distintos: show() (checkout normal, exige la sesión de
        // checkout.mp_order_id) y retry() (link FIRMADO, pensado para
        // funcionar sin esa sesión -- ej. el cliente vuelve días después
        // desde un correo). Por eso este guard de sesión solo aplica a un
        // cobro "pending" (primer intento, solo alcanzable en la práctica
        // vía show(), que ya exige la sesión) -- uno rejected/cancelled es
        // justo el caso que retry() habilita legítimamente sin sesión.
        // Antes no había NINGÚN guard aquí, ni para el caso "pending": con
        // order_number secuencial + payment.id autoincremental, cualquiera
        // podía adivinar el par de un pedido ajeno recién creado e
        // intentar cobrarlo con su propia tarjeta.
        if ($payment->status === 'pending') {
            abort_unless(session('checkout.mp_order_id') === $order->id, 404);
        }

        if ($payment->status === 'approved') {
            return response()->json([
                'status' => 'error',
                'message' => 'Este cobro ya fue aprobado.',
            ], 422);
        }

        // El pedido se crea al abrir «Método de pago»: el equipo pudo
        // descontinuarse entre ese momento y el cobro.
        if ($notice = Products::discontinuedNotice($order->load('items.product')->items)) {
            return response()->json(['status' => 'error', 'message' => $notice], 422);
        }

        // 'token' es nullable a propósito: solo lo genera el flujo de
        // tarjeta (crédito/débito). Wallet Purchase (saldo/tarjetas guardadas
        // en la cuenta del cliente) y Mercado Crédito ("Meses sin Tarjeta de
        // Mercado Pago") no tokenizan una tarjeta -- MercadoPagoPaymentService
        // solo asigna $payment->token cuando viene presente.
        $data = $request->validate([
            'token'              => ['nullable', 'string'],
            'payment_method_id'  => ['required', 'string'],
            'installments'       => ['required', 'integer', 'min:1'],
            'payer'              => ['required', 'array'],
            'payer.email'        => ['required', 'email'],
            // Opcional a propósito: México no exige identification en pagos
            // con tarjeta (a diferencia de AR/BR) -- ver comentario en
            // MercadoPagoPaymentService::createPayment().
            'payer.identification'         => ['nullable', 'array'],
            'payer.identification.type'    => ['required_with:payer.identification', 'string', 'max:10'],
            'payer.identification.number'  => ['required_with:payer.identification', 'string', 'max:30'],
        ]);

        // Defensa en profundidad: un cobro sin MSI SIEMPRE va a 1 exhibición
        // en la API de MP, sin importar qué installments haya mandado el
        // cliente (el Brick no debería ofrecer MSI ahí, pero nunca se
        // confía en el request para esto).
        $installments = $payment->includes_msi ? (int) $data['installments'] : 1;

        $idempotencyKey = (string) Str::uuid();
        $payment->update([
            'attempts'        => $payment->attempts + 1,
            'idempotency_key' => $idempotencyKey,
        ]);

        try {
            $result = (new MercadoPagoPaymentService('api'))->createPayment([
                'token'               => $data['token'] ?? null,
                'transaction_amount'  => (float) $payment->amount,
                'installments'        => $installments,
                'payment_method_id'   => $data['payment_method_id'],
                'payer'               => [
                    'email'          => $data['payer']['email'],
                    'identification' => $data['payer']['identification'] ?? null,
                ],
                // Separador "_" a propósito -- order_number ya trae guiones
                // (PW-YYYY-XXXX), así que ProcessMercadoPagoWebhookJob::
                // findByExternalReference() parte por "_" para no ambigüar
                // con los guiones propios del folio. No se usa ":" porque la
                // API de Orders (rol checkout_pro) rechaza external_reference
                // con ":" (confirmado en sandbox real: "does not match
                // pattern") -- se usa el mismo separador en ambos roles para
                // no tener 2 formatos distintos.
                'external_reference'  => $order->order_number . '_' . $payment->charge_group,
                'description'         => 'Pedido ' . $order->order_number . ' (' . ($payment->includes_msi ? 'MSI' : 'contado') . ')',
            ], $idempotencyKey);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'status'        => 'error',
                'status_detail' => 'No se pudo procesar el pago, intenta con otra tarjeta.',
            ], 502);
        }

        $payment->forceFill([
            'mp_payment_id'      => $result['id'],
            'mp_preference_id'   => $result['raw']['preference_id'] ?? null,
            'mp_payment_method'  => $result['payment_method_id'],
            'mp_payment_type'    => $result['payment_type_id'],
            'raw_last_response'  => $result['raw'],
        ])->save();

        (new AdvanceMercadoPagoPaymentStatus())(
            $payment,
            (string) $result['status'],
            'Respuesta síncrona de la API de Mercado Pago.',
            'api_confirm',
            $result['status_detail'] ?? null
        );

        (new ReconcileStoreOrderPaymentStatus())($order);

        $response = [
            'status'        => $result['status'],
            'status_detail' => $result['status_detail'],
        ];

        $allApproved = $order->payments()->where('status', '!=', 'approved')->doesntExist();

        // in_process/authorized/pending (ej. la tarjeta de prueba "CONT" en
        // sandbox, o una revisión manual real) NO es un rechazo -- es un
        // resultado válido en el que ya se cobró/intentó el único cobro del
        // pedido y no queda nada más que hacer aquí, mismo criterio que
        // Transferencia SPEI (pedido registrado, pago aún no confirmado).
        // Split MSI (2 cobros) se deja fuera a propósito: el 2º cobro sigue
        // bloqueado hasta que el 1º quede aprobado (ver mountCardFormsInto()
        // en mercadopago-checkout.js) -- mandar al cliente a "confirmado"
        // antes de eso lo dejaría sin poder completar ese 2º cobro nunca.
        $isSinglePaymentPending = $order->payments()->count() === 1
            && in_array($result['status'], ['in_process', 'authorized', 'pending'], true);

        if ($allApproved || $isSinglePaymentPending) {
            $response['redirect'] = route('checkout.payment.mercadopago.thanks', $order->order_number);
        }

        return response()->json($response);
    }

    /**
     * Misma vista de confirmación que usan hoy el resto de métodos de pago
     * (CheckoutController::confirm() la renderiza directo por POST). Dos
     * caminos llegan aquí por GET:
     *  1. El Brick embebido, solo cuando TODOS los cobros ya quedaron
     *     aprobados (charge() solo manda 'redirect' en ese caso) -- sin
     *     query params, nada que reconciliar.
     *  2. El back_url de Checkout Pro (checkoutPro() abajo), que redirige
     *     aquí SIEMPRE (éxito, pendiente o fallo) con ?payment_id=... --
     *     aquí sí hay que confirmar el estatus real contra la API antes de
     *     mostrar nada (nunca confiar en el query string ni en el ?status=
     *     que manda Mercado Pago, mismo criterio que el webhook).
     *
     * Nunca se le dice "confirmado" a un pedido cuyo pago falló o no se
     * intentó: se manda a incomplete(), donde puede reintentar el mismo
     * pedido. in_process/authorized/action_required SÍ llegan a la vista de
     * confirmación -- son el resultado normal de métodos asíncronos (OXXO,
     * SPEI), que ahí sale como "falta tu pago". La rama JSON la usan las
     * páginas de checkout abiertas antes de quitar la ventana emergente.
     */
    public function thanks(Request $request, StoreOrder $order)
    {
        // Mercado Pago manda literalmente "null" (string, no ausente) en
        // estos query params cuando el cliente cancela Checkout Pro sin
        // llegar a intentar un pago -- confirmado probando el link "Volver a
        // la tienda" en vivo. !empty()/?? no lo detectan porque "null" no
        // es un string vacío; hay que descartarlo a mano o se dispara un
        // fetchPayment("null") que siempre falla y confunde al cliente con
        // un mensaje de error que no aplica.
        $mpPaymentId = collect([$request->query('payment_id'), $request->query('collection_id')])
            ->first(fn ($value) => filled($value) && $value !== 'null');
        $failed = false;
        $verified = false; // ¿de verdad se reconcilió algo contra la API en esta visita?

        if ($mpPaymentId) {
            $payment = $order->payments()->where('status', '!=', 'approved')->first();

            if ($payment) {
                try {
                    // No se sabe de antemano bajo qué rol (Tarjeta/api o
                    // Checkout Pro) se creó este pago -- el query string de
                    // retorno de MP no lo indica. Se prueba cada rol
                    // configurado hasta que uno tenga acceso.
                    $result = MercadoPagoPaymentService::fetchPaymentTryingAllRoles((string) $mpPaymentId);
                    $this->assertBelongsTo($result, $order, $payment);

                    $payment->forceFill([
                        'mp_payment_id'     => $result['id'],
                        'mp_payment_method' => $result['payment_method_id'],
                        'mp_payment_type'   => $result['payment_type_id'],
                        'raw_last_response' => $result['raw'],
                    ])->save();

                    (new AdvanceMercadoPagoPaymentStatus())(
                        $payment,
                        (string) $result['status'],
                        'Retorno de Checkout Pro (confirmado vía API, nunca por el query string de la URL de retorno).',
                        'api_confirm',
                        $result['status_detail'] ?? null
                    );

                    (new ReconcileStoreOrderPaymentStatus())($order);

                    $failed = in_array($result['status'], ['rejected', 'cancelled'], true);
                    $verified = true;
                } catch (Throwable $e) {
                    report($e);
                    $failed = true;
                    $verified = true;
                }
            }
        } else {
            // Checkout Pro basado en la nueva Orders API regresa ?order_id=...
            // en vez de ?payment_id=/?collection_id= cuando el pago se hizo
            // por ahí (Wallet/Efectivo/Transferencia/Mercado Crédito) --
            // mismo cuidado con el "null" literal que arriba.
            $mpOrderId = $request->query('order_id');

            if (filled($mpOrderId) && $mpOrderId !== 'null') {
                $payment = $order->payments()->where('status', '!=', 'approved')->first();

                if ($payment) {
                    try {
                        $result = MercadoPagoPaymentService::fetchOrderTryingAllRoles((string) $mpOrderId);
                        $this->assertBelongsTo($result, $order, $payment);

                        $payment->forceFill([
                            'mp_payment_id'     => $result['id'],
                            'mp_payment_method' => $result['payment_method_id'],
                            'mp_payment_type'   => $result['payment_type_id'],
                            'raw_last_response' => $result['raw'],
                        ])->save();

                        (new AdvanceMercadoPagoPaymentStatus())(
                            $payment,
                            (string) $result['status'],
                            'Retorno de Checkout Pro (confirmado vía API, nunca por el query string de la URL de retorno).',
                            'api_confirm',
                            $result['status_detail'] ?? null
                        );

                        (new ReconcileStoreOrderPaymentStatus())($order);

                        // La Orders API de Checkout Pro deja la Orden en
                        // status_detail "waiting_retry" (status "pending" ya
                        // traducido, ver translateOrderStatus()) cuando el
                        // intento de pago más reciente fue rechazado pero la
                        // Orden en sí sigue abierta para reintentar con otra
                        // tarjeta (por eso MP muestra "Pagar con otro medio"
                        // en vez de cerrar el flujo) -- a diferencia de un
                        // pago realmente pendiente (OXXO/SPEI, esperando que
                        // el cliente pague después), aquí NO se cobró nada y
                        // el cliente necesita reintentar YA, así que cuenta
                        // como fallo igual que rejected/cancelled.
                        $failed = in_array($result['status'], ['rejected', 'cancelled'], true)
                            || $result['status_detail'] === 'waiting_retry'
                            // Orden "created": el cliente dio «Volver a la
                            // tienda» sin pagar. Solo "action_required" es un
                            // pago iniciado que se completa después (OXXO/SPEI).
                            || ($result['status'] === 'pending' && ($result['raw']['status'] ?? null) !== 'action_required');
                        $verified = true;
                    } catch (Throwable $e) {
                        report($e);
                        $failed = true;
                        $verified = true;
                    }
                }
            }
        }

        // Ninguna de las dos ramas de arriba pudo verificar nada contra la
        // API en esta visita (ej. MP mandó todo en el string literal "null"
        // -- pasa cuando el cliente le da "Volver" tras un error como "no
        // tienes suficiente dinero" sin llegar a intentar un pago real). Si
        // además el pedido no tiene ya un pago aprobado de antes (otro
        // intento, un webhook que llegó primero), no hay ninguna base para
        // decir "confirmado" -- mismo criterio ya aplicado a un rechazo real
        // y al cierre manual del popup. Un cobro con tarjeta en revisión
        // (in_process/authorized, ver charge()) sí llega aquí sin parámetros.
        if (! $verified && $order->payments()->whereIn('status', ['approved', 'authorized', 'in_process'])->doesntExist()) {
            $failed = true;
        }

        if ($request->wantsJson()) {
            return response()->json(['failed' => $failed]);
        }

        if ($failed) {
            // El carrito ya se vació al crear el pedido: se ofrece reintentar
            // el MISMO pedido. Sin la sesión del checkout (otro navegador, link
            // compartido) no se muestran sus datos.
            if (session('checkout.mp_order_id') === $order->id && $order->fresh()->canRetryCheckoutPro()) {
                return redirect()->route('checkout.payment.mercadopago.incomplete', $order->order_number);
            }

            return redirect()->route('checkout.index')
                ->with('error', 'Tu pago con Mercado Pago no se completó. Contáctanos para continuar con tu pedido ' . $order->order_number . '.');
        }

        // confirmation.blade.php espera $storeOrder (no $order) -- así se
        // llama la variable en el resto de métodos de pago.
        return view('frontend.shop.checkout.confirmation', [
            'storeOrder' => $order->fresh(),
        ]);
    }

    /**
     * Pedido sin pagar tras volver de Mercado Pago: sigue guardado y se puede
     * reintentar. Mismo guard de sesión que show().
     */
    public function incomplete(StoreOrder $order)
    {
        abort_unless(session('checkout.mp_order_id') === $order->id, 404);

        if (! $order->canRetryCheckoutPro()) {
            return redirect()->route('checkout.index');
        }

        return response()->view('frontend.shop.checkout.payment-incomplete', [
            'storeOrder' => $order->load('items.product.images'),
            'payment'    => $order->payments->first(),
            // Sin otra forma de pago que ofrecer, el botón no llevaría a nada.
            'canChangeMethod' => MercadoPagoPaymentService::isReady('api')
                || PaymentMethod::availableInShop((float) $order->total)->contains(fn (PaymentMethod $m) => ! $m->isMercadoPago()),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * «Cambiar método de pago» de incomplete(): los artículos y la dirección
     * vuelven al checkout, abierto en Método de pago, y el pedido sin pagar se
     * cancela. Antes se le pregunta a Mercado Pago: si ya se pagó (otra pestaña,
     * aviso que no llegó), elegir otra forma lo cobraría dos veces.
     */
    public function changeMethod(StoreOrder $order)
    {
        abort_unless(session('checkout.mp_order_id') === $order->id, 404);

        if (! $order->canRetryCheckoutPro()) {
            return redirect()->route('checkout.payment.mercadopago.thanks', $order->order_number);
        }

        $payment = $order->payments->first();

        if ($mpOrderId = $payment->mp_preference_id) {
            try {
                $service = new MercadoPagoPaymentService('checkout_pro');
                $result = $service->fetchOrder($mpOrderId);
            } catch (Throwable $e) {
                report($e);

                return redirect()->route('checkout.payment.mercadopago.incomplete', $order->order_number)
                    ->with('error', 'No pudimos revisar tu pago con Mercado Pago. Espera un momento e intenta de nuevo.');
            }

            $mpStatus = $result['raw']['status'] ?? null;
            $waitingPayment = $mpStatus === 'action_required' && $result['status_detail'] !== 'waiting_retry';

            // Pagado, en revisión o con ficha de OXXO/SPEI: thanks() lo registra y lo explica.
            if ($waitingPayment || in_array($result['status'], ['approved', 'in_process'], true)) {
                return redirect()->route('checkout.payment.mercadopago.thanks', [$order->order_number, 'order_id' => $mpOrderId]);
            }

            if (in_array($mpStatus, ['created', 'action_required'], true)) {
                try {
                    $service->cancelOrder($mpOrderId);
                } catch (Throwable $e) {
                    report($e); // no detiene al cliente; el cobro se conserva abajo por si llegara un pago tardío
                }
            }
        }

        $direct = $this->isDirectOrder($order);
        $cart = $direct ? $this->directCart() : $this->mainCart();

        if (! (new ReturnStoreOrderToCart())($order, $cart, 'Cancelado en automático: el cliente eligió cambiar la forma de pago -- sus artículos volvieron al carrito.')) {
            return redirect()->route('checkout.payment.mercadopago.thanks', $order->order_number);
        }

        (new AdvanceMercadoPagoPaymentStatus())($payment, 'cancelled', 'El cliente eligió cambiar la forma de pago.', 'checkout');
        session()->forget('checkout.mp_order_id');
        session(['checkout.shipping' => $order->checkoutShipping()]);

        return redirect()->route('checkout.index', $direct ? ['directo' => 1] : []);
    }

    /**
     * El id viene en la URL de regreso, que cualquiera puede editar: el pago u
     * orden debe ser de ESTE cobro. Sin esto, el pago aprobado de un pedido
     * barato serviría para marcar como pagado otro más caro.
     */
    private function assertBelongsTo(array $result, StoreOrder $order, MercadoPagoPayment $payment): void
    {
        $expected = $order->order_number . '_' . $payment->charge_group;

        if (($result['raw']['external_reference'] ?? null) !== $expected) {
            throw new RuntimeException("La respuesta de Mercado Pago ({$result['id']}) no corresponde al cobro {$expected}.");
        }
    }

    /**
     * Crea una preferencia de Checkout Pro y redirige (fuera de nuestro
     * sitio) para que el cliente pague con Wallet, Efectivo, Transferencia o
     * Mercado Crédito -- métodos que el Payment Brick no ofrece de forma
     * confiable a un comprador anónimo/en sandbox. Tarjeta sigue siendo
     * exclusiva del Brick embebido (charge() arriba); por eso esto solo
     * aplica cuando el pedido tiene un único cobro (sin split MSI, que de
     * cualquier forma es un concepto exclusivo de tarjeta).
     */
    public function checkoutPro(Request $request, StoreOrder $order, MercadoPagoPayment $payment)
    {
        // El checkout lo llama con fetch(); el botón «Intentar de nuevo» de
        // incomplete() es un formulario normal.
        $fail = fn (string $message, int $status = 422) => $request->wantsJson()
            ? response()->json(['message' => $message], $status)
            : redirect()->route('checkout.payment.mercadopago.incomplete', $order->order_number)->with('error', $message);

        abort_unless($payment->store_order_id === $order->id, 404);
        abort_unless(session('checkout.mp_order_id') === $order->id, 404);

        if ($payment->status === 'approved') {
            return $request->wantsJson()
                ? response()->json(['message' => 'Este cobro ya fue aprobado.'], 422)
                : redirect()->route('checkout.payment.mercadopago.thanks', $order->order_number);
        }

        if ($notice = Products::discontinuedNotice($order->load('items.product')->items)) {
            return $fail($notice);
        }

        if ($order->payments()->count() > 1) {
            return $fail('Esta opción no está disponible para pedidos con más de un cobro.');
        }

        // Antes era Str::uuid() (nueva en cada llamada) -- si este endpoint
        // se llamara 2 veces para el MISMO intento (doble clic que burle el
        // disable del botón, reintento de red), Mercado Pago no tenía forma
        // de reconocerlo como la misma operación y creaba 2 Órdenes reales.
        // attempts se incrementa aquí (mismo patrón que charge()) para que
        // la clave sea estable dentro de ESTE intento pero cambie en un
        // reintento genuino después de un rechazo (attempts avanza).
        $payment->increment('attempts');
        $idempotencyKey = hash('sha256', $payment->id . '_' . $payment->attempts);

        try {
            $result = (new MercadoPagoPaymentService('checkout_pro'))->createOrder([
                'items' => [[
                    'id'         => $order->order_number,
                    'title'      => 'Pedido ' . $order->order_number,
                    'quantity'   => 1,
                    'unit_price' => (float) $payment->amount,
                ]],
                // Mismo separador "_" que charge() -- ProcessMercadoPagoWebhookJob
                // y el reconcile de thanks() dependen de este formato. No se
                // usa ":" porque la API de Orders rechaza external_reference
                // con ":" (confirmado en sandbox real).
                'external_reference' => $order->order_number . '_' . $payment->charge_group,
                'back_urls' => [
                    'success' => route('checkout.payment.mercadopago.thanks', $order->order_number),
                    'pending' => route('checkout.payment.mercadopago.thanks', $order->order_number),
                    'failure' => route('checkout.payment.mercadopago.thanks', $order->order_number),
                ],
                'payer_email' => $order->contact_email ?? null,
            ], $idempotencyKey);
        } catch (Throwable $e) {
            report($e);

            return $fail('No se pudo iniciar el pago con Mercado Pago. Intenta de nuevo.', 502);
        }

        $payment->update(['mp_preference_id' => $result['id']]);

        return $request->wantsJson()
            ? response()->json(['redirectUrl' => $result['checkout_url']])
            : redirect()->away($result['checkout_url']);
    }

    /**
     * Reintento de un cobro rechazado/cancelado, vía URL firmada (el
     * middleware 'signed' se aplica en la ruta). Renderiza la misma vista
     * del Brick pero en "modo reintento": solo ese cobro es interactivo, el
     * otro (si existe y ya está aprobado) se muestra de solo lectura.
     */
    public function retry(StoreOrder $order, MercadoPagoPayment $payment)
    {
        abort_unless($payment->store_order_id === $order->id, 404);

        if (! in_array($payment->status, ['rejected', 'cancelled'], true)) {
            return redirect()
                ->route('checkout.payment.mercadopago.thanks', $order->order_number)
                ->with('info', 'Este cobro ya no está disponible para reintento.');
        }

        $payments = $order->payments()->orderBy('charge_group')->get();

        return view('frontend.shop.checkout.pay-mercadopago', [
            'order'     => $order,
            'payments'  => $payments,
            // Mismo criterio que show() -- el reintento siempre es de Tarjeta.
            'publicKey' => MercadoPagoPaymentService::publicKeyFor('api'),
            'retryOnly' => $payment->id,
        ]);
    }
}
