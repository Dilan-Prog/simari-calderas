<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Colecciones automáticas > grupos de condiciones: «Rinnai Y (Boiler de paso O Boiler eléctrico O Depósito)».
     * collections.match_type combina los GRUPOS; cada grupo combina sus reglas con su propio `match` (all|any).
     * Aditiva: las reglas existentes quedan sin grupo (group_id null) = un grupo implícito con el match_type
     * de la colección, así que ninguna colección cambia de productos.
     */
    public function up(): void
    {
        if (! Schema::hasTable('collection_rule_groups')) {
            Schema::create('collection_rule_groups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('collection_id');
                $table->string('match', 3)->default('all'); // all | any (cómo se combinan las reglas DEL grupo)
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->foreign('collection_id')->references('id')->on('collections')->onDelete('cascade');
                $table->index(['collection_id', 'sort_order']);
            });
        }

        Cache::forget('collections.has_rule_groups');
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_rule_groups');
        Cache::forget('collections.has_rule_groups');
    }
};
