<?php

namespace App\Http\Controllers\Backend\MenusV2;

use App\Http\Controllers\Backend\MenuController;
use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menús v2 — Ficha (Crear / Ver / Editar / Copiar) de Ecommerce-menu.dc.html: General, Elementos (árbol real) e
 * Historial. Guarda con MenuController (pantalla clásica); aquí se revisa antes para dar el mensaje en su campo.
 */
class FichaController extends Controller
{
    private const MAX_ORDER = 999999;

    public function create(Request $request)
    {
        $m = new Menu(['is_active' => true, 'location' => 'footer', 'sort_order' => (int) Menu::max('sort_order') + 1]);
        $from = $request->filled('copy') ? Menu::withCount('items')->find((int) $request->query('copy')) : null;
        if ($from) {
            $m->fill(['name' => self::copyName($from->name), 'location' => $from->location, 'is_active' => false]);
        }

        return $this->render($m, 'crear', $from);
    }

    public function store(Request $request): JsonResponse
    {
        $this->check($request, null);
        $from = $request->filled('copy_from') ? Menu::find((int) $request->input('copy_from')) : null;
        [$id, $n] = DB::transaction(function () use ($request, $from) {
            $id = app(MenuController::class)->store($request)->getData(true)['menu']['id'];

            return [$id, $from ? MenuCatalog::copyItems($from, Menu::findOrFail($id)) : 0];
        });

        return response()->json([
            'ok' => true, 'id' => $id,
            'message' => 'Menú creado' . ($n ? ' con ' . MenuCatalog::n($n, 'elemento copiado', 'elementos copiados') . '.' : '. Ahora agrega sus elementos.'),
            'redirect' => route('admin.menus-v2.show', ['menu' => $id, 'tab' => 'elementos']),
        ]);
    }

    public function show(Menu $menu)
    {
        return $this->render($menu, 'ver');
    }

    public function edit(Menu $menu)
    {
        return $this->render($menu, 'editar');
    }

    public function update(Request $request, Menu $menu): JsonResponse
    {
        $this->check($request, $menu);
        app(MenuController::class)->update($request, (string) $menu->id);

        return response()->json(['ok' => true, 'message' => 'Menú actualizado.', 'redirect' => route('admin.menus-v2.show', $menu->id)]);
    }

    /**
     * En el encabezado el nombre es un identificador: sin espacios en altas y cambios de nombre (uno que ya los tenía se
     * guarda igual si no se le cambia). En el pie es el título de la columna que ve el cliente, así que ahí sí se permiten.
     */
    private function check(Request $request, ?Menu $current): void
    {
        $e = [];
        $raw = $request->input('name');
        $name = is_scalar($raw) ? trim((string) $raw) : '';
        $request->merge(['name' => $name]);
        if ($name === '') {
            $e['name'] = 'El nombre es obligatorio.';
        } elseif (mb_strlen($name) > 100) {
            $e['name'] = 'El nombre admite hasta 100 caracteres.';
        } elseif ($request->input('location') !== 'footer' && preg_match('/\s/u', $name) && (! $current || $name !== trim($current->name))) {
            $e['name'] = 'En el encabezado usa un identificador sin espacios, p. ej. header-main.';
        } elseif (Menu::where('name', $name)->when($current, fn ($q) => $q->where('id', '!=', $current->id))->exists()) {
            $e['name'] = 'Ya existe un menú con ese nombre.';
        }
        $loc = $request->input('location');
        if (! is_string($loc) || ! isset(MenuCatalog::LOCATIONS[$loc])) {
            $e['location'] = 'Elige la ubicación del menú.';
        }
        $order = $request->input('sort_order');
        if ($order !== null && $order !== '' && (! is_scalar($order) || ! ctype_digit((string) $order) || (int) $order > self::MAX_ORDER)) {
            $e['sort_order'] = 'El orden debe ser un número entero de 0 a ' . self::MAX_ORDER . '.';
        }
        if ($e) {
            throw ValidationException::withMessages($e);
        }
    }

    private static function copyName(string $name): string
    {
        $base = mb_substr(preg_replace('/\s+/u', '-', trim($name)), 0, 88) . '-copia';
        for ($n = 1, $try = $base; Menu::where('name', $try)->exists(); $try = $base . '-' . ++$n);

        return $try;
    }

    private function render(Menu $m, string $mode, ?Menu $from = null)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $base = $create ? null : route('admin.menus-v2.show', $m->id);
        $index = route('admin.menus-v2.index');
        $itemsUrl = $create ? null : route('admin.menus-v2.items.index', $m->id);
        $tree = $create ? ($from ? MenuCatalog::tree($from) : collect()) : MenuCatalog::tree($m);
        $canEdit = Grid::can('menu', 'edit');

        if (! $ro) {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        } else {
            $actions = [
                ['id' => 'create', 'label' => 'Nuevo menú', 'icon' => 'create', 'group' => 0, 'href' => route('admin.menus-v2.create'), 'permission' => ['menu', 'create'], 'tooltip' => 'Nuevo menú'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['menu', 'edit'], 'tooltip' => 'Editar el menú'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.menus-v2.create', ['copy' => $m->id]), 'permission' => ['menu', 'create'], 'tooltip' => 'Nuevo menú con los mismos elementos (queda inactivo)'],
                ['id' => 'items', 'label' => $canEdit ? 'Editar elementos' : 'Ver elementos', 'icon' => 'list-ordered', 'group' => 2, 'href' => $itemsUrl, 'tooltip' => 'Abrir la hoja de elementos del menú'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['menu', 'delete'], 'tooltip' => 'Eliminar el menú y sus elementos (pide confirmación)'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ];
        }

        $history = $create ? [] : MenuHistory::for($m);
        $tabs = [['key' => 'general', 'label' => 'General'], ['key' => 'elementos', 'label' => 'Elementos', 'count' => $tree->count()]];
        if (! $create) {
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }
        $hidden = $create ? null : MenuCatalog::hiddenReason($m);

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $create ? 'Nuevo menú' : $m->name,
            'crumb' => 'Menús',
            'indexUrl' => $index,
            'classic' => $create ? route('admin.menus.index') : ($canEdit ? route('admin.menus.edit', $m->id) : route('admin.menus.index')),
            'actions' => $actions,
            'pageKey' => $create ? null : 'menus-v2-ficha',
            'tabs' => $tabs,
            'band' => $hidden ? ['No se ve en el sitio.', $hidden] : null,
            'head' => [
                'tint' => '#fff4ec', 'tileColor' => '#c2410c',
                'svg' => 'M4 6h16M4 12h16M4 18h16',
                'eyebrow' => 'MENÚ · ' . mb_strtoupper(MenuCatalog::location($m->location)),
                'name' => $create ? 'Nuevo menú' : $m->name,
                'status' => $m->is_active ? ['Activo', 'ok'] : ['Inactivo', 'neu'],
                'idLabel' => 'ID', 'id' => $create ? '—' : 'MENU-' . $m->id,
                'keys' => $create ? [] : [['Ubicación', MenuCatalog::location($m->location)], ['Orden', (string) $m->sort_order]],
                'chips' => [['ELEMENTOS', (string) $tree->count()], ['NIVELES', (string) ($tree->isEmpty() ? 0 : $tree->max('level') + 1)]],
            ],
            'panels' => 'admin.menus-v2.panels',
            'data' => [
                'm' => $m, 'ro' => $ro, 'create' => $create, 'from' => $from, 'tree' => $tree, 'history' => $history, 'itemsUrl' => $itemsUrl,
                'dest' => MenuCatalog::resolve($tree->map(fn ($n) => $n->item)), 'canEdit' => $canEdit, 'canCreate' => Grid::can('menu', 'create'),
            ],
            'config' => [
                'mode' => $mode, 'id' => $m->id, 'label' => $create ? 'Nuevo menú' : 'Menú ' . $m->name,
                'noun' => ['one' => 'menú', 'many' => 'menús'],
                'saveUrl' => $create ? route('admin.menus-v2.store') : route('admin.menus-v2.update', $m->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.menus-v2.dependencies'), 'destroy' => route('admin.menus-v2.destroy'),
                'tabLabels' => ['general' => 'General'],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }
}
