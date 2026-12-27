<?php

/*
 | Registro de navegación del header SAP (buscador, Directorios, Favoritos y Recientes).
 |
 | Sale de resources/views/admin/layouts/sidebar.blade.php: están todas sus entradas, con el mismo
 | permiso, acomodadas en las secciones del diseño aprobado (canvas «1 · Header y navegación» y las
 | páginas 4–12). Solo lo usa App\Support\AdminNav, que filtra por permisos, quita lo que no existe
 | (Route::has) y arma las URLs. Ver la nota de la bóveda 67-Convenciones-UI-SAP.
 |
 | Sección : key, label, icon (nombre lucide), modules
 | Módulo  : key, label, icon, route (índice) + params, permission (módulo de config/modules.php,
 |           'admin' = solo administradores como en el sidebar, null = siempre visible), summary,
 |           actions, children (submódulos, misma forma). Opcionales:
 |             visible_if : 'erp_launchpad' (se ve si el usuario tiene algún módulo de config/erp_nav.php)
 |             sap        : variante cuando SapUi::enabled() (Productos v2): route/actions
 |             no_view    : no agrega «Vista general» automática
 | Acción  : key, route (+ params), y opcionales label, icon, permission ([módulo, acción]), danger.
 |           Las claves conocidas (create, import, export, settings, edit) toman etiqueta, ícono y
 |           acción de permiso por defecto. «Vista general» se agrega sola con la ruta del módulo.
 |           optional: la ruta puede no existir todavía (fase en construcción); se oculta sola.
 */
return [
    'sections' => [
        // ───────────────────────── Ecommerce ─────────────────────────
        [
            'key' => 'ecommerce', 'label' => 'Ecommerce', 'icon' => 'shopping-cart',
            'modules' => [
                [
                    'key' => 'products', 'label' => 'Productos', 'icon' => 'package', 'permission' => 'products',
                    'route' => 'admin.products.index',
                    'summary' => 'Catálogo de la tienda en línea: calderas, bombas, equipos de tratamiento de agua y refacciones, con precios, fotos y existencias.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.products.create'],
                        ['key' => 'export', 'route' => 'admin.products.export'],
                    ],
                    'sap' => [
                        'route' => 'admin.products-v2.index',
                        'actions' => [
                            // 18 dic 2026: en el menú solo Crear (y Visualización al final). Importar, Papelera, Tipos de
                            // material y Plantillas siguen existiendo dentro de Productos, pero ya no se ofrecen aquí.
                            ['key' => 'create', 'route' => 'admin.products-v2.create'],
                        ],
                    ],
                ],
                // 20 dic 2026: URLs viejas (cambio de slug) que mandan a la nueva. Solo existe la vista SAP.
                ['key' => 'redirects', 'label' => 'Redirecciones', 'icon' => 'arrow-left-right', 'permission' => 'products', 'route' => 'admin.redirects-v2.index',
                    'summary' => 'URLs anteriores de productos y categorías que mandan a la nueva (301), para no perder visitas ni posicionamiento.',
                    // Aprobado el 26 dic 2026: sin la etiqueta «Pendiente» en Directorios.
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.redirects-v2.index'],
                    'actions' => [['key' => 'create', 'route' => 'admin.redirects-v2.create', 'permission' => ['products', 'create']]]],
                // 21 dic 2026: opiniones con compra verificada (enlace del pedido o Mi cuenta); se aprueban antes de publicarse.
                ['key' => 'product-reviews', 'label' => 'Reseñas de productos', 'icon' => 'star', 'permission' => 'products', 'route' => 'admin.product-reviews.index',
                    'summary' => 'Opiniones de clientes con compra verificada: se aprueban, rechazan u ocultan y se responden en público antes de verse en la tienda.',
                    // Aprobado el 26 dic 2026: sin la etiqueta «Pendiente» en Directorios.
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.product-reviews.index']],
                ['key' => 'categories', 'label' => 'Categorías', 'icon' => 'folder-tree', 'permission' => 'categories', 'route' => 'admin.categories.index',
                    'summary' => 'Árbol de categorías de la tienda: define dónde aparece cada producto y qué filtros y especificaciones lleva.',
                    // Aprobado el 26 dic 2026: vista SAP (sin la etiqueta «Pendiente» en Directorios).
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.categories-v2.index'],
                    'actions' => [['key' => 'create', 'route' => 'admin.categories-v2.create', 'permission' => ['categories', 'create']]]],
                ['key' => 'brands', 'label' => 'Marcas', 'icon' => 'badge-check', 'permission' => 'brands', 'route' => 'admin.brands.index',
                    'summary' => 'Marcas que se venden en la tienda, con su logo y su página.',
                    // Aprobado el 26 dic 2026: vista SAP (sin la etiqueta «Pendiente» en Directorios).
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.brands-v2.index'],
                    'actions' => [['key' => 'create', 'route' => 'admin.brands-v2.create', 'permission' => ['brands', 'create']]]],
                ['key' => 'collections', 'label' => 'Colecciones', 'icon' => 'layers', 'permission' => 'collections', 'route' => 'admin.collections.index',
                    'summary' => 'Grupos de productos, a mano o por condiciones, para promociones y páginas especiales.',
                    // Aprobado el 26 dic 2026: vista SAP (sin la etiqueta «Pendiente» en Directorios).
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.collections-v2.index'],
                    'actions' => [['key' => 'create', 'route' => 'admin.collections-v2.create', 'permission' => ['collections', 'create']]]],
                ['key' => 'service-pages', 'label' => 'Páginas de Servicio', 'icon' => 'file-text', 'permission' => 'service-pages', 'route' => 'admin.service-pages.index',
                    'summary' => 'Páginas públicas de cada servicio (mantenimiento, instalación, análisis) con sus reseñas.',
                    // Aprobado el 27 dic 2026: vista SAP (Páginas de Servicio, sus reseñas y SEO Global).
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.service-pages-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.service-pages-v2.create', 'permission' => ['service-pages', 'create']]]],
                    'children' => [
                        ['key' => 'service-reviews', 'label' => 'Reseñas de servicio', 'icon' => 'message-square', 'permission' => 'service-pages', 'route' => 'admin.service-reviews-v2.index',
                            'summary' => 'Reseñas que se ven en las páginas de servicio, de encuesta o capturadas a mano.',
                            'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.service-reviews-v2.index']],
                        ['key' => 'service-ratings', 'label' => 'Opiniones de servicio', 'icon' => 'star', 'permission' => 'service-pages', 'route' => 'admin.service-ratings.index'],
                    ]],
                ['key' => 'gallery', 'label' => 'Galería', 'icon' => 'image', 'permission' => 'gallery', 'route' => 'admin.gallery.index',
                    'summary' => 'Biblioteca de imágenes del sitio: dónde se usa cada una, vista previa y subida.',
                    // Aprobado el 26 dic 2026: vista SAP (sin la etiqueta «Pendiente» en Directorios).
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.gallery-v2.index'],
                    'actions' => [['key' => 'create', 'route' => 'admin.gallery-v2.create', 'permission' => ['gallery', 'create']]]],
                ['key' => 'home-sections', 'label' => 'Inicio - Secciones', 'icon' => 'layout-template', 'permission' => 'home-sections', 'route' => 'admin.home-sections.index',
                    'summary' => 'Bloques de la página de inicio del sitio: slider, banners y destacados.',
                    // Aprobado el 27 dic 2026: vista SAP (Menús, Inicio - Secciones y Blog).
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.home-sections-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.home-sections-v2.create', 'permission' => ['home-sections', 'create']]]]],
                ['key' => 'orders', 'label' => 'Órdenes', 'icon' => 'receipt', 'permission' => 'orders', 'route' => 'admin.orders.index',
                    'summary' => 'Pedidos de la tienda en línea: pago, surtido, envío y facturación.',
                    // Aprobado el 26 dic 2026: vista SAP (sin la etiqueta «Pendiente» en Directorios).
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.store-orders-v2.index'],
                    'actions' => [
                        ['key' => 'export', 'route' => 'admin.orders.export'],
                    ],
                    'children' => [
                        ['key' => 'order-emails', 'label' => 'Correos de pedidos', 'icon' => 'mail', 'permission' => 'orders', 'route' => 'admin.order-emails.index',
                            'summary' => 'Plantillas de los correos que recibe el cliente en cada paso de su pedido.',
                        'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.order-emails-v2.index']],
                    ]],
                ['key' => 'abandoned-carts', 'label' => 'Carritos Abandonados', 'icon' => 'shopping-basket', 'permission' => 'abandoned-carts', 'route' => 'admin.abandoned-carts.index',
                    'summary' => 'Carritos que se quedaron sin pagar, para darles seguimiento.',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.abandoned-carts-v2.index']],
                ['key' => 'payment-methods', 'label' => 'Métodos de Pago', 'icon' => 'credit-card', 'permission' => 'payment-methods', 'route' => 'admin.payment-methods.index',
                    'summary' => 'Formas de pago de la tienda y sus comisiones.',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.payment-methods-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.payment-methods-v2.create', 'permission' => ['payment-methods', 'create']]]]],
                ['key' => 'shipping-rules', 'label' => 'Reglas de Envío', 'icon' => 'route', 'permission' => 'shipping-rules', 'route' => 'admin.shipping-rules.index',
                    'summary' => 'Costo de envío y envío gratis por marca o por categoría.',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.shipping-rules-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.shipping-rules-v2.create', 'permission' => ['shipping-rules', 'create']]]]],
                ['key' => 'menus', 'label' => 'Menús', 'icon' => 'menu', 'permission' => 'menu', 'route' => 'admin.menus.index',
                    'summary' => 'Menús de navegación del sitio público.',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.menus-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.menus-v2.create', 'permission' => ['menu', 'create']]]]],
                ['key' => 'blog', 'label' => 'Blog', 'icon' => 'newspaper', 'permission' => 'blog', 'route' => 'admin.blog-v2.index',
                    'summary' => 'Artículos del blog público, con productos relacionados y SEO.',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.blog-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.blog-v2.create', 'permission' => ['blog', 'create']]]]],
                ['key' => 'seo', 'label' => 'SEO Global', 'icon' => 'globe', 'permission' => 'settings', 'route' => 'admin.seo-v2.index',
                    'summary' => 'Título y descripción por defecto, robots.txt, redirecciones, datos para Google y verificación del sitio.',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.seo-v2.index']],
                ['key' => 'integrations', 'label' => 'Integraciones', 'icon' => 'plug', 'permission' => 'settings', 'route' => 'admin.integrations.index',
                    'summary' => 'Conexiones con servicios externos: Mercado Pago, correo, WhatsApp, webhooks y API.',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.integrations-v2.index']],
            ],
        ],

        // ───────────────────────── Ventas y CRM ─────────────────────────
        [
            'key' => 'ventas', 'label' => 'Ventas y CRM', 'icon' => 'trending-up',
            'modules' => [
                ['key' => 'tasks', 'label' => 'Tareas', 'icon' => 'list-todo', 'permission' => null, 'route' => 'admin.tasks.index',
                    'summary' => 'Tus pendientes del día: llamadas, seguimientos y recordatorios.',
                    'sap' => [
                        'switch' => \App\Support\SapTasksUi::class,
                        'route' => 'admin.tasks-v2.index',
                        'actions' => [
                            ['key' => 'create', 'route' => 'admin.tasks-v2.create'],
                        ],
                    ]],
                ['key' => 'sales-products', 'label' => 'Listado de Productos', 'icon' => 'clipboard-list', 'permission' => 'sales-products', 'route' => 'admin.sales-products.index',
                    'summary' => 'Lista de precios interna para vender y cotizar: equipos, refacciones y servicios con su precio de lista y descuentos.',
                    // Ya usa la hoja del Índice de productos (misma ruta, mismo interruptor SapUi): sin «Pendiente».
                    'sap' => ['route' => 'admin.sales-products.index']],
                ['key' => 'quotes', 'label' => 'Cotizaciones', 'icon' => 'file-signature', 'permission' => 'quotes', 'route' => 'admin.quotes.index',
                    'summary' => 'Cotizaciones a clientes con partidas, tiempo de entrega y seguimiento hasta convertirse en requisición.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.quotes.create'],
                    ],
                    'sap' => [
                        'switch' => \App\Support\SapQuotesUi::class,
                        'route' => 'admin.quotes-v2.index',
                        'actions' => [
                            ['key' => 'create', 'route' => 'admin.quotes-v2.create', 'permission' => ['quotes', 'create'], 'optional' => true],
                        ],
                    ]],
                ['key' => 'sales-orders', 'label' => 'Requisiciones', 'icon' => 'shopping-bag', 'permission' => 'sales-orders', 'route' => 'admin.sales-orders.index',
                    'summary' => 'Requisiciones de clientes que salen de una cotización aceptada: aprobación, orden de compra y entregas.',
                    'sap' => [
                        'switch' => \App\Support\SapOrdersUi::class,
                        'route' => 'admin.orders-v2.index',
                        'actions' => [
                            ['key' => 'create', 'route' => 'admin.orders-v2.create', 'permission' => ['sales-orders', 'create'], 'optional' => true],
                        ],
                    ]],
                ['key' => 'pipelines', 'label' => 'Pipelines', 'icon' => 'git-branch', 'permission' => 'pipeline', 'route' => 'admin.pipelines.index',
                    'summary' => 'Etapas por las que pasa cada negocio, de prospecto a venta cerrada.',
                    'sap' => [
                        'switch' => \App\Support\SapPipelinesUi::class,
                        'route' => 'admin.pipelines-v2.index',
                        'actions' => [
                            ['key' => 'create', 'route' => 'admin.pipelines-v2.create', 'permission' => ['pipeline', 'create'], 'optional' => true],
                        ],
                    ]],
                ['key' => 'sales-funnel', 'label' => 'Embudo de Venta', 'icon' => 'filter', 'permission' => 'sales-funnel', 'route' => 'admin.whatsapp-funnel.index',
                    'summary' => 'Tablero de leads y negocios por etapa, con las conversaciones de WhatsApp.',
                    'children' => [
                        // Con ui.sap_funnel_settings encendido lleva a la Configuración v2; si no, a la clásica.
                        ['key' => 'funnel-settings', 'label' => 'Configuración del embudo', 'icon' => 'settings', 'permission' => 'sales-funnel', 'route' => 'admin.whatsapp-funnel.settings',
                            'view_permission' => 'edit',
                            'sap' => ['switch' => [\App\Support\SapFunnelUi::class, 'settingsEnabled'], 'route' => 'admin.funnel-v2.settings.edit']],
                    ],
                    'sap' => [
                        'switch' => \App\Support\SapFunnelUi::class,
                        'route' => 'admin.funnel-v2.index',
                        'actions' => [
                            // Embudo · Crear v2 (nuevo chat o lead), con su propio interruptor ui.sap_funnel_create.
                            ['key' => 'create', 'route' => 'admin.funnel-v2.create', 'permission' => ['sales-funnel', 'edit'],
                                'switch' => [\App\Support\SapFunnelUi::class, 'createEnabled']],
                        ],
                    ]],
                ['key' => 'deals', 'label' => 'Negocios', 'icon' => 'handshake', 'permission' => 'deals', 'route' => 'admin.deals.index',
                    'summary' => 'Oportunidades de venta por etapa del pipeline, con responsable, monto y probabilidad de cierre.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.deals.create'],
                        ['key' => 'export', 'route' => 'admin.deals.export-csv'],
                    ],
                    'sap' => [
                        'switch' => \App\Support\SapDealsUi::class,
                        'route' => 'admin.deals-v2.index',
                        'actions' => [
                            ['key' => 'create', 'route' => 'admin.deals-v2.create'],
                            ['key' => 'trash', 'label' => 'Papelera', 'icon' => 'trash-2', 'route' => 'admin.deals-v2.trash', 'permission' => ['deals', 'delete'], 'optional' => true],
                        ],
                    ],
                    'children' => [
                        ['key' => 'deal-tags', 'label' => 'Etiquetas de negocio', 'icon' => 'tag', 'permission' => 'deals', 'route' => 'admin.deal-tags.index'],
                    ]],
                ['key' => 'leads-inbox', 'label' => 'Bandeja de leads', 'icon' => 'inbox', 'permission' => 'leads-inbox', 'route' => 'admin.leads-inbox.index',
                    'summary' => 'Leads que llegan por WhatsApp, formulario web y correo, para asignarlos y darles seguimiento hasta convertirlos.',
                    'sap' => [
                        'switch' => [\App\Support\SapLeadsUi::class, 'enabled'],
                        'route' => 'admin.leads-v2.index',
                        'actions' => [
                            ['key' => 'create', 'route' => 'admin.leads-v2.create', 'permission' => ['leads-inbox', 'create'], 'optional' => true],
                        ],
                    ],
                    'children' => [
                        ['key' => 'entrada', 'label' => 'Inbox de entrada', 'icon' => 'message-circle', 'permission' => 'leads-inbox', 'route' => 'admin.leads-inbox.index', 'params' => ['inbox' => 'entrada'],
                            'sap' => ['switch' => [\App\Support\SapLeadsUi::class, 'entryEnabled'], 'route' => 'admin.leads-v2.inbox', 'params' => ['box' => 'entrada'],
                                'actions' => [['key' => 'create', 'route' => 'admin.leads-v2.create', 'params' => ['inbox' => 'entrada'], 'permission' => ['leads-inbox', 'create'], 'optional' => true]]],
                            'summary' => 'Conversaciones nuevas de WhatsApp y del formulario web: toma el lead, respóndele y liga el cliente desde aquí.'],
                        ['key' => 'correo', 'label' => 'Inbox de correo', 'icon' => 'mail', 'permission' => 'leads-inbox', 'route' => 'admin.leads-inbox.index', 'params' => ['inbox' => 'correo'],
                            'sap' => ['switch' => [\App\Support\SapLeadsUi::class, 'mailEnabled'], 'route' => 'admin.leads-v2.inbox', 'params' => ['box' => 'correo'],
                                'actions' => [['key' => 'create', 'route' => 'admin.leads-v2.create', 'params' => ['inbox' => 'correo'], 'permission' => ['leads-inbox', 'create'], 'optional' => true]]],
                            'summary' => 'Correos de clientes y prospectos que entran al buzón de ventas, listos para convertir en lead.'],
                        ['key' => 'quick-replies', 'label' => 'Respuestas rápidas', 'icon' => 'zap', 'permission' => 'leads-inbox', 'route' => 'admin.leads-inbox.quick-replies.index',
                            'sap' => ['switch' => [\App\Support\SapLeadsUi::class, 'repliesEnabled'], 'route' => 'admin.leads-v2.quick-replies.index',
                                'actions' => [['key' => 'create', 'route' => 'admin.leads-v2.quick-replies.create', 'permission' => ['leads-inbox', 'edit'], 'optional' => true]]]],
                    ]],
                ['key' => 'clients', 'label' => 'Clientes', 'icon' => 'users', 'permission' => 'clients', 'route' => 'admin.clients.index',
                    'summary' => 'Directorio de clientes con contactos, equipos instalados, historial de compras y saldo.',
                    'sap' => [
                        'switch' => \App\Support\SapClientsUi::class,
                        'route' => 'admin.clients-v2.index',
                    ]],
            ],
        ],

        // ───────────────────────── Comunicación ─────────────────────────
        [
            'key' => 'comunicacion', 'label' => 'Comunicación', 'icon' => 'message-square',
            'modules' => [
                ['key' => 'emails', 'label' => 'Gestión de correos', 'icon' => 'mail', 'permission' => 'emails', 'route' => 'admin.emails.index',
                    'summary' => 'Buzones de correo de la empresa conectados al panel: leer, responder y ligar a clientes.'],
                ['key' => 'whatsapp', 'label' => 'WhatsApp', 'icon' => 'message-circle', 'permission' => 'whatsapp', 'route' => 'admin.whatsapp-accounts.index',
                    'summary' => 'Cuentas de WhatsApp Business conectadas al panel.'],
                ['key' => 'email-marketing', 'label' => 'Email Marketing', 'icon' => 'send', 'permission' => 'email-marketing', 'route' => 'admin.email-marketing.index',
                    'summary' => 'Campañas, listas, plantillas y secuencias de correo para clientes y prospectos.',
                    'children' => [
                        ['key' => 'campaigns', 'label' => 'Campañas', 'icon' => 'megaphone', 'permission' => 'email-marketing', 'route' => 'admin.email-campaigns.index'],
                        ['key' => 'lists', 'label' => 'Listas de correo', 'icon' => 'list', 'permission' => 'email-marketing', 'route' => 'admin.email-lists.index'],
                        ['key' => 'templates', 'label' => 'Plantillas de correo', 'icon' => 'file-pen', 'permission' => 'email-marketing', 'route' => 'admin.email-templates.index',
                            'summary' => 'Diseña los correos que se eligen en cotizaciones, pedidos, carritos y campañas.',
                            'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.email-templates-v2.index']],
                        ['key' => 'sequences', 'label' => 'Secuencias de correo', 'icon' => 'list-ordered', 'permission' => 'email-marketing', 'route' => 'admin.email-sequences.index'],
                    ]],
                ['key' => 'audiences', 'label' => 'Audiencias', 'icon' => 'users-round', 'permission' => 'audiences', 'route' => 'admin.audiences.index',
                    'summary' => 'Segmentos de clientes y leads para campañas y anuncios.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.audiences.create'],
                    ],
                    'sap' => [
                        'switch'  => \App\Support\SapAudiencesUi::class,
                        'route'   => 'admin.audiences-v2.index',
                        'actions' => [
                            ['key' => 'create', 'route' => 'admin.audiences-v2.create'],
                        ],
                    ]],
                ['key' => 'automations', 'label' => 'Automatizaciones', 'icon' => 'workflow', 'permission' => 'automations', 'route' => 'admin.workflows.index',
                    'summary' => 'Flujos automáticos: avisos, tareas y mensajes que se disparan solos.',
                    'children' => [
                        ['key' => 'executions', 'label' => 'Ejecuciones', 'icon' => 'activity', 'permission' => 'automations', 'route' => 'admin.workflow-executions.index'],
                    ]],
            ],
        ],

        // ───────────────────────── Marketing y Estadísticas ─────────────────────────
        [
            'key' => 'marketing', 'label' => 'Marketing y Estadísticas', 'icon' => 'bar-chart-3',
            'modules' => [
                ['key' => 'google-ads', 'label' => 'Google Ads', 'icon' => 'megaphone', 'permission' => 'google-ads', 'route' => 'admin.google-ads.index',
                    'summary' => 'Campañas de Google Ads: gasto, clics y conversiones.',
                    'actions' => [
                        ['key' => 'export', 'route' => 'admin.google-ads.export'],
                    ]],
                ['key' => 'ad-tracking', 'label' => 'Rastreo de Anuncios', 'icon' => 'crosshair', 'permission' => 'ad-tracking', 'route' => 'admin.ad-tracking.index',
                    'summary' => 'De qué anuncio llegó cada visita, lead y venta.',
                    'actions' => [
                        ['key' => 'export', 'route' => 'admin.ad-tracking.export'],
                    ]],
                ['key' => 'google-conversions', 'label' => 'Conversiones a Google', 'icon' => 'line-chart', 'permission' => 'google-conversions', 'route' => 'admin.google-conversions.index',
                    'summary' => 'Ventas y leads que se reportan a Google Ads como conversiones.'],
                ['key' => 'pool-calculator-leads', 'label' => 'Calculadora de Alberca', 'icon' => 'calculator', 'permission' => 'pool-calculator-leads', 'route' => 'admin.pool-calculator-leads.index',
                    'summary' => 'Prospectos que usaron la calculadora de calentamiento de albercas del sitio.'],
                ['key' => 'dashboards', 'label' => 'Dashboards', 'icon' => 'layout-dashboard', 'permission' => 'crm-reports', 'route' => 'admin.dashboards.index',
                    'summary' => 'Tableros con las cifras clave de ventas y operación.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.dashboards.create'],
                    ]],
                ['key' => 'reports', 'label' => 'Reportes', 'icon' => 'file-bar-chart', 'permission' => 'crm-reports', 'route' => 'admin.reports.index',
                    'summary' => 'Reportes guardados de ventas, leads y actividad.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.reports.create'],
                    ]],
                ['key' => 'goals', 'label' => 'Metas', 'icon' => 'target', 'permission' => 'crm-reports', 'route' => 'admin.goals.index',
                    'summary' => 'Metas de venta por persona y periodo, con su avance.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.goals.create'],
                    ]],
                ['key' => 'statistics', 'label' => 'Estadísticas', 'icon' => 'pie-chart', 'permission' => 'statistics', 'route' => 'admin.statistics.index',
                    'summary' => 'Indicadores de ventas, embudo, compras, servicios, inventario y tienda.',
                    'children' => [
                        ['key' => 'ventas', 'label' => 'Ventas', 'icon' => 'trending-up', 'permission' => 'statistics', 'route' => 'admin.statistics.show', 'params' => ['ventas']],
                        ['key' => 'embudo', 'label' => 'Embudo de ventas', 'icon' => 'filter', 'permission' => 'statistics', 'route' => 'admin.statistics.show', 'params' => ['embudo']],
                        ['key' => 'compras', 'label' => 'Compras y proveedores', 'icon' => 'shopping-cart', 'permission' => 'statistics', 'route' => 'admin.statistics.show', 'params' => ['compras']],
                        ['key' => 'servicios', 'label' => 'Servicios técnicos', 'icon' => 'wrench', 'permission' => 'statistics', 'route' => 'admin.statistics.show', 'params' => ['servicios']],
                        ['key' => 'reportes', 'label' => 'Reportes de servicio', 'icon' => 'file-text', 'permission' => 'statistics', 'route' => 'admin.statistics.show', 'params' => ['reportes']],
                        ['key' => 'inventario', 'label' => 'Inventario', 'icon' => 'package', 'permission' => 'statistics', 'route' => 'admin.statistics.show', 'params' => ['inventario']],
                        ['key' => 'tienda', 'label' => 'Tienda pública', 'icon' => 'store', 'permission' => 'statistics', 'route' => 'admin.statistics.show', 'params' => ['tienda']],
                        ['key' => 'marketing', 'label' => 'Marketing por correo', 'icon' => 'mail', 'permission' => 'statistics', 'route' => 'admin.statistics.show', 'params' => ['marketing']],
                    ]],
            ],
        ],

        // ───────────────────────── ERP y Servicios ─────────────────────────
        [
            'key' => 'erp', 'label' => 'ERP y Servicios', 'icon' => 'wrench',
            'modules' => [
                ['key' => 'launchpad', 'label' => 'Operaciones', 'icon' => 'grid-3x3', 'permission' => null, 'visible_if' => 'erp_launchpad', 'route' => 'admin.launchpad',
                    'summary' => 'Tablero de Operaciones con los módulos del ERP y sus cifras del día.'],
                ['key' => 'material-delivery-reports', 'label' => 'Entrega de Material', 'icon' => 'package-check', 'permission' => 'material-delivery-reports', 'route' => 'admin.material-delivery-reports.index',
                    'summary' => 'Reportes de entrega de material a clientes, con firma de recibido.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.material-delivery-reports.create'],
                    ]],
            ],
        ],

        // ───────────────────────── Planeación (incluye Producción como submenú) ─────────────────────────
        [
            'key' => 'planeacion', 'label' => 'Planeación', 'icon' => 'factory',
            'modules' => [
                ['key' => 'projects', 'label' => 'Proyectos', 'icon' => 'folder-kanban', 'permission' => 'projects', 'route' => 'admin.projects.index',
                    'summary' => 'Proyectos de instalación con sus cotizaciones, compras, producción y avance.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.projects.create'],
                    ]],
                ['key' => 'boms', 'label' => 'Listas de materiales', 'icon' => 'list-tree', 'permission' => 'boms', 'route' => 'admin.boms.index',
                    'summary' => 'De qué materiales y cuántos se arma cada equipo.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.boms.create'],
                    ]],
                ['key' => 'mrp', 'label' => 'MRP · Materiales', 'icon' => 'boxes', 'permission' => 'mrp', 'route' => 'admin.mrp.index',
                    'summary' => 'Cálculo de lo que hay que comprar o producir según pedidos y existencias.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.mrp.create'],
                    ]],
                ['key' => 'chemical-planning', 'label' => 'Planeación de Químicos', 'icon' => 'flask-conical', 'permission' => 'chemical-planning', 'route' => 'admin.chemical-planning.index',
                    'summary' => 'Consumo y reposición de químicos por cliente y equipo.',
                    'actions' => [
                        ['key' => 'export', 'route' => 'admin.chemical-planning.export'],
                    ]],
                ['key' => 'produccion', 'label' => 'Producción', 'icon' => 'factory', 'permission' => null,
                    'summary' => 'Órdenes de producción y servicio técnico: servicios, reportes, monitoreo y calendario.',
                    'children' => [
                        ['key' => 'production-orders', 'label' => 'Órdenes de producción', 'icon' => 'factory', 'permission' => 'production-orders', 'route' => 'admin.production-orders.index',
                            'summary' => 'Órdenes para armar equipos y paquetes (calderas, sistemas de bombeo y tratamiento de agua) con materiales y avance.',
                            'actions' => [
                                ['key' => 'create', 'route' => 'admin.production-orders.create'],
                            ]],
                        ['key' => 'technical-services', 'label' => 'Servicios Técnicos', 'icon' => 'hard-hat', 'permission' => 'technical-services', 'route' => 'admin.technical-services.index',
                            'summary' => 'Órdenes de servicio técnico: instalación, mantenimiento y reparación.',
                            'actions' => [
                                ['key' => 'create', 'route' => 'admin.technical-services.create'],
                            ]],
                        ['key' => 'service-reports', 'label' => 'Reportes de Servicio', 'icon' => 'clipboard-check', 'permission' => 'service-reports', 'route' => 'admin.service-reports.index',
                            'summary' => 'Reportes que llenan los técnicos al terminar cada servicio.',
                            'actions' => [
                                ['key' => 'create', 'route' => 'admin.service-reports.create'],
                            ]],
                        ['key' => 'monitoring', 'label' => 'Monitoreo de Clientes', 'icon' => 'activity', 'permission' => 'monitoring', 'route' => 'admin.monitoring.index',
                            'summary' => 'Lecturas y análisis de agua de los equipos de cada cliente, con alertas fuera de rango.',
                            'actions' => [
                                ['key' => 'create', 'route' => 'admin.monitoring.create'],
                            ]],
                        ['key' => 'service-calendar', 'label' => 'Calendario de servicios', 'icon' => 'calendar', 'permission' => 'service-calendar', 'route' => 'admin.service-calendar.index',
                            'summary' => 'Agenda de visitas técnicas y mantenimientos programados.'],
                    ]],
                ['key' => 'suppliers', 'label' => 'Proveedores', 'icon' => 'building-2', 'permission' => 'suppliers', 'route' => 'admin.suppliers.index',
                    'summary' => 'Proveedores con sus contactos, condiciones y productos que surten.',
                    'children' => [
                        ['key' => 'supplier-products', 'label' => 'Productos por proveedor', 'icon' => 'package', 'permission' => 'suppliers', 'route' => 'admin.suppliers.products.bulk-edit.index',
                            'actions' => [
                                ['key' => 'export', 'route' => 'admin.suppliers.products.export'],
                                ['key' => 'import', 'label' => 'Plantilla de importación', 'route' => 'admin.suppliers.products.import.template'],
                            ]],
                    ]],
                ['key' => 'purchase-orders', 'label' => 'Órdenes de Compra', 'icon' => 'shopping-cart', 'permission' => 'purchase-orders', 'route' => 'admin.purchase-orders.index',
                    'summary' => 'Compras a proveedores: solicitud, autorización, recepción y pago.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.purchase-orders.create'],
                    ]],
            ],
        ],

        // ───────────────────────── Logística y Almacén ─────────────────────────
        [
            'key' => 'logistica', 'label' => 'Logística y Almacén', 'icon' => 'truck',
            'modules' => [
                ['key' => 'shipments', 'label' => 'Envíos', 'icon' => 'send', 'permission' => 'shipments', 'route' => 'admin.shipments.index',
                    // Logística v2 (18 dic 2026): con el menú SAP abre la hoja nueva.
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.shipments-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.shipments-v2.create', 'permission' => ['shipments', 'create']]]],
                    'summary' => 'Envíos a clientes con guía, paquetería y estado de entrega.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.shipments.create'],
                        ['key' => 'export', 'route' => 'admin.shipments.export'],
                    ]],
                ['key' => 'carriers', 'label' => 'Paqueterías', 'icon' => 'truck', 'permission' => 'carriers', 'route' => 'admin.deliveries.index',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.carriers-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.carriers-v2.create', 'permission' => ['carriers', 'create']]]],
                    'summary' => 'Paqueterías con las que se envía y sus tarifas.'],
                ['key' => 'pickups', 'label' => 'Recolecciones', 'icon' => 'package-open', 'permission' => 'pickups', 'route' => 'admin.pickups.index',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.pickups-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.pickups-v2.create', 'permission' => ['pickups', 'create']]]],
                    'summary' => 'Recolecciones de equipos y material en casa del cliente o proveedor.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.pickups.create'],
                    ]],
                ['key' => 'inventory', 'label' => 'Inventario', 'icon' => 'warehouse', 'permission' => 'inventory', 'route' => 'admin.inventory.index',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.inventory-v2.index'],
                    'summary' => 'Existencias por almacén y ubicación, con mínimos y movimientos.',
                    'children' => [
                        ['key' => 'inventory-docs', 'label' => 'Documentos de inventario', 'icon' => 'clipboard-check', 'permission' => 'inventory', 'route' => 'admin.inventory.docs.index',
                            // Aprobado y codificado en estilo SAP (17 dic 2026): sin interruptor propio, siempre encendido.
                            'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.inventory.docs.index',
                                'actions' => [['key' => 'create', 'route' => 'admin.inventory.docs.create', 'permission' => ['inventory', 'create']]]]],
                        ['key' => 'warehouses', 'label' => 'Almacenes', 'icon' => 'warehouse', 'permission' => 'inventory', 'route' => 'admin.inventory.warehouses.index',
                            'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.warehouses-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.warehouses-v2.create', 'permission' => ['inventory', 'create']]]]],
                        ['key' => 'locations', 'label' => 'Ubicaciones', 'icon' => 'map-pin', 'permission' => 'inventory', 'route' => 'admin.warehouse-locations.index'],
                        ['key' => 'reservations', 'label' => 'Reservas de existencia', 'icon' => 'lock', 'permission' => 'inventory', 'route' => 'admin.stock-reservations.index'],
                    ]],
                ['key' => 'warehouse-transfers', 'label' => 'Traspasos de almacén', 'icon' => 'arrow-left-right', 'permission' => 'warehouse-transfers', 'route' => 'admin.warehouse-transfers.index',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.warehouse-transfers-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.warehouse-transfers-v2.create', 'permission' => ['warehouse-transfers', 'create']]]],
                    'summary' => 'Movimientos de material entre almacenes.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.warehouse-transfers.create'],
                    ]],
                ['key' => 'stock-counts', 'label' => 'Conteos físicos', 'icon' => 'clipboard-check', 'permission' => 'stock-counts', 'route' => 'admin.stock-counts.index',
                    'sap' => ['switch' => [\App\Support\SapNav::class, 'enabled'], 'route' => 'admin.stock-counts-v2.index', 'actions' => [['key' => 'create', 'route' => 'admin.stock-counts-v2.create', 'permission' => ['stock-counts', 'create']]]],
                    'summary' => 'Conteos de inventario y ajuste de diferencias.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.stock-counts.create'],
                    ]],
            ],
        ],

        // ───────────────────────── Finanzas ─────────────────────────
        [
            'key' => 'finanzas', 'label' => 'Finanzas', 'icon' => 'wallet',
            'modules' => [
                ['key' => 'receivables', 'label' => 'Cuentas por cobrar', 'icon' => 'hand-coins', 'permission' => 'receivables', 'route' => 'admin.receivables.index',
                    'summary' => 'Saldos de clientes por cobrar, vencimientos y cobranza.',
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.receivables.create'],
                        ['key' => 'export', 'route' => 'admin.receivables.export'],
                    ],
                    'sap' => [
                        'switch' => \App\Support\SapReceivablesUi::class,
                        'route' => 'admin.receivables-v2.index',
                        'actions' => [
                            ['key' => 'create', 'route' => 'admin.receivables-v2.create', 'permission' => ['receivables', 'create'], 'optional' => true],
                        ],
                    ]],
                ['key' => 'payables', 'label' => 'Cuentas por pagar', 'icon' => 'credit-card', 'permission' => 'payables', 'route' => 'admin.payables.index',
                    'summary' => 'Facturas de proveedores por pagar y sus vencimientos.',
                    'sap' => [
                        'switch' => \App\Support\SapPayablesUi::class,
                        'route' => 'admin.payables-v2.index',
                        'actions' => [
                            ['key' => 'create', 'route' => 'admin.payables-v2.create'],
                            ['key' => 'export', 'route' => 'admin.payables-v2.export'],
                        ],
                    ],
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.payables.create'],
                        ['key' => 'export', 'route' => 'admin.payables.export'],
                    ]],
                ['key' => 'payments', 'label' => 'Pagos', 'icon' => 'banknote', 'permission' => 'payments', 'route' => 'admin.payments.index',
                    'summary' => 'Pagos recibidos y realizados, aplicados a sus cuentas.',
                    'sap' => [
                        'switch' => \App\Support\SapPaymentsUi::class,
                        'route' => 'admin.payments-v2.index',
                        'actions' => [
                            ['key' => 'create', 'route' => 'admin.payments-v2.create'],
                            ['key' => 'export', 'route' => 'admin.payments-v2.export'],
                        ],
                    ],
                    'actions' => [
                        ['key' => 'create', 'route' => 'admin.payments.create'],
                        ['key' => 'export', 'route' => 'admin.payments.export'],
                    ]],
            ],
        ],

        // ───────────────────────── Administración ─────────────────────────
        [
            'key' => 'administracion', 'label' => 'Administración', 'icon' => 'shield',
            'modules' => [
                ['key' => 'erp-settings', 'label' => 'Configuración ERP', 'icon' => 'sliders-horizontal', 'permission' => 'erp-settings', 'route' => 'admin.erp-settings.index',
                    'summary' => 'Ajustes generales del ERP: tipos de servicio, tipos de reporte y encuesta.',
                    'children' => [
                        ['key' => 'water-analysis', 'label' => 'Análisis de agua', 'icon' => 'droplet', 'permission' => 'erp-settings', 'route' => 'admin.erp-settings.water-analysis.index'],
                    ]],
                ['key' => 'settings', 'label' => 'Configuración', 'icon' => 'settings', 'permission' => 'settings', 'route' => 'admin.settings.index',
                    'summary' => 'Datos de la empresa y ajustes generales del sitio y del panel.'],
                ['key' => 'roles', 'label' => 'Roles', 'icon' => 'shield-check', 'permission' => 'admin', 'route' => 'admin.roles.index',
                    'summary' => 'Roles y permisos: qué puede ver y hacer cada tipo de usuario.'],
                ['key' => 'users', 'label' => 'Usuarios', 'icon' => 'user-cog', 'permission' => 'admin', 'route' => 'admin.users.index',
                    'summary' => 'Usuarios del panel, su rol y su acceso.'],
                ['key' => 'credentials', 'label' => 'Credenciales', 'icon' => 'key-round', 'permission' => 'credentials', 'route' => 'admin.credentials.index',
                    'summary' => 'Accesos guardados de servicios externos, visibles solo para quien tiene permiso.'],
                ['key' => 'devops', 'label' => 'DevOps', 'icon' => 'server', 'permission' => 'admin', 'route' => 'admin.devops.index',
                    'summary' => 'Estado del servidor, colas, tareas programadas y respaldos.'],
                ['key' => 'audit', 'label' => 'Auditoría Sistema', 'icon' => 'scroll-text', 'permission' => 'audit', 'route' => 'admin.audit.index',
                    'summary' => 'Bitácora de quién cambió qué y cuándo en todo el panel.'],
            ],
        ],
    ],
];
