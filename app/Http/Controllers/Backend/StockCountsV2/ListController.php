<?php

namespace App\Http\Controllers\Backend\StockCountsV2;

use App\Http\Controllers\Backend\WarehouseTransfersV2\ListController as TransfersList;
use App\Http\Controllers\Controller;
use App\Models\StockCount;
use App\Models\User;
use App\Services\StockCountService;
use App\Support\SapDate;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Conteos físicos v2 — Vista general (Logistica-stock-counts.dc.html, pantalla listado, hoja ALV de SAP.Grid).
 * Filtros Buscar / Estado / Almacén (lupa F4), indicadores, variantes, lote (Exportar diferencias, Eliminar) y menú de
 * fila según el estado (Capturar, Cerrar conteo, Generar ajustes, Exportar). «Cerrar conteo» usa StockCountService::close.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'stock-counts-v2';

    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 25;
    public const MAX_ROWS = 5000;

    public const FILTER_KEYS = ['q', 'est', 'wh'];

    /** Estados del diseño: clave => [etiqueta, tono]. «cerrado» se muestra como «Por ajustar». */
    public const STATUSES = [
        'abierto' => ['Abierto', 'neu'],
        'en_conteo' => ['En conteo', 'warn'],
        'cerrado' => ['Por ajustar', 'warn'],
        'ajustado' => ['Ajustado', 'ok'],
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $can = fn (string $a) => $user && $user->hasPermission('stock-counts', $a);

        $config = [
            'gridKey' => self::GRID_KEY,
            'noun' => ['one' => 'conteo', 'many' => 'conteos'],
            'searchHint' => 'folio o notas',
            'emptyText' => 'Aún no hay conteos físicos. Créalos con «Crear».',
            'exportTitle' => 'Conteos físicos',
            'initialActiveKey' => 'warehouse',
            'columns' => self::columns(),
            'perPage' => self::PER_PAGE_OPTIONS,
            ...\App\Support\SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
            'filters' => self::filterDefs(),
            'variants' => self::variants(),
            'kpis' => self::kpis(),
            'canCreate' => $can('create'),
            'canEdit' => $can('edit'),
            'canDelete' => $can('delete'),
            'bulk' => array_values(array_filter([
                ['id' => 'print', 'label' => 'Imprimir hojas de conteo', 'soon' => true, 'title' => 'Disponible próximamente: hoja de conteo impresa (sin el stock del sistema)'],
                ['id' => 'export', 'label' => 'Exportar diferencias', 'download' => route('admin.stock-counts-v2.export'), 'title' => 'Exportar diferencias: CSV con faltantes y sobrantes de los conteos elegidos'],
                $can('delete') ? ['id' => 'delete', 'label' => 'Eliminar', 'danger' => true, 'flag' => 'deletable', 'title' => 'Eliminar: solo conteos abiertos o en conteo'] : null,
            ])),
            'initialQuery' => array_filter($request->only(self::FILTER_KEYS), fn ($v) => is_scalar($v) && $v !== ''),
            'initialVariant' => (string) $request->query('variante', ''),
            'urls' => [
                'index' => route('admin.stock-counts-v2.index'),
                'data' => route('admin.stock-counts-v2.data'),
                'bulk' => route('admin.stock-counts-v2.bulk'),
                'layouts' => route('admin.stock-counts-v2.layouts.index'),
                'show' => self::fichaUrl('__ID__'),
                'create' => route('admin.stock-counts-v2.create'),
                'deleteDeps' => route('admin.stock-counts-v2.delete.dependencies'),
                'deleteDestroy' => route('admin.stock-counts-v2.delete.destroy'),
                'tableExport' => Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : null,
            ],
        ];

        return view('admin.stock-counts-v2.index', ['config' => $config]);
    }

    public static function fichaUrl(int|string $id): string
    {
        return rtrim(route('admin.stock-counts-v2.index'), '/') . '/' . $id;
    }

    public function data(Request $request): JsonResponse
    {
        $f = self::filtersFrom($request->all());
        $query = self::filtered($f);
        self::applyColumnFilters($query, (array) $request->input('cf', []));

        $total = (clone $query)->toBase()->getCountForPagination();
        $perPage = self::perPage($request);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        self::sort($query, (string) $request->input('sort_col', ''), $request->input('sort_dir') === 'desc' ? 'desc' : 'asc');
        $rows = $query->forPage($page, $perPage)->get();
        $perm = self::perms($request->user());

        return response()->json([
            'rows' => $rows->map(fn (StockCount $c) => self::row($c, $perm))->values(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'kpis' => self::kpis(),
            'generated_at' => now()->format('H:i'),
        ]);
    }

    /** Lote / menú de fila: {action: cerrar, ids[]} con StockCountService::close (mismas reglas que la ficha). */
    public function bulk(Request $request, StockCountService $service): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:cerrar'],
            'ids' => ['required', 'array', 'min:1', 'max:' . self::MAX_ROWS],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Selecciona al menos un conteo.']);

        $done = [];
        $skipped = [];
        foreach (StockCount::whereIn('id', $data['ids'])->orderBy('id')->get() as $c) {
            if (! in_array($c->status, ['abierto', 'en_conteo'], true)) {
                $skipped[] = ['id' => $c->id, 'number' => $c->number, 'reason' => 'Ya estaba cerrado.'];
                continue;
            }
            try {
                $service->close($c, auth()->id());
                $done[] = $c->id;
            } catch (DomainException $e) {
                $skipped[] = ['id' => $c->id, 'number' => $c->number, 'reason' => $e->getMessage()];
            }
        }

        $n = count($done);
        $msg = 'Cerrar conteo: ' . ($n ? $n . ' ' . ($n === 1 ? 'conteo cerrado (revisa sus diferencias y genera los ajustes)' : 'conteos cerrados') : 'ningún conteo cambió');
        if ($skipped) {
            $msg .= ' · ' . count($skipped) . ' sin cambio (' . implode('; ', array_map(fn ($s) => $s['number'] . ': ' . rtrim($s['reason'], '.'), array_slice($skipped, 0, 2))) . (count($skipped) > 2 ? '…' : '') . ')';
        }

        return response()->json(['ok' => $n > 0, 'done' => $done, 'skipped' => $skipped, 'message' => $msg], $n || ! $skipped ? 200 : 422);
    }

    // ── Consulta compartida ───────────────────────────────────────────────

    public static function filtersFrom(array $input): array
    {
        $f = [];
        foreach (self::FILTER_KEYS as $k) {
            $v = $input[$k] ?? null;
            $f[$k] = is_scalar($v) ? trim((string) $v) : '';
        }

        return $f;
    }

    private static function like(string $term): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';
    }

    public static function filtered(array $f): Builder
    {
        $q = StockCount::query()->select('stock_counts.*')->with(['warehouse:id,name', 'createdBy:id,first_name,last_name'])->withCount([
            'lines',
            'lines as counted_lines_count' => fn ($l) => $l->whereNotNull('counted_quantity'),
            'lines as diff_lines_count' => fn ($l) => $l->whereNotNull('counted_quantity')->where('difference', '!=', 0),
        ]);

        if (($term = $f['q'] ?? '') !== '') {
            $like = self::like($term);
            $q->where(fn (Builder $w) => $w->where('stock_counts.number', 'like', $like)->orWhere('stock_counts.notes', 'like', $like));
        }
        $est = $f['est'] ?? '';
        if ($est === 'activos') {
            $q->whereIn('stock_counts.status', ['abierto', 'en_conteo']);
        } elseif (isset(self::STATUSES[$est])) {
            $q->where('stock_counts.status', $est);
        }
        if (ctype_digit($f['wh'] ?? '')) {
            $q->where('stock_counts.warehouse_id', (int) $f['wh']);
        }

        return $q;
    }

    /** Filtro por columna de la barra ALV: cf[number|warehouse] contiene; cf[status] lista. */
    public static function applyColumnFilters(Builder $q, array $cf): void
    {
        foreach ($cf as $key => $val) {
            if (! is_scalar($val) || trim((string) $val) === '') {
                continue;
            }
            $val = trim((string) $val);
            $like = self::like($val);
            match ($key) {
                'number' => $q->where('stock_counts.number', 'like', $like),
                'warehouse' => $q->whereHas('warehouse', fn ($w) => $w->where('name', 'like', $like)),
                'status' => $q->whereIn('stock_counts.status', explode(',', $val)),
                default => null,
            };
        }
    }

    public static function sort(Builder $q, string $col, string $dir): void
    {
        match ($col) {
            'number' => $q->orderBy('stock_counts.number', $dir),
            'warehouse' => $q->orderByRaw("(SELECT w.name FROM warehouses w WHERE w.id = stock_counts.warehouse_id) $dir"),
            'start' => $q->orderBy('stock_counts.started_at', $dir),
            'progress' => $q->orderByRaw("(counted_lines_count / GREATEST(lines_count, 1)) $dir"),
            'diffs' => $q->orderBy('diff_lines_count', $dir),
            'status' => $q->orderByRaw("FIELD(stock_counts.status, 'abierto','en_conteo','cerrado','ajustado') $dir"),
            default => $q->orderByDesc('stock_counts.id'),
        };
        $q->orderByDesc('stock_counts.id');
    }

    public static function perms(?User $user): array
    {
        $can = fn (string $a) => $user && $user->hasPermission('stock-counts', $a);

        return ['edit' => $can('edit'), 'delete' => $can('delete'), 'create' => $can('create')];
    }

    public static function row(StockCount $c, ?array $perm = null): array
    {
        $perm ??= self::perms(auth()->user());
        $st = (string) $c->status;
        [$stLabel, $stTone] = self::STATUSES[$st] ?? [StockCount::statusLabel($st), 'neu'];
        $total = (int) ($c->lines_count ?? $c->lines()->count());
        $done = (int) ($c->counted_lines_count ?? $c->lines()->whereNotNull('counted_quantity')->count());
        $diffs = (int) ($c->diff_lines_count ?? $c->lines()->whereNotNull('counted_quantity')->where('difference', '!=', 0)->count());
        $pct = $total ? (int) round($done / $total * 100) : 0;
        $show = self::fichaUrl($c->id);
        $open = in_array($st, ['abierto', 'en_conteo'], true);

        $row = [
            'id' => $c->id,
            'number' => $c->number,
            'name' => $c->number,
            'label' => $c->number,
            'url' => $show,
            'warehouse' => $c->warehouse?->name ?? '—',
            'warehouse_id' => $c->warehouse_id,
            'start' => SapDate::dt($c->started_at ?? $c->created_at, '—'),
            'progress' => $done . ' / ' . $total . ' (' . $pct . ' %)',
            'done' => $done,
            'total' => $total,
            'diffs' => $diffs,
            'diffs_tone' => $diffs ? 'warn' : 'ok',
            'notes' => (string) $c->notes,
            'who' => TransfersList::userName($c->createdBy),
            'status' => $st,
            'status_label' => $stLabel,
            'status_tone' => $stTone,
            'can_capture' => $open,
            'can_close' => $open && $done > 0,
            'can_adjust' => $st === 'cerrado',
            'deletable' => $open,
        ];

        $menu = [['id' => 'view', 'label' => 'Ver', 'href' => $show]];
        if ($perm['edit']) {
            $menu[] = ['id' => 'capture', 'label' => 'Capturar conteo', 'href' => $open ? $show . '?tab=captura' : null, 'disabled' => $open ? null : 'El conteo ya está cerrado'];
            $menu[] = ['id' => 'close', 'label' => 'Cerrar conteo', 'bulk' => 'cerrar',
                'disabled' => $row['can_close'] ? null : ($open ? 'Captura al menos una cantidad antes de cerrar' : 'Ya está cerrado'),
                'confirm' => ['title' => 'Cerrar ' . $c->number, 'message' => 'Ya no se podrá capturar. Se contaron ' . $done . ' de ' . $total . ' productos; los no contados no generan ajuste. Después revisa las diferencias y genera los ajustes.', 'ok' => 'Cerrar conteo']];
            $menu[] = ['id' => 'adjust', 'label' => 'Generar ajustes', 'href' => $row['can_adjust'] ? $show . '?tab=diferencias' : null,
                'disabled' => $row['can_adjust'] ? null : ($st === 'ajustado' ? 'Los ajustes ya se generaron' : 'Cierra el conteo antes de generar ajustes')];
        }
        $menu[] = ['id' => 'export', 'label' => 'Exportar diferencias', 'download' => route('admin.stock-counts-v2.export')];
        $menu[] = ['id' => 'print', 'label' => 'Imprimir hoja de conteo', 'disabled' => 'Próximamente: hoja de conteo impresa'];
        if ($perm['delete']) {
            $menu[] = ['sep' => true];
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'danger' => true, 'delete' => true,
                'disabled' => $row['deletable'] ? null : 'Solo se eliminan conteos abiertos o en conteo'];
        }
        $row['menu'] = $menu;

        return $row;
    }

    public static function kpis(): array
    {
        $counts = StockCount::query()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $n = fn (string $s) => (int) ($counts[$s] ?? 0);

        return [
            ['key' => 'todos', 'label' => 'TODOS', 'value' => (string) (int) $counts->sum(), 'desc' => 'Conteos registrados', 'color' => '#374151', 'filter' => new \stdClass()],
            ['key' => 'conteo', 'label' => 'EN CONTEO', 'value' => (string) $n('en_conteo'), 'desc' => 'Capturando cantidades', 'color' => '#a16207', 'filter' => ['est' => 'en_conteo']],
            ['key' => 'ajustar', 'label' => 'POR AJUSTAR', 'value' => (string) $n('cerrado'), 'desc' => 'Cerrados sin ajustes', 'color' => '#b91c1c', 'filter' => ['est' => 'cerrado']],
            ['key' => 'ajustados', 'label' => 'AJUSTADOS', 'value' => (string) $n('ajustado'), 'desc' => 'Stock corregido', 'color' => '#15803d', 'filter' => ['est' => 'ajustado']],
        ];
    }

    public static function filterDefs(): array
    {
        $st = collect(self::STATUSES)->map(fn ($s, $k) => ['value' => $k, 'label' => $s[0]])->values()->all();
        array_splice($st, 2, 0, [['value' => 'activos', 'label' => 'Abiertos y en conteo']]);

        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por folio…'],
            ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => $st],
            ['key' => 'wh', 'label' => 'Almacén', 'all' => 'Todos los almacenes', 'options' => TransfersList::warehouseOptions()],
        ];
    }

    public static function variants(): array
    {
        return [
            ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todos los conteos', 'query' => new \stdClass()],
            ['slug' => 'activos', 'name' => 'Abiertos y en conteo', 'desc' => 'En proceso', 'query' => ['est' => 'activos']],
            ['slug' => 'por-ajustar', 'name' => 'Por ajustar', 'desc' => 'Cerrados, falta generar ajustes', 'query' => ['est' => 'cerrado']],
        ];
    }

    public static function columns(): array
    {
        $cols = [
            ['key' => 'number', 'label' => 'Folio', 'frozen' => true, 'link' => true, 'width' => 130, 'filterable' => true, 'mono' => true],
            ['key' => 'warehouse', 'label' => 'Almacén', 'width' => 220, 'filterable' => true],
            ['key' => 'start', 'label' => 'Inicio', 'width' => 140, 'mono' => true],
            ['key' => 'progress', 'label' => 'Avance', 'width' => 150],
            ['key' => 'diffs', 'label' => 'Diferencias', 'type' => 'int', 'width' => 110, 'toneKey' => 'diffs_tone'],
            ['key' => 'status', 'label' => 'Estado', 'type' => 'enum', 'labelKey' => 'status_label', 'width' => 130, 'filterable' => true, 'pill' => true,
                'options' => collect(self::STATUSES)->map(fn ($s, $k) => ['value' => $k, 'label' => $s[0], 'tone' => $s[1]])->values()->all()],
        ];

        return array_map(fn ($c) => $c + ['type' => 'text', 'title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => false,
            'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    private static function perPage(Request $request): int
    {
        $v = $request->input('per_page');
        if ($v === 'all') {
            return self::MAX_ROWS;
        }
        $n = (int) $v;

        return $n >= 1 ? min($n, self::MAX_ROWS) : self::PER_PAGE_DEFAULT;
    }
}
