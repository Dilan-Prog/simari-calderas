<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Customer;
use App\Services\Customers\CustomerDeletionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Borrado de clientes (panel clásico y app móvil): bloquea por todas las FK RESTRICT.
 * Antes un cliente con cuentas por cobrar o pagos daba error 500.
 */
class ClientDestroyDependenciesTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    public function test_el_panel_clasico_bloquea_por_cuentas_por_cobrar_sin_error_500(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $this->makeReceivable($c);

        $this->actingAs($admin)->deleteJson(route('admin.clients.destroy', $c->id))
            ->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonFragment(['message' => 'El cliente Gabriela Ortiz Ramírez no puede ser eliminado porque tiene 1 cuenta(s) por cobrar asignados.']);
        $this->assertModelExists($c);
    }

    public function test_el_panel_clasico_bloquea_por_pagos(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $this->makePayment($c);

        $this->actingAs($admin)->deleteJson(route('admin.clients.destroy', $c->id))->assertStatus(422);
        $this->assertModelExists($c);
    }

    public function test_sin_dependencias_borra_cliente_y_direcciones(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $c->customer_addresses()->create(['label' => 'fiscal', 'address_line1' => 'Calle 1', 'country' => 'México', 'is_default' => true]);

        $this->actingAs($admin)->deleteJson(route('admin.clients.destroy', $c->id))->assertOk()->assertJson(['success' => true]);
        $this->assertModelMissing($c);
        $this->assertDatabaseMissing('customer_addresses', ['customer_id' => $c->id]);
    }

    public function test_el_guardia_lista_bloqueos_y_avisos(): void
    {
        $c = $this->makeCustomer();
        $this->makeReceivable($c);
        $this->makePayment($c);
        $c->customer_addresses()->create(['label' => 'fiscal', 'address_line1' => 'Calle 1', 'country' => 'México', 'is_default' => true]);

        $guard = app(CustomerDeletionGuard::class);
        $this->assertEqualsCanonicalizing(['receivables', 'payments'], array_column($guard->blockers($c), 'key'));
        $this->assertContains('addresses', array_column($guard->warnings($c), 'key'));
    }

    public function test_la_app_movil_usa_las_mismas_reglas(): void
    {
        $c = $this->makeCustomer();
        $this->makeReceivable($c);
        $adapter = app(\App\Services\Mobile\Forms\Adapters\Servicio\ClientAdapter::class);
        $ctx = $this->createMock(\App\Services\Mobile\Forms\WriteContext::class);

        try {
            $adapter->delete($c, $ctx);
            $this->fail('Debía bloquear');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('cuenta(s) por cobrar', $e->getMessage());
        }
        $this->assertNotNull(Customer::find($c->id));
    }
}
