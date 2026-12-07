<?php

namespace Tests\Feature\Mail\Core;

use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Services\Mail\ThreadResolver;

class CoreThreadBounceTest extends CoreTestCase
{
    public function test_hilo_por_in_reply_to_y_references(): void
    {
        $a = $this->account();
        $inbox = $this->folder($a);
        $sent = $this->folder($a, 'sent');

        $q = $this->import($a, $inbox, $this->fixture('plain.eml'), 1);
        $s = $this->import($a, $sent, $this->fixture('sent.eml'), 1, ['\\Seen']);
        $r = $this->import($a, $inbox, $this->fixture('reply.eml'), 2);

        $this->assertSame($q->thread_id, $s->thread_id);
        $this->assertSame($q->thread_id, $r->thread_id);
        $this->assertSame('sent-100@equiterm.test', $r->in_reply_to);
        $t = EmailThread::find($q->thread_id);
        $this->assertSame(3, $t->message_count);
        $this->assertSame(2, $t->unread_count);
        $this->assertSame('cotizar caldera de 100 cc', $t->normalized_subject);
        $this->assertSame($r->snippet, $t->snippet);
    }

    public function test_respuesta_importada_antes_que_el_original(): void
    {
        $a = $this->account();
        $inbox = $this->folder($a);
        $r = $this->import($a, $inbox, $this->fixture('reply.eml'), 2);
        $s = $this->import($a, $this->folder($a, 'sent'), $this->fixture('sent.eml'), 1);

        $this->assertSame($r->thread_id, $s->thread_id);
    }

    public function test_outlook_re_sin_encabezados_se_agrupa_por_asunto_y_participante(): void
    {
        $a = $this->account();
        $inbox = $this->folder($a);
        $q = $this->import($a, $inbox, $this->fixture('plain.eml'), 1);
        $o = $this->import($a, $inbox, $this->fixture('outlook-re.eml'), 2);

        $this->assertSame($q->thread_id, $o->thread_id);
    }

    public function test_mismo_asunto_de_otra_persona_o_generico_no_se_agrupa(): void
    {
        $a = $this->account();
        $inbox = $this->folder($a);
        $q = $this->import($a, $inbox, $this->fixture('plain.eml'), 1);
        $otro = str_replace('carlos@sigma-industrial.com', 'ana@otra.com', $this->fixture('outlook-re.eml'));
        $o = $this->import($a, $inbox, $otro, 2);
        $this->assertNotSame($q->thread_id, $o->thread_id);

        $this->assertFalse(ThreadResolver::isMeaningfulSubject(EmailThread::normalizeSubject('RE: Cotización')));
        $this->assertFalse(ThreadResolver::isMeaningfulSubject(''));
        $this->assertTrue(ThreadResolver::isMeaningfulSubject('cotizar caldera de 100 cc'));
    }

    public function test_rebote_dsn_marca_original_fallido_y_entra_a_su_hilo(): void
    {
        $a = $this->account();
        $sent = $this->folder($a, 'sent');
        $orig = new EmailMessage([
            'account_id' => $a->id, 'folder_id' => $sent->id, 'direction' => 'out', 'subject' => 'Cotizacion Equiterm',
            'to' => [['email' => 'cliente@dominio-malo.com', 'name' => null]], 'send_status' => 'sent', 'sent_at' => now()->subHour(), 'is_read' => true,
        ]);
        $orig->setMessageIdValue('sent-200@equiterm.test');
        $orig->save();
        app(ThreadResolver::class)->resolve($orig);

        $b = $this->import($a, $this->folder($a), $this->fixture('bounce.eml'), 9);

        $this->assertTrue($b->is_bounce);
        $this->assertSame('cliente@dominio-malo.com', $b->bounce_recipient);
        $this->assertSame('5.5.4', $b->bounce_status);
        $this->assertSame($orig->fresh()->thread_id, $b->thread_id);
        $this->assertFalse($b->has_attachments); // las partes DSN no se guardan como adjuntos
        $orig->refresh();
        $this->assertSame('failed', $orig->send_status);
        $this->assertSame('501 5.5.4 Invalid TO', $orig->send_error);
    }

    public function test_rebote_estilo_outlook_sin_dsn(): void
    {
        $a = $this->account();
        $raw = "Message-ID: <ndr-1@outlook.test>\r\nFrom: postmaster@outlook.test\r\nTo: administracion@equiterm.test\r\n"
            . "Subject: No se pudo entregar: Pedido 55\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
            . "No se pudo entregar a pepe@nada.test\r\nRemote Server returned '550 5.1.1 User unknown'\r\n";

        $b = $this->import($a, $this->folder($a), $raw, 3);

        $this->assertTrue($b->is_bounce);
        $this->assertSame('5.1.1', $b->bounce_status);
    }

    public function test_correo_normal_no_es_rebote(): void
    {
        $a = $this->account();
        $m = $this->import($a, $this->folder($a), $this->fixture('autoreply.eml'), 1);
        $this->assertFalse($m->is_bounce);
    }
}
