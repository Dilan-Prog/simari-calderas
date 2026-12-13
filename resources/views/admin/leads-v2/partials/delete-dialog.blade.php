{{--
    Bandeja de leads v2 · Diálogo Eliminar (VentasCRM-leads-inbox.dc.html, M.eliminar = {modo:'desactivar',
    alternativa:'Cerrar conversación: …'}). Hoy un lead no se borra: «Eliminar» cierra la conversación y «Deshacer»
    la reabre. Lo incluyen la Vista general, la ficha y el Inbox v2 (agente INBOX: @include este parcial; opcional
    ['inbox' => 'correo'|'entrada'] para los textos del Inbox de correo). El diálogo lo pinta leads-delete.js:
        window.LeadsV2Delete.open([ids], { onDone: function (res) {} })   res = {closed: [ids]} o {reopened: [ids]}
    Trae sus estilos (leads-list.css, clases ld-) y su script una sola vez.
--}}
@php
    $ldUser = auth()->user();
    $ldInbox = in_array($inbox ?? request('inbox'), ['correo', 'entrada'], true) ? ($inbox ?? request('inbox')) : '';
@endphp
<div hidden data-leads-delete
     data-url-check="{{ route('admin.leads-v2.delete.check') }}"
     data-url-apply="{{ route('admin.leads-v2.delete.apply') }}"
     data-url-undo="{{ route('admin.leads-v2.delete.undo') }}"
     data-inbox="{{ $ldInbox }}"
     data-can-edit="{{ $ldUser && $ldUser->hasPermission('leads-inbox', 'edit') ? '1' : '0' }}"></div>

@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/admin/sap/leads-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/leads-list.css')) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('js/admin/sap/leads-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/leads-delete.js')) }}"></script>
    @endpush
@endonce
