<?php

namespace Tests\Feature\Mail\Send;

use App\Models\Mail\EmailAttachment;
use App\Models\Mail\EmailMessage;
use App\Services\Mail\ImapActions;
use App\Services\Mail\MailDraftService;
use App\Services\Mail\MailSender;
use App\Services\Mail\MailSendException;
use App\Services\Mail\MimeBuilder;
use App\Services\Mail\SmtpTransportFactory;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

class MailSenderTest extends SendTestCase
{
    private function sender(): MailSender
    {
        return app(MailSender::class);
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'to'      => [['email' => 'Carlos@Cliente.com', 'name' => 'Carlos Herrera']],
            'cc'      => ['compras@cliente.com'],
            'bcc'     => 'auditoria@equiterm.test',
            'subject' => 'Propuesta de caldera',
            'html'    => '<p>Buenas tardes, le comparto la <b>propuesta</b>.</p>',
        ], $over);
    }

    public function test_envia_correo_nuevo_con_encabezados_firma_y_copia_en_enviados(): void
    {
        $msg = $this->sender()->send($this->account, $this->payload(), $this->user);

        $email = $this->lastEmail();
        $this->assertSame('administracion@equiterm.test', $email->getFrom()[0]->getAddress());
        $this->assertSame('Equiterm Industries', $email->getFrom()[0]->getName());
        $this->assertSame('administracion@equiterm.test', $email->getReplyTo()[0]->getAddress());
        $this->assertSame('carlos@cliente.com', $email->getTo()[0]->getAddress());
        $this->assertSame('compras@cliente.com', $email->getCc()[0]->getAddress());
        $this->assertSame('auditoria@equiterm.test', $email->getBcc()[0]->getAddress());
        $this->assertSame('Propuesta de caldera', $email->getSubject());
        $this->assertStringContainsString('Equipo Equiterm', $email->getHtmlBody());
        $this->assertSame(1, substr_count($email->getHtmlBody(), MimeBuilder::SIGNATURE_MARKER));
        $this->assertStringContainsString('Buenas tardes, le comparto la propuesta.', $email->getTextBody());
        $this->assertStringContainsString('Equipo Equiterm', $email->getTextBody());
        $this->assertFalse($email->getHeaders()->has('In-Reply-To'));

        // Message-ID propio con el dominio del buzón, igual al guardado.
        $mid = $email->getHeaders()->get('Message-ID')->getBodyAsString();
        $this->assertMatchesRegularExpression('/^<[0-9a-f-]{36}@equiterm\.test>$/', $mid);
        $this->assertSame(trim($mid, '<>'), $msg->message_id);
        $this->assertSame(EmailMessage::hashMessageId($mid), $msg->message_id_hash);

        // El sobre SMTP incluye CCO aunque el encabezado no viaje.
        $envelope = $this->sentMessages()[0]->getEnvelope();
        $this->assertEqualsCanonicalizing(['carlos@cliente.com', 'compras@cliente.com', 'auditoria@equiterm.test'], array_map(fn ($a) => $a->getAddress(), $envelope->getRecipients()));

        // BD
        $this->assertSame('sent', $msg->send_status);
        $this->assertNull($msg->send_error);
        $this->assertSame('out', $msg->direction);
        $this->assertTrue($msg->is_read);
        $this->assertSame($this->folders['sent']->id, $msg->folder_id);
        $this->assertSame($this->user->id, $msg->sent_by_user_id);
        $this->assertNotNull($msg->thread_id);
        $this->assertSame(1, $msg->thread->message_count);
        $this->assertSame('Buenas tardes, le comparto la propuesta.', $msg->snippet);
        $this->assertSame([['email' => 'carlos@cliente.com', 'name' => 'Carlos Herrera']], $msg->to);
        $this->assertSame(1, $this->folders['sent']->fresh()->total_count);

        // Copia en Enviados con \Seen, conservando la CCO, y UID registrado.
        $appends = $this->imap->callsOf('append');
        $this->assertCount(1, $appends);
        $this->assertSame('INBOX.Sent', $appends[0]['folderPath']);
        $this->assertSame(['\\Seen'], $appends[0]['flags']);
        $this->assertStringContainsString('Bcc: auditoria@equiterm.test', $appends[0]['raw']);
        $this->assertStringContainsString($mid, $appends[0]['raw']);
        $this->assertNotNull($msg->uid);
    }

    public function test_responder_arma_hilo_asunto_re_cita_y_marca_respondido(): void
    {
        $orig = $this->inbound(['message_id' => '<orig-1@cliente.com>', 'references' => 'first@cliente.com prev@cliente.com', 'cc' => [['email' => 'ventas@cliente.com', 'name' => null]]]);

        $msg = $this->sender()->send($this->account, $this->payload(['subject' => '', 'cc' => [], 'bcc' => [], 'in_reply_to_message_id' => $orig->id]), $this->user);

        $email = $this->lastEmail();
        $headers = $email->getHeaders();
        $this->assertSame('RE: Cotizar caldera', $email->getSubject());
        $this->assertSame('<orig-1@cliente.com>', $headers->get('In-Reply-To')->getBodyAsString());
        $this->assertSame('<first@cliente.com> <prev@cliente.com> <orig-1@cliente.com>', $headers->get('References')->getBodyAsString());

        $html = $email->getHtmlBody();
        $this->assertStringContainsString('<b>De:</b> Carlos Herrera &lt;carlos@cliente.com&gt;', $html);
        $this->assertStringContainsString('<b>Enviado:</b>', $html);
        $this->assertStringContainsString('<b>Para:</b>', $html);
        $this->assertStringContainsString('<b>CC:</b> ventas@cliente.com', $html);
        $this->assertStringContainsString('<b>Asunto:</b> Cotizar caldera', $html);
        $this->assertStringContainsString('Necesito una caldera de 50 HP', $html);
        $this->assertStringNotContainsString('<script', $html);
        // La firma va antes de la cita.
        $this->assertLessThan(strpos($html, MimeBuilder::QUOTE_MARKER), strpos($html, MimeBuilder::SIGNATURE_MARKER));

        $this->assertSame($orig->thread_id, $msg->thread_id);
        $this->assertSame('orig-1@cliente.com', $msg->in_reply_to);
        $this->assertSame(2, $msg->thread->fresh()->message_count);
        $this->assertTrue($orig->fresh()->is_answered);
        $flags = $this->imap->callsOf('setFlags');
        $this->assertSame(['\\Answered'], $flags[0]['flags']);
        $this->assertSame([$orig->uid], $flags[0]['uids']);
        $this->assertSame('INBOX', $flags[0]['folderPath']);
    }

    public function test_responder_no_duplica_prefijo_ni_firma_y_limita_references(): void
    {
        $refs = implode(' ', array_map(fn ($i) => "r$i@x.com", range(1, 30)));
        $orig = $this->inbound(['subject' => 'Re: Cotizar caldera', 'references' => $refs]);
        $html = '<p>Hola</p><div class="mail-signature">' . MimeBuilder::SIGNATURE_MARKER . 'Firma editada</div>';

        $this->sender()->send($this->account, $this->payload(['subject' => 'Re: Cotizar caldera', 'html' => $html, 'in_reply_to_message_id' => $orig->id]), $this->user);

        $email = $this->lastEmail();
        $this->assertSame('Re: Cotizar caldera', $email->getSubject());
        $this->assertStringNotContainsString('Equipo Equiterm', $email->getHtmlBody());
        $this->assertSame(1, substr_count($email->getHtmlBody(), MimeBuilder::SIGNATURE_MARKER));
        $refs = $email->getHeaders()->get('References')->getBodyAsString();
        preg_match_all('/<[^>]+>/', $refs, $m);
        $this->assertCount(MimeBuilder::MAX_REFERENCES, $m[0]);
        $this->assertSame('<r1@x.com>', $m[0][0]);
        $this->assertSame('<' . $orig->message_id . '>', end($m[0]));
    }

    public function test_reenviar_con_prefijo_rv_adjuntos_existentes_y_subidos(): void
    {
        $orig = $this->inbound(['subject' => 'Ficha técnica', 'has_attachments' => true]);
        $att = $this->attachmentFor($orig, 'ficha.pdf', '%PDF-1.4 ficha original');
        $upload = UploadedFile::fake()->createWithContent('plano.dwg', 'contenido del plano');

        $msg = $this->sender()->send($this->account, $this->payload([
            'forward_of_message_id' => $orig->id,
            'subject'               => '',
            'keep_attachment_ids'   => [$att->id],
            'attachments'           => [$upload],
        ]), $this->user);

        $email = $this->lastEmail();
        $this->assertSame('RV: Ficha técnica', $email->getSubject());
        $this->assertFalse($email->getHeaders()->has('In-Reply-To'));
        $this->assertStringContainsString('<b>Asunto:</b> Ficha técnica', $email->getHtmlBody());
        $names = array_map(fn ($p) => $p->getFilename(), $email->getAttachments());
        $this->assertEqualsCanonicalizing(['ficha.pdf', 'plano.dwg'], $names);

        // Copias propias de los adjuntos (no se comparte el archivo del original).
        $this->assertTrue($msg->has_attachments);
        $this->assertCount(2, $msg->attachments);
        foreach ($msg->attachments as $copy) {
            $this->assertFileExists($copy->fullPath());
            $this->assertNotSame($att->path, $copy->path);
        }
        $this->assertSame('%PDF-1.4 ficha original', file_get_contents($msg->attachments->firstWhere('filename', 'ficha.pdf')->fullPath()));
        $this->assertFalse($orig->fresh()->is_answered);
    }

    public function test_rechaza_destinatario_con_acento_antes_de_la_arroba(): void
    {
        try {
            $this->sender()->send($this->account, $this->payload(['to' => [['email' => 'facturación@cliente.com']]]), $this->user);
            $this->fail('Debió rechazar el destinatario');
        } catch (MailSendException $e) {
            $this->assertStringContainsString('facturación@cliente.com', $e->getMessage());
            $this->assertStringContainsString('acentos', $e->getMessage());
            $this->assertStringContainsString('facturacion@cliente.com', $e->getMessage());
        }
        $this->assertSame(0, EmailMessage::count());
        $this->assertCount(0, $this->sentMessages());
    }

    public function test_rechaza_correos_invalidos_y_sin_destinatarios(): void
    {
        foreach ([['cc' => ['no-es-correo']], ['to' => [], 'cc' => [], 'bcc' => []], ['bcc' => 'a@b']] as $over) {
            try {
                $this->sender()->send($this->account, $this->payload($over), $this->user);
                $this->fail('Debió rechazar: ' . json_encode($over));
            } catch (MailSendException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertSame(0, EmailMessage::count());

        // Dominio con acentos (IDN) sí es válido: se manda en punycode.
        $this->assertNull(MailSender::addressError('ventas@compañía.mx'));
    }

    public function test_rechaza_adjuntos_de_mas_de_25_mb(): void
    {
        $big = UploadedFile::fake()->create('enorme.zip', 26 * 1024);

        $this->expectException(MailSendException::class);
        $this->expectExceptionMessage('máximo por correo es 25 MB');

        $this->sender()->send($this->account, $this->payload(['attachments' => [$big]]), $this->user);
    }

    public function test_si_falla_el_smtp_queda_failed_con_el_error(): void
    {
        config(['mail.mailbox_transport' => new class implements TransportInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                throw new TransportException('Expected response code "250" but got code "550", with message "550 5.1.1 Recipient address rejected".');
            }

            public function __toString(): string
            {
                return 'failing://';
            }
        }]);

        try {
            $this->sender()->send($this->account, $this->payload(), $this->user);
            $this->fail('Debió fallar');
        } catch (MailSendException $e) {
            $this->assertStringStartsWith('No se pudo enviar el correo:', $e->getMessage());
            $this->assertStringContainsString('rechazó un destinatario', $e->getMessage());
        }

        $msg = EmailMessage::sole();
        $this->assertSame('failed', $msg->send_status);
        $this->assertStringContainsString('550', $msg->send_error);
        $this->assertNull($msg->uid);
        $this->assertCount(0, $this->imap->callsOf('append'));
    }

    public function test_si_falla_la_copia_en_enviados_el_envio_no_falla_y_se_reintenta(): void
    {
        $this->imap->failing = true;

        $msg = $this->sender()->send($this->account, $this->payload(), $this->user);

        $this->assertCount(1, $this->sentMessages());
        $this->assertSame('sent', $msg->send_status);
        $this->assertSame(ImapActions::PENDING_APPEND_NOTE, $msg->send_error);
        $this->assertNull($msg->uid);

        $this->imap->failing = false;
        $this->assertSame(1, app(ImapActions::class)->retryPendingAppends($this->account));

        $msg->refresh();
        $this->assertNull($msg->send_error);
        $this->assertNotNull($msg->uid);
        $this->assertSame('INBOX.Sent', $this->imap->callsOf('append')[0]['folderPath']);
        $this->assertSame(0, app(ImapActions::class)->retryPendingAppends($this->account));
    }

    public function test_sin_appenduid_busca_el_uid_por_message_id(): void
    {
        $this->imap->reportUids = false;

        $msg = $this->sender()->send($this->account, $this->payload(), $this->user);

        $this->assertNotNull($msg->uid);
        $this->assertCount(1, $this->imap->callsOf('find'));
    }

    public function test_enviar_un_borrador_lo_descarta_y_usa_su_hilo(): void
    {
        $draft = app(MailDraftService::class)->save($this->account, $this->payload(), $this->user);
        $draftUid = $draft->uid;
        $this->assertNotNull($draftUid);

        $msg = $this->sender()->send($this->account, $this->payload(['draft_id' => $draft->id]), $this->user);

        $this->assertNull(EmailMessage::find($draft->id));
        $this->assertSame($draft->thread_id, $msg->thread_id);
        $this->assertSame(1, $msg->thread->fresh()->message_count);
        $deletes = $this->imap->callsOf('delete');
        $this->assertSame('INBOX.Drafts', end($deletes)['folderPath']);
        $this->assertSame([$draftUid], end($deletes)['uids']);
        // Solo una firma aunque el borrador ya la trajera.
        $this->assertSame(1, substr_count($this->lastEmail()->getHtmlBody(), 'Equipo Equiterm'));
    }

    public function test_factory_smtp_segun_cifrado(): void
    {
        config(['mail.mailbox_transport' => null]);
        $factory = app(SmtpTransportFactory::class);

        $ssl = $factory->for($this->account);
        $this->assertInstanceOf(EsmtpTransport::class, $ssl);
        $this->assertTrue($ssl->getStream()->isTLS());
        $this->assertSame('administracion@equiterm.test', $ssl->getUsername());
        $this->assertSame('secreta-123', $ssl->getPassword());

        $this->account->update(['smtp_encryption' => 'tls', 'smtp_port' => 587]);
        $tls = $factory->for($this->account->fresh());
        $this->assertFalse($tls->getStream()->isTLS()); // STARTTLS tras EHLO
        $this->assertSame(587, $tls->getStream()->getPort());
    }
}
