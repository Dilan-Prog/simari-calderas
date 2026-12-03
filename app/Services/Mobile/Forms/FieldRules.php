<?php

namespace App\Services\Mobile\Forms;

/**
 * Reglas de validación de Laravel derivadas de los `fields` de config/mobile_forms.
 * Son el punto de partida: los adaptadores con lógica propia las amplían o reemplazan
 * con las reglas del panel.
 */
class FieldRules
{
    public static function fromFields(array $fields, bool $updating = false, string $prefix = ''): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $key = $prefix.$field['key'];
            $type = $field['type'] ?? 'text';
            if ($updating && ! empty($field['readonly_on_update'])) {
                continue;
            }
            if (! $updating && ! empty($field['readonly_on_create']) && $prefix === '') {
                continue; // solo se captura al editar
            }
            $r = [];
            // secret y write_only: en edición vacío = conservar, así que no son obligatorios.
            $required = ! empty($field['required']) && ! (($type === 'secret' || ! empty($field['write_only'])) && $updating);
            $r[] = $required ? 'required' : 'nullable';

            switch ($type) {
                case 'text': case 'longtext': case 'phone': case 'secret': case 'color':
                    $r[] = 'string';
                    $r[] = 'max:'.($field['max'] ?? ($type === 'longtext' ? 20000 : 255));
                    if ($type === 'color') {
                        $r[] = 'regex:/^#[0-9A-Fa-f]{6}$/';
                    }
                    break;
                case 'email':
                    $r[] = 'email';
                    $r[] = 'max:'.($field['max'] ?? 255);
                    break;
                case 'url':
                    $r[] = 'url';
                    $r[] = 'max:'.($field['max'] ?? 500);
                    break;
                case 'integer':
                    $r[] = 'integer';
                    break;
                case 'number': case 'money': case 'percent':
                    $r[] = 'numeric';
                    break;
                case 'date':
                    $r[] = 'date_format:Y-m-d';
                    break;
                case 'time':
                    $r[] = 'regex:/^\d{2}:\d{2}(:\d{2})?$/';
                    break;
                case 'datetime':
                    $r[] = 'date';
                    break;
                case 'bool':
                    $r[] = 'boolean';
                    break;
                case 'select':
                    $values = array_map(fn ($o) => (string) ($o['value'] ?? $o), (array) ($field['options'] ?? []));
                    if ($values) {
                        $r[] = 'in:'.implode(',', $values);
                    }
                    break;
                case 'multiselect': case 'tags': case 'keyvalue':
                    $r[] = 'array';
                    break;
                case 'relation':
                    $r[] = ! empty($field['multiple']) ? 'array' : 'integer';
                    break;
                case 'lines':
                    $r[] = 'array';
                    if (isset($field['min'])) {
                        $r[] = 'min:'.$field['min'];
                    }
                    $rules = array_merge($rules, self::fromFields((array) ($field['fields'] ?? []), false, $key.'.*.'));
                    break;
                case 'signature':
                    $r[] = 'string';
                    $r[] = 'max:1500000';
                    break;
                case 'photo': case 'photos': case 'file':
                    // Los archivos llegan aparte (WriteContext::$files).
                    continue 2;
            }
            if (isset($field['min']) && in_array($type, ['integer', 'number', 'money', 'percent'], true)) {
                $r[] = 'min:'.$field['min'];
            }
            if (isset($field['pattern'])) {
                $r[] = 'regex:'.$field['pattern'];
            }
            $rules[$key] = $r;
        }

        return $rules;
    }

    public static function attributes(array $fields, string $prefix = ''): array
    {
        $out = [];
        foreach ($fields as $field) {
            $out[$prefix.$field['key']] = mb_strtolower($field['label'] ?? $field['key']);
            if (($field['type'] ?? '') === 'lines') {
                $out += self::attributes((array) ($field['fields'] ?? []), $prefix.$field['key'].'.*.');
            }
        }

        return $out;
    }
}
