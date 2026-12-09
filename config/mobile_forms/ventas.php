<?php

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Products;
use App\Models\Project;
use App\Models\Quote;
use App\Models\QuoteTerm;
use App\Models\SalesOrderItem;
use App\Models\ServicePage;
use App\Models\User;
use App\Services\Mobile\Forms\Adapters\Ventas\AbandonedCartAdapter;
use App\Services\Mobile\Forms\Adapters\Ventas\DealAdapter;
use App\Services\Mobile\Forms\Adapters\Ventas\LeadInboxAdapter;
use App\Services\Mobile\Forms\Adapters\Ventas\PoolCalculatorLeadAdapter;
use App\Services\Mobile\Forms\Adapters\Ventas\QuoteAdapter;
use App\Services\Mobile\Forms\Adapters\Ventas\SalesFunnelAdapter;
use App\Services\Mobile\Forms\Adapters\Ventas\SalesOrderAdapter;

/*
| Escrituras de la app móvil — grupo «Ventas y CRM».
| Contrato: docs/api-movil-escrituras.md. Detalle por módulo: docs/api-movil-modulos/ventas.md.
|
| No se declaran (solo lectura en la app):
|  - pipeline: es configuración compartida (etapas, required_fields, reasignaciones
|    en bloque sin historial). Solo se edita en el panel.
|  - sales-products: tabla de consulta; las vistas personales del panel no aplican a la app.
*/

// Catálogos compartidos (campos `relation`).
$customers = [
    'model' => Customer::class, 'label' => ['company', 'first_name', 'last_name'], 'subtitle' => 'email',
    'search' => ['company', 'first_name', 'last_name', 'email', 'phone'],
    'where' => [['status', '=', 'active']], 'order' => ['first_name', 'asc'],
];
// users.name ya no existe: se usa first_name / last_name.
$users = [
    'model' => User::class, 'label' => ['first_name', 'last_name'], 'subtitle' => 'position',
    'search' => ['first_name', 'last_name'], 'where' => [['status', '=', 'active']], 'order' => ['first_name', 'asc'],
];
$currency = [['value' => 'MXN', 'label' => 'MXN'], ['value' => 'USD', 'label' => 'USD']];

$optionsOf = fn (array $map) => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($map), $map);

return [

    // ── Cotizaciones ────────────────────────────────────────────────────
    'quotes' => [
        'adapter' => QuoteAdapter::class,
        'fields' => [
            ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation', 'required' => true, 'section' => 'Cliente',
             'source' => $customers,
             'help' => 'Los datos del receptor que dejes vacíos se toman del cliente.'],
            ['key' => 'guest_name', 'label' => 'Receptor', 'type' => 'text', 'max' => 180, 'section' => 'Cliente'],
            ['key' => 'guest_company', 'label' => 'Empresa', 'type' => 'text', 'max' => 255, 'section' => 'Cliente'],
            ['key' => 'guest_email', 'label' => 'Correo', 'type' => 'email', 'max' => 255, 'section' => 'Cliente'],
            ['key' => 'guest_phone', 'label' => 'Teléfono', 'type' => 'phone', 'max' => 30, 'section' => 'Cliente'],
            ['key' => 'guest_rfc', 'label' => 'RFC', 'type' => 'text', 'max' => 20, 'section' => 'Cliente'],

            ['key' => 'currency', 'label' => 'Moneda', 'type' => 'select', 'required' => true, 'default' => 'MXN', 'options' => $currency, 'section' => 'Moneda y configuración'],
            ['key' => 'exchange_rate', 'label' => 'Tipo de cambio (USD→MXN)', 'type' => 'number', 'min' => 0.01, 'step' => 0.0001, 'section' => 'Moneda y configuración',
             'help' => 'Vacío = el tipo de cambio vigente del sistema.'],
            ['key' => 'tax_rate', 'label' => 'IVA (%)', 'type' => 'percent', 'min' => 0, 'max' => 100, 'default' => 16, 'section' => 'Moneda y configuración'],
            ['key' => 'isr_retention_rate', 'label' => 'Retención ISR (%)', 'type' => 'percent', 'min' => 0, 'max' => 100, 'section' => 'Moneda y configuración',
             'help' => 'Solo si el cliente es persona moral.'],
            ['key' => 'discount_total', 'label' => 'Descuento global', 'type' => 'money', 'min' => 0, 'section' => 'Moneda y configuración'],
            ['key' => 'valid_until', 'label' => 'Vigencia', 'type' => 'date', 'section' => 'Moneda y configuración'],
            ['key' => 'delivery_time', 'label' => 'Tiempo de entrega', 'type' => 'text', 'max' => 150, 'section' => 'Moneda y configuración',
             'help' => 'Texto libre, p. ej. «Inmediato» o «1 a 2 semanas».'],

            ['key' => 'items', 'label' => 'Partidas', 'type' => 'lines', 'min' => 1, 'section' => 'Partidas',
             'help' => 'Producto, servicio o texto libre. Los importes y totales los calcula el servidor.',
             'fields' => [
                 ['key' => 'product_id', 'label' => 'Producto', 'type' => 'relation',
                  'source' => ['callback' => [QuoteAdapter::class, 'productOptions'], 'model' => Products::class, 'label' => ['name'], 'subtitle' => 'sku',
                               'search' => ['name', 'sku'], 'where' => [['is_active', '=', 1]], 'order' => ['name', 'asc']],
                  'help' => 'Cada opción trae «price»: precio sugerido sin IVA en la moneda del documento (manda ?currency=&exchange_rate= al catálogo).'],
                 ['key' => 'service_page_id', 'label' => 'Servicio', 'type' => 'relation',
                  'source' => ['model' => ServicePage::class, 'label' => ['name'], 'search' => ['name'],
                               'where' => [['is_active', '=', 1], ['page_type', '=', ServicePage::TYPE_SERVICE]], 'order' => ['name', 'asc']]],
                 ['key' => 'product_name', 'label' => 'Concepto', 'type' => 'text', 'max' => 255,
                  'help' => 'Obligatorio en texto libre; con producto o servicio se toma su nombre si va vacío.'],
                 ['key' => 'product_sku', 'label' => 'SKU', 'type' => 'text', 'max' => 100],
                 ['key' => 'quantity', 'label' => 'Cantidad', 'type' => 'integer', 'required' => true, 'min' => 1, 'default' => 1],
                 ['key' => 'unit_price', 'label' => 'Precio unitario (sin IVA)', 'type' => 'money', 'required' => true, 'min' => 0],
                 ['key' => 'discount_percent', 'label' => 'Descuento (%)', 'type' => 'percent', 'min' => 0, 'max' => 100],
                 ['key' => 'notes', 'label' => 'Descripción', 'type' => 'longtext'],
                 ['key' => 'delivery_time', 'label' => 'Entrega', 'type' => 'text', 'max' => 150,
                  'help' => 'Tiempo de entrega de la partida. Si no se manda: en una edición se conserva el anterior y en un alta se toma el estimado del producto.'],
             ]],

            ['key' => 'term_ids', 'label' => 'Términos y condiciones', 'type' => 'relation', 'multiple' => true, 'section' => 'Términos',
             'source' => ['model' => QuoteTerm::class, 'label' => ['title'], 'subtitle' => 'applies_to', 'search' => ['title'],
                          'where' => [['is_active', '=', 1]], 'order' => ['sort_order', 'asc']],
             'help' => 'Si no eliges, al crear se usan los términos marcados como predeterminados.'],
            ['key' => 'terms_custom', 'label' => 'Términos adicionales', 'type' => 'longtext', 'max' => 20000, 'section' => 'Términos'],

            ['key' => 'notes', 'label' => 'Notas (se imprimen en el PDF)', 'type' => 'longtext', 'section' => 'Otros'],
            ['key' => 'service_page_id', 'label' => 'Servicio ID', 'type' => 'relation', 'section' => 'Otros',
             'source' => ['model' => ServicePage::class, 'label' => ['name'], 'search' => ['name'],
                          'where' => [['is_active', '=', 1], ['page_type', '=', ServicePage::TYPE_SERVICE]], 'order' => ['name', 'asc']],
             'help' => 'Obligatorio con partidas de servicio cuando el modo nuevo de servicios está activo.'],
            ['key' => 'project_id', 'label' => 'Proyecto', 'type' => 'relation', 'section' => 'Otros',
             'source' => ['model' => Project::class, 'label' => ['project_number', 'name'], 'search' => ['project_number', 'name'],
                          'where' => [['status', '!=', 'cerrado']], 'order' => ['created_at', 'desc']]],
            ['key' => 'deal_id', 'label' => 'Negocio', 'type' => 'relation', 'section' => 'Otros', 'readonly_on_update' => true,
             'source' => ['model' => Deal::class, 'label' => ['folio', 'name'], 'subtitle' => 'company_snapshot',
                          'search' => ['folio', 'name', 'company_snapshot'], 'where' => [['status', '=', 'open']], 'order' => ['created_at', 'desc']],
             'help' => 'Al ligarla, el monto y la moneda del negocio pasan a ser los de esta cotización.'],
        ],
        // Folio COT y totales los genera el servidor (la app muestra un folio provisional).
        'create' => ['offline' => 'validate'],
        'update' => ['offline' => 'validate'],
        'actions' => [
            'mark_sent' => [
                'label' => 'Marcar como enviada', 'icon' => 'mark_email_read', 'permission' => 'edit',
                'offline' => 'validate', 'visible_when' => ['status' => ['draft', 'sent', 'expired']],
            ],
            'mark_rejected' => [
                'label' => 'Marcar como rechazada', 'icon' => 'thumb_down', 'permission' => 'edit',
                'offline' => 'validate', 'danger' => true, 'confirm' => '¿Marcar la cotización como rechazada?',
                'visible_when' => ['status' => ['draft', 'sent', 'expired']],
            ],
            'send_email' => [
                'label' => 'Enviar por correo', 'icon' => 'send', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Se enviará el PDF de la cotización al correo del cliente.',
            ],
            'accept' => [
                'label' => 'Aceptar', 'icon' => 'task_alt', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Al aceptarla se genera el pedido con las partidas de producto.',
                'visible_when' => ['status' => ['draft', 'sent', 'expired']],
            ],
        ],
    ],

    // ── Pedidos (no hay alta: nacen al aceptar una cotización) ──────────
    'sales-orders' => [
        'adapter' => SalesOrderAdapter::class,
        'fields' => [],
        'actions' => [
            'register_delivery' => [
                'label' => 'Registrar entrega', 'icon' => 'local_shipping', 'permission' => 'edit', 'offline' => 'validate',
                // Cada entrega cambia el pedido (estatus): sin chequeo de versión, para que varias
                // entregas encoladas no choquen entre sí. El adaptador revalida pendiente y cancelado.
                'check_version' => false,
                'confirm' => 'Se descontará la existencia del almacén predeterminado.',
                'visible_when' => ['status' => ['pendiente', 'en_preparacion', 'parcialmente_entregado']],
                'fields' => [
                    // Solo partidas de ESTE pedido (catálogo dependiente; values.items trae el pendiente).
                    ['key' => 'item_id', 'label' => 'Partida', 'type' => 'relation', 'required' => true,
                     'source' => ['model' => SalesOrderItem::class, 'label' => ['product_name'], 'subtitle' => 'product_sku',
                                  'search' => ['product_name', 'product_sku'], 'order' => ['sort_order', 'asc'],
                                  'filter_by_record' => ['sales_order_id' => 'id']]],
                    ['key' => 'quantity', 'label' => 'Cantidad entregada', 'type' => 'integer', 'required' => true, 'min' => 1],
                ],
            ],
            'change_status' => [
                'label' => 'Cambiar estado', 'icon' => 'swap_horiz', 'permission' => 'edit', 'offline' => 'validate',
                'fields' => [
                    ['key' => 'status', 'label' => 'Estado', 'type' => 'select', 'required' => true, 'options' => [
                        ['value' => 'pendiente', 'label' => 'Pendiente'],
                        ['value' => 'en_preparacion', 'label' => 'En preparación'],
                        ['value' => 'cancelado', 'label' => 'Cancelado'],
                    ]],
                ],
            ],
            'generate_receivable' => [
                // Decisión del dueño: finanzas todo sin internet. Mismo camino que Cuentas por cobrar
                // con origen pedido (ReceivableAdapter): si el pedido ya tiene CxC → 409 con ella.
                'label' => 'Generar cuenta por cobrar', 'icon' => 'request_page', 'permission' => 'receivables,create', 'offline' => 'validate',
                'check_version' => false,
                'help' => 'Pide el permiso «Cuentas por cobrar · crear» (como el botón del panel).',
                'visible_when' => ['status' => ['pendiente', 'en_preparacion', 'parcialmente_entregado', 'entregado']],
                'fields' => [
                    ['key' => 'credit_days', 'label' => 'Días de crédito', 'type' => 'integer', 'min' => 0, 'max' => 3650, 'default' => 0],
                ],
            ],
        ],
    ],

    // ── Negocios ────────────────────────────────────────────────────────
    'deals' => [
        'adapter' => DealAdapter::class,
        'fields' => [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 255],
            ['key' => 'pipeline_id', 'label' => 'Pipeline', 'type' => 'relation', 'required' => true, 'readonly_on_update' => true,
             'source' => ['model' => Pipeline::class, 'label' => ['name'], 'search' => ['name'],
                          'where' => [['channel', '=', Pipeline::CHANNEL_DEALS]], 'order' => ['name', 'asc']]],
            ['key' => 'pipeline_stage_id', 'label' => 'Etapa inicial', 'type' => 'relation', 'readonly_on_update' => true,
             'source' => ['model' => PipelineStage::class, 'label' => ['name'], 'search' => ['name'], 'order' => ['order', 'asc'],
                          'filter_by_field' => ['pipeline_id' => 'pipeline_id']],
             'help' => 'Vacío = la primera etapa del pipeline. Para cambiarla después usa «Mover de etapa».'],
            ['key' => 'amount', 'label' => 'Monto', 'type' => 'money', 'min' => 0],
            ['key' => 'currency', 'label' => 'Moneda', 'type' => 'select', 'default' => 'MXN', 'options' => $currency],
            ['key' => 'expected_close_date', 'label' => 'Cierre esperado', 'type' => 'date'],
            ['key' => 'owner_id', 'label' => 'Responsable', 'type' => 'relation', 'source' => $users],
            ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation', 'source' => $customers, 'section' => 'Cliente'],
            ['key' => 'company_snapshot', 'label' => 'Empresa', 'type' => 'text', 'max' => 255, 'section' => 'Cliente',
             'visible_when' => ['customer_id' => [null, '']]],
            ['key' => 'contact_snapshot_name', 'label' => 'Contacto', 'type' => 'text', 'max' => 180, 'section' => 'Cliente',
             'visible_when' => ['customer_id' => [null, '']]],
            ['key' => 'contact_snapshot_email', 'label' => 'Correo', 'type' => 'email', 'max' => 255, 'section' => 'Cliente',
             'visible_when' => ['customer_id' => [null, '']]],
            ['key' => 'contact_snapshot_phone', 'label' => 'Teléfono', 'type' => 'phone', 'max' => 30, 'section' => 'Cliente',
             'visible_when' => ['customer_id' => [null, '']]],
            ['key' => 'register_customer', 'label' => 'Registrar como cliente', 'type' => 'bool', 'default' => true, 'section' => 'Cliente',
             'visible_when' => ['customer_id' => [null, '']],
             'help' => 'Crea el cliente con los datos de contacto o lo liga si ya existe uno con ese correo o teléfono.'],
            ['key' => 'source', 'label' => 'Origen', 'type' => 'text', 'max' => 100, 'section' => 'Otros'],
            ['key' => 'lost_reason', 'label' => 'Motivo de pérdida', 'type' => 'longtext', 'section' => 'Otros', 'visible_when' => ['status' => ['lost']]],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'section' => 'Otros'],
        ],
        // Folio NEG lo genera el servidor.
        'create' => ['offline' => 'validate'],
        'update' => ['offline' => 'validate'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar este negocio?'],
        'actions' => [
            'move_stage' => [
                'label' => 'Mover de etapa', 'icon' => 'arrow_forward', 'permission' => 'edit', 'offline' => 'validate',
                'fields' => [
                    // Solo etapas del pipeline del negocio; el servidor lo revalida (y los required_fields).
                    ['key' => 'to_stage_id', 'label' => 'Etapa', 'type' => 'relation', 'required' => true,
                     'source' => ['model' => PipelineStage::class, 'label' => ['name'], 'search' => ['name'], 'order' => ['order', 'asc'],
                                  'filter_by_record' => ['pipeline_id' => 'pipeline_id']]],
                ],
            ],
        ],
    ],

    // ── Embudo de Venta v2 (tarjetas = conversaciones de WhatsApp) ──────
    'sales-funnel' => [
        'adapter' => SalesFunnelAdapter::class,
        'online_only' => true,
        'fields' => [],
        'actions' => [
            'move_stage' => [
                'label' => 'Mover de etapa', 'icon' => 'arrow_forward', 'permission' => 'edit', 'offline' => 'online',
                'fields' => [
                    ['key' => 'to_stage_id', 'label' => 'Etapa', 'type' => 'relation', 'required' => true,
                     'source' => ['model' => PipelineStage::class, 'label' => ['name'], 'search' => ['name'], 'order' => ['order', 'asc']]],
                ],
            ],
            'reassign_agent' => [
                'label' => 'Reasignar agente', 'icon' => 'support_agent', 'permission' => 'edit', 'offline' => 'online',
                'fields' => [
                    ['key' => 'assigned_user_id', 'label' => 'Agente', 'type' => 'relation', 'source' => $users,
                     'help' => 'Vacío = sin agente.'],
                ],
            ],
        ],
    ],

    // ── Bandeja de leads ────────────────────────────────────────────────
    'leads-inbox' => [
        'adapter' => LeadInboxAdapter::class,
        'fields' => [
            ['key' => 'name', 'label' => 'Contacto', 'type' => 'text', 'max' => 150],
            ['key' => 'company', 'label' => 'Empresa', 'type' => 'text', 'max' => 150],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone', 'max' => 40, 'help' => 'Captura al menos un teléfono o un correo.'],
            ['key' => 'whatsapp', 'label' => 'WhatsApp', 'type' => 'phone', 'max' => 40, 'help' => 'Vacío = el mismo teléfono.'],
            ['key' => 'email', 'label' => 'Correo', 'type' => 'email', 'max' => 150],
            ['key' => 'website', 'label' => 'Sitio web', 'type' => 'text', 'max' => 255],
            ['key' => 'source', 'label' => 'Canal', 'type' => 'select', 'default' => 'manual', 'readonly_on_update' => true,
             'options' => $optionsOf(\App\Models\Lead::SOURCES)],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 2000],
        ],
        'create' => ['offline' => 'validate'],
        'update' => ['offline' => 'validate'],
        'actions' => [
            'add_note' => [
                'label' => 'Nota interna', 'icon' => 'sticky_note_2', 'permission' => 'create', 'offline' => 'validate',
                'fields' => [['key' => 'body', 'label' => 'Nota', 'type' => 'longtext', 'required' => true, 'max' => 2000]],
            ],
            'add_task' => [
                'label' => 'Próxima tarea', 'icon' => 'add_task', 'permission' => 'edit', 'offline' => 'validate',
                'fields' => [
                    ['key' => 'title', 'label' => 'Tarea', 'type' => 'text', 'required' => true, 'max' => 255],
                    ['key' => 'assigned_to', 'label' => 'Responsable', 'type' => 'relation', 'required' => true, 'source' => $users],
                    ['key' => 'type', 'label' => 'Tipo', 'type' => 'select', 'options' => $optionsOf(\App\Models\Task::TYPES)],
                    ['key' => 'priority', 'label' => 'Prioridad', 'type' => 'select', 'options' => $optionsOf(\App\Models\Task::PRIORITIES)],
                    ['key' => 'due_at', 'label' => 'Vence', 'type' => 'datetime'],
                    ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
                ],
            ],
            'assign' => [
                'label' => 'Asignar', 'icon' => 'person_add', 'permission' => 'edit', 'offline' => 'validate',
                'fields' => [['key' => 'assigned_to', 'label' => 'Responsable', 'type' => 'relation', 'source' => $users, 'help' => 'Vacío = sin responsable.']],
            ],
            'change_stage' => [
                'label' => 'Cambiar etapa', 'icon' => 'view_kanban', 'permission' => 'edit', 'offline' => 'validate',
                'fields' => [
                    ['key' => 'pipeline_stage_id', 'label' => 'Etapa del Embudo de Venta', 'type' => 'relation', 'required' => true,
                     'source' => ['model' => PipelineStage::class, 'label' => ['name'], 'search' => ['name'], 'order' => ['order', 'asc']]],
                ],
            ],
            'convert_to_deal' => [
                'label' => 'Convertir en negocio', 'icon' => 'handshake', 'permission' => 'edit', 'offline' => 'online',
                'help' => 'Requiere además el permiso «Negocios · crear».',
                'confirm' => 'Se creará un negocio en el pipeline predeterminado y el lead pasará a «Calificado».',
                'visible_when' => ['status' => ['nuevo', 'contactado', 'calificado']],
            ],
            'add_as_customer' => [
                'label' => 'Agregar como cliente', 'icon' => 'person_add_alt', 'permission' => 'edit', 'offline' => 'online',
                'help' => 'Requiere además el permiso «Clientes · crear».',
                'confirm' => 'Se creará el cliente con los datos del lead (o se ligará al que ya exista).',
            ],
        ],
    ],

    // ── Carritos abandonados ────────────────────────────────────────────
    'abandoned-carts' => [
        'adapter' => AbandonedCartAdapter::class,
        'fields' => [],
        'actions' => [
            'dismiss' => [
                'label' => 'Descartar', 'icon' => 'delete_sweep', 'permission' => 'edit', 'offline' => 'full', 'danger' => true,
                'confirm' => '¿Descartar este carrito? Ya no aparecerá en la lista.',
            ],
        ],
    ],

    // ── Leads de la calculadora de alberca ──────────────────────────────
    'pool-calculator-leads' => [
        'adapter' => PoolCalculatorLeadAdapter::class,
        'fields' => [],
        'actions' => [
            'link_quote' => [
                'label' => 'Vincular a cotización', 'icon' => 'link', 'permission' => 'edit', 'offline' => 'validate',
                'fields' => [
                    ['key' => 'quote_id', 'label' => 'Cotización', 'type' => 'relation', 'required' => true,
                     'source' => ['model' => Quote::class, 'label' => ['quote_number'], 'subtitle' => 'guest_company',
                                  'search' => ['quote_number', 'guest_company', 'guest_name'],
                                  'where' => [['status', '=', 'accepted']], 'order' => ['id', 'desc']]],
                ],
            ],
        ],
    ],
];
