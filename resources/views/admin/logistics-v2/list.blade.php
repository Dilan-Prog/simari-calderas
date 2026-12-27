@extends('admin.layouts.master')

@section('title', $page['title'] . ' · Vista general')

@push('styles')
    {{-- La hoja ALV (SAP.Grid) toma sus estilos de products-list.css; KPIs, lote, píldoras y menú de fila de payables-list.css. --}}
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-list.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/logistics.css') }}?v={{ @filemtime(public_path('css/admin/sap/logistics.css')) }}">
    @foreach ($page['styles'] ?? [] as $css)
        <link rel="stylesheet" href="{{ asset($css) }}?v={{ @filemtime(public_path($css)) }}">
    @endforeach
@endpush

@php
    /*
     * Logística v2 — Vista general compartida por Envíos, Recolecciones y Paqueterías (Logistica-*.dc.html, pantalla
     * listado, motor «hoja ALV» de Productos): indicadores que filtran (M.kpis), filtro por columna o por campo
     * (M.filters), variantes (M.variants) + layouts guardados, acciones en lote (M.bulk), menú de fila (M.rowMenu) y,
     * si el diseño lo trae, Exportar. La hoja es de solo lectura: doble clic o Enter abre la ficha.
     * $page = [title, crumb, module, actions, classic]; $config = configuración de logistics-list.js.
     */
    $paths = [
        'detalle' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35M11 8v6M8 11h6',
        'asc' => 'm3 8 4-4 4 4M7 4v16M11 12h4M11 16h7M11 20h10',
        'desc' => 'm3 16 4 4 4-4M7 20V4M11 4h10M11 8h7M11 12h4',
        'filter' => 'M10 20a1 1 0 0 0 .553.895l2 1A1 1 0 0 0 14 21v-7a2 2 0 0 1 .517-1.341L21.74 4.67A1 1 0 0 0 21 3H3a1 1 0 0 0-.742 1.67l7.225 7.989A2 2 0 0 1 10 14z',
        'sigma' => 'M18 7V5a1 1 0 0 0-1-1H6.5a.5.5 0 0 0-.4.8l4.5 6a2 2 0 0 1 0 2.4l-4.5 6a.5.5 0 0 0 .4.8H17a1 1 0 0 0 1-1v-2',
        'cols' => 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 3v18M15 3v18',
        'saveLay' => 'm19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16zM12 7v6M15 10H9',
        'excel' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2',
        'print' => 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z',
        'more' => 'M12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM19 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM5 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z',
        'check' => 'M20 6 9 17l-5-5',
        'kpi' => 'M3 3v16a2 2 0 0 0 2 2h16M7 16l4-4 4 4 6-6',
        'first' => 'm11 17-5-5 5-5M18 17l-5-5 5-5',
        'prev' => 'm15 18-6-6 6-6',
        'next' => 'm9 18 6-6-6-6',
        'last' => 'm6 17 5-5-5-5M13 17l5-5-5-5',
    ];
    $svg = function (string $name, int $size = 16, string $stroke = 'currentColor', string $width = '2') use ($paths) {
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="' . $stroke . '" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . $paths[$name] . '"></path></svg>';
    };
    $alv = [
        ['sort-asc', 'Orden ascendente', 'asc', 'Orden ascendente por la columna activa', 'Usa la columna de la celda activa', false],
        ['sort-desc', 'Orden descendente', 'desc', 'Orden descendente por la columna activa', 'Usa la columna de la celda activa', false],
        ['filter', 'Filtro por columna', 'filter', 'Filtro por columna o por campo', 'Columna o campo del filtro', true],
        ['sums', 'Σ Total', 'sigma', 'Σ Total de las columnas numéricas filtradas', 'Totales en la barra de estado', false],
        ['columns', 'Elegir columnas / layout', 'cols', 'Elegir columnas y layout', 'Muestra, oculta y ordena columnas', true],
        ['save-layout', 'Guardar layout como variante', 'saveLay', 'Guardar layout como variante', 'Queda en tus variantes', false],
        ['excel', 'Exportar a Excel', 'excel', 'Exportar a Excel (.xlsx) con el layout actual', 'Descarga .xlsx', true],
        ['print', 'Imprimir', 'print', 'Imprimir la hoja', 'Carta horizontal', false],
    ];
    $user = auth()->user();
    $canBulk = fn ($b) => empty($b['permission']) || ($user && $user->hasPermission($b['permission'][0], $b['permission'][1]));
@endphp

@section('content')
<x-sap.page :f4-selects="true" :sap-dates="true"
    :title="$page['title']"
    :breadcrumb="[['label' => $page['section'] ?? 'Logística', 'url' => null], ['label' => $page['title'], 'url' => null]]"
    :actions="$page['actions']"
    :module="($page['section'] ?? 'Logística') . ' › ' . $page['title']"
    find-scope="filas de la hoja"
    :classic-url="$page['classic'] ?? null">

    <div class="pl pv lgx" data-lgx-list>
        <script type="application/json" data-lgx-config>{!! json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>

        <p class="lgx-sub">{{ $page['subtitle'] }}</p>

        @if (! empty($config['kpis']))
            <div class="pv-kpis" role="group" aria-label="Indicadores de {{ $page['title'] }} (clic para filtrar)" data-kpis>
                @foreach ($config['kpis'] as $k)
                    <button type="button" class="pv-kpi" data-kpi="{{ $k['key'] }}" aria-pressed="false" style="--pv-kpi-c: {{ $k['color'] ?? '#6b7280' }}"
                            title="{{ $k['label'] }}: {{ $k['value'] }} · {{ $k['desc'] }}">
                        {!! $svg('kpi', 13) !!}
                        <span class="pv-kpi__l">{{ $k['label'] }}</span>
                        <span class="pv-kpi__v" data-kpi-v>{{ $k['value'] }}</span>
                        <span class="pv-kpi__d" data-kpi-d>{{ $k['desc'] }}</span>
                    </button>
                @endforeach
            </div>
        @endif

        <section class="pl-card" aria-label="{{ $page['index'] }}">
            <div class="pl-card__head">
                <h2 class="pl-card__title">{{ $page['index'] }}</h2>
                <div class="pl-show" role="group" aria-label="Filas a mostrar en la hoja">
                    <span id="lgx-n-l">Mostrar:</span>
                    <select data-f4 class="pl-fld pl-show__sel" data-per-page aria-labelledby="lgx-n-l">
                        @foreach ($config['perPage'] as $n)
                            <option value="{{ $n }}" @selected($n === $config['perPageDefault'])>{{ $n }}</option>
                        @endforeach
                        <option value="all">Todos</option>
                        <option value="other">Otro…</option>
                    </select>
                    <span class="pl-show__other" data-per-other hidden>
                        <input class="pl-fld pl-show__n" type="number" min="1" max="9999" step="1" inputmode="numeric" placeholder="N" data-per-other-n
                               aria-label="Número de filas por página (Enter aplica, Esc cancela)">
                        <button type="button" class="pl-mbtn2 pl-show__apply" data-per-other-apply>Aplicar</button>
                    </span>
                </div>
                <div class="pv-variant" role="group" aria-label="Variante">
                    <span id="lgx-var-l">Variante:</span>
                    <select data-f4 class="pl-fld pv-variant__sel" data-variant aria-labelledby="lgx-var-l" title="Variantes del diseño y layouts guardados"></select>
                </div>
            </div>

            {{-- Acciones en lote (M.bulk; 2 o más filas seleccionadas) --}}
            <div class="pl-batch pv-batch" role="toolbar" aria-label="Acciones en lote" data-batch hidden>
                <span class="pl-batch__n">{!! $svg('check', 16, 'currentColor', '2.4') !!} <span data-batch-n></span></span>
                @foreach ($config['bulk'] as $b)
                    @continue(! $canBulk($b))
                    @if (($b['kind'] ?? '') === 'soon')
                        <button type="button" class="pv-bbtn is-soon" disabled title="{{ $b['title'] ?? 'Propuesta: hoy no existe en el sistema' }}">{{ $b['label'] }} <span class="pv-soon">Próximamente</span></button>
                    @else
                        <button type="button" class="pv-bbtn {{ ($b['kind'] ?? '') === 'delete' ? 'pv-bbtn--danger' : '' }}" data-batch-act="{{ $b['id'] }}" title="{{ $b['title'] ?? $b['label'] }}">{{ $b['label'] }}</button>
                    @endif
                @endforeach
                <button type="button" class="pl-crumb pl-batch__clear" data-batch-act="clear">Quitar selección</button>
            </div>

            <div class="pl-alv" role="toolbar" aria-label="Barra de la hoja (ALV)">
                <div class="pl-rel">
                    <button type="button" class="pl-alv__btn" data-alv="detail" aria-label="Detalle: abrir la ficha de la fila activa">
                        {!! $svg('detalle') !!}
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Detalle</span><span class="pl-tip__d" data-detail-tip>Abre la ficha de la fila activa. También: clic en la liga, Enter o doble clic.</span></span>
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
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Acciones de la fila</span><span class="pl-tip__d" data-tip-d>Acciones de la fila activa</span><span class="pl-tip__how">También con clic derecho</span></span>
                    </button>
                </div>
                <div class="pl-alv__right"><span class="pv-ro">Solo lectura · doble clic o Enter abre la ficha</span></div>
            </div>

            <div class="pl-chips" data-chips hidden></div>

            <div class="pl-grid pv-grid" data-grid></div>

            <nav class="pl-pager" aria-label="Paginación de la hoja" data-pager>
                <span role="status" class="pl-pager__range" data-page-info>—</span>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="first" aria-label="Primera página">{!! $svg('first', 14) !!}</button>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="prev" aria-label="Página anterior">{!! $svg('prev', 14) !!}</button>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="next" aria-label="Página siguiente">{!! $svg('next', 14) !!}</button>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="last" aria-label="Última página">{!! $svg('last', 14) !!}</button>
                <span class="pl-pager__lbl">Página</span>
                <input class="pl-fld pl-pager__in" type="number" min="1" step="1" inputmode="numeric" value="1" data-page aria-label="Ir a la página (Enter aplica)">
                <span>de <span data-last-page>1</span></span>
            </nav>

            <div class="pl-foot" role="status" aria-label="Pie de la hoja">
                <span><b data-foot-rows>—</b></span>
                <span class="pv-foot__bal" data-foot-totals></span>
                <span class="pl-foot__sel" data-sel-info></span>
            </div>
        </section>
    </div>
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-grid.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-grid.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/logistics-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/logistics-delete.js')) }}"></script>
    @foreach ($page['scripts'] ?? [] as $js)
        <script src="{{ asset($js) }}?v={{ @filemtime(public_path($js)) }}"></script>
    @endforeach
    <script src="{{ asset('js/admin/sap/logistics-list.js') }}?v={{ @filemtime(public_path('js/admin/sap/logistics-list.js')) }}"></script>
@endpush
