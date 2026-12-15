<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cotizaciones v2 · Condiciones: «Entrega general» pasa a ser una fecha (DD/MM/AAAA en pantalla).
 * Aditiva: quotes.delivery_date (nullable). quotes.delivery_time (texto) se conserva por compatibilidad.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotes') && ! Schema::hasColumn('quotes', 'delivery_date')) {
            Schema::table('quotes', function (Blueprint $table) {
                $table->date('delivery_date')->nullable()->after('delivery_time');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('quotes') && Schema::hasColumn('quotes', 'delivery_date')) {
            Schema::table('quotes', function (Blueprint $table) {
                $table->dropColumn('delivery_date');
            });
        }
    }
};
