<?php

namespace App\Support;

use App\Models\UserPreference;
use Illuminate\Support\Facades\Schema;

/**
 * Preferencias personales de las hojas SAP (18 dic 2026): filas por página por defecto, por usuario y por hoja.
 * Se guardan en user_preferences con la clave «grid.perpage.<hoja>» (valor: número 1–9999 o 'all').
 */
class SapGridPrefs
{
    public const MAX = 9999;

    public static function key(string $grid): string
    {
        return 'grid.perpage.' . $grid;
    }

    /** Normaliza un valor de filas por página: entero 1–9999, 'all' o null si no es válido. */
    public static function clean($value): int|string|null
    {
        if ($value === 'all') {
            return 'all';
        }
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $n = (int) $value;

            return $n >= 1 && $n <= self::MAX ? $n : null;
        }

        return null;
    }

    public static function savedPerPage(string $grid): int|string|null
    {
        $uid = auth()->id();
        if (! $uid || ! Schema::hasTable('user_preferences')) {
            return null;
        }

        return self::clean(UserPreference::get((int) $uid, self::key($grid)));
    }

    /**
     * Claves para el config de la hoja: perPageDefault (lo guardado o el de fábrica), perPageSaved (null si no hay)
     * y perPagePrefUrl (PUT para guardarlo o quitarlo).
     */
    public static function perPageConfig(string $grid, int $default): array
    {
        $saved = self::savedPerPage($grid);

        return [
            'perPageDefault' => $saved ?? $default,
            'perPageSaved' => $saved,
            'perPageFactory' => $default,
            'perPagePrefUrl' => route('admin.sap-grid.per-page', ['grid' => $grid]),
        ];
    }
}
