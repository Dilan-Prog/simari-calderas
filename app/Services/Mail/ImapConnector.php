<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailAccount;
use App\Services\Mail\Imap\MailboxClient;
use App\Services\Mail\Imap\WebklexMailbox;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\IMAP;

/**
 * Conexión IMAP (webklex/php-imap, PHP puro) y prueba IMAP + SMTP de un buzón.
 *
 * Cifrado guardado en la cuenta: ssl | tls | none.
 *  - IMAP: ssl → TLS implícito (993); tls → STARTTLS (143), salvo en 993 donde es TLS implícito; none → sin cifrar.
 *  - SMTP: ssl → SMTPS (465); tls → STARTTLS (587); none → sin cifrar.
 */
class ImapConnector
{
    public const TIMEOUT = 30;

    public function __construct(private FolderRoleDetector $roles)
    {
    }

    /** Cliente webklex ya conectado y autenticado. */
    public function client(EmailAccount|array $account): Client
    {
        $cfg = $this->config($account);
        $manager = new ClientManager([
            'options' => [
                'fetch'       => IMAP::FT_PEEK,   // nunca marcar como leído al leer
                'fetch_order' => 'desc',
                'soft_fail'   => true,
                'uid_cache'   => true,
            ],
        ]);

        $client = $manager->make([
            'host'          => $cfg['imap_host'],
            'port'          => (int) $cfg['imap_port'],
            'encryption'    => self::imapEncryption($cfg['imap_encryption'] ?? 'ssl', (int) $cfg['imap_port']),
            'validate_cert' => true,
            'username'      => $cfg['username'],
            'password'      => $cfg['password'],
            'protocol'      => 'imap',
            'authentication' => null,
            'timeout'       => self::TIMEOUT,
        ]);

        return $client->connect();
    }

    /** Adaptador de solo lectura usado por la sincronización (reemplazable en pruebas). */
    public function mailbox(EmailAccount $account): MailboxClient
    {
        return new WebklexMailbox($this->client($account));
    }

    /**
     * Prueba IMAP (login + carpetas con su rol) y SMTP (EHLO + AUTH) con los datos
     * de la cuenta o del formulario (antes de guardar).
     *
     * @return array{ok:bool, message:string, folders:array, smtp_ok:bool, smtp_message:string}
     */
    public function test(EmailAccount|array $account): array
    {
        $result = ['ok' => false, 'message' => '', 'folders' => [], 'smtp_ok' => false, 'smtp_message' => ''];
        $cfg = $this->config($account);

        // IMAP
        $mailbox = null;
        try {
            $mailbox = new WebklexMailbox($this->client($cfg));
            foreach ($mailbox->folders() as $f) {
                $result['folders'][] = [
                    'path' => $f['path'],
                    'name' => $f['name'],
                    'role' => $this->roles->detect($f['name'], $f['attributes']),
                ];
            }
            $result['ok'] = true;
            $result['message'] = 'Conexión IMAP correcta: ' . count($result['folders']) . ' carpetas.';
        } catch (Throwable $e) {
            $result['message'] = 'IMAP: ' . self::friendlyError($e);
        } finally {
            $mailbox?->disconnect();
        }

        // SMTP
        try {
            $transport = $this->smtpTransport($cfg);
            $transport->start();
            $transport->stop();
            $result['smtp_ok'] = true;
            $result['smtp_message'] = 'Conexión SMTP correcta.';
        } catch (Throwable $e) {
            $result['smtp_message'] = 'SMTP: ' . self::friendlyError($e);
        }

        return $result;
    }

    /** Transporte SMTP con las credenciales del buzón (también útil para quien envía). */
    public function smtpTransport(EmailAccount|array $account): EsmtpTransport
    {
        $cfg = $this->config($account);
        $enc = strtolower((string) ($cfg['smtp_encryption'] ?? 'ssl'));
        $port = (int) ($cfg['smtp_port'] ?? 465);
        // ssl → TLS implícito (smtps, 465); tls/none → conexión normal (STARTTLS automático solo con tls).
        $transport = new EsmtpTransport($cfg['smtp_host'], $port, $enc === 'ssl' || ($enc === 'tls' && $port === 465));
        if ($enc === 'none' && method_exists($transport, 'setAutoTls')) {
            $transport->setAutoTls(false);
        }
        if ($enc === 'tls' && method_exists($transport, 'setRequireTls')) {
            $transport->setRequireTls(true);
        }
        $transport->setUsername($cfg['username']);
        $transport->setPassword($cfg['password']);
        $stream = $transport->getStream();
        if (method_exists($stream, 'setTimeout')) {
            $stream->setTimeout(self::TIMEOUT);
        }

        return $transport;
    }

    public static function imapEncryption(?string $enc, int $port): string|false
    {
        return match (strtolower((string) $enc)) {
            'ssl'   => 'ssl',
            'tls'   => $port === 993 ? 'tls' : 'starttls',
            default => false,
        };
    }

    /** Mensaje en español para los fallos más comunes. */
    public static function friendlyError(Throwable $e): string
    {
        $chain = [];
        for ($x = $e; $x; $x = $x->getPrevious()) {
            $chain[] = get_class($x) . ': ' . $x->getMessage();
        }
        $all = strtolower(implode(' | ', $chain));

        return match (true) {
            str_contains($all, 'authfailed') || str_contains($all, 'authentication failed') || str_contains($all, 'authenticationfailed')
                || str_contains($all, 'invalid credentials') || str_contains($all, '535') || str_contains($all, 'login failed')
                || str_contains($all, 'expected response code "235"') => 'Usuario o contraseña incorrectos.',
            str_contains($all, 'timed out') || str_contains($all, 'timeout') => 'El servidor no respondió a tiempo (tiempo de espera agotado). Revise servidor y puerto.',
            str_contains($all, 'connection refused') => 'El servidor rechazó la conexión. Revise servidor, puerto y cifrado.',
            str_contains($all, 'getaddrinfo') || str_contains($all, 'name or service not known') || str_contains($all, 'no such host')
                || str_contains($all, 'php_network_getaddresses') => 'No se encontró el servidor. Revise el nombre del servidor.',
            str_contains($all, 'certificate') || str_contains($all, 'ssl operation failed') || str_contains($all, 'ssl3_')
                || str_contains($all, 'wrong version number') => 'Error de cifrado/certificado. Revise el tipo de cifrado y el puerto.',
            str_contains($all, 'connection') => 'No se pudo conectar con el servidor. Revise servidor, puerto y cifrado.',
            default => 'Error: ' . $e->getMessage(),
        };
    }

    /** Normaliza cuenta o arreglo del formulario a un arreglo de configuración. */
    private function config(EmailAccount|array $account): array
    {
        if ($account instanceof EmailAccount) {
            return [
                'imap_host' => $account->imap_host, 'imap_port' => $account->imap_port, 'imap_encryption' => $account->imap_encryption,
                'smtp_host' => $account->smtp_host, 'smtp_port' => $account->smtp_port, 'smtp_encryption' => $account->smtp_encryption,
                'username'  => $account->username ?: $account->email, 'password' => (string) $account->password,
            ];
        }

        return [
            'imap_host'       => $account['imap_host'] ?? 'imap.hostinger.com',
            'imap_port'       => (int) ($account['imap_port'] ?? 993),
            'imap_encryption' => $account['imap_encryption'] ?? 'ssl',
            'smtp_host'       => $account['smtp_host'] ?? 'smtp.hostinger.com',
            'smtp_port'       => (int) ($account['smtp_port'] ?? 465),
            'smtp_encryption' => $account['smtp_encryption'] ?? 'ssl',
            'username'        => ($account['username'] ?? '') ?: ($account['email'] ?? ''),
            'password'        => (string) ($account['password'] ?? ''),
        ];
    }
}
