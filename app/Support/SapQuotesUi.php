<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptor de la vista nueva estilo SAP de Cotizaciones (/admin/cotizaciones-v2).
 *
 * Se ve solo si el setting `ui.sap_quotes` está encendido ('1') Y el rol tiene los módulos `quotes-v2` y
 * `quotes` (el administrador siempre). Los permisos de datos siguen siendo `quotes` (create/edit/delete).
 * La vista clásica no cambia. Mismo patrón que SapClientsUi. Ver la nota de la bóveda 69-Cotizaciones-SAP-Integracion.
 */
class SapQuotesUi
{
    public const SETTING_KEY = 'ui.sap_quotes';

    /** La vista nueva es la predeterminada (listado, crear, ver y editar clásicos redirigen). */
    public const DEFAULT_KEY = 'ui.sap_quotes_default';

    public static function settingOn(): bool
    {
        return self::truthy(Setting::get(self::SETTING_KEY, '0'));
    }

    /** Predeterminada si `ui.sap_quotes_default` está encendido o si la navegación es «solo v2» (ui.sap_nav_only_v2). */
    public static function defaultOn(): bool
    {
        return self::truthy(Setting::get(self::DEFAULT_KEY, '0')) || SapNav::onlyV2();
    }

    public static function enabled(?User $user = null): bool
    {
        $user = $user ?? (auth()->user() instanceof User ? auth()->user() : null);

        return $user !== null && self::settingOn() && $user->hasPermission('quotes-v2', 'view') && $user->hasPermission('quotes', 'view');
    }

    private static function truthy($value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
