<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptor de la vista nueva estilo SAP del Embudo de Venta (/admin/embudo-v2, 13 dic 2026).
 *
 * Se ve solo si el setting `ui.sap_funnel` está encendido ('1') Y el rol tiene los módulos `sales-funnel-v2`
 * y `sales-funnel` (el administrador siempre). Los permisos de datos siguen siendo `sales-funnel`.
 * El embudo clásico (/admin/embudo-de-venta) no cambia.
 */
class SapFunnelUi
{
    public const SETTING_KEY = 'ui.sap_funnel';

    public static function settingOn(): bool
    {
        $v = Setting::get(self::SETTING_KEY, '0');

        return $v === true || $v === 1 || $v === '1' || $v === 'true';
    }

    public static function enabled(?User $user = null): bool
    {
        $user = $user ?? (auth()->user() instanceof User ? auth()->user() : null);

        return $user !== null && self::settingOn()
            && $user->hasPermission('sales-funnel-v2', 'view')
            && $user->hasPermission('sales-funnel', 'view');
    }
}
