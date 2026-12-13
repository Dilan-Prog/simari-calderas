{{--
    Respuestas rápidas v2 · Diálogo Eliminar (VentasCRM-leads-inbox--respuestas-rapidas.dc.html, M.eliminar =
    {modo:'definitivo', alternativa:'Desactivar (desmarcar «Activa»): se oculta del compositor sin perderla'}).
    Lo incluyen el listado y la ficha; lo pinta leads-replies-delete.js:
        window.LeadsRepliesDelete.open({ ids: [..], onDone: function (res) {} })
    res = {deleted: [ids], deactivated: [ids], reactivated?: [ids]}
--}}
@php
    $rdUser = auth()->user();
@endphp
<div hidden data-replies-delete
     data-url-check="{{ route('admin.leads-v2.quick-replies.delete.check') }}"
     data-url-apply="{{ route('admin.leads-v2.quick-replies.delete.apply') }}"
     data-url-bulk="{{ route('admin.leads-v2.quick-replies.bulk') }}"
     data-can-edit="{{ $rdUser && $rdUser->hasPermission('leads-inbox', 'edit') ? '1' : '0' }}"></div>

@once
    @push('scripts')
        <script src="{{ asset('js/admin/sap/leads-replies-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/leads-replies-delete.js')) }}"></script>
    @endpush
@endonce
