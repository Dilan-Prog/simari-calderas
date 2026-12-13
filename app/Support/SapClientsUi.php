<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptor de la vista nueva estilo SAP de Clientes (/admin/clientes-v2).
 *
 * Se ve solo si el setting `ui.sap_clients` está encendido ('1') Y el rol tiene el módulo `clients-v2`
 * (el administrador siempre). El permiso de datos sigue siendo `clients`. La vista clásica no cambia.
 * Ver la nota de la bóveda 68-Clientes-SAP-Integracion.
 */
class SapClientsUi
{
    public const SETTING_KEY = 'ui.sap_clients';

    /** La vista nueva es la predeterminada (las rutas clásicas del listado y la ficha redirigen). */
    public const DEFAULT_KEY = 'ui.sap_clients_default';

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

        return $user !== null && self::settingOn() && $user->hasPermission('clients-v2', 'view') && $user->hasPermission('clients', 'view');
    }

    private static function truthy($value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
