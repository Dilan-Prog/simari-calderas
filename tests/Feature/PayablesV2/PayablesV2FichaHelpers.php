<?php

namespace Tests\Feature\PayablesV2;

use App\Models\Payable;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FinanceService;
use Illuminate\Support\Facades\Cache;

/** Utilidades de las pruebas de la ficha de Cuentas por pagar v2 (Ficha*, Payment*). */
trait PayablesV2FichaHelpers
{
    protected function enablePayablesV2(): void
    {
        Setting::set('ui.sap_payables', '1');
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
        Cache::flush();
    }

    protected function admin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->userFor($role);
    }

    protected function userFor(Role $role): User
    {
        return User::create([
            'first_name' => 'Ricardo', 'last_name' => 'Vega', 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    /** [['payables','view'], …] */
    protected function userWithPerms(array $perms, string $roleName = 'Tesorería'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($perms as [$m, $a]) {
            $perm = Permission::firstOrCreate(['module' => $m, 'action' => $a], ['name' => "$m $a", 'code' => "$m.$a"]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        Cache::flush();

        return $this->userFor($role);
    }

    protected function supplier(string $name = 'Aceros y Tuberías del Centro SA de CV', string $terms = 'Crédito 45 días'): Supplier
    {
        return Supplier::create(['company_name' => $name, 'status' => 'active', 'payment_terms' => $terms]);
    }

    protected function payable(Supplier $s, array $over = []): Payable
    {
        return app(FinanceService::class)->createPayable($over + [
            'supplier_id' => $s->id, 'issue_date' => now()->toDateString(), 'credit_days' => 30, 'currency' => 'MXN',
            'subtotal' => 1000, 'tax_total' => 160,
        ]);
    }

    protected function purchaseOrder(Supplier $s, User $by): PurchaseOrder
    {
        return PurchaseOrder::create([
            'po_number' => 'OC-2026-0187', 'supplier_id' => $s->id, 'created_by_user_id' => $by->id, 'status' => 'accepted',
            'order_date' => now(), 'currency' => 'MXN', 'exchange_rate' => 1, 'subtotal' => 2000, 'tax_total' => 320, 'total' => 2320,
        ]);
    }

    protected function method(): PaymentMethod
    {
        return PaymentMethod::create(['type' => 'transferencia', 'name' => 'Transferencia SPEI', 'bank_name' => 'BBVA', 'clabe' => '012180001234564821', 'is_active' => true]);
    }

    protected function validInput(Supplier $s, array $over = []): array
    {
        return $over + [
            'supplier_id' => $s->id, 'issue_date' => now()->toDateString(), 'credit_days' => '30', 'due_date' => '',
            'currency' => 'MXN', 'exchange_rate' => '', 'subtotal' => '1000', 'tax_total' => '160', 'total' => '',
            'supplier_invoice' => 'A-1520', 'notes' => '',
        ];
    }
}
