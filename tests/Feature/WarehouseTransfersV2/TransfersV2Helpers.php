<?php

namespace Tests\Feature\WarehouseTransfersV2;

use App\Models\Permission;
use App\Models\Products;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseProductStock;
use App\Models\WarehouseTransfer;
use App\Services\InventoryService;
use App\Services\WarehouseTransferService;
use Illuminate\Support\Facades\Cache;

/** Utilidades de las pruebas de Traspasos v2: usuarios, almacenes con saldo y traspasos con el servicio real. */
trait TransfersV2Helpers
{
    protected User $admin;
    protected Warehouse $a;
    protected Warehouse $b;
    protected Products $p1;
    protected Products $p2;

    protected function setUpTransfers(): void
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = $this->makeUserFor($role);
        $this->actingAs($this->admin);

        $this->a = Warehouse::create(['name' => 'Almacén Principal', 'is_active' => true]);
        $this->b = Warehouse::create(['name' => 'Bodega Monterrey', 'is_active' => true]);
        $this->p1 = $this->makeProduct(['name' => 'Bomba centrífuga', 'sku' => 'BOM-' . uniqid(), 'stock' => 0, 'cost' => 100]);
        $this->p2 = $this->makeProduct(['name' => 'Válvula de seguridad', 'sku' => 'VAL-' . uniqid(), 'stock' => 0, 'cost' => 50]);
        $inv = app(InventoryService::class);
        $inv->applyMovement($this->a->id, $this->p1->id, 'entrada', 10);
        $inv->applyMovement($this->a->id, $this->p2->id, 'entrada', 5);
    }

    protected function makeUserFor(Role $role): User
    {
        return User::create([
            'first_name' => 'Mariana', 'last_name' => 'Ruiz', 'position' => 'Almacén', 'phone' => '5555555555',
            'email' => 'tra-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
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

    protected function bal(Warehouse $w, Products $p): int
    {
        return (int) (WarehouseProductStock::where('warehouse_id', $w->id)->where('product_id', $p->id)->value('quantity') ?? 0);
    }

    protected function draft(array $lines = null): WarehouseTransfer
    {
        $lines ??= [['product_id' => $this->p1->id, 'quantity' => 4]];

        return app(WarehouseTransferService::class)->create($this->a->id, $this->b->id, $lines, 'Reposición semanal', $this->admin->id);
    }

    protected function svc(): WarehouseTransferService
    {
        return app(WarehouseTransferService::class);
    }
}
