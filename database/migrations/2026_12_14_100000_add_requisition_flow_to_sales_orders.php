<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Requisiciones (antes «Pedidos», Ventas y CRM v2, 14 dic 2026). Todo aditivo y nullable, con guards:
     *  - sales_orders.status: el enum gana 'aprobado', 'rechazado' y 'en_orden_compra' (no se quita ni se
     *    renombra ninguno). Mapeo compatible, sin tocar registros: pendiente = Revisión, en_preparacion = Aprobada
     *    (valor viejo), parcialmente_entregado / entregado / cancelado = Entregada parcialmente / Entregada /
     *    Cancelada.
     *  - sales_orders: reject_reason (motivo F4 + comentario), approved_at, approved_by_user_id.
     *  - purchase_orders: sales_order_id (la requisición de origen), warehouse_id (almacén de recepción) y
     *    payment_terms (condiciones de pago).
     *  - purchase_order_items: sales_order_item_id (posición de la requisición que surte).
     *  - sales_order_deliveries: delivery_number (folio de la entrega parcial, ENT-AAAA-NNNN-n; una entrega puede
     *    llevar varias posiciones). Las entregas de antes quedan sin folio.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE sales_orders MODIFY status ENUM('pendiente','en_preparacion','aprobado','rechazado','en_orden_compra','parcialmente_entregado','entregado','cancelado') NOT NULL DEFAULT 'pendiente'");
        }

        Schema::table('sales_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_orders', 'reject_reason')) {
                $table->text('reject_reason')->nullable();
            }
            if (! Schema::hasColumn('sales_orders', 'approved_at')) {
                $table->timestamp('approved_at')->nullable();
            }
            if (! Schema::hasColumn('sales_orders', 'approved_by_user_id')) {
                $table->unsignedBigInteger('approved_by_user_id')->nullable();
            }
        });

        if (Schema::hasTable('purchase_orders')) {
            Schema::table('purchase_orders', function (Blueprint $table) {
                if (! Schema::hasColumn('purchase_orders', 'sales_order_id')) {
                    $table->unsignedBigInteger('sales_order_id')->nullable()->index();
                }
                if (! Schema::hasColumn('purchase_orders', 'warehouse_id')) {
                    $table->unsignedBigInteger('warehouse_id')->nullable();
                }
                if (! Schema::hasColumn('purchase_orders', 'payment_terms')) {
                    $table->string('payment_terms', 120)->nullable();
                }
            });
        }

        if (Schema::hasTable('sales_order_deliveries')) {
            Schema::table('sales_order_deliveries', function (Blueprint $table) {
                if (! Schema::hasColumn('sales_order_deliveries', 'delivery_number')) {
                    $table->string('delivery_number', 40)->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('purchase_order_items')) {
            Schema::table('purchase_order_items', function (Blueprint $table) {
                if (! Schema::hasColumn('purchase_order_items', 'sales_order_item_id')) {
                    $table->unsignedBigInteger('sales_order_item_id')->nullable()->index();
                }
            });
        }
    }

    public function down(): void
    {
        // Aditiva: no se revierte el enum (podría haber filas con los valores nuevos).
        foreach (['sales_order_deliveries' => ['delivery_number'], 'purchase_order_items' => ['sales_order_item_id'], 'purchase_orders' => ['sales_order_id', 'warehouse_id', 'payment_terms'], 'sales_orders' => ['reject_reason', 'approved_at', 'approved_by_user_id']] as $t => $cols) {
            if (! Schema::hasTable($t)) {
                continue;
            }
            $have = array_values(array_filter($cols, fn ($c) => Schema::hasColumn($t, $c)));
            if ($have) {
                Schema::table($t, fn (Blueprint $table) => $table->dropColumn($have));
            }
        }
    }
};
