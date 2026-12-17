<?php

use App\Support\QuoteCatalogs;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de formas de pago de Cotizaciones v2 (ayuda F4 «Forma de pago» con Crear / Editar / Eliminar /
 * Activar-Desactivar; reemplaza los chips fijos). Mismo patrón que quote_warranties.
 * Aditiva e idempotente: la cotización sigue guardando el TEXTO en quotes.payment_terms (sin llave foránea),
 * así que renombrar, desactivar o eliminar una forma de pago no cambia las cotizaciones que ya la usan.
 * advance_percent: anticipo (0-100 %) que implica la forma de pago; al elegirla llena «Anticipo» como lo hacían los chips.
 * Se siembra con los tres chips de antes (QuoteCatalogs::PAYMENT_TERMS) como las estándar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('quote_payment_terms')) {
            Schema::create('quote_payment_terms', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191)->unique();
                $table->unsignedTinyInteger('advance_percent')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $now = now();
        $i = 0;
        foreach (QuoteCatalogs::PAYMENT_TERMS as $name => $advance) {
            $i++;
            if (! DB::table('quote_payment_terms')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
                DB::table('quote_payment_terms')->insert([
                    'name' => $name, 'advance_percent' => $advance, 'sort_order' => $i * 10, 'is_active' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_payment_terms');
    }
};
