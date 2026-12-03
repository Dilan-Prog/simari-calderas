<?php

namespace App\Services\Mobile\Forms\Adapters\Finanzas;

use App\Models\Goal;
use App\Models\User;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/**
 * Metas del CRM (GoalController del panel; permiso `crm-reports`).
 *
 * Declarado como `goals` en config/mobile_forms/finanzas.php; lectura en
 * config/mobile_modules/administracion.php (`goals`, `permission => crm-reports`).
 * Ver docs/api-movil-modulos/finanzas.md.
 */
class GoalAdapter extends BaseAdapter
{
    /** Definición para config/mobile_forms (clave `goals`). */
    public static function definition(): array
    {
        $labels = [
            'deals_won_amount' => 'Monto de negocios ganados',
            'deals_won_count'  => 'Negocios ganados',
            'emails_sent'      => 'Correos enviados',
        ];

        return [
            'adapter' => self::class,
            'model'   => Goal::class,
            'fields'  => [
                ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true, 'max' => 255],
                ['key' => 'metric_type', 'label' => 'Métrica', 'type' => 'select', 'required' => true,
                 'options' => array_map(fn ($v) => ['value' => $v, 'label' => $labels[$v] ?? $v], PanelRules::goalMetricTypes())],
                ['key' => 'target_value', 'label' => 'Objetivo', 'type' => 'number', 'required' => true, 'min' => 0],
                ['key' => 'period_start', 'label' => 'Inicio', 'type' => 'date', 'required' => true],
                ['key' => 'period_end', 'label' => 'Fin', 'type' => 'date', 'required' => true],
                ['key' => 'owner_id', 'label' => 'Responsable', 'type' => 'relation',
                 'help' => 'Vacío: meta de todo el equipo.',
                 'source' => ['model' => User::class, 'label' => '{first_name} {last_name}', 'search' => ['first_name', 'last_name'],
                              'where' => [['status', '=', 'active']], 'order' => ['first_name', 'asc']]],
            ],
            'create' => ['offline' => 'validate'],
            'update' => ['offline' => 'validate'],
            'delete' => ['offline' => 'validate', 'confirm' => '¿Eliminar esta meta?'],
        ];
    }

    /** GoalController::validateGoal. */
    public function rules(?Model $record = null): array
    {
        return [
            'name'         => 'required|string|max:255',
            'metric_type'  => 'required|string|in:' . implode(',', PanelRules::goalMetricTypes()),
            'target_value' => 'required|numeric|min:0',
            'period_start' => 'required|date',
            'period_end'   => 'required|date|after_or_equal:period_start',
            'owner_id'     => 'nullable|exists:users,id',
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        return Goal::create($this->validated($data));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        $record->update($this->validated($data));

        return $record->fresh();
    }

    private function validated(array $data): array
    {
        return Validator::make($data, $this->rules(), [], [
            'name' => 'nombre', 'metric_type' => 'métrica', 'target_value' => 'objetivo',
            'period_start' => 'inicio', 'period_end' => 'fin', 'owner_id' => 'responsable',
        ])->validate();
    }

    public function values(Model $record): array
    {
        /** @var Goal $record */
        return [
            'name'         => $record->name,
            'metric_type'  => $record->metric_type,
            'target_value' => (float) $record->target_value,
            'period_start' => $record->period_start?->format('Y-m-d'),
            'period_end'   => $record->period_end?->format('Y-m-d'),
            'owner_id'     => $record->owner_id,
        ];
    }
}
