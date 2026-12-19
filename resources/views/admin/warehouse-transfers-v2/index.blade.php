@extends('admin.layouts.master')

@section('title', 'Traspasos de almacén · Vista general')


@php
    /*
     * Traspasos de almacén v2 — Vista general, portada de Logistica-warehouse-transfers.dc.html (pantalla listado):
     * indicadores (M.kpis), filtros Buscar / Estado / Origen / Destino (lupa F4), variantes (M.variants), lote
     * (M.bulk: Enviar, Cancelar traspasos, Eliminar) y menú de fila según el estado (M.rowMenu).
     */
    $u = $config['urls'];
    $actions = [
        ['id' => 'create', 'label' => 'Crear', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['warehouse-transfers', 'create'], 'href' => $u['create'], 'tooltip' => 'Nuevo traspaso entre almacenes'],
        ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
        ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['warehouse-transfers', 'edit'], 'tooltip' => 'Editar: solo traspasos en borrador'],
        ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['warehouse-transfers', 'create'], 'tooltip' => 'Copiar: nuevo borrador con el mismo origen, destino y partidas'],
        ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['warehouse-transfers', 'delete'], 'tooltip' => 'Eliminar: solo traspasos en borrador (pide confirmación)'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por folio'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
    ];
@endphp

@section('content')
<x-sap.page :f4-selects="true"
    title="Traspasos de almacén"
    :breadcrumb="[
        ['label' => 'Logística', 'url' => null],
        ['label' => 'Traspasos de almacén', 'url' => null],
    ]"
    :actions="$actions"
    module="Logística › Traspasos de almacén"
    find-scope="filas de la hoja"
    :classic-url="route('admin.warehouse-transfers.index')"
    :status="session('success') ?: session('error')" :status-tone="session('error') ? 'bad' : 'ok'">
    <p class="sdl-sub">Mover stock entre almacenes: se descuenta del origen al enviar y entra al destino al confirmar la recepción.</p>
    @include('admin.logistica-v2._list', ['listTitle' => 'Traspasos de almacén'])
</x-sap.page>
@endsection

@include('admin.logistica-v2._list-assets')
