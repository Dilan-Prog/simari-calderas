<?php

namespace App\Http\Controllers\Backend\OrdersV2;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Services\Orders\OrderPresenter;
use App\Services\SalesOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pedidos v2 — cambio de estado manual: POST {status: pendiente|en_preparacion|cancelado, reason?}.
 * Cancelar exige motivo (sales_orders.cancel_reason). Los estados de entrega se recalculan solos.
 */
class StatusController extends Controller
{
    public function __construct(private SalesOrderService $orders)
    {
    }

    public function update(Request $request, SalesOrder $order): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:' . implode(',', SalesOrderService::MANUAL_STATUSES)],
            'reason' => ['nullable', 'string', 'max:2000', 'required_if:status,cancelado'],
        ], [
            'reason.required_if' => 'Escribe el motivo de la cancelación.',
            'status.in' => 'Estado no válido (solo Pendiente, En preparación o Cancelado; los de entrega se calculan solos).',
        ]);

        $order = $this->orders->changeStatus($order, $data['status'], $data['reason'] ?? null);
        $st = OrderPresenter::displayStatus($order);
        [$label, $tone] = OrderPresenter::statusChip($st);

        return response()->json([
            'ok' => true, 'id' => $order->id, 'order_number' => $order->order_number,
            'status' => $st, 'status_label' => $label, 'status_tone' => $tone,
            'cancel_reason' => $order->cancel_reason,
            'message' => $data['status'] === 'cancelado' ? "Pedido {$order->order_number} cancelado." : "Estado de {$order->order_number}: {$label}.",
        ]);
    }
}
