@extends('admin.layouts.master')

{{-- Ficha de Pipelines v2 (Ver / Editar / Crear). Porte de VentasCRM-pipeline.dc.html (pantallas ficha, editar y
     crear; mismo motor que Clientes v2). Contrato: contratos-negocios-pipelines-sap.md (agente PIPE).
     Lógica (etapas, embudo, validaciones, guardar) en public/js/admin/sap/pipelines-ficha.js. --}}
@php
    use App\Http\Controllers\Backend\PipelinesV2\PipelineCatalog as Cat;

    $isCreate = $mode === 'crear';
    $isEdit = $mode === 'editar';
    $isView = $mode === 'ver';
    $editing = ! $isView;
    $pid = $pipeline->id;
    $name = (string) $pipeline->name;
    $label = $name !== '' ? $name : 'Nuevo pipeline';

    $listUrl = route('admin.pipelines-v2.index');
    $showUrl = $pid ? Cat::showUrl($pid) : null;
    $editUrl = $pid ? Cat::showUrl($pid) . '/editar' : null;
    $createUrl = route('admin.pipelines-v2.create');

    $title = $isCreate ? 'Nuevo pipeline' : ($isEdit ? 'Editar ' . $label : 'Pipeline ' . $label);
    $breadcrumb = [
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Pipelines', 'url' => $listUrl],
    ];
    if ($isCreate) {
        $breadcrumb[] = ['label' => 'Nuevo', 'url' => null];
    } elseif ($isEdit) {
        $breadcrumb[] = ['label' => $label, 'url' => $showUrl];
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    } else {
        $breadcrumb[] = ['label' => $label, 'url' => null];
    }

    $printMenu = [['print', 'Imprimir', 'Ctrl+P']];
    // Barras del diseño: Crear y Editar terminan con las acciones que no aplican, en gris (greyTail del motor).
    $grey = function (array $ids, string $where, int $group) {
        $map = ['create' => ['Crear', 'plus'], 'copy' => ['Copiar', 'copy'], 'delete' => ['Eliminar', 'trash'],
            'export' => ['Exportar', 'export'], 'import' => ['Importar', 'import'], 'print' => ['Imprimir', 'printer']];

        return array_map(fn ($id) => ['id' => 'x-' . $id, 'label' => $map[$id][0], 'icon' => $map[$id][1], 'group' => $group, 'enabled' => false,
            'tooltip' => $map[$id][0] . ': no aplica en ' . $where, 'danger' => $id === 'delete'], $ids);
    };
    if ($isCreate) {
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al listado de Pipelines'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'tooltip' => 'Guardar pipeline (revisa todas las pestañas)'],
            ['id' => 'save-new', 'label' => 'Guardar y crear otro', 'icon' => 'plus', 'group' => 2, 'shortcut' => 'Ctrl+Shift+S', 'tooltip' => 'Guarda y deja un formulario limpio para el siguiente'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: salir sin guardar'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
        ], $grey(['copy', 'delete', 'export', 'import', 'print'], 'Crear', 4));
    } elseif ($isEdit) {
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa a la ficha'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'permission' => ['pipeline', 'edit'], 'tooltip' => 'Guardar cambios (revisa todas las pestañas)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: descarta los cambios y regresa a la ficha'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
        ], $grey(['create', 'copy', 'delete', 'export', 'print'], 'Editar', 4));
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al listado de Pipelines'],
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'group' => 2, 'href' => $createUrl, 'permission' => ['pipeline', 'create'], 'shortcut' => 'Ctrl+N', 'tooltip' => 'Nuevo pipeline (vacío o desde plantilla)'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 2, 'href' => $showUrl, 'shortcut' => 'Ctrl+Shift+V', 'tooltip' => 'Ver (solo lectura)'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 2, 'href' => $editUrl, 'permission' => ['pipeline', 'edit'], 'shortcut' => 'Ctrl+E', 'tooltip' => 'Editar'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 2, 'permission' => ['pipeline', 'create'], 'shortcut' => 'Ctrl+D', 'tooltip' => 'Copiar / duplicar el pipeline con sus etapas (la copia nace inactiva)'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'permission' => ['pipeline', 'edit'], 'enabled' => false, 'tooltip' => 'Guardar: cambia a Editar'],
            ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'group' => 2, 'enabled' => false, 'permission' => ['pipeline', 'edit'], 'shortcut' => 'Ctrl+Shift+Z', 'tooltip' => 'Descartar cambios: regresa al último guardado'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'danger' => true, 'permission' => ['pipeline', 'delete'], 'shortcut' => 'Supr', 'tooltip' => 'Eliminar (pide confirmación)'],
            ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 5, 'href' => $listUrl, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar en pipelines: regresa al índice'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
            ['id' => 'more', 'label' => 'Más', 'icon' => 'more', 'group' => 6, 'menu' => $printMenu, 'tooltip' => 'Más acciones: Imprimir'],
            ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'external', 'group' => 6, 'shortcut' => 'Ctrl+Shift+P', 'tooltip' => 'Vista previa en el sitio: Kanban de negocios'],
            ['id' => 'flow', 'label' => 'Flujo de documentos', 'icon' => 'flow', 'group' => 7, 'enabled' => false, 'shortcut' => 'Ctrl+Shift+F', 'tooltip' => 'Flujo de documentos: no aplica en Pipelines (es para cotizaciones, requisiciones…)'],
        ];
    }

    $statusMsg = $isCreate ? 'Nuevo pipeline: llena los campos obligatorios (*) y guarda'
        : ($isEdit ? 'Editando: ' . $label : 'Ficha en modo ver: ' . $label);

    $channelLabel = Cat::channelLabel($pipeline->channel);
    $config = [
        'mode' => $mode,
        'id' => $pid,
        'values' => ['name' => $name, 'channel' => $pipeline->channel, 'is_default' => (bool) $pipeline->is_default, 'is_active' => (bool) $pipeline->is_active],
        'stages' => $stages,
        'current' => $currentStages,
        'stats' => ['deals' => $stats['deals'], 'weighted' => $stats['weighted']],
        'impact' => $impact,
        'kinds' => array_map(fn ($k) => ['label' => $k[0], 'tone' => $k[1]], Cat::KINDS),
        'fields' => Cat::REQUIRED_FIELDS,
        'tones' => Cat::TONES,
        'channels' => Cat::CHANNELS,
        'tabNames' => array_map(fn ($t) => $t[0], $tabs),
        'note' => $note,
        'storeUrl' => route('admin.pipelines-v2.store'),
        'updateUrl' => $pid ? route('admin.pipelines-v2.update', $pid) : null,
        'duplicateUrl' => $pid ? route('admin.pipelines-v2.duplicate', $pid) : null,
        'showUrl' => $showUrl,
        'editUrl' => $editUrl,
        'listUrl' => $listUrl,
        'createUrl' => $createUrl,
        'kanbanUrl' => $pid ? Cat::kanbanUrl($pipeline) : null,
        'f4' => route('admin.pipelines-v2.f4', ['entity' => '__ENTITY__']),
        'openPreview' => request('vista') === 'previa',
        'canEdit' => $canEdit,
        'canCreate' => $canCreate,
        'canDelete' => $canDelete,
    ];
@endphp

@section('title', $title . ' · Pipelines')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/pipelines.css') }}?v={{ @filemtime(public_path('css/admin/sap/pipelines.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Ventas y CRM › Pipelines"
            :back="$isEdit ? $showUrl : $listUrl" :up="$listUrl" :status="$statusMsg" status-tone="info"
            :classic-url="route('admin.pipelines.index')" find-scope="campos del pipeline">
    <x-slot:header>
        @include('admin.pipelines-v2.ficha._header')
    </x-slot:header>

    <div class="pvf" id="pvfRoot" data-mode="{{ $mode }}">
        <div class="pvf-main">
            @if ($isEdit)
                <div class="pvf-band" role="status" id="pvfEditBand">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4"></path></svg>
                    <b>Editando: {{ $label }}</b>
                    <span id="pvfEditSub">Sin cambios todavía · los campos están habilitados en todas las pestañas</span>
                </div>
            @endif
            <div class="pvf-ok" role="status" id="pvfOk" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
                <span class="pvf-ok__t" id="pvfOkText"></span>
                <button type="button" class="sbtn pvf-ok__ver" id="pvfOkVer" hidden>Ver ficha →</button>
                <button type="button" class="sbtn pvf-ok__otro" id="pvfOkOtro" hidden>Crear otro pipeline</button>
            </div>
            <div class="pvf-err" role="alert" id="pvfErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="pvf-err__t" id="pvfErrText"></span>
                <button type="button" class="sbtn pvf-err__go" id="pvfErrGo">Ir al error →</button>
                <button type="button" class="sbtn pvf-err__next" id="pvfErrNext" hidden>Siguiente error</button>
            </div>
            @if ($note)
                <p class="pvf-tabnote">{{ $note }}</p>
            @endif

            <form id="pvfForm" class="pvf-form-root {{ $isView ? 'is-view' : 'is-edit' }}" novalidate onsubmit="return false" autocomplete="off">
                {{-- Datos generales: «Datos generales» (principal) y «Uso» (lateral) --}}
                <div class="pvf-panel" data-sap-tab-panel="general" @if ($activeTab !== 'general') hidden @endif>
                    <div class="pvf-secs">
                        <section class="pvf-sec is-main">
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Datos generales</span></div>
                            <div class="pvf-form">
                                @include('admin.pipelines-v2.ficha._field', ['k' => 'name', 'l' => 'Nombre', 'req' => true, 'full' => true, 'hint' => 'Como lo verá el equipo en los selectores de negocio', 'value' => $name])
                                @include('admin.pipelines-v2.ficha._field', ['k' => 'channel', 'l' => 'Tipo de pipeline', 'type' => 'f4', 'entity' => 'channels', 'full' => true, 'hint' => 'Define dónde aparece el embudo',
                                    'value' => $pipeline->channel, 'display' => $channelLabel, 'ro' => ! $isCreate])
                            </div>
                        </section>
                        <section class="pvf-sec is-side">
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Uso</span></div>
                            <div class="pvf-form">
                                @include('admin.pipelines-v2.ficha._field', ['k' => 'is_default', 'l' => 'Pipeline predeterminado', 'type' => 'switch', 'full' => true, 'onT' => 'Sí · se usa al crear negocios', 'offT' => 'No', 'value' => (bool) $pipeline->is_default])
                                @include('admin.pipelines-v2.ficha._field', ['k' => 'is_active', 'l' => 'Activo', 'type' => 'switch', 'full' => true, 'onT' => 'Activo', 'offT' => 'Inactivo · no aparece al crear', 'value' => (bool) $pipeline->is_active])
                            </div>
                        </section>
                    </div>
                </div>

                {{-- Etapas: tabla (arrastrar para reordenar) y «Etapa seleccionada» --}}
                <div class="pvf-panel" data-sap-tab-panel="etapas" @if ($activeTab !== 'etapas') hidden @endif>
                    <div class="pvf-secs">
                        <section class="pvf-sec pvf-sec--tables is-main">
                            <div class="sap-mt pvf-stages" id="pvfStages" data-title="Etapas">
                                <div class="sap-mt__head">
                                    <h3 class="sap-mt__title">Etapas</h3>
                                    <span class="sap-mt__meta">{{ $editing ? 'Arrastra para reordenar' : count($stages) . ' ' . (count($stages) === 1 ? 'etapa' : 'etapas') }}</span>
                                </div>
                                <div class="sap-mt__bar" role="toolbar" aria-label="Barra de la tabla Etapas">
                                    @if ($editing)
                                        <span class="pvf-stages__hint" id="pvfStagesHint">Arrastra una fila o usa ↑ ↓ · clic en una fila para editarla a la derecha</span>
                                        <button type="button" class="sap-mt__act" id="pvfAddStage">+ Agregar etapa</button>
                                    @else
                                        <span class="pvf-stages__hint">Clic en una fila para ver su detalle a la derecha</span>
                                    @endif
                                </div>
                                <div class="sap-mt__wrap">
                                    <table class="sap-mt__table pvf-stages__table" aria-label="Etapas del pipeline">
                                        <thead>
                                            <tr>
                                                @if ($editing)<th scope="col" class="pvf-stages__grip-h"><span class="sap-sr-only">Mover</span></th>@endif
                                                <th scope="col" class="is-right"><span class="pvf-stages__th">Orden</span></th>
                                                <th scope="col"><span class="pvf-stages__th">Etapa</span></th>
                                                <th scope="col" class="is-right"><span class="pvf-stages__th">Probabilidad</span></th>
                                                <th scope="col"><span class="pvf-stages__th">Tipo de cierre</span></th>
                                                <th scope="col" class="is-right"><span class="pvf-stages__th">Límite WIP</span></th>
                                                <th scope="col" class="is-right"><span class="pvf-stages__th">Negocios</span></th>
                                                @if ($editing)<th scope="col" class="pvf-stages__act-h"><span class="sap-sr-only">Acciones</span></th>@endif
                                            </tr>
                                        </thead>
                                        <tbody id="pvfStagesBody"></tbody>
                                    </table>
                                </div>
                                <div class="sap-mt__empty" id="pvfStagesEmpty" hidden>Sin etapas todavía. {{ $editing ? 'Usa «+ Agregar etapa».' : '' }}</div>
                                <div class="sap-mt__foot" role="status"><span><b id="pvfStagesCount">—</b></span><span class="sap-mt__sel" id="pvfStagesSel"></span></div>
                            </div>
                            @if ($editing)
                                {{-- Etapas que se quitan al guardar; las que tienen negocios piden la etapa destino (PipelineService::deleteStage). --}}
                                <div class="pvf-removed" id="pvfRemoved" hidden></div>
                            @endif
                        </section>
                        <section class="pvf-sec is-side" id="pvfStageForm">
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Etapa seleccionada</span><span class="pvf-sec__meta" id="pvfStageNo"></span></div>
                            <div class="pvf-form">
                                @include('admin.pipelines-v2.ficha._field', ['k' => 'sName', 'l' => 'Nombre', 'req' => true, 'full' => true])
                                @include('admin.pipelines-v2.ficha._field', ['k' => 'sProb', 'l' => 'Probabilidad (%)', 'req' => true, 'inputmode' => 'numeric'])
                                @include('admin.pipelines-v2.ficha._field', ['k' => 'sWip', 'l' => 'Límite WIP', 'hint' => 'Vacío = sin límite', 'inputmode' => 'numeric'])
                                @include('admin.pipelines-v2.ficha._field', ['k' => 'sType', 'l' => 'Tipo de cierre', 'type' => 'f4', 'entity' => 'kinds', 'full' => true, 'value' => 'open', 'display' => 'Abierta'])
                                @include('admin.pipelines-v2.ficha._field', ['k' => 'sReq', 'l' => 'Campos obligatorios para entrar', 'type' => 'f4', 'entity' => 'fields', 'multi' => true, 'full' => true, 'hint' => 'Ej. Monto, Cliente', 'display' => []])
                            </div>
                            <div class="pvf-sec__empty" id="pvfStageNone" hidden>Elige una etapa de la tabla.</div>
                        </section>
                    </div>
                </div>
            </form>

            {{-- Vista previa del embudo: «Negocios por etapa» --}}
            <div class="pvf-panel" data-sap-tab-panel="embudo" @if ($activeTab !== 'embudo') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec is-main">
                        <div class="pvf-sec__head"><span class="pvf-sec__t">Negocios por etapa</span></div>
                        <ul class="pvf-list" id="pvfFunnel"></ul>
                    </section>
                </div>
            </div>

            {{-- Validaciones (en vivo) e Impacto --}}
            <div class="pvf-panel" data-sap-tab-panel="validaciones" @if ($activeTab !== 'validaciones') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec is-main">
                        <div class="pvf-sec__head"><span class="pvf-sec__t">Validaciones</span></div>
                        <div class="pvf-kv" id="pvfChecks"></div>
                    </section>
                    <section class="pvf-sec is-side">
                        <div class="pvf-sec__head"><span class="pvf-sec__t">Impacto</span></div>
                        <div class="pvf-kv">
                            <div class="pvf-kv__row"><span class="pvf-kv__k">Negocios afectados</span><span class="pvf-kv__v">{{ number_format($impact['deals']) }}</span></div>
                            <div class="pvf-kv__row"><span class="pvf-kv__k">Automatizaciones que usan este pipeline</span><span class="pvf-kv__v">{{ number_format($impact['automations']) }}</span></div>
                        </div>
                    </section>
                </div>
            </div>

            {{-- Negocios en curso (en Crear, vacía: el diseño muestra las 6 pestañas) --}}
            <div class="pvf-panel" data-sap-tab-panel="negocios" @if ($activeTab !== 'negocios') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec pvf-sec--tables is-main">
                        <x-sap.mini-table :table="$deals + ['action' => $config['kanbanUrl'] ? ['label' => 'Ver en Kanban', 'url' => $config['kanbanUrl']] : null]" />
                    </section>
                </div>
            </div>

            {{-- Historial de cambios (Auditoría) --}}
            <div class="pvf-panel" data-sap-tab-panel="historial" @if ($activeTab !== 'historial') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec is-main">
                        <div class="pvf-sec__head"><span class="pvf-sec__t">Historial de cambios</span><span class="pvf-sec__meta">Desde Auditoría</span></div>
                        @if ($historyItems)
                            <ol class="pvf-tl">
                                @foreach ($historyItems as $i => $h)
                                    <li class="pvf-tl__item">
                                        <span class="pvf-tl__rail"><span class="pvf-tl__dot" style="background: {{ $h['dot'] }}"></span>@if (! $loop->last)<span class="pvf-tl__line"></span>@endif</span>
                                        <span class="pvf-tl__body">
                                            <span class="pvf-tl__what">{{ $h['what'] }}</span>
                                            <span class="pvf-tl__who">{{ $h['when_label'] }} · {{ $h['who'] }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <div class="pvf-sec__empty">Sin cambios registrados todavía.</div>
                        @endif
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-sap.page>

@unless ($isCreate)
    @include('admin.pipelines-v2.partials.delete-dialog')
@endunless

<script>window.SAP_TABLE_EXPORT_URL = @json(\Illuminate\Support\Facades\Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : null) || undefined;</script>
<script>window.PIPELINES_FICHA = @json($config, JSON_UNESCAPED_UNICODE);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/pipelines-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/pipelines-ficha.js')) }}"></script>
@endpush
