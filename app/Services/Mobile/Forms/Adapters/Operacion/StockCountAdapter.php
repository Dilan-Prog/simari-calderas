<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\StockCount;
use App\Services\Mobile\Forms\WriteContext;
use App\Services\Mobile\Guards\StockGuard;
use App\Services\StockCountService;
use App\Support\Mobile\RetryOnDuplicate;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Conteos físicos (StockCountService). Crear (toma la foto del saldo), cerrar
 * y ajustar van con internet; capturar cantidades se encola (`capture`, lista
 * de {line_id, counted_quantity}) y el servicio revalida que el conteo siga
 * abierto. Último valor por línea gana.
 *
 * Ajustar: además de las reglas del panel, se rechaza si algún ajuste negativo
 * dejaría el saldo actual del almacén en negativo (el ajuste se calcula contra
 * la foto del conteo y el almacén pudo moverse mientras tanto).
 */
class StockCountAdapter extends OperacionAdapter
{
    private function service(): StockCountService
    {
        return app(StockCountService::class);
    }

    public function rules(?Model $record = null): array
    {
        return [
            'warehouse_id'  => ['required', 'integer', 'exists:warehouses,id'],
            'mode'          => ['required', 'in:all,category,products'],
            'category_id'   => ['required_if:mode,category', 'nullable', 'integer', 'exists:product_categories,id'],
            'product_ids'   => ['required_if:mode,products', 'nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'notes'         => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function values(Model $record): array
    {
        return [
            'warehouse_id' => $record->warehouse_id,
            'notes'        => $record->notes,
            'status'       => $record->status,
            'lines'        => $record->lines()->get()->map(fn ($l) => [
                'id'               => $l->id,
                'product_id'       => $l->product_id,
                'system_quantity'  => (int) $l->system_quantity,
                'counted_quantity' => $l->counted_quantity === null ? null : (int) $l->counted_quantity,
            ])->values()->all(),
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);

        return $this->asUser($ctx, fn () => RetryOnDuplicate::run(fn () => $this->service()->create(
            (int) $v['warehouse_id'], $v['mode'], $v['product_ids'] ?? [],
            isset($v['category_id']) ? (int) $v['category_id'] : null, $v['notes'] ?? null, $ctx->user->id
        ), 3));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Un conteo no se edita: captura las cantidades de sus líneas.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        if (! in_array($record->status, ['abierto', 'en_conteo'], true)) {
            throw new DomainException('Solo se pueden eliminar conteos abiertos.');
        }
        $this->asUser($ctx, fn () => $record->delete());
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return match ($action) {
            'capture', 'close' => in_array($record->status, ['abierto', 'en_conteo'], true),
            'adjust'           => $record->status === 'cerrado',
            default            => false,
        };
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var StockCount $record */
        return match ($action) {
            'capture' => $this->capture($record, $data, $ctx),
            'close'   => $this->asUser($ctx, fn () => $this->service()->close($record, $ctx->user->id)),
            'adjust'  => $this->adjust($record, $ctx),
            default   => throw $this->unknownAction($action),
        };
    }

    private function capture(StockCount $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validateWith($data, [
            'lines'                    => ['required', 'array', 'min:1'],
            'lines.*.line_id'          => ['required', 'integer'],
            'lines.*.counted_quantity' => ['nullable', 'integer', 'min:0'],
        ], ['lines.required' => 'Captura al menos una línea.'], ['lines.*.counted_quantity' => 'cantidad contada']);

        if (! in_array($record->status, ['abierto', 'en_conteo'], true)) {
            throw $this->conflict($record, 'El conteo ya está cerrado: ya no acepta capturas.');
        }
        $lineIds = $record->lines()->pluck('id')->all();
        foreach ($v['lines'] as $row) {
            if (! in_array((int) $row['line_id'], $lineIds, true)) {
                throw new DomainException('Una de las líneas no pertenece a este conteo.');
            }
        }

        return $this->asUser($ctx, function () use ($record, $v) {
            DB::transaction(function () use ($record, $v) {
                foreach ($v['lines'] as $row) {
                    $counted = $row['counted_quantity'] ?? null;
                    $this->service()->saveLine($record, (int) $row['line_id'], $counted === null ? null : (int) $counted);
                }
            });

            return $record->fresh();
        });
    }

    private function adjust(StockCount $record, WriteContext $ctx): Model
    {
        return $this->asUser($ctx, fn () => DB::transaction(function () use ($record) {
            $count = StockCount::lockForUpdate()->findOrFail($record->getKey());
            if ($count->status === 'cerrado') {
                $negatives = $count->lines()->whereNotNull('counted_quantity')->where('difference', '<', 0)->get();
                foreach ($negatives as $line) {
                    StockGuard::ensureAvailable((int) $count->warehouse_id, (int) $line->product_id, abs((int) $line->difference));
                }
            }

            return $this->service()->applyAdjustments($count);
        }));
    }
}
