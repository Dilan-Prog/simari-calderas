<?php

namespace App\Http\Controllers\Backend\ServicePagesV2;

use App\Http\Controllers\Backend\CategoriesV2\FichaController as CategoryFicha;
use App\Http\Controllers\Controller;
use App\Models\ServicePage;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use App\Support\UploadPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Páginas de servicio v2 — Ficha (Crear / Ver / Editar / Copiar) de Ecommerce-service-pages.dc.html: General, Bloques,
 * Imágenes, Rating y reseñas, SEO y FAQ e Historial. Las redirecciones por cambio de URL las crea ServicePage. Las reseñas
 * se guardan al momento (ReviewsController); «Ir a editor en vivo» al crear guarda la página inactiva y abre su editor.
 */
class FichaController extends Controller
{
    private const LABELS = [
        'name' => 'el nombre', 'slug' => 'el slug (URL)', 'page_type' => 'el tipo de página', 'parent_id' => 'la página a la que pertenece', 'sort_order' => 'el orden',
        'short_description' => 'la descripción corta', 'price' => 'el precio desde', 'currency' => 'la moneda', 'show_price' => 'si muestra el precio', 'is_active' => 'el estado',
        'cover_image_url' => 'la portada', 'cover_image_alt' => 'el ALT de la portada', 'background_color' => 'el color de fondo',
        'rating_source' => 'la calificación que se muestra', 'rating_average_displayed' => 'el promedio', 'rating_total_rated' => 'los servicios calificados',
        'rating_recommend_percent' => 'el % que recomienda', 'rating_punctuality_average' => 'la puntualidad', 'rating_recurring_clients' => 'los clientes recurrentes', 'rating_since_year' => 'el año de inicio',
        'seo_title' => 'el título SEO', 'seo_description' => 'la descripción SEO', 'canonical_url' => 'la URL canónica', 'og_image_url' => 'la imagen OG', 'og_image_alt' => 'el ALT de la imagen OG', 'faqs' => 'las preguntas frecuentes',
    ];

    private const BLOCKS = ['rich_header' => 'Encabezado enriquecido', 'faq' => 'Preguntas frecuentes', 'rating_reviews' => 'Rating y reseñas'];

    public function create(Request $request)
    {
        $p = new ServicePage(['is_active' => true, 'page_type' => ServicePage::TYPE_SERVICE, 'currency' => 'MXN', 'show_price' => false, 'rating_source' => 'auto']);
        $src = $request->filled('copy') ? ServicePage::with('images')->find($request->copy) : null;
        if ($src) {
            // La calificación no se copia: la página nueva todavía no tiene reseñas.
            $p->fill($src->only(['page_type', 'parent_id', 'description', 'short_description', 'price', 'currency', 'show_price', 'cover_image_alt', 'background_color', 'seo_title', 'seo_description', 'og_image_url', 'og_image_alt', 'faqs']));
            $p->cover_image_url = $src->getRawOriginal('cover_image_url');
            if ($p->page_type === ServicePage::TYPE_HUB) {
                $p->page_type = ServicePage::TYPE_CATEGORY; // solo puede haber un hub
            }
            $p->name = mb_substr($src->name, 0, 172) . ' (copia)';
            $p->slug = mb_substr($src->slug, 0, 249) . '-copia';
            $p->is_active = false;
        }
        $p->sort_order = 1 + (int) ServicePage::where('parent_id', $p->parent_id)->max('sort_order');

        return $this->render($p, 'crear', $src);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->check($request, null);
        $toEditor = $request->input('then') === 'editor';
        if ($toEditor) {
            $data['is_active'] = false;
        }
        $p = DB::transaction(function () use ($data, $request) {
            $p = ServicePage::create($data);
            self::syncImages($p, $request);

            return $p;
        });

        return response()->json([
            'ok' => true, 'id' => $p->id,
            'message' => $toEditor ? 'Página de servicio guardada como inactiva.' : 'Página de servicio creada.',
            'redirect' => $toEditor ? route('admin.service-pages.live-editor', $p->id) : route('admin.service-pages-v2.show', $p->id),
        ]);
    }

    public function show(ServicePage $servicePage)
    {
        return $this->render($servicePage, 'ver');
    }

    public function edit(ServicePage $servicePage)
    {
        return $this->render($servicePage, 'editar');
    }

    public function update(Request $request, ServicePage $servicePage): JsonResponse
    {
        $data = $this->check($request, $servicePage);
        $old = $servicePage->publicPath();
        DB::transaction(function () use ($servicePage, $data, $request) {
            $servicePage->update($data);
            self::syncImages($servicePage, $request);
        });

        return response()->json([
            'ok' => true,
            'message' => 'Página de servicio actualizada.' . ($old !== $servicePage->fresh()->publicPath() ? ' La URL anterior redirige a la nueva.' : ''),
            'redirect' => route('admin.service-pages-v2.show', $servicePage->id),
        ]);
    }

    /**
     * Galería: la primera imagen es la portada (misma regla que el editor en vivo). Solo se guarda si se tocó en la ficha;
     * elegir otra portada en General la pone al frente.
     */
    private static function syncImages(ServicePage $p, Request $request): void
    {
        $cover = trim((string) $request->input('cover_image_url'));
        if (! $request->boolean('images_touched') && $cover === (string) $p->getRawOriginal('cover_image_url')) {
            return;
        }
        $list = collect((array) $request->input('images', []))
            ->map(fn ($i) => ['image_url' => trim((string) ($i['url'] ?? '')), 'alt_text' => trim((string) ($i['alt'] ?? '')) ?: null])
            ->filter(fn ($i) => $i['image_url'] !== '')->values();
        if ($cover !== '' && ($list[0]['image_url'] ?? null) !== $cover) {
            $front = $list->firstWhere('image_url', $cover) ?? ['image_url' => $cover, 'alt_text' => null];
            $list = $list->reject(fn ($i) => $i['image_url'] === $cover)->prepend($front)->values();
        }
        $p->images()->delete();
        $list->each(fn ($i, $n) => $p->images()->create($i + ['sort_order' => $n]));
        $p->update(['cover_image_url' => $list[0]['image_url'] ?? null]);
    }

    /** Valida y devuelve las columnas que se guardan. */
    private function check(Request $request, ?ServicePage $p): array
    {
        $type = (string) $request->input('page_type');
        // Un hub o una categoría no tienen padre: la jerarquía es hub › categoría › servicio. Así tampoco puede haber ciclos.
        $parent = $type === ServicePage::TYPE_SERVICE ? ((int) $request->input('parent_id') ?: null) : null;
        $request->merge(['slug' => Str::slug((string) $request->input('slug')), 'parent_id' => $parent, 'price' => str_replace([',', '$', ' '], '', (string) $request->input('price')) ?: null]);
        $v = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('service_pages', 'slug')->where(fn ($q) => $parent ? $q->where('parent_id', $parent) : $q->whereNull('parent_id'))->ignore($p?->id)],
            'page_type' => ['required', Rule::in(array_keys(ListController::TYPES))],
            'parent_id' => ['nullable', 'integer', Rule::exists('service_pages', 'id')->where('page_type', ServicePage::TYPE_CATEGORY), Rule::notIn(array_filter([$p?->id]))],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65000'],
            'short_description' => ['nullable', 'string', 'max:5000'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'currency' => ['required', Rule::in(array_unique(array_filter(['MXN', 'USD', $p?->currency])))],
            'show_price' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'cover_image_url' => ['nullable', 'string', 'max:255'],
            'cover_image_alt' => ['nullable', 'string', 'max:255'],
            'background_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'images' => ['nullable', 'array', 'max:100'],
            'images.*.url' => ['nullable', 'string', 'max:255'],
            'images.*.alt' => ['nullable', 'string', 'max:255'],
            'rating_source' => ['required', 'in:auto,manual'],
            'rating_average_displayed' => ['nullable', 'numeric', 'between:1,5'],
            'rating_total_rated' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'rating_recommend_percent' => ['nullable', 'numeric', 'between:0,100'],
            'rating_punctuality_average' => ['nullable', 'numeric', 'between:0,5'],
            'rating_recurring_clients' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'rating_since_year' => ['nullable', 'integer', 'between:2000,2100'],
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'string', 'max:255', 'starts_with:https://', 'url'],
            'og_image_url' => ['nullable', 'string', 'max:255'],
            'og_image_alt' => ['nullable', 'string', 'max:255'],
            'faq_items' => ['nullable', 'array', 'max:100'],
            'faq_items.*.question' => ['nullable', 'string', 'max:300'],
            'faq_items.*.answer' => ['nullable', 'string', 'max:5000'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre admite máximo 180 caracteres.',
            'slug.required' => 'El slug es obligatorio.',
            'slug.max' => 'El slug admite máximo 255 caracteres.',
            'slug.unique' => 'Este slug ya lo usa otra página.',
            'page_type.*' => 'Elige el tipo de página.',
            'parent_id.*' => 'Un servicio solo puede pertenecer a una categoría que exista.',
            'sort_order.*' => 'El orden es un número entero de 0 en adelante.',
            'price.*' => 'El precio debe ser un número de 0 en adelante.',
            'currency.*' => 'Elige la moneda.',
            'cover_image_url.max' => 'La URL de la portada admite máximo 255 caracteres.',
            'background_color.regex' => 'El color va en formato #RRGGBB, por ejemplo #FFF4EC.',
            'images.*.url.max' => 'La URL de una imagen admite máximo 255 caracteres.',
            'images.*.alt.max' => 'El ALT de una imagen admite máximo 255 caracteres.',
            'rating_average_displayed.*' => 'Captura un promedio de 1 a 5.',
            'rating_total_rated.*' => 'Los servicios calificados son un número entero.',
            'rating_recommend_percent.*' => 'El % que recomienda va de 0 a 100.',
            'rating_punctuality_average.*' => 'La puntualidad va de 0 a 5.',
            'rating_recurring_clients.*' => 'Los clientes recurrentes son un número entero.',
            'rating_since_year.*' => 'Captura un año entre 2000 y 2100.',
            'seo_title.max' => 'El título SEO pasa de 160 caracteres.',
            'seo_description.max' => 'La descripción SEO pasa de 500 caracteres.',
            'canonical_url.max' => 'La URL canónica admite máximo 255 caracteres.',
            'canonical_url.starts_with' => 'La URL canónica debe empezar con https://',
            'canonical_url.url' => 'La URL canónica no es una dirección válida.',
            'og_image_url.max' => 'La URL de la imagen OG admite máximo 255 caracteres.',
            'faq_items.*.question.max' => 'Una pregunta admite máximo 300 caracteres.',
            'faq_items.*.answer.max' => 'Una respuesta admite máximo 5,000 caracteres.',
        ]);

        $fail = fn (string $k, string $m) => throw ValidationException::withMessages([$k => $m]);
        if ($type === ServicePage::TYPE_HUB && ServicePage::where('page_type', ServicePage::TYPE_HUB)->when($p, fn ($q) => $q->whereKeyNot($p->id))->exists()) {
            $fail('page_type', 'Ya existe un hub de servicios y solo puede haber uno.');
        }
        if ($p && $p->page_type === ServicePage::TYPE_CATEGORY && $type !== ServicePage::TYPE_CATEGORY && ($n = $p->children()->count())) {
            $fail('page_type', 'Tiene ' . $n . ($n === 1 ? ' servicio: muévelo' : ' servicios: muévelos') . ' a otra categoría antes de cambiar el tipo.');
        }
        // Un servicio que ya estaba suelto (/servicio/…) puede seguir así; uno nuevo se cuelga de una categoría.
        $wasFlat = $p && $p->page_type === ServicePage::TYPE_SERVICE && ! $p->parent_id;
        if ($type === ServicePage::TYPE_SERVICE && ! $parent && ! $wasFlat && ServicePage::where('page_type', ServicePage::TYPE_CATEGORY)->when($p, fn ($q) => $q->whereKeyNot($p->id))->exists()) {
            $fail('parent_id', 'Elige a qué página pertenece.');
        }
        if ($request->boolean('show_price') && ! ((float) ($v['price'] ?? 0) > 0)) {
            $fail('price', '«Mostrar precio» está activo: captura un precio mayor que 0.');
        }
        $manual = $v['rating_source'] === 'manual';
        if ($manual && ($v['rating_average_displayed'] ?? null) === null && (! $p || $p->isAutoRating() || $p->rating_average_displayed !== null)) {
            $fail('rating_average_displayed', 'Captura un promedio de 1 a 5.');
        }
        $faqs = [];
        foreach ((array) $request->input('faq_items', []) as $f) {
            $q = trim((string) ($f['question'] ?? ''));
            $a = trim((string) ($f['answer'] ?? ''));
            if (($q === '') !== ($a === '')) {
                $fail('faq_items', 'Cada pregunta frecuente necesita su pregunta y su respuesta.');
            }
            if ($q !== '') {
                $faqs[] = ['question' => $q, 'answer' => $a];
            }
        }

        $og = trim((string) ($v['og_image_url'] ?? '')) ?: null;
        $data = [
            'name' => trim($v['name']), 'slug' => $v['slug'], 'page_type' => $type, 'parent_id' => $parent, 'sort_order' => (int) $v['sort_order'],
            'short_description' => $v['short_description'] ?? null, 'price' => $v['price'] ?? null, 'currency' => $v['currency'],
            'show_price' => $request->boolean('show_price'), 'is_active' => $request->boolean('is_active'),
            'cover_image_alt' => $v['cover_image_alt'] ?? null, 'background_color' => $v['background_color'] ?? null,
            'seo_title' => $v['seo_title'] ?? null, 'seo_description' => $v['seo_description'] ?? null, 'canonical_url' => $v['canonical_url'] ?? null,
            'og_image_url' => $og, 'og_image_alt' => $og ? ($v['og_image_alt'] ?? null) : null, 'faqs' => $faqs ?: null,
            'rating_source' => $v['rating_source'],
            'rating_recommend_percent' => $v['rating_recommend_percent'] ?? null, 'rating_punctuality_average' => $v['rating_punctuality_average'] ?? null,
            'rating_recurring_clients' => $v['rating_recurring_clients'] ?? null, 'rating_since_year' => $v['rating_since_year'] ?? null,
        ];

        // En automático lo escrito a mano se conserva por si se regresa a «A mano».
        return $data + ($manual ? ['rating_average_displayed' => $v['rating_average_displayed'] ?? null, 'rating_total_rated' => $v['rating_total_rated'] ?? null] : []);
    }

    private function render(ServicePage $p, string $mode, ?ServicePage $src = null)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $base = $create ? null : route('admin.service-pages-v2.show', $p->id);
        $index = route('admin.service-pages-v2.index');
        $canEdit = Grid::can('service-pages', 'edit');
        $editor = $create ? null : route('admin.service-pages.live-editor', $p->id);
        $path = $create && ! $p->slug ? '/servicios/…' : $p->publicPath();
        $hub = ServicePage::where('page_type', ServicePage::TYPE_HUB)->first(['id', 'name']);
        $cats = ServicePage::where('page_type', ServicePage::TYPE_CATEGORY)->when($p->id, fn ($q) => $q->whereKeyNot($p->id))->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug']);

        // Imágenes: si la portada es anterior a la galería, encabeza la lista.
        $cover = $p->getAttributes()['cover_image_url'] ?? null;
        $images = ($create ? ($src?->images ?? collect()) : $p->images)->toBase()->map(fn ($i) => ['url' => $i->image_url, 'src' => $i->url, 'alt' => (string) $i->alt_text]);
        if ($cover && $images->isEmpty()) {
            $images->push(['url' => $cover, 'src' => UploadPath::url($cover), 'alt' => (string) $p->cover_image_alt]);
        }
        $blocks = $create ? collect() : $p->sections->map(fn ($s) => [
            'type' => (self::BLOCKS + CategoryFicha::BLOCKS)[$s->type] ?? $s->type, 'title' => trim(strip_tags((string) $s->title)), 'on' => (bool) $s->is_active,
        ]);

        $stat = $create ? null : ServiceReviews::stat($p, ServiceReviews::of($p));
        $avg = $p->isAutoRating() ? ($stat['average'] ?? null) : $p->rating_average_displayed;
        $showPrice = $p->show_price && (float) $p->price > 0;

        $live = ['id' => $create ? 'live-create' : 'live-editor', 'label' => 'Ir a editor en vivo', 'icon' => 'layout', 'group' => 2, 'permission' => ['service-pages', 'edit'],
            'tooltip' => $create ? 'Guarda la página como inactiva y abre su editor en vivo' : 'Abrir los bloques de ' . $path];
        if ($editor) {
            $live['href'] = $editor;
        }
        $actions = ! $ro ? [
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            $live,
        ] : [
            ['id' => 'create', 'label' => 'Nueva página de servicio', 'icon' => 'create', 'group' => 0, 'href' => route('admin.service-pages-v2.create'), 'permission' => ['service-pages', 'create'], 'tooltip' => 'Nueva página de servicio'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['service-pages', 'edit'], 'tooltip' => 'Editar la página de servicio'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.service-pages-v2.create', ['copy' => $p->id]), 'permission' => ['service-pages', 'create'], 'tooltip' => 'Nueva página a partir de esta (queda inactiva)'],
            $live,
            ['id' => 'test-track', 'label' => 'Ver en el sitio', 'icon' => 'external', 'group' => 2, 'enabled' => (bool) $p->is_active, 'tooltip' => $p->is_active ? 'Abrir ' . $path : 'Está inactiva: su página no es pública'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['service-pages', 'delete'], 'tooltip' => 'Eliminar (las reseñas quedan sin servicio)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
        ];

        $history = $create ? [] : self::history($p->id);
        $tabs = [
            ['key' => 'general', 'label' => 'General'],
            ['key' => 'bloques', 'label' => 'Bloques', 'count' => $blocks->count()],
            ['key' => 'imagenes', 'label' => 'Imágenes', 'count' => $images->count()],
            ['key' => 'rating', 'label' => 'Rating y reseñas', 'count' => $stat['all'] ?? 0],
            ['key' => 'seo', 'label' => 'SEO y FAQ'],
        ];
        if (! $create) {
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }
        $parentName = ListController::parentName($p, $hub);
        $eyebrow = ['hub' => 'HUB', 'category' => 'CATEGORÍA DE SERVICIO'][$p->page_type] ?? 'SERVICIO';

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $create ? 'Nueva página de servicio' : 'Página de servicio ' . $p->name,
            'crumb' => 'Páginas de Servicio',
            'indexUrl' => $index,
            'classic' => route('admin.service-pages.index'),
            'actions' => $actions,
            'pageKey' => $create ? null : 'service-pages-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => '#fff4ec', 'tileColor' => '#c2410c',
                'svg' => 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
                'eyebrow' => $eyebrow . ($parentName !== '—' && ! $create ? ' · ' . mb_strtoupper($parentName) : ''),
                'name' => $p->name ?: 'Nuevo servicio',
                'status' => $p->is_active ? ['Activo', 'ok'] : ['Inactivo', 'neu'],
                'idLabel' => 'Slug', 'id' => $p->slug ?: '—',
                'keys' => [['URL', $path], ['Orden', (string) $p->sort_order]],
                'chips' => [
                    ['PRECIO', $showPrice ? ListController::money((float) $p->price, $p->currency) : 'Oculto'],
                    ['CALIFICACIÓN', $avg === null ? '—' : number_format((float) $avg, 1) . ' ★', '#a16207'],
                    ['RESEÑAS', (string) ($stat['all'] ?? 0)],
                ],
            ],
            'panels' => 'admin.service-pages-v2.panels',
            'data' => [
                'p' => $p, 'ro' => $ro, 'create' => $create, 'path' => $path, 'host' => parse_url(url('/'), PHP_URL_HOST), 'cover' => $cover, 'images' => $images, 'blocks' => $blocks,
                'showPrice' => $showPrice, 'parentName' => $parentName, 'history' => $history, 'stat' => $stat, 'canEdit' => $canEdit, 'editorUrl' => $canEdit ? $editor : null,
                'types' => array_map(fn ($t) => $t[0], ListController::TYPES),
                'parents' => ['' => $cats->isEmpty() ? '— Ninguna: aún no hay categorías —' : '— Ninguna —'] + $cats->pluck('name', 'id')->all(),
                'spData' => [
                    'cats' => (object) $cats->pluck('slug', 'id')->all(), 'hub' => $hub?->name, 'canEdit' => $canEdit, 'page' => $p->name,
                    'columns' => ReviewsController::columns(), 'tableExport' => Grid::tableExportUrl(),
                    'urls' => $create ? null : ['data' => $base . '/resenas', 'available' => $base . '/resenas/disponibles', 'attach' => $base . '/resenas/asociar', 'detach' => $base . '/resenas/quitar', 'visibility' => $base . '/resenas/visibilidad', 'order' => $base . '/resenas/orden'],
                ],
            ],
            'config' => [
                'mode' => $mode, 'id' => $p->id, 'label' => $p->name ?: 'Nueva página de servicio',
                'noun' => ['one' => 'página de servicio', 'many' => 'páginas de servicio'],
                'saveUrl' => $create ? route('admin.service-pages-v2.store') : route('admin.service-pages-v2.update', $p->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.service-pages-v2.dependencies'), 'destroy' => route('admin.service-pages-v2.destroy'),
                'testTrackUrl' => $create ? null : url($path),
                'tabLabels' => ['general' => 'General', 'imagenes' => 'Imágenes', 'rating' => 'Rating y reseñas', 'seo' => 'SEO y FAQ'],
                'urlBase' => 'servicios', 'seoMax' => [160, 500],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }

    /** Historial desde Auditoría. Los movimientos de reseñas traen su propio texto (ServiceReviewLinker). */
    private static function history(int $id): array
    {
        $logs = SystemLog::where('entity_type', 'service_page')->where('entity_id', $id)->orderByDesc('performed_at')->orderByDesc('id')->limit(100)->get();
        $users = User::whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return $logs->map(function ($l) use ($users) {
            $new = (array) ($l->new_value ?? []);
            $keys = array_values(array_intersect(array_keys(self::LABELS), array_keys($new)));
            $names = array_map(fn ($k) => self::LABELS[$k], $keys);
            $what = match (true) {
                $l->action === 'created' => 'Creó la página',
                ! $new && $l->description => $l->description,
                $keys === ['is_active'] => ($new['is_active'] ? 'Activó' : 'Desactivó') . ' la página',
                ! $keys => 'Actualizó la página',
                default => 'Cambió ' . (count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' y ' . end($names) : $names[0]),
            };
            $u = $users[$l->performed_by_user_id] ?? null;

            return [SapDate::dt($l->performed_at), $u ? Grid::userName($u) : 'Sistema', $what, $l->action === 'created' ? '#15803d' : '#2563eb'];
        })->all();
    }
}
