<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerPortalRole;
use App\Models\CustomerPurchaseOrder;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\MaterialDeliveryReport;
use App\Models\MonitoringProgram;
use App\Models\Payment;
use App\Models\Pickup;
use App\Models\Project;
use App\Models\Quote;
use App\Models\Receivable;
use App\Models\SalesOrder;
use App\Models\ServiceReport;
use App\Models\Shipment;
use App\Models\StoreOrder;
use App\Models\SystemLog;
use App\Models\TechnicalService;
use App\Models\User;
use App\Support\ClientCatalogs;
use App\Support\PickupStatus;
use App\Support\ShipmentStatus;
use App\Support\StoreOrderStatus;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Datos de la ficha de Clientes v2 (encabezado de objeto + pestañas de registros relacionados).
 *
 * Cada pestaña relacionada trae una o más tablas con la forma de `x-sap.mini-table` (formato «ALV
 * compacto» del diseño). Cada origen se filtra por el permiso de su módulo, con las mismas claves que
 * App\Services\CustomerHistoryService (quotes, sales-orders, material-delivery-reports, technical-services,
 * service-reports, monitoring, orders, deals, projects, leads-inbox, receivables, payments) más
 * shipments y pickups (decisión D6). Ese servicio no se modifica: aquí se consulta lo mismo, pero con los
 * códigos de estatus (para el tono del chip) y los montos numéricos (para los totales del pie).
 */
class ClientFichaData
{
    private const LIMIT = 100;

    private const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private Customer $c;

    private User $u;

    public function build(Customer $customer, User $user): array
    {
        $this->c = $customer;
        $this->u = $user;
        $customer->loadMissing(['customer_addresses', 'tags']);

        $quotes = $this->quotesTab();
        $pedidos = $this->pedidosTab();
        $servicios = $this->serviciosTab();
        $negocios = $this->negociosTab();
        $cobranza = $this->cobranzaTab();
        $contactos = $this->contactosTab();
        $portal = $this->portalTab();
        $historial = $this->historialTab();

        $tabs = [
            'contactos' => $contactos,
            'cotizaciones' => $quotes,
            'pedidos' => $pedidos,
            'servicios' => $servicios,
            'negocios' => $negocios,
            'cobranza' => $cobranza,
            'portal' => $portal,
            'historial' => $historial,
        ];

        $counts = ['general' => 0, 'direcciones' => $this->addressCount()];
        foreach ($tabs as $slug => $t) {
            $counts[$slug] = (int) ($t['count'] ?? 0);
        }

        $num = fn (array $t) => $t['denied'] ? '—' : (string) ($t['main'] ?? $t['count']);
        $sales = $this->can('quotes') ? $this->salesMxn() : null;

        $status = ClientCatalogs::statusChip($customer->status);

        return [
            'header' => [
                'eyebrow' => ClientCatalogs::eyebrow($customer->tipo_persona),
                'title' => $customer->company ?: ($customer->fullName() ?: 'Nuevo cliente'),
                'status' => $status,
                'rfc' => $customer->rfc ?: '—',
                'contact' => $customer->fullName() ?: '—',
                'phone' => $customer->phone ?: '—',
                'source' => $customer->source ? ClientCatalogs::sourceLabel($customer->source) : '—',
                'numbers' => [
                    ['COTIZACIONES', $num($quotes), null],
                    ['PEDIDOS', $num($pedidos), null],
                    ['SERVICIOS', $num($servicios), null],
                    ['VENTAS', $sales === null ? '—' : self::money($sales), '#15803d'],
                ],
            ],
            'counts' => $counts,
            'tabs' => $tabs,
            'preview' => [
                'eyebrow' => 'PORTAL › ' . mb_strtoupper($customer->company ?: 'CLIENTE'),
                'title' => 'Hola, ' . ($customer->fullName() ?: 'cliente'),
                'cards' => [
                    ['Cotizaciones', $num($quotes), '#e8effd'],
                    ['Pedidos', $num($pedidos), '#ffedd5'],
                    ['Servicios', $num($servicios), '#e6f4ea'],
                    ['Saldo', $cobranza['denied'] ? '—' : '$' . number_format($cobranza['totals']['saldo'], 0), '#fef3c7'],
                ],
            ],
        ];
    }

    // ── Pestañas ───────────────────────────────────────────────────────────

    private function contactosTab(): array
    {
        $contacts = Schema::hasTable('customer_contacts')
            ? $this->c->contacts()->withCount(['quotes', 'deals'])->get()
            : collect();

        $rows = $contacts->map(fn (CustomerContact $k) => [
            'id' => $k->id,
            'cells' => [
                ['v' => $k->name, 'bold' => true],
                $k->position ?: '',
                $k->email ?: '',
                $k->phone ?: '',
                $k->is_primary ? ['v' => 'Principal', 'chip' => 'brand'] : '',
                ['v' => (string) $k->quotes_count, 'n' => (float) $k->quotes_count],
                ['v' => (string) $k->deals_count, 'n' => (float) $k->deals_count],
            ],
            'data' => ['id' => $k->id, 'name' => $k->name, 'position' => $k->position, 'email' => $k->email, 'phone' => $k->phone, 'is_primary' => (bool) $k->is_primary],
        ])->values()->all();

        return [
            'denied' => false,
            'count' => count($rows),
            'tables' => [[
                'id' => 'contactos', 'title' => 'Personas de contacto', 'openLabel' => 'el contacto', 'footTotals' => false,
                'columns' => [['label' => 'NOMBRE'], ['label' => 'CARGO'], ['label' => 'CORREO'], ['label' => 'TELÉFONO'], ['label' => 'PRINCIPAL'],
                    ['label' => 'COTIZACIONES', 'right' => true, 'type' => 'number'], ['label' => 'NEGOCIOS', 'right' => true, 'type' => 'number']],
                'rows' => $rows,
            ]],
            'contacts' => array_column($rows, 'data'),
        ];
    }

    private function quotesTab(): array
    {
        if (!$this->can('quotes')) {
            return $this->denied();
        }
        $q = Quote::where('customer_id', $this->c->id);
        $total = (clone $q)->count();
        $list = $q->with(['items' => fn ($x) => $x->select('id', 'quote_id', 'product_name')])
            ->orderByDesc('created_at')->orderByDesc('id')->limit(self::LIMIT)->get();
        $tone = ['draft' => 'neu', 'sent' => 'info', 'accepted' => 'ok', 'rejected' => 'bad', 'expired' => 'warn'];

        $rows = $list->map(function (Quote $x) use ($tone) {
            $first = $x->items->first();
            $detail = $first ? $first->product_name . ($x->items->count() > 1 ? ' + ' . ($x->items->count() - 1) . ' más' : '') : ($x->notes ? mb_strimwidth((string) $x->notes, 0, 80, '…') : '');

            return ['url' => $this->url('admin.quotes.show', $x->id), 'cells' => [
                $this->dateCell($x->created_at),
                ['v' => (string) $x->quote_number, 'mono' => true],
                $detail,
                ['v' => Quote::statusLabel((string) $x->status), 'chip' => $tone[$x->status] ?? 'neu'],
                $this->moneyCell($x->total, $x->currency, $x->exchange_rate),
            ]];
        })->all();

        // «+ Nueva cotización» siempre visible (actAlways del diseño) si existe la ruta.
        $action = Route::has('admin.quotes.create')
            ? ['label' => '+ Nueva cotización', 'url' => route('admin.quotes.create', ['customer_id' => $this->c->id])]
            : null;

        return [
            'denied' => false, 'count' => $total, 'main' => $total,
            'tables' => [[
                'id' => 'cotizaciones', 'title' => 'Cotizaciones', 'meta' => $total . ' en total', 'openLabel' => 'la cotización',
                'columns' => self::cols(true),
                'rows' => $rows,
                'action' => $action,
            ]],
        ];
    }

    private function pedidosTab(): array
    {
        $parts = ['so' => $this->can('sales-orders'), 'mdr' => $this->can('material-delivery-reports'), 'sh' => $this->can('shipments'), 'pk' => $this->can('pickups'), 'st' => $this->can('orders')];
        if (!array_filter($parts)) {
            return $this->denied();
        }
        $rows = [];
        $count = 0;
        $orders = 0;

        if ($parts['so']) {
            $q = SalesOrder::where('customer_id', $this->c->id);
            $n = (clone $q)->count();
            $count += $n;
            $orders += $n;
            $tone = ['pendiente' => 'neu', 'en_preparacion' => 'info', 'parcialmente_entregado' => 'warn', 'entregado' => 'ok', 'cancelado' => 'bad'];
            foreach ($q->with(['quote:id,quote_number,total,currency,exchange_rate'])->withCount('items')->orderByDesc('created_at')->limit(self::LIMIT)->get() as $o) {
                $detail = $o->items_count . ($o->items_count === 1 ? ' producto' : ' productos') . ($o->quote ? ' · desde ' . $o->quote->quote_number : '');
                $rows[] = ['url' => $this->url('admin.sales-orders.show', $o->id), 'ts' => $o->created_at?->timestamp ?? 0, 'cells' => [
                    $this->dateCell($o->created_at), ['v' => (string) $o->order_number, 'mono' => true], $detail,
                    ['v' => SalesOrder::statusLabel((string) $o->status), 'chip' => $tone[$o->status] ?? 'neu'],
                    $o->quote ? $this->moneyCell($o->quote->total, $o->quote->currency, $o->quote->exchange_rate) : '',
                ]];
            }
        }
        if ($parts['st']) {
            $q = StoreOrder::where('customer_id', $this->c->id);
            $n = (clone $q)->count();
            $count += $n;
            $orders += $n;
            foreach ($q->orderByDesc('created_at')->limit(self::LIMIT)->get() as $o) {
                $meta = StoreOrderStatus::meta((string) $o->status);
                $rows[] = ['url' => $this->url('admin.orders.show', $o->id), 'ts' => $o->created_at?->timestamp ?? 0, 'cells' => [
                    $this->dateCell($o->created_at), ['v' => (string) $o->order_number, 'mono' => true], 'Orden de la tienda en línea',
                    ['v' => $meta['label'] ?? (string) $o->status, 'chip' => $this->storeTone((string) $o->status)],
                    $this->moneyCell($o->total, $o->currency ?? 'MXN', null),
                ]];
            }
        }
        if ($parts['sh'] && Schema::hasColumn('shipments', 'customer_id')) {
            $q = Shipment::where('customer_id', $this->c->id);
            $count += (clone $q)->count();
            $tone = ['preparando' => 'warn', 'enviado' => 'info', 'en_transito' => 'info', 'entregado' => 'ok', 'incidencia' => 'bad'];
            foreach ($q->orderByDesc('created_at')->limit(self::LIMIT)->get() as $s) {
                $date = $s->fecha_envio ?? $s->created_at;
                $rows[] = ['url' => $this->url('admin.shipments.show', $s->id), 'ts' => $date ? Carbon::parse($date)->timestamp : 0, 'cells' => [
                    $this->dateCell($date), ['v' => $s->guia ?: ('Envío #' . $s->id), 'mono' => true],
                    'Envío' . ($s->documentNumber() ? ' · ' . $s->documentNumber() : '') . ($s->recipient_name ? ' · ' . $s->recipient_name : ''),
                    ['v' => ShipmentStatus::meta((string) $s->status)['label'] ?? (string) $s->status, 'chip' => $tone[$s->status] ?? 'neu'],
                    '',
                ]];
            }
        }
        if ($parts['pk'] && Schema::hasTable('pickups')) {
            $q = Pickup::where('customer_id', $this->c->id);
            $count += (clone $q)->count();
            $tone = ['programada' => 'info', 'en_ruta' => 'warn', 'recolectada' => 'warn', 'entregada' => 'ok', 'cancelada' => 'bad', 'incidencia' => 'bad'];
            foreach ($q->orderByDesc('scheduled_date')->limit(self::LIMIT)->get() as $p) {
                $date = $p->scheduled_date ?? $p->created_at;
                $rows[] = ['url' => $this->url('admin.pickups.show', $p->id), 'ts' => $date ? Carbon::parse($date)->timestamp : 0, 'cells' => [
                    $this->dateCell($date), ['v' => (string) $p->number, 'mono' => true], 'Recolección · ' . (PickupStatus::TYPES[$p->type] ?? $p->type),
                    ['v' => PickupStatus::label((string) $p->status), 'chip' => $tone[$p->status] ?? 'neu'],
                    '',
                ]];
            }
        }
        usort($rows, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        $deliveries = [];
        if ($parts['mdr']) {
            $list = MaterialDeliveryReport::where('customer_id', $this->c->id)->withCount('items')
                ->with(['salesOrder' => fn ($x) => $x->select('id', 'order_number')->withCount('items')])
                ->orderByDesc('delivery_date')->orderByDesc('id')->limit(self::LIMIT)->get();
            foreach ($list as $r) {
                $ordered = $r->salesOrder->items_count ?? null;
                $done = $ordered !== null && $ordered > 0 && $r->items_count >= $ordered;
                $sub = self::date($r->delivery_date ?? $r->created_at) . ' · ' . ($ordered ? $r->items_count . ' de ' . $ordered . ' partidas' : $r->items_count . ' partidas');
                $deliveries[] = [
                    't' => (string) $r->report_number, 'sub' => $sub,
                    'chip' => $ordered ? ($done ? ['Completo', 'ok'] : ['Parcial', 'warn']) : [$r->status_label, $r->status === 'signed' ? 'ok' : 'neu'],
                    'url' => $this->url('admin.material-delivery-reports.show', $r->id),
                ];
            }
        }

        return [
            'denied' => false, 'count' => $count, 'main' => $orders,
            'tables' => [[
                'id' => 'pedidos', 'title' => 'Pedidos de entrega', 'meta' => $count . ' en total', 'openLabel' => 'el documento',
                'columns' => self::cols(true),
                'rows' => array_map(fn ($r) => array_diff_key($r, ['ts' => 1]), $rows),
            ]],
            'deliveries' => $deliveries,
            'deliveriesDenied' => !$parts['mdr'],
        ];
    }

    private function serviciosTab(): array
    {
        $parts = ['ts' => $this->can('technical-services'), 'sr' => $this->can('service-reports'), 'mon' => $this->can('monitoring')];
        if (!array_filter($parts)) {
            return $this->denied();
        }
        $rows = [];
        $count = 0;
        if ($parts['ts']) {
            $q = TechnicalService::where('customer_id', $this->c->id);
            $count += (clone $q)->count();
            $tone = ['draft' => 'neu', 'scheduled' => 'info', 'in_progress' => 'warn', 'completed' => 'ok', 'cancelled' => 'bad'];
            foreach ($q->with('serviceType:id,name')->orderByDesc('service_date')->orderByDesc('id')->limit(self::LIMIT)->get() as $s) {
                $d = $s->service_date ?? $s->created_at;
                $rows[] = ['url' => $this->url('admin.technical-services.show', $s->id), 'ts' => $d ? Carbon::parse($d)->timestamp : 0, 'cells' => [
                    $this->dateCell($d), ['v' => $s->service_number ?: ('Servicio #' . $s->id), 'mono' => true],
                    $s->serviceType?->name ?: 'Servicio técnico', ['v' => $s->status_label, 'chip' => $tone[$s->status] ?? 'neu'],
                ]];
            }
        }
        if ($parts['sr']) {
            $q = ServiceReport::where('customer_id', $this->c->id);
            $count += (clone $q)->count();
            $types = Schema::hasTable('service_report_types') ? DB::table('service_report_types')->pluck('label', 'key')->all() : [];
            $tone = ['draft' => 'neu', 'in_progress' => 'warn', 'completed' => 'ok', 'signed' => 'ok'];
            foreach ($q->orderByDesc('service_date')->orderByDesc('id')->limit(self::LIMIT)->get() as $r) {
                $d = $r->service_date ?? $r->created_at;
                $rows[] = ['url' => $this->url('admin.service-reports.show', $r->id), 'ts' => $d ? Carbon::parse($d)->timestamp : 0, 'cells' => [
                    $this->dateCell($d), ['v' => (string) $r->report_number, 'mono' => true],
                    'Reporte: ' . ($types[$r->service_type] ?? (string) $r->service_type), ['v' => $r->status_label, 'chip' => $tone[$r->status] ?? 'neu'],
                ]];
            }
        }
        if ($parts['mon']) {
            $q = MonitoringProgram::where('customer_id', $this->c->id);
            $count += (clone $q)->count();
            $tone = ['active' => 'ok', 'paused' => 'warn', 'completed' => 'neu'];
            foreach ($q->orderByDesc('start_date')->limit(self::LIMIT)->get() as $p) {
                $d = $p->start_date ?? $p->created_at;
                $rows[] = ['url' => $this->url('admin.monitoring.show', $p->id), 'ts' => $d ? Carbon::parse($d)->timestamp : 0, 'cells' => [
                    $this->dateCell($d), ['v' => 'MON-' . str_pad((string) $p->id, 4, '0', STR_PAD_LEFT), 'mono' => true],
                    'Programa de monitoreo: ' . $p->name . ' · ' . $p->weeks . ' semanas', ['v' => $p->status_label, 'chip' => $tone[$p->status] ?? 'neu'],
                ]];
            }
        }
        usort($rows, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        return [
            'denied' => false, 'count' => $count, 'main' => $count,
            'tables' => [[
                'id' => 'servicios', 'title' => 'Servicios técnicos y reportes', 'meta' => $count . ' en total', 'openLabel' => 'el documento',
                'columns' => self::cols(false),
                'rows' => array_map(fn ($r) => array_diff_key($r, ['ts' => 1]), $rows),
            ]],
        ];
    }

    private function negociosTab(): array
    {
        $parts = ['d' => $this->can('deals'), 'p' => $this->can('projects'), 'l' => $this->can('leads-inbox')];
        if (!array_filter($parts)) {
            return $this->denied();
        }
        $rows = [];
        $count = 0;
        if ($parts['d']) {
            $q = Deal::where('customer_id', $this->c->id);
            $count += (clone $q)->count();
            foreach ($q->with('stage:id,name,is_won,is_lost')->orderByDesc('created_at')->limit(self::LIMIT)->get() as $d) {
                $st = $d->stage;
                $rows[] = ['url' => $this->url('admin.deals.show', $d->id), 'ts' => $d->created_at?->timestamp ?? 0, 'cells' => [
                    $this->dateCell($d->created_at), ['v' => (string) $d->folio, 'mono' => true], (string) $d->name,
                    ['v' => $st?->name ?? '—', 'chip' => $st && $st->is_won ? 'ok' : ($st && $st->is_lost ? 'bad' : 'info')],
                    $d->amount !== null ? $this->moneyCell($d->amount, $d->currency, null) : '',
                ]];
            }
        }
        if ($parts['p']) {
            $q = Project::where('customer_id', $this->c->id);
            $count += (clone $q)->count();
            $tone = ['levantamiento' => 'info', 'planeado' => 'info', 'en_ejecucion' => 'warn', 'pausado' => 'neu', 'cerrado' => 'ok'];
            foreach ($q->orderByDesc('created_at')->limit(self::LIMIT)->get() as $p) {
                $rows[] = ['url' => $this->url('admin.projects.show', $p->id), 'ts' => $p->created_at?->timestamp ?? 0, 'cells' => [
                    $this->dateCell($p->created_at), ['v' => (string) $p->project_number, 'mono' => true], 'Proyecto: ' . $p->name,
                    ['v' => Project::statusLabel($p->status), 'chip' => $tone[$p->status] ?? 'neu'], '',
                ]];
            }
        }
        if ($parts['l']) {
            $q = Lead::where('customer_id', $this->c->id);
            $count += (clone $q)->count();
            $tone = ['nuevo' => 'warn', 'contactado' => 'info', 'calificado' => 'ok', 'convertido' => 'ok', 'descartado' => 'bad'];
            foreach ($q->orderByDesc('created_at')->limit(self::LIMIT)->get() as $l) {
                // Los leads no tienen página propia (D6): sin enlace.
                $rows[] = ['url' => null, 'ts' => $l->created_at?->timestamp ?? 0, 'cells' => [
                    $this->dateCell($l->created_at), 'Lead #' . $l->id, 'Lead' . ($l->source ? ' · origen ' . $l->source : ''),
                    ['v' => $l->status_label, 'chip' => $tone[$l->status] ?? 'neu'], '',
                ]];
            }
        }
        usort($rows, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        return [
            'denied' => false, 'count' => $count, 'main' => $count,
            'tables' => [[
                'id' => 'negocios', 'title' => 'Negocios, proyectos y leads', 'meta' => $count . ' en total', 'openLabel' => 'el documento',
                'columns' => [['label' => 'FECHA', 'type' => 'date'], ['label' => 'FOLIO'], ['label' => 'DETALLE'], ['label' => 'ETAPA / ESTADO'], ['label' => 'MONTO', 'right' => true, 'type' => 'money']],
                'rows' => array_map(fn ($r) => array_diff_key($r, ['ts' => 1]), $rows),
            ]],
        ];
    }

    /** Cobranza: cargos (CXC) y pagos en tablas separadas; el resumen da Cargos / Pagos / Saldo (en MXN). */
    private function cobranzaTab(): array
    {
        $canR = $this->can('receivables');
        $canP = $this->can('payments');
        if (!$canR && !$canP) {
            return $this->denied() + ['totals' => ['cargos' => 0.0, 'pagos' => 0.0, 'saldo' => 0.0]];
        }
        $tables = [];
        $count = 0;
        $cargos = $pagos = $saldo = $paidYear = 0.0;
        $creditDays = null;
        $year = (int) now()->year;

        if ($canR) {
            $q = Receivable::where('customer_id', $this->c->id);
            $count += (clone $q)->count();
            $live = (clone $q)->whereNotIn('status', ['cancelada', 'cancelled', 'canceled'])->get(['total', 'balance', 'currency', 'exchange_rate']);
            foreach ($live as $r) {
                $cargos += self::mxn($r->total, $r->currency, $r->exchange_rate);
                $saldo += self::mxn($r->balance, $r->currency, $r->exchange_rate);
            }
            $creditDays = (clone $q)->orderByDesc('issue_date')->orderByDesc('id')->value('credit_days');

            $list = $q->orderByDesc('issue_date')->orderByDesc('id')->limit(self::LIMIT)->get();
            $orderNums = SalesOrder::whereIn('id', $list->where('source_type', 'sales_order')->pluck('source_id')->filter()->all())->pluck('order_number', 'id');
            $tone = ['pendiente' => 'warn', 'parcial' => 'warn', 'pagada' => 'ok', 'vencida' => 'bad', 'cancelada' => 'neu'];
            $label = ['pendiente' => 'Por vencer', 'parcial' => 'Parcial', 'pagada' => 'Pagada', 'vencida' => 'Vencida', 'cancelada' => 'Cancelada'];
            $rows = $list->map(function (Receivable $r) use ($orderNums, $tone, $label) {
                $src = $r->source_type === 'sales_order' && isset($orderNums[$r->source_id]) ? $orderNums[$r->source_id] : ($r->source_type ? Receivable::sourceLabel($r->source_type) : null);
                $detail = collect([$src, $r->credit_days !== null ? $r->credit_days . ' días de crédito' : null])->filter()->implode(' · ');

                return ['url' => $this->url('admin.receivables.show', $r->id), 'cells' => [
                    $this->dateCell($r->issue_date ?? $r->created_at), ['v' => (string) $r->number, 'mono' => true], $detail,
                    ['v' => $label[$r->status] ?? ucfirst((string) $r->status), 'chip' => $tone[$r->status] ?? 'neu'],
                    $this->moneyCell($r->total, $r->currency, $r->exchange_rate),
                    $this->moneyCell($r->balance, $r->currency, $r->exchange_rate),
                ]];
            })->all();
            $tables[] = [
                'id' => 'cobranza-cargos', 'title' => 'Cuentas por cobrar', 'meta' => count($rows) . ' cargos', 'openLabel' => 'la cuenta por cobrar',
                'columns' => [['label' => 'FECHA', 'type' => 'date'], ['label' => 'FOLIO'], ['label' => 'DETALLE'], ['label' => 'ESTADO'], ['label' => 'MONTO', 'right' => true, 'type' => 'money'], ['label' => 'SALDO', 'right' => true, 'type' => 'money']],
                'rows' => $rows,
            ];
        }
        if ($canP) {
            $q = Payment::where('customer_id', $this->c->id)->where(fn ($x) => $x->where('direction', 'in')->orWhereNull('direction'));
            $count += (clone $q)->count();
            $applied = (clone $q)->whereIn('status', ['aplicado', 'conciliado'])->get(['amount', 'currency', 'exchange_rate', 'payment_date']);
            foreach ($applied as $p) {
                $m = self::mxn($p->amount, $p->currency, $p->exchange_rate);
                $pagos += $m;
                if ($p->payment_date && Carbon::parse($p->payment_date)->year === $year) {
                    $paidYear += $m;
                }
            }
            $rows = $q->with('paymentMethod')->orderByDesc('payment_date')->orderByDesc('id')->limit(self::LIMIT)->get()->map(fn (Payment $p) => [
                'url' => $this->url('admin.payments.show', $p->id), 'cells' => [
                    $this->dateCell($p->payment_date ?? $p->created_at), ['v' => (string) $p->number, 'mono' => true],
                    collect([$p->paymentMethod->name ?? null, $p->reference ? 'Ref. ' . $p->reference : null])->filter()->implode(' · ') ?: 'Pago recibido',
                    ['v' => Payment::statusLabel((string) $p->status), 'chip' => Payment::statusTone((string) $p->status)],
                    $this->moneyCell($p->amount, $p->currency, $p->exchange_rate),
                ],
            ])->all();
            $tables[] = [
                'id' => 'cobranza-pagos', 'title' => 'Pagos recibidos', 'meta' => count($rows) . ' pagos', 'openLabel' => 'el pago',
                'columns' => self::cols(true),
                'rows' => $rows,
            ];
        }

        $summary = [];
        if ($canR) {
            $summary[] = ['Cargos', self::money($cargos), '#17191c'];
        }
        if ($canP) {
            $summary[] = ['Pagos', self::money($pagos), '#17191c'];
        }
        if ($canR) {
            $summary[] = ['Saldo pendiente', self::money($saldo), '#b91c1c'];
        }
        if ($canP) {
            $summary[] = ['Pagado en ' . $year, self::money($paidYear), '#15803d'];
        }
        if ($canR) {
            $summary[] = ['Días de crédito', $creditDays !== null ? (string) $creditDays : '—', '#17191c'];
        }

        return [
            'denied' => false, 'count' => $count, 'main' => $count,
            'tables' => $tables,
            'summary' => $summary,
            'statementUrl' => $canR && Route::has('admin.receivables.statement') ? route('admin.receivables.statement', $this->c->id) : null,
            'totals' => ['cargos' => round($cargos, 2), 'pagos' => round($pagos, 2), 'saldo' => round($saldo, 2)],
        ];
    }

    /** Portal: usuarios del equipo, roles REALES del cliente, órdenes de compra subidas y estado del acceso. */
    private function portalTab(): array
    {
        $members = $this->c->portalUsers()->with('role:id,name')->orderBy('first_name')->orderBy('last_name')->get();
        $rows = $members->map(fn ($m) => [
            'id' => $m->id,
            'cells' => [
                ['v' => $m->full_name, 'bold' => true], (string) $m->email, $m->role->name ?? 'Sin rol',
                $m->isActive() ? ['v' => 'Activo', 'chip' => 'ok'] : ['v' => 'Inactivo', 'chip' => 'neu'],
                $m->last_login_at ? ['v' => self::when($m->last_login_at), 'sort' => $m->last_login_at->format('Y-m-d H:i')] : ['v' => 'Nunca', 'muted' => true, 'sort' => ''],
            ],
            'data' => ['id' => $m->id, 'name' => $m->full_name, 'email' => $m->email, 'active' => $m->isActive(), 'role' => $m->role->name ?? null],
        ])->values()->all();

        $roles = CustomerPortalRole::where('customer_id', $this->c->id)->withCount('users')->orderByDesc('is_system')->orderBy('name')->get();

        $pos = CustomerPurchaseOrder::where('customer_id', $this->c->id)->with('quote:id,quote_number')->orderByDesc('created_at')->limit(self::LIMIT)->get();
        $poRows = $pos->map(fn (CustomerPurchaseOrder $o) => [
            'url' => $this->url('admin.customer-purchase-orders.download', $o->id),
            'cells' => [
                $this->dateCell($o->po_date ?? $o->created_at), ['v' => $o->po_number ?: 'OC #' . $o->id, 'mono' => true],
                (string) $o->original_name, $o->quote ? $o->quote->quote_number : '', method_exists($o, 'sizeLabel') ? $o->sizeLabel() : '',
            ],
        ])->all();

        return [
            'denied' => false,
            'count' => count($rows),
            'tables' => [[
                'id' => 'portal-usuarios', 'title' => 'Usuarios del portal', 'meta' => count($rows) . ' en total', 'openLabel' => 'el usuario', 'footTotals' => false,
                'columns' => [['label' => 'NOMBRE'], ['label' => 'CORREO'], ['label' => 'ROL'], ['label' => 'ESTADO'], ['label' => 'ÚLTIMO ACCESO']],
                'rows' => $rows,
            ], [
                'id' => 'portal-oc', 'title' => 'Órdenes de compra subidas por el cliente', 'meta' => count($poRows) . ' archivos', 'openLabel' => 'el archivo', 'footTotals' => false,
                'columns' => [['label' => 'FECHA', 'type' => 'date'], ['label' => 'FOLIO'], ['label' => 'ARCHIVO'], ['label' => 'COTIZACIÓN'], ['label' => 'TAMAÑO']],
                'rows' => $poRows,
            ]],
            'members' => array_column($rows, 'data'),
            'roles' => $roles->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'description' => (string) $r->description, 'users' => (int) $r->users_count])->all(),
            'access' => [
                'enabled' => (bool) $this->c->portal_access,
                'hasPassword' => !empty($this->c->password_hash),
            ],
        ];
    }

    /** Historial: bitácora (system_logs) del cliente y de sus contactos, en español. */
    private function historialTab(): array
    {
        if (!$this->u->hasPermission('clients', 'log') && !$this->u->hasPermission('audit')) {
            return $this->denied() + ['items' => []];
        }
        $contactIds = Schema::hasTable('customer_contacts') ? CustomerContact::where('customer_id', $this->c->id)->pluck('id')->all() : [];
        $cid = $this->c->id;
        $logs = SystemLog::with('performedBy:id,first_name,last_name')
            ->where(function ($q) use ($cid, $contactIds) {
                $q->where(fn ($x) => $x->where('entity_type', 'customer')->where('entity_id', $cid))
                    ->orWhere(fn ($x) => $x->where('entity_type', 'customer_contact')->where(function ($y) use ($contactIds, $cid) {
                        $y->whereIn('entity_id', $contactIds ?: [0])->orWhere('old_value->customer_id', $cid);
                    }));
            })
            ->orderByDesc('performed_at')->orderByDesc('id')->limit(60)->get();

        $items = $logs->map(fn (SystemLog $l) => [
            self::when($l->performed_at),
            $l->performedBy ? self::shortName($l->performedBy) : 'Sistema',
            $this->describe($l),
        ])->values()->all();

        return ['denied' => false, 'count' => 0, 'items' => $items];
    }

    // ── Bitácora en español ───────────────────────────────────────────────

    private const FIELD_LABELS = [
        'first_name' => 'el nombre', 'last_name' => 'el nombre', 'email' => 'el correo', 'phone' => 'el teléfono', 'whatsapp' => 'el WhatsApp',
        'company' => 'la empresa', 'rfc' => 'el RFC', 'tipo_persona' => 'el tipo de persona', 'document_type' => 'el tipo de documento',
        'source' => 'el origen', 'notes' => 'las notas internas', 'website' => 'el sitio web', 'status' => 'el estado',
        'name' => 'el nombre', 'position' => 'el cargo', 'sort_order' => 'el orden',
    ];

    private function describe(SystemLog $l): string
    {
        $new = (array) ($l->new_value ?? []);
        $old = (array) ($l->old_value ?? []);
        if ($l->entity_type === 'customer_contact') {
            $name = $new['name'] ?? $old['name'] ?? ('#' . $l->entity_id);
            if ($l->action === 'created') {
                return !empty($new['is_primary']) ? 'Registró a ' . $name . ' como contacto principal' : 'Agregó el contacto ' . $name;
            }
            if ($l->action === 'deleted') {
                return 'Eliminó el contacto ' . $name;
            }
            if (array_key_exists('is_primary', $new) && $new['is_primary']) {
                return 'Marcó a ' . $name . ' como contacto principal';
            }
            $name = CustomerContact::whereKey($l->entity_id)->value('name') ?? $name;

            return 'Modificó el contacto ' . $name . $this->fieldList($new);
        }

        if ($l->action === 'created') {
            return 'Creó el cliente';
        }
        if ($l->action === 'deleted') {
            return 'Eliminó el cliente';
        }
        if (array_key_exists('status', $new) && count($new) === 1) {
            return 'Cambió el estado a ' . ClientCatalogs::statusLabel($new['status']);
        }
        if (array_key_exists('portal_access', $new) && count($new) === 1) {
            return $new['portal_access'] ? 'Activó el acceso al portal' : 'Desactivó el acceso al portal';
        }

        return 'Modificó' . (ltrim($this->fieldList($new)) ?: ' el cliente');
    }

    private function fieldList(array $changes): string
    {
        $labels = [];
        foreach (array_keys($changes) as $k) {
            if ($k === 'portal_access') {
                $labels[] = 'el acceso al portal';
                continue;
            }
            if ($k === 'is_primary') {
                continue;
            }
            $labels[] = self::FIELD_LABELS[$k] ?? str_replace('_', ' ', $k);
        }
        $labels = array_values(array_unique($labels));
        if (!$labels) {
            return '';
        }
        $last = array_pop($labels);

        return ' ' . ($labels ? implode(', ', $labels) . ' y ' . $last : $last);
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    private function can(string $module): bool
    {
        return $this->u->hasPermission($module);
    }

    private function denied(): array
    {
        return ['denied' => true, 'count' => 0, 'main' => 0, 'tables' => []];
    }

    private function addressCount(): int
    {
        return $this->c->customer_addresses->whereIn('label', ['fiscal', 'envio'])->count()
            ?: $this->c->customer_addresses->count();
    }

    /** Ventas = cotizaciones aceptadas, convertidas a MXN con su tipo de cambio. */
    private function salesMxn(): float
    {
        $sum = 0.0;
        foreach (Quote::where('customer_id', $this->c->id)->where('status', 'accepted')->get(['total', 'currency', 'exchange_rate']) as $q) {
            $sum += self::mxn($q->total, $q->currency, $q->exchange_rate);
        }

        return round($sum, 2);
    }

    private function storeTone(string $s): string
    {
        return match ($s) {
            'entregado', 'pagado' => 'ok',
            'cancelado', 'reembolsado' => 'bad',
            'enviado', 'en_preparacion' => 'info',
            default => 'warn',
        };
    }

    private static function cols(bool $money): array
    {
        $c = [['label' => 'FECHA', 'type' => 'date'], ['label' => 'FOLIO'], ['label' => 'DETALLE'], ['label' => 'ESTADO']];
        if ($money) {
            $c[] = ['label' => 'MONTO', 'right' => true, 'type' => 'money'];
        }

        return $c;
    }

    private function url(string $name, $id): ?string
    {
        return Route::has($name) ? route($name, $id) : null;
    }

    private function dateCell($d): array
    {
        if (!$d) {
            return ['v' => '—', 'sort' => ''];
        }
        $d = Carbon::parse($d);

        return ['v' => self::date($d), 'sort' => $d->format('Y-m-d H:i:s')];
    }

    /** «$1,234.00» (MXN) o «$1,234.00 USD»; n = importe en MXN para el total del pie. */
    private function moneyCell($amount, ?string $currency, $rate): array
    {
        $cur = strtoupper($currency ?: 'MXN');

        return ['v' => self::money((float) $amount) . ($cur !== 'MXN' ? ' ' . $cur : ''), 'n' => round(self::mxn($amount, $cur, $rate), 2)];
    }

    public static function mxn($amount, ?string $currency, $rate): float
    {
        $cur = strtoupper($currency ?: 'MXN');
        $r = (float) $rate;

        return (float) $amount * ($cur !== 'MXN' && $r > 0 ? $r : 1);
    }

    public static function money(float $n): string
    {
        return ($n < 0 ? '-$' : '$') . number_format(abs($n), 2);
    }

    /** «02 dic 2026» */
    public static function date($d): string
    {
        if (!$d) {
            return '—';
        }
        $d = Carbon::parse($d);

        return $d->format('d') . ' ' . self::MONTHS[$d->month - 1] . ' ' . $d->format('Y');
    }

    /** «hoy 9:40» o «02 dic 2026». */
    public static function when($d): string
    {
        if (!$d) {
            return '—';
        }
        $d = Carbon::parse($d);

        return $d->isToday() ? 'hoy ' . $d->format('G:i') : self::date($d);
    }

    /** «Mariana R.» */
    public static function shortName($user): string
    {
        $first = trim((string) ($user->first_name ?? ''));
        $last = trim((string) ($user->last_name ?? ''));

        return trim($first . ($last !== '' ? ' ' . mb_substr($last, 0, 1) . '.' : '')) ?: ($user->name ?? 'Usuario');
    }
}
