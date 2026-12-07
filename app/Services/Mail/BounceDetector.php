<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use Throwable;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\Message;

/**
 * Detecta rebotes (DSN, "Undeliverable", "Delivery Status Notification") y los
 * liga al correo original.
 *
 * - Es rebote si es multipart/report; report-type=delivery-status, o si viene de
 *   mailer-daemon/postmaster con un asunto típico de rebote.
 * - Lee Final-Recipient / Status / Diagnostic-Code (o los adivina del texto).
 * - Busca el Message-ID del original dentro del rebote; si es un correo saliente
 *   de la cuenta, el rebote se pone en su hilo y el original queda con
 *   send_status = failed y send_error = diagnóstico.
 *
 * Debe ejecutarse ANTES de ThreadResolver (que respeta thread_id ya asignado).
 */
class BounceDetector
{
    private const SUBJECT_RE = '/(undeliver|undelivered|delivery status notification|delivery (has )?failed|failure notice|returned mail|mail delivery failed|returned to sender|no se pudo entregar|no se ha podido entregar|error de entrega|entrega fallida|mensaje no entregado|correo no entregado|non remis|unzustellbar)/i';

    private const SENDER_RE = '/^(mailer-daemon|postmaster|mail-daemon|mailerdaemon|bounce|bounces?[-+.]|microsoftexchange)/i';

    public function inspect(EmailMessage $message, string $raw): void
    {
        $headerBlock = $this->headerBlock($raw);
        $isReport = (bool) preg_match('/content-type:\s*multipart\/report\s*;[^\r\n]*(\r?\n[ \t][^\r\n]*)*report-type\s*=\s*"?delivery-status/i', $headerBlock);
        $fromDaemon = (bool) preg_match(self::SENDER_RE, (string) $message->from_email);
        $subjectLooks = (bool) preg_match(self::SUBJECT_RE, (string) $message->subject);

        if (! $isReport && ! ($fromDaemon && $subjectLooks)) {
            return;
        }

        $info = $this->parse($raw, (string) $message->text_body);

        $message->is_bounce = true;
        $message->bounce_recipient = $info['recipient'] ? mb_substr($info['recipient'], 0, 190) : null;
        $message->bounce_status = $info['status'] ? mb_substr($info['status'], 0, 60) : null;

        $original = $this->findOriginal($message, $info);
        if ($original) {
            if ($original->thread_id && ! $message->thread_id) {
                $message->thread_id = $original->thread_id;
            }
            $original->forceFill([
                'send_status' => 'failed',
                'send_error'  => mb_substr($info['diagnostic'] ?: ('Rebote: ' . ($info['status'] ?: 'no entregado') . ($info['recipient'] ? ' (' . $info['recipient'] . ')' : '')), 0, 2000),
            ])->save();
        }

        if ($message->exists) {
            $message->save();
        }
    }

    /**
     * @return array{recipient:?string, status:?string, diagnostic:?string, original_ids:string[]}
     */
    public function parse(string $raw, string $text = ''): array
    {
        $info = ['recipient' => null, 'status' => null, 'diagnostic' => null, 'original_ids' => []];
        $dsnText = '';
        $origHeaders = '';

        try {
            $parsed = Message::from($raw, true);
            foreach ($this->allParts($parsed) as $part) {
                $ct = strtolower($part->getContentType());
                if ($ct === 'message/delivery-status' || $ct === 'message/global-delivery-status') {
                    $dsnText .= "\n" . $part->getContent();
                } elseif ($ct === 'text/rfc822-headers' || $ct === 'message/rfc822' || $ct === 'message/global-headers') {
                    $origHeaders .= "\n" . substr((string) $part->getContent(), 0, 20000);
                }
            }
            if ($text === '') {
                $text = (string) $parsed->getTextContent();
            }
        } catch (Throwable) {
            // MIME dañado: se analiza el texto crudo.
        }

        $source = $dsnText !== '' ? $dsnText : $text . "\n" . $raw;

        if (preg_match('/^\s*Final-Recipient:\s*(?:rfc822\s*;)?\s*<?([^\s<>;]+@[^\s<>;]+)>?/im', $source, $m)
            || preg_match('/^\s*Original-Recipient:\s*(?:rfc822\s*;)?\s*<?([^\s<>;]+@[^\s<>;]+)>?/im', $source, $m)) {
            $info['recipient'] = mb_strtolower($m[1]);
        }
        if (preg_match('/^\s*Status:\s*([245]\.\d{1,3}\.\d{1,3})/im', $source, $m)) {
            $info['status'] = $m[1];
        }
        if (preg_match('/^\s*Diagnostic-Code:\s*(?:[a-z\-]+\s*;)?\s*(.+(?:\r?\n[ \t]+.+)*)/im', $source, $m)) {
            $info['diagnostic'] = trim(preg_replace('/\s+/', ' ', $m[1]));
        }

        // Sin DSN estándar (Exchange/Outlook): adivinar del texto.
        $plain = $text !== '' ? $text : $raw;
        if (! $info['status'] && preg_match('/\b([45]\.\d{1,3}\.\d{1,3})\b/', $plain, $m)) {
            $info['status'] = $m[1];
        }
        if (! $info['diagnostic'] && preg_match('/\b([45]\d\d[ \-][45]\.\d{1,3}\.\d{1,3}[^\r\n]*)/', $plain, $m)) {
            $info['diagnostic'] = trim($m[1]);
        }
        if (! $info['recipient'] && preg_match('/<?([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})>?\s*:?\s*(?:host|\(|said|the |550|5\d\d|delivery)/i', $plain, $m)) {
            $info['recipient'] = mb_strtolower($m[1]);
        }

        // Message-ID del correo original (en las cabeceras devueltas o en el texto).
        $ownId = null;
        if (preg_match('/^Message-ID:\s*<([^>]+)>/im', $this->headerBlock($raw), $m)) {
            $ownId = strtolower($m[1]);
        }
        $haystack = $origHeaders !== '' ? $origHeaders : $raw;
        if (preg_match_all('/^\s*(?:Message-ID|X-Original-Message-ID):\s*<([^>\s]+)>/im', $haystack, $mm)) {
            foreach ($mm[1] as $id) {
                if (strtolower($id) !== $ownId) {
                    $info['original_ids'][] = $id;
                }
            }
        }
        $info['original_ids'] = array_values(array_unique($info['original_ids']));

        return $info;
    }

    private function findOriginal(EmailMessage $bounce, array $info): ?EmailMessage
    {
        $hashes = array_map([EmailMessage::class, 'hashMessageId'], $info['original_ids']);
        if ($hashes) {
            $orig = EmailMessage::where('account_id', $bounce->account_id)->whereIn('message_id_hash', $hashes)
                ->where('direction', 'out')->when($bounce->id, fn ($q) => $q->where('id', '!=', $bounce->id))
                ->orderByDesc('id')->first();
            if ($orig) {
                return $orig;
            }
        }

        // Respaldo: correo saliente reciente al destinatario rebotado con el mismo asunto.
        if ($info['recipient']) {
            $subject = EmailThread::normalizeSubject(preg_replace('/^\s*(undeliverable|undelivered mail returned to sender|no se pudo entregar|returned mail|delivery status notification \(failure\)|mail delivery failed)\s*:?\s*/i', '', (string) $bounce->subject));
            $candidates = EmailMessage::where('account_id', $bounce->account_id)->where('direction', 'out')
                ->where('to', 'like', '%' . addcslashes($info['recipient'], '%_\\') . '%')
                ->where('sent_at', '>=', ($bounce->sent_at ?? now())->copy()->subDays(14))
                ->orderByDesc('sent_at')->limit(10)->get();
            foreach ($candidates as $c) {
                if ($subject === '' || EmailThread::normalizeSubject($c->subject) === $subject) {
                    return $c;
                }
            }
        }

        return null;
    }

    /** @return iterable<\ZBateson\MailMimeParser\Message\IMessagePart> */
    private function allParts(IMessage $m): iterable
    {
        return $m->getAllParts();
    }

    private function headerBlock(string $raw): string
    {
        $pos = preg_match('/\r?\n\r?\n/', $raw, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($raw);

        return substr($raw, 0, min($pos, 65536));
    }
}
