@extends('admin.layouts.master')

{{-- Traspasos de almacén v2 · Ficha (Crear / Ver / Editar). Porte de la ficha de Logistica-warehouse-transfers.dc.html
     (M.head, M.tabs, M.form, M.validate). Editar solo en borrador; un traspaso enviado se recibe o se cancela.
     Reutiliza los estilos y campos de la ficha de Cuentas por pagar (pyf-*, _field, _kv) y la hoja de posiciones de
     Documentos de inventario (ivd-sheet) para las partidas con lupa F4 de producto. --}}
@php
    use App\Http\Controllers\Backend\WarehouseTransfersV2\ListController as TL;
    use App\Support\SapDate;

    $isCreate = $mode === 'crear';
    $isEdit = $mode === 'editar';
    $ro = $mode === 'ver';
    $id = $t->id;
    $st = $t->status ?: 'borrador';
    [$stLabel, $stTone] = TL::STATUSES[$st] ?? ['Borrador', 'neu'];
    $tones = ['ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'], 'info' => ['#1d4ed8', '#e8effd', '#2563eb']];
    $tone = $tones[$stTone];
    $user = auth()->user();
    $can = fn ($a) => $user && $user->hasPermission('warehouse-transfers', $a);

    $indexUrl = route('admin.warehouse-transfers-v2.index');
    $showUrl = $id ? route('admin.warehouse-transfers-v2.show', $id) : null;
    $editUrl = $id ? route('admin.warehouse-transfers-v2.edit', $id) : null;
    $createUrl = route('admin.warehouse-transfers-v2.create');

    $whName = collect($allWarehouses)->pluck('label', 'value');
    $fromName = $t->fromWarehouse?->name ?? '—';
    $toName = $t->toWarehouse?->name ?? '—';
    $title = $isCreate ? 'Nuevo traspaso' : 'Traspaso ' . $t->number;
    $breadcrumb = [['label' => 'Logística', 'url' => null], ['label' => 'Traspasos de almacén', 'url' => $indexUrl], ['label' => $isCreate ? 'Nuevo' : $t->number, 'url' => null]];

    $nLines = count($lines);
    $nDiffs = count($diffs);
    $canEditDoc = $st === 'borrador';
    if ($ro) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Traspasos'],
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'shortcut' => 'Ctrl+N', 'group' => 1, 'href' => $createUrl, 'permission' => ['warehouse-transfers', 'create'], 'tooltip' => 'Nuevo traspaso'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $canEditDoc ? $editUrl : null, 'enabled' => $canEditDoc, 'permission' => ['warehouse-transfers', 'edit'],
                'tooltip' => $canEditDoc ? 'Editar el borrador' : 'Un traspaso enviado ya no se edita: se cancela o se recibe'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => $createUrl . '?copiar=' . $id, 'permission' => ['warehouse-transfers', 'create'], 'tooltip' => 'Nuevo borrador con el mismo origen, destino y partidas'],
            ['id' => 'ship', 'label' => 'Enviar', 'icon' => 'arrow-up', 'group' => 2, 'enabled' => $st === 'borrador', 'permission' => ['warehouse-transfers', 'edit'],
                'tooltip' => $st === 'borrador' ? 'Enviar: descuenta del origen y queda en tránsito' : 'Solo se envía un traspaso en borrador'],
            ['id' => 'receive', 'label' => 'Confirmar recepción', 'icon' => 'check', 'group' => 2, 'enabled' => $st === 'en_transito', 'permission' => ['warehouse-transfers', 'edit'],
                'tooltip' => $st === 'en_transito' ? 'Confirmar recepción: entra al almacén destino (pestaña Recepción)' : 'Solo se recibe un traspaso en tránsito'],
            ['id' => 'cancel-doc', 'label' => 'Cancelar traspaso', 'icon' => 'x', 'group' => 2, 'enabled' => in_array($st, ['borrador', 'en_transito'], true), 'permission' => ['warehouse-transfers', 'edit'],
                'tooltip' => $st === 'en_transito' ? 'Cancelar: el stock regresa al origen' : ($st === 'borrador' ? 'Cancelar el borrador' : 'Ya no se puede cancelar')],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'shortcut' => 'Supr', 'group' => 3, 'danger' => true, 'permission' => ['warehouse-transfers', 'delete'],
                'tooltip' => 'Eliminar: solo traspasos en borrador (pide confirmación)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 4, 'tooltip' => 'Actualizar (F5)'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 4, 'tooltip' => 'Imprimir la ficha (Ctrl+P)'],
        ];
    } else {
        $actions = array_values(array_filter([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $showUrl ?: $indexUrl, 'tooltip' => 'Atrás'],
            $isEdit ? ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'href' => $showUrl, 'tooltip' => 'Ver sin editar'] : null,
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'tooltip' => 'Guardar el borrador (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'href' => $showUrl ?: $indexUrl, 'tooltip' => 'Cancelar: salir sin guardar'],
        ]));
    }

    $keys = [
        ['Solicitó', $isCreate ? 'Tú' : TL::userName($t->requestedBy)],
        ['Enviado', SapDate::dt($t->shipped_at, '—')],
        ['Recibido', SapDate::dt($t->received_at, '—')],
    ];
    $tabs = array_values(array_filter([
        ['key' => 'general', 'label' => 'General'],
        ['key' => 'partidas', 'label' => 'Partidas', 'count' => $nLines],
        ! $isCreate && $st !== 'borrador' ? ['key' => 'recepcion', 'label' => 'Recepción', 'count' => $nDiffs] : null,
        $isCreate ? null : ['key' => 'movimientos', 'label' => 'Movimientos', 'count' => $movements->count()],
        $isCreate ? null : ['key' => 'historial', 'label' => 'Historial'],
    ]));

    $whOpts = ['' => 'Selecciona…'] + collect($warehouses)->pluck('label', 'value')->all();
    // En Editar se conserva el almacén aunque ya esté inactivo.
    foreach ([$t->from_warehouse_id, $t->to_warehouse_id] as $w) {
        if ($w && ! isset($whOpts[$w]) && isset($whName[$w])) { $whOpts[$w] = $whName[$w]; }
    }

    $progress = [
        ['t' => 'Borrador', 'sub' => 'Solicitó ' . ($isCreate ? 'tú' : TL::userName($t->requestedBy)) . ' · ' . SapDate::d($t->requested_at ?? $t->created_at, 'hoy'), 'ok' => true],
        ['t' => 'En tránsito', 'sub' => $t->shipped_at ? 'Enviado ' . SapDate::dt($t->shipped_at) : 'Al enviar se descuenta del origen', 'ok' => (bool) $t->shipped_at],
        ['t' => 'Recibido', 'sub' => $t->received_at ? 'Recibido ' . SapDate::dt($t->received_at) : 'Al confirmar entra al destino', 'ok' => (bool) $t->received_at],
    ];
    if ($st === 'cancelado') {
        $progress[] = ['t' => 'Cancelado', 'sub' => SapDate::dt($t->cancelled_at, '—') . ($t->shipped_at ? ' · el stock regresó al origen' : ''), 'ok' => true, 'bad' => true];
    }

    $config = [
        'mode' => $mode, 'id' => $id, 'number' => $t->number, 'status' => $st,
        'lines' => $lines,
        'canEdit' => $can('edit'), 'canDelete' => $can('delete'),
        'urls' => [
            'index' => $indexUrl, 'show' => $showUrl, 'create' => $createUrl,
            'save' => $isCreate ? route('admin.warehouse-transfers-v2.store') : ($id ? route('admin.warehouse-transfers-v2.update', $id) : null),
            'ship' => $id ? route('admin.warehouse-transfers-v2.ship', $id) : null,
            'receive' => $id ? route('admin.warehouse-transfers-v2.receive', $id) : null,
            'cancel' => $id ? route('admin.warehouse-transfers-v2.cancel', $id) : null,
            'products' => route('admin.warehouse-transfers-v2.f4.products'),
            'balances' => route('admin.warehouse-transfers-v2.balances'),
            'deleteDeps' => route('admin.warehouse-transfers-v2.delete.dependencies'),
            'deleteDestroy' => route('admin.warehouse-transfers-v2.delete.destroy'),
        ],
        'texts' => [
            'from' => $fromName, 'to' => $toName,
            'shipMsg' => 'Se descuenta del almacén ' . $fromName . ' el stock de ' . $nLines . ' ' . ($nLines === 1 ? 'partida' : 'partidas') . ' y el traspaso queda en tránsito hacia ' . $toName . '.',
            'cancelMsg' => $st === 'en_transito' ? 'El stock en tránsito regresa al almacén ' . $fromName . ' con una entrada de reversa. La cancelación no se revierte.' : 'El borrador queda cancelado (no mueve stock). La cancelación no se revierte.',
        ],
    ];
    $initialStatus = session('success') ?: session('error');

    $partidasTable = [
        'id' => 'partidas', 'title' => 'Partidas', 'meta' => $nLines . ' ' . ($nLines === 1 ? 'producto' : 'productos'),
        'columns' => [['label' => 'SKU'], ['label' => 'DESCRIPCIÓN'], ['label' => 'DISPONIBLE EN ORIGEN', 'right' => true], ['label' => 'CANTIDAD', 'right' => true], ['label' => 'RECIBIDO', 'right' => true]],
        'rows' => array_map(fn ($l) => ['cells' => [
            ['v' => $l['sku'], 'bold' => true],
            $l['name'],
            in_array($st, ['borrador', 'en_transito'], true) ? (string) $l['available'] : ['v' => '—', 'muted' => true],
            (string) $l['quantity'],
            $l['received'] === null ? ['v' => '—', 'muted' => true] : ($l['received'] !== $l['quantity'] ? ['v' => (string) $l['received'], 'chip' => 'bad'] : (string) $l['received']),
        ]], $lines),
        'footTotals' => false,
    ];
    $movTable = [
        'id' => 'movimientos', 'title' => 'Movimientos de inventario generados', 'meta' => 'Referencia: ' . ($t->number ?: '—'),
        'columns' => [['label' => 'FECHA', 'type' => 'date'], ['label' => 'ALMACÉN'], ['label' => 'TIPO'], ['label' => 'PRODUCTO'], ['label' => 'CANTIDAD', 'right' => true]],
        'rows' => $movements->map(fn ($m) => ['cells' => [
            ['v' => SapDate::dt($m->created_at), 'sort' => optional($m->created_at)->toIso8601String()],
            $m->warehouse?->name ?? '—',
            ['v' => $m->movement_type === 'salida' ? 'Salida' : 'Entrada', 'chip' => $m->movement_type === 'salida' ? 'bad' : 'ok'],
            ['v' => ($m->product?->sku ?: '') . ' · ' . ($m->product?->name ?: ''), 'sort' => $m->product?->sku],
            ['v' => ($m->movement_type === 'salida' ? '−' : '+') . (int) abs($m->quantity), 'n' => ($m->movement_type === 'salida' ? -1 : 1) * abs($m->quantity)],
        ]])->values()->all(),
        'footTotals' => false,
    ];
@endphp

@section('title', $title . ' · Traspasos de almacén')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-ficha.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payments.css') }}?v={{ @filemtime(public_path('css/admin/sap/payments.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/inventory-docs.css') }}?v={{ @filemtime(public_path('css/admin/sap/inventory-docs.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/stock-docs.css') }}?v={{ @filemtime(public_path('css/admin/sap/stock-docs.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Logística › Traspasos de almacén"
            :back="$showUrl ?: $indexUrl" :up="$indexUrl" :classic-url="$id ? route('admin.warehouse-transfers.show', $id) : route('admin.warehouse-transfers.create')"
            find-scope="datos del traspaso" :f4-selects="true" :status="$initialStatus" :status-tone="session('error') ? 'bad' : 'ok'">
    <x-slot:header>
        <section class="pyf-head" aria-label="Encabezado del traspaso">
            <div class="pyf-head__row">
                <div class="pyf-head__tile" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 2 10 5-10 5L2 7zM2 17l10 5 10-5M2 12l10 5 10-5"></path></svg></div>
                <div class="pyf-head__main">
                    <span class="pyf-head__eyebrow">TRASPASO DE ALMACÉN</span>
                    <div class="pyf-head__titlebar">
                        <h1 class="pyf-head__title" id="trfHeadName">{{ $isCreate ? 'Nuevo traspaso' : $fromName . ' → ' . $toName }}</h1>
                        <span class="pyf-chip" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="pyf-chip__dot" style="background: {{ $tone[2] }};"></span>{{ $stLabel }}</span>
                        <span class="pyf-chip" style="color: {{ $isCreate ? '#c2410c' : '#1d4ed8' }}; background: {{ $isCreate ? '#fff4ec' : '#e8effd' }};">{{ $isCreate ? 'Creando' : ($isEdit ? 'Modo editar' : 'Modo ver') }}</span>
                    </div>
                    <div class="pyf-head__keys">
                        <span>Folio <b class="pyf-mono">{{ $t->number ?: '—' }}</b></span>
                        @foreach ($keys as [$l, $v])<span>{{ $l }} <b>{{ $v }}</b></span>@endforeach
                    </div>
                </div>
                <div class="pyf-head__chips">
                    <div class="pyf-kpi"><span class="pyf-kpi__l">PARTIDAS</span><span class="pyf-kpi__v" id="trfChipLines">{{ $nLines }}</span></div>
                    <div class="pyf-kpi"><span class="pyf-kpi__l">DIFERENCIAS</span><span class="pyf-kpi__v" style="color: {{ $nDiffs ? '#b91c1c' : '#15803d' }};">{{ $nDiffs }}</span></div>
                </div>
            </div>
            <x-sap.tabs class="pyf-tabs" :tabs="$tabs" active="general" page-key="warehouse-transfers-ficha" />
        </section>
    </x-slot:header>

    <div class="pyf trf" id="trfRoot" data-mode="{{ $mode }}">
        @if ($st === 'cancelado')
            <div class="pyf-cband" role="status"><span><b>{{ $t->number }} está cancelado.</b> Solo lectura{{ $t->shipped_at ? ': el stock que iba en tránsito regresó al almacén origen.' : '.' }}</span></div>
        @elseif ($st === 'en_transito')
            <div class="pyf-band" role="status"><b>En tránsito</b> <span>desde {{ SapDate::dt($t->shipped_at) }} · el stock ya salió de {{ $fromName }}; al confirmar la recepción entra a {{ $toName }}.</span></div>
        @elseif ($st === 'recibido')
            <div class="pyf-band pmf-band--ok" role="status"><b>Recibido</b> <span>el {{ SapDate::dt($t->received_at) }}{{ $nDiffs ? ' con ' . $nDiffs . ' ' . ($nDiffs === 1 ? 'diferencia' : 'diferencias') . ' (ver Recepción)' : ' completo' }}.</span></div>
        @endif
        @unless ($ro)
            <div class="pyf-err" role="alert" id="trfErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="pyf-err__t" id="trfErrText"></span>
                <button type="button" class="pyf-err__pri" id="trfErrGo">Ir al error →</button>
            </div>
        @endunless

        <form id="trfForm" class="pyf-form" novalidate onsubmit="return false" autocomplete="off">
            @csrf
            {{-- ===== General ===== --}}
            <div class="pyf-secs" data-sap-tab-panel="general">
                <section class="pyf-sec pyf-sec--main" aria-label="Datos del traspaso">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Datos del traspaso</span></div>
                    <div class="pyf-grid">
                        @include('admin.payables-v2.ficha._field', ['fid' => 'number', 'label' => 'Folio', 'tab' => 'general', 'ro' => true, 'mono' => true, 'hint' => 'TRA-AAAA-#### automático', 'value' => $t->number ?: 'Se asigna al guardar'])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'status', 'label' => 'Estado', 'type' => 'select', 'tab' => 'general', 'ro' => true, 'display' => $stLabel, 'value' => $st])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'from_warehouse_id', 'label' => 'Almacén origen', 'type' => 'select', 'req' => true, 'tab' => 'general', 'ro' => $ro,
                            'value' => $t->from_warehouse_id, 'options' => $whOpts, 'display' => $whName[$t->from_warehouse_id] ?? '—'])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'to_warehouse_id', 'label' => 'Almacén destino', 'type' => 'select', 'req' => true, 'tab' => 'general', 'ro' => $ro,
                            'value' => $t->to_warehouse_id, 'options' => $whOpts, 'display' => $whName[$t->to_warehouse_id] ?? '—'])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'notes', 'label' => 'Notas', 'type' => 'area', 'full' => true, 'tab' => 'general', 'ro' => $ro, 'value' => $t->notes, 'maxlength' => 1000])
                    </div>
                </section>
                <section class="pyf-sec pyf-sec--side" aria-label="Avance">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Avance</span></div>
                    <ol class="sdf-steps">
                        @foreach ($progress as $p)
                            <li class="sdf-step"><span class="sdf-step__t">{{ $p['t'] }}</span><span class="sdf-step__s">{{ $p['sub'] }}</span>
                                <span class="sdf-chip sdf-chip--{{ ! empty($p['bad']) ? 'bad' : ($p['ok'] ? 'ok' : 'neu') }}">{{ ! empty($p['bad']) ? 'Cancelado' : ($p['ok'] ? 'Hecho' : 'Pendiente') }}</span></li>
                        @endforeach
                    </ol>
                    <p class="pyf-note">{{ $st === 'borrador' ? 'Mientras esté en borrador se puede editar y eliminar.' : 'Un traspaso enviado ya no se edita: se cancela o se recibe.' }}</p>
                </section>
            </div>

            {{-- ===== Partidas ===== --}}
            <div class="pyf-secs" data-sap-tab-panel="partidas" hidden>
                <section class="pyf-sec pyf-sec--wide" aria-label="Partidas" data-fid="lines" data-tab="partidas" data-label="Partidas">
                    @if ($ro)
                        <x-sap.mini-table :table="$partidasTable" />
                    @else
                        <div class="pyf-sec__h"><span class="pyf-sec__t">Partidas</span><span class="pyf-sec__meta" id="trfLinesMeta"></span>
                            <button type="button" class="pyf-act pmf-act--pri" id="trfAdd">+ Agregar producto</button></div>
                        <div class="ivd-sheet"><table>
                            <thead><tr><th>#</th><th>SKU <span class="pyf-req">*</span></th><th>Descripción</th><th class="is-r">Disponible en origen</th><th class="is-r">Cantidad <span class="pyf-req">*</span></th><th><span class="sap-sr-only">Quitar</span></th></tr></thead>
                            <tbody id="trfLines"></tbody>
                        </table></div>
                        <span class="pyf-fld__msg" id="msg-lines" role="alert" hidden></span>
                        <p class="pyf-note">Escribe el SKU o búscalo con la lupa (F4 / doble clic). La cantidad se descuenta del origen al enviar; si supera lo disponible, el envío no procede.</p>
                    @endif
                </section>
            </div>

            {{-- ===== Recepción ===== --}}
            @if (! $isCreate && $st !== 'borrador')
                <div class="pyf-secs" data-sap-tab-panel="recepcion" hidden>
                    <section class="pyf-sec pyf-sec--main" aria-label="Confirmar recepción">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">{{ $st === 'en_transito' ? 'Confirmar recepción' : 'Recepción' }}</span>
                            @if ($st === 'en_transito' && $can('edit'))
                                <button type="button" class="pyf-act pmf-act--pri" id="trfReceive">Confirmar recepción</button>
                            @endif
                        </div>
                        <div class="ivd-sheet"><table>
                            <thead><tr><th>#</th><th>SKU</th><th>Descripción</th><th class="is-r">Enviado</th><th class="is-r">Recibido</th><th class="is-r">Diferencia</th></tr></thead>
                            <tbody>
                                @foreach ($lines as $i => $l)
                                    @php $rcv = $l['received']; $d = $rcv === null ? null : $rcv - $l['quantity']; @endphp
                                    <tr>
                                        <td class="ivd-n">{{ $i + 1 }}</td>
                                        <td class="ivd-txt pyf-mono"><b>{{ $l['sku'] }}</b></td>
                                        <td class="ivd-txt" title="{{ $l['name'] }}">{{ $l['name'] }}</td>
                                        <td class="ivd-txt is-r">{{ $l['quantity'] }}</td>
                                        <td style="width:120px" class="is-r">
                                            @if ($st === 'en_transito' && $can('edit'))
                                                <input class="is-num" inputmode="numeric" data-rcv="{{ $l['id'] }}" data-sent="{{ $l['quantity'] }}" value="{{ $l['quantity'] }}" aria-label="Recibido de {{ $l['sku'] }}">
                                            @else
                                                <span class="ivd-txt">{{ $rcv === null ? '—' : $rcv }}</span>
                                            @endif
                                        </td>
                                        <td class="ivd-txt is-r" data-rcv-diff="{{ $l['id'] }}">@if ($d)<span class="sdl-tone sdl-tone--bad">{{ $d > 0 ? '+' . $d : '−' . abs($d) }}</span>@else{{ $d === null ? '—' : '0' }}@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                        <div class="pyf-grid" style="margin-top:10px">
                            @include('admin.payables-v2.ficha._field', ['fid' => 'receipt_notes', 'label' => 'Nota de recepción', 'type' => 'area', 'full' => true, 'tab' => 'recepcion',
                                'ro' => ! ($st === 'en_transito' && $can('edit')), 'value' => $t->receipt_notes, 'maxlength' => 1000, 'hint' => 'Obligatoria si hay diferencias entre lo enviado y lo recibido'])
                        </div>
                    </section>
                    <section class="pyf-sec pyf-sec--side" aria-label="Resumen de recepción">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">Resumen</span></div>
                        @include('admin.payables-v2.ficha._kv', ['rows' => [
                            ['l' => 'Enviado', 'v' => SapDate::dt($t->shipped_at, '—')],
                            ['l' => 'Recibido', 'v' => SapDate::dt($t->received_at, 'Pendiente')],
                            ['l' => 'Diferencias', 'v' => $nDiffs ? $diffs->map(fn ($l) => $l['sku'] . ': ' . $l['quantity'] . ' → ' . $l['received'])->implode(' · ') : 'Ninguna', 'c' => $nDiffs ? '#b91c1c' : '#15803d'],
                        ], 'idp' => 'trfRcv'])
                    </section>
                </div>
            @endif

            @unless ($isCreate)
                {{-- ===== Movimientos ===== --}}
                <div class="pyf-secs" data-sap-tab-panel="movimientos" hidden>
                    <section class="pyf-sec pyf-sec--wide" aria-label="Movimientos de inventario">
                        @if ($movements->isEmpty())
                            <div class="pyf-sec__h"><span class="pyf-sec__t">Movimientos de inventario generados</span><span class="pyf-sec__meta">Referencia: {{ $t->number }}</span></div>
                            <p class="pyf-empty">Aún no hay movimientos: se generan al enviar.</p>
                        @else
                            <x-sap.mini-table :table="$movTable" />
                        @endif
                    </section>
                </div>

                {{-- ===== Historial ===== --}}
                <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
                    <section class="pyf-sec pyf-sec--wide" aria-label="Historial">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">Historial</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
                        @if (count($history))
                            <ol class="pyf-tl">
                                @foreach ($history as $i => $e)
                                    <li class="pyf-tl__i"><span class="pyf-tl__dot" style="background: {{ $i === 0 ? '#f97316' : '#9ca3af' }};"></span>
                                        <span class="pyf-tl__when">{{ $e['when'] }}</span><span class="pyf-tl__who">{{ $e['who'] }}</span><span class="pyf-tl__what">{{ $e['what'] }}</span></li>
                                @endforeach
                            </ol>
                        @else
                            <p class="pyf-empty">Sin movimientos.</p>
                        @endif
                    </section>
                </div>
            @endunless
        </form>
    </div>
</x-sap.page>

<script type="application/json" id="trfConfig">{!! json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/stock-docs-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/stock-docs-delete.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/transfers-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/transfers-ficha.js')) }}"></script>
@endpush
