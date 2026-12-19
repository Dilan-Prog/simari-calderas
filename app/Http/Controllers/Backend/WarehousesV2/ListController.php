<?php

namespace App\Http\Controllers\Backend\WarehousesV2;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

/**
 * Almacenes v2 — Vista general (Logistica-inventory--warehouses.dc.html, pantalla listado: hoja ALV igual que
 * Pipelines v2). Pocas filas: se filtra en memoria. Columnas del diseño: Clave, Nombre, Ubicación, Movimientos,
 * Estado y Ubicaciones (oculta). Filtros Buscar / Estado / Uso; variantes Estándar, Activos, Sin movimientos.
 * En celda se editan Nombre, Ubicación y Estado (mismas reglas que InventoryController::warehousesUpdate).
 * Lote: Activar / Desactivar. Permisos: los del módulo clásico «inventory».
 */
class ListController extends Controller
{
    public const GRID_KEY = 'warehouses-v2';
    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 20;

    public function index(Request $request)
    {
        return view('admin.warehouses-v2.index', [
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
                    ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todos los almacenes', 'query' => new \stdClass()],
                    ['slug' => 'activos', 'name' => 'Activos', 'desc' => 'Se pueden elegir en movimientos y traspasos', 'query' => ['est' => 'on']],
                    ['slug' => 'sin-uso', 'name' => 'Sin movimientos', 'desc' => 'Se pueden eliminar', 'query' => ['uso' => 'sin']],
                ],
                'urls' => [
                    'data' => route('admin.warehouses-v2.data'),
                    'save' => route('admin.warehouses-v2.cells'),
                    'bulk' => route('admin.warehouses-v2.bulk'),
                    'layouts' => route('admin.warehouses-v2.layouts.index'),
                    'show' => WarehouseCatalog::showUrl('__ID__'),
                    'edit' => WarehouseCatalog::showUrl('__ID__') . '/editar',
                    'create' => route('admin.warehouses-v2.create'),
                    'classic' => route('admin.inventory.warehouses.index'),
                    'tableExport' => Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : url('/admin/sap/tabla/exportar'),
                ],
                'initialQuery' => array_filter($request->only(['q', 'est', 'uso']), fn ($v) => is_scalar($v) && $v !== ''),
                'initialVariant' => (string) $request->query('variante', ''),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $all = Warehouse::orderBy('id')->get();
        $rows = WarehouseCatalog::rows($all, WarehouseCatalog::stats());

        $rows = $this->filterFields($rows, $request);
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
                'movements' => $rows->sum('movements'),
                'locations' => $rows->sum('locations'),
                'active' => $rows->where('is_active', '1')->count(),
            ],
        ]);
    }

    /** Filtros del diseño: Buscar (nombre o ubicación, también la clave), Estado y Uso. */
    private function filterFields(Collection $rows, Request $request): Collection
    {
        $q = WarehouseCatalog::norm(trim((string) $request->input('q', '')));
        if ($q !== '') {
            $rows = $rows->filter(fn ($r) => str_contains(WarehouseCatalog::norm($r['code'] . ' ' . $r['name'] . ' ' . $r['location']), $q));
        }
        $est = (string) $request->input('est', '');
        if ($est === 'on' || $est === 'off') {
            $rows = $rows->filter(fn ($r) => $r['is_active'] === ($est === 'on' ? '1' : '0'));
        }
        $uso = (string) $request->input('uso', '');
        if ($uso === 'con' || $uso === 'sin') {
            $rows = $rows->filter(fn ($r) => ($r['movements'] > 0) === ($uso === 'con'));
        }

        return $rows->values();
    }

    private function filterColumns(Collection $rows, Request $request): Collection
    {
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
            } elseif ($col['type'] === 'int') {
                $rows = $rows->filter(fn ($r) => self::numMatch((float) $r[$key], $expr));
            } else {
                $needle = WarehouseCatalog::norm($expr);
                $rows = $rows->filter(fn ($r) => str_contains(WarehouseCatalog::norm((string) ($r[$key] ?? '')), $needle));
            }
        }

        return $rows->values();
    }

    /** «>10», «<=5», «3» o «2-8». */
    public static function numMatch(float $v, string $expr): bool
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
        $keys = ['code', 'name', 'location', 'movements', 'is_active', 'locations'];
        if (! in_array($col, $keys, true)) {
            return $rows->sortBy('id')->values();
        }
        $key = $col === 'code' ? 'id' : $col;

        return $rows->sort(function ($a, $b) use ($key, $dir) {
            $x = $a[$key];
            $y = $b[$key];
            $c = is_string($x) && ! is_numeric($x) ? strcmp(WarehouseCatalog::norm($x), WarehouseCatalog::norm($y)) : ($x <=> $y);

            return ($c ?: ($a['id'] <=> $b['id'])) * $dir;
        })->values();
    }

    /**
     * Guardar de la hoja: {changes:[{id, field, value}]} con field ∈ name|location|is_active.
     * Responde {results:[{id, field, ok, error?}]} como Pipelines.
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
            $w = Warehouse::find($id);
            if (! $w) {
                $results[] = ['id' => $id, 'field' => $field, 'ok' => false, 'error' => 'El almacén ya no existe.'];
                continue;
            }
            $error = null;
            if ($field === 'name') {
                $name = is_scalar($value) ? trim((string) $value) : '';
                if ($name === '') {
                    $error = 'El nombre es obligatorio.';
                } elseif (mb_strlen($name) > 100) {
                    $error = 'El nombre admite máximo 100 caracteres.';
                } elseif (WarehouseCatalog::nameTaken($name, $w->id)) {
                    $error = 'Ya existe un almacén llamado «' . $name . '».';
                } else {
                    $w->name = $name;
                    $w->save();
                }
            } elseif ($field === 'location') {
                $loc = is_scalar($value) ? trim((string) $value) : '';
                if (mb_strlen($loc) > 255) {
                    $error = 'La ubicación admite máximo 255 caracteres.';
                } else {
                    $w->location = $loc !== '' ? $loc : null;
                    $w->save();
                }
            } elseif ($field === 'is_active') {
                if (! in_array((string) $value, ['0', '1', 'true', 'false', 'on', 'off'], true)) {
                    $error = 'Elige Activo o Inactivo.';
                } else {
                    $w->is_active = in_array((string) $value, ['1', 'true', 'on'], true);
                    $w->save();
                }
            } else {
                $error = 'Esta columna se calcula: no se edita en la hoja.';
            }
            $results[] = ['id' => $id, 'field' => $field, 'ok' => $error === null] + ($error ? ['error' => $error] : []);
        }
        $ok = count(array_filter($results, fn ($r) => $r['ok']));

        return response()->json(['ok' => $ok === count($results), 'saved' => $ok, 'results' => $results]);
    }

    /** Lote del diseño: Activar / Desactivar ({action, ids[]}). */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida: usa Activar o Desactivar.']);

        $on = $data['action'] === 'activate';
        $n = 0;
        foreach (Warehouse::whereIn('id', $data['ids'])->get() as $w) {
            if ((bool) $w->is_active !== $on) {
                $w->is_active = $on;
                $w->save();
            }
            $n++;
        }

        return response()->json([
            'ok' => true, 'updated' => $n, 'is_active' => $on,
            'message' => ($on ? 'Activar' : 'Desactivar') . ': ' . $n . ' ' . ($n === 1 ? 'almacén' : 'almacenes'),
        ]);
    }

    public function columns(): array
    {
        $cols = [
            ['key' => 'code', 'label' => 'Clave', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 80],
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'editable' => true, 'required' => true, 'width' => 240],
            ['key' => 'location', 'label' => 'Ubicación', 'type' => 'text', 'editable' => true, 'width' => 300],
            ['key' => 'movements', 'label' => 'Movimientos', 'type' => 'int', 'width' => 120, 'sum' => true],
            ['key' => 'is_active', 'label' => 'Estado', 'type' => 'enum', 'editable' => true, 'width' => 100, 'labelKey' => 'status_label',
                'options' => [['value' => '1', 'label' => 'Activo', 'tone' => 'ok'], ['value' => '0', 'label' => 'Inactivo', 'tone' => 'neu']]],
            ['key' => 'locations', 'label' => 'Ubicaciones', 'type' => 'int', 'width' => 110, 'visible' => false],
        ];

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    private function filterDefs(): array
    {
        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por nombre o ubicación…'],
            ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos', 'options' => [['value' => 'on', 'label' => 'Activos'], ['value' => 'off', 'label' => 'Inactivos']]],
            ['key' => 'uso', 'label' => 'Uso', 'all' => 'Cualquiera', 'options' => [['value' => 'con', 'label' => 'Con movimientos'], ['value' => 'sin', 'label' => 'Sin movimientos']]],
        ];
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

        return $u && $u->hasPermission('inventory', $action);
    }
}
