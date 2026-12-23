@extends('admin.layouts.master')

@section('title', 'Inventarios · Documentos de inventario')

{{-- Documentos de inventario · Vista general (Logistica-inventory.dc.html, aprobado 16 dic 2026) en la hoja ALV
     compartida de Logística, la misma del índice de productos. Datos: InventoryDocumentListController. --}}
@php
    $u = $config['urls'];
    $actions = [
        ['id' => 'create', 'label' => 'Crear documento de inventario', 'icon' => 'plus', 'group' => 0, 'shortcut' => 'Ctrl+N', 'href' => $u['create'],
            'permission' => ['inventory', 'create'], 'tooltip' => 'Acceso: fechas, lugar del inventario y especificaciones; luego se capturan las posiciones'],
        ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir el documento (selecciona una fila)'],
        ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['inventory', 'edit'], 'tooltip' => 'Editar el documento; uno contabilizado abre en solo lectura'],
        ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['inventory', 'delete'], 'tooltip' => 'Eliminar: solo documentos sin contabilizar (pide confirmación)'],
        ['id' => 'export', 'label' => 'Exportar', 'icon' => 'export', 'group' => 4, 'tooltip' => 'Exportar la hoja a Excel'],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por número o referencia'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar (F5)'],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
    ];
@endphp

@section('content')
<x-sap.page :f4-selects="true" title="Documentos de inventario"
    :breadcrumb="[['label' => 'Logística', 'url' => null], ['label' => 'Gestión de materiales', 'url' => null], ['label' => 'Inventarios', 'url' => null]]"
    :actions="$actions" module="Logística › Inventarios" :back="route('admin.inventory.index')" find-scope="documentos de inventario"
    :status="session('success') ?: session('error')" :status-tone="session('error') ? 'bad' : 'ok'">
    @include('admin.logistica-v2._list', ['listTitle' => 'Documentos de inventario'])
</x-sap.page>
@endsection

@include('admin.logistica-v2._list-assets')
