<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\InventoryDocument;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\SapDate;
use App\Support\SapGridPrefs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Documentos de inventario — Vista general en la hoja ALV compartida de Logística (admin.logistica-v2._list +
 * stock-docs-list.js), la misma tabla que Traspasos y Conteos. La página se pinta vacía y pide a data() las filas con
 * filtros, indicadores, orden y paginación del servidor. Eliminar: solo documentos sin contabilizar.
 * Crear, editar y contabilizar siguen en InventoryDocumentController.
 */
class InventoryDocumentListController extends Controller
{
    public const GRID_KEY = 'inventory-docs';

    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 20;
    public const MAX_ROWS = 5000;

    public const FILTER_KEYS = ['q', 'est', 'alm'];

    private const DIFF_SQL = 'COALESCE(recount_qty, counted_qty) IS NOT NULL AND COALESCE(recount_qty, counted_qty) <> book_qty';

    public function index(Request $request)
    {
        $user = $request->user();
        $can = fn (string $a) => $user && $user->hasPermission('inventory', $a);

        $initial = array_filter($request->only(self::FILTER_KEYS), fn ($v) => is_scalar($v) && $v !== '');
        // Enlaces guardados de la pantalla anterior: ?estado=por_contar.
        if (! isset($initial['est']) && isset(InventoryDocument::STATUSES[(string) $request->query('estado', '')])) {
            $initial['est'] = (string) $request->query('estado');
        }

        $config = [
            'gridKey' => self::GRID_KEY,
            'noun' => ['one' => 'documento', 'many' => 'documentos'],
            'searchHint' => 'número o referencia',
            'emptyText' => 'Aún no hay documentos de inventario. Créalos con «Crear documento de inventario».',
            'exportTitle' => 'Documentos de inventario',
            'initialActiveKey' => 'doc_date',
            'editSuffix' => '', // la ficha ya abre en Editar (solo lectura si está contabilizado)
            'columns' => self::columns(),
            'perPage' => self::PER_PAGE_OPTIONS,
            ...SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
            'filters' => self::filterDefs(),
            'variants' => self::variants(),
            'kpis' => self::kpis(),
            'canCreate' => $can('create'),
            'canEdit' => $can('edit'),
            'canDelete' => $can('delete'),
            'bulk' => $can('delete')
                ? [['id' => 'delete', 'label' => 'Eliminar', 'danger' => true, 'flag' => 'deletable', 'title' => 'Eliminar: solo documentos sin contabilizar']]
                : [],
            'initialQuery' => $initial,
            'initialVariant' => (string) $request->query('variante', ''),
            'urls' => [
                'index' => route('admin.inventory.docs.index'),
                'data' => route('admin.inventory.docs.data'),
                'layouts' => route('admin.inventory.docs.layouts.index'),
                'show' => self::docUrl('__ID__'),
                'create' => route('admin.inventory.docs.create'),
                'deleteDeps' => route('admin.inventory.docs.delete.dependencies'),
                'deleteDestroy' => route('admin.inventory.docs.delete.destroy'),
                'tableExport' => Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : null,
            ],
        ];

        return view('admin.inventory.documents.index', ['config' => $config]);
    }

    public static function docUrl(int|string $id): string
    {
        return rtrim(route('admin.inventory.docs.index'), '/') . '/' . $id . '/editar';
    }

    public function data(Request $request): JsonResponse
    {
        $query = self::filtered($request->all());
        self::applyColumnFilters($query, (array) $request->input('cf', []));

        $total = (clone $query)->toBase()->getCountForPagination();
        $v = $request->input('per_page');
        $perPage = $v === 'all' ? self::MAX_ROWS : ((int) $v >= 1 ? min((int) $v, self::MAX_ROWS) : self::PER_PAGE_DEFAULT);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        self::sort($query, (string) $request->input('sort_col', ''), $request->input('sort_dir') === 'desc' ? 'desc' : 'asc');
        $canDelete = (bool) $request->user()?->hasPermission('inventory', 'delete');

        return response()->json([
            'rows' => $query->forPage($page, $perPage)->get()->map(fn (InventoryDocument $d) => self::row($d, $canDelete))->values(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'kpis' => self::kpis(),
            'generated_at' => now()->format('H:i'),
        ]);
    }

    /** {ids[]} → qué bloquea cada documento y qué se borra con él. */
    public function dependencies(Request $request): JsonResponse
    {
        $docs = self::filtered([])->whereIn('inventory_documents.id', $this->ids($request))->get();

        return response()->json([
            'items' => $docs->map(function (InventoryDocument $d) {
                $n = (int) $d->items_count;

                return [
                    'id' => $d->id,
                    'label' => $d->number,
                    'meta' => ($d->warehouse?->label ?? '—') . ' · ' . (InventoryDocument::STATUSES[$d->status][0] ?? $d->status) . ' · ' . SapDate::d($d->doc_date),
                    'deletable' => ! $d->isPosted(),
                    'blockers' => $d->isPosted() ? ['Ya está contabilizado: no se elimina, se anula con un ajuste contrario'] : [],
                    'warnings' => $n ? [$n . ' ' . ($n === 1 ? 'posición del documento (se borra con él)' : 'posiciones del documento (se borran con él)')] : [],
                    'alternative' => null,
                ];
            })->values(),
            'note' => 'Solo se eliminan documentos sin contabilizar; las existencias no cambian. Queda registrado en Auditoría.',
        ]);
    }

    /** {ids[]}: elimina los documentos sin contabilizar; los demás quedan sin cambio. */
    public function destroyMany(Request $request): JsonResponse
    {
        $docs = InventoryDocument::whereIn('id', $this->ids($request))->orderBy('id')->get();
        if ($docs->isEmpty()) {
            return response()->json(['message' => 'Los documentos ya no existen.', 'deleted' => []], 404);
        }

        [$posted, $open] = $docs->partition(fn (InventoryDocument $d) => $d->isPosted());
        if ($open->isEmpty()) {
            return response()->json(['message' => 'No se eliminó: ' . $posted->first()->number . ' ya está contabilizado.', 'deleted' => []], 422);
        }
        $open->each->delete();

        $n = $open->count();
        $msg = $n === 1 ? 'Documento de inventario ' . $open->first()->number . ' eliminado' : 'Se eliminaron ' . $n . ' documentos';
        if ($posted->isNotEmpty()) {
            $msg .= ' · ' . $posted->count() . ' sin cambio (ya contabilizados)';
        }

        return response()->json(['deleted' => $open->pluck('id')->values(), 'message' => $msg]);
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }

    // ── Consulta ──────────────────────────────────────────────────────────

    private static function like(string $term): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';
    }

    private static function filtered(array $in): Builder
    {
        $val = fn (string $k) => is_scalar($in[$k] ?? null) ? trim((string) $in[$k]) : '';

        $q = InventoryDocument::query()->select('inventory_documents.*')
            ->with(['warehouse', 'createdBy:id,first_name,last_name'])
            ->withCount(['items', 'items as diff_items_count' => fn ($i) => $i->whereRaw(self::DIFF_SQL)]);

        if ($val('q') !== '') {
            $like = self::like($val('q'));
            $q->where(fn (Builder $w) => $w->where('number', 'like', $like)->orWhere('inv_reference', 'like', $like));
        }
        if (isset(InventoryDocument::STATUSES[$val('est')])) {
            $q->where('status', $val('est'));
        }
        if (ctype_digit($val('alm'))) {
            $q->where('warehouse_id', (int) $val('alm'));
        }

        return $q;
    }

    /** Filtro por columna de la barra: cf[number|warehouse|reference|who] contiene; cf[center|status] lista. */
    private static function applyColumnFilters(Builder $q, array $cf): void
    {
        foreach ($cf as $key => $val) {
            if (! is_scalar($val) || trim((string) $val) === '') {
                continue;
            }
            $val = trim((string) $val);
            $like = self::like($val);
            match ($key) {
                'number' => $q->where('number', 'like', $like),
                'reference' => $q->where('inv_reference', 'like', $like),
                'warehouse' => $q->whereHas('warehouse', fn ($w) => $w->where('name', 'like', $like)),
                'who' => $q->whereHas('createdBy', fn ($u) => $u->whereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like])),
                'center' => $q->whereIn('center', explode(',', $val)),
                'status' => $q->whereIn('status', explode(',', $val)),
                default => null,
            };
        }
    }

    private static function sort(Builder $q, string $col, string $dir): void
    {
        match ($col) {
            'number', 'doc_date', 'plan_date', 'center' => $q->orderBy($col, $dir),
            'reference' => $q->orderBy('inv_reference', $dir),
            'warehouse' => $q->orderBy('warehouse_id', $dir),
            'items' => $q->orderBy('items_count', $dir),
            'diffs' => $q->orderBy('diff_items_count', $dir),
            'who' => $q->orderBy(User::selectRaw("CONCAT_WS(' ', first_name, last_name)")->whereColumn('users.id', 'inventory_documents.created_by_user_id'), $dir),
            'status' => $q->orderByRaw("FIELD(status, 'por_contar','contado','contabilizado') $dir"),
            default => $q->orderByDesc('doc_date'),
        };
        $q->orderByDesc('inventory_documents.id');
    }

    private static function row(InventoryDocument $d, bool $canDelete): array
    {
        [$label, $tone] = InventoryDocument::STATUSES[$d->status] ?? [$d->status, 'neu'];
        $url = self::docUrl($d->id);
        $diffs = (int) $d->diff_items_count;

        $menu = [['id' => 'open', 'label' => $d->isPosted() ? 'Ver' : 'Editar', 'href' => $url]];
        if ($canDelete) {
            $menu[] = ['sep' => true];
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'danger' => true, 'delete' => true,
                'disabled' => $d->isPosted() ? 'Contabilizado: se anula con un ajuste contrario' : null];
        }

        return [
            'id' => $d->id,
            'number' => $d->number,
            'name' => $d->number,
            'label' => $d->number,
            'url' => $url,
            'doc_date' => SapDate::d($d->doc_date),
            'plan_date' => SapDate::d($d->plan_date),
            'center' => $d->center,
            'warehouse' => $d->warehouse?->label ?? '—',
            'items' => (int) $d->items_count,
            'diffs' => $diffs,
            'diffs_tone' => $diffs ? 'warn' : '',
            'reference' => $d->inv_reference ?: '—',
            'who' => trim(($d->createdBy?->first_name ?? '') . ' ' . ($d->createdBy?->last_name ?? '')) ?: '—',
            'notes' => (string) $d->notes,
            'status' => $d->status,
            'status_label' => $label,
            'status_tone' => $tone,
            'deletable' => ! $d->isPosted(),
            'menu' => $menu,
        ];
    }

    // ── Definición de la hoja ─────────────────────────────────────────────

    private static function kpis(): array
    {
        $counts = InventoryDocument::query()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $n = fn (string $s) => (string) (int) ($counts[$s] ?? 0);

        return [
            ['key' => 'todos', 'label' => 'TODOS', 'value' => (string) (int) $counts->sum(), 'desc' => 'Documentos registrados', 'color' => '#374151', 'filter' => new \stdClass()],
            ['key' => 'por_contar', 'label' => 'POR CONTAR', 'value' => $n('por_contar'), 'desc' => 'Falta capturar el conteo', 'color' => '#a16207', 'filter' => ['est' => 'por_contar']],
            ['key' => 'contado', 'label' => 'CONTADOS', 'value' => $n('contado'), 'desc' => 'Por contabilizar', 'color' => '#1d4ed8', 'filter' => ['est' => 'contado']],
            ['key' => 'contabilizado', 'label' => 'CONTABILIZADOS', 'value' => $n('contabilizado'), 'desc' => 'Diferencias ya ajustadas', 'color' => '#15803d', 'filter' => ['est' => 'contabilizado']],
        ];
    }

    private static function statusOptions(): array
    {
        return collect(InventoryDocument::STATUSES)->map(fn ($s, $k) => ['value' => $k, 'label' => $s[0], 'tone' => $s[1]])->values()->all();
    }

    private static function filterDefs(): array
    {
        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Número o referencia'],
            ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => self::statusOptions()],
            ['key' => 'alm', 'label' => 'Almacén', 'all' => 'Todos los almacenes',
                'options' => Warehouse::orderBy('id')->get()->map(fn ($w) => ['value' => (string) $w->id, 'label' => $w->label])->all()],
        ];
    }

    private static function variants(): array
    {
        return [
            ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todos los documentos', 'query' => new \stdClass()],
            ['slug' => 'por-contar', 'name' => 'Por contar', 'desc' => 'Falta capturar el conteo', 'query' => ['est' => 'por_contar']],
            ['slug' => 'por-contabilizar', 'name' => 'Por contabilizar', 'desc' => 'Contados, sin ajustar', 'query' => ['est' => 'contado']],
        ];
    }

    private static function columns(): array
    {
        $cols = [
            ['key' => 'number', 'label' => 'Número', 'frozen' => true, 'link' => true, 'width' => 140, 'filterable' => true, 'mono' => true],
            ['key' => 'doc_date', 'label' => 'Fecha documento', 'width' => 130, 'mono' => true],
            ['key' => 'plan_date', 'label' => 'Recuento planificado', 'width' => 150, 'mono' => true],
            ['key' => 'center', 'label' => 'Centro', 'type' => 'enum', 'width' => 90, 'filterable' => true,
                'options' => collect(InventoryDocument::CENTERS)->map(fn ($n, $k) => ['value' => (string) $k, 'label' => $k . ' · ' . $n])->values()->all()],
            ['key' => 'warehouse', 'label' => 'Almacén', 'width' => 200, 'filterable' => true],
            ['key' => 'items', 'label' => 'Posiciones', 'type' => 'int', 'width' => 95],
            ['key' => 'diffs', 'label' => 'Con diferencia', 'type' => 'int', 'width' => 115, 'toneKey' => 'diffs_tone'],
            ['key' => 'reference', 'label' => 'Referencia', 'width' => 170, 'filterable' => true],
            ['key' => 'who', 'label' => 'Creó', 'width' => 160, 'filterable' => true],
            ['key' => 'status', 'label' => 'Estado', 'type' => 'enum', 'labelKey' => 'status_label', 'width' => 130, 'filterable' => true, 'pill' => true, 'options' => self::statusOptions()],
        ];

        return array_map(fn ($c) => $c + ['type' => 'text', 'title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => false,
            'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }
}
