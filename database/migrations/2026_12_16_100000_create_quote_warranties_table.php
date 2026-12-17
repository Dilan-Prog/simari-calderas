<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de garantías de Cotizaciones v2 (ayuda F4 «Garantía» con Crear / Editar / Activar-Desactivar).
 * Aditiva: la cotización sigue guardando el TEXTO de la garantía en quotes.warranty (no hay llave foránea),
 * así que renombrar o desactivar una garantía no cambia las cotizaciones que ya la usan.
 * Se siembra con los valores que antes eran fijos (QuoteCatalogs::WARRANTIES), en el mismo orden.
 */
return new class extends Migration
{
    private const SEED = ['6 meses', '12 meses', '18 meses', '24 meses', 'Sin garantía'];

    public function up(): void
    {
        if (! Schema::hasTable('quote_warranties')) {
            Schema::create('quote_warranties', function (Blueprint $table) {
                $table->id();
                $table->string('name', 60)->unique();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $now = now();
        foreach (self::SEED as $i => $name) {
            if (! DB::table('quote_warranties')->where('name', $name)->exists()) {
                DB::table('quote_warranties')->insert([
                    'name' => $name, 'sort_order' => ($i + 1) * 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_warranties');
    }
};
