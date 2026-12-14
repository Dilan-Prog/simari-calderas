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
 * Pedido en «modo ver» (PedidoVer.dc.html): arma TODO lo que pinta resources/views/admin/orders-v2/ver/show.blade.php
 * ($page). La vista solo recorre este arreglo. Un dato sin fuente real va en null y la vista lo pinta «—».
 * Forma acordada con la vista: scratchpad/orders-ver-shape.md (comentario al inicio de ver/show.blade.php).
 */
class OrderObjectPage
{
    private const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private const STATUS_HINTS = [
        'pendiente' => 'Recién creado; aún no se empieza a surtir.',
        'en_preparacion' => 'El almacén ya empezó a surtir el material.',
        'parcialmente_entregado' => 'Se calcula solo al registrar entregas.',
        'entregado' => 'Se calcula solo cuando todo está entregado.',
        'cancelado' => 'Pide motivo. No se registran más entregas.',
    ];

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

        return $c->format('d') . ' ' . self::MONTHS[$c->month - 1] . ' ' . $c->format('Y') . ($time ? ' · ' . $c->format('H:i') : '');
    }

    private function payload(): array
    {
        $o = $this->o;
        $s = $this->state;
        $canEdit = $this->user?->hasPermission('sales-orders', 'edit') ?? false;
        $cancelled = $o->status === 'cancelado';
        $itemsBlock = $this->items();
        $deliveries = $this->deliveries();
        $log = $this->log();

        return [
            'header' => $this->header(),
            'urls' => [
                'index' => route('admin.orders-v2.index'),
                'edit' => $canEdit && ! $cancelled ? route('admin.orders-v2.edit', $o) : null,
                'delivery' => $canEdit && ! $cancelled && ! $o->is_draft ? route('admin.orders-v2.delivery', ['order' => $o->id, 'item' => '__ITEM__']) : null,
                'status' => $canEdit ? route('admin.orders-v2.status', $o) : null,
                // «Generar servicio» (POST); con servicio ya generado el endpoint devuelve el existente.
                'service' => $canEdit && ! $cancelled && Route::has('admin.orders-v2.service') ? route('admin.orders-v2.service', $o) : null,
                'history' => Route::has('admin.system-logs.index') ? route('admin.system-logs.index', ['entity_type' => 'sales_order', 'entity_id' => $o->id]) : null,
                'print' => null,
                'classic' => route('admin.sales-orders.show', ['salesOrder' => $o->id, 'clasica' => 1]),
                'create' => route('admin.orders-v2.create'),
            ],
            'perm' => [
                'canEdit' => $canEdit,
                'canCreate' => $this->user?->hasPermission('sales-orders', 'create') ?? false,
            ],
            'today' => today()->toDateString(),
            'tiles' => $this->tiles($itemsBlock),
            'tabs' => [
                ['key' => 'resumen', 'label' => 'Resumen'],
                ['key' => 'partidas', 'label' => 'Partidas', 'count' => count($itemsBlock['rows'])],
                ['key' => 'entregas', 'label' => 'Entregas', 'count' => count($deliveries['rows'])],
                ['key' => 'documentos', 'label' => 'Documentos'],
                ['key' => 'servicio', 'label' => 'Servicio técnico'],
                ['key' => 'registro', 'label' => 'Registro', 'count' => count($log['changes'])],
            ],
            'summary' => $this->summary($itemsBlock, $deliveries),
            'items' => $itemsBlock,
            'deliveries' => $deliveries,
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

        return [
            'rows' => $rows,
            'legacy' => $legacy,
            'pendingTotal' => $pending,
            'canRegister' => $pending > 0 && $this->o->status !== 'cancelado' && ! $this->o->is_draft
                && ($this->user?->hasPermission('sales-orders', 'edit') ?? false),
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
            ['l' => 'Pendiente por entregar', 'v' => $tot['qty_pending'] . ' pzas', 's' => $posPending . ' posiciones con pendiente',
                'tone' => $tot['qty_pending'] ? 'warn' : 'ok', 'tab' => 'entregas'],
            ['l' => 'Fecha de entrega', 'v' => self::date($committed), 's' => $dates->isNotEmpty() ? 'Posiciones del ' . self::date($dates->first()) . ' al ' . self::date($dates->last()) : null, 'tab' => 'resumen'],
            $o->quote
                ? ['l' => 'Cotización origen', 'v' => $o->quote->quote_number, 's' => 'Aceptada ' . (self::date($o->quote->accepted_at) ?? '—'), 'tone' => 'link', 'href' => $this->quoteHref($o->quote->id)]
                : ['l' => 'Cotización origen', 'v' => null, 's' => 'Pedido sin cotización'],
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
                ['l' => 'Clase de documento', 'v' => 'Pedido de venta'],
                ['l' => 'Estado', 'v' => $s['status_label'], 'tone' => $s['status_tone'], 'sub' => $o->cancel_reason ? 'Motivo: ' . $o->cancel_reason : null],
                ['l' => 'Cotización de origen', 'v' => $o->quote?->quote_number, 'mono' => true, 'href' => $this->quoteHref($o->quote_id)],
                ['l' => 'Pedido del cliente (OC)', 'v' => $o->customerPurchaseOrder?->po_number, 'mono' => true],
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
                'detail' => 'Origen del pedido', 'status' => ['label' => $ql, 'tone' => $qt]];
            $seen['quote:' . $o->quote->id] = true;
        }
        if ($po = $o->customerPurchaseOrder) {
            $docs[] = ['type' => 'OC del cliente', 'number' => $po->po_number,
                'href' => Route::has('admin.customer-purchase-orders.download') ? route('admin.customer-purchase-orders.download', $po->id) : null,
                'date' => self::date($po->po_date), 'amount' => null, 'detail' => $po->original_name, 'status' => null];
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
                    $changes[] = ['date' => $at, 'user' => $by, 'event' => 'Estado', 'before' => $labels($old['status'] ?? null), 'after' => $labels($new['status']),
                        'tone' => $tone, 'detail' => $new['cancel_reason'] ?? null, '_at' => $l->id];
                } elseif (array_key_exists('is_draft', $new) && ! $new['is_draft']) {
                    $changes[] = ['date' => $at, 'user' => $by, 'event' => 'Confirmado', 'before' => 'Borrador', 'after' => 'Pendiente', 'tone' => 'info', 'detail' => null, '_at' => $l->id];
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
                    'detail' => ($d->remision ?: 'Sin remisión') . ' · pos. ' . (($k + 1) * 10) . ': ' . $d->quantity, '_ts' => $d->created_at?->timestamp];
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
                ['l' => 'Origen', 'v' => $o->quote ? 'Cotización ' . $o->quote->quote_number : 'Captura manual', 'href' => $this->quoteHref($o->quote_id)],
                ['l' => 'Creado por', 'v' => $o->createdBy ? QuoteV2Presenter::userName($o->createdBy) : null],
            ],
            'changes' => $changes,
        ];
    }

    private function statuses(): array
    {
        $current = $this->o->status;
        $out = [];
        foreach (OrderPresenter::STATUS as $key => [$label, $tone]) {
            if ($key === 'borrador') {
                continue;
            }
            $manual = in_array($key, SalesOrderService::MANUAL_STATUSES, true);
            $out[] = [
                'key' => $key, 'label' => $label, 'tone' => $tone, 'hint' => self::STATUS_HINTS[$key] ?? null,
                'disabled' => ! $manual || $key === $current,
                'why' => $key === $current ? 'Estado actual' : (! $manual ? 'Se calcula con las entregas' : null),
                'needsReason' => $key === 'cancelado',
            ];
        }

        return $out;
    }

    /** Importe con formato «$1,234.56»; null → null (la vista muestra «—»). */
    private static function money($v): ?string
    {
        return $v === null ? null : '$' . number_format((float) $v, 2);
    }
}
