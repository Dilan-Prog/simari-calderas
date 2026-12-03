# API móvil — Finanzas y administración (escrituras)

Complementa el contrato general `docs/api-movil-escrituras.md`. Definición:
`config/mobile_forms/finanzas.php`. Adaptadores:
`app/Services/Mobile/Forms/Adapters/Finanzas/`. Pruebas:
`tests/Feature/Mobile/Forms/FinanzasFormsTest.php`.

**Decisión del dueño (anotación 15):** Finanzas funciona todo sin internet en modo
`validate`. La app encola; al sincronizar el servidor revalida con
`FinanceService` (saldo, estado, moneda) y, si algo ya no cuadra, **no aplica
nada** y responde 409 con los saldos actuales para que el usuario decida.

| Módulo | Alta | Edición | Borrado | Acciones | Sin internet |
|---|---|---|---|---|---|
| `receivables` (Cuentas por cobrar) | manual o desde pedido | sí (`alwaysCheckVersion`) | sí | `cancel` | todo `validate` |
| `payables` (Cuentas por pagar) | manual o desde OC | sí (`alwaysCheckVersion`) | sí | `cancel` | todo `validate` |
| `payments` (Pagos) | registrar (con comprobante y aplicación) | **no** | sí | `apply`, `unapply`, `reconcile`, `unreconcile`, `cancel` | todo `validate` |
| `automations` | — | — | — | `activate`, `deactivate` | `online_only` |
| `audit` | — | — | — | — | solo lectura en línea |
| `goals` (Metas, permiso `crm-reports`) | sí | sí | sí | — | todo `validate` |
| `crm-reports` | — | — | — | — | solo lectura (Reportes) |

Permisos: los del panel. Alta `<m>,create`; edición y todas las acciones
`<m>,edit`; borrado `<m>,delete`; siempre además `<m>,view`.

---

## Cuentas por cobrar y por pagar

Servicio: `FinanceService::createReceivable/createPayable`,
`createReceivableFromSalesOrder/createPayableFromPurchaseOrder`, `updateDocument`,
`cancelDocument`. Reglas: `FinanceDocumentController::documentRules()` (se leen
del panel con `PanelRules`, no se copian) + contraparte.

### Alta (`POST /modulos/receivables` · `/modulos/payables`)

Campo `origin` decide el modo:

- `manual`: `customer_id` | `supplier_id` (+ `supplier_invoice` en CxP),
  `issue_date` (si falta = fecha de `occurred_at`), `credit_days`, `due_date`,
  `currency` (`MXN`/`USD`), `exchange_rate` (obligatorio en USD), `subtotal`,
  `tax_total`, `total` (vacío = subtotal + impuestos), `notes`. Folio
  `CXC-AAAA-NNNN` / `CXP-AAAA-NNNN` con `lockForUpdate`.
- `sales_order` (CxC) con `sales_order_id`, o `purchase_order` (CxP) con
  `purchase_order_id`: igual que el botón «Generar» del panel. Toma moneda, tipo
  de cambio e importes del pedido (de su cotización) o de la OC. Opcionales
  `credit_days` (CxC: vacío = 0; CxP: vacío = condiciones del proveedor) y `notes`.

Respuestas:

| Caso | Respuesta |
|---|---|
| El pedido/OC ya tiene un documento no cancelado | **409** `server_values` = `{id, number, status, currency, total, paid_amount, balance, has_payments}` del documento existente. No se genera otro |
| Pedido cancelado, OC no aceptada, sin monto, sin cotización | 422 con el mensaje del servicio |
| USD sin tipo de cambio, total ≤ 0 | 422 |

Diferencias con el panel (más estrictas, a propósito):
- La CxC manual no captura el origen de referencia (`source_type`, `source_id`,
  `project_id`): en el panel no se valida que sea del mismo cliente (hallazgo 3).
- La CxP manual ignora `purchase_order_id`: en el panel esa vía se salta las
  reglas del botón «desde OC» (hallazgo 2). Para ligar una OC se usa
  `origin = purchase_order`.

### Edición (`PUT /modulos/{m}/{id}`)

Mismas reglas que la alta manual. Siempre compara `base_version` (el formulario
reemplaza importes y fechas). `origin` y el documento origen solo se capturan al
crear. `GET …/valores` devuelve además `number`, `status`, `paid_amount`,
`balance`, `has_payments` (y `origin = manual` para mostrar los importes).

409 con los valores actuales si: el documento ya está cancelado, cambia el
cliente/proveedor o la moneda y tiene pagos aplicados, o el total queda debajo de
lo ya pagado.

### Cancelar (`POST …/acciones/cancel`)

Visible en `pendiente`, `parcial`, `vencida` y sin pagos aplicados. Con pagos
aplicados → 409 («primero desaplica los pagos»). Si ya estaba cancelada responde
200 sin cambios (la Bandeja puede reenviar).

### Borrar (`DELETE`)

Como `destroy` del panel: rechaza con 409 si tiene pagos aplicados; quita los
enlaces de DocumentFlow y borra.

---

## Pagos

Servicio: `FinanceService::registerPayment`, `applyPayment`, `fifoAllocations`,
`unapply`, `reconcile`, `unreconcile`, `cancelPayment`, `deletePayment`.
Reglas: `PaymentController::store`.

### Registrar (`POST /modulos/payments`)

Multipart (`payload` + `files[proof]`) o JSON sin comprobante.

| Campo | Regla |
|---|---|
| `direction` | `in` (cobro de cliente) / `out` (pago a proveedor) |
| `customer_id` / `supplier_id` | obligatorio según la dirección; el otro se descarta |
| `payment_date` | `Y-m-d`; si falta = fecha de `occurred_at` |
| `amount` | 0.01 – 999,999,999 |
| `currency`, `exchange_rate` | `MXN`/`USD`; USD exige tipo de cambio |
| `payment_method_id`, `reference` (≤120), `notes` | opcionales |
| `proof` (`file`) | jpg, jpeg, png, webp o pdf, ≤ 5 MB |
| `fifo` (`bool`) | aplica el pago a los documentos abiertos de la contraparte, vencimiento más antiguo primero |
| `allocations` (`lines`) | `[{document_type, document_id, amount}]`; `document_type` = `receivable` en cobros y `payable` en pagos (si no, 422); `document_id` es un `relation` con catálogo dependiente (`depends_on: [document_type, direction, customer_id, supplier_id]`): documentos abiertos con saldo de la contraparte, vencimiento más antiguo primero; cada opción trae además `balance` y `currency`. En la acción `apply` la app manda `direction`/`customer_id`/`supplier_id` del pago (de `values`). Documento de otra contraparte → 422 en `allocations.<i>.document_id`; `amount` en la moneda del documento; los renglones en 0 se ignoran |

Todo en una transacción: si la aplicación ya no cabe, **no se registra el pago**
(igual que el panel) y responde 409 `No se registró el pago. Los saldos
cambiaron: …` con `server_values.documents`. El comprobante se guarda al final,
así que un conflicto no deja archivos huérfanos.

### Revalidación de saldos (registrar y `apply`)

Se bloquean el pago y luego los documentos (mismo orden que el servicio) y se
revisa cada renglón:

- el documento existe, es de la misma contraparte (si no: 422, error de captura),
  sigue abierto y el monto ≤ saldo actual (+0.01);
- la suma convertida a la moneda del pago ≤ disponible del pago (+0.01);
- el pago no está cancelado ni conciliado.

Si algo falla no se aplica **ningún** renglón y se responde 409:

```json
{
  "message": "Los saldos cambiaron: CXC-2026-0001 ya está pagada; … No se aplicó nada.",
  "conflict": {
    "server_version": "2026-12-03T10:00:00-06:00",
    "server_values": {
      "status": "pendiente", "amount": 2000, "applied_amount": 0, "unapplied": 2000,
      "applications": [],
      "documents": [
        {"document_type": "receivable", "document_id": 7, "exists": true, "number": "CXC-2026-0001",
         "status": "pagada", "currency": "MXN", "total": 1160, "paid_amount": 1160, "balance": 0, "requested": 1160}
      ]
    }
  }
}
```

### Acciones

| Acción | Visible en | Qué hace | Errores |
|---|---|---|---|
| `apply` | `pendiente`, `aplicado` | `{fifo?, allocations?}`; el reparto FIFO se calcula ya con el pago bloqueado | 409 si los saldos cambiaron; 422 sin montos |
| `unapply` | `aplicado` | `{application_id}` o `{document_id}` (ver `valores.applications`) | 409 si la aplicación ya no existe; 422 si está conciliado |
| `reconcile` | `aplicado` | marca `conciliado` + `reconciled_at` | 409 si ya no está `aplicado`; **422 si no está totalmente aplicado** |
| `unreconcile` | `conciliado` | vuelve a `aplicado` (o `pendiente`) | — |
| `cancel` | `pendiente`, `aplicado` | revierte todas las aplicaciones y deja `cancelado` | 422 si está conciliado |

`GET /modulos/payments/{id}/valores` agrega `number`, `status`, `applied_amount`,
`unapplied` y `applications: [{application_id, document_type, document_id,
number, amount_applied, amount_payment}]`.

**Diferencia con el panel (D-03):** el panel concilia un pago con parte sin
aplicar; la app exige que esté totalmente aplicado (`unapplied ≤ 0.01`). El panel
no cambia.

Un pago **no se edita** (no hay `update`): se cancela y se registra otro.

### Borrar (`DELETE`)

Solo `pendiente` o `cancelado` sin aplicaciones; si no, 422 «Cancela el pago antes
de eliminarlo».

---

## Automatizaciones (`automations`)

`online_only`: la app nunca lo encola. Solo `activate` / `deactivate` (permiso
`automations,edit`), con confirmación porque activar manda correos y WhatsApp
reales. Mismo efecto que `WorkflowController::toggleActive` (actualiza
`is_active`), pero con el estado explícito: repetir la petición no lo invierte.
Las plantillas (`is_template`) no se pueden encender desde la app (404). Sin alta,
edición ni borrado: el editor se queda en el panel.

Nota: en el panel el botón de encender solo exige `automations` (ver); la app
exige `automations,edit`.

## Auditoría (`audit`)

Sin escrituras. Es solo lectura en línea (`GET /modulos/audit…`) y **la app no
debe guardarla en la base local** ni pedirla en `/sync` (datos personales).

## Analíticas (`crm-reports`) y Metas

Dashboards y reportes: no se escriben desde la app.

## Metas (`goals`)

Módulo propio de lectura y escritura (`config/mobile_modules/administracion.php` y
`'goals' => GoalAdapter::definition()` en `config/mobile_forms/finanzas.php`) con
**`'permission' => 'crm-reports'`**: ver/crear/editar/borrar piden
`crm-reports,view|create|edit|delete`, como `GoalController` del panel (no existe la
fila `goals` en `config/modules.php`).

Campos (reglas de `GoalController::validateGoal`): `name`, `metric_type`
(`deals_won_amount`, `deals_won_count`, `emails_sent`), `target_value` (≥ 0),
`period_start`, `period_end` (≥ inicio), `owner_id` (vacío = todo el equipo). Alta,
edición y borrado `validate`.
