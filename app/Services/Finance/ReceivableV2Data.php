<?php

namespace App\Services\Finance;

use App\Models\CollectionActivity;
use App\Models\Customer;
use App\Models\FinanceAttachment;
use App\Models\FinanceCfdi;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Quote;
use App\Models\Receivable;
use App\Services\FinanceService;
use App\Support\Cfdi\CfdiXml;
use App\Support\SapDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Cuentas por Cobrar v2 (Finanzas-receivables.dc.html): consulta de la hoja, filas, catálogos y datos de la ficha.
 * El estatus «Vencida» se calcula al vuelo (vencimiento < hoy con saldo), aunque markOverdue no haya corrido.
 */
class ReceivableV2Data
{
    /** Método del cobro (payments.method). */
    public const METHODS = [
        'spei' => 'Transferencia electrónica (SPEI)',
        'cheque' => 'Cheque nominativo',
        'deposito' => 'Depósito bancario',
        'efectivo' => 'Efectivo',
        'tarjeta_credito' => 'Tarjeta de crédito',
        'tarjeta_debito' => 'Tarjeta de débito',
    ];

    public const STATUS = [
        'pendiente' => ['Pendiente', 'neu'],
        'parcial' => ['Parcial', 'warn'],
        'vencida' => ['Vencida', 'bad'],
        'pagada' => ['Pagada', 'ok'],
        'cancelada' => ['Cancelada', 'neu'],
    ];

    public const BUCKETS = ['current' => 'Vigente', 'd30' => '1-30 días', 'd60' => '31-60 días', 'd90' => '61-90 días', 'd90p' => '+90 días'];

    // ── Hoja ─────────────────────────────────────────────────────────────

    public function query(Request $request): Builder
    {
        $q = Receivable::query()->with('customer:id,company,first_name,last_name');
        $today = now()->toDateString();
        $open = Receivable::openStatuses();

        if (($s = trim((string) $request->input('q', ''))) !== '') {
            $q->where(function ($w) use ($s) {
                $w->where('number', 'like', "%{$s}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('company', 'like', "%{$s}%")->orWhere('first_name', 'like', "%{$s}%")->orWhere('last_name', 'like', "%{$s}%"));
            });
        }
        if ($c = (int) $request->input('customer')) {
            $q->where('customer_id', $c);
        }
        switch ((string) $request->input('st', '')) {
            case 'vencida': $q->whereIn('status', $open)->where('due_date', '<', $today)->where('balance', '>', 0); break;
            case 'pendiente': $q->whereIn('status', ['pendiente', 'vencida'])->where('paid_amount', '<=', 0)->where('due_date', '>=', $today); break;
            case 'parcial': $q->whereIn('status', ['parcial', 'vencida'])->where('paid_amount', '>', 0)->where('due_date', '>=', $today); break;
            case 'pagada': $q->where('status', 'pagada'); break;
            case 'cancelada': $q->where('status', 'cancelada'); break;
        }
        if (($o = (string) $request->input('open', '')) === 'si') {
            $q->whereIn('status', $open);
        } elseif ($o === 'no') {
            $q->whereNotIn('status', $open);
        }
        if (in_array($cur = (string) $request->input('cur', ''), ['MXN', 'USD'], true)) {
            $q->where('currency', $cur);
        }
        switch ((string) $request->input('due', '')) {
            case 'vencida': $q->whereIn('status', $open)->where('due_date', '<', $today); break;
            case '30': $q->whereIn('status', $open)->whereBetween('due_date', [$today, now()->addDays(30)->toDateString()]); break;
            case 'mas': $q->whereIn('status', $open)->where('due_date', '>', now()->addDays(30)->toDateString()); break;
            case 'cerrada': $q->whereNotIn('status', $open); break;
        }
        if (isset(self::BUCKETS[$age = (string) $request->input('age', '')])) {
            $q->whereIn('status', $open);
            $d = fn (int $n) => now()->subDays($n)->toDateString();
            match ($age) {
                'current' => $q->where('due_date', '>=', $today),
                'd30' => $q->where('due_date', '<', $today)->where('due_date', '>=', $d(30)),
                'd60' => $q->where('due_date', '<', $d(30))->where('due_date', '>=', $d(60)),
                'd90' => $q->where('due_date', '<', $d(60))->where('due_date', '>=', $d(90)),
                'd90p' => $q->where('due_date', '<', $d(90)),
            };
        }
        // Filtros por columna (cf[clave]=texto).
        foreach ((array) $request->input('cf', []) as $k => $v) {
            $v = trim((string) $v);
            if ($v === '') {
                continue;
            }
            match ($k) {
                'number' => $q->where('number', 'like', "%{$v}%"),
                'customer' => $q->whereHas('customer', fn ($c) => $c->where('company', 'like', "%{$v}%")->orWhere('first_name', 'like', "%{$v}%")),
                'currency' => $q->where('currency', $v),
                'status' => $this->statusFilter($q, $v),
                default => null,
            };
        }

        return $q;
    }

    private function statusFilter(Builder $q, string $v): void
    {
        $r = new Request(['st' => $v]);
        $sub = $this->query($r);
        $q->whereIn('id', $sub->select('id'));
    }

    public function applySort(Builder $q, Request $request): void
    {
        $dir = $request->input('sort_dir') === 'desc' ? 'desc' : 'asc';
        $col = (string) $request->input('sort_col', '');
        $map = ['number' => 'number', 'issue' => 'issue_date', 'due' => 'due_date', 'plazo' => 'credit_days', 'total' => 'total', 'paid' => 'paid_amount', 'balance' => 'balance', 'currency' => 'currency', 'age' => 'due_date'];
        if (isset($map[$col])) {
            $q->orderBy($map[$col], $col === 'age' ? ($dir === 'asc' ? 'desc' : 'asc') : $dir)->orderBy('id');

            return;
        }
        if ($col === 'customer') {
            $q->orderBy(Customer::select('company')->whereColumn('customers.id', 'receivables.customer_id'), $dir)->orderBy('id');

            return;
        }
        if ($col === 'status') {
            $q->orderBy('status', $dir)->orderBy('id');

            return;
        }
        // Vista estándar: vencidas primero (abiertas por vencimiento más antiguo), luego el resto por folio.
        $open = "'" . implode("','", Receivable::openStatuses()) . "'";
        $q->orderByRaw("CASE WHEN status IN ($open) THEN 0 ELSE 1 END")->orderBy('due_date')->orderByDesc('id');
    }

    /** Totales de la hoja (Σ) del total filtrado, en MXN equivalente. */
    public function totals(Builder $q): array
    {
        $t = (clone $q)->reorder()->toBase()->selectRaw('COUNT(*) n, SUM(total*exchange_rate) t, SUM(paid_amount*exchange_rate) p, SUM(balance*exchange_rate) b')->first();

        return ['count' => (int) ($t->n ?? 0), 'total' => round((float) ($t->t ?? 0), 2), 'paid' => round((float) ($t->p ?? 0), 2), 'balance' => round((float) ($t->b ?? 0), 2)];
    }

    public static function status(Receivable $r): string
    {
        if ($r->status === 'cancelada' || $r->status === 'pagada') {
            return $r->status;
        }
        if ((float) $r->balance > 0.005 && $r->due_date && $r->due_date->copy()->startOfDay()->lt(now()->startOfDay())) {
            return 'vencida';
        }

        return (float) $r->paid_amount > 0 ? 'parcial' : ($r->status === 'vencida' ? 'pendiente' : $r->status);
    }

    public static function isLate(Receivable $r): bool
    {
        return self::status($r) === 'vencida';
    }

    public static function customerName(?Customer $c): string
    {
        return $c ? ($c->company ?: trim($c->first_name . ' ' . $c->last_name)) : '—';
    }

    public static function fichaUrl(int|string $id, array $q = []): string
    {
        return rtrim(route('admin.receivables-v2.index'), '/') . '/' . $id . ($q ? '?' . http_build_query($q) : '');
    }

    public function row(Receivable $r): array
    {
        $st = self::status($r);
        $open = $r->isOpen() || $st === 'vencida';
        $days = $open && $r->due_date ? (int) $r->due_date->copy()->startOfDay()->diffInDays(now()->startOfDay(), false) : 0;
        $bucket = $open ? Receivable::bucketFor(max(0, $days)) : null;

        return [
            'id' => $r->id,
            'number' => $r->number,
            'name' => $r->number,
            'label' => $r->number,
            'customer' => self::customerName($r->customer),
            'customer_id' => $r->customer_id,
            'origin' => $r->source_type ? Receivable::sourceLabel($r->source_type) . ($r->source_id ? ' #' . $r->source_id : '') : 'Manual',
            'issue' => SapDate::d($r->issue_date),
            'due' => SapDate::d($r->due_date),
            'plazo' => (int) $r->credit_days > 0 ? $r->credit_days . ' días' : 'Contado',
            'currency' => $r->currency,
            'total' => (float) $r->total,
            'paid' => (float) $r->paid_amount,
            'balance' => (float) $r->balance,
            'age' => $bucket ? (self::BUCKETS[$bucket] . ($days > 0 ? ' · ' . $days . ' d' : '')) : '—',
            'bucket' => $bucket,
            'days_overdue' => max(0, $days),
            'status' => $st,
            'status_label' => self::STATUS[$st][0] ?? $st,
            'status_tone' => self::STATUS[$st][1] ?? 'neu',
            'late' => $st === 'vencida',
            'open' => $open,
            'url' => self::fichaUrl($r->id),
        ];
    }

    public function columns(): array
    {
        $status = array_map(fn ($k) => ['value' => $k, 'label' => self::STATUS[$k][0], 'tone' => self::STATUS[$k][1]], array_keys(self::STATUS));
        $cols = [
            ['key' => 'number', 'label' => 'Folio', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 128],
            ['key' => 'customer', 'label' => 'Cliente', 'type' => 'text', 'width' => 230],
            ['key' => 'origin', 'label' => 'Origen', 'type' => 'text', 'width' => 130, 'visible' => false, 'sortable' => false, 'filterable' => false],
            ['key' => 'issue', 'label' => 'Emisión', 'type' => 'text', 'width' => 92, 'filterable' => false],
            ['key' => 'due', 'label' => 'Vencimiento', 'type' => 'text', 'width' => 100, 'filterable' => false],
            ['key' => 'plazo', 'label' => 'Plazo', 'type' => 'text', 'width' => 78, 'filterable' => false],
            ['key' => 'currency', 'label' => 'Moneda', 'type' => 'text', 'width' => 66, 'visible' => false],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'width' => 118, 'sum' => true, 'filterable' => false],
            ['key' => 'paid', 'label' => 'Pagado', 'type' => 'money', 'width' => 112, 'sum' => true, 'filterable' => false],
            ['key' => 'balance', 'label' => 'Saldo', 'type' => 'money', 'width' => 118, 'sum' => true, 'filterable' => false],
            ['key' => 'age', 'label' => 'Antigüedad', 'type' => 'text', 'width' => 118, 'filterable' => false],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'enum', 'width' => 92, 'labelKey' => 'status_label', 'options' => $status],
        ];

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    public function filterDefs(): array
    {
        $opts = fn (array $m) => array_map(fn ($k, $v) => ['value' => (string) $k, 'label' => $v], array_keys($m), $m);
        $customers = Customer::query()->whereIn('id', Receivable::query()->select('customer_id'))->get(['id', 'company', 'first_name', 'last_name'])
            ->map(fn ($c) => ['value' => (string) $c->id, 'label' => self::customerName($c)])->sortBy('label')->values()->all();

        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por folio o cliente…'],
            ['key' => 'customer', 'label' => 'Cliente', 'all' => 'Cliente: todos', 'options' => $customers],
            ['key' => 'st', 'label' => 'Estatus', 'all' => 'Todos los estatus', 'options' => $opts(array_map(fn ($s) => $s[0], self::STATUS))],
            ['key' => 'open', 'label' => 'Abiertas', 'all' => 'Abiertas y cerradas', 'options' => $opts(['si' => 'Solo abiertas (pendiente, parcial, vencida)', 'no' => 'Solo cerradas'])],
            ['key' => 'cur', 'label' => 'Moneda', 'all' => 'Moneda: todas', 'options' => $opts(['MXN' => 'MXN', 'USD' => 'USD'])],
            ['key' => 'due', 'label' => 'Vencimiento', 'all' => 'Cualquier fecha', 'options' => $opts(['vencida' => 'Ya vencidas', '30' => 'Vencen en 30 días o menos', 'mas' => 'Vencen en más de 30 días', 'cerrada' => 'Sin saldo'])],
            ['key' => 'age', 'label' => 'Antigüedad', 'all' => 'Todos los tramos', 'options' => $opts(self::BUCKETS)],
        ];
    }

    public function variants(): array
    {
        return [
            ['slug' => 'todas', 'name' => 'Todas', 'desc' => 'Vista estándar: vencidas primero', 'query' => new \stdClass()],
            ['slug' => 'abiertas', 'name' => 'Abiertas', 'desc' => 'Pendientes, parciales y vencidas', 'query' => ['open' => 'si']],
            ['slug' => 'vencidas', 'name' => 'Vencidas', 'desc' => 'Para cobranza', 'query' => ['st' => 'vencida']],
            ['slug' => 'pagadas', 'name' => 'Pagadas', 'desc' => 'Saldadas con cobros aplicados', 'query' => ['st' => 'pagada']],
            ['slug' => 'critica', 'name' => 'Cartera crítica (+90 días)', 'desc' => 'Tramo +90 de Antigüedad de saldos', 'query' => ['age' => 'd90p']],
        ];
    }

    /** Indicadores del encabezado de la hoja (MXN equivalente). */
    public function kpis(): array
    {
        $open = Receivable::query()->whereIn('status', Receivable::openStatuses());
        $today = now()->toDateString();
        $sum = fn (Builder $q) => round((float) (clone $q)->toBase()->sum(\Illuminate\Support\Facades\DB::raw('balance*exchange_rate')), 2);
        $late = (clone $open)->where('due_date', '<', $today)->where('balance', '>', 0);
        $next = (clone $open)->whereBetween('due_date', [$today, now()->addDays(30)->toDateString()]);
        $crit = (clone $open)->where('due_date', '<', now()->subDays(90)->toDateString());

        return [
            ['l' => 'Por cobrar', 'v' => $sum($open), 'd' => (clone $open)->count() . ' documentos abiertos', 'tone' => 'info', 'q' => ['open' => 'si']],
            ['l' => 'Vencido', 'v' => $sum($late), 'd' => (clone $late)->count() . ' documentos', 'tone' => 'bad', 'q' => ['st' => 'vencida']],
            ['l' => 'Flujo próximos 30 días', 'v' => $sum($next), 'd' => 'por cobrar con vencimiento en 30 días o menos', 'tone' => 'ok', 'q' => ['due' => '30']],
            ['l' => 'Más de 90 días', 'v' => $sum($crit), 'd' => 'Cartera crítica (antigüedad de saldos)', 'tone' => 'bad', 'q' => ['age' => 'd90p']],
        ];
    }

    // ── Catálogos ────────────────────────────────────────────────────────

    /** Cotizaciones ACEPTADAS (para «Cotización de origen»). */
    public static function acceptedQuotes(?int $customerId = null): array
    {
        $q = Quote::query()->where('status', 'accepted')->with('customer:id,company,first_name,last_name')->orderByDesc('accepted_at')->orderByDesc('id');
        if ($customerId) {
            $q->where('customer_id', $customerId);
        }

        return $q->limit(500)->get()->map(fn (Quote $x) => [
            'id' => $x->id,
            'number' => $x->quote_number,
            'customer_id' => $x->customer_id,
            'customer' => $x->customer ? self::customerName($x->customer) : ($x->guest_company ?: $x->guest_name ?: '—'),
            'date' => SapDate::d($x->accepted_at ?: $x->created_at),
            'currency' => strtoupper($x->currency ?: 'MXN') === 'USD' ? 'USD' : 'MXN',
            'exchange_rate' => (float) ($x->exchange_rate ?: 1),
            'subtotal' => round((float) $x->subtotal - (float) $x->discount_total, 2),
            'tax_total' => round((float) $x->tax_total, 2),
            'total' => round((float) $x->total, 2),
        ])->all();
    }

    /** Cuentas / bancos que reciben (catálogo de métodos de pago del admin). */
    public static function accounts(): array
    {
        return PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
            ->map(function (PaymentMethod $m) {
                $acct = preg_replace('/\D/', '', (string) ($m->account_number ?: $m->clabe));
                $label = trim(($m->bank_name ?: $m->name) . ($acct !== '' ? ' ·· ' . substr($acct, -4) : ''));

                return ['id' => $m->id, 'label' => $label ?: $m->name, 'detail' => $m->name . ($m->beneficiary_name ? ' · ' . $m->beneficiary_name : '')];
            })->all();
    }

    public static function customers(): array
    {
        return Customer::query()->orderBy('company')->get(['id', 'company', 'first_name', 'last_name', 'rfc'])
            ->map(fn ($c) => ['id' => $c->id, 'label' => self::customerName($c), 'rfc' => (string) $c->rfc])->sortBy('label')->values()->all();
    }

    // ── Ficha ────────────────────────────────────────────────────────────

    public function ficha(?Receivable $r): array
    {
        $isNew = ! $r || ! $r->exists;
        $st = $isNew ? 'pendiente' : self::status($r);
        $row = $isNew ? null : $this->row($r);

        $payments = [];
        $attachments = [];
        $activities = [];
        $cfdi = null;
        $cfdiFiles = [];
        if (! $isNew) {
            $apps = $r->applications()->with('payment.paymentMethod')->orderBy('id')->get();
            $docs = FinanceAttachment::for('receivable', $r->id)->with('payment', 'uploadedBy')->latest('id')->get();
            $acctMap = array_column(self::accounts(), 'label', 'id');
            $byPay = $docs->where('kind', 'comprobante')->whereNotNull('payment_id')->keyBy('payment_id');
            foreach ($apps as $a) {
                $p = $a->payment;
                if (! $p) {
                    continue;
                }
                $doc = $byPay->get($p->id);
                $payments[] = [
                    'id' => $p->id,
                    'number' => $p->number,
                    'date' => SapDate::d($p->payment_date),
                    'iso' => $p->payment_date?->toDateString(),
                    'method' => \App\Support\SapCatalog::label('collection-methods', $p->method) ?? ($p->method ?: '—'),
                    'account' => $p->payment_method_id ? ($acctMap[$p->payment_method_id] ?? ($p->paymentMethod?->name ?? '—')) : '—',
                    'reference' => $p->reference ?: '—',
                    'amount' => (float) $a->amount_applied,
                    'status' => $p->status === 'conciliado' ? 'Conciliado' : 'Aplicado',
                    'proof' => $doc ? FinanceAttachmentService::rows([$doc])[0] : null,
                ];
            }
            $attachments = FinanceAttachmentService::rows($docs->where('kind', 'comprobante')->values());
            $cfdiFiles = FinanceAttachmentService::rows($docs->whereIn('kind', ['cfdi_xml', 'cfdi_pdf'])->values());
            $activities = CollectionActivity::where('receivable_id', $r->id)->with('createdBy')->orderByDesc('activity_date')->orderByDesc('id')->get()
                ->map(fn ($g) => [
                    'id' => $g->id, 'date' => SapDate::d($g->activity_date), 'iso' => $g->activity_date?->toDateString(),
                    'type' => $g->type, 'type_label' => $g->typeLabel(), 'contact' => (string) $g->contact, 'result' => (string) $g->result,
                    'promise' => $g->promise_date ? SapDate::d($g->promise_date) : '', 'promise_iso' => $g->promise_date?->toDateString(),
                    'promise_amount' => $g->promise_amount !== null ? (float) $g->promise_amount : null,
                    'by' => $g->createdBy?->name ?? '—',
                ])->all();
            $cfdi = FinanceCfdi::for('receivable', $r->id);
        }

        $total = $isNew ? 0.0 : (float) $r->total;
        $xmlFile = collect($cfdiFiles)->firstWhere('kind', 'cfdi_xml');
        $cfdiTotal = $cfdi?->total !== null ? (float) $cfdi->total : null;
        $warn = [];
        if ($xmlFile && $xmlFile['cfdi_total'] !== null && abs((float) $xmlFile['cfdi_total'] - $total) > 0.005) {
            $warn[] = CfdiXml::totalWarning(['total' => $xmlFile['cfdi_total']], $total, 'la cuenta por cobrar');
        }
        if ($cfdiTotal !== null && abs($cfdiTotal - $total) > 0.005 && ! $warn) {
            $warn[] = 'El total capturado del CFDI ($' . number_format($cfdiTotal, 2) . ') no coincide con el de la cuenta por cobrar ($' . number_format($total, 2) . ').';
        }

        // REP (complementos de pago): uno por cobro cuando la factura es PPD. Sin PAC: «Pendiente de timbrar».
        $reps = [];
        if ($cfdi && $cfdi->isPpd()) {
            $prev = $total;
            foreach ($payments as $i => $p) {
                $ins = round($prev - $p['amount'], 2);
                $reps[] = ['folio' => 'REP-' . preg_replace('/^PAG-/', '', $p['number']), 'uuid' => '—', 'date' => $p['date'], 'payment' => $p['number'],
                    'parc' => $i + 1, 'before' => $prev, 'paid' => $p['amount'], 'after' => $ins, 'status' => 'Pendiente de timbrar'];
                $prev = $ins;
            }
        }

        // Siguiente acción: la promesa más reciente manda.
        $prom = collect($activities)->first(fn ($g) => $g['promise_iso']);
        $promSt = null;
        if ($prom) {
            $promSt = (! $isNew && (float) $r->balance <= 0.005) ? ['Cumplida', 'ok'] : ($prom['promise_iso'] < now()->toDateString() ? ['Incumplida', 'bad'] : ['Vigente', 'warn']);
        }

        return [
            'isNew' => $isNew,
            'id' => $r?->id,
            'number' => $r?->number,
            'status' => $st,
            'status_label' => self::STATUS[$st][0] ?? $st,
            'status_tone' => self::STATUS[$st][1] ?? 'neu',
            'row' => $row,
            'form' => [
                'customer_id' => $r?->customer_id,
                'customer' => $isNew ? '' : self::customerName($r->customer),
                'quote_id' => $r && $r->source_type === 'quote' ? $r->source_id : null,
                'quote' => $r && $r->source_type === 'quote' ? Quote::whereKey($r->source_id)->value('quote_number') : null,
                'issue_date' => $isNew ? now()->toDateString() : $r->issue_date?->toDateString(),
                'credit_days' => $isNew ? 30 : (int) $r->credit_days,
                'due_date' => $isNew ? '' : $r->due_date?->toDateString(),
                'currency' => $r?->currency ?: 'MXN',
                'exchange_rate' => $r && $r->currency === 'USD' ? (float) $r->exchange_rate : null,
                'subtotal' => $isNew ? null : (float) $r->subtotal,
                'tax_total' => $isNew ? null : (float) $r->tax_total,
                'total' => $isNew ? null : (float) $r->total,
                'notes' => (string) ($r?->notes ?? ''),
            ],
            'amounts' => [
                'total' => $total, 'paid' => $isNew ? 0.0 : (float) $r->paid_amount, 'balance' => $isNew ? 0.0 : (float) $r->balance,
                'balance_mxn' => $isNew ? 0.0 : $r->balanceMxn(), 'days_overdue' => $row['days_overdue'] ?? 0, 'age' => $row['age'] ?? 'Vigente',
            ],
            'createdBy' => $r?->createdBy?->name ?? '—',
            'canPay' => ! $isNew && in_array($st, ['pendiente', 'parcial', 'vencida'], true) && (float) $r->balance > 0.005,
            'hasPayments' => (bool) $payments,
            'payments' => $payments,
            'attachments' => $attachments,
            'activities' => $activities,
            'next' => [
                'promise' => $prom ? $prom['promise'] . ($prom['promise_amount'] ? ' · $' . number_format($prom['promise_amount'], 2) : '') : '—',
                'promise_status' => $promSt,
                'last' => $activities ? $activities[0]['date'] . ' · ' . $activities[0]['type_label'] : '—',
                'owner' => $r?->createdBy?->name ?? ($activities[0]['by'] ?? '—'),
            ],
            'cfdi' => [
                'uuid' => $cfdi?->uuid ?? '',
                'series_folio' => $cfdi ? $cfdi->seriesFolio() : '',
                'issue_date' => $cfdi?->issue_date?->toDateString() ?? '',
                'receiver_rfc' => $cfdi?->receiver_rfc ?: ($r?->customer?->rfc ?? ''),
                'cfdi_use' => $cfdi?->cfdi_use ?? '',
                'payment_method' => $cfdi?->payment_method ?? ((int) ($r?->credit_days ?? 0) > 0 ? 'PPD' : 'PUE'),
                'payment_form' => $cfdi?->payment_form ?? '',
                'total' => $cfdiTotal,
                'files' => $cfdiFiles,
                'warn' => implode(' ', array_filter($warn)),
                'reps' => $reps,
                'saved' => (bool) $cfdi,
            ],
        ];
    }

    /** Registra un cobro aplicado a la CxC (Payment + PaymentApplication reales). */
    public function registerCobro(Receivable $r, array $d, ?\Illuminate\Http\UploadedFile $proof, ?int $userId): Payment
    {
        $payment = app(FinanceService::class)->registerPayment([
            'direction' => 'in',
            'customer_id' => $r->customer_id,
            'payment_date' => $d['payment_date'],
            'amount' => $d['amount'],
            'currency' => $r->currency,
            'exchange_rate' => $r->exchange_rate,
            'payment_method_id' => $d['payment_method_id'] ?? null,
            'reference' => $d['reference'] ?? null,
            'notes' => $d['notes'] ?? null,
        ], null, [['id' => $r->id, 'amount' => $d['amount']]], $userId);
        $payment->method = $d['method'];
        $payment->save();
        if ($proof) {
            app(FinanceAttachmentService::class)->store($proof, 'receivable', $r->id, 'comprobante', $payment->id, $userId);
        }

        return $payment;
    }

    public static function parseDate(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }

        return SapDate::parse($v) ?? (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null);
    }

    public static function today(): Carbon
    {
        return now()->startOfDay();
    }
}
