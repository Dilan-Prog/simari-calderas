<?php

namespace App\Services;

use App\Models\Products;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SalesOrderService
{
    /** Estados que se eligen a mano (los de entrega se recalculan solos). */
    public const MANUAL_STATUSES = ['pendiente', 'en_preparacion', 'cancelado'];

    private static ?bool $v2 = null;

    /** ¿Ya corrió la migración 2026_12_13_800000 (campos SAP de pedidos)? */
    public static function hasV2Columns(): bool
    {
        return self::$v2 ??= Schema::hasColumn('sales_order_items', 'unit_price') && Schema::hasTable('sales_order_deliveries');
    }

    /** Solo para pruebas que cambian el esquema en caliente. */
    public static function flushSchemaCache(): void
    {
        self::$v2 = null;
    }

    /**
     * Genera un Pedido a partir de las líneas de producto (product_id no
     * nulo) de una cotización aceptada. Las líneas de servicio no pasan por
     * aquí — siguen el flujo manual de "Generar Servicio" de siempre.
     *
     * Se conserva por compatibilidad: ahora pasa por createFromQuote() con esas líneas.
     */
    public function createFromQuoteItems(Quote $quote, Collection $productItems): SalesOrder
    {
        return $this->createFromQuote($quote, ['quote_items' => $productItems]);
    }

    /**
     * Camino único para crear un pedido desde una cotización (aceptación clásica, API, app móvil y Pedidos v2).
     *
     * Copia cliente, contacto, proyecto, moneda, almacén de cabecera y, por cada partida de PRODUCTO, la
     * referencia quote_item_id, cantidad, precio unitario, descuento, almacén (el de la partida o, si no tiene,
     * el de la cabecera de la cotización) y fecha de entrega. Liga el flujo de documentos (cotización → pedido,
     * proyecto → pedido).
     *
     * $overrides (todas opcionales):
     *  - quote_items: Collection de QuoteItem a usar (default: las de producto de la cotización).
     *  - items: partidas ya editadas por el usuario (payload de Pedidos v2); si viene, manda sobre quote_items.
     *  - customer_id, contact_id, customer_purchase_order_id, warehouse_id, delivery_date, internal_note, notes,
     *    is_draft, status, currency.
     */
    public function createFromQuote(Quote $quote, array $overrides = []): SalesOrder
    {
        $quote->loadMissing('items.product');

        return DB::transaction(function () use ($quote, $overrides) {
            $v2 = self::hasV2Columns();
            $headerWarehouse = $quote->warehouse_id ?? null;

            if (array_key_exists('items', $overrides)) {
                $lines = $this->normalizeItems($overrides['items']);
            } else {
                $source = $overrides['quote_items'] ?? $quote->items->filter(fn ($i) => $i->product_id !== null);
                $lines = collect($source)->values()->map(fn ($it) => [
                    'quote_item_id' => $it->id,
                    'product_id' => $it->product_id,
                    'name' => $it->product_name,
                    'sku' => $it->product_sku,
                    'unit' => $it->product?->stock_unit,
                    'qty_ordered' => (int) $it->quantity,
                    'unit_price' => $it->unit_price !== null ? (float) $it->unit_price : null,
                    'discount_percent' => $it->discount_percent !== null ? (float) $it->discount_percent : null,
                    'warehouse_id' => ($it->warehouse_id ?? null) ?: $headerWarehouse,
                    'delivery_date' => ($it->delivery_date ?? null) ? Carbon::parse($it->delivery_date)->toDateString() : null,
                ])->all();
            }

            $lineDates = collect($lines)->pluck('delivery_date')->filter()->sort()->values();

            $attrs = [
                'order_number'       => SalesOrder::generateOrderNumber(),
                'quote_id'           => $quote->id,
                'project_id'         => $quote->project_id,
                'customer_id'        => $overrides['customer_id'] ?? $quote->customer_id,
                // created_by_user_id tiene FK a `users` -- auth()->id() a
                // secas asume un App\Models\User. Con auth:sanctum,
                // Auth::shouldUse('sanctum') hace que auth()->id() devuelva
                // el id de un App\Models\ApiClient cuando el request viene
                // de la API de integraciones (N8N), que no existe en
                // `users` -- mismo criterio ya aplicado en
                // DealService::create() para 'moved_by'.
                'created_by_user_id' => auth()->user() instanceof User ? auth()->id() : null,
                'status'             => $overrides['status'] ?? 'pendiente',
                'notes'              => $overrides['notes'] ?? null,
            ];
            if ($v2) {
                $attrs += [
                    'is_draft' => (bool) ($overrides['is_draft'] ?? false),
                    'contact_id' => array_key_exists('contact_id', $overrides) ? $overrides['contact_id'] : ($quote->contact_id ?? null),
                    'customer_purchase_order_id' => $overrides['customer_purchase_order_id'] ?? $this->purchaseOrderFor($quote),
                    'warehouse_id' => array_key_exists('warehouse_id', $overrides) ? $overrides['warehouse_id'] : $headerWarehouse,
                    'delivery_date' => array_key_exists('delivery_date', $overrides) ? $overrides['delivery_date'] : $lineDates->last(),
                    'internal_note' => $overrides['internal_note'] ?? null,
                    'currency' => $overrides['currency'] ?? ($quote->currency ?: 'MXN'),
                ];
            }

            $order = SalesOrder::create($attrs);
            $this->writeItems($order, $lines);

            // Flujo del documento: cotización → pedido y (si la cotización
            // pertenece a un proyecto) proyecto → pedido. Nunca debe romper
            // la creación del pedido.
            try {
                \App\Services\Erp\DocumentFlow::link($quote, $order);
                if ($quote->project_id && ($project = \App\Models\Project::find($quote->project_id))) {
                    \App\Services\Erp\DocumentFlow::link($quote, $project);
                    \App\Services\Erp\DocumentFlow::link($project, $order);
                }
            } catch (\Throwable $e) {
                report($e);
            }

            return $order;
        });
    }

    /** Pedido sin cotización de referencia (Pedidos v2 «Crear» sin cotización). */
    public function createManual(array $data): SalesOrder
    {
        return DB::transaction(function () use ($data) {
            $order = SalesOrder::create([
                'order_number' => SalesOrder::generateOrderNumber(),
                'quote_id' => null,
                'customer_id' => $data['customer_id'] ?? null,
                'created_by_user_id' => auth()->user() instanceof User ? auth()->id() : null,
                'status' => 'pendiente',
                'notes' => $data['notes'] ?? null,
                'is_draft' => (bool) ($data['is_draft'] ?? false),
                'contact_id' => $data['contact_id'] ?? null,
                'customer_purchase_order_id' => $data['customer_purchase_order_id'] ?? null,
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'delivery_date' => $data['delivery_date'] ?? null,
                'internal_note' => $data['internal_note'] ?? null,
                'currency' => $data['currency'] ?? 'MXN',
            ]);
            $this->writeItems($order, $this->normalizeItems($data['items'] ?? []));

            return $order;
        });
    }

    /**
     * Guarda los cambios del documento (Pedidos v2 «Editar»). Reglas: una línea con entregas no se borra, no
     * cambia de material ni de almacén, y su cantidad no baja de lo entregado. Lanza ValidationException con
     * un mensaje por posición (items.N.campo).
     */
    public function updateDocument(SalesOrder $order, array $data): SalesOrder
    {
        return DB::transaction(function () use ($order, $data) {
            $order = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $existing = $order->items()->get()->keyBy('id');
            $lines = $this->normalizeItems($data['items'] ?? []);
            $errors = [];
            $kept = [];

            foreach ($lines as $i => $line) {
                $pos = ($i + 1) * 10;
                if (! empty($line['id'])) {
                    $cur = $existing[$line['id']] ?? null;
                    if (! $cur) {
                        $errors["items.$i.id"][] = "Pos. $pos: la partida ya no pertenece a este pedido.";
                        continue;
                    }
                    $kept[] = $cur->id;
                    if ($cur->quantity_delivered > 0) {
                        if ((int) $line['product_id'] !== (int) $cur->product_id) {
                            $errors["items.$i.product_id"][] = "Pos. $pos: ya tiene entregas; no se puede cambiar el material.";
                        }
                        if ((int) ($line['warehouse_id'] ?? 0) !== (int) ($cur->warehouse_id ?? 0)) {
                            $errors["items.$i.warehouse_id"][] = "Pos. $pos: ya tiene entregas; no se puede cambiar el almacén.";
                        }
                        if ($line['qty_ordered'] < $cur->quantity_delivered) {
                            $errors["items.$i.qty_ordered"][] = "Pos. $pos: la cantidad ({$line['qty_ordered']}) no puede ser menor a lo entregado ({$cur->quantity_delivered}).";
                        }
                    }
                }
            }
            foreach ($existing as $cur) {
                if (! in_array($cur->id, $kept, true) && $cur->quantity_delivered > 0) {
                    $pos = ((int) $existing->keys()->search($cur->id) + 1) * 10;
                    $errors['items'][] = "Pos. $pos ({$cur->product_name}): ya tiene entregas; no se puede eliminar.";
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $header = [];
            foreach (['customer_id', 'contact_id', 'customer_purchase_order_id', 'warehouse_id', 'delivery_date', 'internal_note', 'notes', 'currency'] as $k) {
                if (array_key_exists($k, $data)) {
                    $header[$k] = $data[$k];
                }
            }
            if (array_key_exists('is_draft', $data)) {
                $header['is_draft'] = (bool) $data['is_draft'];
            }
            $order->update($header);

            // Borrar las líneas quitadas (sin entregas) y reescribir el resto en el orden recibido.
            $order->items()->whereNotIn('id', $kept ?: [0])->delete();
            $this->writeItems($order, $lines);
            $order->recalculateStatus();

            return $order->fresh();
        });
    }

    /** Partidas del payload → arreglo normalizado. */
    private function normalizeItems($items): array
    {
        return collect($items)->values()->map(function ($it) {
            $it = (array) $it;
            $pid = ! empty($it['product_id']) ? (int) $it['product_id'] : null;
            $product = $pid ? Products::withTrashed()->find($pid) : null;

            return [
                'id' => ! empty($it['id']) ? (int) $it['id'] : null,
                'quote_item_id' => ! empty($it['quote_item_id']) ? (int) $it['quote_item_id'] : null,
                'product_id' => $pid,
                'name' => trim((string) ($it['name'] ?? $it['product_name'] ?? '')) ?: ($product?->name ?? 'Partida'),
                'sku' => $it['sku'] ?? $it['product_sku'] ?? $product?->sku,
                'unit' => ($it['unit'] ?? null) ?: $product?->stock_unit,
                'qty_ordered' => (int) ($it['qty_ordered'] ?? $it['quantity'] ?? 0),
                'unit_price' => isset($it['unit_price']) && $it['unit_price'] !== '' ? (float) $it['unit_price'] : null,
                'discount_percent' => isset($it['discount_percent']) && $it['discount_percent'] !== '' ? (float) $it['discount_percent'] : null,
                'warehouse_id' => ! empty($it['warehouse_id']) ? (int) $it['warehouse_id'] : null,
                'delivery_date' => ! empty($it['delivery_date']) ? Carbon::parse($it['delivery_date'])->toDateString() : null,
            ];
        })->all();
    }

    /** Crea o actualiza las líneas (con id = actualizar) en el orden dado. */
    private function writeItems(SalesOrder $order, array $lines): void
    {
        $v2 = self::hasV2Columns();
        foreach (array_values($lines) as $i => $l) {
            $row = [
                'product_id' => $l['product_id'],
                'product_name' => mb_substr((string) $l['name'], 0, 180),
                'product_sku' => $l['sku'] !== null ? mb_substr((string) $l['sku'], 0, 80) : null,
                'unit' => $l['unit'] !== null ? mb_substr((string) $l['unit'], 0, 30) : null,
                'quantity_ordered' => $l['qty_ordered'],
                'sort_order' => $i,
            ];
            if ($v2) {
                $row += [
                    'quote_item_id' => $l['quote_item_id'] ?? null,
                    'unit_price' => $l['unit_price'] ?? null,
                    'discount_percent' => $l['discount_percent'] ?? null,
                    'warehouse_id' => $l['warehouse_id'] ?? null,
                    'delivery_date' => $l['delivery_date'] ?? null,
                ];
            }
            if (! empty($l['id']) && ($item = $order->items()->whereKey($l['id'])->first())) {
                $item->update($row);
            } else {
                $order->items()->create($row);
            }
        }
    }

    /** OC del cliente ligada a la cotización (la más reciente), si existe la tabla. */
    private function purchaseOrderFor(Quote $quote): ?int
    {
        if (! Schema::hasTable('customer_purchase_orders')) {
            return null;
        }
        $id = DB::table('customer_purchase_orders')->where('quote_id', $quote->id)->orderByDesc('id')->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Registra una entrega (parcial o total) contra una línea del pedido:
     * nunca sobre-entrega, descuenta el stock del producto, y recalcula el
     * status del pedido — todo dentro de una transacción.
     *
     * $options (Pedidos v2, todas opcionales; la firma clásica ($item, $qty) sigue igual):
     *  - delivered_on (Y-m-d, no futura; default hoy), remision, notes,
     *  - warehouse_id (default: el de la línea, luego el de la cabecera, luego el predeterminado).
     * Con la tabla sales_order_deliveries escribe una fila y la devuelve.
     */
    public function registerDelivery(SalesOrderItem $item, int $quantity, array $options = []): ?SalesOrderDelivery
    {
        return DB::transaction(function () use ($item, $quantity, $options) {
            $quantity = min($quantity, $item->pending);

            if ($quantity <= 0) {
                return null;
            }

            $deliveredOn = ! empty($options['delivered_on']) ? Carbon::parse($options['delivered_on'])->startOfDay() : today();
            if ($deliveredOn->gt(today())) {
                throw ValidationException::withMessages(['delivered_on' => 'La fecha de entrega no puede ser futura.']);
            }

            $warehouseId = ! empty($options['warehouse_id']) ? (int) $options['warehouse_id'] : null;
            if (! $warehouseId && self::hasV2Columns()) {
                $warehouseId = $item->warehouse_id ?: ($item->salesOrder->warehouse_id ?? null);
            }

            $item->increment('quantity_delivered', $quantity);

            if ($item->product_id) {
                $inventory = app(\App\Services\InventoryService::class);
                $warehouseId = $warehouseId ?: $inventory->defaultWarehouseId();
                $inventory->applyMovement(
                    $warehouseId,
                    $item->product_id,
                    'salida',
                    $quantity,
                    \App\Models\SalesOrderItem::class,
                    $item->id,
                    "Entrega Pedido " . ($item->salesOrder->order_number ?? '')
                        . (! empty($options['remision']) ? ' · Remisión ' . $options['remision'] : '')
                );
            }

            $delivery = null;
            if (self::hasV2Columns()) {
                $delivery = SalesOrderDelivery::create([
                    'sales_order_item_id' => $item->id,
                    'quantity' => $quantity,
                    'delivered_on' => $deliveredOn->toDateString(),
                    'remision' => ! empty($options['remision']) ? mb_substr(trim((string) $options['remision']), 0, 40) : null,
                    'warehouse_id' => $warehouseId,
                    'notes' => $options['notes'] ?? null,
                    'user_id' => auth()->user() instanceof User ? auth()->id() : null,
                ]);
            }

            $item->salesOrder->recalculateStatus();

            return $delivery;
        });
    }

    /**
     * Cambio de estado manual (pendiente, en preparación, cancelado). Cancelar exige motivo (cancel_reason);
     * reabrir un cancelado recalcula el estado por las entregas.
     */
    public function changeStatus(SalesOrder $order, string $status, ?string $reason = null): SalesOrder
    {
        if (! in_array($status, self::MANUAL_STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Estado no válido.']);
        }
        $reason = $reason !== null ? trim($reason) : null;
        if ($status === 'cancelado' && ! $reason) {
            throw ValidationException::withMessages(['reason' => 'Escribe el motivo de la cancelación.']);
        }

        return DB::transaction(function () use ($order, $status, $reason) {
            $attrs = ['status' => $status];
            if (self::hasV2Columns()) {
                $attrs['cancel_reason'] = $status === 'cancelado' ? $reason : null;
            }
            $order->update($attrs);
            if ($status !== 'cancelado') {
                $order->recalculateStatus();
            }

            return $order->fresh();
        });
    }
}
