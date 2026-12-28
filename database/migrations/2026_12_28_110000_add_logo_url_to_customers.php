<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Logo del cliente (se sube desde su ficha). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'logo_url')) {
            Schema::table('customers', fn (Blueprint $table) => $table->string('logo_url', 255)->nullable());
        }
        Cache::forget('customers.logo_ready');
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'logo_url')) {
            Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('logo_url'));
        }
        Cache::forget('customers.logo_ready');
    }
};
