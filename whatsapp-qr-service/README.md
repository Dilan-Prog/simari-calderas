# whatsapp-qr-service

Microservicio Node.js que vincula números de WhatsApp **por QR** (igual que
WhatsApp Web) usando [Baileys](https://github.com/WhiskeySockets/Baileys)
(`@whiskeysockets/baileys`, protocolo **no oficial**). Maneja varias sesiones a
la vez (una por `session_id` que elige Laravel), expone una API HTTP y manda los
eventos (mensajes, acuses y estado de conexión) al webhook de Laravel para que la
**Bandeja de leads** funcione por QR igual que con la API oficial de Meta.

El servicio no usa base de datos: todo se guarda en Laravel a través del webhook.
Es independiente del build de Laravel (su propio `package.json`, `node_modules`
y proceso).

## Requisitos

- Node.js **22.12 o superior** (Baileys 7 es ESM y se carga con `require()`).
- Disco persistente para `./sessions/` (credenciales de cada número vinculado).

## Cómo correrlo

```bash
cd whatsapp-qr-service
npm install
cp .env.example .env      # y edita los valores
npm start
```

Prueba rápida: `curl http://127.0.0.1:3200/health` → `{"ok":true,"sessions":0}`.

**Sin `SHARED_SECRET` el servicio no arranca** (sale con código 1 y un mensaje claro en el log),
salvo con `NODE_ENV=development`, donde arranca sin validar autenticación. Por defecto
escucha solo en `127.0.0.1` (`HOST`); si Laravel está en otra máquina, define `HOST=0.0.0.0`
y protege el puerto con firewall.

En producción conviene un gestor de procesos, por ejemplo
`pm2 start index.js --name whatsapp-qr-service`. Al apagar (SIGINT/SIGTERM) cierra
los sockets **sin desvincular**; al arrancar reconecta solo las sesiones que ya
tienen `sessions/<id>/creds.json`.

## Despliegue en Hostinger (Web Apps de Node.js, plan Business)

1. hPanel → **Sitios web → Web Apps → Empezar** → conectar GitHub: repo `simari-calderas`, rama de producción, **Root directory `whatsapp-qr-service`**, Node **22 o 24**, sin comando de build, comando de inicio `npm start`.
2. Dominio: un subdominio propio como sitio aparte, p. ej. `qr.equitermindustries.com.mx` (Hostinger pone HTTPS solo).
3. Variables de entorno (en la tarjeta "Environment Variables"; no van al repo):
   - `NODE_ENV=production`
   - `SHARED_SECRET=` un secreto largo y aleatorio, **igual** a `WHATSAPP_QR_SHARED_SECRET` del `.env` de Laravel.
   - `LARAVEL_WEBHOOK_URL=https://equitermindustries.com.mx/whatsapp-qr/webhook`
   - `SESSIONS_DIR=/home/<usuario>/whatsapp-qr-sessions` (fuera de la app: sobrevive a los despliegues).
   - No definas `PORT` ni `HOST`: los maneja el hosting.
4. En Laravel: `WHATSAPP_QR_SERVICE_URL=https://qr.equitermindustries.com.mx` y el mismo `WHATSAPP_QR_SHARED_SECRET`.
5. Comprueba `https://qr.equitermindustries.com.mx/` → `{"ok":true,...}` y vincula el número en Integraciones → WhatsApp QR.

Límites conocidos de Hostinger: cada despliegue o reinicio corta la conexión unos segundos (el servicio reconecta solo al arrancar) y su documentación no dice si la app se duerme sin tráfico. Si se desconecta seguido, muévelo a una VPS con PM2; Laravel solo cambia `WHATSAPP_QR_SERVICE_URL`.

## Variables de entorno

| Variable | Default | Descripción |
|---|---|---|
| `PORT` | `3200` | Puerto HTTP. Acepta también una ruta de socket (lo que asigne un hosting administrado). En Hostinger Web Apps no se define: lo pone el hosting. |
| `SESSIONS_DIR` | `./sessions` | Carpeta de las vinculaciones (credenciales reales). En Hostinger Web Apps debe ser una ruta absoluta **fuera** de la app (p. ej. `/home/<usuario>/whatsapp-qr-sessions`), porque cada despliegue reemplaza la carpeta de la app. Si queda dentro de la app en producción, el log lo advierte. |
| `HOST` | `127.0.0.1` | Interfaz donde escucha. `0.0.0.0` = todas (solo si Laravel está en otra máquina). |
| `NODE_ENV` | `production` | Con `development` se permite arrancar sin `SHARED_SECRET`. |
| `SHARED_SECRET` | _(obligatorio)_ | Secreto compartido (alias `WHATSAPP_QR_SHARED_SECRET`). Laravel lo manda como `Authorization: Bearer …` y el servicio lo manda igual al webhook. Se compara en tiempo constante. **Vacío = el servicio no arranca** (salvo `NODE_ENV=development`, sin autenticación). |
| `LARAVEL_WEBHOOK_URL` | _(vacío)_ | p. ej. `http://localhost/whatsapp-qr/webhook` (ruta Laravel `POST /whatsapp-qr/webhook`). Vacío = no se envían eventos. |
| `LOG_LEVEL` | `info` | Log del servicio (`fatal`…`trace`, `silent`). |
| `BAILEYS_LOG_LEVEL` | `warn` | Log interno de Baileys. |
| `MAX_MEDIA_BASE64_BYTES` | `8388608` (8 MB) | Tamaño máximo del archivo **original** (antes de base64) que se manda en `media.base64`. Más grande: solo metadatos y `media.too_large: true` (el mensaje se manda igual). Reemplaza a `MAX_MEDIA_BYTES`, que ya no se lee. |
| `MAX_APPEND_AGE_SECONDS` | `600` | Mensajes acumulados mientras el servicio estaba desconectado (`append`) con más antigüedad se ignoran. `0` = ignorar todos. |
| `WEBHOOK_TIMEOUT_MS` | `15000` | Timeout por intento del webhook. |
| `WEBHOOK_RETRIES` | `3` | Intentos del webhook (espera 1 s, 2 s… entre intentos; reintenta en error de red/timeout, 5xx, 408 y 429; otros 4xx no se reintentan; `413` se reintenta **una vez** sin `media.base64`). |
| `WEBHOOK_QUEUE_MAX` | `200` | Máximo de eventos pendientes por sesión. Si se llena: primero se quita el `base64` de los pendientes (quedan con `too_large: true`) y luego se descartan los eventos más viejos (con log). |
| `RECONNECT_MAX_ATTEMPTS` | `20` | Reintentos de reconexión seguidos ante caídas transitorias; al agotarse la sesión queda detenida hasta un nuevo `/start`. |
| `MEDIA_TIMEOUT_MS` | `60000` | Timeout para descargar un medio. |

## API HTTP (Laravel → servicio)

Todas las rutas, salvo `/health`, exigen `Authorization: Bearer <SHARED_SECRET>`
(si no, `401`). `sessionId` debe cumplir `[A-Za-z0-9_-]{1,64}` (si no, `400`).

### `GET /health`
Sin `Authorization` es un chequeo básico sin auth:
```json
{ "ok": true, "sessions": 1 }
```
Si la petición trae `Authorization: Bearer …`, se valida el token y se agrega `auth`
(sirve para que Laravel detecte un secreto mal configurado):

| Caso | HTTP | Respuesta |
|---|---|---|
| Token correcto | 200 | `{ "ok": true, "sessions": 1, "auth": true }` |
| Token incorrecto | 401 | `{ "ok": true, "sessions": 1, "auth": false }` |
| Sin secreto (`NODE_ENV=development`) | 200 | `{ "ok": true, "sessions": 1, "auth": false }` |

### `POST /sessions/:sessionId/start`
Inicia la sesión si no está corriendo (idempotente). Espera hasta ~8 s a que
llegue el QR o se conecte, y responde el estado:
```json
{ "status": "qr_pending", "qr": "<base64 PNG sin prefijo data:>", "phone": null, "name": null }
```
Si nadie escanea el QR, WhatsApp cierra por timeout: la sesión queda
`disconnected` y hay que volver a llamar `/start` (no se generan QRs infinitos).

### `GET /sessions/:sessionId/status`
```json
{ "status": "qr_pending|connected|disconnected|logged_out", "qr": "base64png|null", "phone": "5214491234567|null", "name": "string|null", "has_credentials": true }
```
No inicia nada. Para un id desconocido devuelve `disconnected`. `has_credentials` indica si
hay una vinculación guardada (`creds.json`): Laravel (`whatsapp-qr:keepalive` y el envío)
solo retoma con `/start` una sesión caída si es `true`, así nunca genera un QR por su cuenta.

### `POST /sessions/:sessionId/send`
```json
{ "to": "5214491234567", "text": "Hola" }
```
`to` acepta dígitos (se ignoran `+`, espacios, guiones), un JID
`...@s.whatsapp.net` o un JID **`...@lid`** (usa el `chat_jid`/`from_lid` que llegó
en el webhook cuando el número no se pudo resolver).

| Caso | HTTP | Respuesta |
|---|---|---|
| Enviado | 200 | `{ "success": true, "id": "<external_message_id>" }` |
| Error de WhatsApp | 200 | `{ "success": false, "error": "..." }` |
| Faltan `to`/`text` o `to` inválido | 400 | `{ "success": false, "error": "..." }` |
| Sesión no conectada | 409 | `{ "success": false, "error": "La sesion no esta conectada." }` |

### `POST /sessions/:sessionId/send-media`
```json
{ "to": "5214491234567", "data": "<base64>", "mimetype": "application/pdf", "filename": "Cotizacion.pdf", "caption": "Texto opcional" }
```
Imagen (jpeg/png/webp) y video van con `caption`; audio sin pie; cualquier otro tipo se
manda como documento con su `filename`. Máximo 16 MB (el cuerpo JSON acepta hasta 24 MB).
Respuestas iguales a `/send`, más `413` si el archivo pasa de 16 MB.

### `POST /sessions/:sessionId/logout`
Desvincula el número, borra `sessions/<id>/` y manda el evento `status: logged_out`.
```json
{ "success": true, "status": "logged_out", "qr": null, "phone": null, "name": null }
```

## Webhook (servicio → Laravel)

`POST LARAVEL_WEBHOOK_URL`, JSON, `Authorization: Bearer <SHARED_SECRET>`. Los
eventos de una sesión se envían **en orden de llegada** (cola serial por sesión).
El lugar en la cola se reserva en cuanto llega el evento y la resolución del
contacto/descarga del medio corre dentro de la cola en su turno, así un `ack`
nunca llega antes que su `message` ni un texto posterior antes que una imagen
anterior aunque la descarga tarde. Laravel debe responder 2xx.

Cada intento tiene su timeout (`WEBHOOK_TIMEOUT_MS`); al agotarse la petición se
aborta antes de reintentar (nunca hay dos intentos del mismo evento en paralelo).
Como un intento abortado pudo haber llegado a Laravel, éste debe deduplicar por
`external_message_id`.

### `status`
```json
{ "session_id": "1", "event": "status", "status": "qr_pending|connected|disconnected|logged_out", "phone": "5214491234567", "name": "Mi negocio" }
```
`phone`/`name` solo vienen con `connected` (`sock.user`). `logged_out` = el
número se desvinculó (desde el teléfono o vía `/logout`); las credenciales se
borran y hay que escanear un QR nuevo. `qr_pending` se manda una vez por ciclo
(el QR se renueva cada ~20 s; consúltalo con `/status`).

### `message`
```json
{
  "session_id": "1",
  "event": "message",
  "external_message_id": "3EB0A1B2C3D4",
  "timestamp": 1764460000,
  "from": "5214491234567",
  "from_jid": "5214491234567@s.whatsapp.net",
  "from_me": false,
  "push_name": "Juan",
  "message_type": "text|image|video|audio|document|sticker|location|contact|other",
  "body": "texto, caption o null",
  "media": { "mimetype": "image/jpeg", "filename": "x.pdf", "size": 12345, "base64": "..." },
  "location": { "lat": 21.88, "lng": -102.29, "name": "Oficina" },

  "from_lid": "123456789012345@lid",
  "chat_jid": "123456789012345@lid",
  "phone_resolved": true,
  "contacts": [{ "name": "Ana", "phones": ["5214490000000"], "vcard": "BEGIN:VCARD..." }]
}
```
- `from` / `from_jid` / `from_me` / `message_type` / `body` / `media` / `location`
  son el contrato. `from_lid`, `chat_jid`, `phone_resolved`, `contacts`,
  `media.ptt`, `media.seconds`, `media.too_large`, `media.download_error` y
  `raw_type` son extras opcionales.
- `from` es **siempre el contacto** (también cuando `from_me: true`).
- `media` aparece en image/video/audio/document/sticker. `base64` solo si el
  archivo original pesa ≤ `MAX_MEDIA_BASE64_BYTES` y se pudo descargar. Si no,
  `media` lleva solo metadatos y `too_large: true` (también cuando Laravel
  respondió `413` o la cola se llenó) o `download_error`. El mensaje nunca se
  pierde por el medio.
- `contact`: `body` trae nombre(s) y teléfono(s) legibles; el detalle va en `contacts`.

#### Números LID
WhatsApp direcciona muchos chats por **LID** (`@lid`), un identificador que no es
el teléfono. El servicio resuelve el número así: `key.remoteJidAlt` → `key.senderPn`
→ mapeo LID→PN persistente de Baileys (`signalRepository.lidMapping.getPNForLID`).
Si se resuelve: `from` = teléfono, `from_jid` = `…@s.whatsapp.net`,
`phone_resolved: true`. Si no: `from` = **dígitos del LID**, `from_jid` = `…@lid`,
`phone_resolved: false` (Laravel lo guarda igual y puede responder con `to` = ese JID).

#### Mensajes enviados desde el teléfono (`from_me`)
Lo que el usuario contesta desde el teléfono (u otro dispositivo vinculado) se
reenvía con `from_me: true` para que la bandeja muestre la conversación completa.
Los mensajes enviados por **este servicio vía `/send` NO se reenvían**: su id se
guarda en memoria 10 min (se registra antes de enviar, así el eco nunca se
escapa). Si el servicio se reinicia justo en ese lapso podría colarse un eco, por
eso Laravel debe además **deduplicar por `external_message_id`**.

#### Qué se ignora
Grupos, estados (`status@broadcast`), listas de difusión, newsletters/canales,
mensajes de protocolo (borrados, ediciones, etc.), reacciones, votos de encuestas
y textos vacíos. El historial antiguo que WhatsApp sincroniza al vincular **no**
se reenvía; solo los mensajes nuevos (`notify`) y los acumulados offline
(`append`) de los últimos `MAX_APPEND_AGE_SECONDS`.

### `ack`
```json
{ "session_id": "1", "event": "ack", "external_message_id": "3EB0A1B2C3D4", "status": "sent|delivered|read|failed" }
```
Solo para mensajes propios (`/send` y teléfono) en chats 1:1. No se repiten ni
retroceden (no llega `delivered` después de `read`).

## Reconexión

- Cierre normal / caída de red → reconexión con backoff exponencial (2 s, 4 s…
  hasta 60 s), máximo `RECONNECT_MAX_ATTEMPTS` intentos seguidos (el contador
  se reinicia al conectar o con un `/start` manual). `status: disconnected` se
  avisa **una sola vez**, en la primera caída, no en cada reintento. Agotados
  los intentos, la sesión queda detenida hasta un nuevo `/start`.
- Causas permanentes → no se reintenta: se avisa `disconnected` una vez y la
  sesión queda detenida hasta un nuevo `/start`: `forbidden` (403, número
  bloqueado), `badSession` (500), `multideviceMismatch` (411) y
  `connectionReplaced` (440, la misma sesión se abrió en otro proceso).
- `restartRequired` (normal justo después de escanear) → reinicio inmediato, sin aviso.
- `loggedOut` → borra la carpeta de la sesión y avisa `status: logged_out`.
- QR sin escanear (timeout antes de vincular) → `disconnected`; hay que llamar `/start` otra vez.

## Riesgos y límites

- **No oficial**: Meta puede **banear el número** si detecta uso automatizado
  (envíos masivos, mensajes en frío, muchos reportes de spam). Úsalo para
  conversar con leads que escriben primero, no para campañas. Para volumen o
  plantillas usa la API oficial de Meta.
- Baileys puede romperse cuando WhatsApp cambia el protocolo: mantén la
  dependencia actualizada.
- El teléfono debe conectarse a internet al menos cada ~14 días o WhatsApp
  desvincula los dispositivos.
- `sessions/` contiene credenciales reales: nunca la subas al repositorio (está
  en `.gitignore`) y no la borres al redesplegar.
- Medios en base64 aumentan el tamaño del webhook (~1.33×): ajusta
  `post_max_size`/`upload_max_filesize`/`client_max_body_size` en Laravel/Nginx
  para aceptar ~12 MB con el default de 8 MB, o baja `MAX_MEDIA_BASE64_BYTES`.
  Si Laravel responde `413`, el evento se reintenta una vez sin `base64`.
