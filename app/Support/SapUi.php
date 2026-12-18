<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptor de la vista nueva estilo SAP de Productos (/admin/productos-v2).
 *
 * Se ve solo si el setting `ui.sap_products` está encendido ('1') Y el rol del usuario tiene el módulo
 * `products-v2` (el administrador siempre). La vista clásica no cambia. Ver la nota de la bóveda
 * 66-Productos-SAP-Plan-de-Integracion.
 */
class SapUi
{
    public const SETTING_KEY = 'ui.sap_products';

    /** Fase 7: la vista nueva es la predeterminada (las rutas clásicas redirigen). */
    public const DEFAULT_KEY = 'ui.sap_products_default';

    public static function settingOn(): bool
    {
        $value = Setting::get(self::SETTING_KEY, '0');

        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    public static function defaultOn(): bool
    {
        $value = Setting::get(self::DEFAULT_KEY, '0');

        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    public static function enabled(?User $user = null): bool
    {
        $user = $user ?? self::currentUser();

        return $user !== null && self::settingOn() && $user->hasPermission('products-v2', 'view');
    }

    /** Permiso «Ver costos»: ver, exportar e imprimir el costo de los productos. */
    public static function canSeeCosts(?User $user = null): bool
    {
        $user = $user ?? self::currentUser();

        return $user !== null && $user->hasPermission('products-costs', 'view');
    }

    private static function currentUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
