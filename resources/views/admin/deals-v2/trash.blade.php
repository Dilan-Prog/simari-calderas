@extends('admin.layouts.master')

@section('title', 'Negocios · Papelera')

@php
    /*
     * Negocios v2 — Papelera. Misma rejilla compacta que la Papelera de Productos v2 (el diseño de
     * Negocios no tiene pantalla propia de papelera). Restaurar (uno, varios o todos) y «Eliminar
     * definitivamente» (revisa «Dónde se usa» y pide escribir el folio). Los {{ $days }} días son
     * informativos: no hay purga automática. Contrato: contratos-negocios-pipelines-sap.md (DEL).
     */
    $R = \Illuminate\Support\Facades\Route::class;
    $indexUrl = $R::has('admin.deals-v2.index') ? route('admin.deals-v2.index') : route('admin.deals.index');
    $actions = [
        ['id' => 'trash', 'label' => 'Papelera', 'icon' => 'trash', 'group' => 0, 'enabled' => false, 'active' => true, 'pressed' => true, 'badge' => (string) $trashCount, 'tooltip' => 'Estás en la papelera'],
        ['id' => 'restore-all', 'label' => 'Restaurar todo', 'icon' => 'undo', 'group' => 1, 'permission' => ['deals', 'edit'], 'tooltip' => 'Restaurar todos los negocios de la papelera'],
        ['id' => 'restore', 'label' => 'Restaurar', 'icon' => 'undo', 'group' => 1, 'enabled' => 'any', 'permission' => ['deals', 'edit'], 'tooltip' => 'Restaurar las filas marcadas'],
        ['id' => 'purge', 'label' => 'Eliminar definitivamente', 'icon' => 'delete', 'danger' => true, 'group' => 1, 'enabled' => 'any', 'permission' => ['deals', 'delete'], 'tooltip' => 'Borrar para siempre las filas marcadas'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 2, 'shortcut' => 'Ctrl+F', 'iconOnly' => true],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 2, 'shortcut' => 'F5', 'iconOnly' => true],
    ];
@endphp

@section('content')
<x-sap.page
    title="Papelera de negocios"
    :breadcrumb="[
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Negocios', 'url' => $indexUrl],
        ['label' => 'Papelera', 'url' => null],
    ]"
    :actions="$actions"
    module="Ventas y CRM › Negocios"
    :back="$indexUrl"
    :classic-url="route('admin.deals.index')">

    <div class="dvt" data-deals-trash
         data-data-url="{{ route('admin.deals-v2.trash.data') }}"
         data-restore-url="{{ route('admin.deals-v2.trash.restore') }}"
         data-purge-url="{{ route('admin.deals-v2.trash.purge') }}"
         data-dependencies-url="{{ route('admin.deals-v2.dependencies') }}"
         data-days="{{ $days }}"
         data-can-restore="{{ $canRestore ? '1' : '0' }}"
         data-can-purge="{{ $canPurge ? '1' : '0' }}">

        <section class="dvt-card" aria-label="Papelera de negocios">
            <div class="dvt-head">
                <h2>Papelera de negocios</h2>
                <span>Lo eliminado se guarda aquí con sus cotizaciones, tareas e historial. «Restaurar» lo regresa a Negocios tal como estaba; «Eliminar definitivamente» lo borra para siempre.</span>
            </div>
            <div class="dvt-find" data-find hidden>
                <x-sap.icon name="search" />
                <input type="search" data-search placeholder="Buscar folio, nombre o cliente…" aria-label="Buscar en la papelera" autocomplete="off">
            </div>
            <p class="dvt-empty" data-empty hidden>La papelera está vacía.</p>
            <div class="dvt-wrap" data-wrap>
                <table class="dvt-grid" role="grid" aria-label="Negocios en la papelera">
                    <thead>
                    <tr>
                        <th scope="col" class="dvt-rn"><span class="dvt-sr">Fila</span></th>
                        <th scope="col" style="width:118px">Folio</th>
                        <th scope="col">Nombre</th>
                        <th scope="col" style="width:180px">Cliente</th>
                        <th scope="col" class="dvt-num" style="width:120px">Monto</th>
                        <th scope="col" style="width:128px">Eliminado</th>
                        <th scope="col" style="width:96px">Por</th>
                        <th scope="col" style="width:110px">Días restantes</th>
                        <th scope="col" class="dvt-acts-h" style="width:268px">Acciones</th>
                    </tr>
                    </thead>
                    <tbody data-rows></tbody>
                </table>
            </div>
            <div class="dvt-foot" role="status" data-foot>Cargando…</div>
        </section>
    </div>

    @include('admin.deals-v2.partials.delete-dialog')
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/deals-trash.js') }}?v={{ @filemtime(public_path('js/admin/sap/deals-trash.js')) }}"></script>
@endpush
