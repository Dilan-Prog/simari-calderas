<?php

namespace App\Services\Mobile\Forms\Adapters\Ventas;

use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Services\FinanceService;
use App\Services\InventoryService;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\FormRegistry;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\Mobile\Guards\StockGuard;
use App\Services\SalesOrderService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Pedidos (PED). No hay alta, edición ni borrado: los pedidos nacen al aceptar una cotización.
 * Acciones con las mismas reglas que SalesOrderController y ReceivableController::fromSalesOrder.
 */
class SalesOrderAdapter extends BaseAdapter
{
    public function __construct(private SalesOrderService $orders)
    {
    }

    /** Partidas con lo pendiente (la app las ofrece en «Registrar entrega»). */
    public function values(Model $record): array
    {
        /** @var SalesOrder $record */
        return [
            'status' => $record->status,
            'items'  => $record->items()->get()->map(fn (SalesOrderItem $i) => [
                'value'              => $i->id,
                'label'              => $i->product_name,
                'subtitle'           => $i->product_sku,
                'unit'               => $i->unit,
                'quantity_ordered'   => (int) $i->quantity_ordered,
                'quantity_delivered' => (int) $i->quantity_delivered,
                'pending'            => $i->pending,
            ])->values()->all(),
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException('Los pedidos nacen al aceptar una cotización.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException('Los pedidos no se editan desde la app.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new NotFoundHttpException('Los pedidos no se eliminan desde la app.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var SalesOrder $record */
        return match ($action) {
            'register_delivery'   => $this->registerDelivery($record, $data),
            'change_status'       => $this->changeStatus($record, $data),
            'generate_receivable' => $this->generateReceivable($record, $data, $ctx),
            default               => parent::action($action, $record, $data, $ctx),
        };
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        /** @var SalesOrder $record */
        return match ($action) {
            'register_delivery'   => ! in_array($record->status, ['cancelado', 'entregado'], true),
            'generate_receivable' => $record->status !== 'cancelado',
            default               => true,
        };
    }

    /**
     * Entrega de una partida (SalesOrderService::registerDelivery): cantidad ≤ pendiente, nunca
     * sobre un pedido cancelado, y sin dejar negativo el almacén predeterminado.
     */
    private function registerDelivery(SalesOrder $order, array $data): SalesOrder
    {
        $validated = Validator::make($data, [
            'item_id'  => 'required|integer',
            'quantity' => 'required|integer|min:1',
        ], [], ['item_id' => 'partida', 'quantity' => 'cantidad'])->validate();

        return DB::transaction(function () use ($order, $validated) {
            $order = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status === 'cancelado') {
                throw new ConflictException('El pedido está cancelado; no se registró la entrega.', $order->updated_at?->toIso8601String(), $this->values($order));
            }

            $item = SalesOrderItem::where('sales_order_id', $order->id)->whereKey($validated['item_id'])->lockForUpdate()->first();
            if (! $item) {
                throw ValidationException::withMessages(['item_id' => 'La partida no pertenece a este pedido.']);
            }

            $qty = (int) $validated['quantity'];
            if ($qty > $item->pending) {
                throw ValidationException::withMessages([
                    'quantity' => $item->pending > 0
                        ? "Solo quedan {$item->pending} pendientes de «{$item->product_name}»."
                        : "«{$item->product_name}» ya está entregada completa.",
                ]);
            }

            if ($item->product_id) {
                StockGuard::ensureAvailable(app(InventoryService::class)->defaultWarehouseId(), (int) $item->product_id, $qty);
            }

            $this->orders->registerDelivery($item, $qty);

            return $order->fresh();
        });
    }

    /** Igual que SalesOrderController::updateStatus. */
    private function changeStatus(SalesOrder $order, array $data): SalesOrder
    {
        $validated = Validator::make($data, ['status' => 'required|in:cancelado,pendiente,en_preparacion'], [], ['status' => 'estado'])->validate();
        $order->update(['status' => $validated['status']]);

        return $order->fresh();
    }

    /**
     * Igual que ReceivableController::fromSalesOrder (permiso receivables,create), por el
     * mismo camino que «Cuentas por cobrar» con origen pedido (ReceivableAdapter): sin
     * internet (`validate`), si el pedido ya tiene una CxC no cancelada → 409 con esa CxC
     * (no se genera otra); pedido cancelado o sin monto → 422 con el mensaje del panel.
     */
    private function generateReceivable(SalesOrder $order, array $data, WriteContext $ctx): SalesOrder
    {
        if (! $ctx->user->hasPermission('receivables', 'create')) {
            throw new AccessDeniedHttpException('No tienes permiso para crear cuentas por cobrar.');
        }
        $validated = Validator::make($data, ['credit_days' => 'nullable|integer|min:0|max:3650'], [], ['credit_days' => 'días de crédito'])->validate();

        $registry = app(FormRegistry::class);
        $def = $registry->find('receivables');
        if (! $def) {
            // Sin el módulo escribible de CxC: el servicio del panel directo.
            app(FinanceService::class)->createReceivableFromSalesOrder(
                $order, isset($validated['credit_days']) ? (int) $validated['credit_days'] : 0, [], $ctx->user->id,
            );

            return $order->fresh();
        }

        $receivable = $registry->adapter('receivables', $def)->create([
            'origin'         => 'sales_order',
            'sales_order_id' => $order->id,
            'credit_days'    => $validated['credit_days'] ?? null,
        ], $ctx);
        $this->warn("Se generó la cuenta por cobrar {$receivable->number}.");

        return $order->fresh();
    }
}
