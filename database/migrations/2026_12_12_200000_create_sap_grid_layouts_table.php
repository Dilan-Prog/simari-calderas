<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Layouts (variantes) del grid ALV de la vista SAP: columnas visibles, orden,
 * anchos, orden de filas, filtros por columna, Σ, subtotales y filas por página.
 * Por usuario y por grid (grid_key, p. ej. 'products'). Tabla propia para no
 * mezclar estas variantes con las vistas guardadas del listado clásico
 * (product_index_views solo admite sus columnas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sap_grid_layouts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('grid_key', 40);
            $table->string('name', 60);
            $table->boolean('is_default')->default(false);
            $table->json('config');
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->index(['user_id', 'grid_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sap_grid_layouts');
    }
};
