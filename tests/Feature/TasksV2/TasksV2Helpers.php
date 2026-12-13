<?php

namespace Tests\Feature\TasksV2;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Utilidades compartidas de las pruebas de Tareas v2. */
trait TasksV2Helpers
{
    protected function resetSettingCache(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
        Cache::flush();
    }

    protected function enableTasksV2(bool $default = false): void
    {
        Setting::set('ui.sap_tasks', '1');
        Setting::set('ui.sap_tasks_default', $default ? '1' : '0');
        $this->resetSettingCache();
    }

    protected function makeAdmin(string $first = 'Mariana', string $last = 'Ríos'): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->makeUser($role, $first, $last);
    }

    protected function makeUser(Role $role, string $first = 'Jorge', string $last = 'Lozano'): User
    {
        return User::create([
            'first_name' => $first, 'last_name' => $last, 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    /** Usuario con un rol no administrador y los permisos dados: [['tasks-v2','view'], …]. */
    protected function userWith(array $permissions, string $roleName = 'Vendedor'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        Cache::flush();

        return $this->makeUser($role);
    }

    protected function makeTask(array $over = []): Task
    {
        return Task::create($over + ['title' => 'Llamar para confirmar teléfono', 'status' => 'open', 'type' => 'llamada', 'priority' => 'media',
            'due_at' => now()->addDays(2)->setTime(16, 0)]);
    }
}
