<?php

namespace App\Services;

use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Capa que habla con el microservicio Node.js de WhatsApp vía Baileys/QR
 * (whatsapp-qr-service/, proceso aparte — no forma parte del build de
 * Laravel). Cumple el mismo contrato público que WhatsappService (Meta Cloud
 * API) para que WhatsappGateway::for() pueda devolver cualquiera de los dos:
 * sendTextMessage(), sendTemplateMessage(), approvedTemplates(),
 * isWithin24hWindow() y la propiedad pública $lastError.
 *
 * Toda llamada usa un timeout corto y nunca lanza excepción hacia el
 * caller — un microservicio caído/lento jamás debe colgar una request de
 * Laravel; se registra un Log::warning() y se devuelve un valor por defecto
 * seguro.
 */
class WhatsappBaileysService
{
    /** Respuesta segura cuando el microservicio no contesta o responde con error. */
    public const DEFAULT_STATE = ['status' => 'disconnected', 'qr' => null];

    /**
     * Error del último envío fallido (['message' => ..., 'code' => ...]), o null si
     * el último envío salió bien. Mismo contrato que WhatsappService::$lastError.
     */
    public ?array $lastError = null;

    private function client(int $timeout = 8)
    {
        $request = Http::timeout($timeout)->acceptJson();
        $secret = config('services.whatsapp_qr.secret');

        return $secret ? $request->withToken($secret) : $request;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.whatsapp_qr.url'), '/');
    }

    /**
     * Envía texto libre. WhatsApp Web no tiene ventana de 24 h ni plantillas, así que
     * esto es válido en cualquier momento. Si el microservicio no acepta el envío, el
     * mensaje se crea SIN external_message_id y $lastError trae el motivo (el que
     * llama decide si lo borra), igual que WhatsappService.
     */
    public function sendTextMessage(WhatsappConversation $conversation, string $text): WhatsappMessage
    {
        $this->lastError = null;
        $account = $conversation->account;
        $sessionId = $account?->session_id;
        $externalId = null;

        if (! $sessionId) {
            $this->lastError = ['message' => 'La cuenta de WhatsApp QR no tiene una sesión vinculada.', 'code' => 'no_session'];
            Log::warning('WhatsappBaileysService: envío sin session_id configurado en la cuenta', [
                'conversation_id' => $conversation->id,
                'account_id'      => $account?->id,
            ]);
        } else {
            try {
                $response = $this->postSend($conversation, $sessionId, $text);

                // 409 = el servicio Node no tiene la sesión abierta (se reinició o agotó los
                // reintentos) aunque aquí siga marcada como conectada. Se intenta retomarla con
                // las credenciales guardadas (sin QR nuevo) y, si vuelve, se reenvía una vez.
                if ($response->status() === 409) {
                    $resumed = $this->resumeSession($account);
                    if ($resumed['status'] === 'connected') {
                        $response = $this->postSend($conversation, $sessionId, $text);
                    }
                }

                if ($response->successful() && $response->json('success') === true && $response->json('id')) {
                    $externalId = (string) $response->json('id');
                } else {
                    $this->lastError = [
                        'message' => $response->status() === 409
                            ? $this->notConnectedMessage($account->fresh() ?? $account)
                            : (string) ($response->json('error') ?: 'El servicio de WhatsApp QR rechazó el envío (HTTP ' . $response->status() . ').'),
                        'code'    => $response->status() === 409 ? 'not_connected' : ($response->json('code') ?? $response->status()),
                    ];
                    Log::warning('WhatsappBaileysService: envío fallido', [
                        'conversation_id' => $conversation->id,
                        'session_id'      => $sessionId,
                        'status'          => $response->status(),
                        'body'            => $response->json() ?? $response->body(),
                    ]);
                }
            } catch (\Throwable $e) {
                $this->lastError = ['message' => 'El servicio de WhatsApp QR no está corriendo.', 'code' => 'unreachable'];
                Log::warning('WhatsappBaileysService: excepción al enviar', [
                    'conversation_id' => $conversation->id,
                    'session_id'      => $sessionId,
                    'error'           => $e->getMessage(),
                ]);
            }
        }

        // El eco "from_me" del webhook pudo llegar antes que esta respuesta: no duplicar.
        if ($externalId && ($echo = $conversation->messages()->where('external_message_id', $externalId)->first())) {
            $conversation->update(['last_message_at' => now()]);

            return $echo;
        }

        $message = $conversation->messages()->create([
            'sender_type'          => WhatsappMessage::SENDER_AGENT,
            'external_message_id'  => $externalId,
            'sent_at'              => now(),
            'message_type'         => 'text',
            'content'              => $text,
            'is_template'          => false,
        ]);

        $conversation->update(['last_message_at' => now()]);

        return $message;
    }

    /** Tope de archivo que se puede mandar por WhatsApp QR (el servicio Node acepta hasta 16 MB). */
    public const MAX_SEND_MEDIA_BYTES = 16 * 1024 * 1024;

    /**
     * Envía un archivo (imagen, video, audio o documento) con pie de texto opcional. Guarda una copia
     * en UploadPath (whatsapp-media/) para que se vea en el chat; si el envío falla, la borra y deja
     * $lastError (el mensaje se crea sin external_message_id, igual que sendTextMessage).
     */
    public function sendMediaMessage(WhatsappConversation $conversation, \Illuminate\Http\UploadedFile $file, ?string $caption = null): WhatsappMessage
    {
        $this->lastError = null;
        $account = $conversation->account;
        $sessionId = $account?->session_id;
        $caption = trim((string) $caption) ?: null;
        $mime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream'));
        $original = mb_substr(preg_replace('#[\\\\/\x00-\x1f]+#u', '_', (string) ($file->getClientOriginalName() ?: 'archivo')), 0, 200);
        $kind = match (true) {
            in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            default => 'document',
        };

        $mediaUrl = null;
        $stored = null;
        $externalId = null;

        if (! $sessionId) {
            $this->lastError = ['message' => 'La cuenta de WhatsApp QR no tiene una sesión vinculada.', 'code' => 'no_session'];
        } elseif ($file->getSize() > self::MAX_SEND_MEDIA_BYTES) {
            $this->lastError = ['message' => 'El archivo pasa de 16 MB.', 'code' => 'too_large'];
        } else {
            [$stored, $mediaUrl] = $this->storeOutgoingMedia($account, $file, $original);
            $payload = [
                'to'       => $this->recipientFor($conversation),
                'data'     => base64_encode((string) file_get_contents($file->getRealPath())),
                'mimetype' => $mime,
                'filename' => $original,
                'caption'  => $caption,
            ];

            try {
                $send = fn () => $this->client(120)->post($this->baseUrl() . "/sessions/{$sessionId}/send-media", $payload);
                $response = $send();
                if ($response->status() === 409 && $this->resumeSession($account)['status'] === 'connected') {
                    $response = $send();
                }

                if ($response->successful() && $response->json('success') === true && $response->json('id')) {
                    $externalId = (string) $response->json('id');
                } else {
                    $this->lastError = [
                        'message' => $response->status() === 409
                            ? $this->notConnectedMessage($account->fresh() ?? $account)
                            : ($response->status() === 404
                                ? 'el servicio de WhatsApp QR todavía no sabe enviar archivos: reinicia/actualiza la app de Node en Hostinger.'
                                : (string) ($response->json('error') ?: 'El servicio de WhatsApp QR rechazó el archivo (HTTP ' . $response->status() . ').')),
                        'code'    => $response->status() === 409 ? 'not_connected' : ($response->json('code') ?? $response->status()),
                    ];
                    Log::warning('WhatsappBaileysService: envío de archivo fallido', [
                        'conversation_id' => $conversation->id,
                        'status'          => $response->status(),
                        'body'            => $response->json() ?? mb_substr($response->body(), 0, 300),
                    ]);
                }
            } catch (\Throwable $e) {
                $this->lastError = ['message' => 'El servicio de WhatsApp QR no está corriendo.', 'code' => 'unreachable'];
                Log::warning('WhatsappBaileysService: excepción al enviar archivo', ['conversation_id' => $conversation->id, 'error' => $e->getMessage()]);
            }
        }

        if (! $externalId && $stored) {
            @unlink($stored);
            $mediaUrl = null;
        }

        $message = $conversation->messages()->create([
            'sender_type'         => WhatsappMessage::SENDER_AGENT,
            'external_message_id' => $externalId,
            'sent_at'             => now(),
            'message_type'        => $kind,
            'content'             => $caption ?? ($kind === 'document' ? $original : null),
            'media_url'           => $mediaUrl,
            'is_template'         => false,
        ]);
        $conversation->update(['last_message_at' => now()]);

        return $message;
    }

    /** @return array{0: ?string, 1: ?string} [ruta absoluta, URL para el chat] */
    private function storeOutgoingMedia(WhatsappAccount $account, \Illuminate\Http\UploadedFile $file, string $original): array
    {
        try {
            $ext = strtolower($file->guessExtension() ?: pathinfo($original, PATHINFO_EXTENSION) ?: 'bin');
            $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
            $dir = \App\Http\Controllers\Backend\WhatsappMediaController::DIR;
            $sub = $account->id . '/' . now()->format('Y/m') . '/' . Str::random(40) . '.' . $ext;
            $full = \App\Support\UploadPath::full($dir . '/' . $sub);
            if (! is_dir(dirname($full)) && ! @mkdir(dirname($full), 0775, true) && ! is_dir(dirname($full))) {
                return [null, null];
            }
            $root = \App\Support\UploadPath::full($dir);
            if (! is_file($root . '/.htaccess')) {
                @file_put_contents($root . '/.htaccess', "# Archivos de WhatsApp: privados (se ven solo desde el panel)\nRequire all denied\nDeny from all\n");
            }
            if (! @copy($file->getRealPath(), $full)) {
                return [null, null];
            }

            return [$full, \App\Http\Controllers\Backend\WhatsappMediaController::urlFor($sub)];
        } catch (\Throwable $e) {
            report($e);

            return [null, null];
        }
    }

    private function postSend(WhatsappConversation $conversation, string $sessionId, string $text)
    {
        // 45 s: el servicio Node confirma el número con WhatsApp (hasta 2 × 8 s) y espera el envío hasta 30 s.
        // Con menos, Laravel daría por fallido un mensaje que sí salió.
        return $this->client(45)
            ->post($this->baseUrl() . "/sessions/{$sessionId}/send", [
                'to'   => $this->recipientFor($conversation),
                'text' => $text,
            ]);
    }

    /**
     * Retoma una sesión que el servicio Node perdió (reinicio del hosting o reintentos
     * agotados) usando las credenciales guardadas: NO descarta la vinculación ni pide QR
     * nuevo a propósito. Si el servicio dice que ya no hay credenciales
     * (has_credentials=false) no hace nada: ahí solo sirve escanear el QR otra vez.
     *
     * @return array{status:string, qr:?string, reachable:bool}
     */
    public function resumeSession(WhatsappAccount $account): array
    {
        if (empty($account->session_id) || $account->session_status === 'logged_out') {
            return ['status' => (string) ($account->session_status ?: 'disconnected'), 'qr' => null, 'reachable' => true];
        }

        $current = $this->sessionStatus($account);
        if (! $current['reachable'] || in_array($current['status'], ['connected', 'qr_pending'], true)
            || ($current['has_credentials'] ?? null) === false) {
            return $current;
        }

        return $this->startSession($account);
    }

    /**
     * Antes de enviar: si la cuenta QR quedó 'disconnected' (el servicio se reinició o agotó
     * los reintentos) se intenta retomar la sesión. Devuelve si la cuenta puede enviar ya.
     */
    public function ensureReady(WhatsappAccount $account): bool
    {
        if ($account->canSend() || ! $account->isQr() || ! $account->is_active
            || $account->session_status !== 'disconnected' || empty($account->session_id)) {
            return $account->canSend();
        }

        $this->resumeSession($account);
        $account->refresh();

        return $account->canSend();
    }

    /** Mensaje claro para el usuario cuando la sesión no está abierta en el servicio Node. */
    private function notConnectedMessage(WhatsappAccount $account): string
    {
        return match ($account->session_status) {
            'qr_pending', 'logged_out' => 'el número se desvinculó de WhatsApp. Ve a Integraciones > WhatsApp QR y escanea el código QR otra vez.',
            default => 'la sesión de WhatsApp se cayó y no se pudo recuperar sola. Ve a Integraciones > WhatsApp QR y presiona «Reconectar» (si aparece un código QR, escanéalo desde el teléfono).',
        };
    }

    /**
     * Las cuentas QR no tienen plantillas aprobadas: se niega (no manda nada) y deja el
     * motivo en $lastError. El mensaje se registra sin external_message_id, igual que
     * un envío fallido de Meta, para que el que llama lo borre o lo muestre como fallido.
     */
    public function sendTemplateMessage(WhatsappConversation $conversation, string $templateName, array $params = [], string $languageCode = 'es_MX'): WhatsappMessage
    {
        $this->lastError = ['message' => 'Las cuentas QR no usan plantillas', 'code' => 'templates_not_supported'];

        return $conversation->messages()->create([
            'sender_type'          => WhatsappMessage::SENDER_AGENT,
            'external_message_id'  => null,
            'sent_at'              => now(),
            'message_type'         => 'template',
            'content'              => $templateName . (empty($params) ? '' : (' | ' . implode(', ', $params))),
            'is_template'          => true,
            'template_name'        => $templateName,
        ]);
    }

    public function approvedTemplates(WhatsappAccount $account): array
    {
        return [];
    }

    /** WhatsApp Web no tiene la ventana de 24 h de Meta: siempre se puede enviar texto libre. */
    public function isWithin24hWindow(WhatsappConversation $conversation): bool
    {
        return true;
    }

    /**
     * Inicia (o retoma) la sesión de Baileys para esta cuenta. Si la cuenta todavía no
     * tiene session_id, se genera uno y se persiste antes de llamar al microservicio.
     *
     * @return array{status:string, qr:?string, reachable:bool}
     */
    public function startSession(WhatsappAccount $account, bool $fresh = false): array
    {
        if (empty($account->session_id)) {
            $account->session_id = (string) Str::random(32);
            $account->save();
        }

        // /start espera hasta ~8 s a que salga el QR: timeout más largo que el normal.
        // $fresh: descarta las credenciales guardadas (ya no reconectan) y pide un QR nuevo.
        return $this->callSessionEndpoint($account, 'post', "/sessions/{$account->session_id}/start", 15, $fresh ? ['fresh' => true] : []);
    }

    /** @return array{status:string, qr:?string, reachable:bool} */
    public function sessionStatus(WhatsappAccount $account): array
    {
        if (empty($account->session_id)) {
            return self::DEFAULT_STATE + ['reachable' => true];
        }

        return $this->callSessionEndpoint($account, 'get', "/sessions/{$account->session_id}/status");
    }

    /**
     * Cierra la sesión en WhatsApp (desvincula el dispositivo) y la borra del
     * microservicio. La cuenta queda 'logged_out' aunque el microservicio no
     * responda: para volver a usarla hay que escanear un QR nuevo.
     */
    public function logout(WhatsappAccount $account): bool
    {
        $ok = true;

        if (! empty($account->session_id)) {
            try {
                $response = $this->client()->post($this->baseUrl() . "/sessions/{$account->session_id}/logout");
                $ok = $response->successful();
                if (! $ok) {
                    Log::warning('WhatsappBaileysService: logout no exitoso', [
                        'account_id' => $account->id,
                        'status'     => $response->status(),
                        'body'       => $response->json() ?? $response->body(),
                    ]);
                }
            } catch (\Throwable $e) {
                $ok = false;
                Log::warning('WhatsappBaileysService: excepción al cerrar sesión', [
                    'account_id' => $account->id,
                    'error'      => $e->getMessage(),
                ]);
            }
        }

        $account->update(['session_status' => 'logged_out']);

        return $ok;
    }

    public const SECRET_MISMATCH_MESSAGE = 'El servicio de WhatsApp QR está corriendo, pero el secreto no coincide: '
        . 'WHATSAPP_QR_SHARED_SECRET de Laravel debe ser igual al del servicio Node.';

    /**
     * ¿Está corriendo el microservicio y acepta nuestro secreto? /health se llama con el
     * token (Bearer) y responde {ok, sessions, auth}; 401 o auth:false = el secreto no
     * coincide. Otra respuesta HTTP cuenta como "corriendo" (versiones sin /health); solo
     * un error de conexión o timeout cuenta como caído.
     *
     * @return array{ok:bool, message:?string}
     */
    public function health(): array
    {
        if ($this->baseUrl() === '') {
            return ['ok' => false, 'message' => 'Falta configurar WHATSAPP_QR_SERVICE_URL.'];
        }

        try {
            $response = $this->client(3)->get($this->baseUrl() . '/health');

            if ($response->status() === 401 || $response->json('auth') === false) {
                return ['ok' => false, 'message' => self::SECRET_MISMATCH_MESSAGE];
            }

            return ['ok' => true, 'message' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'El servicio de WhatsApp QR no está corriendo.'];
        }
    }

    private function callSessionEndpoint(WhatsappAccount $account, string $method, string $path, int $timeout = 8, array $body = []): array
    {
        try {
            $response = $method === 'post'
                ? $this->client($timeout)->post($this->baseUrl() . $path, $body)
                : $this->client($timeout)->get($this->baseUrl() . $path);
        } catch (\Throwable $e) {
            Log::warning('WhatsappBaileysService: excepción al llamar al microservicio', [
                'account_id' => $account->id,
                'path'       => $path,
                'error'      => $e->getMessage(),
            ]);

            return self::DEFAULT_STATE + ['reachable' => false];
        }

        if (! $response->successful()) {
            Log::warning('WhatsappBaileysService: respuesta no exitosa del microservicio', [
                'account_id' => $account->id,
                'path'       => $path,
                'status'     => $response->status(),
                'body'       => $response->json() ?? $response->body(),
            ]);

            return self::DEFAULT_STATE + ['reachable' => true];
        }

        $status = (string) ($response->json('status') ?: self::DEFAULT_STATE['status']);
        $result = [
            'status'    => $status,
            'qr'        => $status === 'qr_pending' ? $this->qrDataUrl($response->json('qr')) : null,
            'reachable' => true,
            'has_credentials' => is_bool($response->json('has_credentials')) ? $response->json('has_credentials') : null,
        ];

        // Solo se persiste lo que el microservicio confirmó; un fallo transitorio no pisa el último estado.
        $updates = ['session_status' => $status];
        if ($phone = $this->digitsOnly($response->json('phone'))) {
            $updates['phone_number'] = mb_substr($phone, 0, 30);
        }
        if (filled($response->json('name')) && is_string($response->json('name')) && blank($account->name)) {
            $updates['name'] = mb_substr($response->json('name'), 0, 100);
        }
        $account->update($updates);

        return $result;
    }

    /** El microservicio manda el PNG del QR en base64 (con o sin el prefijo data:). */
    private function qrDataUrl($qr): ?string
    {
        if (! is_string($qr) || $qr === '') {
            return null;
        }

        return str_starts_with($qr, 'data:') ? $qr : 'data:image/png;base64,' . $qr;
    }

    /**
     * Destino del envío: el teléfono solo con dígitos; o el JID "@lid" guardado cuando
     * WhatsApp no dio el número (contact_phone son los mismos dígitos del LID) o no hay
     * teléfono. El microservicio acepta dígitos, "...@s.whatsapp.net" o "...@lid".
     */
    public function recipientFor(WhatsappConversation $conversation): string
    {
        $phone = $this->digitsOnly($conversation->contact_phone);
        $jid = (string) ($conversation->contact_jid ?? '');

        if ($jid !== '' && str_ends_with($jid, '@lid')
            && ($phone === '' || $phone === $this->digitsOnly(Str::before($jid, '@')))) {
            return $jid;
        }

        return $phone;
    }

    private function digitsOnly($phone): string
    {
        return is_scalar($phone) ? (preg_replace('/\D+/', '', (string) $phone) ?? '') : '';
    }
}
