<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seguimiento de cotizaciones: lead de la Bandeja al que se mandó la cotización a
 * seguimiento («Dar seguimiento»). Nulo = sin seguimiento todavía.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('quotes', 'lead_id')) {
            return;
        }
        Schema::table('quotes', function (Blueprint $table) {
            $table->foreignId('lead_id')->nullable()->after('customer_id')->constrained('leads')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('quotes', 'lead_id')) {
            return;
        }
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_id');
        });
    }
};
