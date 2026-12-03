<?php

namespace App\Services\Mobile\Forms;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Catálogos dependientes de un campo `relation` (docs/api-movil-escrituras.md § 1).
 *
 * El `source` declara de qué depende el catálogo:
 *
 *  - Modelo:
 *      'filter_by_record' => ['columna' => 'atributo_del_registro'],   // p. ej. ['program_id' => 'id']
 *      'filter_by_field'  => ['columna' => 'campo_del_formulario'],     // p. ej. ['sales_order_id' => 'sales_order_id']
 *    El catálogo queda acotado a `columna = valor`.
 *  - Callback:
 *      'filter_by_record' => true,                       // recibe 'record' (Model, o null en altas)
 *      'filter_by_field'  => ['direction', 'customer_id'],  // recibe 'depends' => [campo => valor]
 *    Con `ids[]` el callback DEBE seguir aplicando los filtros de dependencia
 *    (no los de estado): así el motor valida el valor elegido.
 *
 * Un nombre de campo se resuelve así: subcampo hermano del mismo renglón (si el
 * `lines` lo declara), si no un campo del formulario (o del diálogo de la acción),
 * y si tampoco viene en los datos, el atributo del registro (edición y acciones).
 *
 * En el esquema público el motor expone `depends_on: [campos]` y
 * `filter_by_record: true`; la app manda `record_id` y `depends[campo]=valor` al
 * catálogo. Al escribir, el motor valida que cada valor elegido cumpla esos
 * filtros (422 en la ruta del campo, p. ej. `items.0.sales_order_item_id`).
 */
class FieldDependencies
{
    /** Llaves del campo (fuera de `source`) que antes se usaban como pista; ahora van dentro de `source`. */
    public const LEGACY_FIELD_KEYS = ['filter_by_record', 'filter_by_field', 'scope', 'options_from_values'];

    public static function source(array $field): array
    {
        return (array) ($field['source'] ?? []);
    }

    public static function isCallback(array $field): bool
    {
        return ! empty(self::source($field)['callback']);
    }

    /** Mapa columna ⇐ atributo del registro (modelo) o `true` (callback). */
    public static function recordFilter(array $field): array|bool
    {
        $f = self::source($field)['filter_by_record'] ?? null;
        if (self::isCallback($field)) {
            return (bool) $f;
        }

        return is_array($f) ? $f : [];
    }

    /** Mapa columna ⇐ campo (modelo) o lista de campos (callback). */
    public static function fieldFilter(array $field): array
    {
        return (array) (self::source($field)['filter_by_field'] ?? []);
    }

    public static function usesRecord(array $field): bool
    {
        $r = self::recordFilter($field);

        return is_bool($r) ? $r : $r !== [];
    }

    /** @return string[] campos de los que depende el catálogo (para el esquema público) */
    public static function dependsOn(array $field): array
    {
        return array_values(array_unique(array_map('strval', array_values(self::fieldFilter($field)))));
    }

    public static function hasDependencies(array $field): bool
    {
        return self::usesRecord($field) || self::dependsOn($field) !== [];
    }

    /**
     * Aplica los filtros de dependencia de un source de modelo. Devuelve false si
     * falta algún valor del que depende (la app aún no lo elige): el catálogo va vacío.
     */
    public static function applyToQuery(Builder $query, array $source, ?Model $record, array $depends): bool
    {
        $model = $query->getModel();
        foreach ((array) ($source['filter_by_record'] ?? []) as $column => $attribute) {
            $value = $record ? self::scalar(data_get($record, $attribute)) : null;
            if ($value === null) {
                return false;
            }
            $query->where($model->qualifyColumn((string) $column), $value);
        }
        foreach ((array) ($source['filter_by_field'] ?? []) as $column => $fieldKey) {
            $value = self::scalar($depends[$fieldKey] ?? null);
            if ($value === null || $value === '') {
                return false;
            }
            $query->where($model->qualifyColumn((string) $column), $value);
        }

        return true;
    }

    private static function scalar(mixed $v): mixed
    {
        if ($v instanceof \BackedEnum) {
            return $v->value;
        }

        return is_scalar($v) ? $v : null;
    }

    // ── Validación al escribir ──────────────────────────────────────────────

    /**
     * Revisa que los valores elegidos en campos con catálogo dependiente cumplan
     * los filtros de dependencia. Lanza ValidationException (422).
     *
     * @param  array  $fields  campos del formulario o del diálogo de la acción
     */
    public static function validate(array $fields, array $data, ?Model $record, User $user, string $module, bool $updating = false): void
    {
        $errors = [];
        $catalog = app(FormCatalog::class);

        foreach ($fields as $field) {
            if (! is_array($field) || empty($field['key'])) {
                continue;
            }
            if ($updating && ! empty($field['readonly_on_update'])) {
                continue;
            }
            $key = $field['key'];
            $type = $field['type'] ?? 'text';

            if ($type === 'relation' && self::hasDependencies($field) && array_key_exists($key, $data)) {
                $depends = self::dependValues($field, $data, [], [], $record);
                if ($msg = self::check($catalog, $module, $field, $data[$key], $record, $depends, $user, $fields)) {
                    $errors[$key] = $msg;
                }
            }

            if ($type === 'lines' && is_array($data[$key] ?? null)) {
                $subFields = (array) ($field['fields'] ?? []);
                $siblings = array_flip(array_filter(array_map(fn ($f) => is_array($f) ? ($f['key'] ?? null) : null, $subFields)));
                foreach ($data[$key] as $i => $line) {
                    if (! is_array($line)) {
                        continue;
                    }
                    foreach ($subFields as $sub) {
                        if (! is_array($sub) || ($sub['type'] ?? null) !== 'relation' || ! self::hasDependencies($sub)
                            || ! array_key_exists($sub['key'] ?? '', $line)) {
                            continue;
                        }
                        $depends = self::dependValues($sub, $data, $line, $siblings, $record);
                        if ($msg = self::check($catalog, $module, $sub, $line[$sub['key']], $record, $depends, $user, array_merge($fields, $subFields))) {
                            $errors["$key.$i.{$sub['key']}"] = $msg;
                        }
                    }
                }
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Valores de las dependencias: hermano del renglón → campo del formulario → atributo del registro. */
    public static function dependValues(array $field, array $data, array $line, array $siblings, ?Model $record): array
    {
        $out = [];
        foreach (self::dependsOn($field) as $name) {
            if (isset($siblings[$name])) {
                $out[$name] = $line[$name] ?? null;
            } elseif (array_key_exists($name, $data)) {
                $out[$name] = $data[$name];
            } else {
                $out[$name] = $record ? self::scalar(data_get($record, $name)) : null;
            }
        }

        return $out;
    }

    /** null si el valor es válido; si no, el mensaje de error. */
    private static function check(FormCatalog $catalog, string $module, array $field, mixed $value, ?Model $record, array $depends, User $user, array $allFields): ?string
    {
        $values = array_values(array_filter(
            array_map(fn ($v) => is_scalar($v) ? (string) $v : null, is_array($value) ? $value : [$value]),
            fn ($v) => $v !== null && $v !== ''
        ));
        if (! $values) {
            return null;
        }
        // Modelo: sin registro o sin el valor del que depende no se puede acotar
        // (p. ej. alta, o campo obligatorio vacío): lo decide el adaptador.
        // Un callback recibe lo que haya y decide él.
        if (! self::isCallback($field)) {
            if (self::usesRecord($field) && ! $record) {
                return null;
            }
            foreach ($depends as $v) {
                if ($v === null || $v === '') {
                    return null;
                }
            }
        }

        $valid = array_map('strval', $catalog->dependentValues($module, $field, $user, $values, $record, $depends));
        if (! array_diff($values, $valid)) {
            return null;
        }

        $labels = [];
        foreach (self::dependsOn($field) as $name) {
            $labels[] = '«' . self::labelOf($allFields, $name) . '»';
        }
        $target = $labels ? implode(', ', $labels) : 'este registro';
        if ($labels && self::usesRecord($field)) {
            $target = 'este registro y ' . $target;
        }

        return 'La opción elegida en «' . ($field['label'] ?? $field['key']) . "» no corresponde a {$target}.";
    }

    private static function labelOf(array $fields, string $key): string
    {
        foreach ($fields as $f) {
            if (is_array($f) && ($f['key'] ?? null) === $key) {
                return (string) ($f['label'] ?? $key);
            }
        }

        return $key;
    }
}
