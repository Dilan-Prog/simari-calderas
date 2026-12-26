{{-- Pedido creado pero sin pagar: el cliente volvió de Mercado Pago sin terminar
     (MercadoPagoCheckoutController::incomplete()). --}}
@extends('frontend.shop.layouts.master')

@php
    $shopVite = ['resources/css/frontend/shop/checkout.css', 'resources/js/frontend/shop/base.js'];
@endphp

@section('title', 'Falta completar tu pago — Equiterm Industries')

@section('content')
<div class="eq-checkout" data-clarity-mask="True">
    <div class="checkout-confirmation">
        <div class="checkout-confirmation__icon checkout-confirmation__icon--warning">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 7v6m0 4h.01" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>
        <h1 class="checkout-confirmation__title">Tu pago no se completó</h1>
        <p class="checkout-confirmation__folio">Tu pedido <strong>{{ $storeOrder->order_number }}</strong> sigue guardado.</p>
        <p class="checkout-confirmation__text">
            {{ $canChangeMethod ? 'Puedes intentarlo de nuevo o elegir otra forma de pago, sin volver a llenar tus datos.' : 'Puedes intentarlo de nuevo sin volver a llenar tus datos.' }}
        </p>

        @if (session('error'))
            <div class="checkout-alert checkout-alert--error" role="alert">{{ session('error') }}</div>
        @endif

        <div class="checkout-confirmation__items">
            @foreach ($storeOrder->items as $item)
                <div class="checkout-confirmation__item">
                    <div class="checkout-confirmation__item-img">
                        @if ($item->product?->images->first())
                            <img src="{{ $item->product->images->first()->url }}" alt="{{ $item->product_name }}">
                        @endif
                    </div>
                    <div class="checkout-confirmation__item-info">
                        <div class="checkout-confirmation__item-name">{{ $item->product_name }}</div>
                        <div class="checkout-confirmation__item-sku">{{ $item->product_sku }} · Cantidad {{ $item->quantity }}</div>
                    </div>
                    <div class="checkout-confirmation__item-total">${{ number_format($item->line_total, 2) }}</div>
                </div>
            @endforeach
        </div>

        <div class="checkout-confirmation__totals">
            <div class="checkout-summary__row checkout-summary__row--total" style="margin-bottom:0;">
                <span>Total a pagar (IVA incluido)</span>
                <span>${{ number_format($storeOrder->total, 2) }} {{ $storeOrder->currency }}</span>
            </div>
        </div>

        <div class="checkout-confirmation__actions">
            <form method="POST" action="{{ route('checkout.payment.mercadopago.checkout-pro', [$storeOrder->order_number, $payment->id]) }}"
                onsubmit="this.querySelector('button').disabled = true">
                @csrf
                <button type="submit" class="checkout-confirmation__link">Intentar de nuevo</button>
            </form>
            @if ($canChangeMethod)
                <form method="POST" action="{{ route('checkout.payment.mercadopago.change-method', $storeOrder->order_number) }}"
                    onsubmit="this.querySelector('button').disabled = true">
                    @csrf
                    <button type="submit" class="checkout-confirmation__link checkout-confirmation__link--secondary">Cambiar método de pago</button>
                </form>
            @endif
            <a href="{{ route('catalog.index') }}" class="checkout-confirmation__link checkout-confirmation__link--secondary">Volver al catálogo</a>
        </div>
    </div>
</div>
<script>
    // «Atrás» desde Mercado Pago: el botón no debe quedarse deshabilitado.
    window.addEventListener('pageshow', (e) => { if (e.persisted) window.location.reload(); });
</script>
@endsection
