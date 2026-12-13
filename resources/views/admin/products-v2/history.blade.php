@extends('admin.layouts.master')
@section('title')
    Historial · {{ $product->sku }} · {{ $product->name }}
@endsection
@section('content')
@php
    $fichaUrl = \Illuminate\Support\Facades\Route::has('admin.products-v2.show') ? route('admin.products-v2.show', $product->id) : null;
    $listUrl = \Illuminate\Support\Facades\Route::has('admin.products-v2.index') ? route('admin.products-v2.index') : route('admin.products.index');
    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 0, 'href' => $fichaUrl ?: $listUrl],
        ['id' => 'view', 'label' => 'Ver ficha', 'icon' => 'view', 'shortcut' => 'Ctrl+Shift+V', 'group' => 1, 'href' => $fichaUrl, 'enabled' => (bool) $fichaUrl],
        ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'shortcut' => 'Ctrl+E', 'group' => 1, 'href' => $fichaUrl ? $fichaUrl . '?modo=editar' : null, 'enabled' => (bool) $fichaUrl, 'permission' => ['products', 'edit']],
        ['id' => 'history', 'label' => 'Historial de cambios', 'icon' => 'history', 'shortcut' => 'Ctrl+Shift+H', 'group' => 2, 'enabled' => false, 'tooltip' => 'Estás en el historial'],
        ['id' => 'export-csv', 'label' => 'Exportar CSV', 'icon' => 'export', 'group' => 3, 'href' => route('admin.products-v2.history.csv', $product->id)],
    ];
    $breadcrumb = [
        ['label' => 'Ecommerce', 'url' => null],
        ['label' => 'Productos', 'url' => $listUrl],
        ['label' => $product->sku, 'url' => $fichaUrl],
        ['label' => 'Historial de cambios', 'url' => null],
    ];
@endphp
<x-sap.page title="Historial de cambios" :breadcrumb="$breadcrumb" :actions="$actions" module="Ecommerce › Productos" :back="$fichaUrl ?: $listUrl">
    <x-slot name="header">
        <div class="sap-hist-objhead" data-sap-product-id="{{ $product->id }}">
            @if ($product->cover_image_url)
                <img class="sap-hist-objhead__img" src="{{ $product->cover_image_url }}" alt="">
            @endif
            <div>
                <div class="sap-hist-objhead__name">{{ $product->name }}
                    <span class="sap-hist-objhead__chip {{ $product->is_active ? 'is-ok' : '' }}">{{ $product->is_active ? 'Activo' : 'Borrador · inactivo' }}</span>
                </div>
                <div class="sap-hist-objhead__meta">
                    <span><b>SKU</b> {{ $product->sku }}</span>
                    <span><b>Marca</b> {{ $product->brand?->name ?? 'Sin elegir' }}</span>
                    <span><b>Categoría</b> {{ $product->category?->name ?? 'Sin elegir' }}</span>
                </div>
            </div>
        </div>
    </x-slot>

    <div class="sap-hist-pagewrap" data-sap-history-page="{{ $product->id }}" @if($fichaUrl) data-ficha-url="{{ $fichaUrl }}" @endif></div>

    @include('admin.products-v2.partials.history-panel')
</x-sap.page>
@endsection
