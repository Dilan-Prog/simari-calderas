<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\Bom;
use App\Services\BomService;
use App\Services\Mobile\Forms\WriteContext;
use App\Support\Mobile\RetryOnDuplicate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Listas de materiales (BomService). Alta y edición con líneas se encolan; el
 * servidor revalida ciclos (BomService::validateLines) y la versión base. La
 * app nunca cambia la vigencia en el alta/edición: activar (desactiva las demás
 * versiones y cambia el costo y el MRP al momento) y borrar van con internet.
 */
class BomAdapter extends OperacionAdapter
{
    /** La edición reemplaza todas las líneas. */
    public bool $alwaysCheckVersion = true;

    private function service(): BomService
    {
        return app(BomService::class);
    }

    public function rules(?Model $record = null): array
    {
        $rules = [
            'name'                         => ['nullable', 'string', 'max:255'],
            'yield_quantity'               => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'notes'                        => ['nullable', 'string', 'max:5000'],
            'lines'                        => ['required', 'array', 'min:1'],
            'lines.*.component_product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.quantity'             => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'lines.*.unit'                 => ['nullable', 'string', 'max:30'],
            'lines.*.scrap_percent'        => ['nullable', 'numeric', 'min:0', 'max:999.99'],
            'lines.*.notes'                => ['nullable', 'string', 'max:255'],
        ];
        if (! $record) {
            $rules['product_id'] = ['required', 'integer', 'exists:products,id'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'product_id.required' => 'Selecciona el producto fabricado.',
            'lines.required'      => 'Agrega al menos un componente.',
            'lines.min'           => 'Agrega al menos un componente.',
        ];
    }

    public function values(Model $record): array
    {
        return [
            'product_id'     => $record->product_id,
            'name'           => $record->name,
            'yield_quantity' => (float) $record->yield_quantity,
            'notes'          => $record->notes,
            'is_active'      => (bool) $record->is_active,
            'version'        => (int) $record->version,
            'lines'          => $record->lines()->get()->map(fn ($l) => [
                'id'                   => $l->id,
                'component_product_id' => $l->component_product_id,
                'quantity'             => (float) $l->quantity,
                'unit'                 => $l->unit,
                'scrap_percent'        => (float) $l->scrap_percent,
                'notes'                => $l->notes,
            ])->values()->all(),
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);
        $header = [
            'product_id'     => (int) $v['product_id'],
            'name'           => $v['name'] ?? null,
            'yield_quantity' => $v['yield_quantity'],
            'notes'          => $v['notes'] ?? null,
            'is_active'      => false, // activar es solo con internet
        ];

        return $this->asUser($ctx, fn () => RetryOnDuplicate::run(
            fn () => $this->service()->create($header, array_values($v['lines'])),
            3
        ));
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data, $record);

        return $this->asUser($ctx, fn () => DB::transaction(function () use ($record, $v, $ctx) {
            $bom = Bom::lockForUpdate()->findOrFail($record->getKey());
            $this->assertVersion($bom, $ctx);
            // Sin `is_active`: la vigencia no cambia al editar desde la app.
            $bom = $this->service()->update($bom, [
                'name'           => $v['name'] ?? null,
                'yield_quantity' => $v['yield_quantity'],
                'notes'          => $v['notes'] ?? null,
            ], array_values($v['lines']));
            $bom->touch();

            return $bom;
        }));
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        $this->asUser($ctx, fn () => $record->delete());
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return $action === 'activate' ? ! $record->is_active : false;
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'activate') {
            throw $this->unknownAction($action);
        }

        return $this->asUser($ctx, fn () => $this->service()->activate($record));
    }
}
