<?php

namespace App\Http\Controllers\Backend\HomeSectionsV2;

use App\Http\Controllers\Backend\HomeSectionController;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection as Coll;
use App\Models\HomeSection;
use App\Models\Products;
use App\Support\LinkTarget;
use App\Support\LogisticsV2\Grid;
use App\Support\LogisticsV2\History;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Inicio - Secciones v2 — Ficha (Crear / Ver / Editar / Copiar): General, Configuración (todos los tipos reales, con la
 * lista de productos que mostrará), Slides (Slider Principal), Dónde se usa e Historial. Guarda con el controlador clásico
 * a través de ClassicSections, que además conserva intacto lo que no se tocó.
 */
class FichaController extends Controller
{
    private const LABELS = [
        'type' => 'el tipo', 'page' => 'la página', 'zone' => 'la zona', 'name' => 'el nombre interno', 'title' => 'el título del encabezado',
        'heading_link' => 'el enlace del encabezado', 'config' => 'la configuración', 'sort_order' => 'el orden', 'is_active' => 'el estado',
    ];

    private const USES_SHOWN = 200;

    public function create(Request $request)
    {
        $src = $request->filled('copy') ? HomeSection::find($request->query('copy')) : null;
        $page = isset(Sections::PAGES[(string) $request->query('page')]) ? (string) $request->query('page') : 'home';
        $s = new HomeSection(['type' => 'product_carousel', 'page' => $page, 'zone' => 'stack', 'is_active' => true, 'config' => ['source' => 'featured', 'limit' => 12]]);
        if ($src) {
            $s->fill($src->only(['type', 'page', 'zone', 'title', 'config', 'heading_link']));
            $s->name = mb_substr(Sections::label($src), 0, 142) . ' (copia)';
            $s->is_active = false;
        }

        return $this->render($s, 'crear', $src);
    }

    public function store(Request $request): JsonResponse
    {
        $src = $request->filled('copy_from') ? HomeSection::find($request->input('copy_from')) : null;
        $this->check($request, null, $src);
        $page = (string) $request->input('page');
        $request->merge(['sort_order' => $this->nextOrder($page)]);
        if ($page !== HomeSection::PAGE_PRODUCT_CUSTOM) {
            $request->merge(['product_id' => null]);
        }
        $id = DB::transaction(function () use ($request, $src, $page) {
            $id = (int) ClassicSections::for($src)->store($request)->getData(true)['section']['id'];
            if ($src && $src->type === 'hero_slider' && $request->input('type') === 'hero_slider') {
                foreach ($src->slides()->orderBy('id')->get() as $slide) {
                    $slide->replicate()->fill(['home_section_id' => $id])->save();
                }
            }
            $this->placeAt($page, $id, $request->input('position'));

            return $id;
        });
        $hero = $request->input('type') === 'hero_slider';

        return response()->json([
            'ok' => true, 'id' => $id,
            'message' => 'Sección creada.' . ($hero && ! $src ? ' Ahora agrega sus slides.' : ''),
            'redirect' => route('admin.home-sections-v2.show', $id) . ($hero ? '?tab=slides' : ''),
        ]);
    }

    public function show(HomeSection $section)
    {
        return $this->render($section, 'ver');
    }

    public function edit(HomeSection $section)
    {
        return $this->render($section, 'editar');
    }

    public function update(Request $request, HomeSection $section): JsonResponse
    {
        $this->check($request, $section, $section);
        $page = (string) $request->input('page');
        $moved = $page !== $section->page;
        $was = Sections::position($section);
        $request->merge(['sort_order' => $moved ? $this->nextOrder($page) : $section->sort_order]);
        DB::transaction(function () use ($request, $section, $page, $moved, $was) {
            ClassicSections::for($section)->update($request, (string) $section->id);
            if ($moved || ($was && $request->filled('position') && (int) $request->input('position') !== $was[0])) {
                $this->placeAt($page, $section->id, $request->input('position'));
            }
        });

        return response()->json(['ok' => true, 'message' => 'Sección actualizada.', 'redirect' => route('admin.home-sections-v2.show', $section->id)]);
    }

    /** «Productos que mostrará» con lo que se está capturando, sin guardar. */
    public function products(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(Sections::TYPES))], 'section_id' => ['nullable', 'integer'], 'product_id' => ['nullable', 'integer'], 'page' => ['nullable', 'string']]);
        $sample = Sections::isBlock($data['page'] ?? null)
            ? (! empty($data['product_id']) ? Products::find($data['product_id']) : Sections::sample(HomeSection::find($data['section_id'] ?? 0)))
            : null;

        return response()->json(Sections::products($data['type'], app(ClassicSections::class)->configFrom($request, $data['type']), $sample) ?? ['items' => [], 'note' => '']);
    }

    private function nextOrder(string $page): int
    {
        return in_array($page, Sections::ORDERED, true) ? 1 + (int) (HomeSection::where('page', $page)->max('sort_order') ?? -1) : 0;
    }

    /** Lleva la sección a la posición pedida con el reordenar clásico (renumera solo su página). */
    private function placeAt(string $page, int $id, mixed $position): void
    {
        if (! in_array($page, Sections::ORDERED, true) || $position === null) {
            return;
        }
        $ids = Sections::order($page);
        $new = Sections::place($ids, $id, (int) $position);
        if ($new !== $ids) {
            app(ClassicSections::class)->reorder(new Request(['order' => $new]));
        }
    }

    /** Lo que el clásico no revisa. Lo que ya estaba guardado y no se tocó nunca impide guardar. */
    private function check(Request $request, ?HomeSection $s, ?HomeSection $from): void
    {
        foreach (['html', 'faq_description'] as $k) {
            if (is_string($request->input($k))) {
                $request->merge([$k => str_replace("\r\n", "\n", $request->input($k))]);
            }
        }
        $request->validate([
            'page' => ['required', Rule::in(array_keys(Sections::PAGES))],
            'type' => ['required', 'string'],
            'name' => [Rule::requiredIf($request->input('page') === HomeSection::PAGE_PRODUCT_TEMPLATE), 'nullable', 'string', 'max:150'],
            'title' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'product_id' => [Rule::requiredIf(! $s && $request->input('page') === HomeSection::PAGE_PRODUCT_CUSTOM), 'nullable', 'integer', 'exists:products,id'],
            'product_ids' => ['nullable', 'array', 'max:500'], 'product_ids.*' => ['nullable', 'integer'],
            'pcb_product_ids' => ['nullable', 'array', 'max:500'], 'pcb_product_ids.*' => ['nullable', 'integer'],
            'pc_product_ids' => ['nullable', 'array', 'max:500'], 'pc_product_ids.*' => ['nullable', 'integer'],
            'category_ids' => ['nullable', 'array', 'max:500'], 'category_ids.*' => ['nullable', 'integer'],
            'card_items' => ['nullable', 'array'], 'card_items.*.text' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer'], 'pcb_limit' => ['nullable', 'integer'],
            'html' => ['nullable', 'string'], 'faq_description' => ['nullable', 'string'], 'tag' => ['nullable', 'string', 'max:255'], 'pcb_tag' => ['nullable', 'string', 'max:255'],
        ], [
            'page.required' => 'Elige la página.', 'page.in' => 'Esa página no existe.', 'type.required' => 'Elige el tipo de sección.',
            'name.required' => 'La plantilla necesita un nombre interno.', 'name.max' => 'El nombre interno admite máximo 150 caracteres.',
            'title.max' => 'El título admite máximo 255 caracteres.',
            'position.*' => 'El orden es un número entero desde 1.',
            'product_id.required' => 'Elige el producto que tendrá esta sección.', 'product_id.exists' => 'Ese producto ya no existe.',
            'limit.integer' => 'El límite de productos es un número entero.', 'pcb_limit.integer' => 'El límite de productos es un número entero.',
            'card_items.*.text.max' => 'El texto de una ficha admite máximo 120 caracteres.',
        ]);

        $page = (string) $request->input('page');
        $type = (string) $request->input('type');
        if ($s && $page !== $s->page && ($lock = $this->pageLock($s))) {
            throw ValidationException::withMessages(['page' => $lock]);
        }
        if ($s && $page !== $s->page && $page === HomeSection::PAGE_PRODUCT_CUSTOM) {
            throw ValidationException::withMessages(['page' => 'Una sección personalizada se crea para un producto: usa «Nueva sección».']);
        }
        if (! in_array($type, ClassicSections::types($page), true)) {
            throw ValidationException::withMessages(['type' => 'Ese tipo de sección no está disponible en «' . Sections::PAGES[$page] . '».']);
        }

        $err = [];
        $url = function (string $field, mixed $link, ?array $was) use (&$err) {
            $link = LinkTarget::normalize(is_array($link) ? $link : null);
            if ($link && $link['type'] === 'custom' && ! preg_match('#^(https?://|/|\#|mailto:|tel:)#i', $link['url']) && ! ClassicSections::same($link, LinkTarget::normalize($was))) {
                $err[$field] = 'El enlace debe empezar con / o https://';
            }
        };
        $url('heading_link', $request->input('heading_link'), $from?->heading_link);

        if (app(ClassicSections::class)->changed($request, $from)) {
            $was = $from && $from->type === $type ? ClassicSections::payload($type, $from->config ?? []) : [];
            foreach (['banner' => ['banner_link'], 'dual_banner' => ['left_link', 'right_link'], 'product_carousel_banner' => ['pcb_banner_link']][$type] ?? [] as $k) {
                $url($k, $request->input($k), $was[$k] ?? null);
            }
            if ($type === 'card_carousel') {
                foreach ((array) $request->input('card_items', []) as $i => $c) {
                    $url('card_items', $c['link'] ?? null, $was['card_items'][$i]['link'] ?? null);
                }
            }
            $p = ['product_carousel' => '', 'product_carousel_banner' => 'pcb_', 'pool_calculator' => 'pc_'][$type] ?? null;
            if ($p !== null) {
                $source = $request->input($p . 'source');
                $need = ['category' => ['category_id', 'Elige la categoría.'], 'brand' => ['brand_id', 'Elige la marca.'], 'collection' => ['collection_id', 'Elige la colección.'],
                    'tag' => ['tag', 'Escribe la etiqueta.'], 'manual' => ['product_ids', 'Agrega al menos un producto.']][$source] ?? null;
                if ($need && ! array_filter((array) $request->input($p . $need[0]))) {
                    $err[$p . $need[0]] = $need[1];
                }
                $limit = $request->input($p . 'limit');
                if ($p !== 'pc_' && $limit !== null && ! ClassicSections::same($limit, $was[$p . 'limit'] ?? null) && ($limit < 1 || $limit > 50)) {
                    $err[$p . 'limit'] = $limit < 1 ? 'El límite de productos debe ser mayor que 0.' : 'El límite de productos es de 50 como máximo.';
                }
            }
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }
    }

    /** Por qué no se puede cambiar de página; null si se puede. */
    private function pageLock(HomeSection $s): ?string
    {
        if ($s->page === HomeSection::PAGE_PRODUCT_CUSTOM) {
            return 'Es propia de un producto: su página no se cambia.';
        }

        return $s->page === HomeSection::PAGE_PRODUCT_TEMPLATE && $s->productAssignments()->exists() ? 'La plantilla está en uso: su página no se cambia.' : null;
    }

    private function render(HomeSection $s, string $mode, ?HomeSection $src = null)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $base = $create ? null : route('admin.home-sections-v2.show', $s->id);
        $index = route('admin.home-sections-v2.index');
        $hero = $s->type === 'hero_slider';
        $label = $create && ! $src ? 'Nueva sección' : Sections::label($s);
        $pos = $create ? null : Sections::position($s);
        $uses = $create ? 0 : $s->productAssignments()->count();
        $sample = $create ? ($src ? Sections::sample($src) : null) : Sections::sample($s);
        $slides = $create ? collect() : SlideListController::rows($s);
        $site = $create ? null : $this->siteUrl($s, $sample);
        $canEdit = Grid::can('home-sections', 'edit');
        $slidesUrl = $create ? null : route('admin.home-sections-v2.slides.index', $s->id);

        $actions = ! $ro ? [
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
        ] : array_values(array_filter([
            ['id' => 'create', 'label' => 'Nueva sección', 'icon' => 'create', 'group' => 0, 'href' => route('admin.home-sections-v2.create'), 'permission' => ['home-sections', 'create'], 'tooltip' => 'Nueva sección'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['home-sections', 'edit'], 'tooltip' => 'Editar la sección'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.home-sections-v2.create', ['copy' => $s->id]), 'permission' => ['home-sections', 'create'], 'tooltip' => 'Nueva sección a partir de esta (queda inactiva)'],
            $hero ? ['id' => 'slides', 'label' => 'Slides del slider', 'icon' => 'layout', 'group' => 2, 'href' => $slidesUrl, 'tooltip' => 'Lista de slides de este slider'] : null,
            ['id' => 'test-track', 'label' => 'Ver en el sitio', 'icon' => 'external', 'group' => 2, 'enabled' => $s->is_active && $site, 'tooltip' => $s->is_active && $site ? 'Abrir la página donde se ve' : ($s->is_active ? 'Hoy no se ve en ninguna página' : 'Está inactiva: no se ve en el sitio')],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['home-sections', 'delete'], 'tooltip' => 'Eliminar (pide confirmación)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
        ]));

        $history = $create ? [] : History::timeline('home_section', $s->id, self::LABELS, 'la sección');
        $tabs = [['key' => 'general', 'label' => 'General']];
        if (! $ro || ! $hero) {
            $tabs[] = ['key' => 'config', 'label' => 'Configuración'];
        }
        if (! $ro || $hero) {
            $tabs[] = ['key' => 'slides', 'label' => 'Slides', 'count' => $slides->count()];
        }
        if (! $create) {
            $tabs[] = ['key' => 'uso', 'label' => 'Dónde se usa', 'count' => $uses];
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }
        $counts = collect([$s->id => $uses]);
        $useText = $create ? '—' : Sections::use($s, $counts, collect($sample && $s->page === 'product_custom' ? [$s->id => $sample->name] : []));
        $v = ClassicSections::payload($s->type, $s->config ?? []);

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $create ? 'Nueva sección' : 'Sección ' . $label,
            'crumb' => 'Inicio - Secciones',
            'indexUrl' => $index,
            'classic' => route('admin.home-sections.index'),
            'actions' => $actions,
            'pageKey' => $create ? null : 'home-sections-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => '#fff4ec', 'tileColor' => '#c2410c',
                'svg' => 'M4 3h16a1 1 0 0 1 1 1v5a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1ZM4 14h7a1 1 0 0 1 1 1v5a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5a1 1 0 0 1 1-1ZM17 14h3a1 1 0 0 1 1 1v5a1 1 0 0 1-1 1h-3a1 1 0 0 1-1-1v-5a1 1 0 0 1 1-1Z',
                'eyebrow' => 'SECCIÓN · ' . mb_strtoupper(Sections::PAGES[$s->page] ?? $s->page),
                'name' => $label,
                'status' => $s->is_active ? ['Activa', 'ok'] : ['Inactiva', 'neu'],
                'idLabel' => 'Tipo', 'id' => Sections::TYPES[$s->type] ?? $s->type,
                'keys' => [['Zona', Sections::ZONES[$s->zone ?: 'stack'] ?? $s->zone], ['Orden', $pos ? $pos[0] . ' de ' . $pos[1] : '—'], ['Encabezado', $s->title ?: '—']],
                'chips' => array_values(array_filter([['EN USO', $useText], $hero ? ['SLIDES', (string) $slides->count()] : null])),
            ],
            'panels' => 'admin.home-sections-v2.panels',
            'data' => [
                's' => $s, 'ro' => $ro, 'create' => $create, 'src' => $src, 'v' => $v, 'hero' => $hero, 'pos' => $pos, 'uses' => $uses, 'useText' => $useText,
                'canEdit' => $canEdit, 'slides' => $slides, 'slidesUrl' => $slidesUrl, 'srcSlides' => $src && $src->type === 'hero_slider' ? $src->slides()->count() : 0,
                'pageLock' => $create ? null : $this->pageLock($s), 'owner' => $s->page === HomeSection::PAGE_PRODUCT_CUSTOM ? $sample : null,
                'headingLink' => ClassicSections::link($s->heading_link),
                'opts' => $this->options($v), 'picked' => $this->picked($v), 'preview' => Sections::products($s->type, $s->config, $sample),
                'usage' => $create ? null : $this->usage($s, $uses), 'site' => $site, 'history' => $history,
                'ui' => [
                    'types' => collect(Sections::PAGES)->map(fn ($l, $p) => ClassicSections::types($p)), 'sources' => collect(Sections::PAGES)->map(fn ($l, $p) => ClassicSections::sources($p)),
                    'typeLabels' => Sections::TYPES, 'sourceLabels' => Sections::SOURCES,
                    'sizes' => collect(Sections::ORDERED)->mapWithKeys(fn ($p) => [$p => HomeSection::where('page', $p)->count()]), 'page' => $s->page, 'type' => $s->type, 'create' => $create,
                    'searchUrl' => route('admin.home-sections.products.search'), 'tagsUrl' => route('admin.home-sections.tags.suggestions'), 'previewUrl' => route('admin.home-sections-v2.products'),
                ],
            ],
            'config' => [
                'mode' => $mode, 'id' => $s->id, 'label' => $label,
                'noun' => ['one' => 'sección', 'many' => 'secciones'],
                'saveUrl' => $create ? route('admin.home-sections-v2.store') : route('admin.home-sections-v2.update', $s->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.home-sections-v2.dependencies'), 'destroy' => route('admin.home-sections-v2.destroy'),
                'testTrackUrl' => $site, 'tabLabels' => ['general' => 'General', 'config' => 'Configuración'],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }

    /** Página pública donde hoy se ve; null si no hay ninguna. */
    private function siteUrl(HomeSection $s, ?Products $sample): ?string
    {
        if ($s->page === 'home') {
            return route('home');
        }
        if ($s->page === 'collection') {
            $c = Coll::where('is_active', true)->doesntHave('sections')->orderBy('sort_order')->first();

            return $c ? route('collection.show', $c->slug) : null;
        }
        if ($s->page === 'product') {
            $sample = config('shop.product_global_sections') ? Products::where('is_active', true)->where('publish_on_website', true)->first() : null;
        }

        return $sample && $sample->is_active && $sample->publish_on_website ? route('product.show', $sample->slug) : null;
    }

    /** Datos reales de «Dónde se usa». */
    private function usage(HomeSection $s, int $uses): array
    {
        $rows = [];
        $note = '';
        if (Sections::isBlock($s->page)) {
            $rows = $s->productAssignments()->with('product')->orderBy('id')->limit(self::USES_SHOWN)->get()->filter(fn ($a) => $a->product)->map(fn ($a) => [
                'name' => $a->product->name, 'sub' => $a->product->sku ?: '—', 'url' => route('admin.products-v2.show', $a->product_id),
                'st' => ! $a->is_visible ? ['Oculta en este producto', 'warn'] : ($a->product->is_active && $a->product->publish_on_website ? ['Visible', 'ok'] : ['Producto no publicado', 'neu']),
            ])->values()->all();
            $note = $s->page === 'product_template' ? 'Es plantilla: editarla cambia todos los productos que la usan. Se asigna o se quita desde la ficha de cada producto o en la edición masiva.' : 'Es propia de este producto: ningún otro la usa.';
        } elseif ($s->page === 'collection') {
            $q = Coll::doesntHave('sections');
            $uses = (clone $q)->count();
            $rows = $q->orderBy('sort_order')->orderBy('name')->limit(self::USES_SHOWN)->get()->map(fn (Coll $c) => [
                'name' => $c->name, 'sub' => '/coleccion/' . $c->slug, 'url' => route('admin.collections-v2.show', $c->id), 'st' => $c->is_active ? ['Visible', 'ok'] : ['Colección inactiva', 'neu'],
            ])->all();
            $note = 'Una colección con bloques propios (editor en vivo) muestra los suyos y no estas secciones.';
        } elseif ($s->page === 'product') {
            $note = config('shop.product_global_sections') ? 'Sale en todas las páginas de producto.' : 'Las secciones globales de producto están apagadas en el sitio: usa plantillas de producto.';
        } else {
            $note = 'Sale en la página de inicio, en el orden de la lista.';
        }

        return ['rows' => $rows, 'total' => $uses, 'note' => $note, 'head' => $s->page === 'collection' ? ['Colección', 'Dirección'] : ['Producto', 'SKU']];
    }

    /** Opciones de los selectores: las del editor clásico, más la que ya está guardada aunque esté inactiva o ya no exista. */
    private function options(array $v): array
    {
        $cats = collect(HomeSectionController::categoryOptions())->pluck('label', 'id');
        $brands = Brand::orderBy('name')->pluck('name', 'id');
        $colls = Coll::where('is_active', true)->orderBy('name')->pluck('name', 'id');
        $out = [];
        foreach (['', 'pcb_', 'pc_'] as $p) {
            foreach (['category_id' => [$cats, Category::class, 'Selecciona una categoría'], 'brand_id' => [$brands, Brand::class, 'Selecciona una marca'], 'collection_id' => [$colls, Coll::class, 'Selecciona una colección']] as $k => [$list, $model, $ph]) {
                $cur = $v[$p . $k] ?? null;
                $list = $list->all();
                if ($cur && ! isset($list[$cur])) {
                    $name = $model::find($cur)?->name;
                    $list[$cur] = $name ? $name . ' (inactiva)' : '#' . $cur . ' (ya no existe)';
                }
                $out[$p . $k] = ['' => $ph] + $list;
            }
        }

        return $out + ['categories' => $cats->all()];
    }

    /** Nombres de los productos y categorías elegidos a mano, en su orden; los que ya no existen se muestran y se conservan. */
    private function picked(array $v): array
    {
        $out = [];
        foreach (['product_ids', 'pcb_product_ids', 'pc_product_ids'] as $k) {
            $ids = $v[$k] ?? [];
            $all = $ids ? Products::withTrashed()->whereIn('id', $ids)->get(['id', 'name', 'sku', 'is_active', 'publish_on_website', 'deleted_at'])->keyBy('id') : collect();
            $out[$k] = array_map(function ($id) use ($all) {
                $p = $all[(int) $id] ?? null;

                return ['id' => $id, 'name' => $p?->name ?? 'Producto #' . $id, 'sub' => $p?->sku ?? '', 'st' => ! $p ? 'Ya no existe' : ($p->deleted_at ? 'En la papelera' : ($p->is_active && $p->publish_on_website ? '' : 'No publicado'))];
            }, $ids);
        }
        $ids = $v['category_ids'] ?? [];
        $all = $ids ? Category::whereIn('id', $ids)->get(['id', 'name', 'is_active'])->keyBy('id') : collect();
        $out['category_ids'] = array_map(fn ($id) => ['id' => $id, 'name' => $all[(int) $id]->name ?? 'Categoría #' . $id, 'sub' => '', 'st' => ! isset($all[(int) $id]) ? 'Ya no existe' : ($all[(int) $id]->is_active ? '' : 'Inactiva')], $ids);

        return $out;
    }
}
