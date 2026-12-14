<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptores de la vista nueva estilo SAP del Embudo de Venta (13 dic 2026).
 *
 *  - Tablero (/admin/embudo-v2): setting `ui.sap_funnel` + módulos `sales-funnel-v2` y `sales-funnel` (ver).
 *  - Configuración v2 (/admin/embudo-v2/configuracion): setting `ui.sap_funnel_settings` + `sales-funnel-v2` (ver)
 *    + `sales-funnel` (editar). Apagado, Directorios sigue llevando a la configuración clásica.
 *  - Crear v2 (/admin/embudo-v2/crear, nuevo chat o lead desde el Embudo): setting `ui.sap_funnel_create` + lo del tablero
 *    + `sales-funnel` (editar). Apagado, «Nuevo chat» del tablero sigue abriendo el diálogo de siempre.
 * El administrador siempre pasa los permisos. El embudo clásico (/admin/embudo-de-venta) no cambia.
 */
class SapFunnelUi
{
    public const SETTING_KEY = 'ui.sap_funnel';
    public const SETTINGS_SETTING_KEY = 'ui.sap_funnel_settings';
    public const CREATE_SETTING_KEY = 'ui.sap_funnel_create';

    public static function settingOn(string $key = self::SETTING_KEY): bool
    {
        $v = Setting::get($key, '0');

        return $v === true || $v === 1 || $v === '1' || $v === 'true';
    }

    private static function user(?User $user): ?User
    {
        return $user ?? (auth()->user() instanceof User ? auth()->user() : null);
    }

    public static function enabled(?User $user = null): bool
    {
        $user = self::user($user);

        return $user !== null && self::settingOn()
            && $user->hasPermission('sales-funnel-v2', 'view')
            && $user->hasPermission('sales-funnel', 'view');
    }

    /** Configuración del embudo v2. No depende de que el tablero v2 esté encendido. */
    public static function settingsEnabled(?User $user = null): bool
    {
        $user = self::user($user);

        return $user !== null && self::settingOn(self::SETTINGS_SETTING_KEY)
            && $user->hasPermission('sales-funnel-v2', 'view')
            && $user->hasPermission('sales-funnel', 'edit');
    }

    /** Pantalla Crear v2 del Embudo (nuevo chat o lead). Requiere el tablero v2. */
    public static function createEnabled(?User $user = null): bool
    {
        $user = self::user($user);

        return $user !== null && self::settingOn(self::CREATE_SETTING_KEY)
            && self::enabled($user)
            && $user->hasPermission('sales-funnel', 'edit');
    }
}
