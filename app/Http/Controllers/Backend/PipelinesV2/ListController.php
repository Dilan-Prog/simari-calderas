<?php

namespace App\Http\Controllers\Backend\PipelinesV2;

use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use App\Services\PipelineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Pipelines v2 — Vista general «Índice de pipelines» (VentasCRM-pipeline.dc.html, pantalla listado: hoja ALV en
 * formato «Productos»). La hoja (SAP.Grid) pide sus filas a data(): búsqueda (también por nombre de etapa),
 * Estado, Tipo de pipeline, filtros por columna, orden y paginación. Pocas filas: se filtra en memoria.
 * Columnas calculadas (Etapas, Negocios, Valor ponderado, Predeterminado, Tipo) de solo lectura (decisión D3);
 * en celda solo se editan Pipeline (nombre) y Estado. Lote: Activar / Desactivar. Menú de fila: Marcar como
 * predeterminado, Ver en Kanban, Duplicar, Aplicar plantilla.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'pipelines-v2';
    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 20;

    public function __construct(private PipelineService $service)
    {
    }

    public function index(Request $request)
    {
        $pipelines = Pipeline::with('stages')->get();
        $kpis = PipelineCatalog::kpis(PipelineCatalog::stats($pipelines));

        return view('admin.pipelines-v2.index', [
            'kpis' => $kpis,
            'gridConfig' => [
                'gridKey' => self::GRID_KEY,
                'columns' => $this->columns(),
                'perPage' => self::PER_PAGE_OPTIONS,
                ...\App\Support\SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
                'canEdit' => $this->can('edit'),
                'canCreate' => $this->can('create'),
                'canDelete' => $this->can('delete'),
                'filters' => $this->filterDefs(),
                'variants' => [
                    ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todos los pipelines', 'query' => new \stdClass()],
                    ['slug' => 'activos', 'name' => 'Solo activos', 'desc' => 'Disponibles al crear negocios', 'query' => ['est' => 'on']],
                    ['slug' => 'chats', 'name' => 'Embudos de chat', 'desc' => 'Usados en el Embudo de Venta', 'query' => ['channel' => 'whatsapp']],
                ],
                'kpis' => $kpis,
                'templates' => $this->templates(),
                'urls' => [
                    'data' => route('admin.pipelines-v2.data'),
                    'save' => route('admin.pipelines-v2.cells'),
                    'bulk' => route('admin.pipelines-v2.bulk'),
                    'layouts' => route('admin.pipelines-v2.layouts.index'),
                    'f4' => route('admin.pipelines-v2.f4', ['entity' => '__ENTITY__']),
                    'show' => PipelineCatalog::showUrl('__ID__'),
                    'edit' => PipelineCatalog::showUrl('__ID__') . '/editar',
                    'default' => PipelineCatalog::showUrl('__ID__') . '/predeterminado',
                    'duplicate' => PipelineCatalog::showUrl('__ID__') . '/duplicar',
                    'create' => route('admin.pipelines-v2.create'),
                    'classic' => route('admin.pipelines.index'),
                    'tableExport' => \Illuminate\Support\Facades\Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : url('/admin/sap/tabla/exportar'),
                ],
                'initialQuery' => array_filter($request->only(['q', 'est', 'channel']), fn ($v) => is_scalar($v) && $v !== ''),
                'initialVariant' => (string) $request->query('variante', ''),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $all = Pipeline::with('stages')->orderBy('id')->get();
        $stats = PipelineCatalog::stats($all);
        $rows = $this->rows($all, $stats);

        $rows = $this->filterFields($rows, $request);
        // Pie del diseño: «N filas de M» cuando los filtros por columna dejan menos filas que los de la vista.
        $base = $rows->count();
        $rows = $this->filterColumns($rows, $request);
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
                'base' => $base,
                'stages' => $rows->sum('stages'),
                'deals' => $rows->sum('deals'),
                'weighted' => round($rows->sum('weighted'), 2),
            ],
            'kpis' => PipelineCatalog::kpis($stats),
        ]);
    }

    /** @return Collection<int, array> */
    private function rows(Collection $pipelines, array $stats): Collection
    {
        return $pipelines->map(function (Pipeline $p) use ($stats) {
            $st = $stats[$p->id];

            return [
                'id' => $p->id,
                'name' => $p->name,
                'label' => $p->name,
                // La hoja compartida pone esta etiqueta en el pie («fila 2 de 4 (…)»).
                'sku' => $p->name,
                'channel' => $p->channel,
                'channel_label' => PipelineCatalog::channelLabel($p->channel),
                'stages' => $st['stages'],
                'deals' => $st['deals'],
                'weighted' => round($st['weighted'], 2),
                'is_default' => (bool) $p->is_default,
                'default_label' => $p->is_default ? 'Predeterminado' : '—',
                'is_active' => $p->is_active ? '1' : '0',
                'status_label' => $p->is_active ? 'Activo' : 'Inactivo',
                'stage_names' => $p->stages->pluck('name')->implode(', '),
                'url' => PipelineCatalog::showUrl($p->id),
                'kanban_url' => PipelineCatalog::kanbanUrl($p),
            ];
        })->values();
    }

    /** Filtros de la vista (M.filters): Buscar (pipeline o etapa), Estado y Tipo de pipeline. */
    private function filterFields(Collection $rows, Request $request): Collection
    {
        $q = PipelineCatalog::norm(trim((string) $request->input('q', '')));
        if ($q !== '') {
            $rows = $rows->filter(fn ($r) => str_contains(PipelineCatalog::norm($r['name'] . ' ' . $r['stage_names']), $q));
        }
        $est = (string) $request->input('est', '');
        if ($est === 'on' || $est === 'off') {
            $rows = $rows->filter(fn ($r) => $r['is_active'] === ($est === 'on' ? '1' : '0'));
        }
        $channel = (string) $request->input('channel', '');
        if (isset(PipelineCatalog::CHANNELS[$channel])) {
            $rows = $rows->filter(fn ($r) => $r['channel'] === $channel);
        }

        return $rows->values();
    }

    private function filterColumns(Collection $rows, Request $request): Collection
    {
        // Filtros por columna (cf[key]): enum = lista de valores separada por comas; texto = contiene.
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
                $rows = $rows->filter(fn ($r) => in_array((string) $r[$key], $vals, true) || (in_array('__null__', $vals, true) && ($r[$key] === null || $r[$key] === '')));
            } elseif (in_array($col['type'], ['int', 'money'], true)) {
                $rows = $rows->filter(fn ($r) => $this->numMatch((float) $r[$key], $expr));
            } else {
                $needle = PipelineCatalog::norm($expr);
                $rows = $rows->filter(fn ($r) => str_contains(PipelineCatalog::norm((string) ($r[$key] ?? '')), $needle));
            }
        }

        return $rows->values();
    }

    /** «>10», «<=5», «3» o «2-8». */
    private function numMatch(float $v, string $expr): bool
    {
        $e = str_replace([' ', '$', ','], '', $expr);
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
        $keys = ['name', 'channel', 'stages', 'deals', 'weighted', 'is_default', 'default_label', 'is_active'];
        if (! in_array($col, $keys, true)) {
            // Orden del diseño: predeterminados primero, luego activos, luego por nombre.
            return $rows->sort(fn ($a, $b) => [$b['is_default'], $b['is_active'], PipelineCatalog::norm($a['name'])] <=> [$a['is_default'], $a['is_active'], PipelineCatalog::norm($b['name'])])->values();
        }
        $key = $col === 'channel' ? 'channel_label' : ($col === 'default_label' ? 'is_default' : $col);

        return $rows->sort(function ($a, $b) use ($key, $dir) {
            $x = $a[$key];
            $y = $b[$key];
            $c = is_string($x) && ! is_numeric($x) ? strcmp(PipelineCatalog::norm($x), PipelineCatalog::norm($y)) : ($x <=> $y);

            return ($c ?: ($a['id'] <=> $b['id'])) * $dir;
        })->values();
    }

    /**
     * Guardar de la hoja: {changes:[{id, field, value}]} con field ∈ name|is_active (las calculadas no se editan).
     * Responde 200 con {results:[{id, field, ok, error?}]} como Productos y Clientes.
     */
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
            $value = $ch['value'] ?? null;
            $p = Pipeline::find($id);
            if (! $p) {
                $results[] = ['id' => $id, 'field' => $field, 'ok' => false, 'error' => 'El pipeline ya no existe.'];
                continue;
            }
            $error = null;
            if ($field === 'name') {
                $name = is_scalar($value) ? trim((string) $value) : '';
                if ($name === '') {
                    $error = 'El nombre es obligatorio.';
                } elseif (mb_strlen($name) > 150) {
                    $error = 'El nombre admite hasta 150 caracteres.';
                } elseif (PipelineCatalog::nameTaken($name, $p->id)) {
                    $error = 'Ya existe un pipeline con ese nombre.';
                } else {
                    $this->service->updatePipeline($p, ['name' => $name]);
                }
            } elseif ($field === 'is_active') {
                $on = in_array((string) $value, ['1', 'true', 'on'], true);
                if (! in_array((string) $value, ['0', '1', 'true', 'false', 'on', 'off'], true)) {
                    $error = 'Elige Activo o Inactivo.';
                } else {
                    $this->service->updatePipeline($p, ['is_active' => $on]);
                }
            } else {
                $error = 'Esta columna se calcula: no se edita en la hoja.';
            }
            $results[] = ['id' => $id, 'field' => $field, 'ok' => $error === null] + ($error ? ['error' => $error] : []);
        }
        $ok = count(array_filter($results, fn ($r) => $r['ok']));

        return response()->json(['ok' => $ok === count($results), 'saved' => $ok, 'results' => $results]);
    }

    /** Acciones en lote del diseño: Activar / Desactivar ({action, ids[]}). Eliminar va por el diálogo. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida: usa Activar o Desactivar.']);

        $on = $data['action'] === 'activate';
        $n = 0;
        foreach (Pipeline::whereIn('id', $data['ids'])->get() as $p) {
            if ((bool) $p->is_active !== $on) {
                $this->service->updatePipeline($p, ['is_active' => $on]);
            }
            $n++;
        }

        return response()->json([
            'ok' => true, 'updated' => $n, 'is_active' => $on,
            'message' => ($on ? 'Activar' : 'Desactivar') . ': ' . $n . ' ' . ($n === 1 ? 'pipeline' : 'pipelines'),
        ]);
    }

    /** «Marcar como predeterminado»: PipelineService deja uno solo por tipo (canal). */
    public function setDefault(Pipeline $pipeline): JsonResponse
    {
        $this->service->updatePipeline($pipeline, ['is_default' => true]);

        return response()->json([
            'ok' => true, 'id' => $pipeline->id,
            'message' => '«' . $pipeline->name . '» es ahora el pipeline predeterminado de ' . PipelineCatalog::channelLabel($pipeline->channel),
        ]);
    }

    /** «Duplicar»: copia etapas (probabilidad, WIP, cierre y campos obligatorios); la copia nace inactiva y no predeterminada. */
    public function duplicate(Pipeline $pipeline): JsonResponse
    {
        $clone = $this->service->duplicatePipeline($pipeline);
        if (PipelineCatalog::nameTaken($clone->name, $clone->id)) {
            $base = $pipeline->name . ' (copia';
            $i = 2;
            while (PipelineCatalog::nameTaken($base . ' ' . $i . ')', $clone->id)) {
                $i++;
            }
            $this->service->updatePipeline($clone, ['name' => $base . ' ' . $i . ')']);
        }

        return response()->json([
            'ok' => true, 'id' => $clone->id, 'name' => $clone->name,
            'url' => PipelineCatalog::showUrl($clone->id) . '/editar',
            'message' => 'Se duplicó «' . $pipeline->name . '» como «' . $clone->name . '» (inactivo)',
        ]);
    }

    public function columns(): array
    {
        // Orden y encabezados de M.cols del diseño (shCap). Una sola columna de estado.
        $cols = [
            ['key' => 'name', 'label' => 'Pipeline', 'type' => 'text', 'frozen' => true, 'link' => true, 'editable' => true, 'required' => true, 'width' => 240],
            ['key' => 'channel', 'label' => 'Tipo', 'type' => 'enum', 'width' => 104, 'labelKey' => 'channel_label',
                'options' => [['value' => 'deals', 'label' => 'Negocios', 'tone' => 'info'], ['value' => 'whatsapp', 'label' => 'Chats', 'tone' => 'ok']]],
            ['key' => 'stages', 'label' => 'Etapas', 'type' => 'int', 'width' => 78, 'sum' => true],
            ['key' => 'deals', 'label' => 'Negocios', 'type' => 'int', 'width' => 90, 'sum' => true],
            ['key' => 'weighted', 'label' => 'Valor ponderado', 'type' => 'money', 'width' => 140, 'sum' => true],
            ['key' => 'default_label', 'label' => 'Predeterminado', 'type' => 'text', 'width' => 130],
            ['key' => 'is_active', 'label' => 'Estado', 'type' => 'enum', 'editable' => true, 'width' => 96, 'labelKey' => 'status_label',
                'options' => [['value' => '1', 'label' => 'Activo', 'tone' => 'ok'], ['value' => '0', 'label' => 'Inactivo', 'tone' => 'neu']]],
        ];

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    /** Filtros del diseño (M.filters): Buscar (pipeline o etapa), Estado y Tipo de pipeline. */
    private function filterDefs(): array
    {
        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar pipeline o etapa…'],
            ['key' => 'est', 'label' => 'Estado', 'all' => 'Activos e inactivos', 'options' => [['value' => 'on', 'label' => 'Solo activos'], ['value' => 'off', 'label' => 'Solo inactivos']]],
            ['key' => 'channel', 'label' => 'Tipo de pipeline', 'all' => 'Negocios y chats', 'options' => [['value' => 'deals', 'label' => 'Negocios'], ['value' => 'whatsapp', 'label' => 'Chats']]],
        ];
    }

    private function templates(): array
    {
        $out = [];
        foreach (PipelineCatalog::TEMPLATES as $key => $t) {
            $out[] = ['key' => $key, 'name' => $t['name'], 'channel' => $t['channel'], 'desc' => $t['desc'], 'stages' => array_map(fn ($s) => $s[0], $t['stages'])];
        }

        return $out;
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

    private function can(string $action): bool
    {
        $u = auth()->user();

        return $u && $u->hasPermission('pipeline', $action);
    }
}
