<?php

namespace App\Services\Mobile\Guards;

use App\Models\Products;
use App\Models\WarehouseProductStock;
use DomainException;

/**
 * Evita que una escritura de la app deje un saldo de inventario negativo
 * (InventoryService::applyMovement no lo valida). Usar antes de cualquier
 * salida o ajuste negativo pedido desde la app.
 */
class StockGuard
{
    public static function available(int $warehouseId, int $productId): int
    {
        return (int) (WarehouseProductStock::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->value('quantity') ?? 0);
    }

    /** @throws DomainException si no alcanza */
    public static function ensureAvailable(int $warehouseId, int $productId, int $quantity): void
    {
        if ($quantity <= 0) {
            return;
        }
        $available = self::available($warehouseId, $productId);
        if ($available < $quantity) {
            $name = Products::query()->whereKey($productId)->value('name') ?? "#{$productId}";
            throw new DomainException("No hay existencia suficiente de «{$name}»: hay {$available} y se piden {$quantity}.");
        }
    }
}
