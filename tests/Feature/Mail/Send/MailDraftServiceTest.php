<?php

namespace Tests\Feature\Mail\Send;

use App\Models\Mail\EmailMessage;
use App\Services\Mail\ImapActions;
use App\Services\Mail\MailDraftService;
use Illuminate\Http\UploadedFile;

class MailDraftServiceTest extends SendTestCase
{
    private function drafts(): MailDraftService
    {
        return app(MailDraftService::class);
    }

    public function test_guarda_borrador_local_y_en_el_buzon_con_draft(): void
    {
        $draft = $this->drafts()->save($this->account, [
            'to' => 'carlos@cliente.com, facturación@cliente.com', 'subject' => 'Pendiente', 'html' => '<p>Borrador</p>',
        ], $this->user);

        $this->assertTrue($draft->is_draft);
        $this->assertSame('out', $draft->direction);
        $this->assertSame($this->folders['drafts']->id, $draft->folder_id);
        $this->assertNotNull($draft->thread_id);
        $this->assertNotNull($draft->message_id);
        $this->assertNotNull($draft->uid);
        $this->assertNull($draft->send_status);
        // Los destinatarios inválidos se conservan en el borrador (pero no van al MIME).
        $this->assertSame(['carlos@cliente.com', 'facturación@cliente.com'], array_column($draft->to, 'email'));

        $append = $this->imap->callsOf('append')[0];
        $this->assertSame('INBOX.Drafts', $append['folderPath']);
        $this->assertSame(['\\Draft', '\\Seen'], $append['flags']);
        $this->assertStringContainsString('carlos@cliente.com', $append['raw']);
        $this->assertStringNotContainsString('facturación', $append['raw']);
        $this->assertSame(1, $this->folders['drafts']->fresh()->total_count);
    }

    public function test_reemplazar_borrador_sube_version_nueva_y_borra_la_anterior(): void
    {
        $file = UploadedFile::fake()->createWithContent('cotizacion.pdf', '%PDF v1');
        $first = $this->drafts()->save($this->account, ['to' => 'carlos@cliente.com', 'subject' => 'v1', 'html' => '<p>uno</p>', 'attachments' => [$file]], $this->user);
        $oldUid = $first->uid;
        $att = $first->attachments->first();

        $second = $this->drafts()->save($this->account, [
            'to' => 'carlos@cliente.com', 'subject' => 'v2', 'html' => $first->html_body . '<p>dos</p>', 'keep_attachment_ids' => [$att->id],
        ], $this->user, $first);

        $this->assertSame($first->id, $second->id);
        $this->assertSame($first->message_id, $second->message_id);
        $this->assertSame('v2', $second->subject);
        $this->assertNotSame($oldUid, $second->uid);
        $this->assertSame(1, EmailMessage::count());
        // Una sola firma aunque el HTML ya la traía.
        $this->assertSame(1, substr_count($second->html_body, 'Equipo Equiterm'));
        // El adjunto conservado es el mismo registro (no se duplica).
        $this->assertSame([$att->id], $second->attachments->pluck('id')->all());

        $delete = $this->imap->callsOf('delete')[0];
        $this->assertSame('INBOX.Drafts', $delete['folderPath']);
        $this->assertSame([$oldUid], $delete['uids']);
        $this->assertSame(1, $this->folders['drafts']->fresh()->total_count);

        // Quitar el adjunto lo borra del disco.
        $path = $att->fullPath();
        $third = $this->drafts()->save($this->account, ['to' => 'carlos@cliente.com', 'subject' => 'v3', 'html' => '<p>tres</p>'], $this->user, $second);
        $this->assertCount(0, $third->attachments);
        $this->assertFileDoesNotExist($path);
    }

    public function test_sin_imap_el_borrador_se_guarda_local_y_queda_pendiente(): void
    {
        $this->imap->failing = true;

        $draft = $this->drafts()->save($this->account, ['to' => 'carlos@cliente.com', 'subject' => 'Sin red', 'html' => '<p>x</p>'], $this->user);

        $this->assertTrue($draft->exists);
        $this->assertNull($draft->uid);
        $this->assertSame(ImapActions::PENDING_APPEND_NOTE, $draft->send_error);

        $this->imap->failing = false;
        $this->assertSame(1, app(ImapActions::class)->retryPendingAppends($this->account));
        $draft->refresh();
        $this->assertNotNull($draft->uid);
        $this->assertNull($draft->send_error);
        $this->assertSame(['\\Draft', '\\Seen'], $this->imap->callsOf('append')[0]['flags']);
    }

    public function test_borrador_de_respuesta_queda_en_el_hilo_y_se_reabre(): void
    {
        $orig = $this->inbound();

        $draft = $this->drafts()->save($this->account, ['to' => 'carlos@cliente.com', 'html' => '<p>Respuesta</p>', 'in_reply_to_message_id' => $orig->id], $this->user);

        $this->assertSame($orig->thread_id, $draft->thread_id);
        $this->assertSame('RE: Cotizar caldera', $draft->subject);
        $this->assertSame($orig->message_id, $draft->in_reply_to);

        $payload = $this->drafts()->payloadFor($draft);
        $this->assertSame($orig->id, $payload['in_reply_to_message_id']);
        $this->assertSame($draft->id, $payload['draft_id']);
        $this->assertStringContainsString('<b>Asunto:</b> Cotizar caldera', $payload['html']);
    }

    public function test_descartar_borra_local_y_en_el_servidor(): void
    {
        $draft = $this->drafts()->save($this->account, ['to' => 'carlos@cliente.com', 'subject' => 'x', 'html' => '<p>x</p>', 'attachments' => [UploadedFile::fake()->createWithContent('a.txt', 'hola')]], $this->user);
        $uid = $draft->uid;
        $path = $draft->attachments->first()->fullPath();

        $this->drafts()->discard($draft);

        $this->assertNull(EmailMessage::find($draft->id));
        $this->assertFileDoesNotExist($path);
        $this->assertSame([$uid], $this->imap->callsOf('delete')[0]['uids']);
        $this->assertSame(0, $this->folders['drafts']->fresh()->total_count);
    }
}
