<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Products;
use App\Models\ServicePage;
use App\Services\Mobile\Forms\Adapters\Tienda\BrandAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\CategoryAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\CollectionAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\GalleryAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\GoogleConversionAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\HomeSectionAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\MenuAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\PaymentMethodAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\ProductAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\ServicePageAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\ShippingRuleAdapter;
use App\Services\Mobile\Forms\Adapters\Tienda\WhatsappAdapter;

/*
| Escrituras de la app móvil — grupo «Tienda, sitio web y marketing».
| Contrato: docs/api-movil-escrituras.md · Detalle: docs/api-movil-modulos/tienda.md
|
| Decisión del dueño (3 dic 2026): TODO el grupo es solo con internet
| (`online_only => true` y `offline => 'online'` en cada operación). Los
| adaptadores llaman a los controladores del panel: mismas reglas.
|
| Sin escrituras (solo consulta): email-marketing, ad-tracking. Paqueterías
| (carriers) es del grupo Operación. Blog y SEO global no existen en el panel.
*/

$online = ['offline' => 'online'];

// Catálogos (relation) compartidos.
$categorySource = ['model' => Category::class, 'label' => ['name'], 'subtitle' => 'slug',
                   'search' => ['name', 'slug'], 'order' => ['name', 'asc']];
$brandSource = ['model' => Brand::class, 'label' => ['name'], 'subtitle' => 'slug',
                'search' => ['name', 'slug'], 'order' => ['name', 'asc']];
// Tipo de material (vista SAP, 12 dic 2026): opcional; el panel pone FERT si no llega.
$materialTypeSource = ['model' => \App\Models\MaterialType::class, 'label' => ['name'], 'subtitle' => 'code',
                       'search' => ['name', 'code'], 'order' => ['name', 'asc'], 'where' => [['is_active', '=', 1]]];
$productSource = ['model' => Products::class, 'label' => ['name'], 'subtitle' => 'sku',
                  'search' => ['name', 'sku', 'model'], 'order' => ['name', 'asc']];
$collectionSource = ['model' => Collection::class, 'label' => ['name'], 'subtitle' => 'slug',
                     'search' => ['name', 'slug'], 'order' => ['name', 'asc']];
$servicePageSource = ['model' => ServicePage::class, 'label' => ['name'], 'subtitle' => 'slug',
                      'search' => ['name', 'slug'], 'order' => ['name', 'asc']];

$yesNo = fn (string $key, string $label, bool $default, array $extra = []) => array_merge(
    ['key' => $key, 'label' => $label, 'type' => 'bool', 'default' => $default], $extra
);

$faqField = ['key' => 'faqs', 'label' => 'Preguntas frecuentes', 'type' => 'lines', 'section' => 'Preguntas frecuentes',
    'fields' => [
        ['key' => 'question', 'label' => 'Pregunta', 'type' => 'text', 'max' => 500],
        ['key' => 'answer', 'label' => 'Respuesta', 'type' => 'longtext', 'max' => 5000],
    ]];

return [

    // ── Productos ───────────────────────────────────────────────────────────
    'products' => [
        'adapter'     => ProductAdapter::class,
        'admin_only'  => false,
        'online_only' => true,
        'fields' => [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 255, 'section' => 'General',
             'help' => 'Acepta variables como {marca} o {modelo}.'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text', 'required' => true, 'max' => 100, 'section' => 'General'],
            ['key' => 'model', 'label' => 'Modelo', 'type' => 'text', 'max' => 100, 'section' => 'General'],
            ['key' => 'category_id', 'label' => 'Categoría principal', 'type' => 'relation', 'required' => true, 'section' => 'General',
             'source' => $categorySource],
            ['key' => 'additional_category_ids', 'label' => 'Categorías adicionales', 'type' => 'relation', 'multiple' => true,
             'section' => 'General', 'source' => $categorySource,
             'help' => 'La categoría principal se excluye sola.'],
            ['key' => 'brand_id', 'label' => 'Marca', 'type' => 'relation', 'required' => true, 'section' => 'General',
             'source' => $brandSource],
            ['key' => 'material_type_id', 'label' => 'Tipo de material', 'type' => 'relation', 'section' => 'General',
             'source' => $materialTypeSource, 'help' => 'Opcional. Si no se elige, queda como Producto terminado.'],
            ['key' => 'short_description', 'label' => 'Descripción corta', 'type' => 'longtext', 'max' => 500, 'section' => 'General'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext', 'section' => 'General'],

            ['key' => 'price', 'label' => 'Precio', 'type' => 'money', 'required' => true, 'min' => 0, 'section' => 'Precio'],
            ['key' => 'compare_price', 'label' => 'Precio de comparación', 'type' => 'money', 'min' => 0, 'section' => 'Precio'],
            ['key' => 'cost', 'label' => 'Costo', 'type' => 'money', 'min' => 0, 'section' => 'Precio', 'write_only' => true,
             'help' => 'Solo escritura: no se muestra el costo guardado. Déjalo vacío para conservarlo.'],
            ['key' => 'currency', 'label' => 'Moneda', 'type' => 'select', 'default' => 'MXN', 'section' => 'Precio',
             'options' => [['value' => 'MXN', 'label' => 'MXN'], ['value' => 'USD', 'label' => 'USD']]],
            $yesNo('price_includes_tax', 'El precio incluye IVA', false, ['section' => 'Precio']),

            ['key' => 'stock_unit', 'label' => 'Unidad', 'type' => 'select', 'default' => 'pieza', 'section' => 'Inventario',
             'options' => [
                 ['value' => 'pieza', 'label' => 'Pieza'], ['value' => 'juego', 'label' => 'Juego'], ['value' => 'kit', 'label' => 'Kit'],
                 ['value' => 'metro', 'label' => 'Metro'], ['value' => 'kg', 'label' => 'Kilogramo'], ['value' => 'litro', 'label' => 'Litro'],
             ]],
            ['key' => 'reorder_point', 'label' => 'Punto de reorden', 'type' => 'integer', 'min' => 0, 'section' => 'Inventario'],
            ['key' => 'availability', 'label' => 'Disponibilidad', 'type' => 'select', 'default' => 'available', 'section' => 'Inventario',
             'options' => [
                 ['value' => 'available', 'label' => 'Disponible'], ['value' => 'on_order', 'label' => 'Sobre pedido'],
                 ['value' => 'out_of_stock', 'label' => 'Agotado'], ['value' => 'discontinued', 'label' => 'Descontinuado'],
             ]],
            ['key' => 'lead_time_text', 'label' => 'Tiempo de entrega', 'type' => 'text', 'max' => 150, 'section' => 'Inventario',
             'visible_when' => ['availability' => ['on_order']], 'help' => 'Solo se guarda con «Sobre pedido».'],
            ['key' => 'warranty_text', 'label' => 'Garantía', 'type' => 'longtext', 'max' => 1000, 'section' => 'Inventario'],

            $yesNo('is_active', 'Activo', true, ['section' => 'Visibilidad']),
            $yesNo('publish_on_website', 'Publicado en el sitio', false, ['section' => 'Visibilidad']),
            $yesNo('is_featured', 'Destacado', false, ['section' => 'Visibilidad']),
            $yesNo('is_new', 'Nuevo', false, ['section' => 'Visibilidad']),
            $yesNo('is_recommended', 'Recomendado', false, ['section' => 'Visibilidad']),
            $yesNo('accepts_msi', 'Acepta meses sin intereses', false, ['section' => 'Visibilidad']),
            $yesNo('show_in_merchant_center', 'En Google Merchant Center', true, ['section' => 'Visibilidad']),

            ['key' => 'tags', 'label' => 'Etiquetas', 'type' => 'tags', 'section' => 'Etiquetas y especificaciones'],
            ['key' => 'specifications', 'label' => 'Especificaciones', 'type' => 'keyvalue', 'section' => 'Etiquetas y especificaciones'],
            $faqField,

            ['key' => 'slug', 'label' => 'Slug (URL)', 'type' => 'text', 'max' => 255, 'section' => 'SEO',
             'help' => 'Vacío = se genera del nombre.'],
            $yesNo('redirect_old_slug', 'Redirigir la URL anterior a la nueva', true, ['section' => 'SEO', 'readonly_on_create' => true,
             'help' => 'Solo aplica si cambias el slug.']),
            ['key' => 'seo_title', 'label' => 'Título SEO', 'type' => 'text', 'max' => 60, 'section' => 'SEO'],
            ['key' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'longtext', 'max' => 160, 'section' => 'SEO'],
            ['key' => 'seo_keywords', 'label' => 'Palabras clave', 'type' => 'text', 'max' => 255, 'section' => 'SEO'],

            ['key' => 'shipping_cost', 'label' => 'Cargo de envío adicional', 'type' => 'money', 'min' => 0, 'section' => 'Envío',
             'help' => 'Vacío = envío estándar.'],
            ['key' => 'free_shipping_threshold', 'label' => 'Envío gratis desde (subtotal sin IVA)', 'type' => 'money', 'min' => 0, 'section' => 'Envío'],

            ['key' => 'images', 'label' => 'Fotos nuevas', 'type' => 'photos', 'section' => 'Fotos',
             'help' => 'JPG o PNG de máximo 2 MB. Se agregan al final de la galería; la primera foto es la portada.'],
        ],
        'create'  => $online,
        'update'  => $online,
        'delete'  => $online + ['confirm' => '¿Eliminar este producto? Se borran también sus fotos y documentos.'],
        'actions' => [
            'add_photos' => [
                'label' => 'Agregar fotos', 'icon' => 'add_a_photo', 'permission' => 'edit', 'offline' => 'online',
                'fields' => [
                    ['key' => 'images', 'label' => 'Fotos', 'type' => 'photos', 'required' => true,
                     'help' => 'JPG o PNG de máximo 2 MB.'],
                ],
            ],
            'delete_photo' => [
                'label' => 'Borrar foto', 'icon' => 'hide_image', 'permission' => 'edit', 'offline' => 'online', 'danger' => true,
                'confirm' => '¿Borrar esta foto del producto?',
                'fields' => [
                    ['key' => 'image_id', 'label' => 'Foto', 'type' => 'integer', 'required' => true,
                     'help' => 'Id de la foto (values.images[].id).'],
                ],
            ],
        ],
    ],

    // ── Categorías (modal básico, sin bloques ni filtros técnicos) ──────────
    'categories' => [
        'adapter'     => CategoryAdapter::class,
        'online_only' => true,
        'fields' => [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 120],
            ['key' => 'slug', 'label' => 'Slug', 'type' => 'text', 'max' => 150,
             'help' => 'Solo el segmento propio; la ruta del padre se agrega sola. Vacío = del nombre.'],
            ['key' => 'parent_id', 'label' => 'Categoría padre', 'type' => 'relation', 'source' => $categorySource],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            $yesNo('is_active', 'Activa', true),
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'integer', 'min' => 0, 'default' => 0],
            ['key' => 'seo_title', 'label' => 'Título SEO', 'type' => 'text', 'max' => 60, 'section' => 'SEO'],
            ['key' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'longtext', 'max' => 160, 'section' => 'SEO'],
            $faqField,
        ],
        'create' => $online,
        'update' => $online,
        'delete' => $online + ['confirm' => '¿Eliminar esta categoría? Los productos que la tenían como adicional la pierden.'],
    ],

    // ── Marcas ──────────────────────────────────────────────────────────────
    'brands' => [
        'adapter'     => BrandAdapter::class,
        'online_only' => true,
        'fields' => [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 120],
            ['key' => 'slug', 'label' => 'Slug', 'type' => 'text', 'max' => 150, 'help' => 'Vacío = del nombre.'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            ['key' => 'redirect_url', 'label' => 'URL de redirección', 'type' => 'text', 'max' => 500,
             'pattern' => '#^(https?://|/)#i', 'help' => 'Solo http(s) o una ruta del sitio que empiece con /.'],
            $yesNo('is_active', 'Activa', true),
            $yesNo('show_on_site', 'Visible en el sitio', true),
        ],
        'create' => $online,
        'update' => $online,
        'delete' => $online + ['confirm' => '¿Eliminar esta marca?'],
    ],

    // ── Reglas de envío ─────────────────────────────────────────────────────
    'shipping-rules' => [
        'adapter'     => ShippingRuleAdapter::class,
        'online_only' => true,
        'fields' => [
            ['key' => 'scope_type', 'label' => 'Aplica a', 'type' => 'select', 'required' => true, 'default' => 'brand',
             'options' => [['value' => 'brand', 'label' => 'Marca'], ['value' => 'category', 'label' => 'Categoría']]],
            ['key' => 'brand_id', 'label' => 'Marca', 'type' => 'relation', 'source' => $brandSource + ['where' => [['is_active', '=', 1]]],
             'visible_when' => ['scope_type' => ['brand']]],
            ['key' => 'category_id', 'label' => 'Categoría', 'type' => 'relation', 'source' => $categorySource + ['where' => [['is_active', '=', 1]]],
             'visible_when' => ['scope_type' => ['category']]],
            ['key' => 'shipping_cost', 'label' => 'Costo de envío', 'type' => 'money', 'min' => 0],
            ['key' => 'free_shipping_threshold', 'label' => 'Envío gratis desde', 'type' => 'money', 'min' => 0],
            $yesNo('quote_separately', 'Se cotiza aparte', false),
            $yesNo('is_active', 'Activa', true),
        ],
        'create' => $online,
        'update' => $online,
        'delete' => $online + ['confirm' => '¿Eliminar esta regla de envío?'],
    ],

    // ── Menús del sitio (con sus elementos) ─────────────────────────────────
    'menu' => [
        'adapter'     => MenuAdapter::class,
        'online_only' => true,
        'fields' => [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 100],
            ['key' => 'location', 'label' => 'Ubicación', 'type' => 'select', 'required' => true,
             'options' => [
                 ['value' => 'header-main', 'label' => 'Encabezado — Principal'],
                 ['value' => 'header-servicios', 'label' => 'Encabezado — Servicios'],
                 ['value' => 'footer', 'label' => 'Pie de página'],
             ]],
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'integer', 'min' => 0, 'default' => 0],
            $yesNo('is_active', 'Activo', true),
            ['key' => 'items', 'label' => 'Elementos', 'type' => 'lines', 'section' => 'Elementos',
             'help' => 'El orden de la lista es el orden del menú. Quitar un renglón borra el elemento.',
             'fields' => [
                 ['key' => 'id', 'label' => 'Id', 'type' => 'integer', 'hidden' => true],
                 ['key' => 'title', 'label' => 'Texto', 'type' => 'text', 'required' => true, 'max' => 120],
                 ['key' => 'link_type', 'label' => 'Destino', 'type' => 'select', 'required' => true, 'default' => 'category',
                  'options' => [
                      ['value' => 'category', 'label' => 'Categoría'], ['value' => 'collection', 'label' => 'Colección'],
                      ['value' => 'brand', 'label' => 'Marca'], ['value' => 'product', 'label' => 'Producto'],
                      ['value' => 'service_page', 'label' => 'Página de servicio'], ['value' => 'static_page', 'label' => 'Página legal'],
                      ['value' => 'custom_url', 'label' => 'URL personalizada'],
                  ]],
                 ['key' => 'category_id', 'label' => 'Categoría', 'type' => 'relation', 'source' => $categorySource,
                  'visible_when' => ['link_type' => ['category']]],
                 ['key' => 'collection_id', 'label' => 'Colección', 'type' => 'relation', 'source' => $collectionSource,
                  'visible_when' => ['link_type' => ['collection']]],
                 ['key' => 'brand_id', 'label' => 'Marca', 'type' => 'relation', 'source' => $brandSource,
                  'visible_when' => ['link_type' => ['brand']]],
                 ['key' => 'product_id', 'label' => 'Producto', 'type' => 'relation', 'source' => $productSource,
                  'visible_when' => ['link_type' => ['product']]],
                 ['key' => 'service_page_id', 'label' => 'Página de servicio', 'type' => 'relation', 'source' => $servicePageSource,
                  'visible_when' => ['link_type' => ['service_page']]],
                 ['key' => 'static_page_route', 'label' => 'Página legal', 'type' => 'select',
                  'options' => [
                      ['value' => 'privacy-notice', 'label' => 'Aviso de Privacidad'],
                      ['value' => 'terms-of-service', 'label' => 'Términos y Condiciones'],
                      ['value' => 'return-policy', 'label' => 'Política de Devoluciones'],
                  ],
                  'visible_when' => ['link_type' => ['static_page']]],
                 ['key' => 'url', 'label' => 'URL', 'type' => 'text', 'max' => 255, 'visible_when' => ['link_type' => ['custom_url']]],
                 ['key' => 'target', 'label' => 'Abrir en', 'type' => 'select', 'default' => '_self',
                  'options' => [['value' => '_self', 'label' => 'La misma pestaña'], ['value' => '_blank', 'label' => 'Pestaña nueva']]],
                 ['key' => 'parent_id', 'label' => 'Submenú de (id del elemento padre)', 'type' => 'integer',
                  'help' => 'Solo un elemento ya guardado y de primer nivel de este menú.'],
                 ['key' => 'is_active', 'label' => 'Activo', 'type' => 'bool', 'default' => true],
             ]],
        ],
        'create' => $online,
        'update' => $online,
        'delete' => $online + ['confirm' => '¿Eliminar este menú y todos sus elementos?'],
    ],

    // ── Colecciones (información general, tipo y reglas, productos manuales) ─
    'collections' => [
        'adapter'     => CollectionAdapter::class,
        'online_only' => true,
        'fields' => [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 150],
            ['key' => 'slug', 'label' => 'Slug', 'type' => 'text', 'max' => 180, 'help' => 'Vacío = del nombre.'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            $yesNo('is_active', 'Activa', true),
            $yesNo('show_products', 'Mostrar productos', true),
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'integer', 'min' => 0, 'default' => 0],
            ['key' => 'seo_title', 'label' => 'Título SEO', 'type' => 'text', 'max' => 160, 'section' => 'SEO'],
            ['key' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'longtext', 'max' => 500, 'section' => 'SEO'],
            $faqField,

            ['key' => 'type', 'label' => 'Tipo', 'type' => 'select', 'required' => true, 'default' => 'manual', 'section' => 'Tipo y reglas',
             'options' => [['value' => 'manual', 'label' => 'Manual'], ['value' => 'automatic', 'label' => 'Automática']]],
            ['key' => 'match_type', 'label' => 'Coincidencia', 'type' => 'select', 'default' => 'all', 'section' => 'Tipo y reglas',
             'options' => [['value' => 'all', 'label' => 'Todas las reglas'], ['value' => 'any', 'label' => 'Cualquier regla']],
             'visible_when' => ['type' => ['automatic']]],
            ['key' => 'rules', 'label' => 'Reglas', 'type' => 'lines', 'section' => 'Tipo y reglas',
             'visible_when' => ['type' => ['automatic']],
             'help' => 'Sin reglas válidas una colección automática muestra todo el catálogo.',
             'fields' => [
                 ['key' => 'field', 'label' => 'Campo', 'type' => 'select', 'required' => true,
                  'options' => [
                      ['value' => 'tag', 'label' => 'Etiqueta'], ['value' => 'category_id', 'label' => 'Categoría'],
                      ['value' => 'brand_id', 'label' => 'Marca'], ['value' => 'price', 'label' => 'Precio'],
                  ]],
                 ['key' => 'operator', 'label' => 'Operador', 'type' => 'select', 'default' => 'equals',
                  'options' => [
                      ['value' => 'equals', 'label' => 'Igual a'], ['value' => 'greater_than', 'label' => 'Mayor que'],
                      ['value' => 'less_than', 'label' => 'Menor que'],
                  ],
                  'visible_when' => ['field' => ['price']]],
                 ['key' => 'value', 'label' => 'Valor', 'type' => 'text', 'max' => 255, 'visible_when' => ['field' => ['tag', 'price']]],
                 ['key' => 'category_id', 'label' => 'Categoría', 'type' => 'relation', 'source' => $categorySource,
                  'visible_when' => ['field' => ['category_id']]],
                 ['key' => 'brand_id', 'label' => 'Marca', 'type' => 'relation', 'source' => $brandSource,
                  'visible_when' => ['field' => ['brand_id']]],
             ]],
            ['key' => 'manual_product_ids', 'label' => 'Productos (selección manual)', 'type' => 'relation', 'multiple' => true,
             'section' => 'Productos', 'source' => $productSource, 'visible_when' => ['type' => ['manual']],
             'help' => 'El orden de la lista es el orden en la colección.'],
        ],
        'create' => $online,
        'update' => $online,
        'delete' => $online + ['confirm' => '¿Eliminar esta colección? Se borran también sus bloques.'],
    ],

    // ── Páginas de servicio (información general + galería) ─────────────────
    'service-pages' => [
        'adapter'     => ServicePageAdapter::class,
        'online_only' => true,
        'fields' => [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 180],
            ['key' => 'slug', 'label' => 'Slug', 'type' => 'text', 'max' => 255, 'help' => 'Vacío = del nombre.'],
            ['key' => 'page_type', 'label' => 'Tipo', 'type' => 'select', 'required' => true, 'default' => 'service',
             'options' => [['value' => 'hub', 'label' => 'Hub'], ['value' => 'category', 'label' => 'Categoría'], ['value' => 'service', 'label' => 'Servicio']]],
            ['key' => 'parent_id', 'label' => 'Categoría padre', 'type' => 'relation',
             'source' => $servicePageSource + ['where' => [['page_type', '=', 'category']]],
             'visible_when' => ['page_type' => ['service']]],
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'integer', 'min' => 0, 'default' => 0],
            ['key' => 'short_description', 'label' => 'Descripción corta', 'type' => 'longtext'],
            ['key' => 'price', 'label' => 'Precio', 'type' => 'money', 'min' => 0, 'section' => 'Precio'],
            ['key' => 'currency', 'label' => 'Moneda', 'type' => 'text', 'max' => 10, 'default' => 'MXN', 'section' => 'Precio'],
            $yesNo('show_price', 'Mostrar precio', true, ['section' => 'Precio']),
            $yesNo('is_active', 'Activa (publicada)', false),
            ['key' => 'seo_title', 'label' => 'Título SEO', 'type' => 'text', 'max' => 160, 'section' => 'SEO'],
            ['key' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'longtext', 'max' => 500, 'section' => 'SEO'],
            $faqField,
        ],
        'create' => $online,
        'update' => $online,
        'delete' => $online + ['confirm' => '¿Eliminar esta página de servicio? Sus subpáginas quedan sin padre.'],
        'actions' => [
            'add_image' => [
                'label' => 'Agregar foto', 'icon' => 'add_a_photo', 'permission' => 'create', 'offline' => 'online',
                'fields' => [
                    ['key' => 'photo', 'label' => 'Foto', 'type' => 'photo', 'required' => true, 'help' => 'Máximo 8 MB.'],
                    ['key' => 'alt_text', 'label' => 'Texto alternativo', 'type' => 'text', 'max' => 255],
                ],
            ],
            'remove_image' => [
                'label' => 'Quitar foto', 'icon' => 'hide_image', 'permission' => 'delete', 'offline' => 'online', 'danger' => true,
                'confirm' => '¿Quitar esta foto de la galería de la página?',
                'fields' => [
                    ['key' => 'image_id', 'label' => 'Foto', 'type' => 'integer', 'required' => true,
                     'help' => 'Id de la foto (values.images[].id).'],
                ],
            ],
        ],
    ],

    // ── Galería ─────────────────────────────────────────────────────────────
    'gallery' => [
        'adapter'     => GalleryAdapter::class,
        'online_only' => true,
        'fields' => [
            ['key' => 'files', 'label' => 'Fotos', 'type' => 'photos', 'required' => true,
             'help' => 'JPG, PNG, GIF, BMP o WEBP de máximo 8 MB.'],
        ],
        'create' => $online,
        'delete' => $online + ['confirm' => '¿Eliminar esta imagen? Solo se puede si no se usa en el catálogo ni en el sitio.'],
    ],

    // ── Inicio — secciones (activar/desactivar y orden) ─────────────────────
    'home-sections' => [
        'adapter'     => HomeSectionAdapter::class,
        'online_only' => true,
        'fields'      => [],
        'actions' => [
            'activate' => ['label' => 'Activar', 'icon' => 'visibility', 'permission' => 'edit', 'offline' => 'online',
                           'visible_when' => ['is_active' => [false, 0]]],
            'deactivate' => ['label' => 'Desactivar', 'icon' => 'visibility_off', 'permission' => 'edit', 'offline' => 'online',
                             'confirm' => 'La sección dejará de mostrarse en el sitio.',
                             'visible_when' => ['is_active' => [true, 1]]],
            'move_up' => ['label' => 'Subir', 'icon' => 'arrow_upward', 'permission' => 'edit', 'offline' => 'online'],
            'move_down' => ['label' => 'Bajar', 'icon' => 'arrow_downward', 'permission' => 'edit', 'offline' => 'online'],
        ],
    ],

    // ── Métodos de pago (edición con confirmación; sin alta ni borrado) ─────
    'payment-methods' => [
        'adapter'     => PaymentMethodAdapter::class,
        'online_only' => true,
        'fields' => [
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'select', 'required' => true,
             'options' => [
                 ['value' => 'transferencia', 'label' => 'Transferencia bancaria'], ['value' => 'pasarela', 'label' => 'Pasarela de pago'],
                 ['value' => 'referencia', 'label' => 'Pago por referencia'], ['value' => 'credito', 'label' => 'Crédito empresarial'],
                 ['value' => 'digital', 'label' => 'Billetera digital'], ['value' => 'otro', 'label' => 'Otro'],
             ]],
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 100],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'text', 'max' => 140],
            ['key' => 'channels', 'label' => 'Canales', 'type' => 'multiselect',
             'options' => [['value' => 'online', 'label' => 'Tienda en línea'], ['value' => 'cotizaciones', 'label' => 'Cotizaciones'],
                           ['value' => 'mostrador', 'label' => 'Mostrador']]],
            ['key' => 'min_amount', 'label' => 'Monto mínimo', 'type' => 'money', 'min' => 0],
            ['key' => 'max_amount', 'label' => 'Monto máximo', 'type' => 'money', 'min' => 0],
            $yesNo('allows_invoicing', 'Permite facturar', false),
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'integer', 'min' => 0],

            ['key' => 'bank_name', 'label' => 'Banco', 'type' => 'text', 'max' => 100, 'section' => 'Datos bancarios',
             'visible_when' => ['type' => ['transferencia']]],
            ['key' => 'clabe', 'label' => 'CLABE', 'type' => 'text', 'max' => 18, 'section' => 'Datos bancarios',
             'visible_when' => ['type' => ['transferencia']], 'help' => 'Banco + CLABE o al menos el número de cuenta.'],
            ['key' => 'account_number', 'label' => 'Número de cuenta', 'type' => 'text', 'max' => 30, 'section' => 'Datos bancarios',
             'visible_when' => ['type' => ['transferencia']]],
            ['key' => 'beneficiary_name', 'label' => 'Beneficiario', 'type' => 'text', 'max' => 150, 'section' => 'Datos bancarios',
             'visible_when' => ['type' => ['transferencia']]],
            ['key' => 'detail_moneda', 'label' => 'Moneda de la cuenta', 'type' => 'select', 'section' => 'Datos bancarios',
             'options' => [['value' => 'MXN', 'label' => 'MXN'], ['value' => 'USD', 'label' => 'USD'], ['value' => 'EUR', 'label' => 'EUR']],
             'visible_when' => ['type' => ['transferencia']]],
            ['key' => 'detail_swift_aba', 'label' => 'SWIFT / ABA', 'type' => 'text', 'max' => 34, 'section' => 'Datos bancarios',
             'visible_when' => ['type' => ['transferencia']]],

            ['key' => 'detail_processor', 'label' => 'Procesador', 'type' => 'select', 'section' => 'Pasarela',
             'options' => [
                 ['value' => 'stripe', 'label' => 'Stripe'], ['value' => 'conekta', 'label' => 'Conekta'],
                 ['value' => 'mercadopago', 'label' => 'Mercado Pago'], ['value' => 'openpay', 'label' => 'Openpay'],
                 ['value' => 'paypal', 'label' => 'PayPal'], ['value' => 'clip', 'label' => 'Clip'],
             ],
             'visible_when' => ['type' => ['pasarela', 'digital']],
             'help' => 'Mercado Pago es la pasarela real del checkout de la tienda.'],
            ['key' => 'detail_comision_percent', 'label' => 'Comisión (%)', 'type' => 'percent', 'min' => 0, 'section' => 'Pasarela',
             'visible_when' => ['type' => ['pasarela', 'digital']]],
            ['key' => 'detail_comision_fija', 'label' => 'Comisión fija', 'type' => 'money', 'min' => 0, 'section' => 'Pasarela',
             'visible_when' => ['type' => ['pasarela', 'digital']]],
            ['key' => 'detail_msi', 'label' => 'Meses sin intereses', 'type' => 'multiselect', 'section' => 'Pasarela',
             'options' => [['value' => '3', 'label' => '3'], ['value' => '6', 'label' => '6'], ['value' => '9', 'label' => '9'],
                           ['value' => '12', 'label' => '12'], ['value' => '18', 'label' => '18']],
             'visible_when' => ['type' => ['pasarela', 'digital']]],
            ['key' => 'detail_captura_manual', 'label' => 'Captura manual', 'type' => 'bool', 'section' => 'Pasarela',
             'visible_when' => ['type' => ['pasarela', 'digital']]],

            ['key' => 'detail_convenio', 'label' => 'Convenio', 'type' => 'text', 'max' => 150, 'section' => 'Referencia',
             'visible_when' => ['type' => ['referencia']]],
            ['key' => 'detail_vigencia', 'label' => 'Vigencia', 'type' => 'select', 'section' => 'Referencia',
             'options' => [['value' => '24h', 'label' => '24 horas'], ['value' => '48h', 'label' => '48 horas'],
                           ['value' => '72h', 'label' => '72 horas'], ['value' => '7dias', 'label' => '7 días']],
             'visible_when' => ['type' => ['referencia']]],
            ['key' => 'detail_instrucciones', 'label' => 'Instrucciones', 'type' => 'longtext', 'max' => 500, 'section' => 'Referencia',
             'visible_when' => ['type' => ['referencia']]],

            ['key' => 'detail_plazo_credito', 'label' => 'Plazo (días)', 'type' => 'select', 'section' => 'Crédito',
             'options' => [['value' => '15', 'label' => '15'], ['value' => '30', 'label' => '30'], ['value' => '45', 'label' => '45'], ['value' => '60', 'label' => '60']],
             'visible_when' => ['type' => ['credito']]],
            ['key' => 'detail_linea_credito', 'label' => 'Línea de crédito', 'type' => 'money', 'min' => 0, 'section' => 'Crédito',
             'visible_when' => ['type' => ['credito']]],
            ['key' => 'detail_requiere_aprobacion', 'label' => 'Requiere aprobación', 'type' => 'bool', 'section' => 'Crédito',
             'visible_when' => ['type' => ['credito']]],
        ],
        'update' => $online + ['confirm' => 'Los cambios se verán de inmediato en la tienda y en las cotizaciones. ¿Guardar?'],
        'actions' => [
            'activate' => ['label' => 'Activar', 'icon' => 'toggle_on', 'permission' => 'edit', 'offline' => 'online',
                           'confirm' => 'El método se ofrecerá a los clientes en los canales elegidos.',
                           'visible_when' => ['is_active' => [false, 0]]],
            'deactivate' => ['label' => 'Desactivar', 'icon' => 'toggle_off', 'permission' => 'edit', 'offline' => 'online', 'danger' => true,
                             'confirm' => 'Los clientes dejarán de ver este método. Si es Mercado Pago, la tienda se queda sin pago con tarjeta. ¿Desactivar?',
                             'visible_when' => ['is_active' => [true, 1]]],
        ],
    ],

    // ── Conversiones a Google ───────────────────────────────────────────────
    'google-conversions' => [
        'adapter'     => GoogleConversionAdapter::class,
        'online_only' => true,
        'fields'      => [],
        'actions' => [
            'retry' => [
                'label' => 'Reintentar subida', 'icon' => 'replay', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Se reinician los intentos y se vuelve a enviar a Google Ads. ¿Reintentar?',
                'visible_when' => ['status' => ['pendiente', 'fallida']],
            ],
        ],
    ],

    // ── WhatsApp (sobre la cuenta de la conversación) ───────────────────────
    'whatsapp' => [
        'adapter'     => WhatsappAdapter::class,
        'online_only' => true,
        'fields'      => [],
        'actions' => [
            'reconnect' => [
                'label' => 'Reconectar WhatsApp', 'icon' => 'sync', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Se reinicia la sesión de WhatsApp QR de esta cuenta. Si pide vincular, hazlo desde el panel web en una computadora. ¿Continuar?',
                'visible_when' => ['connection_type' => ['baileys_qr']],
            ],
            'test_connection' => [
                'label' => 'Probar conexión', 'icon' => 'network_check', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Se consultará el estado de la cuenta con WhatsApp. ¿Continuar?',
            ],
        ],
    ],
];
