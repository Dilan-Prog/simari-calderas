<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Interruptor del header SAP con buscador y Directorios (sin menú lateral).
 *
 * Setting `ui.sap_nav` ('1' encendido; por defecto apagado). Apagado, el panel sigue con el sidebar
 * de siempre. Ver la nota de la bóveda 67-Convenciones-UI-SAP.
 */
class SapNav
{
    public const SETTING_KEY = 'ui.sap_nav';

    /**
     * Setting `ui.sap_nav_only_v2` ('1' encendido; por defecto apagado). Encendido, Directorios, el buscador
     * (Ctrl K), Favoritos y Recientes solo ofrecen los módulos que ya tienen su vista SAP aprobada, construida
     * y encendida para el usuario (entrada 'sap' en config/admin_nav.php con su interruptor activo). Los demás
     * módulos siguen existiendo por su URL; solo dejan de ofrecerse en la navegación.
     */
    public const ONLY_V2_KEY = 'ui.sap_nav_only_v2';

    public static function enabled(): bool
    {
        $value = Setting::get(self::SETTING_KEY, '0');

        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    public static function onlyV2(): bool
    {
        $value = Setting::get(self::ONLY_V2_KEY, '0');

        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
