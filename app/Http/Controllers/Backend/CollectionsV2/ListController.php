<?php

namespace App\Http\Controllers\Backend\CollectionsV2;

use App\Http\Controllers\Controller;
use App\Models\Collection as Coll;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Colecciones v2 — «Índice de colecciones» (Ecommerce-collections.dc.html, aprobado el 26 dic 2026): hoja ALV, filtros
 * (Buscar, Tipo, Estado), variantes, indicadores, lote (Activar, Desactivar, Eliminar) y menú de fila (Productos de la
 * colección, Editor en vivo, Ver en el sitio). Sin importar ni exportar.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'collections-v2';

    public function index(Request $request)
    {
        $base = url('/admin/colecciones-v2');
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Colecciones',
            'noun' => ['one' => 'colección', 'many' => 'colecciones'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar colección por nombre o slug…'],
                ['key' => 'type', 'label' => 'Tipo de colección', 'all' => 'Todos los tipos', 'options' => [['value' => 'manual', 'label' => 'Manual'], ['value' => 'automatic', 'label' => 'Automática']]],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => [['value' => 'on', 'label' => 'Activas'], ['value' => 'off', 'label' => 'Inactivas']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las colecciones por orden', 'query' => new \stdClass()],
                ['slug' => 'automaticas', 'name' => 'Automáticas activas', 'desc' => 'Se llenan solas por condiciones', 'query' => ['type' => 'automatic', 'est' => 'on']],
                ['slug' => 'manuales', 'name' => 'Manuales', 'desc' => 'Productos elegidos a mano', 'query' => ['type' => 'manual']],
            ],
            'kpis' => self::kpis(),
            'bulk' => [
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => ['collections', 'edit']],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => ['collections', 'edit']],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['collections', 'delete']],
            ],
            'emptyText' => 'Aún no hay colecciones. Agrega la primera con «Nueva colección».',
            'urls' => [
                'data' => route('admin.collections-v2.data'),
                'layouts' => route('admin.collections-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.collections-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.collections-v2.bulk'),
                'deps' => route('admin.collections-v2.dependencies'),
                'destroy' => route('admin.collections-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Colecciones',
            'index' => 'Índice de colecciones',
            'subtitle' => 'Agrupaciones de productos para la tienda: manuales (eliges los productos) o automáticas (por condiciones).',
            'classic' => route('admin.collections.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva colección', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['collections', 'create'], 'href' => route('admin.collections-v2.create'), 'tooltip' => 'Nueva colección'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['collections', 'edit'], 'tooltip' => 'Editar la colección'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['collections', 'create'], 'tooltip' => 'Nueva colección a partir de la seleccionada (queda inactiva)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['collections', 'delete'], 'tooltip' => 'Eliminar (los productos no se borran; pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por nombre o slug'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $can = ['edit' => Grid::can('collections', 'edit'), 'create' => Grid::can('collections', 'create'), 'delete' => Grid::can('collections', 'delete')];
        $all = Coll::with(ProductCount::relations())->withCount('manualProducts')->orderBy('sort_order')->orderBy('name')->get();
        $counts = ProductCount::for($all);
        $rows = $all->toBase()->map(fn (Coll $c) => self::row($c, $counts[$c->id], $can));
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'name' => 'name', 'slug' => 'slug', 'type' => 'type_label', 'cont' => 'cont_label', 'prods' => 'prods', 'ord' => 'ord', 'est' => 'est_label',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Activas', 'value' => (string) $rows->where('est', 'on')->count()]],
            'kpis' => self::kpis(),
        ]);
    }

    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);
        $on = $data['action'] === 'activate';
        $n = 0;
        foreach (Coll::whereIn('id', $data['ids'])->get() as $c) {
            if ((bool) $c->is_active !== $on) {
                $c->update(['is_active' => $on]);
                $n++;
            }
        }
        $total = count($data['ids']);

        return response()->json([
            'ok' => true, 'done' => $n,
            'message' => $total === 1
                ? ($on ? 'Colección activada: su página ya es pública.' : 'Colección desactivada: su página deja de ser pública.')
                : $n . ' ' . ($n === 1 ? 'colección' : 'colecciones') . ($on ? ' activadas.' : ' desactivadas.') . ($n < $total ? ' Las demás ya estaban así.' : ''),
        ]);
    }

    public static function kpis(): array
    {
        $r = Coll::query()->toBase()->selectRaw("count(*) total, sum(type = 'manual') man, sum(is_active = 1) act")->first();
        $total = (int) $r->total;

        return [
            ['key' => 'total', 'label' => 'TOTAL', 'value' => (string) $total, 'desc' => 'Todas las colecciones', 'filter' => new \stdClass()],
            ['key' => 'manual', 'label' => 'MANUALES', 'value' => (string) (int) $r->man, 'desc' => 'Productos elegidos a mano', 'color' => '#c2410c', 'filter' => ['type' => 'manual']],
            ['key' => 'auto', 'label' => 'AUTOMÁTICAS', 'value' => (string) ($total - (int) $r->man), 'desc' => 'Por condiciones', 'color' => '#1d4ed8', 'filter' => ['type' => 'automatic']],
            ['key' => 'on', 'label' => 'ACTIVAS', 'value' => (string) (int) $r->act, 'desc' => 'Visibles en la tienda', 'color' => '#15803d', 'filter' => ['est' => 'on']],
        ];
    }

    public static function row(Coll $c, int $prods, array $can): array
    {
        $show = route('admin.collections-v2.show', $c->id);
        $shows = $c->showsProducts();
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($can['edit']) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
        }
        if ($can['create']) {
            $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.collections-v2.create', ['copy' => $c->id])];
        }
        $menu[] = ['id' => '-'];
        $menu[] = ['id' => 'products', 'label' => 'Productos de la colección', 'url' => $show . '?tab=productos', 'disabled' => $shows ? null : 'Es de solo texto: no lista productos'];
        if ($can['edit']) {
            $menu[] = ['id' => 'live', 'label' => 'Editor en vivo', 'url' => route('admin.collections.live-editor', $c->id)];
        }
        $menu[] = ['id' => 'site', 'label' => 'Ver en el sitio', 'url' => url('/coleccion/' . $c->slug), 'blank' => true, 'disabled' => $c->is_active ? null : 'Está inactiva: su página no es pública'];
        if ($can['edit']) {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'toggle', 'label' => $c->is_active ? 'Desactivar' : 'Activar', 'action' => 'post', 'post' => route('admin.collections-v2.bulk'),
                'body' => ['action' => $c->is_active ? 'deactivate' : 'activate', 'ids' => [$c->id]]];
        }
        if ($can['delete']) {
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }
        $auto = $c->type !== 'manual';

        return [
            'id' => $c->id,
            'name' => $c->name,
            'sku' => $c->slug,
            'slug' => $c->slug,
            'type' => $auto ? 'automatic' : 'manual',
            'type_label' => $auto ? 'Automática' : 'Manual',
            'type_tone' => $auto ? 'info' : 'brand',
            'cont' => $shows ? 'si' : 'no',
            'cont_label' => $shows ? 'Con productos' : 'Solo texto',
            'cont_tone' => 'neu',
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
        return array_filter($request->only(['q', 'type', 'est']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, (string) ($f['q'] ?? ''));
        foreach (['type', 'est'] as $k) {
            if (isset($f[$k])) {
                $rows = $rows->where($k, (string) $f[$k]);
            }
        }

        return $rows->values();
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 300, 'bold' => true, 'titleKey' => 'name'],
            ['key' => 'slug', 'label' => 'Slug', 'type' => 'text', 'width' => 260, 'mono' => true, 'titleKey' => 'slug', 'visible' => false],
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'enum', 'width' => 120, 'render' => 'pill', 'dot' => false, 'options' => [['value' => 'manual', 'label' => 'Manual'], ['value' => 'automatic', 'label' => 'Automática']]],
            ['key' => 'cont', 'label' => 'Contenido', 'type' => 'enum', 'width' => 130, 'render' => 'pill', 'dot' => false, 'options' => [['value' => 'si', 'label' => 'Con productos'], ['value' => 'no', 'label' => 'Solo texto']]],
            ['key' => 'prods', 'label' => 'Productos', 'type' => 'int', 'width' => 90, 'title' => 'Manual: los elegidos. Automática: los que cumplen sus condiciones y se ven en la tienda'],
            ['key' => 'ord', 'label' => 'Orden', 'type' => 'int', 'width' => 70],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Activa'], ['value' => 'off', 'label' => 'Inactiva']]],
        ]);
    }
}
