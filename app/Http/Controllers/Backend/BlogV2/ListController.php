<?php

namespace App\Http\Controllers\Backend\BlogV2;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Blog v2 — «Índice de artículos»: hoja ALV, filtros (Buscar, Estado, Categoría), variantes, lote (Publicar, Pasar a
 * borrador, Cambiar categoría, Eliminar) y papelera (variante «Papelera», con Restaurar).
 */
class ListController extends Controller
{
    public const GRID_KEY = 'blog-v2';

    public function index(Request $request)
    {
        $base = url('/admin/blog-v2');
        $cats = self::categories();
        $config = [
            'gridKey' => self::GRID_KEY,
            'title' => 'Blog',
            'noun' => ['one' => 'artículo', 'many' => 'artículos'],
            'keyCol' => 'title',
            'columns' => self::columns($cats),
            ...Grid::perPageConfig(self::GRID_KEY),
            'filters' => [
                ['key' => 'q', 'label' => 'Buscar', 'type' => 'search', 'placeholder' => 'Buscar por título, slug o autor…'],
                ['key' => 'est', 'label' => 'Estado', 'all' => 'Todos los estados', 'options' => [
                    ['value' => 'published', 'label' => 'Publicado'], ['value' => 'scheduled', 'label' => 'Programado'], ['value' => 'review', 'label' => 'En revisión'],
                    ['value' => 'draft', 'label' => 'Borrador'], ['value' => 'trash', 'label' => 'En la papelera'],
                ]],
                ['key' => 'cat', 'label' => 'Categoría', 'all' => 'Todas las categorías', 'options' => array_merge($cats, [['value' => '0', 'label' => 'Sin categoría']])],
            ],
            'variants' => [
                ['slug' => 'todos', 'name' => 'Todos', 'desc' => 'Todos los artículos', 'query' => new \stdClass()],
                ['slug' => 'publicados', 'name' => 'Publicados', 'desc' => 'Visibles en /blog', 'query' => ['est' => 'published']],
                ['slug' => 'revision', 'name' => 'Por revisar', 'desc' => 'Esperan aprobación', 'query' => ['est' => 'review']],
                ['slug' => 'papelera', 'name' => 'Papelera', 'desc' => 'Artículos eliminados: se pueden restaurar', 'query' => ['est' => 'trash']],
            ],
            'bulk' => [
                ['id' => 'publish', 'label' => 'Publicar', 'kind' => 'post', 'action' => 'publish', 'permission' => ['blog', 'edit']],
                ['id' => 'draft', 'label' => 'Pasar a borrador', 'kind' => 'post', 'action' => 'draft', 'permission' => ['blog', 'edit']],
                // El diálogo lo abre blog-list.js.
                ['id' => 'category', 'label' => 'Cambiar categoría', 'kind' => 'blog-category', 'permission' => ['blog', 'edit']],
                ['id' => 'restore', 'label' => 'Restaurar', 'kind' => 'post', 'action' => 'restore', 'title' => 'Sacar de la papelera los seleccionados', 'permission' => ['blog', 'edit']],
                ['id' => 'delete', 'label' => 'Eliminar', 'kind' => 'delete', 'permission' => ['blog', 'delete']],
            ],
            'emptyText' => 'Aún no hay artículos. Escribe el primero con «Nuevo artículo».',
            'urls' => [
                'data' => route('admin.blog-v2.data'),
                'layouts' => route('admin.blog-v2.layouts.index'),
                'show' => $base . '/__ID__',
                'edit' => $base . '/__ID__/editar',
                'copy' => route('admin.blog-v2.create') . '?copy=__ID__',
                'bulk' => route('admin.blog-v2.bulk'),
                'deps' => route('admin.blog-v2.dependencies'),
                'destroy' => route('admin.blog-v2.destroy'),
                'tableExport' => Grid::tableExportUrl(),
                'categories' => route('admin.blog-v2.f4', 'categories'),
            ],
            'initialQuery' => self::fieldFilters($request),
            'initialVariant' => (string) $request->query('variante', ''),
        ];

        $page = [
            'section' => 'Ecommerce',
            'title' => 'Blog',
            'index' => 'Índice de artículos',
            'subtitle' => 'Artículos de ' . parse_url(url('/'), PHP_URL_HOST) . '/blog para atraer visitas desde buscadores y enlazar productos.',
            'scripts' => ['js/admin/sap/blog-delete.js', 'js/admin/sap/blog-list.js'],
            'actions' => [
                ['id' => 'create', 'label' => 'Nuevo artículo', 'icon' => 'create', 'group' => 0, 'shortcut' => 'Ctrl+N', 'permission' => ['blog', 'create'], 'href' => route('admin.blog-v2.create'), 'tooltip' => 'Nuevo artículo'],
                ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'enabled' => 'one', 'tooltip' => 'Abrir en modo ver (selecciona una fila)'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'enabled' => 'one', 'permission' => ['blog', 'edit'], 'tooltip' => 'Editar el artículo'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'enabled' => 'one', 'permission' => ['blog', 'create'], 'tooltip' => 'Nuevo artículo a partir del seleccionado (queda en borrador)'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'enabled' => 'any', 'shortcut' => 'Supr', 'permission' => ['blog', 'delete'], 'tooltip' => 'Eliminar (va a la papelera; pide confirmación)'],
                ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 4, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar por título, slug o autor'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
            ],
        ];

        return view('admin.logistics-v2.list', ['config' => $config, 'page' => $page]);
    }

    public function data(Request $request): JsonResponse
    {
        $can = ['edit' => Grid::can('blog', 'edit'), 'create' => Grid::can('blog', 'create'), 'delete' => Grid::can('blog', 'delete')];
        $f = self::fieldFilters($request);
        $rows = BlogPost::query()->when(($f['est'] ?? '') === 'trash', fn ($q) => $q->onlyTrashed())
            ->with(['category:id,name', 'author:id,first_name,last_name'])
            ->orderByRaw('published_at is null desc')->orderByDesc('published_at')->orderByDesc('id')
            ->get(['id', 'title', 'slug', 'category_id', 'author_user_id', 'cover_image_url', 'status', 'published_at', 'views_count', 'deleted_at'])
            ->toBase()->map(fn (BlogPost $p) => self::row($p, $can));
        $rows = Grid::search($rows, (string) ($f['q'] ?? ''));
        foreach (['est', 'cat'] as $k) {
            if (isset($f[$k])) {
                $rows = $rows->where($k, (string) $f[$k])->values();
            }
        }
        $rows = Grid::filterColumns($rows, self::columns(self::categories()), $request);
        $rows = Grid::sort($rows, $request, [
            'title' => 'title', 'cat' => 'cat_label', 'author' => 'author', 'date' => 'date_iso', 'views' => 'views', 'slug' => 'slug', 'est' => 'est_label',
        ]);

        return Grid::respond($rows, $request, [
            'totals' => [
                ['label' => 'Publicados', 'value' => (string) $rows->where('est', 'published')->count()],
                ['label' => 'Visitas', 'value' => number_format((int) $rows->sum('views'))],
            ],
        ]);
    }

    /** Lote y menú de fila ({action, ids, category_id?}). Uno por uno, para que cada cambio quede en Auditoría. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['publish', 'draft', 'category', 'restore'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'category_id' => ['nullable', 'integer', 'exists:blog_categories,id'],
        ], ['action.in' => 'Acción en lote no válida.', 'category_id.exists' => 'Esa categoría ya no existe.']);
        $action = $data['action'];
        $posts = BlogPost::query()->when($action === 'restore', fn ($q) => $q->onlyTrashed())->whereIn('id', $data['ids'])->get();
        if ($posts->isEmpty()) {
            return response()->json(['message' => $action === 'restore' ? 'Los seleccionados no están en la papelera.' : 'Los seleccionados están en la papelera: restáuralos primero.'], 422);
        }

        $done = 0;
        $skipped = [];
        DB::transaction(function () use ($posts, $action, $data, &$done, &$skipped) {
            foreach ($posts as $p) {
                switch ($action) {
                    case 'restore':
                        $p->restore();
                        $done++;
                        break;
                    case 'publish':
                        if ($p->isPublic()) {
                            break;
                        }
                        if ($issues = BlogPost::publishIssues($p->only(['content', 'cover_image_url', 'cover_image_alt']))) {
                            $skipped[] = ['id' => $p->id, 'label' => $p->title, 'reason' => reset($issues)];
                            break;
                        }
                        $p->update(['status' => 'published', 'published_at' => $p->published_at && $p->published_at <= now() ? $p->published_at : now()]);
                        $done++;
                        break;
                    case 'draft':
                        $done += $p->status !== 'draft' && $p->update(['status' => 'draft']) ? 1 : 0;
                        break;
                    case 'category':
                        $new = $data['category_id'] ?? null;
                        $done += (int) $p->category_id !== (int) $new && $p->update(['category_id' => $new]) ? 1 : 0;
                }
            }
        });

        $one = $done === 1;
        $what = [
            'publish' => $one ? 'publicado: ya se ve en /blog' : 'publicados: ya se ven en /blog',
            'draft' => $one ? 'pasó a borrador: ya no es público' : 'pasaron a borrador: ya no son públicos',
            'category' => $one ? 'cambió de categoría' : 'cambiaron de categoría',
            'restore' => $one ? 'restaurado con el estado que tenía' : 'restaurados con el estado que tenían',
        ][$action];
        $msg = $done ? $done . ($one ? ' artículo ' : ' artículos ') . $what . '.' : ($skipped ? '' : 'Ya estaban así: no hubo cambios.');
        if ($skipped) {
            $msg = trim($msg . ' ' . (count($skipped) === 1
                ? 'No se publicó «' . $skipped[0]['label'] . '»: ' . $skipped[0]['reason']
                : count($skipped) . ' no se publicaron: les falta el cuerpo o el texto ALT de la portada.'));
        }

        return response()->json(['ok' => $done > 0 || ! $skipped, 'done' => $done, 'skipped' => $skipped, 'message' => $msg], $done === 0 && $skipped ? 422 : 200);
    }

    /** Categorías como opciones de filtro. */
    public static function categories(): array
    {
        return BlogCategory::orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all();
    }

    private static function row(BlogPost $p, array $can): array
    {
        $show = route('admin.blog-v2.show', $p->id);
        $trash = $p->trashed();
        $st = $p->shownStatus();
        $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($trash) {
            if ($can['edit']) {
                $menu[] = ['id' => 'restore', 'label' => 'Restaurar', 'action' => 'post', 'post' => route('admin.blog-v2.bulk'), 'body' => ['action' => 'restore', 'ids' => [$p->id]]];
            }
        } else {
            if ($can['edit']) {
                $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
            }
            if ($can['create']) {
                $menu[] = ['id' => 'copy', 'label' => 'Copiar', 'url' => route('admin.blog-v2.create', ['copy' => $p->id])];
            }
            $menu[] = ['id' => 'site', 'label' => 'Ver en el sitio', 'url' => route('blog.show', $p->slug), 'blank' => true, 'disabled' => $p->isPublic() ? null : 'Todavía no es público'];
            if ($can['edit']) {
                $menu[] = ['id' => '-'];
                if ($st !== 'published') {
                    $menu[] = ['id' => 'publish', 'label' => 'Publicar', 'action' => 'post', 'post' => route('admin.blog-v2.bulk'), 'body' => ['action' => 'publish', 'ids' => [$p->id]]];
                }
                if ($st !== 'draft') {
                    $menu[] = ['id' => 'draft', 'label' => 'Pasar a borrador', 'action' => 'post', 'post' => route('admin.blog-v2.bulk'), 'body' => ['action' => 'draft', 'ids' => [$p->id]]];
                }
            }
            if ($can['delete']) {
                $menu[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
            }
        }
        $author = Grid::userName($p->author);

        return [
            'id' => $p->id,
            'name' => $p->title,
            'sku' => $p->slug,
            'thumb' => $p->coverUrl(),
            'initials' => '—',
            'cover' => (string) $p->coverUrl(),
            'title' => $p->title,
            'cat' => (string) ($p->category_id ?? '0'),
            'cat_label' => $p->category?->name ?? 'Sin categoría',
            'cat_tone' => 'neu',
            'author' => $author,
            'date' => SapDate::d($p->published_at, '—'),
            'date_iso' => $p->published_at?->format('Y-m-d H:i:s'),
            'views' => (int) $p->views_count,
            'slug' => $p->slug,
            'est' => $trash ? 'trash' : $st,
            'est_label' => $trash ? 'En la papelera' : BlogPost::STATUSES[$st][0],
            'est_tone' => $trash ? 'bad' : BlogPost::STATUSES[$st][1],
            'url' => $show,
            'row_class' => $trash ? 'lgx-row-off' : '',
            'menu' => $menu,
            '_search' => $p->title . ' ' . $p->slug . ' ' . $author,
        ];
    }

    private static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'est', 'cat']), fn ($v) => is_scalar($v) && $v !== '');
    }

    private static function columns(array $cats): array
    {
        return Grid::columns([
            ['key' => 'cover', 'label' => 'Portada', 'type' => 'text', 'width' => 80, 'render' => 'thumb', 'sortable' => false, 'filterable' => false],
            ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'frozen' => true, 'link' => true, 'width' => 380, 'bold' => true, 'titleKey' => 'title'],
            ['key' => 'cat', 'label' => 'Categoría', 'type' => 'enum', 'width' => 160, 'render' => 'pill', 'dot' => false, 'options' => array_merge($cats, [['value' => '0', 'label' => 'Sin categoría']])],
            ['key' => 'author', 'label' => 'Autor', 'type' => 'text', 'width' => 160, 'titleKey' => 'author'],
            ['key' => 'date', 'label' => 'Publicación', 'type' => 'text', 'width' => 110],
            ['key' => 'views', 'label' => 'Visitas', 'type' => 'int', 'width' => 90, 'sum' => true, 'title' => 'Visitas al artículo, sin contar robots ni personal con sesión del panel'],
            ['key' => 'slug', 'label' => 'Slug', 'type' => 'text', 'width' => 280, 'mono' => true, 'titleKey' => 'slug', 'visible' => false],
            ['key' => 'est', 'label' => 'Estado', 'type' => 'enum', 'width' => 120, 'render' => 'pill', 'options' => array_map(fn ($k, $s) => ['value' => $k, 'label' => $s[0]], array_keys(BlogPost::STATUSES), BlogPost::STATUSES)],
        ]);
    }
}
