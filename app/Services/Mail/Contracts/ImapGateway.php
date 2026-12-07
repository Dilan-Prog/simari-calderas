<?php

namespace App\Services\Mail\Contracts;

use App\Models\Mail\EmailAccount;

/**
 * Operaciones de ESCRITURA sobre el buzón IMAP (APPEND, STORE, MOVE, EXPUNGE, SEARCH)
 * expresadas por (carpeta, UID), sin depender de la librería IMAP.
 *
 * La implementación real es App\Services\Mail\WebklexImapGateway (usa
 * ImapConnector::client). En pruebas se registra un doble con
 * `$this->app->instance(ImapGateway::class, $fake)`.
 *
 * Los flags van con su barra invertida: '\Seen', '\Flagged', '\Answered', '\Draft', '\Deleted'.
 * Todas las operaciones lanzan excepción si el servidor falla; quien llama decide si
 * la tolera (ImapActions la registra y la deja pendiente para la siguiente sincronización).
 */
interface ImapGateway
{
    /** APPEND del MIME crudo a la carpeta; devuelve el UID asignado (APPENDUID) o null si el servidor no lo informa. */
    public function append(EmailAccount $account, string $folderPath, string $rawMime, array $flags = []): ?int;

    /** STORE +FLAGS / -FLAGS sobre los UIDs indicados. */
    public function setFlags(EmailAccount $account, string $folderPath, array $uids, array $flags, bool $value = true): void;

    /**
     * MOVE (o COPY + \Deleted + EXPUNGE si el servidor no soporta MOVE).
     *
     * @return array<int,int|null> [uid origen => uid destino (COPYUID) o null si no se conoce]
     */
    public function move(EmailAccount $account, string $fromPath, array $uids, string $toPath): array;

    /** STORE \Deleted + EXPUNGE (borrado definitivo). */
    public function delete(EmailAccount $account, string $folderPath, array $uids): void;

    /** Marca \Deleted todo lo de la carpeta (1:*) y hace EXPUNGE (vaciar Papelera / Spam). */
    public function emptyFolder(EmailAccount $account, string $folderPath): void;

    /** UID SEARCH HEADER Message-ID; null si no aparece. */
    public function findUidByMessageId(EmailAccount $account, string $folderPath, string $messageId): ?int;
}
