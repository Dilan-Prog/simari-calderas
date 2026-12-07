<?php

namespace App\Services\Mail\Imap;

use DateTimeInterface;
use RuntimeException;
use Webklex\PHPIMAP\Client;

/**
 * MailboxClient sobre webklex/php-imap (protocolo IMAP en PHP puro, sin ext-imap).
 *
 * Usa el protocolo de bajo nivel para ser eficiente y no tocar el estado de los
 * correos: EXAMINE (carpeta en solo lectura) y FETCH BODY.PEEK[] (no pone \Seen).
 */
class WebklexMailbox implements MailboxClient
{
    /** Mensajes por FETCH: equilibra viajes al servidor y memoria. */
    private const FETCH_CHUNK = 25;

    private ?string $examined = null;

    public function __construct(private Client $client)
    {
    }

    public function client(): Client
    {
        return $this->client;
    }

    public function folders(): array
    {
        $this->client->checkConnection();
        $items = $this->client->getConnection()->folders('', '*')->validatedData();
        $out = [];
        foreach ((array) $items as $path => $item) {
            $flags = array_map('strval', (array) ($item['flags'] ?? []));
            $delimiter = isset($item['delimiter']) && is_string($item['delimiter']) ? $item['delimiter'] : null;
            $decoded = self::decodeUtf7((string) $path);
            $lower = array_map('strtolower', $flags);
            $out[] = [
                'path'       => (string) $path,
                'name'       => $decoded,
                'delimiter'  => $delimiter,
                'attributes' => $flags,
                'selectable' => ! in_array('\\noselect', $lower, true) && ! in_array('\\nonexistent', $lower, true),
            ];
        }

        return $out;
    }

    public function status(string $path): array
    {
        $this->client->checkConnection();
        $s = $this->client->getConnection()->folderStatus($path, ['MESSAGES', 'UNSEEN', 'UIDNEXT', 'UIDVALIDITY'])->validatedData();

        return [
            'messages'    => (int) ($s['messages'] ?? 0),
            'unseen'      => isset($s['unseen']) ? (int) $s['unseen'] : null,
            'uidnext'     => isset($s['uidnext']) ? (int) $s['uidnext'] : null,
            'uidvalidity' => isset($s['uidvalidity']) ? (int) $s['uidvalidity'] : null,
        ];
    }

    public function searchUids(string $path, ?DateTimeInterface $since = null): array
    {
        $this->examine($path);
        $params = $since ? ['SINCE', $since->format('d-M-Y')] : ['ALL'];
        $data = $this->client->getConnection()->search($params)->setCanBeEmpty(true)->validatedData();

        $uids = [];
        foreach ((array) $data as $v) {
            if (is_scalar($v) && ctype_digit((string) $v)) {
                $uids[] = (int) $v;
            }
        }
        sort($uids);

        return $uids;
    }

    public function fetchMessages(string $path, array $uids): array
    {
        $this->examine($path);
        $out = [];
        foreach (array_chunk(array_values($uids), self::FETCH_CHUNK) as $chunk) {
            $res = $this->client->getConnection()->fetch(['UID', 'FLAGS', 'BODY.PEEK[]'], $chunk)->setCanBeEmpty(true)->validatedData();
            foreach ((array) $res as $uid => $data) {
                if (! is_array($data)) {
                    continue;
                }
                $raw = null;
                foreach ($data as $k => $v) {
                    if (is_string($k) && str_starts_with(strtoupper($k), 'BODY[') && is_string($v)) {
                        $raw = $v;
                    }
                }
                if ($raw === null) {
                    continue;
                }
                $out[(int) $uid] = ['raw' => $raw, 'flags' => array_map('strval', (array) ($data['FLAGS'] ?? []))];
            }
        }

        return $out;
    }

    public function fetchFlagsFrom(string $path, int $fromUid): array
    {
        $this->examine($path);
        $res = $this->client->getConnection()->fetch(['UID', 'FLAGS'], max(1, $fromUid), INF)->setCanBeEmpty(true)->validatedData();
        $out = [];
        foreach ((array) $res as $uid => $data) {
            if ((int) $uid >= $fromUid && is_array($data)) {
                $out[(int) $uid] = array_map('strval', (array) ($data['FLAGS'] ?? []));
            }
        }

        return $out;
    }

    public function disconnect(): void
    {
        try {
            $this->client->disconnect();
        } catch (\Throwable) {
            // sin conexión: nada que cerrar
        }
    }

    /** EXAMINE (solo lectura) una vez por carpeta. */
    private function examine(string $path): void
    {
        if ($this->examined === $path) {
            return;
        }
        $this->client->checkConnection();
        $r = $this->client->getConnection()->examineFolder($path);
        if ($r->failed()) {
            throw new RuntimeException('No se pudo abrir la carpeta ' . $path);
        }
        // El cliente de webklex no sabe de este EXAMINE: que vuelva a seleccionar si se reutiliza.
        $this->client->setActiveFolder(null);
        $this->examined = $path;
    }

    public static function decodeUtf7(string $path): string
    {
        if (! str_contains($path, '&')) {
            return $path;
        }
        $decoded = @mb_convert_encoding($path, 'UTF-8', 'UTF7-IMAP');

        return is_string($decoded) && $decoded !== '' ? $decoded : $path;
    }
}
