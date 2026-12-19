@extends('admin.layouts.master')

{{-- Conteos físicos v2 · Ficha (Crear / Ver). Porte de la ficha de Logistica-stock-counts.dc.html (M.head, M.tabs,
     M.form, M.validate). El diseño no tiene Editar del encabezado: el conteo se trabaja en Captura (cantidades por
     línea), Cerrar conteo y Generar ajustes (Diferencias). Campos y estilos de la ficha de CxP (pyf-*), hoja de captura
     con ivd-sheet (Documentos de inventario) y tablas de solo lectura con x-sap.mini-table. --}}
@php
    use App\Http\Controllers\Backend\StockCountsV2\ListController as CL;
    use App\Http\Controllers\Backend\StockCountsV2\DeleteController as CD;
    use App\Http\Controllers\Backend\WarehouseTransfersV2\ListController as TL;
    use App\Support\SapDate;

    $isCreate = $mode === 'crear';
    $id = $c->id;
    $st = $c->status ?: 'abierto';
    [$stLabel, $stTone] = CL::STATUSES[$st] ?? ['Abierto', 'neu'];
    $tones = ['ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af']];
    $tone = $tones[$stTone];
    $user = auth()->user();
    $can = fn ($a) => $user && $user->hasPermission('stock-counts', $a);
    $editable = ! $isCreate && in_array($st, ['abierto', 'en_conteo'], true) && $can('edit');

    $indexUrl = route('admin.stock-counts-v2.index');
    $showUrl = $id ? route('admin.stock-counts-v2.show', $id) : null;
    $createUrl = route('admin.stock-counts-v2.create');
    $exportUrl = $id ? route('admin.stock-counts-v2.export', ['ids' => $id]) : null;
    $title = $isCreate ? 'Nuevo conteo' : 'Conteo ' . $c->number;
    $breadcrumb = [['label' => 'Logística', 'url' => null], ['label' => 'Conteos físicos', 'url' => $indexUrl], ['label' => $isCreate ? 'Nuevo' : $c->number, 'url' => null]];

    $total = $row['total'] ?? 0;
    $done = $row['done'] ?? 0;
    $nDiffs = $row['diffs'] ?? 0;
    $net = $report['total_net'] ?? 0;
    $money = fn ($v) => CD::money((float) $v);

    if ($isCreate) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Conteos'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'tooltip' => 'Crear el conteo: toma la foto del stock del sistema (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'href' => $indexUrl, 'tooltip' => 'Cancelar: salir sin guardar'],
        ];
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Conteos'],
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'shortcut' => 'Ctrl+N', 'group' => 1, 'href' => $createUrl, 'permission' => ['stock-counts', 'create'], 'tooltip' => 'Nuevo conteo físico'],
            ['id' => 'capture', 'label' => 'Capturar conteo', 'icon' => 'pencil', 'group' => 2, 'enabled' => $editable, 'permission' => ['stock-counts', 'edit'],
                'tooltip' => $editable ? 'Capturar lo contado (pestaña Captura)' : 'El conteo ya está cerrado'],
            ['id' => 'close-count', 'label' => 'Cerrar conteo', 'icon' => 'check', 'group' => 2, 'enabled' => $editable && $done > 0, 'permission' => ['stock-counts', 'edit'],
                'tooltip' => $editable ? ($done ? 'Cerrar: ya no se captura; después se generan los ajustes' : 'Captura al menos una cantidad antes de cerrar') : 'Ya está cerrado'],
            ['id' => 'adjust', 'label' => 'Generar ajustes', 'icon' => 'arrow-up-down', 'group' => 2, 'enabled' => $st === 'cerrado', 'permission' => ['stock-counts', 'edit'],
                'tooltip' => $st === 'cerrado' ? 'Corrige el stock con movimientos de ajuste (pestaña Diferencias)' : ($st === 'ajustado' ? 'Los ajustes ya se generaron' : 'Cierra el conteo antes de generar ajustes')],
            ['id' => 'export', 'label' => 'Exportar diferencias', 'icon' => 'export', 'group' => 3, 'href' => $exportUrl, 'tooltip' => 'CSV con faltantes y sobrantes valorizados a costo'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'shortcut' => 'Supr', 'group' => 4, 'danger' => true, 'permission' => ['stock-counts', 'delete'],
                'tooltip' => 'Eliminar: solo conteos abiertos o en conteo (pide confirmación)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 5, 'tooltip' => 'Actualizar (F5)'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 5, 'tooltip' => 'Imprimir la ficha (Ctrl+P)'],
        ];
    }

    $tabs = $isCreate ? [['key' => 'general', 'label' => 'General']] : [
        ['key' => 'general', 'label' => 'General'],
        ['key' => 'captura', 'label' => 'Captura', 'count' => $total],
        ['key' => 'diferencias', 'label' => 'Diferencias', 'count' => $nDiffs],
        ['key' => 'ajustes', 'label' => 'Ajustes', 'count' => $movements->count()],
        ['key' => 'historial', 'label' => 'Historial'],
    ];
    $flow = [
        ['t' => 'Abierto', 'sub' => 'Se toma la foto del stock del sistema', 'ok' => ! $isCreate],
        ['t' => 'En conteo', 'sub' => 'Se captura lo contado', 'ok' => $done > 0],
        ['t' => 'Cerrar conteo', 'sub' => 'Ya no se captura', 'ok' => in_array($st, ['cerrado', 'ajustado'], true)],
        ['t' => 'Generar ajustes', 'sub' => 'Corrige el stock con movimientos de ajuste', 'ok' => $st === 'ajustado'],
    ];
    $modeOpts = ['all' => 'Todos los productos con saldo en el almacén', 'category' => 'Una categoría', 'products' => 'Productos seleccionados'];

    $neg = $report ? collect($report['rows'])->filter(fn ($r) => $r['line']->difference < 0) : collect();
    $pos = $report ? collect($report['rows'])->filter(fn ($r) => $r['line']->difference > 0) : collect();
    $pz = fn ($rows) => (int) abs($rows->sum(fn ($r) => $r['line']->difference));
    $summary = $report ? [
        ['l' => 'Faltantes', 'v' => $pz($neg) . ' ' . ($pz($neg) === 1 ? 'pza' : 'pzas') . ' · ' . $money($report['total_negative']), 'c' => '#b91c1c', 'k' => 'neg'],
        ['l' => 'Sobrantes', 'v' => $pz($pos) . ' ' . ($pz($pos) === 1 ? 'pza' : 'pzas') . ' · ' . $money($report['total_positive']), 'c' => '#1d4ed8', 'k' => 'pos'],
        ['l' => 'Neto', 'v' => $money($report['total_net']), 'c' => $report['total_net'] < 0 ? '#b91c1c' : '#15803d', 'k' => 'net'],
        ['l' => 'Productos contados', 'v' => $report['counted'] . ' de ' . $report['total'], 'k' => 'done'],
    ] : [];

    $adjTable = [
        'id' => 'ajustes', 'title' => 'Movimientos de ajuste generados', 'meta' => 'Referencia: ' . ($c->number ?: '—'),
        'columns' => [['label' => 'FECHA', 'type' => 'date'], ['label' => 'PRODUCTO'], ['label' => 'DIRECCIÓN'], ['label' => 'CANTIDAD', 'right' => true]],
        'rows' => $movements->map(fn ($m) => ['cells' => [
            ['v' => SapDate::dt($m->created_at), 'sort' => optional($m->created_at)->toIso8601String()],
            ['v' => ($m->product?->sku ?: '') . ' · ' . ($m->product?->name ?: ''), 'sort' => $m->product?->sku],
            ['v' => $m->quantity < 0 ? 'Disminuir' : 'Aumentar', 'chip' => $m->quantity < 0 ? 'bad' : 'info'],
            ['v' => (string) abs((int) $m->quantity), 'n' => abs((int) $m->quantity)],
        ]])->values()->all(),
        'footTotals' => false,
    ];

    $config = [
        'mode' => $mode, 'id' => $id, 'number' => $c->number, 'status' => $st, 'canDelete' => $can('delete'),
        'done' => $done, 'total' => $total, 'diffs' => $nDiffs,
        'urls' => [
            'index' => $indexUrl, 'show' => $showUrl,
            'store' => route('admin.stock-counts-v2.store'),
            'line' => $id ? route('admin.stock-counts-v2.lines.update', [$id, '__LINE__']) : null,
            'close' => $id ? route('admin.stock-counts-v2.close', $id) : null,
            'adjust' => $id ? route('admin.stock-counts-v2.adjust', $id) : null,
            'products' => route('admin.stock-counts-v2.f4.products'),
            'deleteDeps' => route('admin.stock-counts-v2.delete.dependencies'),
            'deleteDestroy' => route('admin.stock-counts-v2.delete.destroy'),
        ],
    ];
@endphp

@section('title', $title . ' · Conteos físicos')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-ficha.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payments.css') }}?v={{ @filemtime(public_path('css/admin/sap/payments.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/inventory-docs.css') }}?v={{ @filemtime(public_path('css/admin/sap/inventory-docs.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/stock-docs.css') }}?v={{ @filemtime(public_path('css/admin/sap/stock-docs.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Logística › Conteos físicos"
            :back="$indexUrl" :up="$indexUrl" :classic-url="$id ? route('admin.stock-counts.show', $id) : route('admin.stock-counts.create')"
            find-scope="datos del conteo" :f4-selects="true" :status="session('success') ?: session('error')" :status-tone="session('error') ? 'bad' : 'ok'">
    <x-slot:header>
        <section class="pyf-head" aria-label="Encabezado del conteo">
            <div class="pyf-head__row">
                <div class="pyf-head__tile" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h8M8 17h8M8 9h2"></path></svg></div>
                <div class="pyf-head__main">
                    <span class="pyf-head__eyebrow">CONTEO FÍSICO</span>
                    <div class="pyf-head__titlebar">
                        <h1 class="pyf-head__title" id="scfHeadName">{{ $isCreate ? 'Nuevo conteo' : ($c->warehouse?->name ?? '—') }}</h1>
                        <span class="pyf-chip" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="pyf-chip__dot" style="background: {{ $tone[2] }};"></span>{{ $stLabel }}</span>
                        <span class="pyf-chip" style="color: {{ $isCreate ? '#c2410c' : '#1d4ed8' }}; background: {{ $isCreate ? '#fff4ec' : '#e8effd' }};">{{ $isCreate ? 'Creando' : 'Modo ver' }}</span>
                    </div>
                    <div class="pyf-head__keys">
                        <span>Folio <b class="pyf-mono">{{ $c->number ?: '—' }}</b></span>
                        <span>Inicio <b>{{ $isCreate ? 'Al guardar' : SapDate::dt($c->started_at ?? $c->created_at) }}</b></span>
                        <span>Alcance <b>{{ $isCreate ? '—' : $total . ' ' . ($total === 1 ? 'producto' : 'productos') }}</b></span>
                        <span>Avance <b id="scfHeadProg">{{ $total ? $done . ' de ' . $total : '—' }}</b></span>
                    </div>
                </div>
                @unless ($isCreate)
                    <div class="pyf-head__chips">
                        <div class="pyf-kpi"><span class="pyf-kpi__l">DIFERENCIAS</span><span class="pyf-kpi__v" id="scfChipDiffs" style="color: {{ $nDiffs ? '#a16207' : '#15803d' }};">{{ $nDiffs }}</span></div>
                        <div class="pyf-kpi"><span class="pyf-kpi__l">NETO</span><span class="pyf-kpi__v" id="scfChipNet" style="color: {{ $net < 0 ? '#b91c1c' : '#15803d' }};">{{ $money($net) }}</span></div>
                    </div>
                @endunless
            </div>
            <x-sap.tabs class="pyf-tabs" :tabs="$tabs" active="general" page-key="stock-counts-ficha" />
        </section>
    </x-slot:header>

    <div class="pyf scf" id="scfRoot" data-mode="{{ $mode }}">
        @if ($st === 'cerrado')
            <div class="pyf-band" role="status"><b>Cerrado</b> <span>el {{ SapDate::dt($c->closed_at) }} · ya no se captura; revisa las diferencias y genera los ajustes.</span></div>
        @elseif ($st === 'ajustado')
            <div class="pyf-band pmf-band--ok" role="status"><b>Ajustado</b> <span>el {{ SapDate::dt($c->adjusted_at) }} · el stock del sistema quedó corregido. Solo lectura.</span></div>
        @endif
        @if ($isCreate)
            <div class="pyf-err" role="alert" id="scfErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="pyf-err__t" id="scfErrText"></span>
                <button type="button" class="pyf-err__pri" id="scfErrGo">Ir al error →</button>
            </div>
        @endif

        <form id="scfForm" class="pyf-form" novalidate onsubmit="return false" autocomplete="off">
            @csrf
            {{-- ===== General ===== --}}
            <div class="pyf-secs" data-sap-tab-panel="general">
                <section class="pyf-sec pyf-sec--main" aria-label="Datos del conteo">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Datos del conteo</span></div>
                    <div class="pyf-grid">
                        @include('admin.payables-v2.ficha._field', ['fid' => 'number', 'label' => 'Folio', 'tab' => 'general', 'ro' => true, 'mono' => true, 'hint' => 'CNT-AAAA-#### automático', 'value' => $c->number ?: 'Se asigna al guardar'])
                        @if ($isCreate)
                            @include('admin.payables-v2.ficha._field', ['fid' => 'warehouse_id', 'label' => 'Almacén', 'type' => 'select', 'req' => true, 'tab' => 'general',
                                'value' => '', 'options' => ['' => 'Selecciona…'] + collect($warehouses)->pluck('label', 'value')->all()])
                            @include('admin.payables-v2.ficha._field', ['fid' => 'mode', 'label' => 'Qué productos contar', 'type' => 'select', 'req' => true, 'full' => true, 'tab' => 'general',
                                'value' => 'all', 'options' => $modeOpts])
                            <div class="scf-when" data-when="category" hidden>
                                @include('admin.payables-v2.ficha._field', ['fid' => 'category_id', 'label' => 'Categoría', 'type' => 'select', 'req' => true, 'tab' => 'general',
                                    'value' => '', 'options' => ['' => 'Selecciona…'] + collect($categories)->pluck('label', 'value')->all()])
                            </div>
                            <div class="scf-when" data-when="products" hidden><div class="pyf-fld is-full" data-fid="product_ids" data-tab="general" data-label="Productos">
                                <span class="pyf-fld__l">Productos<span class="pyf-req">&nbsp;*</span></span>
                                <div class="scf-prods" id="scfProds"><button type="button" class="pyf-act" id="scfProdsAdd">Buscar producto por nombre o SKU… (F4)</button></div>
                                <span class="pyf-fld__msg" id="msg-product_ids" role="alert" hidden></span></div>
                            </div>
                        @else
                            @include('admin.payables-v2.ficha._field', ['fid' => 'warehouse_id', 'label' => 'Almacén', 'type' => 'select', 'tab' => 'general', 'ro' => true, 'display' => $c->warehouse?->label ?? '—'])
                            @include('admin.payables-v2.ficha._field', ['fid' => 'status', 'label' => 'Estado', 'type' => 'select', 'tab' => 'general', 'ro' => true, 'display' => $stLabel])
                            @include('admin.payables-v2.ficha._field', ['fid' => 'who', 'label' => 'Creó', 'tab' => 'general', 'ro' => true, 'value' => TL::userName($c->createdBy)])
                            @include('admin.payables-v2.ficha._field', ['fid' => 'scope', 'label' => 'Productos a contar', 'tab' => 'general', 'ro' => true, 'value' => $total . ' (foto del stock al ' . SapDate::dt($c->started_at ?? $c->created_at) . ')'])
                        @endif
                        @include('admin.payables-v2.ficha._field', ['fid' => 'notes', 'label' => 'Notas', 'type' => 'area', 'full' => true, 'tab' => 'general', 'ro' => ! $isCreate, 'value' => $c->notes, 'maxlength' => 1000])
                    </div>
                </section>
                <section class="pyf-sec pyf-sec--side" aria-label="Flujo">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Flujo</span></div>
                    <ol class="sdf-steps">
                        @foreach ($flow as $f)
                            <li class="sdf-step"><span class="sdf-step__t">{{ $f['t'] }}</span><span class="sdf-step__s">{{ $f['sub'] }}</span>
                                <span class="sdf-chip sdf-chip--{{ $f['ok'] ? 'ok' : 'neu' }}">{{ $f['ok'] ? 'Hecho' : 'Pendiente' }}</span></li>
                        @endforeach
                    </ol>
                </section>
            </div>

            @unless ($isCreate)
                {{-- ===== Captura ===== --}}
                <div class="pyf-secs" data-sap-tab-panel="captura" hidden>
                    <section class="pyf-sec pyf-sec--wide" aria-label="Productos a contar">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">Productos a contar</span>
                            <span class="pyf-sec__meta">{{ $editable ? 'Escribe lo contado; se guarda al salir de la celda (Enter baja a la siguiente)' : 'Solo lectura: el conteo está cerrado' }}</span></div>
                        <div class="scf-bar">
                            <input type="search" id="scfSearch" placeholder="Buscar producto o SKU…" aria-label="Buscar producto o SKU">
                            <div class="scf-seg" role="group" aria-label="Filtro de la captura">
                                <button type="button" data-scf-filter="all" aria-pressed="true">Todos</button>
                                <button type="button" data-scf-filter="pending" aria-pressed="false">Pendientes de contar</button>
                                <button type="button" data-scf-filter="diff" aria-pressed="false">Con diferencia</button>
                            </div>
                            <span class="scf-prog" id="scfProg">{{ $done }} de {{ $total }} contados</span>
                        </div>
                        <div class="ivd-sheet"><table>
                            <thead><tr><th>#</th><th>Producto</th><th>SKU</th><th class="is-r">Sistema</th><th class="is-r">Contado</th><th class="is-r">Diferencia</th><th class="is-r">Valor (costo)</th></tr></thead>
                            <tbody id="scfLines">
                                @foreach ($lines as $i => $l)
                                    @php $d = $l->difference; $cost = (float) ($l->product->cost ?? 0); @endphp
                                    <tr data-line="{{ $l->id }}" data-q="{{ mb_strtolower(($l->product->name ?? '') . ' ' . ($l->product->sku ?? '')) }}" data-counted="{{ $l->counted_quantity === null ? '0' : '1' }}" data-diff="{{ $d ? '1' : '0' }}" data-cost="{{ $cost }}" data-system="{{ $l->system_quantity }}">
                                        <td class="ivd-n">{{ $i + 1 }}</td>
                                        <td class="ivd-txt" title="{{ $l->product->name ?? '' }}"><b>{{ $l->product->name ?? '—' }}</b></td>
                                        <td class="ivd-txt pyf-mono">{{ $l->product->sku ?? '' }}</td>
                                        <td class="ivd-txt is-r">{{ $l->system_quantity }}</td>
                                        <td style="width:110px" class="is-r">
                                            @if ($editable)
                                                <input class="is-num" inputmode="numeric" data-count="{{ $l->id }}" value="{{ $l->counted_quantity }}" placeholder="Pendiente" aria-label="Contado de {{ $l->product->sku ?? '' }}">
                                            @else
                                                <span class="ivd-txt">@if ($l->counted_quantity === null)<span class="sdf-chip sdf-chip--neu">Pendiente</span>@else{{ $l->counted_quantity }}@endif</span>
                                            @endif
                                        </td>
                                        <td class="ivd-txt is-r" data-diff-cell>@if ($d === null)—@elseif ($d === 0)0@else<span class="sdl-tone sdl-tone--{{ $d < 0 ? 'bad' : 'info' }}">{{ $d > 0 ? '+' . $d : '−' . abs($d) }}</span>@endif</td>
                                        <td class="ivd-txt is-r" data-val-cell>{{ $d ? $money($d * $cost) : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                        <p class="pyf-note">El sistema es la foto del stock al abrir el conteo. Los productos que queden sin contar no generan ajuste.</p>
                    </section>
                </div>

                {{-- ===== Diferencias ===== --}}
                <div class="pyf-secs" data-sap-tab-panel="diferencias" hidden>
                    <section class="pyf-sec pyf-sec--main" aria-label="Resumen de diferencias">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">Resumen</span><span class="pyf-sec__meta">Valorizado a costo</span></div>
                        @include('admin.payables-v2.ficha._kv', ['rows' => $summary, 'idp' => 'scfSum'])
                        @if ($report && count($report['rows']))
                            <div class="ivd-sheet" style="margin-top:10px"><table>
                                <thead><tr><th>SKU</th><th>Producto</th><th class="is-r">Sistema</th><th class="is-r">Contado</th><th class="is-r">Diferencia</th><th class="is-r">Valor</th></tr></thead>
                                <tbody>
                                    @foreach ($report['rows'] as $r)
                                        @php $l = $r['line']; @endphp
                                        <tr><td class="ivd-txt pyf-mono"><b>{{ $l->product->sku }}</b></td><td class="ivd-txt">{{ $l->product->name }}</td>
                                            <td class="ivd-txt is-r">{{ $l->system_quantity }}</td><td class="ivd-txt is-r">{{ $l->counted_quantity }}</td>
                                            <td class="ivd-txt is-r"><span class="sdl-tone sdl-tone--{{ $l->difference < 0 ? 'bad' : 'info' }}">{{ $l->difference > 0 ? '+' . $l->difference : '−' . abs($l->difference) }}</span></td>
                                            <td class="ivd-txt is-r">{{ $money($r['value']) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table></div>
                        @else
                            <p class="pyf-empty">Sin diferencias capturadas.</p>
                        @endif
                    </section>
                    <section class="pyf-sec pyf-sec--side" aria-label="Motivo del ajuste">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">Motivo del ajuste</span>
                            @if ($st === 'cerrado' && $can('edit'))
                                <button type="button" class="pyf-act pmf-act--pri" id="scfAdjust">Generar ajustes</button>
                            @endif
                        </div>
                        <div class="pyf-grid">
                            @include('admin.payables-v2.ficha._field', ['fid' => 'adj_note', 'label' => 'Motivo', 'type' => 'area', 'full' => true, 'tab' => 'diferencias', 'maxlength' => 500,
                                'req' => $st === 'cerrado' && $nDiffs > 0, 'ro' => ! ($st === 'cerrado' && $can('edit')), 'value' => '',
                                'hint' => 'Se copia a las notas de cada movimiento de ajuste'])
                        </div>
                        <p class="pyf-note">{{ match ($st) { 'cerrado' => 'Al generar los ajustes el stock del almacén queda igual a lo contado.', 'ajustado' => 'Los ajustes ya se generaron (pestaña Ajustes).', default => 'Cierra el conteo para generar los ajustes.' } }}</p>
                    </section>
                </div>

                {{-- ===== Ajustes ===== --}}
                <div class="pyf-secs" data-sap-tab-panel="ajustes" hidden>
                    <section class="pyf-sec pyf-sec--wide" aria-label="Movimientos de ajuste">
                        @if ($movements->isEmpty())
                            <div class="pyf-sec__h"><span class="pyf-sec__t">Movimientos de ajuste generados</span><span class="pyf-sec__meta">Referencia: {{ $c->number }}</span></div>
                            <p class="pyf-empty">Sin ajustes: se generan después de cerrar el conteo.</p>
                        @else
                            <x-sap.mini-table :table="$adjTable" />
                        @endif
                    </section>
                </div>

                {{-- ===== Historial ===== --}}
                <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
                    <section class="pyf-sec pyf-sec--wide" aria-label="Historial">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">Historial</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
                        <ol class="pyf-tl">
                            @foreach ($history as $i => $e)
                                <li class="pyf-tl__i"><span class="pyf-tl__dot" style="background: {{ $i === 0 ? '#f97316' : '#9ca3af' }};"></span>
                                    <span class="pyf-tl__when">{{ $e['when'] }}</span><span class="pyf-tl__who">{{ $e['who'] }}</span><span class="pyf-tl__what">{{ $e['what'] }}</span></li>
                            @endforeach
                        </ol>
                    </section>
                </div>
            @endunless
        </form>
    </div>
</x-sap.page>

<script type="application/json" id="scfConfig">{!! json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/stock-docs-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/stock-docs-delete.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/counts-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/counts-ficha.js')) }}"></script>
@endpush
