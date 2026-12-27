<?php

namespace App\Http\Controllers\Backend\HomeSectionsV2;

use App\Http\Controllers\Controller;
use App\Models\HomeSection;
use App\Services\ProductBlocks;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Inicio - Secciones v2 — «Índice de secciones» (Ecommerce-home-sections.dc.html): hoja ALV con filtros (Buscar, Página,
 * Zona, Tipo, Estado), variantes por página, lote (Activar, Desactivar, Mover arriba, Mover abajo, Eliminar) y «Slides del
 * slider» en el menú de los Slider Principal. El orden solo se mueve dentro de la misma página, como en la clásica.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'home-sections-v2';

    public function index(Request $request)
    {
        $base = url('/admin/inicio-secciones-v2');
        $filters = self::fieldFilters($request);
        $variant = (string) $request->query('variante', '');
        $hasDefault = DB::table('sap_grid_layouts')->where('user_id', auth()->id())->where('grid_key', self::GRID_KEY)->where('is_default', true)->exists();
        if ($variant === '' && ! $filters && ! $hasDefault) {
            $variant = 'inicio'; // abre en la portada, como la clásica
        }
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Inicio - Secciones',
            'noun' => ['one' => 'sección', 'many' => 'secciones'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por nombre, título, badge, colección o destino…'],
                ['key' => 'pagina', 'label' => 'Página', 'all' => 'Todas las páginas', 'options' => self::options(Sections::PAGES)],
                ['key' => 'zone', 'label' => 'Zona', 'all' => 'Todas las zonas', 'options' => [['value' => 'stack', 'label' => 'Pila principal'], ['value' => 'sidebar', 'label' => 'Barra lateral']]],
                ['key' => 'type', 'label' => 'Tipo', 'all' => 'Todos los tipos', 'options' => self::options(Sections::TYPES)],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => [['value' => 'on', 'label' => 'Activas'], ['value' => 'off', 'label' => 'Inactivas']]],
            ],
            'variants' => [
                ['slug' => 'inicio', 'name' => 'Inicio', 'desc' => 'Secciones de la página de inicio', 'query' => ['pagina' => 'home']],
                ['slug' => 'producto', 'name' => 'Página de producto', 'desc' => 'Secciones globales bajo cada producto', 'query' => ['pagina' => 'product']],
                ['slug' => 'plantillas', 'name' => 'Plantillas de producto', 'desc' => 'Bloques reutilizables entre productos', 'query' => ['pagina' => 'product_template']],
                ['slug' => 'coleccion', 'name' => 'Páginas de colección', 'desc' => 'Debajo del listado de las colecciones sin bloques propios', 'query' => ['pagina' => 'collection']],
                ['slug' => 'todas', 'name' => 'Todas las páginas', 'desc' => 'Sin filtro de página', 'query' => new \stdClass()],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => ['home-sections', 'edit']],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => ['home-sections', 'edit']],
                ['id' => 'up', 'label' => 'Mover arriba', 'kind' => 'post', 'action' => 'up', 'permission' => ['home-sections', 'edit'], 'title' => 'Sube un lugar dentro de su página'],
                ['id' => 'down', 'label' => 'Mover abajo', 'kind' => 'post', 'action' => 'down', 'permission' => ['home-sections', 'edit'], 'title' => 'Baja un lugar dentro de su página'],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['home-sections', 'delete']],
            ],
            'emptyText' => 'Aún no hay secciones aquí. Agrega la primera con «Nueva sección».',
            'urls' => [
                'data' => route('admin.home-sections-v2.data'),
                'layouts' => route('admin.home-sections-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.home-sections-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.home-sections-v2.bulk'),
                'deps' => route('admin.home-sections-v2.dependencies'),
                'destroy' => route('admin.home-sections-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => $filters,
            'initialVariant' => $variant,
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Inicio - Secciones',
            'index' => 'Índice de secciones',
            'subtitle' => 'Carruseles, banners y slider del sitio público; también plantillas de producto y secciones de las páginas de colección.',
            'classic' => route('admin.home-sections.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva sección', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['home-sections', 'create'], 'href' => route('admin.home-sections-v2.create'), 'tooltip' => 'Nueva sección'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['home-sections', 'edit'], 'tooltip' => 'Editar la sección'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['home-sections', 'create'], 'tooltip' => 'Nueva sección a partir de la seleccionada (queda inactiva)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['home-sections', 'delete'], 'tooltip' => 'Eliminar (pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por nombre, título, badge, colección o destino'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $can = ['edit' => Grid::can('home-sections', 'edit'), 'create' => Grid::can('home-sections', 'create'), 'delete' => Grid::can('home-sections', 'delete')];
        $counts = ProductBlocks::usageCounts();
        $owners = Sections::owners();
        $pages = array_flip(array_keys(Sections::PAGES));
        $all = HomeSection::withCount('slides')->orderBy('sort_order')->orderBy('id')->get()->sortBy(fn ($s) => $pages[$s->page] ?? 9)->values();
        $sizes = $all->countBy('page');
        $seen = [];
        $rows = $all->toBase()->map(function (HomeSection $s) use (&$seen, $sizes, $counts, $owners, $can) {
            $pos = in_array($s->page, Sections::ORDERED, true) ? $seen[$s->page] = ($seen[$s->page] ?? 0) + 1 : null;

            return self::row($s, $pos, $sizes[$s->page], Sections::use($s, $counts, $owners), $can);
        });
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'ord' => 'ord', 'name' => 'name', 'type' => 'type_label', 'page' => 'page_label', 'zone' => 'zone_label', 'dest' => 'dest', 'use' => 'use', 'badge' => 'badge', 'src' => 'src', 'est' => 'est_label',
        ]);

        return Grid::respond($rows, $request, ['totals' => [['label' => 'Activas', 'value' => (string) $rows->where('est', 'on')->count()]]]);
    }

    /** Lote y menú de fila ({action, ids}): activar, desactivar, mover arriba o abajo un lugar dentro de su página. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'up', 'down'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);
        $all = HomeSection::whereIn('id', $data['ids'])->get();
        if ($all->isEmpty()) {
            return response()->json(['message' => 'Las secciones ya no existen.'], 422);
        }
        if (in_array($data['action'], ['up', 'down'], true)) {
            return $this->move($all, $data['action'] === 'up');
        }
        $on = $data['action'] === 'activate';
        $n = 0;
        DB::transaction(function () use ($all, $on, &$n) {
            foreach ($all as $s) {
                if ((bool) $s->is_active !== $on) {
                    $s->update(['is_active' => $on]);
                    $n++;
                }
            }
        });

        return response()->json([
            'ok' => true, 'done' => $n,
            'message' => $all->count() === 1
                ? ($on ? 'Sección activada: ya se ve en el sitio.' : 'Sección desactivada: deja de verse en el sitio y conserva su configuración.')
                : Sections::n($n, 'sección', 'secciones') . ($on ? ($n === 1 ? ' activada.' : ' activadas.') : ($n === 1 ? ' desactivada.' : ' desactivadas.')) . ($n < $all->count() ? ' Las demás ya estaban así.' : ''),
        ]);
    }

    private function move(Collection $all, bool $up): JsonResponse
    {
        $page = $all->first()->page;
        if ($all->pluck('page')->unique()->count() > 1) {
            return response()->json(['message' => 'Elige secciones de una misma página: cada página tiene su propio orden.'], 422);
        }
        if (! in_array($page, Sections::ORDERED, true)) {
            return response()->json(['message' => 'El orden de los bloques de producto se cambia en la ficha de cada producto.'], 422);
        }
        $ids = Sections::order($page);
        $new = Sections::shift($ids, $all->modelKeys(), $up);
        if ($new === $ids) {
            return response()->json(['ok' => true, 'done' => 0, 'message' => 'Ya está hasta ' . ($up ? 'arriba' : 'abajo') . ' en ' . Sections::PAGES[$page] . '.']);
        }
        $res = DB::transaction(fn () => app(ClassicSections::class)->reorder(new Request(['order' => $new])));
        if ($res->getStatusCode() !== 200) {
            return $res;
        }

        return response()->json(['ok' => true, 'done' => $all->count(), 'message' => $all->count() === 1
            ? 'Ahora está en la posición ' . (array_search($all->first()->id, $new, true) + 1) . ' de ' . count($new) . ' en ' . Sections::PAGES[$page] . '.'
            : Sections::n($all->count(), 'sección movida', 'secciones movidas') . ' en ' . Sections::PAGES[$page] . '.']);
    }

    private static function row(HomeSection $s, ?int $pos, int $total, string $use, array $can): array
    {
        $show = route('admin.home-sections-v2.show', $s->id);
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($can['edit']) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
        }
        if ($can['create']) {
            $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.home-sections-v2.create', ['copy' => $s->id])];
        }
        if ($s->type === 'hero_slider') {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'slides', 'label' => 'Slides del slider (' . $s->slides_count . ')', 'url' => route('admin.home-sections-v2.slides.index', $s->id)];
        }
        if ($can['edit']) {
            $post = fn (string $id, string $label, array $extra = []) => ['id' => $id, 'label' => $label, 'action' => 'post', 'post' => route('admin.home-sections-v2.bulk'), 'body' => ['action' => $id, 'ids' => [$s->id]]] + $extra;
            $menu[] = ['id' => '-'];
            if ($pos) {
                $menu[] = $post('up', 'Mover arriba', ['disabled' => $pos === 1 ? 'Ya está hasta arriba' : null]);
                $menu[] = $post('down', 'Mover abajo', ['disabled' => $pos === $total ? 'Ya está hasta abajo' : null]);
            }
            $menu[] = $post($s->is_active ? 'deactivate' : 'activate', $s->is_active ? 'Desactivar' : 'Activar');
        }
        if ($can['delete']) {
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }
        $label = Sections::label($s);
        $title = trim((string) $s->title);
        $to = Sections::destination($s->heading_link);
        $badge = trim((string) ($s->config['eyebrow'] ?? ''));
        $src = (string) $s->productSourceLabel();

        return [
            'id' => $s->id, 'name' => $label, 'sku' => '#' . $s->id,
            'ord' => $pos,
            'type' => $s->type, 'type_label' => Sections::TYPES[$s->type] ?? $s->type, 'type_tone' => 'neu',
            'page' => $s->page, 'page_label' => Sections::PAGES[$s->page] ?? $s->page, 'page_tone' => 'neu',
            'zone' => $s->zone ?: 'stack', 'zone_label' => Sections::ZONES[$s->zone ?: 'stack'] ?? $s->zone, 'zone_tone' => $s->zone === 'sidebar' ? 'info' : 'neu',
            'dest' => $title === '' && $to === '—' ? '—' : ($title ?: 'Sin título') . ' → ' . $to,
            'use' => $use,
            'badge' => $badge ?: '—', 'src' => $src ?: '—',
            'est' => $s->is_active ? 'on' : 'off', 'est_label' => $s->is_active ? 'Activa' : 'Inactiva', 'est_tone' => $s->is_active ? 'ok' : 'neu',
            'url' => $show, 'row_class' => $s->is_active ? '' : 'lgx-row-off', 'menu' => $menu,
            '_search' => implode(' ', [$label, $title, $badge, $src, $to]),
        ];
    }

    /** La página se filtra con «pagina»: «page» es el número de página de la hoja. */
    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'pagina', 'zone', 'type', 'est']), fn ($v, $k) => is_scalar($v) && $v !== '' && ! ($k === 'pagina' && ! isset(Sections::PAGES[$v])), ARRAY_FILTER_USE_BOTH);
    }

    private static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, (string) ($f['q'] ?? ''));
        foreach (['pagina' => 'page', 'zone' => 'zone', 'type' => 'type', 'est' => 'est'] as $k => $col) {
            if (isset($f[$k])) {
                $rows = $rows->where($col, (string) $f[$k]);
            }
        }

        return $rows->values();
    }

    private static function options(array $map): array
    {
        return array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($map), $map);
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'ord', 'label' => 'Orden', 'type' => 'int', 'width' => 70, 'title' => 'Posición dentro de su página'],
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 260, 'bold' => true, 'titleKey' => 'name'],
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'enum', 'width' => 170, 'render' => 'pill', 'dot' => false, 'options' => self::options(Sections::TYPES)],
            ['key' => 'page', 'label' => 'Página', 'type' => 'enum', 'width' => 170, 'render' => 'pill', 'dot' => false, 'options' => self::options(Sections::PAGES)],
            ['key' => 'zone', 'label' => 'Zona', 'type' => 'enum', 'width' => 110, 'render' => 'pill', 'dot' => false, 'options' => self::options(Sections::ZONES)],
            ['key' => 'dest', 'label' => 'Encabezado → Destino', 'type' => 'text', 'width' => 290, 'titleKey' => 'dest'],
            ['key' => 'use', 'label' => 'En uso', 'type' => 'text', 'width' => 160, 'titleKey' => 'use', 'title' => 'Dónde se ve'],
            ['key' => 'src', 'label' => 'Origen de productos', 'type' => 'text', 'width' => 200, 'titleKey' => 'src', 'visible' => false],
            ['key' => 'badge', 'label' => 'Etiqueta superior', 'type' => 'text', 'width' => 160, 'visible' => false],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Activa'], ['value' => 'off', 'label' => 'Inactiva']]],
        ]);
    }
}
