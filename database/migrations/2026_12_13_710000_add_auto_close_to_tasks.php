<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tareas v2 «Se cierra sola». Solo aditiva e idempotente:
     *  - auto_close_on: 'email' | 'whatsapp' -- la tarea (creada por flag_missing_contact) se cierra sola cuando
     *    el registro relacionado ya tiene ese dato de contacto. null = no aplica o se desactivó al reabrir.
     *  - auto_closed_at: cuándo la cerró el sistema.
     * Respaldo: las tareas abiertas de automatización con título «Sin correo:» / «Sin WhatsApp:» /
     * «WhatsApp no enviado:» quedan marcadas (solo se llena la columna nueva).
     */
    public function up(): void
    {
        if (! Schema::hasTable('tasks')) {
            return;
        }

        Schema::table('tasks', function (Blueprint $table) {
            if (! Schema::hasColumn('tasks', 'auto_close_on')) {
                $table->string('auto_close_on', 16)->nullable();
            }
            if (! Schema::hasColumn('tasks', 'auto_closed_at')) {
                $table->timestamp('auto_closed_at')->nullable();
            }
        });

        $base = fn () => DB::table('tasks')
            ->whereNotNull('created_by_workflow_id')
            ->where('status', '!=', 'closed')
            ->whereNull('auto_close_on')
            ->whereNull('auto_closed_at');

        $base()->where('title', 'like', 'Sin correo:%')->update(['auto_close_on' => 'email']);
        $base()->where(fn ($q) => $q->where('title', 'like', 'Sin WhatsApp:%')->orWhere('title', 'like', 'WhatsApp no enviado:%'))
            ->update(['auto_close_on' => 'whatsapp']);
    }

    public function down(): void
    {
        if (Schema::hasTable('tasks')) {
            Schema::table('tasks', function (Blueprint $table) {
                foreach (['auto_closed_at', 'auto_close_on'] as $col) {
                    if (Schema::hasColumn('tasks', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
