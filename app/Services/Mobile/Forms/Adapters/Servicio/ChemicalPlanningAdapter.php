<?php

namespace App\Services\Mobile\Forms\Adapters\Servicio;

use App\Models\ChemicalProjection;
use App\Services\Mobile\Forms\WriteContext;
use App\Support\Mobile\RetryOnDuplicate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Planeación de Químicos: la única escritura es la proyección por cliente + producto
 * (ChemicalPlanningController::updateProjection = updateOrCreate). Offline completo:
 * gana la última escritura. El alta es un upsert, así que repetirla no duplica.
 */
class ChemicalPlanningAdapter extends ServicioAdapter
{
    public function modelClass(): string
    {
        return ChemicalProjection::class;
    }

    public function rules(?Model $record = null): array
    {
        $rules = [
            'customer_id'        => ['required', 'integer', 'exists:customers,id'],
            'product_id'         => ['required', 'integer', 'exists:products,id'],
            'projected_quantity' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'period'             => ['nullable', 'string', 'max:20'],
        ];
        if ($record) {
            unset($rules['customer_id'], $rules['product_id']); // la llave natural no cambia
        }

        return $rules;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);

        // Dos altas simultáneas del mismo cliente+producto chocan con el índice único: reintentar.
        return RetryOnDuplicate::run(fn () => DB::transaction(fn () => ChemicalProjection::updateOrCreate(
            ['customer_id' => $v['customer_id'], 'product_id' => $v['product_id']],
            ['projected_quantity' => $v['projected_quantity'], 'period' => $v['period'] ?? null]
        )), 3);
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data, $record);
        $record->fill([
            'projected_quantity' => $v['projected_quantity'],
            'period'             => array_key_exists('period', $v) ? $v['period'] : $record->period,
        ])->save();

        return $record;
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw $this->notAvailable('borrado');
    }

    public function values(Model $record): array
    {
        /** @var ChemicalProjection $record */
        return [
            'customer_id'        => $record->customer_id,
            'product_id'         => $record->product_id,
            'projected_quantity' => $record->projected_quantity !== null ? (float) $record->projected_quantity : null,
            'period'             => $record->period,
        ];
    }

    public function validate(array $data, ?Model $record = null): array
    {
        return Validator::make($data, $this->rules($record), [], [
            'customer_id' => 'cliente', 'product_id' => 'producto',
            'projected_quantity' => 'cantidad proyectada', 'period' => 'periodo',
        ])->validate();
    }
}
