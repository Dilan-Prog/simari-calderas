<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Support\UploadPath;
use App\Traits\ImageUploadTrait;
use App\Traits\NormalizesProductFields;
use Illuminate\Http\Request;
use App\Models\Products;
use App\Models\ProductImage;
use App\Models\ProductDocument;
use App\Models\ProductBulkEditView;
use App\Models\ProductIndexView;
use App\Models\ProductSpecName;
use App\Models\HomeSection;
use App\Models\ProductSectionAssignment;
use Illuminate\Support\Str;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Collection;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\SystemLog;
use App\Models\MaterialType;
use App\Support\ActivityContext;
use App\Support\ProductAudit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    use ImageUploadTrait;
    use NormalizesProductFields;

    // FIX (Documentación tab): maps each of the 6 upload slots in the view
    // to its product_documents.type enum value.
    private const DOCUMENT_FIELDS = [
        'doc_ficha'         => 'ficha',
        'doc_manual'        => 'manual',
        'doc_catalogo'      => 'catalogo',
        'doc_certificacion' => 'certificacion',
        'doc_garantia'      => 'garantia',
        'doc_otro'          => 'otro',
    ];

    /**
     * Persists newly added gallery images — both uploaded files and
     * "usar URL" entries — in the exact order the user arranged them in the
     * unified preview grid. The client sends image_source_order[] (a list
     * of 'file'/'url' tokens reflecting the final on-screen order) since
     * files and URLs travel as two separate form fields and would otherwise
     * lose their relative interleaving.
     */
    private function saveProductImages(Products $product, Request $request, int $startingSortOrder): void
    {
        $uploadedPaths = $request->hasFile('images') ? $this->uploadImages($request->file('images')) : [];

        $urlPaths = [];
        if ($request->filled('image_urls')) {
            foreach ($request->image_urls as $url) {
                $path = $this->downloadImageFromUrl($url);
                if ($path) {
                    $urlPaths[] = $path;
                }
            }
        }

        // FIX (image duplication): images picked from the "Biblioteca"
        // reuse an existing ProductImage's own path directly — no HTTP
        // fetch, no re-encode, no new physical file. IDs are validated
        // against product_images above, so this can only ever copy a path
        // that's already legitimately on disk.
        $existingPaths = [];
        if ($request->filled('existing_image_ids')) {
            $byId = ProductImage::whereIn('id', $request->existing_image_ids)->pluck('image_url', 'id');
            foreach ($request->existing_image_ids as $id) {
                if (isset($byId[$id])) {
                    $existingPaths[] = $byId[$id];
                }
            }
        }

        if (empty($uploadedPaths) && empty($urlPaths) && empty($existingPaths)) {
            return;
        }

        $alts        = array_values((array) $request->input('image_alts', []));
        $sortOrder   = $startingSortOrder;
        $fileIdx     = 0;
        $urlIdx      = 0;
        $existingIdx = 0;

        foreach (array_values($request->input('image_source_order', [])) as $orderIdx => $type) {
            $path = null;
            if ($type === 'file' && array_key_exists($fileIdx, $uploadedPaths)) {
                $path = $uploadedPaths[$fileIdx++];
            } elseif ($type === 'url' && array_key_exists($urlIdx, $urlPaths)) {
                $path = $urlPaths[$urlIdx++];
            } elseif ($type === 'existing' && array_key_exists($existingIdx, $existingPaths)) {
                $path = $existingPaths[$existingIdx++];
            }
            if ($path !== null) {
                // image_alts[] va alineado posición a posición con image_source_order[].
                ProductImage::create([
                    'product_id' => $product->id,
                    'image_url'  => $path,
                    'alt_text'   => $this->cleanAlt($alts[$orderIdx] ?? null),
                    'sort_order' => $sortOrder++,
                ]);
            }
        }

        // Anything not accounted for by image_source_order (missing/stale
        // on the client) is still appended, so an upload never silently
        // disappears.
        foreach (array_slice($uploadedPaths, $fileIdx) as $path) {
            ProductImage::create(['product_id' => $product->id, 'image_url' => $path, 'sort_order' => $sortOrder++]);
        }
        foreach (array_slice($urlPaths, $urlIdx) as $path) {
            ProductImage::create(['product_id' => $product->id, 'image_url' => $path, 'sort_order' => $sortOrder++]);
        }
        foreach (array_slice($existingPaths, $existingIdx) as $path) {
            ProductImage::create(['product_id' => $product->id, 'image_url' => $path, 'sort_order' => $sortOrder++]);
        }
    }

    /** Trim + vacío -> null, tope de 255 caracteres (columna string). */
    private function cleanAlt($value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 255);
    }

    /**
     * Regla portada <-> galería: la portada es la PRIMERA imagen de la galería
     * (sort_order más bajo). cover_image_alt y product_images.alt_text de esa
     * primera imagen deben decir lo mismo:
     *  - si llega cover_image_alt con texto, GANA y se copia al alt_text de la
     *    primera imagen (el formulario los refleja el uno en el otro, así que
     *    solo difieren en peticiones sin JS);
     *  - si llega vacío y la primera imagen tiene alt_text, cover_image_alt se
     *    rellena con ese texto;
     *  - sin imágenes de galería, cover_image_alt se queda como se guardó.
     */
    private function syncCoverAlt(Products $product): void
    {
        $first = $product->images()->orderBy('sort_order')->orderBy('id')->first();
        if (!$first) {
            return;
        }

        $cover = $this->cleanAlt($product->cover_image_alt);

        if ($cover !== null) {
            if ($first->alt_text !== $cover) {
                $first->update(['alt_text' => $cover]);
            }
        } elseif ($first->alt_text !== null && trim($first->alt_text) !== '') {
            $product->forceFill(['cover_image_alt' => $this->cleanAlt($first->alt_text)])->saveQuietly();
        }
    }

    /**
     * FIX (image duplication): now that "Biblioteca" reuses can share a
     * physical file across multiple ProductImage rows, deleting one row must
     * not unlink the file if another row still points at the same path.
     */
    private function deleteImageIfUnreferenced(ProductImage $img): void
    {
        $stillReferenced = ProductImage::where('image_url', $img->image_url)
            ->where('id', '!=', $img->id)
            ->exists();

        if (!$stillReferenced) {
            $this->deleteImage($img->image_url);
        }
    }

    /**
     * Un mismo PDF (ficha técnica, manual…) puede estar ligado a N productos: cada producto tiene su renglón en
     * product_documents apuntando al mismo archivo. El archivo solo se borra del disco cuando ya nadie lo usa.
     */
    private function deleteDocumentIfUnreferenced(ProductDocument $doc): void
    {
        $stillReferenced = ProductDocument::where('path', $doc->path)->where('id', '!=', $doc->id)->exists();
        if (! $stillReferenced) {
            $this->deleteImage($doc->path);
        }
    }

    /**
     * «Usar existente» de la Documentación técnica: liga al producto un documento que ya está en otro producto
     * (mismo archivo, sin copiarlo). Reemplaza lo que hubiera en ese espacio.
     */
    private function linkExistingDocument(Products $product, int $sourceId, string $type): void
    {
        $src = ProductDocument::find($sourceId);
        if (! $src) {
            return;
        }
        $existing = $product->documents()->where('type', $type)->first();
        if ($existing && $existing->path === $src->path) {
            return;
        }
        if ($existing) {
            $this->deleteDocumentIfUnreferenced($existing);
            $existing->delete();
        }
        ProductDocument::create([
            'product_id'    => $product->id,
            'type'          => $type,
            'path'          => $src->path,
            'original_name' => $src->original_name,
            'created_at'    => now(),
        ]);
    }

    /** Guarda los 6 espacios de documentos: archivo nuevo o, si no viene, uno existente (doc_existing[campo] = id). */
    private function saveProductDocuments(Products $product, Request $request): void
    {
        foreach (self::DOCUMENT_FIELDS as $field => $type) {
            if ($request->hasFile($field)) {
                $this->saveProductDocument($product, $request->file($field), $type);
            } elseif (ctype_digit((string) $request->input('doc_existing.' . $field))) {
                $this->linkExistingDocument($product, (int) $request->input('doc_existing.' . $field), $type);
            }
        }
    }

    /**
     * Biblioteca de documentos (JSON para la ayuda F4 «Usar existente»): un renglón por archivo, con en cuántos
     * productos está. Solo PDF/Word que ya están en product_documents.
     */
    public function documentLibrary(Request $request)
    {
        $rows = ProductDocument::query()
            ->whereHas('product')
            ->select('path')
            ->selectRaw('MAX(id) as rid')
            ->selectRaw('COUNT(DISTINCT product_id) as used')
            ->groupBy('path')
            ->orderByDesc('rid')
            ->limit(2000)
            ->get();
        $reps = ProductDocument::with('product:id,name,sku')->whereIn('id', $rows->pluck('rid'))->get()->keyBy('id');

        return response()->json([
            'columns' => [
                ['key' => 'name', 'label' => 'Archivo'],
                ['key' => 'type', 'label' => 'Tipo', 'width' => '150px'],
                ['key' => 'product', 'label' => 'Está en', 'width' => '260px'],
                ['key' => 'used', 'label' => 'Productos', 'width' => '84px'],
            ],
            'rows' => $rows->map(function ($r) use ($reps) {
                $d = $reps->get($r->rid);
                $name = $d?->original_name ?: basename((string) $r->path);
                $p = $d?->product;

                return [
                    'id' => (string) $r->rid,
                    'label' => $name,
                    'name' => $name,
                    'type' => $d ? ProductDocument::typeLabel((string) $d->type) : '',
                    'product' => $p ? trim($p->sku . ' · ' . $p->name) . ((int) $r->used > 1 ? ' y ' . ((int) $r->used - 1) . ' más' : '') : '',
                    'used' => (int) $r->used,
                    'url' => $d?->url,
                ];
            })->values(),
            'meta' => ['noun' => ['documento', 'documentos'], 'placeholder' => 'Buscar por archivo, tipo o producto…', 'width' => '900px',
                'locked' => ['new' => 'Los documentos se suben con «Subir PDF».', 'edit' => 'Los documentos se cambian desde cada producto.', 'toggle' => 'Los documentos no se activan ni desactivan.']],
        ]);
    }

    /**
     * Replace the product's document of the given type with the uploaded
     * file. Each of the 6 slots in the UI is a single fixed spot, so a new
     * upload replaces (not adds to) the previous one for that type.
     */
    private function saveProductDocument(Products $product, $file, string $type): void
    {
        $existing = $product->documents()->where('type', $type)->first();
        if ($existing) {
            $this->deleteDocumentIfUnreferenced($existing);
            $existing->delete();
        }

        $dir = UploadPath::full('product-documents');
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $ext = $file->guessExtension() ?: strtolower($file->getClientOriginalExtension());
        $filename = uniqid() . '.' . $ext;
        $file->move($dir, $filename);

        ProductDocument::create([
            'product_id'    => $product->id,
            'type'          => $type,
            'path'          => 'product-documents/' . $filename,
            'original_name' => $file->getClientOriginalName(),
            'created_at'    => now(),
        ]);
    }
    // Options exposed to the "Mostrar" per-page selector in index.blade.php.
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100, 200, 300, 400, 500];

    // Selector "Mostrar" del listado (index); además existe "Todos" (per_page=all).
    private const INDEX_PER_PAGE_OPTIONS = [10, 20, 30, 50, 100, 200, 500];
    private const INDEX_PER_PAGE_DEFAULT = 10;

    /**
     * Filtros compartidos por index() (catálogo) y bulkEditIndex() (editor
     * en lote) — mismo criterio de búsqueda/categoría/stock/estado en ambas
     * pantallas. $columns permite a cada pantalla pedir solo lo que necesita.
     */
    private function filteredProductsQuery(Request $request, array $columns): \Illuminate\Database\Eloquent\Builder
    {
        $query = Products::query()->select($columns);

        \App\Services\Products\ProductFilters::apply($query, $request);

        return $query;
    }

    public function index(Request $request)
    {
        $query = $this->filteredProductsQuery($request, [
            'id',
            'name',
            'sku',
            'model',
            'supplier_sku',
            'price',
            'compare_price',
            'cost',
            'stock',
            // FIX BUG 11/9: stock_unit is now a real column (see BUG 9) —
            // added here so index.blade.php's inventory summary shows the
            // real unit instead of always falling back to 'unidades'.
            'stock_unit',
            'currency',
            'availability',
            'is_active',
            'is_featured',
            'is_new',
            'is_recommended',
            'publish_on_website',
            'cover_image_url',
            'category_id',
            'brand_id',
            // FIX (bug de URL Canónica): esta columna faltaba en el
            // select() — $product->canonical_url llegaba null en PHP sin
            // importar el valor real en BD, así que la columna opcional
            // "URL Canónica" del listado siempre se veía vacía.
            'canonical_url',
        ])->with(['category.parent.parent', 'brand', 'images', 'additionalCategories:product_categories.id,product_categories.name']);

        // Totals over the filtered set, computed before pagination/get()
        // consumes the query builder below.
        $totalFiltered  = (clone $query)->count();
        $stockSum       = (clone $query)->sum('stock');
        $firstStockUnit = (clone $query)->value('stock_unit');

        // "Ordenar por" (?sort=…, ver ProductFilters::SORTS). Se aplica después de
        // los totales: "vendidos" agrega un LEFT JOIN que count()/sum() no necesitan.
        \App\Services\Products\ProductFilters::applySort($query, $request);

        // "Mostrar": 10/20/30/50/100/200/500/Todos; cualquier otro valor -> 10.
        $perPageInput = (string) $request->query('per_page', '');
        $showAll      = $perPageInput === 'all';
        $perPage      = in_array((int) $perPageInput, self::INDEX_PER_PAGE_OPTIONS, true) && ctype_digit($perPageInput)
            ? (int) $perPageInput
            : self::INDEX_PER_PAGE_DEFAULT;

        $products = $showAll
            ? $query->get()
            : $query->paginate($perPage)->withQueryString();

        // Columna opcional "Vendidos": una sola consulta agregada para la página
        // visible (si el orden ya la trajo con el JOIN, se reutiliza).
        $pageIds   = ($products instanceof \Illuminate\Pagination\AbstractPaginator ? $products->getCollection() : $products)
            ->pluck('id')->all();
        $unitsSold = \App\Services\Products\ProductFilters::unitsSoldFor($pageIds);

        $categories = Category::orderBy('name')->get(['id', 'name']);

        // Vistas de columnas guardadas por el usuario actual para el listado
        // normal (hasta 10) — ver storeIndexView()/updateIndexView()/destroyIndexView().
        $savedViews = ProductIndexView::where('user_id', auth()->id())
            ->orderBy('id')
            ->get(['id', 'name', 'columns']);

        return view('admin.products.index', compact(
            'products',
            'categories',
            'totalFiltered',
            'stockSum',
            'firstStockUnit',
            'savedViews',
            'unitsSold'
        ))->with('perPageOptions', self::INDEX_PER_PAGE_OPTIONS)
            ->with('perPageCurrent', $showAll ? 'all' : (string) $perPage)
            ->with('sortOptions', \App\Services\Products\ProductFilters::SORTS)
            ->with('sortCurrent', \App\Services\Products\ProductFilters::sortKey($request));
    }

    private const BULK_EDIT_FIELDS = [
        'name', 'model', 'short_description', 'description', 'slug',
        'price', 'compare_price', 'price_includes_tax', 'cost', 'shipping_cost', 'free_shipping_threshold', 'stock', 'stock_unit', 'currency', 'availability', 'lead_time_text',
        'category_id', 'brand_id', 'is_active', 'publish_on_website', 'is_featured', 'is_new', 'is_recommended', 'show_in_merchant_center', 'accepts_msi',
        'tags', 'specifications', 'faqs',
        'seo_title', 'seo_description', 'seo_keywords', 'og_title', 'og_description', 'og_image', 'canonical_url',
        'cover_image_alt', 'og_image_alt', 'gallery_alts',
        'canonical_product_id', 'is_canonical', 'redirect_old_slug', 'supplier_id',
        'material_type_id',
        // Edición en celda del Índice (DataTable, 19 dic 2026).
        'sku', 'supplier_sku', 'warranty_text', 'reorder_point', 'weight', 'height', 'width', 'length',
    ];

    /** Claves de unidad que acepta el editor en lote (se leen una vez por petición). */
    private ?array $bulkStockUnits = null;
    private const BULK_EDIT_CURRENCIES = ['MXN', 'USD'];
    private const BULK_EDIT_AVAILABILITY = ['draft', 'available', 'out_of_stock', 'on_order', 'discontinued'];

    // Copiada a mano (no derivada de BULK_EDIT_FIELDS con array_diff) para
    // que un cambio futuro a una lista no afecte silenciosamente a la otra:
    // son las columnas que el usuario puede mostrar/ocultar en el editor en
    // lote (ver $bulkEditColumns en bulk_edit.blade.php) — 'name' no está
    // porque Nombre va fijo/siempre visible, no es una columna que se pueda
    // ocultar dentro de una vista guardada.
    private const BULK_EDIT_VIEW_COLUMNS = [
        'model', 'short_description', 'description', 'slug',
        'price', 'compare_price', 'price_includes_tax', 'cost', 'shipping_cost', 'free_shipping_threshold', 'stock', 'stock_unit', 'currency', 'availability', 'lead_time_text',
        'category_id', 'category_sub', 'category_child', 'brand_id', 'is_active', 'publish_on_website', 'is_featured', 'is_new', 'is_recommended', 'show_in_merchant_center', 'accepts_msi',
        'tags', 'specifications', 'faqs',
        'seo_title', 'seo_description', 'seo_keywords', 'og_title', 'og_description', 'og_image', 'canonical',
        'cover_image_alt', 'og_image_alt', 'gallery_alts',
        'redirect_old_slug',
    ];
    private const BULK_EDIT_VIEWS_MAX_PER_USER = 10;
    // Columnas fijas/pegadas de la tabla (nunca ocultables, por eso no
    // viven en BULK_EDIT_VIEW_COLUMNS) — sí necesitan poder guardar un
    // ancho ajustado, a diferencia de la visibilidad.
    private const BULK_EDIT_PINNED_COLUMNS = ['_select', 'name', 'sku'];
    // Columnas fijas de solo lectura (tampoco ocultables) que sí viajan en el
    // mapa de anchos al guardar una vista: sin ellas la validación rechazaba
    // el guardado con "Columna de ancho no soportada".
    private const BULK_EDIT_READONLY_COLUMNS = ['supplier_sku', 'suppliers', 'block_templates'];

    // Catálogo de columnas mostrables/ocultables en el listado normal de
    // Productos (admin/productos) — whitelist para las vistas guardadas de
    // ese listado (ver storeIndexView()/updateIndexView()). Sistema aparte
    // del de Edición Masiva (BULK_EDIT_VIEW_COLUMNS arriba): tabla, modelo y
    // rutas propias.
    private const INDEX_VIEW_COLUMNS = [
        'sku', 'model', 'brand_id', 'supplier_sku',
        'price', 'compare_price', 'cost', 'stock', 'currency', 'availability',
        'category_id', 'category_sub', 'category_child', 'is_active', 'publish_on_website', 'is_featured', 'is_new', 'is_recommended',
        'canonical_url', 'units_sold',
    ];
    private const INDEX_VIEWS_MAX_PER_USER = 10;

    /**
     * Etiqueta tipo "Padre > Hijo" para que el <select> de categoría del
     * editor en lote no sea ambiguo entre categorías con nombres parecidos
     * en distintas ramas. Requiere $category cargada con parent.parent
     * (ver bulkEditIndex()) para no disparar una consulta por categoría.
     */
    private function categoryBreadcrumb(Category $category): string
    {
        $parts = [$category->name];
        $node = $category;
        while ($node->parent) {
            $node = $node->parent;
            array_unshift($parts, $node->name);
        }

        return implode(' > ', $parts);
    }

    /**
     * Fase B — editor tipo hoja de cálculo. Mismos filtros que index(), pero
     * en una página aparte con (casi) todos los campos de un producto como
     * columnas editables — todo salvo la galería de imágenes, los
     * documentos PDF, el slug y las dimensiones físicas (sin UI en ningún
     * otro lugar del sistema todavía).
     */
    public function bulkEditIndex(Request $request)
    {
        $query = $this->filteredProductsQuery($request, [
            'id', 'name', 'sku', 'model', 'supplier_sku', 'short_description', 'description',
            'price', 'compare_price', 'price_includes_tax', 'cost', 'shipping_cost', 'free_shipping_threshold', 'stock', 'stock_unit', 'currency', 'availability', 'lead_time_text',
            'category_id', 'brand_id', 'is_active', 'publish_on_website', 'is_featured', 'is_new', 'is_recommended', 'show_in_merchant_center', 'accepts_msi',
            'tags', 'specifications', 'faqs',
            'seo_title', 'seo_description', 'seo_keywords', 'og_title', 'og_description', 'og_image',
            'cover_image_url', 'cover_image_alt', 'og_image_alt',
            // FIX (bug de URL Canónica): estas 3 columnas faltaban en el
            // select() — $product->canonical_url y $product->slug llegaban
            // null en PHP sin importar el valor real en BD, así que
            // Products::getIsCanonicalAttribute() (empty($this->canonical_url))
            // daba siempre true y "URL Canónica" siempre se veía vacía, sin
            // importar cuántas filas sí tuvieran un valor real guardado.
            'canonical_url', 'canonical_product_id', 'slug',
        ])->with(['category.parent.parent', 'suppliers', 'canonicalProduct:id,name,model,sku,slug',
            // Columna informativa "Plantillas" (bloques dinámicos): solo las
            // asignaciones a plantillas product_template, para listar sus nombres.
            'sectionAssignments.section:id,name,title,type,page',
            // Columna "ALT de imágenes" (galería): una sola consulta extra
            // para toda la página, sin N+1.
            'images:id,product_id,image_url,alt_text,sort_order']);

        $totalFiltered = (clone $query)->count();
        $perPageInput  = $request->input('per_page', 25);
        $showAll       = $perPageInput === 'all';
        $perPage       = $showAll ? $totalFiltered : (int) $perPageInput;

        $products = $showAll
            ? $query->get()
            : $query->paginate(max($perPage, 1))->withQueryString();

        // $categories: lista plana para el filtro de la barra de herramientas
        // (igual que index.blade.php). $categoryOptions: con etiqueta
        // jerárquica, usada como fallback si algún producto tuviera una
        // categoría fuera del árbol de 3 niveles. $categoryTree: mismo
        // formato que create()/edit() (raíz + 2 niveles de children
        // anidados) para alimentar el selector en cascada Principal >
        // Subcategoría > Categoría Hija de cada fila.
        $categories = Category::orderBy('name')->get(['id', 'name']);
        $categoryOptions = Category::with('parent.parent')->get()
            ->map(fn ($c) => ['id' => $c->id, 'label' => $this->categoryBreadcrumb($c)])
            ->sortBy('label')
            ->values();
        $categoryTree = Category::where('is_active', true)
            ->whereNull('parent_id')
            ->with(['children' => function ($q) {
                $q->where('is_active', true)
                    ->with(['children' => function ($q2) {
                        $q2->where('is_active', true)->select('id', 'name', 'parent_id');
                    }])
                    ->select('id', 'name', 'parent_id');
            }])
            ->orderBy('name')
            ->get(['id', 'name']);
        $brands = Brand::orderBy('name')->get(['id', 'name']);

        // Vistas de columnas guardadas por el usuario actual (hasta 10) —
        // ver storeBulkEditView()/updateBulkEditView()/destroyBulkEditView().
        $savedViews = ProductBulkEditView::where('user_id', auth()->id())
            ->orderBy('id')
            ->get(['id', 'name', 'columns', 'widths']);

        $activeSuppliers = Supplier::where('status', 'active')->orderBy('company_name')->get(['id', 'company_name']);

        return view('admin.products.bulk_edit', compact('products', 'categories', 'categoryOptions', 'categoryTree', 'brands', 'totalFiltered', 'savedViews', 'activeSuppliers'))
            ->with('perPageOptions', self::PER_PAGE_OPTIONS);
    }

    /**
     * Backfill masivo: asigna de golpe N productos seleccionados a 1
     * proveedor, llevándose el supplier_sku legacy de cada producto como el
     * SKU de ese proveedor. Usa updateOrCreate a propósito para que la
     * acción se pueda repetir sin error si el admin selecciona productos que
     * se traslapan entre corridas. No toca cost/lead_time_days (no hay dato
     * histórico que adivinar ahí) ni borra products.supplier_sku.
     */
    /**
     * Campo => longitud máxima, para los campos de texto simple que solo
     * necesitan trim + límite (misma longitud que ya exige store()/update()
     * para el formulario completo).
     */
    private const BULK_EDIT_TEXT_MAX = [
        'name' => 255,
        'model' => 100,
        'short_description' => 500,
        'seo_title' => 60,
        'seo_description' => 160,
        'seo_keywords' => 255,
        'og_title' => 255,
        'og_image' => 255,
        'cover_image_alt' => 255,
        'og_image_alt' => 255,
        'canonical_url' => 255,
        // Tiempo de entrega estimado (solo aplica con disponibilidad "Bajo pedido", ver bulkEditSave).
        'lead_time_text' => 150,
        'warranty_text' => 1000,
    ];

    /**
     * Valida y sanea un cambio individual del editor en lote. Devuelve
     * [ok, valorLimpio, mensajeDeError] — nunca lanza, para que un cambio
     * inválido no tumbe los demás cambios del mismo guardado. $productId se
     * usa para validaciones que necesitan excluir la propia fila (ninguna
     * hoy, pero se deja listo para no tener que volver a cambiar la firma).
     */
    private function validateBulkEditChange(string $field, $value, int $productId): array
    {
        if (array_key_exists($field, self::BULK_EDIT_TEXT_MAX)) {
            $v = trim((string) $value);
            if ($field === 'name' && $v === '') {
                return [false, null, 'El nombre no puede quedar vacío.'];
            }
            if (mb_strlen($v) > self::BULK_EDIT_TEXT_MAX[$field]) {
                return [false, null, 'Máximo ' . self::BULK_EDIT_TEXT_MAX[$field] . ' caracteres.'];
            }
            if (($field === 'og_image' || $field === 'canonical_url') && $v !== '' && !filter_var($v, FILTER_VALIDATE_URL)) {
                return [false, null, 'No es una URL válida.'];
            }

            return [true, $v === '' ? null : $v, null];
        }

        switch ($field) {
            case 'sku':
                $v = trim((string) $value);
                if ($v === '') {
                    return [false, null, 'El SKU no puede quedar vacío.'];
                }
                if (mb_strlen($v) > 100) {
                    return [false, null, 'Máximo 100 caracteres.'];
                }
                if (Products::withTrashed()->where('sku', $v)->where('id', '!=', $productId)->exists()) {
                    return [false, null, 'Ese SKU ya lo usa otro producto (o está en la papelera).'];
                }

                return [true, $v, null];

            case 'supplier_sku':
                $v = trim((string) $value);
                if (mb_strlen($v) > 100) {
                    return [false, null, 'Máximo 100 caracteres.'];
                }

                return [true, $v === '' ? null : $v, null];

            case 'reorder_point':
                if ($value === null || trim((string) $value) === '') {
                    return [true, null, null];
                }
                if (!is_numeric($value) || (int) $value < 0 || (float) $value != (int) $value) {
                    return [false, null, 'Debe ser un número entero ≥ 0.'];
                }

                return [true, (int) $value, null];

            case 'weight':
            case 'height':
            case 'width':
            case 'length':
                if ($value === null || trim((string) $value) === '') {
                    return [true, null, null];
                }
                $clean = $this->sanitizePrice($value);
                if ($clean === null || $clean < 0) {
                    return [false, null, 'No es un número válido.'];
                }

                return [true, $clean, null];

            case 'gallery_alts':
                // Arreglo [{id, alt_text}, ...] (o su JSON string). Cada id
                // debe pertenecer a este producto; si alguno es ajeno se
                // rechaza todo el cambio. Valor limpio: [imageId => alt|null].
                $items = is_string($value) ? json_decode($value, true) : $value;
                if (!is_array($items)) {
                    return [false, null, 'Formato de ALT de imágenes inválido.'];
                }
                $cleanAlts = [];
                foreach ($items as $item) {
                    if (!is_array($item) || !isset($item['id']) || !is_numeric($item['id'])) {
                        return [false, null, 'Formato de ALT de imágenes inválido.'];
                    }
                    $alt = trim((string) ($item['alt_text'] ?? ''));
                    if (mb_strlen($alt) > 255) {
                        return [false, null, 'Máximo 255 caracteres por ALT.'];
                    }
                    $cleanAlts[(int) $item['id']] = $alt === '' ? null : $alt;
                }
                if ($cleanAlts) {
                    $owned = ProductImage::where('product_id', $productId)
                        ->whereIn('id', array_keys($cleanAlts))
                        ->count();
                    if ($owned !== count($cleanAlts)) {
                        return [false, null, 'Alguna imagen no pertenece a este producto.'];
                    }
                }

                return [true, $cleanAlts, null];

            case 'price':
            case 'compare_price':
            case 'cost':
                $clean = $this->sanitizePrice($value);
                if ($clean === null || $clean < 0) {
                    return [false, null, 'No es un número válido.'];
                }

                return [true, $clean, null];

            case 'shipping_cost':
                // A diferencia de price/cost, aquí un valor vacío SÍ es
                // válido: significa "envío estándar" (sin cargo especial),
                // no un error de captura.
                $clean = $this->sanitizePrice($value);
                if ($value !== null && trim((string) $value) !== '' && ($clean === null || $clean < 0)) {
                    return [false, null, 'No es un número válido.'];
                }

                return [true, $clean, null];

            case 'free_shipping_threshold':
                // Mismo criterio que shipping_cost: vacío es válido, significa
                // "sin umbral de envío gratis" (null), no un error de captura.
                $clean = $this->sanitizePrice($value);
                if ($value !== null && trim((string) $value) !== '' && ($clean === null || $clean < 0)) {
                    return [false, null, 'No es un número válido.'];
                }

                return [true, $clean, null];

            case 'stock':
                if ($value === null || $value === '' || !is_numeric($value) || (int) $value < 0) {
                    return [false, null, 'El stock debe ser un número entero ≥ 0.'];
                }

                return [true, (int) $value, null];

            case 'description':
                // Se guarda tal cual, sin límite de longitud (igual que la
                // regla actual 'nullable|string' del formulario completo).
                // En realidad el formulario completo solo guarda texto plano
                // (el editor Quill descarta el formato al enviarse), así que
                // esta celda se trata igual que cualquier textarea largo.
                $v = trim((string) $value);

                return [true, $v === '' ? null : $v, null];

            case 'stock_unit':
                $v = trim((string) $value);
                if (!in_array($v, $this->bulkStockUnits ??= \App\Support\SapCatalog::stockUnitCodes(), true)) {
                    return [false, null, 'Unidad de stock no válida.'];
                }

                return [true, $v, null];

            case 'currency':
                $v = strtoupper(trim((string) $value));
                if (!in_array($v, self::BULK_EDIT_CURRENCIES, true)) {
                    return [false, null, 'Moneda no válida.'];
                }

                return [true, $v, null];

            case 'availability':
                $v = trim((string) $value);
                if (!in_array($v, self::BULK_EDIT_AVAILABILITY, true)) {
                    return [false, null, 'Disponibilidad no válida.'];
                }

                return [true, $v, null];

            case 'category_id':
                if (!Category::where('id', $value)->exists()) {
                    return [false, null, 'Categoría no válida.'];
                }

                return [true, (int) $value, null];

            case 'supplier_id':
                if (!Supplier::where('id', $value)->exists()) {
                    return [false, null, 'Proveedor no válido.'];
                }

                return [true, (int) $value, null];

            case 'material_type_id':
                // Tipo de material (vista SAP): solo tipos activos al asignarlo en lote.
                if (!MaterialType::where('id', $value)->where('is_active', true)->exists()) {
                    return [false, null, 'Tipo de material no válido o inactivo.'];
                }

                return [true, (int) $value, null];

            case 'brand_id':
                if (!Brand::where('id', $value)->exists()) {
                    return [false, null, 'Marca no válida.'];
                }

                return [true, (int) $value, null];

            case 'is_active':
            case 'publish_on_website':
            case 'is_featured':
            case 'is_new':
            case 'is_recommended':
            case 'show_in_merchant_center':
            case 'accepts_msi':
            case 'price_includes_tax':
            case 'is_canonical':
            case 'redirect_old_slug':
                return [true, (bool) $value, null];

            case 'canonical_product_id':
                // Mismo criterio de auto-referencia que update() del
                // formulario individual: un producto no puede ser su propio
                // canónico. $productId es la fila que se está validando (ver
                // firma del método), no el producto elegido.
                if ($value === null || $value === '') {
                    return [true, null, null];
                }
                $exists = Products::where('id', $value)->exists();
                if (!$exists || (int) $value === (int) $productId) {
                    return [false, null, 'Producto inválido.'];
                }

                return [true, (int) $value, null];

            case 'slug':
                $v = \Illuminate\Support\Str::slug(trim((string) $value));
                if ($v === '') {
                    return [false, null, 'El slug no puede quedar vacío.'];
                }
                if (Products::withTrashed()->where('slug', $v)->where('id', '!=', $productId)->exists()) {
                    return [false, null, 'Ese slug ya lo usa otro producto.'];
                }

                return [true, $v, null];

            case 'tags':
                // Llega como JSON string armado por el popover de tags
                // (mismo widget de chips que crear/editar producto). El
                // valor limpio es un array de PHP (no un JSON string),
                // porque el modelo ya tiene 'tags' => 'array' en $casts —
                // asignarle un string JSON aquí lo doble-codificaría.
                $decodedTags = json_decode((string) $value, true);
                if (!is_array($decodedTags)) {
                    return [false, null, 'Formato de tags inválido.'];
                }
                $tags = array_values(array_unique(array_filter(array_map(fn ($t) => trim((string) $t), $decodedTags), fn ($t) => $t !== '')));

                return [true, $tags, null];

            case 'specifications':
                // Llega como JSON string armado por el popover de
                // especificaciones. Esta columna no tiene cast — se asigna
                // el string JSON tal cual, igual que ya hace store()/update().
                $decoded = json_decode((string) $value, true);
                if (!is_array($decoded)) {
                    return [false, null, 'Formato de especificaciones inválido.'];
                }
                $clean = [];
                foreach ($decoded as $row) {
                    $key = trim((string) ($row['key'] ?? ''));
                    if ($key === '') {
                        continue;
                    }
                    $clean[] = ['key' => $key, 'value' => trim((string) ($row['value'] ?? ''))];
                }

                ProductSpecName::registerMany(array_column($clean, 'key'));

                return [true, json_encode($clean), null];

            case 'og_description':
                // Sin límite de longitud, igual que la regla actual
                // 'nullable|string' del formulario completo.
                $v = trim((string) $value);

                return [true, $v === '' ? null : $v, null];

            case 'faqs':
                // Llega como JSON string armado por el popover de FAQ. A
                // diferencia de specifications, products.faqs SÍ tiene cast
                // 'array' — hay que devolver el array de PHP tal cual (igual
                // que el case 'tags'), no una segunda vuelta de json_encode.
                $decodedFaqs = json_decode((string) $value, true);
                if (!is_array($decodedFaqs)) {
                    return [false, null, 'Formato de FAQ inválido.'];
                }
                $cleanFaqs = [];
                foreach ($decodedFaqs as $item) {
                    $question = trim((string) ($item['question'] ?? ''));
                    $answer = trim((string) ($item['answer'] ?? ''));
                    if ($question === '' || $answer === '') {
                        continue;
                    }
                    $cleanFaqs[] = ['question' => $question, 'answer' => $answer];
                }

                return [true, $cleanFaqs ?: null, null];
        }

        return [false, null, 'Campo no soportado.'];
    }

    public function bulkEditSave(Request $request)
    {
        $request->validate([
            'changes' => 'required|array|min:1',
            'changes.*.id' => 'required|integer|exists:products,id',
            'changes.*.field' => ['required', 'string', function ($attribute, $value, $fail) {
                if (!in_array($value, self::BULK_EDIT_FIELDS, true)) {
                    $fail('Campo no soportado.');
                }
            }],
        ]);

        $results = [];
        // [productId => [field => valorLimpio, ...], ...] — solo los cambios
        // que pasaron la validación individual llegan aquí.
        $validByProductId = [];

        foreach ($request->input('changes') as $change) {
            $id = (int) $change['id'];
            $field = $change['field'];
            [$ok, $clean, $error] = $this->validateBulkEditChange($field, $change['value'] ?? null, $id);

            if ($ok) {
                $validByProductId[$id][$field] = $clean;
            }

            $results[] = ['id' => $id, 'field' => $field, 'ok' => $ok, 'error' => $error];
        }

        // "Tiempo de entrega estimado" solo tiene sentido con disponibilidad
        // "Bajo pedido" (mismo criterio que store()/update(), que lo limpian si
        // no lo es). Un valor NO vacío para un producto que no quedará "Bajo
        // pedido" se rechaza con aviso en su celda en vez de descartarse en silencio.
        $leadIds = array_keys(array_filter(
            $validByProductId,
            fn ($f) => array_key_exists('lead_time_text', $f) && $f['lead_time_text'] !== null
        ));
        if ($leadIds) {
            $currentAvailability = Products::whereIn('id', $leadIds)->pluck('availability', 'id');
            foreach ($leadIds as $id) {
                $final = $validByProductId[$id]['availability'] ?? ($currentAvailability[$id] ?? 'available');
                if ($final === 'on_order') {
                    continue;
                }

                unset($validByProductId[$id]['lead_time_text']);
                foreach ($results as $i => $r) {
                    if ($r['id'] === $id && $r['field'] === 'lead_time_text') {
                        $results[$i]['ok'] = false;
                        $results[$i]['error'] = 'El tiempo de entrega solo aplica a productos "Bajo pedido": cambia primero su disponibilidad.';
                    }
                }
                if (empty($validByProductId[$id])) {
                    unset($validByProductId[$id]);
                }
            }
        }

        // «Borrador» siempre se guarda inactivo (Products::booted): activar uno sin
        // cambiar su disponibilidad se avisa en vez de descartarse en silencio.
        $activateIds = array_keys(array_filter($validByProductId, fn ($f) => ! empty($f['is_active'])));
        if ($activateIds) {
            $currentAvailability = Products::whereIn('id', $activateIds)->pluck('availability', 'id');
            foreach ($activateIds as $id) {
                if (($validByProductId[$id]['availability'] ?? $currentAvailability[$id] ?? null) !== 'draft') {
                    continue;
                }

                unset($validByProductId[$id]['is_active']);
                foreach ($results as $i => $r) {
                    if ($r['id'] === $id && $r['field'] === 'is_active') {
                        $results[$i]['ok'] = false;
                        $results[$i]['error'] = 'Su disponibilidad es «Borrador»: cámbiala primero (Disponible, Sobre pedido…) para poder activarlo.';
                    }
                }
                if (empty($validByProductId[$id])) {
                    unset($validByProductId[$id]);
                }
            }
        }

        // Dos filas con el mismo SKU nuevo en un solo guardado: se rechazan ambas.
        $newSkus = [];
        foreach ($validByProductId as $id => $f) {
            if (array_key_exists('sku', $f)) {
                $newSkus[mb_strtolower($f['sku'])][] = $id;
            }
        }
        foreach ($newSkus as $ids) {
            if (count($ids) < 2) {
                continue;
            }
            foreach ($ids as $id) {
                unset($validByProductId[$id]['sku']);
                if (empty($validByProductId[$id])) {
                    unset($validByProductId[$id]);
                }
            }
            foreach ($results as $i => $r) {
                if (in_array($r['id'], $ids, true) && $r['field'] === 'sku') {
                    $results[$i]['ok'] = false;
                    $results[$i]['error'] = 'Ese SKU se repite en otra fila de este guardado.';
                }
            }
        }

        // Un mismo batch_id para todo el lote: el historial lo muestra como «En el mismo guardado».
        $batchId = (string) Str::uuid();
        if (!empty($validByProductId)) {
            ActivityContext::run('lote', fn () => DB::transaction(function () use ($validByProductId) {
                foreach ($validByProductId as $id => $fields) {
                    $product = Products::find($id);
                    if (!$product) {
                        continue;
                    }

                    // Selector de producto canónico: si llegó un
                    // canonical_product_id no nulo, nunca se confía en un
                    // canonical_url enviado en el mismo lote — se recalcula
                    // aquí en servidor a partir del slug real del producto
                    // elegido, igual que store()/update() del formulario
                    // individual, para que ambos campos nunca queden
                    // desincronizados.
                    if (array_key_exists('canonical_product_id', $fields) && $fields['canonical_product_id'] !== null) {
                        $target = Products::find($fields['canonical_product_id']);
                        $fields['canonical_url'] = $target ? route('product.show', $target->slug) : null;
                    }

                    // 'is_canonical' y 'redirect_old_slug' no son columnas
                    // reales — igual que en store()/update(), controlan
                    // canonical_url y el redirect automático de slug en vez
                    // de guardarse tal cual.
                    if (array_key_exists('is_canonical', $fields)) {
                        if ($fields['is_canonical']) {
                            $fields['canonical_url'] = null;
                            // Volver a "Es canónica" limpia ambos campos —
                            // si no, un canonical_product_id elegido antes en
                            // el mismo guardado (o de una fila que ya lo
                            // tenía) quedaría huérfano con canonical_url null.
                            $fields['canonical_product_id'] = null;
                        }
                        unset($fields['is_canonical']);
                    }
                    if (array_key_exists('redirect_old_slug', $fields)) {
                        $product->redirectOldSlug = (bool) $fields['redirect_old_slug'];
                        unset($fields['redirect_old_slug']);
                    }

                    // 'supplier_id' tampoco es una columna de products — igual
                    // que hacía bulkAssignSupplier() (ahora retirado, unificado
                    // aquí), vincula el producto a ese proveedor como principal
                    // llevándose su SKU de proveedor (legacy) ya guardado, y
                    // desmarca cualquier otro proveedor que fuera principal.
                    if (array_key_exists('supplier_id', $fields)) {
                        // Si ya estaba ligado a ese proveedor conserva su SKU; si es nuevo se lleva el
                        // SKU de proveedor que el producto muestra hoy (el del principal o el campo viejo).
                        $existing = SupplierProduct::where('supplier_id', $fields['supplier_id'])->where('product_id', $product->id)->first();
                        $carry = $existing?->sku ?: (SupplierProduct::where('product_id', $product->id)->whereNotNull('sku')->where('sku', '<>', '')
                            ->orderByDesc('is_primary')->orderBy('id')->value('sku') ?: $product->supplier_sku);
                        $row = SupplierProduct::updateOrCreate(
                            ['supplier_id' => $fields['supplier_id'], 'product_id' => $product->id],
                            ['sku' => $carry, 'is_primary' => true]
                        );
                        SupplierProduct::demoteOtherPrimaries($product->id, $row->id);
                        unset($fields['supplier_id']);
                    }

                    // 'supplier_sku' en la hoja = SKU del proveedor principal (suppliers_products);
                    // sin proveedor ligado se guarda en el campo del producto.
                    if (array_key_exists('supplier_sku', $fields)) {
                        $primary = SupplierProduct::where('product_id', $product->id)->orderByDesc('is_primary')->orderBy('id')->first();
                        if ($primary) {
                            $primary->sku = $fields['supplier_sku'];
                            $primary->save();
                            unset($fields['supplier_sku']);
                        }
                    }

                    // Igual que el formulario individual: si la disponibilidad deja
                    // de ser "Bajo pedido", el tiempo de entrega se limpia.
                    if (array_key_exists('availability', $fields) && $fields['availability'] !== 'on_order') {
                        $fields['lead_time_text'] = null;
                    }

                    // 'gallery_alts' tampoco es columna de products: actualiza
                    // alt_text de las filas de product_images (ya validadas
                    // como propias del producto).
                    if (array_key_exists('gallery_alts', $fields)) {
                        foreach ($fields['gallery_alts'] as $imageId => $alt) {
                            ProductImage::where('id', $imageId)
                                ->where('product_id', $product->id)
                                ->update(['alt_text' => $alt]);
                        }
                        unset($fields['gallery_alts']);
                    }

                    foreach ($fields as $field => $value) {
                        $product->{$field} = $value;
                    }
                    if ($fields) {
                        $product->save();
                    }
                }
            }), $batchId);
        }

        return response()->json(['success' => true, 'results' => $results, 'batch_id' => $batchId]);
    }

    /**
     * Acción masiva: rellena los ALT vacíos (portada y galería) con el nombre
     * del producto, solo para los productos indicados. Nunca sobrescribe un
     * ALT que ya tenga texto.
     */
    public function bulkFillAlt(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:products,id',
        ]);

        $coverFilled = 0;
        $galleryFilled = 0;

        DB::transaction(function () use ($data, &$coverFilled, &$galleryFilled) {
            Products::whereIn('id', $data['ids'])
                ->with('images:id,product_id,alt_text')
                ->get(['id', 'name', 'cover_image_alt'])
                ->each(function ($product) use (&$coverFilled, &$galleryFilled) {
                    $name = mb_substr(trim((string) $product->name), 0, 255);
                    if ($name === '') {
                        return;
                    }
                    if (trim((string) $product->cover_image_alt) === '') {
                        $product->cover_image_alt = $name;
                        $product->save();
                        $coverFilled++;
                    }
                    $emptyIds = $product->images
                        ->filter(fn ($img) => trim((string) $img->alt_text) === '')
                        ->pluck('id');
                    if ($emptyIds->isNotEmpty()) {
                        $galleryFilled += ProductImage::whereIn('id', $emptyIds)->update(['alt_text' => $name]);
                    }
                });
        });

        return response()->json([
            'success' => true,
            'cover_filled' => $coverFilled,
            'gallery_filled' => $galleryFilled,
        ]);
    }

    private function bulkEditViewValidationRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'columns' => ['required', 'array', 'min:1'],
            'columns.*' => ['string', Rule::in(self::BULK_EDIT_VIEW_COLUMNS)],
            'widths' => ['nullable', 'array', function ($attribute, $value, $fail) {
                $allowed = array_merge(self::BULK_EDIT_VIEW_COLUMNS, self::BULK_EDIT_PINNED_COLUMNS, self::BULK_EDIT_READONLY_COLUMNS);
                foreach (array_keys($value) as $key) {
                    if (!in_array($key, $allowed, true)) {
                        $fail("Columna de ancho no soportada: {$key}.");
                    }
                }
            }],
            'widths.*' => ['integer', 'min:50', 'max:800'],
        ];
    }

    /**
     * true si el usuario actual ya tiene otra vista con este nombre
     * (case-insensitive, sin espacios en los extremos). $excludeId permite
     * ignorar la propia fila al renombrar en updateBulkEditView().
     */
    private function bulkEditViewNameTaken(string $name, ?int $excludeId = null): bool
    {
        return ProductBulkEditView::where('user_id', auth()->id())
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->whereRaw('LOWER(name) = ?', [strtolower(trim($name))])
            ->exists();
    }

    public function storeBulkEditView(Request $request)
    {
        $request->validate($this->bulkEditViewValidationRules());

        $existingCount = ProductBulkEditView::where('user_id', auth()->id())->count();
        if ($existingCount >= self::BULK_EDIT_VIEWS_MAX_PER_USER) {
            return response()->json([
                'success' => false,
                'message' => 'Ya tienes el máximo de ' . self::BULK_EDIT_VIEWS_MAX_PER_USER . ' vistas guardadas. Elimina una para poder guardar otra.',
            ], 422);
        }

        if ($this->bulkEditViewNameTaken($request->name)) {
            return response()->json([
                'success' => false,
                'message' => 'Ya tienes una vista guardada con ese nombre.',
            ], 422);
        }

        $view = ProductBulkEditView::create([
            'user_id' => auth()->id(),
            'name' => trim($request->name),
            'columns' => $request->columns,
            'widths' => $request->widths,
        ]);

        return response()->json([
            'success' => true,
            'view' => $view->only(['id', 'name', 'columns', 'widths']),
        ]);
    }

    public function updateBulkEditView(Request $request, string $id)
    {
        $view = ProductBulkEditView::findOrFail($id);
        abort_if($view->user_id !== auth()->id(), 403);

        $request->validate($this->bulkEditViewValidationRules());

        if ($this->bulkEditViewNameTaken($request->name, $view->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Ya tienes una vista guardada con ese nombre.',
            ], 422);
        }

        $view->update([
            'name' => trim($request->name),
            'columns' => $request->columns,
            'widths' => $request->widths,
        ]);

        return response()->json([
            'success' => true,
            'view' => $view->only(['id', 'name', 'columns', 'widths']),
        ]);
    }

    public function destroyBulkEditView(string $id)
    {
        $view = ProductBulkEditView::findOrFail($id);
        abort_if($view->user_id !== auth()->id(), 403);

        $view->delete();

        return response()->json(['success' => true]);
    }

    private function indexViewValidationRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'columns' => ['required', 'array', 'min:1'],
            'columns.*' => ['string', Rule::in(self::INDEX_VIEW_COLUMNS)],
        ];
    }

    /**
     * true si el usuario actual ya tiene otra vista con este nombre
     * (case-insensitive, sin espacios en los extremos). $excludeId permite
     * ignorar la propia fila al renombrar en updateIndexView().
     */
    private function indexViewNameTaken(string $name, ?int $excludeId = null): bool
    {
        return ProductIndexView::where('user_id', auth()->id())
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->whereRaw('LOWER(name) = ?', [strtolower(trim($name))])
            ->exists();
    }

    public function storeIndexView(Request $request)
    {
        $request->validate($this->indexViewValidationRules());

        if (ProductIndexView::where('user_id', auth()->id())->count() >= self::INDEX_VIEWS_MAX_PER_USER) {
            return response()->json(['success' => false, 'message' => 'Ya tienes el máximo de ' . self::INDEX_VIEWS_MAX_PER_USER . ' vistas guardadas. Elimina una para poder guardar otra.'], 422);
        }
        if ($this->indexViewNameTaken($request->name)) {
            return response()->json(['success' => false, 'message' => 'Ya tienes una vista guardada con ese nombre.'], 422);
        }

        $view = ProductIndexView::create([
            'user_id' => auth()->id(), 'name' => trim($request->name), 'columns' => $request->columns,
        ]);

        return response()->json(['success' => true, 'view' => $view->only(['id', 'name', 'columns'])]);
    }

    public function updateIndexView(Request $request, string $id)
    {
        $view = ProductIndexView::findOrFail($id);
        abort_if($view->user_id !== auth()->id(), 403);
        $request->validate($this->indexViewValidationRules());

        if ($this->indexViewNameTaken($request->name, $view->id)) {
            return response()->json(['success' => false, 'message' => 'Ya tienes una vista guardada con ese nombre.'], 422);
        }

        $view->update(['name' => trim($request->name), 'columns' => $request->columns]);

        return response()->json(['success' => true, 'view' => $view->only(['id', 'name', 'columns'])]);
    }

    public function destroyIndexView(string $id)
    {
        $view = ProductIndexView::findOrFail($id);
        abort_if($view->user_id !== auth()->id(), 403);
        $view->delete();

        return response()->json(['success' => true]);
    }

    public function create()
    {
        $categories = Category::where('is_active', true)
            ->whereNull('parent_id')
            ->with(['children' => function ($q) {
                $q->where('is_active', true)
                    ->with(['children' => function ($q2) {
                        $q2->where('is_active', true)->select('id', 'name', 'parent_id');
                    }])
                    ->select('id', 'name', 'parent_id');
            }])
            ->get(['id', 'name']);

        $brands = Brand::where('is_active', true)->get(['id', 'name']);

        $sku = \App\Services\ProductSkuGenerator::next();

        // Opciones del selector "Categorías adicionales" (ruta completa, una consulta).
        $additionalCategoryOptions = (new \App\Support\CategoryPaths())->options();

        return view('admin.products.create_product.create', compact('categories', 'brands', 'sku', 'additionalCategoryOptions'));
    }

    public function store(Request $request)
    {
        // Normalizar el slug ANTES de validar: unique debe evaluar lo que
        // realmente se guarda (Str::slug() más abajo), si no "Mi Producto"
        // pasa la validación y luego colisiona en BD con "mi-producto".
        if ($request->filled('slug')) {
            $request->merge(['slug' => Str::slug($request->slug)]);
        }

        $request->validate([
            'name'              => 'required|string|max:255',
            'sku'               => ['bail', 'required', 'string', 'max:100', $this->trashedSkuRule(), 'unique:products,sku'],
            // FIX BUG 1: category_id is NOT NULL in the DB with an FK
            // (onDelete restrict) to product_categories, but had no
            // validation rule — a request bypassing the JS guard passed
            // validation and crashed the INSERT with a silent 500
            // QueryException instead of a 422.
            'category_id'       => 'required|exists:product_categories,id',
            // FIX BUG 7: brand_id was marked required (* + required attr)
            // in the view and enforced client-side, but had no server rule
            // — nullable in DB, so a bypass silently saved a brand-less
            // product. Option A chosen: make it truly required.
            'brand_id'          => 'required|exists:brands,id',
            // Categorías adicionales (product_category_map): la principal se
            // excluye sola en Products::syncAdditionalCategories().
            'additional_category_ids'   => 'nullable|array',
            'additional_category_ids.*' => 'integer|exists:product_categories,id',
            'model'             => 'nullable|string|max:100',
            'price'             => 'required|numeric|min:0',
            'cost'              => 'nullable|numeric|min:0',
            // Cargo de envío adicional fijo (equipo pesado/voluminoso).
            // nullable/vacío = envío estándar, sin cargo especial.
            'shipping_cost'     => 'nullable|numeric|min:0',
            // Monto de subtotal (antes de IVA) a partir del cual el
            // shipping_cost de este producto se vuelve gratis. nullable/vacío
            // = sin umbral (el comportamiento de shipping_cost no cambia).
            'free_shipping_threshold' => 'nullable|numeric|min:0',
            'reorder_point'     => 'nullable|integer|min:0',
            'compare_price'     => 'nullable|numeric|min:0',
            'price_includes_tax' => 'nullable|boolean',
            'stock'             => 'nullable|integer|min:0',
            'short_description' => 'nullable|string|max:500',
            'description'       => 'nullable|string',
            'seo_title'         => 'nullable|string|max:60',
            'seo_description'   => 'nullable|string|max:160',
            // FIX BUG 3/5: added validation for the new columns.
            'tags'              => 'nullable|string',
            'seo_keywords'      => 'nullable|string|max:255',
            'og_title'          => 'nullable|string|max:255',
            'og_description'    => 'nullable|string',
            'og_image'          => 'nullable|url|max:255',
            // Texto ALT (accesibilidad/SEO): portada, imagen OG y cada imagen
            // de la galería. Ver syncCoverAlt() para la regla portada<->galería.
            'og_image_alt'      => 'nullable|string|max:255',
            'cover_image_alt'   => 'nullable|string|max:255',
            'image_alts'        => 'nullable|array',
            'image_alts.*'      => 'nullable|string|max:255',
            'existing_alts'     => 'nullable|array',
            'existing_alts.*'   => 'nullable|string|max:255',
            'canonical_url'     => 'nullable|url|max:255',
            // Selector de producto canónico — reemplaza el input de texto
            // libre; no hay chequeo de auto-referencia aquí porque el
            // producto todavía no existe en store() (no tiene id con el que
            // pudiera colisionar).
            'canonical_product_id' => 'nullable|integer|exists:products,id',
            // FIX BUG 9: added validation for the new currency/stock_unit
            // columns.
            'currency'          => 'nullable|in:MXN,USD',
            'stock_unit'        => ['nullable', \Illuminate\Validation\Rule::in(\App\Support\SapCatalog::stockUnitCodes())],
            'slug'              => 'nullable|string|max:255|unique:products,slug',
            'is_active'         => 'nullable|boolean',
            'is_featured'       => 'nullable|boolean',
            'is_new'            => 'nullable|boolean',
            'is_recommended'    => 'nullable|boolean',
            'publish_on_website' => 'nullable|boolean',
            'show_in_merchant_center' => 'nullable|boolean',
            'accepts_msi'       => 'nullable|boolean',
            'availability'      => 'nullable|in:draft,available,on_order,out_of_stock,discontinued',
            'lead_time_text'    => 'nullable|string|max:150',
            'warranty_text'     => 'nullable|string|max:1000',
            // Vista SAP (12 dic 2026): campos que la pantalla clásica no envía. Solo se tocan si llegan.
            'material_type_id'  => 'nullable|integer|exists:material_types,id',
            'weight'            => 'nullable|numeric|min:0',
            'height'            => 'nullable|numeric|min:0',
            'width'             => 'nullable|numeric|min:0',
            'length'            => 'nullable|numeric|min:0',
            'primary_supplier_id'  => 'nullable|integer|exists:suppliers,id',
            'primary_supplier_sku' => 'nullable|string|max:100',
            'expected_updated_at'  => 'nullable|string|max:40',
            'images'            => 'nullable|array',
            'images.*'          => 'image|mimes:jpeg,jpg,png,webp|max:5120',
            'image_urls'        => 'nullable|array',
            'image_urls.*'      => 'url|max:2048',
            // FIX: images reused from the "Biblioteca" picker are sent as
            // existing_image_ids instead of image_urls, so saveProductImages()
            // can copy the row's own path directly instead of re-downloading
            // it as a new physical file (see saveProductImages()).
            'existing_image_ids'   => 'nullable|array',
            'existing_image_ids.*' => 'integer|exists:product_images,id',
            'doc_existing'         => 'nullable|array',
            'doc_existing.*'       => 'nullable|integer|exists:product_documents,id',
            'image_source_order'   => 'nullable|array',
            'image_source_order.*' => 'in:file,url,existing',
            // FIX (Documentación tab): added validation for the 6 document
            // uploads — previously had no name= at all, so nothing reached
            // the server to validate.
            'doc_ficha'         => 'nullable|file|mimes:pdf|max:5120',
            'doc_manual'        => 'nullable|file|mimes:pdf|max:5120',
            'doc_catalogo'      => 'nullable|file|mimes:pdf|max:5120',
            'doc_certificacion' => 'nullable|file|mimes:pdf|max:5120',
            'doc_garantia'      => 'nullable|file|mimes:pdf|max:5120',
            'doc_otro'          => 'nullable|file|mimes:pdf,doc,docx|max:5120',
        ]);

        $product = new Products();
        $product->name              = $request->name;
        $product->sku               = $request->sku;
        // FIX (reported bug): 'model' has a real column and a name="model"
        // input in the view, but was never assigned — always lost silently.
        $product->model              = $request->model         ?? null;
        $product->price             = $request->price;
        $product->cost              = $request->cost           ?? 0;
        // Vacío = envío estándar (sin cargo especial) — a diferencia de
        // cost, aquí NO se normaliza a 0, porque null y 0 son ambos
        // "estándar" pero null deja claro que el admin no capturó nada.
        $product->shipping_cost     = $request->filled('shipping_cost') ? $request->shipping_cost : null;
        // null = sin umbral de envío gratis (shipping_cost se comporta como
        // antes). Mismo criterio que shipping_cost: no se normaliza a 0.
        $product->free_shipping_threshold = $request->filled('free_shipping_threshold') ? $request->free_shipping_threshold : null;
        $product->reorder_point     = $request->filled('reorder_point') ? $request->reorder_point : null;
        $product->compare_price     = $request->compare_price  ?? null;
        $product->price_includes_tax = $request->boolean('price_includes_tax', false);
        $product->stock             = $request->stock          ?? 0;
        $product->short_description = $request->short_description ?? null;
        $product->description       = $request->description    ?? null;
        // FIX BUG 10: weight/height/width/length removed from validate()
        // and assignment — postponed per decision, no UI inputs exist for
        // them yet. Columns stay null until a future ticket adds the UI.
        $product->seo_title         = $request->seo_title      ?? null;
        $product->seo_description   = $request->seo_description ?? null;
        // FIX BUG 3: JS serializes the tag chips into a JSON string in a
        // hidden input named 'tags'; decode it here so the 'array' cast on
        // the model re-encodes it consistently.
        $product->tags               = $request->filled('tags') ? json_decode($request->tags, true) : null;
        // FIX BUG 5: seo_keywords + Open Graph fields now have a real
        // column and a name= attribute in the view.
        $product->seo_keywords      = $request->seo_keywords   ?? null;
        $product->og_title          = $request->og_title       ?? null;
        $product->og_description    = $request->og_description ?? null;
        $product->og_image          = $request->og_image       ?? null;
        // Sin imagen OG no hay a qué describir: el ALT se guarda null.
        $product->og_image_alt      = $product->og_image ? $this->cleanAlt($request->og_image_alt) : null;
        $product->cover_image_alt   = $this->cleanAlt($request->cover_image_alt);
        // Selector de producto canónico: si se eligió un producto destino,
        // canonical_url NUNCA se toma tal cual del cliente — se recalcula
        // aquí en servidor a partir del slug real del producto elegido, para
        // que ambos campos nunca queden desincronizados. Checkbox "¿Es la
        // URL Canónica?" marcado (o ausente, default true) = el producto usa
        // su propia URL. Desmarcado sin producto elegido = "URL
        // personalizada" de texto libre, se respeta canonical_url tal cual.
        if ($request->filled('canonical_product_id')) {
            $target = Products::find($request->canonical_product_id);
            $product->canonical_product_id = $target?->id;
            $product->canonical_url = $target ? route('product.show', $target->slug) : null;
        } elseif ($request->boolean('is_canonical', true)) {
            $product->canonical_product_id = null;
            $product->canonical_url = null;
        } else {
            $product->canonical_product_id = null;
            $product->canonical_url = $request->canonical_url ?: null;
        }
        // FIX BUG 9: currency + stock_unit now have a real column and a
        // name= attribute in the view.
        $product->currency          = $request->currency       ?? 'MXN';
        $product->stock_unit        = $request->stock_unit     ?? 'pieza';
        $product->category_id       = $request->category_id    ?? null;
        $product->brand_id          = $request->brand_id       ?? null;
        $product->is_active         = $request->boolean('is_active',  true);
        $product->is_featured       = $request->boolean('is_featured', false);
        $product->is_new            = $request->boolean('is_new', false);
        $product->is_recommended    = $request->boolean('is_recommended', false);
        $product->publish_on_website = $request->boolean('publish_on_website', false);
        $product->show_in_merchant_center = $request->boolean('show_in_merchant_center', true);
        // Default false (a diferencia de show_in_merchant_center): un
        // producto nuevo no debe aceptar MSI hasta que un admin lo marque
        // explícitamente — ver nota en la migración add_accepts_msi_to_products_table.
        $product->accepts_msi       = $request->boolean('accepts_msi', false);
        $product->availability      = $request->availability ?? 'available';
        // Solo tiene sentido cuando availability='on_order' -- se limpia
        // en cualquier otro estado para no dejar un texto de entrega
        // "fantasma" si el admin cambia de opinión y lo marca disponible.
        $product->lead_time_text    = $product->availability === 'on_order'
            ? ($request->lead_time_text ?: null)
            : null;
        $product->warranty_text     = filled($request->warranty_text) ? trim($request->warranty_text) : null;
        $this->applySapFields($product, $request);
        // Save specifications
        if ($request->filled('spec_key')) {
            $specs = [];
            foreach ($request->spec_key as $i => $key) {
                if (!empty($key)) {
                    $specs[] = [
                        'key'   => $key,
                        'value' => $request->spec_value[$i] ?? '',
                    ];
                }
            }
            $product->specifications = json_encode($specs);
            ProductSpecName::registerMany(array_column($specs, 'key'));
        }

        // Preguntas frecuentes personalizadas (capturadas en el modal SEO).
        $faqs = collect((array) $request->input('faq_items', []))
            ->map(fn ($item) => [
                'question' => trim($item['question'] ?? ''),
                'answer'   => trim($item['answer'] ?? ''),
            ])
            ->filter(fn ($item) => $item['question'] !== '' && $item['answer'] !== '')
            ->values()
            ->all();
        $product->faqs = $faqs ?: null;

        // FIX (reported bug, 2da parte): la corrección anterior nunca se
        // alcanzaba en edición porque el campo "URL Slug" del form SIEMPRE
        // llega prellenado con el slug actual (value="{{ $product->slug }}"
        // en edit.blade.php) — si el admin guarda sin tocarlo, $request->slug
        // de todos modos no está vacío, así que el bloque de abajo lo trataba
        // como "el admin lo escribió a mano" y nunca regeneraba. El botón
        // "Generar Auto" tampoco lo arregla: es JS puro, slugifica el nombre
        // crudo sin poder resolver variables (eso solo existe en PHP).
        //
        // Detección precisa para autosanar sin arriesgar un slug personalizado
        // real: solo se regenera si el slug GUARDADO ANTES de este save es
        // exactamente igual a slugificar el nombre SIN resolver variables —
        // esa es la huella exacta del bug (y de nada más). Si el admin alguna
        // vez escribió un slug distinto a mano, esta condición es falsa y se
        // respeta tal cual, sin tocarlo. En creación (store()) $product->slug
        // aún no existe en este punto, así que esta condición simplemente da
        // false y el comportamiento de siempre (campo vacío = auto) no cambia.
        $isStaleUnresolvedSlug = str_contains($product->name, '{')
            && $product->slug === Str::slug($product->name);

        $product->slug = ($request->slug && !$isStaleUnresolvedSlug)
            ? Str::slug($request->slug)
            : Str::slug($product->resolveVariables($request->name));

        $product->save();

        $this->syncAdditionalCategoriesFromRequest($product, $request);
        $this->syncPrimarySupplierFromRequest($product, $request);

        $this->saveProductImages($product, $request, 0);
        $this->syncCoverAlt($product);

        // Documentación: archivo nuevo o uno existente de otro producto (mismo archivo, sin copiarlo).
        $this->saveProductDocuments($product, $request);

        if ($request->expectsJson()) {
            return $this->sapSavedResponse($product, 'Producto creado correctamente.');
        }

        return redirect()->route('admin.products.index')
            ->with('success', 'Producto creado correctamente.');
    }

    public function edit(string $id)
    {
        // FIX (Documentación tab): eager-load documents so the edit view
        // can show what's already uploaded per type.
        $product = Products::with(['category', 'brand', 'images', 'documents', 'suppliers', 'additionalCategories:product_categories.id'])->findOrFail($id);

        $categories = Category::where('is_active', true)
            ->whereNull('parent_id')
            ->with(['children' => function ($q) {
                $q->where('is_active', true)
                    ->with(['children' => function ($q2) {
                        $q2->where('is_active', true)->select('id', 'name', 'parent_id');
                    }])
                    ->select('id', 'name', 'parent_id');
            }])
            ->get(['id', 'name']);

        $brands = Brand::where('is_active', true)->get(['id', 'name']);

        $allSuppliers = Supplier::where('status', 'active')->orderBy('company_name')->get();

        // Solo se conserva si apunta al propio listado (ver safeIndexReturnUrl).
        $returnTo = request()->filled('return_to')
            ? $this->safeIndexReturnUrl(request('return_to'))
            : '';

        $additionalCategoryOptions = (new \App\Support\CategoryPaths())->options();

        return view(
            'admin.products.edit_product.edit',
            compact('product', 'categories', 'brands', 'allSuppliers', 'returnTo', 'additionalCategoryOptions')
        );
    }

    public function update(Request $request, string $id)
    {
        $product = Products::findOrFail($id);

        // Control optimista (vista SAP): si la ficha se abrió antes de que otro usuario guardara, no se pisa.
        if ($conflict = $this->staleEditConflict($product, $request)) {
            return $conflict;
        }

        // Bloqueo completo de la ficha v2 (fase 6): 423 si otro usuario la tiene abierta en Editar.
        // Nunca aplica a la app móvil, la API, importación, lote ni sistema (ver ProductLock::conflictResponse).
        if (class_exists(\App\Models\ProductLock::class) && ($locked = \App\Models\ProductLock::conflictResponse($product, $request))) {
            return $locked;
        }

        // Bitácora de lo que no son columnas: estado antes de guardar.
        $auditBefore = $this->relatedAuditSnapshot($product);

        // Normalizar el slug ANTES de validar (ver nota en store()).
        if ($request->filled('slug')) {
            $request->merge(['slug' => Str::slug($request->slug)]);
        }

        $request->validate([
            'name'              => 'required|string|max:255',
            'sku'               => ['bail', 'required', 'string', 'max:100', $this->trashedSkuRule((int) $id), 'unique:products,sku,' . $id],
            // FIX BUG 1: category_id is NOT NULL in the DB with an FK
            // (onDelete restrict) to product_categories, but had no
            // validation rule here either — same 500 QueryException risk
            // as store(), now returns a 422 instead.
            'category_id'       => 'required|exists:product_categories,id',
            // FIX BUG 7: mirrors store() — brand_id is now truly required.
            'brand_id'          => 'required|exists:brands,id',
            // Categorías adicionales (product_category_map): la principal se
            // excluye sola en Products::syncAdditionalCategories().
            'additional_category_ids'   => 'nullable|array',
            'additional_category_ids.*' => 'integer|exists:product_categories,id',
            'model'             => 'nullable|string|max:100',
            'price'             => 'required|numeric|min:0',
            'cost'              => 'nullable|numeric|min:0',
            // Cargo de envío adicional fijo (equipo pesado/voluminoso).
            // nullable/vacío = envío estándar, sin cargo especial.
            'shipping_cost'     => 'nullable|numeric|min:0',
            // Monto de subtotal (antes de IVA) a partir del cual el
            // shipping_cost de este producto se vuelve gratis. nullable/vacío
            // = sin umbral (el comportamiento de shipping_cost no cambia).
            'free_shipping_threshold' => 'nullable|numeric|min:0',
            'reorder_point'     => 'nullable|integer|min:0',
            'compare_price'     => 'nullable|numeric|min:0',
            'price_includes_tax' => 'nullable|boolean',
            'stock'             => 'nullable|integer|min:0',
            'short_description' => 'nullable|string|max:500',
            'description'       => 'nullable|string',
            'seo_title'         => 'nullable|string|max:60',
            'seo_description'   => 'nullable|string|max:160',
            // FIX BUG 3/5: added validation for the new columns.
            'tags'              => 'nullable|string',
            'seo_keywords'      => 'nullable|string|max:255',
            'og_title'          => 'nullable|string|max:255',
            'og_description'    => 'nullable|string',
            'og_image'          => 'nullable|url|max:255',
            // Texto ALT (accesibilidad/SEO): portada, imagen OG y cada imagen
            // de la galería. Ver syncCoverAlt() para la regla portada<->galería.
            'og_image_alt'      => 'nullable|string|max:255',
            'cover_image_alt'   => 'nullable|string|max:255',
            'image_alts'        => 'nullable|array',
            'image_alts.*'      => 'nullable|string|max:255',
            'existing_alts'     => 'nullable|array',
            'existing_alts.*'   => 'nullable|string|max:255',
            'canonical_url'     => 'nullable|url|max:255',
            // Selector de producto canónico — a diferencia de store(), aquí
            // SÍ existe un producto propio con el que podría colisionar
            // (auto-canonicalizarse no tiene sentido: un producto no puede
            // apuntar su URL canónica a sí mismo), así que se rechaza con un
            // closure inline en vez de Rule::notIn (más claro con un mensaje
            // de error dedicado).
            'canonical_product_id' => [
                'nullable', 'integer', 'exists:products,id',
                function ($attribute, $value, $fail) use ($product) {
                    if ($value !== null && (int) $value === (int) $product->id) {
                        $fail('Un producto no puede ser su propio canónico.');
                    }
                },
            ],
            // FIX BUG 9: added validation for the new currency/stock_unit
            // columns.
            'currency'          => 'nullable|in:MXN,USD',
            'stock_unit'        => ['nullable', \Illuminate\Validation\Rule::in(\App\Support\SapCatalog::stockUnitCodes())],
            'slug'              => 'nullable|string|max:255|unique:products,slug,' . $id,
            'is_active'         => 'nullable|boolean',
            'is_featured'       => 'nullable|boolean',
            'is_new'            => 'nullable|boolean',
            'is_recommended'    => 'nullable|boolean',
            'publish_on_website' => 'nullable|boolean',
            'show_in_merchant_center' => 'nullable|boolean',
            'accepts_msi'       => 'nullable|boolean',
            'availability'      => 'nullable|in:draft,available,on_order,out_of_stock,discontinued',
            'lead_time_text'    => 'nullable|string|max:150',
            'warranty_text'     => 'nullable|string|max:1000',
            // Vista SAP (12 dic 2026): campos que la pantalla clásica no envía. Solo se tocan si llegan.
            'material_type_id'  => 'nullable|integer|exists:material_types,id',
            'weight'            => 'nullable|numeric|min:0',
            'height'            => 'nullable|numeric|min:0',
            'width'             => 'nullable|numeric|min:0',
            'length'            => 'nullable|numeric|min:0',
            'primary_supplier_id'  => 'nullable|integer|exists:suppliers,id',
            'primary_supplier_sku' => 'nullable|string|max:100',
            'expected_updated_at'  => 'nullable|string|max:40',
            'images'            => 'nullable|array',
            'images.*'          => 'image|mimes:jpeg,jpg,png,webp|max:5120',
            'image_urls'        => 'nullable|array',
            'image_urls.*'      => 'url|max:2048',
            'existing_image_ids'   => 'nullable|array',
            'existing_image_ids.*' => 'integer|exists:product_images,id',
            'doc_existing'         => 'nullable|array',
            'doc_existing.*'       => 'nullable|integer|exists:product_documents,id',
            'image_source_order'   => 'nullable|array',
            'image_source_order.*' => 'in:file,url,existing',
            'delete_images'     => 'nullable|array',
            'delete_images.*'   => 'integer|exists:product_images,id',
            // FIX (Documentación tab): mirrors store() — validation for the
            // 6 document uploads.
            'doc_ficha'         => 'nullable|file|mimes:pdf|max:5120',
            'doc_manual'        => 'nullable|file|mimes:pdf|max:5120',
            'doc_catalogo'      => 'nullable|file|mimes:pdf|max:5120',
            'doc_certificacion' => 'nullable|file|mimes:pdf|max:5120',
            'doc_garantia'      => 'nullable|file|mimes:pdf|max:5120',
            'doc_otro'          => 'nullable|file|mimes:pdf,doc,docx|max:5120',
        ]);

        $product->name              = $request->name;
        $product->sku               = $request->sku;
        // FIX (reported bug): 'model' has a real column and a name="model"
        // input in the view, but was never assigned — always lost silently.
        $product->model              = $request->model         ?? null;
        $product->price             = $request->price;
        $product->cost              = $request->cost           ?? 0;
        // Vacío = envío estándar (sin cargo especial) — mismo criterio que
        // store(): a diferencia de cost, NO se normaliza a 0.
        $product->shipping_cost     = $request->filled('shipping_cost') ? $request->shipping_cost : null;
        // null = sin umbral de envío gratis (shipping_cost se comporta como
        // antes) — mismo criterio que store().
        $product->free_shipping_threshold = $request->filled('free_shipping_threshold') ? $request->free_shipping_threshold : null;
        $product->reorder_point     = $request->filled('reorder_point') ? $request->reorder_point : null;
        $product->compare_price     = $request->compare_price  ?? null;
        $product->price_includes_tax = $request->boolean('price_includes_tax', false);
        $product->stock             = $request->stock          ?? 0;
        $product->short_description = $request->short_description ?? null;
        $product->description       = $request->description    ?? null;
        // FIX BUG 10: weight/height/width/length removed from validate()
        // and assignment — postponed per decision, no UI inputs exist for
        // them yet. Columns stay null until a future ticket adds the UI.
        $product->seo_title         = $request->seo_title      ?? null;
        $product->seo_description   = $request->seo_description ?? null;
        // FIX BUG 3: same as store() — decode the JSON string from the
        // hidden 'tags' input so the model's 'array' cast re-encodes it.
        $product->tags               = $request->filled('tags') ? json_decode($request->tags, true) : null;
        // FIX BUG 5: seo_keywords + Open Graph fields now have a real
        // column and a name= attribute in the view.
        $product->seo_keywords      = $request->seo_keywords   ?? null;
        $product->og_title          = $request->og_title       ?? null;
        $product->og_description    = $request->og_description ?? null;
        $product->og_image          = $request->og_image       ?? null;
        // Sin imagen OG no hay a qué describir: el ALT se guarda null.
        $product->og_image_alt      = $product->og_image ? $this->cleanAlt($request->og_image_alt) : null;
        $product->cover_image_alt   = $this->cleanAlt($request->cover_image_alt);
        // Selector de producto canónico: mismo criterio que store() — si se
        // eligió un producto destino, canonical_url NUNCA se toma tal cual
        // del cliente, se recalcula en servidor a partir del slug real del
        // producto elegido (la validación de arriba ya descartó
        // auto-referencia). Checkbox "¿Es la URL Canónica?" marcado (o
        // ausente, default true) sin producto elegido = el producto usa su
        // propia URL. Desmarcado sin producto elegido = "URL personalizada"
        // de texto libre, se respeta canonical_url tal cual.
        if ($request->filled('canonical_product_id')) {
            $target = Products::find($request->canonical_product_id);
            $product->canonical_product_id = $target?->id;
            $product->canonical_url = $target ? route('product.show', $target->slug) : null;
        } elseif ($request->boolean('is_canonical', true)) {
            $product->canonical_product_id = null;
            $product->canonical_url = null;
        } else {
            $product->canonical_product_id = null;
            $product->canonical_url = $request->canonical_url ?: null;
        }
        // FIX BUG 9: currency + stock_unit now have a real column and a
        // name= attribute in the view.
        $product->currency          = $request->currency       ?? 'MXN';
        $product->stock_unit        = $request->stock_unit     ?? 'pieza';
        $product->category_id       = $request->category_id    ?? null;
        $product->brand_id          = $request->brand_id       ?? null;
        $product->is_active         = $request->boolean('is_active',  true);
        $product->is_featured       = $request->boolean('is_featured', false);
        $product->is_new            = $request->boolean('is_new', false);
        $product->is_recommended    = $request->boolean('is_recommended', false);
        $product->publish_on_website = $request->boolean('publish_on_website', false);
        $product->show_in_merchant_center = $request->boolean('show_in_merchant_center', true);
        // Default false (a diferencia de show_in_merchant_center): mismo
        // criterio que store() — ver nota en la migración
        // add_accepts_msi_to_products_table.
        $product->accepts_msi       = $request->boolean('accepts_msi', false);
        $product->availability      = $request->availability ?? 'available';
        // Solo tiene sentido cuando availability='on_order' -- se limpia
        // en cualquier otro estado para no dejar un texto de entrega
        // "fantasma" si el admin cambia de opinión y lo marca disponible.
        $product->lead_time_text    = $product->availability === 'on_order'
            ? ($request->lead_time_text ?: null)
            : null;
        $product->warranty_text     = filled($request->warranty_text) ? trim($request->warranty_text) : null;
        $this->applySapFields($product, $request);

        // Save specifications
        if ($request->filled('spec_key')) {
            $specs = [];
            foreach ($request->spec_key as $i => $key) {
                if (!empty($key)) {
                    $specs[] = [
                        'key'   => $key,
                        'value' => $request->spec_value[$i] ?? '',
                    ];
                }
            }
            $product->specifications = json_encode($specs);
            ProductSpecName::registerMany(array_column($specs, 'key'));
        } else {
            // Clear specs if all were deleted
            $product->specifications = null;
        }

        // Preguntas frecuentes personalizadas (capturadas en el modal SEO).
        // Sin filas => null (todas fueron eliminadas).
        $faqs = collect((array) $request->input('faq_items', []))
            ->map(fn ($item) => [
                'question' => trim($item['question'] ?? ''),
                'answer'   => trim($item['answer'] ?? ''),
            ])
            ->filter(fn ($item) => $item['question'] !== '' && $item['answer'] !== '')
            ->values()
            ->all();
        $product->faqs = $faqs ?: null;

        // FIX (reported bug, 2da parte): la corrección anterior nunca se
        // alcanzaba en edición porque el campo "URL Slug" del form SIEMPRE
        // llega prellenado con el slug actual (value="{{ $product->slug }}"
        // en edit.blade.php) — si el admin guarda sin tocarlo, $request->slug
        // de todos modos no está vacío, así que el bloque de abajo lo trataba
        // como "el admin lo escribió a mano" y nunca regeneraba. El botón
        // "Generar Auto" tampoco lo arregla: es JS puro, slugifica el nombre
        // crudo sin poder resolver variables (eso solo existe en PHP).
        //
        // Detección precisa para autosanar sin arriesgar un slug personalizado
        // real: solo se regenera si el slug GUARDADO ANTES de este save es
        // exactamente igual a slugificar el nombre SIN resolver variables —
        // esa es la huella exacta del bug (y de nada más). Si el admin alguna
        // vez escribió un slug distinto a mano, esta condición es falsa y se
        // respeta tal cual, sin tocarlo. En creación (store()) $product->slug
        // aún no existe en este punto, así que esta condición simplemente da
        // false y el comportamiento de siempre (campo vacío = auto) no cambia.
        $isStaleUnresolvedSlug = str_contains($product->name, '{')
            && $product->slug === Str::slug($product->name);

        $product->slug = ($request->slug && !$isStaleUnresolvedSlug)
            ? Str::slug($request->slug)
            : Str::slug($product->resolveVariables($request->name));

        // Checkbox "Redirigir la URL anterior a la nueva" — por defecto
        // (ausente) se mantiene el comportamiento de siempre (sí redirige).
        $product->redirectOldSlug = $request->boolean('redirect_old_slug', true);

        $product->save();

        $this->syncAdditionalCategoriesFromRequest($product, $request);
        $this->syncPrimarySupplierFromRequest($product, $request);

        if ($request->filled('delete_images')) {
            $toDelete = ProductImage::whereIn('id', $request->delete_images)
                ->where('product_id', $product->id)
                ->get();
            foreach ($toDelete as $img) {
                $this->deleteImageIfUnreferenced($img);
                $img->delete();
            }

            // Close any gaps left by the deletion (e.g. sort_order 0,2,3 ->
            // 0,1,2) so newly added images continue the sequence cleanly.
            foreach ($product->images()->orderBy('sort_order')->get() as $i => $img) {
                if ($img->sort_order !== $i) {
                    $img->update(['sort_order' => $i]);
                }
            }
        }

        // ALT editado de las imágenes que ya existían (clave = id de product_images).
        foreach ((array) $request->input('existing_alts', []) as $imageId => $alt) {
            ProductImage::where('id', (int) $imageId)
                ->where('product_id', $product->id)
                ->update(['alt_text' => $this->cleanAlt($alt)]);
        }

        $this->saveProductImages($product, $request, $product->images()->count());
        $this->syncCoverAlt($product);

        // FIX (Documentación tab): save/replace each uploaded document slot.
        $this->saveProductDocuments($product, $request);

        $this->logRelatedChanges($product, $auditBefore);

        if ($request->expectsJson()) {
            return $this->sapSavedResponse($product->fresh(), 'Producto actualizado correctamente.');
        }

        // Vuelve al listado tal como estaba (búsqueda, filtros y página) si
        // el usuario llegó desde ahí -- ver return_to en index.blade.php.
        return redirect($this->safeIndexReturnUrl($request->input('return_to')))
            ->with('success', 'Producto actualizado correctamente.');
    }

    /**
     * Vista SAP (12 dic 2026): Tipo de material y peso/medidas. Solo se tocan si la petición trae el
     * campo, así la pantalla clásica y la app móvil (que no los mandan) no borran lo ya guardado.
     * Un producto nuevo sin tipo queda como FERT (Producto terminado). Al crear solo se aceptan tipos activos.
     */
    private function applySapFields(Products $product, Request $request): void
    {
        if ($request->has('material_type_id')) {
            $typeId = $request->filled('material_type_id') ? (int) $request->input('material_type_id') : MaterialType::defaultId();
            if ($typeId && !$product->exists && !MaterialType::where('id', $typeId)->where('is_active', true)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'material_type_id' => 'Ese tipo de material está inactivo: actívalo para poder elegirlo.',
                ]);
            }
            $product->material_type_id = $typeId;
        }
        if (!$product->exists && !$product->material_type_id) {
            $product->material_type_id = MaterialType::defaultId();
        }

        foreach (['weight', 'height', 'width', 'length'] as $dimension) {
            if ($request->has($dimension)) {
                $product->{$dimension} = $request->filled($dimension) ? $request->input($dimension) : null;
            }
        }
    }

    /**
     * Proveedor principal desde la ficha (vista SAP: «Proveedor» y «SKU del proveedor» en Crear).
     * Igual que el editor en lote: crea o actualiza la fila de suppliers_products como principal y
     * desmarca cualquier otro principal. Sin `primary_supplier_id` no hace nada.
     */
    private function syncPrimarySupplierFromRequest(Products $product, Request $request): void
    {
        if (!$request->filled('primary_supplier_id')) {
            return;
        }

        $before = $this->primarySupplierSnapshot($product);
        $row = SupplierProduct::updateOrCreate(
            ['supplier_id' => (int) $request->input('primary_supplier_id'), 'product_id' => $product->id],
            ['sku' => $request->filled('primary_supplier_sku') ? trim((string) $request->input('primary_supplier_sku')) : null, 'is_primary' => true]
        );
        // SKU elegido del catálogo del proveedor (lupa): su costo pasa al vínculo si aún no tiene.
        if ($row->sku && $row->cost === null) {
            $item = \App\Models\SupplierCatalogItem::where('supplier_id', $row->supplier_id)->where('sku', $row->sku)->first();
            if ($item && $item->cost !== null) {
                $row->cost = $item->cost;
                $row->save();
            }
        }
        SupplierProduct::demoteOtherPrimaries($product->id, $row->id);
        ProductAudit::log($product, 'suppliers', $before, $this->primarySupplierSnapshot($product));
    }

    private function primarySupplierSnapshot(Products $product): ?array
    {
        $row = SupplierProduct::where('product_id', $product->id)->where('is_primary', true)->first();

        return $row ? ['supplier_id' => (int) $row->supplier_id, 'sku' => $row->sku] : null;
    }

    /**
     * Control optimista: si la petición trae `expected_updated_at` (la vista SAP lo manda con la
     * hora de la versión que abrió) y el producto se guardó después, se rechaza con 409 en vez de
     * pisar los cambios del otro usuario. Sin ese campo no cambia nada (pantalla clásica y app).
     */
    private function staleEditConflict(Products $product, Request $request)
    {
        if (!$request->filled('expected_updated_at') || !$product->updated_at) {
            return null;
        }
        try {
            $expected = Carbon::parse((string) $request->input('expected_updated_at'));
        } catch (\Throwable $e) {
            return null;
        }
        if ($product->updated_at->getTimestamp() <= $expected->getTimestamp()) {
            return null;
        }

        $lastLog = SystemLog::with('performedBy:id,first_name,last_name')
            ->where('entity_type', 'product')->where('entity_id', $product->id)
            ->latest('id')->first();
        $who = $lastLog?->performedBy ? trim($lastLog->performedBy->first_name . ' ' . $lastLog->performedBy->last_name) : null;
        $message = 'Otro usuario guardó este producto' . ($who ? " ({$who})" : '') . ' a las '
            . $product->updated_at->format('H:i') . ' después de que lo abriste. Recarga la ficha para ver sus cambios antes de guardar.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'updated_by' => $who,
                'updated_at' => $product->updated_at->toIso8601String(),
            ], 409);
        }

        return back()->withInput()->withErrors(['expected_updated_at' => $message]);
    }

    /** Imágenes y documentos antes de guardar, para la bitácora de lo que no son columnas. */
    private function relatedAuditSnapshot(Products $product): array
    {
        return [
            'images' => ProductImage::where('product_id', $product->id)->orderBy('sort_order')->pluck('image_url', 'id')
                ->map(fn ($url) => basename((string) $url))->all(),
            'documents' => ProductDocument::where('product_id', $product->id)->orderBy('type')->get(['type', 'original_name'])
                ->mapWithKeys(fn ($d) => [$d->type => $d->original_name])->all(),
        ];
    }

    private function logRelatedChanges(Products $product, array $before): void
    {
        $after = $this->relatedAuditSnapshot($product);
        foreach (['images', 'documents'] as $key) {
            if ($before[$key] !== $after[$key]) {
                ProductAudit::log($product, $key, $before[$key], $after[$key]);
            }
        }
    }

    /** Respuesta JSON de alta/edición para la vista SAP (la clásica sigue con redirect). */
    private function sapSavedResponse(Products $product, string $message)
    {
        $redirect = Route::has('admin.products-v2.show')
            ? route('admin.products-v2.show', $product->id)
            : route('admin.products.edit', $product->id);

        return response()->json([
            'ok' => true,
            'message' => $message,
            'id' => $product->id,
            'sku' => $product->sku,
            'slug' => $product->slug,
            'updated_at' => optional($product->updated_at)->toIso8601String(),
            'redirect' => $redirect,
        ]);
    }

    /**
     * Guarda las "Categorías adicionales" del formulario. Solo se tocan si el
     * formulario trae el campo (o su marca additional_categories_present,
     * necesaria porque sin chips no viaja ningún additional_category_ids[]):
     * una petición que no conoce el campo no borra lo ya guardado.
     */
    private function syncAdditionalCategoriesFromRequest(Products $product, Request $request): void
    {
        if (!$request->has('additional_category_ids') && !$request->has('additional_categories_present')) {
            return;
        }

        $before = ProductAudit::sortedIds($product->additionalCategories()->pluck('product_categories.id'));
        $product->syncAdditionalCategories((array) $request->input('additional_category_ids', []));
        $after = ProductAudit::sortedIds($product->additionalCategories()->pluck('product_categories.id'));
        if ($product->wasRecentlyCreated && $after === []) {
            return;
        }
        ProductAudit::log($product, 'additional_categories', $before, $after);
    }

    /**
     * Solo acepta URLs del propio listado de productos (mismo host y ruta),
     * nunca una URL externa arbitraria; en cualquier otro caso cae al listado
     * sin filtros.
     */
    private function safeIndexReturnUrl(?string $url): string
    {
        $indexUrl = route('admin.products.index');

        if ($url && str_starts_with($url, $indexUrl)
            && in_array(substr($url, strlen($indexUrl), 1), ['', '?'], true)) {
            return $url;
        }

        return $indexUrl;
    }

    /**
     * Lists gallery images across the whole catalog (not just the current
     * product) so the "Agregar Imagen" modal can offer reusing an image
     * already uploaded to another product instead of uploading it again.
     * Read-only; reusing one is handled client-side by feeding its URL
     * through the same "usar URL" pipeline that downloads/copies a fresh
     * local file — this keeps each product's images independent, so
     * deleting one never affects another product that reused the same
     * source image.
     *
     * NO unificar con MediaController::library(): aunque nacieron como
     * código gemelo, esa biblioteca ahora sirve el feed COMBINADO
     * (gallery_images + product_images) para el picker genérico, mientras
     * que aquí los ids devueltos viajan como ProductImage ids en
     * existing_image_ids[] para reutilizar el archivo físico — un feed
     * combinado colisionaría ids de tablas distintas y adjuntaría imágenes
     * equivocadas al producto.
     */
    public function mediaLibrary(Request $request)
    {
        $query = ProductImage::query()->whereHas('product');

        if ($request->filled('search')) {
            $term = $request->search;
            $query->whereHas('product', function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
            });
        }

        // Agrupado por image_url: la misma foto puede estar en la galería de
        // varios productos (reutilización vía "Biblioteca"), y antes se
        // listaba una tarjeta por cada uno — confuso, parecía una imagen
        // duplicada cuando en realidad es 1 sola archivo compartido. Se
        // muestra una sola vez con used_count = # de productos que la usan.
        $grouped = (clone $query)
            ->select('image_url')
            ->selectRaw('MAX(id) as representative_id')
            ->selectRaw('COUNT(DISTINCT product_id) as used_count')
            ->groupBy('image_url')
            ->orderByDesc('representative_id')
            ->paginate(24, ['*'], 'page', (int) $request->input('page', 1));

        $representatives = ProductImage::with('product:id,name,sku')
            ->whereIn('id', $grouped->getCollection()->pluck('representative_id'))
            ->get()
            ->keyBy('id');

        return response()->json([
            'data' => $grouped->getCollection()->map(function ($row) use ($representatives) {
                $rep = $representatives->get($row->representative_id);
                return [
                    'id'           => $row->representative_id,
                    'url'          => $rep?->url,
                    'product_name' => $rep?->product?->name,
                    'product_sku'  => $rep?->product?->sku,
                    'used_count'   => (int) $row->used_count,
                ];
            }),
            'has_more'  => $grouped->hasMorePages(),
            'next_page' => $grouped->currentPage() + 1,
        ]);
    }

    /**
     * Persists a new drag-and-drop order for a product's already-saved
     * gallery images. Called via AJAX the moment the user drops an image
     * in its new position — unlike delete_images (batched with the main
     * form save), reordering existing images takes effect immediately.
     */
    public function reorderImages(Request $request, string $id)
    {
        $product = Products::findOrFail($id);

        $request->validate([
            'order'   => 'required|array|min:1',
            'order.*' => 'integer|exists:product_images,id',
        ]);

        $images = ProductImage::whereIn('id', $request->order)
            ->where('product_id', $product->id)
            ->get()
            ->keyBy('id');

        if ($images->count() !== count($request->order)) {
            return response()->json([
                'success' => false,
                'message' => 'El orden recibido no coincide con las imágenes de este producto.',
            ], 422);
        }

        $beforeOrder = $product->images()->orderBy('sort_order')->pluck('id')->map(fn ($v) => (int) $v)->all();
        foreach (array_values($request->order) as $i => $imageId) {
            $images[$imageId]->update(['sort_order' => $i]);
        }
        ProductAudit::log($product, 'images', ['order' => $beforeOrder], ['order' => array_map('intval', array_values($request->order))]);

        // La portada cambió de imagen: su ALT es el de la nueva primera.
        $firstId = array_values($request->order)[0];
        $product->forceFill(['cover_image_alt' => $this->cleanAlt($images[$firstId]->alt_text)])->saveQuietly();

        return response()->json(['success' => true, 'cover_image_alt' => $product->cover_image_alt]);
    }

    /**
     * Etiquetas ya usadas en algún producto (no hay tabla de tags — se
     * extraen de la columna JSON `products.tags`), para el autocompletado
     * del campo de etiquetas en crear/editar producto.
     */
    public function tagSuggestions(Request $request)
    {
        $term = trim((string) $request->input('q', ''));

        $tags = Products::whereNotNull('tags')
            ->pluck('tags')
            ->flatten(1)
            ->filter()
            ->unique(fn ($tag) => mb_strtolower($tag))
            ->values();

        if ($term !== '') {
            $tags = $tags->filter(fn ($tag) => mb_stripos($tag, $term) !== false)->values();
        }

        return response()->json($tags->take(10)->values());
    }

    /**
     * Nombres de especificación ya registrados en el catálogo permanente
     * (tabla product_spec_names), para el autocompletado del campo "Nombre
     * del campo" del repeater de especificaciones (crear/editar/lote).
     */
    public function specNameSuggestions(Request $request)
    {
        $term = trim((string) $request->input('q', ''));

        $names = ProductSpecName::query()
            ->when($term !== '', fn ($q) => $q->where('name', 'like', "%{$term}%"))
            ->orderBy('name')
            ->limit(10)
            ->pluck('name');

        return response()->json($names);
    }

    /**
     * Buscador en vivo para el selector de producto canónico (crear/editar
     * individual y editor en lote) — mismo criterio de búsqueda que
     * filteredProductsQuery() (name/sku/supplier_sku/suppliers_products.sku)
     * sumando model, slug y marca, que son los campos adicionales que pidió
     * el usuario para este selector específico. Solo productos activos
     * (no tiene sentido apuntar el canónico a un producto inactivo/oculto).
     * $exclude_id evita que un producto pueda elegirse a sí mismo.
     */
    public function searchForCanonical(Request $request)
    {
        $q = $request->get('q', '');
        $excludeId = $request->get('exclude_id');

        $products = Products::query()
            ->with('brand:id,name')
            ->where('is_active', 1)
            ->when($excludeId, fn ($query) => $query->where('id', '!=', $excludeId))
            ->where(function ($query) use ($q) {
                $query->where('name', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhere('supplier_sku', 'like', "%{$q}%")
                    ->orWhere('model', 'like', "%{$q}%")
                    ->orWhere('slug', 'like', "%{$q}%")
                    ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', "%{$q}%"))
                    ->orWhereHas('suppliers', fn ($s) => $s->where('suppliers_products.sku', 'like', "%{$q}%"));
            })
            ->select('id', 'name', 'sku', 'model', 'slug', 'brand_id')
            ->take(15)
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'model' => $p->model,
                'slug' => $p->slug,
                'brand' => $p->brand?->name,
            ]);

        return response()->json($products);
    }

    /**
     * FIX BUG 2: Guard against FK constraint violations before deleting.
     * 6 tables reference products.id with onDelete('restrict'); deleting a
     * product still referenced by any of them crashed with an uncaught
     * QueryException (500) instead of a clear 422. Two checks use real
     * Eloquent relations (models exist); the other four use DB::table()
     * directly since no Eloquent model exists yet for those tables
     * (order_items, inventory_movements, service_materials_used/returned) —
     * creating one is outside this module's isolated scope. Extracted so
     * both the single-delete and bulk-delete flows apply the exact same
     * protection.
     *
     * @return string[] motivos de bloqueo, vacío si se puede eliminar
     */
    private function productDeleteBlockers(Products $product): array
    {
        $blockers = [];
        if ($product->purchaseOrderItems()->count() > 0) {
            $blockers[] = 'órdenes de compra';
        }
        if ($product->serviceMaterialPlans()->count() > 0) {
            $blockers[] = 'planes de materiales de servicio';
        }
        if (DB::table('order_items')->where('product_id', $product->id)->exists()) {
            $blockers[] = 'órdenes de venta';
        }
        if (DB::table('service_materials_used')->where('product_id', $product->id)->exists()) {
            $blockers[] = 'materiales usados en servicios';
        }
        if (DB::table('service_materials_returned')->where('product_id', $product->id)->exists()) {
            $blockers[] = 'materiales devueltos de servicios';
        }
        if (DB::table('inventory_movements')->where('product_id', $product->id)->exists()) {
            $blockers[] = 'movimientos de inventario';
        }

        // P-01 (12 dic 2026): mismas tablas que revisa la app móvil
        // (ProductAdapter::extraDeleteBlockers). Casi todas tienen FK restrict
        // (el borrado reventaba con un 500) y `boms` va en cascada: sin este
        // bloqueo se perdían en silencio las listas de materiales del producto.
        // Las existencias por almacén solo bloquean si hay cantidad; los
        // renglones en 0 se limpian en deleteProductAndFiles().
        $checks = [
            ['boms', 'product_id', 'listas de materiales'],
            ['bom_lines', 'component_product_id', 'renglones de listas de materiales'],
            ['production_orders', 'product_id', 'órdenes de producción'],
            ['production_order_components', 'component_product_id', 'componentes de órdenes de producción'],
            ['warehouse_transfer_lines', 'product_id', 'traspasos de almacén'],
            ['stock_count_lines', 'product_id', 'conteos físicos'],
            ['store_order_items', 'product_id', 'pedidos de la tienda'],
            ['cart_items', 'product_id', 'carritos de la tienda'],
        ];
        foreach ($checks as [$table, $column, $label]) {
            if (Schema::hasTable($table) && DB::table($table)->where($column, $product->id)->exists()) {
                $blockers[] = $label;
            }
        }
        if (Schema::hasTable('warehouse_product_stock')
            && DB::table('warehouse_product_stock')->where('product_id', $product->id)->where('quantity', '!=', 0)->exists()) {
            $blockers[] = 'existencias en almacén';
        }

        return $blockers;
    }

    /**
     * Papelera (vista SAP, fase 6): el SKU de un producto en la papelera sigue reservado. Sin esta
     * regla `unique:products,sku` respondería «ya está en uso» sin decir dónde; así se explica qué hacer.
     */
    private function trashedSkuRule(?int $ignoreId = null): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) use ($ignoreId) {
            if (! Schema::hasColumn('products', 'deleted_at') || ! is_string($value) || trim($value) === '') {
                return;
            }
            $inTrash = Products::onlyTrashed()
                ->where('sku', trim($value))
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();
            if ($inTrash) {
                $fail('Ese SKU está en la papelera: restáuralo o elimínalo definitivamente.');
            }
        };
    }

    private function deleteProductAndFiles(Products $product): void
    {
        foreach ($product->images as $img) {
            $this->deleteImageIfUnreferenced($img);
        }

        // FIX (Documentación tab): clean up physical document files too —
        // the DB rows cascade-delete via the FK, but the files on disk
        // wouldn't without this.
        foreach ($product->documents as $doc) {
            $this->deleteDocumentIfUnreferenced($doc);
        }

        $product->suppliers()->detach();

        // Bloques dinámicos: las asignaciones caen solas por cascade FK (products
        // se borra en duro, sin SoftDeletes), pero las secciones PROPIAS
        // (product_custom) son de un solo producto y quedarían huérfanas en
        // home_sections. Las plantillas (product_template) se conservan.
        $customSectionIds = ProductSectionAssignment::where('product_id', $product->id)
            ->whereIn('home_section_id', HomeSection::where('page', HomeSection::PAGE_PRODUCT_CUSTOM)->select('id'))
            ->pluck('home_section_id');

        // P-01: renglones de existencia en 0 (FK restrict) se borran antes.
        if (Schema::hasTable('warehouse_product_stock')) {
            DB::table('warehouse_product_stock')->where('product_id', $product->id)->where('quantity', 0)->delete();
        }

        // Definitivo aunque el modelo use SoftDeletes: la papelera es solo de la vista SAP (v2);
        // el panel clásico y la app móvil siguen borrando en duro, como siempre.
        $product->forceDelete();

        if ($customSectionIds->isNotEmpty()) {
            HomeSection::whereIn('id', $customSectionIds)->get()->each->delete();
        }
    }

    public function destroy(string $id)
    {
        // FIX (Documentación tab): eager-load documents too so their
        // physical files can be cleaned up below.
        $product = Products::with(['images', 'documents'])->findOrFail($id);

        $blockers = $this->productDeleteBlockers($product);
        if (!empty($blockers)) {
            return response()->json([
                'success' => false,
                'message' => "No se puede eliminar \"{$product->name}\" porque tiene " . implode(', ', $blockers) . ' asociados.',
            ], 422);
        }

        $this->deleteProductAndFiles($product);

        return response()->json([
            'success' => true,
            'message' => 'Producto eliminado correctamente.',
        ]);
    }

    /**
     * Acciones masivas estilo Shopify: activar/desactivar, publicar/
     * despublicar en el sitio web, o eliminar varios productos a la vez.
     * "Seleccionar todos" en la UI solo opera sobre la página actualmente
     * visible, así que $ids siempre es una lista acotada, no todo el catálogo.
     */
    /**
     * activate/deactivate/publish/unpublish usan Products::whereIn(...)->update(...)
     * — una actualización por query builder que Eloquent NO dispara como
     * evento, así que el trait LogsActivity nunca la ve. Se registra un
     * único resumen de lote aquí, mismo criterio que DevOpsController usa
     * para acciones sin una sola entidad (entity_id=0 como centinela).
     */
    private function logBulkProductAction(string $action, array $ids): void
    {
        SystemLog::create([
            'entity_type' => 'product',
            'entity_id' => 0,
            'action' => 'bulk_' . $action,
            'description' => count($ids) . ' producto(s)',
            'old_value' => null,
            'new_value' => ['ids' => $ids],
            'performed_by_user_id' => auth()->id(),
            'performed_at' => now(),
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    /**
     * Acción masiva "Categorías adicionales" del listado: agrega o quita las
     * categorías elegidas a cada producto seleccionado SIN reemplazar las que
     * ya tenga (attach/detach, no sync). La categoría principal de cada
     * producto nunca se agrega como adicional. La caché del catálogo se
     * refresca una sola vez al final.
     */
    public function bulkAdditionalCategories(Request $request)
    {
        $data = $request->validate([
            'ids'            => 'required|array|min:1',
            'ids.*'          => 'integer|exists:products,id',
            'category_ids'   => 'required|array|min:1',
            'category_ids.*' => 'integer|exists:product_categories,id',
            // replace (vista SAP, lote): las adicionales quedan exactamente como category_ids.
            'mode'           => 'required|in:add,remove,replace',
        ], [
            'category_ids.required' => 'Elige al menos una categoría.',
            'category_ids.min'      => 'Elige al menos una categoría.',
        ]);

        $productIds  = array_values(array_unique(array_map('intval', $data['ids'])));
        $categoryIds = array_values(array_unique(array_map('intval', $data['category_ids'])));
        $mode = $data['mode'];
        $changed = 0;
        $skippedPrincipal = 0;

        // Bitácora por producto (historial de la vista SAP): adicionales antes y después.
        $snapshot = fn () => DB::table('product_category_map')->whereIn('product_id', $productIds)
            ->orderBy('category_id')->get(['product_id', 'category_id'])->groupBy('product_id')
            ->map(fn ($rows) => $rows->pluck('category_id')->map(fn ($v) => (int) $v)->all())->all();
        $before = $snapshot();

        DB::transaction(function () use ($productIds, $categoryIds, $mode, &$changed, &$skippedPrincipal) {
            $principal = Products::whereIn('id', $productIds)->pluck('category_id', 'id');
            $existing = DB::table('product_category_map')
                ->whereIn('product_id', $productIds)
                ->whereIn('category_id', $categoryIds)
                ->get(['product_id', 'category_id'])
                ->groupBy('product_id')
                ->map(fn ($rows) => $rows->pluck('category_id')->map(fn ($v) => (int) $v)->all());

            if ($mode === 'replace') {
                $changed = DB::table('product_category_map')->whereIn('product_id', $productIds)
                    ->whereNotIn('category_id', $categoryIds)->delete();
                // Sigue como «add» para agregar las que falten.
            }

            if ($mode === 'remove') {
                $changed = DB::table('product_category_map')
                    ->whereIn('product_id', $productIds)
                    ->whereIn('category_id', $categoryIds)
                    ->delete();

                return;
            }

            $rows = [];
            foreach ($productIds as $pid) {
                $have = $existing[$pid] ?? [];
                foreach ($categoryIds as $cid) {
                    if ((int) ($principal[$pid] ?? 0) === $cid) {
                        $skippedPrincipal++;
                        continue;
                    }
                    if (!in_array($cid, $have, true)) {
                        $rows[] = ['product_id' => $pid, 'category_id' => $cid];
                    }
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('product_category_map')->insertOrIgnore($chunk);
            }
            $changed += count($rows);
        });

        $after = $snapshot();
        ActivityContext::run('lote', function () use ($productIds, $before, $after) {
            foreach ($productIds as $pid) {
                ProductAudit::log($pid, 'additional_categories', $before[$pid] ?? [], $after[$pid] ?? []);
            }
        });

        if ($changed > 0) {
            \App\Services\Catalog\CatalogCache::bump();
        }

        $this->logBulkProductAction('additional_categories_' . $mode, $productIds);

        return response()->json([
            'success'           => true,
            'mode'              => $mode,
            'changed'           => $changed,
            'products'          => count($productIds),
            'skipped_principal' => $skippedPrincipal,
        ]);
    }

    public function bulkUpdate(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:products,id',
            'action' => 'required|in:activate,deactivate,publish,unpublish,delete',
        ]);

        $ids = $request->input('ids');
        $action = $request->input('action');

        if ($action === 'activate' || $action === 'deactivate') {
            $updated = Products::whereIn('id', $ids)->update(['is_active' => $action === 'activate']);
            $this->logBulkProductAction($action, $ids);

            return response()->json(['success' => true, 'action' => $action, 'updated' => $updated]);
        }

        if ($action === 'publish' || $action === 'unpublish') {
            $updated = Products::whereIn('id', $ids)->update(['publish_on_website' => $action === 'publish']);
            $this->logBulkProductAction($action, $ids);

            return response()->json(['success' => true, 'action' => $action, 'updated' => $updated]);
        }

        // delete: cada producto se procesa por separado (no una sola
        // transacción global) para que el bloqueo de uno solo no impida
        // borrar el resto del lote que sí es seguro eliminar.
        $products = Products::with(['images', 'documents'])->whereIn('id', $ids)->get();
        $deleted = [];
        $blocked = [];

        foreach ($products as $product) {
            $blockers = $this->productDeleteBlockers($product);
            if (!empty($blockers)) {
                $blocked[] = ['id' => $product->id, 'name' => $product->name, 'reasons' => $blockers];
                continue;
            }

            try {
                DB::transaction(function () use ($product) {
                    $this->deleteProductAndFiles($product);
                });
                $deleted[] = $product->id;
            } catch (\Throwable $e) {
                $blocked[] = ['id' => $product->id, 'name' => $product->name, 'reasons' => ['error inesperado al eliminar']];
            }
        }

        return response()->json([
            'success' => true,
            'action' => 'delete',
            'deleted' => $deleted,
            'blocked' => $blocked,
        ]);
    }
}
