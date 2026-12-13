<?php

namespace Tests\Feature\QuotesV2;

use App\Models\Customer;
use App\Models\Quote;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\QuoteService;

/** Utilidades de las pruebas de Cotizaciones v2 (vista SAP). */
trait QuotesV2Helpers
{
    protected function makeAdmin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->makeUser($role);
    }

    protected function makeUser(Role $role, array $attrs = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Mariana', 'last_name' => 'R', 'position' => 'Ventas', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ], $attrs));
    }

    protected function grant(Role $role, string $module, array $actions): void
    {
        foreach ($actions as $action) {
            $perm = \App\Models\Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        \Illuminate\Support\Facades\Cache::flush();
    }

    /** Usuario no administrador con los permisos dados: [['quotes','view'], …]. */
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

    protected function enableQuotesV2(bool $default = false): void
    {
        Setting::set('ui.sap_quotes', '1');
        Setting::set('ui.sap_quotes_default', $default ? '1' : '0');
    }

    protected function items(): array
    {
        return [
            ['product_id' => null, 'product_name' => 'Caldera vertical 15 CC', 'product_sku' => 'CAL-VT-015', 'quantity' => 2, 'unit_price' => 1000,
                'discount_percent' => 10, 'tax_percent' => 16, 'line_total' => 1800, 'notes' => 'Incluye arranque', 'delivery_time' => '3 a 4 semanas'],
            ['product_id' => null, 'product_name' => 'Flete a sitio', 'quantity' => 1, 'unit_price' => 500,
                'discount_percent' => 0, 'tax_percent' => 16, 'line_total' => 500, 'delivery_time' => ''],
        ];
    }

    /** Payload de la vista SAP (mismos nombres que el asistente clásico + campos nuevos). */
    protected function payload(Customer $c, array $over = []): array
    {
        return array_merge([
            'customer_id' => $c->id, 'guest_name' => 'Gabriela Ortiz', 'guest_company' => 'Lácteos del Bajío',
            'guest_email' => 'compras@lacteos.test', 'guest_rfc' => 'LBA110823QX1',
            'tax_rate' => 16, 'currency' => 'MXN', 'exchange_rate' => 17.5, 'valid_until' => now()->addDays(30)->toDateString(),
            'delivery_time' => '2 a 3 semanas', 'discount_total' => 0, 'isr_retention_rate' => 0,
            'items_json' => json_encode($this->items()), 'terms_present' => 1,
        ], $over);
    }

    protected function makeQuote(array $attrs = [], ?User $by = null, ?Customer $c = null): Quote
    {
        $c = $c ?: $this->makeCustomer();
        $by = $by ?: $this->makeAdmin();
        $data = [
            'customer_id' => $c->id, 'guest_name' => 'Gabriela Ortiz', 'guest_company' => 'Lácteos del Bajío',
            'guest_email' => 'compras@lacteos.test', 'currency' => 'MXN', 'exchange_rate' => 17.5, 'tax_rate' => 16,
            'items' => $this->items(),
        ];
        $quote = app(QuoteService::class)->store($data, $by->id);
        if ($attrs) {
            $quote->forceFill($attrs)->save();
        }

        return $quote->fresh();
    }
}
