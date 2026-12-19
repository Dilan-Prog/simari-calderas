{{--
    Almacenes v2 · Diálogo Eliminar (Logistica-inventory--warehouses.dc.html, M.eliminar = {modo:'definitivo',
    alternativa:'Desactivar en su lugar', confirmarCon:'name'}). Lo incluyen el listado y la ficha; lo pinta
    warehouses-delete.js:  window.WarehousesDelete.open({ ids: [..], onDone: function (res) {} })
--}}
@php
    $wdUser = auth()->user();
    $wdBase = rtrim(route('admin.warehouses-v2.index'), '/');
@endphp
<div hidden data-warehouses-delete
     data-url-deps="{{ $wdBase }}/__ID__/dependencias"
     data-url-destroy="{{ $wdBase }}/__ID__"
     data-url-bulk="{{ route('admin.warehouses-v2.bulk') }}"
     data-can-edit="{{ $wdUser && $wdUser->hasPermission('inventory', 'edit') ? '1' : '0' }}"
     data-can-delete="{{ $wdUser && $wdUser->hasPermission('inventory', 'delete') ? '1' : '0' }}"></div>

@once
    @push('scripts')
        <script src="{{ asset('js/admin/sap/warehouses-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/warehouses-delete.js')) }}"></script>
    @endpush
@endonce
