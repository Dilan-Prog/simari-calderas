@extends('admin.layouts.master')

@section('title', 'Cuentas por cobrar')

@push('styles')
    {{-- La hoja ALV (SAP.Grid) toma sus estilos de products-list.css (sap-grid__*, barra ALV, pie y diálogos de la hoja). --}}
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/receivables-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/receivables-list.css')) }}">
@endpush

@php
    /*
     * Cuentas por Cobrar v2 — hoja «Cuentas por cobrar», portada de Finanzas-receivables.dc.html (pantalla listado).
     * Hoja ALV de consulta (sin edición en celda): filas vencidas en rojo claro, Σ de Total / Pagado / Saldo, indicadores
     * que filtran, variantes y layouts guardados. «Enviar recordatorio de cobranza»: Próximamente (deshabilitado).
     */
    $u = $gridConfig['urls'];
    $actions = [
        ['id' => 'create', 'label' => 'Crear', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['receivables', 'create'], 'href' => $u['create'], 'tooltip' => 'Nueva cuenta por cobrar (también desde una cotización aceptada)'],
        ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
        ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['receivables', 'edit'], 'tooltip' => 'Editar · Ctrl+E (selecciona una fila)'],
        ['id' => 'pay', 'label' => 'Registrar cobro', 'icon' => 'save', 'group' => 2, 'enabled' => 'one', 'permission' => ['receivables', 'edit'], 'tooltip' => 'Registrar un cobro de la cuenta seleccionada (con saldo)'],
        ['id' => 'remind', 'label' => 'Enviar recordatorio', 'icon' => 'flow', 'group' => 2, 'enabled' => false, 'badge' => 'Próximamente', 'tooltip' => 'Enviar recordatorio de cobranza: próximamente'],
        ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['receivables', 'delete'], 'tooltip' => 'Eliminar (revisa dependencias y pide confirmación)'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por folio o cliente'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
        ['id' => 'aging', 'label' => 'Antigüedad de saldos', 'icon' => 'preview', 'group' => 5, 'tooltip' => 'Reporte de antigüedad de saldos por cliente'],
    ];
    // Íconos del diseño (lucide). $svg(nombre, tamaño, color, grosor).
    $paths = [
        'detalle' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35M11 8v6M8 11h6',
        'asc' => 'm3 8 4-4 4 4M7 4v16M11 12h4M11 16h7M11 20h10',
        'desc' => 'm3 16 4 4 4-4M7 20V4M11 4h10M11 8h7M11 12h4',
        'filter' => 'M10 20a1 1 0 0 0 .553.895l2 1A1 1 0 0 0 14 21v-7a2 2 0 0 1 .517-1.341L21.74 4.67A1 1 0 0 0 21 3H3a1 1 0 0 0-.742 1.67l7.225 7.989A2 2 0 0 1 10 14z',
        'sigma' => 'M18 7V5a1 1 0 0 0-1-1H6.5a.5.5 0 0 0-.4.8l4.5 6a2 2 0 0 1 0 2.4l-4.5 6a.5.5 0 0 0 .4.8H17a1 1 0 0 0 1-1v-2',
        'sub' => 'M21 12h-8M21 6H8M21 18h-8M3 6v4c0 1.1.9 2 2 2h3M3 10v6c0 1.1.9 2 2 2h3',
        'cols' => 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 3v18M15 3v18',
        'saveLay' => 'm19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16zM12 7v6M15 10H9',
        'excel' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2',
        'print' => 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z',
        'more' => 'M12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM19 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM5 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z',
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'tool' => 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
        'check' => 'M20 6 9 17l-5-5',
        'first' => 'm11 17-5-5 5-5M18 17l-5-5 5-5',
        'prev' => 'm15 18-6-6 6-6',
        'next' => 'm9 18 6-6-6-6',
        'last' => 'm6 17 5-5-5-5M13 17l5-5-5-5',
    ];
    $svg = function (string $name, int $size = 16, string $stroke = 'currentColor', string $width = '2') use ($paths) {
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="' . $stroke . '" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . $paths[$name] . '"></path></svg>';
    };

    // Barra de la hoja (ALV) del diseño: [id, etiqueta, ícono, descripción, «cómo», separador antes]. Sin «Gráfico» (descartado).
    $alv = [
        ['sort-asc', 'Orden ascendente', 'asc', 'Orden ascendente por la columna activa', 'Usa la columna de la celda activa', false],
        ['sort-desc', 'Orden descendente', 'desc', 'Orden descendente por la columna activa', 'Usa la columna de la celda activa', false],
        ['filter', 'Filtro por columna', 'filter', 'Filtro por columna o por campo', 'Columna o campo del filtro', true],
        ['sums', 'Σ Total', 'sigma', 'Σ Total: suma una columna numérica', 'Clic de nuevo para quitar el total', false],
        ['subtotals', 'Subtotales', 'sub', 'Subtotales: agrupa por la columna activa con fila de subtotal', 'Clic de nuevo para desagrupar', false],
        ['columns', 'Elegir columnas / layout', 'cols', 'Elegir columnas y layout', 'Muestra, oculta y ordena columnas', true],
        ['save-layout', 'Guardar layout como variante', 'saveLay', 'Guardar layout como variante', 'Queda en tus variantes', false],
        ['excel', 'Exportar a Excel', 'excel', 'Exportar a Excel (.xlsx) con el layout actual', 'Descarga .xlsx', true],
        ['print', 'Imprimir', 'print', 'Imprimir la hoja', 'Carta horizontal', false],
    ];
    $kpiTone = ['bad' => 'rl-kpi--bad', 'ok' => 'rl-kpi--ok', 'info' => 'rl-kpi--info'];
@endphp

@section('content')
<x-sap.page :f4-selects="true" :sap-dates="true"
    title="Cuentas por cobrar"
    :breadcrumb="[
        ['label' => 'Finanzas', 'url' => null],
        ['label' => 'Cuentas por cobrar', 'url' => null],
    ]"
    :actions="$actions"
    module="Finanzas › Cuentas por cobrar"
    :classic-url="$u['classic']">

    <div class="pl rl" data-receivables-list data-config="{{ json_encode($gridConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}">

        {{-- Indicadores (M.kpis): clic filtra la hoja; otro clic quita el filtro. Importes en MXN equivalente. --}}
        <div class="rl-kpis" data-kpis role="group" aria-label="Indicadores de cuentas por cobrar">
            @foreach ($kpis as $k)
                <button type="button" class="rl-kpi {{ $kpiTone[$k['tone']] ?? '' }}" aria-pressed="false" data-kpi-l="{{ $k['l'] }}" data-kpi-q='@json($k['q'])' title="Filtrar la hoja: {{ $k['l'] }}">
                    <span class="rl-kpi__l">{{ $k['l'] }}</span>
                    <span class="rl-kpi__v">${{ number_format($k['v'], 2) }}</span>
                    <span class="rl-kpi__d">{{ $k['d'] }}</span>
                </button>
            @endforeach
        </div>

        <section class="pl-card" aria-label="Cuentas por cobrar">
            <div class="pl-card__head">
                <h2 class="pl-card__title">Cuentas por cobrar</h2>
                <div class="pl-show" role="group" aria-label="Filas a mostrar en la hoja">
                    <span id="rl-n-l">Mostrar:</span>
                    <select class="pl-fld pl-show__sel" data-per-page aria-labelledby="rl-n-l">
                        @foreach ($gridConfig['perPage'] as $n)
                            <option value="{{ $n }}" @selected($n === $gridConfig['perPageDefault'])>{{ $n }}</option>
                        @endforeach
                        <option value="all">Todos</option>
                        <option value="other">Otro…</option>
                    </select>
                    <span class="pl-show__other" data-per-other hidden>
                        <input class="pl-fld pl-show__n" type="number" min="1" max="9999" step="1" inputmode="numeric" placeholder="N" data-per-other-n
                               aria-label="Número de filas por página (Enter aplica, Esc cancela)" title="Escribe cuántas filas quieres ver · Enter aplica · Esc cancela">
                        <button type="button" class="pl-mbtn2 pl-show__apply" data-per-other-apply>Aplicar</button>
                    </span>
                </div>
                <div class="pl-card__right"><span class="rl-legend" title="Vencimiento anterior a hoy con saldo"><i aria-hidden="true"></i> Vencida</span></div>
            </div>

            {{-- Acciones en lote (2 o más filas seleccionadas) --}}
            <div class="pl-batch rl-batch" role="toolbar" aria-label="Acciones en lote" data-batch hidden>
                <span class="pl-batch__n">{!! $svg('check', 16, 'currentColor', '2.4') !!} <span data-batch-n></span></span>
                <button type="button" class="rl-bbtn" data-batch-act="statement" title="Estado de cuenta del cliente (documentos de un solo cliente)">Estado de cuenta</button>
                <button type="button" class="rl-bbtn" data-batch-act="excel">Exportar seleccionadas</button>
                <button type="button" class="rl-bbtn" disabled title="Los recordatorios automáticos de cobranza llegarán pronto">Enviar recordatorio <span class="sap-soon">Próximamente</span></button>
                @if ($gridConfig['canDelete'])
                    <button type="button" class="rl-bbtn rl-bbtn--danger" data-batch-act="delete">Eliminar</button>
                @endif
                <button type="button" class="pl-crumb pl-batch__clear" data-batch-act="clear">Quitar selección</button>
            </div>
            {{-- Hoja (Excel) · barra tipo SAP ALV --}}
            <div class="pl-alv" role="toolbar" aria-label="Barra de la hoja (ALV)">
                <div class="pl-rel">
                    <button type="button" class="pl-alv__btn" data-alv="detail" aria-label="Detalle: abrir la ficha de la fila activa">
                        {!! $svg('detalle') !!}
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Detalle</span><span class="pl-tip__d" data-detail-tip>Abre la ficha de la fila activa. También: clic en la liga de la columna clave o Enter.</span></span>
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
                    <button type="button" class="pl-alv__btn" data-alv="row-menu" aria-label="Acciones de la fila" aria-pressed="false" aria-haspopup="menu">
                        {!! $svg('more') !!}
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Acciones de la fila</span><span class="pl-tip__d" data-tip-d>Acciones de la fila activa</span><span class="pl-tip__how">Ver, editar, copiar y más</span></span>
                    </button>
                </div>
                <div class="pl-alv__right">
                    <button type="button" class="pl-alv__btn pl-alv__ed" data-alv="help" aria-label="Solo lectura: la hoja es de consulta; abre la ficha para editar o registrar un cobro.">
                        {!! $svg('pencil', 13) !!} Solo lectura
                        <span class="pl-tip pl-tip--right" role="tooltip">
                            <span class="pl-tip__t">Solo lectura</span>
                            <span class="pl-tip__d">La hoja de cuentas por cobrar no se edita en celda.</span>
                            <span class="pl-tip__how">Detalle o clic en el folio abre la ficha</span>
                        </span>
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
                <span><b data-foot-rows>—</b></span>
                <span class="pl-foot__chg" data-changes hidden><span class="pl-foot__tri" aria-hidden="true"></span><span data-changes-n></span></span>
                <span class="pl-foot__sel" data-sel-info></span>
            </div>
        </section>
    </div>

</x-sap.page>
@endsection

@include('admin.receivables-v2._tour')

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-grid.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-grid.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/receivables-list.js') }}?v={{ @filemtime(public_path('js/admin/sap/receivables-list.js')) }}"></script>
@endpush
