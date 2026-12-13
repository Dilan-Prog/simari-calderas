<?php

namespace App\Support;

use App\Models\Products;
use App\Models\SystemLog;
use App\Models\User;

/**
 * Bitácora de lo que `LogsActivity` no ve porque no son columnas de `products`: categorías
 * adicionales, imágenes, documentos, bloques y proveedores. Escribe una fila `updated` con
 * pseudo-columnas (`additional_categories`, `images`, `documents`, `blocks`, `suppliers`) para que
 * el historial por producto las muestre en su pestaña.
 */
class ProductAudit
{
    public static function log(Products|int $product, string $field, $old, $new, string $action = 'updated'): void
    {
        if ($old === $new) {
            return;
        }
        $user = auth()->user();
        $inConsole = app()->runningInConsole() && ! app()->runningUnitTests();

        SystemLog::create([
            'entity_type' => 'product',
            'entity_id' => $product instanceof Products ? $product->getKey() : $product,
            'action' => $action,
            'source' => ActivityContext::source(),
            'batch_id' => ActivityContext::batchId(),
            'description' => null,
            'old_value' => [$field => $old],
            'new_value' => [$field => $new],
            'performed_by_user_id' => $user instanceof User ? $user->getAuthIdentifier() : null,
            'performed_at' => now(),
            'ip_address' => $inConsole ? null : request()?->ip(),
            'user_agent' => $inConsole ? null : request()?->userAgent(),
        ]);
    }

    /** Lista ordenada de ids/valores para comparar sin falsos cambios por orden. */
    public static function sortedIds(iterable $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[] = (int) $id;
        }
        sort($out);

        return $out;
    }
}
