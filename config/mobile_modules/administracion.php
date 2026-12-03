<?php

use App\Models\Goal;
use App\Models\Payable;
use App\Models\Payment;
use App\Models\Receivable;
use App\Models\Report;
use App\Models\SystemLog;
use App\Models\TechnicalService;
use App\Models\Workflow;

/*
| Módulos de consulta de la app móvil — grupos «Finanzas» y «Administración».
| Formato: ver App\Services\Mobile\ModuleCatalog.
| Verificar con: php artisan mobile:modules-check
|
| Omitidos a propósito: dashboard y statistics (páginas de indicadores sin un
| modelo propio que listar). La configuración sensible (credentials, settings,
| erp-settings, devops) vive en sistema.php y solo la ve un administrador; seo nunca.
|
| Nota: status_labels es un solo mapa por módulo; lo usan list.status y los
| campos de tipo 'status', así que aquí se mezclan claves de varias columnas
| (estatus, origen, dirección…) cuando no chocan entre sí.
*/

// Estatus de CXC/CXP (HasPaymentBalance::statusLabel).
$docStatus = [
    'pendiente' => 'Pendiente',
    'parcial'   => 'Parcial',
    'pagada'    => 'Pagada',
    'vencida'   => 'Vencida',
    'cancelada' => 'Cancelada',
];

// Estatus de pagos (Payment::statusLabel).
$paymentStatus = [
    'pendiente'  => 'Pendiente',
    'aplicado'   => 'Aplicado',
    'conciliado' => 'Conciliado',
    'cancelado'  => 'Cancelado',
];

return [
    // ── Finanzas ────────────────────────────────────────────────────────────
    'receivables' => [
        'model'  => Receivable::class,
        'group'  => 'Finanzas',
        'icon'   => 'request_page',
        'with'   => ['customer', 'createdBy'],
        'order'  => ['issue_date', 'desc'],
        'search' => ['number', 'notes', 'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'number', 'subtitle' => 'customer.company', 'status' => 'status',
                     'amount' => 'balance', 'date' => 'due_date'],
        'status_labels' => $docStatus + [
            // Origen (Receivable::sourceLabel)
            'sales_order' => 'Pedido',
            'quote'       => 'Cotización',
            'project'     => 'Proyecto',
            'store_order' => 'Orden de tienda',
        ],
        'fields' => [
            ['key' => 'customer.company', 'label' => 'Cliente'],
            ['key' => 'customer.first_name', 'label' => 'Contacto'],
            ['key' => 'issue_date', 'label' => 'Emisión', 'type' => 'date'],
            ['key' => 'due_date', 'label' => 'Vencimiento', 'type' => 'date'],
            ['key' => 'credit_days', 'label' => 'Días de crédito', 'type' => 'number'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'exchange_rate', 'label' => 'Tipo de cambio', 'type' => 'number'],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money'],
            ['key' => 'tax_total', 'label' => 'Impuestos', 'type' => 'money'],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money'],
            ['key' => 'paid_amount', 'label' => 'Pagado', 'type' => 'money'],
            ['key' => 'balance', 'label' => 'Saldo', 'type' => 'money'],
            ['key' => 'source_type', 'label' => 'Origen', 'type' => 'status'],
            ['key' => 'source_id', 'label' => 'Documento origen (ID)', 'type' => 'number'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'createdBy.name', 'label' => 'Registrado por'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'applications', 'label' => 'Pagos aplicados', 'title' => 'payment.number',
             'subtitle' => 'payment.status', 'amount' => 'amount_applied', 'status_labels' => $paymentStatus],
        ],
    ],

    'payables' => [
        'model'  => Payable::class,
        'group'  => 'Finanzas',
        'icon'   => 'receipt_long',
        'with'   => ['supplier', 'purchaseOrder', 'createdBy'],
        'order'  => ['issue_date', 'desc'],
        'search' => ['number', 'supplier_invoice', 'notes', 'supplier.company_name', 'supplier.contact_name'],
        'list'   => ['title' => 'number', 'subtitle' => 'supplier.company_name', 'status' => 'status',
                     'amount' => 'balance', 'date' => 'due_date'],
        'status_labels' => $docStatus,
        'fields' => [
            ['key' => 'supplier.company_name', 'label' => 'Proveedor'],
            ['key' => 'supplier.contact_name', 'label' => 'Contacto'],
            ['key' => 'supplier_invoice', 'label' => 'Factura del proveedor'],
            ['key' => 'purchaseOrder.po_number', 'label' => 'Orden de compra'],
            ['key' => 'issue_date', 'label' => 'Emisión', 'type' => 'date'],
            ['key' => 'due_date', 'label' => 'Vencimiento', 'type' => 'date'],
            ['key' => 'credit_days', 'label' => 'Días de crédito', 'type' => 'number'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'exchange_rate', 'label' => 'Tipo de cambio', 'type' => 'number'],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money'],
            ['key' => 'tax_total', 'label' => 'Impuestos', 'type' => 'money'],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money'],
            ['key' => 'paid_amount', 'label' => 'Pagado', 'type' => 'money'],
            ['key' => 'balance', 'label' => 'Saldo', 'type' => 'money'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'createdBy.name', 'label' => 'Registrado por'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'applications', 'label' => 'Pagos aplicados', 'title' => 'payment.number',
             'subtitle' => 'payment.status', 'amount' => 'amount_applied', 'status_labels' => $paymentStatus],
        ],
    ],

    'payments' => [
        'model'  => Payment::class,
        'group'  => 'Finanzas',
        'icon'   => 'payments',
        'with'   => ['customer', 'supplier', 'paymentMethod', 'createdBy'],
        'order'  => ['payment_date', 'desc'],
        'search' => ['number', 'reference', 'notes', 'customer.company', 'customer.first_name', 'supplier.company_name'],
        // El panel muestra cliente o proveedor según la dirección (partyName());
        // el catálogo no admite rutas condicionales, así que en la lista va el
        // método de pago y en el detalle ambos (el vacío se omite).
        'list'   => ['title' => 'number', 'subtitle' => 'paymentMethod.name', 'status' => 'status',
                     'amount' => 'amount', 'date' => 'payment_date'],
        'status_labels' => $paymentStatus + [
            // Dirección (el índice del panel los llama Recibido / Emitido)
            'in'  => 'Recibido (cobro de cliente)',
            'out' => 'Emitido (pago a proveedor)',
        ],
        'fields' => [
            ['key' => 'direction', 'label' => 'Tipo', 'type' => 'status'],
            ['key' => 'customer.company', 'label' => 'Cliente'],
            ['key' => 'supplier.company_name', 'label' => 'Proveedor'],
            ['key' => 'payment_date', 'label' => 'Fecha de pago', 'type' => 'date'],
            ['key' => 'paymentMethod.name', 'label' => 'Método'],
            ['key' => 'reference', 'label' => 'Referencia'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'exchange_rate', 'label' => 'Tipo de cambio', 'type' => 'number'],
            ['key' => 'amount', 'label' => 'Monto', 'type' => 'money'],
            ['key' => 'applied_amount', 'label' => 'Aplicado', 'type' => 'money'],
            ['key' => 'reconciled_at', 'label' => 'Conciliado', 'type' => 'datetime'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'createdBy.name', 'label' => 'Registrado por'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
        ],
        'children' => [
            // PaymentApplication no tiene relación Eloquent al documento
            // (document() es un método), así que se muestra el ID y el tipo.
            ['relation' => 'applications', 'label' => 'Aplicaciones (ID de documento)', 'title' => 'applicable_id',
             'subtitle' => 'applicable_type', 'amount' => 'amount_applied',
             'status_labels' => ['receivable' => 'Cuenta por cobrar', 'payable' => 'Cuenta por pagar']],
        ],
    ],

    // ── Administración ──────────────────────────────────────────────────────
    'audit' => [
        'model'  => SystemLog::class,
        'group'  => 'Administración',
        'icon'   => 'history',
        'label'  => 'Bitácora del sistema',
        'with'   => ['performedBy'],
        // Las consultas de la consola SQL (DevOps) pueden contener datos
        // sensibles: no se exponen. Tampoco IP, user agent ni old/new_value.
        'where'  => [['entity_type', '!=', 'sql']],
        'order'  => ['performed_at', 'desc'],
        'search' => ['entity_type', 'action', 'description', 'performedBy.first_name', 'performedBy.last_name'],
        'list'   => ['title' => 'entity_type', 'subtitle' => 'performedBy.name', 'status' => 'action',
                     'date' => 'performed_at'],
        'status_labels' => [
            'created'              => 'Creado',
            'updated'              => 'Actualizado',
            'deleted'              => 'Eliminado',
            'bulk_block_templates' => 'Bloques masivos',
        ],
        'fields' => [
            ['key' => 'performedBy.name', 'label' => 'Usuario'],
            ['key' => 'action', 'label' => 'Acción', 'type' => 'status'],
            ['key' => 'entity_type', 'label' => 'Entidad'],
            ['key' => 'entity_id', 'label' => 'Registro (ID)', 'type' => 'number'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            ['key' => 'performed_at', 'label' => 'Fecha', 'type' => 'datetime'],
        ],
    ],

    'automations' => [
        'model'  => Workflow::class,
        'group'  => 'Administración',
        'icon'   => 'bolt',
        'with'   => ['creator'],
        'where'  => [['is_template', false]],
        'order'  => ['updated_at', 'desc'],
        'search' => ['name', 'description', 'type'],
        'list'   => ['title' => 'name', 'subtitle' => 'description', 'date' => 'updated_at'],
        'status_labels' => [
            // Tipo de objeto (config/automatable_modules.php)
            'deal'                  => 'Negocio',
            'lead'                  => 'Lead',
            'quote'                 => 'Cotización',
            'sales_order'           => 'Orden de venta',
            'customer'              => 'Cliente',
            'technical_service'     => 'Servicio técnico',
            'service_report'        => 'Reporte de servicio',
            'whatsapp_message'      => 'Mensaje de WhatsApp',
            'whatsapp_conversation' => 'Conversación de WhatsApp',
        ],
        'fields' => [
            ['key' => 'is_active', 'label' => 'Activo', 'type' => 'bool'],
            ['key' => 'type', 'label' => 'Objeto', 'type' => 'status'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            ['key' => 'reenrollment_allowed', 'label' => 'Permite reinscripción', 'type' => 'bool'],
            ['key' => 'creator.name', 'label' => 'Creado por'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
            ['key' => 'updated_at', 'label' => 'Última edición', 'type' => 'datetime'],
        ],
        'children' => [
            // No se expone action_config (puede traer destinos o credenciales).
            ['relation' => 'allSteps', 'label' => 'Pasos', 'title' => 'action_type', 'subtitle' => 'step_type',
             'status_labels' => [
                 'action'    => 'Acción',
                 'wait'      => 'Espera',
                 'condition' => 'Condición',
                 'parallel'  => 'Ramas en paralelo',
                 'join'      => 'Unión de ramas',
                 'end'       => 'Fin',
             ]],
        ],
    ],

    'service-calendar' => [
        'model'  => TechnicalService::class,
        'group'  => 'Administración',
        'icon'   => 'event',
        'with'   => ['customer', 'serviceType', 'project'],
        'where'  => [['service_date', '!=', null]],
        'order'  => ['service_date', 'desc'],
        'search' => ['service_number', 'service_code', 'address', 'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'service_number', 'subtitle' => 'customer_name', 'status' => 'status',
                     'date' => 'service_date'],
        'status_labels' => [
            'draft'       => 'Borrador',
            'scheduled'   => 'Programado',
            'in_progress' => 'En proceso',
            'completed'   => 'Completado',
            'cancelled'   => 'Cancelado',
            // Prioridad
            'normal'      => 'Normal',
            'high'        => 'Alta',
            'urgent'      => 'Urgente',
        ],
        'fields' => [
            ['key' => 'customer_name', 'label' => 'Cliente'],
            ['key' => 'service_date', 'label' => 'Fecha', 'type' => 'date'],
            ['key' => 'service_time', 'label' => 'Hora'],
            ['key' => 'estimated_duration_label', 'label' => 'Duración estimada'],
            ['key' => 'priority', 'label' => 'Prioridad', 'type' => 'status'],
            ['key' => 'serviceType.name', 'label' => 'Tipo de servicio'],
            ['key' => 'project.project_number', 'label' => 'Proyecto'],
            ['key' => 'address', 'label' => 'Dirección', 'type' => 'longtext'],
            ['key' => 'reference', 'label' => 'Referencia'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
        ],
        'children' => [
            ['relation' => 'assignedTechnicians', 'label' => 'Técnicos asignados', 'title' => 'name'],
        ],
    ],

    // Servicios técnicos (órdenes de trabajo de campo). La agenda de la app sigue
    // usando /servicios; esta vista sirve para «Más módulos», /sync y las escrituras.
    'technical-services' => [
        'model'  => TechnicalService::class,
        'group'  => 'Administración',
        'icon'   => 'build',
        'with'   => ['customer', 'serviceType', 'project'],
        'order'  => ['created_at', 'desc'],
        'search' => ['service_number', 'service_code', 'address', 'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'service_number', 'subtitle' => 'customer_name', 'status' => 'status', 'date' => 'service_date'],
        'status_labels' => [
            'draft'       => 'Borrador',
            'scheduled'   => 'Programado',
            'in_progress' => 'En proceso',
            'completed'   => 'Completado',
            'cancelled'   => 'Cancelado',
            'normal'      => 'Normal',
            'high'        => 'Alta',
            'urgent'      => 'Urgente',
        ],
        'fields' => [
            ['key' => 'customer_name', 'label' => 'Cliente'],
            ['key' => 'service_date', 'label' => 'Fecha', 'type' => 'date'],
            ['key' => 'service_time', 'label' => 'Hora'],
            ['key' => 'estimated_duration_label', 'label' => 'Duración estimada'],
            ['key' => 'priority', 'label' => 'Prioridad', 'type' => 'status'],
            ['key' => 'serviceType.name', 'label' => 'Tipo de servicio'],
            ['key' => 'project.project_number', 'label' => 'Proyecto'],
            ['key' => 'address', 'label' => 'Dirección', 'type' => 'longtext'],
            ['key' => 'reference', 'label' => 'Referencia'],
            ['key' => 'location', 'label' => 'Ubicación'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
        ],
        'children' => [
            ['relation' => 'assignedTechnicians', 'label' => 'Técnicos asignados', 'title' => 'name'],
            ['relation' => 'plannedMaterials', 'label' => 'Materiales planeados', 'title' => 'product_name', 'subtitle' => 'quantity'],
        ],
    ],

    // Metas del CRM: permiso `crm-reports` (como GoalController del panel).
    'goals' => [
        'model'      => Goal::class,
        'permission' => 'crm-reports',
        'label'      => 'Metas',
        'group'      => 'Administración',
        'icon'       => 'flag',
        'with'       => ['owner'],
        'order'      => ['period_start', 'desc'],
        'search'     => ['name', 'metric_type'],
        'list'       => ['title' => 'name', 'subtitle' => 'owner.name', 'status' => 'metric_type', 'amount' => 'target_value', 'date' => 'period_start'],
        'status_labels' => [
            'deals_won_amount' => 'Monto de negocios ganados',
            'deals_won_count'  => 'Negocios ganados',
            'emails_sent'      => 'Correos enviados',
        ],
        'fields' => [
            ['key' => 'metric_type', 'label' => 'Métrica', 'type' => 'status'],
            ['key' => 'target_value', 'label' => 'Objetivo', 'type' => 'number'],
            ['key' => 'period_start', 'label' => 'Inicio', 'type' => 'date'],
            ['key' => 'period_end', 'label' => 'Fin', 'type' => 'date'],
            ['key' => 'owner.name', 'label' => 'Responsable'],
        ],
    ],

    'crm-reports' => [
        'model'  => Report::class,
        'group'  => 'Administración',
        'icon'   => 'insights',
        'with'   => ['creator'],
        'order'  => ['created_at', 'desc'],
        'search' => ['name', 'data_source'],
        'list'   => ['title' => 'name', 'subtitle' => 'creator.name', 'status' => 'data_source', 'date' => 'created_at'],
        'status_labels' => [
            'deals'           => 'Negocios',
            'email_campaigns' => 'Campañas de email',
            'workflows'       => 'Workflows',
            'contacts'        => 'Contactos',
            'companies'       => 'Empresas',
            // Tipo de gráfico
            'bar'             => 'Barras',
            'line'            => 'Línea',
            'pie'             => 'Pastel',
            'doughnut'        => 'Dona',
            'table'           => 'Tabla',
        ],
        'fields' => [
            ['key' => 'data_source', 'label' => 'Fuente de datos', 'type' => 'status'],
            ['key' => 'chart_type', 'label' => 'Tipo de gráfico', 'type' => 'status'],
            ['key' => 'is_prebuilt', 'label' => 'Predefinido', 'type' => 'bool'],
            ['key' => 'creator.name', 'label' => 'Creado por'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
        ],
    ],
];
