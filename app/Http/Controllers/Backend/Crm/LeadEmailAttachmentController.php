<?php

namespace App\Http\Controllers\Backend\Crm;

use App\Http\Controllers\Backend\Mail\MailAttachmentController;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\LeadOutboundEmail;
use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailMessage;
use Illuminate\Http\Request;

/**
 * Adjuntos de los correos de un lead, desde la Bandeja de leads.
 *
 * N8N solo manda el texto del correo; los archivos los descarga la Gestión de
 * correos (sincronización IMAP). Aquí se entregan SOLO si el adjunto pertenece
 * a un correo de ESTE lead (mismo Message-ID que un correo recibido/enviado del
 * lead, o hilo ligado al lead), con el permiso de la bandeja (leads-inbox), sin
 * exigir el permiso de Gestión de correos.
 */
class LeadEmailAttachmentController extends Controller
{
    public function show(Request $request, Lead $lead, EmailAttachment $attachment)
    {
        $attachment->loadMissing('message.thread');
        $message = $attachment->message;
        abort_unless($message && in_array($message->message_id_hash, self::leadMessageHashes($lead), true)
            || ($message?->thread && (int) $message->thread->lead_id === (int) $lead->id), 404);

        return app(MailAttachmentController::class)->show($request, $attachment);
    }

    /** sha1 de los Message-ID de los correos (recibidos y enviados) del lead. */
    public static function leadMessageHashes(Lead $lead): array
    {
        $ids = LeadInboundEmail::where('lead_id', $lead->id)->pluck('message_id')
            ->merge(LeadOutboundEmail::where('lead_id', $lead->id)->pluck('message_id'));

        return $ids->map(fn ($id) => EmailMessage::hashMessageId($id))->filter()->unique()->values()->all();
    }

    /**
     * Adjuntos (no incrustados) por hash de Message-ID, para pintarlos en la
     * línea de tiempo: [hash => [{id,name,size}]].
     *
     * @param  string[]  $messageIds
     */
    public static function attachmentsByMessageId(array $messageIds): array
    {
        $hashes = collect($messageIds)->map(fn ($id) => EmailMessage::hashMessageId($id))->filter()->unique()->values();
        if ($hashes->isEmpty() || ! \Illuminate\Support\Facades\Schema::hasTable('email_messages')) {
            return [];
        }
        $out = [];
        EmailMessage::whereIn('message_id_hash', $hashes)->where('has_attachments', true)
            ->with(['attachments' => fn ($q) => $q->where('is_inline', false)->orderBy('id')])
            ->get(['id', 'message_id_hash'])
            ->each(function ($m) use (&$out) {
                foreach ($m->attachments as $a) {
                    $out[$m->message_id_hash][$a->id] = ['id' => $a->id, 'name' => $a->filename, 'size' => (int) $a->size, 'available' => (bool) $a->path];
                }
            });

        return array_map('array_values', $out);
    }
}
