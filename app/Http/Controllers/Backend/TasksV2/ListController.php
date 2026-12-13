<?php

namespace App\Http\Controllers\Backend\TasksV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use App\Support\TasksV2\TaskRow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

/**
 * Tareas v2 — Vista general (VentasCRM-tasks.dc.html): hoja ALV (SAP.Grid) y Tablero por estado.
 * La página se pinta vacía; tasks-list.js pide a data() las filas con chips (vistas), filtros, búsqueda,
 * orden y paginación del lado del servidor. Las filas salen de TaskRow (misma forma que la ficha y Exportar).
 *
 * Chips (variantes del diseño): Todas (incluye las eliminadas, como view=all del clásico), Mis tareas,
 * Vencidas, Hoy, Esta semana (próximos 7 días), Sin asignar y Completadas. Fuera de «Todas» no hay eliminadas.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'tasks-v2';
    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 25;
    public const MAX_ROWS = 5000;

    /** Chips: clave => [nombre, descripción, tono]. */
    public const VIEWS = [
        'todas'       => ['Todas', 'Todas las tareas, también las eliminadas', null],
        'mias'        => ['Mis tareas', 'Responsable: tú · sin cerrar', null],
        'vencidas'    => ['Vencidas', 'Fecha límite pasada y sin cerrar', 'bad'],
        'hoy'         => ['Hoy', 'Vencen hoy y siguen abiertas', 'warn'],
        'semana'      => ['Esta semana', 'Vencen en los próximos 7 días', null],
        'sinasignar'  => ['Sin asignar', 'Sin responsable y sin cerrar', null],
        'completadas' => ['Completadas', 'Estado Cerrada', 'ok'],
    ];

    public const ORIGINS = ['auto' => 'Automatización', 'correo' => 'Correo N8N', 'manual' => 'Manual'];

    /** Filtros de la hoja (query string) que entiende filtered(). */
    public const FILTER_KEYS = ['view', 'q', 'est', 'pr', 'owner', 'ori', 'relT'];

    private const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    public function index(Request $request)
    {
        $user = $request->user();
        $users = $this->users();
        $initial = array_filter($request->only(self::FILTER_KEYS), fn ($v) => is_scalar($v) && $v !== '');
        $R = fn (string $name, array $p = []) => Route::has($name) ? route($name, $p) : null;

        $config = [
            'gridKey' => self::GRID_KEY,
            'meId' => $user?->id,
            'columns' => $this->columns(),
            'perPage' => self::PER_PAGE_OPTIONS,
            'perPageDefault' => self::PER_PAGE_DEFAULT,
            'filters' => $this->filterDefs($users),
            'views' => collect(self::VIEWS)->map(fn ($v, $k) => ['key' => $k, 'name' => $v[0], 'desc' => $v[1], 'tone' => $v[2]])->values(),
            'statuses' => collect(Task::STATUSES)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
            'priorities' => collect(Task::PRIORITIES)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
            'initialQuery' => $initial,
            'initialMode' => $request->query('vista') === 'tablero' ? 'tablero' : 'lista',
            'urls' => [
                'index' => route('admin.tasks-v2.index'),
                'data' => route('admin.tasks-v2.data'),
                'bulk' => route('admin.tasks-v2.bulk'),
                'layouts' => route('admin.tasks-v2.layouts.index'),
                'create' => $R('admin.tasks-v2.create') ?? route('admin.tasks.index'),
                'show' => route('admin.tasks-v2.show', ['task' => 987654321]),
                'edit' => route('admin.tasks-v2.edit', ['task' => 987654321]),
                'f4Users' => $R('admin.tasks-v2.f4', ['entity' => 'users']),
                'workflows' => $user && $user->hasPermission('automations', 'view') ? $R('admin.workflows.index') : null,
                'classic' => route('admin.tasks.index', ['clasica' => 1]),
                'tableExport' => $R('admin.sap.table-export'),
            ],
        ];
        // Plantillas de URL con __ID__ (route() exige un número por whereNumber).
        $config['urls']['show'] = str_replace('987654321', '__ID__', $config['urls']['show']);
        $config['urls']['edit'] = str_replace('987654321', '__ID__', $config['urls']['edit']);

        return view('admin.tasks-v2.index', ['config' => $config, 'counts' => self::counts($user)]);
    }

    public function data(Request $request): JsonResponse
    {
        $user = $request->user();
        $f = self::filtersFrom($request->all());
        $query = self::filtered($f, $user);

        $total = (clone $query)->count();
        $perPage = $this->perPage($request);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        $this->sort($query, (string) $request->input('sort_col', ''), $request->input('sort_dir') === 'desc' ? 'desc' : 'asc');
        $tasks = $query->forPage($page, $perPage)->get();
        $emailIds = TaskRow::emailTaskIds($tasks);

        return response()->json([
            'rows' => $tasks->map(fn (Task $t) => self::row($t, $emailIds))->values(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'totals' => ['count' => $total],
            'counts' => self::counts($user),
            'view' => $f['view'],
            'generated_at' => now()->format('H:i'),
        ]);
    }

    // ── Consulta compartida (hoja, tablero y Exportar) ─────────────────────

    /** Normaliza los filtros de la hoja (view por omisión = todas). */
    public static function filtersFrom(array $input): array
    {
        $f = [];
        foreach (self::FILTER_KEYS as $k) {
            $v = $input[$k] ?? null;
            $f[$k] = is_scalar($v) ? trim((string) $v) : '';
        }
        if (! isset(self::VIEWS[$f['view']])) {
            $f['view'] = 'todas';
        }

        return $f;
    }

    /** ¿Hay algo más que la vista «Todas»? (para el alcance «Filtrados» de Exportar). */
    public static function hasFilters(array $f): bool
    {
        foreach ($f as $k => $v) {
            if ($v !== '' && ! ($k === 'view' && $v === 'todas')) {
                return true;
            }
        }

        return false;
    }

    public static function filtered(array $f, ?User $user, bool $withRelations = true): Builder
    {
        $view = $f['view'] ?? 'todas';
        $q = $withRelations ? TaskRow::query($view === 'todas') : ($view === 'todas' ? Task::withTrashed() : Task::query());
        self::applyView($q, $view, $user);

        if (($term = $f['q'] ?? '') !== '') {
            self::applySearch($q, $term);
        }
        if (isset(Task::STATUSES[$f['est'] ?? ''])) {
            $q->where('tasks.status', $f['est']);
        }
        if (isset(Task::PRIORITIES[$f['pr'] ?? ''])) {
            $q->where('tasks.priority', $f['pr']);
        }
        $owner = $f['owner'] ?? '';
        if ($owner === 'sin') {
            $q->whereNull('tasks.assigned_to');
        } elseif ($owner !== '' && ctype_digit($owner)) {
            $q->where('tasks.assigned_to', (int) $owner);
        }
        $emailIds = fn () => LeadInboundEmail::query()->whereNotNull('task_id')->select('task_id');
        match ($f['ori'] ?? '') {
            'auto' => $q->whereNotNull('tasks.created_by_workflow_id'),
            'correo' => $q->whereNull('tasks.created_by_workflow_id')->whereIn('tasks.id', $emailIds()),
            'manual' => $q->whereNull('tasks.created_by_workflow_id')->whereNotIn('tasks.id', $emailIds()),
            default => null,
        };
        if (isset(TaskRow::RELATED[$f['relT'] ?? ''])) {
            $q->where('tasks.taskable_type', TaskRow::RELATED[$f['relT']][0]);
        }

        return $q;
    }

    public static function applyView(Builder $q, string $view, ?User $user): Builder
    {
        $now = now();
        if ($view === 'completadas') {
            return $q->where('tasks.status', 'closed');
        }
        if ($view === 'todas' || ! isset(self::VIEWS[$view])) {
            return $q;
        }
        $q->where('tasks.status', '!=', 'closed');

        return match ($view) {
            'mias' => $q->where('tasks.assigned_to', $user?->id ?? 0),
            'vencidas' => $q->whereNotNull('tasks.due_at')->where('tasks.due_at', '<', $now),
            'hoy' => $q->whereBetween('tasks.due_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()]),
            'semana' => $q->whereBetween('tasks.due_at', [$now, $now->copy()->addDays(7)]),
            'sinasignar' => $q->whereNull('tasks.assigned_to'),
        };
    }

    /** Título, descripción, referencia libre, folio TAR-…, responsable y registro relacionado. */
    private static function applySearch(Builder $q, string $term): void
    {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';
        $q->where(function (Builder $w) use ($like, $term) {
            $w->where('tasks.title', 'like', $like)
                ->orWhere('tasks.description', 'like', $like)
                ->orWhere('tasks.related_reference', 'like', $like)
                ->orWhereHas('assignee', fn ($u) => $u->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like))
                ->orWhereHasMorph('taskable', [Lead::class], fn ($l) => $l->where('contact_name', 'like', $like)
                    ->orWhere('contact_company', 'like', $like)->orWhere('contact_email', 'like', $like)->orWhere('contact_phone', 'like', $like))
                ->orWhereHasMorph('taskable', [Customer::class], fn ($c) => $c->where('company', 'like', $like)
                    ->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like))
                ->orWhereHasMorph('taskable', [Deal::class], fn ($d) => $d->where('folio', 'like', $like)->orWhere('name', 'like', $like))
                ->orWhereHasMorph('taskable', [Quote::class], fn ($x) => $x->where('quote_number', 'like', $like)->orWhere('guest_company', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('company', 'like', $like)));
            if (preg_match('/^(?:tar[\s\-]*)?0*(\d{1,9})$/i', $term, $m)) {
                $w->orWhere('tasks.id', (int) $m[1]);
            }
        });
    }

    /** Conteo de cada chip (sin los demás filtros, como el clásico). */
    public static function counts(?User $user): array
    {
        $out = [];
        foreach (array_keys(self::VIEWS) as $v) {
            $out[$v] = self::applyView($v === 'todas' ? Task::withTrashed() : Task::query(), $v, $user)->count();
        }

        return $out;
    }

    /** Fila de TaskRow más los textos que pinta la hoja, el tablero y Exportar. */
    public static function row(Task $t, array $emailIds = []): array
    {
        $r = TaskRow::make($t, $emailIds);
        $rel = $r['related'];
        $due = self::fmt($t->due_at);
        $suffix = ['overdue' => ' · vencida', 'today' => ' · hoy'][$r['due_state']] ?? '';

        return array_merge($r, [
            'name' => $r['title'],
            'label' => $r['folio'] . ' · ' . $r['title'],
            'sku' => $r['folio'],
            'url' => $r['urls']['show'],
            'owner_label' => $r['owner'] ?: 'Sin asignar',
            'owner_initials' => self::initials($r['owner']),
            'related_text' => $rel['label'] ? (($rel['kind'] ? $rel['kind'] . ' · ' : '') . $rel['label']) : null,
            'origin_key' => $r['origin']['key'],
            'origin_label' => $r['origin']['label'],
            'due_label' => $due,
            'due_text' => $due ? $due . $suffix : null,
            'due_short' => $t->due_at ? self::fmt($t->due_at, false) : null,
            'created_label' => self::fmt($t->created_at),
            'closed_label' => self::fmt($t->closed_at),
            'deleted_label' => $r['deleted'] ? 'Eliminada por ' . ($r['deleted_by'] ?: 'un usuario') : null,
        ]);
    }

    /** «12 dic 2026 18:00» (es-MX, 24 h); sin año: «12 dic 18:00». */
    public static function fmt(?Carbon $d, bool $year = true): ?string
    {
        if (! $d) {
            return null;
        }

        return $d->format('d') . ' ' . self::MONTHS[$d->month - 1] . ($year ? ' ' . $d->format('Y') : '') . ' ' . $d->format('H:i');
    }

    public static function initials(?string $name): string
    {
        $parts = array_values(array_filter(preg_split('/\s+/', trim((string) $name))));
        if (! $parts) {
            return '?';
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
    }

    // ── Internos ───────────────────────────────────────────────────────────

    private function sort(Builder $q, string $col, string $dir): void
    {
        $statuses = "'" . implode("','", array_keys(Task::STATUSES)) . "'";
        $priorities = "'" . implode("','", array_keys(Task::PRIORITIES)) . "'";
        $col = ['id' => 'folio', 'due_at' => 'due_text', 'created_at' => 'created_label', 'owner' => 'owner_label', 'related' => 'related_text', 'origin' => 'origin_label'][$col] ?? $col;
        match ($col) {
            'folio' => $q->orderBy('tasks.id', $dir),
            'status' => $q->orderByRaw("FIELD(tasks.status, $statuses) $dir"),
            'priority' => $q->orderByRaw("tasks.priority is null")->orderByRaw("FIELD(tasks.priority, $priorities) $dir"),
            'title' => $q->orderBy('tasks.title', $dir),
            'related_text' => $q->orderByRaw('tasks.taskable_type is null')->orderBy('tasks.taskable_type', $dir)->orderBy('tasks.taskable_id', $dir),
            'origin_label' => $q->orderByRaw('tasks.created_by_workflow_id is null ' . ($dir === 'asc' ? 'desc' : 'asc')),
            'type' => $q->orderByRaw('tasks.type is null')->orderBy('tasks.type', $dir),
            'owner_label' => $q->orderByRaw('tasks.assigned_to is null')->orderBy(
                User::query()->selectRaw("concat(coalesce(first_name, ''), ' ', coalesce(last_name, ''))")->whereColumn('users.id', 'tasks.assigned_to'), $dir),
            'due_text' => $q->orderByRaw('tasks.due_at is null')->orderBy('tasks.due_at', $dir),
            'created_label' => $q->orderBy('tasks.created_at', $dir),
            default => null,
        };
        $q->orderByDesc('tasks.id');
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

    private function users()
    {
        return User::query()->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name']);
    }

    /** Columnas del diseño (M.cols): FOLIO … CREADA; TIPO oculta por omisión. Hoja de solo lectura. */
    public function columns(): array
    {
        $cols = [
            ['key' => 'folio', 'label' => 'Folio', 'frozen' => true, 'link' => true, 'width' => 96, 'sortKey' => 'folio'],
            ['key' => 'status', 'label' => 'Estado', 'type' => 'enum', 'labelKey' => 'status_label', 'width' => 112,
                'options' => collect(Task::STATUSES)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values()->all()],
            ['key' => 'priority', 'label' => 'Prioridad', 'type' => 'enum', 'labelKey' => 'priority_label', 'width' => 92,
                'options' => collect(Task::PRIORITIES)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values()->all()],
            ['key' => 'title', 'label' => 'Título', 'width' => 300],
            ['key' => 'related_text', 'label' => 'Relacionado con', 'width' => 260],
            ['key' => 'origin_label', 'label' => 'Origen', 'width' => 220],
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'enum', 'labelKey' => 'type_label', 'width' => 96, 'visible' => false,
                'options' => collect(Task::TYPES)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values()->all()],
            ['key' => 'owner_label', 'label' => 'Responsable', 'width' => 140],
            ['key' => 'due_text', 'label' => 'Vence', 'width' => 190],
            ['key' => 'created_label', 'label' => 'Creada', 'width' => 136],
        ];

        return array_map(fn ($c) => $c + ['type' => 'text', 'title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => false,
            'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    /** Filtros del diseño (M.filters): Buscar, Estado, Prioridad, Responsable, Origen y Relacionado con. */
    private function filterDefs($users): array
    {
        $opts = fn (array $map) => collect($map)->map(fn ($l, $k) => ['value' => (string) $k, 'label' => is_array($l) ? $l[1] : $l])->values()->all();

        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por tarea, folio o registro relacionado…'],
            ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => $opts(Task::STATUSES)],
            ['key' => 'pr', 'label' => 'Prioridad', 'all' => 'Todas', 'options' => $opts(Task::PRIORITIES)],
            ['key' => 'owner', 'label' => 'Responsable', 'all' => 'Todos los responsables', 'options' => array_merge(
                $users->map(fn (User $u) => ['value' => (string) $u->id, 'label' => trim($u->first_name . ' ' . $u->last_name)])->all(),
                [['value' => 'sin', 'label' => 'Sin asignar']]
            )],
            ['key' => 'ori', 'label' => 'Origen', 'all' => 'Todos los orígenes', 'options' => $opts(self::ORIGINS)],
            ['key' => 'relT', 'label' => 'Relacionado con', 'all' => 'Todos', 'options' => $opts(TaskRow::RELATED)],
        ];
    }
}
