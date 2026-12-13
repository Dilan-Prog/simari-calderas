<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptor de la vista nueva estilo SAP de Pedidos (/admin/pedidos-v2).
 *
 * Se ve solo si el setting `ui.sap_orders` está encendido ('1') Y el rol tiene los módulos `orders-v2` y
 * `sales-orders` (el administrador siempre). Los permisos de datos siguen siendo `sales-orders` (create/edit).
 * La vista clásica no cambia. Mismo patrón que SapQuotesUi.
 */
class SapOrdersUi
{
    public const SETTING_KEY = 'ui.sap_orders';

    /** La vista nueva es la predeterminada (listado y ver clásicos redirigen). */
    public const DEFAULT_KEY = 'ui.sap_orders_default';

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

        return $user !== null && self::settingOn() && $user->hasPermission('orders-v2', 'view') && $user->hasPermission('sales-orders', 'view');
    }

    private static function truthy($value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
