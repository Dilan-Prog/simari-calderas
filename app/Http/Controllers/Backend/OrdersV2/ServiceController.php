<?php

namespace App\Http\Controllers\Backend\OrdersV2;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Services\SalesOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Pedidos v2 · «Generar servicio» (POST /pedidos-v2/{order}/servicio).
 *
 * Crea la orden de servicio con el módulo de Servicios técnicos (SalesOrderService::generateService →
 * TechnicalServiceService::store + syncTechnicians), ligada al pedido (flujo de documentos), a la cotización de
 * origen (from_quote_id) y al cliente. Si el pedido ya tiene servicio no se duplica: responde 200 con
 * created:false y el servicio existente. Respuesta: {ok, created, message, service:{id, number, status, href}, redirect}
 * (201 al crearlo) · 422 {message, errors}.
 */
class ServiceController extends Controller
{
    public function __construct(private SalesOrderService $orders)
    {
    }

    public function store(Request $request, SalesOrder $order): JsonResponse
    {
        $data = $request->validate([
            'service_type_id' => ['nullable', 'integer', 'exists:service_types,id'],
        ]);

        [$service, $created] = $this->orders->generateService($order, array_filter($data));

        $href = Route::has('admin.technical-services.show') ? route('admin.technical-services.show', $service->id) : null;
        $next = $created && Route::has('admin.technical-services.step') ? route('admin.technical-services.step', [$service->id, 1]) : $href;

        return response()->json([
            'ok' => true,
            'created' => $created,
            'message' => $created
                ? "Servicio técnico {$service->service_number} generado desde la requisición {$order->order_number}."
                : "La requisición {$order->order_number} ya tiene el servicio técnico {$service->service_number}.",
            'service' => [
                'id' => $service->id,
                'number' => $service->service_number,
                'status' => $service->status,
                'status_label' => $service->status_label,
                'href' => $href,
                'continue' => $next,
            ],
            'redirect' => route('admin.orders-v2.show', ['order' => $order->id, 'tab' => 'servicio']),
        ], $created ? 201 : 200);
    }
}
