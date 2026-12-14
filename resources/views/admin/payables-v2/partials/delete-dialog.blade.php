{{--
    Cuentas por pagar v2 · Diálogo Eliminar (diseño M.eliminar: «Cancelar cuenta por pagar» o «Eliminar definitivamente»).
    Lo incluyen el listado y la ficha; lo pinta payables-delete.js:
    window.SAP.payablesDelete.open({ ids: [..], onDone: function (res) {} })  →  res = {deleted: [ids], cancelled: [ids]}
    Aislado a propósito: se reemplaza por el diálogo compartido SAP.deleteDialog cuando se integre.
--}}
@php
    $pdUser = auth()->user();
@endphp
<div hidden data-payables-delete
     data-url-deps="{{ route('admin.payables-v2.delete.dependencies') }}"
     data-url-destroy="{{ route('admin.payables-v2.delete.destroy') }}"
     data-url-cancel="{{ route('admin.payables-v2.bulk.cancel') }}"
     data-can-edit="{{ $pdUser && $pdUser->hasPermission('payables', 'edit') ? '1' : '0' }}"
     data-can-delete="{{ $pdUser && $pdUser->hasPermission('payables', 'delete') ? '1' : '0' }}"></div>

@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-delete.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-delete.css')) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('js/admin/sap/payables-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/payables-delete.js')) }}"></script>
    @endpush
@endonce
