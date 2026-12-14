<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Products;
use App\Models\Setting;
use App\Services\ProductSkuGenerator;
use App\Services\Products\ProductFilters;
use App\Support\SapUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Productos — vista SAP (v2): Vista general (List Report) con grid ALV.
 *
 * La página se pinta vacía y el grid pide sus filas a data() (paginación, orden y
 * filtros del lado del servidor, reutilizando ProductFilters para los filtros del
 * listado clásico). Las ediciones en celda se guardan con la ruta existente
 * admin.products.bulk.save (mismo validador por celda que el editor en lote).
 * Ver nota 66-Productos-SAP-Plan-de-Integracion.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'products';

    public const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
    public const PER_PAGE_DEFAULT = 20;
    /** «Todos» / «Otro…» nunca piden más de esto en una sola respuesta. */
    public const PER_PAGE_MAX = 5000;

    /** Unidad de medida: valor guardado => código corto que muestra la hoja (como SAP: PZA, JGO…). */
    public const STOCK_UNITS = ['pieza' => 'PZA', 'juego' => 'JGO', 'kit' => 'KIT', 'metro' => 'M', 'kg' => 'KG', 'litro' => 'L'];
    public const CURRENCIES = ['MXN' => 'MXN', 'USD' => 'USD'];
    public const AVAILABILITY = ['draft' => 'Borrador', 'available' => 'Disponible', 'on_order' => 'Sobre pedido', 'out_of_stock' => 'Agotado'];
    /** «Borrador» es el estatus derivado de is_active = 0 (decisión D1: no es un valor de disponibilidad). */
    public const STATUSES = ['1' => 'Activo', '0' => 'Borrador'];

    public function index(Request $request)
    {
        $canSeeCosts = SapUi::canSeeCosts();

        return view('admin.products-v2.index', [
            'gridConfig' => [
                'gridKey'     => self::GRID_KEY,
                'columns'     => $this->columns($canSeeCosts),
                'perPage'     => self::PER_PAGE_OPTIONS,
                'perPageDefault' => self::PER_PAGE_DEFAULT,
                'perPageMax'  => self::PER_PAGE_MAX,
                'canEdit'     => $this->can('products', 'edit'),
                'canCreate'   => $this->can('products', 'create'),
                'canDelete'   => $this->can('products', 'delete'),
                'canSeeCosts' => $canSeeCosts,
                'rate'        => $this->usdRate(),
                'urls'        => [
                    'data'        => route('admin.products-v2.data'),
                    'kpis'        => route('admin.products-v2.kpis'),
                    'save'        => route('admin.products.bulk.save'),
                    'favorite'    => route('admin.products-v2.favorites.toggle'),
                    'copy'        => route('admin.products-v2.copy'),
                    'layouts'     => route('admin.products-v2.layouts.index'),
                    'materialTypes' => route('admin.products-v2.material-types.index'),
                    'show'        => self::fichaUrl('__ID__'),
                    'create'      => Route::has('admin.products-v2.create') ? route('admin.products-v2.create') : url('/admin/productos-v2/nuevo'),
                    'import'      => Route::has('admin.products-v2.import') ? route('admin.products-v2.import') : url('/admin/productos-v2/importar'),
                    'classic'     => route('admin.products.index'),
                ],
                'initialQuery' => $request->only(['search', 'status', 'stock', 'category_id', 'brand_id', 'availability', 'fav']),
            ],
            'materialTypesEnabled' => $this->materialTypesEnabled(),
        ]);
    }

    /** URL de la Ficha v2 (FICHA la registra; mientras no exista se arma a mano). */
    public static function fichaUrl(int|string $id): string
    {
        if (Route::has('admin.products-v2.show') && $id !== '__ID__') {
            return route('admin.products-v2.show', $id);
        }

        return url('/admin/productos-v2/' . $id);
    }

    public function data(Request $request): JsonResponse
    {
        $canSeeCosts = SapUi::canSeeCosts();
        $rate = $this->usdRate();

        $query = $this->filteredQuery($request, $canSeeCosts);

        $totalsQuery = (clone $query);
        $totalsQuery->getQuery()->orders = null;
        $totalsQuery->getQuery()->columns = null;
        $agg = $totalsQuery->selectRaw(
            'COUNT(*) as n, COALESCE(SUM(products.stock),0) as stock, COALESCE(SUM(products.price),0) as price, '
            . 'COALESCE(SUM(products.cost),0) as cost, COALESCE(SUM(' . $this->valueExpression($rate) . '),0) as inv_value'
        )->first();

        $this->applySort($query, $request, $rate, $canSeeCosts);

        $perPage = $this->perPage($request);
        $total = (int) ($agg->n ?? 0);
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        $products = $query
            ->with(['brand:id,name'])
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $ids = $products->pluck('id')->all();
        $favorites = $this->favoriteIds($ids);
        $modifiedBy = $this->lastModifiedBy($ids);
        $categoryPaths = $this->categoryPaths();
        $materialTypes = $this->materialTypeLabels();

        $rows = $products->map(function (Products $p) use ($favorites, $modifiedBy, $categoryPaths, $materialTypes, $canSeeCosts, $rate) {
            $inMxn = (float) $p->price * ($p->currency === 'USD' ? $rate : 1);
            $row = [
                'id'               => $p->id,
                'fav'              => in_array($p->id, $favorites, true),
                'sku'              => $p->sku,
                'name'             => $p->name,
                'updated_at'       => optional($p->updated_at)->format('d/m/Y'),
                'updated_at_iso'   => optional($p->updated_at)->toIso8601String(),
                'category_id'      => $p->category_id,
                'category_label'   => $categoryPaths[$p->category_id] ?? '',
                'brand_id'         => $p->brand_id,
                'brand_label'      => $p->brand?->name ?? '',
                'stock_unit'       => $p->stock_unit ?: 'pieza',
                'stock'            => (int) $p->stock,
                'reorder_point'    => $p->reorder_point !== null ? (int) $p->reorder_point : null,
                'price'            => (float) $p->price,
                'currency'         => $p->currency ?: 'MXN',
                'is_active'        => $p->is_active ? '1' : '0',
                'availability'     => $p->availability ?: 'available',
                'inventory_value'  => round($inMxn * max(0, (int) $p->stock), 2),
                'updated_by'       => $modifiedBy[$p->id] ?? '',
                'url'              => self::fichaUrl($p->id),
            ];
            if ($canSeeCosts) {
                $row['cost'] = $p->cost !== null ? (float) $p->cost : null;
            }
            if ($materialTypes !== null) {
                $row['material_type_id'] = $p->material_type_id;
                $row['material_type_label'] = $materialTypes[$p->material_type_id] ?? '';
            }

            return $row;
        })->values();

        $totals = [
            'count'           => $total,
            'stock'           => (int) $agg->stock,
            'price'           => round((float) $agg->price, 2),
            'inventory_value' => round((float) $agg->inv_value, 2),
        ];
        if ($canSeeCosts) {
            $totals['cost'] = round((float) $agg->cost, 2);
        }

        return response()->json([
            'rows'      => $rows,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => $lastPage,
            'totals'    => $totals,
        ]);
    }

    /** KPI de todo el catálogo (no dependen de los filtros). */
    public function kpis(): JsonResponse
    {
        $rate = $this->usdRate();

        $row = Products::query()->selectRaw(
            'COUNT(*) as total, '
            . 'SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active, '
            . 'SUM(CASE WHEN is_active = 1 AND publish_on_website = 1 THEN 1 ELSE 0 END) as published, '
            . 'SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END) as out_of_stock, '
            . 'SUM(CASE WHEN stock > 0 AND reorder_point IS NOT NULL AND stock <= reorder_point THEN 1 ELSE 0 END) as low, '
            . 'COALESCE(SUM(' . $this->valueExpression($rate) . '),0) as inv_value'
        )->first();

        $active = (int) $row->active;

        return response()->json([
            'total'           => (int) $row->total,
            'active'          => $active,
            'published_pct'   => $active > 0 ? round(((int) $row->published) * 100 / $active) : 0,
            'out_of_stock'    => (int) $row->out_of_stock,
            'low'             => (int) $row->low,
            'inventory_value' => round((float) $row->inv_value, 2),
        ]);
    }

    /**
     * Copiar: nuevo producto con «(copia)», SKU siguiente, inactivo (Borrador), existencia 0
     * y sin imágenes ni SKU de proveedor. Conserva categorías adicionales, specs, etiquetas y FAQ.
     */
    public function copy(Request $request): JsonResponse
    {
        $request->validate(['id' => 'required|integer|exists:products,id']);

        $src = Products::with('additionalCategories:id')->findOrFail((int) $request->input('id'));

        $copy = DB::transaction(function () use ($src) {
            $copy = $src->replicate([
                'sku', 'slug', 'stock', 'is_active', 'publish_on_website', 'supplier_sku',
                'cover_image_url', 'cover_image_alt', 'og_image', 'og_image_alt',
                'canonical_url', 'canonical_product_id',
            ]);
            $copy->name = Str::limit($src->name . ' (copia)', 180, '');
            $copy->sku = ProductSkuGenerator::next();
            $copy->slug = $this->uniqueSlug(($src->slug ?: Str::slug($src->name)) . '-copia');
            $copy->stock = 0;
            $copy->is_active = false;
            $copy->publish_on_website = false;
            $copy->save();

            $extra = $src->additionalCategories->pluck('id')->all();
            if ($extra) {
                $copy->syncAdditionalCategories($extra);
            }

            return $copy;
        });

        return response()->json([
            'ok'       => true,
            'id'       => $copy->id,
            'sku'      => $copy->sku,
            'redirect' => self::fichaUrl($copy->id),
        ]);
    }

    // ── Consulta ────────────────────────────────────────────────────────────

    private function filteredQuery(Request $request, bool $canSeeCosts): Builder
    {
        $query = Products::query()->select('products.*');
        ProductFilters::apply($query, $request);

        if ($request->boolean('fav') && Schema::hasTable('user_favorites')) {
            $query->whereIn('products.id', DB::table('user_favorites')
                ->where('user_id', auth()->id())
                ->where('entity_type', 'product')
                ->select('entity_id'));
        }

        $columns = collect($this->columns($canSeeCosts))->keyBy('key');
        foreach ((array) $request->input('cf', []) as $key => $expr) {
            if (!is_string($key) || !is_scalar($expr) || trim((string) $expr) === '' || !$columns->has($key)) {
                continue;
            }
            $this->applyColumnFilter($query, $columns[$key], trim((string) $expr));
        }

        return $query;
    }

    private function applyColumnFilter(Builder $query, array $col, string $expr): void
    {
        $key = $col['key'];
        $rate = $this->usdRate();

        if ($col['type'] === 'enum') {
            $values = array_values(array_filter(array_map('trim', explode(',', $expr)), fn ($v) => $v !== ''));
            if (!$values) {
                return;
            }
            if (in_array('__null__', $values, true)) {
                $values = array_values(array_diff($values, ['__null__']));
                $query->where(function ($q) use ($key, $values) {
                    $q->whereNull('products.' . $key);
                    if ($values) {
                        $q->orWhereIn('products.' . $key, $values);
                    }
                });

                return;
            }
            $query->whereIn('products.' . $key, $values);

            return;
        }

        if ($col['type'] === 'text') {
            $like = '%' . addcslashes($expr, '\%_') . '%';
            $query->where('products.' . $key, 'like', $like);

            return;
        }

        if ($col['type'] === 'date') {
            $this->applyRangeExpr($query, 'products.updated_at', $expr, true);

            return;
        }

        $sql = $key === 'inventory_value' ? DB::raw($this->valueExpression($rate)) : 'products.' . $key;
        $this->applyRangeExpr($query, $sql, $expr, false);
    }

    /**
     * Sintaxis de filtro numérico/fecha: «>10», «<=5», «=3», «10-20» (rango), «7» (igual).
     * En fechas: «>=01/01/2026», «01/01/2026..01/02/2026», «15/01/2026» (DD/MM/AAAA; también aaaa-mm-dd).
     */
    private function applyRangeExpr(Builder $query, $column, string $expr, bool $isDate): void
    {
        $num = $isDate ? '(\d{4}-\d{2}-\d{2})' : '(-?\d+(?:\.\d+)?)';
        $clean = $isDate
            ? preg_replace_callback('#(\d{1,2})/(\d{1,2})/(\d{4})#', fn ($d) => \App\Support\SapDate::parse($d[0]) ?? $d[0], str_replace(' ', '', $expr))
            : str_replace([',', '$', ' '], '', $expr);

        $sep = $isDate ? '\.\.' : '-';
        if (preg_match('/^' . $num . $sep . $num . '$/', $clean, $m)) {
            [$a, $b] = [$m[1], $m[2]];
            if ($isDate) {
                $query->whereBetween($column, [$a . ' 00:00:00', $b . ' 23:59:59']);
            } else {
                $query->whereBetween($column, [min((float) $a, (float) $b), max((float) $a, (float) $b)]);
            }

            return;
        }

        if (preg_match('/^(>=|<=|>|<|=)?' . $num . '$/', $clean, $m)) {
            $op = $m[1] ?: '=';
            $val = $m[2];
            if ($isDate) {
                match ($op) {
                    '='  => $query->whereBetween($column, [$val . ' 00:00:00', $val . ' 23:59:59']),
                    '>', '>=' => $query->where($column, $op, $op === '>' ? $val . ' 23:59:59' : $val . ' 00:00:00'),
                    default => $query->where($column, $op, $op === '<' ? $val . ' 00:00:00' : $val . ' 23:59:59'),
                };
            } else {
                $query->where($column, $op, (float) $val);
            }
        }
    }

    private function applySort(Builder $query, Request $request, float $rate, bool $canSeeCosts): void
    {
        $key = (string) $request->input('sort_col', '');
        $dir = strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $direct = ['sku', 'name', 'updated_at', 'stock', 'price', 'currency', 'is_active', 'availability', 'stock_unit'];
        if ($canSeeCosts) {
            $direct[] = 'cost';
        }

        if (in_array($key, $direct, true)) {
            $query->orderBy('products.' . $key, $dir);
        } elseif ($key === 'inventory_value') {
            $query->orderByRaw($this->valueExpression($rate) . ' ' . $dir);
        } elseif ($key === 'category_id') {
            $query->orderBy(Category::select('name')->whereColumn((new Category())->getTable() . '.id', 'products.category_id')->limit(1), $dir);
        } elseif ($key === 'brand_id') {
            $query->orderBy(Brand::select('name')->whereColumn((new Brand())->getTable() . '.id', 'products.brand_id')->limit(1), $dir);
        } elseif ($key === 'material_type_id' && $this->materialTypesEnabled()) {
            $query->orderBy(DB::table('material_types')->select('code')->whereColumn('material_types.id', 'products.material_type_id')->limit(1), $dir);
        } else {
            // Sin orden de columna: el «Ordenar por» del listado clásico (o id).
            ProductFilters::applySort($query, $request);

            return;
        }

        $query->orderBy('products.id', 'asc');
    }

    private function valueExpression(float $rate): string
    {
        $rate = number_format($rate, 6, '.', '');

        return "(products.price * GREATEST(products.stock, 0) * (CASE WHEN products.currency = 'USD' THEN {$rate} ELSE 1 END))";
    }

    private function perPage(Request $request): int
    {
        $v = $request->input('per_page');
        if ($v === 'all') {
            return self::PER_PAGE_MAX;
        }
        $n = (int) $v;

        return $n >= 1 ? min($n, self::PER_PAGE_MAX) : self::PER_PAGE_DEFAULT;
    }

    // ── Catálogo de columnas (lo comparte el JS del grid) ───────────────────

    public function columns(bool $canSeeCosts): array
    {
        // Orden y anchos del diseño (ProductosVistaGeneral · hoja). «title» es el nombre largo que
        // usan el pie («Nombre (texto breve) · fila 3 de 40») y el diálogo de columnas.
        $cols = [
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 104],
            ['key' => 'name', 'label' => 'Texto breve de producto', 'title' => 'Nombre (texto breve)', 'type' => 'text', 'editable' => true, 'required' => true, 'width' => 244],
            ['key' => 'updated_at', 'label' => 'Últ. modif.', 'title' => 'Última modificación', 'type' => 'date', 'width' => 84],
        ];

        if ($this->materialTypesEnabled()) {
            $cols[] = ['key' => 'material_type_id', 'label' => 'Tipo de material', 'type' => 'enum', 'editable' => true, 'width' => 124,
                'labelKey' => 'material_type_label', 'options' => $this->materialTypeOptions()];
        }

        $cols[] = ['key' => 'category_id', 'label' => 'Categoría', 'type' => 'enum', 'editable' => true, 'required' => true, 'width' => 130,
            'labelKey' => 'category_label', 'options' => $this->categoryOptions()];
        $cols[] = ['key' => 'brand_id', 'label' => 'Marca', 'type' => 'enum', 'editable' => true, 'width' => 100,
            'labelKey' => 'brand_label', 'options' => Brand::orderBy('name')->get(['id', 'name'])->map(fn ($b) => ['value' => (string) $b->id, 'label' => $b->name])->all()];
        $cols[] = ['key' => 'stock_unit', 'label' => 'UM', 'title' => 'Unidad', 'type' => 'enum', 'editable' => true, 'width' => 44, 'options' => self::options(self::STOCK_UNITS)];
        $cols[] = ['key' => 'stock', 'label' => 'Existencia', 'type' => 'int', 'editable' => true, 'sum' => true, 'width' => 76];
        $cols[] = ['key' => 'price', 'label' => 'Precio', 'type' => 'money', 'editable' => true, 'required' => true, 'sum' => true, 'width' => 92];
        $cols[] = ['key' => 'currency', 'label' => 'Mon.', 'title' => 'Moneda', 'type' => 'enum', 'editable' => true, 'width' => 44, 'options' => self::options(self::CURRENCIES)];
        if ($canSeeCosts) {
            $cols[] = ['key' => 'cost', 'label' => 'Costo', 'type' => 'money', 'editable' => true, 'sum' => true, 'width' => 86];
        }
        $cols[] = ['key' => 'is_active', 'label' => 'Estatus', 'type' => 'enum', 'editable' => true, 'width' => 78, 'options' => self::options(self::STATUSES)];
        $cols[] = ['key' => 'updated_by', 'label' => 'Modificado por', 'type' => 'text', 'sortable' => false, 'filterable' => false, 'width' => 104];
        // Fuera del diseño: ocultas por defecto, se muestran desde «Elegir columnas y layout».
        $cols[] = ['key' => 'availability', 'label' => 'Disponibilidad', 'type' => 'enum', 'editable' => true, 'width' => 110, 'visible' => false, 'options' => self::options(self::AVAILABILITY)];
        $cols[] = ['key' => 'inventory_value', 'label' => 'Valor inv.', 'title' => 'Valor de inventario (MXN)', 'type' => 'money', 'sum' => true, 'width' => 110, 'visible' => false];
        $cols[] = ['key' => 'fav', 'label' => '★', 'title' => 'Favorito', 'type' => 'fav', 'sortable' => false, 'filterable' => false, 'width' => 36, 'visible' => false];

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    private static function options(array $map): array
    {
        $out = [];
        foreach ($map as $value => $label) {
            $out[] = ['value' => (string) $value, 'label' => $label];
        }

        return $out;
    }

    private function categoryOptions(): array
    {
        $paths = $this->categoryPaths();
        asort($paths, SORT_NATURAL | SORT_FLAG_CASE);
        $out = [];
        foreach ($paths as $id => $path) {
            $out[] = ['value' => (string) $id, 'label' => $path];
        }

        return $out;
    }

    private ?array $categoryPathCache = null;

    /** [id => «Padre › Hijo»] para todas las categorías, sin N+1. */
    private function categoryPaths(): array
    {
        if ($this->categoryPathCache !== null) {
            return $this->categoryPathCache;
        }
        $all = Category::query()->get(['id', 'name', 'parent_id'])->keyBy('id');
        $paths = [];
        foreach ($all as $id => $cat) {
            $parts = [$cat->name];
            $node = $cat;
            $guard = 0;
            while ($node->parent_id && isset($all[$node->parent_id]) && $guard++ < 5) {
                $node = $all[$node->parent_id];
                array_unshift($parts, $node->name);
            }
            $paths[$id] = implode(' › ', $parts);
        }

        return $this->categoryPathCache = $paths;
    }

    private ?bool $materialTypesEnabled = null;

    private function materialTypesEnabled(): bool
    {
        return $this->materialTypesEnabled ??= Schema::hasTable('material_types') && Schema::hasColumn('products', 'material_type_id');
    }

    private function materialTypeOptions(): array
    {
        return DB::table('material_types')->orderBy('code')->get(['id', 'code', 'name', 'is_active'])
            ->map(fn ($t) => ['value' => (string) $t->id, 'label' => $t->name, 'code' => $t->code, 'inactive' => !$t->is_active])
            ->all();
    }

    /** [id => «Nombre»] (la hoja muestra solo el nombre) o null si la migración de tipos de material aún no existe. */
    private function materialTypeLabels(): ?array
    {
        if (!$this->materialTypesEnabled()) {
            return null;
        }

        return DB::table('material_types')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn ($t) => [$t->id => $t->name])->all();
    }

    private function favoriteIds(array $ids): array
    {
        if (!$ids || !Schema::hasTable('user_favorites')) {
            return [];
        }

        return DB::table('user_favorites')
            ->where('user_id', auth()->id())
            ->where('entity_type', 'product')
            ->whereIn('entity_id', $ids)
            ->pluck('entity_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /** [product_id => «CTORRES»] (clave de usuario: inicial + primer apellido) de la última entrada de bitácora. */
    private function lastModifiedBy(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        $latest = DB::table('system_logs')
            ->where('entity_type', 'product')
            ->whereIn('entity_id', $ids)
            ->groupBy('entity_id')
            ->selectRaw('entity_id, MAX(id) as mid');

        return DB::table('system_logs as l')
            ->joinSub($latest, 't', 't.mid', '=', 'l.id')
            ->leftJoin('users as u', 'u.id', '=', 'l.performed_by_user_id')
            ->get(['l.entity_id', 'u.first_name', 'u.last_name'])
            ->mapWithKeys(fn ($r) => [(int) $r->entity_id => self::userCode($r->first_name, $r->last_name)])
            ->all();
    }

    /** «Carlos Torres Ruiz» => «CTORRES»; sin usuario => «SISTEMA». */
    public static function userCode(?string $first, ?string $last): string
    {
        $first = trim((string) $first);
        if ($first === '') {
            return 'SISTEMA';
        }
        $lastWord = (string) (preg_split('/\s+/u', trim((string) $last))[0] ?? '');
        $code = $lastWord !== '' ? mb_substr($first, 0, 1) . $lastWord : (string) (preg_split('/\s+/u', $first)[0] ?? $first);

        return mb_substr((string) preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii($code))), 0, 12) ?: 'SISTEMA';
    }

    private function usdRate(): float
    {
        $rate = (float) Setting::get('ecommerce.usd_to_mxn_rate', 17.5);

        return $rate > 0 ? $rate : 17.5;
    }

    private function uniqueSlug(string $base): string
    {
        $base = Str::limit(trim($base, '-'), 190, '');
        $slug = $base;
        $n = 2;
        while (Products::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $n++;
        }

        return $slug;
    }

    private function can(string $module, string $action): bool
    {
        $user = auth()->user();

        return $user && method_exists($user, 'hasPermission') && $user->hasPermission($module, $action);
    }
}
