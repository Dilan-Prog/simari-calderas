<?php

namespace App\Http\Controllers\Backend\PaymentsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Supplier;
use App\Services\FinanceService;
use App\Support\SapDate;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Pagos v2 — Vista general «Índice de pagos» (Finanzas-payments.dc.html, pantalla listado, motor «hoja ALV» de
 * Productos). La página se pinta vacía; payments-list.js pide a data() las filas con filtros (M.filters), variantes
 * (M.variants), indicadores (M.kpis), orden y paginación del servidor. Lote: Conciliar, Quitar conciliación y Cancelar
 * con las mismas reglas de FinanceService que la pantalla clásica (y que los diálogos de pago de CxC / CxP).
 * Montos de los indicadores: MXN equivalente (monto × exchange_rate), sin pagos cancelados.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'payments-v2';

    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 25;
    public const MAX_ROWS = 5000;

    /** Filtros de la hoja (query string) que entiende filtered(). */
    public const FILTER_KEYS = ['q', 'dir', 'st', 'cur', 'method', 'mon'];

    /** Estatus del diseño: clave => [etiqueta, tono]. */
    public const STATUSES = [
        'pendiente' => ['Pendiente', 'warn'],
        'aplicado' => ['Aplicado', 'ok'],
        'conciliado' => ['Conciliado', 'info'],
        'cancelado' => ['Cancelado', 'bad'],
    ];

    public const DIRECTIONS = ['in' => ['Cobro', 'info'], 'out' => ['Pago a proveedor', 'brand']];

    public function index(Request $request)
    {
        $user = $request->user();
        $R = fn (string $name, array $p = []) => Route::has($name) ? route($name, $p) : null;
        $can = fn (string $m, string $a = 'view') => $user && $user->hasPermission($m, $a);

        $config = [
            'gridKey' => self::GRID_KEY,
            'columns' => $this->columns(),
            'perPage' => self::PER_PAGE_OPTIONS,
            ...\App\Support\SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
            'filters' => self::filterDefs(),
            'variants' => self::variants(),
            'kpis' => self::kpis(),
            'canCreate' => $can('payments', 'create'),
            'canEdit' => $can('payments', 'edit'),
            'canDelete' => $can('payments', 'delete'),
            'initialQuery' => array_filter($request->only(self::FILTER_KEYS), fn ($v) => is_scalar($v) && $v !== ''),
            'initialVariant' => (string) $request->query('variante', ''),
            'openExport' => $request->boolean('exportar'),
            'urls' => [
                'index' => route('admin.payments-v2.index'),
                'data' => route('admin.payments-v2.data'),
                'export' => route('admin.payments-v2.export'),
                'exportColumns' => route('admin.payments-v2.export.columns'),
                'bulk' => route('admin.payments-v2.bulk'),
                'layouts' => route('admin.payments-v2.layouts.index'),
                'show' => self::fichaUrl('__ID__'),
                'create' => route('admin.payments-v2.create'),
                'classic' => route('admin.payments.index', ['clasica' => 1]),
                'tableExport' => $R('admin.sap.table-export'),
            ],
        ];

        return view('admin.payments-v2.index', ['config' => $config]);
    }

    /** /admin/pagos-v2/{id}. */
    public static function fichaUrl(int|string $id): string
    {
        return rtrim(route('admin.payments-v2.index'), '/') . '/' . $id;
    }

    public function data(Request $request): JsonResponse
    {
        $f = self::filtersFrom($request->all());
        $query = self::filtered($f);
        self::applyColumnFilters($query, (array) $request->input('cf', []));

        $total = (clone $query)->toBase()->getCountForPagination();
        $sums = (clone $query)->toBase()->cloneWithout(['columns', 'orders'])->cloneWithoutBindings(['select', 'order'])->selectRaw(
            "SUM(CASE WHEN payments.status <> 'cancelado' THEN payments.amount * payments.exchange_rate ELSE 0 END) AS amount_mxn, "
            . "SUM(CASE WHEN payments.status <> 'cancelado' THEN GREATEST(payments.amount - payments.applied_amount, 0) * payments.exchange_rate ELSE 0 END) AS unapplied_mxn"
        )->first();

        $perPage = $this->perPage($request);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        self::sort($query, (string) $request->input('sort_col', ''), $request->input('sort_dir') === 'desc' ? 'desc' : 'asc');
        $rows = $query->forPage($page, $perPage)->get();

        return response()->json([
            'rows' => $rows->map(fn (Payment $p) => self::row($p))->values(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'totals' => [
                'count' => $total,
                'amount_mxn' => round((float) ($sums->amount_mxn ?? 0), 2),
                'unapplied_mxn' => round((float) ($sums->unapplied_mxn ?? 0), 2),
            ],
            'kpis' => self::kpis(),
            'generated_at' => now()->format('H:i'),
        ]);
    }

    /**
     * Acciones en lote (M.bulk): {action: conciliar|desconciliar|cancelar, ids[]}. Mismas reglas que la ficha:
     * conciliar solo pagos aplicados; cancelar desaplica sus documentos (los conciliados primero se desconcilian).
     */
    public function bulk(Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:conciliar,desconciliar,cancelar'],
            'ids' => ['required', 'array', 'min:1', 'max:' . self::MAX_ROWS],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Selecciona al menos un pago.']);

        $done = [];
        $skipped = [];
        foreach (Payment::whereIn('id', $data['ids'])->orderBy('id')->get() as $p) {
            try {
                $reason = match ($data['action']) {
                    'conciliar' => $p->status === 'aplicado' ? null : ($p->status === 'conciliado' ? 'Ya estaba conciliado.' : 'Solo se concilian pagos aplicados.'),
                    'desconciliar' => $p->status === 'conciliado' ? null : 'No estaba conciliado.',
                    'cancelar' => $p->status === 'cancelado' ? 'Ya estaba cancelado.' : null,
                };
                if ($reason) {
                    $skipped[] = ['id' => $p->id, 'number' => $p->number, 'reason' => $reason];
                    continue;
                }
                DB::transaction(function () use ($data, $p, $finance) {
                    match ($data['action']) {
                        'conciliar' => $finance->reconcile($p),
                        'desconciliar' => $finance->unreconcile($p),
                        'cancelar' => self::cancel($finance, $p),
                    };
                });
                $done[] = $p->id;
            } catch (DomainException $e) {
                $skipped[] = ['id' => $p->id, 'number' => $p->number, 'reason' => $e->getMessage()];
            }
        }

        $n = count($done);
        $verb = ['conciliar' => ['conciliado', 'conciliados'], 'desconciliar' => ['sin conciliación', 'sin conciliación'], 'cancelar' => ['cancelado', 'cancelados']][$data['action']];
        $title = ['conciliar' => 'Conciliar', 'desconciliar' => 'Quitar conciliación', 'cancelar' => 'Cancelar'][$data['action']];
        $msg = $title . ': ' . ($n ? $n . ' ' . ($n === 1 ? 'pago ' . $verb[0] : 'pagos ' . $verb[1]) : 'ningún pago cambió');
        if ($skipped) {
            $msg .= ' · ' . count($skipped) . ' sin cambio (' . implode(', ', array_map(fn ($s) => $s['number'] . ': ' . rtrim($s['reason'], '.'), array_slice($skipped, 0, 2))) . (count($skipped) > 2 ? '…' : '') . ')';
        }

        return response()->json(['ok' => $n > 0, 'done' => $done, 'skipped' => $skipped, 'message' => $msg]);
    }

    /** Cancelar del diseño: un pago conciliado primero se desconcilia; luego se desaplica de sus documentos. */
    public static function cancel(FinanceService $finance, Payment $p): Payment
    {
        if ($p->status === 'conciliado') {
            $finance->unreconcile($p);
        }

        return $finance->cancelPayment($p->refresh());
    }

    // ── Consulta compartida (hoja y Exportar) ──────────────────────────────

    public static function filtersFrom(array $input): array
    {
        $f = [];
        foreach (self::FILTER_KEYS as $k) {
            $v = $input[$k] ?? null;
            $f[$k] = is_scalar($v) ? trim((string) $v) : '';
        }

        return $f;
    }

    public static function hasFilters(array $f): bool
    {
        return collect($f)->contains(fn ($v) => $v !== '' && $v !== null);
    }

    private static function like(string $term): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';
    }

    private static function partyMatch(Builder $w, string $like, bool $or = true): void
    {
        $m = $or ? 'orWhereHas' : 'whereHas';
        $w->{$m}('customer', fn ($c) => $c->where('company', 'like', $like)->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
            ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like]))
            ->orWhereHas('supplier', fn ($s) => $s->where('company_name', 'like', $like)->orWhere('contact_name', 'like', $like));
    }

    public static function filtered(array $f, bool $withRelations = true): Builder
    {
        $q = Payment::query()->select('payments.*');
        if ($withRelations) {
            $q->with(['customer:id,company,first_name,last_name', 'supplier:id,company_name,contact_name', 'paymentMethod:id,name'])
                ->withCount('applications');
        }

        if (($term = $f['q'] ?? '') !== '') {
            $like = self::like($term);
            $q->where(function (Builder $w) use ($like) {
                $w->where('payments.number', 'like', $like)->orWhere('payments.reference', 'like', $like);
                self::partyMatch($w, $like);
            });
        }
        if (isset(self::DIRECTIONS[$f['dir'] ?? ''])) {
            $q->where('payments.direction', $f['dir']);
        }
        if (isset(self::STATUSES[$f['st'] ?? ''])) {
            $q->where('payments.status', $f['st']);
        }
        if (in_array($f['cur'] ?? '', ['MXN', 'USD'], true)) {
            $q->where('payments.currency', $f['cur']);
        }
        if (($m = $f['method'] ?? '') !== '') {
            $m === 'none' ? $q->whereNull('payments.payment_method_id') : (ctype_digit($m) ? $q->where('payments.payment_method_id', (int) $m) : null);
        }
        $start = now()->startOfMonth()->toDateString();
        $prev = now()->startOfMonth()->subMonth()->toDateString();
        match ($f['mon'] ?? '') {
            'este' => $q->whereDate('payments.payment_date', '>=', $start),
            'ant' => $q->whereDate('payments.payment_date', '>=', $prev)->whereDate('payments.payment_date', '<', $start),
            'prev' => $q->whereDate('payments.payment_date', '<', $prev),
            default => null,
        };

        return $q;
    }

    /** Filtro por columna de la barra ALV: cf[number|party|method_ref] contiene; cf[direction|status|currency] lista. */
    public static function applyColumnFilters(Builder $q, array $cf): void
    {
        foreach ($cf as $key => $val) {
            if (! is_scalar($val) || trim((string) $val) === '') {
                continue;
            }
            $val = trim((string) $val);
            $like = self::like($val);
            switch ($key) {
                case 'number':
                    $q->where('payments.number', 'like', $like);
                    break;
                case 'party':
                    $q->where(fn ($w) => self::partyMatch($w, $like, false));
                    break;
                case 'method_ref':
                    $q->where(fn ($w) => $w->where('payments.reference', 'like', $like)->orWhereHas('paymentMethod', fn ($m) => $m->where('name', 'like', $like)));
                    break;
                case 'direction':
                    $q->whereIn('payments.direction', explode(',', $val));
                    break;
                case 'status':
                    $q->whereIn('payments.status', explode(',', $val));
                    break;
                case 'currency':
                    $q->whereIn('payments.currency', explode(',', $val));
                    break;
            }
        }
    }

    public static function sort(Builder $q, string $col, string $dir): void
    {
        $party = "COALESCE((SELECT COALESCE(NULLIF(c.company, ''), CONCAT_WS(' ', c.first_name, c.last_name)) FROM customers c WHERE c.id = payments.customer_id),"
            . " (SELECT COALESCE(NULLIF(s.company_name, ''), s.contact_name) FROM suppliers s WHERE s.id = payments.supplier_id))";
        match ($col) {
            'number' => $q->orderBy('payments.number', $dir),
            'direction' => $q->orderBy('payments.direction', $dir),
            'party' => $q->orderByRaw("$party $dir"),
            'payment_date' => $q->orderBy('payments.payment_date', $dir),
            'method_ref' => $q->orderBy(PaymentMethod::query()->select('name')->whereColumn('payment_methods.id', 'payments.payment_method_id'), $dir),
            'amount' => $q->orderBy('payments.amount', $dir),
            'unapplied' => $q->orderByRaw("GREATEST(payments.amount - payments.applied_amount, 0) $dir"),
            'status' => $q->orderByRaw("FIELD(payments.status, 'pendiente','aplicado','conciliado','cancelado') $dir"),
            // Vista estándar del diseño: más recientes primero.
            default => $q->orderByDesc('payments.payment_date'),
        };
        $q->orderByDesc('payments.id');
    }

    /** Fila de la hoja (también la usan Exportar y el diálogo Eliminar). */
    public static function row(Payment $p): array
    {
        $rate = (float) ($p->exchange_rate ?: 1);
        $amount = round((float) $p->amount, 2);
        $applied = round((float) $p->applied_amount, 2);
        $unapplied = $p->status === 'cancelado' ? 0.0 : $p->unappliedAmount();
        [$stLabel, $stTone] = self::STATUSES[$p->status] ?? [Payment::statusLabel((string) $p->status), 'neu'];
        [$dirLabel, $dirTone] = self::DIRECTIONS[$p->direction] ?? ['—', 'neu'];
        $dirLabel = $p->typeName() ?? $dirLabel;   // tipo creado en la lupa (Anticipo, Devolución…)
        $method = $p->paymentMethod?->name;
        $ref = trim((string) $p->reference);
        $apps = (int) ($p->applications_count ?? $p->applications()->count());

        return [
            'id' => $p->id,
            'number' => $p->number,
            'name' => $p->number,
            'label' => $p->number,
            'sku' => $p->number,
            'url' => self::fichaUrl($p->id),
            'direction' => (string) $p->direction,
            'direction_label' => $dirLabel,
            'direction_tone' => $dirTone,
            'party' => $p->partyName(),
            'party_id' => $p->isIncoming() ? $p->customer_id : $p->supplier_id,
            'payment_date' => SapDate::d($p->payment_date, '—'),
            'date_iso' => $p->payment_date?->toDateString(),
            'method' => $method ?: '',
            'reference' => $ref,
            'method_ref' => trim(($method ?: 'Sin método') . ($ref !== '' ? ' · ' . $ref : '')),
            'currency' => (string) ($p->currency ?: 'MXN'),
            'exchange_rate' => $rate,
            'amount' => $amount,
            'amount_mxn' => round($amount * $rate, 2),
            'applied' => $applied,
            'unapplied' => $unapplied,
            'status' => (string) $p->status,
            'status_label' => $stLabel,
            'status_tone' => $stTone,
            'reconciled_at' => $p->reconciled_at ? SapDate::dt($p->reconciled_at) : '',
            'applications' => $apps,
            'has_proof' => (bool) $p->proof_path,
            'can_reconcile' => $p->status === 'aplicado',
            'can_unreconcile' => $p->status === 'conciliado',
            'can_cancel' => $p->status !== 'cancelado',
            'deletable' => $apps === 0 && in_array($p->status, ['pendiente', 'cancelado'], true),
        ];
    }

    /** Indicadores del diseño (M.kpis): montos del mes en MXN equivalente y conteos; cada uno aplica su filtro. */
    public static function kpis(): array
    {
        $start = now()->startOfMonth()->toDateString();
        $month = fn (string $dir) => round((float) Payment::where('direction', $dir)->where('status', '<>', 'cancelado')
            ->whereDate('payment_date', '>=', $start)->sum(DB::raw('amount * exchange_rate')), 2);
        $count = fn (string $dir) => Payment::where('direction', $dir)->where('status', '<>', 'cancelado')->whereDate('payment_date', '>=', $start)->count();
        $in = $month('in');
        $out = $month('out');
        $nIn = $count('in');
        $nOut = $count('out');
        $toRec = Payment::where('status', 'aplicado')->count();
        $pend = Payment::where('status', 'pendiente')->count();
        $pagos = fn (int $n) => $n . ' ' . ($n === 1 ? 'pago' : 'pagos');

        return [
            ['key' => 'cobrado', 'label' => 'COBRADO ESTE MES', 'amount' => $in, 'value' => self::money0($in), 'desc' => $pagos($nIn) . ' · MXN equivalente', 'color' => '#15803d', 'count' => $nIn, 'filter' => ['dir' => 'in', 'mon' => 'este']],
            ['key' => 'pagado', 'label' => 'PAGADO ESTE MES', 'amount' => $out, 'value' => self::money0($out), 'desc' => $pagos($nOut) . ' · MXN equivalente', 'color' => '#c2410c', 'count' => $nOut, 'filter' => ['dir' => 'out', 'mon' => 'este']],
            ['key' => 'porconciliar', 'label' => 'POR CONCILIAR', 'amount' => null, 'value' => (string) $toRec, 'desc' => 'Pagos aplicados sin conciliar', 'color' => '#a16207', 'count' => $toRec, 'filter' => ['st' => 'aplicado']],
            ['key' => 'sinaplicar', 'label' => 'SIN APLICAR', 'amount' => null, 'value' => (string) $pend, 'desc' => 'Pagos pendientes de aplicar', 'color' => '#a16207', 'count' => $pend, 'filter' => ['st' => 'pendiente']],
        ];
    }

    public static function money0(float $v): string
    {
        return '$' . number_format($v, 0, '.', ',');
    }

    public static function money(float $v): string
    {
        return '$' . number_format($v, 2, '.', ',');
    }

    /** Filtros del diseño (M.filters). */
    public static function filterDefs(): array
    {
        $opts = fn (array $map) => collect($map)->map(fn ($l, $k) => ['value' => (string) $k, 'label' => is_array($l) ? $l[0] : $l])->values()->all();
        $methods = PaymentMethod::orderBy('name')->get(['id', 'name'])->map(fn ($m) => ['value' => (string) $m->id, 'label' => $m->name])->all();
        $methods[] = ['value' => 'none', 'label' => 'Sin método'];

        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por folio, referencia, cliente o proveedor…'],
            ['key' => 'dir', 'label' => 'Tipo', 'all' => 'Cobros y pagos', 'options' => [['value' => 'in', 'label' => 'Cobros (recibidos)'], ['value' => 'out', 'label' => 'Pagos a proveedor (emitidos)']]],
            ['key' => 'st', 'label' => 'Estatus', 'all' => 'Todos los estatus', 'options' => $opts(self::STATUSES)],
            ['key' => 'cur', 'label' => 'Moneda', 'all' => 'Moneda: todas', 'options' => [['value' => 'MXN', 'label' => 'MXN'], ['value' => 'USD', 'label' => 'USD']]],
            ['key' => 'method', 'label' => 'Método', 'all' => 'Método: todos', 'options' => $methods],
            ['key' => 'mon', 'label' => 'Fecha', 'all' => 'Cualquier fecha', 'options' => [['value' => 'este', 'label' => 'Este mes'], ['value' => 'ant', 'label' => 'Mes anterior'], ['value' => 'prev', 'label' => 'Anteriores']]],
        ];
    }

    /** Variantes del diseño (M.variants). «Complementos por timbrar» (propuesta) queda fuera: no hay timbrado de complementos. */
    public static function variants(): array
    {
        return [
            ['slug' => 'todas', 'name' => 'Todos', 'desc' => 'Más recientes primero', 'query' => new \stdClass()],
            ['slug' => 'recibidos', 'name' => 'Recibidos', 'desc' => 'Cobros de clientes', 'query' => ['dir' => 'in']],
            ['slug' => 'emitidos', 'name' => 'Emitidos', 'desc' => 'Pagos a proveedores', 'query' => ['dir' => 'out']],
            ['slug' => 'por-conciliar', 'name' => 'Por conciliar', 'desc' => 'Pagos aplicados sin conciliar', 'query' => ['st' => 'aplicado']],
            ['slug' => 'sin-aplicar', 'name' => 'Sin aplicar', 'desc' => 'Pagos pendientes de aplicar', 'query' => ['st' => 'pendiente']],
        ];
    }

    /** Columnas del diseño (M.cols): FOLIO … ESTATUS. Hoja de solo lectura. */
    public function columns(): array
    {
        $cols = [
            ['key' => 'number', 'label' => 'Folio', 'frozen' => true, 'link' => true, 'width' => 128, 'filterable' => true],
            ['key' => 'direction', 'label' => 'Tipo', 'type' => 'enum', 'labelKey' => 'direction_label', 'width' => 140, 'filterable' => true,
                'options' => collect(self::DIRECTIONS)->map(fn ($d, $k) => ['value' => $k, 'label' => $d[0], 'tone' => $d[1]])->values()->all()],
            ['key' => 'party', 'label' => 'Cliente / proveedor', 'width' => 240, 'filterable' => true],
            ['key' => 'payment_date', 'label' => 'Fecha', 'width' => 96],
            ['key' => 'method_ref', 'label' => 'Método / referencia', 'width' => 210, 'filterable' => true],
            ['key' => 'amount', 'label' => 'Monto', 'type' => 'money', 'width' => 150],
            ['key' => 'unapplied', 'label' => 'Sin aplicar', 'type' => 'money', 'width' => 120],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'enum', 'labelKey' => 'status_label', 'width' => 112, 'filterable' => true,
                'options' => collect(self::STATUSES)->map(fn ($s, $k) => ['value' => $k, 'label' => $s[0], 'tone' => $s[1]])->values()->all()],
        ];

        return array_map(fn ($c) => $c + ['type' => 'text', 'title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => false,
            'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    private function perPage(Request $request): int
    {
        $v = $request->input('per_page');
        if ($v === 'all') {
            return self::MAX_ROWS;
        }
        $n = (int) $v;

        return $n >= 1 ? min($n, self::MAX_ROWS) : self::PER_PAGE_DEFAULT;
    }
}
