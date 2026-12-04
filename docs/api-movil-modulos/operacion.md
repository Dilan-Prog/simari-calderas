# API móvil — módulos del grupo «Operación» (escrituras)

Escrituras genéricas (`/api/mobile/v1/modulos/{m}`, contrato en
`docs/api-movil-escrituras.md`) de Proveedores, Órdenes de compra, Inventario,
Traspasos, Conteos físicos, Proyectos, Listas de materiales, MRP, Órdenes de
producción, Recolecciones, Envíos, Paqueterías y Órdenes de la tienda.

- Definición: `config/mobile_forms/operacion.php`.
- Adaptadores: `app/Services/Mobile/Forms/Adapters/Operacion/*` (base común
  `OperacionAdapter`: chequeo de versión propio, conflicto con valores del
  servidor, permiso de otro módulo y ejecución con el usuario de la app como
  `auth()`, porque `InventoryService` y las bitácoras usan `auth()->id()`).
- Pruebas: `tests/Feature/Mobile/Forms/OperacionFormsTest.php`.
- `shipments`, `carriers` y `orders` se leen desde `config/mobile_modules/tienda.php`;
  su escritura se declara aquí (las claves son únicas entre grupos).

Las reglas son las del panel: los adaptadores llaman a los servicios
(`PurchaseOrderService`, `FinanceService`, `InventoryService`,
`WarehouseTransferService`, `StockCountService`, `ProjectService`, `BomService`,
`MrpService`, `ProductionService`, `PickupService`) o, donde la lógica vive solo
en el controlador (proveedores, paqueterías, envíos y estatus de órdenes de la
tienda), la repiten tal cual.

**Inventario sin negativos.** Ninguna escritura de la app deja un saldo negativo:
los movimientos manuales y los ajustes de conteo pasan por `StockGuard`; enviar
traspasos y consumir/terminar producción ya lo validan en su servicio. Todas las
cantidades de inventario son enteras.

**Folios** (`PO-`, `TRA-`, `CNT-`, `PRY-`, `REQ-`, `PRD-`, `REC-`, versión de BOM):
`max()+1` del panel envuelto en `RetryOnDuplicate` (3 intentos). La respuesta trae
el folio oficial en `data.title`.

| Módulo | Alta | Edición | Borrado | Acciones | `alwaysCheckVersion` |
|---|---|---|---|---|---|
| `suppliers` | full | full | validate | `price` (validate) | no |
| `purchase-orders` | validate | validate | online | `accept`, `reject`, `payable` (online) | sí |
| `inventory` | validate (movimiento) | — | — | — | no |
| `warehouse-transfers` | full | validate | online | `ship` (online), `receive`, `cancel` (validate) | sí |
| `stock-counts` | online | — | online | `capture` (validate, `check_version: false`), `close`, `adjust` (online) | no |
| `projects` | full | full (*) | online | `status` (full) | no (*) |
| `boms` | validate | validate | online | `activate` (online) | sí |
| `mrp` | online | — | — | `recalculate` (online) · `online_only` | no |
| `production-orders` | validate | validate | online | `release`, `consume`, `finish`, `cancel` (online) | no |
| `pickups` | full | full (*) | online | `evidence`, `sign`, `status`, `start_route`, `deliver` (validate) | no (*) |
| `shipments` | validate | validate (solo B2B) | online | `status` (validate) | no |
| `carriers` | full | full | online | — | no (sin `updated_at`) |
| `orders` | — | — | — | `status` (validate) | no |

(*) Si la edición trae las partidas (`phases` en proyectos, `items` en
recolecciones), el adaptador exige que `base_version` coincida aunque la operación
sea `full`, porque el servicio borra y recrea las partidas. Sin esa clave, las
partidas no se tocan.

Permisos: los del panel. Alta `<m>,create`, edición y acciones `<m>,edit`, borrado
`<m>,delete`, siempre más `<m>,view`. Excepciones: `production-orders.cancel` usa
`production-orders,delete` (como el panel) y `purchase-orders.payable` usa
`payables,create`.

Estatus esperado (`from_status`, campo `hidden` con `default_from_record: status`: la app lo llena sola): en `pickups.status`, `shipments.status` y
`orders.status` la app manda el estatus que veía. Si la transición pedida ya no es
válida y el estatus cambió, responde **409** (conflicto) en vez de 422. Si el
estatus actual ya es el pedido, se toma como reintento y no se repite.

---

## Proveedores (`suppliers`)

- Campos y validación de `SupplierManageController` (nombre sin caracteres
  especiales, contacto solo letras, correo único, `status` `active|inactive|suspended`,
  calificaciones 0-5).
- **Borrar** (validate): rechaza con 422 si el proveedor tiene órdenes de compra
  (regla del panel), cuentas por pagar o pagos (la base lo impediría con un 500).
- **Acción `price`**: alta/edición/baja (`remove: true`) de un renglón de la lista
  de precios (`product_id`, `sku`, `cost`, `lead_time_days`, `is_primary`). Marcar
  principal desmarca al principal anterior del producto
  (`SupplierProduct::demoteOtherPrimaries`); gana el último. `values()` no expone
  costos.

## Órdenes de compra (`purchase-orders`)

- Alta y edición solo de **borradores** (`pending`): la app no puede crear ni
  editar órdenes aceptadas, ni siquiera un administrador (el panel sí lo permite al
  admin, pero editar una OC aceptada no revierte la entrada de inventario). Editar
  algo que ya no está `pending` → 409.
- Folio `PO-AAAA-NNNN` y referencia interna los asigna el servidor. Los totales los
  recalcula el servidor con la fórmula del asistente del panel:
  `line_total = cant × precio × (1 − desc%)`, `subtotal = Σ line_total`,
  base = subtotal − subtotal × `discount_total`%, IVA = base × `tax_rate`%.
  **Igual que el panel, `discount_total` guarda el porcentaje global, no un monto.**
- `exchange_rate` vacío = tipo de cambio global (`Products::exchangeRate()`).
- `accept` (online): `pending → accepted` y `PurchaseOrderService::applyStockReceipt`
  (entrada de todas las partidas con producto al almacén por defecto, idempotente).
  `reject`: `pending → rejected`.
- `payable` (online, permiso `payables,create`):
  `FinanceService::createPayableFromPurchaseOrder` con `credit_days` opcional
  (vacío = número de las condiciones de pago del proveedor). Rechaza si la OC no
  está aceptada/recibida o ya tiene CxP.
- Borrar (online): no si está aceptada.

## Inventario (`inventory`)

- El alta es un **movimiento manual**: `warehouse_id`, `product_id`,
  `movement_type` (`entrada|salida|ajuste`), `quantity` (entero ≥ 1 = el delta,
  nunca el saldo final), `adjustment_direction` (`increase|decrease`, obligatorio en
  ajustes), `notes`. Llama a `InventoryService::applyMovement`.
- Salidas y ajustes que restan pasan antes por `StockGuard`: si no alcanza → 422
  «No hay existencia suficiente de «X»: hay N y se piden M.» sin mover nada.
- Responde el saldo almacén × producto (registro de la lista del módulo).
- La edición masiva (cantidad absoluta) **no existe** en la app.

## Traspasos (`warehouse-transfers`)

- Borrador: `from_warehouse_id`, `to_warehouse_id` (distintos), `lines[]`
  (`product_id`, `quantity` entero; repetidos se suman), `notes`.
  `WarehouseTransferService::create/updateDraft`. Editar solo en `borrador`.
- `ship` (online): valida el saldo del origen y descuenta (servicio).
- `receive` (validate): `received[] = {line_id, received_quantity}` (omitidas =
  completas) y `receipt_notes` (obligatoria si hay diferencias). Idempotente.
- `cancel` (validate): en tránsito regresa el stock al origen; un traspaso recibido
  no se cancela → 409.

## Conteos físicos (`stock-counts`)

- Crear (online): `warehouse_id`, `mode` (`all|category|products`), `category_id`,
  `product_ids[]`, `notes`. Toma la foto del saldo (`StockCountService::create`).
- `capture` (validate, `check_version: false`: varias capturas encoladas no chocan por versión): `lines[] = {line_id, counted_quantity}` (entero ≥ 0; vacío =
  borrar la captura). Último valor por línea gana. Conteo cerrado → 409.
- `close` (online) y `adjust` (online). **Ajustar** además revisa con `StockGuard`
  que ningún ajuste negativo deje el saldo **actual** en negativo (el ajuste se
  calcula contra la foto del conteo y el almacén pudo moverse); si no alcanza → 422
  y el conteo sigue `cerrado`.
- Borrar (online): solo `abierto`/`en_conteo`.

## Proyectos (`projects`)

- Campos de `ProjectController::validated` (`due_date ≥ start_date` solo si hay
  inicio). Folio `PRY-`. `ProjectService::create/update/changeStatus/syncPhases`.
- `phases[]`: `name` (sin nombre se descarta), `status`, `progress`, fechas,
  `assignees[]`, `description`, `requirements`. Se reemplazan completas → versión
  obligatoria (ver arriba). Al guardar fases el proyecto cambia de versión.
- `status` (full): cualquier estado de `Project::STATUSES` (el panel no tiene reglas).
- Borrar (online): `DocumentFlow::unlinkAll` + borrar, como el panel.

## Listas de materiales (`boms`)

- Alta: `product_id`, `name`, `yield_quantity` > 0, `lines[]`
  (`component_product_id`, `quantity` decimal > 0, `unit`, `scrap_percent`, `notes`),
  `notes`. Versión `max+1` del servidor. Ciclos → 422 en `lines`
  (`BomService::validateLines`).
- **La app nunca cambia la vigencia** al crear o editar (siempre se crea inactiva).
  `activate` (online) la vuelve vigente y desactiva las demás versiones.
- Borrar (online).

## MRP (`mrp`, `online_only`)

- Solo crear un requerimiento **manual** (`warehouse_id`, `needed_by_date`,
  `lines[] = {product_id, quantity, unit}`, `notes`) con `MrpService::buildManual`
  (lo calcula al crearlo) y `recalculate`.
- Requerimientos desde pedido/proyecto/servicio, reservar, liberar, cancelar y
  generar órdenes de compra quedan en el panel web.

## Órdenes de producción (`production-orders`)

- Borrador (validate): `product_id` (debe tener BOM vigente con componentes; si no,
  422), `quantity`, `warehouse_id` (vacío = por defecto), `project_id`,
  `sales_order_id`, fechas, `notes`. Editar mientras esté abierta: solo fechas,
  notas, proyecto y pedido.
- Acciones online con `ProductionService`: `release`, `consume`
  (`quantities[] = {component_id, quantity}`, vacío = todo lo pendiente; el servicio
  valida existencias → 422 `stock_<id>`), `finish` (`quantity` entera; el `token`
  contra doble registro es por defecto un hash de la Idempotency-Key), `cancel`
  (`return_consumed`, permiso `delete`; con producción registrada → 422).
- Borrar (online): solo `borrador`/`cancelada`.

## Recolecciones (`pickups`)

- Alta/edición (full) con `PickupService` (folio `REC-`, bitácora). Editar solo si
  está abierta (`programada|en_ruta|recolectada|incidencia`), si no → 409.
  `items[]` reemplaza las partidas (versión obligatoria).
- Orden de envío desde la Bandeja: **foto → firma → estatus**.
  - `evidence`: archivo `files[photo]` (imagen ≤ 10 MB) + `caption`. Las fotos pasan
    por el filtro de duplicados del panel.
  - `sign`: `signature_data` (`data:image/png;base64,…`, ≤ 1,5 M) y `signed_by_name`.
  - `status`: `status`, `note` (obligatoria en `incidencia`), `from_status`.
    Transiciones de `PickupStatus::TRANSITIONS`.
- Borrar (online): solo `programada`/`cancelada`.

### «Modo gallo» (repartidores)

Lista: `GET /api/mobile/v1/modo-gallo/entregas` (ruta `mobile.v1.modo-gallo.entregas`,
permiso `pickups,view` con el mismo criterio del motor). Devuelve las recolecciones
donde `driver_user_id` = usuario del token y `status` ∈ `programada|en_ruta|recolectada`,
en orden `scheduled_date`, `time_window`, `id`. Sin paginar.

```json
{
  "data": [{
    "id": 12, "number": "REC-2026-0012", "type": "pedidos", "type_label": "Pedidos",
    "status": "en_ruta", "status_label": "En ruta",
    "scheduled_date": "2026-12-05", "time_window": "09:00-11:00",
    "counterpart": "Ana López · ACME", "contact_name": "Juan", "contact_phone": "5512345678",
    "address": "Av. …", "notes": null,
    "updated_at": "2026-12-04T10:15:00-06:00",
    "items": [{
      "id": 31, "description": "Inhibidor 20 L", "quantity": 2.5, "unit": "L",
      "product_id": 7, "product_name": "Inhibidor", "sales_order_id": 4, "sales_order_number": "PED-2026-0004"
    }]
  }]
}
```

`updated_at` sirve como `base_version`, aunque estas dos acciones no la comparan.
No trae firma, fotos ni datos del chofer.

Acciones (motor genérico, `POST /modulos/pickups/{id}/acciones/{accion}`, con
`Idempotency-Key`; permiso `pickups,edit`). Las dos exigen que el usuario sea **el chofer
asignado o un administrador** (si no → 422 «Solo el chofer asignado o un administrador
puede registrar esta entrega.»). `check_version: false`.

- `start_route` («Iniciar ruta», `local_shipping`), sin campos, visible en
  `programada|recolectada`: pasa a `en_ruta` con bitácora. Si ya está `en_ruta` responde
  200 sin cambios (reintento). Desde otro estatus → 422. `recolectada → en_ruta` se
  agregó a `PickupStatus::TRANSITIONS` (también vale en el panel).
- `deliver` («Entregar», `task_alt`), visible en `programada|en_ruta|recolectada`.
  Multipart: `payload` = `{"data":{"signature_data":"data:image/png;base64,…","signed_by_name":"Pedro"},"occurred_at":"…"}`
  y `files[photos][]` (1–10 imágenes de ≤ 10 MB). Firma solo PNG en data URI (≤ 1,5 M).
  Errores de campo (422): `photos`, `photos.N`, `signature_data`, `signed_by_name`.
  Ya `entregada` → 422 «Esta entrega ya se registró.» (el reenvío con la misma
  Idempotency-Key devuelve la respuesta guardada).
  En la transacción: cada foto → `PickupEvidence` (caption «Entrega», carpeta
  `pickups/{id}`, igual que el panel), firma, `signed_by_name`, `signed_at = occurred_at`,
  estatus `entregada` con bitácora. Después, por cada pedido (`sales_order_id`) de las
  partidas:
  1. Renglones: cada partida con `product_id` se liga a las partidas del pedido con el
     mismo producto y entrega `min(floor(cantidad), pendiente)` (pendiente =
     `SalesOrderItem::pending`). Sin producto, sin coincidencia o sin pendiente se omite.
     Si no queda ningún renglón → aviso y nada más para ese pedido.
  2. Entrega de Material con `MaterialDeliveryReportAdapter::create` (mismas reglas que
     `material-delivery-reports`): fecha = día de `occurred_at`, lugar = `address`
     (200 car.), mismas fotos (solo JPG/PNG/WEBP ≤ 5 MB), misma firma,
     `received_by_name` = `signed_by_name` → queda `signed`.
  3. Entrega en el pedido con la acción `sales-orders.register_delivery` (misma lógica
     que «Registrar entrega»: suma `quantity_delivered`, salida de inventario del almacén
     predeterminado con `StockGuard`, recalcula el estatus del pedido). Así una
     recolección posterior no vuelve a cargar lo ya entregado.
  Los pasos 2 y 3 van en savepoints propios: si fallan (pedido no elegible o cancelado,
  sin existencia…) se deshacen solos y quedan en `warnings`; la entrega de la
  recolección se guarda igual. No se exige el permiso de `material-delivery-reports`
  ni de `sales-orders` (es consecuencia de la entrega del chofer).
  Respuesta: la normal de escritura + `result`:
  `{"material_delivery_reports":[{"id","report_number","sales_order_id"}],"sales_order_deliveries":[{"sales_order_id","sales_order_item_id","quantity"}]}`.

## Envíos (`shipments`)

- `kind = tienda`: `store_order_id`, `guia` (≥ 8 caracteres sin espacios),
  `fecha_envio`, `eta`, `bultos`, `peso`, `costo`, `avanzar` (la orden pasa a
  `enviado`). Uno por orden → 422 si ya existe. No se edita.
- `kind = b2b`: `sales_order_id` o `quote_id` (obligatorio uno), datos del
  destinatario (`recipient_name` y `delivery_address` obligatorios), guía y
  paquetería. Liga el Document Flow. No mueve inventario ni cambia el pedido.
  Edición (validate) solo de envíos B2B.
- `status` (validate): `status`, `motivo` y `note` (obligatorios en `incidencia`),
  `from_status`. Solo hacia adelante (`ShipmentStatus`). Al llegar a `entregado` la
  orden de tienda avanza (`AdvanceStoreOrderStatus`) y el cliente recibe correo.
- Borrar (online): solo `preparando`/`enviado`.

## Paqueterías (`carriers`)

- Campos de `DeliveryController` (nombre y clave únicos, colores `#RRGGBB`).
  `is_active` vacío en alta = activa.
- Borrar (online): rechaza si hay envíos o recolecciones con esa paquetería.
- La tabla no tiene `updated_at`: sin control de versión ni sincronización por
  `desde` (gana el último).

## Órdenes de la tienda (`orders`)

- Solo la acción `status` (validate): `status`, `motivo` (obligatorio al cancelar),
  `note` (obligatoria al retroceder), `from_status`. Reglas de
  `StoreOrderController::updateStatus`, incluida la conversión «Compra» de Google
  Ads la primera vez que entra a pagada (con la hora `occurred_at`).
- Si `from_status` ya no es el estatus actual (otro usuario o Mercado Pago lo
  cambió) → **409** sin aplicar nada (evita correos al cliente por un cambio viejo).
