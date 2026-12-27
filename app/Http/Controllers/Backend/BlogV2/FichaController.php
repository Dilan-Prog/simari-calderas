<?php

namespace App\Http\Controllers\Backend\BlogV2;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\Products;
use App\Models\Redirect;
use App\Support\BlogHtml;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Blog v2 — Ficha del artículo (Crear / Ver / Editar / Copiar): Contenido, Productos relacionados, SEO, Publicación, Estadísticas e Historial. */
class FichaController extends Controller
{
    public const MAX_PRODUCTS = 50;

    /** blog_posts.content es TEXT (65,535 bytes). */
    private const MAX_CONTENT = 65000;

    public function create(Request $request)
    {
        $p = new BlogPost(['status' => 'draft', 'author_user_id' => auth()->id()]);
        $src = $request->filled('copy') ? BlogPost::find($request->integer('copy')) : null;
        if ($src) {
            $p->fill($src->only(['category_id', 'author_user_id', 'excerpt', 'content', 'cover_image_url', 'cover_image_alt', 'seo_title', 'seo_description']));
            $p->title = mb_substr($src->title, 0, 192) . ' (copia)';
            $base = mb_substr($src->slug, 0, 205) . '-copia';
            for ($slug = $base, $i = 2; BlogPost::withTrashed()->where('slug', $slug)->exists(); $i++) {
                $slug = $base . '-' . $i;
            }
            $p->slug = $slug;
        }

        return $this->render($p, 'crear', $src);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $post = DB::transaction(function () use ($request, $data) {
            $post = BlogPost::create($data);
            $this->syncRelated($post, $request, false);

            return $post;
        });

        return response()->json(['ok' => true, 'id' => $post->id, 'message' => 'Artículo creado: ' . self::visibility($post), 'redirect' => route('admin.blog-v2.show', $post->id)]);
    }

    public function show(BlogPost $post)
    {
        return $this->render($post, 'ver');
    }

    public function edit(BlogPost $post)
    {
        if ($post->trashed()) {
            return redirect()->route('admin.blog-v2.show', $post->id)->with('error', 'Está en la papelera: restáuralo para editarlo.');
        }

        return $this->render($post, 'editar');
    }

    public function update(Request $request, BlogPost $post): JsonResponse
    {
        $data = $this->validated($request, $post);
        $old = $post->slug;
        // Si su URL llegó a ser pública, la anterior redirige a la nueva.
        $moved = $data['slug'] !== $old && $post->published_at && $post->published_at <= now();
        DB::transaction(function () use ($request, $post, $data, $old, $moved) {
            $post->update($data);
            $this->syncRelated($post, $request, true);
            if ($moved) {
                Redirect::where('old_path', '/blog/' . $post->slug)->delete();
                Redirect::record('/blog/' . $old, '/blog/' . $post->slug);
            }
        });

        return response()->json([
            'ok' => true,
            'message' => 'Artículo actualizado: ' . self::visibility($post) . ($moved ? ' La URL anterior redirige a la nueva.' : ''),
            'redirect' => route('admin.blog-v2.show', $post->id),
        ]);
    }

    private static function visibility(BlogPost $p): string
    {
        return match (true) {
            $p->isPublic() => 'ya se ve en /blog.',
            $p->status === 'scheduled' => 'se publicará solo el ' . SapDate::dt($p->published_at) . '.',
            default => mb_strtolower(BlogPost::STATUSES[$p->status][0]) . ', no es público.',
        };
    }

    private function validated(Request $request, ?BlogPost $post): array
    {
        $str = fn (string $k) => is_scalar($request->input($k)) ? trim((string) $request->input($k)) : '';
        $request->merge([
            'title' => $str('title'),
            'slug' => Str::slug($str('slug') ?: $str('title')),
            'content' => BlogHtml::clean($str('content')),
            'seo_description' => $str('seo_description'),
            'published_time' => $str('published_time'),
        ]);
        $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:220'],
            'category_id' => ['nullable', 'integer', 'exists:blog_categories,id'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'cover_image_url' => ['nullable', 'string', 'max:255', 'regex:~^(https?://|/(?!/)|[\w\-][\w\-./ %]*$)~i'],
            'cover_image_alt' => ['nullable', 'string', 'max:255'],
            'seo_title' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(BlogPost::STATUSES))],
            'published_date' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2038-01-01'],
            'published_time' => ['nullable', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'author_user_id' => ['required', 'integer', 'exists:users,id'],
            'product_ids' => ['nullable', 'array', 'max:' . self::MAX_PRODUCTS],
            'product_ids.*' => ['integer'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['integer', 'exists:blog_tags,id'],
        ], [
            'title.required' => 'El título es obligatorio.',
            'title.max' => 'El título admite máximo 200 caracteres.',
            'slug.required' => 'El slug es obligatorio.',
            'slug.max' => 'El slug admite máximo 220 caracteres.',
            'category_id.exists' => 'Esa categoría ya no existe.',
            'excerpt.max' => 'El extracto admite máximo 500 caracteres.',
            'cover_image_url.max' => 'La URL de la imagen admite máximo 255 caracteres.',
            'cover_image_url.regex' => 'La imagen debe ser una URL http(s) o una imagen de la Galería.',
            'cover_image_alt.max' => 'El texto ALT admite máximo 255 caracteres.',
            'seo_title.max' => 'El título SEO admite máximo 255 caracteres.',
            'status.in' => 'Elige un estado válido.',
            'published_date.*' => 'La fecha de publicación no es válida.',
            'published_time.regex' => 'Escribe la hora como 09:30 (24 horas).',
            'author_user_id.required' => 'Elige el autor.',
            'author_user_id.exists' => 'Ese autor ya no existe.',
            'product_ids.max' => 'Máximo ' . self::MAX_PRODUCTS . ' productos relacionados.',
            'tags.max' => 'Máximo 20 etiquetas.',
            'tags.*.exists' => 'Una de las etiquetas ya no existe.',
        ]);

        $errors = [];
        $slug = $request->input('slug');
        $used = BlogPost::withTrashed()->where('slug', $slug)->when($post, fn ($q) => $q->where('id', '!=', $post->id))->first();
        if ($used) {
            $errors['slug'] = 'El slug «' . $slug . '» ya lo usa otro artículo' . ($used->trashed() ? ' que está en la papelera.' : '.');
        }
        if (strlen($request->input('content')) > self::MAX_CONTENT) {
            $errors['content'] = 'El cuerpo es demasiado largo: divide el artículo en dos.';
        }

        $status = $request->input('status');
        $date = $request->input('published_date');
        $at = $date ? Carbon::createFromFormat('Y-m-d H:i:s', $date . ' ' . ($request->input('published_time') ?: '00:00') . ':00') : null;
        // El formulario no muestra segundos: sin cambios de fecha se conserva la exacta.
        if ($at && $post?->published_at && $post->published_at->format('Y-m-d H:i') === $at->format('Y-m-d H:i')) {
            $at = $post->published_at;
        }
        if ($status === 'scheduled' && ! $at) {
            $errors['published_date'] = 'Un artículo programado necesita fecha de publicación.';
        } elseif ($status === 'scheduled' && $at <= now()) {
            $errors['published_date'] = 'Esa fecha ya pasó: elige una futura o usa el estado Publicado.';
        } elseif ($status === 'published' && $at && $at > now()) {
            $errors['published_date'] = 'Para publicarlo en una fecha futura usa el estado Programado.';
        }
        if ($status === 'published') {
            $at ??= now();
        }
        if (in_array($status, ['published', 'scheduled'], true)) {
            $errors += BlogPost::publishIssues($request->only(['content', 'cover_image_url', 'cover_image_alt']));
        }
        $len = mb_strlen($request->input('seo_description'));
        if ($len > 160) {
            $errors['seo_description'] = 'La meta descripción tiene ' . $len . ' caracteres; Google muestra hasta 160.';
        }
        if ($errors) {
            // En el orden de las pestañas, para que «Ir al error» empiece por el primero.
            $order = ['slug', 'content', 'cover_image_alt', 'seo_description', 'published_date'];
            throw ValidationException::withMessages(array_filter(array_replace(array_fill_keys($order, null), $errors)));
        }

        $text = fn (string $k) => $str($k) !== '' ? $str($k) : null;

        return [
            'title' => $request->input('title'), 'slug' => $slug, 'category_id' => $request->input('category_id') ? (int) $request->input('category_id') : null,
            'author_user_id' => (int) $request->input('author_user_id'), 'excerpt' => $text('excerpt'), 'content' => $request->input('content') ?: null,
            'cover_image_url' => $text('cover_image_url'), 'cover_image_alt' => $text('cover_image_alt'), 'status' => $status, 'published_at' => $at,
            'seo_title' => $text('seo_title'), 'seo_description' => $text('seo_description'),
        ];
    }

    /** Productos (product_ids en el orden elegido) y etiquetas, solo si venían en el formulario. Los productos en la papelera no se ven: se conservan. */
    private function syncRelated(BlogPost $post, Request $request, bool $log): void
    {
        if ($request->boolean('products_present')) {
            $old = $post->products()->pluck('products.id')->map(fn ($i) => (int) $i)->all();
            $ids = array_values(array_unique(array_map('intval', (array) $request->input('product_ids', []))));
            $ids = array_values(array_intersect($ids, Products::whereIn('id', $ids)->pluck('id')->all()));
            if ($old !== $ids) {
                $post->products()->detach(array_diff($old, $ids));
                $post->products()->syncWithoutDetaching(collect($ids)->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
                if ($log) {
                    $post->logRelated('products', $old, $ids);
                }
            }
        }
        if ($request->has('tags') || $request->has('tags_present')) {
            $old = $post->tags()->pluck('blog_tags.name')->all();
            $post->tags()->sync(array_map('intval', (array) $request->input('tags', [])));
            if ($log) {
                $post->logRelated('tags', $old, $post->tags()->pluck('blog_tags.name')->all());
            }
        }
    }

    /** Fila de un producto para la lupa, la lista ordenable y la tabla de Ver. */
    public static function product(Products $p): array
    {
        $st = ! $p->is_active ? ['Inactivo', 'neu'] : ($p->publish_on_website ? ['Visible', 'ok'] : ['No publicado', 'warn']);

        return [
            'id' => $p->id, 'label' => $p->name, 'sku' => $p->sku ?: '—', 'name' => $p->name, 'brand' => $p->brand?->name ?? '—',
            'price' => Grid::money($p->price) . ($p->currency === 'USD' ? ' USD' : ''), 'st' => $st, 'status' => $st[0], 'url' => route('admin.products-v2.show', $p->id),
        ];
    }

    private function render(BlogPost $p, string $mode, ?BlogPost $src = null)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $trash = $p->trashed();
        $index = route('admin.blog-v2.index');
        $base = $create ? null : route('admin.blog-v2.show', $p->id);
        $from = $create ? $src : $p;
        $products = $from ? $from->products()->with('brand:id,name')->get()->map(fn ($x) => self::product($x)) : collect();
        $tags = $from ? $from->tags()->get(['blog_tags.id', 'blog_tags.name'])->map(fn ($t) => ['id' => $t->id, 'label' => $t->name])->all() : [];
        $status = $p->shownStatus();
        $public = ! $create && ! $trash && $p->isPublic();

        if (! $ro) {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        } else {
            $actions = [['id' => 'create', 'label' => 'Nuevo artículo', 'icon' => 'create', 'group' => 0, 'href' => route('admin.blog-v2.create'), 'permission' => ['blog', 'create'], 'tooltip' => 'Nuevo artículo']];
            if (! $trash) {
                array_push($actions,
                    ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['blog', 'edit'], 'tooltip' => 'Editar el artículo'],
                    ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.blog-v2.create', ['copy' => $p->id]), 'permission' => ['blog', 'create'], 'tooltip' => 'Nuevo artículo a partir de este (queda en borrador)'],
                    ['id' => 'test-track', 'label' => 'Ver en el sitio', 'icon' => 'external', 'group' => 2, 'enabled' => $public, 'tooltip' => $public ? 'Abrir /blog/' . $p->slug : 'Todavía no es público'],
                    ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['blog', 'delete'], 'tooltip' => 'Eliminar (va a la papelera)'],
                );
            }
            array_push($actions,
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            );
        }

        $history = $create ? [] : Timeline::for($p);
        $tabs = [
            ['key' => 'contenido', 'label' => 'Contenido'],
            ['key' => 'productos', 'label' => 'Productos relacionados', 'count' => $products->count()],
            ['key' => 'seo', 'label' => 'SEO'],
            ['key' => 'publicacion', 'label' => 'Publicación'],
        ];
        if (! $create) {
            $tabs[] = ['key' => 'estadisticas', 'label' => 'Estadísticas'];
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $create ? 'Nuevo artículo' : 'Artículo ' . $p->title,
            'crumb' => 'Blog',
            'indexUrl' => $index,
            'actions' => $actions,
            'pageKey' => $create ? null : 'blog-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => '#ffedd5', 'tileColor' => '#c2410c',
                'svg' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
                'eyebrow' => 'ARTÍCULO DEL BLOG',
                'name' => $p->title ?: 'Nuevo artículo',
                'status' => $trash ? ['En la papelera', 'bad'] : BlogPost::STATUSES[$status],
                'idLabel' => 'Slug', 'id' => $p->slug ?: '—',
                'keys' => [['Categoría', $p->category?->name ?? '—'], ['Autor', Grid::userName($p->author) ?: '—'], ['URL', '/blog/' . ($p->slug ?: '…')]],
                'chips' => [['VISITAS', number_format((int) $p->views_count)], ['LECTURA', $p->readingMinutes() . ' min'], ['PRODUCTOS', (string) $products->count()]],
            ],
            'panels' => 'admin.blog-v2.panels',
            'data' => [
                'p' => $p, 'ro' => $ro, 'create' => $create, 'trash' => $trash, 'status' => $status, 'products' => $products, 'tags' => $tags,
                'history' => $history, 'stats' => $create ? [] : self::stats($p), 'host' => parse_url(url('/'), PHP_URL_HOST), 'canEdit' => Grid::can('blog', 'edit'),
            ],
            'config' => [
                'mode' => $mode, 'id' => $p->id, 'label' => $p->title ?: 'Nuevo artículo',
                'noun' => ['one' => 'artículo', 'many' => 'artículos'],
                'saveUrl' => $create ? route('admin.blog-v2.store') : route('admin.blog-v2.update', $p->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.blog-v2.dependencies'), 'destroy' => route('admin.blog-v2.destroy'),
                'testTrackUrl' => $public ? route('blog.show', $p->slug) : null,
                'tabLabels' => ['contenido' => 'Contenido', 'productos' => 'Productos relacionados', 'seo' => 'SEO', 'publicacion' => 'Publicación'],
                'products' => $ro ? [] : $products->values()->all(), 'productsUrl' => route('admin.blog-v2.f4', 'products'), 'maxProducts' => self::MAX_PRODUCTS,
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }

    /** Visitas medidas de verdad (blog_post_daily_views). */
    private static function stats(BlogPost $p): array
    {
        $days = DB::table('blog_post_daily_views')->where('post_id', $p->id);
        $since = fn (int $n) => number_format((int) (clone $days)->where('day', '>', now()->subDays($n)->toDateString())->sum('views'));
        $best = (clone $days)->orderByDesc('views')->orderByDesc('day')->first();

        return [
            ['Visitas en total', number_format((int) $p->views_count)],
            ['Hoy', $since(1)],
            ['Últimos 7 días', $since(7)],
            ['Últimos 30 días', $since(30)],
            ['Mejor día', $best ? SapDate::d($best->day) . ' · ' . number_format($best->views) : '—'],
            ['Se mide desde', SapDate::d((clone $days)->min('day'), '—')],
        ];
    }
}
