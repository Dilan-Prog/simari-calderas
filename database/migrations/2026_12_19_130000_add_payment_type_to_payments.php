<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de pago editables (Finanzas › Pagos, lupa «Tipo», 19 dic 2026). Solo agrega columnas:
 * - payments.payment_type: clave del tipo elegido (in, out o uno creado: anticipo, devolucion…). La lógica sigue en
 *   payments.direction (in = cobro de cliente → CxC; out = pago a proveedor → CxP).
 * - sap_catalog_options.base: a qué dirección se liga una opción (solo el catálogo payment-types la usa).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payments') && ! Schema::hasColumn('payments', 'payment_type')) {
            Schema::table('payments', function (Blueprint $t) {
                $t->string('payment_type', 40)->nullable()->after('direction');
            });
        }
        if (Schema::hasTable('sap_catalog_options') && ! Schema::hasColumn('sap_catalog_options', 'base')) {
            Schema::table('sap_catalog_options', function (Blueprint $t) {
                $t->string('base', 10)->nullable()->after('code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'payment_type')) {
            Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('payment_type'));
        }
        if (Schema::hasTable('sap_catalog_options') && Schema::hasColumn('sap_catalog_options', 'base')) {
            Schema::table('sap_catalog_options', fn (Blueprint $t) => $t->dropColumn('base'));
        }
    }
};
