<?php

namespace App\Models;

use App\Support\UploadPath;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Products extends Model
{
    // SoftDeletes: papelera de la vista SAP (fase 6). El borrado del panel clásico y de la app
    // móvil sigue siendo definitivo (forceDelete en ProductController::deleteProductAndFiles).
    use HasFactory, LogsActivity, SoftDeletes;

    protected static function logEntityType(): string
    {
        return 'product';
    }

    /**
     * Control transitorio (no se guarda en BD, ni está en $fillable) que
     * decide si el próximo save() registra el redirect 301 automático al
     * cambiar el slug — lo setea el controlador desde el checkbox
     * "Redirigir la URL anterior" antes de guardar. Al ser una propiedad
     * declarada, PHP la resuelve directo y no pasa por el __set() mágico de
     * Eloquent (que intentaría guardarla como columna real). Default null =
     * "no se especificó", se trata como true (comportamiento de siempre).
     */
    public ?bool $redirectOldSlug = null;

    /**
     * Accessor virtual (no hay columna real) para que los checkboxes "¿Es
     * la URL Canónica?" y "Redirigir URL anterior" del editor individual y
     * en lote muestren el estado real al cargar la fila/formulario, aunque
     * no exista una columna `is_canonical` en la BD — se deriva de si
     * canonical_url está vacío.
     */
    public function getIsCanonicalAttribute(): bool
    {
        return empty($this->canonical_url);
    }

    /**
     * Igual que arriba, pero para el checkbox de redirect: siempre se
     * muestra marcado por defecto, porque así es como se comporta si el
     * usuario no lo toca (ver booted() más abajo).
     */
    public function getRedirectOldSlugAttribute(): bool
    {
        return $this->redirectOldSlug ?? true;
    }

    /**
     * FIX (SEO redirects): a product's slug can change (edit, o el bug de
     * slug {marca}/{modelo} en el nombre siendo corregido) — sin esto la
     * URL vieja simplemente 404 sin avisar. Mismo patrón que
     * Category::booted()/cascadeSlugToDescendants(): al guardar, si el
     * slug cambió en un producto YA existente (no uno recién creado, que
     * no tiene "URL vieja" que redirigir) Y no se pidió explícitamente
     * omitir el redirect, registra un 301 de la ruta anterior a la nueva.
     */
    protected static function booted(): void
    {
        // Disponibilidad «Borrador» (draft): en captura, no se muestra ni se vende.
        // Se guarda siempre inactivo, venga de la ficha, la app, la importación o el lote.
        static::saving(function (Products $product) {
            if ($product->availability === 'draft') {
                $product->is_active = false;
            }
        });

        static::saved(function (Products $product) {
            if ($product->wasRecentlyCreated || !$product->wasChanged('slug')) {
                return;
            }

            $oldSlug = $product->getOriginal('slug');
            if (!$oldSlug) {
                return;
            }

            // Los productos que tienen a ESTE como canónico guardan una copia
            // de su URL: se refrescan siempre (aunque no se pida redirect), si
            // no apuntarían a la URL vieja. Ver App\Support\CanonicalUrls.
            \App\Support\CanonicalUrls::syncDependents($product, $oldSlug);

            if ($product->redirectOldSlug === false) {
                return;
            }

            \App\Models\Redirect::record('/producto/' . $oldSlug, '/producto/' . $product->slug);
        });
    }

    protected $fillable = [
        'category_id',
        'brand_id',
        'material_type_id',
        'name',
        'slug',
        'sku',
        // FIX (reported bug): 'model' has a real column and a name="model"
        // input in both forms, but was never in $fillable nor assigned in
        // the controller — it was silently discarded on every save.
        'model',
        'supplier_sku',
        'short_description',
        'description',
        'price',
        'compare_price',
        'price_includes_tax',
        'cost',
        // Cargo de envío adicional fijo para productos pesados/voluminosos.
        // null o 0 = envío estándar (comportamiento actual, sin cargo extra).
        'shipping_cost',
        // Monto de subtotal de carrito (sin IVA) a partir del cual este
        // producto deja de cobrar shipping_cost. null = sin umbral (el
        // envío de este producto nunca se vuelve gratis por monto).
        'free_shipping_threshold',
        'reorder_point',
        'stock',
        'weight',
        'height',
        'width',
        'length',
        'cover_image_url',
        'cover_image_alt',
        'is_active',
        'is_featured',
        'is_new',
        'is_recommended',
        // Independiente de is_active: controla si el producto se muestra en
        // el futuro catálogo público del sitio web (aún no conectado).
        'publish_on_website',
        // Independiente de publish_on_website: permite excluir un producto
        // ya público del feed XML de Google Merchant Center (ej. servicios,
        // fichas incompletas) sin ocultarlo del catálogo del sitio.
        'show_in_merchant_center',
        // Si este producto acepta meses sin intereses en el checkout de
        // Mercado Pago. El número de meses real lo determina Mercado Pago
        // según el banco/tarjeta del cliente, no se captura un tope aquí.
        'accepts_msi',
        'seo_title',
        'seo_description',
        // FIX BUG 3: tags column added via
        // 2026_07_13_195742_add_tags_and_seo_extra_fields_to_products_table.
        'tags',
        // FIX BUG 5: seo_keywords + Open Graph columns added in the same
        // migration.
        'seo_keywords',
        'og_title',
        'og_description',
        'og_image',
        'og_image_alt',
        'canonical_url',
        'canonical_product_id',
        // FIX BUG 9: currency + stock_unit columns added via
        // 2026_07_13_201018_add_currency_and_stock_unit_to_products_table.
        'currency',
        'stock_unit',
        // Preguntas frecuentes personalizadas por producto (modal SEO).
        'faqs',
    ];

    protected $casts = [
        'is_active'       => 'boolean',
        'is_featured'     => 'boolean',
        'is_new'          => 'boolean',
        'is_recommended'  => 'boolean',
        'publish_on_website' => 'boolean',
        'show_in_merchant_center' => 'boolean',
        'accepts_msi' => 'boolean',
        'price_includes_tax' => 'boolean',
        'price'       => 'decimal:2',
        'cost'        => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'free_shipping_threshold' => 'decimal:2',
        'compare_price' => 'decimal:2',
        // FIX BUG 3: cast tags to a PHP array automatically so the edit
        // view can read $product->tags directly without manual json_decode.
        'tags'        => 'array',
        'faqs'        => 'array',
    ];

    // Catálogo de variables disponibles en Descripción corta y larga —
    // fuente única de verdad compartida entre el menú de autocompletado del
    // admin (@json()) y resolveVariables() para que nunca se desincronicen.
    const VARIABLE_CATALOG = [
        ['key' => 'nombre_producto', 'label' => 'Nombre del producto', 'description' => 'El nombre del producto tal como está registrado.'],
        ['key' => 'marca', 'label' => 'Marca', 'description' => 'El nombre de la marca del producto.'],
        ['key' => 'modelo', 'label' => 'Modelo', 'description' => 'El modelo del producto.'],
        ['key' => 'sku', 'label' => 'SKU', 'description' => 'El SKU (código) del producto.'],
        ['key' => 'categoria', 'label' => 'Categoría', 'description' => 'El nombre de la categoría del producto.'],
        ['key' => 'categoria_padre', 'label' => 'Categoría padre', 'description' => 'El nombre de la categoría padre, si la categoría del producto tiene una.'],
        ['key' => 'precio', 'label' => 'Precio', 'description' => 'El precio actual del producto, formateado con moneda (ej. "2,099.00 MXN").'],
        ['key' => 'precio_comparacion', 'label' => 'Precio de comparación', 'description' => 'El precio de comparación (antes del descuento), si existe.'],
        ['key' => 'descuento_porcentaje', 'label' => 'Descuento (%)', 'description' => 'El porcentaje de descuento calculado, si el precio de comparación es mayor al precio actual.'],
        ['key' => 'moneda', 'label' => 'Moneda', 'description' => 'La moneda del producto (MXN, USD).'],
        ['key' => 'proveedor_sku', 'label' => 'SKU del proveedor', 'description' => 'El SKU/código que usa el proveedor para este producto.'],
        ['key' => 'existencias', 'label' => 'Existencias', 'description' => 'La cantidad en existencia del producto (útil para copy de urgencia).'],
        ['key' => 'anio_actual', 'label' => 'Año actual', 'description' => 'El año en curso (ej. "Modelo {anio_actual}").'],
    ];

    // Guarda contra recursión infinita: el nombre del producto puede a su
    // vez contener variables (ej. "{marca} Bomba de Calor"), así que
    // {nombre_producto} debe ofrecer el nombre YA resuelto — pero
    // resolverlo llama de nuevo a variableValues(), por eso esta bandera
    // evita que esa llamada anidada intente resolver el nombre otra vez.
    private bool $resolvingName = false;

    protected function variableValues(?string $text = null): array
    {
        $hasDiscount = $this->compare_price && $this->compare_price > $this->price;
        $discountPct = $hasDiscount ? round((1 - ((float) $this->price / (float) $this->compare_price)) * 100) : null;
        // Fijo a MXN: final_price/compare_price_in_mxn ya vienen convertidos,
        // así que mostrar "USD" junto a un número ya en pesos sería engañoso.
        $currency = 'MXN';

        $resolvedName = $this->name ?? '';
        if (!$this->resolvingName) {
            $this->resolvingName = true;
            $resolvedName = $this->resolveVariables($this->name) ?? '';
            $this->resolvingName = false;
        }

        // primarySupplierSku() dispara una query (o usa la relación ya
        // cargada) -- solo vale la pena pagarla si el texto en verdad trae
        // el token; si no, ni se llama.
        $needsSupplierSku = $text !== null && str_contains($text, '{proveedor_sku}');

        return [
            '{nombre_producto}'      => $resolvedName,
            '{marca}'                => $this->brand?->name ?? '',
            '{modelo}'               => $this->model ?? '',
            '{sku}'                  => $this->sku ?? '',
            '{categoria}'            => $this->category?->name ?? '',
            '{categoria_padre}'      => $this->category?->parent?->name ?? '',
            '{precio}'               => $this->price !== null ? number_format($this->final_price, 2) . ' ' . $currency : '',
            '{precio_comparacion}'   => $this->compare_price ? number_format($this->compare_price_in_mxn, 2) . ' ' . $currency : '',
            '{descuento_porcentaje}' => $discountPct !== null ? (string) $discountPct : '',
            '{moneda}'               => $currency,
            '{proveedor_sku}'        => $needsSupplierSku ? ($this->primarySupplierSku() ?? '') : '',
            '{existencias}'          => $this->stock !== null ? (string) $this->stock : '',
            '{anio_actual}'          => (string) now()->year,
        ];
    }

    /**
     * Sustituye las variables {llave} de VARIABLE_CATALOG con los datos
     * reales de este producto. Dinámico: se resuelve solo al mostrarse en
     * público, el texto guardado conserva las llaves literales.
     */
    public function resolveVariables(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        $resolved = strtr($text, $this->variableValues($text));
        $resolved = preg_replace('/\s{2,}/', ' ', $resolved);

        return trim($resolved);
    }

    // Belongs to a category
    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * Categorías ADICIONALES (tabla product_category_map). La categoría
     * principal sigue siendo category_id: define migas de pan, schema,
     * reglas de envío y filtros técnicos. Las adicionales solo hacen que el
     * producto también aparezca en esos listados (catálogo, bloques,
     * colecciones y admin). Nunca cambian la URL del producto.
     */
    public function additionalCategories()
    {
        return $this->belongsToMany(Category::class, 'product_category_map', 'product_id', 'category_id');
    }

    /** Principal + adicionales, sin repetir. @return int[] */
    public function allCategoryIds(): array
    {
        $ids = $this->relationLoaded('additionalCategories')
            ? $this->additionalCategories->pluck('id')->all()
            : $this->additionalCategories()->pluck('product_categories.id')->all();
        if ($this->category_id) {
            array_unshift($ids, (int) $this->category_id);
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Reemplaza las categorías adicionales (nunca incluye la principal) y
     * refresca la caché del catálogo: sync() del pivote no dispara saved().
     *
     * @param  array<int|string>  $ids
     */
    public function syncAdditionalCategories(array $ids): void
    {
        $ids = collect($ids)->map(fn ($v) => (int) $v)->filter()
            ->reject(fn ($id) => $id === (int) $this->category_id)
            ->unique()->values()->all();
        $ids = Category::whereIn('id', $ids)->pluck('id')->all();

        $changes = $this->additionalCategories()->sync($ids);
        if (array_filter($changes)) {
            \App\Services\Catalog\CatalogCache::bump();
        }
    }

    /**
     * Productos que pertenecen a alguna de estas categorías, ya sea como
     * principal o como adicional.
     *
     * @param  int[]  $categoryIds
     */
    public function scopeInCategories($query, array $categoryIds)
    {
        $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));

        return $query->where(function ($q) use ($categoryIds) {
            $q->whereIn($q->getModel()->getTable() . '.category_id', $categoryIds)
              ->orWhereExists(function ($sub) use ($categoryIds, $q) {
                  $table = $q->getModel()->getTable();
                  $sub->selectRaw('1')->from('product_category_map as pcm')
                      ->whereColumn('pcm.product_id', $table . '.id')
                      ->whereIn('pcm.category_id', $categoryIds);
              });
        });
    }

    // Belongs to a brand
    /** Tipo de material estilo SAP (FERT, ERSA, …). Nullable. */
    public function materialType()
    {
        return $this->belongsTo(MaterialType::class, 'material_type_id');
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    // Producto elegido como destino canónico (selector con búsqueda) — si es
    // null, el producto o bien es su propio canónico (canonical_url también
    // null) o bien usa una "URL personalizada" de texto libre no emparejada
    // con ningún producto real del catálogo.
    public function canonicalProduct()
    {
        return $this->belongsTo(Products::class, 'canonical_product_id');
    }

    public function getCoverImageUrlAttribute(?string $value): ?string
    {
        if (!$value) return null;
        if (str_starts_with($value, 'http')) return $value;
        return UploadPath::url($value);
    }

    // ── Moneda (USD → MXN) ──────────────────────────────────────────────────

    // Tipo de cambio USD→MXN vigente (global, editable en Configuración >
    // Ecommerce). Separado de ivaRate() para poder leerse/mockearse aparte.
    public static function exchangeRate(): float
    {
        return (float) Setting::get('ecommerce.usd_to_mxn_rate', 17.5);
    }

    // Convierte un monto a MXN si currency es USD; si no (incluye el default
    // histórico MXN), lo devuelve tal cual — multiplicador implícito de 1
    // para todo el catálogo existente. Acepta una tasa explícita (usada por
    // Cotizaciones/Órdenes de Compra, que tienen su propio tipo de cambio
    // editable por documento) en vez de siempre caer al valor global.
    public function convertToMxn(float $amount, ?float $rate = null): float
    {
        if ($this->currency !== 'USD') {
            return $amount;
        }

        return round($amount * ($rate ?? static::exchangeRate()), 2);
    }

    public function getPriceInMxnAttribute(): float
    {
        return $this->convertToMxn((float) $this->price);
    }

    public function getComparePriceInMxnAttribute(): ?float
    {
        return $this->compare_price !== null ? $this->convertToMxn((float) $this->compare_price) : null;
    }

    // ── IVA ────────────────────────────────────────────────────────────────

    public static function ivaRate(): float
    {
        return (float) Setting::get('ecommerce.iva_rate', 16);
    }

    // Monto de IVA implícito en este producto. Si price_includes_tax, se
    // extrae del precio capturado (que ya es el final); si no, es lo que se
    // le va a sumar encima para llegar al precio final. Opera sobre
    // price_in_mxn (no price crudo) — así la conversión de moneda ocurre
    // ANTES del IVA, tal como se decidió: convertir primero, IVA después.
    public function getIvaAmountAttribute(): float
    {
        $price = $this->price_in_mxn;
        $rate = static::ivaRate();

        if ($this->price_includes_tax) {
            return round($price - ($price / (1 + $rate / 100)), 2);
        }

        return round($price * ($rate / 100), 2);
    }

    // Precio base (sin IVA), sin importar cómo se haya capturado. Ya en MXN.
    public function getBasePriceAttribute(): float
    {
        $price = $this->price_in_mxn;

        return $this->price_includes_tax
            ? round($price - $this->iva_amount, 2)
            : round($price, 2);
    }

    // Precio final con IVA, ya en MXN.
    public function getFinalPriceAttribute(): float
    {
        $price = $this->price_in_mxn;

        return $this->price_includes_tax
            ? round($price, 2)
            : round($price + $this->iva_amount, 2);
    }

    // Precio "antes" (compare_price) sin IVA, ya en MXN — mismo criterio de
    // normalización que base_price: compare_price no tiene su propia bandera
    // de impuesto, así que se asume el mismo price_includes_tax del precio
    // principal. Usado por la tarjeta/ficha de producto para mostrar el
    // precio tachado consistente con el precio de venta (ambos sin IVA).
    public function getCompareBasePriceAttribute(): ?float
    {
        if ($this->compare_price === null) {
            return null;
        }

        $price = $this->compare_price_in_mxn;

        if (!$this->price_includes_tax) {
            return round($price, 2);
        }

        $rate = static::ivaRate();
        $ivaOnCompare = round($price - ($price / (1 + $rate / 100)), 2);

        return round($price - $ivaOnCompare, 2);
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class, 'product_id')->orderBy('sort_order');
    }

    /**
     * ALT público de una imagen de este producto: el guardado en la imagen
     * (o, si es la portada, cover_image_alt) y, si está vacío, el nombre del
     * producto. $isCover = true para la portada (primera imagen / cover_image_url).
     */
    public function imageAlt(?ProductImage $image = null, bool $isCover = false): string
    {
        $candidates = $isCover
            ? [$this->cover_image_alt, $image?->alt_text]
            : [$image?->alt_text];

        foreach ($candidates as $alt) {
            if (is_string($alt) && trim($alt) !== '') {
                // El ALT guardado admite variables ({marca}, {modelo}...), igual que el SEO.
                return (string) $this->resolveVariables(trim($alt));
            }
        }

        return (string) $this->resolveVariables($this->name);
    }

    /** ALT de la imagen Open Graph (og_image_alt o, si falta, el nombre del producto). */
    public function ogImageAlt(): string
    {
        return (is_string($this->og_image_alt) && trim($this->og_image_alt) !== '')
            ? (string) $this->resolveVariables(trim($this->og_image_alt))
            : (string) $this->resolveVariables($this->name);
    }

    /**
     * Cómo se muestra el envío de este producto en tarjetas: mismo orden de
     * precedencia que Cart::shippingGroups() -- 1) costo propio del producto
     * (shipping_cost > 0) gana siempre; 2) ShippingRule activa de su marca;
     * 3) ShippingRule activa de su categoría exacta; 4) sin cargo (gratis).
     * Antes las tarjetas solo miraban el costo propio y decían "Envío
     * gratis" aunque la marca/categoría tuviera una regla que SÍ cobra.
     *
     * Las reglas activas se leen una sola vez por request (cache "array"),
     * no una query por tarjeta.
     *
     * @return array{cost: float, threshold: ?float, source: ?string, quoted: bool, qualifies: bool}
     *   source: 'product' | 'brand' | 'category' | null (sin cargo)
     *   quoted: true cuando la regla de marca/categoría tiene activado
     *   "Envío se cotiza aparte" -- no hay costo fijo (cost = 0) y el envío
     *   se cotiza a la dirección del cliente; threshold sigue indicando
     *   desde qué monto (de esa marca/categoría) el envío es gratis.
     *   qualifies: true cuando UNA pieza ya alcanza por sí sola el mínimo de
     *   envío gratis (base_price, en MXN y sin IVA, >= mínimo). Es la misma
     *   comparación de Cart::shippingGroups(), donde base_price es el
     *   unit_price_snapshot de la línea. false si no hay mínimo.
     */
    public function shippingInfo(): array
    {
        if ($this->shipping_cost && (float) $this->shipping_cost > 0) {
            return [
                'cost'      => (float) $this->shipping_cost,
                'threshold' => $this->free_shipping_threshold ? (float) $this->free_shipping_threshold : null,
                'source'    => 'product',
                'quoted'    => false,
                'qualifies' => $this->reachesFreeShipping($this->free_shipping_threshold),
            ];
        }

        $rules = \Illuminate\Support\Facades\Cache::driver('array')->rememberForever(
            'shipping_rules.active',
            fn () => ShippingRule::where('is_active', true)->get()
        );

        $rule = ($this->brand_id ? $rules->firstWhere('brand_id', $this->brand_id) : null)
            ?? ($this->category_id ? $rules->firstWhere('category_id', $this->category_id) : null);

        if ($rule && $rule->quote_separately) {
            return [
                'cost'      => 0.0,
                'threshold' => $rule->free_shipping_threshold ? (float) $rule->free_shipping_threshold : null,
                'source'    => $rule->brand_id ? 'brand' : 'category',
                'quoted'    => true,
                'qualifies' => $this->reachesFreeShipping($rule->free_shipping_threshold),
            ];
        }

        if ($rule && $rule->shipping_cost && (float) $rule->shipping_cost > 0) {
            return [
                'cost'      => (float) $rule->shipping_cost,
                'threshold' => $rule->free_shipping_threshold ? (float) $rule->free_shipping_threshold : null,
                'source'    => $rule->brand_id ? 'brand' : 'category',
                'quoted'    => false,
                'qualifies' => $this->reachesFreeShipping($rule->free_shipping_threshold),
            ];
        }

        return ['cost' => 0.0, 'threshold' => null, 'source' => null, 'quoted' => false, 'qualifies' => false];
    }

    /**
     * ¿Una pieza alcanza este mínimo de envío gratis? Recibe el valor guardado
     * (no el 'threshold' de shippingInfo(), que convierte 0 en null) para
     * decidir igual que Cart::shippingGroups(): solo null significa "sin mínimo".
     */
    private function reachesFreeShipping(mixed $threshold): bool
    {
        return $threshold !== null && (float) $this->base_price >= (float) $threshold;
    }

    /**
     * Bloques dinámicos de la página de producto (plantillas ligadas y
     * secciones propias), en el orden elegido por el admin.
     */
    public function sectionAssignments()
    {
        return $this->hasMany(ProductSectionAssignment::class, 'product_id')->orderBy('sort_order')->orderBy('id');
    }

    // FIX (Documentación tab): added so the "Documentación" panel can save
    // and recover the 6 document uploads (ficha técnica, manual, catálogo,
    // certificación, garantía, adicional) — this relation and the
    // ProductDocument model didn't exist before; the uploads were purely
    // decorative (no name= attribute, no backend logic at all).
    public function documents()
    {
        return $this->hasMany(ProductDocument::class, 'product_id');
    }

    // Many-to-many with suppliers
    public function suppliers()
    {
        return $this->belongsToMany(
            Supplier::class,
            'suppliers_products',
            'product_id',
            'supplier_id'
        )->withPivot('id', 'sku', 'cost', 'lead_time_days', 'is_primary')
         ->using(SupplierProduct::class);
    }

    private ?string $primarySupplierSkuCache = null;
    private bool $primarySupplierSkuResolved = false;

    public function primarySupplierSku(): ?string
    {
        if ($this->primarySupplierSkuResolved) {
            return $this->primarySupplierSkuCache;
        }
        $this->primarySupplierSkuResolved = true;

        // Usa la relación ya cargada en memoria si algún caller la
        // eager-loadeó; si no, cae a la query directa (sin forzar un
        // eager-load nuevo aquí -- la mayoría de las páginas no necesitan
        // este dato en absoluto, ver variableValues()).
        $this->primarySupplierSkuCache = $this->relationLoaded('suppliers')
            ? $this->suppliers->first(fn ($s) => (bool) $s->pivot->is_primary)?->pivot->sku
            : $this->suppliers()->wherePivot('is_primary', true)->first()?->pivot->sku;

        return $this->primarySupplierSkuCache;
    }

    /** Equipo que ya no se fabrica: la ficha se publica, pero no se vende ni muestra precio. */
    public const DISCONTINUED = 'discontinued';

    public function getIsDiscontinuedAttribute(): bool
    {
        return $this->availability === self::DISCONTINUED;
    }

    /** Todo menos los descontinuados (availability puede venir en NULL). */
    public function scopeNotDiscontinued($query)
    {
        return $query->where(fn ($q) => $q->whereNull('products.availability')
            ->orWhere('products.availability', '!=', self::DISCONTINUED));
    }

    /** Los descontinuados van después de los vigentes; se llama antes que los demás orderBy. */
    public function scopeDiscontinuedLast($query)
    {
        return $query->orderByRaw("CASE WHEN products.availability = ? THEN 1 ELSE 0 END", [self::DISCONTINUED]);
    }

    /** WhatsApp con el mensaje para pedir el reemplazo de un equipo descontinuado. */
    public function replacementWhatsappUrl(): string
    {
        $message = "Hola, busco el reemplazo de este equipo descontinuado: {$this->resolveVariables($this->name)} (SKU: {$this->sku}) - " . route('product.show', $this->slug);

        return 'https://wa.me/' . Setting::get('footer.phone_link', '5214494577320') . '?text=' . urlencode($message);
    }

    /**
     * Aviso para el cliente si alguna línea (de carrito o de pedido, con
     * `product` cargado) pasó a descontinuado; null si todas se pueden pagar.
     */
    public static function discontinuedNotice(iterable $items): ?string
    {
        $names = collect($items)
            ->filter(fn ($item) => $item->product?->is_discontinued)
            ->map(fn ($item) => $item->product->resolveVariables($item->product->name))
            ->values();

        return $names->isEmpty() ? null
            : 'Ya no se fabrica y no se puede comprar: ' . $names->implode(', ') . '. Quítalo del carrito para continuar o escríbenos para cotizar su reemplazo.';
    }

    /**
     * Fuente única de verdad para "¿se puede comprar este producto ahora
     * mismo?" -- usada por el badge visible, el schema JSON-LD, y el guard
     * de CartController::add(), para que nunca puedan divergir entre sí
     * (antes cada uno tenía su propia regla, y podían contradecirse).
     * 'on_order' se vende aunque stock=0 (es su propósito: pedido especial).
     * 'out_of_stock' y 'discontinued' nunca se venden, sin importar el stock.
     * 'available' (o cualquier valor inesperado) confía en stock > 0.
     */
    public function getIsPurchasableAttribute(): bool
    {
        return match ($this->availability) {
            'out_of_stock', 'draft', self::DISCONTINUED => false,
            'on_order'     => true,
            default        => $this->stock > 0,
        };
    }

    /**
     * Unidades de este producto en cotizaciones ACEPTADAS (insignia "+N unidades
     * vendidas" de la ficha). Ver App\Support\QuoteSales.
     */
    public function getAcceptedQuoteUnitsAttribute(): int
    {
        return \App\Support\QuoteSales::unitsFor((int) $this->id);
    }

    public function getAvailabilityLabelAttribute(): string
    {
        if ($this->availability === 'draft') {
            return 'Borrador';
        }

        if ($this->availability === 'on_order') {
            return 'Sobre pedido';
        }

        if ($this->is_discontinued) {
            return 'Descontinuado';
        }

        return $this->is_purchasable ? 'Disponible' : 'Agotado';
    }

    public function getSchemaAvailabilityAttribute(): string
    {
        if ($this->availability === 'on_order') {
            return 'https://schema.org/PreOrder';
        }

        if ($this->is_discontinued) {
            return 'https://schema.org/Discontinued';
        }

        return $this->is_purchasable ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock';
    }

    // Mismo criterio que schema_availability, pero con el enum propio de
    // Google Merchant Center (in_stock|out_of_stock|preorder|backorder) en
    // vez de las URLs de schema.org. "on_order" (sobre pedido) se traduce a
    // backorder: se puede comprar aunque hoy no haya existencias físicas.
    public function getGoogleMerchantAvailabilityAttribute(): string
    {
        if ($this->availability === 'on_order') {
            return 'backorder';
        }

        return $this->is_purchasable ? 'in_stock' : 'out_of_stock';
    }

    // FIX BUG 2: Added so destroy() can check for blocking purchase order
    // items before deleting — purchase_order_items.product_id has an
    // onDelete('restrict') FK, so deleting a referenced product previously
    // crashed with an uncaught QueryException.
    // ERP Fase 2A: listas de materiales (BOM) del producto fabricado.
    public function boms()
    {
        return $this->hasMany(Bom::class, 'product_id')->orderByDesc('version');
    }

    public function activeBom()
    {
        return $this->hasOne(Bom::class, 'product_id')->where('is_active', true);
    }

    /** Producto fabricado = tiene una receta vigente. */
    public function isManufactured(): bool
    {
        return $this->activeBom()->exists();
    }

    public function purchaseOrderItems()
    {
        return $this->hasMany(PurchaseOrderItem::class, 'product_id');
    }

    // FIX BUG 2: Added so destroy() can check for blocking planned service
    // materials before deleting — service_materials_planned.product_id has
    // an onDelete('restrict') FK, same crash risk as purchaseOrderItems().
    public function serviceMaterialPlans()
    {
        return $this->hasMany(ServiceMaterialPlanned::class, 'product_id');
    }
}
