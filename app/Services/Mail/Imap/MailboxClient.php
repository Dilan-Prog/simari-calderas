<?php

namespace App\Services\Mail\Imap;

use DateTimeInterface;

/**
 * Adaptador mínimo sobre IMAP que usa la sincronización (MailSyncService).
 *
 * Existe para poder probar la sincronización sin servidor real: en producción
 * lo implementa WebklexMailbox (webklex/php-imap, sin ext-imap); en pruebas un
 * buzón falso en memoria. Todas las lecturas son de solo lectura (EXAMINE +
 * BODY.PEEK[]): nunca marcan correos como leídos.
 *
 * Las rutas son las rutas IMAP crudas (UTF7-IMAP), tal como las devuelve LIST
 * y como se guardan en email_folders.path.
 */
interface MailboxClient
{
    /**
     * Carpetas del buzón.
     *
     * @return array<int, array{path:string, name:string, delimiter:?string, attributes:string[], selectable:bool}>
     */
    public function folders(): array;

    /**
     * Estado de una carpeta (STATUS).
     *
     * @return array{messages:int, unseen:?int, uidnext:?int, uidvalidity:?int}
     */
    public function status(string $path): array;

    /**
     * UIDs presentes en la carpeta (todas, o recibidas desde $since).
     *
     * @return int[]
     */
    public function searchUids(string $path, ?DateTimeInterface $since = null): array;

    /**
     * MIME completo + flags de cada UID pedido (sin marcar como leído).
     *
     * @param int[] $uids
     * @return array<int, array{raw:string, flags:string[]}>
     */
    public function fetchMessages(string $path, array $uids): array;

    /**
     * Flags de todos los mensajes con UID >= $fromUid.
     *
     * @return array<int, string[]>
     */
    public function fetchFlagsFrom(string $path, int $fromUid): array;

    public function disconnect(): void;
}
