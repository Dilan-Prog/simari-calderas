<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pedidos v2 (vista SAP, 13 dic 2026). Todo aditivo y nullable (o con default), con guards:
     *  - sales_orders: is_draft («Guardar borrador»; el enum status no se toca: el estado mostrado es «borrador»
     *    si is_draft), cancel_reason, internal_note, warehouse_id (almacén de cabecera), contact_id,
     *    customer_purchase_order_id (OC del cliente), delivery_date (fecha general) y currency.
     *  - sales_order_items: quote_item_id, unit_price, discount_percent, warehouse_id, delivery_date. Las líneas
     *    viejas (unit_price null) leen el precio de la partida de la cotización al mostrarse (sin backfill).
     *  - sales_order_deliveries (nueva): una fila por entrega registrada (fecha, remisión, almacén, notas, usuario).
     *    Las entregas anteriores a la tabla solo viven en sales_order_items.quantity_delivered.
     * Sin llaves foráneas nuevas salvo la de sales_order_deliveries → sales_order_items (cascade), igual que las
     * columnas de Cotizaciones v2 (2026_12_13_700000).
     */
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_orders', 'is_draft')) {
                $table->boolean('is_draft')->default(false);
            }
            if (! Schema::hasColumn('sales_orders', 'cancel_reason')) {
                $table->text('cancel_reason')->nullable();
            }
            if (! Schema::hasColumn('sales_orders', 'internal_note')) {
                $table->text('internal_note')->nullable();
            }
            if (! Schema::hasColumn('sales_orders', 'warehouse_id')) {
                $table->unsignedBigInteger('warehouse_id')->nullable();
            }
            if (! Schema::hasColumn('sales_orders', 'contact_id')) {
                $table->unsignedBigInteger('contact_id')->nullable();
            }
            if (! Schema::hasColumn('sales_orders', 'customer_purchase_order_id')) {
                $table->unsignedBigInteger('customer_purchase_order_id')->nullable();
            }
            if (! Schema::hasColumn('sales_orders', 'delivery_date')) {
                $table->date('delivery_date')->nullable();
            }
            if (! Schema::hasColumn('sales_orders', 'currency')) {
                $table->string('currency', 3)->nullable();
            }
        });

        Schema::table('sales_order_items', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_order_items', 'quote_item_id')) {
                $table->unsignedBigInteger('quote_item_id')->nullable();
            }
            if (! Schema::hasColumn('sales_order_items', 'unit_price')) {
                $table->decimal('unit_price', 14, 4)->nullable();
            }
            if (! Schema::hasColumn('sales_order_items', 'discount_percent')) {
                $table->decimal('discount_percent', 6, 2)->nullable();
            }
            if (! Schema::hasColumn('sales_order_items', 'warehouse_id')) {
                $table->unsignedBigInteger('warehouse_id')->nullable();
            }
            if (! Schema::hasColumn('sales_order_items', 'delivery_date')) {
                $table->date('delivery_date')->nullable();
            }
        });

        if (! Schema::hasTable('sales_order_deliveries')) {
            Schema::create('sales_order_deliveries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sales_order_item_id')->constrained('sales_order_items')->cascadeOnDelete();
                $table->integer('quantity');
                $table->date('delivered_on');
                $table->string('remision', 40)->nullable();
                $table->unsignedBigInteger('warehouse_id')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_deliveries');

        Schema::table('sales_order_items', function (Blueprint $table) {
            foreach (['quote_item_id', 'unit_price', 'discount_percent', 'warehouse_id', 'delivery_date'] as $c) {
                if (Schema::hasColumn('sales_order_items', $c)) {
                    $table->dropColumn($c);
                }
            }
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            foreach (['is_draft', 'cancel_reason', 'internal_note', 'warehouse_id', 'contact_id', 'customer_purchase_order_id', 'delivery_date', 'currency'] as $c) {
                if (Schema::hasColumn('sales_orders', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
