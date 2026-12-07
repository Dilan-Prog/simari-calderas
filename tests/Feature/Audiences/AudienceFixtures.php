<?php

namespace Tests\Feature\Audiences;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Datos de prueba de Audiencias: leads, clientes, etiquetas y usuarios sin pasar por observers. */
trait AudienceFixtures
{
    protected function makeUser(?Role $role = null): User
    {
        $role ??= Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'U', 'last_name' => 'Test', 'position' => 'Tester', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)), 'role_id' => $role->id,
        ]);
    }

    /** Usuario no admin con permisos "modulo:accion". */
    protected function userWith(array $perms): User
    {
        Permission::syncFromConfig();
        $role = Role::create(['name_role' => 'Rol ' . uniqid(), 'name_role_es' => 'Rol']);
        $ids = [];
        foreach ($perms as $p) {
            [$m, $a] = explode(':', $p);
            $ids[] = Permission::where('module', $m)->where('action', $a)->value('id');
        }
        $role->permissions()->sync(array_filter($ids));

        return $this->makeUser($role);
    }

    protected function lead(array $attrs = [], array $tags = []): Lead
    {
        $id = DB::table('leads')->insertGetId(array_merge([
            'source' => 'manual', 'status' => 'nuevo', 'contact_name' => 'Lead ' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
        foreach ($tags as $t) {
            DB::table('lead_tag')->insert(['lead_id' => $id, 'tag_id' => $t->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Lead::findOrFail($id);
    }

    protected function customer(array $attrs = [], array $tags = []): Customer
    {
        $id = DB::table('customers')->insertGetId(array_merge([
            'first_name' => 'Cliente', 'last_name' => uniqid(), 'email' => null, 'phone' => '', 'document_type' => 'ine',
            'status' => 'active', 'source' => 'admin', 'company' => '', 'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
        foreach ($tags as $t) {
            DB::table('customer_tag')->insert(['customer_id' => $id, 'tag_id' => $t->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Customer::findOrFail($id);
    }

    protected function tag(string $name, string $color = '#f97316'): Tag
    {
        return Tag::create(['name' => $name, 'color' => $color]);
    }
}
