<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Interruptor de la vista nueva estilo SAP de Pagos (/admin/pagos-v2, 15 dic 2026).
 *
 * Se ve solo si el setting `ui.sap_payments` está encendido ('1') Y el rol tiene `payments` (la clásica)
 * y el módulo `payments-v2` (el administrador siempre). Con `ui.sap_payments_default` (o la navegación «solo v2»,
 * ui.sap_nav_only_v2) el listado, Registrar pago y la ficha clásicos llevan a la v2 (?clasica=1 se queda en la clásica).
 * Ver la nota de la bóveda 72-Pagos-SAP-Integracion.
 */
class SapPaymentsUi
{
    public const SETTING_KEY = 'ui.sap_payments';

    public const DEFAULT_KEY = 'ui.sap_payments_default';

    public static function settingOn(): bool
    {
        return self::truthy(Setting::get(self::SETTING_KEY, '0'));
    }

    public static function defaultOn(): bool
    {
        return self::truthy(Setting::get(self::DEFAULT_KEY, '0')) || SapNav::onlyV2();
    }

    public static function enabled(?User $user = null): bool
    {
        $user = $user ?? (auth()->user() instanceof User ? auth()->user() : null);

        return $user !== null && self::settingOn()
            && $user->hasPermission('payments', 'view') && $user->hasPermission('payments-v2', 'view');
    }

    /** URL de la ficha v2 del pago si la vista nueva está encendida para el usuario; si no, la clásica. */
    public static function showUrl(int $id, ?User $user = null): ?string
    {
        if (self::enabled($user) && \Illuminate\Support\Facades\Route::has('admin.payments-v2.show')) {
            return route('admin.payments-v2.show', $id);
        }

        return \Illuminate\Support\Facades\Route::has('admin.payments.show') ? route('admin.payments.show', $id) : null;
    }

    /** URL de Registrar pago: la ficha Crear v2 si la vista nueva está encendida; si no, la clásica. Acepta direction, customer_id, supplier_id y doc. */
    public static function createUrl(array $query = [], ?User $user = null): string
    {
        $name = self::enabled($user) && \Illuminate\Support\Facades\Route::has('admin.payments-v2.create') ? 'admin.payments-v2.create' : 'admin.payments.create';

        return route($name, $query);
    }

    private static function truthy($value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
