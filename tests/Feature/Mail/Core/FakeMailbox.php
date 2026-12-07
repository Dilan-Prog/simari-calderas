<?php

namespace Tests\Feature\Mail\Core;

use App\Services\Mail\Imap\MailboxClient;
use DateTimeInterface;

/** Buzón IMAP en memoria para probar MailSyncService sin servidor. */
class FakeMailbox implements MailboxClient
{
    /** @var array<string, array{attributes:array, uidvalidity:int, messages:array<int, array{raw:string, flags:array}>}> */
    public array $folders = [];

    public int $fetchCalls = 0;

    public function addFolder(string $path, array $attributes = [], int $uidvalidity = 1): void
    {
        $this->folders[$path] = ['attributes' => $attributes, 'uidvalidity' => $uidvalidity, 'messages' => []];
    }

    public function add(string $path, int $uid, string $raw, array $flags = []): void
    {
        $this->folders[$path]['messages'][$uid] = ['raw' => $raw, 'flags' => $flags];
    }

    public function folders(): array
    {
        $out = [];
        foreach ($this->folders as $path => $f) {
            $out[] = ['path' => $path, 'name' => $path, 'delimiter' => '.', 'attributes' => $f['attributes'], 'selectable' => true];
        }

        return $out;
    }

    public function status(string $path): array
    {
        $m = $this->folders[$path]['messages'];

        return [
            'messages'    => count($m),
            'unseen'      => count(array_filter($m, fn ($x) => ! in_array('\\Seen', $x['flags'], true))),
            'uidnext'     => ($m ? max(array_keys($m)) : 0) + 1,
            'uidvalidity' => $this->folders[$path]['uidvalidity'],
        ];
    }

    public function searchUids(string $path, ?DateTimeInterface $since = null): array
    {
        $uids = array_keys($this->folders[$path]['messages']);
        sort($uids);

        return $uids;
    }

    public function fetchMessages(string $path, array $uids): array
    {
        $this->fetchCalls++;
        $out = [];
        foreach ($uids as $u) {
            if (isset($this->folders[$path]['messages'][$u])) {
                $out[$u] = $this->folders[$path]['messages'][$u];
            }
        }

        return $out;
    }

    public function fetchFlagsFrom(string $path, int $fromUid): array
    {
        $out = [];
        foreach ($this->folders[$path]['messages'] as $u => $m) {
            if ($u >= $fromUid) {
                $out[$u] = $m['flags'];
            }
        }

        return $out;
    }

    public function disconnect(): void
    {
    }
}
