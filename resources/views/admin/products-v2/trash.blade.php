@extends('admin.layouts.master')

@section('title', 'Productos · Papelera')

@php
    /*
     * Productos v2 — Papelera (fase 6). Restaurar (uno, varios o todos) y «Eliminar definitivamente»
     * (pide escribir el SKU). Lo que lleva más de {{ $days }} días lo borra products:purge-trash.
     * Contrato: side-session-notes/contratos-fase6-navegacion.md (TRASH).
     */
    $actions = [
        ['id' => 'restore', 'label' => 'Restaurar', 'icon' => 'undo', 'primary' => true, 'group' => 0, 'enabled' => 'any', 'permission' => ['products', 'edit'], 'tooltip' => 'Restaurar al catálogo (elige una o varias filas)'],
        ['id' => 'restore-all', 'label' => 'Restaurar todos', 'icon' => 'undo', 'group' => 0, 'permission' => ['products', 'edit'], 'tooltip' => 'Restaurar todos los productos de la papelera'],
        ['id' => 'purge', 'label' => 'Eliminar definitivamente', 'icon' => 'delete', 'danger' => true, 'group' => 1, 'enabled' => 'any', 'permission' => ['products', 'delete'], 'tooltip' => 'Borrar para siempre (elige una o varias filas)'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 2, 'shortcut' => 'Ctrl+F'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 2, 'shortcut' => 'F5'],
    ];
@endphp

@section('content')
<x-sap.page
    title="Papelera de productos"
    :breadcrumb="[
        ['label' => 'Ecommerce', 'url' => null],
        ['label' => 'Productos', 'url' => route('admin.products-v2.index')],
        ['label' => 'Papelera', 'url' => null],
    ]"
    :actions="$actions"
    module="Ecommerce › Productos"
    :back="route('admin.products-v2.index')"
    :classic-url="route('admin.products.index')">

    <div class="ptr" data-products-trash
         data-data-url="{{ route('admin.products-v2.trash.data') }}"
         data-restore-url="{{ route('admin.products-v2.trash.restore') }}"
         data-purge-url="{{ route('admin.products-v2.trash.purge') }}"
         data-history-url="{{ route('admin.products-v2.history', ['id' => 999999999]) }}"
         data-days="{{ $days }}"
         data-can-restore="{{ $canRestore ? '1' : '0' }}"
         data-can-purge="{{ $canPurge ? '1' : '0' }}">

        <div class="ptr-bar">
            <label class="ptr-search">
                <x-sap.icon name="search" />
                <input type="search" data-search placeholder="Buscar SKU o nombre…" aria-label="Buscar en la papelera" autocomplete="off">
            </label>
            <span class="ptr-bar__spacer"></span>
            <span class="ptr-info">Se borran solos a los {{ $days }} días. «Eliminar definitivamente» pide escribir el SKU.</span>
        </div>

        <div class="ptr-grid">
            <table class="sap-table" role="grid" aria-label="Productos en la papelera">
                <thead>
                <tr>
                    <th style="width:32px"><input type="checkbox" data-check-all aria-label="Elegir todos"></th>
                    <th style="width:48px">Fila</th>
                    <th style="width:140px">SKU</th>
                    <th>Texto breve de producto</th>
                    <th style="width:150px">Eliminado</th>
                    <th style="width:160px">Por</th>
                    <th style="width:110px">Se borra solo</th>
                    <th style="width:250px">Acciones</th>
                </tr>
                </thead>
                <tbody data-rows>
                <tr><td colspan="8" class="ptr-empty">Cargando…</td></tr>
                </tbody>
            </table>
        </div>
        <div class="ptr-foot" data-foot></div>
    </div>
</x-sap.page>
@endsection

@push('styles')
    <style>
        .ptr { display: flex; flex-direction: column; gap: 10px; padding: 12px 16px; }
        .ptr-bar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .ptr-bar__spacer { flex: 1; }
        .ptr-search { display: inline-flex; align-items: center; gap: 6px; height: 32px; padding: 0 10px; border: 1px solid var(--sap-border, #d9dde2); border-radius: var(--sap-radius, 6px); background: #fff; min-width: 280px; }
        .ptr-search input { border: 0; outline: 0; flex: 1; font: inherit; font-size: 13px; background: transparent; }
        .ptr-search svg { width: 14px; height: 14px; color: var(--sap-text-muted, #5b6672); }
        .ptr-info { font-size: 12px; color: var(--sap-text-muted, #5b6672); }
        .ptr-grid { border: 1px solid var(--sap-border, #d9dde2); border-radius: var(--sap-radius, 6px); overflow: auto; background: #fff; max-height: calc(100vh - 260px); }
        .ptr-grid .sap-table tbody tr { cursor: default; }
        .ptr-grid .sap-table tbody tr.is-selected td { background: var(--sap-accent-soft, #fff1e6); }
        .ptr-grid .sap-table td.ptr-num { color: var(--sap-text-muted, #5b6672); text-align: right; }
        .ptr-sku { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; }
        .ptr-left--soon { color: var(--sap-bad, #b91c1c); font-weight: 600; }
        .ptr-acts { display: flex; gap: 6px; }
        .ptr-acts .sap-btn { height: 26px; padding: 0 8px; font-size: 12px; }
        .ptr-empty { text-align: center; padding: 28px 8px !important; color: var(--sap-text-muted, #5b6672); }
        .ptr-foot { font-size: 12px; color: var(--sap-text-muted, #5b6672); }
        .ptr-name a { color: inherit; text-decoration: none; }
        .ptr-name a:hover { text-decoration: underline; }
    </style>
@endpush

@push('scripts')
    <script src="{{ asset('js/admin/sap/products-trash.js') }}?v={{ @filemtime(public_path('js/admin/sap/products-trash.js')) }}"></script>
@endpush
