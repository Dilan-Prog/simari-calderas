<?php

use App\Models\Credential;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\DevopsConsole;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\ErpSettingsForm;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\SettingsForm;

/*
| Módulos de consulta de la app móvil — grupo «Sistema».
| Formato: ver App\Services\Mobile\ModuleCatalog. Verificar con: php artisan mobile:modules-check
| Escrituras: config/mobile_forms/sistema.php · docs/api-movil-modulos/sistema.md.
|
| Nunca se exponen RFC, CURP, NSS, fecha de nacimiento, contraseñas, tokens ni
| `encrypted_*`. credentials, settings, erp-settings y devops son configuración
| sensible (ModuleCatalogValidator::FORBIDDEN): solo existen porque mobile_forms
| los declara `admin_only`, y ModuleCatalog::canView solo los muestra a un
| administrador aunque otro rol tenga el permiso `<modulo>,view`.
| `seo` sigue prohibido.
*/

$sisGroup = 'Sistema';

return [
    'users' => [
        'model'  => User::class,
        'group'  => $sisGroup,
        'icon'   => 'person',
        'with'   => ['role'],
        'order'  => ['first_name', 'asc'],
        'search' => ['first_name', 'last_name', 'email', 'position'],
        'list'   => ['title' => 'full_name', 'subtitle' => 'email', 'status' => 'status', 'date' => 'created_at'],
        'status_labels' => ['active' => 'Activo', 'inactive' => 'Inactivo', 'suspended' => 'Suspendido'],
        'fields' => [
            ['key' => 'role.name_role_es', 'label' => 'Rol'],
            ['key' => 'position', 'label' => 'Puesto'],
            ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone'],
            ['key' => 'email', 'label' => 'Correo', 'type' => 'email'],
            ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
        ],
    ],

    'roles' => [
        'model'  => Role::class,
        'group'  => $sisGroup,
        'icon'   => 'shield',
        'order'  => ['name_role', 'asc'],
        'search' => ['name_role', 'name_role_es'],
        'list'   => ['title' => ['name_role_es', 'name_role'], 'subtitle' => 'description_role'],
        'fields' => [
            ['key' => 'name_role', 'label' => 'Clave'],
            ['key' => 'description_role', 'label' => 'Descripción', 'type' => 'longtext'],
        ],
    ],

    // Solo administradores. Nunca encrypted_payload.
    'credentials' => [
        'model'  => Credential::class,
        'group'  => $sisGroup,
        'icon'   => 'key',
        'order'  => ['name', 'asc'],
        'search' => ['name', 'type'],
        'list'   => ['title' => 'name', 'subtitle' => 'type', 'date' => 'updated_at'],
        'fields' => [['key' => 'type', 'label' => 'Tipo']],
    ],

    // Formularios fijos (modelos virtuales): 1 Sitio y tienda, 2 SMTP, 3 Mercado Pago.
    'settings' => [
        'model' => SettingsForm::class,
        'group' => $sisGroup,
        'icon'  => 'settings',
        'order' => ['id', 'asc'],
        'list'  => ['title' => 'title', 'subtitle' => 'subtitle', 'date' => 'updated_at'],
    ],

    'erp-settings' => [
        'model' => ErpSettingsForm::class,
        'group' => $sisGroup,
        'icon'  => 'tune',
        'order' => ['id', 'asc'],
        'list'  => ['title' => 'title', 'subtitle' => 'subtitle', 'date' => 'updated_at'],
    ],

    'devops' => [
        'model' => DevopsConsole::class,
        'group' => $sisGroup,
        'icon'  => 'terminal',
        'order' => ['id', 'asc'],
        'list'  => ['title' => 'title', 'subtitle' => 'subtitle'],
    ],
];
