# API móvil — módulos del grupo «Servicio»

Escrituras genéricas (`/api/mobile/v1/modulos/{m}`, contrato en
`docs/api-movil-escrituras.md`) de: Servicios Técnicos, Calendario de Servicios,
Monitoreo, Clientes, Planeación de Químicos y Entrega de Material.

- Definición: `config/mobile_forms/servicio.php`.
- Adaptadores: `app/Services/Mobile/Forms/Adapters/Servicio/*`.
- Pruebas: `tests/Feature/Mobile/Forms/ServicioFormsTest.php`.

Todas las reglas son las del panel: los adaptadores llaman a los mismos servicios
(`TechnicalServiceService`, `MaterialDeliveryReportService`) o a las mismas
validaciones del controlador (`MonitoringController::validateProgram/validateEntry/
validateEquipment/syncItems`). Donde la lógica vive solo en el controlador
(`ServiceCalendarController::reschedule`, `ClientManageController`,
`ChemicalPlanningController::updateProjection`) se repite tal cual en el adaptador.

Resumen de modos sin internet (`offline`):

| Módulo | Alta | Edición | Borrado | Acciones |
|---|---|---|---|---|
| `technical-services` | validate | validate | validate | schedule, start, complete, cancel (validate) |
| `service-calendar` | — | — | — | reschedule (validate) |
| `monitoring` | online | online | — | record_entry (validate, `check_version: false`), add_equipment (online) |
| `clients` | validate | validate | online | activate, deactivate (validate) |
| `chemical-planning` | full (upsert) | full | — | — |
| `material-delivery-reports` | validate | — | — | — |
| `service-reports` | sin cambios: `POST /reportes` | | | |

Claves extra que usa este grupo en `config/mobile_forms/servicio.php` (orientativas;
el servidor revalida siempre):

- `hidden: true` — la app no muestra el campo; lo llena sola.
- `default_from_record: 'campo'` — en el diálogo de una acción, valor inicial = valor
  actual del registro (y para `original_*`, lo que la app veía).
- Catálogos dependientes (`source.filter_by_record` / `source.filter_by_field`, contrato
  § 1.1): elementos y equipos del programa en `record_entry` (`filter_by_record`: la
  app manda `record_id` del programa) y partidas del pedido en la entrega de material
  (`depends_on: [sales_order_id]`). El motor los aplica en el catálogo y rechaza con
  422 cualquier valor que no corresponda.

---

## 1. Servicios Técnicos (`technical-services`)

Orden de trabajo de campo (`services`). Estados: `draft`, `scheduled`, `in_progress`,
`completed`, `cancelled`.

**Qué se puede hacer**

- **Alta = «Programar servicio»** (`technical-services,create`): cliente, cotización de
  origen opcional, Servicio ID, tipo, fecha/hora, duración, prioridad, lugar, técnicos y
  materiales planeados en un solo envío. Hace lo mismo que el asistente de 4 pasos del
  panel: `TechnicalServiceService::store` (folio `SVC-AAAA-NNNN`, bitácora `created`),
  técnicos (`technicians_updated`), materiales planeados y confirmación como el paso 4
  (`scheduled`, `current_step=4`, sin `draft_token`, bitácora `status_changed` «Servicio
  programado desde la app móvil.»).
- **Edición** (`technical-services,edit`): solo en `draft` o `scheduled`
  (`isEditable`). Reemplaza datos generales (paso 1), técnicos (paso 2, si viene la clave
  `technician_ids`) y materiales (paso 3, si viene `materials`). No cambia el estado.
- **Acciones** (`technical-services,edit`):
  - `schedule` — Programar: solo desde `draft` (incluye solicitudes del portal).
  - `start` — Iniciar: solo desde `scheduled` → `in_progress`.
  - `complete` — Completar: solo desde `in_progress` → `completed`.
  - `cancel` — Cancelar: desde cualquier estado salvo `completed`/`cancelled`
    (`isCancellable`). Campo `comment` (motivo, hasta 500).
  Todas dejan `ServiceLog` `status_changed` como el panel.
- **Borrado** (`technical-services,delete`): solo `draft` o `cancelled` (`isDeletable`).

**Reglas**

- Si viene `from_quote_id` (cotización `accepted` con cliente), el cliente se toma de la
  cotización. El Servicio ID vacío se hereda de la cotización.
- Técnicos: usuarios `active`. Materiales: cantidad entera ≥ 1, unidad `litros`, `kg`,
  `piezas`, `metros`, `galones` u `otro`; si se elige producto y no se escribe nombre,
  se toma el nombre y SKU del producto. Los materiales planeados **no mueven
  inventario** (solo demanda del MRP).
- `service_time` acepta `HH:MM` o `HH:MM:SS`.
- Respuesta: `title` = folio `SVC-…`.

**Sin internet (validate)**

- La edición siempre compara versión (`alwaysCheckVersion`): si alguien cambió el
  servicio → 409 con los valores del servidor.
- Una acción cuyo estado de partida ya no se cumple (p. ej. «Iniciar» un servicio que
  en el panel ya se completó) → **409** con `server_values.status`.
- Editar un servicio que ya no es editable → 422.

## 2. Calendario de Servicios (`service-calendar`)

Vista de los servicios con fecha. Única escritura: **`reschedule`** (Reprogramar,
permiso `service-calendar,edit`; no exige `technical-services,edit`, igual que el panel).

**Campos**: `service_date` (obligatorio), `service_time` (opcional; vacío = conserva la
hora), y ocultos `original_date` / `original_time` (lo que la app veía).

**Reglas (= `ServiceCalendarController::reschedule`)**

- 422 si el servicio está `completed` o `cancelled`.
- Si fecha y hora no cambian, no hace nada y no deja bitácora.
- Si cambian, actualiza fecha/hora (y `week_number` si lo tenía) y deja `ServiceLog`
  `rescheduled` «Reprogramado desde el calendario: A → B».
- No valida solapes ni notifica.

**Sin internet (validate)**: la app debe mandar `original_date`/`original_time`. Si ya no
coinciden con lo que hay en el servidor (alguien lo movió) → **409**
`{conflict:{server_values:{service_date, service_time, status}}}`. Sin esos campos no se
compara (gana la última escritura).

## 3. Monitoreo (`monitoring`)

Programa de monitoreo de agua/químicos por cliente.

**Qué se puede hacer**

- **`record_entry`** — Registrar lectura o dosis (`monitoring,create`, como el panel):
  `item_id` (elemento del programa), `entry_date`, `value`, `equipment_id` (equipo del
  cliente, opcional), `note` (hasta 255). Validaciones de
  `MonitoringController::validateEntry`: el elemento debe ser del programa, el equipo del
  cliente y la fecha dentro del programa (el personal sí puede usar fechas futuras). El
  tipo (lectura/dosis) sale del elemento; `in_range` lo calcula el modelo;
  `recorded_by_user_id` = usuario del token. No avisa a nadie ni mueve inventario.
- **Alta y edición del programa** (solo con conexión): datos del programa + elementos
  (`items`, hasta 60) con las reglas de `validateProgram` (semanas dentro del programa,
  mínimo ≤ máximo, etc.) y `syncItems` del panel (recalcula `in_range` si cambian
  límites). Quitar elementos que ya tienen registros exige `confirm_cascade: true`
  (si no, 422 en `items`); al confirmar se borran sus registros.
- **`add_equipment`** — Agregar equipo del cliente (solo con conexión, `monitoring,create`):
  nombre, tipo (`caldera`, `torre_enfriamiento`, `chiller`, `suavizador`, `osmosis`,
  `otro`), ubicación, notas, activo.
- **No se expone**: borrar programas (borra en cascada elementos y registros), editar o
  borrar registros, editar/borrar equipos. Siguen en el panel.

**Sin internet**: `record_entry` es validate con `check_version: false` (el motor no compara la versión del programa; `validateEntry` revalida elemento, equipo y fecha). La Idempotency-Key del motor evita
duplicar el registro al reintentar (la tabla no tiene llave única). El registro no toca
`updated_at` del programa, para no provocar 409 en otros registros de la Bandeja.

## 4. Clientes (`clients`)

**Qué se puede hacer**

- **Alta y edición de datos básicos** (`clients,create` / `clients,edit`): nombre
  completo, empresa, correo (o «Sin correo»), teléfono, tipo de persona, RFC (o «RFC
  genérico» = `XAXX010101000`), tipo de documento, «¿Cómo nos conoció?», estatus,
  dirección fiscal y de envío, notas.
- **`activate` / `deactivate`** (`clients,edit`): cambia el estatus a `active`/`inactive`.
- **Borrado** (`clients,delete`), **solo con conexión**: bloqueado (422) si el cliente
  tiene órdenes de servicio o reportes de servicio; si no, borra direcciones y cliente
  (la base borra en cascada usuarios del portal, monitoreo, análisis de agua, etc.).

**No se expone** (solo panel): acceso al portal (`portal_access` y su correo de aviso),
contraseñas (`grantAccess`), usuarios del equipo del portal, lectura de la Constancia de
Situación Fiscal (`parseCfdi`), solicitud de acceso al portal.

**Reglas (= `ClientManageController::store/update`)**

- Nombre: solo letras y espacios (se parte en nombre y apellidos por el primer espacio).
  Empresa y notas: letras, números y espacios.
- Correo opcional, único en clientes y **no puede ser de un usuario del portal**
  (`EmailNotPortalMember`); se guarda en minúsculas. «Sin correo» manda sobre el texto.
- `source` y `status` obligatorios; `document_type` vacío se guarda `''`.
- Nunca se crea contraseña ni acceso al portal desde la app.
- Dirección: si viene `address_line1` se crea la fiscal; si además
  `same_as_fiscal=false` y `address_line2`, la de envío. En la edición el panel borra y
  recrea las direcciones; **la app solo las reemplaza si manda la clave
  `address_line1`** (para no borrarlas por omisión).

**Sin internet (validate)**: el correo duplicado se revalida al sincronizar (422). Los
registros que dependan de un cliente creado sin internet usan `local:<client_id>` (§ 6
del contrato). La edición con versión vieja → 409.

## 5. Planeación de Químicos (`chemical-planning`)

Proyección de consumo por cliente + producto (`chemical_projections`, única por
cliente+producto).

- **Alta** = upsert (`updateOrCreate`, como `updateProjection`): `customer_id`,
  `product_id`, `projected_quantity` (≥ 0), `period` (texto libre hasta 20). Si ya existe
  la proyección, se actualiza la misma fila (responde 201 con su id).
- **Edición**: solo cantidad y periodo (cliente y producto no cambian).
- No mueve inventario ni notifica; el MRP la lee.

**Sin internet (full)**: se encola y se envía tal cual; gana la última escritura. Las
columnas calculadas (entregado, pendiente, stock) que la app muestra pueden estar
desactualizadas.

Permiso: el alta pide `chemical-planning,edit` (`create.permission = edit`), igual que
el panel; `chemical-planning,create` no basta.

## 6. Entrega de Material (`material-delivery-reports`)

Reporte firmado de un evento de entrega de un pedido. **Alta completa en un solo envío**
(`material-delivery-reports,create`, multipart si lleva fotos):

- `sales_order_id`: pedido en `en_preparacion`, `parcialmente_entregado` o `entregado`.
- `delivery_date`, `delivery_location`.
- `items[]`: `sales_order_item_id` + `quantity_delivered_in_event` (entero ≥ 0, no más
  que el pendiente del renglón; las líneas en 0 se descartan; al menos una > 0; la
  partida debe ser del pedido elegido).
- `observations`.
- `photos` (archivos `files[photos][]`, hasta 20, JPG/PNG/WEBP de hasta 5 MB). Una foto
  que no se pueda procesar no tumba el reporte: va en `warnings`.
- `signature_data` (PNG/JPEG en data URI) + `received_by_name` (obligatorio si hay
  firma), `received_by_position`, `received_by_phone`.

**Efectos (= `MaterialDeliveryReportService`)**: folio `REM-AAAA-NNNN` (con reintento
ante choque de folio), cliente tomado del pedido, enlace en el Flujo del documento,
snapshot de producto/SKU/unidad de cada línea. Con firma queda **`signed`**
(`current_step=6`, `signed_at` = hora de captura en el teléfono); sin firma queda
**`draft`** en el paso 5 para firmar en el panel. **No mueve inventario ni
`quantity_delivered`** (eso sigue siendo de Pedidos).

**No se expone**: editar, firmar después, borrar o quitar fotos (panel).

**Sin internet (validate)**: el pedido o su pendiente pueden cambiar; al sincronizar se
revalida (422 por línea). La Idempotency-Key del motor evita duplicar el reporte.

## 7. Reportes de Servicio (`service-reports`)

**Sin cambios.** No está en `mobile_forms`: la app sigue usando `POST /api/mobile/v1/reportes`
(alta completa con fotos y firma, `docs/api-movil.md`).
