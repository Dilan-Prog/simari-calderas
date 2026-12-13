{{--
    Clientes v2 · Diálogo Eliminar (diseño §7, VentasCRM-clients.dc.html «ELIMINAR»). Sin variables obligatorias.
    Lo incluyen el listado y la ficha; el diálogo lo pinta clients-delete.js:
    window.ClientsDelete.open({ ids: [..], onDone: function (res) {} })  →  res = {deleted: [ids], inactivated: [ids]}
--}}
@php
    $cdUser = auth()->user();
@endphp
<div hidden data-clients-delete
     data-url-deps="{{ route('admin.clients-v2.delete.dependencies') }}"
     data-url-inactivate="{{ route('admin.clients-v2.delete.inactivate') }}"
     data-url-reactivate="{{ route('admin.clients-v2.delete.reactivate') }}"
     data-url-destroy="{{ route('admin.clients-v2.delete.destroy') }}"
     data-can-edit="{{ $cdUser && $cdUser->hasPermission('clients', 'edit') ? '1' : '0' }}"
     data-can-delete="{{ $cdUser && $cdUser->hasPermission('clients', 'delete') ? '1' : '0' }}"></div>

@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/admin/sap/clients-delete.css') }}?v={{ @filemtime(public_path('css/admin/sap/clients-delete.css')) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('js/admin/sap/clients-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/clients-delete.js')) }}"></script>
    @endpush
@endonce
