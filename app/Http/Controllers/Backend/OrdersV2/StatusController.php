<?php

namespace App\Http\Controllers\Backend\OrdersV2;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Services\Orders\OrderPresenter;
use App\Services\SalesOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Requisiciones v2 — estados.
 *  - update: «Cambiar estado» POST {status: pendiente (regresar a Revisión) | cancelado, reason?}. Cancelar exige
 *    motivo (sales_orders.cancel_reason). En orden de compra la pone la OC; los de entrega se recalculan solos.
 *  - approve: POST → Revisión pasa a Aprobada.
 *  - reject: POST {reason_code (F4: SalesOrderService::REJECT_REASONS), comment?} → Rechazada.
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
            'status.in' => 'Estado no válido: a mano solo se regresa a Revisión o se cancela (Aprobar y Rechazar tienen su botón; los demás los pone el flujo).',
        ]);

        $order = $this->orders->changeStatus($order, $data['status'], $data['reason'] ?? null);

        return $this->reply($order, $data['status'] === 'cancelado' ? "Requisición {$order->order_number} cancelada." : null);
    }

    public function approve(SalesOrder $order): JsonResponse
    {
        $order = $this->orders->approve($order);

        return $this->reply($order, "{$order->order_number} aprobada · siguiente paso: «Crear Orden de Compra».");
    }

    public function reject(Request $request, SalesOrder $order): JsonResponse
    {
        $data = $request->validate([
            'reason_code' => ['required', 'in:' . implode(',', array_keys(SalesOrderService::REJECT_REASONS))],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], [
            'reason_code.required' => 'Motivo: elígelo con la ayuda de búsqueda (F4).',
            'reason_code.in' => 'Motivo: elígelo con la ayuda de búsqueda (F4).',
        ]);
        $order = $this->orders->reject($order, $data['reason_code'], $data['comment'] ?? null);

        return $this->reply($order, "{$order->order_number} rechazada · motivo: " . SalesOrderService::REJECT_REASONS[$data['reason_code']] . '.', 'warn');
    }

    private function reply(SalesOrder $order, ?string $message, string $tone = 'ok'): JsonResponse
    {
        $st = OrderPresenter::displayStatus($order);
        [$label, $chipTone] = OrderPresenter::statusChip($st);

        return response()->json([
            'ok' => true, 'id' => $order->id, 'order_number' => $order->order_number,
            'status' => $st, 'status_label' => $label, 'status_tone' => $chipTone,
            'cancel_reason' => $order->cancel_reason, 'reject_reason' => $order->reject_reason ?? null,
            'message' => $message ?? "Estado de {$order->order_number}: {$label}.", 'tone' => $tone,
        ]);
    }
}
