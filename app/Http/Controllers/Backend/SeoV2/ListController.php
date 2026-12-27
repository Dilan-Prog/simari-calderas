<?php

namespace App\Http\Controllers\Backend\SeoV2;

use App\Http\Controllers\Controller;
use App\Support\LogisticsV2\Grid;
use App\Support\Seo\GlobalSeo;
use App\Support\Seo\RobotsTxt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** SEO Global — Vista general (hoja ALV compartida): los siete ajustes con su estado real. No se crean ni se eliminan. */
class ListController extends Controller
{
    public const GRID_KEY = 'seo-v2';

    public function index(Request $request)
    {
        $base = url('/admin/seo-v2');
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'SEO Global',
            'noun' => ['one' => 'ajuste SEO', 'many' => 'ajustes SEO'],
            'keyCol' => 'name',
            'columns' => self::columns(),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar ajuste…'],
                ['key' => 'grp', 'label' => 'Grupo', 'all' => 'Todos los grupos', 'options' => self::groups()],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos', 'options' => self::states()],
            ],
            'variants' => [
                ['slug' => 'todos', 'name' => 'Todos los ajustes', 'desc' => 'Ajustes SEO del sitio', 'query' => new \stdClass()],
                ['slug' => 'pendientes', 'name' => 'Pendientes', 'desc' => 'Falta configurarlos', 'query' => ['est' => 'pend']],
            ],
            'kpis' => [],
            'bulk' => [
                ['id' => 'review', 'label' => 'Marcar como revisado', 'kind' => 'post', 'permission' => ['settings', 'edit']],
                ['id' => 'export', 'label' => 'Exportar configuración', 'kind' => 'link', 'url' => route('admin.seo-v2.export')],
            ],
            'urls' => [
                'data' => route('admin.seo-v2.data'),
                'layouts' => route('admin.seo-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'bulk' => route('admin.seo-v2.bulk'),
                'tableExport' => Grid::tableExportUrl(),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'title' => 'SEO Global',
            'section' => 'Ecommerce',
            'index' => 'Ajustes SEO',
            'subtitle' => 'Ajustes SEO de todo el sitio. El SEO de cada producto, categoría, colección, servicio y artículo se captura en su ficha.',
            'classic' => null,
            'actions' => [
                ['id' => 'create', 'label' => 'Nueva redirección 301', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['products', 'create'], 'href' => route('admin.redirects-v2.create'), 'tooltip' => 'Nueva redirección 301'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['settings', 'edit'], 'tooltip' => 'Editar el ajuste'],
                ['id' => 'export', 'label' => 'Exportar configuración', 'icon' => 'export', 'group' => 2, 'href' => route('admin.seo-v2.export'), 'tooltip' => 'Descargar los valores que usa el sitio (.csv)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar ajuste'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $f = self::fieldFilters($request);
        $rows = Grid::search(SeoItems::rows(), $f['q'] ?? '');
        foreach (['grp', 'est'] as $k) {
            if (isset($f[$k])) {
                $rows = $rows->where($k, $f[$k])->values();
            }
        }
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, [
            'name' => 'name', 'grp' => 'grp_label', 'scope' => 'scope', 'desc' => 'desc', 'items' => 'items', 'est' => 'est_label', 'detail' => 'detail',
            'changed' => 'changed_sort', 'reviewed' => 'reviewed_sort',
        ]);

        return Grid::respond($rows, $request, ['totals' => [
            ['label' => 'Ajustes', 'value' => (string) $rows->count()],
            ['label' => 'Pendientes', 'value' => (string) $rows->where('est', 'pend')->count()],
        ]]);
    }

    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['review'])],
            'ids' => ['required', 'array', 'min:1', 'max:20'], 'ids.*' => ['integer', Rule::in(array_keys(SeoItems::ITEMS))],
        ]);
        $ids = array_unique(array_map('intval', $data['ids']));
        foreach ($ids as $id) {
            SeoItems::log($id, 'reviewed', 'Marcó como revisado «' . SeoItems::ITEMS[$id][0] . '»');
        }
        $n = count($ids);

        return response()->json(['ok' => true, 'message' => $n === 1 ? 'Ajuste marcado como revisado.' : $n . ' ajustes marcados como revisados.']);
    }

    /** Los valores guardados y los que el sitio usa hoy, en CSV. */
    public function export()
    {
        $inUse = [
            'title_template' => 'Cada página trae su título', 'title_separator' => GlobalSeo::DEFAULT_SEPARATOR, 'canonical_domain' => 'El dominio de cada página',
            'default_description' => 'La descripción original del sitio', 'og_image' => 'https://' . GlobalSeo::SITE_HOST . '/' . GlobalSeo::DEFAULT_OG_IMAGE,
            'robots_txt' => RobotsTxt::normalize(RobotsTxt::default()), 'noindex_filters' => '1', 'org_legal_name' => GlobalSeo::DEFAULT_LEGAL_NAME,
            'org_phone' => '', 'org_address' => '', 'org_publish_contact' => '0', 'google_verification' => GlobalSeo::BUILT_IN_GOOGLE, 'bing_verification' => '',
        ];
        // Una celda que empieza con = + - @ no debe ejecutarse como fórmula en Excel.
        $safe = fn (string $v) => preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;

        return response()->streamDownload(function () use ($inUse, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Ajuste', 'Campo', 'Valor', 'Origen']);
            foreach (SeoItems::FIELDS as $key => [$item, $label]) {
                $saved = GlobalSeo::get($key);
                fputcsv($out, [SeoItems::ITEMS[$item][0], ucfirst(preg_replace('/^(la|el) /', '', $label)), $safe($saved !== '' ? $saved : $inUse[$key]), $saved !== '' ? 'Guardado en SEO Global' : 'Original del sitio']);
            }
            fclose($out);
        }, 'seo-global-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'grp', 'est']), fn ($v) => is_scalar($v) && $v !== '');
    }

    private static function groups(): array
    {
        return collect(SeoItems::GROUPS)->map(fn ($g, $k) => ['value' => $k, 'label' => $g[0]])->values()->all();
    }

    private static function states(): array
    {
        return [['value' => 'ok', 'label' => 'Configurado'], ['value' => 'pend', 'label' => 'Pendiente']];
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'name', 'label' => 'Ajuste', 'type' => 'text', 'frozen' => true, 'link' => true, 'bold' => true, 'width' => 250],
            ['key' => 'grp', 'label' => 'Grupo', 'type' => 'enum', 'width' => 160, 'render' => 'pill', 'dot' => false, 'options' => self::groups()],
            ['key' => 'scope', 'label' => 'Alcance', 'type' => 'text', 'width' => 210, 'titleKey' => 'scope'],
            ['key' => 'desc', 'label' => 'Descripción', 'type' => 'text', 'width' => 360, 'titleKey' => 'desc'],
            ['key' => 'items', 'label' => 'Elementos', 'type' => 'int', 'width' => 95],
            ['key' => 'est', 'label' => 'Estado', 'type' => 'enum', 'width' => 120, 'render' => 'pill', 'options' => self::states()],
            ['key' => 'detail', 'label' => 'Detalle', 'type' => 'text', 'width' => 320, 'titleKey' => 'detail'],
            ['key' => 'changed', 'label' => 'Último cambio', 'type' => 'text', 'width' => 140, 'mono' => true],
            ['key' => 'reviewed', 'label' => 'Última revisión', 'type' => 'text', 'width' => 140, 'mono' => true],
        ]);
    }
}
