@extends('admin.layouts.master')
@section('title')
    Historial · {{ $product->sku }} · {{ $product->name }}
@endsection
@section('content')
@php
    /*
     * Historial de cambios de un producto — port literal de ProductoHistorial.dc.html:
     * barra de acciones (Atrás · Ver ficha · Editar · Historial de cambios · Exportar CSV · Ver en Auditoría),
     * encabezado del producto con resumen, pestañas de la Ficha como filtro y, abajo, la lista de cambios
     * (izquierda) con el detalle del cambio (derecha). La lista, el resumen y las pestañas los pinta
     * public/js/admin/sap/products-history.js.
     */
    $fichaUrl = \Illuminate\Support\Facades\Route::has('admin.products-v2.show') ? route('admin.products-v2.show', $product->id) : null;
    $listUrl = \Illuminate\Support\Facades\Route::has('admin.products-v2.index') ? route('admin.products-v2.index') : route('admin.products.index');
    $histUser = auth()->user();
    $auditUrl = $histUser && \Illuminate\Support\Facades\Route::has('admin.audit.index') && $histUser->hasPermission('audit', 'view')
        ? route('admin.audit.index', ['entity_type' => 'product']) : null;
    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'F3', 'group' => 0, 'href' => $fichaUrl ?: $listUrl, 'iconOnly' => true, 'tooltip' => 'Atrás: regresa a la Ficha'],
        ['id' => 'view', 'label' => 'Ver ficha', 'icon' => 'view', 'shortcut' => 'Ctrl+Shift+V', 'group' => 1, 'href' => $fichaUrl, 'enabled' => (bool) $fichaUrl],
        ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'shortcut' => 'Ctrl+E', 'group' => 1, 'href' => $fichaUrl ? $fichaUrl . '?modo=editar' : null, 'enabled' => (bool) $fichaUrl, 'permission' => ['products', 'edit']],
        ['id' => 'history', 'label' => 'Historial de cambios', 'icon' => 'history', 'shortcut' => 'Ctrl+Shift+H', 'group' => 2, 'enabled' => false, 'active' => true, 'pressed' => true, 'tooltip' => 'Estás en el historial'],
        ['id' => 'export-csv', 'label' => 'Exportar CSV', 'icon' => 'export', 'group' => 3, 'href' => route('admin.products-v2.history.csv', $product->id)],
    ];
    if ($auditUrl) {
        $actions[] = ['id' => 'audit', 'label' => 'Ver en Auditoría', 'icon' => 'flow', 'group' => 3, 'href' => $auditUrl, 'tooltip' => 'Ver en Auditoría: la bitácora global (system_logs)'];
    }
    $breadcrumb = [
        ['label' => 'Ecommerce', 'url' => null],
        ['label' => 'Productos', 'url' => $listUrl],
        ['label' => $product->sku, 'url' => $fichaUrl],
        ['label' => 'Historial de cambios', 'url' => null],
    ];

    $histMt = null;
    try {
        if (\Illuminate\Support\Facades\Schema::hasTable('material_types') && $product->material_type_id) {
            $histMt = $product->materialType;
        }
    } catch (\Throwable $e) {
        $histMt = null;
    }
    $histSupplier = null;
    try {
        $histSupplier = $product->suppliers()->wherePivot('is_primary', true)->first();
    } catch (\Throwable $e) {
        $histSupplier = null;
    }
    $histAvail = ['available' => 'Disponible', 'on_order' => 'Sobre pedido', 'out_of_stock' => 'Agotado', 'discontinued' => 'Descontinuado'][$product->availability] ?? null;
    $histCat = $product->category;
    $histCatPath = $histCat ? (($histCat->parent_id && $histCat->parent ? $histCat->parent->name . ' › ' : '') . $histCat->name) : null;
@endphp
<x-sap.page :f4-selects="true" :sap-dates="true" title="Historial de cambios" :breadcrumb="$breadcrumb" :actions="$actions" module="Ecommerce › Productos" :back="$fichaUrl ?: $listUrl">
    <section class="ph-head" aria-label="Encabezado del producto" data-sap-product-id="{{ $product->id }}">
        <div class="ph-head__top">
            <a class="ph-cover" href="{{ $fichaUrl ?: '#' }}" aria-label="Portada{{ $product->cover_image_url ? '' : ': sin imagen' }}. Abrir la ficha">
                @if ($product->cover_image_url)
                    <img src="{{ $product->cover_image_url }}" alt="">
                @else
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM21 15l-3.09-3.09a2 2 0 0 0-2.82 0L6 21"></path></svg>
                    <span>Portada</span>
                @endif
            </a>
            <div class="ph-head__main">
                <div class="ph-head__title">
                    <h1>{{ $product->name }}</h1>
                    <span class="ph-pill {{ $product->is_active ? 'ph-pill--ok' : 'ph-pill--off' }}"><span></span>{{ $histAvail ? $histAvail . ' · ' : '' }}{{ $product->trashed() ? 'en la papelera' : ($product->is_active ? 'activo' : 'inactivo') }}</span>
                    <span class="ph-pill ph-pill--hist"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2"></path></svg>Historial de cambios</span>
                </div>
                <div class="ph-head__meta">
                    @if ($histMt)<span>Tipo <b>{{ $histMt->code }} · {{ $histMt->name }}</b></span>@endif
                    <span>SKU <b class="ph-mono">{{ $product->sku }}</b></span>
                    <span>Marca <b>{{ $product->brand?->name ?? 'Sin elegir' }}</b></span>
                    <span>Categoría <b>{{ $histCatPath ?? 'Sin elegir' }}</b></span>
                    @if ($histSupplier)
                        <span class="ph-head__sup" title="Proveedor: {{ $histSupplier->company_name }}{{ $histSupplier->pivot->sku ? ' · SKU del proveedor ' . $histSupplier->pivot->sku : '' }}">Proveedor <b>{{ $histSupplier->company_name }}</b>@if ($histSupplier->pivot->sku) <span class="ph-mono ph-mono--sm">{{ $histSupplier->pivot->sku }}</span>@endif</span>
                    @endif
                </div>
            </div>
            <div class="ph-sum" aria-label="Resumen del historial" data-h-summary>
                <span class="ph-sum__top"><span>RESUMEN</span><span data-h-last>Cargando…</span></span>
                <span class="ph-sum__count" data-h-count></span>
                <span class="ph-sum__mix" aria-hidden="true" data-h-mix></span>
            </div>
        </div>
        <div class="ph-tabs" role="tablist" aria-label="Filtrar el historial por pestaña de la ficha" data-h-tabs></div>
    </section>

    <div class="sap-hist-pagewrap" data-sap-history-page="{{ $product->id }}" @if($fichaUrl) data-ficha-url="{{ $fichaUrl }}" @endif></div>

    @include('admin.products-v2.partials.history-panel')
</x-sap.page>
@endsection
