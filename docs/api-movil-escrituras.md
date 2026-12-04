# API móvil — escrituras genéricas de módulos (contrato)

Contrato entre el backend (`simari-calderas`) y la app (`equiterm-app-movil`) para
dar de alta, editar, borrar y ejecutar acciones en los módulos del panel desde la
app, con soporte sin internet (Bandeja de salida). Complementa `docs/api-movil.md`
(«Más módulos», solo lectura). Plan y reglas por módulo: `docs/anotaciones.md`
(anotación 15) del repo de la app y la bóveda `13-App-Movil/03-Plan-Offline-por-Modulo`.

Prefijo: `/api/mobile/v1`. Todas las rutas requieren `auth:sanctum` + `mobile.user`.

Índice de módulos (grupo, operaciones y modo sin internet): `docs/api-movil-modulos/README.md`.

### Cambios del 4 dic 2026 — «Modo gallo» (repartidores)

1. Nuevo `GET /modo-gallo/entregas` (permiso `pickups,view`): recolecciones del chofer
   autenticado en `programada|en_ruta|recolectada`, ordenadas por fecha, horario e id.
   `{data:[{id, number, type, type_label, status, status_label, scheduled_date,
   time_window, counterpart, contact_name, contact_phone, address, notes, updated_at,
   items:[{id, description, quantity, unit, product_id, product_name, sales_order_id,
   sales_order_number}]}]}`.
2. Nuevas acciones de `pickups` (validate, `check_version: false`, permiso `edit`,
   solo el chofer asignado o un administrador): `start_route` (sin campos → `en_ruta`) y
   `deliver` (`files[photos][]` 1–10, `signature_data` PNG data URI, `signed_by_name`;
   → `entregada` + Entrega de Material y entrega en el pedido por cada pedido ligado;
   `result.material_delivery_reports` y `result.sales_order_deliveries`; lo que no se
   pudo generar va en `warnings`). Detalle en `docs/api-movil-modulos/operacion.md`.
3. `PickupStatus`: se permite `recolectada → en_ruta`.

### Cambios de la integración (3 dic 2026) que la app debe aplicar

1. **Catálogos dependientes** (§ 1.1): el esquema de cada `relation` trae `depends_on`
   (lista de campos) y `filter_by_record` (bool). La app llama al catálogo con
   `record_id=<id>` (si `filter_by_record`) y `depends[<campo>]=<valor>` por cada campo
   de `depends_on`. **Ya no existe `filter[col]=valor`.** Sin el valor del que depende,
   el catálogo responde vacío; sin `record_id` cuando hace falta, 422.
   Al escribir, el servidor valida el filtro → 422 en la ruta del campo.
2. Cada `relation` trae `target_module` (clave de `mobile_modules` a la que apunta, o
   `null`): la app puede ofrecer ahí registros de ese módulo creados sin internet
   (`local:<client_id>`, § 6).
3. Cada operación y acción del esquema trae `check_version` (bool): si es `false` la
   app puede mandar `base_version` pero el servidor no la compara (no habrá 409 por
   versión; el adaptador revalida).
4. Pistas nuevas en campos: `hidden`, `default_from_record`, `readonly_on_create`,
   `write_only` (ver § 1). Desaparecen `filter_by_record`/`filter_by_field`/`scope`/
   `options_from_values` como llaves del campo.
5. `permission` puede venir también en `create`/`update`/`delete` (p. ej.
   `chemical-planning` crea con `edit`). La app debe usar `permissions` del esquema
   (o `create/update/delete` de `/formularios`), no suponer `<m>,create`.
6. Respuestas de escritura pueden traer `result` (p. ej. filas de la consola SQL).
7. Errores 422: las claves de `errors` son la **ruta del campo sin prefijo `data.`**
   (`customer_id`, `items.0.product_id`), también para los `local:` (antes llevaban `data.`).
8. Fotos y archivos al editar: **solo se agregan** (§ 3.1).
9. Nuevos módulos de lectura: `technical-services`, `goals` (Metas, permiso
   `crm-reports`), `users`, `roles` y, solo administradores, `credentials`,
   `settings`, `erp-settings`, `devops`. Nuevo escribible: `goals`.
10. `sales-orders.generate_receivable` pasa a `offline: validate` (409 si el pedido ya
    tiene CxC). `sales-orders.register_delivery` y `stock-counts.capture` y
    `monitoring.record_entry` llevan `check_version: false`.
11. `POST /reportes` y `POST /servicios` exigen además `,view` (W-13). Login devuelve
    `expires_at` (docs/api-movil.md).
12. `sales-products` y `products` (lectura) ya no exponen `cost` ni `supplier_sku`.

---

## 1. Declaración de un módulo escribible

Archivo por grupo: `config/mobile_forms/<grupo>.php` (servicio, ventas, operacion,
finanzas, tienda, sistema). Se cargan todos con `config('mobile_forms')` (igual que
`mobile_modules`). La clave del módulo es la misma de `config/modules.php` y de
`config/mobile_modules/`.

```php
'suppliers' => [
    'adapter'    => \App\Services\Mobile\Forms\Adapters\Operacion\SupplierAdapter::class,
    'admin_only' => false,            // true: solo administradores (configuración sensible)
    'online_only'=> false,            // true: la app nunca lo encola (todo el módulo)
    'fields' => [                     // formulario de alta / edición
        ['key' => 'company_name', 'label' => 'Empresa', 'type' => 'text', 'required' => true, 'max' => 255],
        ['key' => 'status', 'label' => 'Estatus', 'type' => 'select',
         'options' => [['value' => 'active', 'label' => 'Activo'], ['value' => 'inactive', 'label' => 'Inactivo']]],
        ['key' => 'customer_id', 'label' => 'Cliente', 'type' => 'relation',
         'source' => ['model' => \App\Models\Customer::class, 'label' => ['company', 'first_name'],
                      'subtitle' => 'email', 'search' => ['company', 'first_name', 'last_name', 'email'],
                      'where' => [['status', '=', 'active']], 'order' => ['company', 'asc']]],
        ['key' => 'items', 'label' => 'Partidas', 'type' => 'lines', 'min' => 1, 'fields' => [ /* subcampos */ ]],
        ['key' => 'notes', 'label' => 'Notas', 'type' => 'longtext', 'section' => 'Otros'],
    ],
    'create' => ['offline' => 'full'],                       // permiso: <modulo>,create
    'update' => ['offline' => 'validate'],                   // permiso: <modulo>,edit
    'delete' => ['offline' => 'online', 'confirm' => '¿Eliminar este proveedor?'],  // permiso: <modulo>,delete
    // 'create' => ['offline' => 'full', 'permission' => 'edit'],   // permiso distinto (como el panel)
    // 'update' => ['offline' => 'validate', 'check_version' => false],
    'actions' => [                                           // acciones sobre un registro
        'ship' => [
            'label' => 'Enviar', 'icon' => 'local_shipping', 'permission' => 'edit',
            'offline' => 'validate', 'confirm' => 'Se descontará el stock del almacén origen.',
            'visible_when' => ['status' => ['borrador']],     // la app oculta el botón si no cumple
            'fields' => [ /* campos del diálogo de la acción, mismo formato */ ],
            'danger' => false,
        ],
    ],
],
```

- Omitir `create`, `update` o `delete` = esa operación no existe en la app.
- `offline`: `full` (se encola y se envía tal cual), `validate` (se encola; el
  servidor revalida y puede responder 409/422 que la app muestra como conflicto),
  `online` (la app solo lo permite con conexión).
- `section`: agrupa campos en el formulario. `help`: texto de ayuda.
- `visible_when` en campos y acciones: `['campo' => [valores]]` sobre los valores
  actuales del registro/formulario.
- `default`: valor inicial en altas.
- `readonly_on_update` en campos: solo se captura al crear.
- `readonly_on_create` en campos: solo se captura al editar (al crear la app no lo
  muestra; el servidor lo ignora).
- `hidden: true` en campos: la app no lo muestra; lo llena sola (ids de renglones,
  `from_status`, fecha original…).
- `default_from_record: 'atributo'` (campos de acciones): valor inicial del diálogo =
  ese valor del registro (`values` de `GET /modulos/{m}/{id}/valores`, o el atributo de
  la copia local). Ej.: `from_status` ← `status`, `original_date` ← `service_date`.
- `write_only: true`: como `secret` pero de cualquier tipo (p. ej. `cost` de productos):
  el servidor nunca lo devuelve en `values`, en edición vacío = conservar, sin `default`.
- `check_version` (bool, opcional) en una operación o acción: `false` = el motor no
  compara `base_version` (el adaptador revalida lo que importa; útil en capturas que
  se encolan varias veces sobre el mismo registro); `true` = siempre. Sin la llave: se
  compara en `validate` o si el adaptador tiene `$alwaysCheckVersion`. El esquema
  siempre trae el valor efectivo.
- `permission` en `create`/`update`/`delete` (opcional): igual que en acciones
  (`view|create|edit|delete|log` u `otro-modulo,accion`). Sin la llave: `create`,
  `edit`, `delete`.
- `permission` a nivel de **módulo** (opcional, en `mobile_modules` o `mobile_forms`):
  la fila de `config/modules.php` que da los permisos cuando no es la clave del módulo
  (p. ej. `goals` ⇒ `crm-reports`, como el panel).
- `offline` es obligatorio en cada operación y acción (`mobile:forms-check` lo
  revisa); si falta, el motor lo trata como `online`. `online_only => true` fuerza
  `online` en todas.
- `permission` de una acción: `view|create|edit|delete|log` del mismo módulo, o
  `otro-modulo,accion` (además siempre se exige `<modulo>,view`).
- `title` (opcional, ruta o lista de rutas): título de la respuesta cuando el
  módulo no está en `config/mobile_modules` (si no, se prueban `folio`, `number`,
  `code`, `name`, `title`, `company_name`, `subject`, `description`).

### Opciones de `select` / `multiselect`

`options` acepta una lista `[{value, label}]`, un mapa `valor => etiqueta`, una
lista de textos o una clase de enum (usa `label()` si existe). `options_from =>
'clave.de.config'` lee las opciones de config con cualquiera de esos formatos. El
motor las resuelve a `[{value, label}]` antes de entregar la definición al
adaptador (así `FieldRules` valida con `in:`) y en el esquema.

### `source` de un campo `relation`

Nunca se manda a la app (el esquema solo dice `type: relation` y `multiple`); la app
pide las opciones a `GET /modulos/{m}/catalogo/{campo}`. Tres formas:

```php
// 1) Modelo
'source' => ['model' => Customer::class,
             'label' => ['company', 'first_name'],      // arreglo: la primera ruta con valor
             // 'label' => '{first_name} {last_name}',  // texto con {ruta}: plantilla
             'subtitle' => 'email', 'value' => 'id',     // value: columna (por defecto la llave)
             'search' => ['company', 'first_name', 'contact.email'],  // rel.col con whereHas
             'where' => [['status', '=', 'active'], ['type', 'in', ['a', 'b']]],
             'where_null' => [...], 'where_not_null' => [...], 'with' => [...],
             'order' => ['company', 'asc']],
// 2) Callback para catálogos especiales (público; estático o de instancia vía app())
'source' => ['callback' => [AlgunServicio::class, 'opciones']],
// 3) Config
'source' => ['options_from' => 'shop.carriers'],
```

El callback recibe un arreglo `['q', 'page', 'per_page' => 50, 'ids', 'user', 'module',
'field', 'record', 'depends']` y devuelve: una lista de opciones (formato de `options`; el motor filtra por
`q`/`ids` y pagina), un `Builder`/paginador de modelos (se usan `label`/`subtitle`/
`value` del source) o `['data' => [{value,label,subtitle}], 'current_page', 'last_page']`
(ya filtrado). Con `ids[]` el modelo se consulta **sin** `where` (para mostrar la
etiqueta de un valor que ya no cumple el filtro, p. ej. un cliente inactivo).

### 1.1 Catálogos dependientes (`depends_on` / `filter_by_record`)

Un catálogo puede depender del **registro** sobre el que se edita o se ejecuta la
acción, y/o del valor de **otros campos** del formulario. Se declara dentro de `source`:

```php
// Modelo: columna del catálogo = valor
'source' => ['model' => MonitoringProgramItem::class, 'label' => ['name'],
             'filter_by_record' => ['program_id' => 'id']],              // columna ⇐ atributo del registro
'source' => ['model' => PipelineStage::class, 'label' => ['name'],
             'filter_by_field'  => ['pipeline_id' => 'pipeline_id']],    // columna ⇐ campo del formulario
// Callback: recibe 'record' (Model o null) y 'depends' ([campo => valor])
'source' => ['callback' => [PaymentAdapter::class, 'openDocumentOptions'],
             'filter_by_record' => true,                                 // opcional
             'filter_by_field'  => ['document_type', 'direction', 'customer_id', 'supplier_id']],
```

**Esquema público** (lo que ve la app) en cada `relation`:
`depends_on: [campos]` (los de `filter_by_field`) y `filter_by_record: bool`.

**Catálogo**: `GET /modulos/{m}/catalogo/{campo}?record_id=<id>&depends[<campo>]=<valor>`.
- `filter_by_record: true` ⇒ `record_id` obligatorio (id del registro abierto); si
  falta → 422 `errors.record_id`; si no existe → 404. (Con callback es opcional.)
- Cada campo de `depends_on` ⇒ `depends[<campo>]`. **Cómo resolver el nombre**: si el
  campo está dentro de un `lines` y ese renglón tiene un subcampo con ese nombre, es el
  hermano del mismo renglón; si no, es un campo del formulario (o del diálogo de la
  acción); si tampoco está ahí, es un atributo del registro (la app lo toma de
  `values`). Ej.: `payments.allocations.document_id` depende de `document_type`
  (hermano), `direction`, `customer_id`, `supplier_id` (formulario; en la acción
  «Aplicar», del pago).
- Falta un valor del que depende ⇒ `data: []` (la app debe pedir primero ese campo y
  limpiar el valor dependiente cuando cambie).
- `ids[]` resuelve etiquetas **sin** los filtros fijos (`where`) ni los de dependencia
  de modelo (para pintar un valor ya elegido).

**Validación al escribir**: el motor revisa que cada valor elegido en un campo
dependiente cumpla el filtro de dependencia con los datos enviados (y el registro):
si no, **422** con la ruta del campo (`to_stage_id`, `items.0.sales_order_item_id`,
`allocations.1.document_id`) y el mensaje «La opción elegida en «…» no corresponde a
…». Los filtros fijos (`where`, p. ej. estado) **no** se revalidan ahí: si el registro
cambió de estado mientras estaba en la Bandeja lo decide el adaptador (409/422).

Dónde se usa hoy:

| Módulo · campo | Depende de |
|---|---|
| `monitoring` · `record_entry.item_id` | registro (`program_id = id` del programa) |
| `monitoring` · `record_entry.equipment_id` | registro (`customer_id` del programa) |
| `material-delivery-reports` · `items.sales_order_item_id` | `sales_order_id` |
| `sales-orders` · `register_delivery.item_id` | registro (partidas del pedido) |
| `deals` · `pipeline_stage_id` | `pipeline_id` |
| `deals` · `move_stage.to_stage_id` | registro (`pipeline_id` del negocio) |
| `payments` · `allocations.document_id` (alta y `apply`) | `document_type`, `direction`, `customer_id`, `supplier_id` (callback: abiertos con saldo de esa contraparte) |

### 1.2 `target_module` de un `relation`

El esquema trae `target_module`: la clave del módulo de `config/mobile_modules` cuyos
registros ofrece el catálogo (p. ej. `customer_id` → `clients`, `pipeline_id` →
`pipeline`), o `null`. La app puede mezclar ahí los registros de ese módulo creados
sin internet (con `local:<client_id>`, § 6). Se calcula por el modelo del `source`
(prefiriendo el módulo que tiene alta en la app); `source.target_module` lo fija a
mano (`false` = ninguno).

### Tipos de campo

`text`, `longtext`, `email`, `phone`, `url`, `number` (decimal), `integer`,
`money`, `percent`, `date` (`Y-m-d`), `time` (`H:i`), `datetime` (ISO 8601), `bool`,
`select` (`options` fijas), `multiselect`, `relation` (catálogo con búsqueda,
`multiple` opcional), `lines` (renglones con `fields`), `photo`, `photos`,
`file`, `signature` (PNG en data URI), `secret` (solo escritura: el servidor nunca
lo devuelve, solo `has_value`), `color` (`#RRGGBB`), `tags` (lista de textos),
`keyvalue` (lista `{key,value}`).

Reglas: `required`, `min`, `max`, `step`, `pattern`. Son orientativas para la app;
**la validación real es la del adaptador** (las mismas reglas del panel).

## 2. Adaptador por módulo

`App\Services\Mobile\Forms\Adapters\<Grupo>\<Nombre>Adapter` implementa
`App\Services\Mobile\Forms\ModuleFormAdapter`:

```php
interface ModuleFormAdapter {
    public function values(Model $record): array;                                   // valores actuales para editar
    public function create(array $data, WriteContext $ctx): Model;
    public function update(Model $record, array $data, WriteContext $ctx): Model;
    public function delete(Model $record, WriteContext $ctx): void;
    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model;
}
```

- Clase base `App\Services\Mobile\Forms\BaseAdapter`: `values()` desde `fields`,
  `create/update` con `validate()` + asignación campo por campo (no `fill()` a
  ciegas), `delete()` con `$record->delete()`, `action()` lanza 404.
- **Reglas de negocio = las del panel:** el adaptador llama a los servicios
  existentes (`FinanceService`, `InventoryService::applyMovement`,
  `WarehouseTransferService`, `ProductionService`, `PickupService`, `QuoteService`,
  `DealService`, `LeadService`, `ProjectService`, etc.). Nunca duplica lógica.
- `WriteContext` (`App\Services\Mobile\Forms\WriteContext`): `user`,
  `occurredAt` (Carbon, ya validado), `idempotencyKey`, `clientId` (uuid local),
  `baseVersion` (`updated_at` ISO que la app tenía), `files` (UploadedFile por campo),
  `isReplayFromQueue` (bool, cabecera `X-Queued: 1`).
- Avisos no bloqueantes: `$this->warn('...')` en un adaptador que extiende
  `BaseAdapter` (o una propiedad `$warnings` / método `warnings()`); el motor los
  devuelve en `warnings`. El motor pide un adaptador nuevo por petición.
- El motor ejecuta cada escritura (chequeo de versión + adaptador + bitácora)
  dentro de **una transacción**: si el adaptador lanza cualquier error, no queda
  nada a medias en la base (los archivos ya guardados en disco sí quedan).
- Errores:
  - `Illuminate\Validation\ValidationException` → 422 `{message, errors}`.
  - `DomainException` → 422 `{message}` (mensaje en español para el usuario).
  - `App\Services\Mobile\Forms\ConflictException` → 409
    `{message, conflict: {server_version, server_values}}`. Si el adaptador la lanza
    sin versión ni valores, el motor los llena con `values()` del registro.
  - `ModelNotFoundException` → 404 `{message}`; `AuthorizationException` → 403 `{message}`.
- Control de versión: el motor compara `baseVersion` contra `updated_at` del
  registro **antes** de llamar a `update`/`delete`/`action` cuando la operación es
  `validate`; si difiere responde 409 con los valores del servidor. Un adaptador
  puede pedir el chequeo siempre con `public bool $alwaysCheckVersion = true;`
  (formularios que reemplazan todo: fases, partidas, líneas). `check_version` en la
  operación/acción manda sobre ambos (`false` = nunca; el esquema expone el efectivo).
- Búsqueda del registro: con los filtros fijos de `mobile_modules`, **salvo** en
  operaciones/acciones `offline: full`, que lo buscan sin ellos: un reenvío sobre un
  registro que ya salió de la lista (p. ej. un carrito ya descartado) llega al
  adaptador, que lo ignora en silencio (200) en vez de 404.
- Resultado: si el adaptador tiene `result()` y devuelve algo, el motor lo pone en
  `result` de la respuesta (consola SQL de `devops`). La comparación es por
  instante a nivel de segundos (`2026-12-03T10:00:00-06:00` = `2026-12-03T16:00:00Z`).
  Si la app no manda `base_version` no se compara; si manda algo que no es fecha → 422.
  El registro se lee con `lockForUpdate` antes de comparar.
- Folios: si el servicio del panel genera folio con `max()+1`, envolver la llamada
  con `App\Support\Mobile\RetryOnDuplicate::run(fn () => ..., 3)` (reintenta ante
  MySQL 1062).
- Inventario: antes de cualquier salida/ajuste negativo pedido desde la app,
  `App\Services\Mobile\Guards\StockGuard::ensureAvailable($warehouseId, $productId, $qty)`
  (lanza `DomainException` con el saldo actual).
- Hora real: si el modelo tiene una fecha "de cuándo pasó" (movido de etapa,
  primer contacto, fecha de pago…), usar `$ctx->occurredAt` en vez de `now()`
  cuando el servicio lo permita.
- Nunca exponer en `values()`: `cost`/`supplier_sku` de productos, RFC/CURP/NSS de
  usuarios, contraseñas, tokens, `encrypted_*`.

## 3. Endpoints

| Método | Ruta | Permiso | Qué hace |
|---|---|---|---|
| GET | `/formularios` | — | Lista de módulos escribibles que el usuario puede usar: `[{key, label, create, update, delete, actions:[keys], online_only, schema_version}]` |
| GET | `/modulos/{m}/esquema` | `m,view` | Esquema completo: `{key, label, schema_version, online_only, fields, create, update, delete, actions, permissions:{create,edit,delete}}`. `schema_version` = hash del esquema, para caché |
| GET | `/modulos/{m}/catalogo/{campo}?q=&page=&ids[]=&record_id=&depends[campo]=` | `m,view` | Opciones de un campo `relation` (también `lines.<sub>`): `{data:[{value,label,subtitle}], meta:{current_page,last_page}}`, 50 por página. `ids[]` resuelve etiquetas de valores ya elegidos; `record_id`/`depends` para catálogos dependientes (§ 1.1) |
| GET | `/modulos/{m}/{id}/valores` | `m,edit` | `{values, version, actions:[{key, enabled}]}` para precargar la edición |
| POST | `/modulos/{m}` | `m,create` (+view) | Alta. Cuerpo JSON `{data, occurred_at?, client_id?}` o multipart con `payload` (JSON de lo mismo) + `files[campo]` / `files[campo][]` |
| PUT | `/modulos/{m}/{id}` | `m,edit` (+view) | Edición. `{data, base_version, occurred_at?}`. Multipart: `POST` con `_method=PUT` |
| DELETE | `/modulos/{m}/{id}?base_version=` | `m,delete` (+view) | Borrado |
| POST | `/modulos/{m}/{id}/acciones/{accion}` | el de la acción (+view) | `{data, base_version, occurred_at?}` |
| GET | `/modo-gallo/entregas` | `pickups,view` | Entregas pendientes del chofer autenticado (formato en `docs/api-movil-modulos/operacion.md`, «Modo gallo») |
| GET | `/modulos/{m}/sync?desde=ISO&page=` | `m,view` | Cambios para la base local: `{data:[{id, version, row, detail}], meta:{server_time, current_page, last_page}}` con registros `updated_at > desde` (o todos si no hay `desde`), 200 por página. `row` = formato de la lista de `ModuleCatalog`, `detail` = formato del detalle. Con `?ids=1` responde `{ids:[...]}` (todos los ids visibles) para que la app borre los que ya no existen |

Respuesta de escritura correcta (201 alta, 200 resto):
`{data: {id, title, version, row, detail}, warnings: [], result?: {...}}` (en DELETE
`{data:{id, deleted:true}, warnings}`). `result` solo aparece si el adaptador lo
devuelve (hoy: `devops.execute_sql` y `pickups.deliver`, formato en `docs/api-movil-modulos/sistema.md`).

Errores de validación (422): `{message, errors: {<ruta>: [mensajes]}}` donde `<ruta>`
es la del campo **sin prefijo `data.`**: `customer_id`, `items.0.product_id`,
`allocations.1.document_id`. Las únicas claves que no son campos: `data` (el cuerpo no
es objeto), `payload` (multipart con JSON inválido), `base_version`, `client_id`,
`record_id` (catálogo).

- `title` = el folio/título oficial (la app reemplaza el folio provisional).
- `row`/`detail` tienen el formato de `ModuleCatalog` (lista y detalle de «Más
  módulos»). Si el módulo no está en `config/mobile_modules`: `row` mínimo
  `{id, title, subtitle:null, status:null, status_label:null, amount:null, date:null}`
  y `detail` = `row + {fields:[], children:[]}`.

### Formas exactas de respuesta (implementación)

- `GET /formularios` → `{data: [{key, label, group, icon, create, update, delete,
  actions:[keys permitidas], online_only, schema_version}]}`. `create/update/delete`
  son booleanos ya con permisos. Solo aparecen módulos con al menos una operación permitida.
- `GET /modulos/{m}/esquema` → sin envoltura `data`:
  `{key, label, schema_version, online_only, admin_only, fields, create, update, delete,
  actions, permissions}`.
  - `fields`: los de la definición sin `source`, `options_from` ni `rules`; `select`
    con `options` ya resueltas; `relation` con `multiple` (bool), `depends_on` (lista),
    `filter_by_record` (bool) y `target_module` (texto o null); `lines` con sus `fields`.
    Pistas que pueden venir: `required`, `min`, `max`, `step`, `pattern`, `section`,
    `help`, `default`, `visible_when`, `readonly_on_update`, `readonly_on_create`,
    `hidden`, `default_from_record`, `write_only`, `accept`, `max_kb`.
  - `create/update/delete`: `{offline, check_version, permission?, confirm?, visible_when?, …}`
    o `null` si no existe.
  - `actions`: lista `[{key, label, icon, permission, offline, check_version, confirm,
    visible_when, fields, danger, help?}]`.
  - `permissions`: `{create, edit, delete, actions: {<accion>: bool}}` (del usuario).
  - `schema_version`: 16 caracteres hex, igual para todos los usuarios (no incluye `permissions`).
- `GET /modulos/{m}/catalogo/{campo}`: `campo` puede ser `campo`, `lineas.subcampo`
  (p. ej. `items.product_id`) o `accion.campo` (campos del diálogo de una acción).
  También sirve para `select`/`multiselect` (sus `options`). Respuesta
  `{data:[{value,label,subtitle}], meta:{current_page,last_page,per_page:50}}`; con
  `ids[]` devuelve solo esos valores (una página). 404 si el campo no existe o no
  tiene catálogo.
- `GET /modulos/{m}/{id}/valores` → sin envoltura: `{values, version, actions:[{key, enabled}]}`.
  Permiso: `m,view` y (`m,edit` **o** el permiso de alguna acción). `actions` trae
  todas las acciones; `enabled` = el usuario tiene el permiso && cumple `visible_when`
  (sobre atributos del registro + `values`) && `adapter->actionEnabled()`.
- Escrituras: 404 si la operación/acción no está declarada; 403 por permisos; el
  cuerpo `data` debe ser objeto (si no, 422). En DELETE `base_version` va en la
  consulta (`?base_version=`) o en el cuerpo. Un `local:` en cualquier nivel de
  `data` → 422 con `errors` por ruta (`data.items.0.product_id`).
- `GET /modulos/{m}/sync`: registros con `updated_at >= desde` (mayor **o igual**,
  para no perder cambios del mismo segundo; la app hace upsert por `id`), en orden
  `updated_at, id`. `meta` = `{server_time, current_page, last_page, total}`; la app
  guarda `server_time` (tomado **antes** de consultar) como el próximo `desde`.
  `desde` inválido → 422. Si el módulo no está en `mobile_modules`, `row`/`detail`
  mínimos. Con `ids=1` → `{ids:[...]}`. Los filtros fijos de `mobile_modules`
  (`where`, `has`…) se respetan en todo (también al buscar el registro a escribir).
- `admin_only` → 403 si no es administrador, aunque tenga el permiso.
- Módulos de `ModuleCatalogValidator::FORBIDDEN` solo se exponen si están en
  `mobile_forms` con `admin_only => true`, y entonces **solo a administradores** (en
  lectura `GET /modulos`, `/modulos/{m}`, `/sync`, y en escritura): un rol con
  `<m>,view` que no es administrador recibe 403 y no los ve en las listas.

### 3.1 Fotos y archivos al editar

- Campos `photo`/`photos`/`file`/`signature`: los archivos **nuevos** van en multipart
  `files[campo]` / `files[campo][]` (firma: PNG en data URI dentro de `data`).
- En edición los archivos **solo se agregan** (al final de la galería). Lo que la app
  mande en `data[campo]` para fotos ya existentes (urls/ids) **se ignora**: no borra ni
  reordena. Para quitar una foto existe una acción explícita del módulo
  (`products.delete_photo`, `service-pages.remove_image`); sin esa acción, las fotos
  existentes solo se quitan en el panel.
- `values` no devuelve fotos ni archivos (la app los muestra desde `detail`).

## 4. Idempotencia (todas las escrituras de arriba)

- Cabecera **`Idempotency-Key` obligatoria** (1–100 caracteres `[A-Za-z0-9._:-]`)
  en POST/PUT/DELETE de `/modulos/*`. Sin ella → 400 `{message}`.
- Middleware `mobile.idempotent` + tabla `mobile_idempotency_keys`
  (`key` único, `user_id`, `method`, `path`, `request_hash`, `status_code`,
  `response_body`, `completed_at`, timestamps).
  - Misma clave, mismo usuario, ya completada → misma respuesta guardada + cabecera
    `Idempotent-Replayed: true`.
  - Misma clave de otro usuario → 422.
  - Misma clave con otra ruta o cuerpo distinto → 422 `Idempotency-Key reutilizada`.
  - Misma clave todavía en proceso → 409 `{message, retry_after: 2}`.
  - Solo se guardan respuestas 2xx y 4xx definitivas (400, 403, 404, 409, 422); los
    5xx liberan la clave para reintentar.
  - La reserva es un `INSERT` sobre la llave única `key`: de dos peticiones
    simultáneas una procesa y la otra recibe 409 `retry_after` (más cabecera
    `Retry-After: 2`). Una reserva sin terminar de más de 5 minutos (proceso caído)
    la toma la siguiente petición.
  - «Cuerpo distinto» = hash de la consulta + el cuerpo (JSON o campos multipart,
    llaves ordenadas) + tamaño y sha256 de cada archivo.
  - La respuesta repetida conserva el código original (201, 409, 422…).
  - Solo aplica a `POST/PUT/DELETE /modulos/*`; `POST /reportes` y `POST /servicios`
    siguen con su idempotencia propia (docs/api-movil.md).
- Comando `mobile:idempotency-prune` (diario) borra claves de más de 30 días.

## 5. `occurred_at` y cola

- `occurred_at` (ISO 8601) = cuándo se hizo en el teléfono. Se acepta si no está
  más de 5 minutos en el futuro ni más de 30 días en el pasado; si no (o si no es
  una fecha), se usa `now()`. Llega al adaptador en la zona horaria de la app.
- `X-Queued: 1` indica que viene de la Bandeja (solo informativo / bitácora).
- La app trata como **definitivos** (no reintenta, muestra al usuario): 400, 403,
  404, 409 (salvo `retry_after`), 422. Reintenta: red, 408, 429, 5xx.

## 6. Dependencias entre registros creados sin internet (app)

- Cada alta lleva `client_id` (uuid). Si otro registro encolado apunta a uno que aún
  no existe en el servidor, la app pone en el campo `"local:<client_id>"` y no lo
  envía hasta que el padre se sincronizó; al sincronizar el padre, sustituye por el
  id real. El servidor **nunca** recibe `local:`; si lo recibe responde 422.

## 7. Reglas de seguridad

- Escrituras exigen `<modulo>,<accion>` **y** `<modulo>,view`.
- 403 es definitivo en la Bandeja.
- Bitácora: los modelos con `LogsActivity` registran solos; las acciones del motor
  agregan en `system_logs` una entrada `mobile_write` con módulo, operación, id,
  `occurred_at` e `Idempotency-Key` (sin el cuerpo).
- `secret`: nunca se devuelve; vacío = conservar el valor actual.
- Entrada de bitácora: `entity_type = mobile_write`, `entity_id` = id del registro,
  `action` = `create|update|delete|action:<accion>`, `new_value` =
  `{module, operation, action, id, occurred_at, idempotency_key, client_id, queued}`.

## 8. Revisión de las definiciones

`php artisan mobile:forms-check [modulo]` revisa todo `config/mobile_forms`:
adaptador (existe, implementa `ModuleFormAdapter`, se puede instanciar), modelo
resuelto, clave de permiso en `config/modules.php` (salvo `admin_only`), módulos
sensibles con `admin_only`, tipos de campo, opciones de select, `source` de relation
(modelo + `label`, callback público u `options_from`), dependencias (`filter_by_record`
/ `filter_by_field` con columnas existentes y campos que existen), pistas mal puestas
(`filter_by_*`, `scope`, `options_from_values` fuera de `source` son error), banderas
booleanas, subcampos de `lines`, `offline` y `check_version` de cada operación/acción y
el `permission` de operaciones y acciones. Sale con código 1 si hay errores.
`php artisan mobile:modules-check` hace lo mismo con `config/mobile_modules`.
`php artisan mobile:idempotency-prune [--days=30]` corre diario a las 03:30.
