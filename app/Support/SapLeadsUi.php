<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptores de las vistas nuevas estilo SAP de la Bandeja de leads (13 dic 2026).
 *
 * Cada pantalla tiene su propio setting ('1' encendido; por defecto apagado) y todas exigen el módulo
 * `leads-inbox-v2` en el rol (el administrador siempre). Los permisos de datos siguen siendo `leads-inbox`
 * (view/create/edit). Con el setting apagado se usan las pantallas clásicas, que no cambian.
 *
 *  - leads      → ui.sap_leads          Bandeja de leads · Vista general (hoja ALV) + ficha Crear/Editar/Ver
 *  - correo     → ui.sap_leads_mail     Inbox de correo (vista a la medida)
 *  - entrada    → ui.sap_leads_entry    Inbox de entrada (vista a la medida)
 *  - respuestas → ui.sap_quick_replies  Respuestas rápidas
 */
class SapLeadsUi
{
    public const SCREEN_LEADS = 'leads';
    public const SCREEN_MAIL = 'correo';
    public const SCREEN_ENTRY = 'entrada';
    public const SCREEN_REPLIES = 'respuestas';

    public const SETTINGS = [
        self::SCREEN_LEADS   => 'ui.sap_leads',
        self::SCREEN_MAIL    => 'ui.sap_leads_mail',
        self::SCREEN_ENTRY   => 'ui.sap_leads_entry',
        self::SCREEN_REPLIES => 'ui.sap_quick_replies',
    ];

    public static function settingOn(string $screen = self::SCREEN_LEADS): bool
    {
        $key = self::SETTINGS[$screen] ?? null;

        return $key !== null && self::truthy(Setting::get($key, '0'));
    }

    /** La pantalla v2 indicada está visible para el usuario. */
    public static function enabled(?User $user = null, string $screen = self::SCREEN_LEADS): bool
    {
        $user = $user ?? (auth()->user() instanceof User ? auth()->user() : null);

        return $user !== null
            && self::settingOn($screen)
            && $user->hasPermission('leads-inbox-v2', 'view')
            && $user->hasPermission('leads-inbox', 'view');
    }

    public static function mailEnabled(?User $user = null): bool
    {
        return self::enabled($user, self::SCREEN_MAIL);
    }

    public static function entryEnabled(?User $user = null): bool
    {
        return self::enabled($user, self::SCREEN_ENTRY);
    }

    public static function repliesEnabled(?User $user = null): bool
    {
        return self::enabled($user, self::SCREEN_REPLIES);
    }

    /** Inbox v2 (correo|entrada) visible; null o cualquier otro valor = entrada. */
    public static function inboxEnabled(?string $box, ?User $user = null): bool
    {
        return $box === self::SCREEN_MAIL ? self::mailEnabled($user) : self::entryEnabled($user);
    }

    private static function truthy($value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
