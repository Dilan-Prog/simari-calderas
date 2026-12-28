@extends('admin.layouts.master')

@section('title', 'Bandeja de Leads · Vista general')

@push('styles')
    {{-- La hoja ALV (SAP.Grid) toma sus estilos de products-list.css (sap-grid__*, KPIs, barra ALV, pie y diálogos de la hoja).
         leads-list.css lo carga el parcial del diálogo Eliminar. --}}
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
@endpush

@php
    /*
     * Bandeja de leads v2 — Vista general «Índice de bandeja de Leads», portada de VentasCRM-leads-inbox.dc.html
     * (pantalla listado, motor «hoja ALV» igual al de Productos, Clientes y Pipelines). Contrato:
     * contratos-leads-embudo-sap.md (agente LIST). Barra del diseño: sin Exportar ni Importar (acciones.exportar /
     * importar = false); «Respuestas rápidas» (importN) es botón del encabezado de la tarjeta; «Flujo de documentos» en gris.
     */
    $u = $gridConfig['urls'];
    $actions = [
        ['id' => 'create', 'label' => 'Nuevo lead', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['leads-inbox', 'create'], 'href' => $u['create'], 'tooltip' => 'Registrar lead manual'],
        ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
        ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['leads-inbox', 'edit'], 'tooltip' => 'Editar · Ctrl+E (selecciona una fila)'],
        ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'shortcut' => 'Ctrl+D', 'permission' => ['leads-inbox', 'create'], 'tooltip' => 'Copiar / duplicar (selecciona una sola fila)'],
        ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 1, 'enabled' => false, 'shortcut' => 'Ctrl+S', 'permission' => ['leads-inbox', 'edit'], 'tooltip' => 'Guardar los cambios de la hoja (edita una celda con F2 o doble clic)'],
        ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'group' => 1, 'enabled' => false, 'shortcut' => 'Ctrl+Shift+Z', 'permission' => ['leads-inbox', 'edit'], 'tooltip' => 'Descartar los cambios de la hoja'],
        ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 2, 'enabled' => false, 'shortcut' => 'Ctrl+Z', 'permission' => ['leads-inbox', 'edit'], 'tooltip' => 'Deshacer la última edición'],
        ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 2, 'enabled' => false, 'shortcut' => 'Ctrl+Y', 'permission' => ['leads-inbox', 'edit'], 'tooltip' => 'Rehacer'],
        ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['leads-inbox', 'edit'], 'tooltip' => 'Eliminar (pide confirmación; selecciona una o más filas)'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar en bandeja de leads'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
        ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'preview', 'group' => 5, 'enabled' => 'one', 'shortcut' => 'Ctrl+Shift+P', 'tooltip' => 'Vista previa en el sitio (selecciona una sola fila)'],
        ['id' => 'flow', 'label' => 'Flujo de documentos', 'icon' => 'flow', 'group' => 6, 'enabled' => false, 'shortcut' => 'Ctrl+Shift+F', 'tooltip' => 'Flujo de documentos: no aplica en Bandeja de Leads (es para cotizaciones, requisiciones…)'],
    ];

    // Íconos del diseño (lucide). $svg(nombre, tamaño, color, grosor).
    $paths = [
        'kpi' => 'M3 3v16a2 2 0 0 0 2 2h16M7 14l4-4 3 3 5-6',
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
        'admin' => 'M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83zM22 17.65l-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65M22 12.65l-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65',
        'tool' =>'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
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
    $canEdit = $gridConfig['canEdit'];
@endphp

@section('content')
<x-sap.page
    title="Bandeja de Leads"
    :breadcrumb="[
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Bandeja de Leads', 'url' => null],
    ]"
    :actions="$actions"
    module="Ventas y CRM › Bandeja de Leads"
    :classic-url="$u['classic']">

    <div class="pl lv2" data-leads-list data-config="{{ json_encode($gridConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}">

        {{-- Indicadores (M.kpis del diseño): clic = filtro; otro clic lo quita --}}
        <div class="pl-kpis" role="group" aria-label="Indicadores de Bandeja de Leads (clic para filtrar)">
            @foreach ($kpis as $k)
                <button type="button" class="pl-kpi" data-kpi="{{ $k['key'] }}" aria-pressed="false" title="{{ $k['label'] }}: {{ $k['display'] }} · {{ $k['sub'] }}">
                    {!! $svg('kpi', 13, $k['color'] ?? '#6b7280') !!}
                    <span class="pl-kpi__l">{{ $k['label'] }}</span>
                    <span class="pl-kpi__v" data-kpi-v @if ($k['color']) style="color: {{ $k['color'] }}" @endif>{{ $k['display'] }}</span>
                    <span class="pl-kpi__s" data-kpi-s>{{ $k['sub'] }}</span>
                </button>
            @endforeach
        </div>

        {{-- Tabla (List Report · hoja ALV) --}}
        <section class="pl-card" aria-label="Índice de Bandeja de Leads">
            <div class="pl-card__head">
                <h2 class="pl-card__title">Índice de bandeja de Leads</h2>
                <div class="pl-show" role="group" aria-label="Filas a mostrar en la hoja">
                    <span id="lv2-n-l">Mostrar:</span>
                    <select data-f4-select class="pl-fld pl-show__sel" data-per-page aria-labelledby="lv2-n-l">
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
                @if ($repliesUrl || $subs)
                    {{-- modActs del diseño: importN «Respuestas rápidas» (ícono de herramienta) y M.subs como ligas
                         «Administrar …» (ícono de capas) a cada submódulo con su propia vista general. --}}
                    <div class="pl-card__right">
                        @if ($repliesUrl)
                            <a class="pl-gbtn lv2-gbtn--link" href="{{ $repliesUrl }}" title="Administrar respuestas rápidas (escribe / en el mensaje)">{!! $svg('tool', 15) !!} Respuestas rápidas</a>
                        @endif
                        @foreach ($subs as $s)
                            <a class="pl-gbtn lv2-gbtn--link" href="{{ $s['href'] }}" title="Abrir Bandeja de Leads › {{ $s['n'] }} (submódulo con su propia vista general)">{!! $svg('admin', 15) !!} Administrar {{ mb_strtolower(mb_substr($s['n'], 0, 1)) . mb_substr($s['n'], 1) }}</a>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Acciones en lote (1 o más filas seleccionadas, como el diseño) --}}
            <div class="pl-batch lv2-batch" role="toolbar" aria-label="Acciones en lote" data-batch hidden>
                <span class="pl-batch__n">{!! $svg('check', 16, 'currentColor', '2.4') !!} <span data-batch-n></span></span>
                @if ($canEdit)
                    <button type="button" class="lv2-bbtn" data-batch-act="take">Tomar lead</button>
                    <div class="pl-rel" data-pick-wrap="assign"><button type="button" class="lv2-bbtn" data-batch-act="assign" aria-haspopup="menu">Asignar responsable <span class="lv2-prop">propuesta</span></button></div>
                    <button type="button" class="lv2-bbtn" data-batch-act="close">Cerrar conversación</button>
                    <div class="pl-rel" data-pick-wrap="tag"><button type="button" class="lv2-bbtn" data-batch-act="tag" aria-haspopup="menu">Agregar etiqueta</button></div>
                    @if (\App\Models\AdVisit::supportsChannel())
                        <div class="pl-rel" data-pick-wrap="channel"><button type="button" class="lv2-bbtn" data-batch-act="channel" aria-haspopup="menu">Llegó por</button></div>
                    @endif
                    <button type="button" class="lv2-bbtn lv2-bbtn--danger" data-batch-act="delete">Eliminar</button>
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
                    <button type="button" class="pl-alv__btn pl-alv__ed" data-alv="help"
                            aria-label="{{ $canEdit ? 'Edición en celda: Doble clic o F2 edita · Enter baja · Tab a la derecha · Esc cancela. La celda cambiada queda marcada en la esquina.' : 'Solo lectura: tu rol no puede editar leads; la hoja es de consulta.' }}">
                        {!! $svg('pencil', 13) !!} {{ $canEdit ? 'Edición en celda' : 'Solo lectura' }}
                        <span class="pl-tip pl-tip--right" role="tooltip">
                            <span class="pl-tip__t">{{ $canEdit ? 'Edición en celda' : 'Solo lectura' }}</span>
                            <span class="pl-tip__d">{{ $canEdit ? 'Doble clic o F2 edita · Enter baja · Tab a la derecha · Esc cancela. La celda cambiada queda marcada en la esquina.' : 'Tu rol no puede editar leads; la hoja es de consulta.' }}</span>
                            <span class="pl-tip__how">{{ $canEdit ? '«Guardar» de la barra aplica los cambios' : 'Detalle o clic en la liga abre la ficha' }}</span>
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
                <span data-foot-totals></span>
                <span class="pl-foot__chg" data-changes hidden><span class="pl-foot__tri" aria-hidden="true"></span><span data-changes-n></span></span>
                <span class="pl-foot__sel" data-sel-info></span>
            </div>
        </section>
    </div>

    @include('admin.leads-v2.partials.delete-dialog')
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-grid.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-grid.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/leads-list.js') }}?v={{ @filemtime(public_path('js/admin/sap/leads-list.js')) }}"></script>
@endpush
