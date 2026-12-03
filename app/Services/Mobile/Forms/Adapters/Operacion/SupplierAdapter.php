<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Proveedores. Reglas = SupplierManageController (store/update/destroy) y
 * SupplierProductController (lista de precios por producto).
 */
class SupplierAdapter extends OperacionAdapter
{
    public function rules(?Model $record = null): array
    {
        return [
            'company_name'      => ['required', 'string', 'max:150', 'regex:/^[\p{L}\p{N}\s.\-_\/,:]+$/u'],
            'contact_name'      => ['nullable', 'string', 'max:150', 'regex:/^[\p{L}\s]+$/u'],
            'phone'             => ['nullable', 'string', 'max:20'],
            'email'             => ['nullable', 'email', 'max:150', Rule::unique('suppliers', 'email')->ignore($record?->getKey())],
            'address'           => ['nullable', 'string'],
            'rfc'               => ['nullable', 'string', 'max:20'],
            'tipo_persona'      => ['nullable', 'in:fisica,moral'],
            'website'           => ['nullable', 'string', 'max:255', 'regex:/^[\p{L}\p{N}\s.\-_\/,:]+$/u'],
            'status'            => ['required', 'in:active,inactive,suspended'],
            'payment_terms'     => ['nullable', 'string', 'max:100'],
            'notes'             => ['nullable', 'string'],
            'rating_quality'    => ['nullable', 'integer', 'min:0', 'max:5'],
            'rating_compliance' => ['nullable', 'integer', 'min:0', 'max:5'],
        ];
    }

    public function messages(): array
    {
        return [
            'company_name.regex' => 'El nombre de la empresa no puede contener caracteres especiales.',
            'contact_name.regex' => 'El contacto principal solo puede contener letras y espacios.',
            'website.regex'      => 'El sitio web no puede contener caracteres especiales.',
        ];
    }

    private function fill(Supplier $s, array $v): void
    {
        foreach (['company_name', 'contact_name', 'phone', 'email', 'address', 'rfc', 'tipo_persona', 'website', 'status', 'payment_terms', 'notes'] as $k) {
            $s->{$k} = $v[$k] ?? null;
        }
        $s->rating_quality = $v['rating_quality'] ?? 0;
        $s->rating_compliance = $v['rating_compliance'] ?? 0;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);

        return $this->asUser($ctx, function () use ($v) {
            $s = new Supplier();
            $this->fill($s, $v);
            $s->save();

            return $s;
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data, $record);

        return $this->asUser($ctx, function () use ($record, $v) {
            $this->fill($record, $v);
            $record->save();

            return $record;
        });
    }

    /** Bloqueos del panel (OC) más los de la BD (CxP y pagos con FK restrictiva). */
    public function delete(Model $record, WriteContext $ctx): void
    {
        $this->asUser($ctx, function () use ($record) {
            DB::transaction(function () use ($record) {
                $s = Supplier::lockForUpdate()->findOrFail($record->getKey());
                if (DB::table('purchase_orders')->where('supplier_id', $s->id)->exists()) {
                    throw new DomainException("No se puede eliminar \"{$s->company_name}\" porque tiene órdenes de compra asociadas.");
                }
                foreach (['payables' => 'cuentas por pagar', 'payments' => 'pagos'] as $table => $label) {
                    if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'supplier_id')
                        && DB::table($table)->where('supplier_id', $s->id)->exists()) {
                        throw new DomainException("No se puede eliminar \"{$s->company_name}\" porque tiene {$label} asociadas.");
                    }
                }
                $s->products()->detach();
                $s->delete();
            });
        });
    }

    /**
     * Acción `price`: alta/edición/baja de un renglón de la lista de precios
     * (suppliers_products), igual que SupplierProductController.
     */
    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'price') {
            throw $this->unknownAction($action);
        }

        $v = $this->validateWith($data, [
            'product_id'     => ['required', 'integer', 'exists:products,id'],
            'sku'            => ['nullable', 'string', 'max:100'],
            'cost'           => ['nullable', 'numeric', 'min:0'],
            'lead_time_days' => ['nullable', 'integer', 'min:0'],
            'is_primary'     => ['nullable', 'boolean'],
            'remove'         => ['nullable', 'boolean'],
        ], [], ['product_id' => 'producto', 'cost' => 'costo', 'lead_time_days' => 'días de entrega']);

        return $this->asUser($ctx, function () use ($record, $v) {
            DB::transaction(function () use ($record, $v) {
                $row = SupplierProduct::where('supplier_id', $record->getKey())
                    ->where('product_id', $v['product_id'])->lockForUpdate()->first();

                if (! empty($v['remove'])) {
                    $row?->delete();

                    return;
                }

                $attrs = [
                    'sku'            => $v['sku'] ?? null,
                    'cost'           => $v['cost'] ?? null,
                    'lead_time_days' => $v['lead_time_days'] ?? null,
                    'is_primary'     => (bool) ($v['is_primary'] ?? false),
                ];
                if ($row) {
                    $row->update($attrs);
                } else {
                    $row = SupplierProduct::create($attrs + ['supplier_id' => $record->getKey(), 'product_id' => $v['product_id']]);
                }
                if ($row->is_primary) {
                    SupplierProduct::demoteOtherPrimaries((int) $v['product_id'], $row->id);
                }
            });
            $record->touch();

            return $record->fresh();
        });
    }
}
