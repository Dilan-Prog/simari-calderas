{{-- Galería v2 · hoja ALV compartida + vista previa a la derecha (la arma gallery-v2.js alrededor de la hoja). --}}
@extends('admin.logistics-v2.list')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/gallery-v2.css') }}?v={{ @filemtime(public_path('css/admin/sap/gallery-v2.css')) }}">
@endpush

@push('scripts')
    <script defer src="{{ asset('js/admin/sap/gallery-v2.js') }}?v={{ @filemtime(public_path('js/admin/sap/gallery-v2.js')) }}"></script>
@endpush
