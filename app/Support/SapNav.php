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

    public static function enabled(): bool
    {
        $value = Setting::get(self::SETTING_KEY, '0');

        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
