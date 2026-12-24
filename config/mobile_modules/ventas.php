<?php

use App\Models\AdVisit;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\EmailCampaign;
use App\Models\GoogleConversionUpload;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PoolCalculatorLead;
use App\Models\Products;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Models\WhatsappConversation;

/*
| Módulos de consulta de la app móvil — grupo «Ventas y CRM» (clientes,
| cotizaciones, negocios, pedidos, leads, WhatsApp, marketing y atribución).
| Formato: ver App\Services\Mobile\ModuleCatalog.
| Verificar con: php artisan mobile:modules-check
*/

$group = 'Ventas y CRM';

// Etiquetas compartidas (copiadas del panel).
$quoteStatus = [
    'draft'    => 'Borrador',
    'sent'     => 'Enviada',
    'accepted' => 'Aceptada',
    'rejected' => 'Rechazada',
    'expired'  => 'Vencida',
];
$dealStatus = ['open' => 'Abierto', 'won' => 'Ganado', 'lost' => 'Perdido'];
$orderStatus = [
    'pendiente'              => 'Pendiente',
    'en_preparacion'         => 'En preparación',
    'parcialmente_entregado' => 'Parcialmente entregado',
    'entregado'              => 'Entregado',
    'cancelado'              => 'Cancelado',
];
$conversationStatus = ['open' => 'Abierta', 'closed' => 'Cerrada'];
$senderLabels = ['contact' => 'Contacto', 'agent' => 'Agente', 'bot' => 'Bot', 'system' => 'Sistema'];

return [
    'clients' => [
        'model'  => Customer::class,
        'group'  => $group,
        'icon'   => 'people',
        'order'  => ['created_at', 'desc'],
        'search' => ['company', 'first_name', 'last_name', 'email', 'phone', 'rfc'],
        'list'   => ['title' => 'company', 'subtitle' => 'email', 'status' => 'status', 'date' => 'created_at'],
        // Estatus del cliente + «¿Cómo nos conoció?» (campo source, tipo status).
        'status_labels' => [
            'active' => 'Activo', 'inactive' => 'Inactivo', 'suspended' => 'Suspendido',
            'web' => 'Web', 'whatsapp' => 'WhatsApp', 'admin' => 'Admin', 'correo' => 'Correo', 'campaña' => 'Campaña', 'referido' => 'Referido',
        ],
        'fields' => [
            ['key' => 'first_name', 'label' => 'Nombre'],
            ['key' => 'last_name', 'label' => 'Apellidos'],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'email', 'label' => 'Correo', 'type' => 'email'],
            ['key' => 'rfc', 'label' => 'RFC'],
            ['key' => 'tipo_persona', 'label' => 'Tipo de persona'],
            ['key' => 'website', 'label' => 'Sitio web', 'type' => 'url'],
            ['key' => 'source', 'label' => '¿Cómo nos conoció?', 'type' => 'status'],
            ['key' => 'portal_access', 'label' => 'Acceso al portal', 'type' => 'bool'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'date'],
        ],
        'children' => [
            ['relation' => 'customer_addresses', 'label' => 'Direcciones', 'title' => 'address_line1', 'subtitle' => 'city', 'limit' => 20],
            ['relation' => 'quotes', 'label' => 'Cotizaciones', 'title' => 'quote_number', 'subtitle' => 'status', 'amount' => 'total', 'status_labels' => $quoteStatus, 'limit' => 30],
            ['relation' => 'deals', 'label' => 'Negocios', 'title' => 'name', 'subtitle' => 'status', 'amount' => 'amount', 'status_labels' => $dealStatus, 'limit' => 30],
        ],
    ],

    'quotes' => [
        'model'  => Quote::class,
        'group'  => $group,
        'icon'   => 'request_quote',
        'with'   => ['customer', 'createdBy'],
        'order'  => ['created_at', 'desc'],
        'search' => ['quote_number', 'guest_name', 'guest_company', 'guest_email', 'guest_phone', 'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'quote_number', 'subtitle' => 'guest_company', 'status' => 'status', 'amount' => 'total', 'date' => 'created_at'],
        'status_labels' => $quoteStatus,
        'fields' => [
            ['key' => 'guest_name', 'label' => 'Receptor'],
            ['key' => 'guest_company', 'label' => 'Empresa'],
            ['key' => 'guest_email', 'label' => 'Correo', 'type' => 'email'],
            ['key' => 'guest_phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'guest_rfc', 'label' => 'RFC'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'exchange_rate', 'label' => 'Tipo de cambio', 'type' => 'number'],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money'],
            ['key' => 'discount_total', 'label' => 'Descuento', 'type' => 'money'],
            ['key' => 'tax_total', 'label' => 'IVA', 'type' => 'money'],
            ['key' => 'isr_retention_total', 'label' => 'Retención ISR', 'type' => 'money'],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money'],
            ['key' => 'valid_until', 'label' => 'Vigencia', 'type' => 'date'],
            ['key' => 'sent_at', 'label' => 'Enviada', 'type' => 'datetime'],
            ['key' => 'accepted_at', 'label' => 'Aceptada', 'type' => 'datetime'],
            ['key' => 'rejected_at', 'label' => 'Rechazada', 'type' => 'datetime'],
            ['key' => 'createdBy.name', 'label' => 'Elaboró'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'terms_conditions', 'label' => 'Términos y condiciones', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Fecha', 'type' => 'date'],
        ],
        'children' => [
            ['relation' => 'items', 'label' => 'Partidas', 'title' => 'product_name', 'subtitle' => 'quantity', 'amount' => 'line_total'],
            ['relation' => 'salesOrders', 'label' => 'Pedidos', 'title' => 'order_number', 'subtitle' => 'status', 'status_labels' => $orderStatus, 'limit' => 20],
        ],
    ],

    'deals' => [
        'model'  => Deal::class,
        'group'  => $group,
        'icon'   => 'handshake',
        'with'   => ['stage', 'pipeline', 'owner', 'customer'],
        'order'  => ['created_at', 'desc'],
        'search' => ['folio', 'name', 'company_snapshot', 'contact_snapshot_name', 'contact_snapshot_email', 'contact_snapshot_phone', 'customer.company'],
        'list'   => ['title' => 'name', 'subtitle' => 'company_snapshot', 'status' => 'status', 'amount' => 'amount', 'date' => 'created_at'],
        'status_labels' => $dealStatus,
        'fields' => [
            ['key' => 'folio', 'label' => 'Folio'],
            ['key' => 'pipeline.name', 'label' => 'Pipeline'],
            ['key' => 'stage.name', 'label' => 'Etapa'],
            ['key' => 'amount', 'label' => 'Monto', 'type' => 'money'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'expected_close_date', 'label' => 'Cierre esperado', 'type' => 'date'],
            ['key' => 'closed_at', 'label' => 'Cerrado', 'type' => 'datetime'],
            ['key' => 'owner.name', 'label' => 'Responsable'],
            ['key' => 'customer.company', 'label' => 'Cliente'],
            ['key' => 'contact_snapshot_name', 'label' => 'Contacto'],
            ['key' => 'contact_snapshot_email', 'label' => 'Correo', 'type' => 'email'],
            ['key' => 'contact_snapshot_phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'source', 'label' => 'Origen'],
            ['key' => 'lost_reason', 'label' => 'Motivo de pérdida', 'type' => 'longtext'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
        ],
        'children' => [
            ['relation' => 'quotes', 'label' => 'Cotizaciones', 'title' => 'quote_number', 'subtitle' => 'status', 'amount' => 'total', 'status_labels' => $quoteStatus, 'limit' => 20],
        ],
    ],

    'pipeline' => [
        'model'  => Pipeline::class,
        'group'  => $group,
        'icon'   => 'view_kanban',
        'label'  => 'Pipelines',
        'order'  => ['name', 'asc'],
        'search' => ['name'],
        'list'   => ['title' => 'name', 'status' => 'channel'],
        'status_labels' => [Pipeline::CHANNEL_DEALS => 'Negocios', Pipeline::CHANNEL_WHATSAPP => 'Chats'],
        'fields' => [
            ['key' => 'channel', 'label' => 'Tipo', 'type' => 'status'],
            ['key' => 'is_active', 'label' => 'Activo', 'type' => 'bool'],
            ['key' => 'is_default', 'label' => 'Predeterminado', 'type' => 'bool'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'date'],
        ],
        'children' => [
            ['relation' => 'stages', 'label' => 'Etapas', 'title' => 'name', 'limit' => 50],
        ],
    ],

    'sales-orders' => [
        'model'  => SalesOrder::class,
        'group'  => $group,
        'icon'   => 'shopping_bag',
        'with'   => ['customer', 'quote', 'createdBy'],
        'order'  => ['created_at', 'desc'],
        'search' => ['order_number', 'customer.company', 'customer.first_name', 'quote.quote_number'],
        'list'   => ['title' => 'order_number', 'subtitle' => 'customer.company', 'status' => 'status', 'date' => 'created_at'],
        'status_labels' => $orderStatus,
        'fields' => [
            ['key' => 'customer.company', 'label' => 'Cliente'],
            ['key' => 'quote.quote_number', 'label' => 'Cotización'],
            ['key' => 'quote.total', 'label' => 'Total de la cotización', 'type' => 'money'],
            ['key' => 'createdBy.name', 'label' => 'Creado por'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Fecha', 'type' => 'date'],
        ],
        'children' => [
            ['relation' => 'items', 'label' => 'Productos', 'title' => 'product_name', 'subtitle' => 'quantity_ordered'],
        ],
    ],

    'sales-products' => [
        'model'  => Products::class,
        'group'  => $group,
        'icon'   => 'inventory_2',
        'with'   => ['brand', 'category'],
        'order'  => ['name', 'asc'],
        'search' => ['name', 'sku', 'model', 'brand.name'],
        'list'   => ['title' => 'name', 'subtitle' => 'sku', 'status' => 'availability', 'amount' => 'price'],
        'status_labels' => ['available' => 'Disponible', 'out_of_stock' => 'Agotado', 'on_order' => 'Sobre pedido', 'discontinued' => 'Descontinuado'],
        'fields' => [
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'model', 'label' => 'Modelo'],
            ['key' => 'brand.name', 'label' => 'Marca'],
            ['key' => 'category.name', 'label' => 'Categoría'],
            ['key' => 'cover_image_url', 'label' => 'Imagen', 'type' => 'image'],
            ['key' => 'short_description', 'label' => 'Descripción corta', 'type' => 'longtext'],
            ['key' => 'price', 'label' => 'Precio', 'type' => 'money'],
            ['key' => 'compare_price', 'label' => 'Precio de comparación', 'type' => 'money'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'price_includes_tax', 'label' => 'Precio incluye IVA', 'type' => 'bool'],
            ['key' => 'shipping_cost', 'label' => 'Costo de envío', 'type' => 'money'],
            ['key' => 'free_shipping_threshold', 'label' => 'Envío gratis desde', 'type' => 'money'],
            ['key' => 'stock', 'label' => 'Existencia', 'type' => 'number'],
            ['key' => 'stock_unit', 'label' => 'Unidad'],
            ['key' => 'reorder_point', 'label' => 'Punto de reorden', 'type' => 'number'],
            ['key' => 'availability', 'label' => 'Disponibilidad', 'type' => 'status'],
            ['key' => 'lead_time_text', 'label' => 'Tiempo de entrega'],
            ['key' => 'weight', 'label' => 'Peso', 'type' => 'number'],
            ['key' => 'is_active', 'label' => 'Activo', 'type' => 'bool'],
            ['key' => 'publish_on_website', 'label' => 'Publicado en la web', 'type' => 'bool'],
            ['key' => 'accepts_msi', 'label' => 'Acepta MSI', 'type' => 'bool'],
        ],
    ],

    'leads-inbox' => [
        'model'  => Lead::class,
        'group'  => $group,
        'icon'   => 'inbox',
        'with'   => ['assignee', 'customer'],
        // Conversaciones cerradas en la bandeja no se listan (vuelven cuando el cliente escribe).
        'scopes' => ['inboxActive'],
        'order'  => ['last_activity_at', 'desc'],
        'search' => ['contact_name', 'contact_company', 'contact_phone', 'contact_whatsapp', 'contact_email', 'utm_campaign'],
        'list'   => ['title' => 'display_name', 'subtitle' => 'contact_company', 'status' => 'status', 'date' => 'last_activity_at'],
        'status_labels' => Lead::STATUSES,
        'fields' => [
            ['key' => 'source_label', 'label' => 'Canal'],
            ['key' => 'contact_name', 'label' => 'Contacto'],
            ['key' => 'contact_company', 'label' => 'Empresa'],
            ['key' => 'contact_phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'contact_whatsapp', 'label' => 'WhatsApp', 'type' => 'phone'],
            ['key' => 'contact_email', 'label' => 'Correo', 'type' => 'email'],
            ['key' => 'contact_website', 'label' => 'Sitio web', 'type' => 'url'],
            ['key' => 'assignee.name', 'label' => 'Responsable'],
            ['key' => 'customer.company', 'label' => 'Cliente'],
            ['key' => 'utm_source', 'label' => 'Fuente (UTM)'],
            ['key' => 'utm_medium', 'label' => 'Medio (UTM)'],
            ['key' => 'utm_campaign', 'label' => 'Campaña (UTM)'],
            ['key' => 'first_contact_at', 'label' => 'Primer contacto', 'type' => 'datetime'],
            ['key' => 'last_activity_at', 'label' => 'Última actividad', 'type' => 'datetime'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'deals', 'label' => 'Negocios', 'title' => 'name', 'subtitle' => 'status', 'amount' => 'amount', 'status_labels' => $dealStatus, 'limit' => 20],
            ['relation' => 'noteEntries', 'label' => 'Notas', 'title' => 'body', 'subtitle' => 'created_at', 'limit' => 30],
            ['relation' => 'calls', 'label' => 'Llamadas', 'title' => 'started_at', 'subtitle' => 'status', 'limit' => 30],
        ],
    ],

    // Tarjetas del kanban del Embudo de Venta: conversaciones de WhatsApp abiertas en una etapa.
    'sales-funnel' => [
        'model'  => WhatsappConversation::class,
        'group'  => $group,
        'icon'   => 'filter_alt',
        'with'   => ['customer', 'stage', 'pipeline', 'assignedUser', 'deal'],
        'where'  => [['status', 'open'], ['pipeline_stage_id', '!=', null]],
        'order'  => ['last_message_at', 'desc'],
        'search' => ['contact_phone', 'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'contact_phone', 'subtitle' => 'customer.company', 'status' => 'stage.name', 'amount' => 'deal.amount', 'date' => 'last_message_at'],
        'fields' => [
            ['key' => 'pipeline.name', 'label' => 'Embudo'],
            ['key' => 'stage.name', 'label' => 'Etapa'],
            ['key' => 'customer.company', 'label' => 'Empresa'],
            ['key' => 'customer.first_name', 'label' => 'Nombre'],
            ['key' => 'customer.last_name', 'label' => 'Apellidos'],
            ['key' => 'customer.email', 'label' => 'Correo', 'type' => 'email'],
            ['key' => 'contact_phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'assignedUser.name', 'label' => 'Agente'],
            ['key' => 'deal.name', 'label' => 'Negocio'],
            ['key' => 'deal.amount', 'label' => 'Valor del negocio', 'type' => 'money'],
            ['key' => 'unread_count', 'label' => 'Sin leer', 'type' => 'number'],
            ['key' => 'last_message_at', 'label' => 'Último mensaje', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'messages', 'label' => 'Mensajes', 'title' => 'content', 'subtitle' => 'sender_type',
             'status_labels' => $senderLabels, 'limit' => 50],
        ],
    ],

    'abandoned-carts' => [
        'model'  => Cart::class,
        'group'  => $group,
        'icon'   => 'remove_shopping_cart',
        'with'   => ['customer'],
        // Igual que el panel: con productos, sin convertir ni descartar.
        'has'    => ['items'],
        'where_null' => ['dismissed_at', 'converted_to_store_order_id'],
        'order'  => ['last_activity_at', 'desc'],
        'search' => ['contact_name', 'contact_email', 'contact_phone', 'customer.company', 'customer.email'],
        'list'   => ['title' => 'contact_name', 'subtitle' => 'contact_email', 'date' => 'last_activity_at'],
        'fields' => [
            ['key' => 'contact_name', 'label' => 'Contacto'],
            ['key' => 'contact_email', 'label' => 'Correo', 'type' => 'email'],
            ['key' => 'contact_phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'customer.company', 'label' => 'Cliente'],
            ['key' => 'checkout_started_at', 'label' => 'Inició checkout', 'type' => 'datetime'],
            ['key' => 'last_activity_at', 'label' => 'Última actividad', 'type' => 'datetime'],
            ['key' => 'created_at', 'label' => 'Creado', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'items', 'label' => 'Productos', 'title' => 'product.name', 'subtitle' => 'quantity', 'amount' => 'unit_price_snapshot'],
        ],
    ],

    'pool-calculator-leads' => [
        'model'  => PoolCalculatorLead::class,
        'group'  => $group,
        'icon'   => 'pool',
        'with'   => ['adVisit', 'matchedQuote'],
        'order'  => ['created_at', 'desc'],
        'search' => ['ref'],
        'list'   => ['title' => 'ref', 'subtitle' => 'matchedQuote.quote_number', 'status' => 'status', 'date' => 'created_at'],
        'status_labels' => ['nuevo' => 'Nuevo', 'contactado' => 'Contactado', 'cotizado' => 'Cotizado', 'descartado' => 'Descartado'],
        'fields' => [
            ['key' => 'ref', 'label' => 'Referencia'],
            ['key' => 'adVisit.identifier_kind', 'label' => 'Origen del anuncio'],
            ['key' => 'adVisit.utm_campaign', 'label' => 'Campaña (UTM)'],
            ['key' => 'matchedQuote.quote_number', 'label' => 'Cotización vinculada'],
            ['key' => 'matchedQuote.guest_company', 'label' => 'Empresa de la cotización'],
            ['key' => 'matchedQuote.total', 'label' => 'Total de la cotización', 'type' => 'money'],
            ['key' => 'created_at', 'label' => 'Fecha', 'type' => 'datetime'],
        ],
    ],

    'whatsapp' => [
        'model'  => WhatsappConversation::class,
        'group'  => $group,
        'icon'   => 'chat',
        'label'  => 'Conversaciones de WhatsApp',
        'with'   => ['customer', 'account', 'assignedUser', 'stage'],
        'order'  => ['last_message_at', 'desc'],
        'search' => ['contact_phone', 'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'contact_phone', 'subtitle' => 'customer.company', 'status' => 'status', 'date' => 'last_message_at'],
        'status_labels' => $conversationStatus,
        'fields' => [
            ['key' => 'customer.company', 'label' => 'Empresa'],
            ['key' => 'customer.first_name', 'label' => 'Nombre'],
            ['key' => 'customer.last_name', 'label' => 'Apellidos'],
            ['key' => 'contact_phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'account.name', 'label' => 'Cuenta de WhatsApp'],
            ['key' => 'assignedUser.name', 'label' => 'Agente'],
            ['key' => 'stage.name', 'label' => 'Etapa del embudo'],
            ['key' => 'unread_count', 'label' => 'Sin leer', 'type' => 'number'],
            ['key' => 'started_at', 'label' => 'Inicio', 'type' => 'datetime'],
            ['key' => 'last_message_at', 'label' => 'Último mensaje', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'messages', 'label' => 'Mensajes', 'title' => 'content', 'subtitle' => 'sender_type',
             'status_labels' => $senderLabels, 'limit' => 50],
        ],
    ],

    'email-marketing' => [
        'model'  => EmailCampaign::class,
        'group'  => $group,
        'icon'   => 'mail',
        'label'  => 'Campañas de correo',
        'with'   => ['template', 'list'],
        'order'  => ['created_at', 'desc'],
        'search' => ['name', 'template.subject', 'list.name'],
        'list'   => ['title' => 'name', 'subtitle' => 'list.name', 'status' => 'status', 'date' => 'created_at'],
        'status_labels' => ['draft' => 'Borrador', 'scheduled' => 'Programada', 'sending' => 'Enviando', 'sent' => 'Enviada'],
        'fields' => [
            ['key' => 'template.name', 'label' => 'Plantilla'],
            ['key' => 'template.subject', 'label' => 'Asunto'],
            ['key' => 'list.name', 'label' => 'Lista'],
            ['key' => 'scheduled_at', 'label' => 'Programada para', 'type' => 'datetime'],
            ['key' => 'sent_at', 'label' => 'Enviada', 'type' => 'datetime'],
            ['key' => 'ab_split_percent', 'label' => 'Reparto A/B (%)', 'type' => 'number'],
            ['key' => 'created_at', 'label' => 'Creada', 'type' => 'date'],
        ],
    ],

    'google-conversions' => [
        'model'  => GoogleConversionUpload::class,
        'group'  => $group,
        'icon'   => 'insights',
        'with'   => ['lead', 'deal'],
        'order'  => ['created_at', 'desc'],
        'search' => ['order_id', 'lead.contact_name', 'deal.folio'],
        'list'   => ['title' => 'order_id', 'subtitle' => 'action_label', 'status' => 'status', 'amount' => 'conversion_value', 'date' => 'conversion_date_time'],
        'status_labels' => GoogleConversionUpload::STATUSES,
        'fields' => [
            ['key' => 'action_label', 'label' => 'Acción'],
            ['key' => 'operation_label', 'label' => 'Operación'],
            ['key' => 'conversion_value', 'label' => 'Valor', 'type' => 'money'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'identifier_type', 'label' => 'Tipo de identificador'],
            ['key' => 'identifier', 'label' => 'Identificador'],
            ['key' => 'lead.display_name', 'label' => 'Lead'],
            ['key' => 'deal.folio', 'label' => 'Negocio'],
            ['key' => 'conversion_date_time', 'label' => 'Fecha de conversión', 'type' => 'datetime'],
            ['key' => 'click_at', 'label' => 'Clic', 'type' => 'datetime'],
            ['key' => 'gclid_expires_at', 'label' => 'Vence GCLID', 'type' => 'date'],
            ['key' => 'attempts', 'label' => 'Intentos', 'type' => 'number'],
            ['key' => 'sent_at', 'label' => 'Enviada', 'type' => 'datetime'],
            ['key' => 'next_attempt_at', 'label' => 'Siguiente intento', 'type' => 'datetime'],
            ['key' => 'last_error', 'label' => 'Último error', 'type' => 'longtext'],
        ],
    ],

    'ad-tracking' => [
        'model'  => AdVisit::class,
        'group'  => $group,
        'icon'   => 'ads_click',
        'order'  => ['last_seen_at', 'desc'],
        'search' => ['utm_campaign', 'utm_source', 'first_utm_campaign', 'gclid', 'visitor_uuid'],
        'list'   => ['title' => 'utm_source', 'subtitle' => 'utm_campaign', 'date' => 'last_seen_at'],
        'fields' => [
            ['key' => 'identifier_kind', 'label' => 'Tipo de clic'],
            ['key' => 'primary_click_id', 'label' => 'ID de clic'],
            ['key' => 'utm_source', 'label' => 'Fuente (UTM)'],
            ['key' => 'utm_medium', 'label' => 'Medio (UTM)'],
            ['key' => 'utm_campaign', 'label' => 'Campaña (UTM)'],
            ['key' => 'utm_term', 'label' => 'Palabra clave (UTM)'],
            ['key' => 'landing_url', 'label' => 'Página de llegada', 'type' => 'url'],
            ['key' => 'first_utm_campaign', 'label' => 'Primera campaña'],
            ['key' => 'first_landing_url', 'label' => 'Primera página de llegada', 'type' => 'url'],
            ['key' => 'first_seen_at', 'label' => 'Primera visita', 'type' => 'datetime'],
            ['key' => 'last_seen_at', 'label' => 'Última visita', 'type' => 'datetime'],
            ['key' => 'expires_at', 'label' => 'Vence atribución', 'type' => 'date'],
        ],
        'children' => [
            ['relation' => 'events', 'label' => 'Eventos', 'title' => 'url', 'subtitle' => 'event_type', 'limit' => 50,
             'status_labels' => [
                 'page_view' => 'Vista de página', 'whatsapp_click' => 'Clic en WhatsApp', 'add_to_cart' => 'Agregó al carrito',
                 'cart_abandoned' => 'Carrito abandonado', 'quote_start' => 'Inició cotización',
                 'checkout_start' => 'Inició checkout', 'purchase' => 'Compra completada',
             ]],
        ],
    ],
];
