<?php

namespace App\Http\Controllers\Backend\PayablesV2;

use App\Http\Controllers\Controller;
use App\Models\Payable;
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
 * Cuentas por pagar v2 — Vista general «Índice de cuentas por pagar» (Finanzas-payables.dc.html, pantalla
 * listado, motor «hoja ALV» de Productos). La página se pinta vacía; payables-list.js pide a data() las filas
 * con filtros (M.filters), variantes (M.variants), indicadores (M.kpis), orden y paginación del servidor.
 *
 * Estatus «efectivo»: un documento abierto (pendiente/parcial) con vencimiento anterior a hoy se muestra y se
 * filtra como «Vencida» aunque el cron (FinanceService::markOverdue) aún no lo haya marcado. Así los
 * indicadores (FinanceService::summary), el filtro «Vencida» y la fila en rojo dicen lo mismo.
 * Montos de los indicadores y del saldo filtrado: MXN equivalente (importe × exchange_rate).
 */
class ListController extends Controller
{
    public const GRID_KEY = 'payables-v2';

    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 25;
    public const MAX_ROWS = 5000;

    /** Filtros de la hoja (query string) que entiende filtered(). */
    public const FILTER_KEYS = ['q', 'sup', 'st', 'open', 'cur', 'due', 'age'];

    /** Estatus del diseño (PY_ST): clave => [etiqueta, tono]. */
    public const STATUSES = [
        'pendiente' => ['Pendiente', 'neu'],
        'parcial' => ['Parcial', 'warn'],
        'vencida' => ['Vencida', 'bad'],
        'pagada' => ['Pagada', 'ok'],
        'cancelada' => ['Cancelada', 'bad'],
    ];

    /** Tramos de antigüedad del diseño (PY_BK). */
    public const BUCKETS = ['current' => 'Vigente', 'd30' => '1-30 días', 'd60' => '31-60 días', 'd90' => '61-90 días', 'd90p' => '+90 días'];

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
            'statuses' => collect(self::STATUSES)->map(fn ($s, $k) => ['value' => $k, 'label' => $s[0], 'tone' => $s[1]])->values(),
            'canCreate' => $can('payables', 'create'),
            'canEdit' => $can('payables', 'edit'),
            'canDelete' => $can('payables', 'delete'),
            'canPay' => $can('payments', 'create'),
            // Registrar pago (lote y menú de fila): diálogo compartido payables-payment.js, nunca la pantalla clásica.
            'pay' => $can('payments', 'create') ? [
                'today' => now()->toDateString(),
                'methodsUrl' => route('admin.sap-catalogs.payment-methods.index'),
                'methods' => collect(\App\Support\PayablesV2\FichaData::methods())->map(fn ($l, $id) => ['id' => (string) $id, 'label' => $l])->values(),
                'accounts' => array_values(\App\Support\PayablesV2\FichaData::accounts()),
            ] : null,
            'canPo' => $can('purchase-orders'),
            'initialQuery' => array_filter($request->only(self::FILTER_KEYS), fn ($v) => is_scalar($v) && $v !== ''),
            'initialVariant' => (string) $request->query('variante', ''),
            'openExport' => $request->boolean('exportar'),
            'urls' => [
                'index' => route('admin.payables-v2.index'),
                'data' => route('admin.payables-v2.data'),
                'export' => route('admin.payables-v2.export'),
                'exportColumns' => route('admin.payables-v2.export.columns'),
                'bulkCancel' => route('admin.payables-v2.bulk.cancel'),
                'layouts' => route('admin.payables-v2.layouts.index'),
                'show' => self::fichaUrl('__ID__'),
                'edit' => self::fichaUrl('__ID__') . '/editar',
                'create' => $R('admin.payables-v2.create') ?? url('/admin/cuentas-por-pagar-v2/nueva'),
                'payBatch' => route('admin.payables-v2.payments.batch'),
                'aging' => $R('admin.payables.aging'),
                'statement' => $R('admin.payables.statement', ['party' => 987654321]),
                'po' => $R('admin.purchase-orders.show', ['id' => 987654321]),
                'classic' => route('admin.payables.index', ['clasica' => 1]),
                'tableExport' => $R('admin.sap.table-export'),
            ],
        ];
        foreach (['statement', 'po'] as $k) {
            if ($config['urls'][$k]) {
                $config['urls'][$k] = str_replace('987654321', '__ID__', $config['urls'][$k]);
            }
        }

        return view('admin.payables-v2.index', ['config' => $config]);
    }

    /** /admin/cuentas-por-pagar-v2/{id} (sin route(): la ficha la arma otra sesión y {payable} es numérico). */
    public static function fichaUrl(int|string $id): string
    {
        return rtrim(route('admin.payables-v2.index'), '/') . '/' . $id;
    }

    public function data(Request $request): JsonResponse
    {
        $f = self::filtersFrom($request->all());
        $query = self::filtered($f);
        self::applyColumnFilters($query, (array) $request->input('cf', []));

        $total = (clone $query)->toBase()->getCountForPagination();
        $balanceMxn = round((float) (clone $query)->toBase()->sum(DB::raw('payables.balance * payables.exchange_rate')), 2);

        $perPage = $this->perPage($request);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        self::sort($query, (string) $request->input('sort_col', ''), $request->input('sort_dir') === 'desc' ? 'desc' : 'asc');
        $docs = $query->forPage($page, $perPage)->get();

        return response()->json([
            'rows' => $docs->map(fn (Payable $p) => self::row($p))->values(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'totals' => ['count' => $total, 'balance_mxn' => $balanceMxn],
            'kpis' => self::kpis(),
            'generated_at' => now()->format('H:i'),
        ]);
    }

    /**
     * Cancelar (lote): {ids[]}. Solo documentos sin pagos aplicados (FinanceService::cancelDocument);
     * los demás se reportan en skipped con el motivo.
     */
    public function bulkCancel(Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:' . self::MAX_ROWS],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Selecciona al menos una cuenta por pagar.']);

        $cancelled = [];
        $skipped = [];
        Payable::whereIn('id', $data['ids'])->orderBy('id')->get()->each(function (Payable $p) use ($finance, &$cancelled, &$skipped) {
            if ($p->status === 'cancelada') {
                $skipped[] = ['id' => $p->id, 'number' => $p->number, 'reason' => 'Ya estaba cancelada.'];

                return;
            }
            try {
                $finance->cancelDocument($p);
                $cancelled[] = $p->id;
            } catch (DomainException $e) {
                $skipped[] = ['id' => $p->id, 'number' => $p->number, 'reason' => 'Tiene pagos aplicados: desaplícalos primero.'];
            }
        });

        $n = count($cancelled);
        $msg = $n
            ? 'Cancelar: ' . $n . ' ' . ($n === 1 ? 'cuenta por pagar cancelada' : 'cuentas por pagar canceladas')
            : 'Cancelar: no se canceló ningún documento';
        if ($skipped) {
            $msg .= ' · ' . count($skipped) . ' sin cambio (' . implode(', ', array_column(array_slice($skipped, 0, 3), 'number')) . (count($skipped) > 3 ? '…' : '') . ': solo se cancelan documentos sin pagos aplicados)';
        }

        return response()->json(['ok' => $n > 0, 'cancelled' => $cancelled, 'skipped' => $skipped, 'message' => $msg]);
    }

    // ── Consulta compartida (hoja y Exportar) ──────────────────────────────

    /** Normaliza los filtros de la hoja. */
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

    /** Expresión SQL del estatus efectivo (abierta + vencimiento pasado = «vencida»). Un ? = hoy. */
    public static function effectiveStatusSql(): string
    {
        return "CASE WHEN payables.status IN ('pendiente','parcial') AND payables.due_date < ? THEN 'vencida' ELSE payables.status END";
    }

    public static function filtered(array $f, bool $withRelations = true): Builder
    {
        $today = now()->toDateString();
        $q = Payable::query()->select('payables.*');
        if ($withRelations) {
            $q->with(['supplier:id,company_name,contact_name', 'purchaseOrder:id,po_number'])->withCount('applications');
        }
        $open = Payable::openStatuses();

        if (($term = $f['q'] ?? '') !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';
            $q->where(function (Builder $w) use ($like) {
                $w->where('payables.number', 'like', $like)
                    ->orWhere('payables.supplier_invoice', 'like', $like)
                    ->orWhereHas('supplier', fn ($s) => $s->where('company_name', 'like', $like)->orWhere('contact_name', 'like', $like))
                    ->orWhereHas('purchaseOrder', fn ($po) => $po->where('po_number', 'like', $like));
            });
        }
        if (($sup = $f['sup'] ?? '') !== '' && ctype_digit($sup)) {
            $q->where('payables.supplier_id', (int) $sup);
        }
        if (isset(self::STATUSES[$f['st'] ?? ''])) {
            $q->whereRaw(self::effectiveStatusSql() . ' = ?', [$today, $f['st']]);
        }
        match ($f['open'] ?? '') {
            'si' => $q->whereIn('payables.status', $open),
            'no' => $q->whereNotIn('payables.status', $open),
            default => null,
        };
        if (in_array($f['cur'] ?? '', ['MXN', 'USD'], true)) {
            $q->where('payables.currency', $f['cur']);
        }
        $in30 = now()->addDays(30)->toDateString();
        match ($f['due'] ?? '') {
            'vencida' => $q->whereIn('payables.status', $open)->whereDate('payables.due_date', '<', $today),
            '30' => $q->whereIn('payables.status', $open)->whereDate('payables.due_date', '>=', $today)->whereDate('payables.due_date', '<=', $in30),
            'mas' => $q->whereIn('payables.status', $open)->whereDate('payables.due_date', '>', $in30),
            'cerrada' => $q->whereNotIn('payables.status', $open),
            default => null,
        };
        $ago = fn (int $d) => now()->subDays($d)->toDateString();
        match ($f['age'] ?? '') {
            'current' => $q->whereIn('payables.status', $open)->whereDate('payables.due_date', '>=', $today),
            'd30' => $q->whereIn('payables.status', $open)->whereDate('payables.due_date', '<=', $ago(1))->whereDate('payables.due_date', '>=', $ago(30)),
            'd60' => $q->whereIn('payables.status', $open)->whereDate('payables.due_date', '<=', $ago(31))->whereDate('payables.due_date', '>=', $ago(60)),
            'd90' => $q->whereIn('payables.status', $open)->whereDate('payables.due_date', '<=', $ago(61))->whereDate('payables.due_date', '>=', $ago(90)),
            'd90p' => $q->whereIn('payables.status', $open)->whereDate('payables.due_date', '<', $ago(90)),
            default => null,
        };

        return $q;
    }

    /** Filtro por columna de la barra ALV: cf[number|supplier|supplier_invoice|po_number] contiene; cf[status|currency] lista. */
    public static function applyColumnFilters(Builder $q, array $cf): void
    {
        foreach ($cf as $key => $val) {
            if (! is_scalar($val) || trim((string) $val) === '') {
                continue;
            }
            $val = trim((string) $val);
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $val) . '%';
            switch ($key) {
                case 'number':
                    $q->where('payables.number', 'like', $like);
                    break;
                case 'supplier_invoice':
                    $q->where('payables.supplier_invoice', 'like', $like);
                    break;
                case 'supplier':
                    $q->whereHas('supplier', fn ($s) => $s->where('company_name', 'like', $like)->orWhere('contact_name', 'like', $like));
                    break;
                case 'po_number':
                    $q->whereHas('purchaseOrder', fn ($po) => $po->where('po_number', 'like', $like));
                    break;
                case 'status':
                    $list = array_values(array_intersect(explode(',', $val), array_keys(self::STATUSES))) ?: ['__ninguno__'];
                    $q->whereRaw(self::effectiveStatusSql() . ' IN (' . implode(',', array_fill(0, count($list), '?')) . ')', array_merge([now()->toDateString()], $list));
                    break;
                case 'currency':
                    $q->whereIn('payables.currency', explode(',', $val));
                    break;
            }
        }
    }

    public static function sort(Builder $q, string $col, string $dir): void
    {
        $today = now()->toDateString();
        $order = "'vencida','parcial','pendiente','pagada','cancelada'";
        match ($col) {
            'number' => $q->orderBy('payables.number', $dir),
            'supplier' => $q->orderBy(Supplier::query()->selectRaw("coalesce(nullif(company_name, ''), contact_name)")->whereColumn('suppliers.id', 'payables.supplier_id'), $dir),
            'supplier_invoice' => $q->orderByRaw("payables.supplier_invoice is null or payables.supplier_invoice = ''")->orderBy('payables.supplier_invoice', $dir),
            'po_number' => $q->orderByRaw('payables.purchase_order_id is null')->orderBy(
                \App\Models\PurchaseOrder::query()->select('po_number')->whereColumn('purchase_orders.id', 'payables.purchase_order_id'), $dir),
            'issue_date' => $q->orderBy('payables.issue_date', $dir),
            'due_date', 'plazo' => $q->orderBy('payables.due_date', $dir),
            'age' => $q->orderBy('payables.due_date', $dir === 'asc' ? 'desc' : 'asc'),
            'total' => $q->orderBy('payables.total', $dir),
            'paid_amount' => $q->orderBy('payables.paid_amount', $dir),
            'balance' => $q->orderBy('payables.balance', $dir),
            'status' => $q->orderByRaw('FIELD(' . self::effectiveStatusSql() . ", $order) $dir", [$today]),
            // Vista estándar del diseño: vencidas primero, luego por vencimiento.
            default => $q->orderByRaw('FIELD(' . self::effectiveStatusSql() . ", $order)", [$today])->orderBy('payables.due_date'),
        };
        $q->orderByDesc('payables.id');
    }

    /** Fila de la hoja (también la usan Exportar y la ficha si la necesita). */
    public static function row(Payable $p): array
    {
        $today = now()->startOfDay();
        $open = $p->isOpen();
        $due = $p->due_date?->copy()->startOfDay();
        $dd = $due ? (int) $today->diffInDays($due, false) : 0;            // días para vencer (negativo = vencida)
        $status = $open && $due && $dd < 0 && $p->status !== 'vencida' ? 'vencida' : (string) $p->status;
        [$stLabel, $stTone] = self::STATUSES[$status] ?? [Payable::statusLabel($status), 'neu'];
        $balance = round((float) $p->balance, 2);
        $bucket = $open ? Payable::bucketFor(max(0, -$dd)) : '';
        $rate = (float) ($p->exchange_rate ?: 1);

        if (! $open || ! $due) {
            [$plazo, $plazoTone] = ['—', ''];
        } elseif ($dd < 0) {
            [$plazo, $plazoTone] = ['Vencida hace ' . abs($dd) . ' d', 'bad'];
        } elseif ($dd === 0) {
            [$plazo, $plazoTone] = ['Vence hoy', 'warn'];
        } else {
            [$plazo, $plazoTone] = ['Faltan ' . $dd . ' d', $dd <= 7 ? 'warn' : 'neu'];
        }

        $supplier = $p->partyName();
        $apps = $p->applications_count ?? $p->applications()->count();

        return [
            'id' => $p->id,
            'number' => $p->number,
            'name' => $p->number,
            'label' => $p->number,
            'sku' => $p->number,
            'url' => self::fichaUrl($p->id),
            'supplier' => $supplier,
            'supplier_id' => $p->supplier_id,
            'supplier_invoice' => (string) $p->supplier_invoice,
            'invoice_text' => $p->supplier_invoice ?: '—',
            'purchase_order_id' => $p->purchase_order_id,
            'po_number' => $p->purchaseOrder?->po_number ?: '—',
            'issue_date' => SapDate::d($p->issue_date, '—'),
            'due_date' => SapDate::d($p->due_date, '—'),
            'due_iso' => $p->due_date?->toDateString(),
            'issue_iso' => $p->issue_date?->toDateString(),
            'credit_days' => (int) $p->credit_days,
            'currency' => (string) ($p->currency ?: 'MXN'),
            'exchange_rate' => $rate,
            'total' => round((float) $p->total, 2),
            'paid_amount' => round((float) $p->paid_amount, 2),
            'balance' => $balance,
            'balance_mxn' => round($balance * $rate, 2),
            'plazo' => $plazo,
            'plazo_tone' => $plazoTone,
            'days_to_due' => $dd,
            'age' => $bucket,
            'age_label' => $bucket ? self::BUCKETS[$bucket] : '—',
            'age_tone' => $bucket === '' ? '' : ($bucket === 'current' ? 'ok' : ($bucket === 'd30' ? 'warn' : 'bad')),
            'status' => $status,
            'status_label' => $stLabel,
            'status_tone' => $stTone,
            'open' => $open,
            // Fila vencida (M.rowLate): abierta, con saldo y vencimiento pasado o estatus «Vencida».
            'late' => $open && $balance > 0 && (($due && $dd < 0) || $p->status === 'vencida'),
            'applications' => (int) $apps,
            'cancellable' => $p->status !== 'cancelada' && (int) $apps === 0,
            'deletable' => (int) $apps === 0,
        ];
    }

    /** Indicadores del diseño (M.kpis) con valores reales en MXN equivalente; cada uno aplica su filtro. */
    public static function kpis(): array
    {
        $s = app(FinanceService::class)->summary('payable', 30);
        $openQ = fn () => Payable::open()->where('balance', '>', 0);
        $d90 = $openQ()->whereDate('due_date', '<', now()->subDays(90)->toDateString());
        $d90Sum = round((float) (clone $d90)->sum(DB::raw('balance * exchange_rate')), 2);
        $nextCount = $openQ()->whereDate('due_date', '>=', now()->toDateString())->whereDate('due_date', '<=', now()->addDays(30)->toDateString())->count();
        $docs = fn (int $n) => $n . ' ' . ($n === 1 ? 'documento' : 'documentos');

        return [
            ['key' => 'porpagar', 'label' => 'POR PAGAR', 'amount' => $s['open'], 'value' => self::money0($s['open']), 'desc' => $docs($s['count']) . ' ' . ($s['count'] === 1 ? 'abierto' : 'abiertos'), 'color' => '#1d4ed8', 'count' => $s['count'], 'filter' => ['open' => 'si']],
            ['key' => 'vencido', 'label' => 'VENCIDO', 'amount' => $s['overdue'], 'value' => self::money0($s['overdue']), 'desc' => $docs($s['overdue_count']), 'color' => '#b91c1c', 'count' => $s['overdue_count'], 'filter' => ['st' => 'vencida']],
            ['key' => 'flujo30', 'label' => 'FLUJO PRÓXIMOS 30 DÍAS', 'amount' => $s['next'], 'value' => self::money0($s['next']), 'desc' => 'por pagar con vencimiento en 30 días o menos', 'color' => '#15803d', 'count' => $nextCount, 'filter' => ['due' => '30']],
            ['key' => 'mas90', 'label' => 'MÁS DE 90 DÍAS', 'amount' => $d90Sum, 'value' => self::money0($d90Sum), 'desc' => 'Antigüedad de saldos', 'color' => '#b91c1c', 'count' => $d90->count(), 'filter' => ['age' => 'd90p']],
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

    /** Filtros del diseño (M.filters). Proveedor: solo los que tienen cuentas por pagar. */
    public static function filterDefs(): array
    {
        $opts = fn (array $map) => collect($map)->map(fn ($l, $k) => ['value' => (string) $k, 'label' => is_array($l) ? $l[0] : $l])->values()->all();
        $suppliers = Supplier::query()->whereIn('id', Payable::query()->select('supplier_id'))->get(['id', 'company_name', 'contact_name'])
            ->map(fn ($s) => ['value' => (string) $s->id, 'label' => $s->company_name ?: ($s->contact_name ?: '—')])
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por folio o proveedor…'],
            ['key' => 'sup', 'label' => 'Proveedor', 'all' => 'Proveedor: todos', 'options' => $suppliers],
            ['key' => 'st', 'label' => 'Estatus', 'all' => 'Todos los estatus', 'options' => $opts(self::STATUSES)],
            ['key' => 'open', 'label' => 'Abiertas', 'all' => 'Abiertas y cerradas', 'options' => [['value' => 'si', 'label' => 'Solo abiertas (pendiente, parcial, vencida)'], ['value' => 'no', 'label' => 'Solo cerradas']]],
            ['key' => 'cur', 'label' => 'Moneda', 'all' => 'Moneda: todas', 'options' => [['value' => 'MXN', 'label' => 'MXN'], ['value' => 'USD', 'label' => 'USD']]],
            ['key' => 'due', 'label' => 'Vencimiento', 'all' => 'Cualquier fecha', 'options' => [
                ['value' => 'vencida', 'label' => 'Ya vencidas'], ['value' => '30', 'label' => 'Vencen en 30 días o menos'],
                ['value' => 'mas', 'label' => 'Vencen en más de 30 días'], ['value' => 'cerrada', 'label' => 'Sin saldo'],
            ]],
            ['key' => 'age', 'label' => 'Antigüedad', 'all' => 'Todos los tramos', 'options' => $opts(self::BUCKETS)],
        ];
    }

    /** Variantes del diseño (M.variants). «Por pagar en 30 días» es propuesta: base para programar pagos. */
    public static function variants(): array
    {
        return [
            ['slug' => 'todas', 'name' => 'Todas', 'desc' => 'Vista estándar: vencidas primero', 'query' => new \stdClass()],
            ['slug' => 'abiertas', 'name' => 'Abiertas', 'desc' => 'Pendientes, parciales y vencidas', 'query' => ['open' => 'si']],
            ['slug' => 'vencidas', 'name' => 'Vencidas', 'desc' => 'Pagos atrasados a proveedores', 'query' => ['st' => 'vencida']],
            ['slug' => 'pagadas', 'name' => 'Pagadas', 'desc' => 'Saldadas con pagos aplicados', 'query' => ['st' => 'pagada']],
            ['slug' => 'flujo30', 'name' => 'Por pagar en 30 días', 'desc' => 'Propuesta: base para programar pagos', 'query' => ['due' => '30'], 'prop' => true],
        ];
    }

    /** Columnas del diseño (M.cols): FOLIO … ESTATUS; Factura prov. y Orden de compra ocultas. Hoja de solo lectura. */
    public function columns(): array
    {
        $cols = [
            ['key' => 'number', 'label' => 'Folio', 'frozen' => true, 'link' => true, 'width' => 128, 'filterable' => true],
            ['key' => 'supplier', 'label' => 'Proveedor', 'width' => 250, 'filterable' => true],
            ['key' => 'supplier_invoice', 'label' => 'Factura prov.', 'width' => 130, 'visible' => false, 'filterable' => true],
            ['key' => 'po_number', 'label' => 'Orden de compra', 'width' => 130, 'visible' => false, 'filterable' => true],
            ['key' => 'issue_date', 'label' => 'Emisión', 'width' => 96],
            ['key' => 'due_date', 'label' => 'Vencimiento', 'width' => 104],
            ['key' => 'plazo', 'label' => 'Plazo', 'width' => 136],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'width' => 150],
            ['key' => 'paid_amount', 'label' => 'Pagado', 'type' => 'money', 'width' => 120],
            ['key' => 'balance', 'label' => 'Saldo', 'type' => 'money', 'width' => 128],
            ['key' => 'age', 'label' => 'Antigüedad', 'type' => 'enum', 'labelKey' => 'age_label', 'width' => 104,
                'options' => collect(self::BUCKETS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values()->all()],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'enum', 'labelKey' => 'status_label', 'width' => 108, 'filterable' => true,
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
