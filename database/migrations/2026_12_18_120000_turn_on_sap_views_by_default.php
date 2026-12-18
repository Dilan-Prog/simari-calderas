<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vista SAP por defecto en los módulos aprobados y probados (18 dic 2026, decisión del Ing).
 * Enciende los mismos interruptores ui.sap_* que están encendidos en la demo. Los módulos que aún no tienen
 * vista SAP siguen con su pantalla clásica y Directorios los marca «Pendiente de maquetación» (ui.sap_nav_only_v2).
 *
 * Aditiva y respetuosa: solo crea el ajuste si NO existe. Si alguien ya lo puso en '0' a propósito, se respeta.
 * Para regresar un módulo a la vista clásica: poner su ajuste en '0' (no toca datos).
 * Los roles que no son administrador necesitan además el permiso del módulo v2 (Productos v2, Cotizaciones v2…).
 */
return new class extends Migration
{
    public const KEYS = [
        'ui.sap_nav', 'ui.sap_nav_only_v2',
        'ui.sap_products',
        'ui.sap_clients',
        'ui.sap_deals',
        'ui.sap_quotes', 'ui.sap_quotes_default',
        'ui.sap_orders',
        'ui.sap_tasks',
        'ui.sap_receivables',
        'ui.sap_payables',
        'ui.sap_payments', 'ui.sap_payments_default',
        'ui.sap_leads', 'ui.sap_leads_entry', 'ui.sap_leads_mail', 'ui.sap_quick_replies',
        'ui.sap_funnel', 'ui.sap_funnel_create', 'ui.sap_funnel_settings',
        'ui.sap_audiences', 'ui.sap_inbox_audience',
    ];

    public function up(): void
    {
        // Las pruebas encienden cada interruptor a propósito; aquí no se tocan (cada prueba parte de «apagado»).
        if (! Schema::hasTable('settings') || app()->environment('testing')) {
            return;
        }
        $now = now();
        foreach (self::KEYS as $key) {
            if (DB::table('settings')->where('key', $key)->exists()) {
                continue;
            }
            DB::table('settings')->insert([
                'key' => $key, 'value' => '1', 'type' => 'string', 'group_name' => null,
                'is_public' => false, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // No se apagan: los ajustes son configuración del sitio y se cambian desde la base si hace falta.
    }
};
