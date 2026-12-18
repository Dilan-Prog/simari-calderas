<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Header SAP con buscador y Directorios: único modo del panel desde el 18 dic 2026.
 *
 * El menú lateral clásico quedó retirado: el ajuste `ui.sap_nav` ya no se consulta y enabled() siempre
 * es true (la constante se conserva para no romper referencias). Ver la nota 67-Convenciones-UI-SAP.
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

    /** Siempre encendido: el header SAP es el único modo; el menú lateral ya no se ofrece. */
    public static function enabled(): bool
    {
        return true;
    }

    public static function onlyV2(): bool
    {
        $value = Setting::get(self::ONLY_V2_KEY, '0');

        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
