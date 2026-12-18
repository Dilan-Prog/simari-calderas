@extends('admin.layouts.master')

@section('title', 'Negocios · Vista general')

@push('styles')
    {{-- La hoja ALV (SAP.Grid) de la vista Lista toma sus estilos de products-list.css (sap-grid__*, barra ALV). --}}
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/deals-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/deals-list.css')) }}">
@endpush

@php
    /*
     * Negocios v2 — Vista general (Negocios-vista.dc.html): Kanban / Lista (hoja ALV) / Pronóstico.
     * Contrato: side-session-notes/contratos-negocios-pipelines-sap.md. Barra de acciones del diseño, en orden:
     * Atrás · Nuevo negocio · Crear cotización | Ganado · Perdido | Etiquetas · Exportar | Actualizar · Imprimir,
     * luego Kanban | Lista | Pronóstico y la ruta «Ventas › Negocios». Sin el botón de tema (se pospuso).
     */
    $u = $config['urls'];
    $actions = [
        ['id' => 'new-deal', 'label' => 'Nuevo negocio', 'icon' => 'create', 'group' => 0, 'primary' => true, 'shortcut' => 'Alt+N', 'permission' => ['deals', 'create'],
            'href' => $u['create'] . ($pipeline ? (str_contains($u['create'], '?') ? '&' : '?') . 'pipeline_id=' . $pipeline->id : ''), 'tooltip' => 'Nuevo negocio (Alt+N)'],
        ['id' => 'quote', 'label' => 'Crear cotización', 'icon' => 'file', 'group' => 0, 'enabled' => false, 'tooltip' => 'Selecciona un solo negocio abierto'],
        ['id' => 'won', 'label' => 'Ganado', 'icon' => 'okc', 'group' => 1, 'enabled' => false, 'permission' => ['deals', 'edit'], 'tooltip' => 'Selecciona negocios o abre uno'],
        ['id' => 'lost', 'label' => 'Perdido', 'icon' => 'bad', 'group' => 1, 'enabled' => false, 'permission' => ['deals', 'edit'], 'tooltip' => 'Selecciona negocios o abre uno'],
        ['id' => 'tags', 'label' => 'Etiquetas', 'icon' => 'layers', 'group' => 2, 'tooltip' => 'Etiquetas: crear, renombrar y colorear las etiquetas de negocio'],
        ['id' => 'export', 'label' => 'Exportar', 'icon' => 'download', 'group' => 2, 'shortcut' => 'Ctrl+Shift+E', 'tooltip' => 'Exportar (Ctrl+Shift+E)'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 3, 'shortcut' => 'F5', 'tooltip' => 'Actualizar (F5)'],
        ['id' => 'trash', 'label' => 'Papelera', 'icon' => 'trash', 'group' => 3, 'iconOnly' => true, 'permission' => ['deals', 'delete'],
            'href' => \Illuminate\Support\Facades\Route::has('admin.deals-v2.trash') ? route('admin.deals-v2.trash') : null, 'tooltip' => 'Papelera de negocios'],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 3, 'iconOnly' => true, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir (Ctrl+P)'],
        ['id' => 'view-kanban', 'label' => 'Kanban', 'icon' => 'columns', 'group' => 4, 'segment' => 'Vista', 'tooltip' => 'Kanban'],
        ['id' => 'view-lista', 'label' => 'Lista', 'icon' => 'rows', 'group' => 4, 'segment' => 'Vista', 'tooltip' => 'Lista'],
        ['id' => 'view-pronostico', 'label' => 'Pronóstico', 'icon' => 'chart', 'group' => 4, 'segment' => 'Vista', 'tooltip' => 'Pronóstico'],
    ];
    $svg = function (string $d, int $size = 14, string $width = '2') {
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"></path></svg>';
    };
    $I = [
        'search' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        'user' => 'M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
        'alert' => 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z',
        'cal' => 'M8 2v4M16 2v4M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM3 10h18',
        'sliders' => 'M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4',
        'selall' => 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 12l2 2 4-4',
        'kanban' => 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM8 7v7M12 7v4M16 7v9',
        'won' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM9 12l2 2 4-4',
        'lost' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6',
        'trash' => 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        'x' => 'M18 6 6 18M6 6l12 12',
        'detalle' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35M11 8v6M8 11h6',
        'asc' => 'm3 8 4-4 4 4M7 4v16M11 12h4M11 16h7M11 20h10',
        'desc' => 'm3 16 4 4 4-4M7 20V4M11 4h10M11 8h7M11 12h4',
        'sigma' => 'M18 7V5a1 1 0 0 0-1-1H6.5a.5.5 0 0 0-.4.8l4.5 6a2 2 0 0 1 0 2.4l-4.5 6a.5.5 0 0 0 .4.8H17a1 1 0 0 0 1-1v-2',
        'excel' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2',
        'print' => 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z',
    ];
    $alv = [
        ['sort-asc', 'Orden ascendente', 'asc', 'Orden ascendente por la columna activa', false],
        ['sort-desc', 'Orden descendente', 'desc', 'Orden descendente por la columna activa', false],
        ['sums', 'Σ Total', 'sigma', 'Σ Total de Monto y Ponderado', true],
        ['excel', 'Exportar a Excel', 'excel', 'Exportar a Excel (.xlsx) las filas de la hoja', true],
        ['print', 'Imprimir', 'print', 'Imprimir la hoja', false],
    ];
@endphp

@section('content')
<x-sap.page
    title="Negocios"
    :breadcrumb="[
        ['label' => 'Ventas', 'url' => null],
        ['label' => 'Negocios', 'url' => null],
    ]"
    :actions="$actions"
    module="Ventas › Negocios"
    find-scope="tarjetas y filas"
    :classic-url="$u['classic']">

    <div class="dv2" data-deals-list>
        <script type="application/json" data-deals-config>{!! json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>

        <section class="dv2-head" aria-label="Encabezado y filtros de Negocios">
            <div class="dv2-head__row">
                <h1 class="dv2-h1">Negocios</h1>
                <label class="dv2-pipe">
                    Pipeline
                    <select data-f4 class="dv2-pipe__sel" data-pipeline>
                        @forelse ($pipelines as $p)
                            <option value="{{ $p->id }}" @selected($pipeline && $pipeline->id === $p->id)>{{ $p->name }}{{ $p->is_default ? ' (predeterminado)' : '' }}</option>
                        @empty
                            <option value="">Sin pipelines de negocios</option>
                        @endforelse
                    </select>
                </label>
                <label class="dv2-search">
                    {!! $svg($I['search'], 15) !!}
                    <input class="dv2-fld dv2-search__in" type="search" data-q aria-label="Buscar por nombre, folio o cliente" placeholder="Buscar por nombre, folio o cliente…">
                </label>
                <span class="dv2-count" data-count></span>
            </div>

            <div class="dv2-head__row dv2-head__row--wrap">
                <div class="dv2-chips" role="group" aria-label="Filtros rápidos">
                    <button type="button" class="dv2-chip-btn" data-chip="mine" aria-pressed="false">{!! $svg($I['user']) !!}Míos<span class="dv2-chip-btn__n" data-chip-n="mine">0</span></button>
                    <button type="button" class="dv2-chip-btn" data-chip="stalled" aria-pressed="false">{!! $svg($I['alert']) !!}Estancados<span class="dv2-chip-btn__n" data-chip-n="stalled">0</span></button>
                    <button type="button" class="dv2-chip-btn" data-chip="month" aria-pressed="false">{!! $svg($I['cal']) !!}Cierran este mes<span class="dv2-chip-btn__n" data-chip-n="month">0</span></button>
                </div>
                <span class="dv2-vsep" aria-hidden="true"></span>
                <button type="button" class="dv2-chip-btn dv2-chip-btn--sq" data-adv-toggle aria-expanded="false">{!! $svg($I['sliders']) !!}Más filtros<span class="dv2-advn" data-adv-n hidden></span></button>
                <button type="button" class="dv2-lnk" data-clear-all hidden>Limpiar filtros</button>
                <div class="dv2-head__right">
                    <button type="button" class="dv2-chip-btn dv2-chip-btn--sq" data-sel-all>{!! $svg($I['selall']) !!}<span data-sel-all-t>Seleccionar visibles</span></button>
                </div>
            </div>

            <div class="dv2-adv" role="group" aria-label="Más filtros" data-adv hidden>
                <label class="dv2-adv__f">Responsable
                    <select data-f4 class="dv2-adv__in dv2-adv__in--w190" data-fl="owner"><option value="">Todos los responsables</option></select>
                </label>
                <label class="dv2-adv__f">Etiqueta
                    <select data-f4 class="dv2-adv__in dv2-adv__in--w170" data-fl="tag"><option value="">Todas las etiquetas</option></select>
                </label>
                <label class="dv2-adv__f">Cierre desde
                    <input type="date" class="dv2-adv__in dv2-adv__in--w150" data-fl="from" data-sap-date data-title="Cierre desde">
                </label>
                <label class="dv2-adv__f">Cierre hasta
                    <input type="date" class="dv2-adv__in dv2-adv__in--w150" data-fl="to" data-sap-date data-title="Cierre hasta">
                </label>
                <label class="dv2-adv__f">Valor mín. (MXN)
                    <input type="number" class="dv2-fld dv2-adv__in dv2-adv__in--w120" data-fl="min" placeholder="0">
                </label>
                <label class="dv2-adv__f">Valor máx. (MXN)
                    <input type="number" class="dv2-fld dv2-adv__in dv2-adv__in--w120" data-fl="max" placeholder="Sin límite">
                </label>
                <button type="button" class="dv2-sbtn dv2-adv__clear" data-clear-adv>Limpiar</button>
            </div>

            <div class="dv2-kpis" data-kpis aria-label="Indicadores"></div>
        </section>

        <main class="dv2-main" data-main>
            <div class="dv2-empty" data-empty-stages hidden>
                {!! $svg($I['kanban'], 36, '1.6') !!}
                <b class="dv2-empty__t">Este pipeline no tiene etapas configuradas todavía.</b>
                <span class="dv2-empty__s">Agrega sus etapas, probabilidades y límites WIP en Ventas › Pipelines para empezar a mover negocios.</span>
                <button type="button" class="dv2-sbtn dv2-empty__btn" data-config-stages>Configurar etapas</button>
            </div>

            {{-- Kanban --}}
            <div class="dv2-board" data-board hidden></div>

            {{-- Lista: hoja ALV en formato Productos --}}
            <section class="dv2-list pl" aria-label="Lista de negocios" data-list hidden>
                <div class="dv2-list__opts">
                    <label class="dv2-list__opt"><input type="checkbox" data-group checked>Agrupar por etapa</label>
                    <label class="dv2-list__opt"><input type="checkbox" data-with-closed>Incluir ganados y perdidos</label>
                    <span class="dv2-list__count" data-list-count></span>
                </div>
                <div class="pl-alv" role="toolbar" aria-label="Barra de la hoja (ALV)">
                    <div class="pl-rel">
                        <button type="button" class="pl-alv__btn" data-alv="detail" aria-label="Detalle: abrir el resumen de la fila activa">
                            {!! $svg($I['detalle'], 16) !!}
                            <span class="pl-tip" role="tooltip"><span class="pl-tip__t">Detalle</span><span class="pl-tip__d">Abre el resumen del negocio de la fila activa. También: clic en el folio o Enter.</span></span>
                        </button>
                    </div>
                    @foreach ($alv as [$id, $label, $icon, $tip, $sep])
                        @if ($sep)<span class="pl-alv__sep" aria-hidden="true"></span>@endif
                        <div class="pl-rel">
                            <button type="button" class="pl-alv__btn" data-alv="{{ $id }}" aria-label="{{ $label }}" aria-pressed="false">
                                {!! $svg($I[$icon], 16) !!}
                                <span class="pl-tip" role="tooltip"><span class="pl-tip__t">{{ $label }}</span><span class="pl-tip__d">{{ $tip }}</span></span>
                            </button>
                        </div>
                    @endforeach
                    <div class="pl-alv__right"><span class="dv2-list__ro">Solo lectura · clic en el número de fila selecciona · Shift extiende</span></div>
                </div>
                <div class="pl-grid dv2-grid" data-grid></div>
                <div class="dv2-list__foot" role="status">
                    <span data-list-foot-a></span><span data-list-foot-b></span>
                    <span class="pl-foot__sel dv2-list__sel" data-sel-info></span>
                </div>
            </section>

            {{-- Pronóstico --}}
            <div class="dv2-fc scroll" data-fc hidden>
                <div class="dv2-fc__grid">
                    <section class="dv2-card dv2-card--pad">
                        <h2 class="dv2-card__t">Embudo de conversión <span class="dv2-card__ts">negocios abiertos por etapa</span></h2>
                        <div class="dv2-fc__rows" data-funnel></div>
                        <p class="dv2-fc__note" data-funnel-note></p>
                    </section>
                    <section class="dv2-card dv2-card--pad">
                        <h2 class="dv2-card__t">Pronóstico por fecha de cierre <span class="dv2-card__ts">ponderado / bruto</span></h2>
                        <div class="dv2-fc__legend">
                            <span><span class="dv2-fc__sw dv2-fc__sw--w"></span>Ponderado (monto × probabilidad)</span>
                            <span><span class="dv2-fc__sw dv2-fc__sw--r"></span>Bruto</span>
                        </div>
                        <div class="dv2-fc__rows" data-months></div>
                        <div class="dv2-goal" data-goal hidden>
                            <div class="dv2-goal__row">
                                <b class="dv2-goal__t" data-goal-t>Meta de {{ $monthName }}</b>
                                <span class="dv2-goal__v" data-goal-v></span>
                            </div>
                            <div class="dv2-goal__bar" aria-hidden="true"><div class="dv2-goal__won" data-goal-won></div><div class="dv2-goal__exp" data-goal-exp></div></div>
                            <span class="dv2-goal__s" data-goal-s></span>
                        </div>
                    </section>
                </div>
                <section class="dv2-card dv2-card--clip">
                    <h2 class="dv2-card__t dv2-card__t--bar">Rendimiento por ejecutivo</h2>
                    <table class="dv2-reps">
                        <thead>
                            <tr>
                                <th scope="col" class="dv2-reps__first">EJECUTIVO</th>
                                <th scope="col" class="is-r">ABIERTOS</th>
                                <th scope="col" class="is-r">VALOR ABIERTO</th>
                                <th scope="col" class="is-r">PONDERADO</th>
                                <th scope="col" class="is-r">ESTANCADOS</th>
                                <th scope="col" class="is-r">GANADOS</th>
                                <th scope="col" class="is-r">PERDIDOS</th>
                                <th scope="col" class="is-r dv2-reps__last">TASA DE CIERRE</th>
                            </tr>
                        </thead>
                        <tbody data-reps></tbody>
                    </table>
                </section>
            </div>
        </main>

        {{-- Barra de lote (selección de negocios abiertos, Kanban o Lista) --}}
        <div class="dv2-bulk" role="region" aria-label="Acciones en lote" data-bulk hidden>
            <b class="dv2-bulk__n" data-bulk-n></b>
            <span class="dv2-bulk__sum" data-bulk-sum></span>
            @if ($config['canEdit'])
                <span class="dv2-bulk__sep" aria-hidden="true"></span>
                <select data-f4 class="dv2-bulk__sel dv2-bulk__sel--stage" data-b-stage aria-label="Mover a etapa"><option value="">Mover a etapa…</option></select>
                <button type="button" class="dv2-bbtn" data-b-move disabled>Mover</button>
                <select data-f4 class="dv2-bulk__sel dv2-bulk__sel--owner" data-b-owner aria-label="Asignar responsable"><option value="">Asignar responsable…</option></select>
                <button type="button" class="dv2-bbtn" data-b-assign disabled>Asignar</button>
                <span class="dv2-bulk__sep" aria-hidden="true"></span>
                <button type="button" class="dv2-bbtn dv2-bbtn--ok" data-b-won>{!! $svg($I['won']) !!}Ganados</button>
                <button type="button" class="dv2-bbtn dv2-bbtn--bad" data-b-lost>{!! $svg($I['lost']) !!}Perdidos</button>
            @endif
            @if ($config['canDelete'])
                <button type="button" class="dv2-bbtn dv2-bbtn--bad" data-b-del>{!! $svg($I['trash']) !!}Eliminar</button>
            @endif
            <button type="button" class="dv2-bbtn dv2-bbtn--x" data-b-clear aria-label="Quitar la selección">{!! $svg($I['x']) !!}</button>
        </div>
    </div>

    @include('admin.deals-v2.partials.drawer')
    @include('admin.deals-v2.partials.close-dialog')
    @include('admin.deals-v2.partials.delete-dialog')
    @include('admin.deals-v2.partials.export-panel')
    @include('admin.deals-v2.partials.task-dialog')
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-grid.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-grid.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/deals-close.js') }}?v={{ @filemtime(public_path('js/admin/sap/deals-close.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/deals-list.js') }}?v={{ @filemtime(public_path('js/admin/sap/deals-list.js')) }}"></script>
@endpush
