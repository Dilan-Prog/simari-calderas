@extends('admin.layouts.master')

@section('title', 'Conteos físicos · Vista general')


@php
    /*
     * Conteos físicos v2 — Vista general, portada de Logistica-stock-counts.dc.html (pantalla listado): indicadores
     * (M.kpis), filtros Buscar / Estado / Almacén (lupa F4), variantes (M.variants), lote (M.bulk: Exportar
     * diferencias, Eliminar) y menú de fila según el estado (M.rowMenu). El diseño no tiene Editar ni Importar.
     */
    $u = $config['urls'];
    $actions = [
        ['id' => 'create', 'label' => 'Crear', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['stock-counts', 'create'], 'href' => $u['create'], 'tooltip' => 'Nuevo conteo físico'],
        ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
        ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['stock-counts', 'delete'], 'tooltip' => 'Eliminar: solo conteos abiertos o en conteo (pide confirmación)'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por folio'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
        ['id' => 'export', 'label' => 'Exportar', 'icon' => 'export', 'group' => 5, 'shortcut' => 'Ctrl+Shift+E', 'tooltip' => 'Exportar diferencias (CSV) de las filas elegidas; sin selección, la hoja a Excel'],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
    ];
@endphp

@section('content')
<x-sap.page :f4-selects="true"
    title="Conteos físicos"
    :breadcrumb="[
        ['label' => 'Logística', 'url' => null],
        ['label' => 'Conteos físicos', 'url' => null],
    ]"
    :actions="$actions"
    module="Logística › Conteos físicos"
    find-scope="filas de la hoja"
    :classic-url="route('admin.stock-counts.index')"
    :status="session('success') ?: session('error')" :status-tone="session('error') ? 'bad' : 'ok'">
    <p class="sdl-sub">Conteo físico por almacén: se captura lo contado, se cierra y se generan los ajustes de inventario.</p>
    @include('admin.logistica-v2._list', ['listTitle' => 'Conteos físicos'])
</x-sap.page>
@endsection

@include('admin.logistica-v2._list-assets')
