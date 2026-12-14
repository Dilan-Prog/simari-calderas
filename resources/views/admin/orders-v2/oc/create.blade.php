@extends('admin.layouts.master')

{{--
    Crear orden de compra desde la requisición (OrdenCompra-crear.dc.html). Solo pinta $oc
    (App\Http\Controllers\Backend\OrdersV2\PurchaseOrderController::page); la lógica vive en
    App\Services\Orders\RequisitionPurchaseService. Estilos: css/admin/sap/orders-oc.css · comportamiento: js/admin/sap/orders-oc.js
--}}

@php
    use Illuminate\Support\Facades\Route as R;

    $o = $oc['order'];
    $number = (string) $o['number'];
    $orderUrl = $oc['urls']['order'];
    $listUrl = $oc['urls']['index'] ?: $orderUrl;
    $quote = $o['quote'];

    $tonePal = [
        'ok' => '#15803d', 'warn' => '#a16207', 'bad' => '#b91c1c', 'info' => '#1d4ed8', 'brand' => '#c2410c', 'neu' => '#4b5563',
    ];
    $reqFg = $tonePal[$o['tone']] ?? '#4b5563';

    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'arrow-left', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $orderUrl,
            'iconOnly' => true, 'tooltip' => 'Atrás: regresa a la requisición ' . $number],
        ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'primary' => true,
            'tooltip' => 'Guardar la orden de compra (Ctrl+S)'],
        ['id' => 'oc-cancel', 'label' => 'Cancelar', 'icon' => 'x', 'group' => 2, 'href' => $orderUrl,
            'tooltip' => 'Cancelar: sale sin crear la orden de compra'],
    ];
    $breadcrumb = [
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Requisiciones', 'url' => $listUrl],
        ['label' => $number, 'url' => $orderUrl],
        ['label' => 'Crear orden de compra', 'url' => null],
    ];
    $statusLine = 'Crear orden de compra desde ' . $number . ' (' . $o['status'] . ') · elige proveedor, fecha requerida, almacén y condiciones (F4)';

    $search = 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3';
    $cal = 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z';
    $f4btn = function (string $label, string $d) {
        return '<button type="button" class="oc-sbtn" tabindex="-1" data-oc-open aria-label="' . e($label) . '" title="' . e($label) . '">'
            . '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"></path></svg></button>';
    };
@endphp

@section('title', 'Crear orden de compra · ' . $number)

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/orders-oc.css') }}?v={{ @filemtime(public_path('css/admin/sap/orders-oc.css')) }}">
@endpush

@section('content')
<x-sap.page :title="'Crear orden de compra · ' . $number" :breadcrumb="$breadcrumb" :actions="$actions" mode="crear"
            module="Ventas y CRM › Requisiciones" :back="$orderUrl" :up="$orderUrl" :status="$statusLine" status-tone="info"
            find-scope="la orden de compra">
    <x-slot:header>
        <section class="oc-head" aria-label="Encabezado de la orden de compra">
            <span class="oc-badge" aria-hidden="true">OC</span>
            <div class="oc-head__txt">
                <div class="oc-head__line">
                    <h1 class="oc-h1" data-oc-title>Nueva orden de compra</h1>
                    <span class="oc-stpill" data-oc-stpill title="Estado de la orden de compra"><i></i><span data-oc-st>Borrador</span></span>
                    <span class="oc-folio" data-oc-folio title="Folio de la orden de compra (siguiente folio)">{{ $oc['folio'] }}</span>
                </div>
                <div class="oc-head__chips">
                    <span>Requisición <a class="lnk oc-mono" href="{{ $orderUrl }}">{{ $number }}</a> <b class="oc-reqst" style="color: {{ $reqFg }};" data-oc-reqst>· {{ $o['status'] }}</b></span>
                    @if ($quote)
                        <span>Cotización @if ($quote['href'])<a class="lnk oc-mono" href="{{ $quote['href'] }}">{{ $quote['number'] }}</a>@else<span class="oc-mono">{{ $quote['number'] }}</span>@endif · {{ $quote['status'] }}</span>
                    @endif
                    <span>Cliente <b class="oc-strong">{{ $o['customer'] ?: '—' }}</b></span>
                </div>
            </div>
            <div class="oc-tiles" aria-label="Totales">
                <span class="oc-tile" title="Posiciones incluidas"><span class="oc-tile__l">Posiciones</span><b class="oc-tile__v" data-oc-kpi="n">0</b></span>
                <span class="oc-tile" title="Subtotal"><span class="oc-tile__l">Subtotal</span><b class="oc-tile__v" data-oc-kpi="sub">$0.00</b></span>
                <span class="oc-tile" title="Total con IVA"><span class="oc-tile__l">Total con IVA</span><b class="oc-tile__v is-brand" data-oc-kpi="tot">$0.00</b></span>
            </div>
        </section>
    </x-slot:header>

    <div class="oc-body" id="ocRoot">
        <div class="oc-ok" role="status" data-oc-saved hidden>
            <b data-oc-saved-txt></b>
            <a class="lnk" href="{{ $orderUrl }}" data-oc-link-order>Ver la requisición</a>
            @if ($oc['urls']['poIndex'])<a class="lnk" href="{{ $oc['urls']['poIndex'] }}" data-oc-link-po>Ir a Órdenes de compra</a>@endif
        </div>
        <div class="oc-err" role="alert" data-oc-err hidden><b>No se guardó. Revisa:</b> <span data-oc-err-txt></span></div>

        <div class="oc-grid">
            <section class="oc-card oc-card--8" aria-label="Datos de la orden de compra">
                <div class="oc-card__h"><span class="oc-card__t">Datos de la orden de compra</span></div>
                <div class="oc-card__b">
                    <div class="oc-form">
                        <div class="oc-f" data-oc-field="supplier_id">
                            <label class="oc-l" for="oc-sup">Proveedor <span class="oc-req" aria-hidden="true">*</span></label>
                            <span class="oc-ctl">
                                <input id="oc-sup" class="oc-in is-pick" readonly placeholder="Elegir… (F4)" aria-haspopup="dialog" aria-invalid="false"
                                       data-oc-f4="sup" title="Proveedor · clic, F4 o Alt+↓ abre la ayuda de búsqueda">
                                {!! $f4btn('Buscar proveedor (F4)', $search) !!}
                            </span>
                            <span class="oc-fe" role="alert" data-oc-fe hidden></span>
                        </div>
                        <div class="oc-f">
                            <span class="oc-l">Fecha de la orden</span>
                            <span class="oc-ro" title="{{ $oc['todayText'] }}">{{ $oc['todayText'] }}</span>
                        </div>
                        <div class="oc-f" data-oc-field="expected_delivery_date">
                            <label class="oc-l" for="oc-date">Fecha requerida <span class="oc-req" aria-hidden="true">*</span></label>
                            <span class="oc-ctl">
                                <input id="oc-date" class="oc-in is-num" value="{{ $oc['dateDefault'] }}" placeholder="DD/MM/AAAA" maxlength="10" inputmode="numeric"
                                       aria-invalid="false" aria-haspopup="dialog" data-oc-date title="Fecha requerida · DD/MM/AAAA · F4 o Alt+↓ abre el calendario">
                                {!! $f4btn('Abrir calendario · Fecha requerida (F4)', $cal) !!}
                            </span>
                            <span class="oc-fe" role="alert" data-oc-fe hidden></span>
                        </div>
                        <div class="oc-f" data-oc-field="warehouse_id">
                            <label class="oc-l" for="oc-wh">Almacén de recepción <span class="oc-req" aria-hidden="true">*</span></label>
                            <span class="oc-ctl">
                                <input id="oc-wh" class="oc-in is-pick" readonly placeholder="Elegir… (F4)" aria-haspopup="dialog" aria-invalid="false"
                                       data-oc-f4="wh" title="Almacén de recepción · clic, F4 o Alt+↓ abre la ayuda de búsqueda">
                                {!! $f4btn('Buscar almacén de recepción (F4)', $search) !!}
                            </span>
                            <span class="oc-fe" role="alert" data-oc-fe hidden></span>
                        </div>
                        <div class="oc-f" data-oc-field="payment_terms">
                            <label class="oc-l" for="oc-pay">Condiciones de pago <span class="oc-req" aria-hidden="true">*</span></label>
                            <span class="oc-ctl">
                                <input id="oc-pay" class="oc-in is-pick" readonly placeholder="Elegir… (F4)" aria-haspopup="dialog" aria-invalid="false"
                                       data-oc-f4="pay" title="Condiciones de pago · clic, F4 o Alt+↓ abre la ayuda de búsqueda">
                                {!! $f4btn('Buscar condiciones de pago (F4)', $search) !!}
                            </span>
                            <span class="oc-fe" role="alert" data-oc-fe hidden></span>
                        </div>
                        <div class="oc-f">
                            <span class="oc-l">Moneda</span>
                            <span class="oc-ro" title="{{ $o['currencyText'] }}">{{ $o['currencyText'] }}</span>
                        </div>
                        <div class="oc-f">
                            <span class="oc-l">Referencia interna</span>
                            <span class="oc-ro oc-mono" title="{{ $number }}">{{ $number }}</span>
                        </div>
                        <div class="oc-f">
                            <label class="oc-l" for="oc-note">Notas</label>
                            <input id="oc-note" class="oc-in" maxlength="2000" placeholder="Opcional" data-oc-note>
                        </div>
                    </div>
                </div>
            </section>

            <section class="oc-card oc-card--4" aria-label="Origen">
                <div class="oc-card__h"><span class="oc-card__t">Origen</span></div>
                <div class="oc-card__b">
                    <div class="oc-origin">
                        <span class="oc-l">Requisición</span><span class="oc-ro oc-mono" data-oc-origin-req title="{{ $number }} · {{ $o['status'] }}">{{ $number }} · {{ $o['status'] }}</span>
                        <span class="oc-l">Cotización</span><span class="oc-ro oc-mono">{{ $quote ? $quote['number'] . ' · ' . $quote['status'] : '—' }}</span>
                        <span class="oc-l">Cliente</span><span class="oc-ro" title="{{ $o['customer'] }}">{{ $o['customer'] ?: '—' }}</span>
                        <span class="oc-l">Entrega al cliente</span><span class="oc-ro">{{ $o['committed'] ?: '—' }}</span>
                    </div>
                    <p class="oc-note">Al guardar, la requisición pasa a «En orden de compra» y la OC queda ligada a ella.</p>
                </div>
            </section>

            <section class="oc-card oc-card--12" aria-label="Posiciones">
                <div class="oc-card__h"><span class="oc-card__t">Posiciones</span><span class="oc-card__n" data-oc-kpi="lines">0 posiciones</span></div>
                <div class="oc-card__b">
                    <div class="oc-tbl" role="table" aria-label="Posiciones de la orden de compra">
                        <div class="oc-tr oc-tr--h" role="row">
                            <span role="columnheader" aria-label="Incluir"></span>
                            <span role="columnheader" class="is-r">Pos</span>
                            <span role="columnheader">Material</span>
                            <span role="columnheader">Descripción</span>
                            <span role="columnheader" class="is-r">Cant. requerida</span>
                            <span role="columnheader" class="is-r" title="Pendiente de pedir al proveedor">Cant. pendiente</span>
                            <span role="columnheader" class="is-r" title="Cantidad de esta orden de compra (0 = la posición no va)">Cantidad OC</span>
                            <span role="columnheader">UM</span>
                            <span role="columnheader" class="is-r" title="Editable · viene del costo del proveedor">Precio unit.</span>
                            <span role="columnheader" class="is-r">Importe</span>
                        </div>
                        <div data-oc-rows></div>
                        <div class="oc-tfoot" role="row">
                            <span data-oc-kpi="lines2">0 posiciones</span>
                            <span>Subtotal <b data-oc-kpi="sub2">$0.00</b></span>
                            <span>IVA {{ rtrim(rtrim(number_format($oc['taxRate'], 2), '0'), '.') }} % <b data-oc-kpi="iva">$0.00</b></span>
                            <span>Total <b class="oc-tot" data-oc-kpi="tot2">$0.00</b></span>
                        </div>
                    </div>
                    @if ($oc['svcNote'] !== '')
                        <p class="oc-svc">{{ $oc['svcNote'] }}</p>
                    @endif
                </div>
            </section>
        </div>
    </div>
</x-sap.page>
<script>window.SAP_TODAY = @json($oc['today']); window.SAP_ORDER_OC = @json($oc);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-datepicker.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-datepicker.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/orders-oc.js') }}?v={{ @filemtime(public_path('js/admin/sap/orders-oc.js')) }}"></script>
@endpush
