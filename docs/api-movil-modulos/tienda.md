# API móvil — Tienda, sitio web y marketing (escrituras)

Complementa el contrato general `docs/api-movil-escrituras.md`. Definición:
`config/mobile_forms/tienda.php`. Adaptadores:
`app/Services/Mobile/Forms/Adapters/Tienda/`. Pruebas:
`tests/Feature/Mobile/Forms/TiendaFormsTest.php`.

**Decisión del dueño (3 dic 2026):** todo este grupo es **solo con internet**:
cada módulo lleva `online_only => true` y cada operación `offline => 'online'`.
Sin conexión la app muestra lo último guardado y los botones dicen «Necesitas
internet para esto».

| Módulo | Alta | Edición | Borrado | Acciones |
|---|---|---|---|---|
| `products` (Productos) | sí (con fotos) | sí | sí, con bloqueos | `add_photos`, `delete_photo` |
| `categories` (Categorías, modal básico) | sí | sí | sí, con bloqueos | — |
| `brands` (Marcas) | sí | sí | sí, con bloqueos | — |
| `shipping-rules` (Reglas de envío) | sí | sí | sí | — |
| `menu` (Menús con sus elementos) | sí | sí (`alwaysCheckVersion`) | sí | — |
| `collections` (información, tipo y reglas, productos manuales) | sí | sí (`alwaysCheckVersion`) | sí | — |
| `service-pages` (información general + galería) | sí | sí | sí | `add_image`, `remove_image` |
| `gallery` (Galería) | subir fotos | — | solo si no se usa | — |
| `home-sections` (Inicio — secciones) | — | — | — | `activate`, `deactivate`, `move_up`, `move_down` |
| `payment-methods` (Métodos de pago) | — | sí, con confirmación | — | `activate`, `deactivate` (con confirmación) |
| `google-conversions` (Conversiones a Google) | — | — | — | `retry` (con confirmación) |
| `whatsapp` (Conversaciones) | — | — | — | `reconnect`, `test_connection` (con confirmación) |
| `email-marketing`, `ad-tracking` | — | — | — | **sin escrituras** (no se declaran; envíos y campañas solo en el panel web) |

No se declaran: `carriers` (es del grupo Operación), Blog y SEO global (no existen
en el panel), `orders` y `shipments` (grupo Operación).

Permisos: los del panel. Alta `<m>,create`; edición y acciones `<m>,edit`
(salvo `service-pages.add_image` = `create` y `remove_image` = `delete`, como en
las rutas del panel); borrado `<m>,delete`; siempre además `<m>,view`.

## Cómo se aplican las reglas del panel

Los adaptadores **no reimplementan** la lógica: arman un `Request` con los mismos
campos que manda el formulario del panel y llaman al método del controlador
(`TiendaAdapter::callPanel()`). Así se conservan validaciones, slugs,
redirecciones 301, caché del catálogo (`CatalogCache::bump` por eventos del
modelo) y bitácora (`LogsActivity`).

Como esos controladores sobrescriben **todo** lo que no llega en el request
(FAQ, imagen OG, costo, estadísticas…), cada adaptador parte de los valores
actuales del registro y encima pone lo que mandó la app. Consecuencia para la
app: **la edición acepta datos parciales**; un campo que no se manda se conserva.
Para vaciar un campo hay que mandarlo con `null`.

Errores del panel → contrato: `ValidationException` → 422 `{message, errors}`;
un JSON 4xx con `message` del panel → `DomainException` → 422 `{message}`.

Los adaptadores pueden devolver avisos en `warnings` (el motor los lee con
`warnings()`): resultado de probar conexión de WhatsApp, Mercado Pago desactivado,
subpáginas que quedaron sin padre, fotos que no se pudieron procesar.

---

## Productos (`products`)

Controlador: `Backend\ProductController::store()/update()/destroy()`.

Campos: `name`*, `sku`*, `model`, `category_id`* (categoría principal),
`additional_category_ids[]` (la principal se excluye sola), `brand_id`*,
`short_description` (≤500), `description`, `price`*, `compare_price`, `cost`,
`currency` (`MXN`/`USD`), `price_includes_tax`, `stock_unit`
(`pieza|juego|kit|metro|kg|litro`), `reorder_point` (entero), `availability`
(`available|on_order|out_of_stock`), `lead_time_text` (≤150), `warranty_text`,
banderas `is_active`, `publish_on_website`, `is_featured`, `is_new`,
`is_recommended`, `accepts_msi`, `show_in_merchant_center`, `tags[]`,
`specifications` (keyvalue `[{key,value}]`), `faqs` (lines `[{question,answer}]`,
se descartan pares incompletos), `slug`, `redirect_old_slug` (solo edición,
por defecto sí), `seo_title` (≤60), `seo_description` (≤160), `seo_keywords`,
`shipping_cost`, `free_shipping_threshold`, `images` (photos).

Reglas que vienen del panel:
- Los campos fuera de `$fillable` (`availability`, `lead_time_text`,
  `warranty_text`, `specifications`) se asignan uno por uno en el controlador.
- `lead_time_text` solo se guarda con `availability = on_order`; en otro estado
  se limpia.
- `additional_categories_present` se manda siempre, así quitar todas las
  adicionales sí las borra.
- Slug: vacío = se genera del nombre resolviendo variables (`{marca}`…); el slug
  viejo redirige 301 (`Products::booted`) salvo `redirect_old_slug = false`; los
  productos que lo tienen como canónico se actualizan.
- `syncCoverAlt()`: la primera foto es la portada y comparte el ALT.
- Fotos: JPG/PNG de máximo **2 MB** cada una (regla del panel; la app debe
  comprimir). Se agregan al final de la galería.

**`cost` es de solo escritura** (`write_only` en el esquema): `values()` nunca lo
devuelve (contrato § 2). Vacío o ausente = se conserva el costo guardado; en alta
sin costo el panel guarda 0.

`values()` agrega `images: [{id, url, alt}]` (fotos actuales) para mostrarlas y
para elegir cuál borrar.

Acciones:
- `add_photos` (permiso `edit`): `files[images][]`. Error 422 si no llega ninguna.
- `delete_photo` (permiso `edit`, confirmación): `{image_id}` de `values.images`.
  El archivo físico solo se borra si ninguna otra foto de producto lo usa
  (`deleteImageIfUnreferenced`). 422 si la foto no es de ese producto.

Borrado: además de los bloqueos del panel (órdenes de compra, planes de
materiales, órdenes de venta, materiales usados/devueltos, movimientos de
inventario) se revisan las tablas que el panel no revisa y que truenan con error
SQL: listas de materiales propias (`boms`, se borrarían en cascada sin aviso),
`bom_lines`, `production_orders`, `production_order_components`,
`warehouse_transfer_lines`, `stock_count_lines`, `warehouse_product_stock`,
`store_order_items`, `cart_items`. Respuesta 422
`No se puede eliminar "<nombre>" porque tiene <motivos> asociados.` Cualquier otra
llave foránea (MySQL 1451) también se traduce a 422 en vez de 500.

## Categorías (`categories`)

Modal básico de `CategoryController` (sin editor de bloques ni filtros técnicos):
`name`*, `slug` (solo el segmento propio; la ruta del padre se agrega sola; vacío
= del nombre), `parent_id`, `description`, `is_active`, `sort_order`,
`seo_title` (≤60), `seo_description` (≤160), `faqs`. La imagen no se edita: se
conserva. El panel valida que el padre no sea ella misma ni una descendiente y
registra la redirección 301 al cambiar el slug.

Borrado: el panel bloquea si tiene subcategorías; la app además bloquea si es la
categoría **principal** de algún producto (la FK es restrict). Al borrarla se
pierden sus asignaciones como categoría adicional, su regla de envío y sus
bloques (cascada del panel).

## Marcas (`brands`)

`BrandController`: `name`* (única), `slug` (único; vacío = del nombre),
`description`, `redirect_url` (solo `http(s)://` o ruta `/…`), `is_active`,
`show_on_site`. Logo y su ALT se conservan. Borrado bloqueado si tiene productos
(422 del panel).

## Reglas de envío (`shipping-rules`)

`ShippingRuleController`: `scope_type` (`brand`|`category`) decide si se guarda
`brand_id` o `category_id` (el otro queda null); una regla por marca o categoría
(422 en `brand_id`/`category_id`). `shipping_cost`, `free_shipping_threshold`,
`quote_separately`, `is_active`.

## Menús (`menu`)

`MenuController::store/update/destroy` para el menú (`name`* único, `location`*
`header-main|header-servicios|footer`, `sort_order`, `is_active`) y
`storeItem/updateItem/destroyItem` para cada elemento.

`items` (lines) **reemplaza la lista completa**: renglón con `id` = se edita, sin
`id` = se crea, elemento que ya no viene = se borra (sus hijos quedan de primer
nivel). El orden de la lista es el orden por grupo de padre. Subcampos: `title`*,
`link_type`* (`category|collection|brand|product|service_page|static_page|custom_url`),
el destino según el tipo (`category_id`, `collection_id`, `brand_id`,
`product_id`, `service_page_id`, `static_page_route` o `url`), `target`
(`_self|_blank`), `parent_id` (id de un elemento **ya guardado** y de primer
nivel del mismo menú), `is_active`. Errores de un renglón llegan como
`items.<i>.<campo>` (p. ej. `items.0.linked_entity_id` si falta el destino).
Se pide siempre la versión (`alwaysCheckVersion`); el menú se marca como
modificado al cambiar sus elementos. Ojo: cambios a elementos hechos desde el
panel no cambian la versión del menú.

## Colecciones (`collections`)

Sin editor de bloques. `CollectionController`:
- Alta: `store()` y enseguida `liveEditorSettings()` (tipo y reglas).
- Edición: `liveEditorGeneral()` (`name`*, `slug`, `description`, `is_active`,
  `show_products`, `sort_order`, `seo_title` ≤160, `seo_description` ≤500,
  `faqs`; imagen y OG se conservan) + `liveEditorSettings()` (`type`
  `manual|automatic`, `match_type` `all|any`, `rules`).
- `rules` (lines): `field` (`tag|category_id|brand_id|price`), `operator`
  (`equals|greater_than|less_than`, solo precio), `value` (etiqueta o precio),
  `category_id` / `brand_id` (relation, según el campo). Campo u operador
  inválido = 422 del panel. Si no se mandan, se conservan. Una colección
  automática sin reglas válidas muestra todo el catálogo (comportamiento del
  panel, aviso en el esquema).
- `manual_product_ids` (relation múltiple, ordenada) reemplaza la selección
  manual con `addProduct/removeProduct/reorderProducts`.

Borrado: `destroy()` (borra también sus bloques).

## Páginas de servicio (`service-pages`)

«Información general» de `ServicePageController::updateGeneral()`: `name`*,
`slug` (único por padre), `page_type` (`hub|category|service`), `parent_id`
(solo una categoría y solo para servicios), `sort_order`, `short_description`,
`price`, `currency`, `show_price`, `is_active`, `seo_title`, `seo_description`,
`faqs`. Se conservan canónica, color de fondo, imagen OG, ALT de portada y las
estadísticas de calificación. Reglas del panel: un solo hub (422 en
`page_type`), sin ciclos de padre.

Alta: replica `quickCreate()` (borrador inactivo) y guarda la información general
en la misma transacción. Por defecto queda **inactiva** salvo `is_active = true`.

Acciones:
- `add_image` (permiso `create`): `files[photo]` (máx. 8 MB) + `alt_text`. Se
  sube como en el selector de medios del panel (`MediaController::upload`, queda
  en la Galería) y se agrega con `storeImage()`; la primera foto es la portada.
- `remove_image` (permiso `delete`, confirmación): `{image_id}` de
  `values.images`.

Borrado: `destroy()`. Sus subpáginas quedan sin padre (así lo hace el panel); la
respuesta lo avisa en `warnings`.

## Galería (`gallery`)

Alta: `files[files][]` → `GalleryController::store()` (jpg, png, gif, bmp, webp,
máx. 8 MB). Devuelve la última imagen subida; si alguna falla se avisa en
`warnings`.

Borrado: **solo si la imagen no se usa**. El panel borra sin revisar (riesgo
documentado en la bóveda, 10-Galeria-Duplicados); la app consulta
`ImageReferenceService::isReferencedElsewhere()` (productos, marcas, categorías,
colecciones, portadas, slides, banners y otras filas de la galería con el mismo
archivo) y además `service_page_images`, que ese servicio no rastrea. Si se usa:
422 «No se puede eliminar: la imagen se usa en el catálogo o en el sitio…».

## Inicio — secciones (`home-sections`)

Solo acciones (el contenido se edita en el panel web):
- `activate` / `deactivate`: cambian únicamente `is_active` (el `update()` del
  panel reconstruye `config` desde el formulario completo, por eso no se usa).
- `move_up` / `move_down`: intercambian con la sección vecina de la misma página
  y zona y guardan con `HomeSectionController::reorder()`. 422 si ya es la
  primera/última. `GET …/valores` marca deshabilitadas las que no aplican.

## Métodos de pago (`payment-methods`)

Solo edición (con `confirm`) y activar/desactivar; sin alta ni borrado (404).
`PaymentMethodController::update()`: `type`, `name`*, `description` (≤140),
`channels[]` (`online|cotizaciones|mostrador`), `min_amount`, `max_amount`
(≥ mínimo), `allows_invoicing`, `sort_order`; transferencia: `bank_name`,
`clabe` (≤18), `account_number`, `beneficiary_name` (regla del panel: Banco +
CLABE o al menos número de cuenta, 422 en `clabe`).

Los datos de `details` van **planos** con prefijo `detail_`:
`detail_moneda`, `detail_swift_aba` (transferencia); `detail_processor`,
`detail_comision_percent`, `detail_comision_fija`, `detail_msi[]`,
`detail_captura_manual` (pasarela/digital); `detail_convenio`, `detail_vigencia`,
`detail_instrucciones` (referencia); `detail_plazo_credito`,
`detail_linea_credito`, `detail_requiere_aprobacion` (crédito).
`details.llave_publica` no se muestra ni se edita: se conserva.

`is_active` **no** se toma del formulario: solo cambia con `activate` /
`deactivate` (ambas con confirmación). `values()` incluye `is_mercadopago`
(pasarela/digital con processor `mercadopago`, el mismo criterio del checkout);
desactivarlo agrega un aviso en `warnings` («la tienda ya no ofrece pago con
tarjeta…»). Las credenciales de Mercado Pago (Integraciones) no se tocan.

## Conversiones a Google (`google-conversions`)

Acción `retry` (permiso `edit`, confirmación, visible con estado `pendiente` o
`fallida`): igual que `Crm\GoogleConversionUploadController::retry()` →
`GoogleConversionService::retry()` (reinicia intentos y encola el envío). Otro
estado = 422 «Solo se pueden reintentar subidas pendientes o fallidas.»
«Reintentar todas las fallidas» se queda en el panel.

## WhatsApp (`whatsapp`)

El módulo lista conversaciones; las acciones actúan sobre la **cuenta** de la
conversación (permiso `whatsapp,edit`, como en el panel). Nunca se devuelven QR,
tokens ni secretos; el resultado va en `warnings`.
- `reconnect` (solo cuentas QR, `visible_when connection_type = baileys_qr`):
  `WhatsappAccountController::qrReconnect()`. Si la sesión pide vincular: aviso
  «escanea el código QR desde el panel web… en una computadora» (el QR no se puede
  escanear con el mismo teléfono). Servicio QR caído = 422. Cuenta de Meta = 422.
- `test_connection`: cuentas de Meta → `WhatsappConnectionTestController::connection()`
  (avisa «Conexión correcta» o cada revisión fallida); cuentas QR → estado del
  servicio y de la sesión. Solo lectura.

`values()` de una conversación: `account_name`, `connection_type`,
`session_status`.

## Sin escrituras

- `email-marketing`: crear, programar o enviar campañas solo en el panel web.
- `ad-tracking`: datos que genera el sitio; solo consulta.
