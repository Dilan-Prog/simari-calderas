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

    /** Todas las unidades del catálogo con su código corto; las creadas por el usuario muestran su clave en mayúsculas. */
    public static function stockUnits(): array
    {
        $out = [];
        foreach (\App\Support\SapCatalog::stockUnitCodes() as $code) {
            $out[$code] = self::STOCK_UNITS[$code] ?? mb_strtoupper($code);
        }

        return $out;
    }

    public const CURRENCIES = ['MXN' => 'MXN', 'USD' => 'USD'];
    public const AVAILABILITY = ['draft' => 'Borrador', 'available' => 'Disponible', 'on_order' => 'Sobre pedido', 'out_of_stock' => 'Agotado', 'discontinued' => 'Descontinuado'];
    /** «Borrador» es el estatus derivado de is_active = 0 (decisión D1: no es un valor de disponibilidad). */
    public const STATUSES = ['1' => 'Activo', '0' => 'Borrador'];

    /** Hoja propia de Ventas › Listado de Productos (layouts y filas por defecto aparte de las del catálogo). */
    public const SALES_GRID_KEY = 'sales-products';

    public function index(Request $request)
    {
        return $this->renderList($request);
    }

    /**
     * Ventas › Listado de Productos: la misma hoja del Índice de productos para el equipo comercial.
     * Datos, indicadores y layouts salen por rutas con permiso sales-products (no piden el permiso
     * del catálogo); crear, editar, copiar y eliminar siguen pidiendo los permisos de products.
     */
    public function salesIndex(Request $request)
    {
        return $this->renderList($request, true);
    }

    private function renderList(Request $request, bool $sales = false)
    {
        $canSeeCosts = SapUi::canSeeCosts();
        $gridKey = $sales ? self::SALES_GRID_KEY : self::GRID_KEY;

        return view('admin.products-v2.index', [
            'salesContext' => $sales,
            'gridConfig' => [
                'gridKey'     => $gridKey,
                'userId'      => auth()->id(),
                'columns'     => $this->columns($canSeeCosts),
                'perPage'     => self::PER_PAGE_OPTIONS,
                ...\App\Support\SapGridPrefs::perPageConfig($gridKey, self::PER_PAGE_DEFAULT),
                'perPageMax'  => self::PER_PAGE_MAX,
                'canEdit'     => $this->can('products', 'edit'),
                // Edición en celda: «Productos: editar» + «Productos: editar en DataTable» (Roles).
                'canCellEdit' => $this->can('products', 'edit') && $this->can('products-grid-edit', 'edit'),
                'canCreate'   => $this->can('products', 'create'),
                'canDelete'   => $this->can('products', 'delete'),
                'canSeeCosts' => $canSeeCosts,
                'rate'        => $this->usdRate(),
                'urls'        => [
                    'data'        => route($sales ? 'admin.sales-products.data' : 'admin.products-v2.data'),
                    'kpis'        => route($sales ? 'admin.sales-products.kpis' : 'admin.products-v2.kpis'),
                    'save'        => route('admin.products-v2.cells'),
                    'cellText'    => route('admin.products-v2.cells.text'),
                    'favorite'    => route('admin.products-v2.favorites.toggle'),
                    'copy'        => route('admin.products-v2.copy'),
                    'layouts'     => route($sales ? 'admin.sales-products.layouts.index' : 'admin.products-v2.layouts.index'),
                    'materialTypes' => route('admin.products-v2.material-types.index'),
                    'show'        => self::fichaUrl('__ID__'),
                    'create'      => Route::has('admin.products-v2.create') ? route('admin.products-v2.create') : url('/admin/productos-v2/nuevo'),
                    'import'      => Route::has('admin.products-v2.import') ? route('admin.products-v2.import') : url('/admin/productos-v2/importar'),
                    'classic'     => $sales ? route('admin.sales-products.index', ['clasica' => 1]) : route('admin.products.index'),
                ],
                'initialQuery' => $request->only(['search', 'status', 'stock', 'category_id', 'brand_id', 'availability', 'fav', 'docs']),
            ],
            'materialTypesEnabled' => !$sales && $this->materialTypesEnabled(),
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
            ->with(['brand:id,name', 'images:id,product_id,alt_text,sort_order', 'suppliers:suppliers.id,suppliers.company_name'])
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $ids = $products->pluck('id')->all();
        $favorites = $this->favoriteIds($ids);
        $modifiedBy = $this->lastModifiedBy($ids);
        $categoryPaths = $this->categoryPaths();
        $materialTypes = $this->materialTypeLabels();
        $unitsSold = ProductFilters::unitsSoldFor($ids);
        $categoryChains = $this->categoryChains();
        $brokenDocs = \App\Models\ProductDocument::brokenByProduct();

        $rows = $products->map(function (Products $p) use ($brokenDocs, $favorites, $modifiedBy, $categoryPaths, $categoryChains, $materialTypes, $unitsSold, $canSeeCosts, $rate) {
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
                'supplier_id'      => ($sup = $p->suppliers->sortByDesc(fn ($s) => (int) $s->pivot->is_primary)->first()) ? (string) $sup->id : null,
                'supplier_label'   => $p->suppliers->sortByDesc(fn ($s) => (int) $s->pivot->is_primary)->pluck('company_name')->filter()->implode(', '),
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
                'docs_broken'      => isset($brokenDocs[$p->id]) ? '⚠ ' . implode(', ', array_unique($brokenDocs[$p->id])) : '',
            ];
            if ($canSeeCosts) {
                $row['cost'] = $p->cost !== null ? (float) $p->cost : null;
            }
            $row += $this->extraValues($p, $unitsSold, $categoryChains[$p->category_id] ?? []);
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
        $broken = \App\Models\ProductDocument::brokenByProduct();

        return response()->json([
            'total'           => (int) $row->total,
            'active'          => $active,
            'published_pct'   => $active > 0 ? round(((int) $row->published) * 100 / $active) : 0,
            'out_of_stock'    => (int) $row->out_of_stock,
            'low'             => (int) $row->low,
            'inventory_value' => round((float) $row->inv_value, 2),
            'docs_broken'     => count($broken),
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

        // Indicador «PDF rotos»: productos con algún documento cuyo archivo ya no está en el servidor.
        if ($request->input('docs') === 'rotos') {
            $query->whereIn('products.id', array_keys(\App\Models\ProductDocument::brokenByProduct()) ?: [0]);
        }

        $this->applyColumnFilters($query, $request, $canSeeCosts);

        return $query;
    }

    /** Filtros por columna de la hoja (cf[clave]=expr; enum admite varios valores separados por coma). También los usa Exportar. */
    public function applyColumnFilters(Builder $query, Request $request, ?bool $canSeeCosts = null): void
    {
        $canSeeCosts ??= SapUi::canSeeCosts();
        $columns = collect($this->columns($canSeeCosts))->keyBy('key');
        foreach ((array) $request->input('cf', []) as $key => $expr) {
            // Las columnas calculadas (Vendidos, Subcategoría, Modificado por…) no se filtran en SQL.
            if (!is_string($key) || !is_scalar($expr) || trim((string) $expr) === '' || !$columns->has($key) || !$columns[$key]['filterable']) {
                continue;
            }
            $this->applyColumnFilter($query, $columns[$key], trim((string) $expr));
        }
    }

    private function applyColumnFilter(Builder $query, array $col, string $expr): void
    {
        $key = $col['key'];
        $rate = $this->usdRate();

        if ($key === 'supplier_id') {
            // Uno o varios proveedores: productos que tengan cualquiera de ellos (no solo el principal); (vacío) = sin proveedor.
            $values = array_values(array_filter(array_map('trim', explode(',', $expr)), fn ($v) => $v !== ''));
            $none = in_array('__null__', $values, true);
            $ids = array_values(array_filter(array_diff($values, ['__null__']), 'ctype_digit'));
            if (!$ids && !$none) {
                return;
            }
            $query->where(function ($q) use ($ids, $none) {
                if ($ids) {
                    $q->whereIn('products.id', DB::table('suppliers_products')->whereIn('supplier_id', $ids)->select('product_id'));
                }
                if ($none) {
                    $q->orWhereNotIn('products.id', DB::table('suppliers_products')->select('product_id'));
                }
            });

            return;
        }

        if ($col['type'] === 'enum') {
            $values = array_values(array_filter(array_map('trim', explode(',', $expr)), fn ($v) => $v !== ''));
            if (!$values) {
                return;
            }
            // Booleanos (Sí/No): «No» también incluye los NULL de productos viejos.
            if (!empty($col['bool']) && in_array('0', $values, true)) {
                $values[] = '__null__';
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

        if ($key === 'supplier_sku') {
            $like = '%' . addcslashes($expr, '\%_') . '%';
            $query->whereRaw(self::SUPPLIER_SKU_SQL . ' like ?', [$like]);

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

        // Columnas reales de `products` ordenables (incluye Costo solo si el usuario lo ve);
        // las de catálogo (categoría, marca, tipo de material) y Valor inv. se ordenan aparte.
        $special = ['inventory_value', 'category_id', 'brand_id', 'material_type_id'];
        $direct = collect($this->columns($canSeeCosts))
            ->filter(fn ($c) => $c['sortable'] && !in_array($c['key'], $special, true) && !in_array($c['key'], self::COMPUTED_COLUMNS, true))
            ->pluck('key')->all();

        if ($key === 'supplier_sku') {
            $query->orderByRaw(self::SUPPLIER_SKU_SQL . ' ' . $dir);
        } elseif (in_array($key, $direct, true)) {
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

    /** columns() por petición (lo usan los filtros y el orden: arma opciones de categorías y marcas). */
    private array $columnsCache = [];

    /** Proveedores para el filtro y la lupa de la columna Proveedor. */
    private function supplierOptions(): array
    {
        if (!Schema::hasTable('suppliers')) {
            return [];
        }

        return DB::table('suppliers')->orderBy('company_name')->get(['id', 'company_name'])
            ->map(fn ($s) => ['value' => (string) $s->id, 'label' => (string) ($s->company_name ?: 'Proveedor #' . $s->id)])->all();
    }

    public function columns(bool $canSeeCosts): array
    {
        return $this->columnsCache[(int) $canSeeCosts] ??= $this->buildColumns($canSeeCosts);
    }

    private function buildColumns(bool $canSeeCosts): array
    {
        // Orden y anchos del diseño (ProductosVistaGeneral · hoja). «title» es el nombre largo que
        // usan el pie («Nombre (texto breve) · fila 3 de 40») y el diálogo de columnas.
        $cols = [
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text', 'editable' => true, 'required' => true, 'frozen' => true, 'link' => true, 'width' => 104],
            ['key' => 'name', 'label' => 'Texto breve de producto', 'title' => 'Nombre (texto breve)', 'type' => 'text', 'editable' => true, 'required' => true, 'width' => 244],
            // Documento cuyo archivo ya no está en el servidor: hay que volver a subirlo en la ficha (Especificaciones).
            ['key' => 'docs_broken', 'label' => 'PDF roto', 'title' => 'Documento roto (archivo perdido)', 'type' => 'text', 'width' => 120, 'sortable' => false, 'filterable' => false, 'tone' => 'bad',
                'notice' => 'PDF roto: {v}. El archivo ya no está en el servidor; vuelve a subirlo en la ficha › Especificaciones y documentación.'],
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
        // Proveedor (18 dic 2026): el principal del producto (si no hay principal, el primero); el filtro busca en todos sus proveedores.
        $cols[] = ['key' => 'supplier_id', 'label' => 'Proveedor', 'title' => 'Proveedor principal', 'type' => 'enum', 'editable' => true, 'sortable' => false, 'width' => 150, 'visible' => false,
            'labelKey' => 'supplier_label', 'options' => $this->supplierOptions()];
        $cols[] = ['key' => 'stock_unit', 'label' => 'UM', 'title' => 'Unidad', 'type' => 'enum', 'editable' => true, 'width' => 44, 'options' => self::options(self::stockUnits())];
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

        // Resto de los campos del producto (los del listado clásico y del editor en lote, SEO incluido):
        // ocultos por defecto. Editables solo los que el guardado en lote valida celda por celda.
        $cols = array_merge($cols, array_map(fn ($c) => $c + ['visible' => false], self::extraColumns()));

        // Por qué no se edita una columna en la hoja (lo muestra la barra de estado al intentar F2).
        $cols = array_map(fn ($c) => empty($c['editable']) && isset(self::LOCK_REASONS[$c['key']]) ? $c + ['lockReason' => self::LOCK_REASONS[$c['key']]] : $c, $cols);

        return array_map(fn ($c) => $c + ['title' => $c['label'], 'editable' => false, 'sortable' => true, 'filterable' => true, 'frozen' => false, 'sum' => false, 'required' => false, 'visible' => true], $cols);
    }

    /** Sí/No de las columnas booleanas (se guardan como '1'/'0', igual que Estatus). */
    public const YES_NO = ['1' => 'Sí', '0' => 'No'];

    /**
     * Columnas que no son una columna de `products` (se calculan por fila): sin orden ni filtro.
     * Las de texto largo se muestran recortadas a TEXT_PREVIEW caracteres y son de solo lectura.
     */
    /** SKU de proveedor mostrado: el del proveedor principal y, si no hay, el campo viejo products.supplier_sku. */
    private const SUPPLIER_SKU_SQL = "COALESCE((SELECT NULLIF(TRIM(sp.sku), '') FROM suppliers_products sp WHERE sp.product_id = products.id AND sp.sku IS NOT NULL AND TRIM(sp.sku) <> '' ORDER BY sp.is_primary DESC, sp.id ASC LIMIT 1), products.supplier_sku)";

    private const LOCK_REASONS = [
        'updated_at'      => 'La pone el sistema al guardar.',
        'updated_by'      => 'La pone el sistema al guardar.',
        'inventory_value' => 'Se calcula: precio × existencia.',
        'units_sold'      => 'Se calcula de las ventas.',
        'category_sub'    => 'Sale de la Categoría: cambia la columna Categoría.',
        'category_child'  => 'Sale de la Categoría: cambia la columna Categoría.',
        'description'     => 'Texto largo con formato: se edita en la ficha del producto.',
        'tags'            => 'Se edita en la ficha o con «Editar en lote».',
        'specifications'  => 'Tabla de especificaciones: se edita en la ficha del producto.',
        'faqs'            => 'Preguntas frecuentes: se editan en la ficha del producto.',
        'gallery_alts'    => 'Un ALT por imagen: se edita en la ficha del producto (Imágenes).',
        'cover_image_url' => 'La portada se cambia subiendo la imagen en la ficha del producto.',
        'fav'             => 'Clic en la estrella para marcar o quitar favorito.',
        'docs_broken'     => 'Vuelve a subir el documento en la ficha › Especificaciones y documentación.',
    ];

    public const COMPUTED_COLUMNS = ['docs_broken', 'units_sold', 'category_sub', 'category_child', 'gallery_alts'];
    public const LONG_TEXT_COLUMNS = ['description', 'tags', 'specifications', 'faqs'];
    public const TEXT_PREVIEW = 120;

    /** Campos extra del producto (orden del diálogo: General, Precios e inventario, Organización, Tienda, SEO y redes). */
    private static function extraColumns(): array
    {
        $yesNo = self::options(self::YES_NO);
        $bool = fn (string $key, string $label, string $title, int $w = 84) => ['key' => $key, 'label' => $label, 'title' => $title, 'type' => 'enum', 'editable' => true, 'bool' => true, 'width' => $w, 'options' => $yesNo];
        $computed = ['sortable' => false, 'filterable' => false];
        $long = ['sortable' => false];

        return [
            // General
            ['key' => 'model', 'label' => 'Modelo', 'type' => 'text', 'editable' => true, 'width' => 120],
            ['key' => 'supplier_sku', 'label' => 'SKU Proveedor', 'title' => 'SKU del proveedor', 'type' => 'text', 'editable' => true, 'width' => 110],
            ['key' => 'slug', 'label' => 'URL Slug', 'type' => 'text', 'editable' => true, 'width' => 180],
            ['key' => 'short_description', 'label' => 'Descripción corta', 'type' => 'text', 'editable' => true, 'width' => 240],
            ['key' => 'description', 'label' => 'Descripción completa', 'type' => 'text', 'editable' => true, 'longText' => true, 'width' => 260] + $long,
            ['key' => 'warranty_text', 'label' => 'Garantía', 'type' => 'text', 'editable' => true, 'width' => 140],
            // Precios e inventario
            ['key' => 'compare_price', 'label' => 'Precio Comp.', 'title' => 'Precio de comparación', 'type' => 'money', 'editable' => true, 'width' => 96],
            $bool('price_includes_tax', 'Incl. IVA', '¿Precio incluye IVA?', 72),
            ['key' => 'shipping_cost', 'label' => 'Costo de envío', 'title' => 'Costo de envío adicional', 'type' => 'money', 'editable' => true, 'width' => 96],
            ['key' => 'free_shipping_threshold', 'label' => 'Envío gratis desde', 'type' => 'money', 'editable' => true, 'width' => 110],
            ['key' => 'units_sold', 'label' => 'Vendidos', 'title' => 'Unidades vendidas', 'type' => 'int', 'width' => 76] + $computed,
            ['key' => 'reorder_point', 'label' => 'Pto. reorden', 'title' => 'Punto de reorden', 'type' => 'int', 'editable' => true, 'width' => 84],
            ['key' => 'lead_time_text', 'label' => 'Tiempo de entrega', 'title' => 'Tiempo de entrega estimado', 'type' => 'text', 'editable' => true, 'width' => 130],
            ['key' => 'weight', 'label' => 'Peso', 'title' => 'Peso (kg)', 'type' => 'money', 'editable' => true, 'width' => 72],
            ['key' => 'height', 'label' => 'Alto', 'title' => 'Alto (cm)', 'type' => 'money', 'editable' => true, 'width' => 72],
            ['key' => 'width', 'label' => 'Ancho', 'title' => 'Ancho (cm)', 'type' => 'money', 'editable' => true, 'width' => 72],
            ['key' => 'length', 'label' => 'Largo', 'title' => 'Largo (cm)', 'type' => 'money', 'editable' => true, 'width' => 72],
            // Organización
            ['key' => 'category_sub', 'label' => 'Subcategoría', 'type' => 'text', 'width' => 130] + $computed,
            ['key' => 'category_child', 'label' => 'Categoría Hija', 'type' => 'text', 'width' => 130] + $computed,
            ['key' => 'tags', 'label' => 'Tags', 'title' => 'Etiquetas (tags)', 'type' => 'text', 'width' => 180] + $long,
            ['key' => 'specifications', 'label' => 'Especificaciones', 'type' => 'text', 'width' => 240] + $long,
            // Tienda
            $bool('publish_on_website', 'Publicado Web', 'Publicar en sitio web', 96),
            $bool('is_featured', 'Destacado', 'Destacado'),
            $bool('is_new', 'Nuevo', 'Nuevo', 64),
            $bool('is_recommended', 'Recomendado', 'Recomendado', 96),
            $bool('show_in_merchant_center', 'Merchant Center', 'Google Merchant Center', 110),
            $bool('accepts_msi', 'Acepta MSI', 'Acepta meses sin intereses', 84),
            // SEO y redes
            ['key' => 'seo_title', 'label' => 'Título SEO', 'type' => 'text', 'editable' => true, 'width' => 200],
            ['key' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'text', 'editable' => true, 'width' => 240],
            ['key' => 'seo_keywords', 'label' => 'Keywords SEO', 'type' => 'text', 'editable' => true, 'width' => 180],
            ['key' => 'og_title', 'label' => 'Título Social', 'title' => 'Título Social (Open Graph)', 'type' => 'text', 'editable' => true, 'width' => 200],
            ['key' => 'og_description', 'label' => 'Descripción Social', 'title' => 'Descripción Social (Open Graph)', 'type' => 'text', 'editable' => true, 'width' => 240],
            ['key' => 'og_image', 'label' => 'Imagen Social (URL)', 'type' => 'text', 'editable' => true, 'width' => 200],
            ['key' => 'og_image_alt', 'label' => 'ALT de imagen OG', 'type' => 'text', 'editable' => true, 'width' => 160],
            ['key' => 'cover_image_url', 'label' => 'Imagen de portada', 'title' => 'Imagen de portada (URL)', 'type' => 'text', 'width' => 200],
            ['key' => 'cover_image_alt', 'label' => 'ALT de portada', 'type' => 'text', 'editable' => true, 'width' => 160],
            ['key' => 'gallery_alts', 'label' => 'ALT de imágenes', 'title' => 'ALT de imágenes de la galería', 'type' => 'text', 'width' => 200] + $computed,
            ['key' => 'canonical_url', 'label' => 'URL Canónica', 'type' => 'text', 'editable' => true, 'width' => 200],
            ['key' => 'faqs', 'label' => 'FAQ', 'title' => 'Preguntas frecuentes (FAQ)', 'type' => 'text', 'width' => 240] + $long,
        ];
    }

    /** Texto plano de un valor largo (HTML, arreglo o JSON) recortado para la celda. */
    private static function preview(mixed $value): string
    {
        if (is_string($value) && $value !== '' && ($value[0] === '[' || $value[0] === '{')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }
        if (is_array($value)) {
            $value = implode(' · ', array_filter(array_map(function ($item) {
                if (!is_array($item)) {
                    return trim((string) $item);
                }
                if (isset($item['question'])) {
                    return trim($item['question'] . ' ' . ($item['answer'] ?? ''));
                }
                if (isset($item['key'])) {
                    return trim($item['key'] . ': ' . ($item['value'] ?? ''));
                }

                return implode(' ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $item));
            }, $value), fn ($s) => $s !== ''));
        }
        $text = html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>'], [' <br', ' </p>', ' </li>'], (string) $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return Str::limit($text, self::TEXT_PREVIEW);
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
    private ?array $categoryChainCache = null;

    /** [id => «Padre › Hijo»] para todas las categorías, sin N+1. */
    private function categoryPaths(): array
    {
        return $this->categoryPathCache ??= array_map(fn ($parts) => implode(' › ', $parts), $this->categoryChains());
    }

    /** [id => ['Raíz', 'Sub', 'Hija']] (cadena de ancestros, de la raíz a la categoría), una sola consulta. */
    private function categoryChains(): array
    {
        if ($this->categoryChainCache !== null) {
            return $this->categoryChainCache;
        }
        $all = Category::query()->get(['id', 'name', 'parent_id'])->keyBy('id');
        $chains = [];
        foreach ($all as $id => $cat) {
            $parts = [$cat->name];
            $node = $cat;
            $guard = 0;
            while ($node->parent_id && isset($all[$node->parent_id]) && $guard++ < 5) {
                $node = $all[$node->parent_id];
                array_unshift($parts, $node->name);
            }
            $chains[$id] = $parts;
        }

        return $this->categoryChainCache = $chains;
    }

    /** Valores de las columnas extra (extraColumns) de una fila. */
    private function extraValues(Products $p, array $unitsSold, array $categoryChain): array
    {
        $num = fn ($v) => $v !== null && $v !== '' ? (float) $v : null;
        $text = fn ($v) => $v !== null && $v !== '' ? (string) $v : '';

        $row = [
            'units_sold'      => (int) ($unitsSold[$p->id] ?? 0),
            'category_sub'    => $categoryChain[1] ?? '',
            'category_child'  => $categoryChain[2] ?? '',
            'gallery_alts'    => Str::limit($p->images->pluck('alt_text')->filter(fn ($a) => trim((string) $a) !== '')->implode(' · '), self::TEXT_PREVIEW),
        ];
        foreach (['compare_price', 'shipping_cost', 'free_shipping_threshold', 'weight', 'height', 'width', 'length'] as $k) {
            $row[$k] = $num($p->getAttribute($k));
        }
        foreach (['price_includes_tax', 'publish_on_website', 'is_featured', 'is_new', 'is_recommended', 'show_in_merchant_center', 'accepts_msi'] as $k) {
            $row[$k] = $p->getAttribute($k) ? '1' : '0';
        }
        foreach (['model', 'supplier_sku', 'slug', 'short_description', 'warranty_text', 'lead_time_text', 'seo_title', 'seo_description',
            'seo_keywords', 'og_title', 'og_description', 'og_image', 'og_image_alt', 'cover_image_url', 'cover_image_alt', 'canonical_url'] as $k) {
            $row[$k] = $text($p->getAttribute($k));
        }
        foreach (self::LONG_TEXT_COLUMNS as $k) {
            $row[$k] = self::preview($p->getAttribute($k));
        }
        // SKU de proveedor: el del proveedor principal (donde lo guardan la ficha y la importación);
        // el campo viejo products.supplier_sku solo si el producto aún no tiene uno en su proveedor.
        $pivotSku = $p->relationLoaded('suppliers')
            ? trim((string) ($p->suppliers
                ->sortBy(fn ($s) => [-(int) $s->pivot->is_primary, (int) $s->pivot->id])
                ->first(fn ($s) => trim((string) $s->pivot->sku) !== '')?->pivot->sku ?? ''))
            : '';
        if ($pivotSku !== '') {
            $row['supplier_sku'] = $pivotSku;
        }

        return $row;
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

    /**
     * Guarda la edición en celda del Índice (DataTable). Mismo guardado y validación celda por celda
     * que la Edición masiva; la ruta además exige el permiso «Productos: editar en DataTable».
     */
    /** Texto completo de una celda larga (la hoja solo trae un resumen) para editarla en el editor grande. */
    public function cellText(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => 'required|integer', 'key' => 'required|in:description']);
        $product = Products::findOrFail($data['id']);

        return response()->json(['value' => (string) $product->getAttribute($data['key'])]);
    }

    public function saveCells(Request $request)
    {
        return app(\App\Http\Controllers\Backend\ProductController::class)->bulkEditSave($request);
    }

    private function can(string $module, string $action): bool
    {
        $user = auth()->user();

        return $user && method_exists($user, 'hasPermission') && $user->hasPermission($module, $action);
    }
}
