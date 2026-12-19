<?php

namespace Tests\Feature\InventoryV2;

use App\Models\Products;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\Feature\DealsV2\DealsV2Helpers;

/** Utilidades de las pruebas de Almacenes v2 e Inventario v2 (usuarios de DealsV2Helpers, productos de fixtures). */
trait InventoryV2Helpers
{
    use DealsV2Helpers;
    use CreatesProductBlockFixtures;

    /** Usuario no administrador con el módulo inventory y las acciones dadas. */
    protected function invUser(array $actions = ['view'], string $role = 'Almacenista'): \App\Models\User
    {
        return $this->userWith(array_map(fn ($a) => ['inventory', $a], $actions), $role);
    }

    protected function makeWarehouse(string $name, array $attrs = []): Warehouse
    {
        $w = new Warehouse(array_merge(['name' => $name, 'location' => null, 'is_active' => true], $attrs));
        $w->created_at = now();
        $w->save();

        return $w;
    }

    protected function stockIn(Warehouse $w, Products $p, int $qty, string $type = 'entrada', ?string $notes = null): void
    {
        app(InventoryService::class)->applyMovement($w->id, $p->id, $type, $qty, null, null, $notes);
    }
}
