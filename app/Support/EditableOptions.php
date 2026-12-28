<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Listas del sistema a las que el equipo agrega opciones o les cambia el nombre: {clave: etiqueta} en Configuración, sin tabla propia. */
class EditableOptions
{
    /** @return array<string,string> $base con los nombres cambiados y, al final, las opciones agregadas */
    public static function merge(string $settingKey, array $base): array
    {
        $saved = Setting::get($settingKey);
        $saved = is_string($saved) ? json_decode($saved, true) : $saved;

        return array_replace($base, is_array($saved) ? $saved : []);
    }

    /** Agrega una opción ($code null) o cambia el nombre de una; la clave ya guardada en los registros no cambia. */
    public static function save(string $settingKey, array $base, ?string $code, string $name, ?int $userId = null, int $maxCode = 40): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $all = self::merge($settingKey, $base);
        foreach ($all as $key => $label) {
            if ((string) $key !== (string) $code && Str::slug($label) === Str::slug($name)) {
                throw ValidationException::withMessages(['name' => 'Ya existe la opción «' . $label . '».']);
            }
        }
        if ($code === null) {
            $slug = Str::slug($name, '_');
            if ($slug === '') {
                throw ValidationException::withMessages(['name' => 'Escribe un nombre con letras o números.']);
            }
            // Se deja lugar para el sufijo «_99» sin pasar del tamaño de la columna.
            $slug = rtrim(Str::limit(is_numeric($slug) ? 'op_' . $slug : $slug, $maxCode - 3, ''), '_');
            for ($code = $slug, $i = 2; isset($all[$code]); $i++) {
                $code = $slug . '_' . $i;
            }
        }
        Setting::set($settingKey, array_diff_assoc([$code => $name] + $all, $base), $userId);

        return $code;
    }
}
