<?php

namespace Tests\Feature\Mail\Send;

use App\Models\Mail\EmailAccount;
use App\Services\Mail\Contracts\ImapGateway;
use RuntimeException;

/** Buzón IMAP falso en memoria: registra las llamadas y puede simular caídas. */
class FakeImapGateway implements ImapGateway
{
    /** @var array<int,array> */
    public array $calls = [];

    /** @var array<string,array<int,string>> carpeta => [uid => raw] */
    public array $mailbox = [];

    public bool $failing = false;

    /** Si es false, APPEND/MOVE no informan el UID (servidor sin UIDPLUS). */
    public bool $reportUids = true;

    private int $nextUid = 1000;

    public function append(EmailAccount $account, string $folderPath, string $rawMime, array $flags = []): ?int
    {
        $this->guard('append', compact('folderPath', 'flags') + ['raw' => $rawMime]);
        $uid = $this->nextUid++;
        $this->mailbox[$folderPath][$uid] = $rawMime;

        return $this->reportUids ? $uid : null;
    }

    public function setFlags(EmailAccount $account, string $folderPath, array $uids, array $flags, bool $value = true): void
    {
        $this->guard('setFlags', compact('folderPath', 'uids', 'flags', 'value'));
    }

    public function move(EmailAccount $account, string $fromPath, array $uids, string $toPath): array
    {
        $this->guard('move', compact('fromPath', 'uids', 'toPath'));
        $out = [];
        foreach ($uids as $uid) {
            $new = $this->nextUid++;
            $this->mailbox[$toPath][$new] = $this->mailbox[$fromPath][$uid] ?? '';
            unset($this->mailbox[$fromPath][$uid]);
            $out[$uid] = $this->reportUids ? $new : null;
        }

        return $out;
    }

    public function delete(EmailAccount $account, string $folderPath, array $uids): void
    {
        $this->guard('delete', compact('folderPath', 'uids'));
        foreach ($uids as $uid) {
            unset($this->mailbox[$folderPath][$uid]);
        }
    }

    public function emptyFolder(EmailAccount $account, string $folderPath): void
    {
        $this->guard('emptyFolder', compact('folderPath'));
        $this->mailbox[$folderPath] = [];
    }

    public function findUidByMessageId(EmailAccount $account, string $folderPath, string $messageId): ?int
    {
        $this->guard('find', compact('folderPath', 'messageId'));
        foreach ($this->mailbox[$folderPath] ?? [] as $uid => $raw) {
            if (str_contains($raw, '<' . $messageId . '>')) {
                return $uid;
            }
        }

        return null;
    }

    /** Llamadas de un tipo. */
    public function callsOf(string $type): array
    {
        return array_values(array_filter($this->calls, fn ($c) => $c['type'] === $type));
    }

    private function guard(string $type, array $args): void
    {
        if ($this->failing) {
            throw new RuntimeException('IMAP caído (simulado)');
        }
        $this->calls[] = ['type' => $type] + $args;
    }
}
