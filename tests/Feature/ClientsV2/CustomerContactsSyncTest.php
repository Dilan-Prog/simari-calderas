<?php

namespace Tests\Feature\ClientsV2;

use App\Models\CustomerContact;
use App\Models\Quote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** D1/D2: contactos múltiples; el principal es espejo de la persona del cliente. */
class CustomerContactsSyncTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    public function test_al_crear_un_cliente_nace_su_contacto_principal(): void
    {
        $c = $this->makeCustomer(['email' => 'gaby@lacteos.mx', 'phone' => '4771112233']);

        $p = $c->primaryContact;
        $this->assertNotNull($p);
        $this->assertSame('Gabriela Ortiz Ramírez', $p->name);
        $this->assertSame('gaby@lacteos.mx', $p->email);
        $this->assertSame('4771112233', $p->phone);
        $this->assertSame(1, $c->contacts()->count());
    }

    public function test_editar_al_cliente_actualiza_el_principal_y_no_toca_los_demas(): void
    {
        $c = $this->makeCustomer();
        $otro = CustomerContact::create(['customer_id' => $c->id, 'name' => 'Compras', 'position' => 'Compras', 'is_primary' => false]);

        $c->update(['first_name' => 'Ana', 'last_name' => 'Pérez', 'phone' => '4440001111']);

        $this->assertSame('Ana Pérez', $c->primaryContact()->first()->name);
        $this->assertSame('4440001111', $c->primaryContact()->first()->phone);
        $this->assertSame('Compras', $otro->fresh()->name);
        $this->assertSame(1, $c->contacts()->where('is_primary', true)->count());
    }

    public function test_cotizaciones_y_negocios_tienen_contact_id_que_se_anula_al_borrar_el_contacto(): void
    {
        $this->assertTrue(Schema::hasColumn('quotes', 'contact_id'));
        $this->assertTrue(Schema::hasColumn('deals', 'contact_id'));

        $c = $this->makeCustomer();
        $ct = CustomerContact::create(['customer_id' => $c->id, 'name' => 'Jefe de mantenimiento', 'is_primary' => false]);
        $q = new Quote();
        $q->forceFill(['quote_number' => 'COT-T-1', 'created_by_user_id' => $this->makeAdmin()->id, 'customer_id' => $c->id, 'contact_id' => $ct->id, 'guest_name' => 'X', 'status' => 'draft'])->save();

        $this->assertSame(1, $ct->quotes()->count());
        $ct->delete();
        $this->assertNull($q->fresh()->contact_id);
    }

    public function test_borrar_el_cliente_borra_sus_contactos(): void
    {
        $c = $this->makeCustomer();
        $id = $c->id;
        $c->delete();
        $this->assertSame(0, CustomerContact::where('customer_id', $id)->count());
    }
}
