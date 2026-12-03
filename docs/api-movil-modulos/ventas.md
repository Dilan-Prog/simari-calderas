# API móvil — escrituras del grupo «Ventas y CRM»

Definiciones: `config/mobile_forms/ventas.php`. Adaptadores:
`app/Services/Mobile/Forms/Adapters/Ventas/`. Pruebas:
`tests/Feature/Mobile/Forms/VentasFormsTest.php`. Contrato general:
`docs/api-movil-escrituras.md`.

| Módulo | Alta | Edición | Borrado | Acciones (modo sin internet) |
|---|---|---|---|---|
| `quotes` | validate | validate (siempre con versión) | — | `mark_sent` validate, `mark_rejected` validate, `send_email` online, `accept` online |
| `sales-orders` | — | — | — | `register_delivery` validate (`check_version: false`), `change_status` validate, `generate_receivable` validate (`check_version: false`) |
| `deals` | validate | validate | online | `move_stage` validate |
| `sales-funnel` | — | — | — | todo el módulo `online_only`: `move_stage`, `reassign_agent` |
| `leads-inbox` | validate | validate | — | `add_note`, `add_task`, `assign`, `change_stage` validate; `convert_to_deal`, `add_as_customer` online |
| `abandoned-carts` | — | — | — | `dismiss` full |
| `pool-calculator-leads` | — | — | — | `link_quote` validate |
| `pipeline` | no se declara | | | Configuración compartida (etapas, `required_fields`, reasignación en bloque sin historial): solo en el panel |
| `sales-products` | no se declara | | | Solo lectura (sin `cost` ni `supplier_sku`) |

Los folios (COT, NEG, PED, CXC) siempre los genera el servidor; la app muestra
uno provisional y lo reemplaza por `data.title` de la respuesta.

---

## quotes — Cotizaciones

Mismas reglas que `Backend\QuoteController@store/update/updateStatus/sendEmail`.
`QuoteService` calcula el folio (envuelto en `RetryOnDuplicate`) y los totales.

**Campos:** `customer_id` (obligatorio al crear), `guest_name|company|email|phone|rfc`
(si van vacíos al crear se toman del cliente; `guest_name` es obligatorio),
`currency` (MXN/USD), `exchange_rate` (vacío = `Products::exchangeRate()`),
`tax_rate` (por defecto `Products::ivaRate()`), `isr_retention_rate`,
`discount_total`, `valid_until`, `items` (lines), `term_ids` (relation
múltiple a `quote_terms` activos), `terms_custom`, `notes`, `service_page_id`,
`project_id` (proyectos no cerrados), `deal_id` (solo al crear).

**Partidas** (`items`, mínimo 1): `product_id` **o** `service_page_id` **o**
texto libre; `product_name` (si va vacío se toma del producto/servicio),
`product_sku`, `quantity` (entero ≥ 1), `unit_price` (sin IVA, editable como
en el panel), `discount_percent`, `notes`. El servidor ignora cualquier
`line_total` que mande la app: lo calcula (`qty × precio × (1 − desc%)`), pone
`tax_percent = tax_rate` y recalcula subtotal, IVA, retención y total.

**Catálogo de productos con precio:**
`GET /modulos/quotes/catalogo/items.product_id?q=&currency=MXN&exchange_rate=18.5`
devuelve `{value,label,subtitle,price,currency,stock}`; `price` es el precio
sugerido sin IVA convertido a la moneda del documento (misma lógica que
`searchProducts` del panel; en modo nuevo excluye productos-servicio). Nunca
incluye `cost` ni `supplier_sku`.

**Reglas:**
- Edición solo si `Quote::isEditable` (borrador/enviada; un admin siempre). Si
  no: **409** con los valores del servidor.
- `alwaysCheckVersion = true`: la edición reemplaza todas las partidas.
- Términos: al crear sin `term_ids`/`terms_custom` se usan los predeterminados;
  al editar sin esas llaves se conserva el texto fijo actual; si llegan, se
  recompone con `QuoteTermsComposer` (igual que el panel).
- `services.new_mode`: `ServiceIdService::newModeItemErrors` → 422 en `items`.
- `deal_id`: `LeadDealService::attachQuote` (sobrescribe monto y moneda del negocio).
- `project_id`: asocia o desasocia con `ProjectService` (como `linkDocument`).
- Atribución (`visitor_uuid`): el mismo método del panel.
- No hay borrado (en el panel «eliminar» es marcar rechazada).

**Acciones:**
- `mark_sent` (validate): `sent_at = occurred_at` y reinicia los seguimientos
  automáticos. `mark_rejected` (validate): `rejected_at = occurred_at` solo la
  primera vez. Ambas responden **409** si la cotización ya está aceptada (ya
  generó su pedido).
- `send_email` (online): `QuoteController::sendEmail` (plantilla
  `quote_manual_send` + PDF). 422 si no hay correo o falta la plantilla.
- `accept` (online): `QuoteController::updateStatus('accepted')` →
  `QuoteService::processAcceptance` (pedido con las líneas de producto) y
  conversión a Google. Idempotente.

## sales-orders — Pedidos

No hay alta ni edición: nacen al aceptar una cotización. `values` trae
`items: [{value, label, subtitle, unit, quantity_ordered, quantity_delivered, pending}]`
para elegir la partida.

- `register_delivery` (validate, `check_version: false`) `{item_id, quantity}`:
  `item_id` es un catálogo dependiente del registro (`filter_by_record`: la app pide
  `catalogo/register_delivery.item_id?record_id=<pedido>`; `values.items` sigue trayendo
  el pendiente). La partida debe ser del pedido (422 del motor y del adaptador),
  `quantity ≤ pendiente` (422), pedido cancelado → **409**. Sin chequeo de versión:
  cada entrega cambia el pedido y varias entregas encoladas no deben chocar entre sí.
  Antes de descontar, `StockGuard` sobre el almacén predeterminado (422 con el
  saldo). Luego `SalesOrderService::registerDelivery` (descuenta inventario y
  recalcula el estado). La idempotencia evita duplicar la entrega al reintentar.
- `change_status` (validate) `{status: pendiente|en_preparacion|cancelado}`, como el panel.
- `generate_receivable` (**validate**, `check_version: false`; decisión del dueño:
  finanzas todo sin internet) `{credit_days}`: permiso `receivables,create`. Mismo
  camino que «Cuentas por cobrar» con `origin = sales_order` (`ReceivableAdapter` →
  `FinanceService::createReceivableFromSalesOrder`): si el pedido ya tiene una CxC no
  cancelada → **409** con `server_values = {id, number, status, currency, total,
  paid_amount, balance, has_payments}` de esa CxC (no se genera otra); pedido
  cancelado o sin monto → 422. Éxito: `warnings: ["Se generó la cuenta por cobrar CXC-…"]`.

## deals — Negocios

Mismas reglas que `DealController@store/update/moveStage/destroy`.

- Alta: `name`, `pipeline_id` (debe ser de canal `deals`), `pipeline_stage_id`
  (opcional, del mismo pipeline: catálogo dependiente `depends_on: [pipeline_id]`; vacío = primera etapa), monto, moneda, cierre
  esperado, responsable, cliente **o** datos de contacto, `register_customer`
  (por defecto sí: `DealCustomerRegistrar` crea o liga el cliente), origen,
  notas. Folio NEG con `RetryOnDuplicate`. El historial inicial usa
  `occurred_at` como `moved_at`.
- Edición: no cambia pipeline, etapa ni estatus (en el panel `update` sí los
  acepta y se salta historial y conversiones; en la app solo con `move_stage`).
  Lo que no llega se conserva.
- `move_stage` (validate) `{to_stage_id}` (catálogo dependiente del registro:
  `?record_id=<negocio>`): la etapa debe ser del pipeline del
  negocio (422); `required_fields` de la etapa → 422; si ya está en esa etapa
  no hace nada. `DealService::moveStage(..., $movedAt)` usa `occurred_at` para
  `moved_at`, la duración en la etapa anterior y `closed_at` (nunca antes del
  último movimiento registrado).
- Borrado (online): borrado lógico, como el panel. Las acciones masivas no se
  exponen.

**Cambio retrocompatible:** `DealService::create(array $data, ?DateTimeInterface $movedAt = null)`
y `moveStage(..., ?User $user = null, ?DateTimeInterface $movedAt = null)`;
sin el parámetro se comportan igual que antes.

## sales-funnel — Embudo de Venta v2

`online_only`. Las tarjetas son conversaciones de WhatsApp (solo abiertas y con
etapa, por el filtro de lectura). Pide `sales-funnel,edit` (el panel solo pide ver).

- `move_stage` `{to_stage_id}`: la etapa debe ser de un embudo de canal
  `whatsapp` (422). Actualiza la conversación; su observador lleva al lead a la
  misma etapa y estado. Nunca mueve el negocio.
- `reassign_agent` `{assigned_user_id|null}`: conversación + `LeadService::assign`
  para cada lead de la conversación.
- Mensajes, nuevo chat, crear negocio desde el chat y configuración: no se exponen.

## leads-inbox — Bandeja de leads

- Alta (validate): `name`, `phone`, `email` (al menos teléfono o correo),
  `source` (por defecto `manual`), `notes`, y opcionales `company`,
  `whatsapp`, `website`. `LeadService::capture` con `at = occurred_at`:
  **deduplica** contra un lead abierto del mismo contacto (la respuesta puede
  ser un lead ya existente, con sus datos completados).
- Edición (validate): contacto con `LeadService::updateContact` (E.164 y
  `https://`, 422 si no son válidos) y `notes`. Lo que no llega se conserva.
- `add_note` (validate, permiso `create` como el panel) `{body}`: nota con
  `created_at` y `last_activity_at = occurred_at`.
- `add_task` (validate) `{title, assigned_to, type, priority, due_at, description}`.
- `assign` (validate) `{assigned_to|null}`: `LeadService::assign` (nuevo → contactado).
- `change_stage` (validate) `{pipeline_stage_id}`: etapa del embudo `whatsapp`;
  `LeadStages::move`.
- `convert_to_deal` (online): `LeadService::convertToDeal` + estado calificado;
  pide además `deals,create`.
- `add_as_customer` (online): `LeadService::convertToCustomer` (el «Convertir
  → cliente» del panel); pide además `clients,create`.
- WhatsApp, correo y llamadas: no se exponen.

## abandoned-carts — Carritos abandonados

- `dismiss` (full): `dismissed_at = occurred_at`, `last_activity_at = null` y
  evento `cart_abandoned` si hay visita de anuncio. Si el carrito ya no está
  pendiente (convertido o descartado) no hace nada.

## pool-calculator-leads — Calculadora de alberca

- `link_quote` (validate) `{quote_id}`: la cotización debe existir (el catálogo
  ofrece las aceptadas, como el panel). Estado → `cotizado`.

## sales-products

No se declara en `mobile_forms`. Nota: `config/mobile_modules/ventas.php`
(lectura) **sí expone** `cost` y `supplier_sku` en los campos y busca por
`supplier_sku`; se debería quitar.
