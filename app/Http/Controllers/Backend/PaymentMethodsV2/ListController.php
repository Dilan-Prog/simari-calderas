<?php

namespace App\Http\Controllers\Backend\PaymentMethodsV2;

use App\Http\Controllers\Backend\WarehousesV2\ListController as WarehousesList;
use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Support\SapGridPrefs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Métodos de Pago v2 — Vista general (Ecommerce-payment-methods.dc.html, pantalla listado). Pocas filas: se filtra en
 * memoria. En celda se editan Orden y Estado; lo demás depende del tipo y va en la ficha.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'payment-methods-v2';
    private const PER_PAGE_DEFAULT = 20;

    public function index(Request $request)
    {
        $can = fn (string $a) => $request->user()->hasPermission('payment-methods', $a);
        $types = self::options(PaymentMethodsData::TYPES);

        return view('admin.payment-methods-v2.index', ['gridConfig' => [
            'gridKey' => self::GRID_KEY,
            'columns' => $this->columns(),
            'perPage' => WarehousesList::PER_PAGE_OPTIONS,
            ...SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
            'canEdit' => $can('edit'), 'canCreate' => $can('create'), 'canDelete' => $can('delete'),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por nombre o detalle…'],
                ['key' => 'type', 'label' => 'Tipo', 'all' => 'Todos los tipos', 'options' => $types],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos', 'options' => [['value' => 'on', 'label' => 'Activos'], ['value' => 'off', 'label' => 'Inactivos']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Todos', 'desc' => 'Ordenados como se ofrecen al cliente', 'query' => new \stdClass()],
                ['slug' => 'activos', 'name' => 'Activos', 'desc' => 'Los que se ofrecen hoy', 'query' => ['est' => 'on']],
                ['slug' => 'pasarelas', 'name' => 'Pasarelas', 'desc' => 'Cobro con tarjeta en línea', 'query' => ['type' => 'pasarela']],
            ],
            'urls' => [
                'data' => route('admin.payment-methods-v2.data'), 'save' => route('admin.payment-methods-v2.cells'), 'bulk' => route('admin.payment-methods-v2.bulk'),
                'layouts' => route('admin.payment-methods-v2.layouts.index'),
                'show' => PaymentMethodsData::showUrl('__ID__'), 'edit' => PaymentMethodsData::showUrl('__ID__') . '/editar', 'create' => route('admin.payment-methods-v2.create'),
                'classic' => route('admin.payment-methods.index'), 'tableExport' => route('admin.sap.table-export'),
            ],
            'initialQuery' => array_filter($request->only(['q', 'type', 'est']), fn ($v) => is_scalar($v) && $v !== ''),
            'initialVariant' => (string) $request->query('variante', ''),
        ]]);
    }

    public function data(Request $request): JsonResponse
    {
        $rows = $this->filterFields(PaymentMethodsData::rows(), $request);
        $base = $rows->count();
        $rows = $this->sort($this->filterColumns($rows, $request), $request);

        $total = $rows->count();
        $perPage = $request->input('per_page') === 'all' ? 5000 : min(max((int) $request->input('per_page'), 0) ?: self::PER_PAGE_DEFAULT, 5000);
        $last = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->input('page', 1)), $last);

        return response()->json([
            'rows' => $rows->slice(($page - 1) * $perPage, $perPage)->values(),
            'total' => $total, 'page' => $page, 'per_page' => $perPage, 'last_page' => $last,
            'totals' => [
                'count' => $total, 'base' => $base, 'uses' => $rows->sum('uses'),
                'active' => $rows->where('is_active', '1')->count(), 'shop' => $rows->whereIn('shop', ['si', 'sin-cobro'])->count(),
            ],
        ]);
    }

    private function filterFields(Collection $rows, Request $request): Collection
    {
        $q = PaymentMethodsData::norm(trim((string) $request->input('q')));
        $type = (string) $request->input('type');
        $est = (string) $request->input('est');

        return $rows->filter(fn ($r) => ($q === '' || str_contains(PaymentMethodsData::norm($r['name'] . ' ' . $r['type_label'] . ' ' . $r['detail']), $q))
            && ($type === '' || $r['type'] === $type)
            && (! in_array($est, ['on', 'off'], true) || $r['is_active'] === ($est === 'on' ? '1' : '0')))->values();
    }

    private function filterColumns(Collection $rows, Request $request): Collection
    {
        $cols = collect($this->columns())->keyBy('key');
        foreach ((array) $request->input('cf', []) as $key => $expr) {
            if (! is_string($expr) || $expr === '' || ! isset($cols[$key])) {
                continue;
            }
            $rows = $rows->filter(match ($cols[$key]['type']) {
                'enum' => fn ($r) => in_array((string) $r[$key], explode(',', $expr), true),
                'int' => fn ($r) => WarehousesList::numMatch((float) $r[$key], $expr),
                default => fn ($r) => str_contains(PaymentMethodsData::norm((string) $r[$key]), PaymentMethodsData::norm($expr)),
            });
        }

        return $rows->values();
    }

    private function sort(Collection $rows, Request $request): Collection
    {
        $col = collect($this->columns())->firstWhere('key', (string) $request->input('sort_col'));
        if (! $col) {
            return $rows;
        }
        $key = $col['labelKey'] ?? $col['key'];

        return $rows->sortBy(fn ($r) => is_string($r[$key]) ? PaymentMethodsData::norm($r[$key]) : $r[$key], SORT_REGULAR, $request->input('sort_dir') === 'desc')->values();
    }

    /** Guardar de la hoja: {changes:[{id, field, value}]} con field ∈ sort_order|is_active. */
    public function saveCells(Request $request): JsonResponse
    {
        $request->validate([
            'changes' => ['required', 'array', 'min:1', 'max:500'],
            'changes.*.id' => ['required', 'integer'], 'changes.*.field' => ['required', 'string'],
        ]);
        $results = [];
        foreach ($request->input('changes') as $ch) {
            $value = is_scalar($ch['value'] ?? null) ? trim((string) $ch['value']) : '';
            $m = PaymentMethod::find((int) $ch['id']);
            $error = match (true) {
                ! $m => 'El método ya no existe.',
                $ch['field'] === 'sort_order' => ctype_digit($value) && (int) $value <= 9999 ? null : 'El orden debe ser un número entero de 0 a 9999.',
                $ch['field'] === 'is_active' => in_array($value, ['0', '1'], true) ? null : 'Elige Activo o Inactivo.',
                default => 'Esta columna se cambia en la ficha.',
            };
            if (! $error) {
                $m->update([$ch['field'] => (int) $value]);
            }
            $results[] = ['id' => (int) $ch['id'], 'field' => $ch['field'], 'ok' => ! $error] + ($error ? ['error' => $error] : []);
        }
        $ok = count(array_filter($results, fn ($r) => $r['ok']));

        return response()->json(['ok' => $ok === count($results), 'saved' => $ok, 'results' => $results]);
    }

    /** Lote: Activar / Desactivar ({action, ids[]}). */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer'],
        ]);
        $on = $data['action'] === 'activate';
        $methods = PaymentMethod::whereIn('id', $data['ids'])->get();
        $methods->each(fn (PaymentMethod $m) => $m->update(['is_active' => $on]));

        return response()->json(['ok' => true, 'updated' => $methods->count(), 'is_active' => $on]);
    }

    private static function options(array $map): array
    {
        return array_map(fn ($v, $l) => ['value' => (string) $v, 'label' => $l], array_keys($map), $map);
    }

    private function columns(): array
    {
        $cols = [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 210],
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'enum', 'width' => 180, 'labelKey' => 'type_label', 'options' => self::options(PaymentMethodsData::TYPES)],
            ['key' => 'detail', 'label' => 'Detalle', 'type' => 'text', 'width' => 330],
            ['key' => 'shop', 'label' => 'En la tienda', 'type' => 'enum', 'width' => 150, 'labelKey' => 'shop_label', 'options' => [
                ['value' => 'si', 'label' => 'Se muestra', 'tone' => 'ok'], ['value' => 'claves', 'label' => 'Faltan claves', 'tone' => 'warn'],
                ['value' => 'sin-cobro', 'label' => 'Sin cobro en línea', 'tone' => 'warn'], ['value' => 'no', 'label' => 'No se muestra', 'tone' => 'neu'],
            ]],
            ['key' => 'is_active', 'label' => 'Estado', 'type' => 'enum', 'editable' => true, 'width' => 100, 'labelKey' => 'status_label',
                'options' => [['value' => '1', 'label' => 'Activo', 'tone' => 'ok'], ['value' => '0', 'label' => 'Inactivo', 'tone' => 'neu']]],
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'int', 'editable' => true, 'width' => 80],
            ['key' => 'channels', 'label' => 'Canales', 'type' => 'text', 'width' => 230],
            ['key' => 'uses', 'label' => 'Usos', 'type' => 'int', 'width' => 80, 'sum' => true, 'visible' => false],
        ];

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }
}
