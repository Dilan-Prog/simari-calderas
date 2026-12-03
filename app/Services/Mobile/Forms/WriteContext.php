<?php

namespace App\Services\Mobile\Forms;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Datos de una escritura que llega de la app móvil (docs/api-movil-escrituras.md § 2 y § 5).
 */
class WriteContext
{
    /**
     * @param  array<string, UploadedFile|UploadedFile[]>  $files  archivos por clave de campo
     */
    public function __construct(
        public User $user,
        public Carbon $occurredAt,
        public ?string $idempotencyKey = null,
        public ?string $clientId = null,
        public ?string $baseVersion = null,
        public array $files = [],
        public bool $isReplayFromQueue = false,
    ) {
    }

    /** Contexto para pruebas o llamadas internas. */
    public static function for(User $user, array $overrides = []): self
    {
        return new self(
            user: $user,
            occurredAt: $overrides['occurredAt'] ?? Carbon::now(),
            idempotencyKey: $overrides['idempotencyKey'] ?? null,
            clientId: $overrides['clientId'] ?? null,
            baseVersion: $overrides['baseVersion'] ?? null,
            files: $overrides['files'] ?? [],
            isReplayFromQueue: $overrides['isReplayFromQueue'] ?? false,
        );
    }

    /** @return UploadedFile[] */
    public function filesFor(string $field): array
    {
        $f = $this->files[$field] ?? [];

        return is_array($f) ? array_values(array_filter($f)) : [$f];
    }

    public function file(string $field): ?UploadedFile
    {
        return $this->filesFor($field)[0] ?? null;
    }
}
