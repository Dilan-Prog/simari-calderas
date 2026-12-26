{{-- Métodos de Pago v2 · datos del diálogo Eliminar; lo pinta payment-methods-delete.js. --}}
@php
    $wdUser = auth()->user();
    $wdBase = rtrim(route('admin.payment-methods-v2.index'), '/');
@endphp
<div hidden data-payment-methods-delete
     data-url-deps="{{ $wdBase }}/__ID__/dependencias"
     data-url-destroy="{{ $wdBase }}/__ID__"
     data-url-bulk="{{ route('admin.payment-methods-v2.bulk') }}"
     data-can-edit="{{ $wdUser && $wdUser->hasPermission('payment-methods', 'edit') ? '1' : '0' }}"
     data-can-delete="{{ $wdUser && $wdUser->hasPermission('payment-methods', 'delete') ? '1' : '0' }}"></div>

@once
    @push('scripts')
        <script src="{{ asset('js/admin/sap/payment-methods-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/payment-methods-delete.js')) }}"></script>
    @endpush
@endonce
