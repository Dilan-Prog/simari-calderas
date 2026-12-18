<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptor de la vista nueva estilo SAP de Cuentas por pagar (/admin/cuentas-por-pagar-v2, 14 dic 2026).
 *
 * Se ve solo si el setting `ui.sap_payables` está encendido ('1') Y el rol tiene `payables` (la clásica)
 * y el módulo `payables-v2` (el administrador siempre). Con `ui.sap_payables_default` el listado y la
 * ficha clásicos llevan a la v2 (?clasica=1 se queda en la clásica). Ver la nota 71-CxP-SAP-Integracion.
 */
class SapPayablesUi
{
    public const SETTING_KEY = 'ui.sap_payables';

    public const DEFAULT_KEY = 'ui.sap_payables_default';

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

        return $user !== null && self::settingOn()
            && $user->hasPermission('payables', 'view') && $user->hasPermission('payables-v2', 'view');
    }

    private static function truthy($value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
