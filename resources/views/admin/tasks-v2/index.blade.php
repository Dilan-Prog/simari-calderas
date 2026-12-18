@extends('admin.layouts.master')

@section('title', 'Tareas · Vista general')

@push('styles')
    {{-- La hoja ALV (SAP.Grid) toma sus estilos de products-list.css (sap-grid__*, barra ALV, pie, menús y diálogos de la hoja). --}}
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/tasks-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/tasks-list.css')) }}">
@endpush

@php
    /*
     * Tareas v2 — Vista general (VentasCRM-tasks.dc.html): hoja ALV / Tablero por estado, chips rápidos con
     * conteo, filtros, acciones en lote, menú de fila y panel Exportar. Contrato: contratos-tareas-sap.md (LIST).
     * Barra del diseño: Crear | Ver · Editar | Completar · Reasignar · Posponer | Copiar | Eliminar | Actualizar |
     * Exportar · Automatizaciones · Imprimir | Lista · Tablero. Sin Importar (el diseño no lo tiene). La hoja es de
     * solo lectura: Guardar / Deshacer / Rehacer del motor genérico no aplican y no se pintan.
     */
    $u = $config['urls'];
    $actions = [
        ['id' => 'create', 'label' => 'Crear', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'href' => $u['create'], 'tooltip' => 'Nueva tarea manual (Ctrl+N)'],
        ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir la tarea en modo ver (selecciona una fila) · doble clic también la abre'],
        ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'shortcut' => 'Ctrl+E', 'tooltip' => 'Abrir la tarea en modo editar (selecciona una fila)'],
        ['id' => 'complete', 'label' => 'Completar', 'icon' => 'check', 'group' => 2, 'enabled' => 'any', 'primary' => true, 'tooltip' => 'Completar: pasa la(s) tarea(s) a «Cerrada» y registra la fecha de cierre'],
        ['id' => 'reassign', 'label' => 'Reasignar', 'icon' => 'user', 'group' => 2, 'enabled' => 'any', 'tooltip' => 'Reasignar: cambia el responsable (queda en el historial)'],
        ['id' => 'postpone', 'label' => 'Posponer', 'icon' => 'clock', 'group' => 2, 'enabled' => 'any', 'tooltip' => 'Posponer: mueve la fecha límite (+1 día, +3 días, +1 semana)',
            'menu' => [['1d', '+1 día'], ['3d', '+3 días'], ['1w', '+1 semana']]],
        ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 3, 'enabled' => 'one', 'shortcut' => 'Ctrl+D', 'tooltip' => 'Copiar / duplicar: abre «Nueva tarea» con los datos de la fila (Ctrl+D)'],
        ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 4, 'enabled' => 'any', 'shortcut' => 'Supr', 'tooltip' => 'Eliminar (borrado lógico: queda en «Todas» como eliminada)'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5', 'tooltip' => 'Actualizar (F5)'],
        ['id' => 'export', 'label' => 'Exportar', 'icon' => 'export', 'group' => 6, 'shortcut' => 'Ctrl+Shift+E', 'tooltip' => 'Exportar: alcance, formato y columnas (Ctrl+Shift+E)'],
    ];
    if ($u['workflows']) {
        $actions[] = ['id' => 'automations', 'label' => 'Automatizaciones', 'icon' => 'flow', 'group' => 6, 'href' => $u['workflows'], 'tooltip' => 'Ver las automatizaciones que crean tareas'];
    }
    $actions[] = ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 6, 'iconOnly' => true, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir (Ctrl+P)'];
    $actions[] = ['id' => 'view-lista', 'label' => 'Lista', 'icon' => 'rows', 'group' => 7, 'segment' => 'Vista', 'tooltip' => 'Lista (hoja)'];
    $actions[] = ['id' => 'view-tablero', 'label' => 'Tablero', 'icon' => 'columns', 'group' => 7, 'segment' => 'Vista', 'tooltip' => 'Tablero por estado'];

    $paths = [
        'search' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        'sliders' => 'M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4',
        'detalle' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35M11 8v6M8 11h6',
        'asc' => 'm3 8 4-4 4 4M7 4v16M11 12h4M11 16h7M11 20h10',
        'desc' => 'm3 16 4 4 4-4M7 20V4M11 4h10M11 8h7M11 12h4',
        'filter' => 'M10 20a1 1 0 0 0 .553.895l2 1A1 1 0 0 0 14 21v-7a2 2 0 0 1 .517-1.341L21.74 4.67A1 1 0 0 0 21 3H3a1 1 0 0 0-.742 1.67l7.225 7.989A2 2 0 0 1 10 14z',
        'cols' => 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 3v18M15 3v18',
        'saveLay' => 'm19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16zM12 7v6M15 10H9',
        'excel' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2',
        'print' => 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z',
        'more' => 'M12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM19 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM5 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z',
        'check' => 'M20 6 9 17l-5-5',
        'first' => 'm11 17-5-5 5-5M18 17l-5-5 5-5',
        'prev' => 'm15 18-6-6 6-6',
        'next' => 'm9 18 6-6-6-6',
        'last' => 'm6 17 5-5-5-5M13 17l5-5-5-5',
        'tool' => 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
        'x' => 'M18 6 6 18M6 6l12 12',
        'trash' => 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        'user' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM19 8v6M22 11h-6',
        'clock' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2',
    ];
    $svg = function (string $name, int $size = 16, string $width = '2') use ($paths) {
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . $paths[$name] . '"></path></svg>';
    };
    $alv = [
        ['sort-asc', 'Orden ascendente', 'asc', 'Orden ascendente por la columna activa', false],
        ['sort-desc', 'Orden descendente', 'desc', 'Orden descendente por la columna activa', false],
        ['filter', 'Filtro por columna', 'filter', 'Filtro por columna o por campo: estado, prioridad, responsable, origen o relacionado', true],
        ['columns', 'Elegir columnas / layout', 'cols', 'Muestra, oculta y ordena columnas (Tipo está oculta)', true],
        ['save-layout', 'Guardar layout como variante', 'saveLay', 'Guarda columnas, orden, filtros y chip', false],
        ['excel', 'Exportar a Excel', 'excel', 'Exportar a Excel (.xlsx) las filas de la hoja con el layout actual', true],
        ['print', 'Imprimir', 'print', 'Imprimir la hoja', false],
    ];
    $tones = ['bad' => 'is-bad', 'warn' => 'is-warn', 'ok' => 'is-ok'];
@endphp

@section('content')
<x-sap.page
    title="Tareas"
    :breadcrumb="[
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Tareas', 'url' => null],
    ]"
    :actions="$actions"
    module="Ventas y CRM › Tareas"
    find-scope="filas y tarjetas"
    :classic-url="$u['classic']">

    <div class="pl tl" data-tasks-list>
        <script type="application/json" data-tasks-config>{!! json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>

        <section class="tl-head" aria-label="Encabezado y filtros de Tareas">
            <div class="tl-head__row">
                <div class="tl-head__titles">
                    <h1 class="tl-h1">Tareas</h1>
                    <p class="tl-sub">Tareas del equipo comercial: creadas por automatizaciones (lead sin correo, sin WhatsApp, correo N8N) o a mano, ligadas a un lead, cliente, negocio o cotización.</p>
                </div>
                @if ($u['workflows'])
                    <a class="tl-gbtn" href="{{ $u['workflows'] }}" data-sap-nav title="Abrir Comunicación › Automatizaciones">{!! $svg('tool', 15) !!} Automatizaciones que crean tareas</a>
                @else
                    <span class="tl-gbtn is-off" title="Tu rol no tiene acceso al módulo de Automatizaciones">{!! $svg('tool', 15) !!} Automatizaciones que crean tareas</span>
                @endif
            </div>

            <div class="tl-head__row tl-head__row--wrap">
                <label class="tl-search">
                    {!! $svg('search', 15) !!}
                    <input class="pl-fld tl-search__in" type="search" data-q aria-label="Buscar por tarea, folio o registro relacionado" placeholder="Buscar por tarea, folio o registro relacionado…" autocomplete="off">
                </label>
                <div class="tl-chips" role="radiogroup" aria-label="Filtros rápidos">
                    <span class="tl-chips__lbl" aria-hidden="true">Filtro rápido</span>
                    @foreach ($config['views'] as $v)
                        <button type="button" class="tl-chip {{ $tones[$v['tone']] ?? '' }}" role="radio" data-view="{{ $v['key'] }}" aria-checked="{{ $v['key'] === 'todas' ? 'true' : 'false' }}" title="{{ $v['desc'] }}">
                            {{ $v['name'] }}<span class="tl-chip__n" data-view-n="{{ $v['key'] }}">{{ $counts[$v['key']] ?? 0 }}</span>
                        </button>
                    @endforeach
                </div>
                <button type="button" class="tl-chip tl-chip--sq" data-adv-toggle aria-expanded="false">{!! $svg('sliders', 14) !!}Más filtros<span class="tl-advn" data-adv-n hidden></span></button>
                <button type="button" class="tl-lnk" data-clear-all hidden>Limpiar filtros</button>
            </div>

            <div class="tl-adv" role="group" aria-label="Más filtros" data-adv hidden>
                @foreach ($config['filters'] as $f)
                    @continue(($f['type'] ?? '') === 'search')
                    <label class="tl-adv__f">{{ $f['label'] }}
                        <select data-f4 class="pl-fld tl-adv__in" data-fl="{{ $f['key'] }}">
                            <option value="">{{ $f['all'] }}</option>
                            @foreach ($f['options'] as $o)
                                <option value="{{ $o['value'] }}">{{ $o['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <button type="button" class="tl-bbtn tl-adv__clear" data-clear-adv>Limpiar</button>
            </div>
        </section>

        {{-- Lista: hoja ALV --}}
        <section class="pl-card tl-list" aria-label="Hoja de tareas" data-list>
            <div class="pl-card__head">
                <h2 class="pl-card__title" data-list-title>Todas las tareas</h2>
                <div class="pl-show" role="group" aria-label="Filas a mostrar en la hoja">
                    <span id="tl-n-l">Mostrar:</span>
                    <select data-f4 class="pl-fld pl-show__sel" data-per-page aria-labelledby="tl-n-l">
                        @foreach ($config['perPage'] as $n)
                            <option value="{{ $n }}" @selected($n === $config['perPageDefault'])>{{ $n }}</option>
                        @endforeach
                        <option value="all">Todos</option>
                    </select>
                </div>
            </div>

            <div class="pl-alv" role="toolbar" aria-label="Barra de la hoja (ALV)">
                <div class="pl-rel">
                    <button type="button" class="pl-alv__btn" data-alv="detail" aria-label="Detalle: abrir la ficha de la fila activa">
                        {!! $svg('detalle') !!}
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Detalle</span><span class="pl-tip__d">Abre la ficha de la tarea de la fila activa. También: clic en el folio, Enter o doble clic.</span></span>
                    </button>
                </div>
                @foreach ($alv as [$id, $label, $icon, $tip, $sep])
                    @if ($sep)<span class="pl-alv__sep" aria-hidden="true"></span>@endif
                    <div class="pl-rel" @if ($id === 'filter') data-filter-wrap @endif>
                        <button type="button" class="pl-alv__btn" data-alv="{{ $id }}" aria-label="{{ $label }}" aria-pressed="false">
                            {!! $svg($icon) !!}
                            <span class="pl-tip" role="tooltip"><span class="pl-tip__t">{{ $label }}</span><span class="pl-tip__d" data-tip-d>{{ $tip }}</span></span>
                        </button>
                    </div>
                @endforeach
                <span class="pl-alv__sep" aria-hidden="true"></span>
                <div class="pl-rel" data-rowmenu-wrap>
                    <button type="button" class="pl-alv__btn" data-alv="row-menu" aria-label="Acciones de la fila" aria-pressed="false" aria-haspopup="menu">
                        {!! $svg('more') !!}
                        <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Acciones de la fila</span><span class="pl-tip__d" data-tip-d>Completar, Reasignar, Posponer, registro relacionado y nota</span></span>
                    </button>
                </div>
                <div class="pl-alv__right"><span class="tl-ro">Solo lectura · doble clic abre la ficha · clic en el número de fila selecciona · Shift extiende</span></div>
            </div>

            <div class="pl-chips" data-chips hidden></div>
            <div class="pl-grid tl-grid" data-grid></div>

            <nav class="pl-pager" aria-label="Paginación de la hoja" data-pager>
                <span role="status" class="pl-pager__range" data-page-info>—</span>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="first" aria-label="Primera página" title="Primera página">{!! $svg('first', 14) !!}</button>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="prev" aria-label="Página anterior" title="Página anterior">{!! $svg('prev', 14) !!}</button>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="next" aria-label="Página siguiente" title="Página siguiente">{!! $svg('next', 14) !!}</button>
                <button type="button" class="pl-alv__btn pl-pager__btn" data-pg="last" aria-label="Última página" title="Última página">{!! $svg('last', 14) !!}</button>
                <span class="pl-pager__lbl">Página</span>
                <input class="pl-fld pl-pager__in" type="number" min="1" step="1" inputmode="numeric" value="1" data-page aria-label="Ir a la página (Enter aplica)">
                <span>de <span data-last-page>1</span></span>
            </nav>

            <div class="pl-foot" role="status" aria-label="Pie de la hoja">
                <span><b data-foot-rows>—</b></span>
                <span data-foot-note></span>
                <span class="pl-foot__sel" data-sel-info></span>
            </div>
        </section>

        {{-- Tablero por estado --}}
        <section class="tl-board-wrap" aria-label="Tablero de tareas por estado" data-board-wrap hidden>
            <div class="tl-board__note" data-board-note></div>
            <div class="tl-board" data-board></div>
        </section>

        {{-- Barra de lote (2 o más tareas seleccionadas, en la hoja o en el Tablero) --}}
        <div class="tl-bulk" role="region" aria-label="Acciones en lote" data-bulk hidden>
            <b class="tl-bulk__n">{!! $svg('check', 16, '2.4') !!} <span data-bulk-n></span></b>
            <button type="button" class="tl-bbtn" data-b="complete">{!! $svg('check', 14) !!}Completar</button>
            <button type="button" class="tl-bbtn" data-b="reassign">{!! $svg('user', 14) !!}Reasignar…</button>
            <select data-f4 class="pl-fld tl-bulk__sel" data-b-postpone aria-label="Posponer">
                <option value="">Posponer…</option>
                <option value="1d">+1 día</option>
                <option value="3d">+3 días</option>
                <option value="1w">+1 semana</option>
            </select>
            <select data-f4 class="pl-fld tl-bulk__sel" data-b-priority aria-label="Cambiar prioridad">
                <option value="">Cambiar prioridad…</option>
                @foreach ($config['priorities'] as $p)
                    <option value="{{ $p['value'] }}">{{ $p['label'] }}</option>
                @endforeach
            </select>
            <button type="button" class="tl-bbtn tl-bbtn--danger" data-b="delete">{!! $svg('trash', 14) !!}Eliminar</button>
            <button type="button" class="pl-crumb tl-bulk__clear" data-b="clear">Quitar selección</button>
        </div>
    </div>

    @include('admin.tasks-v2.list.export-panel')
    @includeIf('admin.tasks-v2.partials.delete-dialog')
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-grid.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-grid.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/tasks-board.js') }}?v={{ @filemtime(public_path('js/admin/sap/tasks-board.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/tasks-list.js') }}?v={{ @filemtime(public_path('js/admin/sap/tasks-list.js')) }}"></script>
@endpush
