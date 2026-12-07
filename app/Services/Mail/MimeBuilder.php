<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailMessage;
use App\Models\Quote;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\MailboxListHeader;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Arma el MIME (Symfony Email) de un correo saliente o borrador del buzón:
 * remitente del buzón, destinatarios, asunto con prefijo RE:/RV:, HTML + texto alterno,
 * firma del buzón (una sola vez), cita estilo Outlook del original, adjuntos
 * (subidos, reenviados y PDF de cotizaciones), Message-ID propio e
 * In-Reply-To / References para el hilo.
 *
 * Marcadores (comentarios HTML) para no duplicar firma ni cita si el editor ya los trae:
 *   <!--mail-signature-->  y  <!--mail-quote-->
 */
class MimeBuilder
{
    public const SIGNATURE_MARKER = '<!--mail-signature-->';
    public const QUOTE_MARKER = '<!--mail-quote-->';

    /** Máximo de ids en References (se conserva el primero, como pide RFC 5322). */
    public const MAX_REFERENCES = 20;

    /**
     * @param  array  $data     ver contrato de MailSender::send
     * @param  array  $options  message_id?:string, date?:DateTimeInterface, draft?:bool
     * @return array{
     *   email: Email, raw: string, message_id: string, in_reply_to: ?string, references: ?string,
     *   subject: string, html: string, text: string, to: array, cc: array, bcc: array,
     *   attachments: array<int,array{data:string,name:string,mime:string,content_id:?string,inline:bool,source_id?:int}>,
     *   attachments_size: int, mode: string, original: ?EmailMessage, date: CarbonInterface
     * }
     */
    public function build(EmailAccount $account, array $data, array $options = []): array
    {
        $reply = $this->original($account, $data['in_reply_to_message_id'] ?? null);
        $forward = $reply ? null : $this->original($account, $data['forward_of_message_id'] ?? null);
        $original = $reply ?: $forward;
        $mode = $reply ? 'reply' : ($forward ? 'forward' : 'new');

        $to = self::normalizeRecipients($data['to'] ?? []);
        $cc = self::normalizeRecipients($data['cc'] ?? []);
        $bcc = self::normalizeRecipients($data['bcc'] ?? []);

        $subject = $this->subject((string) ($data['subject'] ?? ''), $mode, $original);

        $html = trim((string) ($data['html'] ?? ''));
        if ($html === '' && trim((string) ($data['text'] ?? '')) !== '') {
            $html = nl2br(e(trim((string) $data['text'])), false);
        }
        $html = $this->withSignature($html, (string) $account->signature_html);
        if ($original && ($data['include_quote'] ?? true) && ! str_contains($html, self::QUOTE_MARKER)) {
            $html .= $this->quoteBlock($original, $mode);
        }
        // El texto alterno siempre se deriva del HTML final (incluye firma y cita).
        $text = self::htmlToText($html);

        $date = isset($options['date']) ? Carbon::instance($options['date']) : now();
        $domain = self::domainOf((string) $account->email);
        $messageId = EmailMessage::cleanMessageId($options['message_id'] ?? null) ?: (Str::uuid() . '@' . $domain);

        // Hilo: In-Reply-To = Message-ID del original; References = sus References + su Message-ID.
        $inReplyTo = null;
        $references = [];
        if ($reply && $reply->message_id) {
            $inReplyTo = EmailMessage::cleanMessageId($reply->message_id);
            $references = self::referenceList((string) $reply->references);
            if (! $references && $reply->in_reply_to) {
                $references = [EmailMessage::cleanMessageId($reply->in_reply_to)];
            }
            $references[] = $inReplyTo;
            $references = self::capReferences($references);
        }

        $attachments = array_merge(
            $this->uploadedFiles((array) ($data['attachments'] ?? [])),
            $this->keptAttachments($account, (array) ($data['keep_attachment_ids'] ?? [])),
            $this->quoteFiles((array) ($data['quote_ids'] ?? [])),
        );
        // Imágenes incrustadas (cid:) del original citado, para que la cita no salga rota.
        if ($original) {
            $attachments = array_merge($attachments, $this->inlineImagesOf($original, $html, $attachments));
        }

        $email = (new Email())
            ->from(new Address((string) $account->email, (string) ($account->from_name ?: $account->name)))
            ->replyTo(new Address((string) $account->email, (string) ($account->from_name ?: $account->name)))
            ->subject($subject)
            ->html($html)
            ->text($text)
            ->date($date);
        foreach ($to as $r) {
            $email->addTo(new Address($r['email'], (string) $r['name']));
        }
        foreach ($cc as $r) {
            $email->addCc(new Address($r['email'], (string) $r['name']));
        }
        foreach ($bcc as $r) {
            $email->addBcc(new Address($r['email'], (string) $r['name']));
        }

        $headers = $email->getHeaders();
        $headers->addIdHeader('Message-ID', $messageId);
        if ($inReplyTo) {
            try {
                $headers->addIdHeader('In-Reply-To', $inReplyTo);
                $headers->addIdHeader('References', $references);
            } catch (\Throwable) {
                // Message-ID ajeno con formato raro: se envía sin encabezados de hilo.
                $headers->remove('In-Reply-To');
                $headers->remove('References');
                $inReplyTo = null;
                $references = [];
            }
        }
        $headers->addTextHeader('X-Mailer', 'Gestion de correos');

        foreach ($attachments as $a) {
            $part = new DataPart($a['data'], $a['name'], $a['mime']);
            if ($a['inline'] && $a['content_id']) {
                $part->asInline();
                if (str_contains($a['content_id'], '@')) {
                    $part->setContentId($a['content_id']);
                }
            }
            $email->addPart($part);
        }

        return [
            'email'            => $email,
            'raw'              => self::rawWithBcc($email),
            'message_id'       => $messageId,
            'in_reply_to'      => $inReplyTo,
            'references'       => $references ? implode(' ', $references) : null,
            'subject'          => $subject,
            'html'             => $html,
            'text'             => $text,
            'to'               => $to,
            'cc'               => $cc,
            'bcc'              => $bcc,
            'attachments'      => $attachments,
            'attachments_size' => array_sum(array_map(fn ($a) => strlen($a['data']), $attachments)),
            'mode'             => $mode,
            'original'         => $original,
            'date'             => $date,
        ];
    }

    /**
     * MIME crudo para guardar en Enviados/Borradores. Symfony quita «Bcc» al serializar
     * (correcto para SMTP), pero la copia del remitente sí debe conservarlo, como Outlook.
     */
    public static function rawWithBcc(Email $email): string
    {
        $raw = $email->toString();
        $bcc = $email->getBcc();
        if ($bcc) {
            $raw = (new MailboxListHeader('Bcc', $bcc))->toString() . "\r\n" . $raw;
        }

        return $raw;
    }

    // ── Destinatarios ───────────────────────────────────────────────────

    /**
     * Acepta [{email,name}], ['a@x.com', …] o "a@x.com, Nombre <b@x.com>".
     *
     * @return array<int,array{email:string,name:?string}> sin vacíos ni duplicados (minúsculas)
     */
    public static function normalizeRecipients(mixed $list): array
    {
        if (is_string($list)) {
            $list = preg_split('/[,;\n]+/', $list);
        }
        $out = [];
        foreach ((array) $list as $item) {
            $email = '';
            $name = null;
            if (is_array($item)) {
                $email = (string) ($item['email'] ?? '');
                $name = isset($item['name']) && trim((string) $item['name']) !== '' ? trim((string) $item['name']) : null;
            } elseif (is_string($item)) {
                $email = $item;
            }
            $email = trim($email);
            if (preg_match('/^\s*"?([^"<]*)"?\s*<([^>]+)>\s*$/u', $email, $m)) {
                $name ??= trim($m[1]) !== '' ? trim($m[1]) : null;
                $email = $m[2];
            }
            $email = mb_strtolower(trim($email, " \t\r\n<>;,"));
            if ($email === '' || isset($out[$email])) {
                continue;
            }
            $out[$email] = ['email' => $email, 'name' => $name];
        }

        return array_values($out);
    }

    // ── Asunto, firma, cita ─────────────────────────────────────────────

    public function subject(string $subject, string $mode, ?EmailMessage $original): string
    {
        $subject = trim(preg_replace('/[\r\n]+/', ' ', $subject));
        if ($subject === '' && $original) {
            $subject = trim((string) $original->subject);
        }
        if ($mode === 'reply' && ! preg_match('/^\s*(re|res)\s*(\[\d+\])?\s*:/iu', $subject)) {
            $subject = 'RE: ' . $subject;
        } elseif ($mode === 'forward' && ! preg_match('/^\s*(rv|fw|fwd|enc|tr)\s*(\[\d+\])?\s*:/iu', $subject)) {
            $subject = 'RV: ' . $subject;
        }

        return mb_substr(trim($subject), 0, 500);
    }

    /** Agrega la firma del buzón (una sola vez) antes de la cita del original. */
    public function withSignature(string $html, string $signature): string
    {
        $signature = trim($signature);
        if ($signature === '' || str_contains($html, self::SIGNATURE_MARKER)) {
            return $html;
        }
        $block = '<div class="mail-signature">' . self::SIGNATURE_MARKER . $signature . '</div>';

        // Si el editor ya trae la cita, la firma va justo antes de ella (como Outlook).
        $pos = strpos($html, self::QUOTE_MARKER);
        if ($pos !== false) {
            $start = strrpos(substr($html, 0, $pos), '<div');
            $start = $start === false ? $pos : $start;

            return substr($html, 0, $start) . '<br>' . $block . substr($html, $start);
        }

        return $html . '<br>' . $block;
    }

    /** Encabezado estilo Outlook en español + cuerpo original. */
    public function quoteBlock(EmailMessage $original, string $mode): string
    {
        $date = $original->sent_at ?: $original->created_at;
        $dateText = $date
            ? Carbon::instance($date)->timezone(config('app.timezone'))->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY H:mm')
            : '';

        $rows = [
            'De'      => self::formatAddress($original->from_email, $original->from_name),
            'Enviado' => $dateText,
            'Para'    => self::formatList((array) $original->to),
        ];
        if ($original->cc) {
            $rows['CC'] = self::formatList((array) $original->cc);
        }
        $rows['Asunto'] = (string) $original->subject;

        $head = '';
        foreach ($rows as $label => $value) {
            $head .= '<b>' . $label . ':</b> ' . e($value) . '<br>';
        }

        $body = trim((string) $original->html_body) !== ''
            ? self::stripDocument((string) $original->html_body)
            : nl2br(e((string) $original->text_body), false);

        return '<div class="mail-quote">' . self::QUOTE_MARKER
            . '<br><hr style="border:none;border-top:1px solid #e1e1e1;margin:0">'
            . '<div style="font-family:Calibri,Arial,sans-serif;font-size:11pt;color:#000;padding:3px 0 10px">' . $head . '</div>'
            . '<div class="mail-quote-body">' . $body . '</div></div>';
    }

    // ── Adjuntos ────────────────────────────────────────────────────────

    /** @return array<int,array{data:string,name:string,mime:string,content_id:?string,inline:bool}> */
    public function uploadedFiles(array $files): array
    {
        $out = [];
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $out[] = [
                'data'       => (string) file_get_contents($file->getRealPath()),
                'name'       => $file->getClientOriginalName() ?: 'adjunto',
                'mime'       => $file->getMimeType() ?: 'application/octet-stream',
                'content_id' => null,
                'inline'     => false,
            ];
        }

        return $out;
    }

    /** Adjuntos ya guardados (reenviar / conservar los de un borrador); solo del mismo buzón. */
    public function keptAttachments(EmailAccount $account, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            return [];
        }
        $rows = EmailAttachment::whereIn('id', $ids)
            ->whereHas('message', fn ($q) => $q->where('account_id', $account->id))
            ->get();
        if ($rows->count() !== count($ids)) {
            throw new MailSendException('Algún adjunto seleccionado ya no existe o no pertenece a este buzón.');
        }

        $out = [];
        foreach ($rows as $att) {
            $data = self::readAttachment($att);
            if ($data === null) {
                throw new MailSendException('No se encontró el archivo del adjunto «' . $att->filename . '».');
            }
            $out[] = [
                'data'       => $data,
                'name'       => $att->filename ?: 'adjunto',
                'mime'       => $att->mime ?: 'application/octet-stream',
                'content_id' => null,
                'inline'     => false,
                'source_id'  => $att->id, // EmailAttachment de origen (los borradores lo conservan sin copiar)
            ];
        }

        return $out;
    }

    /**
     * PDF de cada cotización (mismo camino que LeadMailService: vista admin.quotes.pdf,
     * sin notas internas).
     */
    public function quoteFiles(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            return [];
        }
        $quotes = Quote::whereIn('id', $ids)->get();
        if ($quotes->count() !== count($ids)) {
            throw new MailSendException('Alguna cotización seleccionada ya no existe.');
        }

        $files = [];
        foreach ($quotes as $quote) {
            $quote->load('items');
            $quote->notes = null; // las notas internas nunca salen (solo en memoria, no se guarda)
            $files[] = [
                'data'       => Pdf::loadView('admin.quotes.pdf', ['quote' => $quote])->setPaper('a4', 'portrait')->output(),
                'name'       => $quote->quote_number . '.pdf',
                'mime'       => 'application/pdf',
                'content_id' => null,
                'inline'     => false,
            ];
        }

        return $files;
    }

    /** Imágenes cid: del original que aparecen en el HTML final y aún no se adjuntaron. */
    private function inlineImagesOf(EmailMessage $original, string $html, array $already): array
    {
        $out = [];
        $have = array_filter(array_column($already, 'content_id'));
        foreach ($original->attachments()->whereNotNull('content_id')->get() as $att) {
            $cid = trim((string) $att->content_id, '<> ');
            if ($cid === '' || in_array($cid, $have, true) || stripos($html, 'cid:' . $cid) === false) {
                continue;
            }
            $data = self::readAttachment($att);
            if ($data === null) {
                continue;
            }
            $out[] = [
                // Sin «@» Symfony no acepta el cid; entonces se empata por nombre (= cid).
                'data'       => $data,
                'name'       => str_contains($cid, '@') ? ($att->filename ?: $cid) : $cid,
                'mime'       => $att->mime ?: 'application/octet-stream',
                'content_id' => $cid,
                'inline'     => true,
            ];
            $have[] = $cid;
        }

        return $out;
    }

    public static function readAttachment(EmailAttachment $att): ?string
    {
        $path = $att->fullPath();
        if (! $path || ! is_file($path)) {
            return null;
        }
        $data = file_get_contents($path);

        return $data === false ? null : $data;
    }

    // ── Utilidades ──────────────────────────────────────────────────────

    /** Original (respuesta / reenvío) restringido al buzón. */
    private function original(EmailAccount $account, mixed $id): ?EmailMessage
    {
        if (! $id) {
            return null;
        }
        $msg = EmailMessage::where('account_id', $account->id)->find((int) $id);
        if (! $msg) {
            throw new MailSendException('El correo original ya no existe en este buzón.');
        }

        return $msg;
    }

    /** Texto plano alterno a partir del HTML (saltos de línea razonables, sin etiquetas). */
    public static function htmlToText(string $html): string
    {
        $s = preg_replace('#<(script|style|head|title)\b[^>]*>.*?</\1>#is', '', $html);
        $s = preg_replace('#<!--.*?-->#s', '', $s);
        $s = preg_replace('#<br\s*/?>#i', "\n", $s);
        $s = preg_replace('#<hr\b[^>]*>#i', "\n" . str_repeat('_', 32) . "\n", $s);
        $s = preg_replace('#</(p|div|tr|h[1-6]|li|blockquote|table)>#i', "\n", $s);
        $s = preg_replace('#<li\b[^>]*>#i', '- ', $s);
        $s = preg_replace('#<a\b[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '$2 ($1)', $s);
        $s = strip_tags($s);
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = str_replace("\u{00A0}", ' ', $s);
        $s = preg_replace("/[ \t]+\n/", "\n", $s);
        $s = preg_replace("/\n{3,}/", "\n\n", $s);

        return trim($s);
    }

    /** Quita <html>/<head>/<body>/scripts del HTML original para poder incrustarlo en la cita. */
    public static function stripDocument(string $html): string
    {
        $s = preg_replace('#<(script|head|title)\b[^>]*>.*?</\1>#is', '', $html);
        $s = preg_replace('#<!DOCTYPE[^>]*>|</?(html|body)\b[^>]*>|<meta\b[^>]*>|<base\b[^>]*>#i', '', $s);
        $s = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $s);

        return trim($s);
    }

    public static function domainOf(string $email): string
    {
        $domain = strtolower(trim(Str::afterLast($email, '@')));

        return $domain !== '' && $domain !== strtolower($email) ? $domain : 'localhost';
    }

    /** @return string[] ids sin <> */
    public static function referenceList(string $references): array
    {
        preg_match_all('/<([^<>\s]+)>/', $references, $m);
        $ids = $m[1] ?: preg_split('/\s+/', trim($references), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter(array_map(fn ($id) => EmailMessage::cleanMessageId($id), $ids)));
    }

    /** Sin duplicados y como máximo MAX_REFERENCES (conserva el primero y los más recientes). */
    public static function capReferences(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (count($ids) > self::MAX_REFERENCES) {
            $ids = array_merge([$ids[0]], array_slice($ids, -(self::MAX_REFERENCES - 1)));
        }

        return $ids;
    }

    private static function formatAddress(?string $email, ?string $name): string
    {
        $email = (string) $email;
        $name = trim((string) $name);

        return $name !== '' && strcasecmp($name, $email) !== 0 ? $name . ' <' . $email . '>' : $email;
    }

    private static function formatList(array $list): string
    {
        return implode('; ', array_map(fn ($r) => self::formatAddress($r['email'] ?? '', $r['name'] ?? null), $list));
    }
}
