<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Services\LeadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Recepción de leads desde el buzón (modo «Sistema»), equivalente al flujo de
 * N8N «Recepción de correos» (docs/n8n/equiterm-recepcion-de-correos.json):
 * mismo filtro de remitentes/auto-respuestas y mismo payload para
 * LeadService::captureFromEmail (idempotente por message_id; se manda con <>
 * como lo hacía N8N, así un correo que N8N ya registró no se duplica al
 * cambiar de modo).
 *
 * Solo actúa si:
 *  - account.intake_mode === 'system';
 *  - es correo de entrada, en la Bandeja de entrada, no rebote, no borrador;
 *  - es reciente (≤ RECENT_DAYS): la importación inicial del histórico no crea leads;
 *  - ninguna regla pidió ignore_intake;
 *  - el remitente no es la propia cuenta, un usuario interno, no-reply,
 *    mailer-daemon, postmaster, notificaciones, ni una auto-respuesta
 *    (asunto, Auto-Submitted, Precedence bulk/list/junk, X-Autoreply).
 */
class LeadIntakeBridge
{
    public const RECENT_DAYS = 3;

    /** Mismo filtro que IGNORAR_REMITENTES en N8N. */
    public const IGNORED_SENDERS = '/(no-?reply|noreply|mailer-daemon|postmaster|notifications?@)/i';

    /** Mismo filtro de asunto que N8N (autoReply). */
    public const AUTO_REPLY_SUBJECT = '/auto(matic)?[- ]?(reply|respuesta)|respuesta autom[aá]tica|out of office|fuera de la oficina/i';

    public function __construct(private LeadService $leads)
    {
    }

    /**
     * @param array $context headers: ['auto_submitted'=>?, 'precedence'=>?, 'x_autoreply'=>bool],
     *                       'ignore_intake' => bool (reglas)
     */
    public function handle(EmailMessage $message, EmailThread $thread, array $context = []): void
    {
        if (! $this->shouldCapture($message, $context)) {
            return;
        }

        $account = $message->account;
        $text = $message->text_body ?: MessageImporter::htmlToText((string) $message->html_body);
        $body = trim(preg_replace('/\s+\n/', "\n", (string) $text));

        $payload = [
            'message_id'  => '<' . $message->message_id . '>',
            'email'       => mb_strtolower((string) $message->from_email),
            'name'        => trim((string) $message->from_name, " \"'") ?: null,
            'subject'     => trim((string) $message->subject),
            'message'     => mb_substr($body, 0, 5000),
            'received_at' => ($message->sent_at ?? now())->toIso8601String(),
            'assigned_to' => $account?->default_assignee_id,
            'create_task' => true,
        ];

        try {
            $result = $this->leads->captureFromEmail($payload);
        } catch (Throwable $e) {
            Log::warning('Correo: no se pudo registrar el lead', ['message' => $message->id, 'error' => $e->getMessage()]);

            return;
        }

        if (! empty($result['lead_id'])) {
            $thread->lead_id ??= (int) $result['lead_id'];
            if (! $thread->customer_id && ! empty($result['customer_id'])) {
                $thread->customer_id = (int) $result['customer_id'];
            }
            $thread->category ??= 'lead';
            if (! $thread->assigned_to && ! empty($result['assigned_to'])) {
                $thread->assigned_to = (int) $result['assigned_to'];
            }
            $thread->save();
        }
    }

    public function shouldCapture(EmailMessage $m, array $context = []): bool
    {
        $account = $m->account;
        if (! $account || $account->intake_mode !== 'system') {
            return false;
        }
        if ($m->direction !== 'in' || $m->is_bounce || $m->is_draft || ! $m->message_id || ! empty($context['ignore_intake'])) {
            return false;
        }
        if ($m->folder && $m->folder->role !== 'inbox') {
            return false;
        }
        if ($m->sent_at && $m->sent_at->lt(now()->subDays(self::RECENT_DAYS))) {
            return false;
        }

        $from = mb_strtolower((string) $m->from_email);
        if (! filter_var($from, FILTER_VALIDATE_EMAIL) || $from === mb_strtolower((string) $account->email)) {
            return false;
        }
        if (preg_match(self::IGNORED_SENDERS, $from) || preg_match(self::AUTO_REPLY_SUBJECT, (string) $m->subject)) {
            return false;
        }
        $ownDomain = Str::after(mb_strtolower((string) $account->email), '@');
        if (Str::after($from, '@') === $ownDomain && ! in_array($ownDomain, ContactMatcher::PUBLIC_DOMAINS, true)) {
            return false; // mismo dominio de la empresa (equivale a @equiterm. en N8N)
        }
        if (DB::table('users')->whereRaw('LOWER(email) = ?', [$from])->exists()) {
            return false;
        }

        $auto = mb_strtolower(trim((string) ($context['auto_submitted'] ?? '')));
        if ($auto !== '' && $auto !== 'no') {
            return false;
        }
        if (preg_match('/^(bulk|list|junk|auto_reply)$/i', trim((string) ($context['precedence'] ?? '')))) {
            return false;
        }
        if (! empty($context['x_autoreply'])) {
            return false;
        }

        return true;
    }
}
