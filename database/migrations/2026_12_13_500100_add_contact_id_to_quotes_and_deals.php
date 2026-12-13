<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clientes v2 (decisión D2): una cotización o un negocio puede ligar a una persona de contacto
     * del cliente. Los campos de texto que ya guardan (guest_*, contact_snapshot_*) se quedan.
     * El selector dentro de Cotizaciones y Negocios lo ponen esos módulos.
     */
    public function up(): void
    {
        foreach (['quotes', 'deals'] as $tableName) {
            if (Schema::hasTable($tableName) && !Schema::hasColumn($tableName, 'contact_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->foreignId('contact_id')->nullable()->after('customer_id')
                        ->constrained('customer_contacts')->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['quotes', 'deals'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'contact_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('contact_id');
                });
            }
        }
    }
};
