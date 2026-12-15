<?php

namespace App\Services\Orders;

use App\Models\Customer;
use App\Models\Products;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Services\Quotes\QuoteV2Presenter;
use App\Services\SalesOrderService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pedidos v2 — arma los datos JSON de la Vista general (filas + KPIs) y del documento Crear/Editar
 * (window.QV2_ORDER_DOC). Solo lectura; el guardado va por SalesOrderService.
 *
 * Precio de líneas viejas (unit_price null): se lee de la partida de la cotización (quote_item_id o, si no hay,
 * por producto en la cotización origen); sin fuente → null («—»). Entregas anteriores a sales_order_deliveries:
 * legacy_delivered = quantity_delivered − suma de entregas registradas.
 */
class OrderPresenter
{
    /**
     * Estado mostrado de la requisición → [etiqueta, tono] (orden del flujo). «borrador» no está en el enum: sale
     * de is_draft (solo registros viejos). en_preparacion (valor viejo) se muestra como «aprobado».
     * Colores del diseño: Revisión ámbar, Aprobada verde, Rechazada roja, En orden de compra azul.
     */
    public const STATUS = [
        'pendiente' => ['Revisión', 'warn'],
        'aprobado' => ['Aprobada', 'ok'],
        'rechazado' => ['Rechazada', 'bad'],
        'en_orden_compra' => ['En orden de compra', 'info'],
        'parcialmente_entregado' => ['Entregada parcialmente', 'brand'],
        'entregado' => ['Entregada', 'ok'],
        'cancelado' => ['Cancelada', 'bad'],
        'borrador' => ['Borrador', 'neu'],
    ];

    /** Valores guardados que caen en cada estado mostrado (filtros). */
    public static function storedStatuses(string $display): array
    {
        return $display === 'aprobado' ? ['aprobado', 'en_preparacion'] : [$display];
    }

    /** Situación de la posición → [etiqueta, tono]. */
    public const SITUATION = [
        'pendiente' => ['Pendiente', 'neu'],
        'parcial' => ['Parcial', 'warn'],
        'completo' => ['Completo', 'ok'],
        'atrasado' => ['Atrasado', 'bad'],
        'cancelado' => ['Cancelado', 'bad'],
    ];

    public static function statuses(): array
    {
        return collect(self::STATUS)->except('borrador')->map(fn ($v, $k) => ['key' => $k, 'label' => $v[0], 'tone' => $v[1]])->values()->all();
    }

    public static function displayStatus(SalesOrder $o): string
    {
        if (($o->is_draft ?? false) && $o->status !== 'cancelado') {
            return 'borrador';
        }

        return $o->status === 'en_preparacion' ? 'aprobado' : (string) $o->status;
    }

    public static function statusChip(string $key): array
    {
        return self::STATUS[$key] ?? [$key, 'neu'];
    }

    public static function customerName(?Customer $c): ?string
    {
        if (! $c) {
            return null;
        }

        return $c->company ?: trim($c->first_name . ' ' . $c->last_name);
    }

    /** Almacenes activos (y los inactivos pedidos por id) → [id => {id, code, name}]. */
    public static function warehouses(array $extraIds = []): array
    {
        if (! Schema::hasTable('warehouses')) {
            return [];
        }
        $rows = DB::table('warehouses')->where(fn ($w) => $w->where('is_active', true)->orWhereIn('id', $extraIds ?: [0]))->orderBy('id')->get();
        $out = [];
        foreach ($rows as $w) {
            $out[(int) $w->id] = ['id' => (int) $w->id, 'code' => QuoteV2Presenter::warehouseCode($w), 'name' => $w->name, 'active' => (bool) $w->is_active];
        }

        return $out;
    }

    /**
     * Precio de respaldo de las líneas sin unit_price: [item_id => ['unit_price'=>, 'discount_percent'=>]].
     * @param  Collection<int, SalesOrder>  $orders  con items cargados
     */
    public static function legacyPrices(Collection $orders): array
    {
        $items = $orders->flatMap(fn ($o) => $o->items->map(fn ($i) => [$o, $i]))
            ->filter(fn ($p) => $p[1]->unit_price === null);
        if ($items->isEmpty()) {
            return [];
        }
        $quoteIds = $items->map(fn ($p) => $p[0]->quote_id)->filter()->unique()->values();
        $qItemIds = $items->map(fn ($p) => $p[1]->quote_item_id)->filter()->unique()->values();
        $quoteItems = DB::table('quote_items')
            ->where(fn ($w) => $w->whereIn('quote_id', $quoteIds->all() ?: [0])->orWhereIn('id', $qItemIds->all() ?: [0]))
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'quote_id', 'product_id', 'unit_price', 'discount_percent']);
        $byId = $quoteItems->keyBy('id');
        $byProduct = [];
        foreach ($quoteItems as $qi) {
            if ($qi->product_id) {
                $byProduct[$qi->quote_id . ':' . $qi->product_id] ??= $qi;
            }
        }
        $out = [];
        foreach ($items as [$o, $i]) {
            $src = ($i->quote_item_id ? ($byId[$i->quote_item_id] ?? null) : null)
                ?? ($o->quote_id && $i->product_id ? ($byProduct[$o->quote_id . ':' . $i->product_id] ?? null) : null);
            if ($src) {
                $out[$i->id] = ['unit_price' => (float) $src->unit_price, 'discount_percent' => (float) $src->discount_percent];
            }
        }

        return $out;
    }

    /** Precio y descuento efectivos de una línea (propio o de la cotización). */
    public static function price(SalesOrderItem $i, array $legacy): array
    {
        if ($i->unit_price !== null) {
            return [(float) $i->unit_price, $i->discount_percent !== null ? (float) $i->discount_percent : 0.0];
        }
        if (isset($legacy[$i->id])) {
            return [$legacy[$i->id]['unit_price'], $legacy[$i->id]['discount_percent']];
        }

        return [null, null];
    }

    public static function amount(?float $price, ?float $disc, int $qty): ?float
    {
        return $price === null ? null : round($qty * $price * (1 - (($disc ?? 0) / 100)), 2);
    }

    /** Tasa de IVA del pedido: la de la cotización origen o la general. */
    public static function taxRate(SalesOrder $o): float
    {
        $rate = $o->quote_id ? ($o->relationLoaded('quote') ? $o->quote?->tax_rate : Quote::whereKey($o->quote_id)->value('tax_rate')) : null;

        return $rate !== null ? (float) $rate : (float) Products::ivaRate();
    }

    /** {subtotal, tax, total, priced_lines, lines} (null si ninguna línea tiene precio). */
    public static function totals(SalesOrder $o, array $legacy): array
    {
        $sub = 0.0;
        $priced = 0;
        foreach ($o->items as $i) {
            [$p, $d] = self::price($i, $legacy);
            if ($p !== null) {
                $sub += self::amount($p, $d, (int) $i->quantity_ordered);
                $priced++;
            }
        }
        if (! $priced) {
            return ['subtotal' => null, 'tax' => null, 'total' => null, 'tax_rate' => self::taxRate($o), 'priced_lines' => 0, 'lines' => $o->items->count()];
        }
        $rate = self::taxRate($o);
        $tax = round($sub * $rate / 100, 2);

        return ['subtotal' => round($sub, 2), 'tax' => $tax, 'total' => round($sub + $tax, 2), 'tax_rate' => $rate, 'priced_lines' => $priced, 'lines' => $o->items->count()];
    }

    public static function situation(SalesOrderItem $i, SalesOrder $o): array
    {
        $key = in_array($o->status, ['cancelado', 'rechazado'], true) ? 'cancelado'
            : ($i->quantity_delivered >= $i->quantity_ordered ? 'completo'
                : ($i->delivery_date && $i->delivery_date->lt(today()) ? 'atrasado'
                    : ($i->quantity_delivered > 0 ? 'parcial' : 'pendiente')));
        [$label, $tone] = self::SITUATION[$key];

        return ['key' => $key, 'label' => $label, 'tone' => $tone];
    }

    /** Fila de la Vista general. */
    public static function row(SalesOrder $o, array $legacy, array $wh): array
    {
        $st = self::displayStatus($o);
        [$label, $tone] = self::statusChip($st);
        $ordered = (int) $o->items->sum('quantity_ordered');
        $delivered = (int) $o->items->sum(fn ($i) => min($i->quantity_delivered, $i->quantity_ordered));
        $totals = self::totals($o, $legacy);

        return [
            'id' => $o->id,
            'order_number' => $o->order_number,
            'status' => $st,
            'status_label' => $label,
            'status_tone' => $tone,
            'is_draft' => (bool) $o->is_draft,
            'customer' => $o->customer ? ['id' => $o->customer->id, 'name' => self::customerName($o->customer)] : null,
            'quote' => $o->quote ? ['id' => $o->quote->id, 'number' => $o->quote->quote_number] : null,
            'po_number' => $o->customerPurchaseOrder?->po_number,
            'warehouse_code' => $o->warehouse_id ? ($wh[$o->warehouse_id]['code'] ?? null) : null,
            'delivery_date' => $o->delivery_date?->format('Y-m-d'),
            'created_at' => $o->created_at?->format('Y-m-d'),
            'lines' => $o->items->count(),
            'qty_ordered' => $ordered,
            'qty_delivered' => $delivered,
            'qty_pending' => max(0, $ordered - $delivered),
            'progress_pct' => $ordered > 0 ? (int) floor($delivered * 100 / $ordered) : 0,
            'total' => $totals['total'],
            'currency' => $o->currency ?: ($o->quote?->currency ?: 'MXN'),
            'created_by' => $o->createdBy ? QuoteV2Presenter::userName($o->createdBy) : null,
            'purchase_order' => self::purchaseOrderChip($o),
        ];
    }

    /** Órdenes de compra ligadas a la requisición (purchase_orders.sales_order_id), si ya corrió la migración. */
    public static function purchaseOrders(SalesOrder $o): \Illuminate\Support\Collection
    {
        if (! SalesOrderService::hasRequisitionColumns() || ! Schema::hasColumn('purchase_orders', 'sales_order_id')) {
            return collect();
        }

        return $o->relationLoaded('purchaseOrders') ? $o->purchaseOrders : $o->purchaseOrders()->with(['supplier', 'items'])->get();
    }

    /** Primera OC de la requisición para la columna «Orden de compra»: {id, number, count}. */
    public static function purchaseOrderChip(SalesOrder $o): ?array
    {
        $pos = self::purchaseOrders($o);
        if ($pos->isEmpty()) {
            return null;
        }
        $first = $pos->first();

        return ['id' => $first->id, 'number' => $first->po_number, 'count' => $pos->count()];
    }

    public const PO_STATUS = ['pending' => ['Pendiente', 'warn'], 'accepted' => ['Aceptada', 'ok'], 'rejected' => ['Rechazada', 'bad']];

    /**
     * Estado visible de una OC en Requisiciones v2. En purchase_orders solo hay pending/accepted/rejected y
     * «Aceptar» en Compras ES la recepción (PurchaseOrderService::applyStockReceipt da la entrada al inventario).
     * v2 no recibe mercancía: si la requisición ya se entregó y la OC sigue pendiente, se dice tal cual
     * («Sin recepción · requisición entregada») en vez de «Pendiente», y la sugerencia lleva a Compras.
     *
     * @return array{0: string, 1: string, 2: ?string} [etiqueta, tono, sugerencia]
     */
    public static function poStatus(?string $poStatus, ?string $orderStatus): array
    {
        if ($poStatus === 'accepted') {
            return ['Recibida', 'ok', 'Aceptada en Compras: la mercancía ya entró al inventario'];
        }
        if ($poStatus === 'rejected') {
            return ['Rechazada', 'bad', 'El proveedor la rechazó'];
        }
        if ($poStatus === 'pending' && $orderStatus === SalesOrder::ST_DELIVERED) {
            return ['Sin recepción · requisición entregada', 'warn', 'Acepta la OC en Compras para registrar la entrada al inventario'];
        }
        if ($poStatus === 'pending' && $orderStatus === SalesOrder::ST_PARTIAL) {
            return ['Pendiente · entregas parciales', 'warn', 'Acepta la OC en Compras al recibir la mercancía'];
        }
        [$l, $t] = self::PO_STATUS[$poStatus] ?? [$poStatus ?: 'Pendiente', 'neu'];

        return [$l === 'Pendiente' ? 'Pendiente (proveedor)' : $l, $t, $poStatus === 'pending' ? 'Esperando al proveedor; se recibe al aceptarla en Compras' : null];
    }

    /** OC para la pestaña «Órdenes de compra» de la ficha. */
    public static function purchaseOrderRows(SalesOrder $o): array
    {
        $href = \Illuminate\Support\Facades\Route::has('admin.purchase-orders.show');

        return self::purchaseOrders($o)->map(function ($po) use ($href, $o) {
            $po->loadMissing(['supplier', 'items']);
            [$label, $tone, $hint] = self::poStatus($po->status, $o->status);

            return [
                'id' => $po->id, 'number' => $po->po_number, 'status_hint' => $hint,
                'supplier' => $po->supplier ? ($po->supplier->company_name ?: $po->supplier->contact_name) : null,
                'supplier_id' => $po->supplier_id,
                'order_date' => $po->order_date?->format('Y-m-d'),
                'expected_date' => $po->expected_delivery_date?->format('Y-m-d'),
                'status' => $po->status, 'status_label' => $label, 'status_tone' => $tone,
                'total' => (float) $po->total, 'currency' => $po->currency,
                'payment_terms' => $po->payment_terms ?? null,
                'reference' => $po->internal_reference,
                'href' => $href ? route('admin.purchase-orders.show', $po->id) : null,
                'items' => $po->items->map(fn ($x) => [
                    'pos' => ((int) $x->sort_order + 1) * 10, 'sku' => $x->product_sku, 'name' => $x->product_name,
                    'quantity' => (int) $x->quantity, 'unit_price' => (float) $x->unit_price, 'amount' => (float) $x->line_total,
                    'sales_order_item_id' => $x->sales_order_item_id ?? null,
                ])->values()->all(),
            ];
        })->values()->all();
    }

    /** Posición del documento (Crear/Editar/Ver). */
    public static function item(SalesOrderItem $i, SalesOrder $o, array $legacy, array $wh): array
    {
        [$price, $disc] = self::price($i, $legacy);
        $deliveries = $i->relationLoaded('deliveries') ? $i->deliveries : collect();
        $registered = (int) $deliveries->sum('quantity');

        return [
            'id' => $i->id,
            'quote_item_id' => $i->quote_item_id,
            'product_id' => $i->product_id,
            'sku' => $i->product_sku,
            'name' => $i->product_name,
            'unit' => $i->unit ?: ($i->product?->stock_unit ?: 'pieza'),
            'qty_ordered' => (int) $i->quantity_ordered,
            'qty_delivered' => (int) $i->quantity_delivered,
            'qty_pending' => (int) $i->pending,
            'warehouse_id' => $i->warehouse_id ? (int) $i->warehouse_id : null,
            'warehouse_code' => $i->warehouse_id ? ($wh[$i->warehouse_id]['code'] ?? null) : null,
            'delivery_date' => $i->delivery_date?->format('Y-m-d'),
            'unit_price' => $price,
            'discount_percent' => $disc,
            'amount' => self::amount($price, $disc, (int) $i->quantity_ordered),
            'price_from_quote' => $i->unit_price === null && $price !== null,
            'situation' => self::situation($i, $o),
            'deliveries' => $deliveries->map(fn ($d) => [
                'id' => $d->id,
                'number' => $d->delivery_number ?? null,
                'quantity' => (int) $d->quantity,
                'delivered_on' => $d->delivered_on?->format('Y-m-d'),
                'remision' => $d->remision,
                'warehouse_code' => $d->warehouse_id ? ($wh[$d->warehouse_id]['code'] ?? null) : null,
                'notes' => $d->notes,
                'user' => $d->user ? QuoteV2Presenter::userName($d->user) : null,
            ])->values()->all(),
            'legacy_delivered' => max(0, (int) $i->quantity_delivered - $registered),
            'locked' => $i->quantity_delivered > 0,
        ];
    }

    public static function load(SalesOrder $o): SalesOrder
    {
        return $o->loadMissing(['customer', 'quote', 'createdBy', 'contact', 'customerPurchaseOrder', 'items.product', 'items.deliveries.user']);
    }

    /** Estado del pedido para el documento. */
    public static function orderState(SalesOrder $o): array
    {
        self::load($o);
        $wh = self::warehouses(array_filter(array_merge([$o->warehouse_id], $o->items->pluck('warehouse_id')->all())));
        $legacy = self::legacyPrices(collect([$o]));
        $st = self::displayStatus($o);
        [$label, $tone] = self::statusChip($st);

        return [
            'id' => $o->id,
            'order_number' => $o->order_number,
            'status' => $st,
            'raw_status' => $o->status,
            'status_label' => $label,
            'status_tone' => $tone,
            'is_draft' => (bool) $o->is_draft,
            'cancel_reason' => $o->cancel_reason,
            'reject_reason' => $o->reject_reason ?? null,
            'approved_at' => ($o->approved_at ?? null) ? $o->approved_at->format('Y-m-d H:i') : null,
            'purchase_orders' => self::purchaseOrderRows($o),
            'created_at' => $o->created_at?->format('Y-m-d'),
            'updated_at' => $o->updated_at?->toIso8601String(),
            'created_by' => ['id' => $o->created_by_user_id, 'name' => $o->createdBy ? QuoteV2Presenter::userName($o->createdBy) : null],
            'customer' => $o->customer ? self::customerChip($o->customer) : null,
            'contact' => $o->contact ? ['id' => $o->contact->id, 'label' => $o->contact->name, 'email' => $o->contact->email, 'phone' => $o->contact->phone] : null,
            'quote' => $o->quote ? ['id' => $o->quote->id, 'number' => $o->quote->quote_number, 'status' => $o->quote->status, 'accepted_at' => $o->quote->accepted_at?->toDateString()] : null,
            'quote_id' => $o->quote_id,
            'project_id' => $o->project_id,
            'customer_purchase_order' => $o->customerPurchaseOrder ? ['id' => $o->customerPurchaseOrder->id, 'label' => $o->customerPurchaseOrder->po_number, 'po_number' => $o->customerPurchaseOrder->po_number] : null,
            'customer_purchase_order_id' => $o->customer_purchase_order_id,
            'warehouse_id' => $o->warehouse_id ? (int) $o->warehouse_id : null,
            'warehouse' => $o->warehouse_id ? ($wh[$o->warehouse_id] ?? null) : null,
            'delivery_date' => $o->delivery_date?->format('Y-m-d'),
            'internal_note' => $o->internal_note,
            'notes' => $o->notes,
            'currency' => $o->currency ?: ($o->quote?->currency ?: 'MXN'),
            'items' => $o->items->map(fn ($i) => self::item($i, $o, $legacy, $wh))->values()->all(),
            'totals' => self::totals($o, $legacy),
        ] + self::technicianState(SalesOrderService::technicianIds($o)) + [
            'service' => self::serviceChip(app(SalesOrderService::class)->serviceFor($o)),
            'service_items' => $o->quote_id ? (int) DB::table('quote_items')->where('quote_id', $o->quote_id)->whereNull('product_id')->count() : 0,
        ];
    }

    /** Técnicos del servicio para el documento: ids + chips {id, name, code} (mismo formato que Cotizaciones v2). */
    public static function technicianState(array $ids): array
    {
        $chips = QuoteV2Presenter::technicianChips($ids);

        return ['service_technician_ids' => array_values(array_map('intval', $ids)), 'service_technicians' => $chips, 'technicians' => $chips];
    }

    /** Servicio técnico generado para el pedido (o null): folio, estado y liga. */
    public static function serviceChip(?\App\Models\TechnicalService $s): ?array
    {
        if (! $s) {
            return null;
        }

        return [
            'id' => $s->id, 'number' => $s->service_number, 'status' => $s->status, 'status_label' => $s->status_label,
            'href' => \Illuminate\Support\Facades\Route::has('admin.technical-services.show') ? route('admin.technical-services.show', $s->id) : null,
        ];
    }

    public static function customerChip(Customer $c): array
    {
        return ['id' => $c->id, 'label' => self::customerName($c), 'name' => trim($c->first_name . ' ' . $c->last_name), 'company' => $c->company, 'rfc' => $c->rfc];
    }

    /** Estado en blanco (Crear sin cotización). */
    public static function blankState(): array
    {
        return [
            'id' => null, 'order_number' => null, 'status' => null, 'raw_status' => null, 'status_label' => null, 'status_tone' => null,
            'is_draft' => false, 'cancel_reason' => null, 'created_at' => null, 'updated_at' => null, 'created_by' => null,
            'customer' => null, 'contact' => null, 'quote' => null, 'quote_id' => null, 'project_id' => null,
            'customer_purchase_order' => null, 'customer_purchase_order_id' => null, 'warehouse_id' => null, 'warehouse' => null,
            'delivery_date' => null, 'internal_note' => null, 'notes' => null, 'currency' => 'MXN', 'items' => [], 'totals' => null,
        ];
    }

    /**
     * Estado prellenado desde una cotización (Crear con referencia): mismo mapeo que
     * SalesOrderService::createFromQuote (solo partidas de producto; almacén de la partida o de la cabecera).
     */
    public static function fromQuoteState(Quote $q): array
    {
        $q->loadMissing(['items.product', 'customer']);
        $wh = self::warehouses();
        $headerWh = $q->warehouse_id ? (int) $q->warehouse_id : null;
        $contact = $q->contact_id ? \App\Models\CustomerContact::find($q->contact_id) : null;
        $poId = Schema::hasTable('customer_purchase_orders') ? DB::table('customer_purchase_orders')->where('quote_id', $q->id)->orderByDesc('id')->first(['id', 'po_number']) : null;
        $items = $q->items->filter(fn ($i) => $i->product_id !== null)->values()->map(function ($it) use ($wh, $headerWh) {
            $whId = $it->warehouse_id ? (int) $it->warehouse_id : $headerWh;
            $price = (float) $it->unit_price;
            $disc = (float) $it->discount_percent;

            return [
                'id' => null,
                'quote_item_id' => $it->id,
                'product_id' => $it->product_id,
                'sku' => $it->product_sku,
                'name' => $it->product_name,
                'unit' => $it->product?->stock_unit ?: 'pieza',
                'qty_ordered' => (int) $it->quantity,
                'qty_delivered' => 0,
                'qty_pending' => (int) $it->quantity,
                'warehouse_id' => $whId,
                'warehouse_code' => $whId ? ($wh[$whId]['code'] ?? null) : null,
                'delivery_date' => $it->delivery_date?->format('Y-m-d'),
                'unit_price' => $price,
                'discount_percent' => $disc,
                'amount' => self::amount($price, $disc, (int) $it->quantity),
                'price_from_quote' => false,
                'situation' => ['key' => 'pendiente', 'label' => 'Pendiente', 'tone' => 'neu'],
                'deliveries' => [],
                'legacy_delivered' => 0,
                'locked' => false,
            ];
        });
        $dates = $items->pluck('delivery_date')->filter()->sort()->values();

        return array_merge(self::blankState(), [
            'customer' => $q->customer ? self::customerChip($q->customer) : null,
            'contact' => $contact ? ['id' => $contact->id, 'label' => $contact->name, 'email' => $contact->email, 'phone' => $contact->phone] : null,
            'quote' => ['id' => $q->id, 'number' => $q->quote_number, 'status' => $q->status, 'accepted_at' => $q->accepted_at?->toDateString()],
            'quote_id' => $q->id,
            'project_id' => $q->project_id,
            'customer_purchase_order' => $poId ? ['id' => (int) $poId->id, 'label' => $poId->po_number, 'po_number' => $poId->po_number] : null,
            'customer_purchase_order_id' => $poId ? (int) $poId->id : null,
            'warehouse_id' => $headerWh,
            'warehouse' => $headerWh ? ($wh[$headerWh] ?? null) : null,
            'delivery_date' => $dates->last(),
            'currency' => $q->currency ?: 'MXN',
            'items' => $items->all(),
            'service_items' => $q->items->filter(fn ($i) => $i->product_id === null)->count(),
        ], self::technicianState(SalesOrderService::quoteTechnicianIds($q)));
    }

    /** Arreglo completo window.QV2_ORDER_DOC (sin urls: las pone el controlador). */
    public static function document(?SalesOrder $o, string $mode, User $user, ?array $state = null): array
    {
        return [
            'mode' => $mode,
            'today' => now()->toDateString(),
            'order' => $state ?? ($o ? self::orderState($o) : self::blankState()),
            'can' => [
                'create' => $user->hasPermission('sales-orders', 'create'),
                'edit' => $user->hasPermission('sales-orders', 'edit'),
                'delete' => $user->hasPermission('sales-orders', 'delete'),
                'deliver' => $user->hasPermission('sales-orders', 'edit'),
                'is_admin' => $user->isAdmin(),
            ],
            'catalogs' => [
                'statuses' => self::statuses(),
                'warehouses' => array_values(self::warehouses()),
                'manual_statuses' => SalesOrderService::MANUAL_STATUSES,
            ],
        ];
    }
}
