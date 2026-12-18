<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clientes v2: campo «WhatsApp» del diseño (vacío = el mismo que el teléfono). Solo aditiva; la vista
 * clásica, la API y la app móvil no lo usan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('customers', 'whatsapp')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('whatsapp', 30)->nullable()->after('phone');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'whatsapp')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('whatsapp');
            });
        }
    }
};
