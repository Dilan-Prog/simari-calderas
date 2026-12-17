<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documento de inventario (estilo SAP MI01): acceso (fechas, centro, almacén y
 * especificaciones) + posiciones contadas. Al contabilizar, cada posición con
 * diferencia genera un movimiento de ajuste en inventory_movements.
 * Migración aditiva: solo crea tablas nuevas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventory_documents')) {
            Schema::create('inventory_documents', function (Blueprint $table) {
                $table->id();
                $table->string('number', 30)->unique();          // INV-AAAA-NNNN
                $table->date('doc_date');                        // Fecha documento
                $table->date('plan_date');                       // Fecha planificada de recuento
                $table->string('center', 10)->default('1000');   // Centro
                $table->unsignedBigInteger('warehouse_id');      // Almacén
                $table->string('special_stock', 2)->nullable();  // K / E / Q
                $table->boolean('block_posting')->default(false);// Bloqueo de contabilización
                $table->boolean('freeze_book')->default(false);  // Fijar valores de libros
                $table->boolean('batches')->default(true);       // Inventario por lotes
                $table->string('inv_reference', 60)->nullable(); // Referencia del inventario
                $table->string('group_code', 4)->nullable();     // Grupo de inventario
                $table->string('status', 20)->default('por_contar'); // por_contar|contado|contabilizado
                $table->timestamp('posted_at')->nullable();
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->unsignedBigInteger('posted_by_user_id')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->foreign('warehouse_id')->references('id')->on('warehouses')->onDelete('restrict');
                $table->index('status');
            });
        }

        if (! Schema::hasTable('inventory_document_items')) {
            Schema::create('inventory_document_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('document_id');
                $table->unsignedInteger('position')->default(0);
                $table->unsignedBigInteger('product_id')->nullable(); // null = alta de producto nuevo
                $table->string('sku', 120);
                $table->string('description', 255)->nullable();
                $table->string('lot', 60)->nullable();
                $table->integer('counted_qty')->nullable();   // Contado
                $table->integer('recount_qty')->nullable();   // Reconteo (Conciliar inventario)
                $table->integer('book_qty')->default(0);      // Teórico (stock del sistema al contar)
                $table->boolean('is_new_product')->default(false);
                $table->timestamps();

                $table->foreign('document_id')->references('id')->on('inventory_documents')->onDelete('cascade');
                $table->foreign('product_id')->references('id')->on('products')->onDelete('set null');
                $table->index(['document_id', 'position']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_document_items');
        Schema::dropIfExists('inventory_documents');
    }
};
