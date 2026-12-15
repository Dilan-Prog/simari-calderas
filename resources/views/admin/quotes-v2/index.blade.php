@extends('admin.layouts.master')

@section('title', 'Cotizaciones · Vista general')

@push('styles')
    {{-- La hoja ALV (SAP.Grid) y la barra de la hoja usan los estilos de la Vista general de Productos v2 (pl-*, sap-grid__*). --}}
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/quotes-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/quotes-list.css')) }}">
@endpush

@php
    /*
     * Cotizaciones v2 — Vista general («Índice de cotizaciones»), portada de VentasCRM-quotes.dc.html
     * (screen = listado) y su diálogo Eliminar (screen = eliminar). Datos: ListController::data
     * (filas de QuoteV2Presenter::row). La hoja es SAP.Grid; lógica en quotes-list.js y quotes-delete.js.
     */
    $perms = $config['perms'];
    $actions = [
        ['id' => 'create', 'label' => 'Crear', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N/Ctrl+Shift+N', 'permission' => ['quotes', 'create'], 'href' => $config['urls']['create'], 'tooltip' => 'Nueva cotización (abre Cotizaciones · Crear)'],
        ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Ver la cotización (elige una fila)'],
        ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['quotes', 'edit'], 'tooltip' => 'Editar la cotización (elige una fila)'],
        ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'shortcut' => 'Ctrl+D', 'permission' => ['quotes', 'create'], 'tooltip' => 'Copiar / duplicar: la copia queda como Borrador con la vigencia vacía'],
        ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 1, 'enabled' => false, 'shortcut' => 'Ctrl+S', 'permission' => ['quotes', 'edit'], 'tooltip' => 'Guardar: los cambios hechos en celdas de la hoja'],
        ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'group' => 1, 'enabled' => false, 'shortcut' => 'Ctrl+Shift+Z', 'permission' => ['quotes', 'edit'], 'tooltip' => 'Descartar los cambios de la hoja'],
        ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 2, 'enabled' => false, 'shortcut' => 'Ctrl+Z', 'permission' => ['quotes', 'edit'], 'tooltip' => 'Deshacer el último cambio de la hoja'],
        ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 2, 'enabled' => false, 'shortcut' => 'Ctrl+Y', 'permission' => ['quotes', 'edit'], 'tooltip' => 'Rehacer'],
        ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['quotes', 'delete'], 'tooltip' => 'Eliminar (pide confirmación): la cotización no se borra, se marca como vencida o se cancela'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+Shift+F', 'tooltip' => 'Buscar por folio, receptor o empresa'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
        ['id' => 'export', 'label' => 'Exportar', 'icon' => 'export', 'group' => 5, 'shortcut' => 'Ctrl+Shift+E', 'tooltip' => 'Exportar las columnas visibles: las filas seleccionadas o, sin selección, todas las filtradas', 'menu' => [
            ['xlsx', 'Excel (.xlsx)', '', null, false],
            ['csv', 'CSV (.csv)', '', null, false],
        ]],
        ['id' => 'flow', 'label' => 'Flujo de documentos', 'icon' => 'flow', 'group' => 5, 'tooltip' => 'Mostrar u ocultar el panel Flujo de documentos de la fila activa (Cotización → Requisición → OC → Entrega → Factura/CxC)'],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la hoja'],
        ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'preview', 'group' => 5, 'enabled' => 'one', 'shortcut' => 'Ctrl+Shift+P', 'tooltip' => 'Vista previa · PDF de la cotización (elige una fila)'],
    ];

    // Íconos del diseño (lucide). $svg(nombre, tamaño, color, grosor).
    $paths = [
        'send' => 'M14.536 21.686a.5.5 0 0 0 .937-.024l6.5-19a.496.496 0 0 0-.635-.635l-19 6.5a.5.5 0 0 0-.024.937l7.93 3.18a2 2 0 0 1 1.112 1.11zM21.854 2.147l-10.94 10.939',
        'okc' => 'M22 11.08V12a10 10 0 1 1-5.93-9.14M22 4 12 14.01l-3-3',
        'clock' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2',
        'phone' => 'M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z',
        'doc' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
        'detalle' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35M11 8v6M8 11h6',
        'asc' => 'm3 8 4-4 4 4M7 4v16M11 12h4M11 16h7M11 20h10',
        'desc' => 'm3 16 4 4 4-4M7 20V4M11 4h10M11 8h7M11 12h4',
        'filter' => 'M10 20a1 1 0 0 0 .553.895l2 1A1 1 0 0 0 14 21v-7a2 2 0 0 1 .517-1.341L21.74 4.67A1 1 0 0 0 21 3H3a1 1 0 0 0-.742 1.67l7.225 7.989A2 2 0 0 1 10 14z',
        'sigma' => 'M18 7V5a1 1 0 0 0-1-1H6.5a.5.5 0 0 0-.4.8l4.5 6a2 2 0 0 1 0 2.4l-4.5 6a.5.5 0 0 0 .4.8H17a1 1 0 0 0 1-1v-2',
        'cols' => 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 3v18M15 3v18',
        'saveLay' => 'm19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16zM12 7v6M15 10H9',
        'excel' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2',
        'print' => 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z',
        'rowacts' => 'M12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM12 6a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM12 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z',
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'check' => 'M20 6 9 17l-5-5',
        'export' => 'M12 15V3M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5',
        'trash' => 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        'first' => 'm11 17-5-5 5-5M18 17l-5-5 5-5',
        'prev' => 'm15 18-6-6 6-6',
        'next' => 'm9 18 6-6-6-6',
        'last' => 'm6 17 5-5-5-5M13 17l5-5-5-5',
    ];
    $svg = function (string $name, int $size = 16, string $stroke = 'currentColor', string $width = '2') use ($paths) {
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="' . $stroke . '" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . $paths[$name] . '"></path></svg>';
    };

    // Barra de la hoja (ALV): [id, etiqueta, ícono, descripción, «cómo», separador antes]. Sin Subtotales ni Gráfico (decisión aprobada).
    $alv = [
        ['sort-asc', 'Orden ascendente', 'asc', 'Orden ascendente por la columna activa', 'Usa la columna de la celda activa', false],
        ['sort-desc', 'Orden descendente', 'desc', 'Orden descendente por la columna activa', 'Usa la columna de la celda activa', false],
        ['filter', 'Filtro por columna', 'filter', 'Filtro por columna o campo (estado, fecha, elaboró, seguimiento)', 'Los números aceptan >, <, >=, <= y rangos', true],
        ['sums', 'Σ Total', 'sigma', 'Σ Total: suma la columna Total (MXN)', 'Clic de nuevo para quitar el total', false],
        ['columns', 'Elegir columnas / layout', 'cols', 'Elegir columnas y layout', 'Muestra, oculta y ordena columnas', true],
        ['save-layout', 'Guardar layout como variante', 'saveLay', 'Guardar layout como variante', 'Queda en tus variantes', false],
        ['excel', 'Exportar a Excel', 'excel', 'Exportar a Excel (.xlsx) con el layout actual', 'Descarga .xlsx', true],
        ['print', 'Imprimir', 'print', 'Imprimir la hoja', 'Carta horizontal', false],
    ];

    // Indicadores (clic = filtro rápido; otro clic lo quita): [id, etiqueta, ícono, color, descripción]
    $kpis = [
        ['sent', 'ENVIADAS', 'send', '#1d4ed8', 'Esperando respuesta'],
        ['accepted', 'ACEPTADAS', 'okc', '#15803d', 'Generaron requisición'],
        ['expired', 'VENCIDAS', 'clock', '#a16207', 'Pasó la vigencia'],
        ['followup', 'SEGUIMIENTO PENDIENTE', 'phone', '#c2410c', 'Enviadas sin seguimiento'],
        ['total', 'TOTAL', 'doc', '#374151', 'cotizaciones en el sistema'],
    ];
    $perPage = [10, 20, 25, 50, 100];
    $fmt = fn ($n) => number_format((int) $n);
@endphp

@section('content')
<x-sap.page
    title="Cotizaciones"
    :breadcrumb="[
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Cotizaciones', 'url' => route('admin.quotes-v2.index')],
        ['label' => 'Vista general', 'url' => null],
    ]"
    :actions="$actions"
    module="Ventas y CRM › Cotizaciones"
    :classic-url="strtok($config['urls']['classic'], '?')">

    <div class="pl ql" data-quotes-list data-config="{{ json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}">

        {{-- Indicadores compactos (clic = filtro rápido; otro clic lo quita) --}}
        <div class="pl-kpis ql-kpis" role="group" aria-label="Indicadores de Cotizaciones (clic para filtrar)">
            @foreach ($kpis as [$id, $label, $icon, $color, $sub])
                <button type="button" class="pl-kpi ql-kpi" data-kpi="{{ $id }}" aria-pressed="false" title="{{ $label }}: {{ $fmt($config['kpis'][$id] ?? 0) }} · {{ $sub }}">
                    {!! $svg($icon, 13, $color) !!}
                    <span class="pl-kpi__l">{{ $label }}</span>
                    <span class="pl-kpi__v" data-kpi-v style="color: {{ $color }}">{{ $fmt($config['kpis'][$id] ?? 0) }}</span>
                    <span class="pl-kpi__s">{{ $sub }}</span>
                </button>
            @endforeach
        </div>

        {{-- Tabla (List Report · hoja ALV) --}}
        <div class="ql-body" data-ql-body>
        <section class="pl-card" aria-label="Índice de Cotizaciones">
            <div class="pl-card__head">
                <h2 class="pl-card__title">Índice de cotizaciones</h2>
                <div class="pl-show" role="group" aria-label="Filas a mostrar en la hoja">
                    <span id="ql-n-l">Mostrar:</span>
                    <select data-f4-select class="pl-fld pl-show__sel" data-per-page aria-labelledby="ql-n-l">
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
                @if ($perms['edit'])
                    <button type="button" class="pl-gbtn pl-gbtn--batch" data-batch-act="sent">{!! $svg('send', 15) !!} Marcar como enviada</button>
                    <button type="button" class="pl-gbtn pl-gbtn--batch" data-batch-act="expired">{!! $svg('clock', 15) !!} Marcar como vencida</button>
                @endif
                <button type="button" class="pl-gbtn pl-gbtn--batch" data-batch-act="pdf" title="Un .zip con el PDF de cada cotización (máx. 50)">{!! $svg('export', 15) !!} Descargar PDF</button>
                @if ($perms['followup'] && $config['urls']['followUp'])
                    <button type="button" class="pl-gbtn pl-gbtn--batch" data-batch-act="followup" title="Se crean lead, negocio y tarea en la Bandeja de leads">{!! $svg('phone', 15) !!} Dar seguimiento</button>
                @endif
                @if ($perms['delete'])
                    <button type="button" class="pl-gbtn pl-gbtn--batch pl-gbtn--danger" data-batch-act="delete">{!! $svg('trash', 15) !!} Eliminar</button>
                @endif
                <button type="button" class="pl-crumb pl-batch__clear" data-batch-act="clear">Quitar selección</button>
            </div>

            {{-- Hoja (Excel) · barra tipo SAP ALV --}}
            <div class="pl-alv" role="toolbar" aria-label="Barra de la hoja (ALV)">
                <div class="pl-rel">
                    <button type="button" class="pl-alv__btn" data-alv="detail" aria-label="Detalle: abrir la cotización de la fila activa">
                        {!! $svg('detalle') !!}
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Detalle</span><span class="pl-tip__d" data-detail-tip>Abre la cotización de la fila activa. También: clic en el folio.</span></span>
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
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Acciones de la fila</span><span class="pl-tip__d">Ver, Editar, Copiar, Descargar PDF, Enviar por correo, Dar seguimiento, Eliminar</span><span class="pl-tip__how">También: clic derecho en la fila</span></span>
                    </button>
                </div>
                <div class="pl-alv__right">
                    <button type="button" class="pl-alv__btn pl-alv__ed" data-alv="help" aria-label="Edición en celda: doble clic o F2 para editar; Enter baja, Tab a la derecha, Esc cancela">
                        {!! $svg('pencil', 13) !!} Edición en celda
                        <span class="pl-tip pl-tip--right" role="tooltip"><span class="pl-tip__t">Edición en celda</span><span class="pl-tip__d">Doble clic o F2 edita Receptor, Empresa, Válido hasta y Estado · Enter baja · Tab a la derecha · Esc cancela. La celda cambiada queda marcada en la esquina.</span><span class="pl-tip__how">Se aplica con «Guardar»</span></span>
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
                <span class="pl-foot__chg" data-changes hidden><span class="pl-foot__tri" aria-hidden="true"></span><span data-changes-n></span></span>
                <span class="pl-foot__sel" data-sel-info></span>
            </div>
        </section>

        {{-- Panel lateral «Flujo de documentos» de la fila activa (quotes-list.js lo llena desde quotes-v2.flow). --}}
        <aside class="ql-flow" data-flow aria-label="Flujo de documentos de la cotización activa" aria-live="polite">
            <div class="ql-flow__head">
                <span class="ql-flow__title">Flujo de documentos</span>
                <span class="ql-flow__num" data-flow-num></span>
                <button type="button" class="pl-alv__btn ql-flow__close" data-flow-close aria-label="Ocultar el panel Flujo de documentos" title="Ocultar el panel">×</button>
            </div>
            <div class="ql-flow__body" data-flow-body><p class="ql-flow__empty">Elige una fila para ver su flujo: Cotización → Requisición → Orden de compra → Entrega → Factura/CxC.</p></div>
        </aside>
        </div>
    </div>
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-grid.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-grid.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/quotes-list.js') }}?v={{ @filemtime(public_path('js/admin/sap/quotes-list.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/quotes-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/quotes-delete.js')) }}"></script>
@endpush
