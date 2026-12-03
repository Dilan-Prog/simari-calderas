<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Delivery;
use App\Models\GalleryImage;
use App\Models\HomeSection;
use App\Models\Menu;
use App\Models\PaymentMethod;
use App\Models\Products;
use App\Models\ServicePage;
use App\Models\Shipment;
use App\Models\ShippingRule;
use App\Models\StoreOrder;

/*
| Módulos de consulta de la app móvil — grupo «Tienda y sitio web» (catálogo,
| contenido del sitio público, pedidos de la tienda en línea y envíos).
| Formato: ver App\Services\Mobile\ModuleCatalog.
| Verificar con: php artisan mobile:modules-check
*/

// Etiquetas compartidas (copiadas del panel).
$activeLabels = [1 => 'Activo', 0 => 'Inactivo'];

// App\Support\StoreOrderStatus + App\Support\ShipmentStatus (las claves no chocan).
$orderLabels = [
    'pendiente_pago' => 'Pendiente de pago',
    'pagado'         => 'Pagado',
    'en_preparacion' => 'En preparación',
    'enviado'        => 'Enviado',
    'entregado'      => 'Entregado',
    'pago_parcial'   => 'Pago parcial',
    'cancelado'      => 'Cancelado',
    'reembolsado'    => 'Reembolsado',
    'preparando'     => 'Preparando',
    'en_transito'    => 'En tránsito',
    'incidencia'     => 'Incidencia',
];

$shipmentLabels = [
    'preparando'  => 'Preparando',
    'enviado'     => 'Enviado',
    'en_transito' => 'En tránsito',
    'entregado'   => 'Entregado',
    'incidencia'  => 'Incidencia',
];

$group = 'Tienda y sitio web';

return [
    // ── Catálogo ────────────────────────────────────────────────────────────
    'products' => [
        'model'  => Products::class,
        'group'  => $group,
        'icon'   => 'inventory_2',
        'with'   => ['brand', 'category'],
        'order'  => ['name', 'asc'],
        'search' => ['name', 'sku', 'model', 'supplier_sku', 'brand.name', 'category.name'],
        'list'   => ['title' => 'name', 'subtitle' => 'sku', 'status' => 'availability', 'amount' => 'price'],
        // Products::getAvailabilityLabelAttribute
        'status_labels' => ['available' => 'Disponible', 'on_order' => 'Sobre pedido'],
        'fields' => [
            ['key' => 'cover_image_url', 'label' => 'Imagen', 'type' => 'image'],
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'model', 'label' => 'Modelo'],
            ['key' => 'supplier_sku', 'label' => 'SKU del proveedor'],
            ['key' => 'brand.name', 'label' => 'Marca'],
            ['key' => 'category.name', 'label' => 'Categoría'],
            ['key' => 'availability_label', 'label' => 'Disponibilidad'],
            ['key' => 'price', 'label' => 'Precio', 'type' => 'money'],
            ['key' => 'compare_price', 'label' => 'Precio de comparación', 'type' => 'money'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'price_includes_tax', 'label' => 'Precio incluye IVA', 'type' => 'bool'],
            ['key' => 'cost', 'label' => 'Costo', 'type' => 'money'],
            ['key' => 'shipping_cost', 'label' => 'Costo de envío', 'type' => 'money'],
            ['key' => 'free_shipping_threshold', 'label' => 'Envío gratis desde', 'type' => 'money'],
            ['key' => 'stock', 'label' => 'Existencia', 'type' => 'number'],
            ['key' => 'stock_unit', 'label' => 'Unidad'],
            ['key' => 'reorder_point', 'label' => 'Punto de reorden', 'type' => 'number'],
            ['key' => 'lead_time_text', 'label' => 'Tiempo de entrega'],
            ['key' => 'warranty_text', 'label' => 'Garantía'],
            ['key' => 'weight', 'label' => 'Peso (kg)', 'type' => 'number'],
            ['key' => 'length', 'label' => 'Largo', 'type' => 'number'],
            ['key' => 'width', 'label' => 'Ancho', 'type' => 'number'],
            ['key' => 'height', 'label' => 'Alto', 'type' => 'number'],
            ['key' => 'is_active', 'label' => 'Activo', 'type' => 'bool'],
            ['key' => 'publish_on_website', 'label' => 'Publicado en el sitio', 'type' => 'bool'],
            ['key' => 'is_featured', 'label' => 'Destacado', 'type' => 'bool'],
            ['key' => 'is_new', 'label' => 'Nuevo', 'type' => 'bool'],
            ['key' => 'is_recommended', 'label' => 'Recomendado', 'type' => 'bool'],
            ['key' => 'accepts_msi', 'label' => 'Acepta MSI', 'type' => 'bool'],
            ['key' => 'show_in_merchant_center', 'label' => 'En Google Merchant Center', 'type' => 'bool'],
            ['key' => 'tags', 'label' => 'Etiquetas'],
            ['key' => 'short_description', 'label' => 'Descripción corta', 'type' => 'longtext'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'date'],
            ['key' => 'updated_at', 'label' => 'Última modificación', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'suppliers', 'label' => 'Proveedores', 'title' => 'company_name', 'subtitle' => 'contact_name', 'limit' => 20],
        ],
    ],

    'categories' => [
        'model'  => Category::class,
        'group'  => $group,
        'icon'   => 'category',
        'with'   => ['parent'],
        'order'  => ['name', 'asc'],
        'search' => ['name', 'slug', 'parent.name'],
        'list'   => ['title' => 'name', 'subtitle' => 'parent.name', 'status' => 'is_active'],
        'status_labels' => $activeLabels,
        'fields' => [
            ['key' => 'image_url', 'label' => 'Imagen', 'type' => 'image'],
            ['key' => 'parent.name', 'label' => 'Categoría padre'],
            ['key' => 'slug', 'label' => 'Slug'],
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'bool'],
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'number'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            ['key' => 'seo_title', 'label' => 'Título SEO'],
            ['key' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'date'],
        ],
        'children' => [
            ['relation' => 'children', 'label' => 'Subcategorías', 'title' => 'name', 'subtitle' => 'slug', 'limit' => 50],
            ['relation' => 'products', 'label' => 'Productos', 'title' => 'name', 'subtitle' => 'sku', 'amount' => 'price', 'limit' => 50],
        ],
    ],

    'brands' => [
        'model'  => Brand::class,
        'group'  => $group,
        'icon'   => 'sell',
        'order'  => ['name', 'asc'],
        'search' => ['name', 'slug'],
        'list'   => ['title' => 'name', 'subtitle' => 'slug', 'status' => 'is_active'],
        'status_labels' => $activeLabels,
        'fields' => [
            ['key' => 'logo_url', 'label' => 'Logo', 'type' => 'image'],
            ['key' => 'slug', 'label' => 'Slug'],
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'bool'],
            ['key' => 'show_on_site', 'label' => 'Visible en el sitio', 'type' => 'bool'],
            ['key' => 'redirect_url', 'label' => 'URL de redirección', 'type' => 'url'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            ['key' => 'seo_title', 'label' => 'Título SEO'],
            ['key' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'date'],
        ],
        'children' => [
            ['relation' => 'products', 'label' => 'Productos', 'title' => 'name', 'subtitle' => 'sku', 'amount' => 'price', 'limit' => 50],
        ],
    ],

    'collections' => [
        'model'  => Collection::class,
        'group'  => $group,
        'icon'   => 'collections_bookmark',
        'order'  => ['sort_order', 'asc'],
        'search' => ['name', 'slug', 'description'],
        'list'   => ['title' => 'name', 'subtitle' => 'slug', 'status' => 'type'],
        // admin/collections/index.blade.php
        'status_labels' => ['manual' => 'Manual', 'automatic' => 'Automática'],
        'fields' => [
            ['key' => 'image_url', 'label' => 'Imagen', 'type' => 'image'],
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'status'],
            ['key' => 'match_type', 'label' => 'Coincidencia de reglas (all = todas, any = cualquiera)'],
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'bool'],
            ['key' => 'show_products', 'label' => 'Muestra productos', 'type' => 'bool'],
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'number'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            ['key' => 'seo_title', 'label' => 'Título SEO'],
            ['key' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'date'],
        ],
        'children' => [
            ['relation' => 'rules', 'label' => 'Reglas', 'title' => 'field', 'subtitle' => 'value', 'limit' => 50],
            ['relation' => 'manualProducts', 'label' => 'Productos (manuales)', 'title' => 'name', 'subtitle' => 'sku', 'amount' => 'price', 'limit' => 50],
        ],
    ],

    // ── Contenido del sitio ─────────────────────────────────────────────────
    'gallery' => [
        'model'  => GalleryImage::class,
        'group'  => $group,
        'icon'   => 'photo_library',
        'with'   => ['uploader'],
        'order'  => ['created_at', 'desc'],
        'search' => ['original_name', 'path'],
        'list'   => ['title' => 'original_name', 'subtitle' => 'uploader.full_name', 'date' => 'created_at'],
        'fields' => [
            ['key' => 'url', 'label' => 'Imagen', 'type' => 'image'],
            ['key' => 'url', 'label' => 'URL pública', 'type' => 'url'],
            ['key' => 'original_name', 'label' => 'Nombre original'],
            ['key' => 'uploader.full_name', 'label' => 'Subida por'],
            ['key' => 'created_at', 'label' => 'Fecha de subida', 'type' => 'datetime'],
        ],
    ],

    'home-sections' => [
        'model'  => HomeSection::class,
        'group'  => $group,
        'icon'   => 'view_quilt',
        'order'  => ['sort_order', 'asc'],
        'search' => ['title', 'name', 'type', 'page'],
        'list'   => ['title' => 'title', 'subtitle' => 'name', 'status' => 'type'],
        // admin/home-sections/index.blade.php ($typeLabels)
        'status_labels' => [
            'hero_slider'             => 'Slider Principal',
            'banner'                  => 'Banner',
            'dual_banner'             => 'Banner Doble',
            'product_carousel'        => 'Carrusel de Productos',
            'product_carousel_banner' => 'Carrusel con Banner',
            'card_carousel'           => 'Carrusel de Fichas',
            'category_grid'           => 'Grid de Categorías',
            'brand_carousel'          => 'Carrusel de Marcas',
            'html_block'              => 'Bloque HTML',
            'faq'                     => 'Preguntas Frecuentes',
        ],
        'fields' => [
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'status'],
            ['key' => 'name', 'label' => 'Nombre interno'],
            ['key' => 'page', 'label' => 'Página (home, product, product_template, collection)'],
            ['key' => 'zone', 'label' => 'Zona (stack = pila, sidebar = barra lateral)'],
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'bool'],
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'number'],
            ['key' => 'updated_at', 'label' => 'Última modificación', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'slides', 'label' => 'Slides', 'title' => 'title', 'subtitle' => 'description', 'limit' => 30],
        ],
    ],

    'service-pages' => [
        'model'  => ServicePage::class,
        'group'  => $group,
        'icon'   => 'design_services',
        'with'   => ['parent'],
        'order'  => ['sort_order', 'asc'],
        'search' => ['name', 'slug', 'short_description'],
        'list'   => ['title' => 'name', 'subtitle' => 'parent.name', 'status' => 'page_type', 'amount' => 'price'],
        // admin/service-pages/index.blade.php
        'status_labels' => ['hub' => 'Hub', 'category' => 'Categoría', 'service' => 'Servicio'],
        'fields' => [
            ['key' => 'cover_image_url', 'label' => 'Imagen', 'type' => 'image'],
            ['key' => 'page_type', 'label' => 'Tipo', 'type' => 'status'],
            ['key' => 'parent.name', 'label' => 'Página padre'],
            ['key' => 'slug', 'label' => 'Slug'],
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'bool'],
            ['key' => 'price', 'label' => 'Precio', 'type' => 'money'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'show_price', 'label' => 'Muestra precio', 'type' => 'bool'],
            ['key' => 'rating_average_displayed', 'label' => 'Calificación promedio', 'type' => 'number'],
            ['key' => 'rating_total_rated', 'label' => 'Total de calificaciones', 'type' => 'number'],
            ['key' => 'rating_recommend_percent', 'label' => '% que recomienda', 'type' => 'number'],
            ['key' => 'short_description', 'label' => 'Descripción corta', 'type' => 'longtext'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            ['key' => 'seo_title', 'label' => 'Título SEO'],
            ['key' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'longtext'],
            ['key' => 'updated_at', 'label' => 'Última modificación', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'children', 'label' => 'Subpáginas', 'title' => 'name', 'subtitle' => 'page_type',
             'status_labels' => ['hub' => 'Hub', 'category' => 'Categoría', 'service' => 'Servicio'], 'limit' => 50],
            ['relation' => 'reviews', 'label' => 'Reseñas', 'title' => 'customer_name', 'subtitle' => 'comment', 'amount' => 'rating', 'limit' => 20],
        ],
    ],

    'menu' => [
        'model'  => Menu::class,
        'group'  => $group,
        'icon'   => 'menu',
        'order'  => ['sort_order', 'asc'],
        'search' => ['name', 'location'],
        'list'   => ['title' => 'name', 'status' => 'location'],
        // admin/menus/index.blade.php
        'status_labels' => [
            'header-main'      => 'Encabezado — Principal',
            'header-servicios' => 'Encabezado — Servicios',
            'footer'           => 'Pie de página',
        ],
        'fields' => [
            ['key' => 'location', 'label' => 'Ubicación', 'type' => 'status'],
            ['key' => 'is_active', 'label' => 'Activo', 'type' => 'bool'],
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'number'],
            ['key' => 'updated_at', 'label' => 'Última modificación', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'items', 'label' => 'Elementos', 'title' => 'title', 'subtitle' => 'resolved_url', 'limit' => 100],
        ],
    ],

    // ── Tienda en línea ─────────────────────────────────────────────────────
    'orders' => [
        'model'  => StoreOrder::class,
        'group'  => $group,
        'icon'   => 'shopping_bag',
        'with'   => ['paymentMethod', 'customer', 'shipment.carrier'],
        'order'  => ['created_at', 'desc'],
        'search' => ['order_number', 'contact_name', 'contact_email', 'contact_phone', 'razon_social', 'rfc', 'customer.company'],
        'list'   => ['title' => 'order_number', 'subtitle' => 'contact_name', 'status' => 'status',
                     'amount' => 'total', 'date' => 'created_at'],
        'status_labels' => $orderLabels,
        'fields' => [
            ['key' => 'contact_name', 'label' => 'Cliente'],
            ['key' => 'contact_email', 'label' => 'Correo', 'type' => 'email'],
            ['key' => 'contact_phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'customer.company', 'label' => 'Empresa'],
            ['key' => 'paymentMethod.name', 'label' => 'Método de pago'],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money'],
            ['key' => 'shipping_total', 'label' => 'Envío', 'type' => 'money'],
            ['key' => 'shipping_pending_quote', 'label' => 'Envío por cotizar', 'type' => 'bool'],
            ['key' => 'discount_total', 'label' => 'Descuento', 'type' => 'money'],
            ['key' => 'tax_total', 'label' => 'IVA', 'type' => 'money'],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'shipping_address_line1', 'label' => 'Dirección de envío'],
            ['key' => 'shipping_address_line2', 'label' => 'Dirección (línea 2)'],
            ['key' => 'shipping_reference', 'label' => 'Referencias'],
            ['key' => 'shipping_city', 'label' => 'Ciudad'],
            ['key' => 'shipping_state', 'label' => 'Estado'],
            ['key' => 'shipping_postal_code', 'label' => 'Código postal'],
            ['key' => 'shipping_country', 'label' => 'País'],
            ['key' => 'shipment.status', 'label' => 'Estatus del envío', 'type' => 'status'],
            ['key' => 'shipment.carrier.name', 'label' => 'Paquetería'],
            ['key' => 'shipment.guia', 'label' => 'Guía'],
            ['key' => 'requires_invoice', 'label' => 'Requiere factura', 'type' => 'bool'],
            ['key' => 'razon_social', 'label' => 'Razón social'],
            ['key' => 'rfc', 'label' => 'RFC'],
            ['key' => 'regimen_fiscal', 'label' => 'Régimen fiscal'],
            ['key' => 'uso_cfdi', 'label' => 'Uso de CFDI'],
            ['key' => 'cp_fiscal', 'label' => 'CP fiscal'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'terms_accepted_at', 'label' => 'Términos aceptados', 'type' => 'datetime'],
            ['key' => 'created_at', 'label' => 'Fecha del pedido', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'items', 'label' => 'Artículos', 'title' => 'product_name', 'subtitle' => 'product_sku', 'amount' => 'line_total'],
            ['relation' => 'statusLogs', 'label' => 'Historial de estatus', 'title' => 'created_at', 'subtitle' => 'to_status',
             'status_labels' => $orderLabels, 'limit' => 30],
        ],
    ],

    'shipments' => [
        'model'  => Shipment::class,
        'group'  => $group,
        'icon'   => 'local_shipping',
        'with'   => ['carrier', 'storeOrder', 'customer', 'createdBy', 'authorizedBy'],
        'order'  => ['created_at', 'desc'],
        'search' => ['order_number_ref', 'guia', 'recipient_name', 'recipient_company', 'recipient_email', 'carrier.name', 'storeOrder.order_number'],
        'list'   => ['title' => 'guia', 'subtitle' => 'carrier.name', 'status' => 'status',
                     'amount' => 'costo', 'date' => 'created_at'],
        'status_labels' => $shipmentLabels,
        'fields' => [
            ['key' => 'carrier.name', 'label' => 'Paquetería'],
            ['key' => 'guia', 'label' => 'Guía'],
            ['key' => 'storeOrder.order_number', 'label' => 'Pedido de la tienda'],
            ['key' => 'order_number_ref', 'label' => 'Documento de referencia'],
            ['key' => 'recipient_name', 'label' => 'Destinatario'],
            ['key' => 'recipient_company', 'label' => 'Empresa'],
            ['key' => 'recipient_phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'recipient_email', 'label' => 'Correo', 'type' => 'email'],
            ['key' => 'customer.company', 'label' => 'Cliente'],
            ['key' => 'origin_address', 'label' => 'Origen', 'type' => 'longtext'],
            ['key' => 'delivery_address', 'label' => 'Dirección de entrega', 'type' => 'longtext'],
            ['key' => 'fecha_envio', 'label' => 'Fecha de envío', 'type' => 'date'],
            ['key' => 'eta', 'label' => 'Entrega estimada', 'type' => 'date'],
            ['key' => 'shipped_at', 'label' => 'Enviado el', 'type' => 'datetime'],
            ['key' => 'bultos', 'label' => 'Bultos', 'type' => 'number'],
            ['key' => 'peso', 'label' => 'Peso (kg)', 'type' => 'number'],
            ['key' => 'costo', 'label' => 'Costo', 'type' => 'money'],
            ['key' => 'motivo', 'label' => 'Motivo'],
            ['key' => 'incidencia_note', 'label' => 'Nota de incidencia', 'type' => 'longtext'],
            ['key' => 'createdBy.full_name', 'label' => 'Registró'],
            ['key' => 'authorizedBy.full_name', 'label' => 'Autorizó'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'statusLogs', 'label' => 'Historial de estatus', 'title' => 'created_at', 'subtitle' => 'to_status',
             'status_labels' => $shipmentLabels, 'limit' => 30],
        ],
    ],

    'carriers' => [
        'model'  => Delivery::class,
        'group'  => $group,
        'icon'   => 'local_post_office',
        'order'  => ['name', 'asc'],
        'search' => ['name', 'code', 'meta_line', 'phone'],
        'list'   => ['title' => 'name', 'subtitle' => 'meta_line', 'status' => 'is_active'],
        'status_labels' => $activeLabels,
        'fields' => [
            ['key' => 'code', 'label' => 'Código'],
            ['key' => 'initials', 'label' => 'Iniciales'],
            ['key' => 'meta_line', 'label' => 'Descripción'],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'website', 'label' => 'Sitio web', 'type' => 'url'],
            ['key' => 'tracking_url_template', 'label' => 'URL de rastreo', 'type' => 'url'],
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'bool'],
        ],
    ],

    // Solo nombre, tipo y si está activo: nunca datos bancarios ni credenciales.
    'payment-methods' => [
        'model'  => PaymentMethod::class,
        'group'  => $group,
        'icon'   => 'payments',
        'order'  => ['sort_order', 'asc'],
        'search' => ['name'],
        'list'   => ['title' => 'name', 'status' => 'type'],
        // admin/payment-methods/index.blade.php
        'status_labels' => [
            'transferencia' => 'Transferencia bancaria',
            'pasarela'      => 'Pasarela de pago',
            'referencia'    => 'Pago por referencia',
            'credito'       => 'Crédito empresarial',
            'digital'       => 'Billetera digital',
            'otro'          => 'Otro',
        ],
        'fields' => [
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'status'],
            ['key' => 'is_active', 'label' => 'Activo', 'type' => 'bool'],
        ],
    ],

    'shipping-rules' => [
        'model'  => ShippingRule::class,
        'group'  => $group,
        'icon'   => 'rule',
        'with'   => ['brand', 'category'],
        'order'  => ['created_at', 'desc'],
        'search' => ['brand.name', 'category.name'],
        'list'   => ['title' => 'brand.name', 'subtitle' => 'category.name', 'status' => 'is_active',
                     'amount' => 'shipping_cost'],
        'status_labels' => $activeLabels,
        'fields' => [
            ['key' => 'brand.name', 'label' => 'Marca'],
            ['key' => 'category.name', 'label' => 'Categoría'],
            ['key' => 'shipping_cost', 'label' => 'Costo de envío', 'type' => 'money'],
            ['key' => 'free_shipping_threshold', 'label' => 'Envío gratis desde', 'type' => 'money'],
            ['key' => 'quote_separately', 'label' => 'Se cotiza aparte', 'type' => 'bool'],
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'bool'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'date'],
        ],
    ],
];
