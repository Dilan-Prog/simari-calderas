<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\ProductionOrder;
use App\Services\Erp\DocumentFlow;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\ProductionService;
use App\Support\Mobile\RetryOnDuplicate;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * Órdenes de producción (ProductionService). El borrador se encola y el
 * servidor revalida la BOM vigente; liberar, consumir, terminar y cancelar
 * mueven inventario y reservas y van con internet. Consumir valida existencias
 * en el servicio (nunca deja saldo negativo); terminar usa el token del
 * servicio contra doble registro (por defecto la Idempotency-Key).
 */
class ProductionOrderAdapter extends OperacionAdapter
{
    private function service(): ProductionService
    {
        return app(ProductionService::class);
    }

    public function rules(?Model $record = null): array
    {
        $rules = [
            'warehouse_id'   => ['nullable', 'integer', 'exists:warehouses,id'],
            'project_id'     => ['nullable', 'integer', 'exists:projects,id'],
            'sales_order_id' => ['nullable', 'integer', 'exists:sales_orders,id'],
            'due_date'       => ['nullable', 'date'],
            'start_date'     => ['nullable', 'date'],
            'notes'          => ['nullable', 'string', 'max:5000'],
        ];
        if (! $record) {
            $rules['product_id'] = ['required', 'integer', 'exists:products,id'];
            $rules['quantity'] = ['required', 'numeric', 'gt:0', 'max:99999999'];
        } else {
            unset($rules['warehouse_id']); // el panel no cambia el almacén al editar
        }

        return $rules;
    }

    public function values(Model $record): array
    {
        return [
            'product_id'     => $record->product_id,
            'quantity'       => (float) $record->quantity_planned,
            'warehouse_id'   => $record->warehouse_id,
            'project_id'     => $record->project_id,
            'sales_order_id' => $record->sales_order_id,
            'due_date'       => $this->dateValue($record->due_date),
            'start_date'     => $this->dateValue($record->start_date),
            'notes'          => $record->notes,
            'status'         => $record->status,
            'components'     => $record->components()->get()->map(fn ($c) => [
                'id'                   => $c->id,
                'component_product_id' => $c->component_product_id,
                'required_quantity'    => (float) $c->required_quantity,
                'consumed_quantity'    => (float) $c->consumed_quantity,
                'unit'                 => $c->unit,
            ])->values()->all(),
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);
        $v['user_id'] = $ctx->user->id;

        return $this->asUser($ctx, fn () => RetryOnDuplicate::run(fn () => $this->service()->create($v), 3));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var ProductionOrder $record */
        if (! $record->isOpen()) {
            throw $this->conflict($record, 'La orden ya no se puede editar.');
        }
        $v = $this->validate($data, $record);

        return $this->asUser($ctx, function () use ($record, $v) {
            $record->update([
                'due_date'       => $v['due_date'] ?? null,
                'start_date'     => $v['start_date'] ?? null,
                'notes'          => $v['notes'] ?? null,
                'project_id'     => $v['project_id'] ?? null,
                'sales_order_id' => $v['sales_order_id'] ?? null,
            ]);

            return $record;
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        if (! in_array($record->status, ['borrador', 'cancelada'], true)) {
            throw new DomainException('Solo se pueden eliminar órdenes en borrador o canceladas.');
        }
        $this->asUser($ctx, function () use ($record) {
            DocumentFlow::unlinkAll($record);
            $record->delete();
        });
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return match ($action) {
            'release'           => $record->status === 'borrador',
            'consume', 'finish' => in_array($record->status, ['liberada', 'en_proceso'], true),
            'cancel'            => in_array($record->status, ['borrador', 'liberada', 'en_proceso'], true) && $record->quantity_produced <= 0,
            default             => false,
        };
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var ProductionOrder $record */
        return match ($action) {
            'release' => $this->asUser($ctx, fn () => $this->service()->release($record, $ctx->user->id)),
            'consume' => $this->consume($record, $data, $ctx),
            'finish'  => $this->finish($record, $data, $ctx),
            'cancel'  => $this->cancel($record, $data, $ctx),
            default   => throw $this->unknownAction($action),
        };
    }

    /** `quantities` = lista {component_id, quantity}; vacío = todo lo pendiente. */
    private function consume(ProductionOrder $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validateWith($data, [
            'quantities'                => ['nullable', 'array'],
            'quantities.*.component_id' => ['required', 'integer'],
            'quantities.*.quantity'     => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'note'                      => ['nullable', 'string', 'max:500'],
        ], [], ['quantities.*.quantity' => 'cantidad', 'note' => 'nota']);

        $q = null;
        if (! empty($v['quantities'])) {
            $ids = $record->components()->pluck('id')->all();
            $q = [];
            foreach ($v['quantities'] as $row) {
                if (! in_array((int) $row['component_id'], $ids, true)) {
                    throw new DomainException('Uno de los componentes no pertenece a esta orden.');
                }
                $q[(int) $row['component_id']] = (float) ($row['quantity'] ?? 0);
            }
        }

        return $this->asUser($ctx, fn () => $this->service()->consume($record, $q, $ctx->user->id, $v['note'] ?? null));
    }

    private function finish(ProductionOrder $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validateWith($data, [
            'quantity' => ['nullable', 'integer', 'gt:0', 'max:99999999'],
            'note'     => ['nullable', 'string', 'max:500'],
            'token'    => ['nullable', 'string', 'max:64'],
        ], [], ['quantity' => 'cantidad terminada', 'note' => 'nota']);

        $token = $v['token'] ?? ($ctx->idempotencyKey ? substr(hash('sha256', $ctx->idempotencyKey), 0, 64) : null);

        return $this->asUser($ctx, fn () => $this->service()->finish(
            $record, isset($v['quantity']) ? (float) $v['quantity'] : null, $ctx->user->id, $v['note'] ?? null, $token
        ));
    }

    private function cancel(ProductionOrder $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validateWith($data, [
            'return_consumed' => ['nullable', 'boolean'],
            'note'            => ['nullable', 'string', 'max:500'],
        ], [], ['note' => 'nota']);

        return $this->asUser($ctx, fn () => $this->service()->cancel(
            $record, $ctx->user->id, (bool) ($v['return_consumed'] ?? false), $v['note'] ?? null
        ));
    }
}
