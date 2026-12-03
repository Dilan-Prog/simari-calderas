<?php

namespace App\Services\Mobile\Forms;

use RuntimeException;

/**
 * El registro cambió en el servidor desde que la app lo leyó (o ya no admite la
 * operación). El motor responde 409 {message, conflict:{server_version, server_values}}.
 */
class ConflictException extends RuntimeException
{
    public function __construct(
        string $message,
        public ?string $serverVersion = null,
        public array $serverValues = [],
    ) {
        parent::__construct($message);
    }
}
