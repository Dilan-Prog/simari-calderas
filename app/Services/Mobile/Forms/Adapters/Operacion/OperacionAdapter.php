<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Utilidades comunes de los adaptadores del grupo «Operación»: chequeo de
 * versión propio (para formularios que reemplazan partidas o acciones que
 * dependen del estatus base), conflicto con valores del servidor, permisos
 * de otro módulo y ejecución «como» el usuario de la app (los servicios del
 * panel leen auth()->id() para bitácoras y movimientos de inventario).
 */
abstract class OperacionAdapter extends BaseAdapter
{
    /** Versión que la app ve de un registro (updated_at ISO 8601). */
    protected function versionOf(Model $record): ?string
    {
        $v = $record->getAttribute($record->getUpdatedAtColumn() ?? 'updated_at');

        return $v ? Carbon::parse($v)->toIso8601String() : null;
    }

    protected function conflict(Model $record, string $message): ConflictException
    {
        $fresh = $record->fresh() ?? $record;

        return new ConflictException($message, $this->versionOf($fresh), $this->values($fresh));
    }

    /**
     * Rechaza con 409 si la app manda una versión base distinta de la actual.
     * Sin `baseVersion` no se puede comparar y se deja pasar (lo decide el motor).
     */
    protected function assertVersion(Model $record, WriteContext $ctx, string $message = 'El registro cambió en el servidor desde que lo abriste.'): void
    {
        if (! $ctx->baseVersion || ! $record->usesTimestamps() || ! $record->getUpdatedAtColumn()) {
            return;
        }
        $current = $record->getAttribute($record->getUpdatedAtColumn());
        if (! $current) {
            return;
        }
        try {
            $base = Carbon::parse($ctx->baseVersion);
        } catch (Throwable) {
            throw $this->conflict($record, $message);
        }
        if ($base->getTimestamp() !== Carbon::parse($current)->getTimestamp()) {
            throw $this->conflict($record, $message);
        }
    }

    /** 403 definitivo si el usuario no tiene el permiso de otro módulo (p. ej. payables,create). */
    protected function requirePermission(WriteContext $ctx, string $module, string $action): void
    {
        if (! $ctx->user->hasPermission($module, $action)) {
            throw new AuthorizationException('No tienes permiso para esta acción.');
        }
    }

    /**
     * Ejecuta el servicio del panel con el usuario de la app como usuario
     * autenticado (InventoryService y las bitácoras usan auth()->id()).
     *
     * @template T
     * @param  \Closure(): T  $fn
     * @return T
     */
    protected function asUser(WriteContext $ctx, \Closure $fn)
    {
        $previous = Auth::user();
        if (! $previous || $previous->getAuthIdentifier() !== $ctx->user->getAuthIdentifier()) {
            Auth::setUser($ctx->user);
        }
        try {
            return $fn();
        } catch (InvalidArgumentException $e) {
            // Los servicios del panel (PickupService) avisan reglas con InvalidArgumentException.
            throw new DomainException($e->getMessage(), 0, $e);
        } finally {
            if ($previous && $previous->getAuthIdentifier() !== $ctx->user->getAuthIdentifier()) {
                Auth::setUser($previous);
            }
        }
    }

    /** Valida datos de una acción con reglas propias. */
    protected function validateWith(array $data, array $rules, array $messages = [], array $attributes = []): array
    {
        return Validator::make($data, $rules, $messages, $attributes)->validate();
    }

    protected function unknownAction(string $action): NotFoundHttpException
    {
        return new NotFoundHttpException("Acción «{$action}» no disponible.");
    }

    /** Normaliza un valor de fecha del modelo a Y-m-d. */
    protected function dateValue(mixed $v): ?string
    {
        if (! $v) {
            return null;
        }

        return Carbon::parse($v)->format('Y-m-d');
    }
}
