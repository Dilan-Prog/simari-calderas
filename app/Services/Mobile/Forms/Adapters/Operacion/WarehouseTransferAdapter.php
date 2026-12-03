<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\WarehouseTransfer;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\WarehouseTransferService;
use App\Support\Mobile\RetryOnDuplicate;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * Traspasos entre almacenes (WarehouseTransferService). Borrador con líneas
 * desde la app; enviar (`ship`, valida saldo y descuenta el origen) solo con
 * internet; recibir y cancelar se encolan y el servicio revalida el estatus
 * (los tres son idempotentes en el servicio).
 */
class WarehouseTransferAdapter extends OperacionAdapter
{
    /** La edición reemplaza todas las líneas. */
    public bool $alwaysCheckVersion = true;

    private function service(): WarehouseTransferService
    {
        return app(WarehouseTransferService::class);
    }

    public function rules(?Model $record = null): array
    {
        return [
            'from_warehouse_id'  => ['required', 'integer', 'exists:warehouses,id'],
            'to_warehouse_id'    => ['required', 'integer', 'exists:warehouses,id', 'different:from_warehouse_id'],
            'notes'              => ['nullable', 'string', 'max:1000'],
            'lines'              => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.quantity'   => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'to_warehouse_id.different' => 'El almacén de origen y el de destino deben ser distintos.',
            'lines.required'            => 'Agrega al menos un producto.',
            'lines.min'                 => 'Agrega al menos un producto.',
        ];
    }

    public function values(Model $record): array
    {
        return [
            'from_warehouse_id' => $record->from_warehouse_id,
            'to_warehouse_id'   => $record->to_warehouse_id,
            'notes'             => $record->notes,
            'status'            => $record->status,
            'lines'             => $record->lines()->get()->map(fn ($l) => [
                'id'                => $l->id,
                'product_id'        => $l->product_id,
                'quantity'          => (int) $l->quantity,
                'received_quantity' => $l->received_quantity === null ? null : (int) $l->received_quantity,
            ])->values()->all(),
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);

        return $this->asUser($ctx, fn () => RetryOnDuplicate::run(fn () => $this->service()->create(
            (int) $v['from_warehouse_id'], (int) $v['to_warehouse_id'], $v['lines'], $v['notes'] ?? null, $ctx->user->id
        ), 3));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data, $record);
        if ($record->status !== 'borrador') {
            throw $this->conflict($record, 'Solo se puede editar un traspaso en borrador.');
        }
        $this->assertVersion($record, $ctx);

        return $this->asUser($ctx, function () use ($record, $v) {
            $transfer = $this->service()->updateDraft(
                $record, (int) $v['from_warehouse_id'], (int) $v['to_warehouse_id'], $v['lines'], $v['notes'] ?? null
            );
            $transfer->touch(); // nueva versión aunque solo cambien las líneas

            return $transfer;
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        if ($record->status !== 'borrador') {
            throw new DomainException('Solo se pueden eliminar traspasos en borrador.');
        }
        $this->asUser($ctx, fn () => $record->delete());
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return match ($action) {
            'ship'    => $record->status === 'borrador',
            'receive' => $record->status === 'en_transito',
            'cancel'  => in_array($record->status, ['borrador', 'en_transito'], true),
            default   => false,
        };
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var WarehouseTransfer $record */
        return match ($action) {
            'ship'    => $this->asUser($ctx, fn () => $this->service()->ship($record, $ctx->user->id)),
            'receive' => $this->receive($record, $data, $ctx),
            'cancel'  => $this->cancel($record, $ctx),
            default   => throw $this->unknownAction($action),
        };
    }

    /** `received` = lista {line_id, received_quantity}; las omitidas se reciben completas. */
    private function receive(WarehouseTransfer $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validateWith($data, [
            'received'                     => ['nullable', 'array'],
            'received.*.line_id'           => ['required', 'integer'],
            'received.*.received_quantity' => ['nullable', 'integer', 'min:0'],
            'receipt_notes'                => ['nullable', 'string', 'max:1000'],
        ], [], ['receipt_notes' => 'nota de recepción']);

        if (! in_array($record->status, ['en_transito', 'recibido'], true)) {
            throw $this->conflict($record, 'Solo se puede recibir un traspaso en tránsito (estatus actual: '.WarehouseTransfer::statusLabel($record->status).').');
        }

        $lineIds = $record->lines()->pluck('id')->all();
        $received = [];
        foreach ($v['received'] ?? [] as $row) {
            if (! in_array((int) $row['line_id'], $lineIds, true)) {
                throw new DomainException('Una de las líneas no pertenece a este traspaso.');
            }
            $received[(int) $row['line_id']] = $row['received_quantity'] ?? null;
        }

        return $this->asUser($ctx, fn () => $this->service()->receive($record, $received, $v['receipt_notes'] ?? null, $ctx->user->id));
    }

    private function cancel(WarehouseTransfer $record, WriteContext $ctx): Model
    {
        if ($record->status === 'recibido') {
            throw $this->conflict($record, 'Un traspaso recibido ya no se puede cancelar.');
        }

        return $this->asUser($ctx, fn () => $this->service()->cancel($record, $ctx->user->id));
    }
}
