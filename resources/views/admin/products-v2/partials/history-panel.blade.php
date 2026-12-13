{{--
    Productos v2 (vista SAP) — panel lateral «Historial de cambios».
    Lo incluyen el listado y la Ficha v2 (@includeIf). Se abre con la acción `history`:
    en el listado usa la fila elegida; en la Ficha, el producto de la página
    (elemento con data-sap-product-id, o window.SAP_FICHA.productId).
--}}
@php
    $sapHistCss = 'css/admin/sap/products-bulk.css';
    $sapHistJs = 'js/admin/sap/products-history.js';
    $sapHistPlaceholder = 999999999;
@endphp
<div id="sapHistoryConfig" hidden
     data-data-url="{{ route('admin.products-v2.history.data', ['id' => $sapHistPlaceholder]) }}"
     data-csv-url="{{ route('admin.products-v2.history.csv', ['id' => $sapHistPlaceholder]) }}"
     data-page-url="{{ route('admin.products-v2.history', ['id' => $sapHistPlaceholder]) }}"
     data-placeholder="{{ $sapHistPlaceholder }}"></div>

@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset($sapHistCss) }}?v={{ @filemtime(public_path($sapHistCss)) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset($sapHistJs) }}?v={{ @filemtime(public_path($sapHistJs)) }}" defer></script>
    @endpush
@endonce
