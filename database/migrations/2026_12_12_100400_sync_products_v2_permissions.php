<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea las filas de permiso de los módulos nuevos `products-v2` (vista SAP) y `products-costs`
     * (Ver costos) definidos en config/modules.php. El administrador ya tiene todo; los demás roles
     * los reciben cuando se marquen en Roles. Idempotente.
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
