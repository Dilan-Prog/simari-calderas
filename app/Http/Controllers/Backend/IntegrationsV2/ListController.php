<?php

namespace App\Http\Controllers\Backend\IntegrationsV2;

use App\Http\Controllers\Controller;
use App\Support\SapGridPrefs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Integraciones v2 — Vista general (Ecommerce-integrations.dc.html): hoja ALV de solo lectura con las integraciones
 * del sistema y su estado. Son una lista fija: no se crean ni se eliminan. Permiso: «settings», como la clásica.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'integrations-v2';

    public function index(Request $request)
    {
        return view('admin.integrations-v2.index', ['gridConfig' => [
            'gridKey' => self::GRID_KEY,
            'columns' => $this->columns(),
            'perPage' => [10, 20, 50],
            ...SapGridPrefs::perPageConfig(self::GRID_KEY, 20),
            'canEdit' => false,
            'canConfigure' => (bool) auth()->user()?->hasPermission('settings', 'edit'),
            'filters' => $this->filterDefs(),
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las integraciones del sistema', 'query' => new \stdClass()],
                ['slug' => 'incompletas', 'name' => 'Incompletas', 'desc' => 'Les falta alguna clave', 'query' => ['est' => 'warn']],
                ['slug' => 'errores', 'name' => 'Con errores', 'desc' => 'Dejaron de funcionar', 'query' => ['est' => 'bad']],
            ],
            'urls' => [
                'data' => route('admin.integrations-v2.data'),
                'layouts' => route('admin.integrations-v2.layouts.index'),
                'classic' => route('admin.integrations.index'),
                'tableExport' => route('admin.sap.table-export'),
            ],
            'initialQuery' => array_filter($request->only(['q', 'grupo', 'est']), fn ($v) => is_string($v) && $v !== ''),
            'initialVariant' => (string) $request->query('variante', ''),
        ]]);
    }

    public function data(Request $request): JsonResponse
    {
        $rows = $this->filterFields(IntegrationsCatalog::rows(), $request);
        $base = $rows->count();
        $rows = $this->sort($this->filterColumns($rows, $request), $request);

        $total = $rows->count();
        $perPage = $request->input('per_page') === 'all' ? 5000 : min(5000, max(1, (int) $request->input('per_page', 20) ?: 20));
        $last = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->input('page', 1)), $last);

        return response()->json([
            'rows' => $rows->slice(($page - 1) * $perPage, $perPage)->values(),
            'total' => $total, 'page' => $page, 'per_page' => $perPage, 'last_page' => $last,
            'totals' => ['count' => $total, 'base' => $base, 'connected' => $rows->where('status', 'ok')->count(),
                'attention' => $rows->whereIn('status', ['warn', 'bad'])->count()],
        ]);
    }

    private function filterFields(Collection $rows, Request $request): Collection
    {
        $q = IntegrationsCatalog::norm(trim((string) $request->input('q', '')));
        $group = (string) $request->input('grupo', '');
        $est = (string) $request->input('est', '');

        return $rows
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(IntegrationsCatalog::norm(implode(' ', [$r['name'], $r['group'], $r['purpose'], $r['detail']])), $q)))
            ->when($group !== '', fn ($c) => $c->where('group', $group))
            ->when($est !== '', fn ($c) => $c->where('status', $est))
            ->values();
    }

    private function filterColumns(Collection $rows, Request $request): Collection
    {
        $cols = collect($this->columns())->keyBy('key');
        foreach ((array) $request->input('cf', []) as $key => $expr) {
            if (! is_string($expr) || $expr === '' || ! $cols->has($key)) {
                continue;
            }
            $rows = $cols[$key]['type'] === 'enum'
                ? $rows->filter(fn ($r) => in_array((string) $r[$key], explode(',', $expr), true))
                : $rows->filter(fn ($r) => str_contains(IntegrationsCatalog::norm((string) $r[$key]), IntegrationsCatalog::norm($expr)));
        }

        return $rows->values();
    }

    private function sort(Collection $rows, Request $request): Collection
    {
        $col = (string) $request->input('sort_col', '');
        if (! collect($this->columns())->contains('key', $col)) {
            return $rows;
        }
        $key = $col === 'last_change' ? 'last_ts' : ($col === 'status' ? 'status_label' : $col);
        $value = fn ($r) => is_string($r[$key]) ? IntegrationsCatalog::norm($r[$key]) : $r[$key];

        return $rows->sortBy($value, SORT_REGULAR, $request->input('sort_dir') === 'desc')->values();
    }

    public function columns(): array
    {
        $status = collect(IntegrationsCatalog::STATUS)->map(fn ($s, $k) => ['value' => $k, 'label' => $s[0], 'tone' => $s[1]])->values()->all();
        $groups = collect(IntegrationsCatalog::ITEMS)->pluck(2)->unique()->map(fn ($g) => ['value' => $g, 'label' => $g])->values()->all();

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], [
            ['key' => 'name', 'label' => 'Integración', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 190],
            ['key' => 'group', 'label' => 'Grupo', 'type' => 'enum', 'width' => 110, 'options' => $groups],
            ['key' => 'purpose', 'label' => 'Para qué sirve', 'type' => 'text', 'width' => 380],
            ['key' => 'detail', 'label' => 'Detalle', 'type' => 'text', 'width' => 270],
            ['key' => 'status', 'label' => 'Estado', 'type' => 'enum', 'width' => 130, 'labelKey' => 'status_label', 'options' => $status],
            ['key' => 'last_change', 'label' => 'Último cambio', 'type' => 'text', 'width' => 230],
        ]);
    }

    private function filterDefs(): array
    {
        return [
            ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar integración…'],
            ['key' => 'grupo', 'label' => 'Grupo', 'all' => 'Todos los grupos', 'options' => collect(IntegrationsCatalog::ITEMS)->pluck(2)->unique()->map(fn ($g) => ['value' => $g, 'label' => $g])->values()->all()],
            ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos', 'options' => collect(IntegrationsCatalog::STATUS)->map(fn ($s, $k) => ['value' => $k, 'label' => $s[0]])->values()->all()],
        ];
    }
}
