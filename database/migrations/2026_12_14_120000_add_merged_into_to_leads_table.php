<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bandeja de leads > «Unificar» duplicados: el lead que se une a otro no se borra, queda archivado con
     * merged_into_id (el lead que se conservó) y merged_at. Los leads unificados salen de la bandeja, los
     * conteos, el Embudo de Venta y la detección de duplicados; abrir su URL lleva al lead conservado.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'merged_into_id')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->foreignId('merged_into_id')->nullable()->constrained('leads')->nullOnDelete();
                $table->timestamp('merged_at')->nullable();
            });
        }

        Cache::forget('leads.has_merge');
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'merged_into_id')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropConstrainedForeignId('merged_into_id');
                $table->dropColumn('merged_at');
            });
        }

        Cache::forget('leads.has_merge');
    }
};
