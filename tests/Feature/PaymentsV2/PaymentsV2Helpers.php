<?php

namespace Tests\Feature\PaymentsV2;

use App\Models\Customer;
use App\Models\Payable;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Receivable;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FinanceService;
use App\Support\SapNav;
use App\Support\SapPaymentsUi;
use Illuminate\Support\Facades\Cache;

/** Utilidades de las pruebas de Pagos v2: interruptor, usuarios, contrapartes, documentos y pagos con FinanceService. */
trait PaymentsV2Helpers
{
    protected function enablePaymentsV2(bool $default = false): void
    {
        Setting::set(SapPaymentsUi::SETTING_KEY, '1');
        Setting::set(SapPaymentsUi::DEFAULT_KEY, $default ? '1' : '0');
        Setting::set(SapNav::ONLY_V2_KEY, '0');
    }

    protected function fin(): FinanceService
    {
        return app(FinanceService::class);
    }

    protected function adminUser(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->makeUserFor($role);
    }

    protected function makeUserFor(Role $role): User
    {
        return User::create([
            'first_name' => 'Tesorera', 'last_name' => 'P', 'position' => 'Finanzas', 'phone' => '5555555555',
            'email' => 'pag-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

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

    protected function customer(string $company = 'Textiles del Bajío'): Customer
    {
        return Customer::create([
            'first_name' => 'Cli', 'last_name' => 'Ente', 'email' => uniqid() . '@example.com', 'phone' => '5511111111',
            'password_hash' => 'x', 'document_type' => 'RFC', 'document_numer' => 'X', 'birth_date' => '1990-01-01',
            'status' => 'active', 'source' => 'test', 'company' => $company,
        ]);
    }

    protected function supplier(string $name = 'Aceros del Centro SA'): Supplier
    {
        return Supplier::create(['company_name' => $name, 'status' => 'active', 'payment_terms' => 'Crédito 30 días']);
    }

    protected function receivable(Customer $c, array $o = []): Receivable
    {
        return $this->fin()->createReceivable(array_merge([
            'customer_id' => $c->id, 'issue_date' => now()->toDateString(), 'credit_days' => 30, 'currency' => 'MXN', 'subtotal' => 1000, 'tax_total' => 160,
        ], $o));
    }

    protected function payable(Supplier $s, array $o = []): Payable
    {
        return $this->fin()->createPayable(array_merge([
            'supplier_id' => $s->id, 'issue_date' => now()->toDateString(), 'credit_days' => 30, 'currency' => 'MXN', 'subtotal' => 1000, 'tax_total' => 160,
        ], $o));
    }

    protected function incoming(Customer $c, float $amount, array $alloc = [], array $o = []): Payment
    {
        return $this->fin()->registerPayment(array_merge([
            'direction' => 'in', 'customer_id' => $c->id, 'payment_date' => now()->toDateString(), 'amount' => $amount, 'currency' => 'MXN',
        ], $o), null, $alloc);
    }

    protected function outgoing(Supplier $s, float $amount, array $alloc = [], array $o = []): Payment
    {
        return $this->fin()->registerPayment(array_merge([
            'direction' => 'out', 'supplier_id' => $s->id, 'payment_date' => now()->toDateString(), 'amount' => $amount, 'currency' => 'MXN',
        ], $o), null, $alloc);
    }

    protected function dataJson(User $u, array $q = []): array
    {
        return $this->actingAs($u)->getJson(route('admin.payments-v2.data', $q))->assertOk()->json();
    }

    protected function numbers(array $json): array
    {
        return array_column($json['rows'], 'number');
    }
}
