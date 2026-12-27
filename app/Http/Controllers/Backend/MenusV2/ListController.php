<?php

namespace App\Http\Controllers\Backend\MenusV2;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Menús v2 — «Índice de menús» (Ecommerce-menu.dc.html): hoja ALV con filtros (Buscar, Ubicación, Estado), variantes,
 * lote (Activar, Desactivar, Eliminar) y «Editar elementos» en el menú de fila. Sin importar ni exportar.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'menus-v2';

    public function index(Request $request)
    {
        $base = url('/admin/menus-v2');
        $locations = collect(MenuCatalog::LOCATIONS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values()->all();
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Menús',
            'noun' => ['one' => 'menú', 'many' => 'menús'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar menú por nombre…'],
                ['key' => 'loc', 'label' => 'Ubicación', 'all' => 'Todas las ubicaciones', 'options' => array_merge($locations, [['value' => 'header', 'label' => 'Encabezado (los dos)']])],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => [['value' => 'on', 'label' => 'Activos'], ['value' => 'off', 'label' => 'Inactivos']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todos los menús', 'query' => new \stdClass()],
                ['slug' => 'encabezado', 'name' => 'Encabezado', 'desc' => 'Enlace principal y mega-menú', 'query' => ['loc' => 'header']],
                ['slug' => 'pie', 'name' => 'Pie de página', 'desc' => 'Columnas del pie', 'query' => ['loc' => 'footer']],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => ['menu', 'edit']],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => ['menu', 'edit']],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['menu', 'delete']],
            ],
            'emptyText' => 'Aún no hay menús. Agrega el primero con «Nuevo menú».',
            'urls' => [
                'data' => route('admin.menus-v2.data'),
                'layouts' => route('admin.menus-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.menus-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.menus-v2.bulk'),
                'deps' => route('admin.menus-v2.dependencies'),
                'destroy' => route('admin.menus-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Menús',
            'index' => 'Índice de menús',
            'subtitle' => 'Menús del encabezado y del pie de página del sitio público.',
            'classic' => route('admin.menus.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Nuevo menú', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['menu', 'create'], 'href' => route('admin.menus-v2.create'), 'tooltip' => 'Nuevo menú'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['menu', 'edit'], 'tooltip' => 'Editar el menú'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['menu', 'create'], 'tooltip' => 'Nuevo menú con los mismos elementos (queda inactivo)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['menu', 'delete'], 'tooltip' => 'Eliminar el menú y sus elementos (pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por nombre'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $can = ['edit' => Grid::can('menu', 'edit'), 'create' => Grid::can('menu', 'create'), 'delete' => Grid::can('menu', 'delete')];
        $rows = Menu::withCount('items')->orderBy('sort_order')->orderBy('name')->get()->toBase()->map(fn (Menu $m) => self::row($m, $can));
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, ['name' => 'name', 'loc' => 'loc_label', 'items' => 'items', 'ord' => 'ord', 'est' => 'est_label']);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Activos', 'value' => (string) $rows->where('est', 'on')->count()]],
        ]);
    }

    /** Lote y menú de fila: activar o desactivar ({action, ids}), modelo por modelo para que quede en Auditoría. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);
        $on = $data['action'] === 'activate';
        $menus = Menu::whereIn('id', $data['ids'])->get();
        $total = $menus->count();
        if (! $total) {
            return response()->json(['message' => 'Los menús ya no existen.'], 422);
        }
        $changed = $menus->filter(fn (Menu $m) => (bool) $m->is_active !== $on);
        DB::transaction(fn () => $changed->each(fn (Menu $m) => $m->update(['is_active' => $on])));
        $n = $changed->count();

        if ($total === 1) {
            $m = $menus->first();
            $why = $on ? MenuCatalog::hiddenReason($m) : null;
            $msg = $on ? 'Menú activado' . ($why ? '. Ojo: ' . $why : ': ya se ve en el sitio.') : 'Menú desactivado: se oculta del sitio y conserva sus elementos.';
        } else {
            $msg = MenuCatalog::n($n, 'menú', 'menús') . ($on ? ($n === 1 ? ' activado.' : ' activados.') : ($n === 1 ? ' desactivado.' : ' desactivados.')) . ($n < $total ? ' Los demás ya estaban así.' : '');
        }

        return response()->json(['ok' => true, 'done' => $n, 'message' => $msg]);
    }

    public static function row(Menu $m, array $can): array
    {
        $show = route('admin.menus-v2.show', $m->id);
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($can['edit']) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
        }
        if ($can['create']) {
            $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.menus-v2.create', ['copy' => $m->id])];
        }
        $menu[] = ['id' => '-'];
        $menu[] = ['id' => 'items', 'label' => $can['edit'] ? 'Editar elementos' : 'Ver elementos', 'url' => route('admin.menus-v2.items.index', $m->id)];
        if ($can['edit']) {
            $menu[] = ['id' => 'toggle', 'label' => $m->is_active ? 'Desactivar' : 'Activar', 'action' => 'post', 'post' => route('admin.menus-v2.bulk'),
                'body' => ['action' => $m->is_active ? 'deactivate' : 'activate', 'ids' => [$m->id]]];
        }
        if ($can['delete']) {
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }

        return [
            'id' => $m->id,
            'name' => $m->name,
            'sku' => $m->name,
            'loc' => $m->location,
            'loc_label' => MenuCatalog::location($m->location),
            'loc_tone' => $m->location === 'footer' ? 'neu' : 'info',
            'items' => (int) $m->items_count,
            'ord' => (int) $m->sort_order,
            'est' => $m->is_active ? 'on' : 'off',
            'est_label' => $m->is_active ? 'Activo' : 'Inactivo',
            'est_tone' => $m->is_active ? 'ok' : 'neu',
            'url' => $show,
            'row_class' => $m->is_active ? '' : 'lgx-row-off',
            'menu' => $menu,
            '_search' => $m->name . ' ' . MenuCatalog::location($m->location),
        ];
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'loc', 'est']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, (string) ($f['q'] ?? ''));
        if (isset($f['loc'])) {
            $rows = $f['loc'] === 'header' ? $rows->where('loc', '!=', 'footer') : $rows->where('loc', (string) $f['loc']);
        }
        if (isset($f['est'])) {
            $rows = $rows->where('est', (string) $f['est']);
        }

        return $rows->values();
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 280, 'bold' => true, 'mono' => true, 'titleKey' => 'name'],
            ['key' => 'loc', 'label' => 'Ubicación', 'type' => 'enum', 'width' => 270, 'render' => 'pill', 'dot' => false,
                'options' => collect(MenuCatalog::LOCATIONS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values()->all()],
            ['key' => 'items', 'label' => 'Elementos', 'type' => 'int', 'width' => 95, 'title' => 'Elementos del menú, con sus subelementos'],
            ['key' => 'ord', 'label' => 'Orden', 'type' => 'int', 'width' => 80],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 110, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Activo'], ['value' => 'off', 'label' => 'Inactivo']]],
        ]);
    }
}
