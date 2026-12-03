<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\Pickup;
use App\Services\Erp\DocumentFlow;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\PickupService;
use App\Support\Mobile\RetryOnDuplicate;
use App\Support\PickupStatus;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Recolecciones (PickupService). Alta y edición sin internet. La edición
 * reemplaza las partidas: si trae `items`, se exige la versión base (409 si
 * cambió). Acciones de campo que se encolan en este orden: foto (`evidence`),
 * firma (`sign`) y estatus (`status`); el servidor revalida la transición con
 * PickupStatus::TRANSITIONS.
 */
class PickupAdapter extends OperacionAdapter
{
    private function service(): PickupService
    {
        return app(PickupService::class);
    }

    public function rules(?Model $record = null): array
    {
        return [
            'type'                   => ['required', Rule::in(array_keys(PickupStatus::TYPES))],
            'customer_id'            => ['nullable', 'integer', 'exists:customers,id'],
            'supplier_id'            => ['nullable', 'integer', 'exists:suppliers,id'],
            'contact_name'           => ['nullable', 'string', 'max:160'],
            'contact_phone'          => ['nullable', 'string', 'max:40'],
            'address'                => ['required', 'string', 'max:1000'],
            'scheduled_date'         => ['required', 'date'],
            'time_window'            => ['nullable', 'string', 'max:60'],
            'driver_user_id'         => ['nullable', 'integer', 'exists:users,id'],
            'carrier_id'             => ['nullable', 'integer', 'exists:carriers,id'],
            'notes'                  => ['nullable', 'string', 'max:3000'],
            'items'                  => ['nullable', 'array'],
            'items.*.description'    => ['nullable', 'string', 'max:255'],
            'items.*.quantity'       => ['nullable', 'numeric', 'min:0'],
            'items.*.unit'           => ['nullable', 'string', 'max:30'],
            'items.*.sales_order_id' => ['nullable', 'integer', 'exists:sales_orders,id'],
            'items.*.product_id'     => ['nullable', 'integer'],
        ];
    }

    public function values(Model $record): array
    {
        $out = parent::values($record);
        $out['status'] = $record->status;
        $out['items'] = $record->items()->get()->map(fn ($i) => [
            'id'             => $i->id,
            'description'    => $i->description,
            'product_id'     => $i->product_id,
            'quantity'       => (float) $i->quantity,
            'unit'           => $i->unit,
            'sales_order_id' => $i->sales_order_id,
        ])->values()->all();

        return $out;
    }

    private function split(array $v): array
    {
        $items = $v['items'] ?? [];
        unset($v['items']);

        return [$v, $items];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        [$attrs, $items] = $this->split($this->validate($data));

        return $this->asUser($ctx, fn () => RetryOnDuplicate::run(fn () => $this->service()->create($attrs, $items, $ctx->user->id), 3));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Pickup $record */
        if (! PickupStatus::isOpen($record->status)) {
            throw $this->conflict($record, 'Esta recolección ya está cerrada.');
        }
        $v = $this->validate($data, $record);
        $replacesItems = array_key_exists('items', $data);
        if ($replacesItems) {
            $this->assertVersion($record, $ctx, 'La recolección cambió en el servidor; revisa las partidas antes de guardar.');
        }
        [$attrs, $items] = $this->split($v);
        // Sin `items` se conservan las partidas actuales.
        if (! $replacesItems) {
            $items = $this->values($record)['items'];
        }

        return $this->asUser($ctx, function () use ($record, $attrs, $items) {
            $pickup = $this->service()->update($record, $attrs, $items);
            $pickup->touch();

            return $pickup;
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        if (! in_array($record->status, ['programada', 'cancelada'], true)) {
            throw new DomainException('Solo se pueden eliminar recolecciones programadas o canceladas.');
        }
        $this->asUser($ctx, function () use ($record) {
            DocumentFlow::unlinkAll($record);
            $record->delete();
        });
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return match ($action) {
            'status'           => PickupStatus::allowedTransitions($record->status) !== [],
            'evidence', 'sign' => $record->status !== 'cancelada',
            default            => false,
        };
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Pickup $record */
        return match ($action) {
            'status'   => $this->changeStatus($record, $data, $ctx),
            'evidence' => $this->evidence($record, $data, $ctx),
            'sign'     => $this->sign($record, $data, $ctx),
            default    => throw $this->unknownAction($action),
        };
    }

    /**
     * `from_status` (opcional) = el estatus que la app veía. Si la transición ya
     * no es válida porque otro usuario cambió el estatus, responde 409.
     */
    private function changeStatus(Pickup $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validateWith($data, [
            'status'      => ['required', Rule::in(array_keys(PickupStatus::META))],
            'note'        => ['nullable', 'string', 'max:2000'],
            'from_status' => ['nullable', 'string'],
        ], [], ['status' => 'estatus', 'note' => 'nota']);

        $pickup = $record->fresh();
        if ($pickup->status === $v['status']) {
            return $pickup; // reintento de la Bandeja: ya está aplicado
        }
        if (! in_array($v['status'], PickupStatus::allowedTransitions($pickup->status), true)) {
            if (! empty($v['from_status']) && $v['from_status'] !== $pickup->status) {
                throw $this->conflict($pickup, 'El estatus cambió a «'.PickupStatus::label($pickup->status).'» mientras tanto.');
            }
            throw new DomainException('Transición no permitida: '.PickupStatus::label($pickup->status).' → '.PickupStatus::label($v['status']).'.');
        }
        if ($v['status'] === 'incidencia' && blank($v['note'] ?? null)) {
            throw ValidationException::withMessages(['note' => 'Describe la incidencia en la nota.']);
        }

        return $this->asUser($ctx, fn () => $this->service()->changeStatus($pickup, $v['status'], $v['note'] ?? null, $ctx->user->id));
    }

    /** Foto de evidencia: archivo en `files[photo]` (imagen ≤ 10 MB) + `caption`. */
    private function evidence(Pickup $record, array $data, WriteContext $ctx): Model
    {
        $photo = $ctx->file('photo');
        Validator::make(['photo' => $photo, 'caption' => $data['caption'] ?? null], [
            'photo'   => ['required', 'image', 'max:10240'],
            'caption' => ['nullable', 'string', 'max:255'],
        ], [], ['photo' => 'foto', 'caption' => 'descripción'])->validate();

        return $this->asUser($ctx, function () use ($record, $photo, $data, $ctx) {
            $ev = $this->service()->addEvidence($record, $photo, $data['caption'] ?? null, $ctx->user->id);
            if (! $ev) {
                throw new DomainException('No se pudo procesar la imagen.');
            }
            $record->touch();

            return $record->fresh();
        });
    }

    private function sign(Pickup $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validateWith($data, [
            'signature_data' => ['required', 'string', 'max:1500000'],
            'signed_by_name' => ['nullable', 'string', 'max:160'],
        ], [], ['signature_data' => 'firma', 'signed_by_name' => 'nombre de quien firma']);

        return $this->asUser($ctx, function () use ($record, $v) {
            $this->service()->saveSignature($record, $v['signature_data'], $v['signed_by_name'] ?? null);

            return $record->fresh();
        });
    }
}
