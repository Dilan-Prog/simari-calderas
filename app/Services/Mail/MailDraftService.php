<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Borradores: se guardan en la BD (is_draft, carpeta Borradores) y se suben al buzón
 * (IMAP APPEND con \Draft \Seen) para verlos también en Outlook / webmail.
 *
 * Cada guardado reemplaza la versión anterior en el servidor (APPEND nuevo + borrar el UID
 * viejo). Funciona sin IMAP: si el servidor falla, el borrador local se conserva y la copia
 * queda pendiente (ImapActions::retryPendingAppends).
 *
 * $data: igual que MailSender::send, pero los destinatarios inválidos no impiden guardar
 * (se conservan en la BD y se omiten del MIME).
 */
class MailDraftService
{
    public function __construct(private MimeBuilder $mime, private ImapActions $actions)
    {
    }

    public function save(EmailAccount $account, array $data, User $user, ?EmailMessage $draft = null): EmailMessage
    {
        if (! $draft && ! empty($data['draft_id'])) {
            $draft = EmailMessage::where('account_id', $account->id)->where('is_draft', true)->find((int) $data['draft_id']);
        }
        if ($draft && ((int) $draft->account_id !== (int) $account->id || ! $draft->is_draft)) {
            throw new MailSendException('El borrador no pertenece a este buzón.');
        }

        // Destinatarios: todos a la BD; solo los válidos al MIME.
        $stored = [];
        $mimeData = $data;
        foreach (['to', 'cc', 'bcc'] as $field) {
            $stored[$field] = MimeBuilder::normalizeRecipients($data[$field] ?? []);
            $mimeData[$field] = array_values(array_filter($stored[$field], fn ($r) => MailSender::addressError($r['email']) === null));
        }
        $mimeData['keep_attachment_ids'] = (array) ($data['keep_attachment_ids'] ?? []);

        $built = $this->mime->build($account, $mimeData, ['message_id' => $draft?->message_id]);
        $folder = $account->folderByRole('drafts');

        $oldRemote = $draft && $draft->uid && $draft->folder ? ['path' => $draft->folder->path, 'uid' => (int) $draft->uid] : null;

        $draft = DB::transaction(function () use ($account, $built, $stored, $data, $user, $draft, $folder) {
            $isNew = ! $draft;
            $draft ??= new EmailMessage(['account_id' => $account->id, 'direction' => 'out', 'is_draft' => true, 'is_read' => true]);

            $draft->fill([
                'folder_id'       => $folder?->id ?? $draft->folder_id,
                'uid'             => null, // la versión nueva tendrá otro UID en el servidor
                'in_reply_to'     => $built['in_reply_to'],
                'references'      => $built['references'],
                'from_email'      => strtolower((string) $account->email),
                'from_name'       => $account->from_name ?: $account->name,
                'to'              => $stored['to'],
                'cc'              => $stored['cc'] ?: null,
                'bcc'             => $stored['bcc'] ?: null,
                'subject'         => $built['subject'],
                'text_body'       => $built['text'],
                'html_body'       => $built['html'],
                'snippet'         => MailSender::snippet((string) ($data['html'] ?? ''), $built['text']),
                'sent_at'         => $built['date'],
                'size'            => strlen($built['raw']),
                'sent_by_user_id' => $user->id,
            ]);
            $draft->setMessageIdValue($built['message_id']);
            $draft->save();

            $this->syncAttachments($draft, $built['attachments'], (array) ($data['keep_attachment_ids'] ?? []));
            $draft->forceFill(['has_attachments' => $draft->attachments()->where('is_inline', false)->exists()])->save();

            if (! $draft->thread_id) {
                $thread = null;
                $original = $built['original'];
                if ($original && $built['mode'] === 'reply' && $original->thread_id) {
                    $thread = EmailThread::find($original->thread_id);
                }
                if (! $thread && ! empty($data['thread_id'])) {
                    $thread = EmailThread::where('account_id', $account->id)->find((int) $data['thread_id']);
                }
                $thread ??= MailSender::newThread($draft);
                $draft->forceFill(['thread_id' => $thread->id])->save();
            }
            if ($isNew && $folder) {
                $folder->forceFill(['total_count' => (int) $folder->total_count + 1])->save();
            }

            return $draft;
        });

        $this->actions->refreshThreads([$draft->thread_id]);

        // Buzón: APPEND de la versión nueva y borrar la anterior (ambos tolerantes a fallos).
        $draft->setRelation('folder', $folder);
        $this->actions->appendCopy($draft, $built['raw'], ['\\Draft', '\\Seen']);
        if ($oldRemote) {
            $this->actions->deleteRemote($account, $oldRemote['path'], $oldRemote['uid']);
        }

        return $draft->fresh(['attachments']);
    }

    /** Elimina el borrador (BD, adjuntos y servidor). */
    public function discard(EmailMessage $draft): void
    {
        if (! $draft->is_draft) {
            throw new MailSendException('Solo se pueden descartar borradores.');
        }
        $this->actions->deleteForever($draft);
    }

    /**
     * Datos para reabrir el borrador en el redactor (UI).
     *
     * @return array{draft_id:int, to:array, cc:array, bcc:array, subject:?string, html:?string,
     *               in_reply_to_message_id:?int, thread_id:?int, attachments:array<int,array{id:int,filename:string,size:int,mime:?string}>}
     */
    public function payloadFor(EmailMessage $draft): array
    {
        $original = $draft->in_reply_to
            ? EmailMessage::where('account_id', $draft->account_id)
                ->where('message_id_hash', EmailMessage::hashMessageId($draft->in_reply_to))
                ->where('is_draft', false)
                ->orderByDesc('id')->first()
            : null;

        return [
            'draft_id'               => $draft->id,
            'to'                     => (array) $draft->to,
            'cc'                     => (array) $draft->cc,
            'bcc'                    => (array) $draft->bcc,
            'subject'                => $draft->subject,
            'html'                   => $draft->html_body,
            'in_reply_to_message_id' => $original?->id,
            'thread_id'              => $draft->thread_id,
            'attachments'            => $draft->attachments()->where('is_inline', false)->get()
                ->map(fn (EmailAttachment $a) => ['id' => $a->id, 'filename' => $a->filename, 'size' => $a->size, 'mime' => $a->mime])
                ->all(),
        ];
    }

    /**
     * Adjuntos del borrador: conserva los propios que vengan en keep_attachment_ids, borra
     * los demás y copia los nuevos (subidos, reenviados, cotizaciones, imágenes de la cita).
     */
    private function syncAttachments(EmailMessage $draft, array $attachments, array $keepIds): void
    {
        $keepIds = array_map('intval', $keepIds);
        $own = $draft->attachments()->get();
        $keptOwn = [];
        foreach ($own as $att) {
            if (in_array((int) $att->id, $keepIds, true)) {
                $keptOwn[] = (int) $att->id;

                continue;
            }
            // Imágenes incrustadas de la cita: se conservan si siguen en el HTML.
            if ($att->is_inline && $att->content_id && str_contains((string) $draft->html_body, 'cid:' . trim($att->content_id, '<>'))) {
                $keptOwn[] = (int) $att->id;

                continue;
            }
            $path = $att->fullPath();
            if ($path && is_file($path)) {
                @unlink($path);
            }
            $att->delete();
        }

        $keptCids = $draft->attachments()->whereIn('id', $keptOwn)->whereNotNull('content_id')->pluck('content_id')->map(fn ($c) => trim($c, '<>'))->all();
        $new = array_filter($attachments, function ($a) use ($keptOwn, $keptCids) {
            if (isset($a['source_id']) && in_array((int) $a['source_id'], $keptOwn, true)) {
                return false;
            }

            return ! ($a['inline'] && $a['content_id'] && in_array($a['content_id'], $keptCids, true));
        });
        MailSender::storeAttachments($draft, array_values($new));
    }
}
