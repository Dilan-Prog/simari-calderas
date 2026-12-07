<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Respuesta rápida "Seguimiento de negocio" con la variable {negocio}
     * (si el lead tiene varios negocios abiertos, la bandeja pide elegir cuál).
     */
    public function up(): void
    {
        if (! Schema::hasTable('lead_quick_replies')
            || DB::table('lead_quick_replies')->where('name', 'Seguimiento de negocio')->exists()) {
            return;
        }

        DB::table('lead_quick_replies')->insert([
            'name'       => 'Seguimiento de negocio',
            'body'       => "Hola {primer_nombre}, ¿cómo estás? Te escribo para dar seguimiento a {negocio}. "
                . '¿Pudiste revisar la propuesta que te enviamos? Si tienes alguna duda o quieres ajustar algo, '
                . 'con gusto lo revisamos. Quedo a tus órdenes.',
            'channels'   => json_encode(['wa_api', 'wa_qr', 'email']),
            'sort_order' => (int) DB::table('lead_quick_replies')->max('sort_order') + 1,
            'is_active'  => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('lead_quick_replies')) {
            DB::table('lead_quick_replies')->where('name', 'Seguimiento de negocio')->delete();
        }
    }
};
