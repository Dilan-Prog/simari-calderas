<?php

namespace App\Http\Controllers\Backend\ShippingRulesV2;

use App\Http\Controllers\Controller;
use App\Models\Products;
use App\Models\ShippingRule;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Reglas de Envío v2 — «Índice de reglas de envío» (Ecommerce-shipping-rules.dc.html): hoja ALV con filtros (Buscar,
 * Aplica a, Envío se cotiza aparte, Estado), variantes y lote (Activar, Desactivar, Eliminar). Sin importar ni exportar.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'shipping-rules-v2';

    public function index(Request $request)
    {
        $base = url('/admin/reglas-envio-v2');
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Reglas de Envío',
            'noun' => ['one' => 'regla de envío', 'many' => 'reglas de envío'],
            'keyCol' => 'target',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar marca o categoría…'],
                ['key' => 'scope', 'label' => 'Aplica a', 'all' => 'Marcas y categorías', 'options' => [['value' => 'brand', 'label' => 'Marca'], ['value' => 'category', 'label' => 'Categoría']]],
                ['key' => 'quote', 'label' => 'Envío se cotiza aparte', 'all' => 'Todas', 'options' => [['value' => 'si', 'label' => 'Sí'], ['value' => 'no', 'label' => 'No']]],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => [['value' => 'on', 'label' => 'Activas'], ['value' => 'off', 'label' => 'Inactivas']]],
            ],
            'variants' => [
                ['slug' => 'todas', 'name' => 'Todas las reglas', 'desc' => 'Marcas y categorías', 'query' => new \stdClass()],
                ['slug' => 'marca', 'name' => 'Por marca', 'desc' => 'Reglas de marca', 'query' => ['scope' => 'brand']],
                ['slug' => 'categoria', 'name' => 'Por categoría', 'desc' => 'Reglas de categoría', 'query' => ['scope' => 'category']],
                ['slug' => 'cotizado', 'name' => 'Envío cotizado aparte', 'desc' => 'Sin costo fijo', 'query' => ['quote' => 'si']],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => ['shipping-rules', 'edit']],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => ['shipping-rules', 'edit']],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['shipping-rules', 'delete']],
            ],
            'emptyText' => 'Aún no hay reglas de envío configuradas. Agrega la primera con «Nueva regla de envío».',
            'urls' => [
                'data' => route('admin.shipping-rules-v2.data'),
                'layouts' => route('admin.shipping-rules-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.shipping-rules-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.shipping-rules-v2.bulk'),
                'deps' => route('admin.shipping-rules-v2.dependencies'),
                'destroy' => route('admin.shipping-rules-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Reglas de Envío',
            'index' => 'Índice de reglas de envío',
            'subtitle' => 'Costo de envío y umbral de envío gratis por marca o por categoría. Cada marca o categoría admite una sola regla.',
            'classic' => route('admin.shipping-rules.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva regla de envío', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['shipping-rules', 'create'], 'href' => route('admin.shipping-rules-v2.create'), 'tooltip' => 'Nueva regla de envío'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['shipping-rules', 'edit'], 'tooltip' => 'Editar la regla'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['shipping-rules', 'create'], 'tooltip' => 'Nueva regla con los mismos costos (queda inactiva y sin marca ni categoría)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['shipping-rules', 'delete'], 'tooltip' => 'Eliminar (pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar marca o categoría'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $can = ['edit' => Grid::can('shipping-rules', 'edit'), 'create' => Grid::can('shipping-rules', 'create'), 'delete' => Grid::can('shipping-rules', 'delete')];
        $rules = ShippingRule::with(['brand', 'category'])->get();
        $count = fn (string $col) => Products::whereIn($col, $rules->pluck($col)->filter())->groupBy($col)->selectRaw($col . ' as k, COUNT(*) as n')->pluck('n', 'k');
        $byBrand = $count('brand_id');
        $byCategory = $count('category_id');

        $rows = $rules->map(fn (ShippingRule $r) => self::row($r, (int) ($r->brand_id ? ($byBrand[$r->brand_id] ?? 0) : ($byCategory[$r->category_id] ?? 0)), $can))
            ->sortBy(fn ($r) => ($r['scope'] === 'brand' ? '0' : '1') . Grid::norm($r['target']))->values();
        $rows = self::filter($rows, self::fieldFilters($request));
        // «Se cotiza aparte», «Sin cargo» y «Sin umbral» no son montos: un filtro como «<500» no debe traerlos.
        foreach (['cost', 'free'] as $k) {
            if (is_string($request->input('cf.' . $k)) && $request->input('cf.' . $k) !== '') {
                $rows = $rows->whereNotNull($k)->values();
            }
        }
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, ['scope' => 'scope_label', 'target' => 'target', 'cost' => 'cost', 'free' => 'free', 'prods' => 'prods', 'est' => 'est_label']);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Activas', 'value' => (string) $rows->where('est', 'on')->count()]],
        ]);
    }

    /** Lote y menú de fila: activar o desactivar ({action, ids}). Modelo por modelo, para que se limpie la caché de la tienda y quede en Auditoría. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);
        $on = $data['action'] === 'activate';
        $rules = ShippingRule::whereIn('id', $data['ids'])->get();
        $n = 0;
        foreach ($rules as $r) {
            if ((bool) $r->is_active !== $on) {
                $r->update(['is_active' => $on]);
                $n++;
            }
        }
        $total = $rules->count();
        if (! $total) {
            return response()->json(['message' => 'Las reglas ya no existen.'], 422);
        }

        return response()->json([
            'ok' => true, 'done' => $n,
            'message' => $total === 1
                ? ($on ? 'Regla activada.' : 'Regla desactivada: ya no se aplica al calcular el envío.')
                : $n . ' ' . ($n === 1 ? 'regla' : 'reglas') . ($on ? ($n === 1 ? ' activada.' : ' activadas.') : ($n === 1 ? ' desactivada.' : ' desactivadas.')) . ($n < $total ? ' Las demás ya estaban así.' : ''),
        ]);
    }

    public static function target(ShippingRule $r): string
    {
        return (string) ($r->brand_id ? $r->brand?->name : $r->category?->name);
    }

    public static function label(ShippingRule $r): string
    {
        return ($r->brand_id ? 'Marca ' : 'Categoría ') . self::target($r);
    }

    /**
     * Productos que hoy toman la regla, con la misma precedencia que Cart::shippingGroups(): los que tienen costo de
     * envío propio no la usan, y una regla de categoría cede ante la regla activa de la marca.
     */
    public static function affected(ShippingRule $r)
    {
        return Products::query()
            ->where($r->brand_id ? 'brand_id' : 'category_id', $r->brand_id ?: $r->category_id)
            ->where(fn ($q) => $q->whereNull('shipping_cost')->orWhere('shipping_cost', '<=', 0))
            ->when(! $r->brand_id, function ($q) {
                $brands = ShippingRule::where('is_active', true)->whereNotNull('brand_id')->pluck('brand_id');
                $q->where(fn ($w) => $w->whereNull('brand_id')->orWhereNotIn('brand_id', $brands));
            });
    }

    public static function row(ShippingRule $r, int $prods, array $can): array
    {
        $show = route('admin.shipping-rules-v2.show', $r->id);
        $brand = (bool) $r->brand_id;
        $target = self::target($r);
        $quote = (bool) $r->quote_separately;
        $cost = $quote || $r->shipping_cost === null ? null : (float) $r->shipping_cost;
        $free = $r->free_shipping_threshold === null ? null : (float) $r->free_shipping_threshold;

        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($can['edit']) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
        }
        if ($can['create']) {
            $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.shipping-rules-v2.create', ['copy' => $r->id])];
        }
        if ($can['edit']) {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'toggle', 'label' => $r->is_active ? 'Desactivar' : 'Activar', 'action' => 'post', 'post' => route('admin.shipping-rules-v2.bulk'),
                'body' => ['action' => $r->is_active ? 'deactivate' : 'activate', 'ids' => [$r->id]]];
        }
        if ($can['delete']) {
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }

        return [
            'id' => $r->id,
            'name' => self::label($r),
            'sku' => self::label($r),
            'scope' => $brand ? 'brand' : 'category',
            'scope_label' => $brand ? 'Marca' : 'Categoría',
            'scope_tone' => $brand ? 'brand' : 'info',
            'target' => $target,
            'cost' => $cost,
            'cost_label' => $quote ? 'Se cotiza aparte' : ($cost === null ? 'Sin cargo' : Grid::money($cost)),
            'cost_tone' => $quote ? 'warn' : 'neu',
            'free' => $free,
            'free_label' => $free === null ? 'Sin umbral' : Grid::money($free),
            'free_tone' => 'neu',
            'prods' => $prods,
            'quote' => $quote ? 'si' : 'no',
            'est' => $r->is_active ? 'on' : 'off',
            'est_label' => $r->is_active ? 'Activa' : 'Inactiva',
            'est_tone' => $r->is_active ? 'ok' : 'neu',
            'url' => $show,
            'row_class' => $r->is_active ? '' : 'lgx-row-off',
            'menu' => $menu,
            '_search' => $target,
        ];
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'scope', 'quote', 'est']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, (string) ($f['q'] ?? ''));
        foreach (['scope', 'quote', 'est'] as $k) {
            if (isset($f[$k])) {
                $rows = $rows->where($k, (string) $f[$k]);
            }
        }

        return $rows->values();
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'scope', 'label' => 'Aplica a', 'type' => 'enum', 'width' => 120, 'render' => 'pill', 'options' => [['value' => 'brand', 'label' => 'Marca'], ['value' => 'category', 'label' => 'Categoría']]],
            ['key' => 'target', 'label' => 'Marca / Categoría', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 280, 'bold' => true],
            ['key' => 'cost', 'label' => 'Costo de envío', 'type' => 'money', 'width' => 170, 'render' => 'pill', 'dot' => false],
            ['key' => 'free', 'label' => 'Envío gratis desde', 'type' => 'money', 'width' => 170, 'render' => 'pill', 'dot' => false],
            ['key' => 'prods', 'label' => 'Productos', 'type' => 'int', 'width' => 100, 'visible' => false, 'title' => 'Productos de la marca o categoría'],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 110, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Activa'], ['value' => 'off', 'label' => 'Inactiva']]],
        ]);
    }
}
