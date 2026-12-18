{{-- ÓRDENES DE COMPRA: OC al proveedor creadas desde esta requisición (purchase_orders.sales_order_id) y sus posiciones. --}}
@php
    $pu = $page['purchase'] ?? [];
    $poRows = $pu['rows'] ?? [];
    $poLines = $pu['lines'] ?? [];
    $poCreate = $urls['purchaseOrder'] ?? null;
@endphp
<div class="ov-grid">
    <section class="ov-box ov-s12" aria-label="Órdenes de compra">
        <div class="ov-box__hd">
            <span class="ov-box__t">Órdenes de compra</span>
            <span class="ov-box__r">
                <span class="ov-count">{{ count($poRows) }}</span>
                @if ($poCreate)
                    <a class="lnk" href="{{ $poCreate }}" title="Crear Orden de Compra con las posiciones pendientes">Crear Orden de Compra…</a>
                @endif
            </span>
        </div>
        <div class="ov-box__bd">
            <div class="ov-alv" role="table" aria-label="Órdenes de compra de la requisición">
                <div class="ov-alv__hd ov-cols-po" role="row">
                    <span class="ov-c" role="columnheader">Orden de compra</span><span class="ov-c" role="columnheader">Proveedor</span>
                    <span class="ov-c" role="columnheader">Fecha</span><span class="ov-c" role="columnheader">Requerida</span>
                    <span class="ov-c" role="columnheader">Condiciones</span><span class="ov-c r" role="columnheader">Total</span>
                    <span class="ov-c" role="columnheader">Estado</span>
                </div>
                @foreach ($poRows as $w)
                    @php $wp = $pill($w['status_tone'] ?? 'neu'); @endphp
                    <div class="ov-alv__row dv-row ov-cols-po" role="row">
                        <span class="ov-c mono b7" role="cell">@if (! empty($w['href']))<a class="lnk" href="{{ $w['href'] }}">{{ $w['number'] }}</a>@else{{ $w['number'] }}@endif</span>
                        <span class="ov-c" role="cell" title="{{ $w['supplier'] ?? '' }}">{{ $txt($w['supplier'] ?? null) }}</span>
                        <span class="ov-c mute" role="cell">{{ $txt($w['order_date_txt'] ?? null) }}</span>
                        <span class="ov-c mute" role="cell">{{ $txt($w['expected_txt'] ?? null) }}</span>
                        <span class="ov-c" role="cell" title="{{ $w['payment_terms'] ?? '' }}">{{ $txt($w['payment_terms'] ?? null) }}</span>
                        <span class="ov-c r b7" role="cell">{{ $money($w['total'] ?? null) }}</span>
                        <span class="ov-c" role="cell" title="{{ $w['status_hint'] ?? '' }}"><span class="ov-pill" style="color: {{ $wp['fg'] }}; background: {{ $wp['bg'] }};"><i style="background: {{ $wp['dot'] }};"></i>{{ $w['status_label'] ?? '' }}</span></span>
                    </div>
                @endforeach
                @if (! $poRows)
                    <div class="ov-alv__empty">
                        @if ($poCreate)
                            Sin orden de compra. Usa «Crear Orden de Compra» para pedir al proveedor el material de esta requisición.
                        @elseif (($h['status']['key'] ?? '') === 'pendiente')
                            Sin orden de compra: primero aprueba la requisición.
                        @else
                            Sin orden de compra.
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </section>
    @if ($poLines)
        <section class="ov-box ov-s12" aria-label="Posiciones de las órdenes de compra">
            <div class="ov-box__hd"><span class="ov-box__t">Posiciones en orden de compra</span><span class="ov-box__r"><span class="ov-count">{{ count($poLines) }}</span></span></div>
            <div class="ov-box__bd">
                <div class="ov-alv" role="table" aria-label="Posiciones de las órdenes de compra">
                    <div class="ov-alv__hd ov-cols-pol" role="row">
                        <span class="ov-c" role="columnheader">OC</span><span class="ov-c r" role="columnheader">Pos</span><span class="ov-c" role="columnheader">Material</span>
                        <span class="ov-c" role="columnheader">Descripción</span><span class="ov-c r" role="columnheader">Cantidad</span>
                        <span class="ov-c r" role="columnheader">Precio</span><span class="ov-c r" role="columnheader">Importe</span>
                    </div>
                    @foreach ($poLines as $x)
                        <div class="ov-alv__row dv-row ov-cols-pol" role="row">
                            <span class="ov-c mono" role="cell">{{ $x['po'] }}</span><span class="ov-c r b7" role="cell">{{ $x['pos'] }}</span>
                            <span class="ov-c mono" role="cell">{{ $txt($x['sku'] ?? null) }}</span><span class="ov-c" role="cell" title="{{ $x['name'] ?? '' }}">{{ $txt($x['name'] ?? null) }}</span>
                            <span class="ov-c r b7" role="cell">{{ $qty($x['qty'] ?? null) }}</span><span class="ov-c r" role="cell">{{ $money($x['unit_price'] ?? null) }}</span>
                            <span class="ov-c r b7" role="cell">{{ $money($x['amount'] ?? null) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</div>
