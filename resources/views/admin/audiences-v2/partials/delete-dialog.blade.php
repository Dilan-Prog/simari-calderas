{{--
    Audiencias v2 · Diálogo Eliminar (Comunicacion-audiences.dc.html, M.eliminar = {modo:'definitivo', confirmarCon:'name'}).
    Lo incluyen el listado y la ficha; lo pinta audiences-delete.js:
        window.AudiencesDelete.open({ ids: [..], onDone: function (res) {} })   res = {deleted: [ids]}
--}}
@php
    $adUser = auth()->user();
@endphp
<div hidden data-audiences-delete
     data-url-check="{{ route('admin.audiences-v2.delete.check') }}"
     data-url-apply="{{ route('admin.audiences-v2.delete.apply') }}"
     data-can-edit="{{ $adUser && $adUser->hasPermission('audiences', 'delete') ? '1' : '0' }}"></div>

@once
    @push('scripts')
        <script src="{{ asset('js/admin/sap/audiences-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/audiences-delete.js')) }}"></script>
    @endpush
@endonce
