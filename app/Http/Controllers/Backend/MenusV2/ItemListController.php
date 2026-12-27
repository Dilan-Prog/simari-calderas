<?php

namespace App\Http\Controllers\Backend\MenusV2;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Menús v2 — «Elementos del menú» (Ecommerce-menu--items.dc.html): hoja ALV de un menú en el orden del sitio, con sus
 * subelementos sangrados; filtros (Buscar, Tipo de destino, Estado), variantes, lote (Activar, Desactivar, Mover
 * arriba / abajo, Eliminar) y arrastre por el número de fila (public/js/admin/menus-v2/items-list.js).
 */
class ItemListController extends Controller
{
    public const GRID_KEY = 'menu-items-v2';

    public function index(Request $request, Menu $menu)
    {
        $r = fn (string $name, array $p = []) => route('admin.menus-v2.items.' . $name, ['menu' => $menu->id] + $p);
        $base = $r('index');
        $hidden = MenuCatalog::hiddenReason($menu);
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Elementos del menú',
            'noun' => ['one' => 'elemento', 'many' => 'elementos'],
            'keyCol' => 'title',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY, 50),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por título o URL…'],
                ['key' => 'type', 'label' => 'Tipo de destino', 'all' => 'Todos los tipos', 'options' => self::typeOptions()],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => [['value' => 'on', 'label' => 'Activos'], ['value' => 'off', 'label' => 'Inactivos']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todos los elementos', 'query' => new \stdClass()],
                ['slug' => 'ocultos', 'name' => 'Ocultos', 'desc' => 'Elementos inactivos', 'query' => ['est' => 'off']],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => ['menu', 'edit']],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => ['menu', 'edit']],
                ['id' => 'up', 'label' => 'Mover arriba', 'kind' => 'post', 'action' => 'up', 'permission' => ['menu', 'edit'], 'title' => 'Sube un lugar dentro de su mismo nivel'],
                ['id' => 'down', 'label' => 'Mover abajo', 'kind' => 'post', 'action' => 'down', 'permission' => ['menu', 'edit'], 'title' => 'Baja un lugar dentro de su mismo nivel'],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['menu', 'delete']],
            ],
            'emptyText' => 'Este menú todavía no tiene elementos. Agrega el primero con «Nuevo elemento».',
            'urls' => [
                'data' => $r('data'),
                'layouts' => route('admin.menus-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => $r('create') . '?copy=__ID__',
                'bulk' => $r('bulk'),
                'deps' => $r('dependencies'),
                'destroy' => $r('destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'items' => ['base' => $base, 'reorder' => Grid::can('menu', 'edit') ? $r('reorder') : null],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce › Menús › ' . $menu->name,
            'title' => 'Elementos del menú',
            'index' => 'Elementos de «' . $menu->name . '»',
            'subtitle' => 'Elementos del menú «' . $menu->name . '» (' . MenuCatalog::location($menu->location) . '): enlaces y submenús anidados. '
                . ($hidden ? 'Hoy no se ve en el sitio: ' . $hidden . ' ' : '')
                . ($menu->location === 'header-main' ? 'El encabezado solo muestra los elementos raíz. ' : '')
                . (Grid::can('menu', 'edit') ? 'Arrastra por el número de fila para reordenar.' : ''),
            'classic' => Grid::can('menu', 'edit') ? route('admin.menus.edit', $menu->id) : route('admin.menus.index'),
            'styles' => ['css/admin/menus-v2.css'],
            'scripts' => ['js/admin/menus-v2/items-list.js'],
            'actions' => [
                ['id' => 'menu', 'label' => 'Ver menú', 'icon' => 'list-ordered', 'group' => -1, 'href' => route('admin.menus-v2.show', $menu->id), 'tooltip' => 'Volver al menú «' . $menu->name . '»'],
                ['id' => 'create', 'label' => 'Nuevo elemento', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['menu', 'create'], 'href' => $r('create'), 'tooltip' => 'Nuevo elemento'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['menu', 'edit'], 'tooltip' => 'Editar el elemento'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['menu', 'create'], 'tooltip' => 'Nuevo elemento a partir del seleccionado (queda inactivo y sin subelementos)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['menu', 'delete'], 'tooltip' => 'Eliminar (sus subelementos suben a la raíz; pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por título o URL'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request, Menu $menu): JsonResponse
    {
        $can = ['edit' => Grid::can('menu', 'edit'), 'create' => Grid::can('menu', 'create'), 'delete' => Grid::can('menu', 'delete')];
        $tree = MenuCatalog::tree($menu);
        $dest = MenuCatalog::resolve($tree->map(fn ($n) => $n->item));
        $n = 0;
        $rows = $tree->values()->map(function ($node) use ($menu, $dest, $can, &$n) {
            return self::row($menu, $node, $dest[$node->item->id], $can) + ['_seq' => ++$n];
        });
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        // «Orden» es la posición dentro del padre: ordenar por ella es el orden del menú, no todos los 1 juntos.
        $rows = Grid::sort($rows, $request, ['title' => 'title', 'type' => 'type_label', 'dest' => 'dest', 'parent' => 'parent', 'target' => 'target_label', 'ord' => '_seq', 'est' => 'est_label']);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Activos', 'value' => (string) $rows->where('est', 'on')->count()]],
        ], 50);
    }

    /** Lote y menú de fila: activar, desactivar, mover arriba o abajo ({action, ids}). */
    public function bulk(Request $request, Menu $menu): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'up', 'down'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);

        return MenuCatalog::locked($menu, function () use ($data, $menu) {
            $items = $menu->items()->whereIn('id', $data['ids'])->get();
            $total = $items->count();
            if (! $total) {
                return response()->json(['message' => 'Los elementos ya no existen.'], 422);
            }
            if (in_array($data['action'], ['up', 'down'], true)) {
                $n = ItemMoveController::step($menu, $items, $data['action'] === 'up' ? -1 : 1);
                $msg = $n ? MenuCatalog::n($n, 'elemento movido', 'elementos movidos') . ' hacia ' . ($data['action'] === 'up' ? 'arriba.' : 'abajo.')
                    : 'No se movió nada: ya ' . ($total === 1 ? 'es' : 'son') . ' ' . ($data['action'] === 'up' ? ($total === 1 ? 'el primero' : 'los primeros') : ($total === 1 ? 'el último' : 'los últimos')) . ' de su nivel.';

                return response()->json(['ok' => true, 'done' => $n, 'message' => $msg]);
            }

            $on = $data['action'] === 'activate';
            $changed = $items->filter(fn (MenuItem $i) => (bool) $i->is_active !== $on)->each(fn (MenuItem $i) => $i->update(['is_active' => $on]));
            $n = $changed->count();
            if ($total === 1) {
                $one = $items->first();
                $why = $on ? MenuCatalog::itemHiddenReason($menu, $one) : null;
                $msg = $on ? 'Elemento activado' . ($why ? '. Ojo: todavía no se ve en el sitio. ' . $why : ': ya se ve en el sitio.')
                    : 'Elemento desactivado: se oculta del menú' . (MenuItem::where('parent_id', $one->id)->exists() ? ' con todo y sus subelementos.' : '.');
            } else {
                $msg = MenuCatalog::n($n, 'elemento', 'elementos') . ($on ? ($n === 1 ? ' activado.' : ' activados.') : ($n === 1 ? ' desactivado.' : ' desactivados.')) . ($n < $total ? ' Los demás ya estaban así.' : '');
            }

            return response()->json(['ok' => true, 'done' => $n, 'message' => $msg]);
        });
    }

    private static function row(Menu $menu, object $node, array $dest, array $can): array
    {
        $i = $node->item;
        $p = ['menu' => $menu->id, 'item' => $i->id];
        $show = route('admin.menus-v2.items.show', $p);
        $bulk = route('admin.menus-v2.items.bulk', $menu->id);
        $type = MenuCatalog::type($i);

        $act = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($can['edit']) {
            $act[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
        }
        if ($can['create']) {
            $act[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.menus-v2.items.create', ['menu' => $menu->id, 'copy' => $i->id])];
            if (! $node->parent) {
                $act[] = ['id' => 'child', 'label' => 'Nuevo subelemento', 'url' => route('admin.menus-v2.items.create', ['menu' => $menu->id, 'parent' => $i->id])];
            }
        }
        if ($can['edit']) {
            $act[] = ['id' => '-'];
            // «#anidar-ID» lo atiende items-list.js: abre la ayuda F4 con los padres posibles.
            $act[] = ['id' => 'nest', 'label' => 'Anidar bajo otro elemento', 'url' => '#anidar-' . $i->id,
                'disabled' => $node->kids ? 'Tiene subelementos: solo hay dos niveles' : null];
            foreach (['up' => 'Mover arriba', 'down' => 'Mover abajo'] as $k => $l) {
                $act[] = ['id' => $k, 'label' => $l, 'action' => 'post', 'post' => $bulk, 'body' => ['action' => $k, 'ids' => [$i->id]]];
            }
            $act[] = ['id' => 'toggle', 'label' => $i->is_active ? 'Desactivar' : 'Activar', 'action' => 'post', 'post' => $bulk,
                'body' => ['action' => $i->is_active ? 'deactivate' : 'activate', 'ids' => [$i->id]]];
        }
        if ($can['delete']) {
            $act[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }

        return [
            'id' => $i->id,
            'name' => $i->title,
            'sku' => $i->title,
            'title' => $i->title,
            'indent' => $node->level,
            'type' => $type,
            'type_label' => MenuCatalog::TYPES[$type][0],
            'type_tone' => MenuCatalog::TYPES[$type][1],
            'dest' => $dest['url'] . ($dest['issue'] ? ' · ' . $dest['issue'] : ''),
            'dest_title' => ($dest['name'] ? $dest['name'] . ' · ' : '') . $dest['url'] . ($dest['issue'] ? ' · ' . $dest['issue'] : ''),
            'parent' => $node->parent ? $node->parent->title : '—',
            'parent_id' => $node->parent?->id,
            'target' => $i->target === '_blank' ? '_blank' : '_self',
            'target_label' => $i->target === '_blank' ? 'Nueva pestaña' : 'Misma pestaña',
            'target_tone' => 'neu',
            'ord' => $node->pos,
            'est' => $i->is_active ? 'on' : 'off',
            'est_label' => $i->is_active ? 'Activo' : 'Inactivo',
            'est_tone' => $i->is_active ? 'ok' : 'neu',
            'url' => $show,
            'row_class' => ($i->is_active ? '' : 'lgx-row-off') . ($dest['issue'] ? ' mnx-row-issue' : ''),
            'menu' => $act,
            '_search' => $i->title . ' ' . $dest['url'] . ' ' . $dest['name'],
        ];
    }

    private static function typeOptions(): array
    {
        return collect(MenuCatalog::TYPES)->map(fn ($t, $k) => ['value' => $k, 'label' => $t[0]])->values()->all();
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'type', 'est']), fn ($v) => is_scalar($v) && $v !== '');
    }

    private static function filter(Collection $rows, array $f): Collection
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
            ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 260, 'bold' => true, 'tree' => true, 'titleKey' => 'title'],
            ['key' => 'type', 'label' => 'Tipo de destino', 'type' => 'enum', 'width' => 160, 'render' => 'pill', 'dot' => false, 'options' => self::typeOptions()],
            ['key' => 'dest', 'label' => 'URL', 'type' => 'text', 'width' => 300, 'mono' => true, 'titleKey' => 'dest_title'],
            ['key' => 'parent', 'label' => 'Padre', 'type' => 'text', 'width' => 170],
            ['key' => 'target', 'label' => 'Destino', 'type' => 'enum', 'width' => 130, 'visible' => false, 'render' => 'pill', 'dot' => false, 'options' => [['value' => '_self', 'label' => 'Misma pestaña'], ['value' => '_blank', 'label' => 'Nueva pestaña']]],
            ['key' => 'ord', 'label' => 'Orden', 'type' => 'int', 'width' => 75, 'title' => 'Posición dentro de su mismo nivel'],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 105, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Activo'], ['value' => 'off', 'label' => 'Inactivo']]],
        ]);
    }
}
