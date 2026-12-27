<?php

namespace App\Http\Controllers\Backend\ServicePagesV2;

use App\Http\Controllers\Controller;
use App\Models\ServicePage;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

/**
 * Páginas de servicio v2 — «Índice de páginas de servicio» (Ecommerce-service-pages.dc.html): árbol hub › categoría ›
 * servicio en hoja ALV, filtros (Buscar, Nivel, Estado), variantes, lote (Activar, Desactivar, Eliminar) y menú de fila
 * (Ir a editor en vivo, Rating y reseñas, Ver en el sitio). Sin importar ni exportar.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'service-pages-v2';

    public const TYPES = ['hub' => ['Hub', 'brand'], 'category' => ['Categoría', 'info'], 'service' => ['Servicio', 'neu']];

    public function index(Request $request)
    {
        $base = url('/admin/servicios-web-v2');
        $perm = fn (string $a) => ['service-pages', $a];
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Páginas de Servicio',
            'noun' => ['one' => 'página de servicio', 'many' => 'páginas de servicio'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por nombre o slug…'],
                ['key' => 'type', 'label' => 'Nivel', 'all' => 'Todos los niveles', 'options' => [['value' => 'hub', 'label' => 'Hub'], ['value' => 'category', 'label' => 'Categorías'], ['value' => 'service', 'label' => 'Servicios']]],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => [['value' => 'on', 'label' => 'Activos'], ['value' => 'off', 'label' => 'Inactivos']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Árbol completo', 'query' => new \stdClass()],
                ['slug' => 'servicios', 'name' => 'Solo servicios', 'desc' => 'Páginas de servicio final', 'query' => ['type' => 'service']],
                ['slug' => 'inactivos', 'name' => 'Inactivos', 'desc' => 'No visibles en el sitio', 'query' => ['est' => 'off']],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => $perm('edit')],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => $perm('edit')],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => $perm('delete')],
            ],
            'emptyText' => 'Aún no hay páginas de servicio. Agrega la primera con «Crear».',
            'urls' => [
                'data' => route('admin.service-pages-v2.data'),
                'layouts' => route('admin.service-pages-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.service-pages-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.service-pages-v2.bulk'),
                'deps' => route('admin.service-pages-v2.dependencies'),
                'destroy' => route('admin.service-pages-v2.destroy'),
                'live' => route('admin.service-pages.live-editor', '__ID__'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $actions = [
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => $perm('create'), 'href' => route('admin.service-pages-v2.create'), 'tooltip' => 'Crear una página de servicio'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => $perm('edit'), 'tooltip' => 'Editar la página de servicio'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => $perm('create'), 'tooltip' => 'Nueva página a partir de la seleccionada (queda inactiva)'],
            ['id' => 'live', 'label' => 'Ir a editor en vivo', 'icon' => 'layout', 'group' => 2, 'enabled' => 'one', 'permission' => $perm('edit'), 'tooltip' => 'Abrir los bloques de la página seleccionada'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => $perm('delete'), 'tooltip' => 'Eliminar (las reseñas quedan sin servicio; pide confirmación)'],
        ];
        if (Route::has('admin.service-reviews-v2.index')) {
            $actions[] = ['id' => 'reviews', 'label' => 'Administrar reseñas', 'icon' => 'star', 'group' => 3, 'href' => route('admin.service-reviews-v2.index'), 'tooltip' => 'Reseñas de todos los servicios'];
        }
        $actions = array_merge($actions, [
            ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por nombre o slug'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
        ]);

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => [
            'section' => 'Ecommerce',
            'title' => 'Páginas de Servicio',
            'index' => 'Índice de páginas de servicio',
            'subtitle' => 'Páginas públicas de servicios en 3 niveles: hub › categoría › servicio.',
            'classic' => route('admin.service-pages.index'),
            'actions' => $actions,
            'scripts' => ['js/admin/sap/service-pages-list.js'],
        ]]);
    }

    public function data(Request $request): JsonResponse
    {
        $can = ['edit' => Grid::can('service-pages', 'edit'), 'create' => Grid::can('service-pages', 'create'), 'delete' => Grid::can('service-pages', 'delete')];
        $counts = ServiceReviews::counts();
        $rows = self::tree()->map(fn ($n) => self::row($n['page'], $n['indent'], $n['hub'], (int) ($counts[$n['page']->id] ?? 0), $can));
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'name' => 'name', 'slug' => 'slug', 'type' => 'type_label', 'parent' => 'parent', 'price' => 'price_n', 'revs' => 'revs', 'ord' => 'ord', 'est' => 'est_label',
        ]);

        return Grid::respond($rows, $request, ['totals' => [['label' => 'Activos', 'value' => (string) $rows->where('est', 'on')->count()]]]);
    }

    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);
        $on = $data['action'] === 'activate';
        $all = ServicePage::whereIn('id', $data['ids'])->get();
        if ($all->isEmpty()) {
            return response()->json(['message' => 'Las páginas ya no existen.'], 422);
        }
        $change = $all->filter(fn ($p) => (bool) $p->is_active !== $on)->each(fn ($p) => $p->update(['is_active' => $on]));
        $n = $change->count();

        return response()->json([
            'ok' => true, 'done' => $n,
            'message' => $all->count() === 1
                ? ($on ? 'Página activada: ya es pública.' : 'Página desactivada: deja de ser pública y conserva sus reseñas y su galería.')
                : $n . ($n === 1 ? ' página' : ' páginas') . ($on ? ' activada' : ' desactivada') . ($n === 1 ? '.' : 's.') . ($n < $all->count() ? ' Las demás ya estaban así.' : ''),
        ]);
    }

    /** Hub, sus categorías con sus servicios y, al final, los servicios sin categoría: [{page, indent, hub}]. */
    public static function tree(): Collection
    {
        $all = ServicePage::orderBy('sort_order')->orderBy('name')->get();
        $byId = $all->keyBy('id');
        $kids = $all->filter(fn ($p) => $p->parent_id && $byId->has($p->parent_id))->groupBy('parent_id');
        $hub = $all->firstWhere('page_type', ServicePage::TYPE_HUB);
        $rank = ['hub' => 0, 'category' => 1, 'service' => 2];
        $roots = $all->reject(fn ($p) => $p->parent_id && $byId->has($p->parent_id))->sortBy(fn ($p) => $rank[$p->page_type] ?? 2, SORT_NUMERIC);
        $out = collect();
        $seen = [];
        $add = function (ServicePage $p, int $indent) use (&$add, &$seen, $out, $kids, $byId, $hub) {
            if (isset($seen[$p->id])) {
                return;
            }
            $seen[$p->id] = true;
            $p->setRelation('parent', $p->parent_id ? $byId->get($p->parent_id) : null);
            $out->push(['page' => $p, 'indent' => $indent, 'hub' => $hub]);
            foreach ($kids[$p->id] ?? [] as $k) {
                $add($k, $indent + 1);
            }
        };
        foreach ($roots as $p) {
            $add($p, $hub && $p->page_type === ServicePage::TYPE_CATEGORY ? 1 : 0);
        }
        foreach ($all as $p) {
            $add($p, 0); // datos viejos en ciclo: ninguna página se pierde de la lista
        }

        return $out;
    }

    /** «Pertenece a»: la categoría del servicio; las categorías cuelgan del hub. */
    public static function parentName(ServicePage $p, ?ServicePage $hub): string
    {
        return $p->parent?->name ?? ($p->page_type === ServicePage::TYPE_CATEGORY && $hub ? $hub->name : '—');
    }

    private static function row(ServicePage $p, int $indent, ?ServicePage $hub, int $revs, array $can): array
    {
        $show = route('admin.service-pages-v2.show', $p->id);
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($can['edit']) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
        }
        if ($can['create']) {
            $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.service-pages-v2.create', ['copy' => $p->id])];
        }
        $menu[] = ['id' => '-'];
        if ($can['edit']) {
            $menu[] = ['id' => 'live', 'label' => 'Ir a editor en vivo', 'url' => route('admin.service-pages.live-editor', $p->id)];
        }
        $menu[] = ['id' => 'rating', 'label' => 'Rating y reseñas', 'url' => $show . '?tab=rating'];
        $menu[] = ['id' => 'site', 'label' => 'Ver en el sitio', 'url' => url($p->publicPath()), 'blank' => true, 'disabled' => $p->is_active ? null : 'Está inactiva: su página no es pública'];
        if ($can['edit']) {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'toggle', 'label' => $p->is_active ? 'Desactivar' : 'Activar', 'action' => 'post', 'post' => route('admin.service-pages-v2.bulk'),
                'body' => ['action' => $p->is_active ? 'deactivate' : 'activate', 'ids' => [$p->id]]];
        }
        if ($can['delete']) {
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }
        [$type, $tone] = self::TYPES[$p->page_type] ?? self::TYPES['service'];
        $price = (float) $p->price;

        return [
            'id' => $p->id, 'name' => $p->name, 'sku' => $p->slug, 'indent' => $indent, 'slug' => $p->slug, 'url_path' => $p->publicPath(),
            'type' => $p->page_type, 'type_label' => $type, 'type_tone' => $tone,
            'parent' => self::parentName($p, $hub),
            'price' => $price > 0 ? 'Desde ' . self::money($price, $p->currency) : '—', 'price_n' => $price > 0 ? $price : null,
            'revs' => $revs, 'ord' => (int) $p->sort_order,
            'est' => $p->is_active ? 'on' : 'off', 'est_label' => $p->is_active ? 'Activo' : 'Inactivo', 'est_tone' => $p->is_active ? 'ok' : 'neu',
            'url' => $show, 'row_class' => $p->is_active ? '' : 'lgx-row-off', 'menu' => $menu,
            '_search' => $p->name . ' ' . $p->slug,
        ];
    }

    /** $8,500 o $8,500.50; en dólares se dice. */
    public static function money(float $n, ?string $currency): string
    {
        return '$' . number_format($n, floor($n) === $n ? 0 : 2) . ($currency && $currency !== 'MXN' ? ' ' . $currency : '');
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
            ['key' => 'name', 'label' => 'Servicio', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 340, 'bold' => true, 'tree' => true, 'titleKey' => 'url_path'],
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'enum', 'width' => 110, 'render' => 'pill', 'dot' => false, 'options' => array_map(fn ($v, $t) => ['value' => $v, 'label' => $t[0]], array_keys(self::TYPES), self::TYPES)],
            ['key' => 'parent', 'label' => 'Pertenece a', 'type' => 'text', 'width' => 210, 'titleKey' => 'parent'],
            ['key' => 'slug', 'label' => 'Slug', 'type' => 'text', 'width' => 260, 'mono' => true, 'titleKey' => 'slug', 'visible' => false],
            ['key' => 'price', 'label' => 'Precio', 'type' => 'text', 'width' => 130],
            ['key' => 'revs', 'label' => 'Reseñas', 'type' => 'int', 'width' => 80, 'title' => 'Reseñas asociadas, visibles u ocultas'],
            ['key' => 'ord', 'label' => 'Orden', 'type' => 'int', 'width' => 70],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Activo'], ['value' => 'off', 'label' => 'Inactivo']]],
        ]);
    }
}
