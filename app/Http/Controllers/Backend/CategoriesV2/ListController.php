<?php

namespace App\Http\Controllers\Backend\CategoriesV2;

use App\Http\Controllers\Backend\CategoryController;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Redirect;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Categorías v2 — «Índice de categorías» (Ecommerce-categories.dc.html, aprobado el 26 dic 2026): árbol de 3 niveles en
 * hoja ALV, filtros (Buscar, Nivel, Estado), variantes, indicadores, lote (Activar, Desactivar, Mover a otra categoría
 * padre, Eliminar) y menú de fila (Editor en vivo, Filtros técnicos, Ver en el sitio). Sin importar ni exportar.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'categories-v2';

    public const ROOT = 'raiz';

    public function index(Request $request)
    {
        $base = url('/admin/categorias-v2');
        $tree = CategoryTree::all();
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Categorías',
            'noun' => ['one' => 'categoría', 'many' => 'categorías'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por nombre o slug…'],
                ['key' => 'lvl', 'label' => 'Nivel', 'all' => 'Todos los niveles', 'options' => [['value' => '1', 'label' => 'Categorías principales'], ['value' => '2', 'label' => 'Subcategorías'], ['value' => '3', 'label' => 'Categorías hijas']]],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => [['value' => 'on', 'label' => 'Activas'], ['value' => 'off', 'label' => 'Inactivas']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las categorías, en árbol', 'query' => new \stdClass()],
                ['slug' => 'principales', 'name' => 'Solo principales', 'desc' => 'Nivel 1 activas', 'query' => ['lvl' => '1', 'est' => 'on']],
                ['slug' => 'inactivas', 'name' => 'Inactivas por revisar', 'desc' => 'Ocultas en la tienda', 'query' => ['est' => 'off']],
            ],
            'kpis' => self::kpis($tree),
            'bulk' => [
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => ['categories', 'edit']],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => ['categories', 'edit']],
                ['id' => 'move', 'label' => 'Mover a otra categoría padre', 'kind' => 'post', 'action' => 'move', 'permission' => ['categories', 'edit'],
                    'title' => 'Cambia su URL: la anterior redirige sola a la nueva.', 'motivoLabel' => 'Nueva categoría padre', 'motivoBlank' => 'Elige la categoría padre…', 'motivoError' => 'Elige la categoría padre.',
                    'motivos' => $tree->filter(fn ($n) => $n->level < CategoryTree::MAX_LEVEL)->map(fn ($n) => ['value' => (string) $n->cat->id, 'label' => $n->path])->values()
                        ->prepend(['value' => self::ROOT, 'label' => 'Ninguna (categoría principal)'])->all()],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['categories', 'delete']],
            ],
            'emptyText' => 'Aún no hay categorías. Agrega la primera con «Nueva categoría».',
            'urls' => [
                'data' => route('admin.categories-v2.data'),
                'layouts' => route('admin.categories-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.categories-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.categories-v2.bulk'),
                'deps' => route('admin.categories-v2.dependencies'),
                'destroy' => route('admin.categories-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Categorías',
            'index' => 'Índice de categorías',
            'subtitle' => 'Árbol de 3 niveles del catálogo: principal › subcategoría › hija.',
            'classic' => route('admin.categories.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva categoría', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['categories', 'create'], 'href' => route('admin.categories-v2.create'), 'tooltip' => 'Nueva categoría'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['categories', 'edit'], 'tooltip' => 'Editar la categoría'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['categories', 'create'], 'tooltip' => 'Nueva categoría a partir de la seleccionada (queda inactiva)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['categories', 'delete'], 'tooltip' => 'Eliminar (no si tiene subcategorías o productos; pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por nombre o slug'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $can = ['edit' => Grid::can('categories', 'edit'), 'create' => Grid::can('categories', 'create'), 'delete' => Grid::can('categories', 'delete')];
        $tree = CategoryTree::all();
        $counts = CategoryTree::productCounts();
        $rows = $tree->values()->map(fn ($n) => self::row($n, (int) ($counts[$n->cat->id] ?? 0), $can));
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'name' => 'name', 'lvl' => 'lvl', 'parent' => 'parent', 'slug' => 'slug', 'desc' => 'desc', 'prods' => 'prods', 'ord' => 'ord', 'est' => 'est_label',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Activas', 'value' => (string) $rows->where('est', 'on')->count()]],
            'kpis' => self::kpis($tree),
        ]);
    }

    /** Lote: activar, desactivar o mover a otra categoría padre ({action, ids, motivo = id del padre o «raiz»}). */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'move'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'motivo' => ['required_if:action,move', 'nullable', 'string', 'max:20'],
        ], ['action.in' => 'Acción en lote no válida.', 'motivo.required_if' => 'Elige la categoría padre.']);

        if ($data['action'] === 'move') {
            return $this->move($data['ids'], $data['motivo'] === self::ROOT ? null : (int) $data['motivo']);
        }

        $on = $data['action'] === 'activate';
        $n = 0;
        foreach (Category::whereIn('id', $data['ids'])->get() as $c) {
            if ((bool) $c->is_active !== $on) {
                $c->update(['is_active' => $on]);
                $n++;
            }
        }
        $total = count($data['ids']);

        return response()->json([
            'ok' => true, 'done' => $n,
            'message' => $total === 1
                ? ($on ? 'Categoría activada: ya se ve en la tienda.' : 'Categoría desactivada: queda oculta en la tienda.')
                : $n . ' ' . ($n === 1 ? 'categoría' : 'categorías') . ($on ? ' activadas.' : ' desactivadas.') . ($n < $total ? ' Las demás ya estaban así.' : ''),
        ]);
    }

    private function move(array $ids, ?int $parentId): JsonResponse
    {
        $done = 0;
        $skipped = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $tree = CategoryTree::all(); // cada movimiento cambia niveles y rutas
            $c = Category::find($id);
            if (! $c || (int) $c->parent_id === (int) $parentId) {
                continue;
            }
            $error = $parentId ? CategoryTree::parentError($tree, $id, $parentId) : null;
            if (! $error) {
                try {
                    $slug = CategoryController::uniqueSlug($parentId ? Category::find($parentId) : null, $c->slug, $id);
                    DB::transaction(function () use ($c, $parentId, $slug) {
                        $old = $c->slug;
                        $c->update(['parent_id' => $parentId, 'slug' => $slug]);
                        if ($old !== $slug) {
                            Redirect::record('/catalogo/' . $old, '/catalogo/' . $slug);
                        }
                    });
                    $done++;

                    continue;
                } catch (ValidationException $e) {
                    $error = collect($e->errors())->flatten()->first();
                }
            }
            $skipped[] = ['id' => $id, 'label' => $c->name, 'reason' => $error];
        }
        $why = $skipped ? $skipped[0]['label'] . ': ' . $skipped[0]['reason'] : '';
        if (! $done && $skipped) {
            return response()->json(['message' => $why, 'skipped' => $skipped], 422);
        }

        return response()->json([
            'ok' => true, 'done' => $done, 'skipped' => $skipped,
            'message' => ($done === 0 ? 'Ya estaban en esa categoría.' : ($done === 1 ? 'Categoría movida; su URL anterior redirige a la nueva.' : $done . ' categorías movidas; sus URLs anteriores redirigen a las nuevas.'))
                . ($skipped ? ' No se ' . (count($skipped) === 1 ? 'movió ' : 'movieron ' . count($skipped) . ': ') . $why : ''),
        ]);
    }

    public static function kpis(Collection $tree): array
    {
        $on = $tree->filter(fn ($n) => $n->cat->is_active)->count();

        return [
            ['key' => 'total', 'label' => 'TOTAL', 'value' => (string) $tree->count(), 'desc' => 'Los 3 niveles', 'filter' => new \stdClass()],
            ['key' => 'on', 'label' => 'ACTIVAS', 'value' => (string) $on, 'desc' => 'Visibles en /catalogo', 'color' => '#15803d', 'filter' => ['est' => 'on']],
            ['key' => 'off', 'label' => 'INACTIVAS', 'value' => (string) ($tree->count() - $on), 'desc' => 'Ocultas en la tienda', 'color' => '#4b5563', 'filter' => ['est' => 'off']],
        ];
    }

    public static function row(object $n, int $prods, array $can): array
    {
        $c = $n->cat;
        $lvl = min($n->level, CategoryTree::MAX_LEVEL);
        $show = route('admin.categories-v2.show', $c->id);
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($can['edit']) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
        }
        if ($can['create']) {
            $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.categories-v2.create', ['copy' => $c->id])];
        }
        $menu[] = ['id' => '-'];
        if ($can['edit']) {
            $menu[] = ['id' => 'live', 'label' => 'Editor en vivo', 'url' => route('admin.categories.live-editor', $c->id)];
        }
        $menu[] = ['id' => 'filters', 'label' => 'Filtros técnicos', 'url' => $show . '?tab=filtros'];
        $menu[] = ['id' => 'site', 'label' => 'Ver en el sitio', 'url' => url('/catalogo/' . $c->slug), 'blank' => true, 'disabled' => $c->is_active ? null : 'Está inactiva: no se ve en la tienda'];
        if ($can['edit']) {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'toggle', 'label' => $c->is_active ? 'Desactivar' : 'Activar', 'action' => 'post', 'post' => route('admin.categories-v2.bulk'),
                'body' => ['action' => $c->is_active ? 'deactivate' : 'activate', 'ids' => [$c->id]]];
            $menu[] = ['id' => 'move', 'label' => 'Mover a otra categoría padre', 'action' => 'bulk', 'bulk' => 'move'];
        }
        if ($can['delete']) {
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }

        return [
            'id' => $c->id,
            'name' => $c->name,
            'sku' => $c->slug,
            'indent' => $n->level - 1,
            'path' => $n->path,
            'lvl' => (string) $lvl,
            'lvl_label' => CategoryTree::LEVELS[$lvl][0],
            'lvl_tone' => CategoryTree::LEVELS[$lvl][1],
            'parent' => $n->parent?->name ?? '—',
            'slug' => $c->slug,
            'desc' => trim((string) $c->description) ?: '—',
            'prods' => $prods,
            'ord' => (int) $c->sort_order,
            'est' => $c->is_active ? 'on' : 'off',
            'est_label' => $c->is_active ? 'Activa' : 'Inactiva',
            'est_tone' => $c->is_active ? 'ok' : 'neu',
            'url' => $show,
            'row_class' => $c->is_active ? '' : 'lgx-row-off',
            'menu' => $menu,
            '_search' => $c->name . ' ' . $c->slug,
        ];
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'lvl', 'est']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, (string) ($f['q'] ?? ''));
        foreach (['lvl', 'est'] as $k) {
            if (isset($f[$k])) {
                $rows = $rows->where($k, (string) $f[$k]);
            }
        }

        return $rows->values();
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'name', 'label' => 'Categoría', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 260, 'bold' => true, 'tree' => true, 'titleKey' => 'path'],
            ['key' => 'lvl', 'label' => 'Nivel', 'type' => 'enum', 'width' => 120, 'render' => 'pill', 'dot' => false, 'options' => [['value' => '1', 'label' => 'Principal'], ['value' => '2', 'label' => 'Subcategoría'], ['value' => '3', 'label' => 'Hija']]],
            ['key' => 'parent', 'label' => 'Padre', 'type' => 'text', 'width' => 180, 'visible' => false],
            ['key' => 'slug', 'label' => 'Slug', 'type' => 'text', 'width' => 260, 'mono' => true, 'titleKey' => 'slug'],
            ['key' => 'desc', 'label' => 'Descripción', 'type' => 'text', 'width' => 300, 'titleKey' => 'desc'],
            ['key' => 'prods', 'label' => 'Productos', 'type' => 'int', 'width' => 90, 'title' => 'Productos que la tienen como principal o adicional'],
            ['key' => 'ord', 'label' => 'Orden', 'type' => 'int', 'width' => 70],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Activa'], ['value' => 'off', 'label' => 'Inactiva']]],
        ]);
    }
}
