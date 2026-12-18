<?php

namespace Tests\Feature\ClientsV2;

use App\Models\CustomerContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Contactos de la ficha de Clientes v2 (alta, edición, principal y baja). */
class ContactsTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableClientsV2();
    }

    private function url($c, string $suffix = ''): string
    {
        return '/admin/clientes-v2/' . $c->id . '/contactos' . $suffix;
    }

    public function test_agregar_editar_y_eliminar_un_contacto(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $this->actingAs($admin)->postJson($this->url($c), ['name' => ''])->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'El nombre del contacto es obligatorio.');

        $id = $this->actingAs($admin)->postJson($this->url($c), ['name' => 'Luis Pérez', 'position' => 'Compras', 'email' => 'luis@lacteos.mx', 'phone' => '4771112233'])
            ->assertStatus(201)->json('id');
        $k = CustomerContact::findOrFail($id);
        $this->assertFalse((bool) $k->is_primary);
        $this->assertSame('Compras', $k->position);

        $this->actingAs($admin)->putJson($this->url($c, '/' . $id), ['name' => 'Luis Pérez G.', 'position' => 'Jefe de compras'])->assertOk();
        $this->assertSame('Jefe de compras', $k->fresh()->position);

        $this->actingAs($admin)->deleteJson($this->url($c, '/' . $id))->assertOk();
        $this->assertNull(CustomerContact::find($id));
    }

    public function test_el_principal_se_edita_por_el_cliente_y_no_se_elimina(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $primary = $c->primaryContact()->firstOrFail();

        $this->actingAs($admin)->deleteJson($this->url($c, '/' . $primary->id))->assertStatus(422)
            ->assertJsonPath('message', 'El contacto principal no se puede eliminar. Primero haz principal a otro contacto.');

        $this->actingAs($admin)->putJson($this->url($c, '/' . $primary->id), ['name' => 'Gabriela Ortiz', 'position' => 'Directora', 'email' => 'gaby@lacteos.mx', 'phone' => '4779998877'])->assertOk();
        $c->refresh();
        $this->assertSame('gaby@lacteos.mx', $c->email);
        $this->assertSame('4779998877', $c->phone);
        $this->assertSame('Directora', $c->primaryContact->position);
    }

    public function test_hacer_principal_cambia_los_datos_del_cliente(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $id = $this->actingAs($admin)->postJson($this->url($c), ['name' => 'Rosa Medina', 'email' => 'rosa@lacteos.mx', 'phone' => '4775556677'])->json('id');

        $this->actingAs($admin)->postJson($this->url($c, '/' . $id . '/principal'))->assertOk();
        $c->refresh();
        $this->assertSame('rosa@lacteos.mx', $c->email);
        $this->assertSame((int) $id, (int) $c->primaryContact->id);
        $this->assertSame(1, CustomerContact::where('customer_id', $c->id)->where('is_primary', true)->count());
    }

    public function test_contacto_de_otro_cliente_da_404_y_sin_permiso_403(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $this->actingAs($admin)->putJson($this->url($a, '/' . $b->primaryContact->id), ['name' => 'X'])->assertNotFound();

        $viewer = $this->userWith([['clients', 'view'], ['clients-v2', 'view']]);
        $this->assertContains($this->actingAs($viewer)->postJson($this->url($a), ['name' => 'X'])->status(), [302, 403]);
        $this->assertSame(1, CustomerContact::where('customer_id', $a->id)->count());
    }

    public function test_en_editar_la_tabla_permite_agregar(): void
    {
        $c = $this->makeCustomer();
        $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.show', ['customer' => $c->id, 'modo' => 'editar', 'tab' => 'contactos']))
            ->assertOk()->assertSee('+ Agregar contacto')->assertSee('#contacto-' . $c->primaryContact->id, false);
        $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.show', $c->id))
            ->assertOk()->assertDontSee('+ Agregar contacto');
    }
}
