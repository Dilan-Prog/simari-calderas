{{--
    Recorrido guiado de una pantalla SAP. Pone el botón «Recorrido» en el header, a la izquierda de las notificaciones.
    steps: [['sel' => selector CSS | 'col' => título de columna de la hoja, 'title' =>, 'text' =>]]. Sin sel ni col, la
    tarjeta sale al centro. Los pasos cuyo elemento no existe o está oculto (permisos, modo, tipo) se omiten; si está en
    otra pestaña, la abre; show = selector de lo que se ilumina si aparece al abrirla. next: ['label', 'url'] en el último paso sigue el recorrido en otra pantalla (?recorrido=1).
--}}
@props(['steps' => [], 'next' => null])

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-tour.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-tour.css')) }}">
@endpush

@push('sapnav-tools')
    <button type="button" class="sapnav__tour" data-sap-tour aria-haspopup="dialog" aria-label="Recorrido" title="Recorrido: te explica esta pantalla paso a paso">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM16.24 7.76l-2.12 6.36-6.36 2.12 2.12-6.36z"/></svg>
        <span class="sapnav__tour-l">Recorrido</span>
    </button>
@endpush

@push('scripts')
    <script type="application/json" id="sapTourData">@json(['steps' => array_values(array_filter($steps)), 'next' => $next], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
    <script src="{{ asset('js/admin/sap/sap-tour.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-tour.js')) }}"></script>
@endpush
