{{--
    Productos v2 (vista SAP) — diálogo «Editar en lote».
    Lo incluye el listado v2 (@includeIf). Escucha la acción `bulk-edit` de la barra de acciones,
    trae los valores actuales de los productos elegidos, calcula el valor final por producto
    (Fijar, +%, −%, +$, Agregar/Quitar/Reemplazar…) y guarda con el editor en lote existente.
--}}
@php
    $sapBulkCss = 'css/admin/sap/products-bulk.css';
    $sapBulkJs = 'js/admin/sap/products-bulk.js';
    $sapBulkUnits = [];
    foreach (\App\Support\SapCatalog::stockUnits(true) as $code => $name) {
        $sapBulkUnits[] = [(string) $code, $name];
    }
@endphp
<div id="sapBulkConfig" hidden
     data-values-url="{{ route('admin.products-v2.bulk-values') }}"
     data-save-url="{{ route('admin.products.bulk.save') }}"
     data-categories-url="{{ route('admin.products-v2.bulk-categories') }}"
     data-undo-url="{{ Route::has('admin.products-v2.bulk.undo') ? route('admin.products-v2.bulk.undo') : '' }}"
     data-units="{{ json_encode($sapBulkUnits, JSON_UNESCAPED_UNICODE) }}"
     data-csrf="{{ csrf_token() }}"
     data-can-edit="{{ auth()->user()?->hasPermission('products', 'edit') ? '1' : '0' }}"></div>

@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset($sapBulkCss) }}?v={{ @filemtime(public_path($sapBulkCss)) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset($sapBulkJs) }}?v={{ @filemtime(public_path($sapBulkJs)) }}" defer></script>
    @endpush
@endonce
