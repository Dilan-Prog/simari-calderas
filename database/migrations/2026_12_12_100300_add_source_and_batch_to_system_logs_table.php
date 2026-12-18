<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Historial por registro (vista SAP): de dónde vino el cambio (`source`: ficha, lote, importacion,
     * inventario, restaurado, app, api, sistema), qué cambios salieron del mismo guardado (`batch_id`)
     * y un índice para leer la bitácora de un registro sin recorrer toda la tabla.
     */
    public function up(): void
    {
        Schema::table('system_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('system_logs', 'source')) {
                $table->string('source', 30)->nullable()->after('action');
            }
            if (! Schema::hasColumn('system_logs', 'batch_id')) {
                $table->char('batch_id', 36)->nullable()->after('source');
            }
        });

        if (! $this->hasIndex('system_logs', 'system_logs_entity_type_entity_id_index')) {
            Schema::table('system_logs', function (Blueprint $table) {
                $table->index(['entity_type', 'entity_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::table('system_logs', function (Blueprint $table) {
            if ($this->hasIndex('system_logs', 'system_logs_entity_type_entity_id_index')) {
                $table->dropIndex(['entity_type', 'entity_id']);
            }
            $table->dropColumn(['source', 'batch_id']);
        });
    }

    private function hasIndex(string $table, string $index): bool
    {
        return collect(DB::select('SHOW INDEX FROM ' . $table))->contains(fn ($row) => $row->Key_name === $index);
    }
};
