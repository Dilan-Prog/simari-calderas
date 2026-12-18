<?php

namespace App\Http\Controllers\Backend\AudiencesV2;

use App\Http\Controllers\Backend\AudienceController;
use App\Http\Controllers\Controller;
use App\Models\Audience;
use App\Models\EmailCampaign;
use App\Services\AudienceBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

/**
 * Audiencias v2 — Vista general «Índice de Audiencias» (Comunicacion-audiences.dc.html, pantalla listado: hoja ALV
 * en formato «Productos», mismo motor que Respuestas rápidas, Clientes y Pipelines v2).
 * Columnas del diseño (M.cols): Audiencia, Tipo, Origen, Miembros, Lista de correo vinculada, Última sincronización
 * (propuesta: no hay fecha de sincronización → «—»), Creada por y Descripción (oculta).
 * Filtros: Buscar, Tipo, Origen, Lista de correo. KPIs: Dinámicas, Personalizadas, Inbox de entrada, Inbox de correo,
 * Clientes, Mixtas. Lote: Sincronizar con lista de correo, Recalcular conteo (Exportar CSV y Eliminar en el JS).
 */
class ListController extends Controller
{
    public const GRID_KEY = 'audiences-v2';
    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 20;

    public function __construct(private AudienceBuilder $builder)
    {
    }

    public function index(Request $request)
    {
        $rows = $this->rows();
        $kpis = self::kpis($rows);

        return view('admin.audiences-v2.index', [
            'kpis' => $kpis,
            'gridConfig' => [
                'gridKey' => self::GRID_KEY,
                'columns' => $this->columns(),
                'perPage' => self::PER_PAGE_OPTIONS,
                ...\App\Support\SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
                'canEdit' => Shape::can('edit'),
                'canCreate' => Shape::can('create'),
                'canDelete' => Shape::can('delete'),
                'filters' => $this->filterDefs(),
                'variants' => [
                    ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las audiencias', 'query' => new \stdClass()],
                    ['slug' => 'bandeja', 'name' => 'Desde la Bandeja de Leads', 'desc' => 'Personalizadas armadas desde el Inbox', 'query' => ['tipo' => 'manual']],
                    ['slug' => 'sincronizadas', 'name' => 'Con lista de correo', 'desc' => 'Listas para Email Marketing', 'query' => ['sync' => 'si']],
                ],
                'kpis' => $kpis,
                'urls' => [
                    'data' => route('admin.audiences-v2.data'),
                    'save' => route('admin.audiences-v2.cells'),
                    'bulk' => route('admin.audiences-v2.bulk'),
                    'layouts' => route('admin.audiences-v2.layouts.index'),
                    'show' => Shape::showUrl('__ID__'),
                    'edit' => Shape::showUrl('__ID__') . '/editar',
                    'sync' => Shape::showUrl('__ID__') . '/sincronizar',
                    'export' => route('admin.audiences.export', ['audience' => '__ID__']),
                    'exportMatch' => route('admin.audiences.export-match', ['audience' => '__ID__', 'hash' => 1]),
                    'create' => route('admin.audiences-v2.create'),
                    'classic' => route('admin.audiences.index'),
                    'campaigns' => Route::has('admin.email-marketing.index') ? route('admin.email-marketing.index') : null,
                    'tableExport' => Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : url('/admin/sap/tabla/exportar'),
                ],
                'initialQuery' => array_filter($request->only(['q', 'tipo', 'orig', 'sync']), fn ($v) => is_scalar($v) && $v !== ''),
                'initialVariant' => (string) $request->query('variante', ''),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $all = $this->rows();
        $rows = $this->filter($all, $request);
        $rows = $this->sort($rows, $request);

        $total = $rows->count();
        $perPage = $this->perPage($request);
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        return response()->json([
            'rows' => $rows->slice(($page - 1) * $perPage, $perPage)->values(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'totals' => [
                'count' => $total,
                'members' => (int) $rows->sum('count'),
                'synced' => $rows->where('sync', 'si')->count(),
            ],
            'kpis' => self::kpis($all),
        ]);
    }

    // ── Filas ─────────────────────────────────────────────────────────────────

    /** @return Collection<int, array> */
    public function rows(): Collection
    {
        $audiences = Audience::query()->with(['creator:id,first_name,last_name', 'emailList:id,name'])->latest('updated_at')->get();
        $inboxes = Shape::memberInboxes($audiences->filter->isManual()->pluck('id')->all());

        return $audiences->map(fn (Audience $a) => $this->row($a, $inboxes[$a->id] ?? []))->values();
    }

    public function row(Audience $a, array $memberInboxes = []): array
    {
        $f = Shape::decode($a, $memberInboxes);
        $count = $this->builder->cachedCount($a);
        $orig = Shape::originKey($f);
        $list = $a->emailList;
        $tipo = $f['tipo'];

        return [
            'id' => $a->id,
            'name' => (string) $a->name,
            'label' => (string) $a->name,
            'sku' => (string) $a->name,
            'tipo' => $tipo,
            'tipo_label' => Shape::TYPES[$tipo],
            'tipo_tone' => $tipo === 'manual' ? 'warn' : 'info',
            'orig' => $orig,
            'orig_label' => Shape::CH[$orig],
            'orig_tone' => Shape::CH_TONE[$orig],
            'orig_long' => Shape::originLong($f),
            'count' => $count,
            'list_id' => $list?->id,
            'list_label' => $list ? $list->name : 'Sin lista',
            'list_tone' => $list ? 'brand' : 'neu',
            'sync' => $list ? 'si' : 'no',
            // Sin fecha de última sincronización en el modelo (propuesta del diseño): «—».
            'sync_label' => '—',
            'by' => Shape::userShort($a->creator),
            'desc' => (string) ($a->description ?? ''),
            'desc_label' => $a->description ? (string) $a->description : '—',
            'status' => ! $count ? ['Vacía', 'neu'] : ($list ? ['Sincronizada', 'ok'] : ['Sin lista', 'info']),
            'created' => Shape::date($a->created_at),
            'url' => Shape::showUrl($a->id),
        ];
    }

    /** KPIs del diseño (M.kpis): clic = filtro. */
    public static function kpis(Collection $rows): array
    {
        $n = fn ($k, $v) => $rows->where($k, $v)->count();
        $k = fn ($key, $label, $value, $sub, $color, $query) => ['key' => $key, 'label' => $label, 'value' => $value, 'display' => number_format($value), 'sub' => $sub, 'color' => $color, 'query' => $query];

        return [
            $k('dinamicas', 'Dinámicas', $n('tipo', 'dinamica'), 'por reglas', null, ['tipo' => 'dinamica']),
            $k('personalizadas', 'Personalizadas', $n('tipo', 'manual'), 'miembros a mano', '#a16207', ['tipo' => 'manual']),
            $k('entrada', 'Inbox de entrada', $n('orig', 'ent'), 'WhatsApp, llamadas, formularios', '#15803d', ['orig' => 'ent']),
            $k('correo', 'Inbox de correo', $n('orig', 'cor'), 'leads por correo', '#c2410c', ['orig' => 'cor']),
            $k('clientes', 'Clientes', $n('orig', 'cli'), 'solo clientes', '#1d4ed8', ['orig' => 'cli']),
            $k('mixtas', 'Mixtas', $n('orig', 'mix'), 'varios orígenes', null, ['orig' => 'mix']),
        ];
    }

    // ── Filtros, orden y paginación ───────────────────────────────────────────

    private function filter(Collection $rows, Request $request): Collection
    {
        $q = Shape::norm((string) $request->input('q', ''));
        if ($q !== '') {
            $rows = $rows->filter(fn ($r) => str_contains(Shape::norm($r['name'] . ' ' . $r['desc'] . ' ' . $r['orig_long']), $q));
        }
        foreach (['tipo' => 'tipo', 'orig' => 'orig', 'sync' => 'sync'] as $param => $key) {
            $v = (string) $request->input($param, '');
            if ($v !== '') {
                $rows = $rows->filter(fn ($r) => $r[$key] === $v);
            }
        }

        foreach ((array) $request->input('cf', []) as $key => $expr) {
            if (! is_string($expr) || $expr === '') {
                continue;
            }
            $col = collect($this->columns())->firstWhere('key', $key);
            if (! $col) {
                continue;
            }
            if ($col['type'] === 'enum') {
                $vals = explode(',', $expr);
                $rows = $rows->filter(fn ($r) => in_array((string) $r[$key], $vals, true));
            } elseif ($col['type'] === 'int') {
                $rows = $rows->filter(fn ($r) => $this->numMatch((float) $r[$key], $expr));
            } else {
                $needle = Shape::norm($expr);
                $rows = $rows->filter(fn ($r) => str_contains(Shape::norm((string) ($r[$key] ?? '')), $needle));
            }
        }

        return $rows->values();
    }

    private function numMatch(float $v, string $expr): bool
    {
        $e = str_replace([' ', ','], '', $expr);
        if (preg_match('/^(>=|<=|>|<|=)?(-?\d+(?:\.\d+)?)$/', $e, $m)) {
            $n = (float) $m[2];

            return match ($m[1]) { '>' => $v > $n, '<' => $v < $n, '>=' => $v >= $n, '<=' => $v <= $n, default => abs($v - $n) < 0.005 };
        }
        if (preg_match('/^(-?\d+(?:\.\d+)?)-(-?\d+(?:\.\d+)?)$/', $e, $m)) {
            return $v >= (float) $m[1] && $v <= (float) $m[2];
        }

        return true;
    }

    private function sort(Collection $rows, Request $request): Collection
    {
        $col = (string) $request->input('sort_col', '');
        $dir = $request->input('sort_dir') === 'desc' ? -1 : 1;
        $keys = ['name' => 'name', 'tipo' => 'tipo_label', 'orig' => 'orig_label', 'count' => 'count', 'list_label' => 'list_label', 'by' => 'by', 'desc' => 'desc'];
        if (! isset($keys[$col])) {
            return $rows->values(); // Orden del diseño: la más reciente arriba (updated_at).
        }
        $key = $keys[$col];

        return $rows->sort(function ($a, $b) use ($key, $dir) {
            $x = $a[$key];
            $y = $b[$key];
            $c = is_string($x) ? strcmp(Shape::norm($x), Shape::norm($y)) : ($x <=> $y);

            return ($c ?: ($a['id'] <=> $b['id'])) * $dir;
        })->values();
    }

    private function perPage(Request $request): int
    {
        $v = $request->input('per_page');
        if ($v === 'all') {
            return 5000;
        }
        $n = (int) $v;

        return $n >= 1 ? min($n, 5000) : self::PER_PAGE_DEFAULT;
    }

    // ── Escrituras ────────────────────────────────────────────────────────────

    /** Guardar de la hoja: {changes:[{id, field, value}]} con field ∈ name|desc. */
    public function saveCells(Request $request): JsonResponse
    {
        $request->validate([
            'changes' => ['required', 'array', 'min:1', 'max:500'],
            'changes.*.id' => ['required', 'integer'],
            'changes.*.field' => ['required', 'string'],
        ]);

        $results = [];
        foreach ($request->input('changes') as $ch) {
            $id = (int) $ch['id'];
            $field = (string) $ch['field'];
            $value = is_scalar($ch['value'] ?? null) ? trim((string) $ch['value']) : '';
            $a = Audience::find($id);
            $error = null;
            if (! $a) {
                $error = 'La audiencia ya no existe.';
            } elseif ($field === 'name') {
                if ($value === '') {
                    $error = 'El nombre es obligatorio.';
                } elseif (mb_strlen($value) > 150) {
                    $error = 'El nombre admite hasta 150 caracteres.';
                } else {
                    $a->update(['name' => $value]);
                }
            } elseif ($field === 'desc') {
                if (mb_strlen($value) > 1000) {
                    $error = 'La descripción admite hasta 1000 caracteres.';
                } else {
                    $a->update(['description' => $value !== '' ? $value : null]);
                }
            } else {
                $error = 'Esta columna no se edita en la hoja: cámbiala en la ficha.';
            }
            $results[] = ['id' => $id, 'field' => $field, 'ok' => $error === null] + ($error ? ['error' => $error] : []);
        }
        $ok = count(array_filter($results, fn ($x) => $x['ok']));

        return response()->json(['ok' => $ok === count($results), 'saved' => $ok, 'results' => $results]);
    }

    /** Lote del diseño (M.bulk): Sincronizar con lista de correo · Recalcular conteo. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['sync', 'recount'])],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida: usa Sincronizar o Recalcular conteo.']);

        $audiences = Audience::whereIn('id', $data['ids'])->get();
        $out = [];
        foreach ($audiences as $a) {
            if ($data['action'] === 'recount') {
                Cache::forget('audiences.count.' . $a->id . '.' . $a->specHash());
                $out[] = ['id' => $a->id, 'count' => $this->builder->cachedCount($a)];
            } else {
                $out[] = ['id' => $a->id] + $this->runSync($a);
            }
        }
        $n = count($out);

        return response()->json([
            'ok' => true, 'results' => $out,
            'message' => ($data['action'] === 'recount' ? 'Conteo recalculado: ' : 'Sincronizadas: ') . $n . ' ' . ($n === 1 ? 'audiencia' : 'audiencias'),
        ]);
    }

    /** «Sincronizar» de la barra y del menú de fila: misma lógica que la pantalla clásica, en JSON. */
    public function sync(Audience $audience): JsonResponse
    {
        $r = $this->runSync($audience);

        return response()->json(['ok' => $r['ok'], 'message' => $r['message'], 'list' => $r['list'] ?? null], $r['ok'] ? 200 : 422);
    }

    /** Reusa AudienceController::syncEmailList (crea / actualiza «Audiencia: {nombre}») y toma su mensaje del flash. */
    public function runSync(Audience $a): array
    {
        $count = $this->builder->cachedCount($a);
        if (! $count) {
            return ['ok' => false, 'message' => '«' . $a->name . '» no tiene miembros: no hay nada que sincronizar'];
        }
        app(AudienceController::class)->syncEmailList($a);
        $msg = (string) session()->pull('success', 'Lista de correo sincronizada.');
        session()->forget('sync_result');
        $a->refresh()->load('emailList:id,name');

        return ['ok' => true, 'message' => $msg, 'list' => $a->emailList?->name];
    }

    /** Campañas de Email Marketing que usan la lista ligada (dato real). */
    public static function campaignsUsing(?int $listId): int
    {
        return $listId ? EmailCampaign::where('list_id', $listId)->count() : 0;
    }

    // ── Definiciones de la hoja ───────────────────────────────────────────────

    public function columns(): array
    {
        $tone = fn (array $map) => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($map), $map);
        $cols = [
            ['key' => 'name', 'label' => 'Audiencia', 'type' => 'text', 'frozen' => true, 'link' => true, 'editable' => true, 'required' => true, 'width' => 260],
            ['key' => 'tipo', 'label' => 'Tipo', 'type' => 'enum', 'width' => 180, 'labelKey' => 'tipo_label', 'options' => $tone(Shape::TYPES)],
            ['key' => 'orig', 'label' => 'Origen', 'type' => 'enum', 'width' => 150, 'labelKey' => 'orig_label', 'options' => $tone(Shape::CH)],
            ['key' => 'count', 'label' => 'Miembros', 'type' => 'int', 'width' => 100],
            ['key' => 'list_label', 'label' => 'Lista de correo vinculada', 'type' => 'text', 'width' => 280],
            ['key' => 'sync_label', 'label' => 'Última sincronización', 'type' => 'text', 'width' => 160, 'prop' => true, 'sortable' => false, 'filterable' => false],
            ['key' => 'by', 'label' => 'Creada por', 'type' => 'text', 'width' => 130],
            ['key' => 'desc', 'label' => 'Descripción', 'type' => 'text', 'width' => 320, 'visible' => false, 'editable' => true],
        ];

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true, 'prop' => false], $cols);
    }

    /** Filtros del diseño (M.filters). */
    private function filterDefs(): array
    {
        $o = fn (array $map) => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($map), $map);

        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar audiencia por nombre u origen…'],
            ['key' => 'tipo', 'label' => 'Tipo', 'all' => 'Todos los tipos', 'options' => $o(Shape::TYPES)],
            ['key' => 'orig', 'label' => 'Origen', 'all' => 'Todos los orígenes', 'options' => $o(Shape::CH)],
            ['key' => 'sync', 'label' => 'Lista de correo', 'all' => 'Con y sin lista', 'options' => $o(['si' => 'Con lista vinculada', 'no' => 'Sin lista'])],
        ];
    }
}
