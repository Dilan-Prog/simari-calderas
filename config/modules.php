<?php

return [
    'dashboard' => [
        'name'  => 'Dashboard',
        'icon'  => 'layout-dashboard',
        'route' => 'admin.dashboard',
        'order' => 1,
    ],
    'clients' => [
        'name'  => 'Clientes',
        'icon'  => 'users',
        'route' => 'admin.clients.index',
        'order' => 2,
    ],
    // Rediseño SAP de Clientes (13 dic 2026): interruptor por rol de la vista nueva (/admin/clientes-v2),
    // que además exige el setting ui.sap_clients = 1. Ver App\Support\SapClientsUi.
    'clients-v2' => [
        'name'  => 'Clientes (vista SAP)',
        'icon'  => 'users',
        'route' => 'admin.clients-v2.index',
        'order' => 2,
    ],
    'suppliers' => [
        'name'  => 'Proveedores',
        'icon'  => 'building',
        'route' => 'admin.suppliers.index',
        'order' => 3,
    ],
    'products' => [
        'name'  => 'Productos',
        'icon'  => 'package',
        'route' => 'admin.products.index',
        'order' => 4,
    ],
    // Rediseño SAP de Productos (12 dic 2026): interruptor por rol de la vista nueva (/admin/productos-v2),
    // que además exige el setting ui.sap_products = 1. Ver App\Support\SapUi.
    'products-v2' => [
        'name'  => 'Productos (vista SAP)',
        'icon'  => 'package',
        'route' => 'admin.products-v2.index',
        'order' => 4,
    ],
    // Ver y exportar el costo de los productos (Ver costos). Solo cuenta la acción 'view'.
    'products-costs' => [
        'name'  => 'Productos: ver costos',
        'icon'  => 'package',
        'route' => 'admin.products.index',
        'order' => 4,
    ],
    // Edición en celda del Índice de productos (DataTable): solo cuenta la acción 'edit'.
    'products-grid-edit' => [
        'name'  => 'Productos: editar en DataTable',
        'icon'  => 'package',
        'route' => 'admin.products.index',
        'order' => 4,
    ],
    // Panel "Productos" del grupo Ventas (tabla de consulta del equipo comercial). Permiso propio,
    // independiente de 'products' (catálogo del Ecommerce), para poder asignarlo por rol.
    'sales-products' => [
        'name'  => 'Listado de Productos',
        'icon'  => 'package',
        'route' => 'admin.sales-products.index',
        'order' => 4,
    ],
    'categories' => [
        'name'  => 'Categorías',
        'icon'  => 'tag',
        'route' => 'admin.categories.index',
        'order' => 5,
    ],
    'brands' => [
        'name'  => 'Marcas',
        'icon'  => 'bookmark',
        'route' => 'admin.brands.index',
        'order' => 6,
    ],
    'collections' => [
        'name'  => 'Colecciones',
        'icon'  => 'layers',
        'route' => 'admin.collections.index',
        'order' => 6,
    ],
    'gallery' => [
        'name'  => 'Galería',
        'icon'  => 'image',
        'route' => 'admin.gallery.index',
        'order' => 6,
    ],
    'home-sections' => [
        'name'  => 'Inicio - Secciones',
        'icon'  => 'layout',
        'route' => 'admin.home-sections.index',
        'order' => 6,
    ],
    'quotes' => [
        'name'  => 'Cotizaciones',
        'icon'  => 'file-text',
        'route' => 'quotes.index',
        'order' => 7,
    ],
    // Rediseño SAP de Cotizaciones (13 dic 2026): interruptor por rol de la vista nueva (/admin/cotizaciones-v2),
    // que además exige el setting ui.sap_quotes = 1. Ver App\Support\SapQuotesUi.
    'quotes-v2' => [
        'name'  => 'Cotizaciones (vista SAP)',
        'icon'  => 'file-text',
        'route' => 'admin.quotes-v2.index',
        'order' => 7,
    ],
    'service-pages' => [
        'name'  => 'Páginas de Servicio',
        'icon'  => 'file-code',
        'route' => 'admin.service-pages.index',
        'order' => 7,
    ],
    'purchase-orders' => [
        'name'  => 'Órdenes de Compra',
        'icon'  => 'shopping-cart',
        'route' => 'purchase-orders.index',
        'order' => 8,
    ],
    'sales-orders' => [
        'name'  => 'Requisiciones',
        'icon'  => 'shopping-bag',
        'route' => 'admin.sales-orders.index',
        'order' => 8,
    ],
    // Rediseño SAP de Pedidos (13 dic 2026): interruptor por rol de la vista nueva (/admin/pedidos-v2),
    // que además exige el setting ui.sap_orders = 1. Ver App\Support\SapOrdersUi.
    'orders-v2' => [
        'name'  => 'Requisiciones (vista SAP)',
        'icon'  => 'shopping-bag',
        'route' => 'admin.orders-v2.index',
        'order' => 8,
    ],
    'material-delivery-reports' => [
        'name'  => 'Entrega de Material',
        'icon'  => 'package-check',
        'route' => 'admin.material-delivery-reports.index',
        'order' => 8,
    ],
    'chemical-planning' => [
        'name'  => 'Planeación de Químicos',
        'icon'  => 'flask-conical',
        'route' => 'admin.chemical-planning.index',
        'order' => 8,
    ],
    'orders' => [
        'name'  => 'Órdenes',
        'icon'  => 'shopping-bag',
        'route' => 'admin.orders.index',
        'order' => 9,
    ],
    'technical-services' => [
        'name'  => 'Servicios Técnicos',
        'icon'  => 'wrench',
        'route' => 'technical-services.index',
        'order' => 10,
    ],
    'service-reports' => [
        'name'  => 'Reportes de Servicio',
        'icon'  => 'clipboard',
        'route' => 'admin.service-reports.index',
        'order' => 11,
    ],
    'monitoring' => [
        'name'  => 'Monitoreo de Clientes',
        'icon'  => 'droplets',
        'route' => 'admin.monitoring.index',
        'order' => 12,
    ],
    'inventory' => [
        'name'  => 'Inventario',
        'icon'  => 'archive',
        'route' => 'admin.inventory.index',
        'order' => 12,
    ],
    'shipments' => [
        'name'  => 'Envíos',
        'icon'  => 'truck',
        'route' => 'admin.shipments.index',
        'order' => 13,
    ],
    'carriers' => [
        'name'  => 'Paqueterías',
        'icon'  => 'box',
        'route' => 'admin.deliveries.index',
        'order' => 14,
    ],
    'payment-methods' => [
        'name'  => 'Métodos de Pago',
        'icon'  => 'credit-card',
        'route' => 'admin.payment-methods.index',
        'order' => 15,
    ],
    'shipping-rules' => [
        'name'  => 'Reglas de Envío',
        'icon'  => 'truck',
        'route' => 'admin.shipping-rules.index',
        'order' => 15,
    ],
    'google-ads' => [
        'name'  => 'Google Ads',
        'icon'  => 'trending-up',
        'route' => 'admin.google-ads.index',
        'order' => 16,
    ],
    'email-marketing' => [
        'name'  => 'Email Marketing',
        'icon'  => 'mail',
        'route' => 'admin.email-marketing.index',
        'order' => 17,
    ],
    // Audiencias: segmentos dinámicos de leads/clientes por reglas (etiquetas, origen, etapa...), exportables
    // a CSV / Customer Match y sincronizables con una lista de Email marketing.
    'audiences' => [
        'name'  => 'Audiencias',
        'icon'  => 'users',
        'route' => 'admin.audiences.index',
        'order' => 17,
    ],
    'crm-reports' => [
        'name'  => 'Analíticas',
        'icon'  => 'bar-chart',
        'route' => 'admin.dashboards.index',
        'order' => 18,
    ],
    'audit' => [
        'name'  => 'Auditoría Sistema',
        'icon'  => 'activity',
        'route' => 'admin.audit.index',
        'order' => 19,
    ],
    'blog' => [
        'name'  => 'Blog',
        'icon'  => 'book-open',
        'route' => 'admin.blog.index',
        'order' => 20,
    ],
    'menu' => [
        'name'  => 'Menú',
        'icon'  => 'menu',
        'route' => 'admin.menu.index',
        'order' => 21,
    ],
    'seo' => [
        'name'  => 'SEO Global',
        'icon'  => 'globe',
        'route' => 'admin.seo.index',
        'order' => 22,
    ],
    'whatsapp' => [
        'name'  => 'WhatsApp',
        'icon'  => 'message-circle',
        'route' => 'admin.whatsapp-accounts.index',
        'order' => 23,
    ],
    'settings' => [
        'name'  => 'Configuración',
        'icon'  => 'settings',
        'route' => 'admin.settings.index',
        'order' => 24,
    ],
    'erp-settings' => [
        'name'  => 'Configuración ERP',
        'icon'  => 'settings-2',
        'route' => 'admin.erp-settings.index',
        'order' => 9,
    ],
    'users' => [
        'name'  => 'Usuarios',
        'icon'  => 'user',
        'route' => 'admin.users.index',
        'order' => 25,
    ],
    'roles' => [
        'name'  => 'Roles',
        'icon'  => 'shield',
        'route' => 'admin.roles.index',
        'order' => 26,
    ],
    'pipeline' => [
        'name'  => 'Pipelines',
        'icon'  => 'git-branch',
        'route' => 'admin.pipelines.index',
        'order' => 27,
    ],
    'deals' => [
        'name'  => 'Negocios',
        'icon'  => 'briefcase',
        'route' => 'admin.deals.index',
        'order' => 28,
    ],
    // Rediseño SAP de Negocios y Pipelines (13 dic 2026): interruptor por rol de la vista nueva
    // (/admin/negocios-v2 y /admin/pipelines-v2), que además exige el setting ui.sap_deals = 1.
    // Ver App\Support\SapDealsUi.
    'deals-v2' => [
        'name'  => 'Negocios y Pipelines (vista SAP)',
        'icon'  => 'briefcase',
        'route' => 'admin.deals-v2.index',
        'order' => 28,
    ],
    // Rediseño SAP de Tareas (13 dic 2026): interruptor por rol de la vista nueva (/admin/tareas-v2),
    // que además exige el setting ui.sap_tasks = 1. Tareas clásico no tiene permiso propio. Ver App\Support\SapTasksUi.
    'tasks-v2' => [
        'name'  => 'Tareas (vista SAP)',
        'icon'  => 'list-todo',
        'route' => 'admin.tasks-v2.index',
        'order' => 28,
    ],
    'automations' => [
        'name'  => 'Automatizaciones',
        'icon'  => 'zap',
        'route' => 'admin.workflows.index',
        'order' => 29,
    ],
    'credentials' => [
        'name'  => 'Credenciales',
        'icon'  => 'key',
        'route' => 'admin.credentials.index',
        'order' => 30,
    ],
    'statistics' => [
        'name'  => 'Estadísticas',
        'icon'  => 'bar-chart-3',
        'route' => 'admin.statistics.index',
        'order' => 31,
    ],
    'abandoned-carts' => [
        'name'  => 'Carritos Abandonados',
        'icon'  => 'shopping-cart',
        'route' => 'admin.abandoned-carts.index',
        'order' => 8,
    ],
    'ad-tracking' => [
        'name'  => 'Rastreo de Anuncios',
        'icon'  => 'target',
        'route' => 'admin.ad-tracking.index',
        'order' => 16,
    ],
    'pool-calculator-leads' => [
        'name'  => 'Calculadora de Alberca',
        'icon'  => 'waves',
        'route' => 'admin.pool-calculator-leads.index',
        'order' => 17,
    ],
    'projects' => [
        'name'  => 'Proyectos',
        'icon'  => 'folder-kanban',
        'route' => 'admin.projects.index',
        'order' => 32,
    ],
    'boms' => [
        'name'  => 'Listas de Materiales',
        'icon'  => 'list-tree',
        'route' => 'admin.boms.index',
        'order' => 33,
    ],
    'mrp' => [
        'name'  => 'MRP',
        'icon'  => 'boxes',
        'route' => 'admin.mrp.index',
        'order' => 34,
    ],
    'production-orders' => [
        'name'  => 'Órdenes de Producción',
        'icon'  => 'factory',
        'route' => 'admin.production-orders.index',
        'order' => 35,
    ],
    'service-calendar' => [
        'name'  => 'Calendario de Servicios',
        'icon'  => 'calendar-days',
        'route' => 'admin.service-calendar.index',
        'order' => 36,
    ],
    'pickups' => [
        'name'  => 'Recolecciones',
        'icon'  => 'truck',
        'route' => 'admin.pickups.index',
        'order' => 37,
    ],
    'receivables' => [
        'name'  => 'Cuentas por Cobrar',
        'icon'  => 'hand-coins',
        'route' => 'admin.receivables.index',
        'order' => 38,
    ],
    // Rediseño SAP de Cuentas por Cobrar (14 dic 2026): vista nueva /admin/cuentas-por-cobrar-v2, interruptor
    // por rol + setting ui.sap_receivables (App\Support\SapReceivablesUi). Datos: permisos de receivables.
    'receivables-v2' => [
        'name'  => 'Cuentas por Cobrar (vista SAP)',
        'icon'  => 'hand-coins',
        'route' => 'admin.receivables-v2.index',
        'order' => 38,
    ],
    'payables' => [
        'name'  => 'Cuentas por Pagar',
        'icon'  => 'receipt',
        'route' => 'admin.payables.index',
        'order' => 39,
    ],
    // Rediseño SAP de Cuentas por pagar (14 dic 2026): interruptor por rol de la vista nueva (/admin/cuentas-por-pagar-v2),
    // que además exige el setting ui.sap_payables = 1 y el permiso clásico payables. Ver App\Support\SapPayablesUi.
    'payables-v2' => [
        'name'  => 'Cuentas por Pagar (vista SAP)',
        'icon'  => 'receipt',
        'route' => 'admin.payables-v2.index',
        'order' => 39,
    ],
    'payments' => [
        'name'  => 'Pagos',
        'icon'  => 'badge-dollar-sign',
        'route' => 'admin.payments.index',
        'order' => 40,
    ],
    // Rediseño SAP de Pagos (15 dic 2026): interruptor por rol de la vista nueva (/admin/pagos-v2), que además exige
    // el setting ui.sap_payments = 1 y el permiso clásico payments. Ver App\Support\SapPaymentsUi.
    'payments-v2' => [
        'name'  => 'Pagos (vista SAP)',
        'icon'  => 'badge-dollar-sign',
        'route' => 'admin.payments-v2.index',
        'order' => 40,
    ],
    'warehouse-transfers' => [
        'name'  => 'Traspasos de Almacén',
        'icon'  => 'arrow-left-right',
        'route' => 'admin.warehouse-transfers.index',
        'order' => 41,
    ],
    'stock-counts' => [
        'name'  => 'Conteos Físicos',
        'icon'  => 'clipboard-check',
        'route' => 'admin.stock-counts.index',
        'order' => 42,
    ],
    'leads-inbox' => [
        'name'  => 'Bandeja de Leads',
        'icon'  => 'inbox',
        'route' => 'admin.leads-inbox.index',
        'order' => 43,
    ],
    // Rediseño SAP de la Bandeja de leads (13 dic 2026): interruptor por rol de las vistas nuevas
    // (/admin/leads-v2: Vista general, Inbox de correo, Inbox de entrada, Respuestas rápidas), que además
    // exigen su setting ui.sap_leads* = 1. Ver App\Support\SapLeadsUi.
    'leads-inbox-v2' => [
        'name'  => 'Bandeja de Leads (vista SAP)',
        'icon'  => 'inbox',
        'route' => 'admin.leads-v2.index',
        'order' => 43,
    ],
    // Embudo de Venta (kanban de WhatsApp/leads). Antes colgaba del permiso 'whatsapp'; ahora es asignable por separado.
    'sales-funnel' => [
        'name'  => 'Embudo de Venta',
        'icon'  => 'filter',
        'route' => 'admin.whatsapp-funnel.index',
        'order' => 45,
    ],
    // Rediseño SAP del Embudo de Venta (13 dic 2026): interruptor por rol de la vista nueva (/admin/embudo-v2),
    // que además exige el setting ui.sap_funnel = 1. Ver App\Support\SapFunnelUi.
    'sales-funnel-v2' => [
        'name'  => 'Embudo de Venta (vista SAP)',
        'icon'  => 'filter',
        'route' => 'admin.funnel-v2.index',
        'order' => 45,
    ],
    // Vista nueva estilo SAP de Audiencias (/admin/audiencias-v2). Exige además el setting ui.sap_audiences = 1;
    // «Agregar a audiencia…» en el Inbox v2 exige ui.sap_inbox_audience = 1. Ver App\\Support\\SapAudiencesUi.
    'audiences-v2' => [
        'name'  => 'Audiencias (vista SAP)',
        'icon'  => 'users',
        'route' => 'admin.audiences-v2.index',
        'order' => 46,
    ],
    // Gestión de correos: cliente IMAP/SMTP del buzón (reemplaza Outlook para Ventas). Ver docs/correo/CONTRATO.md.
    'emails' => [
        'name'  => 'Gestión de correos',
        'icon'  => 'mail',
        'route' => 'admin.emails.index',
        'order' => 43,
    ],
    'google-conversions' => [
        'name'  => 'Conversiones a Google',
        'icon'  => 'line-chart',
        'route' => 'admin.google-conversions.index',
        'order' => 44,
    ],
];
