@extends('admin.layouts.master')

{{-- Ficha de Clientes v2 (Ver / Editar / Crear). Porte de VentasCRM-clients.dc.html (screen ficha, editar, crear).
     Contrato: side-session-notes/contratos-clientes-v2.md. Lógica en public/js/admin/sap/clients-ficha.js. --}}
@php
    use Illuminate\Support\Facades\Route as R;
    use App\Support\ClientCatalogs;

    $isCreate = $mode === 'crear';
    $isEdit = $mode === 'editar';
    $isView = $mode === 'ver';
    $editing = ! $isView;
    $cid = $customer->id;
    $company = $values['company'] !== '' ? $values['company'] : 'Nuevo cliente';

    $listUrl = R::has('admin.clients-v2.index') ? route('admin.clients-v2.index') : route('admin.clients.index');
    $showUrl = $cid ? route('admin.clients-v2.show', $cid) : null;
    $editUrl = $cid ? route('admin.clients-v2.show', ['customer' => $cid, 'modo' => 'editar']) : null;
    $createUrl = route('admin.clients-v2.create');

    $title = $isCreate ? 'Nuevo cliente' : ($isEdit ? 'Editar ' . $company : 'Ficha ' . $company);
    $breadcrumb = [
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Clientes', 'url' => $listUrl],
    ];
    if ($isCreate) {
        $breadcrumb[] = ['label' => 'Nuevo', 'url' => null];
    } elseif ($isEdit) {
        $breadcrumb[] = ['label' => $company, 'url' => $showUrl];
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    } else {
        $breadcrumb[] = ['label' => $company, 'url' => null];
    }

    $printMenu = [['print', 'Imprimir', 'Ctrl+P']];
    if ($isCreate) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'tooltip' => 'Guardar: revisa todas las pestañas'],
            ['id' => 'save-new', 'label' => 'Guardar y crear otro', 'icon' => 'copy-plus', 'group' => 2, 'shortcut' => 'Ctrl+Shift+S'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'x', 'group' => 2, 'shortcut' => 'Esc'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false],
            ['id' => 'constancia', 'label' => 'Leer constancia SAT', 'icon' => 'upload', 'group' => 4, 'tooltip' => 'Leer la Constancia de Situación Fiscal (PDF) y llenar RFC, razón social y dirección fiscal'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 5, 'enabled' => false, 'tooltip' => 'Disponible después de crear el cliente'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 5, 'enabled' => false, 'tooltip' => 'Disponible después de crear el cliente', 'permission' => ['clients', 'delete']],
            ['id' => 'export', 'label' => 'Exportar', 'icon' => 'download', 'group' => 6, 'enabled' => false, 'iconOnly' => true],
            ['id' => 'import', 'label' => 'Importar', 'icon' => 'upload', 'group' => 6, 'enabled' => false, 'iconOnly' => true],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'group' => 6, 'enabled' => false, 'iconOnly' => true],
        ];
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←'],
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'group' => 2, 'href' => $createUrl, 'permission' => ['clients', 'create'], 'enabled' => $isView, 'tooltip' => 'Nuevo cliente (también puedes leer la Constancia SAT)'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 2, 'href' => $showUrl, 'shortcut' => 'Ctrl+E'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 2, 'href' => $editUrl, 'permission' => ['clients', 'edit'], 'shortcut' => 'Ctrl+E'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 2, 'href' => route('admin.clients-v2.create', ['copiar' => $cid]), 'permission' => ['clients', 'create'], 'enabled' => $isView, 'shortcut' => 'Ctrl+D'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'permission' => ['clients', 'edit'], 'enabled' => $isEdit, 'tooltip' => $isEdit ? 'Guardar: revisa todas las pestañas' : 'Abre Editar para cambiar datos'],
            $isEdit
                ? ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'x', 'group' => 2, 'shortcut' => 'Esc']
                : ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'x', 'group' => 2, 'enabled' => false, 'permission' => ['clients', 'edit']],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'danger' => true, 'permission' => ['clients', 'delete'], 'enabled' => $isView, 'shortcut' => 'Supr'],
            ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 5, 'href' => $listUrl, 'tooltip' => 'Buscar: regresa al índice de clientes'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5'],
            ['id' => 'more', 'label' => 'Más', 'icon' => 'more', 'group' => 5, 'menu' => $printMenu],
            ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'external', 'group' => 6, 'shortcut' => 'Ctrl+Shift+P', 'tooltip' => 'Vista previa en el portal del cliente'],
            ['id' => 'flow', 'label' => 'Flujo', 'icon' => 'flow', 'group' => 6, 'enabled' => false, 'tooltip' => 'Flujo de documentos: próximamente'],
        ];
    }

    $statusMsg = $isCreate ? 'Nuevo cliente: llena los campos obligatorios (*) y guarda'
        : ($isEdit ? 'Editando: ' . $company : 'Ficha en modo ver: ' . $company);

    $portalRoles = $data['tabs']['portal']['roles'] ?? [];
    if (! $portalRoles && ! $isCreate) {
        $portalRoles = collect(array_keys(\App\Services\Portal\PortalRoleDefaults::definitions()))->map(fn ($n) => ['id' => 'n:' . $n, 'name' => $n])->all();
    }

    $config = [
        'mode' => $mode,
        'id' => $cid,
        'company' => $values['company'],
        'values' => $values,
        'updatedAt' => $customer->updated_at?->toIso8601String(),
        'storeUrl' => route('admin.clients-v2.store'),
        'updateUrl' => $cid ? route('admin.clients-v2.update', $cid) : null,
        'showUrl' => $showUrl,
        'editUrl' => $editUrl,
        'listUrl' => $listUrl,
        'createUrl' => $createUrl,
        'parseCfdiUrl' => R::has('admin.clients.parse-cfdi') ? route('admin.clients.parse-cfdi') : null,
        'contactsUrl' => $cid ? url('/admin/clientes-v2/' . $cid . '/contactos') : null,
        'contacts' => $data['tabs']['contactos']['contacts'] ?? [],
        'portalUserUrl' => $cid ? route('admin.clients-v2.portal-users.store', $cid) : null,
        'portalUsersBase' => $cid ? url('/admin/clientes/' . $cid . '/usuarios-portal') : null,
        'portalAccessUrl' => $cid ? route('admin.clients.update-portal-access', $cid) : null,
        'portalPasswordUrl' => $cid ? route('admin.clients.grant-access', $cid) : null,
        'portalAccess' => $data['tabs']['portal']['access'] ?? ['enabled' => false, 'hasPassword' => false],
        'savedEmail' => (string) $customer->email,
        'members' => $data['tabs']['portal']['members'] ?? [],
        'roles' => array_map(fn ($r) => ['id' => (string) $r['id'], 'name' => $r['name']], $portalRoles),
        'tabOf' => $tabOf,
        'tabNames' => array_map(fn ($t) => $t[0], $tabs),
        'labels' => ['status' => array_map(fn ($s) => $s[0], ClientCatalogs::STATUS), 'tones' => array_map(fn ($s) => $s[1], ClientCatalogs::STATUS), 'toneColors' => ClientCatalogs::TONES],
        'openPreview' => $openPreview,
        'openConstancia' => $openConstancia,
        'copiedFrom' => $copiedFrom ? ($copiedFrom->company ?: $copiedFrom->fullName()) : null,
        'canEdit' => $canEdit,
        'canCreate' => $canCreate,
        'canDelete' => $canDelete,
    ];
@endphp

@section('title', $title . ' · Clientes')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/clients-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/clients-ficha.css')) }}">
@endpush

@section('content')
<x-sap.page :f4-selects="true" :sap-dates="true" :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$isCreate ? 'crear' : $mode" module="Ventas y CRM › Clientes"
            :back="$isEdit ? $showUrl : $listUrl" :up="$listUrl" :status="$statusMsg" status-tone="info"
            :classic-url="$cid ? route('admin.clients.information', $cid) : route('admin.clients.index')" find-scope="campos del cliente">
    <x-slot:header>
        @include('admin.clients-v2.ficha._header')
    </x-slot:header>

    <div class="clf" id="clfRoot" data-mode="{{ $mode }}">
        <div class="clf-main">
            @if ($isEdit)
                <div class="clf-band" role="status" id="clfEditBand">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4"></path></svg>
                    <b>Editando: {{ $company }}</b>
                    <span id="clfEditSub">Sin cambios todavía · los campos están habilitados en todas las pestañas</span>
                </div>
            @endif
            <div class="clf-ok" role="status" id="clfOk" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
                <span class="clf-ok__t" id="clfOkText"></span>
                <button type="button" class="sbtn clf-ok__ver" id="clfOkVer" hidden>Ver ficha →</button>
                <button type="button" class="sbtn clf-ok__otro" id="clfOkOtro" hidden>Crear otro cliente</button>
            </div>
            <div class="clf-err" role="alert" id="clfErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="clf-err__t" id="clfErrText"></span>
                <button type="button" class="sbtn clf-err__go" id="clfErrGo">Ir al error →</button>
                <button type="button" class="sbtn clf-err__next" id="clfErrNext" hidden>Siguiente error</button>
            </div>
            @if ($copiedFrom)
                <p class="clf-tabnote">Copia de «{{ $copiedFrom->company ?: $copiedFrom->fullName() }}»: RFC y correo quedan vacíos; contactos, portal e historial no se copian.</p>
            @endif

            <form id="clfForm" class="clf-form-root {{ $isView ? 'is-view' : 'is-edit' }}" novalidate onsubmit="return false" autocomplete="off">
                @include('admin.clients-v2.ficha._tab_general')
                @include('admin.clients-v2.ficha._tab_direcciones')
            </form>

            @include('admin.clients-v2.ficha._tab_relacionados')

            <div class="clf-panel" data-sap-tab-panel="analisis" @if ($activeTab !== 'analisis') hidden @endif>
                @if ($isCreate)
                    <div class="clf-secs"><section class="clf-sec is-main"><div class="clf-sec__empty">Sin registros todavía.</div></section></div>
                @else
                    @includeIf('admin.clients-v2.ficha._tab_analisis', ['analysis' => $analysis, 'customer' => $customer])
                @endif
            </div>
        </div>
    </div>
</x-sap.page>

@include('admin.clients-v2.ficha._dialogs')
@unless ($isCreate)
    @includeIf('admin.clients-v2.partials.delete-dialog')
@endunless

<script>window.SAP_TABLE_EXPORT_URL = @json(R::has('admin.sap.table-export') ? route('admin.sap.table-export') : null) || undefined;</script>
<script>window.CLIENTS_FICHA = @json($config, JSON_UNESCAPED_UNICODE);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/clients-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/clients-ficha.js')) }}"></script>
@endpush
