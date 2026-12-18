<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Filas de permiso del módulo nuevo `quotes-v2` (Cotizaciones, vista SAP) de config/modules.php. Idempotente. */
    public function up(): void
    {
        if (Schema::hasTable('permissions')) {
            Permission::syncFromConfig();
        }
    }

    public function down(): void
    {
        // Las filas de permiso son catálogo; se dejan.
    }
};
