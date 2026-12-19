<?php

namespace Tests\Feature\StockCountsV2;

use App\Models\Permission;
use App\Models\Products;
use App\Models\Role;
use App\Models\StockCount;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseProductStock;
use App\Services\InventoryService;
use App\Services\StockCountService;
use Illuminate\Support\Facades\Cache;

/** Utilidades de las pruebas de Conteos v2: almacén con saldo y conteos con StockCountService. */
trait CountsV2Helpers
{
    protected User $admin;
    protected Warehouse $w;
    protected Products $p1;
    protected Products $p2;

    protected function setUpCounts(): void
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = $this->makeUserFor($role);
        $this->actingAs($this->admin);
        $this->w = Warehouse::create(['name' => 'Bodega Monterrey', 'is_active' => true]);
        $this->p1 = $this->makeProduct(['name' => 'Antiincrustante EQ-200', 'sku' => 'QUI-' . uniqid(), 'stock' => 0, 'cost' => 100]);
        $this->p2 = $this->makeProduct(['name' => 'Resina catiónica', 'sku' => 'TRA-' . uniqid(), 'stock' => 0, 'cost' => 50]);
        $inv = app(InventoryService::class);
        $inv->applyMovement($this->w->id, $this->p1->id, 'entrada', 10);
        $inv->applyMovement($this->w->id, $this->p2->id, 'entrada', 4);
    }

    protected function makeUserFor(Role $role): User
    {
        return User::create([
            'first_name' => 'Jorge', 'last_name' => 'López', 'position' => 'Almacén', 'phone' => '5555555555',
            'email' => 'cnt-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    protected function userWithPerms(array $perms, string $roleName = 'Almacenista'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($perms as [$module, $action]) {
            $p = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $role->permissions()->syncWithoutDetaching([$p->id]);
        }
        Cache::flush();

        return $this->makeUserFor($role);
    }

    protected function svc(): StockCountService
    {
        return app(StockCountService::class);
    }

    protected function newCount(): StockCount
    {
        return $this->svc()->create($this->w->id, 'all', [], null, 'Conteo de fin de año', $this->admin->id);
    }

    protected function lineOf(StockCount $c, Products $p)
    {
        return $c->lines()->where('product_id', $p->id)->firstOrFail();
    }

    protected function bal(Products $p): int
    {
        return (int) (WarehouseProductStock::where('warehouse_id', $this->w->id)->where('product_id', $p->id)->value('quantity') ?? 0);
    }
}
