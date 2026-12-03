<?php

namespace Tests\Feature\Mobile;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Mobile\ModuleCatalogValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «Más módulos» de la app móvil: GET /modulos, /modulos/{m}, /modulos/{m}/{id}
 * (consulta de solo lectura, config/mobile_modules/).
 */
class MobileModulesTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/mobile/v1';

    private function staff(string $roleName = 'Tecnico', array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(
                ['code' => "$module.$action"],
                ['name' => "$module $action", 'module' => $module, 'action' => $action]
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Staff', 'last_name' => 'Movil', 'position' => $roleName, 'phone' => '5555555555',
            'email' => 'staff-' . uniqid() . '@example.com', 'password' => 'secret-123',
            'status' => 'active', 'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    private function headersFor(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('test-device', ['mobile'])->plainTextToken];
    }

    private function supplier(array $over = []): Supplier
    {
        return Supplier::create(array_merge([
            'company_name' => 'Calderas del Norte', 'contact_name' => 'Ana Ruiz', 'email' => 'ana@example.com',
            'phone' => '8110000000', 'rfc' => 'CDN010101AA1', 'status' => 'active', 'notes' => 'Proveedor <b>clave</b>',
        ], $over));
    }

    public function test_config_of_every_module_is_valid(): void
    {
        $errors = app(ModuleCatalogValidator::class)->validate();

        $this->assertSame([], $errors, json_encode($errors, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public function test_forbidden_modules_are_never_exposed(): void
    {
        $keys = [];
        foreach ((array) config('mobile_modules') as $group) {
            $keys = array_merge($keys, array_keys((array) $group));
        }

        // Los sensibles solo se permiten si mobile_forms los declara admin_only (seo nunca).
        $sensitive = array_values(array_intersect($keys, ModuleCatalogValidator::FORBIDDEN));
        foreach ($sensitive as $key) {
            $this->assertTrue(ModuleCatalogValidator::declaredAdminOnly($key), "$key es sensible y no está declarado admin_only");
        }
        $this->assertNotContains('seo', $keys);

        // Y un rol no administrador nunca los ve, aunque tenga el permiso de ver.
        $perms = array_map(fn ($k) => [$k, 'view'], $sensitive ?: ['credentials']);
        $user = $this->staff('Soporte', $perms);
        $res = $this->getJson(self::BASE . '/modulos', $this->headersFor($user))->assertOk();
        $this->assertSame([], array_values(array_intersect(array_column($res->json('data'), 'key'), ModuleCatalogValidator::FORBIDDEN)));
        foreach ($sensitive as $key) {
            $this->getJson(self::BASE . "/modulos/$key", $this->headersFor($user))->assertForbidden();
        }

        // El administrador sí.
        $adminHeaders = $this->headersFor($this->staff('Administrador'));
        $this->app['auth']->forgetGuards();
        $res = $this->getJson(self::BASE . '/modulos', $adminHeaders)->assertOk();
        foreach ($sensitive as $key) {
            $this->assertContains($key, array_column($res->json('data'), 'key'));
        }
    }

    public function test_requires_authentication(): void
    {
        $this->getJson(self::BASE . '/modulos')->assertUnauthorized();
        $this->getJson(self::BASE . '/modulos/suppliers')->assertUnauthorized();
    }

    public function test_index_lists_only_modules_the_role_can_view(): void
    {
        $user = $this->staff('Compras', [['suppliers', 'view'], ['suppliers', 'create']]);

        $res = $this->getJson(self::BASE . '/modulos', $this->headersFor($user))->assertOk();

        $this->assertSame(['suppliers'], array_column($res->json('data'), 'key'));
        $res->assertJsonPath('data.0.label', 'Proveedores')->assertJsonStructure(['data' => [['key', 'label', 'group', 'icon']]]);
    }

    public function test_admin_sees_every_configured_module(): void
    {
        $res = $this->getJson(self::BASE . '/modulos', $this->headersFor($this->staff('Administrador')))->assertOk();

        $this->assertGreaterThanOrEqual(1, count($res->json('data')));
        $this->assertContains('suppliers', array_column($res->json('data'), 'key'));
    }

    public function test_records_are_forbidden_without_view_permission(): void
    {
        $user = $this->staff('Tecnico', [['service-reports', 'view']]);
        $this->supplier();

        $this->getJson(self::BASE . '/modulos/suppliers', $this->headersFor($user))->assertForbidden();
        $this->getJson(self::BASE . '/modulos/suppliers/1', $this->headersFor($user))->assertForbidden();
    }

    public function test_unknown_or_forbidden_module_returns_404(): void
    {
        $headers = $this->headersFor($this->staff('Administrador'));

        $this->getJson(self::BASE . '/modulos/no-existe', $headers)->assertNotFound();
        $this->getJson(self::BASE . '/modulos/seo', $headers)->assertNotFound();
        // Configuración sensible declarada admin_only: el administrador sí la consulta.
        $this->getJson(self::BASE . '/modulos/credentials', $headers)->assertOk();
        $this->getJson(self::BASE . '/modulos/settings', $headers)->assertOk();
    }

    public function test_records_are_paginated_and_searchable(): void
    {
        $user = $this->staff('Compras', [['suppliers', 'view']]);
        $this->supplier();
        $this->supplier(['company_name' => 'Químicos Monterrey', 'contact_name' => 'Luis', 'rfc' => 'QMO010101AA1']);

        $headers = $this->headersFor($user);
        $this->getJson(self::BASE . '/modulos/suppliers', $headers)
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.label', 'Proveedores')
            ->assertJsonStructure(['data' => [['id', 'title', 'subtitle', 'status', 'status_label', 'amount', 'date']], 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);

        $this->getJson(self::BASE . '/modulos/suppliers?search=monterrey', $headers)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Químicos Monterrey')
            ->assertJsonPath('data.0.status_label', 'Activo');
    }

    public function test_detail_exposes_only_declared_fields(): void
    {
        $user = $this->staff('Compras', [['suppliers', 'view']]);
        $supplier = $this->supplier();

        $res = $this->getJson(self::BASE . "/modulos/suppliers/{$supplier->id}", $this->headersFor($user))
            ->assertOk()
            ->assertJsonPath('data.title', 'Calderas del Norte')
            ->assertJsonPath('data.module', 'suppliers');

        $fields = collect($res->json('data.fields'))->keyBy('label');
        $this->assertSame('ana@example.com', $fields['Correo']['value']);
        $this->assertSame('email', $fields['Correo']['type']);
        $this->assertSame('Proveedor clave', $fields['Notas']['value'], 'el HTML se limpia');
        $this->assertArrayNotHasKey('updated_at', $res->json('data'));

        $this->getJson(self::BASE . '/modulos/suppliers/999999', $this->headersFor($user))->assertNotFound();
    }

    public function test_summary_labels_the_main_amount_with_its_field(): void
    {
        $catalog = app(\App\Services\Mobile\ModuleCatalog::class);
        $defs = $catalog->definitions();

        // Cuentas por cobrar: el monto de la lista es el saldo (balance → «Saldo», money).
        $receivable = (new \App\Models\Receivable())->forceFill(['id' => 1, 'number' => 'CXC-1', 'balance' => 0, 'total' => 5508]);
        $row = $catalog->summary($defs['receivables'], $receivable);
        $this->assertSame(0.0, $row['amount']);
        $this->assertSame('Saldo', $row['amount_label']);
        $this->assertSame('money', $row['amount_type']);

        // Inventario: el monto es una cantidad (number), no dinero.
        $row = $catalog->summary($defs['inventory'], new \App\Models\WarehouseProductStock(['quantity' => 12]));
        $this->assertSame('Existencia', $row['amount_label']);
        $this->assertSame('number', $row['amount_type']);

        // Sin monto en la lista: sin etiqueta.
        $row = $catalog->summary($defs['suppliers'], $this->supplier());
        $this->assertNull($row['amount']);
        $this->assertNull($row['amount_label']);
    }
}
