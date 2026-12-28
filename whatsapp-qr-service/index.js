// whatsapp-qr-service
// Microservicio Node que vincula numeros de WhatsApp por QR (Baileys, protocolo
// no oficial de WhatsApp Web), expone una API HTTP para Laravel y reenvia los
// eventos (mensajes, acuses, estado de conexion) al webhook de Laravel.
require('dotenv').config();

const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const express = require('express');
const pino = require('pino');
const QRCode = require('qrcode');

const {
  default: makeWASocket,
  useMultiFileAuthState,
  DisconnectReason,
  fetchLatestBaileysVersion,
  downloadMediaMessage,
  normalizeMessageContent,
  getContentType,
  generateMessageIDV2,
  jidDecode,
  jidNormalizedUser,
  isJidGroup,
  isJidBroadcast,
  isJidStatusBroadcast,
  isJidNewsletter,
  isLidUser,
  isPnUser,
  WAMessageStatus,
  proto,
} = require('@whiskeysockets/baileys');

// ---------------------------------------------------------------------------
// Configuracion
// ---------------------------------------------------------------------------

const int = (v, def) => {
  const n = parseInt(v, 10);
  return Number.isFinite(n) && n >= 0 ? n : def;
};

// Puerto: numero (desarrollo, VPS) o, en hostings administrados que lo asignan ellos
// (Hostinger Web Apps / Passenger), lo que pongan en PORT, aunque sea una ruta de socket.
const RAW_PORT = (process.env.PORT || '').trim();
const PORT_IS_NUMBER = RAW_PORT === '' || /^\d+$/.test(RAW_PORT);
const PORT = PORT_IS_NUMBER ? int(RAW_PORT, 3200) : RAW_PORT;
// Por defecto solo escucha en loopback: Laravel y el servicio viven en la misma maquina,
// o un proxy del hosting reenvia el trafico localmente. HOST=0.0.0.0 solo detras de un proxy propio.
const HOST = process.env.HOST || '127.0.0.1';
const NODE_ENV = process.env.NODE_ENV || 'production';
const IS_DEV = NODE_ENV === 'development';
const SHARED_SECRET = process.env.SHARED_SECRET || process.env.WHATSAPP_QR_SHARED_SECRET || '';
const LARAVEL_WEBHOOK_URL = process.env.LARAVEL_WEBHOOK_URL || '';
const LOG_LEVEL = process.env.LOG_LEVEL || 'info';
const BAILEYS_LOG_LEVEL = process.env.BAILEYS_LOG_LEVEL || 'warn';
// Tamano maximo del archivo ORIGINAL (antes de base64) que se manda en base64.
// (Reemplaza a MAX_MEDIA_BYTES, que ya no se usa.)
const MAX_MEDIA_BASE64_BYTES = int(process.env.MAX_MEDIA_BASE64_BYTES, 8 * 1024 * 1024);
const MAX_APPEND_AGE_SECONDS = int(process.env.MAX_APPEND_AGE_SECONDS, 600);
const WEBHOOK_TIMEOUT_MS = int(process.env.WEBHOOK_TIMEOUT_MS, 15000);
const WEBHOOK_RETRIES = Math.max(1, int(process.env.WEBHOOK_RETRIES, 3));
const WEBHOOK_QUEUE_MAX = Math.max(1, int(process.env.WEBHOOK_QUEUE_MAX, 200));
const RECONNECT_MAX_ATTEMPTS = int(process.env.RECONNECT_MAX_ATTEMPTS, 20);
const MEDIA_TIMEOUT_MS = int(process.env.MEDIA_TIMEOUT_MS, 60000);
// Carpeta donde viven las vinculaciones de WhatsApp (credenciales reales). En hostings que
// reemplazan la carpeta de la app en cada despliegue (Hostinger Web Apps) debe ser una ruta
// absoluta FUERA de la app, p. ej. /home/<usuario>/whatsapp-qr-sessions; si no, cada
// despliegue obliga a escanear el QR otra vez.
const SESSIONS_DIR = process.env.SESSIONS_DIR
  ? path.resolve(process.env.SESSIONS_DIR)
  : path.join(__dirname, 'sessions');
const SESSIONS_INSIDE_APP = !path.relative(__dirname, SESSIONS_DIR).startsWith('..') && !path.isAbsolute(path.relative(__dirname, SESSIONS_DIR));

// Cuanto tiempo recordamos los ids enviados por /send (para no reenviarlos como from_me)
const SENT_ID_TTL_MS = 10 * 60 * 1000;
// Cuanto tiempo recordamos el ultimo ack enviado por mensaje (evita duplicados/retrocesos)
const ACK_TTL_MS = 24 * 60 * 60 * 1000;

const log = pino({ level: LOG_LEVEL });
const baileysLogger = pino({ level: BAILEYS_LOG_LEVEL }).child({ module: 'baileys' });

if (!SHARED_SECRET) {
  if (!IS_DEV) {
    log.fatal(
      'SHARED_SECRET vacio: el servicio NO arranca sin secreto compartido. ' +
        'Define SHARED_SECRET (el mismo que WHATSAPP_QR_SHARED_SECRET en Laravel) ' +
        'o, solo para desarrollo local, arranca con NODE_ENV=development.',
    );
    process.exit(1);
  }
  log.warn('SHARED_SECRET vacio con NODE_ENV=development: la API NO valida autenticacion (solo desarrollo local).');
}
if (!LARAVEL_WEBHOOK_URL) log.warn('LARAVEL_WEBHOOK_URL vacio: los eventos no se enviaran a Laravel.');

if (!fs.existsSync(SESSIONS_DIR)) {
  fs.mkdirSync(SESSIONS_DIR, { recursive: true });
}
if (SESSIONS_INSIDE_APP && !IS_DEV) {
  log.warn(
    { sessionsDir: SESSIONS_DIR },
    'SESSIONS_DIR esta dentro de la carpeta de la app: si el hosting la reemplaza al desplegar, ' +
      'se pierde la vinculacion. Define SESSIONS_DIR con una ruta absoluta fuera de la app.',
  );
}

// ---------------------------------------------------------------------------
// Utilidades
// ---------------------------------------------------------------------------

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const nowSec = () => Math.floor(Date.now() / 1000);
const digits = (s) => String(s || '').replace(/\D/g, '');
const SESSION_ID_RE = /^[A-Za-z0-9_-]{1,64}$/;

function withTimeout(promise, ms, label) {
  let t;
  return Promise.race([
    promise,
    new Promise((_, rej) => {
      t = setTimeout(() => rej(new Error(`${label} timeout (${ms} ms)`)), ms);
    }),
  ]).finally(() => clearTimeout(t));
}

/** Map con expiracion simple (los valores caducan tras ttlMs). */
class TtlMap {
  constructor(ttlMs) {
    this.ttl = ttlMs;
    this.map = new Map();
  }
  set(k, v) {
    this.map.set(k, { v, exp: Date.now() + this.ttl });
    if (this.map.size > 5000) this.prune();
  }
  get(k) {
    const e = this.map.get(k);
    if (!e) return undefined;
    if (e.exp < Date.now()) {
      this.map.delete(k);
      return undefined;
    }
    return e.v;
  }
  has(k) {
    return this.get(k) !== undefined;
  }
  prune() {
    const now = Date.now();
    for (const [k, e] of this.map) if (e.exp < now) this.map.delete(k);
  }
}

function toNumber(v) {
  if (v == null) return null;
  if (typeof v === 'number') return v;
  if (typeof v === 'object' && typeof v.toNumber === 'function') return v.toNumber();
  const n = Number(v);
  return Number.isFinite(n) ? n : null;
}

/** Digitos del usuario de un JID ('5214491234567:12@s.whatsapp.net' -> '5214491234567'). */
function jidUser(jid) {
  return digits(jidDecode(jid || '')?.user || '');
}

// ---------------------------------------------------------------------------
// Webhook hacia Laravel (con reintentos, timeout y orden por sesion)
// ---------------------------------------------------------------------------

/** Quita media.base64 (dejando metadatos y too_large: true). Devuelve true si habia base64. */
function stripMediaBase64(payload) {
  if (!payload?.media?.base64) return false;
  delete payload.media.base64;
  payload.media.too_large = true;
  return true;
}

async function postWebhook(payload) {
  if (!LARAVEL_WEBHOOK_URL) return false;
  const headers = { 'Content-Type': 'application/json', Accept: 'application/json' };
  if (SHARED_SECRET) headers.Authorization = `Bearer ${SHARED_SECRET}`;
  let body = JSON.stringify(payload);
  let retried413 = false;
  const ctx = () => ({ session: payload.session_id, event: payload.event, id: payload.external_message_id });

  for (let attempt = 1; attempt <= WEBHOOK_RETRIES; attempt++) {
    // Un AbortController por intento: al agotarse el timeout (o al terminar) se aborta la
    // peticion, asi un reintento nunca corre en paralelo con el intento anterior.
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(new Error(`timeout (${WEBHOOK_TIMEOUT_MS} ms)`)), WEBHOOK_TIMEOUT_MS);
    try {
      const res = await fetch(LARAVEL_WEBHOOK_URL, { method: 'POST', headers, body, signal: ctrl.signal });
      await res.arrayBuffer().catch(() => {}); // consumir el cuerpo para liberar la conexion
      if (res.ok) return true;

      if (res.status === 413 && !retried413 && payload.media?.base64) {
        // Cuerpo demasiado grande para Laravel/Nginx: un solo reintento sin el base64.
        retried413 = true;
        payload = { ...payload, media: { ...payload.media } };
        stripMediaBase64(payload);
        body = JSON.stringify(payload);
        log.warn({ ...ctx(), attempt }, 'webhook 413: se reintenta una vez sin media.base64');
        attempt -= 1; // este reintento no consume intentos
        continue;
      }

      const retryable = res.status >= 500 || res.status === 408 || res.status === 429;
      log.warn({ ...ctx(), status: res.status, attempt }, 'webhook respondio error');
      if (!retryable) {
        log.error({ ...ctx(), status: res.status }, 'webhook descartado (error no reintentable)');
        return false;
      }
    } catch (err) {
      log.warn({ ...ctx(), attempt, err: err?.message || String(err) }, 'webhook fallo');
    } finally {
      clearTimeout(timer);
      ctrl.abort(); // garantiza que nada del intento anterior siga vivo
    }
    if (attempt < WEBHOOK_RETRIES) await sleep(1000 * 2 ** (attempt - 1) + Math.floor(Math.random() * 300));
  }
  log.error(ctx(), 'webhook descartado tras reintentos');
  return false;
}

/**
 * Cola serial por sesion. Cada elemento es { payload } (evento listo) o
 * { build, kind: 'message' } (tarea que resuelve contacto/medio DENTRO de la cola).
 * El lugar en la cola se reserva al llegar el evento, asi el orden de envio a
 * Laravel es el orden de llegada aunque una descarga tarde: un ack nunca llega
 * antes que su mensaje ni un texto posterior antes que una imagen anterior.
 */
function enqueue(entry, item) {
  if (entry.pending.length >= WEBHOOK_QUEUE_MAX) trimQueue(entry);
  entry.pending.push(item);
  if (!entry.draining) entry.queue = drainQueue(entry);
  return entry.queue;
}

/** Cola llena: primero se descarta el base64 de los pendientes (viejos primero) y luego los eventos mas viejos. */
function trimQueue(entry) {
  let stripped = 0;
  for (const item of entry.pending) {
    if (item.build && !item.skipMedia) {
      item.skipMedia = true; // el medio se mandara solo con metadatos (too_large)
      stripped++;
    } else if (item.payload && stripMediaBase64(item.payload)) {
      stripped++;
    }
  }
  if (stripped) log.warn({ session: entry.id, stripped, max: WEBHOOK_QUEUE_MAX }, 'cola de webhook llena: se descarta el base64 de los pendientes');

  const dropped = [];
  while (entry.pending.length >= WEBHOOK_QUEUE_MAX) {
    const old = entry.pending.shift();
    dropped.push(old.payload?.event || old.kind || 'event');
  }
  if (dropped.length) {
    log.error({ session: entry.id, dropped: dropped.length, events: dropped, max: WEBHOOK_QUEUE_MAX }, 'cola de webhook llena: se descartan los eventos mas viejos');
  }
}

async function drainQueue(entry) {
  entry.draining = true;
  try {
    while (entry.pending.length) {
      const item = entry.pending.shift();
      try {
        const payload = item.build ? await item.build({ skipMedia: !!item.skipMedia }) : item.payload;
        if (!payload) continue;
        await postWebhook({ session_id: entry.id, ...payload });
      } catch (err) {
        log.error({ session: entry.id, err: err?.message || String(err) }, 'error en cola de webhook');
      }
    }
  } finally {
    entry.draining = false;
  }
}

/** Encola un evento listo en la cola serial de la sesion. */
function emit(entry, payload) {
  return enqueue(entry, { payload });
}

/** Avisa 'disconnected' a Laravel solo en la primera caida (no en cada reintento). */
function notifyDisconnected(entry) {
  if (entry.disconnectNotified) return;
  entry.disconnectNotified = true;
  emit(entry, { event: 'status', status: 'disconnected' });
}

// ---------------------------------------------------------------------------
// Registro de sesiones
// ---------------------------------------------------------------------------

/**
 * sessionId -> {
 *   id, sock, status, latestQr, connecting, phone, name,
 *   attempts, reconnectTimer, stopped, disconnectNotified,
 *   pending, draining, queue, sentIds, acks
 * }
 */
const sessions = new Map();
let shuttingDown = false;

function sessionDir(sessionId) {
  return path.join(SESSIONS_DIR, sessionId);
}

function getOrInitEntry(sessionId) {
  let entry = sessions.get(sessionId);
  if (!entry) {
    entry = {
      id: sessionId,
      sock: null,
      status: 'disconnected',
      latestQr: null,
      connecting: false,
      phone: null,
      name: null,
      attempts: 0,
      reconnectTimer: null,
      stopped: false,
      disconnectNotified: false,
      pending: [],
      draining: false,
      queue: Promise.resolve(),
      sentIds: new TtlMap(SENT_ID_TTL_MS),
      acks: new TtlMap(ACK_TTL_MS),
    };
    sessions.set(sessionId, entry);
  }
  return entry;
}

async function clearAuthFolder(sessionId) {
  try {
    await fs.promises.rm(sessionDir(sessionId), { recursive: true, force: true });
  } catch (err) {
    log.error({ session: sessionId, err: err.message }, 'no se pudo borrar la carpeta de sesion');
  }
}

function setIdentity(entry, user) {
  if (!user) return;
  const phone = jidUser(user.id);
  if (phone) entry.phone = phone;
  const name = user.name || user.verifiedName || user.notify;
  if (name) entry.name = name;
}

// Causas de cierre que no se arreglan reintentando: la sesion queda detenida hasta un nuevo /start.
const PERMANENT_DISCONNECT = new Set(
  [
    DisconnectReason.forbidden, // 403: cuenta bloqueada/baneada
    DisconnectReason.badSession, // 500: credenciales corruptas
    DisconnectReason.multideviceMismatch, // 411
    DisconnectReason.connectionReplaced, // 440: la misma sesion se abrio en otro proceso
  ].filter((c) => c != null),
);

/**
 * Programa una reconexion con backoff. delayMs explicito (restartRequired) no cuenta
 * contra RECONNECT_MAX_ATTEMPTS; al agotarse el maximo la sesion queda detenida.
 */
function scheduleReconnect(entry, delayMs) {
  if (entry.stopped || shuttingDown) return;
  clearTimeout(entry.reconnectTimer);
  if (delayMs == null && entry.attempts >= RECONNECT_MAX_ATTEMPTS) {
    entry.stopped = true;
    entry.status = 'disconnected';
    log.error({ session: entry.id, attempts: entry.attempts }, 'reconexion agotada (RECONNECT_MAX_ATTEMPTS): sesion detenida hasta un nuevo /start');
    notifyDisconnected(entry);
    return;
  }
  entry.attempts += 1;
  const backoff = delayMs ?? Math.min(60000, 2000 * 2 ** Math.min(entry.attempts - 1, 5)) + Math.floor(Math.random() * 1000);
  log.info({ session: entry.id, attempt: entry.attempts, inMs: backoff }, `reconexion programada [${entry.id.slice(0, 6)}] intento=${entry.attempts} en=${backoff}ms`);
  entry.reconnectTimer = setTimeout(() => {
    startSession(entry.id).catch((err) => {
      log.error({ session: entry.id, err: err.message }, 'reconexion fallida');
      scheduleReconnect(entry);
    });
  }, backoff);
}

async function startSession(sessionId) {
  const entry = getOrInitEntry(sessionId);

  // Idempotente: ya conectada, con QR pendiente o con un intento en curso.
  if (entry.status === 'connected' || entry.status === 'qr_pending' || entry.connecting) {
    return entry;
  }

  entry.connecting = true;
  entry.stopped = false;
  clearTimeout(entry.reconnectTimer);

  try {
    const { state, saveCreds } = await useMultiFileAuthState(sessionDir(sessionId));
    let version;
    try {
      ({ version } = await withTimeout(fetchLatestBaileysVersion(), 10000, 'fetchLatestBaileysVersion'));
    } catch {
      version = undefined; // usa la version incluida en Baileys
    }

    const sock = makeWASocket({
      version,
      auth: state,
      logger: baileysLogger,
      markOnlineOnConnect: false, // que el telefono siga recibiendo notificaciones
      syncFullHistory: false,
      // Permite la sincronizacion inicial (trae los mapeos LID->PN y nombres) pero no el historial FULL.
      // El historial llega por 'messaging-history.set', que este servicio NO reenvia a Laravel.
      shouldSyncHistoryMessage: ({ syncType }) => syncType !== proto.HistorySync.HistorySyncType.FULL,
      generateHighQualityLinkPreview: false,
    });

    entry.sock = sock;
    const isCurrent = () => sessions.get(sessionId) === entry && entry.sock === sock;

    sock.ev.on('creds.update', async () => {
      await saveCreds();
      if (isCurrent() && state.creds?.me) setIdentity(entry, state.creds.me);
    });

    sock.ev.on('connection.update', async (update) => {
      if (!isCurrent()) return;
      const { connection, lastDisconnect, qr } = update;

      if (qr) {
        try {
          const png = await QRCode.toBuffer(qr, { type: 'png', margin: 2, width: 320 });
          entry.latestQr = png.toString('base64');
          if (entry.status !== 'qr_pending') {
            entry.status = 'qr_pending';
            entry.disconnectNotified = false;
            emit(entry, { event: 'status', status: 'qr_pending' });
          }
        } catch (err) {
          log.error({ session: sessionId, err: err.message }, 'no se pudo generar el QR');
        }
      }

      if (connection === 'open') {
        entry.status = 'connected';
        entry.latestQr = null;
        entry.connecting = false;
        entry.attempts = 0;
        entry.disconnectNotified = false;
        setIdentity(entry, sock.user);
        log.info({ session: sessionId, phone: entry.phone, name: entry.name }, 'sesion conectada');
        emit(entry, { event: 'status', status: 'connected', phone: entry.phone, name: entry.name });
      }

      if (connection === 'close') {
        entry.connecting = false;
        entry.latestQr = null;
        const statusCode = lastDisconnect?.error?.output?.statusCode;
        const wasRegistered = !!state.creds?.registered;
        log.info({ session: sessionId, statusCode, reason: lastDisconnect?.error?.message }, `conexion cerrada [${sessionId.slice(0, 6)}] code=${statusCode ?? '-'} registered=${wasRegistered} reason=${lastDisconnect?.error?.message || '-'}`);

        if (statusCode === DisconnectReason.loggedOut) {
          // Logout real (desvinculado desde el telefono): borrar credenciales.
          entry.stopped = true;
          entry.status = 'logged_out';
          entry.phone = null;
          entry.name = null;
          emit(entry, { event: 'status', status: 'logged_out' });
          await clearAuthFolder(sessionId);
          sessions.delete(sessionId);
          return;
        }

        entry.status = 'disconnected';

        if (!wasRegistered && statusCode === DisconnectReason.timedOut) {
          // Nadie escaneo el QR: no generamos QRs infinitamente. Hay que volver a llamar /start.
          entry.stopped = true;
          notifyDisconnected(entry);
          await clearAuthFolder(sessionId);
          return;
        }

        if (PERMANENT_DISCONNECT.has(statusCode)) {
          // forbidden / badSession / multideviceMismatch / connectionReplaced: reintentar no lo
          // arregla (y connectionReplaced provocaria un ciclo). Se detiene hasta un nuevo /start.
          entry.stopped = true;
          log.warn({ session: sessionId, statusCode }, 'cierre permanente: sesion detenida hasta un nuevo /start');
          notifyDisconnected(entry);
          return;
        }

        if (statusCode === DisconnectReason.restartRequired) {
          // Normal justo despues de escanear el QR: reiniciar de inmediato, sin avisar a Laravel.
          scheduleReconnect(entry, 500);
          return;
        }

        notifyDisconnected(entry); // solo en la primera caida, no en cada reintento
        scheduleReconnect(entry);
      }
    });

    // Sincrono a proposito: el lugar en la cola se reserva al instante (ver enqueue).
    sock.ev.on('messages.upsert', ({ messages, type }) => {
      if (!isCurrent()) return;
      for (const m of messages) {
        try {
          handleIncoming(entry, sock, m, type);
        } catch (err) {
          log.error({ session: sessionId, id: m?.key?.id, err: err.message }, 'no se pudo reenviar el mensaje');
        }
      }
    });

    // Acuses de envio/entrega/lectura de los mensajes que enviamos (chats 1:1).
    sock.ev.on('messages.update', (updates) => {
      if (!isCurrent()) return;
      for (const { key, update } of updates) {
        if (update?.status == null) continue;
        const status = mapAckStatus(update.status);
        if (status) relayAck(entry, key, status);
      }
    });

    sock.ev.on('message-receipt.update', (updates) => {
      if (!isCurrent()) return;
      for (const { key, receipt } of updates) {
        if (receipt?.readTimestamp || receipt?.playedTimestamp) relayAck(entry, key, 'read');
        else if (receipt?.receiptTimestamp) relayAck(entry, key, 'delivered');
      }
    });

    return entry;
  } catch (err) {
    entry.connecting = false;
    entry.status = 'disconnected';
    throw err;
  }
}

// ---------------------------------------------------------------------------
// Acuses
// ---------------------------------------------------------------------------

const ACK_RANK = { failed: 0, sent: 1, delivered: 2, read: 3 };

function mapAckStatus(s) {
  switch (s) {
    case WAMessageStatus.ERROR:
      return 'failed';
    case WAMessageStatus.SERVER_ACK:
      return 'sent';
    case WAMessageStatus.DELIVERY_ACK:
      return 'delivered';
    case WAMessageStatus.READ:
    case WAMessageStatus.PLAYED:
      return 'read';
    default:
      return null; // PENDING
  }
}

function relayAck(entry, key, status) {
  if (!key?.id || !key.fromMe) return;
  if (!isDirectChat(key.remoteJid)) return;
  const prev = entry.acks.get(key.id);
  // No repetir ni retroceder (p.ej. 'delivered' despues de 'read'); 'failed' siempre pasa.
  if (prev && status !== 'failed' && ACK_RANK[status] <= ACK_RANK[prev]) return;
  entry.acks.set(key.id, status);
  emit(entry, { event: 'ack', external_message_id: key.id, status });
}

// ---------------------------------------------------------------------------
// Mensajes entrantes / salientes desde el telefono
// ---------------------------------------------------------------------------

function isDirectChat(jid) {
  if (!jid) return false;
  if (isJidGroup(jid) || isJidBroadcast(jid) || isJidStatusBroadcast(jid) || isJidNewsletter(jid)) return false;
  return !!(isPnUser(jid) || isLidUser(jid));
}

// Tipos que no son contenido de conversacion (se ignoran).
const IGNORED_TYPES = new Set([
  'protocolMessage',
  'reactionMessage',
  'senderKeyDistributionMessage',
  'messageContextInfo',
  'pollUpdateMessage',
  'keepInChatMessage',
  'encReactionMessage',
  'encEventResponseMessage',
  'pinInChatMessage',
  'callLogMesssage',
  'botInvokeMessage',
  'secretEncryptedMessage', // ediciones cifradas (WhatsApp nuevo): no son un mensaje nuevo
]);

/**
 * Resuelve el numero real del contacto. WhatsApp moderno direcciona muchos
 * chats por LID (@lid); Baileys 7 expone el PN alterno en key.remoteJidAlt
 * (o senderPn en 6.x) y mantiene un mapeo LID->PN persistente en la sesion.
 */
async function resolveContact(sock, key) {
  const chatJid = key.remoteJid;
  if (isPnUser(chatJid)) {
    const pnJid = jidNormalizedUser(chatJid);
    const lid = key.remoteJidAlt && isLidUser(key.remoteJidAlt) ? jidNormalizedUser(key.remoteJidAlt) : null;
    return { phone: jidUser(pnJid), jid: pnJid, lid, resolved: true };
  }

  const lid = jidNormalizedUser(chatJid);
  let pnJid = null;
  for (const alt of [key.remoteJidAlt, key.senderPn]) {
    if (alt && isPnUser(alt)) {
      pnJid = jidNormalizedUser(alt);
      break;
    }
  }
  if (!pnJid) {
    try {
      const pn = await withTimeout(sock.signalRepository.lidMapping.getPNForLID(lid), 5000, 'getPNForLID');
      if (pn) pnJid = jidNormalizedUser(pn);
    } catch (err) {
      log.debug({ lid, err: err.message }, 'no se pudo resolver LID');
    }
  }
  if (pnJid) return { phone: jidUser(pnJid), jid: pnJid, lid, resolved: true };
  // Sin numero: se manda igual con los digitos del LID para que Laravel lo guarde.
  return { phone: jidUser(lid), jid: lid, lid, resolved: false };
}

function vcardPhones(vcard) {
  const out = [];
  const re = /waid=(\d+)|TEL[^:]*:([+\d\s()-]+)/gi;
  let m;
  while ((m = re.exec(vcard || ''))) {
    const d = digits(m[1] || m[2]);
    if (d && !out.includes(d)) out.push(d);
  }
  return out;
}

/** Traduce el contenido Baileys al formato del contrato. */
function parseContent(content) {
  const ctype = getContentType(content);
  const c = ctype ? content[ctype] : null;
  const res = { message_type: 'other', body: null, mediaNode: null, extra: {} };

  switch (ctype) {
    case 'conversation':
      res.message_type = 'text';
      res.body = content.conversation || null;
      break;
    case 'extendedTextMessage':
      res.message_type = 'text';
      res.body = c?.text || null;
      break;
    case 'imageMessage':
      res.message_type = 'image';
      res.body = c?.caption || null;
      res.mediaNode = c;
      break;
    case 'videoMessage':
    case 'ptvMessage':
      res.message_type = 'video';
      res.body = c?.caption || null;
      res.mediaNode = c;
      break;
    case 'audioMessage':
      res.message_type = 'audio';
      res.mediaNode = c;
      res.extra.ptt = !!c?.ptt;
      break;
    case 'documentMessage':
      res.message_type = 'document';
      res.body = c?.caption || null;
      res.mediaNode = c;
      break;
    case 'stickerMessage':
      res.message_type = 'sticker';
      res.mediaNode = c;
      break;
    case 'locationMessage':
    case 'liveLocationMessage': {
      res.message_type = 'location';
      const name = c?.name || c?.address || null;
      res.extra.location = { lat: c?.degreesLatitude ?? null, lng: c?.degreesLongitude ?? null, ...(name ? { name } : {}) };
      res.body = c?.caption || name || null;
      break;
    }
    case 'contactMessage':
    case 'contactsArrayMessage': {
      res.message_type = 'contact';
      const list = ctype === 'contactMessage' ? [c] : c?.contacts || [];
      const contacts = list.map((x) => ({ name: x?.displayName || null, phones: vcardPhones(x?.vcard), vcard: x?.vcard || null }));
      res.extra.contacts = contacts;
      res.body = contacts.map((x) => [x.name, ...x.phones].filter(Boolean).join(' ')).join('\n') || c?.displayName || null;
      break;
    }
    case 'buttonsResponseMessage':
      res.message_type = 'text';
      res.body = c?.selectedDisplayText || c?.selectedButtonId || null;
      break;
    case 'listResponseMessage':
      res.message_type = 'text';
      res.body = c?.title || c?.singleSelectReply?.selectedRowId || null;
      break;
    case 'templateButtonReplyMessage':
      res.message_type = 'text';
      res.body = c?.selectedDisplayText || c?.selectedId || null;
      break;
    // Mensajes de empresas (API oficial de Meta): plantillas, botones, listas e interactivos.
    // Antes llegaban como "[templateMessage]"; ahora se arma el texto legible y, si traen
    // imagen/video/documento de encabezado, se guarda como ese medio con el texto de pie.
    case 'templateMessage':
    case 'interactiveMessage':
    case 'buttonsMessage':
    case 'listMessage': {
      const rich = richMessage(ctype, c);
      res.body = rich.body || `[${ctype}]`;
      res.extra.raw_type = ctype;
      if (!rich.body && !rich.media) {
        res.message_type = 'other';
      } else if (rich.media) {
        res.message_type = rich.media.type;
        res.mediaNode = rich.media.node;
      } else {
        res.message_type = 'text';
      }
      break;
    }
    default:
      res.message_type = 'other';
      res.body = ctype ? `[${ctype}]` : null;
      res.extra.raw_type = ctype || null;
  }
  return { ctype, ...res };
}

/** Encabezado multimedia de una plantilla/botones/interactivo, si trae. */
function headerMedia(node) {
  if (!node) return null;
  if (node.imageMessage) return { type: 'image', node: node.imageMessage };
  if (node.videoMessage) return { type: 'video', node: node.videoMessage };
  if (node.documentMessage) return { type: 'document', node: node.documentMessage };
  return null;
}

/** Texto legible (titulo, cuerpo, pie y botones) de templateMessage, interactiveMessage, buttonsMessage y listMessage. */
function richMessage(ctype, c) {
  const lines = [];
  const buttons = [];
  let media = null;
  const push = (v) => { const t = typeof v === 'string' ? v.trim() : ''; if (t && !lines.includes(t)) lines.push(t); };
  const btn = (v) => { const t = typeof v === 'string' ? v.trim() : ''; if (t && !buttons.includes(t)) buttons.push(t); };

  if (ctype === 'templateMessage') {
    const t = c?.hydratedTemplate || c?.hydratedFourRowTemplate || c?.fourRowTemplate || null;
    if (c?.interactiveMessageTemplate) return richMessage('interactiveMessage', c.interactiveMessageTemplate);
    if (t) {
      media = headerMedia(t);
      push(t.hydratedTitleText || t.titleText);
      push(t.hydratedContentText || t.content?.text || t.contentText);
      push(t.hydratedFooterText || t.footer?.text || t.footerText);
      for (const b of t.hydratedButtons || t.buttons || []) {
        if (b?.urlButton) btn([b.urlButton.displayText, b.urlButton.url].filter(Boolean).join(': '));
        else if (b?.callButton) btn([b.callButton.displayText, b.callButton.phoneNumber].filter(Boolean).join(': '));
        else btn(b?.quickReplyButton?.displayText);
      }
    }
  } else if (ctype === 'interactiveMessage') {
    media = headerMedia(c?.header);
    push(c?.header?.title);
    push(c?.header?.subtitle);
    push(c?.body?.text);
    push(c?.footer?.text);
    for (const b of c?.nativeFlowMessage?.buttons || []) {
      let label = null;
      try { const p = JSON.parse(b?.buttonParamsJson || '{}'); label = p.display_text || p.title || null; if (p.url) btn(`${label || 'Enlace'}: ${p.url}`); else btn(label); } catch { btn(b?.name); }
    }
    for (const card of c?.carouselMessage?.cards || []) {
      push(card?.header?.title);
      push(card?.body?.text);
    }
  } else if (ctype === 'buttonsMessage') {
    media = headerMedia(c);
    push(c?.text);
    push(c?.contentText);
    push(c?.footerText);
    for (const b of c?.buttons || []) btn(b?.buttonText?.displayText);
  } else if (ctype === 'listMessage') {
    push(c?.title);
    push(c?.description);
    push(c?.footerText);
    btn(c?.buttonText);
    for (const sec of c?.sections || []) {
      for (const row of sec?.rows || []) btn([row?.title, row?.description].filter(Boolean).join(' - '));
    }
  }

  if (buttons.length) lines.push(buttons.map((b) => `• ${b}`).join('\n'));
  return { body: lines.join('\n\n') || null, media };
}

/**
 * Metadatos del medio + base64 si el archivo original pesa <= MAX_MEDIA_BASE64_BYTES.
 * Si pesa mas (o skipMedia: cola llena) va solo con metadatos y too_large: true;
 * el mensaje nunca se pierde por el medio.
 */
async function buildMedia(sock, m, node, skipMedia = false) {
  const size = toNumber(node.fileLength);
  const media = { mimetype: node.mimetype || null };
  if (node.fileName) media.filename = node.fileName;
  if (size != null) media.size = size;
  const seconds = toNumber(node.seconds);
  if (seconds != null) media.seconds = seconds;

  if (skipMedia || (size != null && size > MAX_MEDIA_BASE64_BYTES)) {
    media.too_large = true;
    return media;
  }
  try {
    const buf = await withTimeout(
      downloadMediaMessage(m, 'buffer', {}, { logger: baileysLogger, reuploadRequest: sock.updateMediaMessage }),
      MEDIA_TIMEOUT_MS,
      'downloadMediaMessage',
    );
    media.size = buf.length;
    if (buf.length <= MAX_MEDIA_BASE64_BYTES) media.base64 = buf.toString('base64');
    else media.too_large = true;
  } catch (err) {
    media.download_error = err.message;
    log.warn({ id: m.key?.id, err: err.message }, 'no se pudo descargar el medio');
  }
  return media;
}

/**
 * Filtra el mensaje (sincrono) y reserva su lugar en la cola. La resolucion del
 * contacto y la descarga del medio corren despues, DENTRO de la cola, en su turno.
 */
function handleIncoming(entry, sock, m, type) {
  const key = m?.key;
  if (!key?.id || !m.message) return;
  if (!isDirectChat(key.remoteJid)) return; // grupos, estados, difusiones, newsletters

  const timestamp = toNumber(m.messageTimestamp) || nowSec();

  // 'append' = mensajes acumulados mientras estabamos desconectados (y ecos propios).
  // Solo se aceptan si son recientes para no inundar Laravel con historial viejo.
  if (type !== 'notify') {
    if (type !== 'append' || MAX_APPEND_AGE_SECONDS === 0) return;
    if (nowSec() - timestamp > MAX_APPEND_AGE_SECONDS) return;
  }

  // Mensajes que mando este mismo servicio via /send: Laravel ya los tiene.
  if (key.fromMe && entry.sentIds.has(key.id)) return;

  const content = normalizeMessageContent(m.message);
  if (!content) return;
  const parsed = parseContent(content);
  if (!parsed.ctype || IGNORED_TYPES.has(parsed.ctype)) return;
  if (parsed.message_type === 'text' && !parsed.body) return;

  enqueue(entry, {
    kind: 'message',
    build: ({ skipMedia }) => buildMessagePayload(entry, sock, m, key, timestamp, parsed, skipMedia),
  });
}

async function buildMessagePayload(entry, sock, m, key, timestamp, parsed, skipMedia) {
  const contact = await resolveContact(sock, key);
  if (!contact.phone) return null;

  const payload = {
    event: 'message',
    external_message_id: key.id,
    timestamp,
    from: contact.phone,
    from_jid: contact.jid,
    from_lid: contact.lid,
    chat_jid: key.remoteJid,
    phone_resolved: contact.resolved,
    from_me: !!key.fromMe,
    push_name: key.fromMe ? null : m.pushName || null,
    message_type: parsed.message_type,
    body: parsed.body,
  };
  if (parsed.mediaNode) {
    // Encabezado de plantilla/botones: se descarga como si fuera un mensaje de ese medio.
    const isRich = ['templateMessage', 'interactiveMessage', 'buttonsMessage'].includes(parsed.ctype);
    const source = isRich ? { ...m, message: { [`${parsed.message_type}Message`]: parsed.mediaNode } } : m;
    payload.media = await buildMedia(sock, source, parsed.mediaNode, skipMedia);
  }
  if (parsed.extra.location) payload.location = parsed.extra.location;
  if (parsed.extra.contacts) payload.contacts = parsed.extra.contacts;
  if (parsed.extra.ptt !== undefined && payload.media) payload.media.ptt = parsed.extra.ptt;
  if (parsed.extra.raw_type) payload.raw_type = parsed.extra.raw_type;

  log.debug({ session: entry.id, id: key.id, type: parsed.message_type, from_me: payload.from_me }, 'mensaje reenviado');
  return payload;
}

// ---------------------------------------------------------------------------
// Acciones de la API
// ---------------------------------------------------------------------------

/** Acepta '5214491234567', '+52 1 449...', '...@s.whatsapp.net' o '...@lid'. */
function normalizeRecipient(to) {
  const s = String(to).trim();
  if (s.includes('@')) {
    const decoded = jidDecode(s);
    if (!decoded?.user) return null;
    if (decoded.server === 'lid') return `${decoded.user}@lid`;
    if (decoded.server === 's.whatsapp.net' || decoded.server === 'c.us') return `${digits(decoded.user)}@s.whatsapp.net`;
    return null; // grupos/newsletters no soportados
  }
  const d = digits(s);
  return d.length >= 7 ? `${d}@s.whatsapp.net` : null;
}

async function sendMessage(entry, jid, text) {
  const messageId = generateMessageIDV2(entry.sock.user?.id);
  entry.sentIds.set(messageId, true); // antes de enviar: el eco puede llegar antes de que resuelva
  try {
    const result = await withTimeout(entry.sock.sendMessage(jid, { text }, { messageId }), 30000, 'sendMessage');
    const id = result?.key?.id || messageId;
    entry.sentIds.set(id, true);
    return { success: true, id };
  } catch (err) {
    return { success: false, error: err.message || 'No se pudo enviar el mensaje.' };
  }
}

const MAX_SEND_MEDIA_BYTES = 16 * 1024 * 1024;

/** Envia un archivo: imagen/video con pie, audio, o documento (cualquier otro tipo) con nombre y pie. */
async function sendMedia(entry, jid, { buffer, mimetype, fileName, caption }) {
  const messageId = generateMessageIDV2(entry.sock.user?.id);
  entry.sentIds.set(messageId, true);
  let content;
  if (/^image\/(jpeg|png|webp)$/.test(mimetype)) content = { image: buffer, mimetype, caption: caption || undefined };
  else if (/^video\//.test(mimetype)) content = { video: buffer, mimetype, caption: caption || undefined };
  else if (/^audio\//.test(mimetype)) content = { audio: buffer, mimetype };
  else content = { document: buffer, mimetype: mimetype || 'application/octet-stream', fileName: fileName || 'archivo', caption: caption || undefined };
  try {
    const result = await withTimeout(entry.sock.sendMessage(jid, content, { messageId }), 90000, 'sendMedia');
    const id = result?.key?.id || messageId;
    entry.sentIds.set(id, true);
    return { success: true, id };
  } catch (err) {
    return { success: false, error: err.message || 'No se pudo enviar el archivo.' };
  }
}

async function logoutSession(sessionId) {
  const entry = sessions.get(sessionId);
  if (entry) {
    entry.stopped = true;
    clearTimeout(entry.reconnectTimer);
    sessions.delete(sessionId); // los eventos del socket viejo se ignoran desde aqui
    if (entry.sock) {
      try {
        await withTimeout(entry.sock.logout(), 10000, 'logout');
      } catch {
        try {
          await entry.sock.end(undefined);
        } catch {
          /* ignorar */
        }
      }
    }
    emit(entry, { event: 'status', status: 'logged_out' });
  }
  await clearAuthFolder(sessionId);
}

function publicState(sessionId) {
  const entry = sessions.get(sessionId);
  // has_credentials: hay vinculacion guardada (creds.json); Laravel solo intenta retomar si es true.
  const has_credentials = fs.existsSync(path.join(sessionDir(sessionId), 'creds.json'));
  if (!entry) return { status: 'disconnected', qr: null, phone: null, name: null, has_credentials };
  return {
    has_credentials,
    status: entry.status,
    qr: entry.status === 'qr_pending' ? entry.latestQr : null,
    phone: entry.phone || null,
    name: entry.name || null,
  };
}

// ---------------------------------------------------------------------------
// HTTP API
// ---------------------------------------------------------------------------

const app = express();
app.disable('x-powered-by');
// /send-media trae el archivo en base64 (hasta ~16 MB → ~22 MB en JSON); el resto, 1 MB.
const jsonSmall = express.json({ limit: '1mb' });
const jsonMedia = express.json({ limit: '24mb' });
app.use((req, res, next) => (req.path.endsWith('/send-media') ? jsonMedia : jsonSmall)(req, res, next));

const SECRET_DIGEST = crypto.createHash('sha256').update(SHARED_SECRET).digest();

function bearerToken(req) {
  const m = /^Bearer\s+(.+)$/i.exec(req.headers.authorization || '');
  return m ? m[1].trim() : null;
}

/** Comparacion en tiempo constante: se comparan digests SHA-256 (misma longitud siempre). */
function tokenMatches(token) {
  if (!SHARED_SECRET || typeof token !== 'string') return false;
  const digest = crypto.createHash('sha256').update(token).digest();
  return crypto.timingSafeEqual(digest, SECRET_DIGEST);
}

// Raiz sin auth: los hostings administrados (Hostinger) revisan "/" para saber si la app vive.
app.get('/', (req, res) => res.json({ ok: true, service: 'whatsapp-qr-service' }));

// Chequeo basico sin auth (monitoreo). Si trae Authorization se valida el token y se
// responde auth: true|false (401 si es incorrecto) para detectar un secreto mal configurado.
app.get('/health', (req, res) => {
  const body = { ok: true, sessions: sessions.size };
  if (req.headers.authorization === undefined) return res.json(body);
  if (!SHARED_SECRET) return res.json({ ...body, auth: false }); // desarrollo sin secreto
  if (!tokenMatches(bearerToken(req))) return res.status(401).json({ ...body, auth: false });
  res.json({ ...body, auth: true });
});

app.use((req, res, next) => {
  if (!SHARED_SECRET) return next(); // solo posible con NODE_ENV=development
  if (!tokenMatches(bearerToken(req))) return res.status(401).json({ success: false, error: 'Unauthorized' });
  next();
});

app.param('sessionId', (req, res, next, id) => {
  if (!SESSION_ID_RE.test(id)) return res.status(400).json({ success: false, error: 'sessionId invalido.' });
  next();
});

/**
 * Descarta una sesion que no esta conectada (socket viejo + credenciales) para que el
 * siguiente startSession pida un QR nuevo. Se usa cuando las credenciales guardadas ya no
 * sirven: Baileys reintenta con ellas y nunca emite QR.
 */
async function discardStaleSession(sessionId) {
  const entry = sessions.get(sessionId);
  if (entry) {
    if (entry.status === 'connected') return false;
    entry.stopped = true;
    clearTimeout(entry.reconnectTimer);
    sessions.delete(sessionId); // los eventos del socket viejo se ignoran desde aqui (isCurrent)
    if (entry.sock) {
      try {
        await entry.sock.end(undefined);
      } catch {
        /* ignorar */
      }
    }
  }
  await clearAuthFolder(sessionId);
  log.info({ session: sessionId }, 'credenciales descartadas: se generara un QR nuevo');
  return true;
}

app.post('/sessions/:sessionId/start', async (req, res) => {
  const { sessionId } = req.params;
  try {
    // { fresh: true }: la reconexion con las credenciales guardadas no avanza; empezar de cero con QR nuevo.
    if (req.body?.fresh === true) await discardStaleSession(sessionId);
    const prev = sessions.get(sessionId);
    if (prev && !prev.connecting && prev.status === 'disconnected') prev.attempts = 0; // /start manual: contador nuevo
    const entry = await startSession(sessionId);
    // Espera breve (max 8 s) a que llegue el QR o se conecte, para responder algo util.
    for (let i = 0; i < 40 && entry.connecting && entry.status === 'disconnected'; i++) await sleep(200);
    res.json(publicState(sessionId));
  } catch (err) {
    log.error({ session: sessionId, err: err.message }, 'start fallo');
    res.status(500).json({ success: false, error: 'No se pudo iniciar la sesion.' });
  }
});

app.get('/sessions/:sessionId/status', (req, res) => {
  res.json(publicState(req.params.sessionId));
});

app.post('/sessions/:sessionId/send', async (req, res) => {
  const { sessionId } = req.params;
  const { to, text } = req.body || {};
  if (!to || typeof text !== 'string' || !text.trim()) {
    return res.status(400).json({ success: false, error: '"to" y "text" son obligatorios.' });
  }
  const jid = normalizeRecipient(to);
  if (!jid) return res.status(400).json({ success: false, error: '"to" no es un numero o JID valido.' });

  const entry = sessions.get(sessionId);
  if (!entry || entry.status !== 'connected' || !entry.sock) {
    return res.status(409).json({ success: false, error: 'La sesion no esta conectada.' });
  }
  const resolved = await resolvePhoneJid(entry, jid);
  if (!resolved) {
    return res.status(422).json({ success: false, error: 'Ese numero no tiene WhatsApp.' });
  }
  res.json(await sendMessage(entry, resolved, text));
});

/**
 * Confirma con WhatsApp el JID real de un numero antes de enviar (los @lid se dejan igual).
 * Mexico: los moviles suelen estar registrados como 521 + 10 digitos aunque el CRM guarde 52 + 10,
 * asi que si 52XXXXXXXXXX no existe se prueba 521XXXXXXXXXX. Devuelve null si ninguno existe;
 * si la consulta falla (timeout, error de red) se usa el JID original para no bloquear el envio.
 */
async function resolvePhoneJid(entry, jid) {
  if (!jid.endsWith('@s.whatsapp.net')) return jid;
  const number = jid.split('@')[0];
  const candidates = [number];
  if (/^52\d{10}$/.test(number)) candidates.push(`521${number.slice(2)}`);
  if (/^521\d{10}$/.test(number)) candidates.push(`52${number.slice(3)}`);
  try {
    for (const candidate of candidates) {
      const found = await withTimeout(entry.sock.onWhatsApp(candidate), 8000, 'onWhatsApp');
      const hit = Array.isArray(found) ? found.find((r) => r && r.exists) : null;
      if (hit) return hit.jid || `${candidate}@s.whatsapp.net`;
    }
    return null;
  } catch (err) {
    log.warn({ err: err.message, jid }, 'onWhatsApp fallo; se envia al JID sin confirmar');
    return jid;
  }
}

app.post('/sessions/:sessionId/send-media', async (req, res) => {
  const { sessionId } = req.params;
  const { to, data, mimetype, filename, caption } = req.body || {};
  if (!to || typeof data !== 'string' || !data) {
    return res.status(400).json({ success: false, error: '"to" y "data" (base64) son obligatorios.' });
  }
  const buffer = Buffer.from(data.replace(/^data:[^,]*,/, ''), 'base64');
  if (!buffer.length) return res.status(400).json({ success: false, error: 'El archivo esta vacio.' });
  if (buffer.length > MAX_SEND_MEDIA_BYTES) return res.status(413).json({ success: false, error: 'El archivo pasa de 16 MB.' });
  const jid = normalizeRecipient(to);
  if (!jid) return res.status(400).json({ success: false, error: '"to" no es un numero o JID valido.' });

  const entry = sessions.get(sessionId);
  if (!entry || entry.status !== 'connected' || !entry.sock) {
    return res.status(409).json({ success: false, error: 'La sesion no esta conectada.' });
  }
  const resolved = await resolvePhoneJid(entry, jid);
  if (!resolved) return res.status(422).json({ success: false, error: 'Ese numero no tiene WhatsApp.' });
  res.json(await sendMedia(entry, resolved, {
    buffer,
    mimetype: typeof mimetype === 'string' ? mimetype.toLowerCase().split(';')[0].trim() : '',
    fileName: typeof filename === 'string' ? filename.slice(0, 200) : undefined,
    caption: typeof caption === 'string' ? caption.slice(0, 1024) : undefined,
  }));
});

app.post('/sessions/:sessionId/logout', async (req, res) => {
  const { sessionId } = req.params;
  try {
    await logoutSession(sessionId);
    res.json({ success: true, status: 'logged_out', qr: null, phone: null, name: null });
  } catch (err) {
    log.error({ session: sessionId, err: err.message }, 'logout fallo');
    res.status(500).json({ success: false, error: 'No se pudo cerrar la sesion.' });
  }
});

app.use((req, res) => res.status(404).json({ success: false, error: 'Not found' }));

const onListening = () => {
  const where = PORT_IS_NUMBER ? `${HOST}:${PORT}` : PORT;
  log.info(`whatsapp-qr-service escuchando en ${where} (NODE_ENV=${NODE_ENV}, sesiones en ${SESSIONS_DIR})`);

  // Reconecta en segundo plano las sesiones ya vinculadas (con creds.json).
  fs.promises
    .readdir(SESSIONS_DIR, { withFileTypes: true })
    .then((dirs) => {
      for (const d of dirs) {
        if (!d.isDirectory() || !SESSION_ID_RE.test(d.name)) continue;
        if (!fs.existsSync(path.join(SESSIONS_DIR, d.name, 'creds.json'))) continue;
        startSession(d.name).catch((err) => {
          log.error({ session: d.name, err: err.message }, 'auto-reconexion fallida');
          scheduleReconnect(getOrInitEntry(d.name));
        });
      }
    })
    .catch((err) => log.error({ err: err.message }, 'no se pudo leer la carpeta sessions'));
};
// PORT numerico: host + puerto. PORT no numerico (socket/pipe que asigna el hosting): se usa tal cual.
const server = PORT_IS_NUMBER ? app.listen(PORT, HOST, onListening) : app.listen(PORT, onListening);
server.on('error', (err) => {
  log.fatal({ err: err.message, host: HOST, port: PORT }, 'no se pudo abrir el puerto HTTP');
  process.exit(1);
});

// Apagado limpio: cierra sockets SIN desvincular (las sesiones sobreviven al reinicio).
async function shutdown(signal) {
  if (shuttingDown) return;
  shuttingDown = true;
  log.info({ signal }, 'apagando');
  server.close();
  const pending = [];
  for (const entry of sessions.values()) {
    clearTimeout(entry.reconnectTimer);
    if (entry.sock) pending.push(Promise.resolve(entry.sock.end(undefined)).catch(() => {}));
    pending.push(entry.queue);
  }
  await withTimeout(Promise.allSettled(pending), 5000, 'shutdown').catch(() => {});
  process.exit(0);
}
process.on('SIGINT', () => shutdown('SIGINT'));
process.on('SIGTERM', () => shutdown('SIGTERM'));
process.on('unhandledRejection', (err) => log.error({ err: err?.message || String(err) }, 'unhandledRejection'));
