<?php

namespace Tests\Feature\QuotesV2;

use App\Models\CustomerAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lupa «Dirección de entrega»: Crear / Editar / Eliminar direcciones del cliente desde la cotización. */
class QuoteAddressF4Test extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_crear_editar_y_eliminar_direccion_desde_la_lupa(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();

        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', ['entity' => 'addresses', 'customer_id' => $customer->id]))->assertOk();
        $this->assertSame(route('admin.quotes-v2.addresses.store', $customer->id), $r->json('createUrl'));
        $this->assertNotNull($r->json('editUrl'));
        $this->assertNotNull($r->json('deleteUrl'));

        $c = $this->actingAs($admin)->postJson(route('admin.quotes-v2.addresses.store', $customer->id), [
            'f_kind' => 'envio', 'f_line1' => 'Av. Uno 100', 'f_city' => 'León', 'f_zip' => '37000', 'f_default' => '0',
        ])->assertCreated();
        $id = $c->json('row.id');
        $this->assertSame('Envío · Av. Uno 100, León', $c->json('row.label'));
        $this->assertSame('Sí', $c->json('row.default'), 'La primera dirección queda como principal');

        $this->actingAs($admin)->putJson(route('admin.quotes-v2.addresses.update', $id), ['f_kind' => 'servicio', 'f_line1' => 'Av. Dos 200'])
            ->assertOk()->assertJsonPath('row.line', 'Av. Dos 200');
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.addresses.store', $customer->id), ['f_kind' => 'envio'])->assertStatus(422);

        $this->actingAs($admin)->deleteJson(route('admin.quotes-v2.addresses.destroy', $id))->assertOk()->assertJsonPath('deleted', true);
        $this->assertNull(CustomerAddress::find($id));
    }
}
