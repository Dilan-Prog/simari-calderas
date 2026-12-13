<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea las filas de permiso del módulo nuevo `clients-v2` (vista SAP de Clientes) definido en
     * config/modules.php. El administrador ya tiene todo. Idempotente.
     */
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
