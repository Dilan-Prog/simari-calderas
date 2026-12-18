<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptores de Audiencias v2 estilo SAP (13 dic 2026).
 *
 *  - Pantallas (/admin/audiencias-v2): setting `ui.sap_audiences` + módulos `audiences-v2` y `audiences` (ver).
 *  - «Agregar a audiencia…» en el Inbox de correo/entrada v2: setting `ui.sap_inbox_audience`, además de lo anterior
 *    y `audiences` (editar). Apagado, el Inbox no muestra el botón, el chip «Seleccionar» ni el diálogo.
 * Los permisos de datos siguen siendo `audiences` (ver/create/edit/delete). El administrador siempre pasa.
 * Las audiencias clásicas (/admin/audiencias) no cambian.
 */
class SapAudiencesUi
{
    public const SETTING_KEY = 'ui.sap_audiences';
    public const INBOX_SETTING_KEY = 'ui.sap_inbox_audience';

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
            && $user->hasPermission('audiences-v2', 'view')
            && $user->hasPermission('audiences', 'view');
    }

    /** «Agregar a audiencia…» en los Inbox v2. */
    public static function inboxAddEnabled(?User $user = null): bool
    {
        $user = self::user($user);

        return $user !== null && self::settingOn(self::INBOX_SETTING_KEY)
            && self::enabled($user)
            && $user->hasPermission('audiences', 'edit');
    }
}
