<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Colecciones automáticas > «incluir manualmente» / «excluir» productos sin tocar sus etiquetas.
     * Resultado = (reglas ∪ incluidos) − excluidos, siempre con is_active + publish_on_website.
     * Un producto solo puede tener un modo por colección (único collection_id + product_id).
     */
    public function up(): void
    {
        if (! Schema::hasTable('collection_product_overrides')) {
            Schema::create('collection_product_overrides', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('collection_id');
                $table->unsignedBigInteger('product_id');
                $table->string('mode', 7); // include | exclude
                $table->timestamps();

                $table->foreign('collection_id')->references('id')->on('collections')->onDelete('cascade');
                $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
                $table->unique(['collection_id', 'product_id']);
                $table->index(['collection_id', 'mode']);
            });
        }

        Cache::forget('collections.has_product_overrides');
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_product_overrides');
        Cache::forget('collections.has_product_overrides');
    }
};
