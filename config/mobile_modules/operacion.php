<?php

use App\Models\Bom;
use App\Models\ChemicalProjection;
use App\Models\MaterialDeliveryReport;
use App\Models\MaterialRequirement;
use App\Models\MonitoringProgram;
use App\Models\Pickup;
use App\Models\ProductionOrder;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\PurchaseOrder;
use App\Models\StockCount;
use App\Models\Supplier;
use App\Models\WarehouseProductStock;
use App\Models\WarehouseTransfer;
use App\Support\PickupStatus;

/*
| Módulos de consulta de la app móvil — grupo «Operación» (compras,
| inventario, almacén, producción, campo). Formato: ver App\Services\Mobile\ModuleCatalog.
| Verificar con: php artisan mobile:modules-check
*/

return [
    'suppliers' => [
        'model'  => Supplier::class,
        'group'  => 'Operación',
        'icon'   => 'local_shipping',
        'order'  => ['company_name', 'asc'],
        'search' => ['company_name', 'contact_name', 'rfc', 'email', 'phone'],
        'list'   => ['title' => 'company_name', 'subtitle' => 'contact_name', 'status' => 'status'],
        'status_labels' => ['active' => 'Activo', 'inactive' => 'Inactivo'],
        'fields' => [
            ['key' => 'contact_name', 'label' => 'Contacto'],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'email', 'label' => 'Correo', 'type' => 'email'],
            ['key' => 'rfc', 'label' => 'RFC'],
            ['key' => 'tipo_persona', 'label' => 'Tipo de persona'],
            ['key' => 'website', 'label' => 'Sitio web', 'type' => 'url'],
            ['key' => 'address', 'label' => 'Dirección', 'type' => 'longtext'],
            ['key' => 'payment_terms', 'label' => 'Condiciones de pago'],
            ['key' => 'rating_quality', 'label' => 'Calificación de calidad', 'type' => 'number'],
            ['key' => 'rating_compliance', 'label' => 'Calificación de cumplimiento', 'type' => 'number'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'date'],
        ],
        'children' => [
            ['relation' => 'purchaseOrders', 'label' => 'Órdenes de compra', 'title' => 'po_number', 'subtitle' => 'status', 'amount' => 'total',
             'order' => ['created_at', 'desc'], 'limit' => 20,
             'status_labels' => ['pending' => 'Pendiente', 'accepted' => 'Aceptada', 'rejected' => 'Rechazada']],
        ],
    ],

    'purchase-orders' => [
        'model'  => PurchaseOrder::class,
        'group'  => 'Operación',
        'icon'   => 'receipt_long',
        'with'   => ['supplier', 'createdBy'],
        'order'  => ['order_date', 'desc'],
        'search' => ['po_number', 'internal_reference', 'supplier.company_name'],
        'list'   => ['title' => 'po_number', 'subtitle' => 'supplier.company_name', 'status' => 'status',
                     'amount' => 'total', 'date' => 'order_date'],
        'status_labels' => ['pending' => 'Pendiente', 'accepted' => 'Aceptada', 'rejected' => 'Rechazada'],
        'fields' => [
            ['key' => 'supplier.company_name', 'label' => 'Proveedor'],
            ['key' => 'supplier.contact_name', 'label' => 'Contacto'],
            ['key' => 'supplier.phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
            ['key' => 'internal_reference', 'label' => 'Referencia interna'],
            ['key' => 'order_date', 'label' => 'Fecha de orden', 'type' => 'date'],
            ['key' => 'expected_delivery_date', 'label' => 'Entrega esperada', 'type' => 'date'],
            ['key' => 'currency', 'label' => 'Moneda'],
            ['key' => 'exchange_rate', 'label' => 'Tipo de cambio', 'type' => 'number'],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money'],
            ['key' => 'discount_total', 'label' => 'Descuento', 'type' => 'money'],
            ['key' => 'tax_rate', 'label' => 'Tasa de IVA (%)', 'type' => 'number'],
            ['key' => 'tax_total', 'label' => 'IVA', 'type' => 'money'],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money'],
            ['key' => 'createdBy.name', 'label' => 'Creada por'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'items', 'label' => 'Artículos', 'title' => 'product_name', 'subtitle' => 'quantity', 'amount' => 'line_total'],
        ],
    ],

    'material-delivery-reports' => [
        'model'  => MaterialDeliveryReport::class,
        'group'  => 'Operación',
        'icon'   => 'inventory_2',
        'with'   => ['salesOrder', 'customer', 'createdBy'],
        'order'  => ['delivery_date', 'desc'],
        'search' => ['report_number', 'delivery_location', 'received_by_name', 'salesOrder.order_number',
                     'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'report_number', 'subtitle' => 'customer.company', 'status' => 'status',
                     'date' => 'delivery_date'],
        'status_labels' => ['draft' => 'Borrador', 'signed' => 'Firmado'],
        'fields' => [
            ['key' => 'salesOrder.order_number', 'label' => 'Pedido'],
            ['key' => 'customer.company', 'label' => 'Empresa'],
            ['key' => 'customer.first_name', 'label' => 'Nombre del cliente'],
            ['key' => 'customer.last_name', 'label' => 'Apellido del cliente'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
            ['key' => 'delivery_date', 'label' => 'Fecha de entrega', 'type' => 'date'],
            ['key' => 'delivery_location', 'label' => 'Lugar de entrega', 'type' => 'longtext'],
            ['key' => 'received_by_name', 'label' => 'Recibió'],
            ['key' => 'received_by_position', 'label' => 'Puesto de quien recibe'],
            ['key' => 'received_by_phone', 'label' => 'Teléfono de quien recibe', 'type' => 'phone'],
            ['key' => 'signed_at', 'label' => 'Firmado el', 'type' => 'datetime'],
            ['key' => 'createdBy.name', 'label' => 'Elaboró'],
            ['key' => 'observations', 'label' => 'Observaciones', 'type' => 'longtext'],
        ],
        'children' => [
            ['relation' => 'items', 'label' => 'Materiales entregados', 'title' => 'product_name', 'subtitle' => 'quantity_delivered_in_event'],
        ],
    ],

    // El panel arma una tabla calculada (pedidos × proyección); lo persistente
    // y listable es la proyección capturada por cliente y producto.
    'chemical-planning' => [
        'model'  => ChemicalProjection::class,
        'group'  => 'Operación',
        'icon'   => 'science',
        'with'   => ['customer', 'product'],
        'order'  => ['updated_at', 'desc'],
        'search' => ['period', 'product.name', 'product.sku', 'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'product.name', 'subtitle' => 'customer.company', 'amount' => 'projected_quantity',
                     'date' => 'updated_at'],
        'fields' => [
            ['key' => 'customer.company', 'label' => 'Empresa'],
            ['key' => 'customer.first_name', 'label' => 'Nombre del cliente'],
            ['key' => 'customer.last_name', 'label' => 'Apellido del cliente'],
            ['key' => 'product.name', 'label' => 'Producto'],
            ['key' => 'product.sku', 'label' => 'SKU'],
            ['key' => 'projected_quantity', 'label' => 'Cantidad proyectada', 'type' => 'number'],
            ['key' => 'period', 'label' => 'Periodo'],
            ['key' => 'product.stock', 'label' => 'Existencia actual', 'type' => 'number'],
            ['key' => 'product.stock_unit', 'label' => 'Unidad'],
            ['key' => 'updated_at', 'label' => 'Actualizada', 'type' => 'datetime'],
        ],
    ],

    'monitoring' => [
        'model'  => MonitoringProgram::class,
        'group'  => 'Operación',
        'icon'   => 'water_drop',
        'with'   => ['customer'],
        'order'  => ['start_date', 'desc'],
        'search' => ['name', 'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'name', 'subtitle' => 'customer.company', 'status' => 'status', 'date' => 'start_date'],
        'status_labels' => MonitoringProgram::STATUSES,
        'fields' => [
            ['key' => 'customer.company', 'label' => 'Empresa'],
            ['key' => 'customer.first_name', 'label' => 'Nombre del cliente'],
            ['key' => 'customer.last_name', 'label' => 'Apellido del cliente'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
            ['key' => 'start_date', 'label' => 'Inicio', 'type' => 'date'],
            ['key' => 'weeks', 'label' => 'Duración (semanas)', 'type' => 'number'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'items', 'label' => 'Parámetros y químicos', 'title' => 'name', 'subtitle' => 'kind',
             'status_labels' => ['parameter' => 'Parámetro', 'chemical' => 'Químico']],
            ['relation' => 'entries', 'label' => 'Lecturas y dosis', 'title' => 'item.name', 'subtitle' => 'entry_date',
             'amount' => 'value', 'with' => ['item'], 'order' => ['entry_date', 'desc'], 'limit' => 30],
        ],
    ],

    // El panel de Inventario lista movimientos; en la app se consultan las
    // existencias (saldo por almacén × producto), que es lo útil en campo.
    'inventory' => [
        'model'  => WarehouseProductStock::class,
        'group'  => 'Operación',
        'icon'   => 'inventory',
        'label'  => 'Inventario (existencias)',
        'with'   => ['product', 'warehouse', 'location'],
        'order'  => ['updated_at', 'desc'],
        'search' => ['product.name', 'product.sku', 'warehouse.name', 'location.code'],
        'list'   => ['title' => 'product.name', 'subtitle' => 'warehouse.name', 'amount' => 'quantity', 'date' => 'updated_at'],
        'fields' => [
            ['key' => 'product.name', 'label' => 'Producto'],
            ['key' => 'product.sku', 'label' => 'SKU'],
            ['key' => 'warehouse.name', 'label' => 'Almacén'],
            ['key' => 'warehouse.location', 'label' => 'Ubicación del almacén'],
            ['key' => 'location.code', 'label' => 'Ubicación'],
            ['key' => 'location.name', 'label' => 'Nombre de ubicación'],
            ['key' => 'quantity', 'label' => 'Existencia', 'type' => 'number'],
            ['key' => 'product.stock_unit', 'label' => 'Unidad'],
            ['key' => 'product.reorder_point', 'label' => 'Punto de reorden', 'type' => 'number'],
            ['key' => 'product.stock', 'label' => 'Existencia total (todos los almacenes)', 'type' => 'number'],
            ['key' => 'updated_at', 'label' => 'Último movimiento', 'type' => 'datetime'],
        ],
    ],

    'projects' => [
        'model'  => Project::class,
        'group'  => 'Operación',
        'icon'   => 'account_tree',
        'with'   => ['customer', 'manager'],
        'order'  => ['created_at', 'desc'],
        'search' => ['project_number', 'name', 'company', 'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'name', 'subtitle' => 'project_number', 'status' => 'status', 'date' => 'due_date'],
        'status_labels' => Project::STATUSES,
        'fields' => [
            ['key' => 'project_number', 'label' => 'Folio'],
            ['key' => 'display_customer', 'label' => 'Cliente'],
            ['key' => 'customer.company', 'label' => 'Empresa'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
            ['key' => 'manager.name', 'label' => 'Responsable'],
            ['key' => 'start_date', 'label' => 'Inicio', 'type' => 'date'],
            ['key' => 'due_date', 'label' => 'Fecha compromiso', 'type' => 'date'],
            ['key' => 'estimated_duration_days', 'label' => 'Duración estimada (días)', 'type' => 'number'],
            ['key' => 'estimated_time', 'label' => 'Tiempo estimado'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'phases', 'label' => 'Fases', 'title' => 'name', 'subtitle' => 'status',
             'status_labels' => ProjectPhase::STATUSES],
            ['relation' => 'salesOrders', 'label' => 'Pedidos', 'title' => 'order_number', 'subtitle' => 'status',
             'limit' => 20, 'status_labels' => [
                 'pendiente' => 'Pendiente', 'en_preparacion' => 'En preparación',
                 'parcialmente_entregado' => 'Parcialmente entregado', 'entregado' => 'Entregado', 'cancelado' => 'Cancelado',
             ]],
        ],
    ],

    'boms' => [
        'model'  => Bom::class,
        'group'  => 'Operación',
        'icon'   => 'list_alt',
        'with'   => ['product'],
        'order'  => ['updated_at', 'desc'],
        'search' => ['name', 'product.name', 'product.sku'],
        'list'   => ['title' => 'product.name', 'subtitle' => 'label', 'date' => 'updated_at'],
        'fields' => [
            ['key' => 'product.name', 'label' => 'Producto terminado'],
            ['key' => 'product.sku', 'label' => 'SKU'],
            ['key' => 'version', 'label' => 'Versión', 'type' => 'number'],
            ['key' => 'name', 'label' => 'Nombre'],
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'bool'],
            ['key' => 'yield_quantity', 'label' => 'Rendimiento (cantidad producida)', 'type' => 'number'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'updated_at', 'label' => 'Actualizada', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'lines', 'label' => 'Componentes', 'title' => 'component.name', 'subtitle' => 'quantity'],
        ],
    ],

    'production-orders' => [
        'model'  => ProductionOrder::class,
        'group'  => 'Operación',
        'icon'   => 'factory',
        'with'   => ['product', 'warehouse', 'bom', 'salesOrder', 'requirement', 'createdBy'],
        'order'  => ['created_at', 'desc'],
        'search' => ['number', 'notes', 'product.name', 'product.sku'],
        'list'   => ['title' => 'number', 'subtitle' => 'product.name', 'status' => 'status', 'date' => 'due_date'],
        'status_labels' => [
            'borrador' => 'Borrador', 'liberada' => 'Liberada', 'en_proceso' => 'En proceso',
            'terminada' => 'Terminada', 'cancelada' => 'Cancelada',
        ],
        'fields' => [
            ['key' => 'product.name', 'label' => 'Producto'],
            ['key' => 'product.sku', 'label' => 'SKU'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
            ['key' => 'progress', 'label' => 'Avance (%)', 'type' => 'number'],
            ['key' => 'quantity_planned', 'label' => 'Cantidad planeada', 'type' => 'number'],
            ['key' => 'quantity_produced', 'label' => 'Cantidad producida', 'type' => 'number'],
            ['key' => 'bom.label', 'label' => 'Lista de materiales'],
            ['key' => 'warehouse.name', 'label' => 'Almacén'],
            ['key' => 'salesOrder.order_number', 'label' => 'Pedido'],
            ['key' => 'requirement.number', 'label' => 'Requerimiento MRP'],
            ['key' => 'start_date', 'label' => 'Inicio', 'type' => 'date'],
            ['key' => 'due_date', 'label' => 'Fecha compromiso', 'type' => 'date'],
            ['key' => 'standard_cost', 'label' => 'Costo estándar', 'type' => 'money'],
            ['key' => 'actual_cost', 'label' => 'Costo real', 'type' => 'money'],
            ['key' => 'createdBy.name', 'label' => 'Creada por'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
        ],
        'children' => [
            ['relation' => 'components', 'label' => 'Componentes', 'title' => 'product.name', 'subtitle' => 'required_quantity'],
            ['relation' => 'logs', 'label' => 'Bitácora', 'title' => 'note', 'subtitle' => 'to_status', 'limit' => 20,
             'status_labels' => [
                 'borrador' => 'Borrador', 'liberada' => 'Liberada', 'en_proceso' => 'En proceso',
                 'terminada' => 'Terminada', 'cancelada' => 'Cancelada',
             ]],
        ],
    ],

    'pickups' => [
        'model'  => Pickup::class,
        'group'  => 'Operación',
        'icon'   => 'local_shipping',
        'with'   => ['customer', 'supplier', 'driver'],
        'order'  => ['scheduled_date', 'desc'],
        'search' => ['number', 'contact_name', 'address', 'customer.company', 'customer.first_name', 'supplier.company_name'],
        'list'   => ['title' => 'number', 'subtitle' => 'customer.company', 'status' => 'status', 'date' => 'scheduled_date'],
        // También incluye los tipos (no chocan con los estatus) para el campo «Tipo».
        'status_labels' => array_merge(array_map(fn ($m) => $m['label'], PickupStatus::META), PickupStatus::TYPES),
        'fields' => [
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'status'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
            ['key' => 'customer.company', 'label' => 'Cliente (empresa)'],
            ['key' => 'customer.first_name', 'label' => 'Nombre del cliente'],
            ['key' => 'supplier.company_name', 'label' => 'Proveedor'],
            ['key' => 'contact_name', 'label' => 'Contacto'],
            ['key' => 'contact_phone', 'label' => 'Teléfono de contacto', 'type' => 'phone'],
            ['key' => 'address', 'label' => 'Dirección', 'type' => 'longtext'],
            ['key' => 'scheduled_date', 'label' => 'Fecha programada', 'type' => 'date'],
            ['key' => 'time_window', 'label' => 'Horario'],
            ['key' => 'driver.name', 'label' => 'Chofer'],
            ['key' => 'signed_by_name', 'label' => 'Firmó'],
            ['key' => 'signed_at', 'label' => 'Firmado el', 'type' => 'datetime'],
            ['key' => 'incident_note', 'label' => 'Incidencia', 'type' => 'longtext'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
        ],
        'children' => [
            ['relation' => 'items', 'label' => 'Artículos', 'title' => 'description', 'subtitle' => 'quantity'],
            ['relation' => 'statusLogs', 'label' => 'Historial de estatus', 'title' => 'note', 'subtitle' => 'to_status', 'limit' => 20,
             'status_labels' => array_map(fn ($m) => $m['label'], PickupStatus::META)],
        ],
    ],

    'warehouse-transfers' => [
        'model'  => WarehouseTransfer::class,
        'group'  => 'Operación',
        'icon'   => 'swap_horiz',
        'with'   => ['fromWarehouse', 'toWarehouse', 'requestedBy', 'shippedBy', 'receivedBy'],
        'order'  => ['created_at', 'desc'],
        'search' => ['number', 'notes', 'fromWarehouse.name', 'toWarehouse.name'],
        'list'   => ['title' => 'number', 'subtitle' => 'toWarehouse.name', 'status' => 'status', 'date' => 'requested_at'],
        'status_labels' => [
            'borrador' => 'Borrador', 'en_transito' => 'En tránsito', 'recibido' => 'Recibido', 'cancelado' => 'Cancelado',
        ],
        'fields' => [
            ['key' => 'fromWarehouse.name', 'label' => 'Almacén origen'],
            ['key' => 'toWarehouse.name', 'label' => 'Almacén destino'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
            ['key' => 'requested_at', 'label' => 'Solicitado', 'type' => 'datetime'],
            ['key' => 'requestedBy.name', 'label' => 'Solicitó'],
            ['key' => 'shipped_at', 'label' => 'Enviado', 'type' => 'datetime'],
            ['key' => 'shippedBy.name', 'label' => 'Envió'],
            ['key' => 'received_at', 'label' => 'Recibido', 'type' => 'datetime'],
            ['key' => 'receivedBy.name', 'label' => 'Recibió'],
            ['key' => 'cancelled_at', 'label' => 'Cancelado', 'type' => 'datetime'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'receipt_notes', 'label' => 'Notas de recepción', 'type' => 'longtext'],
        ],
        'children' => [
            ['relation' => 'lines', 'label' => 'Productos', 'title' => 'product.name', 'subtitle' => 'quantity'],
        ],
    ],

    'stock-counts' => [
        'model'  => StockCount::class,
        'group'  => 'Operación',
        'icon'   => 'fact_check',
        'with'   => ['warehouse', 'createdBy'],
        'order'  => ['created_at', 'desc'],
        'search' => ['number', 'notes', 'warehouse.name'],
        'list'   => ['title' => 'number', 'subtitle' => 'warehouse.name', 'status' => 'status', 'date' => 'started_at'],
        'status_labels' => ['abierto' => 'Abierto', 'en_conteo' => 'En conteo', 'cerrado' => 'Cerrado', 'ajustado' => 'Ajustado'],
        'fields' => [
            ['key' => 'warehouse.name', 'label' => 'Almacén'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
            ['key' => 'started_at', 'label' => 'Iniciado', 'type' => 'datetime'],
            ['key' => 'closed_at', 'label' => 'Cerrado', 'type' => 'datetime'],
            ['key' => 'adjusted_at', 'label' => 'Ajustado', 'type' => 'datetime'],
            ['key' => 'createdBy.name', 'label' => 'Creado por'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
        ],
        'children' => [
            ['relation' => 'lines', 'label' => 'Productos contados', 'title' => 'product.name', 'subtitle' => 'difference'],
        ],
    ],

    'mrp' => [
        'model'  => MaterialRequirement::class,
        'group'  => 'Operación',
        'icon'   => 'calculate',
        'with'   => ['customer', 'createdBy'],
        'order'  => ['created_at', 'desc'],
        'search' => ['number', 'notes', 'customer.company', 'customer.first_name', 'customer.last_name'],
        'list'   => ['title' => 'number', 'subtitle' => 'customer.company', 'status' => 'status', 'date' => 'needed_by_date'],
        // También incluye los orígenes (no chocan con los estatus) para el campo «Origen».
        'status_labels' => [
            'borrador' => 'Borrador', 'calculado' => 'Calculado', 'en_compra' => 'En compra',
            'cubierto' => 'Cubierto', 'cancelado' => 'Cancelado',
            'sales_order' => 'Pedido', 'project' => 'Proyecto', 'technical_service' => 'Servicio técnico',
            'production_order' => 'Orden de producción', 'manual' => 'Manual',
        ],
        'fields' => [
            ['key' => 'origin_type', 'label' => 'Origen', 'type' => 'status'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
            ['key' => 'customer.company', 'label' => 'Cliente (empresa)'],
            ['key' => 'customer.first_name', 'label' => 'Nombre del cliente'],
            ['key' => 'customer.last_name', 'label' => 'Apellido del cliente'],
            ['key' => 'needed_by_date', 'label' => 'Requerido para', 'type' => 'date'],
            ['key' => 'include_chemicals', 'label' => 'Incluye químicos', 'type' => 'bool'],
            ['key' => 'createdBy.name', 'label' => 'Creado por'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext'],
            ['key' => 'created_at', 'label' => 'Alta', 'type' => 'datetime'],
        ],
        'children' => [
            ['relation' => 'lines', 'label' => 'Materiales requeridos', 'title' => 'product.name', 'subtitle' => 'shortfall'],
        ],
    ],
];
