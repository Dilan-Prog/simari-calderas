<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\Delivery;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Paqueterías (modelo Delivery, tabla carriers). Reglas = DeliveryController.
 * Borrar (con internet) se bloquea si hay envíos o recolecciones que la usan
 * (FK sin cascada).
 *
 * OJO: la tabla no tiene `updated_at` (Delivery::UPDATED_AT = null), así que
 * no hay control de versión: gana el último que guarda.
 */
class CarrierAdapter extends OperacionAdapter
{
    public function rules(?Model $record = null): array
    {
        return [
            'name'                  => ['required', 'string', 'max:120', Rule::unique('carriers', 'name')->ignore($record?->getKey())],
            'code'                  => ['required', 'string', 'max:50', Rule::unique('carriers', 'code')->ignore($record?->getKey())],
            'tracking_url_template' => ['nullable', 'string', 'max:255'],
            'phone'                 => ['nullable', 'string', 'max:30'],
            'website'               => ['nullable', 'string', 'max:255'],
            'is_active'             => ['nullable', 'boolean'],
            'initials'              => ['nullable', 'string', 'max:4'],
            'bg_color'              => ['nullable', 'string', 'max:7', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'text_color'            => ['nullable', 'string', 'max:7', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'meta_line'             => ['nullable', 'string', 'max:120'],
        ];
    }

    private function fill(Delivery $d, array $v): void
    {
        foreach (['name', 'code', 'tracking_url_template', 'phone', 'website', 'initials', 'bg_color', 'text_color', 'meta_line'] as $k) {
            $d->{$k} = $v[$k] ?? null;
        }
        $d->is_active = (bool) ($v['is_active'] ?? true);
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);

        return $this->asUser($ctx, function () use ($v) {
            $d = new Delivery();
            $this->fill($d, $v);
            $d->save();

            return $d;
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

    public function delete(Model $record, WriteContext $ctx): void
    {
        foreach (['shipments' => 'envíos', 'pickups' => 'recolecciones'] as $table => $label) {
            if (DB::table($table)->where('carrier_id', $record->getKey())->exists()) {
                throw new DomainException("No se puede eliminar «{$record->name}» porque tiene {$label} registrados.");
            }
        }
        $this->asUser($ctx, fn () => $record->delete());
    }
}
