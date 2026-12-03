<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\ShippingRuleController;
use App\Models\ShippingRule;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de envío: ShippingRuleController (marca O categoría, nunca ambas; una
 * regla por marca/categoría). `scope_type` es solo del formulario.
 */
class ShippingRuleAdapter extends TiendaAdapter
{
    public function values(Model $record): array
    {
        /** @var ShippingRule $record */
        return [
            'scope_type'              => $record->brand_id ? 'brand' : 'category',
            'brand_id'                => $record->brand_id,
            'category_id'             => $record->category_id,
            'shipping_cost'           => $record->shipping_cost !== null ? (float) $record->shipping_cost : null,
            'free_shipping_threshold' => $record->free_shipping_threshold !== null ? (float) $record->free_shipping_threshold : null,
            'quote_separately'        => (bool) $record->quote_separately,
            'is_active'               => (bool) $record->is_active,
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $input = $this->toPanel($data, ['is_active' => '1', 'quote_separately' => '0']);

        return DB::transaction(function () use ($input, $ctx) {
            $body = $this->callPanel(ShippingRuleController::class, 'store', $input, $ctx);

            return ShippingRule::findOrFail($body['shippingRule']['id'] ?? 0);
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        $current = $this->values($record);
        $current['quote_separately'] = $this->bool($current['quote_separately']);
        $current['is_active'] = $this->bool($current['is_active']);
        $input = $this->toPanel($data, array_filter($current, fn ($v) => $v !== null));

        return DB::transaction(function () use ($record, $input, $ctx) {
            $this->callPanel(ShippingRuleController::class, 'update', $input, $ctx, ['id' => $record->getKey()]);

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        $this->callPanel(ShippingRuleController::class, 'destroy', [], $ctx, ['id' => $record->getKey()]);
    }

    private function toPanel(array $data, array $input): array
    {
        $input = $this->merge($input, $data, ['scope_type', 'brand_id', 'category_id', 'shipping_cost', 'free_shipping_threshold']);
        foreach (['quote_separately', 'is_active'] as $flag) {
            if (array_key_exists($flag, $data) && $data[$flag] !== null) {
                $input[$flag] = $this->bool($data[$flag]);
            }
        }

        return array_filter($input, fn ($v) => $v !== null);
    }
}
