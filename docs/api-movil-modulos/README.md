# Módulos de la app móvil: índice

Todos los módulos que la app puede listar/abrir (`config/mobile_modules/*.php`,
contrato en `docs/api-movil.md`) o escribir con el motor genérico
(`config/mobile_forms/*.php`, contrato en `docs/api-movil-escrituras.md`).
Generado a partir de la configuración del 3 dic 2026 (55 módulos); los checks
`php artisan mobile:modules-check` y `php artisan mobile:forms-check` validan
ambas configuraciones.

Cómo leer la tabla:

- **Lectura**: tiene definición en `config/mobile_modules` (aparece en `/modulos`
  si el usuario tiene `view` del permiso del módulo).
- **Escrituras**: alta / edición / borrado y acciones (`POST /modulos/{m}/{id}/acciones/{acción}`).
- **Modo offline**: `full` = se encola y se aplica sin red (el registro se busca
  sin filtros de lectura); `validate` = se encola pero el servidor revalida y
  puede responder 409/422 al sincronizar; `online` = solo con red. Un módulo
  `online_only` fuerza `online` en todo. El modo efectivo de cada operación
  también llega en `GET /modulos/{m}/esquema`.
- **Permiso**: solo se indica cuando no es la clave del módulo (p. ej. `goals`
  usa `crm-reports`). Las operaciones pueden declarar su propio permiso
  (`create/update/delete.permission`); se ve en el doc de cada grupo.
- Solo admin (aunque tenga el permiso): `credentials`, `settings`,
  `erp-settings`, `devops` (`ModuleCatalogValidator::allowedFor`).
- Fuera de estas tablas quedan los flujos con endpoint propio: reportes
  (`/reportes`) y servicios (`/servicios`), que piden `view` y `create`.

Docs por grupo: [servicio](servicio.md) · [ventas](ventas.md) ·
[operacion](operacion.md) · [finanzas](finanzas.md) · [tienda](tienda.md) ·
[sistema](sistema.md).

### Administración

| Módulo | Lectura | Escrituras | Modo offline | Permiso | Doc |
|---|---|---|---|---|---|
| `audit` | sí | solo lectura | — | — | — |
| `automations` | sí | `activate`, `deactivate` | **online_only** todo online | — | [finanzas](finanzas.md) |
| `service-calendar` | sí | `reschedule` | todo validate | — | [servicio](servicio.md) |
| `technical-services` | sí | alta, edición, borrado, `schedule`, `start`, `complete`, `cancel` | todo validate | — | [servicio](servicio.md) |
| `goals` | sí | alta, edición, borrado | todo validate | `crm-reports` | [finanzas](finanzas.md) |
| `crm-reports` | sí | solo lectura | — | — | — |

### Finanzas

| Módulo | Lectura | Escrituras | Modo offline | Permiso | Doc |
|---|---|---|---|---|---|
| `receivables` | sí | alta, edición, borrado, `cancel` | todo validate | — | [finanzas](finanzas.md) |
| `payables` | sí | alta, edición, borrado, `cancel` | todo validate | — | [finanzas](finanzas.md) |
| `payments` | sí | alta, borrado, `apply`, `unapply`, `reconcile`, `unreconcile`, `cancel` | todo validate | — | [finanzas](finanzas.md) |

### Operación

| Módulo | Lectura | Escrituras | Modo offline | Permiso | Doc |
|---|---|---|---|---|---|
| `suppliers` | sí | alta, edición, borrado, `price` | alta: full; edición: full; borrado: validate; `price`: validate | — | [operacion](operacion.md) |
| `purchase-orders` | sí | alta, edición, borrado, `accept`, `reject`, `payable` | alta: validate; edición: validate; borrado: online; `accept`: online; `reject`: online; `payable`: online | — | [operacion](operacion.md) |
| `material-delivery-reports` | sí | alta | todo validate | — | [servicio](servicio.md) |
| `chemical-planning` | sí | alta, edición | todo full | — | [servicio](servicio.md) |
| `monitoring` | sí | alta, edición, `record_entry`, `add_equipment` | alta: online; edición: online; `record_entry`: validate; `add_equipment`: online | — | [servicio](servicio.md) |
| `inventory` | sí | alta | todo validate | — | [operacion](operacion.md) |
| `projects` | sí | alta, edición, borrado, `status` | alta: full; edición: full; borrado: online; `status`: full | — | [operacion](operacion.md) |
| `boms` | sí | alta, edición, borrado, `activate` | alta: validate; edición: validate; borrado: online; `activate`: online | — | [operacion](operacion.md) |
| `production-orders` | sí | alta, edición, borrado, `release`, `consume`, `finish`, `cancel` | alta: validate; edición: validate; borrado: online; `release`: online; `consume`: online; `finish`: online; `cancel`: online | — | [operacion](operacion.md) |
| `pickups` | sí | alta, edición, borrado, `evidence`, `sign`, `status` | alta: full; edición: full; borrado: online; `evidence`: validate; `sign`: validate; `status`: validate | — | [operacion](operacion.md) |
| `warehouse-transfers` | sí | alta, edición, borrado, `ship`, `receive`, `cancel` | alta: full; edición: validate; borrado: online; `ship`: online; `receive`: validate; `cancel`: validate | — | [operacion](operacion.md) |
| `stock-counts` | sí | alta, borrado, `capture`, `close`, `adjust` | alta: online; borrado: online; `capture`: validate; `close`: online; `adjust`: online | — | [operacion](operacion.md) |
| `mrp` | sí | alta, `recalculate` | **online_only** todo online | — | [operacion](operacion.md) |

### Sistema

| Módulo | Lectura | Escrituras | Modo offline | Permiso | Doc |
|---|---|---|---|---|---|
| `users` | sí | alta, edición, `suspend`, `activate` | **online_only** todo online | — | [sistema](sistema.md) |
| `roles` | sí | alta, edición, borrado | **online_only** todo online | — | [sistema](sistema.md) |
| `credentials` | sí | alta, edición, borrado, `test_connection` | **online_only** todo online | — | [sistema](sistema.md) |
| `settings` | sí | edición, `test_mail` | **online_only** todo online | — | [sistema](sistema.md) |
| `erp-settings` | sí | edición, `service_type_create`, `service_type_update`, `service_type_delete`, `report_type_create`, `report_type_update`, `report_type_delete`, `quote_term_create`, `quote_term_update`, `quote_term_move`, `quote_term_delete` | **online_only** todo online | — | [sistema](sistema.md) |
| `devops` | sí | `execute_sql` | **online_only** todo online | — | [sistema](sistema.md) |

### Tienda y sitio web

| Módulo | Lectura | Escrituras | Modo offline | Permiso | Doc |
|---|---|---|---|---|---|
| `products` | sí | alta, edición, borrado, `add_photos`, `delete_photo` | **online_only** todo online | — | [tienda](tienda.md) |
| `categories` | sí | alta, edición, borrado | **online_only** todo online | — | [tienda](tienda.md) |
| `brands` | sí | alta, edición, borrado | **online_only** todo online | — | [tienda](tienda.md) |
| `collections` | sí | alta, edición, borrado | **online_only** todo online | — | [tienda](tienda.md) |
| `gallery` | sí | alta, borrado | **online_only** todo online | — | [tienda](tienda.md) |
| `home-sections` | sí | `activate`, `deactivate`, `move_up`, `move_down` | **online_only** todo online | — | [tienda](tienda.md) |
| `service-pages` | sí | alta, edición, borrado, `add_image`, `remove_image` | **online_only** todo online | — | [tienda](tienda.md) |
| `menu` | sí | alta, edición, borrado | **online_only** todo online | — | [tienda](tienda.md) |
| `orders` | sí | `status` | todo validate | — | [operacion](operacion.md) |
| `shipments` | sí | alta, edición, borrado, `status` | alta: validate; edición: validate; borrado: online; `status`: validate | — | [operacion](operacion.md) |
| `carriers` | sí | alta, edición, borrado | alta: full; edición: full; borrado: online | — | [operacion](operacion.md) |
| `payment-methods` | sí | edición, `activate`, `deactivate` | **online_only** todo online | — | [tienda](tienda.md) |
| `shipping-rules` | sí | alta, edición, borrado | **online_only** todo online | — | [tienda](tienda.md) |

### Ventas y CRM

| Módulo | Lectura | Escrituras | Modo offline | Permiso | Doc |
|---|---|---|---|---|---|
| `clients` | sí | alta, edición, borrado, `activate`, `deactivate` | alta: validate; edición: validate; borrado: online; `activate`: validate; `deactivate`: validate | — | [servicio](servicio.md) |
| `quotes` | sí | alta, edición, `mark_sent`, `mark_rejected`, `send_email`, `accept` | alta: validate; edición: validate; `mark_sent`: validate; `mark_rejected`: validate; `send_email`: online; `accept`: online | — | [ventas](ventas.md) |
| `deals` | sí | alta, edición, borrado, `move_stage` | alta: validate; edición: validate; borrado: online; `move_stage`: validate | — | [ventas](ventas.md) |
| `pipeline` | sí | solo lectura | — | — | — |
| `sales-orders` | sí | `register_delivery`, `change_status`, `generate_receivable` | todo validate | — | [ventas](ventas.md) |
| `sales-products` | sí | solo lectura | — | — | — |
| `leads-inbox` | sí | alta, edición, `add_note`, `add_task`, `assign`, `change_stage`, `convert_to_deal`, `add_as_customer` | alta: validate; edición: validate; `add_note`: validate; `add_task`: validate; `assign`: validate; `change_stage`: validate; `convert_to_deal`: online; `add_as_customer`: online | — | [ventas](ventas.md) |
| `sales-funnel` | sí | `move_stage`, `reassign_agent` | **online_only** todo online | — | [ventas](ventas.md) |
| `abandoned-carts` | sí | `dismiss` | todo full | — | [ventas](ventas.md) |
| `pool-calculator-leads` | sí | `link_quote` | todo validate | — | [ventas](ventas.md) |
| `whatsapp` | sí | `reconnect`, `test_connection` | **online_only** todo online | — | [tienda](tienda.md) |
| `email-marketing` | sí | solo lectura | — | — | — |
| `google-conversions` | sí | `retry` | **online_only** todo online | — | [tienda](tienda.md) |
| `ad-tracking` | sí | solo lectura | — | — | — |
