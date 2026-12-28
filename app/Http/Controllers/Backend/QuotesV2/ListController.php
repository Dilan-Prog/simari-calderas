<?php

namespace App\Http\Controllers\Backend\QuotesV2;

use App\Http\Controllers\Controller;
use App\Exports\QuotesV2\QuotesSheetExport;
use App\Models\AdVisit;
use App\Models\Quote;
use App\Models\QuoteOrigin;
use App\Services\Quotes\QuoteV2Presenter;
use App\Support\QuoteCatalogs;
use App\Support\SapDate;
use App\Support\TrafficChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Cotizaciones v2 — Vista general («Índice de cotizaciones», VentasCRM-quotes.dc.html).
 *
 * GET  index → pantalla; GET data → {rows,total,page,last_page,totals,kpis} para SAP.Grid;
 * POST cells → edición en celda {changes:[{id,field,value}]} → {results:[{id,field,ok,error}]};
 * POST batch-status {ids[],status: sent|expired} → marcar enviadas o vencidas (lote).
 */
class ListController extends Controller
{
    /** Columnas ordenables: clave de la hoja → columna SQL. */
    private const SORTABLE = [
        'quote_number' => 'quote_number', 'guest_name' => 'guest_name', 'guest_company' => 'guest_company',
        'total' => 'total', 'status' => 'status', 'valid_until' => 'valid_until', 'created_at' => 'created_at',
        'created_by' => 'created_by_user_id',
    ];

    /** Campos editables en celda (lo demás se edita en el documento). */
    private const CELL_FIELDS = ['guest_name', 'guest_company', 'valid_until', 'status'];

    public function index(Request $request)
    {
        $user = $request->user();
        $sellers = \App\Models\User::whereIn('id', Quote::query()->select('created_by_user_id')->distinct())
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn ($u) => ['id' => $u->id, 'label' => QuoteV2Presenter::userName($u)])->values();

        $config = [
            ...\App\Support\SapGridPrefs::perPageConfig('quotes-v2', 20),
            'urls' => [
                'data' => route('admin.quotes-v2.data'),
                'cells' => route('admin.quotes-v2.cells'),
                'batchStatus' => route('admin.quotes-v2.batch-status'),
                'batchPdf' => route('admin.quotes-v2.batch-pdf'),
                'create' => route('admin.quotes-v2.create'),
                'show' => route('admin.quotes-v2.show', ['quote' => '__ID__']),
                'edit' => route('admin.quotes-v2.edit', ['quote' => '__ID__']),
                'copy' => route('admin.quotes-v2.copy', ['quote' => '__ID__']),
                'pdf' => route('admin.quotes.pdf', ['quote' => '__ID__']),
                'pdfPreview' => route('admin.quotes.pdf-preview', ['quote' => '__ID__']),
                'email' => route('admin.quotes-v2.email.show', ['quote' => '__ID__']),
                'status' => route('admin.quotes.update-status', ['quote' => '__ID__']),
                'followUp' => \Illuminate\Support\Facades\Route::has('admin.quotes.follow-up') ? route('admin.quotes.follow-up', ['quote' => '__ID__']) : null,
                'deleteCheck' => route('admin.quotes-v2.delete.check'),
                'deleteApply' => route('admin.quotes-v2.delete.apply'),
                'deleteUndo' => route('admin.quotes-v2.delete.undo'),
                'layouts' => route('admin.quotes-v2.layouts.index'),
                'classic' => route('admin.quotes.index', ['clasica' => 1]),
                'export' => route('admin.quotes-v2.export'),
                'flow' => route('admin.quotes-v2.flow', ['quote' => '__ID__']),
                'tableExport' => \Illuminate\Support\Facades\Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : null,
            ],
            'statuses' => collect(QuoteCatalogs::STATUS)->map(fn ($v, $k) => ['value' => $k, 'label' => $v[0], 'tone' => $v[1]])->values(),
            'sellers' => $sellers,
            'perms' => [
                'create' => $user->hasPermission('quotes', 'create'),
                'edit' => $user->hasPermission('quotes', 'edit'),
                'delete' => $user->hasPermission('quotes', 'delete'),
                'followup' => $user->hasPermission('leads-inbox', 'create'),
            ],
            'kpis' => $this->kpis(),
            'query' => $request->only(['q', 'status', 'period', 'seller', 'follow_up', 'kpi']),
        ];

        return view('admin.quotes-v2.index', ['config' => $config]);
    }

    /** Panel «Flujo de documentos» de la fila activa. */
    public function flow(Quote $quote): JsonResponse
    {
        return response()->json(\App\Services\Quotes\QuoteFlowPanel::build($quote));
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->filtered($request);

        $sortCol = self::SORTABLE[$request->input('sort_col')] ?? 'created_at';
        $dir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $this->sortByOrigin($query, $request, $dir);
        $query->orderBy($sortCol, $dir)->orderBy('id', $dir);

        $perPage = (int) $request->input('per_page', 20);
        $perPage = $perPage <= 0 ? 20 : min($perPage, 1000);
        $page = max(1, (int) $request->input('page', 1));

        $total = (clone $query)->count();
        $sumMxn = (float) (clone $query)->reorder()->selectRaw("COALESCE(SUM(CASE WHEN currency = 'USD' THEN total * COALESCE(exchange_rate, 1) ELSE total END), 0) s")->value('s');

        $quotes = $query->with(['createdBy:id,first_name,last_name,email', ...self::rowCustomer(), 'salesOrders:id,quote_id'])
            ->forPage($page, $perPage)->get();
        $due = QuoteV2Presenter::taskDueByLead($quotes->pluck('lead_id')->filter()->unique()->values()->all());

        return response()->json([
            'rows' => $quotes->map(fn ($q) => QuoteV2Presenter::row($q, $due))->values(),
            'total' => $total,
            'page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'totals' => ['total' => round($sumMxn, 2), 'total_mxn' => round($sumMxn, 2)],
            'kpis' => $this->kpis(),
            'system_total' => Quote::count(),
        ]);
    }

    /** Columnas exportables (clave de la hoja => encabezado). */
    private const EXPORT_COLUMNS = [
        'quote_number' => 'Folio', 'guest_name' => 'Receptor', 'guest_company' => 'Empresa', 'total' => 'Total MXN',
        'status' => 'Estado', 'valid_until' => 'Válido hasta', 'created_by' => 'Elaboró', 'follow_up' => 'Seguimiento',
        'origin' => 'Llegó por', 'created_at' => 'Fecha de creación',
    ];

    /**
     * «Exportar» de la Vista general: Excel (.xlsx) o CSV con las columnas visibles (cols[], en su orden) y
     * las filas seleccionadas (ids[]) o, sin selección, todas las filtradas (mismos filtros y orden que la hoja).
     */
    public function export(Request $request)
    {
        $cols = array_values(array_unique(array_filter((array) $request->input('cols', []), fn ($k) => is_string($k) && isset(self::EXPORT_COLUMNS[$k]))));
        if (! $cols) {
            $cols = array_keys(self::EXPORT_COLUMNS);
        }
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        $query = $ids ? Quote::query()->whereIn('id', $ids) : $this->filtered($request);
        $sortCol = self::SORTABLE[$request->input('sort_col')] ?? 'created_at';
        $dir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $this->sortByOrigin($query, $request, $dir);
        $quotes = $query->orderBy($sortCol, $dir)->orderBy('id', $dir)
            ->with(['createdBy:id,first_name,last_name,email', ...self::rowCustomer(), 'salesOrders:id,quote_id'])
            ->limit(20000)->get();
        $due = QuoteV2Presenter::taskDueByLead($quotes->pluck('lead_id')->filter()->unique()->values()->all());
        $follow = ['pending' => 'Pendiente', 'today' => 'Hoy', 'ok' => 'Al día', 'none' => '—'];

        $rows = $quotes->map(function ($q) use ($cols, $due, $follow) {
            $r = QuoteV2Presenter::row($q, $due);

            return array_map(fn ($k) => match ($k) {
                'total' => $r['total_mxn'],
                'status' => $r['status_label'],
                'follow_up' => $follow[$r['follow_up']] ?? '—',
                'valid_until', 'created_at' => SapDate::d($r[$k]) ?? '',
                default => (string) ($r[$k] ?? ''),
            }, $cols);
        })->all();

        $csv = $request->input('format') === 'csv';
        $name = 'cotizaciones_' . ($ids ? 'seleccion' : 'hoja') . '_' . now()->format('Y-m-d') . ($csv ? '.csv' : '.xlsx');
        $export = new QuotesSheetExport(array_map(fn ($k) => self::EXPORT_COLUMNS[$k], $cols), $rows);

        return Excel::download($export, $name, $csv ? \Maatwebsite\Excel\Excel::CSV : \Maatwebsite\Excel\Excel::XLSX);
    }

    /** Filtros de la Vista general (búsqueda, estatus, periodo, elaboró, seguimiento, KPI y filtro por columna). */
    private function filtered(Request $request)
    {
        $query = Quote::query();

        if ($q = trim((string) $request->input('q', ''))) {
            $like = '%' . addcslashes($q, '\%_') . '%';
            $query->where(function ($w) use ($like) {
                $w->where('quote_number', 'like', $like)->orWhere('guest_name', 'like', $like)
                    ->orWhere('guest_company', 'like', $like)->orWhere('guest_email', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('company', 'like', $like)
                        ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like]));
            });
        }
        if ($status = $request->input('status')) {
            $query->whereIn('status', (array) $status);
        }
        if ($seller = $request->input('seller')) {
            $query->where('created_by_user_id', (int) $seller);
        }
        $period = $request->input('period');
        if ($period === 'today') {
            $query->whereDate('created_at', today());
        } elseif ($period === '7d') {
            $query->where('created_at', '>=', now()->subDays(7)->startOfDay());
        } elseif ($period === '30d') {
            $query->where('created_at', '>=', now()->subDays(30)->startOfDay());
        } elseif ($period === 'month') {
            $query->where('created_at', '>=', now()->startOfMonth());
        }

        $kpi = $request->input('kpi') ?: $request->input('follow_up');
        if ($kpi === 'sent') {
            $query->where('status', 'sent');
        } elseif ($kpi === 'accepted') {
            $query->where('status', 'accepted');
        } elseif ($kpi === 'expired') {
            $query->where(fn ($w) => $w->where('status', 'expired')
                ->orWhere(fn ($x) => $x->whereIn('status', ['draft', 'sent'])->whereDate('valid_until', '<', today())));
        } elseif ($kpi === 'followup') {
            $query->where('status', 'sent')->whereNull('lead_id');
        } elseif ($kpi === 'with_followup') {
            $query->whereNotNull('lead_id');
        } elseif (in_array($kpi, ['pending', 'today', 'ok'], true)) {
            // Mismas reglas que QuoteV2Presenter::followUp (columna Seguimiento): por la tarea abierta más próxima del lead.
            $due = '(SELECT MIN(t.due_at) FROM tasks t WHERE t.taskable_type = ? AND t.taskable_id = quotes.lead_id AND t.status = ? AND t.due_at IS NOT NULL)';
            $b = [\App\Models\Lead::class, 'open'];
            $today = today()->toDateString();
            if ($kpi === 'pending') {
                $query->where(fn ($w) => $w->where(fn ($x) => $x->whereNull('lead_id')->where('status', 'sent'))
                    ->orWhere(fn ($x) => $x->whereNotNull('lead_id')->whereRaw("DATE($due) < ?", [...$b, $today])));
            } elseif ($kpi === 'today') {
                $query->whereNotNull('lead_id')->whereRaw("DATE($due) = ?", [...$b, $today]);
            } else {
                $query->whereNotNull('lead_id')->where(fn ($w) => $w->whereRaw("$due IS NULL", $b)->orWhereRaw("DATE($due) > ?", [...$b, $today]));
            }
        }

        // Filtro por columna de la hoja: cf[key]=expr (texto contiene; números >, <, >=, <=, a..b).
        foreach ((array) $request->input('cf', []) as $key => $expr) {
            $expr = trim((string) $expr);
            if ($key === 'origin' && $expr !== '') {
                $this->originFilter($query, $expr);
                continue;
            }
            if ($expr === '' || ! isset(self::SORTABLE[$key])) {
                continue;
            }
            $col = self::SORTABLE[$key];
            if ($key === 'total') {
                $this->numericFilter($query, $col, $expr);
            } elseif ($key === 'status') {
                $match = collect(QuoteCatalogs::STATUS)->filter(fn ($v, $k) => str_contains(mb_strtolower($v[0]), mb_strtolower($expr)) || $k === $expr)->keys();
                $query->whereIn('status', $match->all() ?: ['__none__']);
            } elseif ($key === 'created_by') {
                $like = '%' . addcslashes($expr, '\%_') . '%';
                $query->whereHas('createdBy', fn ($u) => $u->whereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like]));
            } else {
                $query->where($col, 'like', '%' . addcslashes($expr, '\%_') . '%');
            }
        }

        return $query;
    }

    /** Cliente (y origen, si ya está la migración) que necesita cada fila. */
    private static function rowCustomer(): array
    {
        return ['customer:id,email' . (AdVisit::supportsChannel() ? ',channel' : ''), ...(QuoteOrigin::tableExists() ? ['origin'] : [])];
    }

    /** «Llegó por»: origen guardado en la cotización o, si no tiene, el del cliente. */
    private function originFilter($query, string $expr): void
    {
        $keys = AdVisit::supportsChannel()
            ? array_keys(array_filter(TrafficChannel::all(), fn ($l) => str_contains(mb_strtolower($l), mb_strtolower($expr))))
            : [];
        $byCustomer = fn ($w) => $w->whereHas('customer', fn ($c) => $keys ? $c->whereIn('channel', $keys) : $c->whereRaw('1 = 0'));
        if (! QuoteOrigin::tableExists()) {
            $byCustomer($query);

            return;
        }
        $query->where(fn ($w) => $w->whereHas('origin', fn ($o) => $o->where('name', 'like', '%' . addcslashes($expr, '\%_') . '%'))
            ->orWhere(fn ($x) => $byCustomer($x->whereNull('quote_origin_id'))));
    }

    private function sortByOrigin($query, Request $request, string $dir): void
    {
        if ($request->input('sort_col') !== 'origin' || ! AdVisit::supportsChannel()) {
            return;
        }
        $labels = TrafficChannel::all();
        $case = 'CASE c.channel ' . str_repeat('WHEN ? THEN ? ', count($labels)) . "ELSE COALESCE(c.channel, '') END";
        $sql = "(SELECT $case FROM customers c WHERE c.id = quotes.customer_id)";
        if (QuoteOrigin::tableExists()) {
            $sql = "COALESCE((SELECT o.name FROM quote_origins o WHERE o.id = quotes.quote_origin_id), $sql)";
        }
        $bind = [];
        foreach ($labels as $k => $l) {
            array_push($bind, (string) $k, $l);
        }
        $query->orderByRaw("$sql $dir", $bind);
    }

    private function numericFilter($query, string $col, string $expr): void
    {
        $expr = str_replace([',', '$', ' '], '', $expr);
        if (preg_match('/^(>=|<=|>|<)(-?\d+(\.\d+)?)$/', $expr, $m)) {
            $query->where($col, $m[1], (float) $m[2]);
        } elseif (preg_match('/^(-?\d+(\.\d+)?)\.\.(-?\d+(\.\d+)?)$/', $expr, $m)) {
            $query->whereBetween($col, [(float) $m[1], (float) $m[3]]);
        } elseif (is_numeric($expr)) {
            $query->where($col, (float) $expr);
        }
    }

    /** KPI clicables del diseño: Enviadas, Aceptadas, Vencidas y Seguimiento pendiente. */
    public function kpis(): array
    {
        $counts = Quote::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $expiredByDate = Quote::whereIn('status', ['draft', 'sent'])->whereDate('valid_until', '<', today())->count();

        return [
            'sent' => (int) ($counts['sent'] ?? 0),
            'accepted' => (int) ($counts['accepted'] ?? 0),
            'expired' => (int) ($counts['expired'] ?? 0) + $expiredByDate,
            'followup' => Quote::where('status', 'sent')->whereNull('lead_id')->count(),
            'total' => (int) $counts->sum(),
        ];
    }

    /** Edición en celda: Receptor, Empresa, Válido hasta y Estado (sin Aceptada: eso genera el pedido). */
    public function cells(Request $request): JsonResponse
    {
        $request->validate(['changes' => 'required|array|max:500', 'changes.*.id' => 'required|integer', 'changes.*.field' => 'required|string']);
        $user = $request->user();
        $results = [];

        foreach ($request->input('changes') as $c) {
            $id = (int) $c['id'];
            $field = (string) $c['field'];
            $value = $c['value'] ?? null;
            $res = ['id' => $id, 'field' => $field, 'ok' => false];
            $quote = Quote::find($id);

            if (! $quote) {
                $results[] = $res + ['error' => 'La cotización ya no existe.'];
                continue;
            }
            if (! in_array($field, self::CELL_FIELDS, true)) {
                $results[] = $res + ['error' => 'Este campo se edita en la cotización.'];
                continue;
            }
            if ($field !== 'status' && ! $quote->isEditable($user)) {
                $results[] = $res + ['error' => 'Solo se editan borradores y enviadas.'];
                continue;
            }

            // Fechas: DD/MM/AAAA (o aaaa-mm-dd) con la capa compartida SapDate.
            if ($field === 'valid_until' && $value !== null && $value !== '') {
                $iso = \App\Support\SapDate::parse($value);
                $value = $iso ?? '__bad__';
            }
            $error = match ($field) {
                'guest_name' => (trim((string) $value) === '' ? 'El receptor es obligatorio.' : (mb_strlen((string) $value) > 180 ? 'Máximo 180 caracteres.' : null)),
                'guest_company' => mb_strlen((string) $value) > 255 ? 'Máximo 255 caracteres.' : null,
                'valid_until' => $value === '__bad__' ? 'Fecha no válida: escríbela como DD/MM/AAAA.' : null,
                'status' => ! in_array($value, ['sent', 'rejected', 'expired'], true)
                    ? 'Desde la hoja solo se marca Enviada, Rechazada o Vencida (Aceptada se hace en la cotización: genera la requisición).'
                    : ($quote->status === 'accepted' ? 'La cotización ya está aceptada.' : null),
                default => null,
            };
            if ($error) {
                $results[] = $res + ['error' => $error];
                continue;
            }

            if ($field === 'status') {
                $this->applyStatus($quote, $value);
            } else {
                $quote->update([$field => ($value === '' ? null : $value)]);
            }
            $results[] = ['id' => $id, 'field' => $field, 'ok' => true];
        }

        return response()->json(['results' => $results]);
    }

    /** Lote: «Marcar como enviada» / «Marcar como vencida». Las aceptadas se omiten. */
    public function batchStatus(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer', 'status' => 'required|in:sent,expired']);
        $done = 0;
        $skipped = [];
        foreach (Quote::whereIn('id', $data['ids'])->get() as $quote) {
            if ($quote->status === 'accepted' || $quote->status === $data['status']) {
                $skipped[] = $quote->quote_number;
                continue;
            }
            $this->applyStatus($quote, $data['status']);
            $done++;
        }

        return response()->json(['ok' => true, 'updated' => $done, 'skipped' => $skipped]);
    }

    /** Mismo efecto que QuoteController::updateStatus para los estatus que no generan pedido. */
    private function applyStatus(Quote $quote, string $status): void
    {
        DB::transaction(function () use ($quote, $status) {
            $attrs = ['status' => $status];
            if ($status === 'sent') {
                $attrs['sent_at'] = now();
            }
            if ($status === 'rejected' && ! $quote->rejected_at) {
                $attrs['rejected_at'] = now();
            }
            $quote->update($attrs);
            if ($status === 'sent' && class_exists(\App\Services\WorkflowEngineService::class)) {
                try {
                    app(\App\Services\WorkflowEngineService::class)->resetCompletedFollowUps($quote, 'quote');
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
    }

    /** Lote «Descargar PDF»: un .zip con el PDF de cada cotización elegida (máx. 50). */
    public function batchPdf(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:50', 'ids.*' => 'integer']);
        $quotes = Quote::with(['items', 'createdBy', 'customer'])->whereIn('id', $data['ids'])->get();
        abort_if($quotes->isEmpty(), 404);

        $tmp = tempnam(sys_get_temp_dir(), 'cotz');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);
        foreach ($quotes as $quote) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.quotes.pdf', compact('quote'))->setPaper('a4');
            $zip->addFromString($quote->quote_number . '.pdf', $pdf->output());
        }
        $zip->close();

        return response()->download($tmp, 'cotizaciones-' . Carbon::now()->format('Ymd-His') . '.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }
}
