@extends('admin.layouts.master')

@section('title', 'Requisiciones · Vista general')

@push('styles')
    {{-- La hoja ALV (SAP.Grid) y la barra de la hoja usan los estilos de la Vista general de Productos v2 (pl-*, sap-grid__*). --}}
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/orders-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/orders-list.css')) }}">
@endpush

@php
    /*
     * Requisiciones v2 (antes Pedidos) — Vista general («Índice de requisiciones»), VentasCRM-sales-orders.dc.html.
     * Datos: ListController@data ({rows, total, page, last_page, totals, kpis}). La hoja es SAP.Grid; lógica en orders-list.js.
     * Configuración: window.QV2_ORDERS_LIST = {urls:{data, show, status, approve, purchaseOrder, quotes, f4}, can:{edit, purchase}, statuses}.
     * Sin Crear ni Editar: las requisiciones se generan desde una cotización aceptada. «Aprobar (n)» aprueba en lote las que
     * están en Revisión; «Crear Orden de Compra» aparece con una sola fila Aprobada seleccionada.
     * Eliminar del diseño = «Cancelar requisición» (no se borra: pasa a Cancelada con motivo, vía urls.status).
     */
    $cfg = (array) ($list ?? $config ?? $ordersList ?? []);
    $R = \Illuminate\Support\Facades\Route::class;
    $routeOr = function (string $name, array $params = []) use ($R) {
        if (! $R::has($name)) return null;
        try { return route($name, $params); } catch (\Throwable $e) { return null; }
    };
    $user = auth()->user();
    $can = array_merge([
        'edit' => $user ? $user->hasPermission('sales-orders', 'edit') : false,
        'purchase' => $user ? $user->hasPermission('purchase-orders', 'create') : false,
    ], (array) ($cfg['can'] ?? []));
    $urls = array_merge([
        'data' => $routeOr('admin.orders-v2.data'),
        'show' => $routeOr('admin.orders-v2.show', ['order' => '__ID__']),
        'status' => $routeOr('admin.orders-v2.status', ['order' => '__ID__']),
        'f4' => null,
    ], array_filter((array) ($cfg['urls'] ?? []), fn ($v) => $v !== null && $v !== ''));
    // Extras de la pantalla (no vienen en el contrato): Excel compartido y la vista clásica.
    $urls['tableExport'] = $urls['tableExport'] ?? $routeOr('admin.sap.table-export');
    $urls['classic'] = $urls['classic'] ?? $routeOr('admin.sales-orders.index');
    // Variantes guardadas (sap_grid_layouts, grid=orders-v2): routes/erp/orders-v2-layouts.php.
    $urls['layouts'] = $urls['layouts'] ?? $routeOr('admin.orders-v2.layouts.index');

    $statuses = $cfg['statuses'] ?? [
        ['key' => 'pendiente', 'label' => 'Revisión', 'tone' => 'warn'],
        ['key' => 'aprobado', 'label' => 'Aprobada', 'tone' => 'ok'],
        ['key' => 'rechazado', 'label' => 'Rechazada', 'tone' => 'bad'],
        ['key' => 'en_orden_compra', 'label' => 'En orden de compra', 'tone' => 'info'],
        ['key' => 'parcialmente_entregado', 'label' => 'Entregada parcialmente', 'tone' => 'brand'],
        ['key' => 'entregado', 'label' => 'Entregada', 'tone' => 'ok'],
        ['key' => 'cancelado', 'label' => 'Cancelada', 'tone' => 'bad'],
    ];
    $listCfg = [
        ...\App\Support\SapGridPrefs::perPageConfig('orders-v2', 20),
        'urls' => $urls,
        'can' => $can,
        'statuses' => array_values((array) $statuses),
        'kpis' => $cfg['kpis'] ?? null,
        'query' => $cfg['query'] ?? request()->only(['q', 'status']),
    ];

    $actions = [
        ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Ver la requisición (elige una fila)'],
        ['id' => 'rq-approve', 'label' => 'Aprobar', 'icon' => 'check', 'group' => 2, 'enabled' => 'any', 'permission' => ['sales-orders', 'edit'],
            'tooltip' => 'Aprobar: marca una o varias requisiciones (casillas o Mayús+clic) y apruébalas de un clic; las que no están en Revisión se omiten'],
        ['id' => 'rq-po', 'label' => 'Crear Orden de Compra', 'icon' => 'package', 'group' => 2, 'primary' => true, 'enabled' => false, 'permission' => ['purchase-orders', 'create'],
            'tooltip' => 'Crear Orden de Compra: aparece con una sola requisición Aprobada seleccionada · abre la pantalla de la OC'],
        ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['sales-orders', 'edit'], 'tooltip' => 'Eliminar (pide confirmación): una requisición no se borra, pasa a «Cancelada» con motivo'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+Shift+F', 'tooltip' => 'Buscar por folio, cliente, cotización u orden de compra'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la hoja'],
    ];

    // Íconos del diseño (lucide). $svg(nombre, tamaño, color, grosor).
    $paths = [
        'detalle' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35M11 8v6M8 11h6',
        'asc' => 'm3 8 4-4 4 4M7 4v16M11 12h4M11 16h7M11 20h10',
        'desc' => 'm3 16 4 4 4-4M7 20V4M11 4h10M11 8h7M11 12h4',
        'filter' => 'M10 20a1 1 0 0 0 .553.895l2 1A1 1 0 0 0 14 21v-7a2 2 0 0 1 .517-1.341L21.74 4.67A1 1 0 0 0 21 3H3a1 1 0 0 0-.742 1.67l7.225 7.989A2 2 0 0 1 10 14z',
        'sigma' => 'M18 7V5a1 1 0 0 0-1-1H6.5a.5.5 0 0 0-.4.8l4.5 6a2 2 0 0 1 0 2.4l-4.5 6a.5.5 0 0 0 .4.8H17a1 1 0 0 0 1-1v-2',
        'saveLay' => 'm19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16zM12 7v6M15 10H9',
        'cols' => 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 3v18M15 3v18',
        'excel' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2',
        'print' => 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z',
        'rowacts' => 'M12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM12 6a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM12 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z',
        'check' => 'M20 6 9 17l-5-5',
        'ban' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM4.9 4.9l14.2 14.2',
        'first' => 'm11 17-5-5 5-5M18 17l-5-5 5-5',
        'prev' => 'm15 18-6-6 6-6',
        'next' => 'm9 18 6-6-6-6',
        'last' => 'm6 17 5-5-5-5M13 17l5-5-5-5',
    ];
    $svg = function (string $name, int $size = 16, string $stroke = 'currentColor', string $width = '2') use ($paths) {
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="' . $stroke . '" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . $paths[$name] . '"></path></svg>';
    };

    // Barra de la hoja (ALV): [id, etiqueta, ícono, descripción, «cómo», separador antes].
    // «Guardar layout como variante» solo si existe la ruta de layouts (variantes fijas del diseño + las guardadas).
    $alv = [
        ['sort-asc', 'Orden ascendente', 'asc', 'Orden ascendente por la columna activa', 'Usa la columna de la celda activa', false],
        ['sort-desc', 'Orden descendente', 'desc', 'Orden descendente por la columna activa', 'Usa la columna de la celda activa', false],
        ['filter', 'Filtro por columna', 'filter', 'Filtro por columna o campo (buscar, estado)', 'Los números aceptan >, <, >=, <= y rangos', true],
        ['sums', 'Σ Total', 'sigma', 'Σ Total: suma la columna activa (Total, Productos, Pendiente…)', 'Clic de nuevo para quitar el total', false],
        ['columns', 'Elegir columnas / layout', 'cols', 'Elegir columnas y variante', 'Muestra, oculta y ordena columnas', true],
        ['save-layout', 'Guardar layout como variante', 'saveLay', 'Guardar layout como variante', 'Queda en tus variantes', false],
        ['excel', 'Exportar a Excel', 'excel', 'Exportar a Excel (.xlsx) con el layout actual', 'Descarga .xlsx', true],
        ['print', 'Imprimir', 'print', 'Imprimir la hoja', 'Carta horizontal', false],
    ];
    if (! $urls['layouts']) {
        $alv = array_values(array_filter($alv, fn ($b) => $b[0] !== 'save-layout'));
    }
    $perPage = [10, 20, 25, 50, 100];
@endphp

@section('content')
<x-sap.page
    title="Requisiciones"
    :breadcrumb="[
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Requisiciones', 'url' => $routeOr('admin.orders-v2.index')],
        ['label' => 'Vista general', 'url' => null],
    ]"
    :actions="$actions"
    module="Ventas y CRM › Requisiciones"
    :classic-url="$urls['classic'] ? strtok($urls['classic'], '?') : null">

    <script>window.QV2_ORDERS_LIST = {!! json_encode($listCfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};</script>

    <div class="pl ol" data-orders-list>

        {{-- Aviso del diseño: las requisiciones no se crean ni se editan a mano. --}}
        <div class="ol-note" role="note">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01"></path></svg>
            <span>Las requisiciones se generan desde una cotización aceptada; aquí no se crean ni se editan a mano. Marca varias en Revisión y usa <b>Aprobar (n)</b>; con una Aprobada seleccionada aparece <b>Crear Orden de Compra</b>.</span>
            @if (! empty($urls['quotes']))<a class="ol-note__lnk" href="{{ $urls['quotes'] }}">Ir a Cotizaciones</a>@endif
        </div>

        {{-- Indicadores (solo si el servidor manda kpis): clic = filtro rápido por estado; otro clic lo quita --}}
        <div class="pl-kpis ol-kpis" role="group" aria-label="Indicadores de Requisiciones (clic para filtrar)" data-kpis hidden></div>

        {{-- Tabla (List Report · hoja ALV) --}}
        <section class="pl-card" aria-label="Índice de requisiciones">
            <div class="pl-card__head">
                <h2 class="pl-card__title">Índice de requisiciones</h2>
                <div class="pl-show" role="group" aria-label="Filas a mostrar en la hoja">
                    <span id="ol-n-l">Mostrar:</span>
                    <select data-f4-select class="pl-fld pl-show__sel" data-per-page aria-labelledby="ol-n-l">
                        @foreach ($perPage as $n)
                            <option value="{{ $n }}" @selected($n === 20)>{{ $n }}</option>
                        @endforeach
                        <option value="all">Todos</option>
                        <option value="other">Otro…</option>
                    </select>
                    <span class="pl-show__other" data-per-other hidden>
                        <input class="pl-fld pl-show__n" type="number" min="1" max="1000" step="1" inputmode="numeric" placeholder="N" data-per-other-n
                               aria-label="Número de filas por página (Enter aplica, Esc cancela)" title="Escribe cuántas filas quieres ver · Enter aplica · Esc cancela">
                        <button type="button" class="pl-mbtn2 pl-show__apply" data-per-other-apply>Aplicar</button>
                    </span>
                </div>
            </div>

            {{-- Acciones en lote (2 o más filas seleccionadas) --}}
            <div class="pl-batch" role="toolbar" aria-label="Acciones en lote" data-batch hidden>
                <span class="pl-batch__n">{!! $svg('check', 16, 'currentColor', '2.4') !!} <span data-batch-n></span></span>
                @if ($can['edit'])
                    <button type="button" class="pl-gbtn pl-gbtn--batch pl-gbtn--danger" data-batch-act="cancel" title="Las requisiciones no se borran: pasan a «Cancelada» con el motivo que escribas">{!! $svg('ban', 15) !!} Cancelar requisiciones</button>
                @endif
                <button type="button" class="pl-crumb pl-batch__clear" data-batch-act="clear">Quitar selección</button>
            </div>

            {{-- Hoja (Excel) · barra tipo SAP ALV --}}
            <div class="pl-alv" role="toolbar" aria-label="Barra de la hoja (ALV)">
                <div class="pl-rel">
                    <button type="button" class="pl-alv__btn" data-alv="detail" aria-label="Detalle: abrir la requisición de la fila activa">
                        {!! $svg('detalle') !!}
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Detalle</span><span class="pl-tip__d" data-detail-tip>Abre la ficha de la requisición de la fila activa. También: clic en el folio o doble clic en la fila.</span></span>
                    </button>
                </div>
                @foreach ($alv as [$id, $label, $icon, $tip, $how, $sep])
                    @if ($sep)<span class="pl-alv__sep" aria-hidden="true"></span>@endif
                    <div class="pl-rel" @if ($id === 'filter') data-filter-wrap @endif>
                        <button type="button" class="pl-alv__btn" data-alv="{{ $id }}" aria-label="{{ $label }}" aria-pressed="false">
                            {!! $svg($icon) !!}
                            <span class="pl-tip" role="tooltip"><span class="pl-tip__t">{{ $label }}</span><span class="pl-tip__d" data-tip-d>{{ $tip }}</span><span class="pl-tip__how">{{ $how }}</span></span>
                        </button>
                    </div>
                @endforeach
                <span class="pl-alv__sep" aria-hidden="true"></span>
                <div class="pl-rel" data-rowmenu-wrap>
                    <button type="button" class="pl-alv__btn" data-alv="row-actions" aria-label="Acciones de la fila" aria-haspopup="menu" aria-expanded="false">
                        {!! $svg('rowacts') !!}
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Acciones de la fila</span><span class="pl-tip__d">Ver, Aprobar, Crear Orden de Compra, Cancelar requisición</span><span class="pl-tip__how">También: clic derecho en la fila</span></span>
                    </button>
                </div>
            </div>

            <div class="pl-chips" data-chips hidden></div>

            <div class="pl-grid" data-grid></div>

            <nav class="pl-pager" aria-label="Paginación de la hoja" data-pager>
                <span role="status" class="pl-pager__range" data-page-info>—</span>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="first" aria-label="Primera página (Ctrl+RePág)" title="Primera página (Ctrl+RePág)">{!! $svg('first', 14) !!}</button>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="prev" aria-label="Página anterior (RePág)" title="Página anterior (RePág)">{!! $svg('prev', 14) !!}</button>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="next" aria-label="Página siguiente (AvPág)" title="Página siguiente (AvPág)">{!! $svg('next', 14) !!}</button>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="last" aria-label="Última página (Ctrl+AvPág)" title="Última página (Ctrl+AvPág)">{!! $svg('last', 14) !!}</button>
                <span class="pl-pager__lbl">Página</span>
                <input class="pl-fld pl-pager__in" type="number" min="1" step="1" inputmode="numeric" value="1" data-page aria-label="Ir a la página (Enter aplica)" title="Escribe la página y presiona Enter">
                <span>de <span data-last-page>1</span></span>
                <span class="pl-pager__hint" data-pg-hint></span>
            </nav>

            <div class="pl-foot" role="status" aria-label="Pie de la hoja">
                <span><b data-foot-rows>—</b> <span data-foot-system></span></span>
                <span>Total <span data-tot-lbl>total</span>: <b data-foot-total>—</b></span>
                <span class="pl-foot__sel" data-sel-info></span>
            </div>
        </section>
    </div>
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-grid.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-grid.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/orders-list.js') }}?v={{ @filemtime(public_path('js/admin/sap/orders-list.js')) }}"></script>
@endpush
