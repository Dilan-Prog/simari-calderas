<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tiempo de entrega en cotizaciones: general (quotes) y por partida (quote_items, se
 * prellena con el «Tiempo de entrega estimado» del producto). Texto libre: «Inmediato»,
 * «2 a 3 semanas»…
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('quotes', 'delivery_time')) {
            Schema::table('quotes', function (Blueprint $table) {
                $table->string('delivery_time', 150)->nullable()->after('valid_until');
            });
        }
        if (! Schema::hasColumn('quote_items', 'delivery_time')) {
            Schema::table('quote_items', function (Blueprint $table) {
                $table->string('delivery_time', 150)->nullable()->after('discount_percent');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('quote_items', 'delivery_time')) {
            Schema::table('quote_items', fn (Blueprint $table) => $table->dropColumn('delivery_time'));
        }
        if (Schema::hasColumn('quotes', 'delivery_time')) {
            Schema::table('quotes', fn (Blueprint $table) => $table->dropColumn('delivery_time'));
        }
    }
};
