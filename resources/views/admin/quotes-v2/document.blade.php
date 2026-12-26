@extends('admin.layouts.master')

{{--
    Cotizaciones v2 — documento (Crear / Editar / Ver en una sola pantalla). Diseño aprobado:
    Cotizacion-crear.dc.html y Cotizacion-editar.dc.html. $doc = QuoteV2Presenter::document() + urls.
    Cabecera, 13 pestañas, barra de acciones y guardado: quotes-doc.js. Posiciones: partials/items (quotes-items.js).
--}}
@php
    $q = $doc['quote'];
    $d = $doc['defaults'];
    $u = $doc['urls'];
    $cat = $doc['catalogs'];
    $perm = $doc['permissions'];
    $isCreate = $mode === 'crear';
    $isView = $mode === 'ver';
    $isEdit = $mode === 'editar';
    $ro = $isView || empty($q['editable']);
    $qid = $q['id'] ?? null;
    $folio = $q['quote_number'] ?? null;
    $status = $q['status'] ?? null;
    $hasOrder = ! empty($q['sales_orders']) && count($q['sales_orders']) > 0;

    // Valor del documento, o el predeterminado en Crear.
    $val = function ($k, $def = null) use ($q) {
        return (array_key_exists($k, $q) && $q[$k] !== null && $q[$k] !== '') ? $q[$k] : $def;
    };
    $f4 = fn ($entity) => str_replace('__ENTITY__', $entity, $u['f4']);
    $kv = fn ($map, $code) => ($code !== null && $code !== '' && isset($map[$code])) ? ($code . ' · ' . $map[$code]) : null;
    $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

    $v = [
        'currency' => $val('currency', $d['currency']),
        'exchange_rate' => $val('exchange_rate', $d['exchange_rate']),
        'tax_rate' => $isCreate ? $d['tax_rate'] : $val('tax_rate', $d['tax_rate']),
        'isr' => $num($val('isr_retention_rate', 0)),
        'discount_percent' => $val('discount_percent', $isCreate ? 0 : null),
        'valid_until' => $val('valid_until', $isCreate ? $d['valid_until'] : null),
        'delivery_time' => $val('delivery_time', ''), // texto anterior (solo lectura)
        'delivery_date' => $val('delivery_date', null),
        'warranty' => $val('warranty', $isCreate ? $d['warranty'] : null),
        'payment_terms' => $val('payment_terms', $isCreate ? '50 % de anticipo y 50 % contra entrega' : ''),
        'notes' => $val('notes', ''),
        'internal_notes' => $val('internal_notes', ''),
        'cfdi_use' => $val('cfdi_use', $isCreate ? 'G03' : null),
        'tax_regime' => $val('tax_regime'),
        'fiscal_zip' => $val('fiscal_zip', ''),
        'sat_payment_method' => $val('sat_payment_method', $isCreate ? $d['sat_payment_method'] : null),
        'sat_payment_form' => $val('sat_payment_form', $isCreate ? $d['sat_payment_form'] : null),
        'credit_days' => $val('credit_days', $isCreate ? 0 : null),
        'advance_percent' => $val('advance_percent', $isCreate ? 50 : null),
        'shipping_method' => $val('shipping_method', $isCreate ? $d['shipping_method'] : null),
        'shipping_carrier' => $val('shipping_carrier'),
        'shipping_cost' => $val('shipping_cost'),
        'rfc' => $val('guest_rfc', $q['customer']['rfc'] ?? ''),
    ];
    $isrMap = $cat['isr_rates'];
    $currencyLabels = ['MXN' => 'MXN · Peso mexicano', 'USD' => 'USD · Dólar estadounidense'];

    $title = $isCreate ? 'Nueva cotización' : ($folio . ($isEdit ? ' · Editar' : ''));
    $breadcrumb = [
        ['label' => 'Ventas', 'url' => null],
        ['label' => 'Cotizaciones', 'url' => $u['index']],
        ['label' => $isCreate ? 'Nueva' : $folio, 'url' => $isEdit ? ($u['show'] ?? null) : null],
    ];
    if ($isEdit) {
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    }

    // Cambiar estado (PATCH admin.quotes.update-status): [id, texto, atajo, ícono, deshabilitada]
    $statusMenu = [];
    foreach (['sent' => 'Marcar como enviada', 'accepted' => 'Tratada completamente · generar requisición', 'rejected' => 'Rechazada', 'expired' => 'Validez vencida'] as $sk => $sl) {
        $statusMenu[] = [$sk, $sl, null, null, $sk === $status];
    }
    $deleteHref = $qid ? ($u['index'] . '?eliminar=' . $qid) : null;
    $canSend = $qid && in_array($status, ['draft', 'sent'], true);

    if ($isCreate) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 0, 'href' => $u['index']],
            ['id' => 'save-draft', 'label' => 'Guardar borrador', 'icon' => 'pencil', 'shortcut' => 'Ctrl+S', 'group' => 1, 'tooltip' => 'Guardar borrador: no se envía al cliente'],
            ['id' => 'save-send', 'label' => 'Guardar y enviar al cliente', 'icon' => 'external', 'shortcut' => 'Ctrl+Enter', 'group' => 1, 'primary' => true, 'permission' => ['quotes', 'edit']],
            ['id' => 'pdf', 'label' => 'Vista previa PDF', 'icon' => 'preview', 'shortcut' => 'Ctrl+Shift+P', 'group' => 1],
            ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Descartar los cambios'],
            ['id' => 'followup', 'label' => 'Dar seguimiento', 'icon' => 'flow', 'group' => 2, 'enabled' => false, 'tooltip' => 'Disponible al guardar la cotización'],
        ];
    } elseif ($isEdit) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 0, 'href' => $u['index']],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'enabled' => false, 'tooltip' => 'Sin cambios por guardar'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'shortcut' => 'Ctrl+E', 'group' => 1, 'href' => $u['show']],
            ['id' => 'pdf', 'label' => 'Vista previa PDF', 'icon' => 'preview', 'shortcut' => 'Ctrl+Shift+P', 'group' => 2],
            ['id' => 'send', 'label' => $status === 'draft' ? 'Enviar al cliente' : 'Reenviar al cliente', 'icon' => 'external', 'group' => 2, 'enabled' => (bool) $canSend, 'permission' => ['quotes', 'edit'],
                'tooltip' => $canSend ? 'Envía el PDF por correo al cliente' : 'Solo se envían borradores y enviadas'],
            ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'group' => 2, 'enabled' => false, 'tooltip' => 'Descartar los cambios'],
            ['id' => 'copy', 'label' => 'Copiar como nueva', 'icon' => 'copy', 'shortcut' => 'Ctrl+D', 'group' => 3, 'permission' => ['quotes', 'create']],
            ['id' => 'status', 'label' => 'Cambiar estado', 'icon' => 'flow', 'group' => 3, 'primary' => true, 'menu' => $statusMenu, 'permission' => ['quotes', 'edit']],
            ['id' => 'followup', 'label' => 'Ver seguimiento', 'icon' => 'history', 'group' => 3],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'href' => $deleteHref, 'permission' => ['quotes', 'delete'],
                'tooltip' => 'Eliminar: cancelar (Rechazada) o marcar como vencida, con Deshacer'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 5, 'iconOnly' => true],
        ];
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 0, 'href' => $u['index']],
        ];
        if (! empty($q['editable']) && ! empty($u['edit'])) {
            $actions[] = ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'shortcut' => 'Ctrl+E', 'group' => 1, 'href' => $u['edit'], 'permission' => ['quotes', 'edit']];
        }
        $actions = array_merge($actions, [
            ['id' => 'pdf', 'label' => 'Vista previa PDF', 'icon' => 'preview', 'shortcut' => 'Ctrl+Shift+P', 'group' => 2],
            ['id' => 'send', 'label' => $status === 'draft' ? 'Enviar al cliente' : 'Reenviar al cliente', 'icon' => 'external', 'group' => 2, 'enabled' => (bool) $canSend, 'permission' => ['quotes', 'edit'],
                'tooltip' => $canSend ? 'Envía el PDF por correo al cliente' : 'Solo se envían borradores y enviadas'],
            ['id' => 'copy', 'label' => 'Copiar como nueva', 'icon' => 'copy', 'shortcut' => 'Ctrl+D', 'group' => 3, 'permission' => ['quotes', 'create']],
            ['id' => 'status', 'label' => 'Cambiar estado', 'icon' => 'flow', 'group' => 3, 'primary' => true, 'menu' => $statusMenu, 'permission' => ['quotes', 'edit']],
            ! empty($u['followUp']) && ! empty($perm['followup'])
                ? ['id' => 'followup', 'label' => 'Dar seguimiento', 'icon' => 'flow', 'group' => 3, 'tooltip' => 'Dar seguimiento: pasa a la Bandeja de leads']
                : ['id' => 'followup', 'label' => 'Ver seguimiento', 'icon' => 'history', 'group' => 3],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'href' => $deleteHref, 'permission' => ['quotes', 'delete'],
                'tooltip' => 'Eliminar: cancelar (Rechazada) o marcar como vencida, con Deshacer'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 5, 'iconOnly' => true],
        ]);
    }

    $statusLine = $isCreate
        ? 'Nueva cotización · captura la cabecera, las partidas en la rejilla y el detalle de cada posición en una sola pantalla'
        : ($isView ? ($folio . ' · ' . ($q['status_label'] ?? '') . ($q['editable'] ? ' · «Editar» para modificarla' : ' · solo lectura en su estatus actual')) : null);

    $tabs = [
        ['condiciones', 'Condiciones comerciales', 'M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'],
        ['facturacion', 'Facturación (CFDI)', 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M16 13H8M16 17H8M10 9H8'],
        ['cxc', 'Cuentas por cobrar', 'M2 7h20v10H2zM12 12h.01M6 12h.01M18 12h.01'],
        ['envio', 'Envío / Dirección', 'M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2M15 18H9M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14M7 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM17 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z'],
        ['interlocutor', 'Interlocutor / Contacto', 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75'],
        ['pedido', 'Requisición y entrega', 'M16.5 9.4 7.55 4.24M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16ZM3.27 6.96 12 12.01l8.73-5.05M12 22.08V12'],
        ['servicio', 'Servicio técnico', 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z'],
        ['proyecto', 'Proyecto', 'M3 3v18h18M7 16l4-4 4 4 5-5'],
        ['seguimiento', 'Seguimiento', 'M22 12h-4l-3 9L9 3l-3 9H2'],
        ['aprobacion', 'Aprobación', 'M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1zM9 12l2 2 4-4'],
        ['status', 'Status', 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2'],
        ['documentos', 'Documentos', 'M21.44 11.05 12.25 20.24a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48'],
        ['historial', 'Historial', 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2'],
    ];
    $activeTab = in_array(request('cab'), array_column($tabs, 0), true) ? request('cab') : 'condiciones';
@endphp

@section('title', $title . ' · Cotizaciones')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/quotes-doc.css') }}?v={{ @filemtime(public_path('css/admin/sap/quotes-doc.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Ventas › Cotizaciones"
            :back="$u['index']" :up="$u['index']" :classic-url="$u['classic']" :status="$statusLine" status-tone="info"
            find-scope="la cotización">
    <div class="qd" id="qdRoot" data-mode="{{ $mode }}" data-readonly="{{ $ro ? '1' : '0' }}" @if ($qid) data-quote-id="{{ $qid }}" @endif>
        <form id="qdForm" class="qd-form" novalidate onsubmit="return false" autocomplete="off">
            @include('admin.quotes-v2.partials.head')
        </form>

        {{-- Avisos: errores de guardado (Ir al error), éxito, conflicto (409). Los llena quotes-doc.js. --}}
        <div class="qd-banner" id="qdBanner" role="alert" hidden></div>

        {{-- Zona 2 y 3 · Posiciones (rejilla, detalle de posición y totales): agente ITEMS. --}}
        {{-- Con la pestaña «Servicio técnico» activa, la lista de técnicos (partials/techs) ocupa este lugar. --}}
        {{-- Pestaña Documentos: partidas (60 %) y a la derecha Descargas + PDF (40 %). --}}
        <div class="qd-itemsrow {{ $activeTab === 'documentos' ? 'is-docs' : '' }}" id="qdItemsRow">
            <div class="qd-items" id="qdItems">
                @includeIf('admin.quotes-v2.partials.items', ['doc' => $doc])
                @include('admin.quotes-v2.partials.techs')
            </div>
            @include('admin.quotes-v2.partials.docside')
        </div>
    </div>
</x-sap.page>
@include('admin.quotes-v2._tour')

<script>window.SAP_TODAY = @json($doc['today']); window.QV2_DOC = @json($doc);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-datepicker.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-datepicker.js')) }}"></script>
    {{-- partials/items carga quotes-items.js (y su CSS); si no lo hizo, se carga aquí, siempre antes de quotes-doc.js. --}}
    @if (file_exists(public_path('js/admin/sap/quotes-items.js')))
        <script>if (!window.QuotesItems) document.write('<script src="{{ asset('js/admin/sap/quotes-items.js') }}?v={{ @filemtime(public_path('js/admin/sap/quotes-items.js')) }}"><\/script>');</script>
    @endif
    <script src="{{ asset('js/admin/sap/quotes-techs.js') }}?v={{ @filemtime(public_path('js/admin/sap/quotes-techs.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/quotes-help.js') }}?v={{ @filemtime(public_path('js/admin/sap/quotes-help.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/quotes-doc.js') }}?v={{ @filemtime(public_path('js/admin/sap/quotes-doc.js')) }}"></script>
@endpush
