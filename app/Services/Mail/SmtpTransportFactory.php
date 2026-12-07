<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailAccount;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Transporte SMTP (Symfony Mailer) con las credenciales del buzón de «Gestión de correos».
 *
 * - ssl  → SMTPS implícito (465 en Hostinger).
 * - tls  → SMTP + STARTTLS (587).
 * - none → SMTP sin cifrado inicial (Symfony aún usa STARTTLS si el servidor lo ofrece).
 *
 * Gancho para pruebas (igual que `mail.lead_inbox_transport` en LeadMailService):
 * `config('mail.mailbox_transport')` puede ser
 *   - una instancia de TransportInterface → se usa tal cual;
 *   - un DSN de Symfony ("null://null", "smtp://…") → Transport::fromDsn;
 *   - el nombre de un transporte de Laravel ("array", "log") → mailer «mailbox» de Laravel
 *     (en pruebas: app('mail.manager')->mailer('mailbox')->getSymfonyTransport()->messages()).
 */
class SmtpTransportFactory
{
    public const TIMEOUT = 30;

    public function for(EmailAccount $account): TransportInterface
    {
        $override = config('mail.mailbox_transport');
        if ($override instanceof TransportInterface) {
            return $override;
        }
        if (is_string($override) && $override !== '' && $override !== 'smtp') {
            if (str_contains($override, '://')) {
                return Transport::fromDsn($override);
            }

            // Se reutiliza el mailer ya creado (no se purga) para que las pruebas vean todos los envíos.
            if (! is_array(config('mail.mailers.mailbox')) || config('mail.mailers.mailbox.transport') !== $override) {
                config(['mail.mailers.mailbox' => ['transport' => $override]]);
                Mail::purge('mailbox');
            }

            return Mail::mailer('mailbox')->getSymfonyTransport();
        }

        return $this->smtp($account);
    }

    /** Transporte SMTP real; se crea en cada envío para no reutilizar credenciales viejas. */
    public function smtp(EmailAccount $account): EsmtpTransport
    {
        $host = trim((string) $account->smtp_host);
        if ($host === '') {
            throw new MailSendException('El buzón no tiene servidor SMTP configurado. Revísalo en Integraciones > Correo.');
        }

        // Fuente única con «Probar conexión» (CORE): mismo transporte que ImapConnector::test.
        if (method_exists(ImapConnector::class, 'smtpTransport')) {
            $transport = app(ImapConnector::class)->smtpTransport($account);
            $this->localDomain($transport, $account);

            return $transport;
        }

        $encryption = strtolower(trim((string) $account->smtp_encryption));
        $port = (int) $account->smtp_port ?: match ($encryption) {
            'ssl'   => 465,
            'tls'   => 587,
            default => 25,
        };

        // tls=true solo para SSL implícito; con «tls» Symfony negocia STARTTLS al ver la capacidad.
        $transport = new EsmtpTransport($host, $port, $encryption === 'ssl');
        $transport->setUsername((string) ($account->username ?: $account->email));
        $transport->setPassword((string) $account->password);

        $this->localDomain($transport, $account);

        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout(self::TIMEOUT);
        }

        return $transport;
    }

    /** EHLO con el dominio del buzón (algunos servidores penalizan «localhost» / «[127.0.0.1]»). */
    private function localDomain(EsmtpTransport $transport, EmailAccount $account): void
    {
        $domain = Str::after((string) $account->email, '@');
        if ($domain !== '' && $domain !== (string) $account->email) {
            $transport->setLocalDomain($domain);
        }
    }
}
