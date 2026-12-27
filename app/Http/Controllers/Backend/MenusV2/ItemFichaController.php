<?php

namespace App\Http\Controllers\Backend\MenusV2;

use App\Http\Controllers\Backend\MenuController;
use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Support\LogisticsV2\Grid;
use App\Support\LogisticsV2\History;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Menús v2 — Ficha de un elemento (Crear / Ver / Editar / Copiar) de Ecommerce-menu--items.dc.html: General,
 * Subelementos e Historial. Guarda con MenuController::storeItem / updateItem (pantalla clásica).
 */
class ItemFichaController extends Controller
{
    private const PICK = [
        'category' => 'Elige la categoría.', 'collection' => 'Elige la colección.', 'brand' => 'Elige la marca.',
        'product' => 'Elige el producto.', 'service_page' => 'Elige la página de servicio.',
    ];

    public function create(Request $request, Menu $menu)
    {
        $i = new MenuItem(['is_active' => true, 'target' => '_self', 'linked_entity_type' => 'custom_url']);
        if ($request->filled('copy') && ($src = $menu->items()->find((int) $request->query('copy')))) {
            $i->fill($src->only(['parent_id', 'url', 'target', 'linked_entity_type', 'linked_entity_id']));
            $i->title = mb_substr($src->title, 0, 112) . ' (copia)';
            $i->is_active = false;
        } elseif ($request->filled('parent')) {
            $i->parent_id = $menu->items()->whereNull('parent_id')->whereKey((int) $request->query('parent'))->value('id');
        }

        return $this->render($menu, $i, 'crear');
    }

    public function store(Request $request, Menu $menu): JsonResponse
    {
        $id = MenuCatalog::locked($menu, function () use ($request, $menu) {
            $this->check($request, $menu, null);

            return app(MenuController::class)->storeItem($request, (string) $menu->id)->getData(true)['item']['id'];
        });

        return response()->json(['ok' => true, 'id' => $id, 'message' => 'Elemento creado.', 'redirect' => route('admin.menus-v2.items.show', [$menu->id, $id])]);
    }

    public function show(Menu $menu, MenuItem $item)
    {
        return $this->render($menu, $item, 'ver');
    }

    public function edit(Menu $menu, MenuItem $item)
    {
        return $this->render($menu, $item, 'editar');
    }

    public function update(Request $request, Menu $menu, MenuItem $item): JsonResponse
    {
        MenuCatalog::locked($menu, function () use ($request, $menu, $item) {
            $item->refresh();
            $this->check($request, $menu, $item);
            app(MenuController::class)->updateItem($request, (string) $menu->id, (string) $item->id);
        });

        return response()->json(['ok' => true, 'message' => 'Elemento actualizado.', 'redirect' => route('admin.menus-v2.items.show', [$menu->id, $item->id])]);
    }

    /** Revisa con el mensaje en su campo, limpia lo que no es del tipo elegido y pone el lugar que le toca en su nivel. */
    private function check(Request $request, Menu $menu, ?MenuItem $current): void
    {
        $e = [];
        $text = function (string $k) use ($request) {
            $v = $request->input($k);

            return is_scalar($v) ? trim((string) $v) : '';
        };
        $title = $text('title');
        if ($title === '') {
            $e['title'] = 'El título es obligatorio.';
        } elseif (mb_strlen($title) > 120) {
            $e['title'] = 'El título admite hasta 120 caracteres.';
        }

        $type = $text('link_type');
        $entity = $text('linked_entity_id');
        $page = $text('static_page_route');
        $url = $text('url');
        if (! isset(MenuCatalog::TYPES[$type])) {
            $e['link_type'] = 'Elige el tipo de destino.';
        } elseif (isset(MenuCatalog::ENTITIES[$type])) {
            if ($entity === '') {
                $e['linked_entity_id'] = self::PICK[$type];
            } elseif (! ctype_digit($entity) || ! MenuCatalog::ENTITIES[$type]::whereKey((int) $entity)->exists()) {
                $e['linked_entity_id'] = 'El destino elegido ya no existe. ' . self::PICK[$type];
            }
        } elseif ($type === 'static_page') {
            if (! isset(MenuCatalog::STATIC_PAGES[$page])) {
                $e['static_page_route'] = 'Elige la página.';
            }
        } elseif ($url === '') {
            $e['url'] = 'Con «URL personalizada» la URL es obligatoria.';
        } elseif (mb_strlen($url) > 255) {
            $e['url'] = 'La URL admite hasta 255 caracteres.';
        } elseif (! MenuCatalog::safeUrl($url) && ! ($current && MenuCatalog::type($current) === 'custom_url' && $url === (string) $current->url)) {
            // Una URL de antes con otro formato se puede guardar si no se cambia.
            $e['url'] = 'Escribe una ruta que empiece con / o una dirección completa con https://';
        }

        if (! isset(MenuCatalog::TARGETS[$text('target')])) {
            $e['target'] = 'Elige si se abre en la misma pestaña o en una nueva.';
        }
        $parent = $request->input('parent_id');
        if ($msg = MenuCatalog::parentError($menu, $current, $parent)) {
            $e['parent_id'] = $msg;
        }
        if ($e) {
            throw ValidationException::withMessages($e);
        }

        $parent = $parent === null || $parent === '' ? null : (int) $parent;
        $request->merge([
            'title' => $title,
            'linked_entity_id' => isset(MenuCatalog::ENTITIES[$type]) ? (int) $entity : null,
            'static_page_route' => $type === 'static_page' ? $page : null,
            'url' => $type === 'custom_url' ? $url : null,
            'parent_id' => $parent,
            'sort_order' => $current && $current->parent_id === $parent ? max(0, (int) $current->sort_order) : MenuCatalog::nextOrder($menu, $parent),
        ]);
    }

    private function render(Menu $menu, MenuItem $i, string $mode)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $r = fn (string $name, array $p = []) => route('admin.menus-v2.items.' . $name, ['menu' => $menu->id] + $p);
        $base = $create ? null : $r('show', ['item' => $i->id]);
        $index = $r('index');
        $type = MenuCatalog::type($i);
        $tree = MenuCatalog::tree($menu);
        $node = $create ? null : $tree->get($i->id);
        $dest = MenuCatalog::resolve($tree->map(fn ($n) => $n->item));
        $own = $create ? array_values(MenuCatalog::resolve([$i]))[0] : $dest[$i->id];
        $kids = $create ? collect() : $tree->filter(fn ($n) => $n->parent && $n->parent->id === $i->id);
        $parent = $i->parent_id ? $tree->get($i->parent_id)?->item : null;

        if (! $ro) {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        } else {
            $actions = [
                ['id' => 'create', 'label' => 'Nuevo elemento', 'icon' => 'create', 'group' => 0, 'href' => $r('create'), 'permission' => ['menu', 'create'], 'tooltip' => 'Nuevo elemento'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['menu', 'edit'], 'tooltip' => 'Editar el elemento'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => $r('create', ['copy' => $i->id]), 'permission' => ['menu', 'create'], 'tooltip' => 'Nuevo elemento a partir de este (queda inactivo y sin subelementos)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['menu', 'delete'], 'tooltip' => 'Eliminar (sus subelementos suben a la raíz; pide confirmación)'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ];
        }

        $history = $create ? [] : History::timeline('menu_item', $i->id, MenuHistory::ITEM_LABELS, 'el elemento');
        $tabs = [['key' => 'general', 'label' => 'General']];
        if (! $create) {
            $tabs[] = ['key' => 'subelementos', 'label' => 'Subelementos', 'count' => $kids->count()];
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }
        $band = null;
        if (! $create) {
            if ($own['issue']) {
                $band = [$own['issue'] . '.', 'Quien haga clic en este enlace no llegará a la página. Elige otro destino.'];
            } elseif ($why = MenuCatalog::itemHiddenReason($menu, $i)) {
                $band = ['No se ve en el sitio.', $why];
            }
        }

        $entity = isset(MenuCatalog::ENTITIES[$type]);
        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce › Menús › ' . $menu->name,
            'title' => $create ? 'Nuevo elemento' : $i->title,
            'crumb' => 'Elementos del menú',
            'indexUrl' => $index,
            'classic' => Grid::can('menu', 'edit') ? route('admin.menus.edit', $menu->id) : route('admin.menus.index'),
            'actions' => $actions,
            'pageKey' => $create ? null : 'menu-items-v2-ficha',
            'tabs' => $tabs,
            'band' => $band,
            'head' => [
                'tint' => '#e8effd', 'tileColor' => '#1d4ed8',
                'svg' => 'M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71',
                'eyebrow' => 'ELEMENTO · MENÚ ' . mb_strtoupper($menu->name),
                'name' => $create ? 'Nuevo elemento' : $i->title,
                'status' => $i->is_active ? ['Activo', 'ok'] : ['Inactivo', 'neu'],
                'idLabel' => 'URL', 'id' => $create ? '—' : $own['url'],
                'keys' => [['Padre', $parent ? $parent->title : 'Ninguno (raíz)'], ['Destino', MenuCatalog::TARGETS[$i->target] ?? 'Misma pestaña']],
                'chips' => [['SUBELEMENTOS', (string) $kids->count()], ['ORDEN', $node ? (string) $node->pos : '—']],
            ],
            'panels' => 'admin.menus-v2.item-panels',
            'data' => [
                'menu' => $menu, 'i' => $i, 'ro' => $ro, 'create' => $create, 'type' => $type, 'own' => $own, 'entity' => $entity,
                'kids' => $kids, 'tree' => $tree, 'dest' => $dest, 'history' => $history, 'parent' => $parent, 'isRoot' => ! $i->parent_id,
                'parents' => $ro ? [] : ['' => 'Ninguno (elemento raíz)'] + MenuCatalog::parentOptions($menu, $i->id)->mapWithKeys(fn (MenuItem $p) => [$p->id => $p->title . ($p->is_active ? '' : ' (inactivo)')])->all(),
                'canEdit' => Grid::can('menu', 'edit'), 'canCreate' => Grid::can('menu', 'create'),
                'linkData' => [
                    'targets' => route('admin.menus-v2.targets', '__TYPE__'),
                    'labels' => collect(MenuCatalog::ENTITIES)->map(fn ($c, $k) => MenuCatalog::TYPES[$k][0])->all(),
                    'pages' => collect(MenuCatalog::STATIC_PAGES)->map(fn ($l, $k) => MenuCatalog::path(route($k)))->all(),
                    'url' => $entity ? $own['url'] : '',
                ],
            ],
            'config' => [
                'mode' => $mode, 'id' => $i->id, 'label' => $create ? 'Nuevo elemento' : 'Elemento ' . $i->title,
                'noun' => ['one' => 'elemento', 'many' => 'elementos'],
                'saveUrl' => $create ? $r('store') : $r('update', ['item' => $i->id]),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => $r('dependencies'), 'destroy' => $r('destroy'),
                'tabLabels' => ['general' => 'General'],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }
}
