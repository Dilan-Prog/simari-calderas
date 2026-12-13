<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptor de la vista nueva estilo SAP de Tareas (/admin/tareas-v2, 13 dic 2026).
 *
 * Se ve solo si el setting `ui.sap_tasks` está encendido ('1') Y el rol tiene el módulo `tasks-v2`
 * (el administrador siempre). Tareas clásico no tiene permiso propio (cualquier usuario del panel),
 * así que la vista nueva solo exige `tasks-v2`. Con `ui.sap_tasks_default` el listado y la ficha
 * clásicos llevan a la v2 (?clasica=1 se queda en la clásica). Ver la nota 70-Tareas-SAP-Integracion.
 */
class SapTasksUi
{
    public const SETTING_KEY = 'ui.sap_tasks';

    public const DEFAULT_KEY = 'ui.sap_tasks_default';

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

        return $user !== null && self::settingOn() && $user->hasPermission('tasks-v2', 'view');
    }

    private static function truthy($value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
