# API móvil — Sistema (escrituras)

Complementa el contrato general `docs/api-movil-escrituras.md`. Definición:
`config/mobile_forms/sistema.php`. Adaptadores:
`app/Services/Mobile/Forms/Adapters/Sistema/`. Pruebas:
`tests/Feature/Mobile/Forms/SistemaFormsTest.php` y
`tests/Feature/Mobile/MobileSecurityFixesTest.php`.

**Decisión del dueño:** todo el grupo funciona **solo con internet**
(`online_only`). Usuarios y roles con los permisos normales del panel; la
configuración sensible (credenciales, configuración del sitio e integraciones,
configuración ERP y consola SQL) **completa, solo para administradores**
(`admin_only`: 403 a cualquier otro rol aunque tenga el permiso). `seo` no
tiene pantalla: no se declara y sigue prohibido.

Los adaptadores **llaman a los mismos métodos de los controladores del panel**
(`UserManageController`, `RoleController`, `CredentialController`,
`SettingController`, `IntegrationController`, `ErpSettingController`,
`DevOpsController`) con una petición interna autenticada como el usuario de la
app (`CallsPanelController`), así que validación, reglas, cifrado, bitácora y
respaldos son exactamente los del panel.

| Módulo | Alta | Edición | Borrado | Acciones | Quién |
|---|---|---|---|---|---|
| `users` (Usuarios) | sí | sí | **no** (se desactiva) | `suspend`, `activate` | `users,*` |
| `roles` (Roles) | sí | sí | sí | — | `roles,*` |
| `credentials` (Credenciales) | sí | sí | sí | `test_connection` | solo admin |
| `settings` (Configuración e integraciones) | — | sí (3 formularios) | — | `test_mail` | solo admin |
| `erp-settings` (Configuración ERP) | — | sí | — | 10 acciones de catálogos | solo admin |
| `devops` (Consola SQL) | — | — | — | `execute_sql` | solo admin |

---

## Correcciones de seguridad incluidas

- **R-01** (panel y app): quien no es administrador no puede dar de alta a un
  administrador, asignar el rol administrador, editar (ni cambiar la contraseña
  de) un administrador, borrarlo, ni editar el rol administrador.
  `User::ensureCanManage()` (usado por `UserManageController::store/update`) →
  422 en `role_id` al asignar el rol, 403 al tocar a un administrador.
  `RoleController::update` → 403 sobre el rol administrador.
- **R-08**: cambiar el rol de un usuario limpia su caché de permisos al momento
  (evento `updated` de `User`). Cambiar los permisos de un rol ya lo hacía; borrar
  un rol ahora también (sus usuarios se actualizan uno por uno).
- **W-01/MOV-01**: `POST /login` emite el token con `expires_at`
  (`config('sanctum.mobile_token_days')`, `MOBILE_TOKEN_DAYS`, 90 días) y lo
  devuelve en la respuesta (`expires_at`, ISO 8601). Vencido → 401. Además se
  **revocan todos los tokens de la app** del usuario al cambiarle la contraseña,
  el rol, o pasarlo a `suspended` (evento de `User`, cualquier camino: panel o
  app). `inactive` no revoca (los inactivos sí entran). La app ya maneja 401
  volviendo al login. Los tokens de `ApiClient` (N8N) no cambian.
- **FORBIDDEN** (`ModuleCatalogValidator`): `credentials`, `settings`,
  `erp-settings`, `devops` se permiten solo si `mobile_forms` los declara
  `admin_only`; `seo` sigue prohibido. Ayudas: `isSensitive()`, `isAllowed()`,
  `allowedFor($key, $user)` (sensible ⇒ además administrador).

---

## Usuarios (`users`)

Campos: `first_name`, `last_name`, `email`, `phone`, `position`, `status`
(`active`/`inactive`/`suspended`), `role_id` (relation a roles), `password`,
`rfc`, `curp`, `social_segurity_number` (los cuatro **`secret`**: nunca se
devuelven, solo `{has_value}`; vacío = conservar), `notification_copies`
(relation múltiple a usuarios), `emergency_contacts` (lines: `name`, `phone`,
`relationship`).

- Reglas = `UserManageController::store/update` (RFC obligatorio en alta con
  formato `^[A-Z0-9]{12,13}$`, CURP de 18, correo único, contraseña ≥ 8). La app
  manda la contraseña una vez; el adaptador la repite como confirmación.
- En edición, lo que no venga se conserva (secretos vacíos, copias y contactos
  ausentes), porque el panel exige/reemplaza esos campos.
- `suspend` («Desactivar acceso», `users,edit`): pasa a `suspended` por el mismo
  camino que una edición (R-01 aplica) y revoca sus tokens. No puedes
  desactivarte a ti mismo (422). `activate` lo regresa a `active`.
- No hay borrado desde la app.

## Roles (`roles`)

Campos: `name_role` (clave; «admin»/«administrador» reservados para
administradores), `name_role_es`, `description_role` y la matriz de permisos en
**cinco multiselect** `perm_view`, `perm_create`, `perm_edit`, `perm_delete`,
`perm_log` (valores = claves de `config/modules.php`; `perm_view` incluye además
los avisos `notif-*`). El panel descarta las acciones de un módulo sin «Ver».
Al guardar se limpia la caché de permisos de los usuarios del rol. Borrado: el
rol administrador nunca (422); los usuarios del rol quedan sin rol (se les
limpia la caché y se revocan sus tokens).

## Credenciales (`credentials`, solo admin)

Campos: `name`, `type` (texto; `mysql` para bases externas), `payload`
(`secret`, JSON; se guarda cifrado; nunca se devuelve; vacío = conservar; JSON
inválido → 422 del panel). Acción `test_connection` (permiso `view`, como el
panel; visible solo si `type = mysql`): campo opcional `payload` (vacío = probar
lo guardado). Éxito → `warnings: ["…"]`; fallo → 422 con el mensaje del panel.

## Configuración e integraciones (`settings`, solo admin)

No hay una fila natural: cada **registro es un formulario fijo** (modelo
virtual `Records\SettingsForm`; se lista, se busca por id y tiene `updated_at`
como cualquier otro). El campo `form` (solo lectura) dice cuál es, y los demás
campos traen `visible_when: {form: [...]}` para que la app muestre solo los suyos.

| id | `form` | Panel | Campos |
|---|---|---|---|
| 1 | `sitio` | `SettingController::update` | `ecommerce__iva_rate`, `ecommerce__usd_to_mxn_rate`, `ecommerce__cash_discount_percent`, `pool_calculator__*` (3), las 18 `catalog__*` de `SettingController::CATALOG_FIELDS` (enteros, decimales, colores, bool, texto) y `otros` (`keyvalue` con el resto de claves de la pantalla, sin `integraciones` ni `erp`) |
| 2 | `smtp` | `IntegrationController::update` | `mail_host`, `mail_port`, `mail_encryption`, `mail_username`, `mail_password` (secret), `mail_from_address`, `mail_from_name`, `mail_signature`, `mail_inbox_from_address`, `mail_inbox_from_name`, `mail_inbox_username`, `mail_inbox_password` (secret) |
| 3 | `mercadopago` | `IntegrationController::updateMercadoPago` | por aplicación `api` y `checkout_pro`: `mp_<app>_mode`, `mp_<app>_sandbox_public_key`, `mp_<app>_live_public_key`, `mp_<app>_sandbox_access_token`, `mp_<app>_live_access_token`, `mp_<app>_webhook_secret` (los tres últimos secret) |

- Clave del campo = clave de `settings` con `__` en lugar de `.`.
- Mismas validaciones del panel: las `catalog.*` se validan todas antes de
  guardar (422 junto al campo); IVA, tipo de cambio, descuento y calculadora
  fuera de rango **se descartan** como en el panel y el adaptador lo avisa en
  `warnings` («No se guardó …»). En `otros` solo se aceptan claves que existen en
  esa pantalla (422 si no).
- Secretos: nunca se devuelven (`{has_value}`), vacío = conservar, se guardan
  cifrados (`Crypt`) por el panel. Lo que no se envía en SMTP/Mercado Pago se
  conserva.
- Acción `test_mail` (solo en el formulario `smtp`, `settings,edit`, con
  `confirm`): campo `test_email`. Envía el mismo correo de prueba del panel con lo
  ya guardado. Éxito → `warnings: ["Correo de prueba enviado a …"]`; fallo → 422
  con el error.

## Configuración ERP (`erp-settings`, solo admin)

Registro único **id 1** (`Records\ErpSettingsForm`).

- Edición: `erp_values` (`keyvalue` de las claves `erp.*` existentes; claves
  ajenas → 422) y `quote_terms` (texto por defecto de términos del cotizador).
- Acciones (permiso del panel entre paréntesis), cada una con su diálogo:
  `service_type_create` (create), `service_type_update` (edit),
  `service_type_delete` (delete), `report_type_create` (create; `key`, `label`,
  `form_behavior`), `report_type_update` (edit), `report_type_delete` (delete),
  `quote_term_create` (create), `quote_term_update` (edit), `quote_term_move`
  (edit; `direction` up/down), `quote_term_delete` (delete). El registro del
  catálogo se elige con un campo `relation` (`service_type_id`,
  `service_report_type_id`, `quote_term_id`). En las de edición, vacío / «Sin
  cambio» (`state: keep`) = conservar. Borrar algo en uso lo desactiva (regla
  del panel) y el mensaje llega en `warnings`.
- **Corregido:** `service_types` no tiene `created_at/updated_at`; `ServiceType`
  ahora declara `public $timestamps = false;` (antes «Agregar/Editar tipo de
  servicio» daba 500 también en el panel). La prueba ya no se salta.

## Consola SQL (`devops`, solo admin)

Registro único **id 1** (`Records\DevopsConsole`). Sin alta/edición/borrado. Una
acción:

`POST /modulos/devops/1/acciones/execute_sql` con
`{"data": {"sql": "SELECT …", "confirmed": false}}`.

Llama **exactamente** a `DevOpsController::execute`: una sola sentencia,
clasificación lectura/escritura (solo `SELECT/SHOW/DESCRIBE/DESC/EXPLAIN` son
lectura), escritura solo con `confirmed: true` y tras un respaldo completo
(`DatabaseBackupService`), tope de 500 filas y bitácora en `system_logs` de
cada intento (también los rechazados).

**Formato del resultado** (la app debe pintarlo): el adaptador lo deja en
`result()` y el motor lo incluye como `result` en la respuesta (además del
resumen en `warnings`).

```jsonc
// Lectura
{"data": {...}, "warnings": ["2 fila(s)."],
 "result": {"ok": true, "type": "read", "columns": ["id", "email"],
            "rows": [[1, "a@x.com"], [2, "b@x.com"]], "row_count": 2, "truncated": false}}
// Escritura confirmada
{"data": {...}, "warnings": ["Sentencia ejecutada correctamente. Filas afectadas: 3. Respaldo: backup_….sql."],
 "result": {"ok": true, "type": "write", "message": "Sentencia ejecutada correctamente.",
            "affected": 3, "backup_file": "backup_….sql"}}
// Rechazo (varias sentencias, escritura sin confirmar, respaldo fallido o error de la base)
{"data": {...}, "warnings": ["Esta sentencia modifica datos y requiere confirmación explícita."],
 "result": {"ok": false, "message": "…", "requires_confirmation": true}}
```

- `rows` es una lista de filas; cada fila es una lista de valores en el orden de
  `columns`. `truncated: true` = había más de 500 filas.
- Los rechazos responden **200 con `ok: false`** (no 422) a propósito: el motor
  corre la acción en una transacción y una excepción desharía la entrada de
  bitácora que el panel escribe por cada intento. Si `requires_confirmation`, la
  app pide confirmar y reenvía con `confirmed: true`.
- `sql` vacío o de más de 20 000 caracteres → 422 (validación del panel).

---

## Definiciones de lectura (config/mobile_modules/sistema.php)

Agregadas en `config/mobile_modules/sistema.php` (así quedaron, salvo `devops`,
que no lleva fecha porque `system_logs` no tiene `updated_at`):

```php
'users' => [
    'model' => User::class, 'group' => 'Sistema', 'icon' => 'person',
    'with' => ['role'], 'order' => ['first_name', 'asc'],
    'search' => ['first_name', 'last_name', 'email', 'position'],
    'list' => ['title' => 'full_name', 'subtitle' => 'email', 'status' => 'status', 'date' => 'created_at'],
    'status_labels' => ['active' => 'Activo', 'inactive' => 'Inactivo', 'suspended' => 'Suspendido'],
    'fields' => [ // nunca rfc, curp, social_segurity_number, birthdate, password
        ['key' => 'role.name_role_es', 'label' => 'Rol', 'type' => 'text'],
        ['key' => 'position', 'label' => 'Puesto', 'type' => 'text'],
        ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'phone'],
        ['key' => 'email', 'label' => 'Correo', 'type' => 'email'],
        ['key' => 'status', 'label' => 'Estatus', 'type' => 'status'],
    ],
],
'roles' => [
    'model' => Role::class, 'group' => 'Sistema', 'icon' => 'shield',
    'order' => ['name_role', 'asc'], 'search' => ['name_role', 'name_role_es'],
    'list' => ['title' => ['name_role_es', 'name_role'], 'subtitle' => 'description_role'],
    'fields' => [['key' => 'description_role', 'label' => 'Descripción', 'type' => 'longtext']],
],
'credentials' => [ // solo admin (ModuleCatalogValidator::allowedFor)
    'model' => Credential::class, 'group' => 'Sistema', 'icon' => 'key',
    'order' => ['name', 'asc'], 'search' => ['name', 'type'],
    'list' => ['title' => 'name', 'subtitle' => 'type', 'date' => 'updated_at'],
    'fields' => [['key' => 'type', 'label' => 'Tipo', 'type' => 'text']], // nunca encrypted_payload
],
'settings' => [
    'model' => SettingsForm::class, 'group' => 'Sistema', 'icon' => 'settings',
    'order' => ['id', 'asc'], 'list' => ['title' => 'title', 'subtitle' => 'subtitle', 'date' => 'updated_at'],
],
'erp-settings' => [
    'model' => ErpSettingsForm::class, 'group' => 'Sistema', 'icon' => 'tune',
    'order' => ['id', 'asc'], 'list' => ['title' => 'title', 'subtitle' => 'subtitle', 'date' => 'updated_at'],
],
'devops' => [
    'model' => DevopsConsole::class, 'group' => 'Sistema', 'icon' => 'terminal',
    'order' => ['id', 'asc'], 'list' => ['title' => 'title', 'subtitle' => 'subtitle', 'date' => 'updated_at'],
],
```

Los modelos virtuales usan como alias una tabla real (`settings` /
`system_logs`) y exponen `title`/`subtitle`/`form` como accesores, así que pasan
`ModuleCatalogValidator`. Los sensibles (`credentials`, `settings`,
`erp-settings`, `devops`) solo los ve un admin: `ModuleCatalog::canView` y
`ModuleController` filtran con `ModuleCatalogValidator::allowedFor($key, $user)`
(un no admin no los ve en `/modulos` y recibe 403 al pedirlos).
