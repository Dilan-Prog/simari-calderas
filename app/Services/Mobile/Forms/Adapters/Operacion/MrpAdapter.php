<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Services\Mobile\Forms\WriteContext;
use App\Services\MrpService;
use App\Support\Mobile\RetryOnDuplicate;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * MRP (solo con internet: todo depende de existencias y reservas en vivo).
 * Desde la app solo se crea un requerimiento manual (MrpService::buildManual,
 * que además lo calcula) y se recalcula. Requerimientos desde pedido, proyecto
 * o servicio, reservar, liberar, cancelar y generar OC quedan en el panel.
 */
class MrpAdapter extends OperacionAdapter
{
    public function rules(?Model $record = null): array
    {
        return [
            'warehouse_id'       => ['nullable', 'integer', 'exists:warehouses,id'],
            'needed_by_date'     => ['nullable', 'date'],
            'notes'              => ['nullable', 'string', 'max:5000'],
            'lines'              => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.quantity'   => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'lines.*.unit'       => ['nullable', 'string', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return ['lines.required' => 'Agrega al menos un material.', 'lines.min' => 'Agrega al menos un material.'];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);
        $lines = array_values(array_filter($v['lines'], fn ($l) => ! empty($l['product_id']) && ! empty($l['quantity'])));
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => 'Agrega al menos un material.']);
        }
        $opts = [
            'warehouse_id'      => $v['warehouse_id'] ?? null,
            'needed_by_date'    => $v['needed_by_date'] ?? null,
            'include_chemicals' => false,
            'notes'             => $v['notes'] ?? null,
            'user_id'           => $ctx->user->id,
        ];

        return $this->asUser($ctx, fn () => RetryOnDuplicate::run(fn () => app(MrpService::class)->buildManual($opts, $lines), 3));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Los requerimientos se editan en el panel web.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new DomainException('Los requerimientos se cancelan en el panel web.');
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return $action === 'recalculate' && $record->status !== 'cancelado';
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'recalculate') {
            throw $this->unknownAction($action);
        }
        if ($record->status === 'cancelado') {
            throw new DomainException('El requerimiento está cancelado.');
        }

        return $this->asUser($ctx, fn () => app(MrpService::class)->recalculate($record));
    }
}
