<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Regla → grupo (nullable). null = regla del grupo implícito (comportamiento previo: la colección
     * combina estas reglas con su match_type). Borrar el grupo borra sus reglas.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('collection_rules', 'group_id')) {
            Schema::table('collection_rules', function (Blueprint $table) {
                $table->unsignedBigInteger('group_id')->nullable()->after('collection_id');
                $table->foreign('group_id')->references('id')->on('collection_rule_groups')->onDelete('cascade');
            });
        }

        Cache::forget('collections.has_rule_groups');
    }

    public function down(): void
    {
        if (Schema::hasColumn('collection_rules', 'group_id')) {
            Schema::table('collection_rules', function (Blueprint $table) {
                $table->dropForeign(['group_id']);
                $table->dropColumn('group_id');
            });
        }

        Cache::forget('collections.has_rule_groups');
    }
};
