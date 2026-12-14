{{--
    Pedidos v2 · Ver — acciones hacia otros módulos: Crear envío · Crear recolección · MRP · Generar CxC.
    orders-actions.js inserta los botones en la barra SAP compartida y pide su estado a
    admin.orders-v2.actions (App\Http\Controllers\Backend\OrdersV2\ActionsController).
    Solo necesita el id del pedido ($page['header']['id']).
--}}
@php
    $oaId = $page['header']['id'] ?? null;
@endphp
@if ($oaId && \Illuminate\Support\Facades\Route::has('admin.orders-v2.actions'))
    <script>window.SAP_ORDER_ACTIONS = @json(['state' => route('admin.orders-v2.actions', $oaId)]);</script>
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/admin/sap/orders-actions.css') }}?v={{ @filemtime(public_path('css/admin/sap/orders-actions.css')) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('js/admin/sap/orders-actions.js') }}?v={{ @filemtime(public_path('js/admin/sap/orders-actions.js')) }}"></script>
    @endpush
@endif
