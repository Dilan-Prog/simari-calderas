<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\BrandController;
use App\Models\Brand;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marcas: BrandController::store()/update()/destroy() (nombre y slug únicos,
 * redirect_url solo http(s) o ruta relativa, no se borra con productos).
 * El logotipo y su ALT no se editan desde la app: se conservan.
 */
class BrandAdapter extends TiendaAdapter
{
    private const KEYS = ['name', 'slug', 'description', 'redirect_url'];

    private const FLAGS = ['is_active', 'show_on_site'];

    public function values(Model $record): array
    {
        /** @var Brand $record */
        $out = [];
        foreach (self::KEYS as $key) {
            $out[$key] = $record->getAttribute($key);
        }
        foreach (self::FLAGS as $flag) {
            $out[$flag] = $record->getAttribute($flag) === null ? true : (bool) $record->getAttribute($flag);
        }

        return $out;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $input = $this->toPanel($data, ['is_active' => '1', 'show_on_site' => '1']);
        if (blank($input['slug'] ?? null)) {
            $input['slug'] = Str::slug((string) ($input['name'] ?? ''));
        }

        return DB::transaction(function () use ($input, $ctx) {
            $body = $this->callPanel(BrandController::class, 'store', $input, $ctx);

            return Brand::findOrFail($body['brand']['id'] ?? 0);
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Brand $record */
        $input = $this->toPanel($data, $this->currentInput($record));

        return DB::transaction(function () use ($record, $input, $ctx) {
            $this->callPanel(BrandController::class, 'update', $input, $ctx, ['id' => (string) $record->getKey()]);

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        $this->guardForeignKeys(
            fn () => $this->callPanel(BrandController::class, 'destroy', [], $ctx, ['id' => (string) $record->getKey()]),
            'No se puede eliminar la marca porque otros registros la usan.'
        );
    }

    private function currentInput(Brand $b): array
    {
        return array_filter([
            'name'         => $b->name,
            'slug'         => $b->slug,
            'description'  => $b->description,
            'logo_url'     => $this->raw($b, 'logo_url'),
            'logo_alt'     => $b->logo_alt,
            'redirect_url' => $b->redirect_url,
            'is_active'    => $this->bool($b->is_active),
            'show_on_site' => $b->show_on_site === null ? '1' : $this->bool($b->show_on_site),
        ], fn ($v) => $v !== null);
    }

    private function toPanel(array $data, array $input): array
    {
        $input = $this->merge($input, $data, self::KEYS);
        foreach (self::FLAGS as $flag) {
            if (array_key_exists($flag, $data) && $data[$flag] !== null) {
                $input[$flag] = $this->bool($data[$flag]);
            }
        }

        return array_filter($input, fn ($v) => $v !== null);
    }
}
