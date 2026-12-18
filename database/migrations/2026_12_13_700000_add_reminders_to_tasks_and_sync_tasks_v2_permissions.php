<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tareas v2 (vista SAP): recordatorio de la tarea (propuesta aprobada del diseño) y las filas de
     * permiso del módulo nuevo `tasks-v2`. Solo aditiva e idempotente.
     *  - remind_offset: '15m' | '1h' | '1d' antes de due_at (null = sin recordatorio).
     *  - remind_via: 'panel' (hoy solo se entrega en la campana del panel).
     *  - reminded_at: cuándo se envió; se limpia al cambiar due_at o remind_offset.
     */
    public function up(): void
    {
        if (Schema::hasTable('tasks')) {
            Schema::table('tasks', function (Blueprint $table) {
                if (! Schema::hasColumn('tasks', 'remind_offset')) {
                    $table->string('remind_offset', 8)->nullable()->after('due_at');
                }
                if (! Schema::hasColumn('tasks', 'remind_via')) {
                    $table->string('remind_via', 16)->nullable()->after('remind_offset');
                }
                if (! Schema::hasColumn('tasks', 'reminded_at')) {
                    $table->timestamp('reminded_at')->nullable()->after('remind_via');
                }
            });
        }

        if (Schema::hasTable('permissions')) {
            Permission::syncFromConfig();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tasks')) {
            Schema::table('tasks', function (Blueprint $table) {
                foreach (['reminded_at', 'remind_via', 'remind_offset'] as $col) {
                    if (Schema::hasColumn('tasks', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
