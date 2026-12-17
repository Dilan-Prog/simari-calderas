<?php

use App\Support\QuoteCatalogs;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Garantías estándar de Cotizaciones v2 (16 dic 2026): 15 días, 1 mes, 2 a 24 meses y Sin garantía.
 * Aditiva: agrega las que falten (sin importar mayúsculas) y ordena el catálogo por duración; las garantías
 * agregadas a mano conservan su lugar después de las estándar y antes de «Sin garantía».
 * No activa ni desactiva nada ni toca las cotizaciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('quote_warranties')) {
            return;
        }

        $now = now();
        $standard = array_values(QuoteCatalogs::WARRANTIES);
        $existing = DB::table('quote_warranties')->get(['id', 'name', 'sort_order']);
        $byLower = $existing->keyBy(fn ($w) => mb_strtolower($w->name));

        foreach ($standard as $i => $name) {
            $order = $name === 'Sin garantía' ? 10000 : ($i + 1) * 10;
            $row = $byLower->get(mb_strtolower($name));
            if ($row) {
                DB::table('quote_warranties')->where('id', $row->id)->update(['sort_order' => $order, 'updated_at' => $now]);
            } else {
                DB::table('quote_warranties')->insert(['name' => $name, 'sort_order' => $order, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        // Las agregadas a mano: después de las estándar, en su orden de antes.
        $lowerStd = array_map('mb_strtolower', $standard);
        $custom = $existing->reject(fn ($w) => in_array(mb_strtolower($w->name), $lowerStd, true))->sortBy('sort_order')->values();
        foreach ($custom as $k => $w) {
            DB::table('quote_warranties')->where('id', $w->id)->update(['sort_order' => 5000 + $k * 10, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // No se borran garantías: pueden estar en uso en cotizaciones.
    }
};
