<?php

namespace App\Services;

use App\Models\Products;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\SalesOrderItem;
use App\Models\TechnicalService;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SalesOrderService
{
    /**
     * Estados que se eligen a mano en «Cambiar estado» (Requisiciones v2): regresar a Revisión (pendiente) o
     * Cancelar (con motivo). Aprobada / Rechazada van por approve() / reject(); En orden de compra la pone la OC
     * y los de entrega se recalculan solos.
     */
    public const MANUAL_STATUSES = ['pendiente', 'cancelado'];

    /** Motivos de rechazo (ayuda F4 del diálogo «Rechazar…»): clave → texto. */
    public const REJECT_REASONS = [
        '01' => 'Precio o margen fuera de política',
        '02' => 'El cliente canceló o pospuso la compra',
        '03' => 'Datos de la cotización incorrectos',
        '04' => 'Material sin proveedor disponible',
        '05' => 'Requisición duplicada',
        '06' => 'Crédito del cliente bloqueado',
    ];

    private static ?bool $reqCols = null;

    /** ¿Ya corrió la migración 2026_12_14_100000 (flujo de la requisición)? */
    public static function hasRequisitionColumns(): bool
    {
        return self::$reqCols ??= Schema::hasColumn('sales_orders', 'reject_reason');
    }

    /** ¿Tiene orden de compra ligada (purchase_orders.sales_order_id)? */
    public static function hasPurchaseOrder(SalesOrder $order): bool
    {
        return Schema::hasColumn('purchase_orders', 'sales_order_id')
            && DB::table('purchase_orders')->where('sales_order_id', $order->id)->exists();
    }

    /**
     * Aprobar: solo una requisición en Revisión (pendiente) pasa a Aprobada.
     * @throws ValidationException si no está en Revisión.
     */
    public function approve(SalesOrder $order): SalesOrder
    {
        return DB::transaction(function () use ($order) {
            $order = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $order->isRevision() || ($order->is_draft ?? false)) {
                throw ValidationException::withMessages(['status' => "Solo se aprueba una requisición en Revisión ({$order->order_number} está en " . \App\Services\Orders\OrderPresenter::statusChip(\App\Services\Orders\OrderPresenter::displayStatus($order))[0] . ').']);
            }
            $attrs = ['status' => SalesOrder::ST_APPROVED];
            if (self::hasRequisitionColumns()) {
                $attrs += ['approved_at' => now(), 'approved_by_user_id' => auth()->user() instanceof User ? auth()->id() : null, 'reject_reason' => null];
            }
            $order->update($attrs);

            return $order->fresh();
        });
    }

    /**
     * «Aprobar (n)» de la lista: aprueba las que están en Revisión y omite el resto con su motivo.
     * @return array{approved: SalesOrder[], skipped: array<int, array{id:int, order_number:string, reason:string}>}
     */
    public function approveMany(array $ids): array
    {
        $out = ['approved' => [], 'skipped' => []];
        $orders = SalesOrder::whereIn('id', array_map('intval', $ids))->orderBy('id')->get();
        foreach ($orders as $o) {
            if (! $o->isRevision() || ($o->is_draft ?? false)) {
                $st = \App\Services\Orders\OrderPresenter::displayStatus($o);
                $out['skipped'][] = ['id' => $o->id, 'order_number' => $o->order_number,
                    'reason' => $o->isApproved() ? 'ya aprobada' : mb_strtolower(\App\Services\Orders\OrderPresenter::statusChip($st)[0])];
                continue;
            }
            $out['approved'][] = $this->approve($o);
        }

        return $out;
    }

    /**
     * Rechazar: solo desde Revisión, con motivo del catálogo (F4) y comentario opcional → Rechazada.
     * Se guarda en reject_reason como «01 · Precio o margen fuera de política — comentario».
     */
    public function reject(SalesOrder $order, string $code, ?string $comment = null): SalesOrder
    {
        if (! isset(self::REJECT_REASONS[$code])) {
            throw ValidationException::withMessages(['reason_code' => 'Elige el motivo de rechazo (F4).']);
        }

        return DB::transaction(function () use ($order, $code, $comment) {
            $order = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $order->isRevision()) {
                throw ValidationException::withMessages(['status' => "Solo se rechaza una requisición en Revisión ({$order->order_number})."]);
            }
            $text = $code . ' · ' . self::REJECT_REASONS[$code] . (trim((string) $comment) !== '' ? ' — ' . trim((string) $comment) : '');
            $attrs = ['status' => SalesOrder::ST_REJECTED];
            if (self::hasRequisitionColumns()) {
                $attrs['reject_reason'] = mb_substr($text, 0, 2000);
            }
            $order->update($attrs);

            return $order->fresh();
        });
    }

    private static ?bool $v2 = null;

    /** ¿Ya corrió la migración 2026_12_13_800000 (campos SAP de pedidos)? */
    public static function hasV2Columns(): bool
    {
        return self::$v2 ??= Schema::hasColumn('sales_order_items', 'unit_price') && Schema::hasTable('sales_order_deliveries');
    }

    private static ?bool $techCols = null;

    /** ¿Ya corrió la migración 2026_12_13_810000 (técnicos en el pedido)? */
    public static function hasTechnicianColumns(): bool
    {
        return self::$techCols ??= Schema::hasColumn('sales_orders', 'service_technician_ids');
    }

    /** Solo para pruebas que cambian el esquema en caliente. */
    public static function flushSchemaCache(): void
    {
        self::$v2 = null;
        self::$techCols = null;
        self::$reqCols = null;
    }

    /** Lista de ids de técnicos normalizada (enteros, sin repetir, sin vacíos). */
    public static function normalizeTechnicianIds($ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) ($ids ?? [])))));
    }

    /** Columnas de técnicos a guardar en el pedido: la lista y el primero (compatibilidad, como en quotes). */
    private static function technicianAttrs(array $ids): array
    {
        if (! self::hasTechnicianColumns()) {
            return [];
        }
        $ids = self::normalizeTechnicianIds($ids);

        return ['service_technician_ids' => $ids ?: null, 'technician_user_id' => $ids[0] ?? null];
    }

    /** Técnicos de la cotización (service_technician_ids; respaldo: el técnico único de antes). */
    public static function quoteTechnicianIds(?Quote $quote): array
    {
        if (! $quote) {
            return [];
        }
        $ids = self::normalizeTechnicianIds($quote->service_technician_ids ?? []);

        return $ids ?: ($quote->technician_user_id ? [(int) $quote->technician_user_id] : []);
    }

    /**
     * Técnicos del pedido: los propios (columna service_technician_ids, aunque venga vacía = se quitaron todos)
     * o, en pedidos anteriores a la columna (null), los de la cotización de origen.
     */
    public static function technicianIds(SalesOrder $order): array
    {
        if (self::hasTechnicianColumns()) {
            $raw = $order->getAttribute('service_technician_ids');
            if ($raw !== null) {
                return self::normalizeTechnicianIds($raw);
            }
            if ($order->technician_user_id) {
                return [(int) $order->technician_user_id];
            }
        }

        return self::quoteTechnicianIds($order->quote);
    }

    /**
     * Servicio técnico ya generado para el pedido: el ligado en el flujo de documentos (pedido → servicio) o,
     * si no hay, el generado desde su cotización (from_quote_id). Los cancelados no cuentan.
     */
    public function serviceFor(SalesOrder $order): ?TechnicalService
    {
        $base = fn () => TechnicalService::query()->where(fn ($w) => $w->whereNull('status')->orWhere('status', '<>', 'cancelled'));
        if (Schema::hasTable('document_links')) {
            $ids = DB::table('document_links')->where('from_type', 'sales_order')->where('from_id', $order->id)
                ->where('to_type', 'technical_service')->pluck('to_id');
            if ($ids->isNotEmpty() && ($s = $base()->whereIn('id', $ids)->orderBy('id')->first())) {
                return $s;
            }
        }

        return $order->quote_id ? $base()->where('from_quote_id', $order->quote_id)->orderBy('id')->first() : null;
    }

    /**
     * «Generar servicio» (Pedidos v2): crea el servicio técnico (orden de servicio, borrador en el paso 1 del
     * asistente de Servicios técnicos) con TechnicalServiceService::store — el mismo alta del módulo — para el
     * cliente del pedido, ligado a la cotización de origen (from_quote_id) y al pedido (flujo de documentos), con
     * los datos de servicio de la cotización (tipo, fecha, hora, duración, dirección) y los técnicos del pedido
     * (service_technicians). Si ya hay uno, no duplica: lo devuelve con created = false (y lo liga al pedido).
     *
     * @return array{0: TechnicalService, 1: bool}
     * @throws ValidationException si el pedido no tiene cliente, está cancelado o no hay tipo de servicio.
     */
    public function generateService(SalesOrder $order, array $options = []): array
    {
        return DB::transaction(function () use ($order, $options) {
            $order = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->load('quote');

            if ($existing = $this->serviceFor($order)) {
                $this->linkService($order, $existing);

                return [$existing, false];
            }
            if ($order->status === 'cancelado') {
                throw ValidationException::withMessages(['order' => 'El pedido está cancelado; no se genera servicio.']);
            }
            if (! $order->customer_id) {
                throw ValidationException::withMessages(['customer_id' => 'El pedido necesita un cliente para generar el servicio.']);
            }

            $q = $order->quote;
            $typeId = $options['service_type_id'] ?? ($q?->service_type_id)
                ?? \App\Models\ServiceType::active()->orderBy('name')->value('id');
            if (! $typeId) {
                throw ValidationException::withMessages(['service_type_id' => 'No hay tipos de servicio dados de alta; crea uno en Servicios técnicos.']);
            }
            $duration = $q?->service_duration ? (preg_match('/\d+(?:[.,]\d+)?/', (string) $q->service_duration, $m) ? str_replace(',', '.', $m[0]) : null) : null;
            $svcLines = $q ? $q->items()->whereNull('product_id')->orderBy('sort_order')->pluck('product_name')->filter()->all() : [];
            $description = 'Servicio del pedido ' . $order->order_number . ($q ? ' (cotización ' . $q->quote_number . ')' : '') . '.'
                . ($svcLines ? ' Partidas de servicio: ' . implode(', ', $svcLines) . '.' : '');
            $address = $q?->service_address_id ? \App\Services\Quotes\QuoteV2Presenter::addressLabel($q->service_address_id) : null;
            $userId = auth()->user() instanceof User ? (int) auth()->id() : null;

            $ts = app(TechnicalServiceService::class);
            $service = $ts->store([
                'customer_id' => $order->customer_id,
                'service_type_id' => $typeId,
                'service_date' => ($q?->service_date ?? null) ? Carbon::parse($q->service_date)->toDateString() : today()->toDateString(),
                'service_time' => $q?->service_time ? substr((string) $q->service_time, 0, 5) : null,
                'estimated_duration' => $duration,
                'priority' => 'normal',
                'description' => $description,
                'address' => $address !== null ? mb_substr($address, 0, 255) : null,
                'from_quote_id' => $order->quote_id,
            ], $userId);

            $techs = self::technicianIds($order);
            if ($techs) {
                $valid = User::whereIn('id', $techs)->pluck('id')->map(fn ($id) => (int) $id)->all();
                $techs = array_values(array_filter($techs, fn ($id) => in_array($id, $valid, true)));
            }
            if ($techs) {
                $ts->syncTechnicians($service, $techs);
            }

            $this->linkService($order, $service);

            return [$service->fresh(), true];
        });
    }

    private function linkService(SalesOrder $order, TechnicalService $service): void
    {
        try {
            \App\Services\Erp\DocumentFlow::link($order, $service);
        } catch (\Throwable $e) {
            report($e);
        }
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
                    // Sin fecha propia, la posición toma la entrega general de la cotización.
                    'delivery_date' => ($it->delivery_date ?? null) ? Carbon::parse($it->delivery_date)->toDateString()
                        : ($quote->delivery_date ? Carbon::parse($quote->delivery_date)->toDateString() : null),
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

            // Técnicos: los del payload (Pedidos v2) o los de la cotización.
            $attrs += self::technicianAttrs(array_key_exists('technician_ids', $overrides)
                ? (array) $overrides['technician_ids'] : self::quoteTechnicianIds($quote));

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
            ] + self::technicianAttrs((array) ($data['technician_ids'] ?? [])));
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
            if (array_key_exists('technician_ids', $data)) {
                $header += self::technicianAttrs((array) ($data['technician_ids'] ?? []));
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
                ] + (! empty($options['delivery_number']) && self::hasRequisitionColumns() ? ['delivery_number' => $options['delivery_number']] : []));
            }

            $item->salesOrder->recalculateStatus();

            return $delivery;
        });
    }

    /** Folio de la siguiente entrega de la requisición: ENT-AAAA-NNNN-n (n = consecutivo dentro de la requisición). */
    public static function nextDeliveryNumber(SalesOrder $order): string
    {
        $base = preg_replace('/^[A-Z]+-/', 'ENT-', (string) $order->order_number);
        $n = (int) SalesOrderDelivery::whereIn('sales_order_item_id', $order->items()->pluck('id'))
            ->whereNotNull('delivery_number')->distinct()->count('delivery_number');

        return $base . '-' . ($n + 1);
    }

    /**
     * «Crear entrega (parcial)» de Requisiciones v2: una entrega con varias posiciones (cantidad ≤ pendiente cada una),
     * misma fecha, almacén de salida y remisión. Solo con orden de compra (En orden de compra / Entregada
     * parcialmente). Registra cada línea con registerDelivery (inventario y estado recalculado) bajo un mismo folio.
     *
     * @param  array<int, array{item_id:int, quantity:int}>  $lines
     * @return string folio de la entrega
     */
    public function createDelivery(SalesOrder $order, array $lines, array $options): string
    {
        return DB::transaction(function () use ($order, $lines, $options) {
            $order = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $order->canDeliver()) {
                throw ValidationException::withMessages(['lines' => 'Crear entrega: disponible cuando la requisición ya tiene su orden de compra.']);
            }
            $ids = $order->items()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $errors = [];
            $todo = [];
            foreach (array_values($lines) as $k => $l) {
                $qty = (int) ($l['quantity'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                $idx = array_search((int) ($l['item_id'] ?? 0), $ids, true);
                if ($idx === false) {
                    $errors["lines.$k.item_id"][] = 'La posición ya no pertenece a esta requisición.';
                    continue;
                }
                $pos = ($idx + 1) * 10;
                $item = SalesOrderItem::whereKey($ids[$idx])->lockForUpdate()->firstOrFail();
                if ($qty > $item->pending) {
                    $errors["lines.$k.quantity"][] = "Pos. $pos: la cantidad ($qty) no puede ser mayor a la pendiente ({$item->pending}).";
                    continue;
                }
                $todo[] = [$item, $qty];
            }
            if (! $errors && ! $todo) {
                $errors['lines'][] = 'Escribe la cantidad a entregar de al menos una posición.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            $number = self::nextDeliveryNumber($order);
            foreach ($todo as [$item, $qty]) {
                $this->registerDelivery($item, $qty, $options + ['delivery_number' => $number]);
            }

            return $number;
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

        if ($status === SalesOrder::ST_REVISION) {
            if (! in_array($order->status, [SalesOrder::ST_APPROVED, SalesOrder::ST_LEGACY_APPROVED, SalesOrder::ST_REJECTED, SalesOrder::ST_CANCELLED, SalesOrder::ST_REVISION], true)) {
                throw ValidationException::withMessages(['status' => 'Solo regresa a Revisión una requisición Aprobada, Rechazada o Cancelada sin orden de compra ni entregas.']);
            }
            if (self::hasPurchaseOrder($order) || $order->items()->where('quantity_delivered', '>', 0)->exists()) {
                throw ValidationException::withMessages(['status' => 'La requisición ya tiene orden de compra o entregas; no regresa a Revisión.']);
            }
        }

        return DB::transaction(function () use ($order, $status, $reason) {
            $attrs = ['status' => $status];
            if ($status === SalesOrder::ST_REVISION && self::hasRequisitionColumns()) {
                $attrs += ['reject_reason' => null, 'approved_at' => null, 'approved_by_user_id' => null];
            }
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
