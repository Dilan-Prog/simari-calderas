<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de cada proveedor: su SKU, el nombre con que vende el artículo y su costo.
 * Alimenta la lupa (F4) de «SKU del proveedor» en Crear producto; un SKU puede existir
 * aquí antes de ligarse a un producto nuestro (suppliers_products sigue siendo el vínculo).
 * Aditiva: siembra el catálogo con los SKU que ya están en suppliers_products.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_catalog_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('supplier_id');
            $table->string('sku', 100);
            $table->string('name', 150);
            $table->decimal('cost', 12, 2)->nullable();
            $table->timestamps();

            $table->unique(['supplier_id', 'sku']);
            $table->foreign('supplier_id')->references('id')->on('suppliers')->onDelete('cascade');
        });

        if (Schema::hasTable('suppliers_products')) {
            $now = now();
            DB::table('suppliers_products as sp')
                ->join('products as p', 'p.id', '=', 'sp.product_id')
                ->whereNotNull('sp.sku')->where('sp.sku', '!=', '')
                ->orderBy('sp.id')
                ->get(['sp.supplier_id', 'sp.sku', 'sp.cost', 'p.name'])
                ->unique(fn ($r) => $r->supplier_id . '|' . mb_strtolower(trim($r->sku)))
                ->each(function ($r) use ($now) {
                    DB::table('supplier_catalog_items')->insertOrIgnore([
                        'supplier_id' => $r->supplier_id,
                        'sku' => mb_substr(trim($r->sku), 0, 100),
                        'name' => mb_substr((string) $r->name, 0, 150),
                        'cost' => $r->cost,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_catalog_items');
    }
};
