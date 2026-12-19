<?php

namespace App\Http\Controllers\Backend\InventoryV2;

use App\Http\Controllers\Backend\WarehousesV2\ListController as WarehousesList;
use App\Http\Controllers\Backend\WarehousesV2\WarehouseCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Inventario v2 — Vista general (Logistica-inventory.dc.html, pantalla listado; motor de hoja ALV de Pipelines v2).
 * Una fila por producto × almacén (warehouse_product_stock). Columnas del diseño: SKU, Descripción, Inventario
 * (clave del almacén), Libre utilización, Calidad, Bloqueado, columna en blanco, Fecha y Notas (ocultas: último
 * movimiento); además Stock y Reservado (ocultas) para cuadrar Libre. Filtros Producto / Inventario / Tipo /
 * Tipo de referencia / Fecha; variantes Estándar, Entradas, Salidas, Ajustes y la del almacén 01.
 * La hoja es de consulta: el stock cambia con movimientos, documentos de inventario o la edición masiva.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'inventory-v2';
    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 20;
    public const QKEYS = ['q', 'wh', 'type', 'ref', 'per'];

    public function index(Request $request)
    {
        $first = \Illuminate\Support\Facades\DB::table('warehouses')->orderBy('id')->first(['id', 'name']);
        $variants = [
            ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las existencias', 'query' => new \stdClass()],
            ['slug' => 'entradas', 'name' => 'Entradas', 'desc' => 'Con recepciones y producto terminado', 'query' => ['type' => 'entrada']],
            ['slug' => 'salidas', 'name' => 'Salidas', 'desc' => 'Con surtidos y consumos', 'query' => ['type' => 'salida']],
            ['slug' => 'ajustes', 'name' => 'Ajustes', 'desc' => 'Con ajustes manuales y por conteo físico', 'query' => ['type' => 'ajuste']],
        ];
        if ($first) {
            $label = InventoryCatalog::code($first->id) . ' · ' . $first->name;
            $variants[] = ['slug' => 'principal', 'name' => $label, 'desc' => 'Solo ' . $label, 'query' => ['wh' => (string) $first->id]];
        }

        return view('admin.inventory-v2.index', [
            'gridConfig' => [
                'gridKey' => self::GRID_KEY,
                'columns' => $this->columns(),
                'perPage' => self::PER_PAGE_OPTIONS,
                ...\App\Support\SapGridPrefs::perPageConfig(self::GRID_KEY, self::PER_PAGE_DEFAULT),
                'canEdit' => $this->can('edit'),
                'canCreate' => $this->can('create'),
                'canDelete' => false,
                'filters' => $this->filterDefs(),
                'variants' => $variants,
                'urls' => [
                    'data' => route('admin.inventory-v2.data'),
                    'layouts' => route('admin.inventory-v2.layouts.index'),
                    'show' => rtrim(route('admin.inventory-v2.index'), '/') . '/__ID__',
                    'create' => route('admin.inventory.docs.create'),
                    'bulkEdit' => route('admin.inventory.bulk-edit'),
                    'classic' => route('admin.inventory.index'),
                    'export' => route('admin.inventory-v2.export'),
                    'exportColumns' => route('admin.inventory-v2.export.columns'),
                    'tableExport' => Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : url('/admin/sap/tabla/exportar'),
                ],
                'initialQuery' => array_filter($request->only(self::QKEYS), fn ($v) => is_scalar($v) && $v !== ''),
                'initialVariant' => (string) $request->query('variante', ''),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $rows = self::rows($request->only(self::QKEYS));
        $base = $rows->count();
        $rows = $this->filterColumns($rows, $request);
        $rows = $this->sort($rows, $request);

        $total = $rows->count();
        $perPage = $this->perPage($request);
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);
        $pageRows = $rows->slice(($page - 1) * $perPage, $perPage)->values()
            ->map(fn ($r) => $r + ['links' => InventoryCatalog::rowLinks($r)]);

        return response()->json([
            'rows' => $pageRows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'totals' => [
                'count' => $total,
                'base' => $base,
                'stock' => $rows->sum('stock'),
                'reserved' => $rows->sum('reserved'),
                'free' => $rows->sum('free'),
                'products' => $rows->pluck('product_id')->unique()->count(),
            ],
        ]);
    }

    /** Filas filtradas por los campos del diseño (sin filtros por columna ni orden). */
    public static function rows(array $f): Collection
    {
        return InventoryCatalog::stockQuery($f)->orderBy('p.name')->orderBy('s.warehouse_id')->get()
            ->map(fn ($r) => InventoryCatalog::row($r));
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
            if ($col['type'] === 'int') {
                $rows = $rows->filter(fn ($r) => WarehousesList::numMatch((float) $r[$key], $expr));
            } else {
                $needle = WarehouseCatalog::norm($expr);
                $rows = $rows->filter(fn ($r) => str_contains(WarehouseCatalog::norm((string) ($r[$key] ?? '')), $needle));
            }
        }

        return $rows->values();
    }

    private function sort(Collection $rows, Request $request): Collection
    {
        $col = (string) $request->input('sort_col', '');
        $dir = $request->input('sort_dir') === 'desc' ? -1 : 1;
        $keys = ['sku', 'product', 'wh_code', 'free', 'quality', 'blocked', 'last_at', 'notes', 'stock', 'reserved'];
        if (! in_array($col, $keys, true)) {
            return $rows;
        }
        $key = $col === 'last_at' ? 'last_at_raw' : $col;

        return $rows->sort(function ($a, $b) use ($key, $dir) {
            $x = $a[$key];
            $y = $b[$key];
            $c = (is_string($x) || is_string($y)) && ! (is_numeric($x) && is_numeric($y))
                ? strcmp(WarehouseCatalog::norm((string) $x), WarehouseCatalog::norm((string) $y)) : ($x <=> $y);

            return ($c ?: ($a['id'] <=> $b['id'])) * $dir;
        })->values();
    }

    public function columns(): array
    {
        $cols = [
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 140],
            ['key' => 'product', 'label' => 'Descripción', 'type' => 'text', 'width' => 320],
            ['key' => 'wh_code', 'label' => 'Inventario', 'type' => 'text', 'width' => 100],
            ['key' => 'free', 'label' => 'Libre utilización', 'type' => 'int', 'width' => 140, 'sum' => true],
            ['key' => 'quality', 'label' => 'Calidad', 'type' => 'int', 'width' => 100],
            ['key' => 'blocked', 'label' => 'Bloqueado', 'type' => 'int', 'width' => 110],
            ['key' => 'blank', 'label' => '', 'type' => 'text', 'width' => 60, 'sortable' => false, 'filterable' => false],
            ['key' => 'last_at', 'label' => 'Fecha', 'type' => 'text', 'width' => 150, 'visible' => false],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'text', 'width' => 260, 'visible' => false],
            ['key' => 'stock', 'label' => 'Stock', 'type' => 'int', 'width' => 100, 'visible' => false],
            ['key' => 'reserved', 'label' => 'Reservado', 'type' => 'int', 'width' => 110, 'visible' => false],
        ];

        return array_map(fn ($c) => $c + ['title' => $c['label'] !== '' ? $c['label'] : ' ', 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    private function filterDefs(): array
    {
        $opts = fn (array $map) => array_map(fn ($k, $v) => ['value' => $k, 'label' => is_array($v) ? $v[0] : $v], array_keys($map), $map);

        return [
            ['key' => 'q', 'label' => 'Producto', 'type' => 'search', 'placeholder' => 'Filtrar por producto (nombre o SKU)…'],
            ['key' => 'wh', 'label' => 'Inventario', 'all' => 'Todos los inventarios', 'options' => InventoryCatalog::warehouses()],
            ['key' => 'type', 'label' => 'Tipo', 'all' => 'Todos los tipos', 'options' => $opts(InventoryCatalog::TYPES)],
            ['key' => 'ref', 'label' => 'Tipo de referencia', 'all' => 'Cualquier referencia', 'options' => $opts(InventoryCatalog::REFS)],
            ['key' => 'per', 'label' => 'Fecha', 'all' => 'Cualquier fecha', 'options' => $opts(InventoryCatalog::PERIODS)],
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
