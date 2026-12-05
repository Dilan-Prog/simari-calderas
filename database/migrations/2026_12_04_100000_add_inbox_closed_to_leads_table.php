<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inbox de entrada > «Cerrar conversación»: una conversación cerrada sale de la bandeja (lista y conteos)
     * hasta que el cliente vuelva a escribir (WhatsApp, correo o llamada entrante), que la reabre sola.
     * No cambia el estado del lead ni su etapa en el embudo: solo lo oculta de la bandeja.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'inbox_closed_at')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->timestamp('inbox_closed_at')->nullable()->after('reply_pending_at')->index();
                $table->unsignedBigInteger('inbox_closed_by')->nullable()->after('inbox_closed_at');
            });
        }

        Cache::forget('leads.has_inbox_closed');
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'inbox_closed_at')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropIndex(['inbox_closed_at']);
                $table->dropColumn(['inbox_closed_at', 'inbox_closed_by']);
            });
        }

        Cache::forget('leads.has_inbox_closed');
    }
};
