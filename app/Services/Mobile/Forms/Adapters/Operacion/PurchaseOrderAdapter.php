<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\Products;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\FinanceService;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\PurchaseOrderService;
use App\Support\Mobile\RetryOnDuplicate;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Órdenes de compra. Desde la app solo se capturan borradores (`pending`);
 * aceptar (entrada de inventario vía PurchaseOrderService::applyStockReceipt),
 * rechazar y generar la CxP (FinanceService) son acciones con internet.
 *
 * Totales: se recalculan en el servidor con la misma fórmula del asistente del
 * panel (create/_scripts.blade.php). OJO: igual que el panel, `discount_total`
 * guarda el PORCENTAJE de descuento global, no un monto.
 */
class PurchaseOrderAdapter extends OperacionAdapter
{
    /** Reemplaza todas las partidas: siempre con chequeo de versión. */
    public bool $alwaysCheckVersion = true;

    public function rules(?Model $record = null): array
    {
        return [
            'supplier_id'            => ['required', 'integer', 'exists:suppliers,id'],
            'order_date'             => ['required', 'date'],
            'expected_delivery_date' => ['nullable', 'date'],
            'currency'               => ['required', 'in:MXN,USD'],
            'exchange_rate'          => ['nullable', 'numeric', 'min:0.01'],
            'discount_total'         => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_rate'               => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes'                  => ['nullable', 'string'],
            'items'                  => ['required', 'array', 'min:1'],
            'items.*.product_id'     => ['nullable', 'integer', 'exists:products,id'],
            'items.*.product_name'   => ['required', 'string', 'max:180'],
            'items.*.product_sku'    => ['nullable', 'string', 'max:100'],
            'items.*.comment'        => ['nullable', 'string', 'max:1000'],
            'items.*.quantity'       => ['required', 'integer', 'min:1'],
            'items.*.unit_price'     => ['required', 'numeric', 'min:0'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return ['items.required' => 'Agrega al menos una partida.', 'items.min' => 'Agrega al menos una partida.'];
    }

    public function values(Model $record): array
    {
        /** @var PurchaseOrder $record */
        return [
            'supplier_id'            => $record->supplier_id,
            'order_date'             => $this->dateValue($record->order_date),
            'expected_delivery_date' => $this->dateValue($record->expected_delivery_date),
            'currency'               => $record->currency,
            'exchange_rate'          => (float) $record->exchange_rate,
            'discount_total'         => (float) $record->discount_total,
            'tax_rate'               => (float) $record->tax_rate,
            'notes'                  => $record->notes,
            'status'                 => $record->status,
            'items'                  => $record->items()->get()->map(fn ($i) => [
                'id'               => $i->id,
                'product_id'       => $i->product_id,
                'product_name'     => $i->product_name,
                'product_sku'      => $i->product_sku,
                'comment'          => $i->comment,
                'quantity'         => (int) $i->quantity,
                'unit_price'       => (float) $i->unit_price,
                'discount_percent' => (float) $i->discount_percent,
            ])->values()->all(),
        ];
    }

    /** Asigna cabecera, recalcula totales y recrea partidas (igual que store/update del panel). */
    private function persist(PurchaseOrder $order, array $v): void
    {
        $subtotal = 0.0;
        $items = [];
        foreach (array_values($v['items']) as $i => $it) {
            $qty = (int) $it['quantity'];
            $price = (float) $it['unit_price'];
            $disc = (float) ($it['discount_percent'] ?? 0);
            $line = round($qty * $price * (1 - $disc / 100), 2);
            $subtotal += $qty * $price * (1 - $disc / 100);
            $items[] = [
                'product_id'       => $it['product_id'] ?? null,
                'product_name'     => $it['product_name'],
                'product_sku'      => $it['product_sku'] ?? null,
                'comment'          => $it['comment'] ?? null,
                'quantity'         => $qty,
                'unit_price'       => $price,
                'discount_percent' => $disc,
                'line_total'       => $line,
                'sort_order'       => $i,
            ];
        }
        $discPct = (float) ($v['discount_total'] ?? 0);
        $taxPct = (float) ($v['tax_rate'] ?? 16);
        $base = $subtotal - $subtotal * ($discPct / 100);
        $tax = $base * ($taxPct / 100);

        $order->supplier_id = $v['supplier_id'];
        $order->order_date = $v['order_date'];
        $order->expected_delivery_date = $v['expected_delivery_date'] ?? null;
        $order->notes = $v['notes'] ?? null;
        $order->currency = $v['currency'];
        $order->exchange_rate = $v['exchange_rate'] ?? Products::exchangeRate(); // el panel lo precarga con el tipo de cambio global
        $order->subtotal = round($subtotal, 2);
        $order->discount_total = $discPct;
        $order->tax_rate = $taxPct;
        $order->tax_total = round($tax, 2);
        $order->total = round($base + $tax, 2);
        $order->save();

        $order->items()->delete();
        foreach ($items as $row) {
            $order->items()->create($row);
        }
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);
        if (Supplier::whereKey($v['supplier_id'])->value('status') !== 'active') {
            throw new DomainException('El proveedor no está activo.');
        }

        return $this->asUser($ctx, fn () => RetryOnDuplicate::run(fn () => DB::transaction(function () use ($v, $ctx) {
            $order = new PurchaseOrder();
            $order->po_number = PurchaseOrder::generatePoNumber();
            $order->internal_reference = PurchaseOrder::generateInternalReference();
            $order->created_by_user_id = $ctx->user->id;
            $order->status = 'pending';
            $this->persist($order, $v);

            return $order;
        }), 3));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data, $record);

        return $this->asUser($ctx, fn () => DB::transaction(function () use ($record, $v, $ctx) {
            /** @var PurchaseOrder $order */
            $order = PurchaseOrder::lockForUpdate()->findOrFail($record->getKey());
            // Desde la app solo se editan borradores (ni siquiera el administrador:
            // tocar una OC aceptada no revierte la entrada de inventario).
            if ($order->status !== 'pending') {
                throw $this->conflict($order, 'Esta orden de compra ya no está pendiente; solo se editan borradores desde la app.');
            }
            $this->assertVersion($order, $ctx);
            $this->persist($order, $v);
            $order->touch(); // nueva versión aunque solo cambien las partidas

            return $order;
        }));
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        if ($record->status === 'accepted') {
            throw new DomainException('No puedes eliminar una orden aceptada.');
        }
        $this->asUser($ctx, fn () => $record->delete());
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return match ($action) {
            'accept', 'reject' => $record->status === 'pending',
            'payable'          => in_array($record->status, ['accepted', 'received'], true),
            default            => false,
        };
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        return match ($action) {
            'accept'  => $this->changeStatus($record, 'accepted', $ctx),
            'reject'  => $this->changeStatus($record, 'rejected', $ctx),
            'payable' => $this->generatePayable($record, $data, $ctx),
            default   => throw $this->unknownAction($action),
        };
    }

    /** Igual que PurchaseOrderController::updateStatus: al aceptar entra el inventario. */
    private function changeStatus(Model $record, string $status, WriteContext $ctx): Model
    {
        return $this->asUser($ctx, fn () => DB::transaction(function () use ($record, $status) {
            /** @var PurchaseOrder $order */
            $order = PurchaseOrder::lockForUpdate()->findOrFail($record->getKey());
            if ($order->status === $status) {
                return $order; // reintento: idempotente
            }
            if ($order->status !== 'pending') {
                throw $this->conflict($order, 'La orden de compra ya no está pendiente.');
            }
            $order->status = $status;
            $order->save();
            if ($status === 'accepted') {
                app(PurchaseOrderService::class)->applyStockReceipt($order->fresh('items'));
            }

            return $order;
        }));
    }

    /** Botón «Generar cuenta por pagar» (PayableController::fromPurchaseOrder; permiso payables,create). */
    private function generatePayable(Model $record, array $data, WriteContext $ctx): Model
    {
        $this->requirePermission($ctx, 'payables', 'create');
        $v = $this->validateWith($data, ['credit_days' => ['nullable', 'integer', 'min:0', 'max:3650']], [], ['credit_days' => 'días de crédito']);

        return $this->asUser($ctx, function () use ($record, $v, $ctx) {
            RetryOnDuplicate::run(fn () => app(FinanceService::class)->createPayableFromPurchaseOrder(
                $record,
                isset($v['credit_days']) ? (int) $v['credit_days'] : null,
                [],
                $ctx->user->id
            ), 3);
            $record->touch();

            return $record->fresh();
        });
    }
}
