<?php

namespace Tests\Feature\Mail\Send;

use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Services\Mail\ImapActions;
use App\Services\Mail\MailSendException;

class ImapActionsTest extends SendTestCase
{
    private function actions(): ImapActions
    {
        return app(ImapActions::class);
    }

    public function test_marcar_leido_y_no_leido_actualiza_bd_contadores_e_imap(): void
    {
        $msg = $this->inbound();
        $this->assertSame(1, $this->folders['inbox']->fresh()->unread_count);

        $this->assertSame(1, $this->actions()->markRead($msg, true));
        $this->assertTrue($msg->fresh()->is_read);
        $this->assertSame(0, $this->folders['inbox']->fresh()->unread_count);
        $this->assertSame(0, $msg->thread->fresh()->unread_count);
        $call = $this->imap->callsOf('setFlags')[0];
        $this->assertSame(['INBOX', [$msg->uid], ['\\Seen'], true], [$call['folderPath'], $call['uids'], $call['flags'], $call['value']]);

        // Repetir no hace nada.
        $this->assertSame(0, $this->actions()->markRead($msg, true));
        $this->assertCount(1, $this->imap->callsOf('setFlags'));

        // Conversación completa como no leída.
        $this->assertSame(1, $this->actions()->markRead($msg->thread, false));
        $this->assertSame(1, $this->folders['inbox']->fresh()->unread_count);
        $this->assertFalse($this->imap->callsOf('setFlags')[1]['value']);
    }

    public function test_destacar_conversacion_marca_el_ultimo_y_quitar_desmarca_todos(): void
    {
        $first = $this->inbound(['sent_at' => now()->subDays(2)]);
        $second = $this->inbound(['sent_at' => now()->subDay()]);
        $second->update(['thread_id' => $first->thread_id]);
        $thread = EmailThread::find($first->thread_id);

        $this->actions()->star($thread, true);
        $this->assertFalse($first->fresh()->is_starred);
        $this->assertTrue($second->fresh()->is_starred);
        $this->assertTrue($thread->fresh()->is_starred);
        $this->assertSame(['\\Flagged'], $this->imap->callsOf('setFlags')[0]['flags']);

        $this->actions()->star($first, true);
        $this->actions()->star($thread, false);
        $this->assertSame(0, EmailMessage::where('is_starred', true)->count());
        $this->assertFalse($thread->fresh()->is_starred);
    }

    public function test_mover_cambia_carpeta_uid_y_contadores(): void
    {
        $msg = $this->inbound();
        $oldUid = $msg->uid;

        $this->assertSame(1, $this->actions()->move($msg, $this->folders['archive']));

        $msg->refresh();
        $this->assertSame($this->folders['archive']->id, $msg->folder_id);
        $this->assertNotNull($msg->uid);
        $this->assertNotSame($oldUid, $msg->uid);
        $call = $this->imap->callsOf('move')[0];
        $this->assertSame(['INBOX', [$oldUid], 'INBOX.Archive'], [$call['fromPath'], $call['uids'], $call['toPath']]);
        $this->assertSame([0, 0], [$this->folders['inbox']->fresh()->total_count, $this->folders['inbox']->fresh()->unread_count]);
        $this->assertSame([1, 1], [$this->folders['archive']->fresh()->total_count, $this->folders['archive']->fresh()->unread_count]);
    }

    public function test_papelera_y_luego_borrado_definitivo(): void
    {
        $msg = $this->inbound();
        $this->attachmentFor($msg);
        $path = $msg->attachments()->first()->fullPath();

        $this->actions()->trash($msg);
        $msg->refresh();
        $this->assertSame($this->folders['trash']->id, $msg->folder_id);
        $this->assertSame('INBOX.Trash', $this->imap->callsOf('move')[0]['toPath']);

        // Ya en la Papelera: se borra definitivamente.
        $uidInTrash = $msg->uid;
        $this->actions()->trash($msg);
        $this->assertNull(EmailMessage::find($msg->id));
        $this->assertFileDoesNotExist($path);
        $this->assertNull(EmailThread::find($msg->thread_id));
        $this->assertSame(['INBOX.Trash', [$uidInTrash]], [$this->imap->callsOf('delete')[0]['folderPath'], $this->imap->callsOf('delete')[0]['uids']]);
        $this->assertSame(0, $this->folders['trash']->fresh()->total_count);
    }

    public function test_restaurar_regresa_a_entrada_o_enviados(): void
    {
        $in = $this->inbound(['folder' => $this->folders['trash']]);
        $out = $this->inbound(['folder' => $this->folders['trash'], 'direction' => 'out', 'from_email' => 'administracion@equiterm.test', 'is_read' => true]);

        $this->assertSame(1, $this->actions()->restore($in));
        $this->assertSame(1, $this->actions()->restore($out));

        $this->assertSame($this->folders['inbox']->id, $in->fresh()->folder_id);
        $this->assertSame($this->folders['sent']->id, $out->fresh()->folder_id);
    }

    public function test_papelera_de_conversacion_mueve_todos_sus_mensajes(): void
    {
        $a = $this->inbound();
        $b = $this->inbound(['folder' => $this->folders['sent'], 'direction' => 'out', 'is_read' => true]);
        $b->update(['thread_id' => $a->thread_id]);

        $this->assertSame(2, $this->actions()->trash(EmailThread::find($a->thread_id)));
        $this->assertSame(2, EmailMessage::where('folder_id', $this->folders['trash']->id)->count());
    }

    public function test_vaciar_papelera_y_solo_papelera_o_spam(): void
    {
        $this->inbound(['folder' => $this->folders['trash']]);
        $this->inbound(['folder' => $this->folders['trash']]);

        $this->assertSame(2, $this->actions()->emptyFolder($this->folders['trash']));
        $this->assertSame(0, EmailMessage::count());
        $this->assertSame('INBOX.Trash', $this->imap->callsOf('emptyFolder')[0]['folderPath']);
        $this->assertSame(0, $this->folders['trash']->fresh()->total_count);

        $this->expectException(MailSendException::class);
        $this->actions()->emptyFolder($this->folders['inbox']);
    }

    public function test_si_imap_falla_se_conserva_el_cambio_local_y_se_reintenta(): void
    {
        $msg = $this->inbound();
        $this->imap->failing = true;

        $this->actions()->markRead($msg, true);
        $this->actions()->move($msg->fresh(), $this->folders['archive']);

        $this->assertTrue($msg->fresh()->is_read);
        $this->assertSame($this->folders['archive']->id, $msg->fresh()->folder_id);
        $this->assertNull($msg->fresh()->uid); // la sincronización lo encontrará por Message-ID
        $this->assertCount(2, $this->actions()->pendingOps($this->account));

        $this->imap->failing = false;
        $this->assertSame(2, $this->actions()->retryPendingOps($this->account));
        $this->assertCount(0, $this->actions()->pendingOps($this->account));
        $this->assertSame(['setFlags', 'move'], array_column($this->imap->calls, 'type'));
    }
}
