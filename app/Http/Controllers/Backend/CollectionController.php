<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Models\CollectionRule;
use App\Models\CollectionSection;
use App\Models\Products;
use App\Support\InternalLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CollectionController extends Controller
{
    /**
     * Tipos de bloque permitidos en el editor en vivo de colecciones (los de
     * Servicios, salvo rich_header y rating_reviews que dependen de un servicio).
     */
    public const SECTION_TYPES = [
        'banner', 'dual_banner', 'product_carousel', 'product_carousel_banner',
        'category_grid', 'brand_carousel', 'brand_logos', 'html_block', 'faq',
        'content_tabs', 'benefits_grid', 'process_steps', 'gallery_carousel',
        'cta_final', 'button', 'table_block', 'pool_calculator', 'text_block',
    ];

    /**
     * Palabras de una búsqueda del listado (máx. 8). Cada una debe aparecer en el
     * nombre o el slug (utf8mb4_unicode_ci: sin distinguir mayúsculas ni acentos).
     *
     * @return string[]
     */
    public static function searchTerms(mixed $q): array
    {
        if (!is_scalar($q)) {
            return [];
        }

        return array_slice(preg_split('/\s+/u', trim((string) $q), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 8);
    }

    public function index(Request $request)
    {
        $collectionsQuery = Collection::orderBy('sort_order')->orderBy('name');

        foreach (self::searchTerms($request->input('q')) as $term) {
            $like = '%' . addcslashes($term, '\\%_') . '%';
            $collectionsQuery->where(function ($w) use ($like) {
                $w->where('name', 'like', $like)->orWhere('slug', 'like', $like);
            });
        }

        // withQueryString: conserva ?q= al cambiar de página.
        $collections = $collectionsQuery->paginate(15)->withQueryString();
        $search = trim((string) (is_scalar($request->input('q')) ? $request->input('q') : ''));

        $categories = Category::where('is_active', true)->get(['id', 'name']);
        $brands     = Brand::where('is_active', true)->get(['id', 'name']);

        $visibleColumns = \App\Models\UserColumnPreference::where('user_id', auth()->id())
            ->where('table_key', 'collections.index')
            ->value('columns');

        return view('admin.collections.index', compact('collections', 'categories', 'brands', 'visibleColumns', 'search'));
    }

    public function store(Request $request)
    {
        // Normalizar ANTES de validar: unique debe evaluar el slug que
        // realmente se guarda ("Mi Coleccion" colisionaría con "mi-coleccion").
        $request->merge(['slug' => Str::slug((string) $request->slug)]);

        $request->validate([
            'name'            => 'required|string|max:150',
            'slug'            => 'required|string|max:180|unique:collections,slug',
            'description'     => 'nullable|string',
            'type'            => 'required|in:manual,automatic',
            'match_type'      => 'required_if:type,automatic|nullable|in:all,any',
            'image_url'       => 'nullable|string|max:255',
            'is_active'       => 'nullable|boolean',
            'show_products'   => 'nullable|boolean',
            'sort_order'      => 'nullable|integer|min:0',
            'seo_title'       => 'nullable|string|max:160',
            'seo_description' => 'nullable|string|max:500',
            'og_image_url'    => 'nullable|string|max:255',
            'image_alt'       => 'nullable|string|max:255',
            'og_image_alt'    => 'nullable|string|max:255',
            'faq_items'       => 'nullable|array',
            'redirect_old_slug' => 'nullable|boolean',
        ]);

        $collection = new Collection();
        $collection->name        = $request->name;
        $collection->slug        = $request->slug;
        $collection->redirectOldSlug = $request->boolean('redirect_old_slug', true);
        $collection->description = $request->description ?? null;
        $collection->type        = $request->type;
        $collection->match_type  = $request->type === 'automatic' ? $request->match_type : null;
        $collection->image_url   = $request->image_url ?? null;
        $collection->image_alt   = trim((string) $request->input('image_alt', '')) ?: null;
        $collection->sort_order  = $request->sort_order ?? 0;
        $collection->is_active   = $request->boolean('is_active', true);
        $this->fillShowProducts($collection, $request);
        $this->fillSeoAndFaqs($collection, $request);
        $collection->save();

        $this->syncRules($collection, $request);

        return response()->json([
            'success'    => true,
            'collection' => $collection->load('rules'),
        ]);
    }

    public function edit(string $id)
    {
        $collection = Collection::with('rules')->findOrFail($id);
        return response()->json($collection);
    }

    /**
     * "Mostrar productos": solo se toca si el formulario lo manda (el editor en vivo no lo
     * envía y no debe apagarlo), y solo si la columna ya existe (migración pendiente en Hostinger).
     */
    protected function fillShowProducts(Collection $collection, Request $request): void
    {
        if ($request->has('show_products') && Collection::supportsShowProducts()) {
            $collection->show_products = $request->boolean('show_products');
        }
    }

    /**
     * SEO + FAQs de la página pública /coleccion/{slug}. Mismo patrón de
     * FAQs que products.faqs (trim, descartar pares incompletos, null si
     * queda vacío).
     */
    protected function fillSeoAndFaqs(Collection $collection, Request $request): void
    {
        $collection->seo_title       = $request->input('seo_title') ?: null;
        $collection->seo_description = $request->input('seo_description') ?: null;
        $collection->og_image_url    = $request->input('og_image_url') ?: null;
        $collection->og_image_alt    = $collection->og_image_url
            ? (trim((string) $request->input('og_image_alt', '')) ?: null)
            : null;

        $faqs = collect((array) $request->input('faq_items', []))
            ->map(fn ($item) => [
                'question' => trim($item['question'] ?? ''),
                'answer'   => trim($item['answer'] ?? ''),
            ])
            ->filter(fn ($item) => $item['question'] !== '' && $item['answer'] !== '')
            ->values()
            ->all();

        $collection->faqs = $faqs ?: null;
    }

    public function update(Request $request, string $id)
    {
        $collection = Collection::findOrFail($id);

        $request->merge(['slug' => Str::slug((string) $request->slug)]);

        $request->validate([
            'name'            => 'required|string|max:150',
            'slug'            => 'required|string|max:180|unique:collections,slug,' . $id,
            'description'     => 'nullable|string',
            'type'            => 'required|in:manual,automatic',
            'match_type'      => 'required_if:type,automatic|nullable|in:all,any',
            'image_url'       => 'nullable|string|max:255',
            'is_active'       => 'nullable|boolean',
            'show_products'   => 'nullable|boolean',
            'sort_order'      => 'nullable|integer|min:0',
            'seo_title'       => 'nullable|string|max:160',
            'seo_description' => 'nullable|string|max:500',
            'og_image_url'    => 'nullable|string|max:255',
            'image_alt'       => 'nullable|string|max:255',
            'og_image_alt'    => 'nullable|string|max:255',
            'faq_items'       => 'nullable|array',
            'redirect_old_slug' => 'nullable|boolean',
        ]);

        $collection->name        = $request->name;
        $collection->slug        = $request->slug;
        $collection->redirectOldSlug = $request->boolean('redirect_old_slug', true);
        $collection->description = $request->description ?? null;
        $collection->type        = $request->type;
        $collection->match_type  = $request->type === 'automatic' ? $request->match_type : null;
        $collection->image_url   = $request->image_url ?? null;
        $collection->image_alt   = trim((string) $request->input('image_alt', '')) ?: null;
        $collection->sort_order  = $request->sort_order ?? 0;
        $collection->is_active   = $request->boolean('is_active', true);
        $this->fillShowProducts($collection, $request);
        $this->fillSeoAndFaqs($collection, $request);
        $collection->save();

        $this->syncRules($collection, $request);

        return response()->json([
            'success'    => true,
            'collection' => $collection->load('rules'),
        ]);
    }

    public function destroy(string $id)
    {
        $collection = Collection::findOrFail($id);
        $collection->delete();

        return response()->json(['success' => true]);
    }

    public function show(string $id)
    {
        $collection = Collection::with(['manualProducts' => function ($q) {
            $q->with(['category:id,name', 'brand:id,name']);
        }])->findOrFail($id);

        return view('admin.collections.show', compact('collection'));
    }

    public function searchProducts(Request $request)
    {
        return response()->json(self::productSearchResults(
            (string) $request->get('q', ''),
            $request->filled('ids') ? (string) $request->input('ids') : null
        ));
    }

    /**
     * Búsqueda de productos del selector manual (por nombre o SKU, máx. 10).
     * Con `ids` ("1,2,3", lo usa el selector para pintar los ya elegidos)
     * devuelve exactamente esos productos, igual que
     * ServicePageController::searchProducts. Pública para reutilizarla en el
     * editor en vivo de Categorías.
     */
    public static function productSearchResults(string $q, ?string $ids = null)
    {
        $columns = ['id', 'name', 'sku', 'cover_image_url', 'price'];

        if ($ids !== null) {
            $idList = array_values(array_unique(array_filter(array_map('intval', explode(',', $ids)))));

            return $idList
                ? Products::whereIn('id', $idList)->limit(100)->get($columns)
                : collect();
        }

        return Products::where('name', 'like', "%{$q}%")
            ->orWhere('sku', 'like', "%{$q}%")
            ->limit(10)
            ->get($columns);
    }

    public function addProduct(Request $request, string $collection)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
        ]);

        $collectionModel = Collection::findOrFail($collection);

        $alreadyExists = $collectionModel->manualProducts()
            ->where('products.id', $request->product_id)
            ->exists();

        if ($alreadyExists) {
            return response()->json([
                'success' => false,
                'message' => 'El producto ya está en esta colección.',
            ], 422);
        }

        $nextOrder = ($collectionModel->manualProducts()->max('collection_products.sort_order') ?? -1) + 1;

        $collectionModel->manualProducts()->attach($request->product_id, [
            'sort_order' => $nextOrder,
        ]);

        $product = Products::select('id', 'name', 'sku', 'cover_image_url', 'price')
            ->findOrFail($request->product_id);

        return response()->json([
            'success' => true,
            'product' => array_merge($product->toArray(), ['sort_order' => $nextOrder]),
        ]);
    }

    public function removeProduct(string $collection, string $product)
    {
        $collectionModel = Collection::findOrFail($collection);
        $collectionModel->manualProducts()->detach($product);

        return response()->json(['success' => true]);
    }

    public function reorderProducts(Request $request, string $collection)
    {
        $request->validate([
            'order'   => 'required|array',
            'order.*' => 'integer|exists:products,id',
        ]);

        $collectionModel = Collection::findOrFail($collection);

        $currentIds = $collectionModel->manualProducts()->pluck('products.id')->all();

        if (count($request->order) !== count($currentIds) || array_diff($request->order, $currentIds)) {
            return response()->json([
                'success' => false,
                'message' => 'La lista de productos no coincide con la colección.',
            ], 422);
        }

        foreach ($request->order as $index => $productId) {
            $collectionModel->manualProducts()->updateExistingPivot($productId, [
                'sort_order' => $index,
            ]);
        }

        return response()->json(['success' => true]);
    }

    // ── Editor en vivo ──────────────────────────────────────────────────────

    public function liveEditor(Collection $collection)
    {
        $collection->load(['sections', 'rules', 'manualProducts' => function ($q) {
            $q->with(['category:id,name', 'brand:id,name']);
        }]);
        $categories   = Category::where('is_active', true)->orderBy('name')->get(['id', 'name', 'parent_id', 'image_url']);
        $brands       = Brand::orderBy('name')->get(['id', 'name']);
        $collections  = Collection::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $sectionTypes = self::SECTION_TYPES;

        return view('admin.collections.live-editor', compact(
            'collection', 'categories', 'brands', 'collections', 'sectionTypes'
        ));
    }

    /**
     * Renderiza la página pública REAL con un borrador de bloques en memoria
     * (no persistido) y las mismas variables que Frontend\Shop\CollectionController.
     */
    public function liveEditorPreview(Request $request, Collection $collection)
    {
        $request->validate([
            'sections'             => 'nullable|array',
            'sections.*.type'      => 'required_with:sections|string',
            'sections.*.title'     => 'nullable|string',
            'sections.*.config'    => 'nullable|array',
            'sections.*.is_active' => 'nullable|boolean',
        ]);

        $draftSections = collect($request->input('sections', []))->map(function ($s, $i) use ($collection) {
            $section = new CollectionSection([
                'type'       => $s['type'],
                'title'      => $s['title'] ?? null,
                'config'     => $s['config'] ?? [],
                'sort_order' => $i,
                'is_active'  => (bool) ($s['is_active'] ?? true),
            ]);
            $section->id = $s['id'] ?? null;
            $section->collection_id = $collection->id;

            return $section;
        })->filter(fn ($s) => $s->is_active)->values();

        $collection->load('rules');

        $products = $collection->productsQuery()
            ->paginate(24)
            ->withQueryString();

        $html = view('frontend.shop.collection.show', [
            'collection'  => $collection,
            'products'    => $products,
            'sections'    => $draftSections,
            'previewMode' => true,
        ])->render();

        return response()->json(['html' => $html]);
    }

    public function liveEditorSave(Request $request, Collection $collection)
    {
        $request->validate([
            // 'present' (no 'required'): un array vacío es un estado válido.
            'sections'             => 'present|array',
            'sections.*.type'      => 'required|string|in:' . implode(',', self::SECTION_TYPES),
            'sections.*.title'     => 'nullable|string|max:255',
            'sections.*.config'    => 'nullable|array',
            'sections.*.is_active' => 'nullable|boolean',
            'deleted_ids'          => 'nullable|array',
            'deleted_ids.*'        => 'integer',
        ]);

        DB::transaction(function () use ($request, $collection) {
            foreach (array_values($request->input('sections')) as $i => $s) {
                $attrs = [
                    'type'       => $s['type'],
                    'title'      => $s['title'] ?? null,
                    'config'     => $s['config'] ?? [],
                    'sort_order' => $i,
                    'is_active'  => (bool) ($s['is_active'] ?? true),
                ];

                if (!empty($s['id'])) {
                    $section = CollectionSection::where('id', $s['id'])
                        ->where('collection_id', $collection->id)
                        ->first();
                    if ($section) {
                        $section->update($attrs);
                        continue;
                    }
                }

                $collection->sections()->create($attrs);
            }

            // Solo borra los bloques que el editor pide borrar de forma explícita
            // (nunca por omisión).
            if ($ids = $request->input('deleted_ids')) {
                $collection->sections()->whereIn('id', $ids)->delete();
            }
        });

        return response()->json(['success' => true]);
    }

    /** Información general (nombre, slug, descripción, imagen, SEO, FAQs). */
    public function liveEditorGeneral(Request $request, Collection $collection)
    {
        $request->merge(['slug' => Str::slug((string) $request->slug)]);
        $oldSlug = $collection->slug;

        $request->validate([
            'name'            => 'required|string|max:150',
            'slug'            => 'required|string|max:180|unique:collections,slug,' . $collection->id,
            'description'     => 'nullable|string',
            'image_url'       => 'nullable|string|max:255',
            'is_active'       => 'nullable|boolean',
            'show_products'   => 'nullable|boolean',
            'sort_order'      => 'nullable|integer|min:0',
            'seo_title'       => 'nullable|string|max:160',
            'seo_description' => 'nullable|string|max:500',
            'og_image_url'    => 'nullable|string|max:255',
            'image_alt'       => 'nullable|string|max:255',
            'og_image_alt'    => 'nullable|string|max:255',
            'faq_items'       => 'nullable|array',
            'redirect_old_slug' => 'nullable|boolean',
        ]);

        // Tipo, coincidencia y reglas pertenecen SOLO a liveEditorSettings():
        // guardar nombre/slug/SEO nunca debe cambiarlos, aunque el cliente los
        // mande aquí (payload viejo, app móvil, otra pestaña). Se toma una foto
        // de lo guardado y se restaura justo antes del save().
        $matchingSnapshot = $collection->only(['type', 'match_type']);

        $collection->name        = $request->name;
        $collection->slug        = $request->slug;
        $collection->redirectOldSlug = $request->boolean('redirect_old_slug', true);
        $collection->description = $request->description ?? null;
        $collection->image_url   = $request->image_url ?? null;
        $collection->image_alt   = trim((string) $request->input('image_alt', '')) ?: null;
        $collection->sort_order  = $request->sort_order ?? 0;
        $collection->is_active   = $request->boolean('is_active', true);
        $this->fillShowProducts($collection, $request);
        $this->fillSeoAndFaqs($collection, $request);
        $collection->forceFill($matchingSnapshot);
        $collection->save();

        // Slug cambiado: cuántos enlaces internos siguen apuntando a la URL vieja.
        $internalLinks = null;
        if ($oldSlug && $oldSlug !== $collection->slug) {
            $internalLinks = InternalLinks::find('/coleccion/' . $oldSlug) + [
                'old_slug' => $oldSlug,
                'new_path' => '/coleccion/' . $collection->slug,
            ];
        }

        return response()->json([
            'success'    => true,
            'internal_links' => $internalLinks,
            'collection' => [
                'id'              => $collection->id,
                'name'            => $collection->name,
                'slug'            => $collection->slug,
                'description'     => $collection->description,
                'image_url'       => $collection->image_url,
                'image_alt'       => $collection->image_alt,
                'sort_order'      => $collection->sort_order,
                'is_active'       => $collection->is_active,
                'show_products'   => $collection->showsProducts(),
                'seo_title'       => $collection->seo_title,
                'seo_description' => $collection->seo_description,
                'og_image_url'    => $collection->og_image_url,
                'og_image_alt'    => $collection->og_image_alt,
                'faqs'            => $collection->faqs ?? [],
                'public_path'     => '/coleccion/' . $collection->slug,
            ],
        ]);
    }

    /**
     * GET: enlaces internos que apuntan a /coleccion/{old} (old = slug anterior).
     */
    public function internalLinks(Request $request, Collection $collection)
    {
        $old = $this->validatedOldSlug($request, $collection);

        return response()->json(InternalLinks::find('/coleccion/' . $old) + [
            'old_slug' => $old,
            'new_path' => '/coleccion/' . $collection->slug,
        ]);
    }

    /**
     * POST: reescribe los enlaces internos de /coleccion/{old} a la URL actual
     * de la colección. Devuelve cuántos se actualizaron y el conteo restante.
     */
    public function updateInternalLinks(Request $request, Collection $collection)
    {
        $old = $this->validatedOldSlug($request, $collection);
        $newPath = '/coleccion/' . $collection->slug;

        $result = InternalLinks::replace('/coleccion/' . $old, $newPath);

        return response()->json([
            'success'   => true,
            'updated'   => $result['links'],
            'pages'     => $result['pages'],
            'remaining' => InternalLinks::find('/coleccion/' . $old)['links'],
            'new_path'  => $newPath,
        ]);
    }

    /**
     * Slug anterior válido: distinto del actual y que no sea el de otra
     * colección (si se reutilizó, sus enlaces ya son correctos).
     */
    private function validatedOldSlug(Request $request, Collection $collection): string
    {
        $request->validate(['old' => 'required|string|max:180|alpha_dash']);
        $old = (string) $request->input('old');

        if ($old === $collection->slug) {
            throw ValidationException::withMessages(['old' => 'El slug anterior es igual al actual.']);
        }
        if (Collection::where('slug', $old)->exists()) {
            throw ValidationException::withMessages(['old' => 'Otra colección usa ese slug; sus enlaces son correctos.']);
        }

        return $old;
    }

    /** Tipo (manual/automática), coincidencia y reglas. */
    public function liveEditorSettings(Request $request, Collection $collection)
    {
        // Acepta `rules: [{field,operator,value}]` y lo convierte a los arrays
        // paralelos que consume syncRules().
        $rulesSent = is_array($request->input('rules')) || $request->has('rule_field');
        if (is_array($request->input('rules'))) {
            $rules = array_values($request->input('rules'));
            $request->merge([
                'rule_field'    => array_column($rules, 'field'),
                'rule_operator' => array_column($rules, 'operator'),
                'rule_value'    => array_column($rules, 'value'),
            ]);
        }

        $request->validate([
            'type'       => 'required|in:manual,automatic',
            // Opcional: si no llega (o llega vacío) se conserva el guardado.
            'match_type' => 'nullable|in:all,any',
            'rules'      => 'nullable|array',
            'rules.*.field'    => 'nullable|in:tag,category_id,brand_id,price',
            'rules.*.operator' => 'nullable|in:equals,greater_than,less_than',
            'rules.*.value'    => 'nullable|string|max:255',
            'rule_field.*'    => 'nullable|in:tag,category_id,brand_id,price',
            'rule_operator.*' => 'nullable|in:equals,greater_than,less_than',
            'rule_value.*'    => 'nullable|string|max:255',
        ]);

        // La coincidencia se lee del valor guardado, nunca de un default de
        // formulario: sin match_type en la petición se conserva el actual
        // ('all' solo si nunca tuvo uno válido, p. ej. al pasar de manual a
        // automática).
        $matchType = $request->filled('match_type')
            ? $request->match_type
            : (in_array($collection->match_type, ['all', 'any'], true) ? $collection->match_type : 'all');

        $collection->type       = $request->type;
        $collection->match_type = $request->type === 'automatic' ? $matchType : null;
        $collection->save();

        // Las reglas solo se reemplazan si la petición trae la lista (aunque
        // venga vacía); sin `rules`/`rule_field` se conservan las guardadas.
        if ($rulesSent) {
            $this->syncRules($collection, $request);
        }

        return response()->json([
            'success'    => true,
            'type'       => $collection->type,
            'match_type' => $collection->match_type,
            'rules'      => $collection->rules()->get(['id', 'field', 'operator', 'value']),
        ]);
    }

    protected function syncRules(Collection $collection, Request $request): void
    {
        if ($collection->type !== 'automatic') {
            return;
        }

        $collection->rules()->delete();

        if ($request->filled('rule_field')) {
            foreach ($request->rule_field as $i => $field) {
                $value = $request->rule_value[$i] ?? '';
                if (empty($field) || $value === '') {
                    continue;
                }

                CollectionRule::create([
                    'collection_id' => $collection->id,
                    'field'         => $field,
                    'operator'      => $request->rule_operator[$i] ?? 'equals',
                    'value'         => $value,
                ]);
            }
        }
    }
}
