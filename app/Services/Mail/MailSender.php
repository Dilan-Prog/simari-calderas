<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Envío de correos desde «Gestión de correos» con el SMTP del buzón.
 *
 * Flujo: valida → arma el MIME → guarda el correo (send_status=queued) y sus adjuntos →
 * SMTP → sent / failed → copia en Enviados (IMAP APPEND con \Seen) → \Answered en el
 * original → borra el borrador. Lo posterior al SMTP nunca hace fallar el envío.
 *
 * $data (ver docs/correo/CONTRATO.md):
 *   to/cc/bcc: [{email,name}] | string[] | "a@x.com, b@y.com"; subject; html; text?;
 *   in_reply_to_message_id?; forward_of_message_id?; attachments: UploadedFile[];
 *   keep_attachment_ids?: int[]; draft_id?; thread_id?; quote_ids?: int[]; include_quote?: bool (true).
 */
class MailSender
{
    public const MAX_ATTACHMENTS_BYTES = 25 * 1024 * 1024;

    public const MAX_RECIPIENTS = 100;

    public function __construct(
        private MimeBuilder $mime,
        private SmtpTransportFactory $transports,
        private ImapActions $actions,
        private MailDraftService $drafts,
    ) {
    }

    /**
     * @throws MailSendException con mensaje en español (validación o fallo SMTP; en este último
     *                           caso el correo queda guardado con send_status=failed)
     */
    public function send(EmailAccount $account, array $data, User $user): EmailMessage
    {
        if ($account->is_active === false) {
            throw new MailSendException('El buzón «' . $account->email . '» está desactivado.');
        }

        // 1) Destinatarios.
        foreach (['to', 'cc', 'bcc'] as $field) {
            $data[$field] = self::validateRecipients($data[$field] ?? []);
        }
        $total = count($data['to']) + count($data['cc']) + count($data['bcc']);
        if ($total === 0) {
            throw new MailSendException('Agrega al menos un destinatario.');
        }
        if ($total > self::MAX_RECIPIENTS) {
            throw new MailSendException('Máximo ' . self::MAX_RECIPIENTS . ' destinatarios por correo.');
        }
        if (trim(strip_tags((string) ($data['html'] ?? ''))) === '' && trim((string) ($data['text'] ?? '')) === ''
            && trim((string) ($data['subject'] ?? '')) === '' && empty($data['attachments']) && empty($data['keep_attachment_ids'])) {
            throw new MailSendException('El correo está vacío: escribe un asunto o un mensaje.');
        }

        // 2) Tamaño de adjuntos (antes de leerlos a memoria) y MIME.
        $this->checkSize($this->estimatedSize($account, $data));
        $draft = $this->draftOf($account, $data['draft_id'] ?? null);
        $built = $this->mime->build($account, $data);
        $this->checkSize($built['attachments_size']);

        // 3) Se guarda ANTES de enviar (queda registro aunque falle el SMTP).
        $message = DB::transaction(fn () => $this->store($account, $built, $data, $user, $draft));

        // 4) SMTP.
        try {
            $this->transports->for($account)->send($built['email']);
        } catch (\Throwable $e) {
            report($e);
            $reason = self::friendlySmtpError($e);
            $message->forceFill(['send_status' => 'failed', 'send_error' => Str::limit($reason, 1000)])->save();

            throw new MailSendException('No se pudo enviar el correo: ' . $reason, 0, $e);
        }
        $message->forceFill(['send_status' => 'sent', 'send_error' => null, 'sent_at' => $built['date']])->save();

        // 5) Lo demás es "mejor esfuerzo": nunca revierte un envío exitoso.
        $this->afterSend($message, $built, $draft);

        return $message->fresh(['attachments', 'thread', 'folder']);
    }

    // ── Validación ──────────────────────────────────────────────────────

    /**
     * Normaliza y valida destinatarios.
     *
     * @return array<int,array{email:string,name:?string}>
     *
     * @throws MailSendException en el primer correo inválido
     */
    public static function validateRecipients(mixed $list): array
    {
        $out = [];
        foreach (MimeBuilder::normalizeRecipients($list) as $r) {
            if ($error = self::addressError($r['email'])) {
                throw new MailSendException($error);
            }
            $r['email'] = self::asciiDomain($r['email']);
            $out[] = $r;
        }

        return $out;
    }

    /** Mensaje en español si el correo no es válido para SMTP, o null si está bien. */
    public static function addressError(string $email): ?string
    {
        $email = trim($email);
        $at = strrpos($email, '@');
        if ($at === false || $at === 0 || $at === strlen($email) - 1) {
            return '«' . $email . '» no es un correo válido.';
        }
        $local = substr($email, 0, $at);
        $domain = substr($email, $at + 1);

        // Caso real: «facturación@…» rebotó. SMTP sin SMTPUTF8 no acepta acentos/ñ antes de la @.
        if (preg_match('/[^\x00-\x7F]/', $local)) {
            $suggestion = Str::ascii($local) . '@' . $domain;

            return 'La dirección «' . $email . '» tiene acentos, ñ u otros caracteres especiales antes de la @; '
                . 'los servidores de correo la rechazan y el mensaje rebota. Escríbela sin acentos (por ejemplo «'
                . $suggestion . '») o confirma con el destinatario cuál es la dirección correcta.';
        }

        if (! filter_var($local . '@' . self::asciiDomainPart($domain), FILTER_VALIDATE_EMAIL)) {
            return '«' . $email . '» no es un correo válido.';
        }

        return null;
    }

    private static function asciiDomain(string $email): string
    {
        $at = strrpos($email, '@');

        return substr($email, 0, $at) . '@' . self::asciiDomainPart(substr($email, $at + 1));
    }

    /** Dominios con acentos (IDN) → punycode; el SMTP sí los acepta así. */
    private static function asciiDomainPart(string $domain): string
    {
        if (preg_match('/[^\x00-\x7F]/', $domain) && function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

            return $ascii ?: $domain;
        }

        return $domain;
    }

    private function checkSize(int $bytes): void
    {
        if ($bytes > self::MAX_ATTACHMENTS_BYTES) {
            throw new MailSendException('Los adjuntos suman ' . number_format($bytes / 1048576, 1) . ' MB; el máximo por correo es '
                . (self::MAX_ATTACHMENTS_BYTES / 1048576) . ' MB.');
        }
    }

    private function estimatedSize(EmailAccount $account, array $data): int
    {
        $bytes = 0;
        foreach ((array) ($data['attachments'] ?? []) as $file) {
            if ($file instanceof UploadedFile) {
                $bytes += (int) $file->getSize();
            }
        }
        $ids = array_filter(array_map('intval', (array) ($data['keep_attachment_ids'] ?? [])));
        if ($ids) {
            $bytes += (int) EmailAttachment::whereIn('id', $ids)
                ->whereHas('message', fn ($q) => $q->where('account_id', $account->id))
                ->sum('size');
        }

        return $bytes;
    }

    // ── Guardado ────────────────────────────────────────────────────────

    private function store(EmailAccount $account, array $built, array $data, User $user, ?EmailMessage $draft): EmailMessage
    {
        $sent = $account->folderByRole('sent');
        $original = $built['original'];

        $message = new EmailMessage([
            'account_id'      => $account->id,
            'folder_id'       => $sent?->id,
            'in_reply_to'     => $built['in_reply_to'],
            'references'      => $built['references'],
            'from_email'      => strtolower((string) $account->email),
            'from_name'       => $account->from_name ?: $account->name,
            'to'              => $built['to'],
            'cc'              => $built['cc'] ?: null,
            'bcc'             => $built['bcc'] ?: null,
            'reply_to'        => [['email' => strtolower((string) $account->email), 'name' => $account->from_name ?: $account->name]],
            'subject'         => $built['subject'],
            'text_body'       => $built['text'],
            'html_body'       => $built['html'],
            'snippet'         => self::snippet((string) ($data['html'] ?? ''), $built['text']),
            'sent_at'         => $built['date'],
            'direction'       => 'out',
            'is_read'         => true,
            'is_draft'        => false,
            'has_attachments' => collect($built['attachments'])->contains(fn ($a) => ! $a['inline']),
            'size'            => strlen($built['raw']),
            'send_status'     => 'queued',
            'sent_by_user_id' => $user->id,
        ]);
        $message->setMessageIdValue($built['message_id']);
        $message->save();

        // Conversación: la del original (respuesta), la del borrador, la indicada o la que resuelva CORE.
        $thread = null;
        if ($original && $built['mode'] === 'reply' && $original->thread_id) {
            $thread = EmailThread::find($original->thread_id);
        }
        if (! $thread && $draft?->thread_id) {
            $thread = EmailThread::find($draft->thread_id);
        }
        if (! $thread && ! empty($data['thread_id'])) {
            $thread = EmailThread::where('account_id', $account->id)->find((int) $data['thread_id']);
        }
        if (! $thread && $original && $original->thread_id) {
            $thread = EmailThread::find($original->thread_id); // reenvío: se queda junto al original
        }
        if (! $thread) {
            $thread = $this->resolveThread($message);
        }
        $message->forceFill(['thread_id' => $thread->id])->save();

        $this->storeAttachments($message, $built['attachments']);

        if ($sent) {
            $sent->forceFill(['total_count' => (int) $sent->total_count + 1])->save();
        }
        $thread->refreshAggregates();

        return $message;
    }

    /** Copia los adjuntos al almacenamiento privado del correo (AttachmentStore de CORE). */
    public static function storeAttachments(EmailMessage $message, array $attachments): void
    {
        $store = app(AttachmentStore::class);
        foreach ($attachments as $a) {
            $path = $store->put($a['data'], $a['name'], $message->id);
            EmailAttachment::create([
                'message_id' => $message->id,
                'filename'   => mb_substr($a['name'], 0, 255),
                'mime'       => mb_substr($a['mime'], 0, 120),
                'size'       => strlen($a['data']),
                'content_id' => $a['content_id'] ?? null,
                'is_inline'  => (bool) ($a['inline'] ?? false),
                'path'       => $path,
            ]);
        }
    }

    private function resolveThread(EmailMessage $message): EmailThread
    {
        if (class_exists(ThreadResolver::class)) {
            try {
                $thread = app(ThreadResolver::class)->resolve($message);
                if ($thread instanceof EmailThread) {
                    return $thread;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return self::newThread($message);
    }

    public static function newThread(EmailMessage $message): EmailThread
    {
        return EmailThread::create([
            'account_id'         => $message->account_id,
            'subject'            => $message->subject,
            'normalized_subject' => EmailThread::normalizeSubject($message->subject),
            'last_message_at'    => $message->sent_at ?? now(),
            'status'             => 'open',
        ]);
    }

    /** Vista previa: lo que escribió el usuario (sin firma ni cita). */
    public static function snippet(string $userHtml, string $fallbackText): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', MimeBuilder::htmlToText($userHtml)));
        if ($text === '') {
            $text = trim(preg_replace('/\s+/u', ' ', $fallbackText));
        }

        return mb_substr($text, 0, 300);
    }

    // ── Después del SMTP ────────────────────────────────────────────────

    private function afterSend(EmailMessage $message, array $built, ?EmailMessage $draft): void
    {
        try {
            // Copia en Enviados (si falla queda pendiente y se reintenta al sincronizar).
            $this->actions->appendCopy($message, $built['raw'], ['\\Seen']);
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            if ($built['mode'] === 'reply' && $built['original']) {
                $this->actions->markAnswered($built['original']);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            if ($draft) {
                $this->drafts->discard($draft);
            }
        } catch (\Throwable $e) {
            Log::warning('Correo: no se pudo eliminar el borrador tras enviar', ['draft_id' => $draft?->id, 'error' => $e->getMessage()]);
        }

        try {
            $this->actions->refreshThreads([$message->thread_id]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function draftOf(EmailAccount $account, mixed $id): ?EmailMessage
    {
        return $id ? EmailMessage::where('account_id', $account->id)->where('is_draft', true)->find((int) $id) : null;
    }

    /** Motivo legible del fallo SMTP (reutiliza ImapConnector::friendlyError de CORE si existe). */
    public static function friendlySmtpError(\Throwable $e): string
    {
        $msg = $e->getMessage();
        if (preg_match('/\b(550|551|553|554)\b/', $msg) && preg_match('/recipient|rcpt|mailbox|user unknown|address/i', $msg)) {
            return 'el servidor rechazó un destinatario (' . Str::limit(trim($msg), 200) . ').';
        }
        if (method_exists(ImapConnector::class, 'friendlyError')) {
            return ImapConnector::friendlyError($e);
        }

        return Str::limit(trim($msg), 300);
    }
}
