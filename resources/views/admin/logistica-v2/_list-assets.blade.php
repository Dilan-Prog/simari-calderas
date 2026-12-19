{{-- Estilos y scripts de la hoja compartida de Logística v2 (Traspasos / Conteos). --}}
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-list.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payments.css') }}?v={{ @filemtime(public_path('css/admin/sap/payments.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/stock-docs.css') }}?v={{ @filemtime(public_path('css/admin/sap/stock-docs.css')) }}">
@endpush
@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-grid.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-grid.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/stock-docs-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/stock-docs-delete.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/stock-docs-list.js') }}?v={{ @filemtime(public_path('js/admin/sap/stock-docs-list.js')) }}"></script>
@endpush
