<?php

namespace App\Console\Commands;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Da a cada rol el permiso de la vista SAP (módulo «X-v2») que corresponde a lo que ya
 * puede hacer en la pantalla clásica, para que encender la vista nueva no le quite el
 * módulo a nadie. Solo agrega filas en role_permissions; nunca quita permisos.
 *
 *   - Módulos con permiso clásico (audiences): el rol recibe en X-v2 las mismas acciones
 *     que tiene en X.
 *   - Módulos clásicos sin permiso propio (Tareas: cualquier usuario del panel la abre):
 *     todo rol que no es administrador recibe Ver, Crear, Editar y Eliminar en X-v2.
 *   - Por uso (aprobado 13 dic 2026): los roles que usan la bandeja de leads (leads-inbox o
 *     leads-inbox-v2) reciben Ver, Crear y Editar en audiences-v2 —para «Agregar a audiencia…»
 *     desde el Inbox— y Eliminar solo si ya lo tienen en audiences.
 *
 * El administrador no necesita filas: hasPermission() ya le da todo.
 * Es idempotente; con --dry-run solo muestra lo que haría.
 */
class MirrorV2Permissions extends Command
{
    protected $signature = 'permissions:mirror-v2 {--module=* : Solo estos módulos v2 (p. ej. tasks-v2)} {--dry-run : Mostrar sin guardar}';

    protected $description = 'Copia a los módulos de la vista SAP (X-v2) los permisos que cada rol ya tiene en la pantalla clásica';

    /** Módulo v2 => módulo clásico con permisos. */
    public const MIRROR = [
        'audiences-v2' => 'audiences',
        'payables-v2' => 'payables',
        'payments-v2' => 'payments',
    ];

    /** Módulos v2 cuya pantalla clásica no tiene permiso propio: los abre todo el panel. */
    public const UNGATED = [
        'tasks-v2' => ['view', 'create', 'edit', 'delete'],
    ];

    /** Módulo v2 => [módulos que lo justifican (cualquier acción), acciones a dar, módulo cuyo Eliminar se copia]. */
    public const BY_USE = [
        'audiences-v2' => [['leads-inbox', 'leads-inbox-v2'], ['view', 'create', 'edit'], 'audiences'],
    ];

    public function handle(): int
    {
        Permission::syncFromConfig();

        $only = array_filter((array) $this->option('module'));
        $dry = (bool) $this->option('dry-run');
        $roles = Role::query()->get()->reject(fn (Role $r) => $r->isAdmin());
        $added = 0;

        foreach (self::MIRROR as $v2 => $classic) {
            if ($only && ! in_array($v2, $only, true)) {
                continue;
            }
            foreach ($roles as $role) {
                $actions = DB::table('role_permissions')
                    ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                    ->where('role_permissions.role_id', $role->id)
                    ->where('permissions.module', $classic)
                    ->pluck('permissions.action')->all();
                $added += $this->grant($role, $v2, $actions, "igual que en {$classic}", $dry);
            }
        }

        foreach (self::UNGATED as $v2 => $actions) {
            if ($only && ! in_array($v2, $only, true)) {
                continue;
            }
            foreach ($roles as $role) {
                $added += $this->grant($role, $v2, $actions, 'la pantalla clásica no pide permiso', $dry);
            }
        }

        foreach (self::BY_USE as $v2 => [$users, $actions, $deleteFrom]) {
            if ($only && ! in_array($v2, $only, true)) {
                continue;
            }
            foreach ($roles as $role) {
                $has = fn (array $modules, ?string $action = null) => DB::table('role_permissions')
                    ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                    ->where('role_permissions.role_id', $role->id)
                    ->whereIn('permissions.module', $modules)
                    ->when($action, fn ($q) => $q->where('permissions.action', $action))
                    ->exists();
                if (! $has($users)) {
                    continue;
                }
                $give = $has([$deleteFrom], 'delete') ? array_merge($actions, ['delete']) : $actions;
                $added += $this->grant($role, $v2, $give, 'usa la bandeja de leads', $dry);
            }
        }

        if (! $dry && $added > 0) {
            foreach ($roles as $role) {
                $role->users()->get()->each->clearPermissionsCache();
            }
        }

        $this->info(($dry ? 'Sin guardar (--dry-run). ' : '') . "Permisos agregados: {$added}.");

        return self::SUCCESS;
    }

    /** @param array<int, string> $actions */
    private function grant(Role $role, string $module, array $actions, string $why, bool $dry): int
    {
        $n = 0;
        foreach (array_unique($actions) as $action) {
            $permissionId = DB::table('permissions')->where('module', $module)->where('action', $action)->value('id');
            if (! $permissionId) {
                continue;
            }
            $exists = DB::table('role_permissions')->where('role_id', $role->id)->where('permission_id', $permissionId)->exists();
            if ($exists) {
                continue;
            }
            if (! $dry) {
                DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $permissionId]);
            }
            $this->line("  + {$role->name_role}: {$module}.{$action} ({$why})");
            $n++;
        }

        return $n;
    }
}
