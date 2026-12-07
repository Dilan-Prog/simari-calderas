<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;

/**
 * Agrupa correos en conversaciones.
 *
 * 1) Por encabezados: In-Reply-To / References apuntan a un Message-ID ya
 *    importado en la misma cuenta → ese hilo. También al revés: si un correo
 *    importado antes responde a este (llegaron desordenados) → su hilo.
 * 2) Por asunto normalizado (sin RE:/RV:/FW:) + al menos un participante en
 *    común en los últimos 30 días (Outlook a veces no manda los encabezados).
 *    No aplica con asuntos vacíos o demasiado genéricos.
 * 3) Si no, hilo nuevo.
 */
class ThreadResolver
{
    public const SUBJECT_WINDOW_DAYS = 30;

    private const GENERIC_SUBJECTS = [
        'hola', 'hi', 'hello', 'buen dia', 'buenos dias', 'buenas tardes', 'info', 'informacion', 'consulta', 'pregunta',
        'cotizacion', 'cotizar', 'solicitud', 'contacto', 'pedido', 'factura', 'facturas', 'documentos', 'archivos',
        'test', 'prueba', 'sin asunto', '(sin asunto)', 'no subject', '(no subject)', 'urgente', 'importante', 'gracias',
        'seguimiento', 'scan', 'escaneo', 'imagen', 'foto', 'fotos', 'adjunto', 'adjuntos', 'mensaje', 'correo',
    ];

    public function resolve(EmailMessage $message): EmailThread
    {
        if ($message->thread_id && ($t = EmailThread::find($message->thread_id))) {
            return $t;
        }

        $thread = $this->byHeaders($message) ?? $this->bySubject($message);

        if (! $thread) {
            $thread = EmailThread::create([
                'account_id'         => $message->account_id,
                'subject'            => $message->subject !== null ? mb_substr($message->subject, 0, 500) : null,
                'normalized_subject' => EmailThread::normalizeSubject($message->subject) ?: null,
                'last_message_at'    => $message->sent_at,
                'status'             => 'open',
            ]);
        }

        $message->thread_id = $thread->id;
        $message->save();

        return $thread;
    }

    /** Ids de In-Reply-To + References (sin <>). */
    public static function referencedIds(EmailMessage $m): array
    {
        $text = trim(($m->in_reply_to ?? '') . ' ' . ($m->references ?? ''));
        if ($text === '') {
            return [];
        }
        preg_match_all('/<([^<>\s]+)>/', $text, $mm);
        $ids = $mm[1] ?: preg_split('/\s+/', $text);

        return array_values(array_unique(array_filter(array_map([EmailMessage::class, 'cleanMessageId'], $ids))));
    }

    private function byHeaders(EmailMessage $m): ?EmailThread
    {
        $hashes = array_map([EmailMessage::class, 'hashMessageId'], self::referencedIds($m));
        if ($hashes) {
            $parent = EmailMessage::where('account_id', $m->account_id)
                ->whereIn('message_id_hash', $hashes)
                ->whereNotNull('thread_id')
                ->when($m->id, fn ($q) => $q->where('id', '!=', $m->id))
                ->orderByDesc('sent_at')->first(['id', 'thread_id']);
            if ($parent && ($t = EmailThread::find($parent->thread_id))) {
                return $t;
            }
        }

        // Respuestas importadas antes que este correo (orden de llegada distinto).
        if ($m->message_id) {
            $child = EmailMessage::where('account_id', $m->account_id)
                ->whereNotNull('thread_id')
                ->when($m->id, fn ($q) => $q->where('id', '!=', $m->id))
                ->where(fn ($q) => $q->where('in_reply_to', $m->message_id)->orWhere('in_reply_to', '<' . $m->message_id . '>'))
                ->orderBy('sent_at')->first(['id', 'thread_id']);
            if ($child && ($t = EmailThread::find($child->thread_id))) {
                return $t;
            }
        }

        return null;
    }

    private function bySubject(EmailMessage $m): ?EmailThread
    {
        $norm = EmailThread::normalizeSubject($m->subject);
        if (! self::isMeaningfulSubject($norm)) {
            return null;
        }

        $people = $this->participants($m);
        if (! $people) {
            return null;
        }

        $at = $m->sent_at ?? now();
        $candidates = EmailThread::where('account_id', $m->account_id)
            ->where('normalized_subject', $norm)
            ->where(fn ($q) => $q->whereNull('last_message_at')->orWhere('last_message_at', '>=', $at->copy()->subDays(self::SUBJECT_WINDOW_DAYS)))
            ->orderByDesc('last_message_at')->limit(10)->get();

        foreach ($candidates as $t) {
            $threadPeople = array_map(fn ($p) => mb_strtolower($p['email'] ?? ''), (array) $t->participants);
            if (! $threadPeople) {
                // Hilo recién creado sin agregados: usar sus mensajes.
                $threadPeople = EmailMessage::where('thread_id', $t->id)->pluck('from_email')->map(fn ($e) => mb_strtolower((string) $e))->all();
            }
            if (array_intersect($people, $threadPeople)) {
                return $t;
            }
        }

        return null;
    }

    /** Participantes externos (sin la dirección de la propia cuenta). */
    private function participants(EmailMessage $m): array
    {
        $own = mb_strtolower((string) $m->account?->email);
        $list = [mb_strtolower((string) $m->from_email)];
        foreach (array_merge((array) $m->to, (array) $m->cc) as $r) {
            $list[] = mb_strtolower((string) ($r['email'] ?? ''));
        }

        return array_values(array_filter(array_unique($list), fn ($e) => $e !== '' && $e !== $own));
    }

    public static function isMeaningfulSubject(string $normalized): bool
    {
        $s = trim(preg_replace('/[^\p{L}\p{N}() ]+/u', ' ', \Illuminate\Support\Str::ascii($normalized)));
        $s = preg_replace('/\s+/', ' ', $s);

        return mb_strlen($s) >= 4 && ! in_array($s, self::GENERIC_SUBJECTS, true);
    }
}
