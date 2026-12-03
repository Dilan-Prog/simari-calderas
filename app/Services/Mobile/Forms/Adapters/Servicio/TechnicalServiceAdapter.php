<?php

namespace App\Services\Mobile\Forms\Adapters\Servicio;

use App\Http\Controllers\Backend\ServiceMigrationController;
use App\Models\Products;
use App\Models\Quote;
use App\Models\TechnicalService;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\TechnicalServiceService;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Servicios Técnicos desde la app: alta («Programar»), edición, cambios de estado y borrado.
 *
 * Reglas = las del panel (Backend\TechnicalServiceController + TechnicalServiceService):
 *  - Alta: TechnicalServiceService::store (folio SVC-AAAA-NNNN, bitácora `created`) +
 *    técnicos (paso 2) + materiales planeados (paso 3) + confirmar como el paso 4
 *    (`scheduled`, current_step 4, sin draft_token), igual que POST /servicios.
 *  - Edición: solo en draft/scheduled (isEditable), con saveStep 1/2/3.
 *  - Estados: programar (draft), iniciar (scheduled), completar (in_progress),
 *    cancelar (isCancellable). Bitácora `status_changed` vía updateStatus.
 *  - Borrado: solo draft/cancelled (isDeletable).
 */
class TechnicalServiceAdapter extends ServicioAdapter
{
    /** La edición reemplaza técnicos y materiales: siempre se compara la versión. */
    public bool $alwaysCheckVersion = true;

    /** acción => [estados desde los que se permite, estado destino] */
    private const TRANSITIONS = [
        'schedule' => [['draft'], 'scheduled'],
        'start'    => [['scheduled'], 'in_progress'],
        'complete' => [['in_progress'], 'completed'],
        'cancel'   => [['draft', 'scheduled', 'in_progress'], 'cancelled'],
    ];

    private const DURATIONS = ['1', '2', '3', '4', '4.5', '8'];

    private const UNITS = ['litros', 'kg', 'piezas', 'metros', 'galones', 'otro'];

    public function __construct(private TechnicalServiceService $ts)
    {
    }

    public function modelClass(): string
    {
        return TechnicalService::class;
    }

    // ── Validación (paso 1 del panel + técnicos activos + materiales) ─────────

    public function rules(?Model $record = null): array
    {
        $activeUser = Rule::exists('users', 'id')->where('status', 'active');

        return [
            'customer_id'                => ['required', 'integer', 'exists:customers,id'],
            'from_quote_id'              => ['nullable', 'integer', Rule::exists('quotes', 'id')->where(
                fn ($q) => $q->where('status', 'accepted')->whereNotNull('customer_id')
            )],
            'service_page_id'            => ['nullable', 'integer', ServiceMigrationController::servicePageRule($record?->service_page_id)],
            'service_type_id'            => ['required', 'integer', 'exists:service_types,id'],
            'service_date'               => ['required', 'date_format:Y-m-d'],
            'service_time'               => ['nullable', 'date_format:H:i'],
            'estimated_duration'         => ['nullable', 'max:20'],
            'priority'                   => ['nullable', 'in:normal,high,urgent'],
            'description'                => ['nullable', 'string', 'max:5000'],
            'address'                    => ['nullable', 'string', 'max:255'],
            'reference'                  => ['nullable', 'string', 'max:255'],
            'location'                   => ['nullable', 'string', 'max:200'],
            'technician_ids'             => ['nullable', 'array'],
            'technician_ids.*'           => ['integer', $activeUser],
            'materials'                  => ['nullable', 'array', 'max:100'],
            'materials.*.product_id'     => ['nullable', 'integer', 'exists:products,id'],
            'materials.*.product_name'   => ['required', 'string', 'max:180'],
            'materials.*.product_sku'    => ['nullable', 'string', 'max:80'],
            'materials.*.quantity'       => ['required', 'integer', 'min:1'],
            'materials.*.unit'           => ['required', 'in:' . implode(',', self::UNITS)],
            'materials.*.notes'          => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'technician_ids.*.exists'               => 'El técnico elegido no existe o no está activo.',
            'materials.*.product_name.required'     => 'Elige un producto o escribe el nombre del material.',
            'from_quote_id.exists'                  => 'La cotización no existe o ya no está aceptada.',
        ];
    }

    /** Normaliza lo que manda la app antes de validar. */
    private function prepare(array $data): array
    {
        // "10:30:00" → "10:30" (el panel guarda H:i).
        if (! empty($data['service_time']) && is_string($data['service_time'])
            && preg_match('/^(\d{2}:\d{2}):\d{2}$/', $data['service_time'], $m)) {
            $data['service_time'] = $m[1];
        }
        // Material elegido del catálogo: nombre y SKU salen del producto.
        if (isset($data['materials']) && is_array($data['materials'])) {
            foreach ($data['materials'] as $i => $row) {
                if (! is_array($row)) {
                    continue;
                }
                if (! empty($row['product_id']) && blank($row['product_name'] ?? null)) {
                    $product = Products::find((int) $row['product_id']);
                    if ($product) {
                        $data['materials'][$i]['product_name'] = $product->name;
                        $data['materials'][$i]['product_sku'] = $row['product_sku'] ?? $product->sku;
                    }
                }
                $data['materials'][$i]['unit'] = $row['unit'] ?? 'piezas';
            }
        }

        return $data;
    }

    private function validated(array $data, ?TechnicalService $record = null): array
    {
        $data = $this->prepare($data);
        $v = Validator::make($data, $this->rules($record), $this->messages(), \App\Services\Mobile\Forms\FieldRules::attributes($this->fields()))->validate();

        // Si viene una cotización, gana su cliente (igual que el panel).
        if (! empty($v['from_quote_id'])) {
            $v['customer_id'] = Quote::whereKey($v['from_quote_id'])->value('customer_id') ?? $v['customer_id'];
        }
        if (isset($v['estimated_duration'])) {
            $v['estimated_duration'] = (string) $v['estimated_duration'];
        }

        return $v;
    }

    /** Campos del paso 1 tal como los recibe TechnicalServiceService. */
    private function step1(array $v, array $raw): array
    {
        $out = [
            'customer_id'        => $v['customer_id'],
            'from_quote_id'      => $v['from_quote_id'] ?? null,
            'service_type_id'    => $v['service_type_id'],
            'service_date'       => $v['service_date'],
            'service_time'       => $v['service_time'] ?? null,
            'estimated_duration' => $v['estimated_duration'] ?? null,
            'priority'           => $v['priority'] ?? 'normal',
            'description'        => $v['description'] ?? null,
            'address'            => $v['address'] ?? null,
            'reference'          => $v['reference'] ?? null,
            'location'           => $v['location'] ?? null,
        ];
        // applyStep1 solo toca el Servicio ID si viene la clave.
        if (array_key_exists('service_page_id', $raw)) {
            $out['service_page_id'] = $v['service_page_id'] ?? null;
        }

        return $out;
    }

    // ── Alta («Programar servicio») ───────────────────────────────────────────

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validated($data);
        $userId = $ctx->user->id;

        return DB::transaction(function () use ($v, $data, $ctx, $userId) {
            $payload = $this->step1($v, $data);
            if ($ctx->clientId && Str::isUuid($ctx->clientId)) {
                $payload['draft_token'] = $ctx->clientId;
            }

            $service = $this->ts->store($payload, $userId);

            if (! empty($v['technician_ids'])) {
                $this->ts->syncTechnicians($service, $v['technician_ids']);
            }
            if (! empty($v['materials'])) {
                $this->ts->saveMaterials($service, $v['materials']);
            }

            // Igual que el paso 4 del asistente (y POST /servicios): confirmar y programar.
            $this->ts->updateStatus($service, 'scheduled', 'Servicio programado desde la app móvil.', $userId);
            $service->forceFill(['current_step' => 4, 'draft_token' => null])->save();

            return $service->fresh();
        });
    }

    // ── Edición (solo draft/scheduled) ────────────────────────────────────────

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var TechnicalService $record */
        if (! $record->isEditable()) {
            throw new DomainException('Este servicio no puede ser modificado en su estado actual (' . $record->status_label . ').');
        }
        $this->ensureVersion($record, $ctx);

        $v = $this->validated($data, $record);

        return DB::transaction(function () use ($record, $v, $data) {
            $this->ts->saveStep($record, $this->step1($v, $data), 1);
            if (array_key_exists('technician_ids', $data)) {
                $this->ts->saveStep($record, ['technician_ids' => $v['technician_ids'] ?? []], 2);
            }
            if (array_key_exists('materials', $data)) {
                $this->ts->saveStep($record, ['materials' => $v['materials'] ?? []], 3);
            }

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        /** @var TechnicalService $record */
        if (! $record->isDeletable()) {
            throw new DomainException('Solo se pueden eliminar servicios en estado Borrador o Cancelado.');
        }
        $record->delete();
    }

    // ── Cambios de estado ─────────────────────────────────────────────────────

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var TechnicalService $record */
        if (! isset(self::TRANSITIONS[$action])) {
            throw new NotFoundHttpException("Acción «{$action}» no disponible.");
        }
        [$from, $to] = self::TRANSITIONS[$action];

        $v = $this->validateAction($action, $data, ['comment' => ['nullable', 'string', 'max:500']]);

        if (! in_array($record->status, $from, true) || ($action === 'cancel' && ! $record->isCancellable())) {
            // El estado cambió (en el panel o en otro teléfono) desde que se encoló.
            $msg = $action === 'cancel'
                ? 'Este servicio no puede ser cancelado: ya está ' . $record->status_label . '.'
                : 'No se puede ' . $this->verb($action) . ' un servicio en estado ' . $record->status_label . '.';
            throw $this->conflict($msg, $record);
        }

        $userId = $ctx->user->id;
        $comment = filled($v['comment'] ?? null) ? $v['comment'] : null;

        DB::transaction(function () use ($record, $action, $to, $comment, $userId) {
            if ($action === 'schedule') {
                $this->ts->updateStatus($record, $to, $comment ?? 'Servicio programado desde la app móvil.', $userId);
                $record->forceFill(['current_step' => 4, 'draft_token' => null])->save();

                return;
            }
            $this->ts->updateStatus($record, $to, $comment, $userId);
        });

        return $record->fresh();
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        /** @var TechnicalService $record */
        if (! isset(self::TRANSITIONS[$action])) {
            return false;
        }

        return in_array($record->status, self::TRANSITIONS[$action][0], true)
            && ($action !== 'cancel' || $record->isCancellable());
    }

    private function verb(string $action): string
    {
        return match ($action) {
            'schedule' => 'programar',
            'start'    => 'iniciar',
            'complete' => 'completar',
            default    => $action,
        };
    }

    // ── Valores para editar ───────────────────────────────────────────────────

    public function values(Model $record): array
    {
        /** @var TechnicalService $record */
        $record->loadMissing(['assignedTechnicians', 'plannedMaterials']);

        $duration = $record->estimated_duration !== null ? (string) (0 + (float) $record->estimated_duration) : null;

        return [
            'customer_id'        => $record->customer_id,
            'from_quote_id'      => $record->from_quote_id,
            'service_page_id'    => $record->service_page_id,
            'service_type_id'    => $record->service_type_id,
            'service_date'       => $record->service_date?->format('Y-m-d'),
            'service_time'       => $record->service_time ? substr((string) $record->service_time, 0, 5) : null,
            'estimated_duration' => $duration,
            'priority'           => $record->priority ?: 'normal',
            'address'            => $record->address,
            'reference'          => $record->reference,
            'location'           => $record->location,
            'description'        => $record->description,
            'technician_ids'     => $record->assignedTechnicians->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'materials'          => $record->plannedMaterials->map(fn ($m) => [
                'product_id'   => $m->product_id,
                'product_name' => $m->product_name,
                'product_sku'  => $m->product_sku,
                'quantity'     => (int) $m->quantity,
                'unit'         => $m->unit,
                'notes'        => $m->notes,
            ])->values()->all(),
            'status'             => $record->status,
        ];
    }
}
