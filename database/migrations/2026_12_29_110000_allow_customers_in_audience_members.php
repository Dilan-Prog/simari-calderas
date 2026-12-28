<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Audiencias personalizadas: además de leads aceptan clientes (cada fila tiene lead_id o customer_id). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('audience_members', 'customer_id')) {
            Schema::table('audience_members', function (Blueprint $t) {
                $t->foreignId('customer_id')->nullable()->after('lead_id')->constrained('customers')->cascadeOnDelete();
                $t->unique(['audience_id', 'customer_id']);
            });
            DB::statement('ALTER TABLE audience_members MODIFY lead_id BIGINT UNSIGNED NULL');
        }
        Cache::forget('audiences.customers_ready');
    }

    public function down(): void
    {
        if (Schema::hasColumn('audience_members', 'customer_id')) {
            DB::table('audience_members')->whereNull('lead_id')->delete();
            DB::statement('ALTER TABLE audience_members MODIFY lead_id BIGINT UNSIGNED NOT NULL');
            Schema::table('audience_members', function (Blueprint $t) {
                $t->dropForeign(['customer_id']);
                // La llave única de audience_id + customer_id no se usa para la llave foránea de audiencia: queda la de lead_id.
                $t->dropUnique(['audience_id', 'customer_id']);
                $t->dropColumn('customer_id');
            });
        }
        Cache::forget('audiences.customers_ready');
    }
};
