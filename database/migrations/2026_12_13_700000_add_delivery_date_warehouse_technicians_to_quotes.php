<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cotizaciones v2 (cambios de diseño del 13 dic 2026). Todo nullable y aditivo:
     *  - quote_items.delivery_date: fecha de entrega de la posición. delivery_time (texto del catálogo, «3 a 4
     *    semanas») se queda: lo leen la vista clásica y el PDF cuando no hay fecha.
     *  - quote_items.warehouse_id: almacén de la posición (null = el de la cabecera).
     *  - quotes.warehouse_id: almacén de la cabecera.
     *  - quotes.service_technician_ids: varios técnicos (JSON de ids). technician_user_id se sigue llenando con el
     *    primero por compatibilidad (vista clásica, «Generar servicio»).
     *  - warehouses.code: clave corta mostrada (QRO, MTY…). Sin backfill: si es null se muestran las primeras 3
     *    letras del nombre.
     */
    public function up(): void
    {
        Schema::table('quote_items', function (Blueprint $table) {
            if (! Schema::hasColumn('quote_items', 'delivery_date')) {
                $table->date('delivery_date')->nullable()->after('delivery_time');
            }
            if (! Schema::hasColumn('quote_items', 'warehouse_id')) {
                $table->unsignedBigInteger('warehouse_id')->nullable()->after('delivery_date');
            }
        });

        Schema::table('quotes', function (Blueprint $table) {
            if (! Schema::hasColumn('quotes', 'warehouse_id')) {
                $table->unsignedBigInteger('warehouse_id')->nullable();
            }
            if (! Schema::hasColumn('quotes', 'service_technician_ids')) {
                $table->json('service_technician_ids')->nullable();
            }
        });

        if (Schema::hasTable('warehouses') && ! Schema::hasColumn('warehouses', 'code')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->string('code', 10)->nullable()->after('name');
            });
        }
    }

    public function down(): void
    {
        Schema::table('quote_items', function (Blueprint $table) {
            foreach (['warehouse_id', 'delivery_date'] as $c) {
                if (Schema::hasColumn('quote_items', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::table('quotes', function (Blueprint $table) {
            foreach (['warehouse_id', 'service_technician_ids'] as $c) {
                if (Schema::hasColumn('quotes', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        if (Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'code')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->dropColumn('code');
            });
        }
    }
};
