<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permiso «Productos: editar en DataTable» (módulo products-grid-edit, acción edit): edición en celda
     * del Índice de productos. Crea sus filas desde config/modules.php y lo deja activado en los roles
     * Administrador. Solo agrega filas; idempotente.
     */
    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles')) {
            return;
        }
        Permission::syncFromConfig();

        $perm = DB::table('permissions')->where('module', 'products-grid-edit')->where('action', 'edit')->first();
        $pivot = Schema::hasTable('role_permissions') ? 'role_permissions' : null;
        if (!$perm || !$pivot) {
            return;
        }
        $roleIds = DB::table('roles')->whereRaw('LOWER(name_role) IN (?, ?)', ['administrador', 'admin'])->pluck('id');
        foreach ($roleIds as $roleId) {
            $exists = DB::table($pivot)->where('role_id', $roleId)->where('permission_id', $perm->id)->exists();
            if (!$exists) {
                DB::table($pivot)->insert(['role_id' => $roleId, 'permission_id' => $perm->id]);
            }
        }
        foreach (DB::table('users')->whereIn('role_id', $roleIds)->pluck('id') as $userId) {
            cache()->forget("user_{$userId}_permissions");
        }
    }

    public function down(): void
    {
        // Las filas de permiso son catálogo; se dejan.
    }
};
