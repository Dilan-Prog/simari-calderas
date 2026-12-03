<?php

namespace App\Services\Mobile\Forms\Adapters\Ventas;

use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Services\DealCustomerRegistrar;
use App\Services\DealService;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use App\Support\Mobile\RetryOnDuplicate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Negocios (NEG). Mismas reglas que Backend\DealController (store/update/moveStage/destroy),
 * llamando a DealService y DealCustomerRegistrar.
 *
 * Diferencias deliberadas con el panel (más estrictas):
 *  - La edición no cambia pipeline, etapa ni estatus: eso solo con «Mover de etapa»
 *    (en el panel `update` acepta pipeline_id/status y se salta historial y conversiones).
 *  - La etapa debe ser del pipeline del negocio y el pipeline de canal «deals».
 */
class DealAdapter extends BaseAdapter
{
    public function __construct(private DealService $deals)
    {
    }

    private const CONTACT_RULES = [
        'amount'                 => 'nullable|numeric|min:0',
        'currency'               => 'nullable|in:MXN,USD',
        'expected_close_date'    => 'nullable|date',
        'owner_id'               => 'nullable|integer|exists:users,id',
        'customer_id'            => 'nullable|integer|exists:customers,id',
        'company_snapshot'       => 'nullable|string|max:255',
        'contact_snapshot_name'  => 'nullable|string|max:180',
        'contact_snapshot_email' => 'nullable|email|max:255',
        'contact_snapshot_phone' => 'nullable|string|max:30',
        'source'                 => 'nullable|string|max:100',
        'notes'                  => 'nullable|string',
        'register_customer'      => 'nullable|boolean',
    ];

    public function values(Model $record): array
    {
        $out = parent::values($record);
        unset($out['register_customer']);
        $out['amount'] = $record->amount !== null ? (float) $record->amount : null;
        $out['status'] = $record->status; // para visible_when (motivo de pérdida)

        return $out;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $data['register_customer'] ??= true; // marcado por defecto, como en el panel
        $validated = Validator::make($data, [
            'pipeline_id'       => 'required|integer|exists:pipelines,id',
            'pipeline_stage_id' => 'nullable|integer|exists:pipeline_stages,id',
            'name'              => 'required|string|max:255',
        ] + self::CONTACT_RULES, [], $this->attributeNames())->validate();

        $pipeline = Pipeline::find($validated['pipeline_id']);
        if ($pipeline->channel !== Pipeline::CHANNEL_DEALS) {
            throw ValidationException::withMessages(['pipeline_id' => 'Ese pipeline no es de Negocios.']);
        }
        if (! empty($validated['pipeline_stage_id'])
            && (int) PipelineStage::whereKey($validated['pipeline_stage_id'])->value('pipeline_id') !== (int) $pipeline->id) {
            throw ValidationException::withMessages(['pipeline_stage_id' => 'La etapa no pertenece a ese pipeline.']);
        }

        // Folio NEG con max()+1: se reintenta si choca con la llave única.
        return RetryOnDuplicate::run(fn () => DB::transaction(function () use ($validated, $ctx) {
            [$data, $registered] = $this->registerCustomer($validated);
            $deal = $this->deals->create($data, $ctx->occurredAt);
            if ($registered) {
                app(DealCustomerRegistrar::class)->linkLeadOf($deal, $registered['customer']);
            }

            return $deal->fresh();
        }), 3);
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Deal $record */
        // Lo que la app no manda se conserva.
        $data += array_intersect_key(parent::values($record), self::CONTACT_RULES + ['name' => 1, 'lost_reason' => 1]);
        $data['register_customer'] ??= false;

        $validated = Validator::make($data, [
            'name'        => 'required|string|max:255',
            'lost_reason' => 'nullable|string',
        ] + self::CONTACT_RULES, [], $this->attributeNames())->validate();

        return DB::transaction(function () use ($record, $validated) {
            [$data, $registered] = $this->registerCustomer($validated);
            unset($data['pipeline_id'], $data['pipeline_stage_id'], $data['status']);
            if (blank($data['currency'] ?? null)) {
                unset($data['currency']); // columna NOT NULL (MXN por defecto): vacío = conservar
            }
            $this->deals->update($record, $data);
            if ($registered) {
                app(DealCustomerRegistrar::class)->linkLeadOf($record, $registered['customer']);
            }

            return $record->fresh();
        });
    }

    /** Sin cliente elegido pero con datos de contacto: se registra (o se liga) como en el panel. */
    private function registerCustomer(array $data): array
    {
        $registered = null;
        if (! empty($data['register_customer']) && DealCustomerRegistrar::canRegister($data)) {
            $registered = app(DealCustomerRegistrar::class)->fromContact($data);
            $data['customer_id'] = $registered['customer']->id;
        }
        unset($data['register_customer']);

        return [$data, $registered];
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'move_stage') {
            return parent::action($action, $record, $data, $ctx);
        }
        /** @var Deal $record */
        $validated = Validator::make($data, ['to_stage_id' => 'required|integer|exists:pipeline_stages,id'], [], ['to_stage_id' => 'etapa'])->validate();
        $stage = PipelineStage::findOrFail($validated['to_stage_id']);

        if ((int) $stage->pipeline_id !== (int) $record->pipeline_id) {
            throw ValidationException::withMessages(['to_stage_id' => 'La etapa no pertenece al pipeline del negocio.']);
        }
        if ((int) $record->pipeline_stage_id === (int) $stage->id) {
            return $record; // ya está ahí (reintento de la cola): no se duplica el historial
        }

        // required_fields de la etapa → ValidationException del servicio (422). Hora real del teléfono.
        return $this->deals->moveStage($record, $stage, $ctx->user, $ctx->occurredAt)->fresh();
    }

    private function attributeNames(): array
    {
        return [
            'pipeline_id' => 'pipeline', 'pipeline_stage_id' => 'etapa', 'name' => 'nombre', 'amount' => 'monto',
            'currency' => 'moneda', 'owner_id' => 'responsable', 'customer_id' => 'cliente',
            'contact_snapshot_email' => 'correo', 'contact_snapshot_phone' => 'teléfono',
        ];
    }
}
