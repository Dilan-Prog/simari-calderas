{{--
    Pagos v2 · Eliminar (diálogo compartido SAP.deleteDialog de sap-finance.js). Lo incluyen el listado y la ficha; lo
    abre payments-delete.js: window.SAP.paymentsDelete.open({ ids: [..], onDone: function (res) {} })
    → res = {deleted: [ids], cancelled: [ids]}. Modo «cancelar» del diseño: los pagos con aplicaciones se cancelan.
--}}
@php
    $pdUser = auth()->user();
@endphp
<div hidden data-payments-delete
     data-url-deps="{{ route('admin.payments-v2.delete.dependencies') }}"
     data-url-destroy="{{ route('admin.payments-v2.delete.destroy') }}"
     data-can-delete="{{ $pdUser && $pdUser->hasPermission('payments', 'delete') ? '1' : '0' }}"></div>
