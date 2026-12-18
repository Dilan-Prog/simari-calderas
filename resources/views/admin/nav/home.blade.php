@extends('admin.layouts.master')

@section('title', 'Inicio')

{{-- Inicio: lienzo vacío pero con el marco SAP completo (18 dic 2026): barra estándar (Guardar, Continuar,
     Atrás F3, Finalizar, Cancelar, Imprimir…), barra de acciones y barra de estado, como cualquier pantalla SAP.
     Se llega con el logo de Equiterm y al entrar al panel (/admin). --}}
@section('content')
<x-sap.page title="Inicio" module="Inicio" :breadcrumb="[['label' => 'Inicio', 'url' => null]]" :actions="[]"
            status="Listo" status-meta="Abre un módulo desde Directorios o con el buscador (Ctrl K)">
    <main class="sapnav-home" aria-label="Inicio"></main>
</x-sap.page>
@endsection
