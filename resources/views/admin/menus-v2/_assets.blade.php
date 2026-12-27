@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/menus-v2.css') }}?v={{ @filemtime(public_path('css/admin/menus-v2.css')) }}">
@endpush
@push('scripts')
    <script defer src="{{ asset('js/admin/menus-v2/ficha.js') }}?v={{ @filemtime(public_path('js/admin/menus-v2/ficha.js')) }}"></script>
@endpush
