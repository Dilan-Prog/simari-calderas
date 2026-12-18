<?php

namespace Tests\Feature\TasksV2;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MirrorPermissionsTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
    }

    public function test_roles_get_tasks_v2_and_the_same_audience_actions_in_audiences_v2(): void
    {
        $seller = $this->userWith([['audiences', 'view'], ['audiences', 'edit']], 'Vendedor');
        $plain = $this->makeUser(Role::firstOrCreate(['name_role' => 'Almacén'], ['name_role_es' => 'Almacén']));
        $admin = $this->makeAdmin();

        $this->artisan('permissions:mirror-v2')->assertSuccessful();
        Cache::flush();

        $this->assertTrue($seller->fresh()->hasPermission('tasks-v2', 'view'));
        $this->assertTrue($seller->fresh()->hasPermission('tasks-v2', 'delete'));
        $this->assertFalse($seller->fresh()->hasPermission('tasks-v2', 'log'));
        $this->assertTrue($seller->fresh()->hasPermission('audiences-v2', 'view'));
        $this->assertTrue($seller->fresh()->hasPermission('audiences-v2', 'edit'));
        $this->assertFalse($seller->fresh()->hasPermission('audiences-v2', 'delete'));

        $this->assertTrue($plain->fresh()->hasPermission('tasks-v2', 'view'));
        $this->assertFalse($plain->fresh()->hasPermission('audiences-v2', 'view'));

        $this->assertSame(0, $admin->role->permissions()->count(), 'el administrador no necesita filas');
    }

    public function test_it_is_idempotent_never_removes_and_dry_run_saves_nothing(): void
    {
        $seller = $this->userWith([['audiences-v2', 'log']], 'Vendedor');

        $this->artisan('permissions:mirror-v2 --dry-run')->assertSuccessful();
        $this->assertSame(1, $seller->role->permissions()->count());

        $this->artisan('permissions:mirror-v2 --module=tasks-v2')->assertSuccessful();
        $count = $seller->role->permissions()->count();
        $this->assertSame(5, $count);

        $this->artisan('permissions:mirror-v2')->assertSuccessful();
        $this->assertSame($count, $seller->role->permissions()->count());
        $this->assertTrue($seller->role->permissions()->where('module', 'audiences-v2')->where('action', 'log')->exists());
        $this->assertSame(1, Permission::where('module', 'tasks-v2')->where('action', 'view')->count());
    }

    public function test_roles_that_use_the_leads_inbox_get_audiences_v2_and_delete_only_if_they_had_it(): void
    {
        $inbox = $this->userWith([['leads-inbox', 'view']], 'Atención');
        $inboxV2 = $this->userWith([['leads-inbox-v2', 'view'], ['audiences', 'delete']], 'Ventas mostrador');
        $plain = $this->makeUser(Role::firstOrCreate(['name_role' => 'Almacén'], ['name_role_es' => 'Almacén']));

        $this->artisan('permissions:mirror-v2 --module=audiences-v2')->assertSuccessful();
        Cache::flush();

        foreach (['view', 'create', 'edit'] as $a) {
            $this->assertTrue($inbox->fresh()->hasPermission('audiences-v2', $a), "leads-inbox → audiences-v2.$a");
            $this->assertTrue($inboxV2->fresh()->hasPermission('audiences-v2', $a), "leads-inbox-v2 → audiences-v2.$a");
        }
        $this->assertFalse($inbox->fresh()->hasPermission('audiences-v2', 'delete'), 'sin Eliminar en audiences no recibe Eliminar');
        $this->assertTrue($inboxV2->fresh()->hasPermission('audiences-v2', 'delete'));
        $this->assertFalse($plain->fresh()->hasPermission('audiences-v2', 'view'));

        $count = $inbox->role->permissions()->count();
        $this->artisan('permissions:mirror-v2 --module=audiences-v2')->assertSuccessful();
        $this->assertSame($count, $inbox->role->permissions()->count(), 'idempotente');
    }
}
