<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\WarehouseProductStock;
use App\Services\InventoryService;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\Mobile\Guards\StockGuard;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Inventario. El «alta» de la app es un movimiento manual (entrada, salida o
 * ajuste) igual que InventoryController::store: se manda la magnitud (entero)
 * y, en ajustes, la dirección; nunca una cantidad absoluta (la edición masiva
 * queda solo en el panel). A diferencia del panel, ninguna salida o ajuste
 * negativo puede dejar el saldo del almacén por debajo de cero (StockGuard).
 *
 * Devuelve el saldo almacén×producto (el registro de la lista del módulo).
 */
class InventoryAdapter extends OperacionAdapter
{
    public const MOVEMENT_TYPES = ['entrada', 'salida', 'ajuste'];

    public function rules(?Model $record = null): array
    {
        return [
            'warehouse_id'         => ['required', 'integer', 'exists:warehouses,id'],
            'product_id'           => ['required', 'integer', 'exists:products,id'],
            'movement_type'        => ['required', 'string', Rule::in(self::MOVEMENT_TYPES)],
            'quantity'             => ['required', 'integer', 'min:1'],
            'adjustment_direction' => ['nullable', 'required_if:movement_type,ajuste', 'string', 'in:increase,decrease'],
            'notes'                => ['nullable', 'string', 'max:500'],
        ];
    }

    public function values(Model $record): array
    {
        return [
            'warehouse_id' => $record->warehouse_id,
            'product_id'   => $record->product_id,
            'quantity'     => (int) $record->quantity,
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);
        $warehouseId = (int) $v['warehouse_id'];
        $productId = (int) $v['product_id'];
        $quantity = (int) $v['quantity'];
        $decrease = $v['movement_type'] === 'salida'
            || ($v['movement_type'] === 'ajuste' && ($v['adjustment_direction'] ?? 'increase') === 'decrease');
        if ($v['movement_type'] === 'ajuste' && $decrease) {
            $quantity = -$quantity;
        }

        return $this->asUser($ctx, fn () => DB::transaction(function () use ($v, $warehouseId, $productId, $quantity, $decrease) {
            if ($decrease) {
                StockGuard::ensureAvailable($warehouseId, $productId, abs($quantity));
            }
            app(InventoryService::class)->applyMovement(
                $warehouseId, $productId, $v['movement_type'], $quantity, null, null, $v['notes'] ?? null
            );

            return WarehouseProductStock::where('warehouse_id', $warehouseId)->where('product_id', $productId)->firstOrFail();
        }));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new DomainException('El saldo no se edita desde la app: registra un movimiento de entrada, salida o ajuste.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new DomainException('El saldo de inventario no se puede eliminar.');
    }
}
