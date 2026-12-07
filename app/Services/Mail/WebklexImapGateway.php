<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailAccount;
use App\Services\Mail\Contracts\ImapGateway;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\IMAP;

/**
 * ImapGateway real sobre webklex/php-imap (protocolo de bajo nivel, por UID).
 *
 * Reutiliza una conexión por buzón durante la vida del objeto (una petición o un
 * comando de sincronización) y la obtiene de ImapConnector::client (agente CORE).
 */
class WebklexImapGateway implements ImapGateway
{
    /** @var array<int,Client> conexiones abiertas por id de buzón */
    private array $clients = [];

    public function append(EmailAccount $account, string $folderPath, string $rawMime, array $flags = []): ?int
    {
        $client = $this->client($account);
        // APPEND no requiere carpeta seleccionada; se usa la conexión directa para no listar carpetas.
        $response = $client->getConnection()->appendMessage($folderPath, $this->normalizeCrlf($rawMime), $flags ?: null)->validatedData();

        return $this->parseUid($response, 'APPENDUID', 2);
    }

    public function setFlags(EmailAccount $account, string $folderPath, array $uids, array $flags, bool $value = true): void
    {
        $uids = $this->cleanUids($uids);
        if (! $uids || ! $flags) {
            return;
        }
        $client = $this->client($account);
        $client->openFolder($folderPath, true);
        foreach ($uids as $uid) {
            $client->getConnection()->store($flags, $uid, null, $value ? '+' : '-', true, IMAP::ST_UID)->validatedData();
        }
    }

    public function move(EmailAccount $account, string $fromPath, array $uids, string $toPath): array
    {
        $uids = $this->cleanUids($uids);
        $out = [];
        if (! $uids) {
            return $out;
        }
        $client = $this->client($account);
        $client->openFolder($fromPath, true);
        $conn = $client->getConnection();

        foreach ($uids as $uid) {
            try {
                $res = $conn->moveMessage($toPath, $uid, null, IMAP::ST_UID)->validatedData();
            } catch (\Throwable) {
                // Servidor sin MOVE (RFC 6851): COPY + \Deleted + EXPUNGE.
                $client->openFolder($fromPath, true);
                $res = $conn->copyMessage($toPath, $uid, null, IMAP::ST_UID)->validatedData();
                $conn->store(['\\Deleted'], $uid, null, '+', true, IMAP::ST_UID)->validatedData();
                $conn->expunge()->validatedData();
            }
            // COPYUID <uidvalidity> <uids origen> <uids destino>
            $out[$uid] = $this->parseUid($res, 'COPYUID', 3);
        }

        return $out;
    }

    public function delete(EmailAccount $account, string $folderPath, array $uids): void
    {
        $uids = $this->cleanUids($uids);
        if (! $uids) {
            return;
        }
        $client = $this->client($account);
        $client->openFolder($folderPath, true);
        foreach ($uids as $uid) {
            $client->getConnection()->store(['\\Deleted'], $uid, null, '+', true, IMAP::ST_UID)->validatedData();
        }
        $client->getConnection()->expunge()->validatedData();
    }

    public function emptyFolder(EmailAccount $account, string $folderPath): void
    {
        $client = $this->client($account);
        $status = $client->openFolder($folderPath, true);
        if (isset($status['exists']) && (int) $status['exists'] === 0) {
            return;
        }
        $client->getConnection()->requestAndResponse('UID STORE', ['1:*', '+FLAGS.SILENT', '(\\Deleted)'], true)->validatedData();
        $client->getConnection()->expunge()->validatedData();
    }

    public function findUidByMessageId(EmailAccount $account, string $folderPath, string $messageId): ?int
    {
        $id = trim($messageId, " <>\t\r\n");
        if ($id === '') {
            return null;
        }
        $client = $this->client($account);
        $client->openFolder($folderPath, true);
        $data = $client->getConnection()->search(['HEADER', 'Message-ID', '"<' . addcslashes($id, '"\\') . '>"'], IMAP::ST_UID)->validatedData();
        $uids = [];
        foreach ((array) $data as $v) {
            if (is_scalar($v) && ctype_digit((string) $v)) {
                $uids[] = (int) $v;
            }
        }

        return $uids ? max($uids) : null;
    }

    public function disconnect(): void
    {
        foreach ($this->clients as $client) {
            try {
                $client->disconnect();
            } catch (\Throwable) {
            }
        }
        $this->clients = [];
    }

    public function __destruct()
    {
        $this->disconnect();
    }

    // ── Auxiliares ──────────────────────────────────────────────────────

    private function client(EmailAccount $account): Client
    {
        $key = (int) $account->id;
        if (isset($this->clients[$key]) && $this->clients[$key]->isConnected()) {
            return $this->clients[$key];
        }

        if (class_exists(ImapConnector::class) && method_exists(ImapConnector::class, 'client')) {
            // Sirve tanto si CORE lo definió estático como de instancia.
            $client = app(ImapConnector::class)->client($account);
        } else {
            $client = $this->fallbackClient($account);
        }

        return $this->clients[$key] = $client;
    }

    /** Conexión mínima por si ImapConnector (CORE) aún no existe. */
    private function fallbackClient(EmailAccount $account): Client
    {
        $enc = strtolower((string) $account->imap_encryption);
        $client = (new ClientManager())->make([
            'host'          => $account->imap_host,
            'port'          => (int) $account->imap_port,
            'encryption'    => in_array($enc, ['ssl', 'tls'], true) ? $enc : false,
            'validate_cert' => true,
            'username'      => $account->username,
            'password'      => (string) $account->password,
            'protocol'      => 'imap',
            'timeout'       => 30,
        ]);
        $client->connect();

        return $client;
    }

    /** Busca «[APPENDUID v uid]» / «[COPYUID v viejo nuevo]» en la respuesta y devuelve el UID nuevo. */
    private function parseUid(mixed $response, string $code, int $position): ?int
    {
        $text = $this->flatten($response);
        if (preg_match('/\[' . $code . '\s+(\d+)\s+([\d:,]+)(?:\s+([\d:,]+))?\]/i', $text, $m)) {
            $value = $m[$position] ?? null;
            if ($value !== null && ctype_digit($value)) {
                return (int) $value;
            }
        }

        return null;
    }

    private function flatten(mixed $value): string
    {
        if (is_array($value)) {
            return implode(' ', array_map(fn ($v) => $this->flatten($v), $value));
        }

        return is_scalar($value) ? (string) $value : '';
    }

    private function cleanUids(array $uids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $uids), fn ($u) => $u > 0)));
    }

    private function normalizeCrlf(string $raw): string
    {
        return preg_replace("/\r?\n/", "\r\n", $raw);
    }
}
