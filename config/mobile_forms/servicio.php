<?php

use App\Models\Customer;
use App\Models\MonitoringEquipment;
use App\Models\MonitoringProgram;
use App\Models\MonitoringProgramItem;
use App\Models\Products;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\ServicePage;
use App\Models\ServiceType;
use App\Models\TechnicalService;
use App\Models\User;
use App\Services\Mobile\Forms\Adapters\Servicio\ChemicalPlanningAdapter;
use App\Services\Mobile\Forms\Adapters\Servicio\ClientAdapter;
use App\Services\Mobile\Forms\Adapters\Servicio\MaterialDeliveryReportAdapter;
use App\Services\Mobile\Forms\Adapters\Servicio\MonitoringAdapter;
use App\Services\Mobile\Forms\Adapters\Servicio\ServiceCalendarAdapter;
use App\Services\Mobile\Forms\Adapters\Servicio\TechnicalServiceAdapter;

/*
| Escrituras de la app móvil — grupo «Servicio» (servicios técnicos, calendario,
| monitoreo, clientes, planeación de químicos y entrega de material).
| Contrato: docs/api-movil-escrituras.md. Detalle: docs/api-movil-modulos/servicio.md.
|
| `service-reports` NO está aquí a propósito: sigue usando POST /api/mobile/v1/reportes.
|
| Claves extra (contrato § 1; el servidor revalida siempre):
|  - `hidden` => true: la app no lo muestra; lo llena sola.
|  - `default_from_record` => 'campo': en acciones, valor inicial = valor actual del registro.
|  - `source.filter_by_record` => ['col' => 'atributo_del_registro'] y
|    `source.filter_by_field` => ['col' => 'campo_del_formulario']: catálogo dependiente
|    (FieldDependencies). El motor lo aplica en el catálogo y lo valida al escribir (422).
|  - `permission` en create/update/delete: permiso del panel cuando no es el estándar.
|  - `check_version` => false: el motor no compara la versión (el adaptador revalida).
*/

$customerSource = [
    'model'    => Customer::class,
    'label'    => ['company', 'first_name', 'last_name'],
    'subtitle' => 'email',
    'search'   => ['company', 'first_name', 'last_name', 'email', 'rfc'],
    'where'    => [['status', '=', 'active']],
    'order'    => ['company', 'asc'],
];

$productSource = [
    'model'    => Products::class,
    'label'    => ['name'],
    'subtitle' => 'sku',
    'search'   => ['name', 'sku'],
    'where'    => [['is_active', '=', 1]],
    'order'    => ['name', 'asc'],
];

$serviceStatus = [
    ['value' => 'draft', 'label' => 'Borrador'],
    ['value' => 'scheduled', 'label' => 'Programado'],
    ['value' => 'in_progress', 'label' => 'En proceso'],
    ['value' => 'completed', 'label' => 'Completado'],
    ['value' => 'cancelled', 'label' => 'Cancelado'],
];

return [

    // ── Servicios Técnicos ────────────────────────────────────────────────────
    'technical-services' => [
        'adapter' => TechnicalServiceAdapter::class,
        // No está en config/mobile_modules (la agenda de la app usa /servicios).
        'model'   => TechnicalService::class,
        'title'   => ['service_number'],
        'fields'  => [
            ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation', 'required' => true, 'section' => 'Datos generales',
             'help' => 'Si eliges una cotización, el cliente se toma de ella.', 'source' => $customerSource],
            ['key' => 'from_quote_id', 'label' => 'Cotización de origen', 'type' => 'relation', 'section' => 'Datos generales',
             'source' => [
                 'model' => Quote::class, 'label' => ['quote_number'], 'subtitle' => 'total',
                 'search' => ['quote_number'],
                 'where' => [['status', '=', 'accepted']], 'where_not_null' => ['customer_id'],
                 'order' => ['created_at', 'desc'],
             ]],
            ['key' => 'service_page_id', 'label' => 'Servicio ID', 'type' => 'relation', 'section' => 'Datos generales',
             'help' => 'Si queda vacío se hereda de la cotización.',
             'source' => [
                 'model' => ServicePage::class, 'label' => ['name'], 'search' => ['name'],
                 'where' => [['page_type', '=', ServicePage::TYPE_SERVICE], ['is_active', '=', 1]],
                 'order' => ['name', 'asc'],
             ]],
            ['key' => 'service_type_id', 'label' => 'Tipo de servicio', 'type' => 'relation', 'required' => true, 'section' => 'Datos generales',
             'source' => [
                 'model' => ServiceType::class, 'label' => ['name'], 'search' => ['name'],
                 'where' => [['is_active', '=', 1]], 'order' => ['name', 'asc'],
             ]],
            ['key' => 'service_date', 'label' => 'Fecha', 'type' => 'date', 'required' => true, 'section' => 'Programación'],
            ['key' => 'service_time', 'label' => 'Hora', 'type' => 'time', 'section' => 'Programación'],
            ['key' => 'estimated_duration', 'label' => 'Duración estimada', 'type' => 'select', 'section' => 'Programación',
             'options' => [
                 ['value' => '1', 'label' => '1 hora'],
                 ['value' => '2', 'label' => '2 horas'],
                 ['value' => '3', 'label' => '3 horas'],
                 ['value' => '4', 'label' => '4 horas'],
                 ['value' => '4.5', 'label' => 'Medio día'],
                 ['value' => '8', 'label' => 'Día completo'],
             ]],
            ['key' => 'priority', 'label' => 'Prioridad', 'type' => 'select', 'default' => 'normal', 'section' => 'Programación',
             'options' => [
                 ['value' => 'normal', 'label' => 'Normal'],
                 ['value' => 'high', 'label' => 'Alta'],
                 ['value' => 'urgent', 'label' => 'Urgente'],
             ]],
            ['key' => 'address', 'label' => 'Dirección', 'type' => 'text', 'max' => 255, 'section' => 'Lugar'],
            ['key' => 'reference', 'label' => 'Referencia', 'type' => 'text', 'max' => 255, 'section' => 'Lugar'],
            ['key' => 'location', 'label' => 'Ubicación', 'type' => 'text', 'max' => 200, 'section' => 'Lugar'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'longtext', 'max' => 5000, 'section' => 'Lugar'],
            ['key' => 'technician_ids', 'label' => 'Técnicos', 'type' => 'relation', 'multiple' => true, 'section' => 'Técnicos',
             'source' => [
                 'model' => User::class, 'label' => ['first_name', 'last_name'], 'subtitle' => 'position',
                 'search' => ['first_name', 'last_name'], 'where' => [['status', '=', 'active']],
                 'order' => ['first_name', 'asc'],
             ]],
            ['key' => 'materials', 'label' => 'Materiales planeados', 'type' => 'lines', 'section' => 'Materiales',
             'help' => 'Solo planeación (demanda del MRP): no mueve inventario.',
             'fields' => [
                 ['key' => 'product_id', 'label' => 'Producto', 'type' => 'relation', 'source' => $productSource],
                 ['key' => 'product_name', 'label' => 'Material', 'type' => 'text', 'max' => 180,
                  'help' => 'Si eliges un producto se toma su nombre.'],
                 ['key' => 'quantity', 'label' => 'Cantidad', 'type' => 'integer', 'required' => true, 'min' => 1],
                 ['key' => 'unit', 'label' => 'Unidad', 'type' => 'select', 'required' => true, 'default' => 'piezas',
                  'options' => [
                      ['value' => 'litros', 'label' => 'Litros'],
                      ['value' => 'kg', 'label' => 'Kg'],
                      ['value' => 'piezas', 'label' => 'Piezas'],
                      ['value' => 'metros', 'label' => 'Metros'],
                      ['value' => 'galones', 'label' => 'Galones'],
                      ['value' => 'otro', 'label' => 'Otro'],
                  ]],
                 ['key' => 'notes', 'label' => 'Notas', 'type' => 'text', 'max' => 1000],
             ]],
        ],
        // Alta = «Programar»: queda en `scheduled` como el paso 4 del asistente.
        'create' => ['offline' => 'validate'],
        'update' => ['offline' => 'validate', 'visible_when' => ['status' => ['draft', 'scheduled']]],
        'delete' => ['offline' => 'validate', 'confirm' => '¿Eliminar este servicio? Solo se pueden eliminar en Borrador o Cancelado.',
                     'visible_when' => ['status' => ['draft', 'cancelled']]],
        'actions' => [
            'schedule' => [
                'label' => 'Programar', 'icon' => 'event_available', 'permission' => 'edit', 'offline' => 'validate',
                'confirm' => 'El servicio quedará Programado.',
                'visible_when' => ['status' => ['draft']],
            ],
            'start' => [
                'label' => 'Iniciar', 'icon' => 'play_arrow', 'permission' => 'edit', 'offline' => 'validate',
                'visible_when' => ['status' => ['scheduled']],
                'fields' => [['key' => 'comment', 'label' => 'Comentario', 'type' => 'longtext', 'max' => 500]],
            ],
            'complete' => [
                'label' => 'Completar', 'icon' => 'task_alt', 'permission' => 'edit', 'offline' => 'validate',
                'confirm' => 'El servicio quedará Completado y ya no se podrá editar.',
                'visible_when' => ['status' => ['in_progress']],
                'fields' => [['key' => 'comment', 'label' => 'Comentario', 'type' => 'longtext', 'max' => 500]],
            ],
            'cancel' => [
                'label' => 'Cancelar', 'icon' => 'cancel', 'permission' => 'edit', 'offline' => 'validate', 'danger' => true,
                'confirm' => '¿Cancelar este servicio?',
                'visible_when' => ['status' => ['draft', 'scheduled', 'in_progress']],
                'fields' => [['key' => 'comment', 'label' => 'Motivo', 'type' => 'longtext', 'max' => 500]],
            ],
        ],
    ],

    // ── Calendario de Servicios: solo reprogramar ─────────────────────────────
    'service-calendar' => [
        'adapter' => ServiceCalendarAdapter::class,
        'fields'  => [],
        'actions' => [
            'reschedule' => [
                'label' => 'Reprogramar', 'icon' => 'event_repeat', 'permission' => 'edit', 'offline' => 'validate',
                'visible_when' => ['status' => ['draft', 'scheduled', 'in_progress']],
                'fields' => [
                    ['key' => 'service_date', 'label' => 'Nueva fecha', 'type' => 'date', 'required' => true, 'default_from_record' => 'service_date'],
                    ['key' => 'service_time', 'label' => 'Nueva hora', 'type' => 'time', 'default_from_record' => 'service_time'],
                    // La app manda lo que veía; si en el servidor ya cambió → 409.
                    ['key' => 'original_date', 'label' => 'Fecha original', 'type' => 'date', 'hidden' => true, 'default_from_record' => 'service_date'],
                    ['key' => 'original_time', 'label' => 'Hora original', 'type' => 'time', 'hidden' => true, 'default_from_record' => 'service_time'],
                ],
            ],
        ],
    ],

    // ── Monitoreo: registros offline; programas y equipos solo con conexión ───
    'monitoring' => [
        'adapter' => MonitoringAdapter::class,
        'fields'  => [
            ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation', 'required' => true, 'source' => $customerSource],
            ['key' => 'name', 'label' => 'Nombre del programa', 'type' => 'text', 'required' => true, 'max' => 150],
            ['key' => 'start_date', 'label' => 'Fecha de inicio', 'type' => 'date', 'required' => true],
            ['key' => 'weeks', 'label' => 'Número de semanas', 'type' => 'integer', 'required' => true, 'min' => 1, 'max' => 104, 'default' => 4],
            ['key' => 'status', 'label' => 'Estado', 'type' => 'select', 'required' => true, 'default' => 'active',
             'options' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys(MonitoringProgram::STATUSES), MonitoringProgram::STATUSES)],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 5000],
            ['key' => 'items', 'label' => 'Parámetros y químicos', 'type' => 'lines', 'max' => 60, 'section' => 'Elementos',
             'fields' => [
                 ['key' => 'id', 'label' => 'Id', 'type' => 'integer', 'hidden' => true],
                 ['key' => 'kind', 'label' => 'Tipo', 'type' => 'select', 'required' => true,
                  'options' => [
                      ['value' => MonitoringProgramItem::KIND_PARAMETER, 'label' => 'Parámetro'],
                      ['value' => MonitoringProgramItem::KIND_CHEMICAL, 'label' => 'Químico'],
                  ]],
                 ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 120],
                 ['key' => 'unit', 'label' => 'Unidad', 'type' => 'text', 'max' => 20],
                 ['key' => 'limit_min', 'label' => 'Límite mínimo', 'type' => 'number', 'visible_when' => ['kind' => ['parameter']]],
                 ['key' => 'limit_max', 'label' => 'Límite máximo', 'type' => 'number', 'visible_when' => ['kind' => ['parameter']]],
                 ['key' => 'product_id', 'label' => 'Producto', 'type' => 'relation', 'visible_when' => ['kind' => ['chemical']], 'source' => $productSource],
                 ['key' => 'planned_daily_dose', 'label' => 'Dosis diaria planeada', 'type' => 'number', 'min' => 0, 'visible_when' => ['kind' => ['chemical']]],
                 ['key' => 'start_week', 'label' => 'Semana de inicio', 'type' => 'integer', 'required' => true, 'min' => 1, 'default' => 1],
                 ['key' => 'end_week', 'label' => 'Semana final', 'type' => 'integer', 'required' => true, 'min' => 1],
             ]],
            ['key' => 'confirm_cascade', 'label' => 'Borrar también los registros de los elementos que quité', 'type' => 'bool',
             'help' => 'Solo al editar: obligatorio si quitas elementos que ya tienen lecturas o dosis.'],
        ],
        'create' => ['offline' => 'online'],
        'update' => ['offline' => 'online'],
        // Borrar un programa elimina en cascada elementos y registros: solo en el panel.
        'actions' => [
            'record_entry' => [
                'label' => 'Registrar lectura o dosis', 'icon' => 'add_chart', 'permission' => 'create', 'offline' => 'validate',
                // Registrar no cambia el programa; otro cambio del programa no invalida la lectura
                // (validateEntry del panel revalida elemento, equipo y fecha).
                'check_version' => false,
                'fields' => [
                    ['key' => 'item_id', 'label' => 'Elemento', 'type' => 'relation', 'required' => true,
                     'source' => ['model' => MonitoringProgramItem::class, 'label' => ['name'], 'subtitle' => 'unit',
                                  'search' => ['name'], 'order' => ['sort_order', 'asc'],
                                  'filter_by_record' => ['program_id' => 'id']]],
                    ['key' => 'entry_date', 'label' => 'Fecha', 'type' => 'date', 'required' => true],
                    ['key' => 'value', 'label' => 'Valor', 'type' => 'number', 'required' => true],
                    ['key' => 'equipment_id', 'label' => 'Equipo', 'type' => 'relation',
                     'source' => ['model' => MonitoringEquipment::class, 'label' => ['name'], 'subtitle' => 'location',
                                  'search' => ['name', 'location'], 'where' => [['is_active', '=', 1]], 'order' => ['name', 'asc'],
                                  'filter_by_record' => ['customer_id' => 'customer_id']]],
                    ['key' => 'note', 'label' => 'Nota', 'type' => 'text', 'max' => 255],
                ],
            ],
            'add_equipment' => [
                'label' => 'Agregar equipo del cliente', 'icon' => 'precision_manufacturing', 'permission' => 'create', 'offline' => 'online',
                'fields' => [
                    ['key' => 'name', 'label' => 'Nombre del equipo', 'type' => 'text', 'required' => true, 'max' => 120],
                    ['key' => 'type', 'label' => 'Tipo de equipo', 'type' => 'select', 'required' => true,
                     'options' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys(MonitoringEquipment::TYPES), MonitoringEquipment::TYPES)],
                    ['key' => 'location', 'label' => 'Ubicación', 'type' => 'text', 'max' => 150],
                    ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'max' => 2000],
                    ['key' => 'is_active', 'label' => 'Activo', 'type' => 'bool', 'default' => true],
                ],
            ],
        ],
    ],

    // ── Clientes: datos básicos ───────────────────────────────────────────────
    // Acceso al portal, contraseñas, usuarios del portal y lectura de la
    // Constancia (CFDI) NO se exponen: solo en el panel.
    'clients' => [
        'adapter' => ClientAdapter::class,
        'fields'  => [
            ['key' => 'full_name', 'label' => 'Nombre completo', 'type' => 'text', 'required' => true, 'max' => 200,
             'pattern' => '/^[a-zA-ZÀ-ÿ\s]+$/', 'help' => 'Solo letras y espacios.', 'section' => 'Datos generales'],
            ['key' => 'company', 'label' => 'Empresa', 'type' => 'text', 'max' => 150,
             'pattern' => '/^[a-zA-ZÀ-ÿ0-9\s]+$/', 'help' => 'Solo letras, números y espacios.', 'section' => 'Datos generales'],
            ['key' => 'sin_correo', 'label' => 'Sin correo', 'type' => 'bool', 'section' => 'Datos generales'],
            ['key' => 'email', 'label' => 'Correo', 'type' => 'email', 'max' => 150, 'section' => 'Datos generales',
             'visible_when' => ['sin_correo' => [false, null]]],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone', 'max' => 30, 'section' => 'Datos generales'],
            ['key' => 'tipo_persona', 'label' => 'Tipo de persona', 'type' => 'select', 'section' => 'Datos fiscales',
             'options' => [['value' => 'fisica', 'label' => 'Física'], ['value' => 'moral', 'label' => 'Moral']]],
            ['key' => 'rfc_generic', 'label' => 'RFC genérico (XAXX010101000)', 'type' => 'bool', 'section' => 'Datos fiscales'],
            ['key' => 'rfc', 'label' => 'RFC', 'type' => 'text', 'max' => 20, 'section' => 'Datos fiscales',
             'visible_when' => ['rfc_generic' => [false, null]]],
            ['key' => 'document_type', 'label' => 'Tipo de documento', 'type' => 'select', 'section' => 'Datos fiscales',
             'options' => [
                 ['value' => 'ine', 'label' => 'INE'],
                 ['value' => 'pasaporte', 'label' => 'Pasaporte'],
                 ['value' => 'curp', 'label' => 'CURP'],
                 ['value' => 'cfdi', 'label' => 'CFDI'],
             ]],
            ['key' => 'source', 'label' => '¿Cómo nos conoció?', 'type' => 'select', 'required' => true, 'default' => 'admin', 'section' => 'Otros',
             'options' => [
                 ['value' => 'web', 'label' => 'Web'],
                 ['value' => 'whatsapp', 'label' => 'WhatsApp'],
                 ['value' => 'admin', 'label' => 'Admin'],
                 ['value' => 'correo', 'label' => 'Correo'],
                 ['value' => 'campaña', 'label' => 'Campaña'],
                 ['value' => 'referido', 'label' => 'Referido'],
             ]],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'select', 'required' => true, 'default' => 'active', 'section' => 'Otros',
             'options' => [
                 ['value' => 'active', 'label' => 'Activo'],
                 ['value' => 'inactive', 'label' => 'Inactivo'],
                 ['value' => 'suspended', 'label' => 'Suspendido'],
             ]],
            ['key' => 'address_line1', 'label' => 'Dirección fiscal', 'type' => 'text', 'max' => 255, 'section' => 'Dirección'],
            ['key' => 'same_as_fiscal', 'label' => 'La dirección de envío es la misma', 'type' => 'bool', 'default' => true, 'section' => 'Dirección'],
            ['key' => 'address_line2', 'label' => 'Dirección de envío', 'type' => 'text', 'max' => 255, 'section' => 'Dirección',
             'visible_when' => ['same_as_fiscal' => [false]]],
            ['key' => 'city', 'label' => 'Ciudad', 'type' => 'text', 'max' => 100, 'section' => 'Dirección'],
            ['key' => 'state', 'label' => 'Estado', 'type' => 'text', 'max' => 100, 'section' => 'Dirección'],
            ['key' => 'postal_code', 'label' => 'Código postal', 'type' => 'text', 'max' => 20, 'section' => 'Dirección'],
            ['key' => 'country', 'label' => 'País', 'type' => 'text', 'max' => 100, 'default' => 'México', 'section' => 'Dirección'],
            ['key' => 'reference', 'label' => 'Referencia', 'type' => 'text', 'max' => 255, 'section' => 'Dirección'],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'pattern' => '/^[a-zA-ZÀ-ÿ0-9\s]+$/',
             'help' => 'Solo letras, números y espacios.', 'section' => 'Otros'],
        ],
        'create' => ['offline' => 'validate'],
        'update' => ['offline' => 'validate'],
        'delete' => ['offline' => 'online',
                     'confirm' => '¿Eliminar este cliente? Se borran también sus direcciones, usuarios del portal y monitoreo. No se puede si tiene servicios o reportes.'],
        'actions' => [
            'activate' => [
                'label' => 'Activar', 'icon' => 'check_circle', 'permission' => 'edit', 'offline' => 'validate',
                'visible_when' => ['status' => ['inactive', 'suspended']],
            ],
            'deactivate' => [
                'label' => 'Desactivar', 'icon' => 'block', 'permission' => 'edit', 'offline' => 'validate', 'danger' => true,
                'confirm' => '¿Desactivar este cliente?',
                'visible_when' => ['status' => ['active']],
            ],
        ],
    ],

    // ── Planeación de Químicos: proyección por cliente + producto ─────────────
    'chemical-planning' => [
        'adapter' => ChemicalPlanningAdapter::class,
        'fields'  => [
            ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation', 'required' => true, 'readonly_on_update' => true, 'source' => $customerSource],
            ['key' => 'product_id', 'label' => 'Producto', 'type' => 'relation', 'required' => true, 'readonly_on_update' => true, 'source' => $productSource],
            ['key' => 'projected_quantity', 'label' => 'Cantidad proyectada', 'type' => 'number', 'required' => true, 'min' => 0],
            ['key' => 'period', 'label' => 'Periodo', 'type' => 'text', 'max' => 20, 'help' => 'Texto libre, p. ej. 2026-12 o «mensual».'],
        ],
        // Alta = upsert por cliente+producto (si ya existe, se actualiza). Gana la última.
        // En el panel esta escritura pide chemical-planning,edit (igual aquí).
        'create' => ['offline' => 'full', 'permission' => 'edit'],
        'update' => ['offline' => 'full'],
    ],

    // ── Entrega de Material: alta completa en un solo envío ───────────────────
    'material-delivery-reports' => [
        'adapter' => MaterialDeliveryReportAdapter::class,
        'fields'  => [
            ['key' => 'sales_order_id', 'label' => 'Pedido', 'type' => 'relation', 'required' => true, 'section' => 'Datos generales',
             'source' => [
                 'model' => SalesOrder::class, 'label' => ['order_number'], 'subtitle' => 'status',
                 'search' => ['order_number'],
                 'where' => [['status', ['en_preparacion', 'parcialmente_entregado', 'entregado']]],
                 'order' => ['created_at', 'desc'],
             ]],
            ['key' => 'delivery_date', 'label' => 'Fecha de entrega', 'type' => 'date', 'required' => true, 'section' => 'Datos generales'],
            ['key' => 'delivery_location', 'label' => 'Lugar de entrega', 'type' => 'text', 'max' => 200, 'section' => 'Datos generales'],
            ['key' => 'items', 'label' => 'Materiales entregados', 'type' => 'lines', 'min' => 1, 'section' => 'Materiales',
             'help' => 'La cantidad no puede pasar del pendiente del pedido. Una línea en 0 se descarta.',
             'fields' => [
                 ['key' => 'sales_order_item_id', 'label' => 'Partida del pedido', 'type' => 'relation', 'required' => true,
                  'source' => ['model' => SalesOrderItem::class, 'label' => ['product_name'], 'subtitle' => 'product_sku',
                               'search' => ['product_name', 'product_sku'], 'order' => ['sort_order', 'asc'],
                               'filter_by_field' => ['sales_order_id' => 'sales_order_id']]],
                 ['key' => 'quantity_delivered_in_event', 'label' => 'Cantidad entregada', 'type' => 'integer', 'required' => true, 'min' => 0],
             ]],
            ['key' => 'observations', 'label' => 'Observaciones', 'type' => 'longtext', 'section' => 'Observaciones'],
            ['key' => 'photos', 'label' => 'Evidencia', 'type' => 'photos', 'max' => 20, 'section' => 'Evidencia'],
            ['key' => 'signature_data', 'label' => 'Firma de quien recibe', 'type' => 'signature', 'section' => 'Firma',
             'help' => 'Con firma el reporte queda Firmado; sin firma queda en Borrador.'],
            ['key' => 'received_by_name', 'label' => 'Nombre de quien recibe', 'type' => 'text', 'max' => 150, 'section' => 'Firma'],
            ['key' => 'received_by_position', 'label' => 'Puesto', 'type' => 'text', 'max' => 100, 'section' => 'Firma'],
            ['key' => 'received_by_phone', 'label' => 'Teléfono', 'type' => 'phone', 'max' => 30, 'section' => 'Firma'],
        ],
        'create' => ['offline' => 'validate'],
        // Edición, firma posterior y borrado: en el panel (asistente de 6 pasos).
    ],
];
