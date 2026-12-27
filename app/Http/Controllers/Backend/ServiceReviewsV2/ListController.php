<?php

namespace App\Http\Controllers\Backend\ServiceReviewsV2;

use App\Http\Controllers\Controller;
use App\Models\ServicePageReview;
use App\Services\ServiceReviewLinker;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Reseñas de servicio v2 — «Índice de reseñas» (Ecommerce-service-pages--reviews.dc.html): todas las reseñas públicas de
 * los servicios, también las que quedaron «Sin servicio». Lote: Mostrar, Ocultar, Eliminar. Sin importar ni exportar.
 */
class ListController extends Controller
{
    public const GRID_KEY = 'service-reviews-v2';

    public function index(Request $request)
    {
        $base = url('/admin/servicios-web-resenas-v2');
        $services = self::serviceOptions();
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Reseñas',
            'noun' => ['one' => 'reseña', 'many' => 'reseñas'],
            'keyCol' => 'who',
            'columns' => self::columns($services),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por cliente, empresa o ciudad…'],
                ['key' => 'svc', 'label' => 'Servicio', 'all' => 'Todos', 'options' => $services],
                ['key' => 'rk', 'label' => 'Calificación', 'all' => 'Todas', 'options' => array_map(fn ($n) => ['value' => (string) $n, 'label' => $n . ($n === 1 ? ' estrella' : ' estrellas')], [5, 4, 3, 2, 1])],
                ['key' => 'origin', 'label' => 'Origen', 'all' => 'Todos', 'options' => [['value' => 'survey', 'label' => 'Encuesta'], ['value' => 'manual', 'label' => 'Manual']]],
                ['key' => 'est', 'label' => 'Visibilidad', 'all' => 'Todas', 'options' => [['value' => 'on', 'label' => 'Visibles'], ['value' => 'off', 'label' => 'Ocultas']]],
            ],
            'variants' => [
                ['slug' => 'estandar', 'name' => 'Estándar', 'desc' => 'Todas las reseñas, en orden', 'query' => new \stdClass()],
                ['slug' => 'ocultas', 'name' => 'Ocultas', 'desc' => 'No se muestran en la página', 'query' => ['est' => 'off']],
                ['slug' => 'sin-servicio', 'name' => 'Sin servicio', 'desc' => 'Por asignar a una página de servicio', 'query' => ['svc' => '0']],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'show', 'label' => 'Mostrar', 'kind' => 'post', 'action' => 'show', 'permission' => ['service-pages', 'edit']],
                ['id' => 'hide', 'label' => 'Ocultar', 'kind' => 'post', 'action' => 'hide', 'permission' => ['service-pages', 'edit']],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['service-pages', 'delete']],
            ],
            'emptyText' => 'Aún no hay reseñas. Agrega la primera con «Nueva reseña» o publica una opinión de cliente.',
            'urls' => [
                'data' => route('admin.service-reviews-v2.data'),
                'layouts' => route('admin.service-reviews-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.service-reviews-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.service-reviews-v2.bulk'),
                'deps' => route('admin.service-reviews-v2.dependencies'),
                'destroy' => route('admin.service-reviews-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Reseñas',
            'index' => 'Índice de reseñas',
            'subtitle' => 'Reseñas de las páginas de servicio: capturadas a mano o publicadas desde opiniones de clientes.',
            'classic' => route('admin.service-pages.index'),
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva reseña', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['service-pages', 'create'], 'href' => route('admin.service-reviews-v2.create'), 'tooltip' => 'Agregar reseña'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['service-pages', 'edit'], 'tooltip' => 'Editar la reseña'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['service-pages', 'create'], 'tooltip' => 'Nueva reseña a partir de una manual (queda oculta)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['service-pages', 'delete'], 'tooltip' => 'Eliminar la reseña (pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por cliente, empresa o ciudad'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $can = ['edit' => Grid::can('service-pages', 'edit'), 'create' => Grid::can('service-pages', 'create'), 'delete' => Grid::can('service-pages', 'delete')];
        $services = Reviews::services();
        $rows = ServicePageReview::with('servicePage.parent')->orderBy('sort_order')->orderBy('id')->get()->toBase()
            ->map(fn (ServicePageReview $r) => self::row($r, $can, $services))
            ->sortBy([['_svc', 'asc'], ['ord', 'asc'], ['id', 'asc']])->values();
        $rows = self::filter($rows, self::fieldFilters($request));
        $rows = Grid::filterColumns($rows, self::columns(self::serviceOptions($services)), $request);
        $rows = Grid::sort($rows, $request, [
            'who' => 'who', 'company' => 'company', 'place' => 'place', 'svc' => 'svc_label', 'rating' => 'rating_n', 'comment' => 'comment',
            'date' => 'date_iso', 'origin' => 'origin_label', 'ver' => 'ver_label', 'ord' => 'ord', 'est' => 'est_label',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [
                ['label' => 'Visibles', 'value' => (string) $rows->where('est', 'on')->count()],
                ['label' => 'Promedio', 'value' => $rows->isEmpty() ? '—' : number_format($rows->avg('rating_n'), 1) . ' ★'],
            ],
        ]);
    }

    /** Lote y menú de fila: mostrar u ocultar ({action, ids}). Una reseña sin servicio no se puede mostrar. */
    public function bulk(Request $request, ServiceReviewLinker $linker): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['show', 'hide'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['action.in' => 'Acción en lote no válida.']);
        $on = $data['action'] === 'show';
        $all = ServicePageReview::whereIn('id', $data['ids'])->get();
        if ($all->isEmpty()) {
            return response()->json(['message' => 'Las reseñas ya no existen.'], 422);
        }
        $orphans = $on ? $all->whereNull('service_page_id') : collect();
        $changed = $all->diff($orphans)->filter(fn (ServicePageReview $r) => (bool) $r->is_visible !== $on);
        DB::transaction(fn () => $changed->each(fn (ServicePageReview $r) => $linker->setVisible($r, $on)));

        $n = $changed->count();
        $k = $orphans->count();
        $msg = $n ? ($n === 1 ? '1 reseña ' . ($on ? 'visible' : 'oculta') : $n . ' reseñas ' . ($on ? 'visibles' : 'ocultas')) . '.' : ($k ? '' : 'Ya estaban así: no hubo cambios.');
        if ($k) {
            $msg = trim($msg . ' ' . ($k === 1 ? '«' . $orphans->first()->customer_name . '» no tiene servicio: elígele uno para mostrarla.' : $k . ' no tienen servicio: elígeles uno para mostrarlas.'));
        }
        $skipped = $orphans->map(fn ($r) => ['id' => $r->id, 'label' => $r->customer_name, 'reason' => 'No tiene servicio'])->values();

        return response()->json(['ok' => $n > 0 || ! $k, 'done' => $n, 'skipped' => $skipped, 'message' => $msg], $n === 0 && $k ? 422 : 200);
    }

    private static function row(ServicePageReview $r, array $can, array $services): array
    {
        $show = route('admin.service-reviews-v2.show', $r->id);
        $survey = Reviews::fromSurvey($r);
        $on = Reviews::visible($r);
        $site = Reviews::siteUrl($r);
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($can['edit']) {
            $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
        }
        if ($can['create'] && ! $survey) {
            $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.service-reviews-v2.create', ['copy' => $r->id])];
        }
        $menu[] = ['id' => 'site', 'label' => 'Ver en el sitio', 'url' => $site ?? '#', 'blank' => true,
            'disabled' => $site ? null : (! $r->service_page_id ? 'No tiene servicio' : (! $on ? 'Está oculta' : 'La página del servicio está inactiva'))];
        if ($can['edit'] && $r->service_page_id) {
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'toggle', 'label' => $on ? 'Ocultar' : 'Mostrar', 'action' => 'post', 'post' => route('admin.service-reviews-v2.bulk'), 'body' => ['action' => $on ? 'hide' : 'show', 'ids' => [$r->id]]];
        }
        if ($can['delete']) {
            $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }
        $svc = $services[$r->service_page_id] ?? null;
        $place = Reviews::place($r);

        return [
            'id' => $r->id,
            'name' => Reviews::label($r),
            'who' => $r->customer_name,
            'company' => (string) $r->customer_company,
            'place' => $place,
            'svc' => $svc === null ? '0' : (string) $r->service_page_id,
            'svc_label' => $svc ?? Reviews::NO_SERVICE,
            'svc_tone' => $svc === null ? 'warn' : 'neu',
            'rating' => (string) $r->rating,
            'rating_label' => Reviews::stars((int) $r->rating),
            'rating_n' => (int) $r->rating,
            'comment' => (string) $r->comment,
            'date' => SapDate::d($r->review_date, '—'),
            'date_iso' => $r->review_date?->format('Y-m-d'),
            'origin' => $survey ? 'survey' : 'manual',
            'origin_label' => $survey ? 'Encuesta' : 'Manual',
            'origin_tone' => $survey ? 'info' : 'neu',
            'ver' => $r->is_verified ? 'si' : 'no',
            'ver_label' => $r->is_verified ? 'Verificada' : 'Sin verificar',
            'ver_tone' => $r->is_verified ? 'ok' : 'neu',
            'ord' => (int) $r->sort_order,
            'est' => $on ? 'on' : 'off',
            'est_label' => $on ? 'Visible' : 'Oculta',
            'est_tone' => $on ? 'ok' : 'neu',
            'url' => $show,
            'row_class' => $on ? '' : 'lgx-row-off',
            'menu' => $menu,
            '_svc' => $svc === null ? '' : Grid::norm($svc) . '#' . $r->service_page_id, // las «Sin servicio» primero: están por asignar
            '_search' => $r->customer_name . ' ' . $r->customer_company . ' ' . $place,
        ];
    }

    private static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'svc', 'rk', 'origin', 'est']), fn ($v) => is_scalar($v) && $v !== '');
    }

    private static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, (string) ($f['q'] ?? ''));
        foreach (['svc' => 'svc', 'rk' => 'rating', 'origin' => 'origin', 'est' => 'est'] as $k => $col) {
            if (isset($f[$k])) {
                $rows = $rows->where($col, '===', (string) $f[$k]);
            }
        }

        return $rows->values();
    }

    private static function serviceOptions(?array $services = null): array
    {
        $out = [['value' => '0', 'label' => Reviews::NO_SERVICE]];
        foreach ($services ?? Reviews::services() as $id => $name) {
            $out[] = ['value' => (string) $id, 'label' => $name];
        }

        return $out;
    }

    private static function columns(array $services): array
    {
        return Grid::columns([
            ['key' => 'who', 'label' => 'Cliente', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 200, 'bold' => true, 'titleKey' => 'who'],
            ['key' => 'company', 'label' => 'Empresa', 'type' => 'text', 'width' => 180, 'titleKey' => 'company'],
            ['key' => 'place', 'label' => 'Ciudad', 'type' => 'text', 'width' => 150, 'titleKey' => 'place'],
            ['key' => 'svc', 'label' => 'Servicio', 'type' => 'enum', 'width' => 270, 'render' => 'pill', 'dot' => false, 'titleKey' => 'svc_label', 'options' => $services],
            ['key' => 'rating', 'label' => 'Calificación', 'type' => 'enum', 'width' => 110, 'render' => 'stars', 'labelKey' => 'rating_label', 'options' => array_map(fn ($n) => ['value' => (string) $n, 'label' => $n . ' ★'], [5, 4, 3, 2, 1])],
            ['key' => 'comment', 'label' => 'Comentario', 'type' => 'text', 'width' => 320, 'titleKey' => 'comment'],
            ['key' => 'date', 'label' => 'Fecha', 'type' => 'text', 'width' => 100],
            ['key' => 'origin', 'label' => 'Origen', 'type' => 'enum', 'width' => 100, 'render' => 'pill', 'dot' => false, 'title' => 'Encuesta: la escribió el cliente. Manual: la capturó el equipo', 'options' => [['value' => 'survey', 'label' => 'Encuesta'], ['value' => 'manual', 'label' => 'Manual']]],
            ['key' => 'ver', 'label' => 'Verificada', 'type' => 'enum', 'width' => 120, 'render' => 'pill', 'visible' => false, 'options' => [['value' => 'si', 'label' => 'Verificada'], ['value' => 'no', 'label' => 'Sin verificar']]],
            ['key' => 'ord', 'label' => 'Orden', 'type' => 'int', 'width' => 80, 'title' => 'Posición dentro de su servicio'],
            ['key' => 'est', 'label' => 'Visibilidad', 'type' => 'enum', 'width' => 110, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Visible'], ['value' => 'off', 'label' => 'Oculta']]],
        ]);
    }
}
