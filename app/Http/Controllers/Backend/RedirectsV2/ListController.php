<?php

namespace App\Http\Controllers\Backend\RedirectsV2;

use App\Http\Controllers\Controller;
use App\Models\Redirect;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Redirecciones v2 — Vista general «Índice de redirecciones» (hoja ALV compartida de Logística v2): URL anterior →
 * URL nueva con su código (301 permanente / 302 temporal). Las crea solas el cambio de slug de productos y categorías;
 * aquí se buscan, se crean a mano, se editan y se eliminan.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'redirects-v2';

    public const TYPES = ['producto' => 'Producto', 'catalogo' => 'Categoría', 'coleccion' => 'Colección', 'otra' => 'Otra'];

    public function index(Request $request)
    {
        $base = url('/admin/redirecciones-v2');
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Redirecciones',
            'noun' => ['one' => 'redirección', 'many' => 'redirecciones'],
            'keyCol' => 'old_path',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar en la URL anterior o la nueva…'],
                ['key' => 'tipo', 'label' => 'Tipo', 'all' => 'Todos', 'options' => collect(self::TYPES)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values()->all()],
                ['key' => 'cod', 'label' => 'Código', 'all' => 'Todos', 'options' => [['value' => '301', 'label' => '301 · Permanente'], ['value' => '302', 'label' => '302 · Temporal']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las redirecciones', 'query' => new \stdClass()],
                ['slug' => 'productos', 'name' => 'Productos', 'desc' => 'URLs de producto', 'query' => ['tipo' => 'producto']],
                ['slug' => 'categorias', 'name' => 'Categorías', 'desc' => 'URLs de catálogo', 'query' => ['tipo' => 'catalogo']],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['products', 'delete']],
            ],
            'emptyText' => 'Aún no hay redirecciones. Se crean solas al cambiar el slug de un producto o categoría, o agrégala con «Nueva redirección».',
            'urls' => [
                'data' => route('admin.redirects-v2.data'),
                'layouts' => route('admin.redirects-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.redirects-v2.create') . '?copy=__ID__',
                'deps' => route('admin.redirects-v2.dependencies'),
                'destroy' => route('admin.redirects-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'title' => 'Redirecciones',
            'section' => 'Ecommerce',
            'index' => 'Índice de redirecciones',
            'subtitle' => 'URLs anteriores que mandan a la nueva (301): se crean solas al cambiar el slug de un producto o categoría.',
            'classic' => null,
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva redirección', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['products', 'create'], 'href' => route('admin.redirects-v2.create'), 'tooltip' => 'Nueva redirección'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['products', 'edit'], 'tooltip' => 'Editar la redirección'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['products', 'create'], 'tooltip' => 'Nueva redirección a partir de la seleccionada'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['products', 'delete'], 'tooltip' => 'Eliminar: la URL anterior vuelve a dar 404'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar en las URLs'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $canEdit = Grid::can('products', 'edit');
        $canDelete = Grid::can('products', 'delete');
        $rows = Redirect::query()->orderByDesc('updated_at')->orderByDesc('id')->get()->map(fn ($r) => self::row($r, $canEdit, $canDelete));
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'old_path' => 'old_path', 'new_path' => 'new_path', 'tipo' => 'tipo_label', 'code' => 'code', 'updated' => 'updated_sort',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [['label' => 'Redirecciones', 'value' => number_format($rows->count())]],
        ]);
    }

    public static function type(string $path): string
    {
        return match (true) {
            str_starts_with($path, '/producto/') => 'producto',
            str_starts_with($path, '/catalogo/') => 'catalogo',
            str_starts_with($path, '/coleccion') => 'coleccion',
            default => 'otra',
        };
    }

    public static function row(Redirect $r, bool $canEdit, bool $canDelete): array
    {
        $show = route('admin.redirects-v2.show', $r->id);
        $tipo = self::type($r->old_path);
        $target = preg_match('#^https?://#i', $r->new_path) ? $r->new_path : url($r->new_path);
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($canEdit) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
            $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.redirects-v2.create', ['copy' => $r->id])];
        }
        $menu[] = ['id' => 'test', 'label' => 'Probar URL anterior', 'url' => url($r->old_path), 'blank' => true];
        $menu[] = ['id' => 'open', 'label' => 'Abrir URL nueva', 'url' => $target, 'blank' => true];
        if ($canDelete) {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }
        $code = (int) $r->status_code;

        return [
            'id' => $r->id,
            'name' => $r->old_path,
            'sku' => $r->old_path,
            'old_path' => $r->old_path,
            'new_path' => $r->new_path,
            'tipo' => $tipo,
            'tipo_label' => self::TYPES[$tipo],
            'code' => (string) $code,
            'code_label' => $code === 302 ? '302 · Temporal' : '301 · Permanente',
            'code_tone' => $code === 302 ? 'warn' : 'ok',
            'updated' => SapDate::dt($r->updated_at ?: $r->created_at),
            'updated_sort' => optional($r->updated_at ?: $r->created_at)->timestamp ?? 0,
            'url' => $show,
            'menu' => $menu,
            '_search' => $r->old_path . ' ' . $r->new_path,
        ];
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'tipo', 'cod']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, $f['q'] ?? '');
        if (isset(self::TYPES[$f['tipo'] ?? ''])) {
            $rows = $rows->where('tipo', $f['tipo']);
        }
        if (in_array($f['cod'] ?? '', ['301', '302'], true)) {
            $rows = $rows->where('code', $f['cod']);
        }

        return $rows->values();
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'old_path', 'label' => 'URL anterior', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 340, 'mono' => true, 'titleKey' => 'old_path'],
            ['key' => 'new_path', 'label' => 'URL nueva', 'type' => 'text', 'width' => 340, 'mono' => true, 'titleKey' => 'new_path'],
            ['key' => 'tipo', 'label' => 'Tipo', 'type' => 'enum', 'width' => 110, 'options' => collect(self::TYPES)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values()->all()],
            ['key' => 'code', 'label' => 'Código', 'type' => 'enum', 'width' => 140, 'render' => 'pill', 'options' => [['value' => '301', 'label' => '301 · Permanente'], ['value' => '302', 'label' => '302 · Temporal']]],
            ['key' => 'updated', 'label' => 'Actualizada', 'type' => 'text', 'width' => 140, 'mono' => true],
        ]);
    }
}
