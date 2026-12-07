<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gestión de correos: crea las filas de permiso del módulo 'emails' (ver/crear/editar/eliminar/bitácora)
     * definidas en config/modules.php, para poder marcarlo en Roles. El administrador ya tiene acceso
     * a todo sin filas; los demás roles lo reciben cuando se marque en Roles. Idempotente.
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
