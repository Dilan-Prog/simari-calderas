@extends('admin.layouts.master')

@section('title', 'Productos · Vista general')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
@endpush

@php
    /*
     * Productos v2 — Vista general (List Report). Contrato: side-session-notes/contratos-sap-productos.md.
     * Acciones: las que dependen de la selección (view/edit/copy/delete…) se habilitan con SAP.selection.
     */
    $actions = [
        ['id' => 'create', 'label' => 'Crear', 'icon' => 'create', 'primary' => true, 'group' => 0, 'shortcut' => 'Ctrl+Shift+N', 'permission' => ['products', 'create'], 'href' => $gridConfig['urls']['create']],
        ['id' => 'view', 'label' => 'Visualizar', 'icon' => 'view', 'group' => 0, 'enabled' => 'one', 'tooltip' => 'Visualizar (elige una fila)'],
        ['id' => 'edit', 'label' => 'Modificar', 'icon' => 'edit', 'group' => 0, 'enabled' => 'one', 'permission' => ['products', 'edit'], 'tooltip' => 'Modificar (elige una fila)'],
        ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 0, 'enabled' => 'one', 'permission' => ['products', 'create'], 'tooltip' => 'Copiar como nuevo producto (elige una fila)'],
        ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 1, 'enabled' => false, 'shortcut' => 'Ctrl+S', 'permission' => ['products', 'edit'], 'tooltip' => 'Guardar los cambios de la hoja'],
        ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'group' => 1, 'enabled' => false, 'permission' => ['products', 'edit']],
        ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 1, 'enabled' => false, 'shortcut' => 'Ctrl+Z', 'permission' => ['products', 'edit']],
        ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 1, 'enabled' => false, 'shortcut' => 'Ctrl+Y', 'permission' => ['products', 'edit']],
        ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 2, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['products', 'delete'], 'tooltip' => 'Eliminar: va a la papelera 30 días (elige una o varias filas)'],
        ...(Route::has('admin.products-v2.trash') ? [[
            'id' => 'trash', 'label' => 'Papelera', 'icon' => 'trash', 'group' => 2,
            'href' => route('admin.products-v2.trash'), 'tooltip' => 'Productos eliminados: se restauran o se borran solos a los 30 días',
            'badge' => (\Illuminate\Support\Facades\Schema::hasColumn('products', 'deleted_at') && ($trashCount = \App\Models\Products::onlyTrashed()->count())) ? $trashCount : null,
        ]] : []),
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 3, 'shortcut' => 'Ctrl+F'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 3, 'shortcut' => 'F5'],
        ['id' => 'export', 'label' => 'Exportar', 'icon' => 'export', 'group' => 4],
        ['id' => 'import', 'label' => 'Importar', 'icon' => 'import', 'group' => 4, 'permission' => ['products', 'edit'], 'href' => $gridConfig['urls']['import']],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P'],
        ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'preview', 'group' => 4, 'enabled' => 'one', 'tooltip' => 'Ver en la tienda (elige una fila)'],
        ['id' => 'bulk-edit', 'label' => 'Editar en lote', 'icon' => 'edit', 'group' => 5, 'enabled' => 'many', 'permission' => ['products', 'edit'], 'tooltip' => 'Editar en lote (elige 2 o más filas)'],
        ['id' => 'history', 'label' => 'Historial', 'icon' => 'history', 'group' => 5],
    ];
    if ($materialTypesEnabled) {
        $actions[] = ['id' => 'material-types', 'label' => 'Tipos de material', 'icon' => 'settings', 'group' => 5, 'tooltip' => 'Administrar tipos de material'];
    }

    $config = $gridConfig + ['materialTypes' => $materialTypesEnabled];
@endphp

@section('content')
<x-sap.page
    title="Productos"
    :breadcrumb="[
        ['label' => 'Ecommerce', 'url' => null],
        ['label' => 'Productos', 'url' => route('admin.products-v2.index')],
        ['label' => 'Vista general', 'url' => null],
    ]"
    :actions="$actions"
    module="Ecommerce › Productos"
    :classic-url="$gridConfig['urls']['classic']">

    <div class="pl" data-products-list data-config="{{ json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}">

        {{-- KPI: clic = filtro (otro clic lo quita) --}}
        <div class="pl-kpis" role="group" aria-label="Indicadores">
            <button type="button" class="pl-kpi" data-kpi="total" aria-pressed="false" title="Todos los productos">
                <span class="pl-kpi__label">Total productos</span><span class="pl-kpi__value sap-kpi__value">—</span><span class="pl-kpi__sub sap-kpi__sub">En el catálogo</span>
            </button>
            <button type="button" class="pl-kpi" data-kpi="active" aria-pressed="false" title="Filtrar: activos">
                <span class="pl-kpi__label">Activos</span><span class="pl-kpi__value sap-kpi__value">—</span><span class="pl-kpi__sub sap-kpi__sub">&nbsp;</span>
            </button>
            <button type="button" class="pl-kpi pl-kpi--bad" data-kpi="out" aria-pressed="false" title="Filtrar: sin existencia">
                <span class="pl-kpi__label">Sin existencia</span><span class="pl-kpi__value sap-kpi__value">—</span><span class="pl-kpi__sub sap-kpi__sub">Existencia 0</span>
            </button>
            <button type="button" class="pl-kpi pl-kpi--warn" data-kpi="low" aria-pressed="false" title="Filtrar: bajo mínimo">
                <span class="pl-kpi__label">Bajo mínimo</span><span class="pl-kpi__value sap-kpi__value">—</span><span class="pl-kpi__sub sap-kpi__sub">En o bajo el punto de reorden</span>
            </button>
            <button type="button" class="pl-kpi" data-kpi="value" aria-pressed="false" title="Ordenar por valor de inventario">
                <span class="pl-kpi__label">Valor de inventario</span><span class="pl-kpi__value sap-kpi__value">—</span><span class="pl-kpi__sub sap-kpi__sub">Precio × existencia, en MXN</span>
            </button>
        </div>

        {{-- Barra de lista --}}
        <div class="pl-bar">
            <label class="pl-search">
                <x-sap.icon name="search" />
                <input type="search" data-search placeholder="Buscar SKU, nombre o modelo…" aria-label="Buscar productos" autocomplete="off">
            </label>
            <button type="button" class="pl-toggle" data-fav-filter aria-pressed="false" title="Mostrar solo mis favoritos">★ Mis favoritos</button>
            <label class="pl-field">Variante
                <select data-variant aria-label="Variante de la lista"><option value="">Estándar</option></select>
            </label>
            <label class="pl-field">Mostrar
                <select data-per-page aria-label="Filas por página">
                    @foreach ($gridConfig['perPage'] as $n)
                        <option value="{{ $n }}" @selected($n === $gridConfig['perPageDefault'])>{{ $n }}</option>
                    @endforeach
                    <option value="all">Todos</option>
                    <option value="other">Otro…</option>
                </select>
            </label>
            <span class="pl-bar__spacer"></span>
            <span class="pl-count" data-count>—</span>
            <span class="pl-checked" data-checked-info></span>
            <span class="pl-changes" data-changes></span>
        </div>

        {{-- Barra del ALV --}}
        <div class="pl-alv" role="toolbar" aria-label="Herramientas de la hoja">
            <button type="button" class="pl-alv__btn" data-alv="detail" title="Detalle de la fila"><x-sap.icon name="view" /> Detalle</button>
            <span class="pl-alv__sep"></span>
            <button type="button" class="pl-alv__btn" data-alv="sort-asc" title="Orden ascendente (columna activa)">▲ Asc.</button>
            <button type="button" class="pl-alv__btn" data-alv="sort-desc" title="Orden descendente (columna activa)">▼ Desc.</button>
            <button type="button" class="pl-alv__btn" data-alv="filter" title="Filtrar por columna"><x-sap.icon name="filter" /> Filtro</button>
            <span class="pl-alv__sep"></span>
            <button type="button" class="pl-alv__btn" data-alv="sums" aria-pressed="true" title="Totales Σ"><x-sap.icon name="sum" /> Σ Totales</button>
            <button type="button" class="pl-alv__btn" data-alv="subtotals" aria-pressed="false" title="Subtotales por categoría">Subtotales</button>
            <span class="pl-alv__sep"></span>
            <button type="button" class="pl-alv__btn" data-alv="columns" title="Elegir columnas y layout"><x-sap.icon name="columns" /> Columnas</button>
            <button type="button" class="pl-alv__btn" data-alv="save-layout" title="Guardar layout como variante"><x-sap.icon name="save" /> Guardar layout</button>
            <span class="pl-alv__sep"></span>
            <button type="button" class="pl-alv__btn" data-alv="csv" title="Descargar esta página como hoja (CSV)"><x-sap.icon name="export" /> Hoja</button>
            <button type="button" class="pl-alv__btn" data-alv="print" title="Imprimir"><x-sap.icon name="print" /></button>
            @if ($materialTypesEnabled)
                <button type="button" class="pl-alv__btn" data-alv="material-types" title="Administrar tipos de material"><x-sap.icon name="settings" /> Tipos de material</button>
            @endif
            <span class="pl-bar__spacer"></span>
            <span class="pl-alv__info" data-sel-info></span>
            <button type="button" class="pl-alv__btn" data-alv="help" title="Atajos de edición">?</button>
        </div>

        <div class="pl-chips" data-chips hidden></div>

        <div class="pl-grid" data-grid></div>

        <div class="pl-foot">
            <span data-page-info></span>
            <span class="pl-foot__totals" data-foot-totals></span>
            <span class="pl-bar__spacer"></span>
            <nav class="pl-pager" aria-label="Páginas">
                <button type="button" data-pg="first" aria-label="Primera página">«</button>
                <button type="button" data-pg="prev" aria-label="Página anterior">‹</button>
                <span>Página <input type="number" min="1" value="1" data-page aria-label="Página"> de <span data-last-page>1</span></span>
                <button type="button" data-pg="next" aria-label="Página siguiente">›</button>
                <button type="button" data-pg="last" aria-label="Última página">»</button>
            </nav>
        </div>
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
