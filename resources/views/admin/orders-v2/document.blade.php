@extends('admin.layouts.master')

{{--
    Pedidos v2 — documento (Crear / Editar en una sola pantalla). Diseño: Pedido-crear.dc.html (Editar = MODE 'editar').
    $doc = QV2_ORDER_DOC {mode, order:{…, items}, urls:{store, update, f4, fromQuote, show, index, delivery, status}, can, catalogs}.
    Cabecera, pestañas, barra de acciones, diálogos (inicio, entrega, estado) y guardado: orders-doc.js.
    Posiciones: partials/items (orders-items.js). Estilos: quotes-doc.css + quotes-items.css (compartidos) y orders-doc.css.
--}}
@php
    $mode = $doc['mode'] ?? ($mode ?? 'crear');
    $o = $doc['order'] ?? [];
    $u = $doc['urls'] ?? [];
    $can = $doc['can'] ?? [];
    $cat = $doc['catalogs'] ?? [];
    $isCreate = $mode === 'crear';
    $isEdit = $mode === 'editar';
    $oid = $o['id'] ?? null;
    $folio = $o['order_number'] ?? null;
    $status = $o['status'] ?? null;
    $isDraft = ! empty($o['is_draft']);
    $ro = ($o['editable'] ?? true) === false || ($isEdit && ($can['edit'] ?? true) === false);
    $index = $u['index'] ?? url('/admin/pedidos-v2');

    $f4 = function ($entity) use ($u) {
        $t = $u['f4'] ?? '';
        if ($t === '') return null;
        return str_contains($t, '__ENTITY__') ? str_replace('__ENTITY__', $entity, $t) : rtrim($t, '/') . '/' . $entity;
    };

    $title = $isCreate ? 'Nuevo pedido' : (($folio ?: 'Pedido') . ' · Editar');
    $breadcrumb = [
        ['label' => 'Ventas', 'url' => null],
        ['label' => 'Pedidos', 'url' => $index],
        ['label' => $isCreate ? 'Nuevo' : ($folio ?: 'Pedido'), 'url' => $isEdit ? ($u['show'] ?? null) : null],
    ];
    if ($isEdit) {
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    }

    $perm = ['sales-orders', $isCreate ? 'create' : 'edit'];
    if ($isCreate) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 0, 'href' => $index],
            ['id' => 'save-draft', 'label' => 'Guardar borrador', 'icon' => 'pencil', 'shortcut' => 'Ctrl+S', 'group' => 1, 'permission' => $perm,
                'tooltip' => 'Guardar borrador: el pedido queda como Borrador, sin pasar a almacén'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+Enter', 'group' => 1, 'primary' => true, 'permission' => $perm,
                'tooltip' => 'Guardar el pedido: queda Pendiente para almacén'],
            ['id' => 'ref', 'label' => 'Referencia…', 'icon' => 'copy-plus', 'group' => 2,
                'tooltip' => 'Crear con referencia a una cotización aceptada (copia cliente, partidas, precios, almacén y fechas)'],
            ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'group' => 2, 'enabled' => false, 'tooltip' => 'Descartar lo capturado'],
        ];
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 0, 'href' => $index],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'enabled' => false, 'permission' => $perm, 'tooltip' => 'Sin cambios por guardar'],
            ['id' => 'save-draft', 'label' => 'Guardar borrador', 'icon' => 'pencil', 'group' => 1, 'enabled' => $isDraft && ! $ro, 'permission' => $perm,
                'tooltip' => $isDraft ? 'Guardar los cambios y dejarlo como Borrador' : 'El pedido ya está confirmado: no regresa a Borrador'],
        ];
        if (! empty($u['show'])) {
            $actions[] = ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'shortcut' => 'Ctrl+E', 'group' => 1, 'href' => $u['show']];
        }
        $actions = array_merge($actions, [
            ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'group' => 2, 'enabled' => false, 'tooltip' => 'Descartar los cambios'],
            ['id' => 'deliver', 'label' => 'Registrar entrega…', 'icon' => 'package', 'group' => 3, 'enabled' => false, 'permission' => $perm,
                'tooltip' => 'Registrar entrega de la posición seleccionada (cantidad, fecha, remisión y almacén)'],
            ['id' => 'status', 'label' => 'Cambiar estado', 'icon' => 'flow', 'group' => 3, 'enabled' => ! $ro || $status !== 'cancelado', 'permission' => $perm,
                'tooltip' => 'Pendiente → En preparación · Cancelar pide motivo'],
        ]);
        if (! empty($u['service'])) {
            $svcDone = $o['service'] ?? null;
            $actions[] = ['id' => 'service', 'label' => 'Generar servicio', 'icon' => 'settings', 'group' => 3, 'permission' => $perm,
                'enabled' => ! $svcDone && $status !== 'cancelado' && ! $ro,
                'tooltip' => $svcDone ? 'El pedido ya tiene el servicio técnico ' . ($svcDone['number'] ?? '') . ' (pestaña Servicio técnico)'
                    : ($status === 'cancelado' ? 'El pedido está cancelado' : 'Genera la orden de servicio técnico del pedido con sus técnicos')];
        }
        if (! empty($u['classic'])) {
            $actions[] = ['id' => 'classic', 'label' => 'Vista clásica', 'icon' => 'layout', 'group' => 5, 'href' => $u['classic']];
        }
    }

    $statusLine = $isCreate
        ? 'Nuevo pedido · elige la cotización de referencia o «Sin referencia» y captura como en una cotización'
        : ($ro ? (($folio ?: 'Pedido') . ' · solo lectura en su estado actual') : null);

    $tabs = [
        ['comercial', 'Datos comerciales', 'm9 11 3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11'],
        ['entrega', 'Entrega', 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.3 7l8.7 5 8.7-5'],
        ['servicio', 'Servicio técnico', 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z'],
        ['notas', 'Notas', 'M12 20h9M16.38 3.62a1 1 0 0 1 3 3L7.37 18.64a2 2 0 0 1-.86.51l-2.87.84a.5.5 0 0 1-.62-.62l.84-2.87a2 2 0 0 1 .51-.86z'],
        ['status', 'Status', 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2'],
        ['registro', 'Registro', 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2'],
    ];
    $activeTab = in_array(request('cab'), array_column($tabs, 0), true) ? request('cab') : ($isEdit ? 'entrega' : 'comercial');
@endphp

@section('title', $title . ' · Pedidos')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/quotes-doc.css') }}?v={{ @filemtime(public_path('css/admin/sap/quotes-doc.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/quotes-items.css') }}?v={{ @filemtime(public_path('css/admin/sap/quotes-items.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/orders-doc.css') }}?v={{ @filemtime(public_path('css/admin/sap/orders-doc.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Ventas › Pedidos"
            :back="$index" :up="$index" :classic-url="$u['classic'] ?? null" :status="$statusLine" status-tone="info"
            find-scope="el pedido">
    <div class="qd od" id="odRoot" data-mode="{{ $mode }}" data-readonly="{{ $ro ? '1' : '0' }}" @if ($oid) data-order-id="{{ $oid }}" @endif>
        <form id="odForm" class="qd-form" novalidate onsubmit="return false" autocomplete="off">
            @include('admin.orders-v2.partials.head')
        </form>

        {{-- Avisos: errores de guardado (Ir al error), conflicto (409). Los llena orders-doc.js. --}}
        <div class="qd-banner" id="odBanner" role="alert" hidden></div>

        <div class="qd-items" id="odItems">
            @include('admin.orders-v2.partials.items')
        </div>
    </div>
</x-sap.page>

<script>window.SAP_TODAY = @json($doc['today'] ?? now()->toDateString()); window.QV2_ORDER_DOC = @json($doc);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-datepicker.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-datepicker.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/orders-items.js') }}?v={{ @filemtime(public_path('js/admin/sap/orders-items.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/orders-doc.js') }}?v={{ @filemtime(public_path('js/admin/sap/orders-doc.js')) }}"></script>
@endpush
