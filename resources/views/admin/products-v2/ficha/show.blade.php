@extends('admin.layouts.master')

@php
    use Illuminate\Support\Facades\Route as R;

    $isCreate = $mode === 'crear';
    // Alta desde la lupa de partidas de Cotizaciones (popup=1): imágenes y SEO son opcionales.
    $mediaSeoOptional = $isCreate && request()->boolean('popup');
    $isView   = $mode === 'ver';
    $pid      = $product->id;

    $title = $isCreate ? 'Nuevo producto' : $product->name;
    $breadcrumb = [
        ['label' => 'Ecommerce', 'url' => null],
        ['label' => 'Productos', 'url' => R::has('admin.products-v2.index') ? route('admin.products-v2.index') : route('admin.products.index')],
        ['label' => $isCreate ? 'Nuevo producto' : ($product->sku . ' · ' . $product->name), 'url' => null],
    ];

    $backUrl = R::has('admin.products-v2.index') ? route('admin.products-v2.index') : route('admin.products.index');

    if ($isCreate) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'arrow-left', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $backUrl],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'primary' => true, 'enabled' => true],
            ['id' => 'save-new', 'label' => 'Guardar y crear otro', 'icon' => 'copy-plus', 'shortcut' => 'Ctrl+Shift+S', 'group' => 2],
            ['id' => 'save-draft', 'label' => 'Guardar como borrador', 'icon' => 'file', 'group' => 2],
            ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'x', 'shortcut' => 'Ctrl+Shift+Z', 'group' => 2, 'enabled' => false],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'shortcut' => 'Ctrl+Z', 'group' => 3, 'enabled' => false],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'shortcut' => 'Ctrl+Y', 'group' => 3, 'enabled' => false],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 4, 'enabled' => false, 'tooltip' => 'Disponible después de crear el producto'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'enabled' => false, 'danger' => true, 'tooltip' => 'Disponible después de crear el producto', 'permission' => ['products', 'delete']],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 5, 'enabled' => false, 'iconOnly' => true, 'tooltip' => 'Disponible después de crear el producto'],
        ];
    } else {
        $common = [
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'shortcut' => 'Ctrl+D', 'group' => 4, 'permission' => ['products', 'create']],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'shortcut' => 'Supr', 'group' => 4, 'danger' => true, 'permission' => ['products', 'delete']],
            ['id' => 'history', 'label' => 'Historial', 'icon' => 'history', 'shortcut' => 'Ctrl+Shift+H', 'group' => 5],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 5],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 6, 'iconOnly' => true, 'tooltip' => 'Imprimir la ficha (Ctrl+P)'],
            ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'eye', 'shortcut' => 'Ctrl+Shift+P', 'group' => 6, 'iconOnly' => true, 'tooltip' => 'Vista previa en la tienda',
                'href' => ($product->slug && R::has('product.show')) ? route('product.show', $product->slug) : null],
        ];
        if ($isView) {
            $actions = array_merge([
                ['id' => 'back', 'label' => 'Atrás', 'icon' => 'arrow-left', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $backUrl],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'pencil', 'shortcut' => 'Ctrl+E', 'group' => 2, 'primary' => true,
                    'permission' => ['products', 'edit'], 'href' => route('admin.products-v2.show', ['id' => $pid, 'modo' => 'editar'])],
            ], $common);
        } else {
            $actions = array_merge([
                ['id' => 'back', 'label' => 'Atrás', 'icon' => 'arrow-left', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $backUrl],
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'primary' => true, 'enabled' => false, 'tooltip' => 'Sin cambios por guardar'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'eye', 'shortcut' => 'Ctrl+E', 'group' => 2,
                    'href' => route('admin.products-v2.show', ['id' => $pid, 'modo' => 'ver'])],
                ['id' => 'save-version', 'label' => 'Guardar borrador', 'icon' => 'file', 'group' => 2, 'enabled' => false, 'tooltip' => 'Guarda tus cambios aparte, sin tocar lo publicado'],
                ['id' => 'discard', 'label' => 'Descartar cambios', 'icon' => 'x', 'group' => 2, 'enabled' => false],
                ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'shortcut' => 'Ctrl+Z', 'group' => 3, 'enabled' => false],
                ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'shortcut' => 'Ctrl+Y', 'group' => 3, 'enabled' => false],
            ], $common);
        }
    }

    $tabDefs = [];
    foreach ($tabs as $key => $label) {
        $def = ['key' => $key, 'label' => $label, 'badge' => null];
        // Contadores del diseño (aparte del punto de estado): imágenes, documentos cargados y bloques asignados.
        if ($key === 'imagenes') $def['count'] = $product->images->count();
        if ($key === 'especificaciones') $def['count'] = $product->documents->count();
        if ($key === 'bloques') $def['count'] = (int) ($blockCount ?? 0);
        $tabDefs[] = $def;
    }

    $saveUrl = $isCreate ? route('admin.products.store') : route('admin.products.update', $pid);

    $config = [
        'mode'          => $mode,
        'productId'     => $pid,
        'saveUrl'       => $saveUrl,
        'showUrlBase'   => url('/admin/productos-v2'),
        'createUrl'     => route('admin.products-v2.create'),
        'slugCheckUrl'  => route('admin.products-v2.slug-check'),
        'reorderUrl'    => $pid ? route('admin.products.images.reorder', $pid) : null,
        'copyUrl'       => R::has('admin.products-v2.copy') ? route('admin.products-v2.copy') : null,
        'supplierStoreUrl'  => route('admin.products.supplier-products.store'),
        'supplierBaseUrl'   => url('/admin/productos/proveedor-productos'),
        'classicEditUrl'    => $pid ? route('admin.products.edit', $pid) : route('admin.products.create'),
        'brokenDocs'    => $product->exists ? $product->documents->filter(fn ($d) => $d->fileMissing())->map(fn ($d) => \App\Models\ProductDocument::typeLabel((string) $d->type))->unique()->values()->all() : [],
        'updatedAt'     => $product->updated_at ? $product->updated_at->toIso8601String() : null,
        'ivaRate'       => $ivaRate,
        'usdRate'       => $usdRate,
        'gateway'       => $gateway,
        'materialTypes' => $materialTypes,
        'tabs'          => $tabs,
        'csrf'          => csrf_token(),
        'sku'           => $product->sku,
        'productName'   => $product->name,
        'canEdit'       => $canEdit,
        'canSeeCosts'   => $canSeeCosts,
        'hasMaterialTypes' => $hasMaterialTypes,
        'mediaSeoOptional' => $mediaSeoOptional,
        'isActive'      => (bool) ($product->is_active ?? true),
        'imageMaxBytes' => 5 * 1024 * 1024,
        // Biblioteca: la misma imagen o el mismo PDF pueden estar en N productos (se liga el archivo, no se copia).
        'imageLibraryUrl' => route('admin.products.images.library'),
        'docLibraryUrl' => route('admin.products.documents.library'),
        'docMaxBytes'   => 5 * 1024 * 1024,
        // Fase 6: bloqueo de edición, borrador como versión aparte y plantillas de specs.
        'lock'          => $lock ?? null,
        'lockRequestedEdit' => $lockRequestedEdit ?? false,
        'isAdmin'       => $isAdmin ?? false,
        'lockUrls'      => ($pid && R::has('admin.products-v2.lock.status')) ? [
            'status'    => route('admin.products-v2.lock.status', $pid),
            'heartbeat' => route('admin.products-v2.lock.heartbeat', $pid),
            'release'   => route('admin.products-v2.lock.release', $pid),
            'takeover'  => route('admin.products-v2.lock.takeover', $pid),
        ] : null,
        'editUrl'       => $pid ? route('admin.products-v2.show', ['id' => $pid, 'modo' => 'editar']) : null,
        'draft'         => $draft ?? null,
        'draftUrls'     => ($pid && R::has('admin.products-v2.draft.store')) ? [
            'store'   => route('admin.products-v2.draft.store', $pid),
            'destroy' => route('admin.products-v2.draft.destroy', $pid),
            'publish' => route('admin.products-v2.draft.publish', $pid),
        ] : null,
        'specTemplates'   => $specTemplates ?? [],
        'specTemplateUrl' => R::has('admin.products-v2.spec-templates.category') ? url('/admin/productos-v2/plantillas-specs/categoria') : null,
    ];
@endphp

@section('title', ($isCreate ? 'Nuevo producto' : $product->name) . ' · Productos')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-ficha.css')) }}">
@endpush

@section('content')
<x-sap.page :f4-selects="true" :sap-dates="true" :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Ecommerce › Productos" :back="$backUrl" :classic-url="$config['classicEditUrl']" :up="$backUrl" find-scope="campos del producto" :toolbar-label="$isCreate ? 'Acciones del nuevo producto' : 'Acciones del producto'">
    <x-slot:header>
        @include('admin.products-v2.ficha._header')
    </x-slot:header>

    <div class="sapf" id="sapFichaRoot" data-mode="{{ $mode }}" @if($pid) data-sap-product-id="{{ $pid }}" @endif>
        {{-- Avisos: error de guardado, conflicto (409), éxito. Los llena products-ficha.js. --}}
        <div class="sapf-banner" id="sapfBanner" hidden role="alert"></div>
        @include('admin.products-v2.ficha._lock')
        {{-- Las pestañas van en el encabezado de objeto (_header), como en el diseño. --}}

        <form id="sapFichaForm" class="sapf-form {{ $isView ? 'sapf-is-view' : '' }}" novalidate enctype="multipart/form-data"
              data-save-url="{{ $saveUrl }}" onsubmit="return false">
            @csrf
            @unless ($isCreate)
                <input type="hidden" name="_method" value="PUT">
                <input type="hidden" name="expected_updated_at" value="{{ $config['updatedAt'] }}">
            @endunless
            <input type="hidden" name="additional_categories_present" value="1">

            @include('admin.products-v2.ficha._tab_informacion')
            @include('admin.products-v2.ficha._tab_imagenes')
            @include('admin.products-v2.ficha._tab_precio')
            @include('admin.products-v2.ficha._tab_organizacion')
            @include('admin.products-v2.ficha._tab_especificaciones')
            @include('admin.products-v2.ficha._tab_bloques')
            @include('admin.products-v2.ficha._tab_borrador')
        </form>

    </div>
</x-sap.page>

@includeIf('admin.products-v2.partials.history-panel')
@includeIf('admin.products-v2.partials.delete-dialog')

<script>window.SAP_FICHA_CONFIG = @json($config);</script>
@unless ($isCreate)
    @if ($canEdit)
        {{-- Bloques: reutiliza el JS de la vista clásica (guarda solo, por AJAX). --}}
        @include('admin.products.edit_product._blocks_scripts')
    @endif
@endunless
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/products-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/products-ficha.js')) }}"></script>
    {{-- Eliminar (a la papelera) usa el diálogo incluido arriba; sin este script la acción no abría nada. --}}
    @if ($product ?? null)
        <script src="{{ asset('js/admin/sap/products-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/products-delete.js')) }}"></script>
    @endif
@endpush
