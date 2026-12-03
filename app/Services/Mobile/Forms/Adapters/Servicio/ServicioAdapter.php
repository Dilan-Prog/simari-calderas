<?php

namespace App\Services\Mobile\Forms\Adapters\Servicio;

use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\FieldRules;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Base común de los adaptadores del grupo «Servicio» (config/mobile_forms/servicio.php).
 * Solo agrega utilidades; las reglas de negocio de cada módulo viven en su adaptador
 * y llaman a los servicios/validaciones del panel.
 */
abstract class ServicioAdapter extends BaseAdapter
{
    /** Versión del registro tal como la entrega la API (updated_at ISO 8601). */
    protected function version(Model $record): ?string
    {
        return $record->updated_at?->toIso8601String();
    }

    /**
     * Si la app mandó base_version y el registro cambió desde entonces → 409.
     * Compara instantes (no texto) para no depender del formato exacto del ISO.
     */
    protected function ensureVersion(Model $record, WriteContext $ctx): void
    {
        if (! $ctx->baseVersion || ! $record->updated_at) {
            return;
        }
        try {
            $base = Carbon::parse($ctx->baseVersion);
        } catch (\Throwable) {
            return;
        }
        if ($base->getTimestamp() !== $record->updated_at->getTimestamp()) {
            throw $this->conflict('El registro cambió en el servidor desde que lo abriste. Revisa los datos actuales.', $record);
        }
    }

    protected function conflict(string $message, Model $record): ConflictException
    {
        return new ConflictException($message, $this->version($record), $this->values($record->fresh() ?? $record));
    }

    /** Campos declarados de una acción. */
    protected function actionFields(string $action): array
    {
        return (array) ($this->definition['actions'][$action]['fields'] ?? []);
    }

    /** Valida los datos de una acción con las reglas de sus campos (+ extras). */
    protected function validateAction(string $action, array $data, array $rules = [], ?callable $after = null): array
    {
        $fields = $this->actionFields($action);
        $validator = Validator::make(
            $data,
            array_merge(FieldRules::fromFields($fields), $rules),
            $this->messages(),
            FieldRules::attributes($fields)
        );
        if ($after) {
            $validator->after($after);
        }

        return $validator->validate();
    }

    protected function notAvailable(string $operation): NotFoundHttpException
    {
        return new NotFoundHttpException("Operación «{$operation}» no disponible en la app para este módulo.");
    }
}
