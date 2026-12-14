@extends('admin.layouts.master')

@section('title', 'Productos · Papelera')

@php
    /*
     * Productos v2 — Papelera (fase 6). Restaurar (uno, varios o todos) y «Eliminar definitivamente»
     * (pide escribir el SKU). Lo que lleva más de {{ $days }} días lo borra products:purge-trash.
     * Contrato: side-session-notes/contratos-fase6-navegacion.md (TRASH).
     */
    $trashCount = \App\Models\Products::onlyTrashed()->count();
    // Barra de acciones del diseño (ProductoEliminar.dc.html, pantalla «papelera»): Papelera (activa, con
    // contador), Restaurar todo, Actualizar. Se conservan Restaurar / Eliminar definitivamente para las
    // filas marcadas y Buscar (la rejilla del diseño no tiene caja de búsqueda propia).
    $actions = [
        ['id' => 'trash', 'label' => 'Papelera', 'icon' => 'trash', 'group' => 0, 'enabled' => false, 'active' => true, 'pressed' => true, 'badge' => (string) $trashCount, 'tooltip' => 'Estás en la papelera'],
        ['id' => 'restore-all', 'label' => 'Restaurar todo', 'icon' => 'undo', 'group' => 1, 'permission' => ['products', 'edit'], 'tooltip' => 'Restaurar todos los productos de la papelera'],
        ['id' => 'restore', 'label' => 'Restaurar', 'icon' => 'undo', 'group' => 1, 'enabled' => 'any', 'permission' => ['products', 'edit'], 'tooltip' => 'Restaurar las filas marcadas'],
        ['id' => 'purge', 'label' => 'Eliminar definitivamente', 'icon' => 'delete', 'danger' => true, 'group' => 1, 'enabled' => 'any', 'permission' => ['products', 'delete'], 'tooltip' => 'Borrar para siempre las filas marcadas'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 2, 'shortcut' => 'Ctrl+F', 'iconOnly' => true],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 2, 'shortcut' => 'F5', 'iconOnly' => true],
    ];
@endphp

@section('content')
<x-sap.page :f4-selects="true" :sap-dates="true"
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

        <section class="ptr-card" aria-label="Papelera de productos">
            <div class="ptr-head">
                <h2>Papelera de productos</h2>
                <span>Lo eliminado se guarda aquí {{ $days }} días con sus imágenes y documentos. «Restaurar» lo regresa al catálogo con el estatus que tenía; después de {{ $days }} días se borra solo.</span>
            </div>
            <div class="ptr-find" data-find hidden>
                <x-sap.icon name="search" />
                <input type="search" data-search placeholder="Buscar SKU o nombre…" aria-label="Buscar en la papelera" autocomplete="off">
            </div>
            <p class="ptr-empty" data-empty hidden>La papelera está vacía.</p>
            <div class="ptr-wrap" data-wrap>
                <table class="ptr-grid" role="grid" aria-label="Productos en la papelera">
                    <thead>
                    <tr>
                        <th scope="col" class="ptr-rn"><span class="ptr-sr">Fila</span></th>
                        <th scope="col" style="width:104px">SKU</th>
                        <th scope="col">Texto breve de producto</th>
                        <th scope="col" style="width:128px">Eliminado</th>
                        <th scope="col" style="width:96px">Por</th>
                        <th scope="col" style="width:150px">Se borra solo</th>
                        <th scope="col" class="ptr-acts-h" style="width:268px">Acciones</th>
                    </tr>
                    </thead>
                    <tbody data-rows></tbody>
                </table>
            </div>
            <div class="ptr-foot" role="status" data-foot>Cargando…</div>
        </section>
    </div>
</x-sap.page>
@endsection

@push('styles')
    {{-- Valores tomados literalmente de ProductoEliminar.dc.html («PAPELERA · misma rejilla compacta»). --}}
    <style>
        .ptr { padding: 12px 16px; }
        .ptr-card { position: relative; z-index: 1; background: #ffffff; border: 1px solid #e6e8eb; border-radius: 12px; }
        .ptr-head { padding: 7px 14px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; border-bottom: 1px solid #e6e8eb; }
        .ptr-head h2 { margin: 0; font-size: 15px; font-weight: 800; color: #17191c; }
        .ptr-head span { font-size: 12px; color: #6b7280; }
        .ptr-find { display: flex; align-items: center; gap: 6px; padding: 6px 14px; border-bottom: 1px solid #e6e8eb; }
        .ptr-find[hidden], .ptr-empty[hidden], .ptr-wrap[hidden] { display: none !important; }
        .ptr-find svg { width: 14px; height: 14px; color: #6b7280; }
        .ptr-find input { flex: 1; max-width: 360px; height: 28px; box-sizing: border-box; border: 1px solid #d4d7dc; border-radius: 6px; padding: 0 8px; font: 400 12.5px Inter, sans-serif; color: #17191c; }
        .ptr-empty { margin: 0; padding: 28px 18px; font-size: 13px; color: #4b5563; text-align: center; }
        .ptr-wrap { position: relative; overflow-x: auto; max-height: 430px; overflow-y: auto; background: #ffffff; }
        .ptr-grid { table-layout: fixed; width: 100%; min-width: 1080px; border-collapse: separate; border-spacing: 0; font: 400 12px Inter, sans-serif; color: #1f2937; }
        .ptr-grid thead th { position: sticky; top: 0; z-index: 4; height: 24px; padding: 0 7px 0 5px; background: #e4e7eb; border-right: 1px solid #c4c9cf; border-bottom: 1px solid #c4c9cf; text-align: left; font: 600 11.5px Inter, sans-serif; white-space: nowrap; }
        .ptr-grid thead th.ptr-rn { width: 34px; padding: 0; background: #dfe3e8; }
        .ptr-grid thead th.ptr-acts-h { border-right: 0; text-align: right; }
        .ptr-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
        .ptr-grid tbody th { height: 26px; padding: 0; background: #eceff2; border-right: 1px solid #c4c9cf; border-bottom: 1px solid #d4d7dc; font: 500 10.5px Inter, sans-serif; color: #4b5563; font-variant-numeric: tabular-nums; cursor: pointer; user-select: none; }
        .ptr-grid tbody td { height: 26px; padding: 0 5px; background: #ffffff; border-right: 1px solid #e3e6ea; border-bottom: 1px solid #e3e6ea; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ptr-grid tbody td:last-child { border-right: 0; }
        .ptr-grid tbody tr.is-selected th, .ptr-grid tbody tr.is-fresh th { background: #f6c56b; }
        .ptr-grid tbody tr.is-selected td, .ptr-grid tbody tr.is-fresh td { background: #fff4ec; }
        .ptr-sku { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; }
        .ptr-name b { font-weight: 600; color: #17191c; }
        .ptr-name a { color: inherit; text-decoration: none; }
        .ptr-name a:hover b { text-decoration: underline; }
        .ptr-name span { color: #6b7280; }
        .ptr-purge { color: #374151; font-weight: 400; }
        .ptr-purge--soon { color: #b91c1c; font-weight: 700; }
        .ptr-acts { display: flex; justify-content: flex-end; gap: 4px; }
        .ptr-btn { height: 20px; border: 1px solid #c4c9cf; background: #ffffff; color: #374151; border-radius: 4px; font: 600 11.5px Inter, sans-serif; padding: 0 7px; cursor: pointer; display: flex; align-items: center; gap: 4px; }
        .ptr-btn:hover { background: #f8f9fa; }
        .ptr-btn svg { width: 12px; height: 12px; }
        .ptr-btn--red { border-color: #f5c2c2; color: #b91c1c; }
        .ptr-foot { min-height: 30px; padding: 4px 12px; box-sizing: border-box; background: #f3f4f6; border-top: 1px solid #d4d7dc; border-radius: 0 0 12px 12px; display: flex; align-items: center; font-size: 12px; color: #374151; }
        /* Eliminar definitivamente (diálogo del diseño, z 52, arriba 150 px, 480 px) */
        .sap-dialog.ptr-purge-dlg { width: 480px; max-width: calc(100% - 48px); border-radius: 12px; box-shadow: 0 24px 70px rgba(20, 21, 22, .20); overflow: hidden; font-family: Inter, var(--sap-font, sans-serif); }
        .sap-backdrop:has(> .ptr-purge-dlg) { padding-top: 150px; }
        .ptr-purge-dlg .sap-dialog__head { padding: 16px 18px; border-bottom: 1px solid #e6e8eb; }
        .ptr-purge-dlg .sap-dialog__title { margin: 0; font-size: 15px; font-weight: 800; color: #17191c; }
        .ptr-purge-dlg .sap-dialog__x { display: none; }
        .ptr-purge-dlg .sap-dialog__body { padding: 16px 18px; display: flex; flex-direction: column; gap: 12px; }
        .ptr-purge-dlg .sap-dialog__foot { padding: 12px 18px; border-top: 1px solid #e6e8eb; background: #ffffff; border-radius: 0; justify-content: flex-end; gap: 8px; }
        .ptr-purge-dlg .sap-dialog__foot-left { display: none; }
        .ptr-purge-dlg .sap-dialog__foot .sap-btn { height: 36px; border-radius: 8px; padding: 0 14px; }
        .ptr-purge-dlg .sap-dialog__foot .sap-btn--ghost { border: 1px solid #d4d7dc; background: #ffffff; color: #374151; font: 600 13px Inter, sans-serif; }
        .ptr-purge-dlg .ptr-pg-ok { border: 0; background: #b91c1c; color: #ffffff; font: 700 13.5px Inter, sans-serif; cursor: pointer; }
        .ptr-purge-dlg .ptr-pg-ok:disabled { background: #d4d7dc; cursor: not-allowed; }
        .ptr-pg-p { margin: 0; font-size: 13.5px; line-height: 1.5; color: #374151; }
        .ptr-pg-p b { color: #b91c1c; }
        .ptr-pg-l { display: flex; flex-direction: column; gap: 6px; }
        .ptr-pg-l > span:first-child { font-size: 12.5px; font-weight: 600; color: #374151; }
        .ptr-pg-l > span:first-child b { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #17191c; }
        .ptr-pg-in { height: 38px; box-sizing: border-box; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 10px; font: 500 13.5px ui-monospace, SFMono-Regular, Menlo, monospace; color: #17191c; }
        .ptr-pg-in.is-match { border-color: #16a34a; }
        .ptr-pg-h { font-size: 12px; font-weight: 600; color: #4b5563; }
        .ptr-pg-h.is-match { color: #15803d; }
        .ptr-pg-h.is-started { color: #a16207; }
    </style>
@endpush

@push('scripts')
    <script src="{{ asset('js/admin/sap/products-trash.js') }}?v={{ @filemtime(public_path('js/admin/sap/products-trash.js')) }}"></script>
@endpush
