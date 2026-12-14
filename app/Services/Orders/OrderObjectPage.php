<?php

namespace App\Services\Orders;

use App\Models\Quote;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Erp\DocumentFlow;
use App\Services\Quotes\QuoteV2Presenter;
use App\Services\SalesOrderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Requisición (antes Pedido) en «modo ver» (PedidoVer.dc.html): arma TODO lo que pinta resources/views/admin/orders-v2/ver/show.blade.php
 * ($page). La vista solo recorre este arreglo. Un dato sin fuente real va en null y la vista lo pinta «—».
 * Forma acordada con la vista: scratchpad/orders-ver-shape.md (comentario al inicio de ver/show.blade.php).
 */
class OrderObjectPage
{
    /** Textos del diálogo «Cambiar estado» (CS del diseño). */
    private const STATUS_HINTS = [
        'pendiente' => 'Regresa a revisión (sin orden de compra)',
        'aprobado' => 'Usa «Aprobar» en la barra',
        'rechazado' => 'Usa «Rechazar…» (motivo F4)',
        'en_orden_compra' => 'Automático al crear la orden de compra',
        'parcialmente_entregado' => 'Lo calcula el sistema con las entregas',
        'entregado' => 'Lo calcula el sistema al entregar todo',
        'cancelado' => 'Pide motivo · la requisición ya no se surte',
    ];

    /** Escalones del flujo de estados (PD_FLOW del diseño). */
    private const FLOW = ['pendiente', 'aprobado', 'en_orden_compra', 'parcialmente_entregado', 'entregado'];

    private SalesOrder $o;
    private ?User $user;
    private array $state;
    private array $wh;
    private array $legacy;

    public static function build(SalesOrder $order, array $ctx = []): array
    {
        return (new self($order, $ctx))->payload();
    }

    private function __construct(SalesOrder $order, array $ctx)
    {
        $this->o = OrderPresenter::load($order);
        $this->user = $ctx['user'] ?? (auth()->user() instanceof User ? auth()->user() : null);
        $this->state = OrderPresenter::orderState($order);
        $this->legacy = OrderPresenter::legacyPrices(collect([$order]));
        $ids = array_merge([$order->warehouse_id], $order->items->pluck('warehouse_id')->all(),
            $order->items->flatMap(fn ($i) => $i->deliveries->pluck('warehouse_id'))->all());
        $this->wh = OrderPresenter::warehouses(array_values(array_filter($ids)));
    }

    public static function date($d, bool $time = false): ?string
    {
        if (! $d) {
            return null;
        }
        $c = $d instanceof Carbon ? $d : Carbon::parse($d);

        // DD/MM/AAAA (todo Ventas y CRM), con « HH:MM» si lleva hora.
        return $c->format('d/m/Y') . ($time ? ' ' . $c->format('H:i') : '');
    }

    private function payload(): array
    {
        $o = $this->o;
        $s = $this->state;
        $canEdit = $this->user?->hasPermission('sales-orders', 'edit') ?? false;
        $cancelled = in_array($o->status, ['cancelado', 'rechazado'], true);
        $canPurchase = ($this->user?->hasPermission('purchase-orders', 'create') ?? false) && Route::has('admin.orders-v2.po.create');
        $purchase = $this->purchaseOrders();
        $itemsBlock = $this->items();
        $deliveries = $this->deliveries();
        $log = $this->log();

        return [
            'header' => $this->header(),
            'urls' => [
                'index' => route('admin.orders-v2.index'),
                'delivery' => $canEdit && $o->canDeliver() ? route('admin.orders-v2.deliveries', $o) : null,
                'status' => $canEdit ? route('admin.orders-v2.status', $o) : null,
                'approve' => $canEdit && $o->isRevision() ? route('admin.orders-v2.approve', $o) : null,
                'reject' => $canEdit && $o->isRevision() ? route('admin.orders-v2.reject', $o) : null,
                'purchaseOrder' => $canPurchase && $o->isApproved() ? route('admin.orders-v2.po.create', $o) : null,
                'purchaseOrders' => Route::has('admin.purchase-orders.index') ? route('admin.purchase-orders.index') : null,
                // «Generar servicio» (POST); con servicio ya generado el endpoint devuelve el existente.
                'service' => $canEdit && ! $cancelled && Route::has('admin.orders-v2.service') ? route('admin.orders-v2.service', $o) : null,
                'history' => Route::has('admin.system-logs.index') ? route('admin.system-logs.index', ['entity_type' => 'sales_order', 'entity_id' => $o->id]) : null,
                'print' => null,
                'classic' => route('admin.sales-orders.show', ['salesOrder' => $o->id, 'clasica' => 1]),
                'quotes' => Route::has('admin.quotes-v2.index') ? route('admin.quotes-v2.index') : null,
            ],
            'perm' => [
                'canEdit' => $canEdit,
                'canPurchase' => $canPurchase,
            ],
            'today' => today()->toDateString(),
            'tiles' => $this->tiles($itemsBlock),
            'tabs' => [
                ['key' => 'resumen', 'label' => 'Resumen'],
                ['key' => 'partidas', 'label' => 'Partidas', 'count' => count($itemsBlock['rows'])],
                // La OC va entre Partidas y Entregas (orden del flujo, PD_TAB_ORD del diseño).
                ['key' => 'ordenes', 'label' => 'Órdenes de compra', 'count' => count($purchase['rows'])],
                ['key' => 'entregas', 'label' => 'Entregas', 'count' => $deliveries['count']],
                ['key' => 'documentos', 'label' => 'Documentos'],
                ['key' => 'servicio', 'label' => 'Servicio técnico'],
                ['key' => 'registro', 'label' => 'Registro', 'count' => count($log['changes'])],
            ],
            'summary' => $this->summary($itemsBlock, $deliveries),
            'items' => $itemsBlock,
            'flow' => $this->flow($itemsBlock, $deliveries, $purchase),
            'purchase' => $purchase,
            'deliveries' => $deliveries,
            'rejectReasons' => collect(SalesOrderService::REJECT_REASONS)->map(fn ($t, $k) => [(string) $k, $t])->values()->all(),
            'warehouses' => array_values(array_map(fn ($w) => ['id' => $w['id'], 'code' => $w['code'], 'name' => $w['name']], array_filter(OrderPresenter::warehouses(), fn ($w) => $w['active']))),
            'flash' => session('status'),
            'documents' => $this->documents(),
            'service' => $this->service(),
            'log' => $log,
            'statuses' => $this->statuses(),
            // Estado del documento (mismo que QV2_ORDER_DOC.order) por si la vista lo necesita.
            'order' => $s,
        ];
    }

    private function quoteHref(?int $id): ?string
    {
        if (! $id) {
            return null;
        }
        if (\App\Support\SapQuotesUi::enabled($this->user) && Route::has('admin.quotes-v2.show')) {
            return route('admin.quotes-v2.show', $id);
        }

        return Route::has('admin.quotes.show') ? route('admin.quotes.show', $id) : null;
    }

    private function customerHref(?int $id): ?string
    {
        if (! $id) {
            return null;
        }
        if (class_exists(\App\Support\SapClientsUi::class) && \App\Support\SapClientsUi::enabled($this->user) && Route::has('admin.clients-v2.show')) {
            return route('admin.clients-v2.show', $id);
        }

        return Route::has('admin.clients.edit') ? route('admin.clients.edit', $id) : null;
    }

    private function header(): array
    {
        $o = $this->o;
        $s = $this->state;
        $lastLog = Schema::hasTable('system_logs')
            ? \App\Models\SystemLog::where('entity_type', 'sales_order')->where('entity_id', $o->id)->orderByDesc('id')->first()
            : null;
        $po = $o->customerPurchaseOrder;

        return [
            'id' => $o->id,
            'number' => $o->order_number,
            'status' => ['key' => $s['status'], 'label' => $s['status_label'], 'tone' => $s['status_tone']],
            'isDraft' => (bool) $o->is_draft,
            'cancelReason' => $o->cancel_reason,
            'rejectReason' => $o->reject_reason ?? null,
            'customer' => $o->customer ? [
                'id' => $o->customer->id, 'name' => OrderPresenter::customerName($o->customer), 'rfc' => $o->customer->rfc,
                'href' => $this->customerHref($o->customer->id),
            ] : null,
            'quote' => $o->quote ? [
                'id' => $o->quote->id, 'number' => $o->quote->quote_number, 'href' => $this->quoteHref($o->quote->id),
                'date' => self::date($o->quote->accepted_at ?? $o->quote->created_at),
            ] : null,
            'po' => $po ? ['number' => $po->po_number, 'href' => Route::has('admin.customer-purchase-orders.download') ? route('admin.customer-purchase-orders.download', $po->id) : null] : null,
            'warehouse' => $o->warehouse_id && isset($this->wh[$o->warehouse_id]) ? ['code' => $this->wh[$o->warehouse_id]['code'], 'name' => $this->wh[$o->warehouse_id]['name']] : null,
            'updated' => self::date($o->updated_at, true),
            'updatedBy' => $lastLog && $lastLog->performed_by_user_id ? QuoteV2Presenter::userName(User::find($lastLog->performed_by_user_id)) : ($o->createdBy ? QuoteV2Presenter::userName($o->createdBy) : null),
            'currency' => $s['currency'],
        ];
    }

    private function items(): array
    {
        $rows = [];
        $tot = ['lines' => 0, 'qty_ordered' => 0, 'qty_delivered' => 0, 'qty_pending' => 0, 'progress_pct' => 0, 'amount' => null];
        foreach ($this->state['items'] as $k => $it) {
            $delivered = min($it['qty_delivered'], $it['qty_ordered']);
            $rows[] = [
                'id' => $it['id'],
                'pos' => (string) (($k + 1) * 10),
                'sku' => $it['sku'],
                'name' => $it['name'],
                'unit' => $it['unit'],
                'is_service' => false,
                'qty_ordered' => $it['qty_ordered'],
                'qty_delivered' => $it['qty_delivered'],
                'qty_pending' => $it['qty_pending'],
                'progress_pct' => $it['qty_ordered'] > 0 ? (int) floor($delivered * 100 / $it['qty_ordered']) : 0,
                'warehouse_code' => $it['warehouse_code'],
                'warehouse_id' => $it['warehouse_id'],
                'delivery_date' => self::date($it['delivery_date']),
                'delivery_date_iso' => $it['delivery_date'],
                'unit_price' => $it['unit_price'],
                'discount_percent' => $it['discount_percent'],
                'amount' => $it['amount'],
                'situation' => ['label' => $it['situation']['label'], 'tone' => $it['situation']['tone']],
                'legacy_delivered' => $it['legacy_delivered'],
            ];
            $tot['lines']++;
            $tot['qty_ordered'] += $it['qty_ordered'];
            $tot['qty_delivered'] += $delivered;
            $tot['qty_pending'] += $it['qty_pending'];
            if ($it['amount'] !== null) {
                $tot['amount'] = round(($tot['amount'] ?? 0) + $it['amount'], 2);
            }
        }
        $tot['progress_pct'] = $tot['qty_ordered'] > 0 ? (int) floor($tot['qty_delivered'] * 100 / $tot['qty_ordered']) : 0;

        return ['rows' => $rows, 'total' => $tot];
    }

    private function deliveries(): array
    {
        $rows = [];
        $legacy = 0;
        foreach ($this->o->items as $k => $item) {
            $registered = 0;
            foreach ($item->deliveries as $d) {
                $registered += (int) $d->quantity;
                $rows[] = [
                    'sort' => ($d->delivered_on?->format('Y-m-d') ?? '') . sprintf('%010d', $d->id),
                    'id' => $d->id,
                    'number' => $d->delivery_number ?? null,
                    'date' => self::date($d->delivered_on),
                    'remision' => $d->remision,
                    'pos' => (string) (($k + 1) * 10),
                    'item_id' => $item->id,
                    'name' => $item->product_name,
                    'qty' => (int) $d->quantity,
                    'unit' => $item->unit ?: ($item->product?->stock_unit ?: 'pieza'),
                    'user' => $d->user ? QuoteV2Presenter::userName($d->user) : null,
                    'warehouse_code' => $d->warehouse_id ? ($this->wh[$d->warehouse_id]['code'] ?? null) : null,
                    'notes' => $d->notes,
                ];
            }
            $legacy += max(0, (int) $item->quantity_delivered - $registered);
        }
        usort($rows, fn ($a, $b) => strcmp($b['sort'], $a['sort']));
        $rows = array_map(function ($r) {
            unset($r['sort']);

            return $r;
        }, $rows);
        $pending = (int) $this->o->items->sum(fn ($i) => $i->pending);
        // Entregas = folios ENT distintos (las de antes, sin folio, cuentan una por fila).
        $count = collect($rows)->map(fn ($r) => $r['number'] ?: 'id:' . $r['id'])->unique()->count();

        return [
            'rows' => $rows,
            'count' => $count,
            'legacy' => $legacy,
            'pendingTotal' => $pending,
            'hasPurchase' => $this->o->canDeliver() || in_array($this->o->status, ['entregado'], true),
            'canRegister' => $pending > 0 && $this->o->canDeliver() && ! $this->o->is_draft
                && ($this->user?->hasPermission('sales-orders', 'edit') ?? false),
            'why' => $pending <= 0 ? 'No hay material pendiente de entregar'
                : (! $this->o->canDeliver() ? 'Crear entrega: disponible cuando la requisición ya tiene su orden de compra' : null),
            'next' => SalesOrderService::nextDeliveryNumber($this->o),
        ];
    }

    private function serviceLines(): int
    {
        return $this->o->quote_id ? (int) DB::table('quote_items')->where('quote_id', $this->o->quote_id)->whereNull('product_id')->count() : 0;
    }

    private function tiles(array $items): array
    {
        $o = $this->o;
        $t = $this->state['totals'];
        $cur = $this->state['currency'];
        $tot = $items['total'];
        $posPending = count(array_filter($items['rows'], fn ($r) => $r['qty_pending'] > 0));
        $svc = $this->serviceLines();
        $dates = collect($items['rows'])->pluck('delivery_date_iso')->filter()->sort()->values();
        $committed = $o->delivery_date?->format('Y-m-d') ?? $dates->last();
        $pct = $tot['progress_pct'];

        return [
            ['l' => 'Total', 'v' => $t['total'] !== null ? '$' . number_format((float) $t['total'], 2) : '—', 's' => $t['total'] !== null
                ? $cur . ' · IVA incluido · ' . $tot['lines'] . ' partidas' . ($t['priced_lines'] < $t['lines'] ? ' (' . ($t['lines'] - $t['priced_lines']) . ' sin precio)' : '')
                : 'Sin precios en las partidas', 'tone' => null, 'tab' => 'resumen'],
            ['l' => 'Partidas', 'v' => (string) $tot['lines'], 's' => $tot['lines'] . ' de material · ' . $svc . ' de servicio', 'tab' => 'partidas'],
            ['l' => 'Avance de entrega', 'v' => $pct . ' %', 's' => $tot['qty_delivered'] . ' de ' . $tot['qty_ordered'] . ' piezas',
                'tone' => $pct >= 100 ? 'ok' : 'warn', 'bar' => $pct, 'tab' => 'entregas'],
            ['l' => 'Pendiente por entregar', 'v' => $tot['qty_pending'] . ((int) $tot['qty_pending'] === 1 ? ' pza' : ' pzas'), 's' => $posPending . ($posPending === 1 ? ' posición con pendiente' : ' posiciones con pendiente'),
                'tone' => $tot['qty_pending'] ? 'warn' : 'ok', 'tab' => 'entregas'],
            ['l' => 'Fecha de entrega', 'v' => self::date($committed), 's' => $dates->isNotEmpty() ? 'Posiciones del ' . self::date($dates->first()) . ' al ' . self::date($dates->last()) : null, 'tab' => 'resumen'],
            $o->quote
                ? ['l' => 'Cotización origen', 'v' => $o->quote->quote_number, 's' => 'Aceptada ' . (self::date($o->quote->accepted_at) ?? '—'), 'tone' => 'link', 'href' => $this->quoteHref($o->quote->id)]
                : ['l' => 'Cotización origen', 'v' => null, 's' => 'Requisición sin cotización'],
        ];
    }

    private function summary(array $items, array $deliveries): array
    {
        $o = $this->o;
        $s = $this->state;
        $t = $s['totals'];
        $cur = $s['currency'];
        $deal = $o->quote ? $o->quote->deals()->latest('deals.id')->first() : null;
        $project = $o->project_id ? \App\Models\Project::find($o->project_id) : null;
        $shipping = $o->quote?->shipping_address_id ? QuoteV2Presenter::addressLabel($o->quote->shipping_address_id) : null;
        $deliveredValue = null;
        $pendingValue = null;
        foreach ($s['items'] as $it) {
            if ($it['unit_price'] !== null) {
                $unit = $it['unit_price'] * (1 - (($it['discount_percent'] ?? 0) / 100));
                $deliveredValue = ($deliveredValue ?? 0) + $unit * min($it['qty_delivered'], $it['qty_ordered']);
                $pendingValue = ($pendingValue ?? 0) + $unit * $it['qty_pending'];
            }
        }
        $rate = $t['tax_rate'] ?? 16;

        return [
            'general' => [
                ['l' => 'Folio', 'v' => $o->order_number, 'mono' => true, 'strong' => 700],
                ['l' => 'Clase de documento', 'v' => 'REQ · Requisición estándar'],
                ['l' => 'Estado', 'v' => $s['status_label'], 'tone' => $s['status_tone'],
                    'sub' => $o->status === 'rechazado' && ($o->reject_reason ?? null) ? 'Motivo: ' . $o->reject_reason : ($o->cancel_reason ? 'Motivo: ' . $o->cancel_reason : null)],
                ['l' => 'Cotización de origen', 'v' => $o->quote?->quote_number, 'mono' => true, 'href' => $this->quoteHref($o->quote_id)],
                ['l' => 'OC del cliente', 'v' => $o->customerPurchaseOrder?->po_number, 'mono' => true],
                ['l' => 'Orden de compra', 'v' => ($pc = OrderPresenter::purchaseOrderChip($o)) ? $pc['number'] . ($pc['count'] > 1 ? ' +' . ($pc['count'] - 1) : '') : null, 'mono' => true, 'goto' => 'ordenes'],
                ['l' => 'Aprobada', 'v' => ($o->approved_at ?? null) ? self::date($o->approved_at, true) : null],
                ['l' => 'Fecha del documento', 'v' => self::date($o->created_at)],
                ['l' => 'Vendedor', 'v' => $o->quote?->createdBy ? QuoteV2Presenter::userName($o->quote->createdBy) : ($o->createdBy ? QuoteV2Presenter::userName($o->createdBy) : null)],
                ['l' => 'Negocio', 'v' => $deal ? $deal->folio . ' · ' . $deal->name : null],
                ['l' => 'Proyecto', 'v' => $project ? trim(($project->project_number ?? '') . ' · ' . ($project->name ?? ''), ' ·') : null],
                ['l' => 'Condiciones de pago', 'v' => $o->quote?->payment_terms ?: ($o->quote?->credit_days ? $o->quote->credit_days . ' días de crédito' : null)],
            ],
            'customer' => [
                ['l' => 'Cliente', 'v' => $o->customer ? OrderPresenter::customerName($o->customer) : null, 'strong' => 600, 'href' => $this->customerHref($o->customer_id)],
                ['l' => 'RFC', 'v' => $o->customer?->rfc, 'mono' => true],
                ['l' => 'Contacto', 'v' => $o->contact?->name ?? ($o->customer ? trim($o->customer->first_name . ' ' . $o->customer->last_name) : null), 'sub' => $o->contact?->phone ?? $o->customer?->phone],
                ['l' => 'Correo', 'v' => $o->contact?->email ?? $o->customer?->email],
                ['l' => 'Dirección de entrega', 'v' => $shipping],
                ['l' => 'Notas', 'v' => $o->notes],
                ['l' => 'Nota interna', 'v' => $o->internal_note],
            ],
            'delivery' => [
                ['l' => 'Entrega solicitada', 'v' => self::date(collect($s['items'])->pluck('delivery_date')->filter()->sort()->first())],
                ['l' => 'Fecha comprometida', 'v' => self::date($o->delivery_date)],
                ['l' => 'Almacén', 'v' => $s['warehouse'] ? $s['warehouse']['code'] . ' · ' . $s['warehouse']['name'] : null],
                ['l' => 'Envío', 'v' => $o->quote?->shipping_method ? ucfirst($o->quote->shipping_method) . ($o->quote->shipping_carrier ? ' · ' . $o->quote->shipping_carrier : '') : null],
                ['l' => 'Avance de entrega', 'v' => $items['total']['progress_pct'] . ' %', 'sub' => $items['total']['qty_delivered'] . ' de ' . $items['total']['qty_ordered'] . ' piezas',
                    'tone' => $items['total']['progress_pct'] >= 100 ? 'ok' : ($items['total']['qty_delivered'] > 0 ? 'warn' : 'neu')],
                ['l' => 'Entregas registradas', 'v' => (string) count($deliveries['rows']), 'sub' => $deliveries['legacy'] ? 'Entregas anteriores al registro: ' . $deliveries['legacy'] : null],
            ],
            'totals' => [
                ['l' => 'Subtotal', 'v' => self::money($t['subtotal'])],
                ['l' => 'IVA ' . rtrim(rtrim(number_format((float) $rate, 2), '0'), '.') . ' %', 'v' => self::money($t['tax'])],
                ['l' => 'Total', 'v' => self::money($t['total']), 'strong' => 800, 'sub' => $cur],
                ['l' => 'Entregado (valor)', 'v' => self::money($deliveredValue), 'tone' => 'ok', 'sub' => 'Sin IVA'],
                ['l' => 'Pendiente (valor)', 'v' => self::money($pendingValue), 'tone' => 'warn', 'sub' => 'Sin IVA'],
            ],
        ];
    }

    private function documents(): array
    {
        $o = $this->o;
        $docs = [];
        $seen = [];
        if ($o->quote) {
            [$ql, $qt] = \App\Support\QuoteCatalogs::statusChip($o->quote->status);
            $docs[] = ['type' => 'Cotización', 'number' => $o->quote->quote_number, 'href' => $this->quoteHref($o->quote->id),
                'date' => self::date($o->quote->accepted_at ?? $o->quote->created_at), 'amount' => (float) $o->quote->total,
                'detail' => 'Origen de la requisición', 'status' => ['label' => $ql, 'tone' => $qt]];
            $seen['quote:' . $o->quote->id] = true;
        }
        if ($po = $o->customerPurchaseOrder) {
            $docs[] = ['type' => 'OC del cliente', 'number' => $po->po_number,
                'href' => Route::has('admin.customer-purchase-orders.download') ? route('admin.customer-purchase-orders.download', $po->id) : null,
                'date' => self::date($po->po_date), 'amount' => null, 'detail' => $po->original_name, 'status' => null];
        }
        foreach ($this->purchaseOrders()['rows'] as $po) {
            $seen['purchase_order:' . $po['id']] = true;
            $docs[] = ['type' => 'Orden de compra', 'number' => $po['number'], 'href' => $po['href'], 'date' => self::date($po['order_date']),
                'amount' => $po['total'], 'detail' => 'Proveedor ' . ($po['supplier'] ?? '—') . ' · referencia ' . $o->order_number, 'status' => ['label' => $po['status_label'], 'tone' => $po['status_tone']]];
        }
        foreach ($this->deliveryGroups() as $g) {
            $docs[] = ['type' => 'Entrega', 'number' => $g['number'], 'href' => null, 'date' => $g['date'], 'amount' => null,
                'detail' => ($g['remision'] ? 'Remisión ' . $g['remision'] . ' · ' : '') . $g['lines'], 'status' => ['label' => 'Entregada', 'tone' => 'ok']];
        }
        try {
            foreach (DocumentFlow::flow($o) as $n) {
                if ($n['current'] || isset($seen[$n['type'] . ':' . $n['id']])) {
                    continue;
                }
                $seen[$n['type'] . ':' . $n['id']] = true;
                $docs[] = ['type' => $n['label'], 'number' => $n['number'], 'href' => $n['url'], 'date' => null, 'amount' => null,
                    'detail' => null, 'status' => $n['status'] ? ['label' => ucfirst(str_replace('_', ' ', (string) $n['status'])), 'tone' => 'neu'] : null];
            }
        } catch (\Throwable $e) {
            report($e);
        }
        if (($svc = $this->generatedService()) && ! isset($seen['technical_service:' . $svc->id])) {
            $seen['technical_service:' . $svc->id] = true;
            $docs[] = ['type' => 'Servicio técnico', 'number' => $svc->service_number,
                'href' => Route::has('admin.technical-services.show') ? route('admin.technical-services.show', $svc->id) : null,
                'date' => self::date($svc->service_date), 'amount' => null, 'detail' => 'Orden de servicio', 'status' => ['label' => $svc->status_label, 'tone' => 'info']];
        }
        if (Schema::hasTable('shipments') && Schema::hasColumn('shipments', 'shippable_type')) {
            foreach (DB::table('shipments')->where('shippable_type', 'sales_order')->where('shippable_id', $o->id)->orderBy('id')->get() as $sh) {
                if (isset($seen['shipment:' . $sh->id])) {
                    continue;
                }
                $docs[] = ['type' => 'Envío', 'number' => $sh->guia ?? ('#' . $sh->id), 'href' => Route::has('admin.shipments.show') ? route('admin.shipments.show', $sh->id) : null,
                    'date' => self::date($sh->created_at ?? null), 'amount' => null, 'detail' => $sh->carrier ?? null,
                    'status' => ! empty($sh->status) ? ['label' => ucfirst(str_replace('_', ' ', $sh->status)), 'tone' => 'neu'] : null];
            }
        }
        if (Schema::hasTable('receivables')) {
            foreach (DB::table('receivables')->where('source_type', 'sales_order')->where('source_id', $o->id)->orderBy('id')->get() as $r) {
                $docs[] = ['type' => 'Cuenta por cobrar', 'number' => $r->number, 'href' => Route::has('admin.receivables.show') ? route('admin.receivables.show', $r->id) : null,
                    'date' => self::date($r->issue_date), 'amount' => (float) $r->total, 'detail' => 'Saldo ' . number_format((float) $r->balance, 2),
                    'status' => ['label' => ucfirst($r->status), 'tone' => $r->status === 'pagada' ? 'ok' : ($r->status === 'cancelada' ? 'bad' : 'warn')]];
            }
        }

        return $docs;
    }

    /** Servicio técnico generado para el pedido (flujo de documentos o from_quote_id de su cotización), memorizado. */
    private function generatedService(): ?\App\Models\TechnicalService
    {
        if (! array_key_exists('svc', $this->memo)) {
            $this->memo['svc'] = app(SalesOrderService::class)->serviceFor($this->o);
        }

        return $this->memo['svc'];
    }

    private array $memo = [];

    /**
     * Servicio técnico del pedido: datos de servicio de la cotización origen, técnicos del pedido (o de la
     * cotización en pedidos viejos), partidas de servicio y el servicio generado. null si no aplica nada.
     * generateUrl: POST «Generar servicio» (admin.orders-v2.service) si el usuario puede editar y aún no hay servicio.
     */
    private function service(): ?array
    {
        $q = $this->o->quote;
        $svcItems = $q ? $q->items()->whereNull('product_id')->orderBy('sort_order')->get() : collect();
        $service = $this->generatedService();
        $techIds = SalesOrderService::technicianIds($this->o);
        $canGenerate = ! $service && $this->o->status !== 'cancelado' && $this->o->customer_id
            && ($this->user?->hasPermission('sales-orders', 'edit') ?? false) && Route::has('admin.orders-v2.service');
        if (! $q && ! $service && ! $techIds) {
            return null;
        }
        if ($q && $svcItems->isEmpty() && ! $service && ! $q->service_type_id && ! $techIds) {
            return null;
        }
        $techs = QuoteV2Presenter::technicianChips($techIds);
        $offset = $this->o->items->count();

        return [
            'status' => $service ? ['label' => $service->status_label, 'tone' => in_array($service->status, ['completed'], true) ? 'ok' : ($service->status === 'cancelled' ? 'bad' : 'info')]
                : ['label' => 'Por generar', 'tone' => 'warn'],
            'rows' => [
                ['l' => 'Tipo de servicio', 'v' => ($service?->service_type_id ?? $q?->service_type_id) ? optional(\App\Models\ServiceType::find($service?->service_type_id ?? $q->service_type_id))->name : null],
                ['l' => 'Fecha', 'v' => self::date($service?->service_date ?? $q?->service_date)],
                ['l' => 'Duración', 'v' => $q?->service_duration ? (is_numeric($q->service_duration) ? $q->service_duration . ' h' : $q->service_duration) : null],
                ['l' => 'Técnicos', 'v' => $techs ? implode(', ', array_column($techs, 'name')) : null, 'chips' => array_map(fn ($t) => ['t' => $t['name'], 'tip' => $t['code']], $techs)],
                ['l' => 'Dirección del servicio', 'v' => $q ? QuoteV2Presenter::addressLabel($q->service_address_id) : ($service?->address ?: null)],
                ['l' => 'Folio', 'v' => $service?->service_number, 'mono' => true,
                    'href' => $service && Route::has('admin.technical-services.show') ? route('admin.technical-services.show', $service->id) : null],
            ],
            'items' => $svcItems->values()->map(fn ($it, $k) => [
                'pos' => (string) (($offset + $k + 1) * 10), 'sku' => $it->product_sku, 'name' => $it->product_name,
                'qty' => (int) $it->quantity, 'tech' => $techs ? $techs[0]['name'] : null,
            ])->all(),
            'href' => $service && Route::has('admin.technical-services.show') ? route('admin.technical-services.show', $service->id) : null,
            'number' => $service?->service_number,
            'generateUrl' => $canGenerate ? route('admin.orders-v2.service', $this->o->id) : null,
        ];
    }

    private function log(): array
    {
        $o = $this->o;
        $changes = [];
        $labels = fn ($st) => $st ? OrderPresenter::statusChip((string) $st)[0] : null;

        if (Schema::hasTable('system_logs')) {
            $logs = \App\Models\SystemLog::where('entity_type', 'sales_order')->where('entity_id', $o->id)->orderBy('id')->limit(100)->get();
            $users = User::whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get()->keyBy('id');
            foreach ($logs as $l) {
                $new = (array) ($l->new_value ?? []);
                $old = (array) ($l->old_value ?? []);
                $by = $l->performed_by_user_id && isset($users[$l->performed_by_user_id]) ? QuoteV2Presenter::userName($users[$l->performed_by_user_id]) : null;
                $at = self::date($l->performed_at ?: $l->created_at, true);
                if ($l->action === 'created') {
                    $changes[] = ['date' => $at, 'user' => $by, 'event' => 'Creado', 'before' => null,
                        'after' => $labels(! empty($new['is_draft']) ? 'borrador' : ($new['status'] ?? 'pendiente')), 'tone' => 'neu',
                        'detail' => $o->quote ? 'Desde ' . $o->quote->quote_number : 'Sin cotización', '_at' => $l->id];
                } elseif (array_key_exists('status', $new)) {
                    [, $tone] = OrderPresenter::statusChip((string) $new['status']);
                    $ev = ['aprobado' => 'Aprobación', 'rechazado' => 'Rechazo', 'en_orden_compra' => 'Orden de compra', 'cancelado' => 'Cancelación'][$new['status']] ?? 'Estado';
                    $changes[] = ['date' => $at, 'user' => $by, 'event' => $ev, 'before' => $labels($old['status'] ?? null), 'after' => $labels($new['status']),
                        'tone' => $tone, 'detail' => $new['cancel_reason'] ?? ($new['reject_reason'] ?? null), '_at' => $l->id];
                } elseif (array_key_exists('is_draft', $new) && ! $new['is_draft']) {
                    $changes[] = ['date' => $at, 'user' => $by, 'event' => 'Confirmado', 'before' => 'Borrador', 'after' => 'Revisión', 'tone' => 'info', 'detail' => null, '_at' => $l->id];
                } elseif ($l->action === 'updated') {
                    $fields = array_diff(array_keys($new), ['updated_at']);
                    if (! $fields) {
                        continue;
                    }
                    $changes[] = ['date' => $at, 'user' => $by, 'event' => 'Modificación', 'before' => null, 'after' => null, 'tone' => 'neu',
                        'detail' => 'Campos: ' . implode(', ', $fields), '_at' => $l->id];
                } else {
                    $changes[] = ['date' => $at, 'user' => $by, 'event' => ucfirst((string) $l->action), 'before' => null, 'after' => null, 'tone' => 'neu', 'detail' => $l->description, '_at' => $l->id];
                }
            }
        }
        // Entregas registradas (sales_order_deliveries no lleva bitácora propia).
        foreach ($o->items as $k => $item) {
            foreach ($item->deliveries as $d) {
                $changes[] = ['date' => self::date($d->created_at, true), 'user' => $d->user ? QuoteV2Presenter::userName($d->user) : null,
                    'event' => 'Entrega', 'before' => null, 'after' => null, 'tone' => 'ok',
                    'detail' => (($d->delivery_number ?? null) ? $d->delivery_number . ' · ' : '') . ($d->remision ?: 'Sin remisión') . ' · pos. ' . (($k + 1) * 10) . ': ' . $d->quantity, '_ts' => $d->created_at?->timestamp];
            }
        }
        // Más reciente primero (por fecha legible no se ordena bien: se usa la hora real).
        $changes = collect($changes)->map(function ($c) {
            $c['_sort'] = $c['_ts'] ?? null;

            return $c;
        });
        $logTimes = Schema::hasTable('system_logs')
            ? \App\Models\SystemLog::whereIn('id', $changes->pluck('_at')->filter()->all() ?: [0])->get()->mapWithKeys(fn ($l) => [$l->id => ($l->performed_at ?: $l->created_at)?->timestamp])
            : collect();
        $changes = $changes->map(function ($c) use ($logTimes) {
            $c['_sort'] = $c['_sort'] ?? ($logTimes[$c['_at'] ?? 0] ?? 0);

            return $c;
        })->sortByDesc('_sort')->values()->map(fn ($c) => collect($c)->except(['_at', '_ts', '_sort'])->all())->all();

        return [
            'rows' => [
                ['l' => 'ID interno', 'v' => (string) $o->id, 'mono' => true],
                ['l' => 'Creado', 'v' => self::date($o->created_at, true), 'sub' => $o->createdBy ? 'por ' . QuoteV2Presenter::userName($o->createdBy) : null],
                ['l' => 'Última modificación', 'v' => self::date($o->updated_at, true)],
                ['l' => 'Origen', 'v' => $o->quote ? 'Cotización ' . $o->quote->quote_number . ' (aceptada)' : 'Captura manual', 'href' => $this->quoteHref($o->quote_id)],
                ['l' => 'Creado por', 'v' => $o->createdBy ? QuoteV2Presenter::userName($o->createdBy) : null],
            ],
            'changes' => $changes,
        ];
    }

    /**
     * Opciones del diálogo «Cambiar estado» (CS / csWhyNot del diseño): a mano solo «Revisión» (desde Aprobada,
     * Rechazada o Cancelada sin OC ni entregas) y «Cancelada» (pide motivo). Las demás explican por qué no.
     */
    private function statuses(): array
    {
        $o = $this->o;
        $cur = OrderPresenter::displayStatus($o);
        $hasPo = SalesOrderService::hasPurchaseOrder($o);
        $anyDl = $o->items->contains(fn ($i) => $i->quantity_delivered > 0);
        $allDl = $o->items->isNotEmpty() && $o->items->every(fn ($i) => $i->quantity_delivered >= $i->quantity_ordered);
        $isRev = $o->isRevision();
        $out = [];
        foreach (OrderPresenter::STATUS as $key => [$label, $tone]) {
            if ($key === 'borrador') {
                continue;
            }
            $why = match (true) {
                $key === $cur => 'Estado actual',
                $key === 'aprobado' => $isRev ? 'Usa «Aprobar» en la barra' : 'Solo desde Revisión',
                $key === 'rechazado' => $isRev ? 'Usa «Rechazar…» en la barra (motivo F4)' : 'Solo desde Revisión',
                $key === 'en_orden_compra' => 'Automático al crear la orden de compra',
                in_array($key, ['parcialmente_entregado', 'entregado'], true) => 'Automático: se crea una entrega',
                $key === 'pendiente' => $hasPo || $anyDl ? 'Ya tiene orden de compra' : (in_array($cur, ['aprobado', 'rechazado', 'cancelado'], true) ? null : 'Solo desde Aprobada o Rechazada'),
                $key === 'cancelado' => $allDl ? 'Ya se entregó todo' : null,
                default => null,
            };
            $out[] = [
                'key' => $key, 'label' => $label, 'tone' => $tone, 'hint' => self::STATUS_HINTS[$key] ?? null,
                'disabled' => $why !== null, 'why' => $why,
                'needsReason' => $key === 'cancelado',
            ];
        }

        return $out;
    }

    /** Órdenes de compra de la requisición (pestaña «Órdenes de compra»): filas + posiciones. */
    private function purchaseOrders(): array
    {
        if (! array_key_exists('po', $this->memo)) {
            $rows = OrderPresenter::purchaseOrderRows($this->o);
            $lines = [];
            foreach ($rows as $po) {
                foreach ($po['items'] as $x) {
                    $lines[] = ['po' => $po['number'], 'pos' => $x['pos'], 'sku' => $x['sku'], 'name' => $x['name'], 'qty' => $x['quantity'],
                        'unit_price' => $x['unit_price'], 'amount' => $x['amount']];
                }
            }
            $this->memo['po'] = ['rows' => array_map(fn ($r) => array_merge($r, [
                'order_date' => $r['order_date'], 'order_date_txt' => self::date($r['order_date']), 'expected_txt' => self::date($r['expected_date']),
            ]), $rows), 'lines' => $lines];
        }

        return $this->memo['po'];
    }

    /** Entregas agrupadas por folio ENT (las anteriores sin folio, una por fila). */
    private function deliveryGroups(): array
    {
        $g = [];
        foreach ($this->o->items as $k => $item) {
            foreach ($item->deliveries as $d) {
                $key = ($d->delivery_number ?? null) ?: 'id:' . $d->id;
                $g[$key] ??= ['number' => ($d->delivery_number ?? null) ?: 'Entrega ' . $d->id, 'date' => self::date($d->delivered_on), 'remision' => $d->remision, 'lines' => [], 'pz' => 0, 'iso' => $d->delivered_on?->format('Y-m-d')];
                $g[$key]['lines'][] = 'pos. ' . (($k + 1) * 10) . ': ' . (int) $d->quantity;
                $g[$key]['pz'] += (int) $d->quantity;
            }
        }

        return array_values(array_map(fn ($x) => array_merge($x, ['lines' => implode(', ', $x['lines'])]), $g));
    }

    /**
     * Flujo de documentos estilo SAP (PedidoVer: «Flujo de documentos»): escalones del estado y tarjetas
     * Cotización → Requisición → Orden de compra → Entregas, con la nota del siguiente paso.
     */
    private function flow(array $items, array $deliveries, array $purchase): array
    {
        $o = $this->o;
        $cur = OrderPresenter::displayStatus($o);
        $lost = in_array($cur, ['rechazado', 'cancelado'], true);
        $steps = $cur === 'rechazado' ? ['pendiente', 'rechazado'] : ($cur === 'cancelado' ? array_merge(array_slice(self::FLOW, 0, 1), ['cancelado']) : self::FLOW);
        $idx = array_search($cur, $steps, true);
        $idx = $idx === false ? 0 : $idx;
        $stepsOut = [];
        foreach ($steps as $i => $k) {
            [$label, $tone] = OrderPresenter::statusChip($k);
            $stepsOut[] = ['key' => $k, 'label' => $label, 'tone' => $tone, 'done' => $i < $idx, 'current' => $i === $idx];
        }
        $isApr = $o->isApproved();
        $pos = $purchase['rows'];
        $po0 = $pos[0] ?? null;
        $tot = $items['total'];
        $pct = $tot['progress_pct'];
        $groups = $this->deliveryGroups();
        $cards = [];
        $cards[] = $o->quote
            ? ['k' => '1', 't' => 'Cotización', 'f' => $o->quote->quote_number, 'st' => 'Aceptada', 'tone' => 'ok',
                'd' => 'Aceptada el ' . (self::date($o->quote->accepted_at) ?? '—'), 'href' => $this->quoteHref($o->quote->id)]
            : ['k' => '1', 't' => 'Cotización', 'f' => 'Sin cotización', 'st' => '—', 'tone' => 'neu', 'd' => 'Requisición de antes', 'href' => null];
        [$sl, $st] = OrderPresenter::statusChip($cur);
        $cards[] = ['k' => '2', 't' => 'Requisición', 'f' => $o->order_number, 'st' => $sl, 'tone' => $st, 'd' => 'Creada ' . self::date($o->created_at, true), 'href' => null, 'current' => true];
        $cards[] = $po0
            ? ['k' => '3', 't' => 'Orden de compra', 'f' => $po0['number'] . (count($pos) > 1 ? ' +' . (count($pos) - 1) : ''), 'st' => $po0['status_label'] . ' (proveedor)', 'tone' => $po0['status_tone'],
                'd' => ($po0['supplier'] ?? '—') . ' · requerida ' . (self::date($po0['expected_date']) ?? '—'), 'href' => $po0['href'], 'tab' => 'ordenes']
            : ['k' => '3', 't' => 'Orden de compra', 'f' => $lost ? 'No aplica' : 'Por crear', 'st' => $lost ? $sl : ($isApr ? 'Lista para crear' : 'Requiere Aprobada'),
                'tone' => $lost ? 'bad' : ($isApr ? 'ok' : 'neu'), 'd' => $isApr ? 'Usa «Crear Orden de Compra»' : ($lost ? '—' : 'Primero aprobar la requisición'), 'href' => null, 'tab' => 'ordenes'];
        $n = count($groups);
        $cards[] = ['k' => '4', 't' => 'Entregas', 'f' => $n ? $n . ($n === 1 ? ' entrega' : ' entregas') : 'Sin entregas', 'st' => $pct . ' % entregado',
            'tone' => $pct >= 100 ? 'ok' : ($pct > 0 ? 'brand' : 'neu'), 'd' => $tot['qty_delivered'] . ' de ' . $tot['qty_ordered'] . ' piezas', 'href' => null, 'tab' => 'entregas'];

        $note = $lost ? 'La requisición quedó ' . mb_strtolower($sl) . ': el flujo se detiene'
            : ($cur === 'pendiente' ? 'Siguiente paso: Aprobar o Rechazar'
                : ($isApr ? 'Siguiente paso: Crear Orden de Compra'
                    : ($cur === 'entregado' ? 'Flujo completo' : 'Siguiente paso: Crear entrega (parcial)')));

        return ['steps' => $stepsOut, 'cards' => $cards, 'note' => $note];
    }

    /** Importe con formato «$1,234.56»; null → null (la vista muestra «—»). */
    private static function money($v): ?string
    {
        return $v === null ? null : '$' . number_format((float) $v, 2);
    }
}
