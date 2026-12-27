<?php

namespace App\Http\Controllers\Backend\HomeSectionsV2;

use App\Http\Controllers\Controller;
use App\Models\HomeSection;
use App\Models\HomeSectionSlide;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Inicio - Secciones v2 › Slides del slider (Ecommerce-home-sections--slides.dc.html): hoja de los slides de un Slider
 * Principal en el orden en que rotan, con lote (Activar, Desactivar, Mover arriba, Mover abajo, Eliminar).
 */
class SlideListController extends Controller
{
    public const GRID_KEY = 'home-section-slides-v2';

    public function index(Request $request, HomeSection $section)
    {
        self::heroOnly($section);
        $base = route('admin.home-sections-v2.slides.index', $section->id);
        $label = Sections::label($section);
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Slides del slider',
            'noun' => ['one' => 'slide', 'many' => 'slides'],
            'keyCol' => 'title',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por título, badge o enlace…'],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => [['value' => 'on', 'label' => 'Activos'], ['value' => 'off', 'label' => 'Inactivos']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todos los slides, en orden', 'query' => new \stdClass()],
                ['slug' => 'activos', 'name' => 'En rotación', 'desc' => 'Los que se ven en la portada', 'query' => ['est' => 'on']],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'activate', 'label' => 'Activar', 'kind' => 'post', 'action' => 'activate', 'permission' => ['home-sections', 'edit']],
                ['id' => 'deactivate', 'label' => 'Desactivar', 'kind' => 'post', 'action' => 'deactivate', 'permission' => ['home-sections', 'edit']],
                ['id' => 'up', 'label' => 'Mover arriba', 'kind' => 'post', 'action' => 'up', 'permission' => ['home-sections', 'edit']],
                ['id' => 'down', 'label' => 'Mover abajo', 'kind' => 'post', 'action' => 'down', 'permission' => ['home-sections', 'edit']],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['home-sections', 'delete']],
            ],
            'emptyText' => 'Aún no hay slides. Agrega el primero con «Nuevo slide».',
            'urls' => [
                'data' => route('admin.home-sections-v2.slides.data', $section->id),
                'layouts' => route('admin.home-sections-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.home-sections-v2.slides.create', $section->id) . '?copy=__ID__',
                'bulk' => route('admin.home-sections-v2.slides.bulk', $section->id),
                'deps' => route('admin.home-sections-v2.slides.dependencies', $section->id),
                'destroy' => route('admin.home-sections-v2.slides.destroy', $section->id),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce › Inicio - Secciones',
            'title' => 'Slides del slider',
            'index' => 'Slides de «' . $label . '»',
            'subtitle' => 'Slides de «' . $label . '», en el orden en que rotan' . ($section->is_active ? '.' : '. La sección está inactiva: hoy el slider no se ve en el sitio.'),
            'classic' => route('admin.home-sections.slides.view', $section->id),
            'actions' => [
                ['id' => 'create', 'label' => 'Nuevo slide', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['home-sections', 'create'], 'href' => route('admin.home-sections-v2.slides.create', $section->id), 'tooltip' => 'Nuevo slide'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['home-sections', 'edit'], 'tooltip' => 'Editar el slide'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['home-sections', 'create'], 'tooltip' => 'Nuevo slide a partir del seleccionado (queda inactivo)'],
                ['id' => 'parent', 'label' => 'Ver la sección', 'icon' => 'layout', 'group' => 2, 'href' => route('admin.home-sections-v2.show', $section->id), 'tooltip' => 'Volver a la sección «' . $label . '»'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['home-sections', 'delete'], 'tooltip' => 'Eliminar (la imagen sigue en Galería)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por título, badge o enlace'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request, HomeSection $section): JsonResponse
    {
        self::heroOnly($section);
        $f = self::fieldFilters($request);
        $rows = Grid::search(self::rows($section), (string) ($f['q'] ?? ''));
        if (isset($f['est'])) {
            $rows = $rows->where('est', $f['est'])->values();
        }
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, ['ord' => 'ord', 'title' => 'title', 'hl' => 'hl', 'badge' => 'badge', 'link' => 'link', 'est' => 'est_label']);

        return Grid::respond($rows, $request, ['totals' => [['label' => 'En rotación', 'value' => (string) $rows->where('est', 'on')->count()]]]);
    }

    public function bulk(Request $request, HomeSection $section): JsonResponse
    {
        self::heroOnly($section);
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'up', 'down'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);
        $all = HomeSectionSlide::where('home_section_id', $section->id)->whereIn('id', $data['ids'])->get();
        if ($all->isEmpty()) {
            return response()->json(['message' => 'Los slides ya no existen.'], 422);
        }
        $one = $all->count() === 1;
        if (in_array($data['action'], ['up', 'down'], true)) {
            $up = $data['action'] === 'up';
            $ids = self::order($section);
            $new = Sections::shift($ids, $all->modelKeys(), $up);
            if ($new === $ids) {
                return response()->json(['ok' => true, 'done' => 0, 'message' => 'Ya está hasta ' . ($up ? 'arriba.' : 'abajo.')]);
            }
            $res = $this->saveOrder($section, $new);

            return $res->getStatusCode() !== 200 ? $res : response()->json(['ok' => true, 'done' => $all->count(), 'message' => $one
                ? 'Ahora es el slide ' . (array_search($all->first()->id, $new, true) + 1) . ' de ' . count($new) . '.' : $all->count() . ' slides movidos.']);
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

        return response()->json(['ok' => true, 'done' => $n, 'message' => $one
            ? ($on ? 'Slide activado: entra en la rotación.' : 'Slide desactivado: sale de la rotación y conserva textos e imagen.')
            : Sections::n($n, 'slide', 'slides') . ($on ? ($n === 1 ? ' activado.' : ' activados.') : ($n === 1 ? ' desactivado.' : ' desactivados.')) . ($n < $all->count() ? ' Los demás ya estaban así.' : '')]);
    }

    /** Orden completo desde la pestaña Slides (arrastrar o flechas). */
    public function reorder(Request $request, HomeSection $section): JsonResponse
    {
        self::heroOnly($section);
        $data = $request->validate(['order' => ['required', 'array', 'min:1', 'max:500'], 'order.*' => ['integer', 'distinct']]);
        $new = array_map('intval', $data['order']);
        $now = self::order($section);
        if (count($new) !== count($now) || array_diff($now, $new)) {
            return response()->json(['message' => 'La lista de slides cambió mientras tanto. Actualiza la página e inténtalo de nuevo.'], 422);
        }
        $res = $this->saveOrder($section, $new);

        return $res->getStatusCode() !== 200 ? $res : response()->json(['ok' => true, 'message' => 'Orden de los slides guardado.']);
    }

    private function saveOrder(HomeSection $section, array $ids): JsonResponse
    {
        return DB::transaction(fn () => app(ClassicSections::class)->reorderSlides(new Request(['order' => $ids]), (string) $section->id));
    }

    public static function order(HomeSection $section): array
    {
        return HomeSectionSlide::where('home_section_id', $section->id)->orderBy('sort_order')->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    public static function heroOnly(HomeSection $section): void
    {
        abort_unless($section->type === 'hero_slider', 404);
    }

    public static function rows(HomeSection $section): Collection
    {
        $can = ['edit' => Grid::can('home-sections', 'edit'), 'create' => Grid::can('home-sections', 'create'), 'delete' => Grid::can('home-sections', 'delete')];
        $all = HomeSectionSlide::where('home_section_id', $section->id)->orderBy('sort_order')->orderBy('id')->get()->toBase();
        $total = $all->count();

        return $all->map(function (HomeSectionSlide $s, int $i) use ($section, $can, $total) {
            $show = route('admin.home-sections-v2.slides.show', [$section->id, $s->id]);
            $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
            if ($can['edit']) {
                $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
            }
            if ($can['create']) {
                $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.home-sections-v2.slides.create', [$section->id, 'copy' => $s->id])];
            }
            $menu[] = ['id' => 'site', 'label' => 'Ver en el sitio', 'url' => route('home'), 'blank' => true, 'disabled' => $s->is_active && $section->is_active ? null : 'No está en rotación'];
            if ($can['edit']) {
                $post = fn (string $id, string $label, ?string $off = null) => ['id' => $id, 'label' => $label, 'action' => 'post', 'post' => route('admin.home-sections-v2.slides.bulk', $section->id), 'body' => ['action' => $id, 'ids' => [$s->id]], 'disabled' => $off];
                array_push($menu, ['id' => '-'], $post('up', 'Mover arriba', $i === 0 ? 'Ya está hasta arriba' : null), $post('down', 'Mover abajo', $i === $total - 1 ? 'Ya está hasta abajo' : null),
                    $post($s->is_active ? 'deactivate' : 'activate', $s->is_active ? 'Desactivar' : 'Activar'));
            }
            if ($can['delete']) {
                $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
            }

            return [
                'id' => $s->id, 'name' => $s->title, 'sku' => '#' . $s->id, 'ord' => $i + 1, 'title' => $s->title, 'hl' => $s->title_highlight ?: '—', 'badge' => $s->badge_text ?: '—',
                'link' => $s->link_url ?: '—', 'thumb' => $s->image_url, 'img' => '',
                'est' => $s->is_active ? 'on' : 'off', 'est_label' => $s->is_active ? 'Activo' : 'Inactivo', 'est_tone' => $s->is_active ? 'ok' : 'neu',
                'url' => $show, 'row_class' => $s->is_active ? '' : 'lgx-row-off', 'menu' => $menu, '_search' => $s->title . ' ' . $s->title_highlight . ' ' . $s->badge_text . ' ' . $s->link_url,
            ];
        });
    }

    private static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'est']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'ord', 'label' => '#', 'type' => 'int', 'width' => 50, 'title' => 'Posición en la rotación'],
            ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 280, 'bold' => true, 'titleKey' => 'title'],
            ['key' => 'img', 'label' => 'Imagen', 'type' => 'text', 'width' => 80, 'render' => 'thumb', 'sortable' => false, 'filterable' => false],
            ['key' => 'hl', 'label' => 'Título resaltado', 'type' => 'text', 'width' => 180],
            ['key' => 'badge', 'label' => 'Badge', 'type' => 'text', 'width' => 130],
            ['key' => 'link', 'label' => 'Enlace', 'type' => 'text', 'width' => 280, 'mono' => true, 'titleKey' => 'link'],
            ['key' => 'est', 'label' => 'Estatus', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Activo'], ['value' => 'off', 'label' => 'Inactivo']]],
        ]);
    }
}
