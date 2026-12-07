<?php

namespace Tests\Feature\Mail\Core;

use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Services\Mail\AttachmentStore;

class CoreImporterTest extends CoreTestCase
{
    public function test_importa_correo_de_texto_plano(): void
    {
        $a = $this->account();
        $inbox = $this->folder($a);

        $m = $this->import($a, $inbox, $this->fixture('plain.eml'), 10, []);

        $this->assertSame('plain-001@sigma-industrial.com', $m->message_id);
        $this->assertSame(sha1('plain-001@sigma-industrial.com'), $m->message_id_hash);
        $this->assertSame('carlos@sigma-industrial.com', $m->from_email);
        $this->assertSame('Carlos Herrera', $m->from_name);
        $this->assertSame([['email' => 'administracion@equiterm.test', 'name' => 'Administracion']], $m->to);
        $this->assertSame('Cotizar caldera de 100 CC', $m->subject);
        $this->assertStringContainsString('Querétaro', $m->text_body);
        $this->assertNull($m->html_body);
        $this->assertStringStartsWith('Hola, buen día. Necesito una cotización', $m->snippet);
        $this->assertSame('in', $m->direction);
        $this->assertFalse($m->is_read);
        $this->assertSame('2026-12-01 16:15', $m->sent_at->copy()->utc()->format('Y-m-d H:i'));
        $this->assertNotNull($m->thread_id);
        $this->assertSame(1, $m->thread->message_count);
        $this->assertSame(1, $m->thread->unread_count);
    }

    public function test_html_con_imagen_incrustada_y_pdf(): void
    {
        $a = $this->account();
        $m = $this->import($a, $this->folder($a), $this->fixture('html-inline-pdf.eml'), 11, ['\\Seen']);

        $this->assertSame('María López', $m->from_name);
        $this->assertSame('Lista de precios diciembre', $m->subject);
        $this->assertStringContainsString('<b>lista de precios</b>', $m->html_body);
        $this->assertSame('Adjuntamos la lista de precios.', trim($m->text_body));
        $this->assertTrue($m->is_read);
        $this->assertTrue($m->has_attachments);
        $this->assertSame([['email' => 'compras@equiterm.test', 'name' => 'Compras']], $m->cc);

        $atts = $m->attachments()->orderBy('id')->get();
        $this->assertCount(2, $atts);
        [$logo, $pdf] = [$atts[0], $atts[1]];
        $this->assertTrue($logo->is_inline);
        $this->assertSame('logo123@proveedora.mx', $logo->content_id);
        $this->assertSame('image/png', $logo->mime);
        $this->assertFalse($pdf->is_inline);
        $this->assertSame('Lista de precios Diciembre.pdf', $pdf->filename);
        $this->assertSame('application/pdf', $pdf->mime);
        $this->assertMatchesRegularExpression('#^mail-attachments/\d{4}/\d{2}/' . $m->id . '/lista-de-precios-diciembre\.pdf$#', $pdf->path);
        $this->assertStringStartsWith($this->uploads, $pdf->fullPath());
        $this->assertStringStartsWith('%PDF', app(AttachmentStore::class)->get($pdf));
    }

    public function test_asunto_y_cuerpo_iso_8859_1(): void
    {
        $a = $this->account();
        $m = $this->import($a, $this->folder($a), $this->fixture('iso-8859-1.eml'), 12);

        $this->assertSame('Información de calentador baño', $m->subject);
        $this->assertSame('José Núñez', $m->from_name);
        $this->assertStringContainsString('¿podrían enviarme información', $m->text_body);
    }

    public function test_es_idempotente_por_carpeta_y_uid_y_actualiza_flags(): void
    {
        $a = $this->account();
        $inbox = $this->folder($a);
        $raw = $this->fixture('plain.eml');

        $first = $this->import($a, $inbox, $raw, 10, []);
        $again = $this->import($a, $inbox, $raw, 10, ['\\Seen', '\\Flagged']);

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, EmailMessage::count());
        $this->assertTrue($again->fresh()->is_read);
        $this->assertTrue($again->fresh()->is_starred);
        $this->assertSame(0, $again->thread->fresh()->unread_count);
    }

    public function test_correo_movido_actualiza_carpeta_sin_duplicar(): void
    {
        $a = $this->account();
        $inbox = $this->folder($a);
        $archive = $this->folder($a, 'archive');
        $m = $this->import($a, $inbox, $this->fixture('html-inline-pdf.eml'), 5);
        $m->forceFill(['is_deleted' => true])->save(); // la sincronización vio que ya no está en INBOX

        $moved = $this->import($a, $archive, $this->fixture('html-inline-pdf.eml'), 77, ['\\Seen']);

        $this->assertSame($m->id, $moved->id);
        $this->assertSame($archive->id, $moved->folder_id);
        $this->assertSame(77, $moved->uid);
        $this->assertFalse($moved->is_deleted);
        $this->assertSame(1, EmailMessage::count());
        $this->assertSame(2, EmailAttachment::count());
    }

    public function test_copia_viva_en_otra_carpeta_se_guarda_aparte_en_el_mismo_hilo(): void
    {
        $a = $this->account();
        $sent = $this->folder($a, 'sent');
        $inbox = $this->folder($a);
        $raw = $this->fixture('sent.eml');

        $s = $this->import($a, $sent, $raw, 1, ['\\Seen']);
        $i = $this->import($a, $inbox, $raw, 2, []);

        $this->assertNotSame($s->id, $i->id);
        $this->assertSame($s->thread_id, $i->thread_id);
        $this->assertSame('out', $s->direction);
        $this->assertSame('out', $i->direction); // remitente = la cuenta
    }

    public function test_fila_sin_uid_de_la_misma_carpeta_se_completa(): void
    {
        $a = $this->account();
        $sent = $this->folder($a, 'sent');
        // Enviado desde el sistema: existe antes de que la sincronización vea la copia en Enviados.
        $local = new EmailMessage(['account_id' => $a->id, 'folder_id' => $sent->id, 'direction' => 'out', 'subject' => 'x', 'send_status' => 'sent', 'is_read' => true]);
        $local->setMessageIdValue('<sent-100@equiterm.test>');
        $local->save();

        $m = $this->import($a, $sent, $this->fixture('sent.eml'), 40, ['\\Seen']);

        $this->assertSame($local->id, $m->id);
        $this->assertSame(40, $m->uid);
        $this->assertSame(1, EmailMessage::count());
    }

    public function test_enviados_y_borradores_son_salientes_y_leidos(): void
    {
        $a = $this->account();
        $sent = $this->import($a, $this->folder($a, 'sent'), $this->fixture('sent.eml'), 1, []);
        $draft = $this->import($a, $this->folder($a, 'drafts'), $this->fixture('outlook-re.eml'), 1, []);

        $this->assertSame('out', $sent->direction);
        $this->assertTrue($sent->is_read);
        $this->assertSame([['email' => 'carlos@sigma-industrial.com', 'name' => 'Carlos Herrera']], $sent->to);
        $this->assertTrue($draft->is_draft);
        $this->assertSame('out', $draft->direction);
    }

    public function test_adjunto_demasiado_grande_se_registra_sin_archivo(): void
    {
        $a = $this->account();
        $big = str_repeat('A', 26 * 1024 * 1024);
        $raw = "Message-ID: <big@x.test>\r\nFrom: a@x.test\r\nTo: administracion@equiterm.test\r\nSubject: Grande\r\nMIME-Version: 1.0\r\n"
            . "Content-Type: multipart/mixed; boundary=B\r\n\r\n--B\r\nContent-Type: text/plain\r\n\r\nhola\r\n--B\r\n"
            . "Content-Type: application/octet-stream; name=big.bin\r\nContent-Disposition: attachment; filename=big.bin\r\n\r\n" . $big . "\r\n--B--\r\n";

        $m = $this->import($a, $this->folder($a), $raw, 1);
        $att = $m->attachments()->first();

        $this->assertSame('big.bin', $att->filename);
        $this->assertNull($att->path);
        $this->assertTrue($m->has_attachments);
    }

    public function test_sin_message_id_genera_uno_estable(): void
    {
        $a = $this->account();
        $inbox = $this->folder($a);
        $raw = preg_replace('/^Message-ID: .*\n/m', '', $this->fixture('plain.eml'));

        $m1 = $this->import($a, $inbox, $raw, null);
        $m2 = $this->import($a, $inbox, $raw, null);

        $this->assertStringStartsWith('sin-id-', $m1->message_id);
        $this->assertSame($m1->id, $m2->id);
        $this->assertSame(1, EmailThread::count());
    }

    public function test_nombre_de_adjunto_seguro(): void
    {
        $this->assertSame('mi-factura.pdf', AttachmentStore::safeName('../../Mi Factura?.pdf'));
        $this->assertSame('shell.php.txt', AttachmentStore::safeName('shell.php'));
        $this->assertSame('adjunto', AttachmentStore::safeName(''));
    }
}
