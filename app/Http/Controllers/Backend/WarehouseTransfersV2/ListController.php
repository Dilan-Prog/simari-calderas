<?php

namespace App\Http\Controllers\Backend\WarehouseTransfersV2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\WarehouseTransferService;
use App\Support\SapDate;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Traspasos de almacén v2 — Vista general (Logistica-warehouse-transfers.dc.html, pantalla listado, hoja ALV de
 * SAP.Grid). La página se pinta vacía; stock-docs-list.js pide a data() las filas con filtros (M.filters), variantes
 * (M.variants), indicadores (M.kpis), orden y paginación del servidor. Lote «Enviar» y «Cancelar traspasos» y el menú de
 * la fila usan WarehouseTransferService (ship / cancel): el mismo cálculo de stock que la pantalla clásica.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'warehouse-transfers-v2';

    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 25;
    public const MAX_ROWS = 5000;

    public const FILTER_KEYS = ['q', 'est', 'from', 'to'];

    /** Estados del diseño: clave => [etiqueta, tono]. */
    public const STATUSES = [
        'borrador' => ['Borrador', 'neu'],
        'en_transito' => ['En tránsito', 'warn'],
        'recibido' => ['Recibido', 'ok'],
        'cancelado' => ['Cancelado', 'bad'],
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $can = fn (string $a) => $user && $user->hasPermission('warehouse-transfers', $a);

        $config = [
            'gridKey' => self::GRID_KEY,
            'noun' => ['one' => 'traspaso', 'many' => 'traspasos'],
            'searchHint' => 'folio o notas',
            'emptyText' => 'Aún no hay traspasos. Créalos con «Crear».',
            'initialActiveKey' => 'route',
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
                $can('edit') ? ['id' => 'enviar', 'label' => 'Enviar', 'flag' => 'can_ship', 'title' => 'Enviar: descuenta del origen los traspasos en borrador',
                    'confirm' => ['title' => 'Enviar traspasos', 'message' => 'Se envían los traspasos en borrador elegidos: su stock se descuenta del almacén origen y queda en tránsito. Si un traspaso no tiene saldo suficiente, ese no se envía.', 'ok' => 'Enviar']] : null,
                ['id' => 'print', 'label' => 'Imprimir hojas de traspaso', 'soon' => true, 'title' => 'Disponible próximamente: hoja de traspaso (PDF)'],
                $can('edit') ? ['id' => 'cancelar', 'label' => 'Cancelar traspasos', 'flag' => 'can_cancel', 'title' => 'Cancelar: en tránsito el stock regresa al origen',
                    'confirm' => ['title' => 'Cancelar traspasos', 'message' => 'Se cancelan los traspasos en borrador o en tránsito elegidos. Los que van en tránsito regresan su stock al almacén origen con una entrada de reversa. La cancelación no se revierte.', 'ok' => 'Cancelar traspasos', 'danger' => true]] : null,
                $can('delete') ? ['id' => 'delete', 'label' => 'Eliminar', 'danger' => true, 'flag' => 'deletable', 'title' => 'Eliminar: solo traspasos en borrador'] : null,
            ])),
            'initialQuery' => array_filter($request->only(self::FILTER_KEYS), fn ($v) => is_scalar($v) && $v !== ''),
            'initialVariant' => (string) $request->query('variante', ''),
            'urls' => [
                'index' => route('admin.warehouse-transfers-v2.index'),
                'data' => route('admin.warehouse-transfers-v2.data'),
                'bulk' => route('admin.warehouse-transfers-v2.bulk'),
                'layouts' => route('admin.warehouse-transfers-v2.layouts.index'),
                'show' => self::fichaUrl('__ID__'),
                'create' => route('admin.warehouse-transfers-v2.create'),
                'deleteDeps' => route('admin.warehouse-transfers-v2.delete.dependencies'),
                'deleteDestroy' => route('admin.warehouse-transfers-v2.delete.destroy'),
                'tableExport' => Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : null,
            ],
        ];

        return view('admin.warehouse-transfers-v2.index', ['config' => $config]);
    }

    public static function fichaUrl(int|string $id): string
    {
        return rtrim(route('admin.warehouse-transfers-v2.index'), '/') . '/' . $id;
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
            'rows' => $rows->map(fn (WarehouseTransfer $t) => self::row($t, $perm))->values(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'kpis' => self::kpis(),
            'generated_at' => now()->format('H:i'),
        ]);
    }

    /** Lote del diseño (M.bulk): {action: enviar|cancelar, ids[]}; mismas reglas que la ficha (WarehouseTransferService). */
    public function bulk(Request $request, WarehouseTransferService $service): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:enviar,cancelar'],
            'ids' => ['required', 'array', 'min:1', 'max:' . self::MAX_ROWS],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Selecciona al menos un traspaso.']);

        $done = [];
        $skipped = [];
        foreach (WarehouseTransfer::whereIn('id', $data['ids'])->orderBy('id')->get() as $t) {
            $reason = match ($data['action']) {
                'enviar' => $t->status === 'borrador' ? null : 'Solo se envían traspasos en borrador.',
                'cancelar' => in_array($t->status, ['borrador', 'en_transito'], true) ? null
                    : ($t->status === 'cancelado' ? 'Ya estaba cancelado.' : 'Un traspaso recibido ya no se puede cancelar.'),
            };
            if ($reason) {
                $skipped[] = ['id' => $t->id, 'number' => $t->number, 'reason' => $reason];
                continue;
            }
            try {
                $data['action'] === 'enviar' ? $service->ship($t, auth()->id()) : $service->cancel($t, auth()->id());
                $done[] = $t->id;
            } catch (DomainException $e) {
                $skipped[] = ['id' => $t->id, 'number' => $t->number, 'reason' => $e->getMessage()];
            }
        }

        $n = count($done);
        $title = $data['action'] === 'enviar' ? 'Enviar' : 'Cancelar traspasos';
        $verb = $data['action'] === 'enviar' ? ['enviado', 'enviados'] : ['cancelado', 'cancelados'];
        $msg = $title . ': ' . ($n ? $n . ' ' . ($n === 1 ? 'traspaso ' . $verb[0] : 'traspasos ' . $verb[1]) : 'ningún traspaso cambió');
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
        $q = WarehouseTransfer::query()->select('warehouse_transfers.*')
            ->with(['fromWarehouse:id,name', 'toWarehouse:id,name', 'requestedBy:id,first_name,last_name'])
            ->withCount(['lines', 'lines as diff_lines_count' => fn ($l) => $l->whereNotNull('received_quantity')->whereColumn('received_quantity', '!=', 'quantity')]);

        if (($term = $f['q'] ?? '') !== '') {
            $like = self::like($term);
            $q->where(fn (Builder $w) => $w->where('warehouse_transfers.number', 'like', $like)->orWhere('warehouse_transfers.notes', 'like', $like));
        }
        if (isset(self::STATUSES[$f['est'] ?? ''])) {
            $q->where('warehouse_transfers.status', $f['est']);
        }
        if (ctype_digit($f['from'] ?? '')) {
            $q->where('warehouse_transfers.from_warehouse_id', (int) $f['from']);
        }
        if (ctype_digit($f['to'] ?? '')) {
            $q->where('warehouse_transfers.to_warehouse_id', (int) $f['to']);
        }

        return $q;
    }

    /** Filtro por columna de la barra ALV: cf[number|route|who] contiene; cf[status] lista. */
    public static function applyColumnFilters(Builder $q, array $cf): void
    {
        foreach ($cf as $key => $val) {
            if (! is_scalar($val) || trim((string) $val) === '') {
                continue;
            }
            $val = trim((string) $val);
            $like = self::like($val);
            match ($key) {
                'number' => $q->where('warehouse_transfers.number', 'like', $like),
                'route' => $q->where(fn ($w) => $w->whereHas('fromWarehouse', fn ($x) => $x->where('name', 'like', $like))
                    ->orWhereHas('toWarehouse', fn ($x) => $x->where('name', 'like', $like))),
                'who' => $q->whereHas('requestedBy', fn ($u) => $u->whereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like])),
                'status' => $q->whereIn('warehouse_transfers.status', explode(',', $val)),
                default => null,
            };
        }
    }

    public static function sort(Builder $q, string $col, string $dir): void
    {
        $wh = fn (string $fk) => "(SELECT w.name FROM warehouses w WHERE w.id = warehouse_transfers.{$fk})";
        match ($col) {
            'number' => $q->orderBy('warehouse_transfers.number', $dir),
            'route' => $q->orderByRaw($wh('from_warehouse_id') . " $dir, " . $wh('to_warehouse_id') . " $dir"),
            'lines' => $q->orderBy('lines_count', $dir),
            'who' => $q->orderByRaw("(SELECT CONCAT_WS(' ', u.first_name, u.last_name) FROM users u WHERE u.id = warehouse_transfers.requested_by_user_id) $dir"),
            'date' => $q->orderBy('warehouse_transfers.requested_at', $dir),
            'status' => $q->orderByRaw("FIELD(warehouse_transfers.status, 'borrador','en_transito','recibido','cancelado') $dir"),
            default => $q->orderByDesc('warehouse_transfers.id'),
        };
        $q->orderByDesc('warehouse_transfers.id');
    }

    public static function userName(?User $u, string $empty = '—'): string
    {
        $n = $u ? trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) : '';

        return $n !== '' ? $n : $empty;
    }

    public static function perms(?User $user): array
    {
        $can = fn (string $a) => $user && $user->hasPermission('warehouse-transfers', $a);

        return ['edit' => $can('edit'), 'delete' => $can('delete'), 'create' => $can('create')];
    }

    /** Fila de la hoja (también la usan la ficha y el diálogo Eliminar). */
    public static function row(WarehouseTransfer $t, ?array $perm = null): array
    {
        $perm ??= self::perms(auth()->user());
        [$stLabel, $stTone] = self::STATUSES[$t->status] ?? [WarehouseTransfer::statusLabel((string) $t->status), 'neu'];
        $from = $t->fromWarehouse?->name ?? '—';
        $to = $t->toWarehouse?->name ?? '—';
        $lines = (int) ($t->lines_count ?? $t->lines()->count());
        $diffs = (int) ($t->diff_lines_count ?? 0);
        $st = (string) $t->status;
        $show = self::fichaUrl($t->id);

        $row = [
            'id' => $t->id,
            'number' => $t->number,
            'name' => $t->number,
            'label' => $t->number,
            'url' => $show,
            'route' => $from . ' → ' . $to,
            'from_id' => $t->from_warehouse_id,
            'to_id' => $t->to_warehouse_id,
            'lines' => $lines,
            'who' => self::userName($t->requestedBy),
            'date' => SapDate::d($t->requested_at ?? $t->created_at, '—'),
            'shipped' => SapDate::dt($t->shipped_at),
            'received' => SapDate::dt($t->received_at),
            'notes' => (string) $t->notes,
            'status' => $st,
            'status_label' => $stLabel,
            'status_tone' => $stTone,
            'diffs' => $diffs,
            'can_edit' => $st === 'borrador',
            'can_ship' => $st === 'borrador',
            'can_receive' => $st === 'en_transito',
            'can_cancel' => in_array($st, ['borrador', 'en_transito'], true),
            'deletable' => $st === 'borrador',
        ];

        // Menú de la fila (M.rowMenu + Ver / Editar / Eliminar) según el estado.
        $menu = [['id' => 'view', 'label' => 'Ver', 'href' => $show]];
        if ($perm['edit']) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'href' => $row['can_edit'] ? $show . '/editar' : null,
                'disabled' => $row['can_edit'] ? null : 'Un traspaso enviado ya no se edita: se cancela o se recibe'];
            $menu[] = ['id' => 'ship', 'label' => 'Enviar', 'bulk' => 'enviar', 'disabled' => $row['can_ship'] ? null : 'Solo se envía un traspaso en borrador',
                'confirm' => ['title' => 'Enviar ' . $t->number, 'message' => 'Se descuenta del almacén ' . $from . ' el stock de ' . $lines . ' ' . ($lines === 1 ? 'partida' : 'partidas') . ' y el traspaso queda en tránsito hacia ' . $to . '.', 'ok' => 'Enviar']];
            $menu[] = ['id' => 'receive', 'label' => 'Confirmar recepción', 'href' => $row['can_receive'] ? $show . '?tab=recepcion' : null,
                'disabled' => $row['can_receive'] ? null : ($st === 'recibido' ? 'Ya se recibió' : 'Solo se recibe un traspaso en tránsito')];
            $menu[] = ['id' => 'cancel', 'label' => 'Cancelar traspaso', 'bulk' => 'cancelar', 'disabled' => $row['can_cancel'] ? null : ($st === 'cancelado' ? 'Ya está cancelado' : 'Un traspaso recibido ya no se puede cancelar'),
                'confirm' => ['title' => 'Cancelar ' . $t->number, 'message' => $st === 'en_transito'
                    ? 'El stock en tránsito regresa al almacén ' . $from . ' con una entrada de reversa. La cancelación no se revierte.'
                    : 'El borrador queda cancelado (no mueve stock). La cancelación no se revierte.', 'ok' => 'Cancelar traspaso', 'danger' => true]];
        }
        $menu[] = ['id' => 'print', 'label' => 'Imprimir hoja de traspaso', 'disabled' => 'Próximamente: hoja de traspaso (PDF)'];
        if ($perm['delete']) {
            $menu[] = ['sep' => true];
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'danger' => true, 'delete' => true,
                'disabled' => $row['deletable'] ? null : 'Solo se eliminan traspasos en borrador; uno en tránsito se cancela'];
        }
        $row['menu'] = $menu;

        return $row;
    }

    /** Indicadores del diseño (M.kpis); cada uno aplica su filtro. */
    public static function kpis(): array
    {
        $counts = WarehouseTransfer::query()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $all = (int) $counts->sum();
        $n = fn (string $s) => (int) ($counts[$s] ?? 0);

        return [
            ['key' => 'todos', 'label' => 'TODOS', 'value' => (string) $all, 'desc' => 'Traspasos registrados', 'color' => '#374151', 'filter' => new \stdClass()],
            ['key' => 'borrador', 'label' => 'BORRADOR', 'value' => (string) $n('borrador'), 'desc' => 'Sin enviar', 'color' => '#4b5563', 'filter' => ['est' => 'borrador']],
            ['key' => 'transito', 'label' => 'EN TRÁNSITO', 'value' => (string) $n('en_transito'), 'desc' => 'Por confirmar recepción', 'color' => '#a16207', 'filter' => ['est' => 'en_transito']],
            ['key' => 'recibidos', 'label' => 'RECIBIDOS', 'value' => (string) $n('recibido'), 'desc' => 'Stock ya en destino', 'color' => '#15803d', 'filter' => ['est' => 'recibido']],
        ];
    }

    /** Almacenes para filtros y F4: «01 · Almacén Principal». */
    public static function warehouseOptions(bool $activeOnly = false): array
    {
        return Warehouse::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('id')->get(['id', 'name'])
            ->map(fn ($w) => ['value' => (string) $w->id, 'label' => $w->label])->all();
    }

    public static function filterDefs(): array
    {
        $wh = self::warehouseOptions();

        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por folio…'],
            ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => collect(self::STATUSES)->map(fn ($s, $k) => ['value' => $k, 'label' => $s[0]])->values()->all()],
            ['key' => 'from', 'label' => 'Origen', 'all' => 'Cualquier origen', 'options' => $wh],
            ['key' => 'to', 'label' => 'Destino', 'all' => 'Cualquier destino', 'options' => $wh],
        ];
    }

    /** Variantes del diseño (M.variants). «Salen de Principal» = el almacén de clave 01. */
    public static function variants(): array
    {
        $main = Warehouse::orderBy('id')->first(['id', 'name']);
        $v = [
            ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todos los traspasos', 'query' => new \stdClass()],
            ['slug' => 'por-recibir', 'name' => 'Por recibir', 'desc' => 'En tránsito', 'query' => ['est' => 'en_transito']],
            ['slug' => 'borradores', 'name' => 'Borradores', 'desc' => 'Aún no se envían', 'query' => ['est' => 'borrador']],
        ];
        if ($main) {
            $v[] = ['slug' => 'principal', 'name' => 'Salen de ' . $main->name, 'desc' => 'Origen: ' . $main->name, 'query' => ['from' => (string) $main->id]];
        }

        return $v;
    }

    /** Columnas del diseño (M.cols): FOLIO … ESTADO. Hoja de solo lectura. */
    public static function columns(): array
    {
        $cols = [
            ['key' => 'number', 'label' => 'Folio', 'frozen' => true, 'link' => true, 'width' => 130, 'filterable' => true, 'mono' => true],
            ['key' => 'route', 'label' => 'Origen → destino', 'width' => 320, 'filterable' => true],
            ['key' => 'lines', 'label' => 'Partidas', 'type' => 'int', 'width' => 90],
            ['key' => 'who', 'label' => 'Solicitó', 'width' => 170, 'filterable' => true],
            ['key' => 'date', 'label' => 'Fecha', 'width' => 100, 'mono' => true],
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
