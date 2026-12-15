<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Pagos v2 (vista SAP): filas de permiso del módulo nuevo `payments-v2`. Solo aditiva e idempotente. */
    public function up(): void
    {
        if (Schema::hasTable('permissions')) {
            Permission::syncFromConfig();
        }
    }

    public function down(): void
    {
    }
};
