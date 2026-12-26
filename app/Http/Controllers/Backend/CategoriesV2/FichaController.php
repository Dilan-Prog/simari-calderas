<?php

namespace App\Http\Controllers\Backend\CategoriesV2;

use App\Http\Controllers\Backend\CategoryController;
use App\Http\Controllers\Backend\CategoryFilterController;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CategorySection;
use App\Models\Products;
use App\Services\Catalog\CategorySlugs;
use App\Support\LogisticsV2\Grid;
use App\Support\LogisticsV2\History;
use App\Support\ProductAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Categorías v2 — Ficha (Crear / Ver / Editar / Copiar) de Ecommerce-categories.dc.html: General, Subcategorías,
 * Productos, Filtros técnicos, Bloques, SEO y FAQ e Historial. Guarda con el mismo CategoryController de siempre (ruta
 * completa en el slug, 301 de la URL vieja, FAQ), así que el panel clásico, la app y esta ficha no pueden divergir.
 * «Ir a editor en vivo» al crear guarda primero la categoría como inactiva y abre su editor.
 */
class FichaController extends Controller
{
    /** Nombre visible de cada tipo de bloque del editor en vivo. */
    public const BLOCKS = [
        'product_grid' => 'Productos en filas', 'product_carousel' => 'Carrusel de productos', 'product_carousel_banner' => 'Carrusel con banner',
        'text_block' => 'Título y párrafo', 'banner' => 'Banner', 'dual_banner' => 'Banner doble', 'category_grid' => 'Grid de categorías',
        'brand_carousel' => 'Carrusel de marcas', 'brand_logos' => 'Bloque de marcas (logotipos propios)', 'html_block' => 'Bloque HTML',
        'content_tabs' => 'Descripción por secciones', 'benefits_grid' => 'Beneficios / características', 'process_steps' => 'Proceso / cómo funciona',
        'gallery_carousel' => 'Galería / carrusel', 'cta_final' => 'CTA final', 'button' => 'Botón', 'table_block' => 'Tabla',
    ];

    private const LABELS = [
        'name' => 'el nombre', 'slug' => 'el slug (URL)', 'parent_id' => 'la categoría padre', 'description' => 'la descripción', 'image_url' => 'la imagen',
        'sort_order' => 'el orden', 'is_active' => 'el estado', 'seo_title' => 'el título SEO', 'seo_description' => 'la meta descripción', 'faqs' => 'las preguntas frecuentes',
    ];

    private const PRODUCTS_SHOWN = 100;

    public function create(Request $request)
    {
        $c = new Category(['is_active' => true]);
        if ($request->filled('copy') && ($src = Category::find($request->copy))) {
            $c->fill($src->only(['parent_id', 'description', 'image_url', 'seo_title', 'seo_description', 'faqs']));
            $c->name = mb_substr($src->name, 0, 112) . ' (copia)';
            $c->slug = $src->slug . '-copia';
            $c->is_active = false;
        } elseif ($request->filled('parent') && CategoryTree::parentError(CategoryTree::all(), null, (int) $request->parent) === null) {
            $c->parent_id = (int) $request->parent;
        }
        $c->sort_order = 1 + (int) Category::where('parent_id', $c->parent_id)->max('sort_order');

        return $this->render($c, 'crear');
    }

    public function store(Request $request): JsonResponse
    {
        $this->check($request, null);
        $toEditor = $request->input('then') === 'editor';
        if ($toEditor) {
            $request->merge(['is_active' => false]);
        }
        $id = app(CategoryController::class)->store($request)->getData(true)['category']['id'];

        return response()->json([
            'ok' => true, 'id' => $id,
            'message' => $toEditor ? 'Categoría guardada como inactiva.' : 'Categoría creada.',
            'redirect' => $toEditor ? route('admin.categories.live-editor', $id) : route('admin.categories-v2.show', $id),
        ]);
    }

    public function show(Category $category)
    {
        return $this->render($category, 'ver');
    }

    public function edit(Category $category)
    {
        return $this->render($category, 'editar');
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $this->check($request, $category);
        $order = array_map('intval', (array) $request->input('children_order', []));
        app(CategoryController::class)->update($request, (string) $category->id);

        // Orden de las subcategorías (arrastrar en la pestaña): solo las suyas y solo si cambió.
        if ($order) {
            $children = $category->children()->orderBy('sort_order')->orderBy('name')->get()->keyBy('id');
            $order = array_values(array_filter($order, fn ($id) => $children->has($id)));
            if ($order !== array_slice($children->keys()->all(), 0, count($order)) && count($order) === $children->count()) {
                foreach ($order as $i => $id) {
                    $children[$id]->update(['sort_order' => $i + 1]);
                }
            }
        }

        return response()->json(['ok' => true, 'message' => 'Categoría actualizada.', 'redirect' => route('admin.categories-v2.show', $category->id)]);
    }

    /** Quita la categoría de un producto que la tiene como adicional (la principal se cambia en la ficha del producto). */
    public function detachProduct(Category $category, int $product): JsonResponse
    {
        $p = Products::findOrFail($product);
        $before = ProductAudit::sortedIds($p->additionalCategories()->pluck('product_categories.id'));
        if ((int) $p->category_id === (int) $category->id || ! in_array((int) $category->id, $before, true)) {
            return response()->json(['message' => 'Solo se puede quitar de los productos que la tienen como adicional; la principal se cambia en la ficha del producto.'], 422);
        }
        $p->syncAdditionalCategories(array_values(array_diff($before, [(int) $category->id])));
        ProductAudit::log($p, 'additional_categories', $before, ProductAudit::sortedIds($p->additionalCategories()->pluck('product_categories.id')));

        return response()->json(['ok' => true, 'message' => $p->name . ': ya no está en esta categoría.', 'redirect' => route('admin.categories-v2.show', $category->id) . '?tab=productos']);
    }

    /** Validaciones propias de la ficha; las demás (URL repetida, largo) las hace CategoryController al guardar. */
    private function check(Request $request, ?Category $c): void
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:150'],
            'level' => ['required', 'in:1,2,3'],
            'parent_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65000'],
            'seo_title' => ['nullable', 'string', 'max:60'],
            'seo_description' => ['nullable', 'string', 'max:160'],
            'faq_items.*.question' => ['nullable', 'string', 'max:300'],
            'faq_items.*.answer' => ['nullable', 'string', 'max:5000'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre admite máximo 120 caracteres.',
            'slug.required' => 'El slug es obligatorio.',
            'slug.max' => 'El slug admite máximo 150 caracteres.',
            'image_url.max' => 'La URL de la imagen admite máximo 255 caracteres.',
            'sort_order.required' => 'El orden es obligatorio.',
            'sort_order.integer' => 'El orden es un número entero.',
            'sort_order.min' => 'El orden no puede ser negativo.',
            'seo_title.max' => 'El título SEO tiene ' . mb_strlen((string) $request->seo_title) . ' caracteres; el máximo es 60.',
            'seo_description.max' => 'La meta descripción tiene ' . mb_strlen((string) $request->seo_description) . ' caracteres; Google muestra hasta 160.',
            'faq_items.*.question.max' => 'Una pregunta admite máximo 300 caracteres.',
            'faq_items.*.answer.max' => 'Una respuesta admite máximo 5,000 caracteres.',
        ]);

        foreach ((array) $request->input('faq_items', []) as $f) {
            if ((trim((string) ($f['question'] ?? '')) === '') !== (trim((string) ($f['answer'] ?? '')) === '')) {
                throw ValidationException::withMessages(['faq_items' => 'Cada pregunta frecuente necesita su pregunta y su respuesta.']);
            }
        }

        $level = (int) $request->level;
        $parentId = $level === 1 ? null : ((int) $request->parent_id ?: null);
        $request->merge(['parent_id' => $parentId]);
        if ($level > 1 && ! $parentId) {
            throw ValidationException::withMessages(['parent_id' => 'Una subcategoría necesita categoría padre.']);
        }
        if ($parentId && (! $c || (int) $c->parent_id !== $parentId)) {
            $tree = CategoryTree::all();
            $error = CategoryTree::parentError($tree, $c?->id, $parentId);
            if (! $error && $tree[$parentId]->level !== $level - 1) {
                $error = $level === 2 ? 'El padre de una subcategoría es una categoría principal (nivel 1).' : 'El padre de una categoría hija es una subcategoría (nivel 2).';
            }
            if ($error) {
                throw ValidationException::withMessages(['parent_id' => $error]);
            }
        }
        // La imagen se muestra ya resuelta a URL; si no se tocó, se conserva el valor guardado tal cual.
        if ($c && $request->input('image_url') === $c->image_url) {
            $request->merge(['image_url' => $c->getRawOriginal('image_url')]);
        }
    }

    private function render(Category $c, string $mode)
    {
        $create = $mode === 'crear';
        $ro = $mode === 'ver';
        $base = $create ? null : route('admin.categories-v2.show', $c->id);
        $index = route('admin.categories-v2.index');
        $editor = $create ? null : route('admin.categories.live-editor', $c->id);
        $tree = CategoryTree::all();
        $parent = $c->parent_id ? $tree->get($c->parent_id) : null;
        $level = min(CategoryTree::MAX_LEVEL, $create ? ($parent ? $parent->level + 1 : 1) : ($tree[$c->id]->level ?? 1));
        $canEdit = Grid::can('categories', 'edit');

        $own = $create ? [] : CategoryTree::subtree($tree, $c->id);
        $parents = $tree->filter(fn ($n) => ! in_array($n->cat->id, $own, true) && ($n->level < CategoryTree::MAX_LEVEL || $n->cat->id === (int) $c->parent_id))
            ->map(fn ($n) => ['id' => $n->cat->id, 'level' => min($n->level, 2), 'path' => $n->path, 'slug' => $n->cat->slug])->values()->all();

        $counts = $create ? [] : CategoryTree::productCounts();
        $children = $create ? collect() : $tree->filter(fn ($n) => (int) $n->cat->parent_id === $c->id)->map(fn ($n) => [
            'id' => $n->cat->id, 'name' => $n->cat->name, 'slug' => $n->cat->slug, 'level' => CategoryTree::LEVELS[min($n->level, 3)],
            'prods' => $counts[$n->cat->id] ?? 0, 'on' => (bool) $n->cat->is_active, 'url' => route('admin.categories-v2.show', $n->cat->id),
        ])->values();
        $prodCount = $create ? 0 : (int) ($counts[$c->id] ?? 0);
        $products = $create ? collect() : $this->products($c);
        $filters = $create ? null : app(CategoryFilterController::class)->show((string) $c->id)->getData(true);
        $blocks = $this->blocks($c);

        $live = ['id' => $create ? 'live-create' : 'live-editor', 'label' => 'Ir a editor en vivo', 'icon' => 'layout', 'group' => 2, 'permission' => ['categories', 'edit'],
            'tooltip' => $create ? 'Guarda la categoría como inactiva y abre su editor en vivo' : 'Abrir los bloques de /catalogo/' . $c->slug];
        if ($editor) {
            $live['href'] = $editor;
        }
        if (! $ro) {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
                $live,
            ];
        } else {
            $actions = [
                ['id' => 'create', 'label' => 'Nueva categoría', 'icon' => 'create', 'group' => 0, 'href' => route('admin.categories-v2.create'), 'permission' => ['categories', 'create'], 'tooltip' => 'Nueva categoría'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['categories', 'edit'], 'tooltip' => 'Editar la categoría'],
                ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 1, 'href' => route('admin.categories-v2.create', ['copy' => $c->id]), 'permission' => ['categories', 'create'], 'tooltip' => 'Nueva categoría a partir de esta (queda inactiva)'],
                $live,
                ['id' => 'test-track', 'label' => 'Ver en el sitio', 'icon' => 'external', 'group' => 2, 'enabled' => (bool) $c->is_active, 'tooltip' => $c->is_active ? 'Abrir /catalogo/' . $c->slug : 'Está inactiva: no se ve en la tienda'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['categories', 'delete'], 'tooltip' => 'Eliminar (no si tiene subcategorías o productos)'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ];
        }

        $history = $create ? [] : History::timeline('category', $c->id, self::LABELS, 'la categoría');
        $tabs = [['key' => 'general', 'label' => 'General']];
        if (! $create) {
            $tabs[] = ['key' => 'subcategorias', 'label' => 'Subcategorías', 'count' => $children->count()];
            $tabs[] = ['key' => 'productos', 'label' => 'Productos', 'count' => $prodCount];
            $tabs[] = ['key' => 'filtros', 'label' => 'Filtros técnicos', 'count' => count($filters['groups'])];
        }
        $tabs[] = ['key' => 'bloques', 'label' => 'Bloques', 'count' => $create ? null : count($blocks['items'])];
        $tabs[] = ['key' => 'seo', 'label' => 'SEO y FAQ'];
        if (! $create) {
            $tabs[] = ['key' => 'historial', 'label' => 'Historial', 'count' => count($history)];
        }
        $tabs = array_map(fn ($t) => array_filter($t, fn ($v) => $v !== null), $tabs);

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => $create ? 'Nueva categoría' : 'Categoría ' . $c->name,
            'crumb' => 'Categorías',
            'indexUrl' => $index,
            'classic' => route('admin.categories.index'),
            'actions' => $actions,
            'pageKey' => $create ? null : 'categories-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => '#fff4ec', 'tileColor' => '#c2410c',
                'svg' => 'M20 10a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-2.5a1 1 0 0 1-.8-.4l-.9-1.2A1 1 0 0 0 15 3h-2a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM20 21a1 1 0 0 0 1-1v-3a1 1 0 0 0-1-1h-2.9a1 1 0 0 1-.88-.55l-.42-.85a1 1 0 0 0-.92-.6H13a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM3 5a2 2 0 0 0 2 2h3M3 3v13a2 2 0 0 0 2 2h3',
                'eyebrow' => 'CATEGORÍA · NIVEL ' . $level,
                'name' => $c->name ?: 'Nueva categoría',
                'status' => $c->is_active ? ['Activa', 'ok'] : ['Inactiva', 'neu'],
                'idLabel' => 'Slug', 'id' => $create ? '—' : $c->slug,
                'keys' => [['Padre', $parent ? $parent->cat->name : 'Ninguna (principal)'], ['Orden', (string) $c->sort_order], ['URL', '/catalogo/' . ($create ? '…' : $c->slug)]],
                'chips' => [['PRODUCTOS', (string) $prodCount], ['SUBCATEGORÍAS', (string) $children->count()], ['FILTROS', (string) count($filters['groups'] ?? [])]],
            ],
            'panels' => 'admin.categories-v2.panels',
            'data' => [
                'c' => $c, 'ro' => $ro, 'create' => $create, 'level' => $level, 'parents' => $parents, 'parentPath' => $parent?->path,
                'ownSlug' => $c->slug ? CategorySlugs::ownSegment($c->slug) : '', 'children' => $children, 'products' => $products, 'prodCount' => $prodCount,
                'filters' => $filters, 'blocks' => $blocks, 'editorUrl' => $canEdit ? $editor : null, 'canEdit' => $canEdit,
                'canCreate' => Grid::can('categories', 'create'), 'history' => $history, 'host' => parse_url(url('/'), PHP_URL_HOST),
            ],
            'config' => [
                'mode' => $mode, 'id' => $c->id, 'label' => $c->name ?: 'Nueva categoría',
                'noun' => ['one' => 'categoría', 'many' => 'categorías'],
                'saveUrl' => $create ? route('admin.categories-v2.store') : route('admin.categories-v2.update', $c->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'deps' => route('admin.categories-v2.dependencies'), 'destroy' => route('admin.categories-v2.destroy'),
                'testTrackUrl' => $create ? null : url('/catalogo/' . $c->slug),
                'tabLabels' => ['general' => 'General', 'seo' => 'SEO y FAQ'],
                'parents' => $parents,
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }

    /** Productos de la categoría (principal o adicional), los primeros cien. */
    private function products(Category $c)
    {
        return Products::query()
            ->where(fn ($q) => $q->where('category_id', $c->id)->orWhereHas('additionalCategories', fn ($a) => $a->where('product_categories.id', $c->id)))
            ->orderByRaw('category_id = ? desc', [$c->id])->orderBy('name')->limit(self::PRODUCTS_SHOWN)
            ->get(['id', 'sku', 'name', 'category_id', 'price', 'currency', 'is_active', 'publish_on_website'])
            ->map(fn ($p) => [
                'id' => $p->id, 'sku' => $p->sku ?: '—', 'name' => $p->name, 'main' => (int) $p->category_id === (int) $c->id,
                'price' => Grid::money($p->price) . ($p->currency === 'USD' ? ' USD' : ''),
                'st' => ! $p->is_active ? ['Inactivo', 'neu'] : ($p->publish_on_website ? ['Activo', 'ok'] : ['No publicado', 'warn']),
                'url' => route('admin.products-v2.show', $p->id),
            ]);
    }

    /** Bloques propios o, si no tiene, los que hereda de su ancestro. */
    private function blocks(Category $c): array
    {
        if (! $c->exists) {
            return ['items' => [], 'from' => null];
        }
        $eff = $c->effectiveSections(false);

        return [
            'from' => $eff['inherited_from'],
            'items' => $eff['sections']->map(fn (CategorySection $s) => [
                'type' => self::BLOCKS[$s->type] ?? $s->type,
                'title' => trim(strip_tags((string) $s->title)),
                'top' => $s->position() === CategorySection::POSITION_TOP,
                'on' => (bool) $s->is_active,
            ])->all(),
        ];
    }
}
