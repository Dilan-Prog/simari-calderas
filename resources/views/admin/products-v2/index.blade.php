@extends('admin.layouts.master')

@section('title', !empty($salesContext) ? 'Listado de Productos · Vista general' : 'Productos · Vista general')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
@endpush

@php
    /*
     * Productos v2 — Vista general (List Report) portada de ProductosVistaGeneral.dc.html
     * (contrato: side-session-notes/contratos-fidelidad-diseno.md, parte LIST2).
     * Barra de acciones en el orden del diseño; las que dependen de la selección (filas de la
     * hoja) se habilitan con SAP.selection. «Editar en lote» vive en la barra de selección.
     */
    $actions = [
        ['id' => 'create', 'label' => 'Crear', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+Shift+N', 'permission' => ['products', 'create'], 'href' => $gridConfig['urls']['create'], 'tooltip' => 'Crear producto'],
        ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Ver la ficha (elige una fila)'],
        ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['products', 'edit'], 'tooltip' => 'Editar la ficha (elige una fila)'],
        ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'shortcut' => 'Ctrl+D', 'permission' => ['products', 'create'], 'tooltip' => 'Copiar: selecciona un solo producto'],
        ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 1, 'enabled' => false, 'shortcut' => 'Ctrl+S', 'permission' => ['products', 'edit'], 'tooltip' => 'Guardar: disponible al editar celdas de la hoja'],
        ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'group' => 1, 'enabled' => false, 'shortcut' => 'Ctrl+Shift+Z', 'permission' => ['products', 'edit'], 'tooltip' => 'Descartar: disponible al editar celdas de la hoja'],
        ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 2, 'enabled' => false, 'shortcut' => 'Ctrl+Z', 'permission' => ['products', 'edit'], 'tooltip' => 'Deshacer el último cambio del listado'],
        ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 2, 'enabled' => false, 'shortcut' => 'Ctrl+Y', 'permission' => ['products', 'edit'], 'tooltip' => 'Rehacer'],
        ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['products', 'delete'], 'tooltip' => 'Eliminar: va a la papelera 30 días (selecciona productos)'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+Shift+F', 'tooltip' => 'Buscar en productos (SKU, nombre o modelo)'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
        ['id' => 'export', 'label' => 'Exportar', 'icon' => 'export', 'group' => 5, 'shortcut' => 'Ctrl+Shift+E', 'tooltip' => 'Exportar a Excel, CSV o PDF'],
        ['id' => 'import', 'label' => 'Importar', 'icon' => 'import', 'group' => 5, 'permission' => ['products', 'edit'], 'href' => $gridConfig['urls']['import'], 'tooltip' => 'Importar productos desde Excel o CSV'],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir el listado'],
        ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'preview', 'group' => 5, 'shortcut' => 'Ctrl+Shift+P', 'tooltip' => 'Vista previa de impresión'],
        ['id' => 'flow', 'label' => 'Flujo de documentos', 'icon' => 'flow', 'group' => 6, 'enabled' => false, 'tooltip' => 'Flujo de documentos: disponible en documentos (cotizaciones, pedidos…)'],
        ['id' => 'history', 'label' => 'Historial', 'icon' => 'history', 'group' => 6, 'tooltip' => 'Historial de cambios del producto elegido'],
        ...(Route::has('admin.products-v2.trash') && empty($salesContext) ? [[
            'id' => 'trash', 'label' => 'Papelera', 'icon' => 'trash', 'group' => 6,
            'href' => route('admin.products-v2.trash'), 'tooltip' => 'Productos eliminados: se restauran o se borran solos a los 30 días',
            'badge' => (\Illuminate\Support\Facades\Schema::hasColumn('products', 'deleted_at') && ($trashCount = \App\Models\Products::onlyTrashed()->count())) ? $trashCount : null,
        ]] : []),
    ];

    $config = $gridConfig + ['materialTypes' => $materialTypesEnabled];

    // Íconos del diseño (lucide). $svg(nombre, tamaño, color, grosor).
    $paths = [
        'package' => 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.29 7 12 12l8.71-5M7.5 4.27l9 5.15',
        'okc' => 'M22 11.08V12a10 10 0 1 1-5.93-9.14M22 4 12 14.01l-3-3',
        'bad' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6',
        'warn' => 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z',
        'money' => 'M2 6h20v12H2zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM6 12h.01M18 12h.01',
        'layers' => 'M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83zM22 17.65l-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65M22 12.65l-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65',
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
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'check' => 'M20 6 9 17l-5-5',
        'tag' => 'M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42zM7.5 8a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1z',
        'caret' => 'm6 9 6 6 6-6',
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

    // Barra de la hoja (ALV): [id, etiqueta, ícono, descripción, «cómo», separador antes]
    $alv = [
        ['sort-asc', 'Orden ascendente', 'asc', 'Orden ascendente por la columna activa', 'Usa la columna de la celda activa', false],
        ['sort-desc', 'Orden descendente', 'desc', 'Orden descendente por la columna activa', 'Usa la columna de la celda activa', false],
        ['filter', 'Filtro por columna', 'filter', 'Filtro por columna', 'Abre un filtro sobre la columna activa', true],
        ['sums', 'Σ Total', 'sigma', 'Σ Total: suma la columna activa (Existencia, Precio o Costo)', 'Clic de nuevo para quitar el total', false],
        ['subtotals', 'Subtotales', 'sub', 'Subtotales: agrupa por categoría con fila de subtotal', 'Clic de nuevo para desagrupar', false],
        ['columns', 'Elegir columnas / layout', 'cols', 'Elegir columnas y layout', 'Muestra, oculta y ordena columnas', true],
        ['save-layout', 'Guardar layout como variante', 'saveLay', 'Guardar layout como variante', 'Queda en tus variantes', false],
        ['excel', 'Exportar a Excel', 'excel', 'Exportar a Excel (.xlsx) con el layout actual', 'Descarga .xlsx', true],
        ['print', 'Imprimir', 'print', 'Imprimir la hoja', 'Carta horizontal', false],
    ];

    $kpis = [
        ['total', 'Total de productos', 'package', '#374151', 'en el catálogo', 'is-neutral'],
        ['active', 'Activos', 'okc', '#15803d', '% publicados en tienda', 'is-neutral'],
        ['out', 'Sin existencia', 'bad', '#b91c1c', 'requieren reabasto', 'is-bad'],
        ['low', 'Bajo mínimo', 'warn', '#a16207', 'por debajo del stock mínimo', 'is-warn'],
        ['value', 'Valor de inventario', 'money', '#1d4ed8', 'MXN a precio de lista', 'is-neutral'],
        ['docs', 'PDF rotos', 'bad', '#b91c1c', 'vuelve a subirlos', 'is-bad'],
    ];
@endphp

@section('content')
@php
    $sales = !empty($salesContext);
    $crumbs = $sales
        ? [['label' => 'Ventas', 'url' => null], ['label' => 'Listado de Productos', 'url' => route('admin.sales-products.index')], ['label' => 'Vista general', 'url' => null]]
        : [['label' => 'Ecommerce', 'url' => null], ['label' => 'Productos', 'url' => route('admin.products-v2.index')], ['label' => 'Vista general', 'url' => null]];
@endphp
<x-sap.page :f4-selects="true" :sap-dates="true"
    :title="$sales ? 'Listado de Productos' : 'Productos'"
    :breadcrumb="$crumbs"
    :actions="$actions"
    :module="$sales ? 'Ventas › Listado de Productos' : 'Ecommerce › Productos'"
    :classic-url="$gridConfig['urls']['classic']">

    <div class="pl" data-products-list data-config="{{ json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}">

        {{-- Indicadores compactos (clic = filtro; otro clic lo quita) --}}
        <div class="pl-kpis" role="group" aria-label="Indicadores del catálogo (clic para filtrar)">
            @foreach ($kpis as [$id, $label, $icon, $color, $sub, $tone])
                <button type="button" class="pl-kpi {{ $tone }}" data-kpi="{{ $id }}" aria-pressed="false" title="{{ $label }}">
                    {!! $svg($icon, 13, $color) !!}
                    <span class="pl-kpi__l">{{ $label }}</span>
                    <span class="pl-kpi__v" data-kpi-v>—</span>
                    <span class="pl-kpi__s" data-kpi-s>{{ $id === 'active' ? '' : $sub }}</span>
                </button>
            @endforeach
        </div>

        {{-- Tabla (List Report) --}}
        <section class="pl-card" aria-label="Tabla de productos">
            <div class="pl-card__head">
                <h2 class="pl-card__title">Índice de productos</h2>
                <div class="pl-show" role="group" aria-label="Filas a mostrar en la hoja">
                    <span id="pl-n-l">Mostrar:</span>
                    <select class="pl-fld pl-show__sel" data-per-page aria-labelledby="pl-n-l">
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
                <div class="pl-card__right">
                    @if ($materialTypesEnabled)
                        <button type="button" class="pl-gbtn pl-gbtn--tm" data-alv="material-types" aria-haspopup="dialog"
                                title="Administrar tipos de material: lista, agregar, editar y desactivar">{!! $svg('layers', 15) !!} Administrar tipos de material</button>
                    @endif
                </div>
            </div>

            {{-- Acciones en lote (2 o más filas seleccionadas) --}}
            <div class="pl-batch" role="toolbar" aria-label="Acciones en lote" data-batch hidden>
                <span class="pl-batch__n">{!! $svg('check', 16, 'currentColor', '2.4') !!} <span data-batch-n></span></span>
                @if (auth()->user()?->hasPermission('products', 'edit'))
                    <button type="button" class="pl-gbtn pl-gbtn--batch" data-batch-act="bulk-edit">{!! $svg('pencil', 15) !!} Editar en lote</button>
                    <div class="pl-rel">
                        <button type="button" class="pl-gbtn pl-gbtn--batch" data-batch-act="status" aria-haspopup="menu" aria-expanded="false">{!! $svg('tag', 15) !!} Cambiar estatus {!! $svg('caret', 12) !!}</button>
                        <div class="pl-menu pl-menu--status" role="menu" data-status-menu hidden>
                            <button type="button" role="menuitem" class="pl-mi" data-set-status="1"><span class="pl-dot" style="background:#16a34a"></span>Activo</button>
                            <button type="button" role="menuitem" class="pl-mi" data-set-status="0"><span class="pl-dot" style="background:#2563eb"></span>Borrador</button>
                        </div>
                    </div>
                @endif
                <button type="button" class="pl-gbtn pl-gbtn--batch" data-batch-act="export">{!! $svg('export', 15) !!} Exportar selección</button>
                @if (auth()->user()?->hasPermission('products', 'delete'))
                    <button type="button" class="pl-gbtn pl-gbtn--batch pl-gbtn--danger" data-batch-act="delete">{!! $svg('trash', 15) !!} Eliminar</button>
                @endif
                <button type="button" class="pl-crumb pl-batch__clear" data-batch-act="clear">Quitar selección</button>
            </div>

            {{-- Hoja (Excel) · barra tipo SAP ALV --}}
            <div class="pl-alv" role="toolbar" aria-label="Barra de la hoja (ALV)">
                <div class="pl-rel">
                    <button type="button" class="pl-alv__btn" data-alv="detail" aria-label="Detalle: abrir la ficha de la fila activa">
                        {!! $svg('detalle') !!}
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Detalle</span><span class="pl-tip__d" data-detail-tip>Abre la ficha de la fila activa. También: clic en el SKU.</span></span>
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
                <div class="pl-alv__right">
                    <button type="button" class="pl-alv__btn pl-alv__ed" data-alv="help" aria-label="Edición en celda: doble clic o F2 para editar; al guardar reutiliza la Edición masiva existente">
                        {!! $svg('pencil', 13) !!} Edición en celda
                        <span class="pl-tip pl-tip--right" role="tooltip"><span class="pl-tip__t">Edición en celda</span><span class="pl-tip__d">Doble clic o F2 edita · Enter baja · Tab a la derecha · Esc cancela. La celda cambiada queda marcada en la esquina.</span><span class="pl-tip__how">«Guardar» usa la Edición masiva</span></span>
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
                <span class="pl-pager__lbl" id="pl-pg-l">Página</span>
                <input class="pl-fld pl-pager__in" type="number" min="1" step="1" inputmode="numeric" value="1" data-page aria-label="Ir a la página (Enter aplica)" title="Escribe la página y presiona Enter">
                <span>de <span data-last-page>1</span></span>
                <span class="pl-pager__hint" data-pg-hint></span>
            </nav>

            <div class="pl-foot" role="status" aria-label="Pie de la hoja">
                <span><b data-foot-rows>—</b></span>
                <span>Existencia <span data-tot-lbl>total</span>: <b data-foot-stock>—</b></span>
                <span>Valor de inventario <span data-tot-lbl>total</span>: <b data-foot-value>—</b></span>
                <span class="pl-foot__chg" data-changes hidden><span class="pl-foot__tri" aria-hidden="true"></span><span data-changes-n></span></span>
                <span class="pl-foot__sel" data-sel-info></span>
            </div>
        </section>
    </div>

    {{-- Diálogos de otros módulos (si ya existen) --}}
    @includeIf('admin.products-v2.partials.bulk-dialog')
    @includeIf('admin.products-v2.partials.history-panel')
    @includeIf('admin.products-v2.partials.delete-dialog')
    @includeIf('admin.products-v2.partials.export-panel')
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-grid.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-grid.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/products-list.js') }}?v={{ @filemtime(public_path('js/admin/sap/products-list.js')) }}"></script>
    @foreach (['products-bulk', 'products-history', 'products-delete', 'products-export'] as $js)
        @if (file_exists(public_path('js/admin/sap/' . $js . '.js')))
            <script src="{{ asset('js/admin/sap/' . $js . '.js') }}?v={{ filemtime(public_path('js/admin/sap/' . $js . '.js')) }}"></script>
        @endif
    @endforeach
@endpush
