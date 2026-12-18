@extends('admin.layouts.master')

{{-- Documentos de inventario · Vista general (Logistica-inventory.dc.html, aprobado 16 dic 2026).
     Índice ALV compacto (x-sap.mini-table): clic selecciona, doble clic abre el documento en Editar. --}}
@php
    use App\Models\InventoryDocument;
    use App\Support\SapDate;

    $indexUrl = route('admin.inventory.docs.index');
    $createUrl = route('admin.inventory.docs.create');
    $breadcrumb = [['label' => 'Logística', 'url' => null], ['label' => 'Gestión de materiales', 'url' => null], ['label' => 'Inventarios', 'url' => $indexUrl]];
    $actions = [
        ['id' => 'create', 'label' => 'Crear documento de inventario', 'icon' => 'plus', 'shortcut' => 'Ctrl+N', 'group' => 1, 'href' => $createUrl,
            'permission' => ['inventory', 'create'], 'tooltip' => 'Acceso: fechas, lugar del inventario y especificaciones; luego se capturan las posiciones'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 5, 'href' => request()->fullUrl(), 'tooltip' => 'Actualizar (F5)'],
    ];

    $table = [
        'id' => 'inv-docs',
        'title' => 'Documentos de inventario',
        'meta' => $docs->count() . ' en total',
        'openLabel' => 'el documento',
        'footTotals' => false,
        'columns' => [
            ['label' => 'NÚMERO'], ['label' => 'FECHA DOCUMENTO', 'type' => 'date'], ['label' => 'RECUENTO PLANIFICADO', 'type' => 'date'],
            ['label' => 'CENTRO'], ['label' => 'ALMACÉN'], ['label' => 'POSICIONES', 'right' => true, 'type' => 'number'],
            ['label' => 'CON DIFERENCIA', 'right' => true, 'type' => 'number'], ['label' => 'REFERENCIA'], ['label' => 'ESTADO'],
        ],
        'rows' => $docs->map(fn (InventoryDocument $d) => [
            'url' => route('admin.inventory.docs.edit', $d),
            'cells' => [
                ['v' => $d->number, 'mono' => true, 'bold' => true],
                ['v' => SapDate::d($d->doc_date), 'sort' => optional($d->doc_date)->format('Y-m-d')],
                ['v' => SapDate::d($d->plan_date), 'sort' => optional($d->plan_date)->format('Y-m-d')],
                ['v' => $d->center],
                ['v' => $d->warehouse?->code ?? '—', 'mono' => false],
                ['v' => (string) $d->items_count, 'n' => $d->items_count],
                ['v' => (string) (int) ($diffs[$d->id] ?? 0), 'n' => (int) ($diffs[$d->id] ?? 0)],
                ['v' => $d->inv_reference ?: '—', 'muted' => ! $d->inv_reference],
                ['v' => InventoryDocument::STATUSES[$d->status][0] ?? $d->status, 'chip' => InventoryDocument::STATUSES[$d->status][1] ?? 'neu'],
            ],
        ])->values()->all(),
        'action' => auth()->user()?->hasPermission('inventory', 'create') ? ['label' => '+ Crear documento', 'url' => $createUrl] : null,
    ];
@endphp

@section('title', 'Inventarios · Documentos de inventario')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-ficha.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/inventory-docs.css') }}?v={{ @filemtime(public_path('css/admin/sap/inventory-docs.css')) }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
@endpush

@section('content')
<x-sap.page :f4-selects="true" :sap-dates="true" title="Documentos de inventario" :breadcrumb="$breadcrumb" :actions="$actions"
            module="Logística › Inventarios" :back="route('admin.inventory.index')" find-scope="documentos de inventario"
            :status="session('success') ?: session('error')" :status-tone="session('error') ? 'bad' : 'ok'">
    <div class="ivd">
        <form class="ivd-filter" method="GET" action="{{ $indexUrl }}" role="search" aria-label="Filtrar documentos">
            <label class="ivd-filter__f">
                <span>Buscar</span>
                <input type="search" name="q" value="{{ $q }}" class="pyf-in" placeholder="Número o referencia" autocomplete="off">
            </label>
            <label class="ivd-filter__f">
                <span>Estado</span>
                <select name="estado" class="pyf-in" data-f4-title="Seleccionar estado">
                    <option value="">Todos los estados</option>
                    @foreach (InventoryDocument::STATUSES as $k => $s)
                        <option value="{{ $k }}" @selected($st === $k)>{{ $s[0] }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="ivd-btn">Ejecutar</button>
            @if ($q !== '' || $st !== '')<a class="ivd-btn ivd-btn--ghost" href="{{ $indexUrl }}" data-sap-nav>Limpiar</a>@endif
        </form>
        <x-sap.mini-table :table="$table" />
    </div>
</x-sap.page>
@endsection
