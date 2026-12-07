<?php

namespace Tests\Feature\Mail\Settings;

use App\Models\Mail\EmailAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Base de pruebas de Integraciones > «Correo (buzón IMAP)». */
abstract class MailSettingsTestCase extends TestCase
{
    use RefreshDatabase;

    protected function userWithRole(string $roleName, array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(
                ['module' => $module, 'action' => $action],
                ['name' => "$module $action", 'code' => "$module.$action"]
            );
            $role->permissions()->attach($perm->id);
        }

        return User::create([
            'first_name' => 'U', 'last_name' => $roleName, 'position' => $roleName,
            'phone' => '5555555555', 'email' => 'u-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);
    }

    protected function admin(): User
    {
        return $this->userWithRole('Administrador');
    }

    protected function account(array $overrides = []): EmailAccount
    {
        return EmailAccount::create(array_merge([
            'name'     => 'Administración',
            'email'    => 'administracion@example.com',
            'username' => 'administracion@example.com',
            'password' => 'secreta-123',
        ], $overrides));
    }

    protected function accountPayload(array $overrides = []): array
    {
        return array_merge([
            'name'                => 'Administración',
            'email'               => 'administracion@example.com',
            'from_name'           => 'Equiterm',
            'username'            => 'administracion@example.com',
            'password'            => 'secreta-123',
            'imap_host'           => 'imap.hostinger.com',
            'imap_port'           => 993,
            'imap_encryption'     => 'ssl',
            'smtp_host'           => 'smtp.hostinger.com',
            'smtp_port'           => 465,
            'smtp_encryption'     => 'ssl',
            'signature_html'      => '<p>Saludos</p>',
            'intake_mode'         => 'n8n',
            'import_days'         => '90',
            'sync_enabled'        => '1',
        ], $overrides);
    }
}
