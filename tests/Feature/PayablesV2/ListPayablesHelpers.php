<?php

namespace Tests\Feature\PayablesV2;

use App\Models\Payable;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Support\SapPayablesUi;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Utilidades de las pruebas del listado, Exportar y Eliminar de Cuentas por pagar v2 (List*, Export*, Delete*). */
trait ListPayablesHelpers
{
    protected function enablePayablesV2(): void
    {
        Setting::set(SapPayablesUi::SETTING_KEY, '1');
        Setting::set(SapPayablesUi::DEFAULT_KEY, '0');
    }

    protected function adminUser(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->makeUserFor($role);
    }

    protected function makeUserFor(Role $role): User
    {
        return User::create([
            'first_name' => 'Ricardo', 'last_name' => 'V', 'position' => 'Finanzas', 'phone' => '5555555555',
            'email' => 'cxp-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    /** Usuario de un rol no administrador con los permisos [[módulo, acción], …]. */
    protected function userWithPerms(array $perms, string $roleName = 'Tesorería'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($perms as [$module, $action]) {
            $p = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $role->permissions()->syncWithoutDetaching([$p->id]);
        }
        Cache::flush();

        return $this->makeUserFor($role);
    }

    protected function supplier(string $name = 'Aceros y Tuberías del Centro SA de CV'): Supplier
    {
        return Supplier::create(['company_name' => $name, 'status' => 'active', 'payment_terms' => 'Crédito 30 días']);
    }

    /** Cuenta por pagar con fechas relativas a hoy: $dueIn días para vencer (negativo = vencida). */
    protected function payable(Supplier $s, array $attrs = [], int $dueIn = 30): Payable
    {
        static $n = 0;
        $n++;
        $total = $attrs['total'] ?? 1160;
        $paid = $attrs['paid_amount'] ?? 0;

        return Payable::forceCreate(array_merge([
            'number' => 'CXP-2026-' . str_pad((string) (9000 + $n), 4, '0', STR_PAD_LEFT),
            'supplier_id' => $s->id,
            'supplier_invoice' => 'F-' . $n,
            'issue_date' => now()->subDays(10)->toDateString(),
            'due_date' => now()->addDays($dueIn)->toDateString(),
            'credit_days' => 30,
            'currency' => 'MXN',
            'exchange_rate' => 1,
            'subtotal' => round($total / 1.16, 2),
            'tax_total' => round($total - $total / 1.16, 2),
            'total' => $total,
            'paid_amount' => $paid,
            'balance' => $attrs['balance'] ?? max(0, $total - $paid),
            'status' => 'pendiente',
        ], $attrs));
    }

    protected function purchaseOrder(Supplier $s, string $number): \App\Models\PurchaseOrder
    {
        $po = new \App\Models\PurchaseOrder();
        $po->forceFill(['po_number' => $number, 'supplier_id' => $s->id, 'status' => 'accepted', 'created_by_user_id' => $this->adminUser()->id, 'order_date' => now(), 'currency' => 'MXN', 'exchange_rate' => 1, 'subtotal' => 100, 'total' => 116])->save();

        return $po;
    }

    /** Pago saliente aplicado a la cuenta por pagar (directo en BD, sin recalcular). */
    protected function applyPayment(Payable $p, float $amount, string $status = 'aplicado'): int
    {
        $payId = DB::table('payments')->insertGetId([
            'number' => 'PAG-T-' . uniqid(), 'direction' => 'out', 'supplier_id' => $p->supplier_id, 'payment_date' => now()->toDateString(),
            'amount' => $amount, 'currency' => 'MXN', 'exchange_rate' => 1, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('payment_applications')->insert([
            'payment_id' => $payId, 'applicable_type' => Payable::APPLICABLE_TYPE, 'applicable_id' => $p->id,
            'amount_applied' => $amount, 'amount_payment' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $payId;
    }

    protected function dataJson(User $u, array $q = []): array
    {
        return $this->actingAs($u)->getJson(route('admin.payables-v2.data', $q))->assertOk()->json();
    }

    protected function numbers(array $json): array
    {
        return array_column($json['rows'], 'number');
    }
}
