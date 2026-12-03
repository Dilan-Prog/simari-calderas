<?php

namespace App\Services\Mobile\Forms;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Adaptador por defecto: valida con rules() y asigna campo por campo los `fields`
 * declarados (nunca fill() a ciegas). Los módulos con lógica propia sobrescriben
 * create/update/delete/action y llaman a los servicios del panel.
 */
class BaseAdapter implements ModuleFormAdapter
{
    protected string $key = '';

    protected array $definition = [];

    /** Pedir siempre el chequeo de versión (formularios que reemplazan todo). */
    public bool $alwaysCheckVersion = false;

    public function setDefinition(string $key, array $definition): static
    {
        $this->key = $key;
        $this->definition = $definition;

        return $this;
    }

    public function modelClass(): string
    {
        // El motor copia `model` de config/mobile_modules si mobile_forms no lo declara.
        return $this->definition['model'] ?? '';
    }

    /** @return array<int, array> campos declarados (primer nivel) */
    public function fields(): array
    {
        return (array) ($this->definition['fields'] ?? []);
    }

    /** Reglas de validación de Laravel. Por defecto se derivan de `fields`. */
    public function rules(?Model $record = null): array
    {
        return FieldRules::fromFields($this->fields(), $record !== null);
    }

    public function messages(): array
    {
        return [];
    }

    public function validate(array $data, ?Model $record = null): array
    {
        return Validator::make($data, $this->rules($record), $this->messages(), FieldRules::attributes($this->fields()))->validate();
    }

    public function values(Model $record): array
    {
        $out = [];
        foreach ($this->fields() as $field) {
            $type = $field['type'] ?? 'text';
            if (! empty($field['write_only'])) {
                continue; // solo escritura (p. ej. costo): nunca se devuelve
            }
            if (in_array($type, ['secret', 'photo', 'photos', 'file', 'signature', 'lines'], true)) {
                if ($type === 'secret') {
                    $out[$field['key']] = ['has_value' => filled($record->getAttribute($field['key']))];
                }
                continue;
            }
            $out[$field['key']] = $this->normalize(data_get($record, $field['key']), $type);
        }

        return $out;
    }

    protected function normalize(mixed $value, string $type): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }
        if ($value instanceof DateTimeInterface) {
            return match ($type) {
                'date' => $value->format('Y-m-d'),
                'time' => $value->format('H:i'),
                default => $value->format(DATE_ATOM),
            };
        }
        if ($type === 'bool') {
            return (bool) $value;
        }

        return $value;
    }

    /** Asigna los campos simples validados al modelo. */
    protected function assign(Model $record, array $validated, bool $updating): void
    {
        foreach ($this->fields() as $field) {
            $key = $field['key'];
            $type = $field['type'] ?? 'text';
            if (! array_key_exists($key, $validated) || str_contains($key, '.')) {
                continue;
            }
            if ($updating && ! empty($field['readonly_on_update'])) {
                continue;
            }
            if (! $updating && ! empty($field['readonly_on_create'])) {
                continue;
            }
            if (in_array($type, ['lines', 'photo', 'photos', 'file', 'signature'], true)) {
                continue;
            }
            if (($type === 'secret' || ! empty($field['write_only'])) && blank($validated[$key])) {
                continue; // vacío = conservar
            }
            $record->setAttribute($key, $validated[$key]);
        }
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $validated = $this->validate($data);
        $class = $this->modelClass();

        return DB::transaction(function () use ($class, $validated) {
            /** @var Model $record */
            $record = new $class();
            $this->assign($record, $validated, false);
            $record->save();

            return $record;
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        $validated = $this->validate($data, $record);

        return DB::transaction(function () use ($record, $validated) {
            $this->assign($record, $validated, true);
            $record->save();

            return $record;
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        $record->delete();
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException("Acción «{$action}» no disponible.");
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return true;
    }

    /** Avisos no bloqueantes de la última escritura (el motor los manda en `warnings`). */
    protected array $warnings = [];

    public function warnings(): array
    {
        return $this->warnings;
    }

    protected function warn(string $message): void
    {
        $this->warnings[] = $message;
    }
}
