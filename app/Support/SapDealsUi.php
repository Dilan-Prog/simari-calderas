<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptor de la vista nueva estilo SAP de Negocios y Pipelines (/admin/negocios-v2, /admin/pipelines-v2).
 *
 * Se ve solo si el setting `ui.sap_deals` está encendido ('1') Y el rol tiene el módulo `deals-v2`
 * (el administrador siempre). Los permisos de datos siguen siendo `deals` (Negocios) y `pipeline`
 * (Pipelines). Las vistas clásicas no cambian. Ver la nota de la bóveda 69-Negocios-Pipelines-SAP-Integracion.
 */
class SapDealsUi
{
    public const SETTING_KEY = 'ui.sap_deals';

    /** La vista nueva es la predeterminada (las rutas clásicas del listado, la ficha y Pipelines redirigen). */
    public const DEFAULT_KEY = 'ui.sap_deals_default';

    public static function settingOn(): bool
    {
        return self::truthy(Setting::get(self::SETTING_KEY, '0'));
    }

    public static function defaultOn(): bool
    {
        return self::truthy(Setting::get(self::DEFAULT_KEY, '0'));
    }

    /** Negocios v2 visible para el usuario. */
    public static function enabled(?User $user = null): bool
    {
        $user = $user ?? (auth()->user() instanceof User ? auth()->user() : null);

        return $user !== null && self::settingOn() && $user->hasPermission('deals-v2', 'view') && $user->hasPermission('deals', 'view');
    }

    /** Pipelines v2 visible para el usuario (mismo interruptor, permiso de datos `pipeline`). */
    public static function pipelinesEnabled(?User $user = null): bool
    {
        $user = $user ?? (auth()->user() instanceof User ? auth()->user() : null);

        return $user !== null && self::settingOn() && $user->hasPermission('deals-v2', 'view') && $user->hasPermission('pipeline', 'view');
    }

    private static function truthy($value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
