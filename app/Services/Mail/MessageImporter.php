<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\DateHeader;
use ZBateson\MailMimeParser\Header\IdHeader;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\Message;

/**
 * Convierte un correo MIME completo en EmailMessage + adjuntos + hilo.
 *
 * Analizador: zbateson/mail-mime-parser (RFC 822/2045/2231 completo, maneja
 * cabeceras mal formadas, charsets antiguos —ISO-8859-1, Windows-1252—,
 * nombres de adjunto codificados y reportes DSN). Webklex solo se usa como
 * transporte IMAP.
 *
 * Idempotencia (una fila por copia IMAP):
 *  1) mismo (folder_id, uid) → solo se actualizan los flags;
 *  2) mismo Message-ID en la cuenta:
 *     - en la misma carpeta, o sin carpeta/uid (p. ej. enviado desde el sistema
 *       antes del APPEND) → se completa esa fila con folder/uid;
 *     - en otra carpeta pero ya desaparecido de ella (is_deleted) → se considera
 *       MOVIDO: se actualiza folder/uid (no se duplica);
 *     - en otra carpeta y aún vivo (p. ej. correo enviado a uno mismo, que está
 *       en Enviados y en Entrada) → se guarda como otra copia (cada copia tiene
 *       sus propios flags y UID para mover/borrar en IMAP). Comparten hilo; la
 *       vista puede deduplicar por message_id_hash.
 *
 * Después: rebote → hilo → contacto (cliente/proveedor/lead) → reglas → lead
 * (modo sistema) → agregados del hilo.
 */
class MessageImporter
{
    /** Resultado de la última importación: created | updated | moved | existing. */
    public ?string $lastAction = null;

    /** Resultado de reglas de la última importación (mark_read / star para reflejar en IMAP). */
    public array $lastRules = [];

    /** Cuerpos mayores se recortan (evita filas gigantes; el adjunto/HTML original sigue en el servidor). */
    private const MAX_BODY = 2_000_000;

    private const SKIP_PART_TYPES = ['message/delivery-status', 'message/global-delivery-status', 'text/rfc822-headers', 'message/global-headers', 'application/pgp-signature', 'application/pkcs7-signature', 'application/x-pkcs7-signature'];

    public function __construct(
        private AttachmentStore $attachments,
        private ThreadResolver $threads,
        private BounceDetector $bounces,
        private ContactMatcher $contacts,
        private MailRuleEngine $rules,
        private LeadIntakeBridge $intake,
    ) {
    }

    public function importRaw(EmailAccount $account, ?EmailFolder $folder, string $rawMime, ?int $uid = null, array $flags = []): EmailMessage
    {
        $this->lastAction = null;
        $this->lastRules = [];
        $flags = self::normalizeFlags($flags);
        $role = $folder?->role;

        // 1) Misma copia IMAP: solo flags.
        if ($folder && $uid !== null) {
            $existing = EmailMessage::where('folder_id', $folder->id)->where('uid', $uid)->first();
            if ($existing) {
                $this->applyFlags($existing, $flags, $role);
                $existing->is_deleted = in_array('\\deleted', $flags, true);
                $this->saveAndRefresh($existing);
                $this->lastAction = 'updated';

                return $existing;
            }
        }

        $parsed = Message::from($rawMime, true);
        $messageId = $this->messageId($parsed, $rawMime);
        $hash = EmailMessage::hashMessageId($messageId);

        // 2) Mismo Message-ID dentro de la cuenta.
        $same = EmailMessage::where('account_id', $account->id)->where('message_id_hash', $hash)->orderBy('id')->get();
        if ($same->isNotEmpty()) {
            $claim = $folder
                ? ($same->first(fn ($m) => (int) $m->folder_id === (int) $folder->id && ($m->uid === null || $uid === null))
                    ?? $same->first(fn ($m) => $m->folder_id === null)
                    ?? $same->first(fn ($m) => $m->is_deleted && (int) $m->folder_id !== (int) $folder->id))
                : $same->first();

            if ($claim) {
                $moved = $folder && $claim->folder_id !== null && (int) $claim->folder_id !== (int) $folder->id;
                if ($folder) {
                    $claim->folder_id = $folder->id;
                    $claim->uid = $uid;
                    $claim->is_deleted = in_array('\\deleted', $flags, true);
                    if ($flags || $uid !== null) {
                        $this->applyFlags($claim, $flags, $role);
                    }
                }
                $this->saveAndRefresh($claim);
                $this->lastAction = $folder ? ($moved ? 'moved' : 'updated') : 'existing';

                return $claim;
            }
        }

        // 3) Correo nuevo.
        $from = $this->addresses($parsed, 'From');
        $fromEmail = $from[0]['email'] ?? null;
        $direction = in_array($role, ['sent', 'drafts'], true) || ($fromEmail && $fromEmail === mb_strtolower($account->email)) ? 'out' : 'in';

        $html = $this->limit($this->utf8($parsed->getHtmlContent()));
        $text = $this->limit($this->utf8($parsed->getTextContent()));
        if ($text === null && $html !== null) {
            $text = self::htmlToText($html);
        }

        $message = new EmailMessage([
            'account_id'  => $account->id,
            'folder_id'   => $folder?->id,
            'uid'         => $uid,
            'in_reply_to' => $this->firstId($parsed, 'In-Reply-To'),
            'references'  => $this->ids($parsed, 'References') ? mb_substr(implode(' ', $this->ids($parsed, 'References')), 0, 60000) : null,
            'from_email'  => $fromEmail ? mb_substr($fromEmail, 0, 190) : null,
            'from_name'   => isset($from[0]['name']) ? mb_substr($from[0]['name'], 0, 190) : null,
            'to'          => $this->addresses($parsed, 'To') ?: null,
            'cc'          => $this->addresses($parsed, 'Cc') ?: null,
            'bcc'         => $this->addresses($parsed, 'Bcc') ?: null,
            'reply_to'    => $this->addresses($parsed, 'Reply-To') ?: null,
            'subject'     => ($s = $this->utf8($parsed->getSubject())) !== null ? mb_substr(trim($s), 0, 500) : null,
            'text_body'   => $text,
            'html_body'   => $html,
            'snippet'     => self::snippet($text ?? ''),
            'sent_at'     => $this->date($parsed),
            'direction'   => $direction,
            'size'        => strlen($rawMime),
            'is_bounce'   => false,
            'has_attachments' => false,
        ]);
        if ($message->in_reply_to !== null) {
            $message->in_reply_to = mb_substr($message->in_reply_to, 0, 500);
        }
        $message->setMessageIdValue($messageId);
        $message->is_deleted = in_array('\\deleted', $flags, true);
        $this->applyFlags($message, $flags, $role);
        $message->setRelation('account', $account);
        $message->setRelation('folder', $folder);

        DB::transaction(function () use ($message, $parsed, $html) {
            $message->save();
            $this->storeAttachments($message, $parsed, (string) $html);
        });

        // Rebote antes del hilo: si encuentra el original, el rebote entra a su conversación.
        try {
            $this->bounces->inspect($message, $rawMime);
        } catch (Throwable $e) {
            Log::warning('Correo: error al analizar rebote', ['message' => $message->id, 'error' => $e->getMessage()]);
        }

        $thread = $this->threads->resolve($message);
        $this->linkContacts($message, $thread, $account);

        $this->lastRules = $this->rules->apply($message, $thread);

        try {
            $this->intake->handle($message, $thread, [
                'auto_submitted' => $parsed->getHeaderValue('Auto-Submitted'),
                'precedence'     => $parsed->getHeaderValue('Precedence'),
                'x_autoreply'    => $parsed->getHeader('X-Autoreply') !== null || $parsed->getHeader('X-Autorespond') !== null,
                'ignore_intake'  => ! empty($this->lastRules['ignore_intake']),
            ]);
        } catch (Throwable $e) {
            Log::warning('Correo: error en recepción de lead', ['message' => $message->id, 'error' => $e->getMessage()]);
        }

        $thread->refreshAggregates();
        $this->lastAction = 'created';

        return $message;
    }

    /** Flags IMAP en minúsculas con "\" (\seen, \flagged…). */
    public static function normalizeFlags(array $flags): array
    {
        $out = [];
        foreach ($flags as $k => $f) {
            // Webklex FlagCollection usa claves => valor; aceptamos ambos formatos.
            $v = is_string($f) ? $f : (is_string($k) ? $k : '');
            $v = strtolower(trim($v));
            if ($v === '') {
                continue;
            }
            $out[] = str_starts_with($v, '\\') || str_starts_with($v, '$') ? $v : '\\' . $v;
        }

        return array_values(array_unique($out));
    }

    /** Aplica \Seen \Flagged \Answered \Draft al modelo (no guarda). */
    public function applyFlags(EmailMessage $m, array $flags, ?string $role): void
    {
        $flags = self::normalizeFlags($flags);
        $m->is_read = $m->direction === 'out' || in_array('\\seen', $flags, true);
        $m->is_starred = in_array('\\flagged', $flags, true);
        $m->is_answered = in_array('\\answered', $flags, true);
        $m->is_draft = $role === 'drafts' || in_array('\\draft', $flags, true);
    }

    /** HTML → texto legible (para snippet, búsqueda y leads). */
    public static function htmlToText(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $html = preg_replace('#<(head|style|script|title)[^>]*>.*?</\1>#is', ' ', $html);
        $html = preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = preg_replace('#</(p|div|tr|li|h[1-6]|table|blockquote)>#i', "\n", $html);
        $html = preg_replace('#<li[^>]*>#i', '- ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/ *\n */", "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    /** Primeros 300 caracteres del texto, sin citas (">") y en una línea. */
    public static function snippet(string $text): string
    {
        $lines = array_filter(preg_split('/\r?\n/', $text), fn ($l) => ! str_starts_with(ltrim($l), '>'));
        $s = trim(preg_replace('/\s+/u', ' ', implode(' ', $lines)));

        return mb_substr($s, 0, 300);
    }

    private function saveAndRefresh(EmailMessage $m): void
    {
        $dirty = $m->isDirty(['is_read', 'is_starred', 'is_deleted', 'folder_id', 'is_draft']);
        $m->save();
        if ($dirty && $m->thread_id) {
            EmailThread::find($m->thread_id)?->refreshAggregates();
        }
    }

    private function storeAttachments(EmailMessage $message, IMessage $parsed, string $html): void
    {
        $hasAttachments = false;
        $htmlLower = strtolower($html);

        foreach ($parsed->getAllAttachmentParts() as $i => $part) {
            $ct = strtolower($part->getContentType('application/octet-stream'));
            if (in_array($ct, self::SKIP_PART_TYPES, true)) {
                continue;
            }
            $cid = $part->getContentId();
            $cid = $cid !== null ? trim($cid, " <>") : null;
            $isInline = $cid && str_contains($htmlLower, 'cid:' . strtolower($cid));

            $filename = $this->utf8($part->getFilename());
            if (! $filename) {
                $filename = match (true) {
                    $ct === 'message/rfc822' => 'mensaje-' . ($i + 1) . '.eml',
                    $ct === 'text/calendar'  => 'invitacion.ics',
                    str_starts_with($ct, 'image/') => 'imagen-' . ($i + 1) . '.' . (explode('/', $ct)[1] ?: 'img'),
                    $ct === 'text/plain'     => 'adjunto-' . ($i + 1) . '.txt',
                    $ct === 'text/html'      => 'adjunto-' . ($i + 1) . '.html',
                    default                  => 'adjunto-' . ($i + 1) . '.bin',
                };
            }

            $contents = (string) ($part->getBinaryContentStream()?->getContents() ?? '');
            $path = null;
            try {
                $path = $this->attachments->put($contents, $filename, $message->id);
            } catch (RuntimeException $e) {
                // Demasiado grande o error de disco: se registra la fila sin archivo para que el usuario lo sepa.
                Log::warning('Correo: adjunto no guardado', ['message' => $message->id, 'file' => $filename, 'error' => $e->getMessage()]);
            }

            EmailAttachment::create([
                'message_id' => $message->id,
                'filename'   => mb_substr($filename, 0, 255),
                'mime'       => mb_substr($ct, 0, 120),
                'size'       => strlen($contents),
                'content_id' => $cid ? mb_substr($cid, 0, 255) : null,
                'is_inline'  => (bool) $isInline,
                'path'       => $path,
            ]);
            $hasAttachments = $hasAttachments || ! $isInline;
        }

        if ($hasAttachments) {
            $message->has_attachments = true;
            $message->save();
        }
    }

    /** Liga el hilo a cliente/proveedor/lead/categoría si aún no lo está. */
    private function linkContacts(EmailMessage $m, EmailThread $thread, EmailAccount $account): void
    {
        if ($m->is_bounce) {
            $thread->category ??= 'notificacion';
            $thread->isDirty() && $thread->save();

            return;
        }

        $own = mb_strtolower($account->email);
        $candidates = $m->direction === 'in'
            ? [$m->from_email]
            : array_map(fn ($r) => $r['email'] ?? null, array_merge((array) $m->to, (array) $m->cc));

        foreach (array_filter($candidates) as $email) {
            if (mb_strtolower($email) === $own) {
                continue;
            }
            $match = $this->contacts->match($email);
            if (! $thread->customer_id && $match['customer_id']) {
                $thread->customer_id = $match['customer_id'];
            }
            if (! $thread->supplier_id && $match['supplier_id']) {
                $thread->supplier_id = $match['supplier_id'];
            }
            if (! $thread->lead_id && $match['lead_id']) {
                $thread->lead_id = $match['lead_id'];
            }
            if (! $thread->category && $match['category']) {
                $thread->category = $match['category'];
            }
            if ($match['customer_id'] || $match['supplier_id'] || $match['lead_id']) {
                break;
            }
        }

        if ($thread->isDirty()) {
            $thread->save();
        }
    }

    private function messageId(IMessage $parsed, string $raw): string
    {
        $id = EmailMessage::cleanMessageId($parsed->getMessageId() ?: $parsed->getHeaderValue('Message-ID'));
        if ($id) {
            return mb_substr($id, 0, 500);
        }

        // Sin Message-ID: uno determinista a partir de las cabeceras (para no duplicar en cada sincronización).
        $seed = implode('|', [
            $parsed->getHeaderValue('Date'), $parsed->getHeaderValue('From'), $parsed->getHeaderValue('To'),
            $parsed->getHeaderValue('Subject'), strlen($raw), md5(substr($raw, 0, 4096)),
        ]);

        return 'sin-id-' . sha1($seed) . '@local';
    }

    /** @return array<int, array{email:string, name:?string}> */
    private function addresses(IMessage $parsed, string $header): array
    {
        $h = $parsed->getHeader($header);
        if (! $h instanceof AddressHeader) {
            return [];
        }
        $out = [];
        foreach ($h->getAddresses() as $a) {
            $email = mb_strtolower(trim((string) $a->getEmail()));
            if ($email === '' || ! str_contains($email, '@')) {
                continue;
            }
            $name = trim((string) $this->utf8($a->getName()), " \"'");
            $out[$email] ??= ['email' => mb_substr($email, 0, 190), 'name' => $name !== '' && mb_strtolower($name) !== $email ? $name : null];
        }

        return array_values($out);
    }

    private function ids(IMessage $parsed, string $header): array
    {
        $h = $parsed->getHeader($header);
        if (! $h) {
            return [];
        }
        $ids = $h instanceof IdHeader ? $h->getIds() : [];
        if (! $ids) {
            preg_match_all('/<([^<>\s]+)>/', $h->getRawValue(), $m);
            $ids = $m[1];
        }

        return array_values(array_unique(array_filter(array_map([EmailMessage::class, 'cleanMessageId'], $ids))));
    }

    private function firstId(IMessage $parsed, string $header): ?string
    {
        $ids = $this->ids($parsed, $header);

        return $ids ? end($ids) : null;
    }

    private function date(IMessage $parsed): Carbon
    {
        $dt = null;
        $h = $parsed->getHeader('Date');
        if ($h instanceof DateHeader) {
            $dt = $h->getDateTime();
        }
        if (! $dt instanceof DateTimeInterface) {
            // Respaldo: fecha del primer Received.
            $received = $parsed->getHeaderValue('Received');
            if ($received && preg_match('/;\s*(.+)$/s', $received, $m)) {
                try {
                    $dt = Carbon::parse(trim($m[1]));
                } catch (Throwable) {
                    $dt = null;
                }
            }
        }
        $date = $dt ? Carbon::instance($dt)->setTimezone(config('app.timezone')) : now();

        // Fechas del futuro (relojes mal puestos / spam) no deben quedar arriba de todo.
        return $date->gt(now()->addDay()) ? now() : $date;
    }

    private function utf8(?string $s): ?string
    {
        if ($s === null || $s === '') {
            return $s === '' ? null : $s;
        }
        if (! mb_check_encoding($s, 'UTF-8')) {
            $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        }

        return str_replace("\0", '', $s);
    }

    private function limit(?string $s): ?string
    {
        if ($s === null || trim($s) === '') {
            return null;
        }

        return strlen($s) > self::MAX_BODY ? mb_strcut($s, 0, self::MAX_BODY, 'UTF-8') : $s;
    }
}
