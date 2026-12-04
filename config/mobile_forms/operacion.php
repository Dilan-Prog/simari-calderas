<?php

use App\Models\Category;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Products;
use App\Models\Project;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Models\StoreOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\Forms\Adapters\Operacion as A;
use App\Support\PickupStatus;
use App\Support\ShipmentStatus;
use App\Support\StoreOrderStatus;

/*
| Escrituras de la app móvil — grupo «Operación» (compras, inventario,
| almacén, producción, campo y logística de la tienda).
| Contrato: docs/api-movil-escrituras.md. Detalle por módulo:
| docs/api-movil-modulos/operacion.md.
|
| shipments, carriers y orders viven en config/mobile_modules/tienda.php
| (lectura); su escritura se declara aquí. El motor toma `model` de
| mobile_modules (las claves son únicas entre grupos).
*/

$opts = fn (array $map) => array_map(fn ($v, $k) => ['value' => $k, 'label' => $v], $map, array_keys($map));

$product = ['model' => Products::class, 'label' => ['name'], 'subtitle' => 'sku', 'search' => ['name', 'sku'],
    'where' => [['is_active', '=', true]], 'order' => ['name', 'asc']];
$anyProduct = ['model' => Products::class, 'label' => ['name'], 'subtitle' => 'sku', 'search' => ['name', 'sku'], 'order' => ['name', 'asc']];
$warehouse = ['model' => Warehouse::class, 'label' => ['name'], 'subtitle' => 'location', 'search' => ['name', 'location'],
    'where' => [['is_active', '=', true]], 'order' => ['name', 'asc']];
$supplier = ['model' => Supplier::class, 'label' => ['company_name'], 'subtitle' => 'contact_name',
    'search' => ['company_name', 'contact_name', 'rfc', 'email'], 'where' => [['status', '=', 'active']], 'order' => ['company_name', 'asc']];
$customer = ['model' => Customer::class, 'label' => ['company', 'first_name'], 'subtitle' => 'email',
    'search' => ['company', 'first_name', 'last_name', 'email'], 'order' => ['company', 'asc']];
$user = ['model' => User::class, 'label' => ['first_name', 'last_name'], 'subtitle' => 'position',
    'search' => ['first_name', 'last_name'], 'where' => [['status', '=', 'active']], 'order' => ['first_name', 'asc']];
$carrier = ['model' => Delivery::class, 'label' => ['name'], 'subtitle' => 'code', 'search' => ['name', 'code'],
    'where' => [['is_active', '=', true]], 'order' => ['name', 'asc']];
$salesOrder = ['model' => SalesOrder::class, 'label' => ['order_number'], 'search' => ['order_number'], 'order' => ['id', 'desc']];
$quote = ['model' => Quote::class, 'label' => ['quote_number'], 'search' => ['quote_number'], 'order' => ['id', 'desc']];
$project = ['model' => Project::class, 'label' => ['project_number'], 'subtitle' => 'name', 'search' => ['project_number', 'name'], 'order' => ['id', 'desc']];

return [

    // ─────────────────────────────── Proveedores ───────────────────────────────
    'suppliers' => [
        'adapter' => A\SupplierAdapter::class,
        'fields' => [
            ['key' => 'company_name', 'label' => 'Empresa', 'type' => 'text', 'required' => true, 'max' => 150],
            ['key' => 'contact_name', 'label' => 'Contacto principal', 'type' => 'text', 'max' => 150, 'help' => 'Solo letras y espacios.'],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone', 'max' => 20],
            ['key' => 'email', 'label' => 'Correo', 'type' => 'email', 'max' => 150],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'select', 'required' => true, 'default' => 'active',
                'options' => $opts(['active' => 'Activo', 'inactive' => 'Inactivo', 'suspended' => 'Suspendido'])],
            ['key' => 'rfc', 'label' => 'RFC', 'type' => 'text', 'max' => 20, 'section' => 'Datos fiscales'],
            ['key' => 'tipo_persona', 'label' => 'Tipo de persona', 'type' => 'select', 'section' => 'Datos fiscales',
                'options' => $opts(['fisica' => 'Física', 'moral' => 'Moral'])],
            ['key' => 'address', 'label' => 'Dirección', 'type' => 'longtext', 'section' => 'Datos fiscales'],
            ['key' => 'website', 'label' => 'Sitio web', 'type' => 'text', 'max' => 255, 'section' => 'Otros'],
            ['key' => 'payment_terms', 'label' => 'Condiciones de pago', 'type' => 'text', 'max' => 100, 'section' => 'Otros',
                'help' => 'Ej. «30 días»: el número se usa como días de crédito al generar la cuenta por pagar.'],
            ['key' => 'rating_quality', 'label' => 'Calificación de calidad (0-5)', 'type' => 'integer', 'min' => 0, 'max' => 5, 'section' => 'Otros'],
            ['key' => 'rating_compliance', 'label' => 'Calificación de cumplimiento (0-5)', 'type' => 'integer', 'min' => 0, 'max' => 5, 'section' => 'Otros'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'section' => 'Otros'],
        ],
        'create' => ['offline' => 'full'],
        'update' => ['offline' => 'full'],
        'delete' => ['offline' => 'validate', 'confirm' => '¿Eliminar este proveedor? No se puede si tiene órdenes de compra, cuentas por pagar o pagos.'],
        'actions' => [
            'price' => [
                'label' => 'Precio por producto', 'icon' => 'sell', 'permission' => 'edit', 'offline' => 'validate',
                'fields' => [
                    ['key' => 'product_id', 'label' => 'Producto', 'type' => 'relation', 'required' => true, 'source' => $product],
                    ['key' => 'sku', 'label' => 'SKU del proveedor', 'type' => 'text', 'max' => 100],
                    ['key' => 'cost', 'label' => 'Costo', 'type' => 'money', 'min' => 0],
                    ['key' => 'lead_time_days', 'label' => 'Días de entrega', 'type' => 'integer', 'min' => 0],
                    ['key' => 'is_primary', 'label' => 'Proveedor principal del producto', 'type' => 'bool',
                        'help' => 'Desmarca al proveedor principal anterior de ese producto.'],
                    ['key' => 'remove', 'label' => 'Quitar el producto de la lista', 'type' => 'bool', 'default' => false],
                ],
            ],
        ],
    ],

    // ──────────────────────────── Órdenes de compra ────────────────────────────
    'purchase-orders' => [
        'adapter' => A\PurchaseOrderAdapter::class,
        'fields' => [
            ['key' => 'supplier_id', 'label' => 'Proveedor', 'type' => 'relation', 'required' => true, 'source' => $supplier],
            ['key' => 'order_date', 'label' => 'Fecha de la orden', 'type' => 'date', 'required' => true],
            ['key' => 'expected_delivery_date', 'label' => 'Entrega esperada', 'type' => 'date'],
            ['key' => 'currency', 'label' => 'Moneda', 'type' => 'select', 'required' => true, 'default' => 'MXN',
                'options' => $opts(['MXN' => 'Pesos (MXN)', 'USD' => 'Dólares (USD)'])],
            ['key' => 'exchange_rate', 'label' => 'Tipo de cambio', 'type' => 'number', 'min' => 0.01,
                'help' => 'Vacío = tipo de cambio global del sistema.'],
            ['key' => 'items', 'label' => 'Partidas', 'type' => 'lines', 'min' => 1, 'required' => true, 'fields' => [
                ['key' => 'product_id', 'label' => 'Producto del catálogo', 'type' => 'relation', 'source' => $product,
                    'help' => 'Vacío = partida libre (no mueve inventario al aceptar).'],
                ['key' => 'product_name', 'label' => 'Descripción', 'type' => 'text', 'required' => true, 'max' => 180],
                ['key' => 'product_sku', 'label' => 'SKU', 'type' => 'text', 'max' => 100],
                ['key' => 'quantity', 'label' => 'Cantidad', 'type' => 'integer', 'required' => true, 'min' => 1],
                ['key' => 'unit_price', 'label' => 'Precio unitario', 'type' => 'money', 'required' => true, 'min' => 0],
                ['key' => 'discount_percent', 'label' => 'Descuento %', 'type' => 'percent', 'min' => 0, 'max' => 100],
                ['key' => 'comment', 'label' => 'Comentario', 'type' => 'text', 'max' => 1000],
            ]],
            ['key' => 'discount_total', 'label' => 'Descuento global %', 'type' => 'percent', 'min' => 0, 'max' => 100, 'default' => 0, 'section' => 'Totales'],
            ['key' => 'tax_rate', 'label' => 'IVA %', 'type' => 'percent', 'min' => 0, 'max' => 100, 'default' => 16, 'section' => 'Totales',
                'help' => 'Los totales los calcula el servidor.'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'section' => 'Otros'],
        ],
        'create' => ['offline' => 'validate'],
        'update' => ['offline' => 'validate'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar esta orden de compra?'],
        'actions' => [
            'accept' => [
                'label' => 'Aceptar', 'icon' => 'check_circle', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Al aceptar entra al inventario todo lo de las partidas con producto (almacén por defecto).',
                'visible_when' => ['status' => ['pending']],
            ],
            'reject' => [
                'label' => 'Rechazar', 'icon' => 'cancel', 'permission' => 'edit', 'offline' => 'online', 'danger' => true,
                'confirm' => '¿Rechazar esta orden de compra?', 'visible_when' => ['status' => ['pending']],
            ],
            'payable' => [
                'label' => 'Generar cuenta por pagar', 'icon' => 'request_quote', 'permission' => 'payables,create', 'offline' => 'online',
                'visible_when' => ['status' => ['accepted', 'received']],
                'fields' => [
                    ['key' => 'credit_days', 'label' => 'Días de crédito', 'type' => 'integer', 'min' => 0, 'max' => 3650,
                        'help' => 'Vacío = los de las condiciones de pago del proveedor.'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────── Inventario ───────────────────────────────
    'inventory' => [
        'adapter' => A\InventoryAdapter::class,
        'fields' => [
            ['key' => 'warehouse_id', 'label' => 'Almacén', 'type' => 'relation', 'required' => true, 'source' => $warehouse],
            ['key' => 'product_id', 'label' => 'Producto', 'type' => 'relation', 'required' => true, 'source' => $product],
            ['key' => 'movement_type', 'label' => 'Movimiento', 'type' => 'select', 'required' => true,
                'options' => $opts(['entrada' => 'Entrada', 'salida' => 'Salida', 'ajuste' => 'Ajuste'])],
            ['key' => 'adjustment_direction', 'label' => 'Sentido del ajuste', 'type' => 'select',
                'options' => $opts(['increase' => 'Sumar al saldo', 'decrease' => 'Restar al saldo']),
                'visible_when' => ['movement_type' => ['ajuste']]],
            ['key' => 'quantity', 'label' => 'Cantidad (piezas)', 'type' => 'integer', 'required' => true, 'min' => 1,
                'help' => 'Cuánto entra o sale, no el saldo final. Nunca puede dejar el saldo en negativo.'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 500],
        ],
        'create' => ['offline' => 'validate'],
    ],

    // ─────────────────────────── Traspasos de almacén ──────────────────────────
    'warehouse-transfers' => [
        'adapter' => A\WarehouseTransferAdapter::class,
        'fields' => [
            ['key' => 'from_warehouse_id', 'label' => 'Almacén de origen', 'type' => 'relation', 'required' => true, 'source' => $warehouse],
            ['key' => 'to_warehouse_id', 'label' => 'Almacén de destino', 'type' => 'relation', 'required' => true, 'source' => $warehouse],
            ['key' => 'lines', 'label' => 'Productos', 'type' => 'lines', 'min' => 1, 'required' => true, 'fields' => [
                ['key' => 'product_id', 'label' => 'Producto', 'type' => 'relation', 'required' => true, 'source' => $product],
                ['key' => 'quantity', 'label' => 'Cantidad', 'type' => 'integer', 'required' => true, 'min' => 1],
            ]],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 1000],
        ],
        'create' => ['offline' => 'full'],
        'update' => ['offline' => 'validate'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar este traspaso en borrador?'],
        'actions' => [
            'ship' => [
                'label' => 'Enviar', 'icon' => 'local_shipping', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Se descontará el stock del almacén origen.', 'visible_when' => ['status' => ['borrador']],
            ],
            'receive' => [
                'label' => 'Recibir', 'icon' => 'inventory', 'permission' => 'edit', 'offline' => 'validate',
                'visible_when' => ['status' => ['en_transito']],
                'fields' => [
                    ['key' => 'received', 'label' => 'Cantidades recibidas', 'type' => 'lines',
                        'help' => 'Solo las líneas con diferencia; las omitidas se reciben completas.', 'fields' => [
                            ['key' => 'line_id', 'label' => 'Línea', 'type' => 'integer', 'required' => true],
                            ['key' => 'received_quantity', 'label' => 'Recibido', 'type' => 'integer', 'min' => 0],
                        ]],
                    ['key' => 'receipt_notes', 'label' => 'Nota de recepción', 'type' => 'longtext', 'max' => 1000,
                        'help' => 'Obligatoria si hay diferencias.'],
                ],
            ],
            'cancel' => [
                'label' => 'Cancelar', 'icon' => 'block', 'permission' => 'edit', 'offline' => 'validate', 'danger' => true,
                'confirm' => 'Si va en tránsito, el stock regresa al almacén origen.',
                'visible_when' => ['status' => ['borrador', 'en_transito']],
            ],
        ],
    ],

    // ───────────────────────────── Conteos físicos ─────────────────────────────
    'stock-counts' => [
        'adapter' => A\StockCountAdapter::class,
        'fields' => [
            ['key' => 'warehouse_id', 'label' => 'Almacén', 'type' => 'relation', 'required' => true, 'source' => $warehouse],
            ['key' => 'mode', 'label' => 'Qué contar', 'type' => 'select', 'required' => true, 'default' => 'all',
                'options' => $opts(['all' => 'Todo lo que tiene saldo', 'category' => 'Una categoría', 'products' => 'Productos elegidos'])],
            ['key' => 'category_id', 'label' => 'Categoría', 'type' => 'relation', 'visible_when' => ['mode' => ['category']],
                'source' => ['model' => Category::class, 'label' => ['name'], 'search' => ['name'], 'order' => ['name', 'asc']]],
            ['key' => 'product_ids', 'label' => 'Productos', 'type' => 'relation', 'multiple' => true,
                'visible_when' => ['mode' => ['products']], 'source' => $product],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 1000],
        ],
        'create' => ['offline' => 'online'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar este conteo abierto?'],
        'actions' => [
            'capture' => [
                'label' => 'Capturar conteo', 'icon' => 'fact_check', 'permission' => 'edit', 'offline' => 'validate',
                // Cada captura cambia el conteo: sin chequeo de versión (último valor por línea gana;
                // el adaptador rechaza con 409 si el conteo ya se cerró).
                'check_version' => false,
                'visible_when' => ['status' => ['abierto', 'en_conteo']],
                'fields' => [
                    ['key' => 'lines', 'label' => 'Líneas', 'type' => 'lines', 'min' => 1, 'required' => true, 'fields' => [
                        ['key' => 'line_id', 'label' => 'Línea', 'type' => 'integer', 'required' => true],
                        ['key' => 'counted_quantity', 'label' => 'Contado', 'type' => 'integer', 'min' => 0,
                            'help' => 'Vacío = borrar la captura de esa línea.'],
                    ]],
                ],
            ],
            'close' => [
                'label' => 'Cerrar conteo', 'icon' => 'lock', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Después de cerrar ya no se aceptan capturas.', 'visible_when' => ['status' => ['abierto', 'en_conteo']],
            ],
            'adjust' => [
                'label' => 'Generar ajustes', 'icon' => 'tune', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Se ajustará el inventario con las diferencias contra la foto del conteo.',
                'visible_when' => ['status' => ['cerrado']],
            ],
        ],
    ],

    // ──────────────────────────────── Proyectos ────────────────────────────────
    'projects' => [
        'adapter' => A\ProjectAdapter::class,
        'fields' => [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 255],
            ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation', 'source' => $customer],
            ['key' => 'company', 'label' => 'Empresa (si no es cliente)', 'type' => 'text', 'max' => 255],
            ['key' => 'manager_user_id', 'label' => 'Responsable', 'type' => 'relation', 'source' => $user],
            ['key' => 'status', 'label' => 'Estado', 'type' => 'select', 'default' => 'levantamiento',
                'options' => $opts(\App\Models\Project::STATUSES)],
            ['key' => 'start_date', 'label' => 'Inicio', 'type' => 'date'],
            ['key' => 'due_date', 'label' => 'Fecha compromiso', 'type' => 'date'],
            ['key' => 'estimated_duration_days', 'label' => 'Duración estimada (días)', 'type' => 'integer', 'min' => 0],
            ['key' => 'estimated_time', 'label' => 'Tiempo estimado', 'type' => 'text', 'max' => 255],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
            ['key' => 'phases', 'label' => 'Fases', 'type' => 'lines', 'section' => 'Fases',
                'help' => 'Se guardan completas (reemplazan las actuales). Si alguien cambió el proyecto, la app avisa del conflicto.',
                'fields' => [
                    ['key' => 'name', 'label' => 'Fase', 'type' => 'text', 'required' => true, 'max' => 255],
                    ['key' => 'status', 'label' => 'Estado', 'type' => 'select', 'default' => 'pendiente',
                        'options' => $opts(\App\Models\ProjectPhase::STATUSES)],
                    ['key' => 'progress', 'label' => 'Avance %', 'type' => 'percent', 'min' => 0, 'max' => 100],
                    ['key' => 'start_date', 'label' => 'Inicio', 'type' => 'date'],
                    ['key' => 'end_date', 'label' => 'Fin', 'type' => 'date'],
                    ['key' => 'assignees', 'label' => 'Asignados', 'type' => 'relation', 'multiple' => true, 'source' => $user],
                    ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext'],
                    ['key' => 'requirements', 'label' => 'Requisitos', 'type' => 'longtext'],
                ]],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'section' => 'Otros'],
        ],
        'create' => ['offline' => 'full'],
        'update' => ['offline' => 'full'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar este proyecto? Se quitan sus vínculos con otros documentos.'],
        'actions' => [
            'status' => [
                'label' => 'Cambiar estado', 'icon' => 'swap_horiz', 'permission' => 'edit', 'offline' => 'full',
                'fields' => [
                    ['key' => 'status', 'label' => 'Estado', 'type' => 'select', 'required' => true, 'options' => $opts(\App\Models\Project::STATUSES)],
                ],
            ],
        ],
    ],

    // ─────────────────────────── Listas de materiales ──────────────────────────
    'boms' => [
        'adapter' => A\BomAdapter::class,
        'fields' => [
            ['key' => 'product_id', 'label' => 'Producto fabricado', 'type' => 'relation', 'required' => true,
                'readonly_on_update' => true, 'source' => $anyProduct],
            ['key' => 'name', 'label' => 'Nombre de la versión', 'type' => 'text', 'max' => 255],
            ['key' => 'yield_quantity', 'label' => 'Rendimiento (piezas por receta)', 'type' => 'number', 'required' => true, 'default' => 1],
            ['key' => 'lines', 'label' => 'Componentes', 'type' => 'lines', 'min' => 1, 'required' => true, 'fields' => [
                ['key' => 'component_product_id', 'label' => 'Componente', 'type' => 'relation', 'required' => true, 'source' => $anyProduct],
                ['key' => 'quantity', 'label' => 'Cantidad', 'type' => 'number', 'required' => true],
                ['key' => 'unit', 'label' => 'Unidad', 'type' => 'text', 'max' => 30],
                ['key' => 'scrap_percent', 'label' => 'Merma %', 'type' => 'percent', 'min' => 0, 'max' => 999.99],
                ['key' => 'notes', 'label' => 'Notas', 'type' => 'text', 'max' => 255],
            ]],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 5000],
        ],
        'create' => ['offline' => 'validate'],
        'update' => ['offline' => 'validate'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar esta versión de la receta?'],
        'actions' => [
            'activate' => [
                'label' => 'Hacer vigente', 'icon' => 'verified', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Las demás versiones del producto dejan de estar vigentes; cambia el costo y el MRP.',
                'visible_when' => ['is_active' => [false]],
            ],
        ],
    ],

    // ──────────────────────────────────── MRP ──────────────────────────────────
    'mrp' => [
        'adapter' => A\MrpAdapter::class,
        'online_only' => true,
        'fields' => [
            ['key' => 'warehouse_id', 'label' => 'Almacén', 'type' => 'relation', 'source' => $warehouse,
                'help' => 'Vacío = existencias de todos los almacenes.'],
            ['key' => 'needed_by_date', 'label' => 'Se necesita para', 'type' => 'date'],
            ['key' => 'lines', 'label' => 'Materiales', 'type' => 'lines', 'min' => 1, 'required' => true, 'fields' => [
                ['key' => 'product_id', 'label' => 'Producto', 'type' => 'relation', 'required' => true, 'source' => $anyProduct],
                ['key' => 'quantity', 'label' => 'Cantidad', 'type' => 'number', 'required' => true],
                ['key' => 'unit', 'label' => 'Unidad', 'type' => 'text', 'max' => 30],
            ]],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 5000],
        ],
        'create' => ['offline' => 'online'],
        'actions' => [
            'recalculate' => ['label' => 'Recalcular', 'icon' => 'refresh', 'permission' => 'edit', 'offline' => 'online'],
        ],
    ],

    // ────────────────────────── Órdenes de producción ──────────────────────────
    'production-orders' => [
        'adapter' => A\ProductionOrderAdapter::class,
        'fields' => [
            ['key' => 'product_id', 'label' => 'Producto a fabricar', 'type' => 'relation', 'required' => true,
                'readonly_on_update' => true, 'source' => $anyProduct, 'help' => 'Debe tener una lista de materiales vigente.'],
            ['key' => 'quantity', 'label' => 'Cantidad', 'type' => 'number', 'required' => true, 'readonly_on_update' => true],
            ['key' => 'warehouse_id', 'label' => 'Almacén', 'type' => 'relation', 'readonly_on_update' => true, 'source' => $warehouse,
                'help' => 'Vacío = almacén por defecto.'],
            ['key' => 'start_date', 'label' => 'Inicio', 'type' => 'date'],
            ['key' => 'due_date', 'label' => 'Fecha compromiso', 'type' => 'date'],
            ['key' => 'project_id', 'label' => 'Proyecto', 'type' => 'relation', 'source' => $project],
            ['key' => 'sales_order_id', 'label' => 'Pedido', 'type' => 'relation', 'source' => $salesOrder],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 5000],
        ],
        'create' => ['offline' => 'validate'],
        'update' => ['offline' => 'validate'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar esta orden de producción?'],
        'actions' => [
            'release' => [
                'label' => 'Liberar', 'icon' => 'play_arrow', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Se genera el requerimiento de materiales y se reservan existencias.',
                'visible_when' => ['status' => ['borrador']],
            ],
            'consume' => [
                'label' => 'Consumir componentes', 'icon' => 'input', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Se descuentan los componentes del almacén.', 'visible_when' => ['status' => ['liberada', 'en_proceso']],
                'fields' => [
                    ['key' => 'quantities', 'label' => 'Cantidades', 'type' => 'lines', 'help' => 'Vacío = todo lo pendiente.', 'fields' => [
                        ['key' => 'component_id', 'label' => 'Componente', 'type' => 'integer', 'required' => true],
                        ['key' => 'quantity', 'label' => 'Cantidad', 'type' => 'number', 'min' => 0],
                    ]],
                    ['key' => 'note', 'label' => 'Nota', 'type' => 'text', 'max' => 500],
                ],
            ],
            'finish' => [
                'label' => 'Registrar producción', 'icon' => 'done_all', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Entra el producto terminado y se consume lo proporcional de componentes.',
                'visible_when' => ['status' => ['liberada', 'en_proceso']],
                'fields' => [
                    ['key' => 'quantity', 'label' => 'Piezas terminadas', 'type' => 'integer', 'min' => 1, 'help' => 'Vacío = todo lo pendiente.'],
                    ['key' => 'note', 'label' => 'Nota', 'type' => 'text', 'max' => 500],
                ],
            ],
            'cancel' => [
                'label' => 'Cancelar', 'icon' => 'block', 'permission' => 'delete', 'offline' => 'online', 'danger' => true,
                'confirm' => '¿Cancelar la orden? Se liberan las reservas.',
                'visible_when' => ['status' => ['borrador', 'liberada', 'en_proceso']],
                'fields' => [
                    ['key' => 'return_consumed', 'label' => 'Devolver al almacén lo ya consumido', 'type' => 'bool', 'default' => false],
                    ['key' => 'note', 'label' => 'Nota', 'type' => 'text', 'max' => 500],
                ],
            ],
        ],
    ],

    // ────────────────────────────── Recolecciones ──────────────────────────────
    'pickups' => [
        'adapter' => A\PickupAdapter::class,
        'fields' => [
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'select', 'required' => true, 'default' => 'pedidos', 'options' => $opts(PickupStatus::TYPES)],
            ['key' => 'scheduled_date', 'label' => 'Fecha', 'type' => 'date', 'required' => true],
            ['key' => 'time_window', 'label' => 'Horario', 'type' => 'text', 'max' => 60],
            ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation', 'source' => $customer],
            ['key' => 'supplier_id', 'label' => 'Proveedor', 'type' => 'relation', 'source' => $supplier],
            ['key' => 'contact_name', 'label' => 'Contacto', 'type' => 'text', 'max' => 160],
            ['key' => 'contact_phone', 'label' => 'Teléfono', 'type' => 'phone', 'max' => 40],
            ['key' => 'address', 'label' => 'Dirección', 'type' => 'longtext', 'required' => true, 'max' => 1000],
            ['key' => 'driver_user_id', 'label' => 'Chofer', 'type' => 'relation', 'source' => $user],
            ['key' => 'carrier_id', 'label' => 'Paquetería', 'type' => 'relation', 'source' => $carrier],
            ['key' => 'items', 'label' => 'Partidas', 'type' => 'lines', 'section' => 'Partidas',
                'help' => 'Se guardan completas (reemplazan las actuales).', 'fields' => [
                    ['key' => 'description', 'label' => 'Descripción', 'type' => 'text', 'required' => true, 'max' => 255],
                    ['key' => 'product_id', 'label' => 'Producto', 'type' => 'relation', 'source' => $anyProduct],
                    ['key' => 'quantity', 'label' => 'Cantidad', 'type' => 'number', 'min' => 0, 'default' => 1],
                    ['key' => 'unit', 'label' => 'Unidad', 'type' => 'text', 'max' => 30],
                    ['key' => 'sales_order_id', 'label' => 'Pedido', 'type' => 'relation', 'source' => $salesOrder],
                ]],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 3000, 'section' => 'Otros'],
        ],
        'create' => ['offline' => 'full'],
        'update' => ['offline' => 'full'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar esta recolección?'],
        'actions' => [
            'evidence' => [
                'label' => 'Agregar foto', 'icon' => 'photo_camera', 'permission' => 'edit', 'offline' => 'validate',
                'fields' => [
                    ['key' => 'photo', 'label' => 'Foto', 'type' => 'photo', 'required' => true],
                    ['key' => 'caption', 'label' => 'Descripción', 'type' => 'text', 'max' => 255],
                ],
            ],
            'sign' => [
                'label' => 'Firma de recibido', 'icon' => 'draw', 'permission' => 'edit', 'offline' => 'validate',
                'fields' => [
                    ['key' => 'signature_data', 'label' => 'Firma', 'type' => 'signature', 'required' => true],
                    ['key' => 'signed_by_name', 'label' => 'Nombre de quien firma', 'type' => 'text', 'max' => 160],
                ],
            ],
            'status' => [
                'label' => 'Cambiar estatus', 'icon' => 'swap_horiz', 'permission' => 'edit', 'offline' => 'validate',
                'visible_when' => ['status' => ['programada', 'en_ruta', 'recolectada', 'incidencia']],
                'fields' => [
                    ['key' => 'status', 'label' => 'Nuevo estatus', 'type' => 'select', 'required' => true,
                        'options' => $opts(array_map(fn ($m) => $m['label'], PickupStatus::META))],
                    ['key' => 'note', 'label' => 'Nota', 'type' => 'longtext', 'max' => 2000, 'help' => 'Obligatoria en «Incidencia».'],
                    ['key' => 'from_status', 'label' => 'Estatus que veía la app', 'type' => 'text', 'hidden' => true, 'default_from_record' => 'status',
                        'help' => 'Lo llena la app con el estatus actual.'],
                ],
            ],
            // «Modo gallo» (repartidores): solo el chofer asignado o un administrador.
            'start_route' => [
                'label' => 'Iniciar ruta', 'icon' => 'local_shipping', 'permission' => 'edit', 'offline' => 'validate',
                'check_version' => false,
                'visible_when' => ['status' => ['programada', 'recolectada']],
                'fields' => [],
            ],
            'deliver' => [
                'label' => 'Entregar', 'icon' => 'task_alt', 'permission' => 'edit', 'offline' => 'validate',
                'check_version' => false,
                'visible_when' => ['status' => ['programada', 'en_ruta', 'recolectada']],
                'help' => 'Marca la entrega como Entregada y genera la Entrega de Material de cada pedido ligado.',
                'fields' => [
                    ['key' => 'photos', 'label' => 'Foto de lo entregado', 'type' => 'photos', 'required' => true, 'min' => 1, 'max' => 10],
                    ['key' => 'signature_data', 'label' => 'Firma de quien recibe', 'type' => 'signature', 'required' => true],
                    ['key' => 'signed_by_name', 'label' => 'Nombre de quien recibe', 'type' => 'text', 'required' => true, 'max' => 160],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────── Envíos ───────────────────────────────
    'shipments' => [
        'adapter' => A\ShipmentAdapter::class,
        'fields' => [
            ['key' => 'kind', 'label' => 'Tipo de envío', 'type' => 'select', 'required' => true, 'default' => 'b2b', 'readonly_on_update' => true,
                'options' => $opts(['tienda' => 'Orden de la tienda', 'b2b' => 'Pedido o cotización (B2B)'])],
            ['key' => 'store_order_id', 'label' => 'Orden de la tienda', 'type' => 'relation', 'readonly_on_update' => true,
                'visible_when' => ['kind' => ['tienda']],
                'source' => ['model' => StoreOrder::class, 'label' => ['order_number'], 'subtitle' => 'contact_name',
                    'search' => ['order_number', 'contact_name', 'contact_email'], 'order' => ['id', 'desc']]],
            ['key' => 'sales_order_id', 'label' => 'Pedido', 'type' => 'relation', 'readonly_on_update' => true,
                'visible_when' => ['kind' => ['b2b']], 'source' => $salesOrder],
            ['key' => 'quote_id', 'label' => 'Cotización', 'type' => 'relation', 'visible_when' => ['kind' => ['b2b']], 'source' => $quote,
                'help' => 'Si no hay pedido, el envío se liga a la cotización.'],
            ['key' => 'guia', 'label' => 'Guía', 'type' => 'text', 'required' => true, 'max' => 80,
                'help' => 'En la tienda, al menos 8 caracteres sin contar espacios.'],
            ['key' => 'carrier_id', 'label' => 'Paquetería', 'type' => 'relation', 'source' => $carrier],
            ['key' => 'fecha_envio', 'label' => 'Fecha de envío', 'type' => 'date', 'required' => true],
            ['key' => 'eta', 'label' => 'Entrega estimada', 'type' => 'date'],
            ['key' => 'bultos', 'label' => 'Bultos', 'type' => 'integer', 'required' => true, 'min' => 1, 'default' => 1],
            ['key' => 'peso', 'label' => 'Peso (kg)', 'type' => 'number', 'min' => 0],
            ['key' => 'costo', 'label' => 'Costo del envío', 'type' => 'money', 'min' => 0],
            ['key' => 'avanzar', 'label' => 'Marcar la orden como «Enviado»', 'type' => 'bool', 'default' => false,
                'visible_when' => ['kind' => ['tienda']]],
            ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation', 'source' => $customer, 'section' => 'Destinatario',
                'visible_when' => ['kind' => ['b2b']]],
            ['key' => 'order_number_ref', 'label' => 'Referencia', 'type' => 'text', 'max' => 60, 'section' => 'Destinatario', 'visible_when' => ['kind' => ['b2b']]],
            ['key' => 'recipient_name', 'label' => 'Recibe', 'type' => 'text', 'max' => 160, 'section' => 'Destinatario', 'visible_when' => ['kind' => ['b2b']]],
            ['key' => 'recipient_company', 'label' => 'Empresa', 'type' => 'text', 'max' => 160, 'section' => 'Destinatario', 'visible_when' => ['kind' => ['b2b']]],
            ['key' => 'recipient_phone', 'label' => 'Teléfono', 'type' => 'phone', 'max' => 40, 'section' => 'Destinatario', 'visible_when' => ['kind' => ['b2b']]],
            ['key' => 'recipient_email', 'label' => 'Correo', 'type' => 'email', 'max' => 160, 'section' => 'Destinatario', 'visible_when' => ['kind' => ['b2b']]],
            ['key' => 'origin_address', 'label' => 'Dirección de origen', 'type' => 'longtext', 'max' => 1000, 'section' => 'Destinatario', 'visible_when' => ['kind' => ['b2b']]],
            ['key' => 'delivery_address', 'label' => 'Dirección de entrega', 'type' => 'longtext', 'max' => 1000, 'section' => 'Destinatario', 'visible_when' => ['kind' => ['b2b']]],
        ],
        'create' => ['offline' => 'validate'],
        'update' => ['offline' => 'validate'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar este envío?'],
        'actions' => [
            'status' => [
                'label' => 'Cambiar estatus', 'icon' => 'swap_horiz', 'permission' => 'edit', 'offline' => 'validate',
                'confirm' => 'Al marcar «Entregado» en una orden de la tienda, el cliente recibe un correo.',
                'visible_when' => ['status' => ['preparando', 'enviado', 'en_transito', 'incidencia']],
                'fields' => [
                    ['key' => 'status', 'label' => 'Nuevo estatus', 'type' => 'select', 'required' => true,
                        'options' => $opts(array_map(fn ($m) => $m['label'], ShipmentStatus::META))],
                    ['key' => 'motivo', 'label' => 'Motivo de la incidencia', 'type' => 'select', 'visible_when' => ['status' => ['incidencia']],
                        'options' => $opts(ShipmentStatus::MOTIVOS)],
                    ['key' => 'note', 'label' => 'Nota interna', 'type' => 'longtext', 'max' => 2000, 'help' => 'Obligatoria en «Incidencia».'],
                    ['key' => 'from_status', 'label' => 'Estatus que veía la app', 'type' => 'text', 'hidden' => true, 'default_from_record' => 'status',
                        'help' => 'Lo llena la app con el estatus actual.'],
                ],
            ],
        ],
    ],

    // ─────────────────────────────── Paqueterías ───────────────────────────────
    'carriers' => [
        'adapter' => A\CarrierAdapter::class,
        'fields' => [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 120],
            ['key' => 'code', 'label' => 'Clave', 'type' => 'text', 'required' => true, 'max' => 50],
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'bool', 'default' => true],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone', 'max' => 30],
            ['key' => 'website', 'label' => 'Sitio web', 'type' => 'text', 'max' => 255],
            ['key' => 'tracking_url_template', 'label' => 'URL de rastreo', 'type' => 'text', 'max' => 255,
                'help' => 'Usa {guia} donde va el número de guía.'],
            ['key' => 'initials', 'label' => 'Iniciales', 'type' => 'text', 'max' => 4, 'section' => 'Apariencia'],
            ['key' => 'bg_color', 'label' => 'Color de fondo', 'type' => 'color', 'section' => 'Apariencia'],
            ['key' => 'text_color', 'label' => 'Color del texto', 'type' => 'color', 'section' => 'Apariencia'],
            ['key' => 'meta_line', 'label' => 'Línea descriptiva', 'type' => 'text', 'max' => 120, 'section' => 'Apariencia'],
        ],
        'create' => ['offline' => 'full'],
        'update' => ['offline' => 'full'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar esta paquetería? No se puede si tiene envíos o recolecciones.'],
    ],

    // ─────────────────────────── Órdenes de la tienda ──────────────────────────
    'orders' => [
        'adapter' => A\StoreOrderAdapter::class,
        'fields' => [],
        'actions' => [
            'status' => [
                'label' => 'Cambiar estatus', 'icon' => 'swap_horiz', 'permission' => 'edit', 'offline' => 'validate',
                'confirm' => 'El cliente puede recibir un correo con el cambio.',
                'visible_when' => ['status' => ['pendiente_pago', 'pagado', 'en_preparacion', 'enviado', 'entregado', 'pago_parcial', 'cancelado']],
                'fields' => [
                    ['key' => 'status', 'label' => 'Nuevo estatus', 'type' => 'select', 'required' => true,
                        'options' => $opts(array_map(fn ($m) => $m['label'], StoreOrderStatus::META))],
                    ['key' => 'motivo', 'label' => 'Motivo de cancelación', 'type' => 'select', 'visible_when' => ['status' => ['cancelado']],
                        'options' => $opts(StoreOrderStatus::MOTIVOS)],
                    ['key' => 'note', 'label' => 'Nota interna', 'type' => 'longtext', 'max' => 2000, 'help' => 'Obligatoria si se retrocede el estatus.'],
                    ['key' => 'from_status', 'label' => 'Estatus que veía la app', 'type' => 'text', 'hidden' => true, 'default_from_record' => 'status',
                        'help' => 'Lo llena la app con el estatus actual.'],
                ],
            ],
        ],
    ],
];
