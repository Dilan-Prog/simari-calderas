<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptor de la vista nueva estilo SAP de Cuentas por Cobrar (/admin/cuentas-por-cobrar-v2).
 *
 * Se ve solo si el setting `ui.sap_receivables` está encendido ('1') Y el rol tiene los módulos `receivables-v2` y
 * `receivables` (el administrador siempre). Los permisos de datos siguen siendo `receivables` (create/edit).
 * La vista clásica no cambia. Mismo patrón que SapOrdersUi.
 */
class SapReceivablesUi
{
    public const SETTING_KEY = 'ui.sap_receivables';

    /** La vista nueva es la predeterminada (listado y ver clásicos redirigen). */
    public const DEFAULT_KEY = 'ui.sap_receivables_default';

    public static function settingOn(): bool
    {
        return self::truthy(Setting::get(self::SETTING_KEY, '0'));
    }

    public static function defaultOn(): bool
    {
        return self::truthy(Setting::get(self::DEFAULT_KEY, '0'));
    }

    public static function enabled(?User $user = null): bool
    {
        $user = $user ?? (auth()->user() instanceof User ? auth()->user() : null);

        return $user !== null && self::settingOn() && $user->hasPermission('receivables-v2', 'view') && $user->hasPermission('receivables', 'view');
    }

    private static function truthy($value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
