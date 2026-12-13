<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Customer;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Utilidades compartidas de las pruebas de Clientes (clásico y v2). */
trait ClientsV2Helpers
{
    protected function makeAdmin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->makeUser($role);
    }

    protected function makeUser(Role $role): User
    {
        return User::create([
            'first_name' => 'Mariana', 'last_name' => 'R', 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    /** Da al rol las acciones del módulo (crea la fila de permiso si falta). */
    protected function grant(Role $role, string $module, array $actions): void
    {
        foreach ($actions as $action) {
            $perm = \App\Models\Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        \Illuminate\Support\Facades\Cache::flush();
    }

    /** Usuario con un rol no administrador y los permisos dados: [['clients','view'], …]. */
    protected function userWith(array $permissions, string $roleName = 'Vendedor'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $this->grant($role, $module, [$action]);
        }

        return $this->makeUser($role);
    }

    protected function makeCustomer(array $attrs = []): Customer
    {
        $c = new Customer();
        $c->forceFill(array_merge([
            'first_name' => 'Gabriela', 'last_name' => 'Ortiz Ramírez', 'company' => 'Lácteos del Bajío',
            'email' => 'c-' . uniqid() . '@example.com', 'phone' => '4771234567', 'rfc' => 'LBA110823QX1',
            'tipo_persona' => 'moral', 'document_type' => 'cfdi', 'source' => 'referido', 'status' => 'active',
        ], $attrs))->save();

        return $c;
    }

    protected function enableClientsV2(bool $default = false): void
    {
        Setting::set('ui.sap_clients', '1');
        Setting::set('ui.sap_clients_default', $default ? '1' : '0');
    }

    protected function makeReceivable(Customer $c, array $attrs = []): int
    {
        return DB::table('receivables')->insertGetId(array_merge([
            'number' => 'CXC-T-' . uniqid(), 'customer_id' => $c->id, 'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(), 'credit_days' => 30, 'total' => 1160, 'balance' => 1160,
            'status' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    protected function makePayment(Customer $c, array $attrs = []): int
    {
        return DB::table('payments')->insertGetId(array_merge([
            'number' => 'PAG-T-' . uniqid(), 'direction' => 'in', 'customer_id' => $c->id, 'payment_date' => now()->toDateString(),
            'amount' => 500, 'status' => 'aplicado', 'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }
}
