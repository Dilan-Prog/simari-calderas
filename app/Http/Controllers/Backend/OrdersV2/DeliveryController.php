<?php

namespace App\Http\Controllers\Backend\OrdersV2;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Services\Orders\OrderPresenter;
use App\Services\SalesOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Requisiciones v2 — entregas.
 *  - storeMany «Crear entrega (parcial)»: POST {delivered_on, warehouse_id, remision?, notes?, lines:[{item_id, quantity}]}
 *    → una entrega (folio ENT-…-n) con varias posiciones; solo con orden de compra (SalesOrderService::createDelivery).
 *  - store: entrega de una posición: POST {quantity, delivered_on, remision?, warehouse_id?, notes?}.
 * Cantidad ≤ pendiente, fecha no futura, solo En orden de compra / Entregada parcialmente. Usa
 * SalesOrderService::registerDelivery (fila en sales_order_deliveries, salida de inventario y estado recalculado).
 * → {ok, message, order (estado del documento), item, status, status_label}.
 */
class DeliveryController extends Controller
{
    public function __construct(private SalesOrderService $orders)
    {
    }

    public function store(Request $request, SalesOrder $order, SalesOrderItem $item): JsonResponse
    {
        abort_unless((int) $item->sales_order_id === (int) $order->id, 404);

        $pos = ((int) $order->items()->pluck('id')->search($item->id) + 1) * 10;
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:' . max(1, $item->pending)],
            'delivered_on' => ['required', 'date', 'before_or_equal:today'],
            'remision' => ['nullable', 'string', 'max:40'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'quantity.max' => "Pos. $pos: la cantidad (:input) no puede ser mayor al pendiente ({$item->pending}).",
            'quantity.min' => "Pos. $pos: la cantidad a entregar debe ser mayor que 0.",
            'delivered_on.before_or_equal' => 'La fecha de entrega no puede ser futura.',
            'delivered_on.required' => 'Escribe la fecha de entrega.',
        ]);

        DB::transaction(function () use ($order, $item, $data, $pos) {
            $order = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status === 'cancelado') {
                throw ValidationException::withMessages(['quantity' => 'La requisición está cancelada; no se registran entregas.']);
            }
            if ($order->is_draft) {
                throw ValidationException::withMessages(['quantity' => 'La requisición es un borrador; no se registran entregas.']);
            }
            if (! $order->canDeliver()) {
                throw ValidationException::withMessages(['quantity' => 'Crear entrega: disponible cuando la requisición ya tiene su orden de compra.']);
            }
            $item = SalesOrderItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ((int) $data['quantity'] > $item->pending) {
                throw ValidationException::withMessages(['quantity' => "Pos. $pos: la cantidad ({$data['quantity']}) no puede ser mayor al pendiente ({$item->pending})."]);
            }
            $this->orders->registerDelivery($item, (int) $data['quantity'], $data);
        });

        $order->refresh();
        $state = OrderPresenter::orderState($order);
        $itemState = collect($state['items'])->firstWhere('id', $item->id);

        return response()->json([
            'ok' => true,
            'message' => "Entrega registrada: pos. $pos, {$data['quantity']} " . ($itemState['unit'] ?? 'pzas') . '.',
            'status' => $state['status'],
            'status_label' => $state['status_label'],
            'item' => $itemState,
            'order' => $state,
        ]);
    }

    public function storeMany(Request $request, SalesOrder $order): JsonResponse
    {
        $data = $request->validate([
            'delivered_on' => ['required', 'date', 'before_or_equal:today'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'remision' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:0'],
        ], [
            'delivered_on.required' => 'Fecha de entrega: escribe DD/MM/AAAA o elígela en el calendario (F4).',
            'delivered_on.before_or_equal' => 'La fecha de entrega no puede ser futura.',
            'warehouse_id.required' => 'Almacén de salida: elígelo con la ayuda de búsqueda (F4).',
            'lines.required' => 'Escribe la cantidad a entregar de al menos una posición.',
        ]);
        $number = $this->orders->createDelivery($order, $data['lines'], $data);
        $order->refresh();
        $state = OrderPresenter::orderState($order);
        $pz = (int) collect($data['lines'])->sum(fn ($l) => (int) ($l['quantity'] ?? 0));

        return response()->json([
            'ok' => true, 'number' => $number,
            'message' => "Entrega $number creada: $pz " . ($pz === 1 ? 'pieza' : 'piezas') . " · estado: {$state['status_label']}.",
            'status' => $state['status'], 'status_label' => $state['status_label'], 'order' => $state,
        ]);
    }
}
