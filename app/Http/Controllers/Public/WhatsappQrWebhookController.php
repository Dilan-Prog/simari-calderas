<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\WhatsappAccount;
use App\Models\WhatsappMessage;
use App\Services\LeadService;
use App\Services\NotificationService;
use App\Services\WhatsappService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Endpoint público del webhook del microservicio Node.js de WhatsApp vía
 * Baileys/QR (whatsapp-qr-service/) — sin sesión ni CSRF, mismo patrón que
 * WhatsappWebhookController (Meta): registrado en routes/web.php y excluido
 * de CSRF en VerifyCsrfToken::$except.
 *
 * Autenticación: "Authorization: Bearer <services.whatsapp_qr.secret>". Con
 * secreto configurado, si no coincide → 401. Sin secreto solo se acepta en
 * los entornos 'local' y 'testing'; en cualquier otro (production, staging...)
 * responde 503 para que el webhook nunca quede abierto.
 *
 * Eventos (POST JSON):
 *  - status:  {session_id, event, status: qr_pending|connected|disconnected|logged_out, phone?, name?}
 *  - message: {session_id, event, external_message_id, timestamp, from, from_jid, from_me,
 *              push_name?, message_type, body, media?:{mimetype,filename?,size?,base64?,too_large?},
 *              location?:{lat,lng,name?}}
 *  - ack:     {session_id, event, external_message_id, status: delivered|read|...}
 * session_id desconocido → 200 {received:true} y log.
 */
class WhatsappQrWebhookController extends Controller
{
    /** Tope de un archivo recibido (bytes ya decodificados). */
    public const MAX_MEDIA_BYTES = 10 * 1024 * 1024;

    /** Tope del cuerpo completo del webhook (JSON con el base64 del archivo). */
    public const MAX_BODY_BYTES = 16 * 1024 * 1024;

    /** Lista blanca de tipos de archivo aceptados → extensión con la que se guardan. */
    public const MEDIA_EXTENSIONS = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'image/gif'       => 'gif',
        'video/mp4'       => 'mp4',
        'video/3gpp'      => '3gp',
        'audio/ogg'       => 'ogg',
        'audio/mpeg'      => 'mp3',
        'audio/mp4'       => 'm4a',
        'audio/aac'       => 'aac',
        'audio/amr'       => 'amr',
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'text/plain'      => 'txt',
        'text/csv'        => 'csv',
    ];

    /** Marca del mensaje cuyo archivo no se guardó por tamaño (se guarda sin media_url). */
    public const TOO_LARGE_NOTE = '(archivo demasiado grande, revisar en el teléfono)';

    public const SESSION_STATUSES = ['qr_pending', 'connected', 'disconnected', 'logged_out'];

    public function __construct(private WhatsappService $whatsappService) {}

    public function receive(Request $request)
    {
        $expectedSecret = (string) config('services.whatsapp_qr.secret');

        if ($expectedSecret === '') {
            if (! app()->environment('local', 'testing')) {
                Log::error('WhatsappQrWebhookController: WHATSAPP_QR_SHARED_SECRET vacío fuera de local/testing; webhook rechazado', [
                    'env' => app()->environment(),
                ]);

                return response()->json(['error' => 'webhook not configured'], 503);
            }
        } elseif (! hash_equals($expectedSecret, (string) $request->bearerToken())) {
            return response()->json(['error' => 'invalid token'], 401);
        }

        // Un archivo de 10 MB en base64 + JSON ronda 14 MB. El servicio Node no manda el
        // base64 de archivos mayores al tope (manda media.too_large=true, sin base64). Si aun
        // así llega un cuerpo mayor a MAX_BODY_BYTES, el mensaje NO se pierde: se guarda con
        // su texto/caption y la marca TOO_LARGE_NOTE, sin archivo (ver normalizeContent).
        //
        // IMPORTANTE (producción): post_max_size de PHP debe ser ≥ 16M (= MAX_BODY_BYTES).
        // Si el cuerpo excede post_max_size, PHP descarta el cuerpo completo: Laravel recibe la petición SIN datos (sin session_id),
        // responde 200 {received:true} con un warning "session_id desconocido" y ese mensaje
        // se pierde sin que el microservicio reintente.
        $length = (int) $request->header('Content-Length', strlen((string) $request->getContent()));
        $tooLargeBody = $length > self::MAX_BODY_BYTES;
        if ($tooLargeBody) {
            Log::warning('WhatsappQrWebhookController: cuerpo del webhook demasiado grande; se guarda sin el archivo', ['bytes' => $length]);
        }

        $sessionId = $request->input('session_id');
        $event = $request->input('event');

        $account = is_string($sessionId) && $sessionId !== ''
            ? WhatsappAccount::qr()->where('session_id', $sessionId)->first()
            : null;

        if (! $account) {
            Log::warning('WhatsappQrWebhookController: webhook para session_id desconocido', [
                'session_id' => $sessionId,
                'event'      => $event,
            ]);

            return response()->json(['received' => true]);
        }

        try {
            match ($event) {
                'message' => $this->handleMessage($account, $request, $tooLargeBody),
                'status'  => $this->handleStatus($account, $request),
                'ack'     => $this->handleAck($account, $request),
                default   => Log::warning('WhatsappQrWebhookController: evento desconocido', [
                    'session_id' => $sessionId,
                    'event'      => $event,
                ]),
            };
        } catch (\Throwable $e) {
            // Nunca un 500 hacia el microservicio (reintentaría en bucle): se reporta y se confirma.
            report($e);
        }

        return response()->json(['received' => true]);
    }

    // ── status ──────────────────────────────────────────────────────────

    private function handleStatus(WhatsappAccount $account, Request $request): void
    {
        $status = $request->input('status');
        if (! in_array($status, self::SESSION_STATUSES, true)) {
            Log::warning('WhatsappQrWebhookController: estado de sesión desconocido', ['account_id' => $account->id, 'status' => $status]);

            return;
        }

        $previous = $account->session_status;
        $updates = ['session_status' => $status];

        $phone = preg_replace('/\D+/', '', (string) $request->input('phone'));
        if ($phone !== '') {
            $updates['phone_number'] = mb_substr($phone, 0, 30);
        }

        $account->update($updates);

        // Se perdió la conexión: avisar al personal (solo en la transición, no en cada reintento).
        // Solo si de verdad estaba vinculada: un QR que caduca sin escanear (qr_pending → disconnected) no avisa.
        $wasLinked = $status === 'logged_out'
            ? in_array($previous, ['connected', 'disconnected'], true)
            : $previous === 'connected';
        if (in_array($status, ['disconnected', 'logged_out'], true) && $previous !== $status && $wasLinked) {
            $title = $status === 'logged_out'
                ? 'WhatsApp QR desvinculado: ' . $account->name
                : 'WhatsApp QR desconectado: ' . $account->name;
            $body = $status === 'logged_out'
                ? 'Se cerró la sesión en el teléfono. Vuelve a escanear el código QR en Integraciones > WhatsApp QR.'
                : 'La sesión de WhatsApp se desconectó. Si no se recupera sola, usa "Reconectar" en Integraciones > WhatsApp QR.';

            app(NotificationService::class)->notifyWhatsappSession($account, $title, $body, $status . ':' . now()->format('YmdHi'));
        }
    }

    // ── message ─────────────────────────────────────────────────────────

    private function handleMessage(WhatsappAccount $account, Request $request, bool $tooLargeBody = false): void
    {
        $from = (string) $request->input('from', '');
        $fromJid = (string) $request->input('from_jid', '');
        $phone = preg_replace('/\D+/', '', $from) ?: preg_replace('/\D+/', '', Str::before($fromJid, '@'));

        if ($phone === '') {
            return;
        }

        // JID "@lid" del contacto: from_jid cuando WhatsApp no resolvió el número
        // (phone_resolved=false, "from" son los dígitos del LID), o from_lid si sí lo resolvió.
        $fromLid = (string) $request->input('from_lid', '');
        if ($fromLid !== '' && ! str_contains($fromLid, '@')) {
            $fromLid = preg_replace('/\D+/', '', $fromLid) . '@lid';
        }
        $lidJid = str_ends_with($fromJid, '@lid') ? $fromJid : (str_ends_with($fromLid, '@lid') && strlen($fromLid) > 4 ? $fromLid : '');
        $lidJid = mb_substr($lidJid, 0, 100);

        $externalId = $request->input('external_message_id');
        $externalId = is_scalar($externalId) && (string) $externalId !== '' ? mb_substr((string) $externalId, 0, 100) : null;

        if (! $externalId) {
            $this->storeMessage($account, $request, $phone, $lidJid, null, $tooLargeBody);

            return;
        }

        // "Buscar y crear" bajo un candado por cuenta + id: dos reintentos simultáneos del
        // microservicio no crean dos mensajes ni dos avisos en el lead. Si el candado no se
        // obtiene a tiempo es porque otra petición sigue guardando este mismo mensaje.
        try {
            Cache::lock("wa-qr-msg:{$account->id}:{$externalId}", 30)->block(15, function () use ($account, $request, $phone, $lidJid, $externalId, $tooLargeBody) {
                // Deduplicación: el microservicio puede reenviar el mismo mensaje, y los enviados
                // desde Laravel también regresan como from_me.
                if ($this->findAccountMessage($account, $externalId)) {
                    return;
                }

                $this->storeMessage($account, $request, $phone, $lidJid, $externalId, $tooLargeBody);
            });
        } catch (LockTimeoutException $e) {
            Log::info('WhatsappQrWebhookController: el mensaje ya lo está guardando otra petición; se omite el reintento', [
                'account_id'          => $account->id,
                'external_message_id' => $externalId,
            ]);
        }
    }

    private function storeMessage(WhatsappAccount $account, Request $request, string $phone, string $lidJid, ?string $externalId, bool $tooLargeBody): void
    {
        $timestamp = $request->input('timestamp');
        $sentAt = is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp) : now();

        [$type, $content, $mediaUrl] = $this->normalizeContent($account, $request, $tooLargeBody);

        if ($request->boolean('from_me')) {
            $this->storeOwnMessage($account, $phone, $lidJid, $externalId, $type, $content, $mediaUrl, $sentAt);

            return;
        }

        $this->whatsappService->ingestInboundMessage($account, $phone, [
            'message_type'        => $type,
            'content'             => $content,
            'media_url'           => $mediaUrl,
            'external_message_id' => $externalId,
            'sent_at'             => $sentAt,
            'contact_jid'         => $lidJid ?: null,
            'contact_name'        => is_string($request->input('push_name')) ? $request->input('push_name') : null,
        ]);
    }

    /**
     * Mensaje que el negocio contestó desde el teléfono: se guarda como del agente,
     * sin crear lead ni tarea, y el lead ligado deja de estar "pendiente de respuesta".
     */
    private function storeOwnMessage(WhatsappAccount $account, string $phone, string $fromJid, ?string $externalId, string $type, ?string $content, ?string $mediaUrl, Carbon $sentAt): void
    {
        $conversation = $this->whatsappService->findConversationOrCreate($account, $phone, $fromJid ?: null);

        $conversation->messages()->create([
            'sender_type'         => WhatsappMessage::SENDER_AGENT,
            'message_type'        => $type,
            'content'             => $content,
            'media_url'           => $mediaUrl,
            'external_message_id' => $externalId,
            'is_template'         => false,
            'sent_at'             => $sentAt,
        ]);

        $conversation->update(['last_message_at' => $sentAt]);

        $leadId = Lead::where('whatsapp_conversation_id', $conversation->id)->orderByDesc('id')->value('id');
        LeadService::clearReplyPending($leadId);
    }

    /**
     * Tipo, texto y archivo del mensaje.
     *
     * @return array{0:string,1:?string,2:?string}
     */
    private function normalizeContent(WhatsappAccount $account, Request $request, bool $tooLargeBody = false): array
    {
        $type = (string) ($request->input('message_type') ?: 'text');
        $type = preg_match('/^[a-z_]{1,20}$/', $type) ? $type : 'text';

        $body = $request->input('body');
        $content = is_string($body) && trim($body) !== '' ? $body : null;
        $mediaUrl = null;

        $location = $request->input('location');
        if (is_array($location) && is_numeric($location['lat'] ?? null) && is_numeric($location['lng'] ?? null)) {
            $lat = (float) $location['lat'];
            $lng = (float) $location['lng'];
            $name = is_string($location['name'] ?? null) && trim($location['name']) !== '' ? trim($location['name']) : null;

            $content = '📍 ' . $lat . ',' . $lng . ($name ? ' (' . $name . ')' : '')
                . "\nhttps://www.google.com/maps?q=" . $lat . ',' . $lng;

            return ['location', $content, null];
        }

        $media = $request->input('media');
        if ($tooLargeBody || (is_array($media) && $this->mediaTooLarge($media))) {
            // El archivo no se guarda, pero el mensaje sí: su texto/caption más la marca.
            Log::info('WhatsappQrWebhookController: archivo demasiado grande, se guarda solo el mensaje', [
                'account_id' => $account->id,
                'mimetype'   => is_array($media) && is_scalar($media['mimetype'] ?? null) ? (string) $media['mimetype'] : null,
            ]);

            return [$type, $content !== null ? $content . "\n" . self::TOO_LARGE_NOTE : self::TOO_LARGE_NOTE, null];
        }

        if (is_array($media)) {
            $mediaUrl = $this->storeMedia($account, $media);
        }

        return [$type, $content, $mediaUrl];
    }

    /** media.too_large=true (el servicio Node no manda el base64) o el base64 pasa del tope. */
    private function mediaTooLarge(array $media): bool
    {
        if (filter_var($media['too_large'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        $base64 = $media['base64'] ?? null;
        if (! is_string($base64) || $base64 === '') {
            return false;
        }
        if (str_starts_with($base64, 'data:')) {
            $base64 = Str::after($base64, ',');
        }

        // Tamaño aproximado antes de decodificar, para no cargar en memoria archivos enormes.
        return (int) floor(strlen($base64) * 3 / 4) > self::MAX_MEDIA_BYTES + 3;
    }

    /** Guarda el archivo (base64) en el disco public; null si no viene, no es de la lista blanca o pasa de 10 MB. */
    private function storeMedia(WhatsappAccount $account, array $media): ?string
    {
        $base64 = $media['base64'] ?? null;
        $mimetype = strtolower(trim(Str::before((string) ($media['mimetype'] ?? ''), ';')));

        if (! is_string($base64) || $base64 === '' || ! isset(self::MEDIA_EXTENSIONS[$mimetype])) {
            if (is_string($base64) && $base64 !== '') {
                Log::info('WhatsappQrWebhookController: archivo descartado por tipo no permitido', ['account_id' => $account->id, 'mimetype' => $mimetype]);
            }

            return null;
        }

        if (str_starts_with($base64, 'data:')) {
            $base64 = Str::after($base64, ',');
        }

        $binary = base64_decode($base64, true);
        if ($binary === false || $binary === '' || strlen($binary) > self::MAX_MEDIA_BYTES) {
            return null;
        }

        // Fuera de public_html (UploadPath): el auto-deploy de Hostinger no lo borra.
        // Se sirve con sesión por WhatsappMediaController.
        $sub = $account->id . '/' . now()->format('Y/m') . '/' . Str::random(40) . '.' . self::MEDIA_EXTENSIONS[$mimetype];
        $full = \App\Support\UploadPath::full(\App\Http\Controllers\Backend\WhatsappMediaController::DIR . '/' . $sub);
        if (! is_dir(dirname($full)) && ! @mkdir(dirname($full), 0775, true) && ! is_dir(dirname($full))) {
            return null;
        }
        $root = \App\Support\UploadPath::full(\App\Http\Controllers\Backend\WhatsappMediaController::DIR);
        if (! is_file($root . '/.htaccess')) {
            @file_put_contents($root . '/.htaccess', "# Archivos de WhatsApp: privados (se ven solo desde el panel)\nRequire all denied\nDeny from all\n");
        }
        if (@file_put_contents($full, $binary) === false) {
            return null;
        }

        return \App\Http\Controllers\Backend\WhatsappMediaController::urlFor($sub);
    }

    // ── ack ─────────────────────────────────────────────────────────────

    /** Acuse de entrega/lectura: mismo criterio que WhatsappService::applyStatusUpdate (Meta). */
    private function handleAck(WhatsappAccount $account, Request $request): void
    {
        $externalId = $request->input('external_message_id');
        if (! is_scalar($externalId) || (string) $externalId === '') {
            return;
        }

        $message = $this->findAccountMessage($account, (string) $externalId);
        if (! $message) {
            return;
        }

        $timestamp = $request->input('timestamp');
        $at = is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp) : now();

        match ($request->input('status')) {
            'delivered' => $message->delivered_at ? null : $message->update(['delivered_at' => $at]),
            'read', 'played' => $message->update(array_filter([
                'read_at'      => $message->read_at ? null : $at,
                'delivered_at' => $message->delivered_at ? null : $at,
            ])),
            default => null,
        };
    }

    private function findAccountMessage(WhatsappAccount $account, string $externalId): ?WhatsappMessage
    {
        return WhatsappMessage::where('external_message_id', $externalId)
            ->whereHas('conversation', fn ($q) => $q->where('account_id', $account->id))
            ->first();
    }
}
