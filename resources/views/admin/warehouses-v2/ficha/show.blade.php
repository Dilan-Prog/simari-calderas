@extends('admin.layouts.master')

{{-- Ficha de Almacenes v2 (Ver / Editar / Crear). Porte de Logistica-inventory--warehouses.dc.html (pantallas ficha,
     crear y editar; mismo motor que Pipelines v2). Pestañas: General, Ubicaciones, Existencias e Historial.
     Lógica (guardar, deshacer, eliminar) en public/js/admin/sap/warehouses-ficha.js. --}}
@php
    use App\Http\Controllers\Backend\WarehousesV2\WarehouseCatalog as Cat;

    $isCreate = $mode === 'crear';
    $isEdit = $mode === 'editar';
    $isView = $mode === 'ver';
    $editing = ! $isView;
    $wid = $warehouse->id;
    $name = (string) $warehouse->name;
    $label = $name !== '' ? $name : 'Nuevo almacén';

    $listUrl = route('admin.warehouses-v2.index');
    $showUrl = $wid ? Cat::showUrl($wid) : null;
    $editUrl = $wid ? Cat::showUrl($wid) . '/editar' : null;
    $createUrl = route('admin.warehouses-v2.create');

    $title = $isCreate ? 'Nuevo almacén' : ($isEdit ? 'Editar ' . $warehouse->label : 'Almacén ' . $warehouse->label);
    $breadcrumb = [
        ['label' => 'Logística y Almacén', 'url' => null],
        ['label' => 'Inventario', 'url' => null],
        ['label' => 'Almacenes', 'url' => $listUrl],
    ];
    if ($isCreate) {
        $breadcrumb[] = ['label' => 'Nuevo', 'url' => null];
    } elseif ($isEdit) {
        $breadcrumb[] = ['label' => $warehouse->label, 'url' => $showUrl];
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    } else {
        $breadcrumb[] = ['label' => $warehouse->label, 'url' => null];
    }

    $grey = function (array $ids, string $where, int $group) {
        $map = ['create' => ['Crear', 'plus'], 'copy' => ['Copiar', 'copy'], 'delete' => ['Eliminar', 'trash'],
            'export' => ['Exportar', 'export'], 'import' => ['Importar', 'import'], 'print' => ['Imprimir', 'printer']];

        return array_map(fn ($id) => ['id' => 'x-' . $id, 'label' => $map[$id][0], 'icon' => $map[$id][1], 'group' => $group, 'enabled' => false,
            'tooltip' => $map[$id][0] . ': no aplica en ' . $where, 'danger' => $id === 'delete'], $ids);
    };
    $more = array_values(array_filter([
        ['print', 'Imprimir', 'Ctrl+P'],
        ! empty($links['locations']) ? ['locations', 'Ubicaciones del almacén', ''] : null,
        ! empty($links['movements']) ? ['movements', 'Ver movimientos del almacén', ''] : null,
        ! empty($links['bulk']) && $canEdit ? ['bulk', 'Edición masiva de stock del almacén', ''] : null,
    ]));
    if ($isCreate) {
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al listado de Almacenes'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'tooltip' => 'Guardar almacén'],
            ['id' => 'save-new', 'label' => 'Guardar y crear otro', 'icon' => 'plus', 'group' => 2, 'shortcut' => 'Ctrl+Shift+S', 'tooltip' => 'Guarda y deja un formulario limpio para el siguiente'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: salir sin guardar'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
        ], $grey(['copy', 'delete', 'export', 'import', 'print'], 'Crear', 4));
    } elseif ($isEdit) {
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa a la ficha'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'permission' => ['inventory', 'edit'], 'tooltip' => 'Guardar cambios'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: descarta los cambios y regresa a la ficha'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
        ], $grey(['create', 'copy', 'delete', 'export', 'print'], 'Editar', 4));
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al listado de Almacenes'],
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'group' => 2, 'href' => $createUrl, 'permission' => ['inventory', 'create'], 'shortcut' => 'Ctrl+N', 'tooltip' => 'Nuevo almacén'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 2, 'href' => $showUrl, 'shortcut' => 'Ctrl+Shift+V', 'tooltip' => 'Ver (solo lectura)'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 2, 'href' => $editUrl, 'permission' => ['inventory', 'edit'], 'shortcut' => 'Ctrl+E', 'tooltip' => 'Editar'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 2, 'permission' => ['inventory', 'create'], 'shortcut' => 'Ctrl+D', 'tooltip' => 'Copiar: nuevo almacén « (copia)», inactivo'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'permission' => ['inventory', 'edit'], 'enabled' => false, 'tooltip' => 'Guardar: cambia a Editar'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'danger' => true, 'permission' => ['inventory', 'delete'], 'shortcut' => 'Supr', 'tooltip' => 'Eliminar (revisa dependencias; ofrece Desactivar en su lugar)'],
            ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 5, 'href' => $listUrl, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar en almacenes: regresa al listado'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
            ['id' => 'more', 'label' => 'Más', 'icon' => 'more', 'group' => 6, 'menu' => $more, 'tooltip' => 'Más acciones: Imprimir, Ubicaciones, Movimientos y Edición masiva'],
            ['id' => 'flow', 'label' => 'Flujo de documentos', 'icon' => 'flow', 'group' => 7, 'enabled' => false, 'shortcut' => 'Ctrl+Shift+F', 'tooltip' => 'Flujo de documentos: no aplica en Almacenes'],
        ];
    }

    $statusMsg = $isCreate ? 'Nuevo almacén: llena los campos obligatorios (*) y guarda'
        : ($isEdit ? 'Editando: ' . $warehouse->label : 'Ficha en modo ver: ' . $warehouse->label);

    $config = [
        'mode' => $mode,
        'id' => $wid,
        'values' => ['name' => $name, 'location' => (string) ($warehouse->location ?? ''), 'is_active' => (bool) $warehouse->is_active],
        'tones' => Cat::TONES,
        'tabNames' => array_map(fn ($t) => $t[0], $tabs),
        'storeUrl' => route('admin.warehouses-v2.store'),
        'updateUrl' => $wid ? route('admin.warehouses-v2.update', $wid) : null,
        'showUrl' => $showUrl,
        'editUrl' => $editUrl,
        'listUrl' => $listUrl,
        'createUrl' => $createUrl,
        'links' => $links,
        'canEdit' => $canEdit,
        'canCreate' => $canCreate,
        'canDelete' => $canDelete,
    ];
@endphp

@section('title', $title . ' · Almacenes')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/warehouses.css') }}?v={{ @filemtime(public_path('css/admin/sap/warehouses.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Logística y Almacén › Inventario › Almacenes"
            :back="$isEdit ? $showUrl : $listUrl" :up="$listUrl" :status="$statusMsg" status-tone="info"
            :classic-url="route('admin.inventory.warehouses.index')" find-scope="campos del almacén">
    <x-slot:header>
        @include('admin.warehouses-v2.ficha._header')
    </x-slot:header>

    <div class="pvf" id="wvfRoot" data-mode="{{ $mode }}">
        <div class="pvf-main">
            @if ($isEdit)
                <div class="pvf-band" role="status">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4"></path></svg>
                    <b>Editando: {{ $warehouse->label }}</b>
                    <span id="wvfEditSub">Sin cambios todavía · los campos están habilitados</span>
                </div>
            @endif
            <div class="pvf-ok" role="status" id="wvfOk" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
                <span class="pvf-ok__t" id="wvfOkText"></span>
            </div>
            <div class="pvf-err" role="alert" id="wvfErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="pvf-err__t" id="wvfErrText"></span>
                <button type="button" class="sbtn pvf-err__go" id="wvfErrGo">Ir al error →</button>
            </div>
            @if ($note)
                <p class="pvf-tabnote">{{ $note }}</p>
            @endif

            {{-- General: «Datos del almacén» (principal) y «Estado» (lateral) --}}
            <form id="wvfForm" class="pvf-form-root {{ $isView ? 'is-view' : 'is-edit' }}" novalidate onsubmit="return false" autocomplete="off">
                <div class="pvf-panel" data-sap-tab-panel="general" @if ($activeTab !== 'general') hidden @endif>
                    <div class="pvf-secs">
                        <section class="pvf-sec is-main">
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Datos del almacén</span></div>
                            <div class="pvf-form">
                                @include('admin.warehouses-v2.ficha._field', ['k' => 'name', 'l' => 'Nombre', 'req' => true, 'hint' => 'Único, máx. 100 caracteres', 'value' => $name])
                                @include('admin.warehouses-v2.ficha._field', ['k' => 'location', 'l' => 'Ubicación', 'full' => true, 'hint' => 'Dirección o referencia (opcional, máx. 255)', 'value' => (string) ($warehouse->location ?? '')])
                            </div>
                        </section>
                        <section class="pvf-sec is-side">
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Estado</span></div>
                            <div class="pvf-form">
                                @include('admin.warehouses-v2.ficha._field', ['k' => 'is_active', 'l' => 'Estado', 'type' => 'switch', 'full' => true, 'onT' => 'Activo', 'offT' => 'Inactivo', 'value' => (bool) $warehouse->is_active])
                            </div>
                            <p class="lg-note">Un almacén inactivo conserva su stock e historial.</p>
                        </section>
                    </div>
                </div>
            </form>

            {{-- Ubicaciones (solo lectura: se administran en Inventario › Ubicaciones) --}}
            <div class="pvf-panel" data-sap-tab-panel="ubicaciones" @if ($activeTab !== 'ubicaciones') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec pvf-sec--tables is-main">
                        <x-sap.mini-table :table="$locationsTable + ['action' => ! empty($links['locations']) ? ['label' => 'Administrar ubicaciones', 'url' => $links['locations']] : null]" />
                        <p class="lg-note">Se administran en Inventario › Ubicaciones. Si se borra el almacén, sus ubicaciones se borran con él.</p>
                    </section>
                </div>
            </div>

            {{-- Existencias: productos con saldo ≠ 0 --}}
            <div class="pvf-panel" data-sap-tab-panel="existencias" @if ($activeTab !== 'existencias') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec pvf-sec--tables is-main">
                        <x-sap.mini-table :table="$stockTable + ['action' => ! empty($links['movements']) && $wid ? ['label' => 'Ver en Inventario', 'url' => $links['movements']] : null]" />
                    </section>
                </div>
            </div>

            {{-- Historial (Auditoría) --}}
            <div class="pvf-panel" data-sap-tab-panel="historial" @if ($activeTab !== 'historial') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec is-main">
                        <div class="pvf-sec__head"><span class="pvf-sec__t">Historial</span><span class="pvf-sec__meta">Desde Auditoría</span></div>
                        @if ($historyItems)
                            <ol class="pvf-tl">
                                @foreach ($historyItems as $h)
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
    @include('admin.warehouses-v2.partials.delete-dialog')
@endunless

<script>window.SAP_TABLE_EXPORT_URL = @json(\Illuminate\Support\Facades\Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : null) || undefined;</script>
<script>window.WAREHOUSES_FICHA = @json($config, JSON_UNESCAPED_UNICODE);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/warehouses-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/warehouses-ficha.js')) }}"></script>
@endpush
