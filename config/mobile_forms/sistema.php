<?php

use App\Http\Controllers\Backend\SettingController;
use App\Models\Credential;
use App\Models\QuoteTerm;
use App\Models\Role;
use App\Models\ServiceReportType;
use App\Models\ServiceType;
use App\Models\User;
use App\Services\Mobile\Forms\Adapters\Sistema\CredentialAdapter;
use App\Services\Mobile\Forms\Adapters\Sistema\DevopsAdapter;
use App\Services\Mobile\Forms\Adapters\Sistema\ErpSettingsAdapter;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\DevopsConsole;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\ErpSettingsForm;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\SettingsForm;
use App\Services\Mobile\Forms\Adapters\Sistema\RoleAdapter;
use App\Services\Mobile\Forms\Adapters\Sistema\SettingsAdapter;
use App\Services\Mobile\Forms\Adapters\Sistema\UserAdapter;

/*
|--------------------------------------------------------------------------
| Escrituras de la app móvil — grupo «Sistema»
|--------------------------------------------------------------------------
| Contrato: docs/api-movil-escrituras.md. Detalle: docs/api-movil-modulos/sistema.md.
|
| Todo el grupo es `online_only` (nada se encola sin internet). Los adaptadores
| llaman a los mismos métodos de los controladores del panel (UserManageController,
| RoleController, CredentialController, SettingController, IntegrationController,
| ErpSettingController, DevOpsController), con las correcciones R-01/R-08/W-01.
|
| Configuración sensible (decisión del dueño): credentials, settings,
| erp-settings y devops completos, con internet y SOLO administradores
| (`admin_only`). `seo` no existe como pantalla: no se declara (sigue prohibido
| en ModuleCatalogValidator::FORBIDDEN).
|
| settings / erp-settings / devops no tienen una fila natural: su «registro» es
| un formulario fijo (modelos virtuales de Adapters\Sistema\Records):
| settings 1 = Sitio y tienda, 2 = Correo SMTP, 3 = Mercado Pago;
| erp-settings 1 = Configuración ERP; devops 1 = Consola SQL.
|
| Ojo: las variables de este archivo llevan prefijo $sis porque Laravel carga
| todos los archivos de config en el mismo ámbito.
*/

$sisStatus = [
    ['value' => 'active', 'label' => 'Activo'],
    ['value' => 'inactive', 'label' => 'Inactivo'],
    ['value' => 'suspended', 'label' => 'Suspendido (sin acceso)'],
];

// Opciones de permisos del rol: un multiselect por acción con los módulos de
// config/modules.php (mismo catálogo que la matriz de Roles del panel). Los
// avisos notif-* solo tienen 'view' («Recibir»).
$sisModules = require __DIR__ . '/../modules.php';
$sisNotifs = (require __DIR__ . '/../notifications.php')['permissions'] ?? [];
$sisModuleOptions = [];
foreach ($sisModules as $sisKey => $sisDef) {
    $sisModuleOptions[] = ['value' => $sisKey, 'label' => $sisDef['name'] ?? $sisKey];
}
$sisViewOptions = $sisModuleOptions;
foreach ($sisNotifs as $sisKey => $sisDef) {
    $sisViewOptions[] = ['value' => $sisKey, 'label' => 'Aviso: ' . ($sisDef['label'] ?? $sisKey)];
}
$sisPermHelp = 'Las acciones de un módulo solo se guardan si también tiene «Ver».';

// Claves de negocio de Configuración del sitio con tipo propio (el resto va en
// «Otras claves»). Las catalog.* salen de SettingController::CATALOG_FIELDS.
$sisSitio = ['form' => ['sitio']];
$sisSitioFields = [
    ['key' => 'ecommerce__iva_rate', 'label' => 'Tasa de IVA (%)', 'type' => 'number', 'section' => 'Tienda', 'visible_when' => $sisSitio],
    ['key' => 'ecommerce__usd_to_mxn_rate', 'label' => 'Tipo de cambio USD → MXN', 'type' => 'number', 'section' => 'Tienda', 'visible_when' => $sisSitio,
        'help' => 'Mayor que 0.'],
    ['key' => 'ecommerce__cash_discount_percent', 'label' => 'Descuento de contado (%)', 'type' => 'number', 'section' => 'Tienda', 'visible_when' => $sisSitio,
        'help' => 'Entre 0 y 100.'],
    ['key' => 'pool_calculator__tarifa_kwh', 'label' => 'Tarifa eléctrica ($/kWh)', 'type' => 'number', 'section' => 'Calculadora de albercas', 'visible_when' => $sisSitio],
    ['key' => 'pool_calculator__cop_nominal', 'label' => 'COP nominal', 'type' => 'number', 'section' => 'Calculadora de albercas', 'visible_when' => $sisSitio,
        'help' => 'Entre 1 y 10.'],
    ['key' => 'pool_calculator__horas_operacion_dia', 'label' => 'Horas de operación al día', 'type' => 'number', 'section' => 'Calculadora de albercas', 'visible_when' => $sisSitio,
        'help' => 'Entre 1 y 24.'],
];
foreach (SettingController::CATALOG_FIELDS as $sisKey => $sisSpec) {
    $sisField = [
        'key'          => str_replace('.', '__', $sisKey),
        'label'        => $sisSpec['label'],
        'type'         => match ($sisSpec['type']) {
            'int' => 'integer', 'decimal' => 'number', 'color' => 'color', 'bool' => 'bool', default => 'text',
        },
        'section'      => 'Catálogo de la tienda',
        'visible_when' => $sisSitio,
    ];
    foreach (['min', 'max', 'step'] as $sisRule) {
        if (isset($sisSpec[$sisRule])) {
            $sisField[$sisRule] = $sisSpec[$sisRule];
        }
    }
    $sisSitioFields[] = $sisField;
}
$sisSitioFields[] = [
    'key' => 'otros', 'label' => 'Otras claves', 'type' => 'keyvalue', 'section' => 'Otras claves', 'visible_when' => $sisSitio,
    'help' => 'Las demás claves de Configuración del sitio. Solo se guardan claves que ya existen.',
];

// Mercado Pago: una aplicación por rol (IntegrationController::$mercadoPagoRoles).
$sisMp = ['form' => ['mercadopago']];
$sisMpFields = [];
foreach (['api' => 'Checkout API (Tarjeta)', 'checkout_pro' => 'Checkout Pro (Mercado Pago)'] as $sisRole => $sisLabel) {
    $sisMpFields[] = ['key' => "mp_{$sisRole}_mode", 'label' => 'Modo', 'type' => 'select', 'section' => $sisLabel, 'visible_when' => $sisMp,
        'options' => [['value' => 'sandbox', 'label' => 'Pruebas (sandbox)'], ['value' => 'live', 'label' => 'Producción']]];
    $sisMpFields[] = ['key' => "mp_{$sisRole}_sandbox_public_key", 'label' => 'Public Key de pruebas', 'type' => 'text', 'section' => $sisLabel, 'visible_when' => $sisMp];
    $sisMpFields[] = ['key' => "mp_{$sisRole}_sandbox_access_token", 'label' => 'Access Token de pruebas', 'type' => 'secret', 'section' => $sisLabel, 'visible_when' => $sisMp,
        'help' => 'Vacío = conservar el actual.'];
    $sisMpFields[] = ['key' => "mp_{$sisRole}_live_public_key", 'label' => 'Public Key de producción', 'type' => 'text', 'section' => $sisLabel, 'visible_when' => $sisMp];
    $sisMpFields[] = ['key' => "mp_{$sisRole}_live_access_token", 'label' => 'Access Token de producción', 'type' => 'secret', 'section' => $sisLabel, 'visible_when' => $sisMp,
        'help' => 'Vacío = conservar el actual.'];
    $sisMpFields[] = ['key' => "mp_{$sisRole}_webhook_secret", 'label' => 'Webhook secret', 'type' => 'secret', 'section' => $sisLabel, 'visible_when' => $sisMp,
        'help' => 'Vacío = conservar el actual.'];
}

$sisSmtp = ['form' => ['smtp']];
$sisKeepOptions = [
    ['value' => 'keep', 'label' => 'Sin cambio'],
    ['value' => 'active', 'label' => 'Activo'],
    ['value' => 'inactive', 'label' => 'Inactivo'],
];

return [
    // ── Usuarios ────────────────────────────────────────────────────────────
    'users' => [
        'adapter'     => UserAdapter::class,
        'model'       => User::class,
        'admin_only'  => false,
        'online_only' => true,
        'fields' => [
            ['key' => 'first_name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 100],
            ['key' => 'last_name', 'label' => 'Apellidos', 'type' => 'text', 'required' => true, 'max' => 100],
            ['key' => 'email', 'label' => 'Correo', 'type' => 'email', 'required' => true, 'max' => 255],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone', 'required' => true, 'max' => 30],
            ['key' => 'position', 'label' => 'Puesto', 'type' => 'text', 'required' => true, 'max' => 150],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'select', 'required' => true, 'default' => 'active', 'options' => $sisStatus,
                'help' => '«Suspendido» le quita el acceso al panel y a la app.'],
            ['key' => 'role_id', 'label' => 'Rol', 'type' => 'relation', 'required' => true,
                'source' => ['model' => Role::class, 'label' => ['name_role_es', 'name_role'], 'subtitle' => 'description_role',
                             'search' => ['name_role', 'name_role_es'], 'order' => ['name_role', 'asc']],
                'help' => 'Solo un administrador puede asignar el rol Administrador.'],
            ['key' => 'password', 'label' => 'Contraseña', 'type' => 'secret', 'required' => true, 'min' => 8, 'section' => 'Acceso',
                'help' => 'Mínimo 8 caracteres. En edición, vacío = conservar. Cambiarla cierra las sesiones de la app del usuario.'],
            ['key' => 'rfc', 'label' => 'RFC', 'type' => 'secret', 'required' => true, 'max' => 13, 'section' => 'Datos personales',
                'help' => '12 o 13 caracteres en mayúsculas. Por privacidad no se muestra; en edición, vacío = conservar.'],
            ['key' => 'curp', 'label' => 'CURP', 'type' => 'secret', 'max' => 18, 'section' => 'Datos personales',
                'help' => '18 caracteres. Por privacidad no se muestra; en edición, vacío = conservar.'],
            ['key' => 'social_segurity_number', 'label' => 'NSS', 'type' => 'secret', 'max' => 20, 'section' => 'Datos personales',
                'help' => 'Por privacidad no se muestra; en edición, vacío = conservar.'],
            ['key' => 'notification_copies', 'label' => 'Notificar también a', 'type' => 'relation', 'multiple' => true, 'section' => 'Notificaciones',
                'source' => ['model' => User::class, 'label' => ['first_name', 'last_name'], 'subtitle' => 'email',
                             'search' => ['first_name', 'last_name', 'email'], 'where' => [['status', '!=', 'suspended']],
                             'order' => ['first_name', 'asc']]],
            ['key' => 'emergency_contacts', 'label' => 'Contactos de emergencia', 'type' => 'lines', 'section' => 'Contactos de emergencia',
                'fields' => [
                    ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 100],
                    ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone', 'max' => 30],
                    ['key' => 'relationship', 'label' => 'Parentesco', 'type' => 'text', 'max' => 50],
                ]],
        ],
        'create' => ['offline' => 'online'],
        'update' => ['offline' => 'online'],
        'actions' => [
            'suspend' => [
                'label' => 'Desactivar acceso', 'icon' => 'block', 'permission' => 'edit', 'offline' => 'online', 'danger' => true,
                'confirm' => 'El usuario quedará suspendido: no podrá entrar al panel y se cerrarán sus sesiones de la app.',
                'visible_when' => ['status' => ['active', 'inactive']],
            ],
            'activate' => [
                'label' => 'Reactivar acceso', 'icon' => 'check_circle', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => '¿Reactivar el acceso de este usuario?',
                'visible_when' => ['status' => ['suspended']],
            ],
        ],
    ],

    // ── Roles ───────────────────────────────────────────────────────────────
    'roles' => [
        'adapter'     => RoleAdapter::class,
        'model'       => Role::class,
        'admin_only'  => false,
        'online_only' => true,
        'fields' => [
            ['key' => 'name_role', 'label' => 'Nombre (clave)', 'type' => 'text', 'required' => true, 'max' => 100,
                'help' => '«admin» y «administrador» están reservados para el administrador.'],
            ['key' => 'name_role_es', 'label' => 'Nombre visible', 'type' => 'text', 'max' => 100],
            ['key' => 'description_role', 'label' => 'Descripción', 'type' => 'longtext', 'max' => 255],
            ['key' => 'perm_view', 'label' => 'Ver', 'type' => 'multiselect', 'section' => 'Permisos', 'options' => $sisViewOptions, 'help' => $sisPermHelp],
            ['key' => 'perm_create', 'label' => 'Crear', 'type' => 'multiselect', 'section' => 'Permisos', 'options' => $sisModuleOptions],
            ['key' => 'perm_edit', 'label' => 'Editar', 'type' => 'multiselect', 'section' => 'Permisos', 'options' => $sisModuleOptions],
            ['key' => 'perm_delete', 'label' => 'Eliminar', 'type' => 'multiselect', 'section' => 'Permisos', 'options' => $sisModuleOptions],
            ['key' => 'perm_log', 'label' => 'Ver bitácora', 'type' => 'multiselect', 'section' => 'Permisos', 'options' => $sisModuleOptions],
        ],
        'create' => ['offline' => 'online'],
        'update' => ['offline' => 'online'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar este rol? Sus usuarios se quedarán sin rol y sin acceso.'],
    ],

    // ── Credenciales (solo administradores) ────────────────────────────────
    'credentials' => [
        'adapter'     => CredentialAdapter::class,
        'model'       => Credential::class,
        'admin_only'  => true,
        'online_only' => true,
        'fields' => [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 150],
            ['key' => 'type', 'label' => 'Tipo', 'type' => 'text', 'required' => true, 'max' => 100, 'default' => 'mysql',
                'help' => '«mysql» para bases de datos externas (nodo de Automatizaciones).'],
            ['key' => 'payload', 'label' => 'Datos de conexión (JSON)', 'type' => 'secret', 'max' => 20000,
                'help' => 'JSON, p. ej. {"host":"…","port":3306,"database":"…","username":"…","password":"…"}. Nunca se muestra; en edición, vacío = conservar.'],
        ],
        'create' => ['offline' => 'online'],
        'update' => ['offline' => 'online'],
        'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar esta credencial? Las automatizaciones que la usan dejarán de conectarse.'],
        'actions' => [
            'test_connection' => [
                'label' => 'Probar conexión', 'icon' => 'cable', 'permission' => 'view', 'offline' => 'online',
                'visible_when' => ['type' => ['mysql']],
                'fields' => [
                    ['key' => 'payload', 'label' => 'Datos a probar (JSON)', 'type' => 'secret', 'max' => 20000,
                        'help' => 'Vacío = probar los datos guardados.'],
                ],
            ],
        ],
    ],

    // ── Configuración del sitio e integraciones (solo administradores) ─────
    'settings' => [
        'adapter'     => SettingsAdapter::class,
        'model'       => SettingsForm::class,
        'admin_only'  => true,
        'online_only' => true,
        'fields' => array_merge(
            [[
                'key' => 'form', 'label' => 'Sección', 'type' => 'select', 'readonly_on_update' => true,
                'options' => [
                    ['value' => 'sitio', 'label' => 'Sitio y tienda'],
                    ['value' => 'smtp', 'label' => 'Correo (SMTP)'],
                    ['value' => 'mercadopago', 'label' => 'Mercado Pago'],
                ],
            ]],
            $sisSitioFields,
            [
                ['key' => 'mail_host', 'label' => 'Servidor SMTP', 'type' => 'text', 'section' => 'Servidor', 'visible_when' => $sisSmtp],
                ['key' => 'mail_port', 'label' => 'Puerto', 'type' => 'integer', 'min' => 1, 'max' => 65535, 'section' => 'Servidor', 'visible_when' => $sisSmtp],
                ['key' => 'mail_encryption', 'label' => 'Cifrado', 'type' => 'select', 'section' => 'Servidor', 'visible_when' => $sisSmtp,
                    'options' => [['value' => 'ssl', 'label' => 'SSL'], ['value' => 'tls', 'label' => 'TLS'], ['value' => 'none', 'label' => 'Ninguno']]],
                ['key' => 'mail_username', 'label' => 'Usuario', 'type' => 'text', 'section' => 'Servidor', 'visible_when' => $sisSmtp],
                ['key' => 'mail_password', 'label' => 'Contraseña', 'type' => 'secret', 'section' => 'Servidor', 'visible_when' => $sisSmtp,
                    'help' => 'Vacío = conservar la actual.'],
                ['key' => 'mail_from_address', 'label' => 'Correo remitente', 'type' => 'email', 'section' => 'Remitente', 'visible_when' => $sisSmtp],
                ['key' => 'mail_from_name', 'label' => 'Nombre del remitente', 'type' => 'text', 'section' => 'Remitente', 'visible_when' => $sisSmtp],
                ['key' => 'mail_signature', 'label' => 'Firma', 'type' => 'longtext', 'max' => 1000, 'section' => 'Remitente', 'visible_when' => $sisSmtp],
                ['key' => 'mail_inbox_from_address', 'label' => 'Correo del buzón de leads', 'type' => 'email', 'section' => 'Bandeja de leads', 'visible_when' => $sisSmtp],
                ['key' => 'mail_inbox_from_name', 'label' => 'Nombre del buzón', 'type' => 'text', 'section' => 'Bandeja de leads', 'visible_when' => $sisSmtp],
                ['key' => 'mail_inbox_username', 'label' => 'Usuario del buzón', 'type' => 'text', 'max' => 190, 'section' => 'Bandeja de leads', 'visible_when' => $sisSmtp],
                ['key' => 'mail_inbox_password', 'label' => 'Contraseña del buzón', 'type' => 'secret', 'section' => 'Bandeja de leads', 'visible_when' => $sisSmtp,
                    'help' => 'Vacío = conservar la actual.'],
            ],
            $sisMpFields,
        ),
        'update' => ['offline' => 'online'],
        'actions' => [
            'test_mail' => [
                'label' => 'Enviar correo de prueba', 'icon' => 'outgoing_mail', 'permission' => 'edit', 'offline' => 'online',
                'confirm' => 'Se enviará un correo de prueba con la configuración SMTP guardada.',
                'visible_when' => $sisSmtp,
                'fields' => [
                    ['key' => 'test_email', 'label' => 'Enviar a', 'type' => 'email', 'required' => true],
                ],
            ],
        ],
    ],

    // ── Configuración ERP (solo administradores) ───────────────────────────
    'erp-settings' => [
        'adapter'     => ErpSettingsAdapter::class,
        'model'       => ErpSettingsForm::class,
        'admin_only'  => true,
        'online_only' => true,
        'fields' => [
            ['key' => 'erp_values', 'label' => 'Ajustes ERP', 'type' => 'keyvalue',
                'help' => 'Claves erp.* existentes. Solo se guardan claves que ya existen.'],
            ['key' => 'quote_terms', 'label' => 'Términos del cotizador (texto por defecto)', 'type' => 'longtext', 'max' => 20000,
                'help' => 'Se precarga en cada cotización nueva.'],
        ],
        'update' => ['offline' => 'online'],
        'actions' => [
            // Tipos de servicio (Servicios técnicos)
            'service_type_create' => [
                'label' => 'Agregar tipo de servicio', 'icon' => 'add', 'permission' => 'create', 'offline' => 'online',
                'fields' => [['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 100]],
            ],
            'service_type_update' => [
                'label' => 'Editar tipo de servicio', 'icon' => 'edit', 'permission' => 'edit', 'offline' => 'online',
                'fields' => [
                    ['key' => 'service_type_id', 'label' => 'Tipo de servicio', 'type' => 'relation', 'required' => true,
                        'source' => ['model' => ServiceType::class, 'label' => ['name'], 'search' => ['name'], 'order' => ['name', 'asc']]],
                    ['key' => 'name', 'label' => 'Nuevo nombre', 'type' => 'text', 'max' => 100, 'help' => 'Vacío = conservar.'],
                    ['key' => 'state', 'label' => 'Estado', 'type' => 'select', 'default' => 'keep', 'options' => $sisKeepOptions],
                ],
            ],
            'service_type_delete' => [
                'label' => 'Eliminar tipo de servicio', 'icon' => 'delete', 'permission' => 'delete', 'offline' => 'online', 'danger' => true,
                'confirm' => 'Si hay servicios que lo usan, se desactiva en lugar de eliminarse.',
                'fields' => [
                    ['key' => 'service_type_id', 'label' => 'Tipo de servicio', 'type' => 'relation', 'required' => true,
                        'source' => ['model' => ServiceType::class, 'label' => ['name'], 'search' => ['name'], 'order' => ['name', 'asc']]],
                ],
            ],
            // Tipos de reporte (Reportes de servicio)
            'report_type_create' => [
                'label' => 'Agregar tipo de reporte', 'icon' => 'add', 'permission' => 'create', 'offline' => 'online',
                'fields' => [
                    ['key' => 'key', 'label' => 'Clave', 'type' => 'text', 'required' => true, 'max' => 60, 'pattern' => '/^[\p{L}\p{M}\p{N}_-]+$/u', // = alpha_dash del panel
                        'help' => 'Letras, números, guion o guion bajo. No se puede cambiar después.'],
                    ['key' => 'label', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 100],
                    ['key' => 'form_behavior', 'label' => 'Formulario', 'type' => 'select', 'required' => true, 'options' => [
                        ['value' => 'measurements', 'label' => 'Mediciones'],
                        ['value' => 'activity', 'label' => 'Actividad'],
                        ['value' => 'custom', 'label' => 'Personalizado'],
                    ]],
                ],
            ],
            'report_type_update' => [
                'label' => 'Editar tipo de reporte', 'icon' => 'edit', 'permission' => 'edit', 'offline' => 'online',
                'fields' => [
                    ['key' => 'service_report_type_id', 'label' => 'Tipo de reporte', 'type' => 'relation', 'required' => true,
                        'source' => ['model' => ServiceReportType::class, 'label' => ['label'], 'subtitle' => 'key', 'search' => ['label', 'key'], 'order' => ['sort_order', 'asc']]],
                    ['key' => 'label', 'label' => 'Nuevo nombre', 'type' => 'text', 'max' => 100, 'help' => 'Vacío = conservar.'],
                    ['key' => 'state', 'label' => 'Estado', 'type' => 'select', 'default' => 'keep', 'options' => $sisKeepOptions],
                ],
            ],
            'report_type_delete' => [
                'label' => 'Eliminar tipo de reporte', 'icon' => 'delete', 'permission' => 'delete', 'offline' => 'online', 'danger' => true,
                'confirm' => 'Si hay reportes que lo usan, se desactiva en lugar de eliminarse.',
                'fields' => [
                    ['key' => 'service_report_type_id', 'label' => 'Tipo de reporte', 'type' => 'relation', 'required' => true,
                        'source' => ['model' => ServiceReportType::class, 'label' => ['label'], 'subtitle' => 'key', 'search' => ['label', 'key'], 'order' => ['sort_order', 'asc']]],
                ],
            ],
            // Catálogo de términos de cotización
            'quote_term_create' => [
                'label' => 'Agregar término de cotización', 'icon' => 'add', 'permission' => 'create', 'offline' => 'online',
                'fields' => [
                    ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'required' => true, 'max' => 150],
                    ['key' => 'body', 'label' => 'Texto', 'type' => 'longtext', 'required' => true, 'max' => 20000],
                    ['key' => 'applies_to', 'label' => 'Aplica a', 'type' => 'select', 'required' => true, 'default' => 'both', 'options' => [
                        ['value' => 'product', 'label' => 'Productos'], ['value' => 'service', 'label' => 'Servicios'], ['value' => 'both', 'label' => 'Ambos'],
                    ]],
                    ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'integer', 'min' => 0, 'help' => 'Vacío = al final.'],
                    ['key' => 'is_default', 'label' => 'Marcado por defecto', 'type' => 'bool', 'default' => false],
                    ['key' => 'is_active', 'label' => 'Activo', 'type' => 'bool', 'default' => true],
                ],
            ],
            'quote_term_update' => [
                'label' => 'Editar término de cotización', 'icon' => 'edit', 'permission' => 'edit', 'offline' => 'online',
                'fields' => [
                    ['key' => 'quote_term_id', 'label' => 'Término', 'type' => 'relation', 'required' => true,
                        'source' => ['model' => QuoteTerm::class, 'label' => ['title'], 'subtitle' => 'applies_to', 'search' => ['title'], 'order' => ['sort_order', 'asc']]],
                    ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'max' => 150, 'help' => 'Vacío = conservar.'],
                    ['key' => 'body', 'label' => 'Texto', 'type' => 'longtext', 'max' => 20000, 'help' => 'Vacío = conservar.'],
                    ['key' => 'applies_to', 'label' => 'Aplica a', 'type' => 'select', 'help' => 'Vacío = conservar.', 'options' => [
                        ['value' => 'product', 'label' => 'Productos'], ['value' => 'service', 'label' => 'Servicios'], ['value' => 'both', 'label' => 'Ambos'],
                    ]],
                    ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'integer', 'min' => 0, 'help' => 'Vacío = conservar.'],
                    ['key' => 'default_state', 'label' => 'Marcado por defecto', 'type' => 'select', 'default' => 'keep', 'options' => [
                        ['value' => 'keep', 'label' => 'Sin cambio'], ['value' => '1', 'label' => 'Sí'], ['value' => '0', 'label' => 'No'],
                    ]],
                    ['key' => 'state', 'label' => 'Estado', 'type' => 'select', 'default' => 'keep', 'options' => $sisKeepOptions],
                ],
            ],
            'quote_term_move' => [
                'label' => 'Mover término de cotización', 'icon' => 'swap_vert', 'permission' => 'edit', 'offline' => 'online',
                'fields' => [
                    ['key' => 'quote_term_id', 'label' => 'Término', 'type' => 'relation', 'required' => true,
                        'source' => ['model' => QuoteTerm::class, 'label' => ['title'], 'subtitle' => 'applies_to', 'search' => ['title'], 'order' => ['sort_order', 'asc']]],
                    ['key' => 'direction', 'label' => 'Dirección', 'type' => 'select', 'required' => true, 'options' => [
                        ['value' => 'up', 'label' => 'Subir'], ['value' => 'down', 'label' => 'Bajar'],
                    ]],
                ],
            ],
            'quote_term_delete' => [
                'label' => 'Eliminar término de cotización', 'icon' => 'delete', 'permission' => 'delete', 'offline' => 'online', 'danger' => true,
                'confirm' => '¿Eliminar este término? Las cotizaciones ya creadas conservan su texto.',
                'fields' => [
                    ['key' => 'quote_term_id', 'label' => 'Término', 'type' => 'relation', 'required' => true,
                        'source' => ['model' => QuoteTerm::class, 'label' => ['title'], 'subtitle' => 'applies_to', 'search' => ['title'], 'order' => ['sort_order', 'asc']]],
                ],
            ],
        ],
    ],

    // ── DevOps: consola SQL (solo administradores) ─────────────────────────
    // 'devops' no está en config/modules.php a propósito (nunca asignable a un
    // rol): el administrador pasa por el bypass de User::hasPermission().
    'devops' => [
        'adapter'     => DevopsAdapter::class,
        'model'       => DevopsConsole::class,
        'admin_only'  => true,
        'online_only' => true,
        'fields'      => [],
        'actions' => [
            'execute_sql' => [
                'label' => 'Ejecutar SQL', 'icon' => 'terminal', 'permission' => 'view', 'offline' => 'online', 'danger' => true,
                'fields' => [
                    ['key' => 'sql', 'label' => 'Sentencia SQL', 'type' => 'longtext', 'required' => true, 'max' => 20000,
                        'help' => 'Una sola sentencia. SELECT/SHOW/DESCRIBE/EXPLAIN son lectura (máx. 500 filas); todo lo demás es escritura.'],
                    ['key' => 'confirmed', 'label' => 'Confirmo que esta sentencia modifica datos', 'type' => 'bool', 'default' => false,
                        'help' => 'Obligatorio en escrituras: antes se hace un respaldo completo de la base.'],
                ],
            ],
        ],
    ],
];
