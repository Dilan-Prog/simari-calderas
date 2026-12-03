<?php

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Services\Mobile\Forms\Adapters\Finanzas\AutomationAdapter;
use App\Services\Mobile\Forms\Adapters\Finanzas\GoalAdapter;
use App\Services\Mobile\Forms\Adapters\Finanzas\PayableAdapter;
use App\Services\Mobile\Forms\Adapters\Finanzas\PaymentAdapter;
use App\Services\Mobile\Forms\Adapters\Finanzas\ReceivableAdapter;

/*
|--------------------------------------------------------------------------
| Escrituras de la app móvil — Finanzas y administración
|--------------------------------------------------------------------------
| Contrato: docs/api-movil-escrituras.md. Detalle: docs/api-movil-modulos/finanzas.md.
|
| Decisión del dueño (anotación 15): Finanzas todo sin internet en modo
| `validate`: la app lo encola y el servidor revalida con FinanceService
| (saldo, estado, moneda); si ya no cuadra responde 409 con los saldos actuales.
|
| Auditoría (`audit`) no se declara: es solo lectura y no se guarda en el teléfono.
| Analíticas (`crm-reports`) tampoco; Metas (`goals`) sí, con el permiso `crm-reports`.
*/

$currency = [['value' => 'MXN', 'label' => 'MXN'], ['value' => 'USD', 'label' => 'USD']];
$openDoc  = ['status' => ['pendiente', 'parcial', 'vencida']];

// Campos de captura de una CxC / CxP (FinanceDocumentController::documentRules).
$docFields = fn (string $origin) => [
    ['key' => 'issue_date', 'label' => 'Fecha de emisión', 'type' => 'date', 'required' => true,
     'visible_when' => ['origin' => ['manual']], 'help' => 'Si se deja vacía se usa la fecha en que se capturó.'],
    ['key' => 'credit_days', 'label' => 'Días de crédito', 'type' => 'integer', 'min' => 0, 'max' => 3650,
     'help' => $origin === 'purchase_order'
        ? 'Vacío: se toman de las condiciones de pago del proveedor.'
        : 'El vencimiento se calcula desde la emisión si no capturas la fecha de vencimiento.'],
    ['key' => 'due_date', 'label' => 'Vencimiento', 'type' => 'date', 'visible_when' => ['origin' => ['manual']]],
    ['key' => 'currency', 'label' => 'Moneda', 'type' => 'select', 'required' => true, 'default' => 'MXN',
     'options' => [['value' => 'MXN', 'label' => 'MXN'], ['value' => 'USD', 'label' => 'USD']],
     'visible_when' => ['origin' => ['manual']]],
    ['key' => 'exchange_rate', 'label' => 'Tipo de cambio', 'type' => 'number', 'step' => 0.0001,
     'visible_when' => ['currency' => ['USD']], 'help' => 'MXN por 1 USD.'],
    ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money', 'required' => true, 'min' => 0,
     'visible_when' => ['origin' => ['manual']], 'section' => 'Importes'],
    ['key' => 'tax_total', 'label' => 'Impuestos', 'type' => 'money', 'min' => 0,
     'visible_when' => ['origin' => ['manual']], 'section' => 'Importes'],
    ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'min' => 0,
     'visible_when' => ['origin' => ['manual']], 'section' => 'Importes',
     'help' => 'Vacío: subtotal + impuestos.'],
    ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 5000, 'section' => 'Otros'],
];

$docActions = [
    'cancel' => [
        'label' => 'Cancelar', 'icon' => 'block', 'permission' => 'edit', 'offline' => 'validate',
        'confirm' => 'El documento quedará cancelado con saldo cero. Si tiene pagos aplicados no se podrá.',
        'visible_when' => $openDoc, 'danger' => true,
    ],
];

$allocationFields = [
    ['key' => 'document_type', 'label' => 'Tipo', 'type' => 'select', 'required' => true,
     'options' => [['value' => 'receivable', 'label' => 'Cuenta por cobrar'], ['value' => 'payable', 'label' => 'Cuenta por pagar']]],
    // Catálogo dependiente: documentos abiertos de la contraparte. En el alta los valores
    // salen del formulario; en «Aplicar» la app manda los del pago (values).
    ['key' => 'document_id', 'label' => 'Documento', 'type' => 'relation', 'required' => true,
     'help' => 'Documento abierto de la misma contraparte (cliente en cobros, proveedor en pagos).',
     'source' => ['callback' => [PaymentAdapter::class, 'openDocumentOptions'],
                  'filter_by_field' => ['document_type', 'direction', 'customer_id', 'supplier_id'],
                  'target_module' => false]],
    ['key' => 'amount', 'label' => 'Monto a aplicar', 'type' => 'money', 'required' => true, 'min' => 0,
     'help' => 'En la moneda del documento.'],
];

return [

    // ── Cuentas por cobrar ─────────────────────────────────────────────────
    'receivables' => [
        'adapter' => ReceivableAdapter::class,
        'fields'  => array_merge([
            ['key' => 'origin', 'label' => 'Origen', 'type' => 'select', 'required' => true, 'default' => 'manual',
             'readonly_on_update' => true,
             'options' => [['value' => 'manual', 'label' => 'Captura manual'], ['value' => 'sales_order', 'label' => 'Generar desde un pedido']]],
            ['key' => 'sales_order_id', 'label' => 'Pedido', 'type' => 'relation', 'readonly_on_update' => true,
             'visible_when' => ['origin' => ['sales_order']],
             'help' => 'Toma moneda, tipo de cambio e importes de la cotización del pedido.',
             'source' => ['model' => SalesOrder::class, 'label' => ['order_number'], 'subtitle' => 'customer.company',
                          'search' => ['order_number'], 'where' => [['status', '!=', 'cancelado']], 'order' => ['id', 'desc']]],
            ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation', 'required' => true,
             'visible_when' => ['origin' => ['manual']],
             'source' => ['model' => Customer::class, 'label' => ['company', 'first_name'], 'subtitle' => 'email',
                          'search' => ['company', 'first_name', 'last_name', 'email'], 'order' => ['company', 'asc']]],
        ], $docFields('sales_order')),
        'create'  => ['offline' => 'validate'],                                    // receivables,create
        'update'  => ['offline' => 'validate'],                                    // receivables,edit
        'delete'  => ['offline' => 'validate', 'confirm' => '¿Eliminar esta cuenta por cobrar? Si tiene pagos aplicados no se podrá.'],
        'actions' => $docActions,
    ],

    // ── Cuentas por pagar ──────────────────────────────────────────────────
    'payables' => [
        'adapter' => PayableAdapter::class,
        'fields'  => array_merge([
            ['key' => 'origin', 'label' => 'Origen', 'type' => 'select', 'required' => true, 'default' => 'manual',
             'readonly_on_update' => true,
             'options' => [['value' => 'manual', 'label' => 'Captura manual'], ['value' => 'purchase_order', 'label' => 'Generar desde una orden de compra']]],
            ['key' => 'purchase_order_id', 'label' => 'Orden de compra', 'type' => 'relation', 'readonly_on_update' => true,
             'visible_when' => ['origin' => ['purchase_order']],
             'help' => 'Solo órdenes aceptadas o recibidas. Toma moneda, tipo de cambio e importes de la orden.',
             'source' => ['model' => PurchaseOrder::class, 'label' => ['po_number'], 'subtitle' => 'supplier.company_name',
                          'search' => ['po_number'], 'where' => [['status', 'in', ['accepted', 'received']]], 'order' => ['id', 'desc']]],
            ['key' => 'supplier_id', 'label' => 'Proveedor', 'type' => 'relation', 'required' => true,
             'visible_when' => ['origin' => ['manual']],
             'source' => ['model' => Supplier::class, 'label' => ['company_name', 'contact_name'], 'subtitle' => 'email',
                          'search' => ['company_name', 'contact_name', 'email'], 'order' => ['company_name', 'asc']]],
            ['key' => 'supplier_invoice', 'label' => 'Factura del proveedor', 'type' => 'text', 'max' => 60,
             'visible_when' => ['origin' => ['manual']]],
        ], $docFields('purchase_order')),
        'create'  => ['offline' => 'validate'],
        'update'  => ['offline' => 'validate'],
        'delete'  => ['offline' => 'validate', 'confirm' => '¿Eliminar esta cuenta por pagar? Si tiene pagos aplicados no se podrá.'],
        'actions' => $docActions,
    ],

    // ── Pagos (cobros a clientes y pagos a proveedores) ────────────────────
    // Un pago no se edita: se cancela y se registra otro (igual que el panel).
    'payments' => [
        'adapter' => PaymentAdapter::class,
        'fields'  => [
            ['key' => 'direction', 'label' => 'Tipo', 'type' => 'select', 'required' => true, 'default' => 'in',
             'options' => [['value' => 'in', 'label' => 'Cobro de cliente'], ['value' => 'out', 'label' => 'Pago a proveedor']]],
            ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation', 'required' => true,
             'visible_when' => ['direction' => ['in']],
             'source' => ['model' => Customer::class, 'label' => ['company', 'first_name'], 'subtitle' => 'email',
                          'search' => ['company', 'first_name', 'last_name', 'email'], 'order' => ['company', 'asc']]],
            ['key' => 'supplier_id', 'label' => 'Proveedor', 'type' => 'relation', 'required' => true,
             'visible_when' => ['direction' => ['out']],
             'source' => ['model' => Supplier::class, 'label' => ['company_name', 'contact_name'], 'subtitle' => 'email',
                          'search' => ['company_name', 'contact_name', 'email'], 'order' => ['company_name', 'asc']]],
            ['key' => 'payment_date', 'label' => 'Fecha de pago', 'type' => 'date',
             'help' => 'Si se deja vacía se usa la fecha en que se capturó.'],
            ['key' => 'amount', 'label' => 'Monto', 'type' => 'money', 'required' => true, 'min' => 0.01],
            ['key' => 'currency', 'label' => 'Moneda', 'type' => 'select', 'required' => true, 'default' => 'MXN', 'options' => $currency],
            ['key' => 'exchange_rate', 'label' => 'Tipo de cambio', 'type' => 'number', 'step' => 0.0001,
             'visible_when' => ['currency' => ['USD']], 'help' => 'MXN por 1 USD.'],
            ['key' => 'payment_method_id', 'label' => 'Método de pago', 'type' => 'relation',
             'source' => ['model' => PaymentMethod::class, 'label' => ['name'], 'search' => ['name'], 'order' => ['name', 'asc']]],
            ['key' => 'reference', 'label' => 'Referencia', 'type' => 'text', 'max' => 120],
            ['key' => 'proof', 'label' => 'Comprobante', 'type' => 'file', 'accept' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
             'max_kb' => 5120, 'help' => 'Foto o PDF, máximo 5 MB.'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 5000],
            ['key' => 'fifo', 'label' => 'Aplicar automáticamente (vencimiento más antiguo primero)', 'type' => 'bool',
             'default' => false, 'section' => 'Aplicación'],
            ['key' => 'allocations', 'label' => 'Aplicar a documentos', 'type' => 'lines', 'section' => 'Aplicación',
             'visible_when' => ['fifo' => [false]], 'fields' => $allocationFields],
        ],
        'create'  => ['offline' => 'validate'],                                    // payments,create
        'delete'  => ['offline' => 'validate', 'confirm' => '¿Eliminar este pago? Solo se puede si está pendiente o cancelado.'],
        'actions' => [
            'apply' => [
                'label' => 'Aplicar a documentos', 'icon' => 'playlist_add_check', 'permission' => 'edit', 'offline' => 'validate',
                'visible_when' => ['status' => ['pendiente', 'aplicado']],
                'fields' => [
                    ['key' => 'fifo', 'label' => 'Aplicar automáticamente (vencimiento más antiguo primero)', 'type' => 'bool', 'default' => false],
                    ['key' => 'allocations', 'label' => 'Documentos', 'type' => 'lines', 'visible_when' => ['fifo' => [false]],
                     'fields' => $allocationFields],
                ],
            ],
            'unapply' => [
                'label' => 'Desaplicar', 'icon' => 'undo', 'permission' => 'edit', 'offline' => 'validate',
                'confirm' => 'El documento recuperará su saldo.',
                'visible_when' => ['status' => ['aplicado']],
                'fields' => [
                    ['key' => 'application_id', 'label' => 'Aplicación', 'type' => 'integer',
                     'help' => 'Una de las aplicaciones del pago (valores.applications).'],
                    ['key' => 'document_id', 'label' => 'Documento', 'type' => 'integer',
                     'help' => 'Alternativa a la aplicación: el documento al que se aplicó.'],
                ],
            ],
            'reconcile' => [
                'label' => 'Conciliar', 'icon' => 'fact_check', 'permission' => 'edit', 'offline' => 'validate',
                'confirm' => 'Confirma que el pago coincide con el estado de cuenta del banco. Mientras esté conciliado no se podrá aplicar, desaplicar ni cancelar.',
                'visible_when' => ['status' => ['aplicado']],
            ],
            'unreconcile' => [
                'label' => 'Quitar conciliación', 'icon' => 'remove_done', 'permission' => 'edit', 'offline' => 'validate',
                'visible_when' => ['status' => ['conciliado']],
            ],
            'cancel' => [
                'label' => 'Cancelar pago', 'icon' => 'block', 'permission' => 'edit', 'offline' => 'validate',
                'confirm' => 'Se revertirán todas sus aplicaciones y los documentos recuperarán su saldo. No se puede deshacer.',
                'visible_when' => ['status' => ['pendiente', 'aplicado']], 'danger' => true,
            ],
        ],
    ],

    // ── Metas del CRM (permiso `crm-reports`, como GoalController del panel) ──
    'goals' => GoalAdapter::definition(),

    // ── Automatizaciones: solo encender y apagar (el editor se queda en el panel) ──
    'automations' => [
        'adapter'     => AutomationAdapter::class,
        'online_only' => true,
        'fields'      => [
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'bool'],
        ],
        'actions' => [
            'activate' => [
                'label' => 'Encender', 'icon' => 'play_arrow', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'La automatización empezará a enviar correos y mensajes de WhatsApp reales.',
                'visible_when' => ['is_active' => [false]],
            ],
            'deactivate' => [
                'label' => 'Apagar', 'icon' => 'pause', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'La automatización dejará de inscribir registros nuevos.',
                'visible_when' => ['is_active' => [true]], 'danger' => true,
            ],
        ],
    ],
];
