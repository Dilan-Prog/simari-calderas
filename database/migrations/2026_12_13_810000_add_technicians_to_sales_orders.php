<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pedidos v2: técnicos del servicio guardados en el pedido (antes Ver los leía de la cotización).
     * Mismo esquema que quotes: service_technician_ids (JSON de ids) y technician_user_id = el primero, por
     * compatibilidad. Aditiva y nullable; sin FK para no fallar con usuarios dados de baja.
     */
    public function up(): void
    {
        if (! Schema::hasTable('sales_orders')) {
            return;
        }
        Schema::table('sales_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_orders', 'service_technician_ids')) {
                $table->json('service_technician_ids')->nullable();
            }
            if (! Schema::hasColumn('sales_orders', 'technician_user_id')) {
                $table->unsignedBigInteger('technician_user_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sales_orders')) {
            return;
        }
        Schema::table('sales_orders', function (Blueprint $table) {
            foreach (['service_technician_ids', 'technician_user_id'] as $c) {
                if (Schema::hasColumn('sales_orders', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
