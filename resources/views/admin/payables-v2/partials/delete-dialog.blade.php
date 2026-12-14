{{--
    Cuentas por pagar v2 · Eliminar definitivamente (diálogo compartido SAP.deleteDialog de sap-finance.js).
    Lo incluyen el listado y la ficha; lo abre payables-delete.js:
    window.SAP.payablesDelete.open({ ids: [..], onDone: function (res) {} })  →  res = {deleted: [ids], cancelled: []}
    «Cancelar cuenta por pagar» es una acción aparte (ficha: «Cancelar documento»; listado: «Cancelar» del lote).
--}}
@php
    $pdUser = auth()->user();
@endphp
<div hidden data-payables-delete
     data-url-deps="{{ route('admin.payables-v2.delete.dependencies') }}"
     data-url-destroy="{{ route('admin.payables-v2.delete.destroy') }}"
     data-can-delete="{{ $pdUser && $pdUser->hasPermission('payables', 'delete') ? '1' : '0' }}"></div>

@once
    @push('scripts')
        <script src="{{ asset('js/admin/sap/payables-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/payables-delete.js')) }}"></script>
    @endpush
@endonce
