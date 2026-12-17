{{-- Proyecto guardado dentro de la ventana de la ayuda F4 (popup=1): avisa a la página que la abrió. --}}
@extends('admin.layouts.embed')

@section('title', 'Proyecto ' . $verb)

@section('content')
<div style="font-family:'Inter',sans-serif;padding:48px 24px;text-align:center;">
    <h1 style="font-size:18px;margin:0 0 8px;">Proyecto {{ $label }} {{ $verb }}</h1>
    <p style="color:#6B7280;margin:0;">Se guardó correctamente.</p>
</div>
@endsection

@push('scripts')
<script>
(function () {
    if (window.parent && window.parent !== window) {
        window.parent.postMessage({ type: 'sap:record-saved', entity: 'projects', id: {{ (int) $project->id }}, label: @json($label) }, window.location.origin);
    }
})();
</script>
@endpush
