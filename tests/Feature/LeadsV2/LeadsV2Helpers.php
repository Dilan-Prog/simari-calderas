<?php

namespace Tests\Feature\LeadsV2;

use App\Models\Lead;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SapLeadsUi;
use Illuminate\Support\Facades\Cache;

/**
 * Utilidades compartidas de las pruebas de la Bandeja de leads v2 (vista SAP). Dueño: agente LIST.
 * Los otros agentes (INBOX, RR, FUNNEL) pueden hacer `use LeadsV2Helpers;` pero no editar este archivo.
 *
 *  - makeAdmin(): usuario con el rol «Administrador» (pasa todos los permisos).
 *  - makeUser(Role $role, array $attrs = []): usuario activo del rol.
 *  - grant(Role $role, string $module, array $actions): da acciones del módulo al rol.
 *  - userWith(array $permissions, string $roleName = 'Vendedor'): usuario no admin con [['leads-inbox','view'], …].
 *  - leadsUser(array $actions = ['view'], string $role = 'Ventas'): usuario con `leads-inbox-v2` + esas acciones de `leads-inbox`.
 *  - enableLeadsV2(string ...$screens): enciende los settings (sin argumentos: 'leads'; usa SapLeadsUi::SCREEN_*).
 *  - disableLeadsV2(string ...$screens): los apaga (sin argumentos: todos).
 *  - resetSettingCache(): limpia la caché estática de Setting y la caché de la app.
 *  - makeLead(array $attrs = []): Lead con datos de contacto completos (source 'formulario', status 'nuevo').
 */
trait LeadsV2Helpers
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

    protected function makeAdmin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->makeUser($role);
    }

    protected function makeUser(Role $role, array $attrs = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Mariana', 'last_name' => 'Reyes', 'position' => 'Ventas', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ], $attrs));
    }

    protected function grant(Role $role, string $module, array $actions): void
    {
        foreach ($actions as $action) {
            $perm = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        Cache::flush();
    }

    /** Usuario con un rol no administrador y los permisos dados: [['leads-inbox','view'], …]. */
    protected function userWith(array $permissions, string $roleName = 'Vendedor'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $this->grant($role, $module, [$action]);
        }

        return $this->makeUser($role);
    }

    /** Usuario con el módulo leads-inbox-v2 y las acciones dadas del permiso de datos leads-inbox. */
    protected function leadsUser(array $actions = ['view'], string $role = 'Ventas'): User
    {
        $perms = [['leads-inbox-v2', 'view']];
        foreach (array_unique(array_merge(['view'], $actions)) as $a) {
            $perms[] = ['leads-inbox', $a];
        }

        return $this->userWith($perms, $role);
    }

    /** Enciende las pantallas v2 indicadas (por defecto la Vista general 'leads'). */
    protected function enableLeadsV2(string ...$screens): void
    {
        foreach ($screens ?: [SapLeadsUi::SCREEN_LEADS] as $screen) {
            Setting::set(SapLeadsUi::SETTINGS[$screen] ?? $screen, '1');
        }
        $this->resetSettingCache();
    }

    protected function disableLeadsV2(string ...$screens): void
    {
        foreach ($screens ?: array_keys(SapLeadsUi::SETTINGS) as $screen) {
            Setting::set(SapLeadsUi::SETTINGS[$screen] ?? $screen, '0');
        }
        $this->resetSettingCache();
    }

    protected function makeLead(array $attrs = []): Lead
    {
        $lead = new Lead();
        $lead->forceFill(array_merge([
            'source' => 'formulario', 'status' => 'nuevo',
            'contact_name' => 'Patricia Gallardo', 'contact_company' => 'Alimentos La Huerta',
            'contact_phone' => '449 318 2207', 'phone_normalized' => '+524493182207',
            'contact_email' => 'p-' . uniqid() . '@example.com',
            'last_activity_at' => now(),
        ], $attrs))->save();

        return $lead->fresh();
    }
}
