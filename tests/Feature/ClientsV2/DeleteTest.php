<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Clientes v2 — Diálogo Eliminar: dónde se usa, Inactivo + Deshacer, eliminar con RFC, lote y permisos. */
class DeleteTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    public function test_dependencias_con_bloqueos_y_avisos(): void
    {
        $this->enableClientsV2();
        $c = $this->makeCustomer();
        $this->makeReceivable($c);
        $c->customer_addresses()->create(['label' => 'fiscal', 'address_line1' => 'X', 'city' => 'León', 'state' => 'Gto.', 'country' => 'México', 'is_default' => true]);
        $free = $this->makeCustomer(['company' => 'Libre SA', 'rfc' => null, 'email' => null, 'phone' => '']);

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.clients-v2.delete.dependencies'), ['ids' => [$c->id, $free->id]])->assertOk();

        $it = $res->json('items.0');
        $this->assertSame('Lácteos del Bajío', $it['label']);
        $this->assertSame('LBA110823QX1', $it['confirm']);
        $this->assertSame(['Activo', 'ok'], $it['status']);
        $this->assertFalse($it['can_delete']);
        $this->assertSame('receivables', $it['blockers'][0]['key']);
        $this->assertStringEndsWith('/clientes-v2/' . $c->id . '?tab=cobranza', $it['blockers'][0]['url']);
        $addr = collect($it['warnings'])->firstWhere('key', 'addresses');
        $this->assertSame('No impide; se borra junto con el cliente.', $addr['effect_text']);
        $this->assertStringEndsWith('?tab=direcciones', $addr['url']);

        $free = $res->json('items.1');
        $this->assertTrue($free['can_delete']);
        $this->assertSame('Libre SA', $free['confirm']);
    }

    public function test_inactivar_y_deshacer(): void
    {
        $this->enableClientsV2();
        $a = $this->makeCustomer(['status' => 'active']);
        $b = $this->makeCustomer(['status' => 'suspended', 'rfc' => 'HSA0904152K7']);
        $admin = $this->makeAdmin();

        $res = $this->actingAs($admin)->postJson(route('admin.clients-v2.delete.inactivate'), ['ids' => [$a->id, $b->id]])->assertOk();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $res->json('inactivated'));
        $this->assertSame(['inactive', 'inactive'], [$a->fresh()->status, $b->fresh()->status]);
        $statuses = $res->json('undo.statuses');
        $this->assertSame('suspended', $statuses[$b->id]);

        $items = array_map(fn ($id) => ['id' => $id, 'status' => $statuses[$id]], $res->json('undo.ids'));
        $this->actingAs($admin)->postJson(route('admin.clients-v2.delete.reactivate'), ['items' => $items])->assertOk();
        $this->assertSame(['active', 'suspended'], [$a->fresh()->status, $b->fresh()->status]);
    }

    public function test_eliminar_uno_pide_el_rfc_exacto(): void
    {
        $this->enableClientsV2();
        $c = $this->makeCustomer();
        $c->customer_addresses()->create(['label' => 'fiscal', 'address_line1' => 'X', 'city' => 'León', 'state' => 'Gto.', 'country' => 'México', 'is_default' => true]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->deleteJson(route('admin.clients-v2.delete.destroy'), ['ids' => [$c->id], 'confirm' => 'LBA110823'])
            ->assertStatus(422)->assertJsonValidationErrors('confirm');
        $this->actingAs($admin)->deleteJson(route('admin.clients-v2.delete.destroy'), ['ids' => [$c->id]])->assertStatus(422);
        $this->assertNotNull(Customer::find($c->id));

        $this->actingAs($admin)->deleteJson(route('admin.clients-v2.delete.destroy'), ['ids' => [$c->id], 'confirm' => ' LBA110823QX1 '])
            ->assertOk()->assertJson(['deleted' => [$c->id]]);
        $this->assertNull(Customer::find($c->id));
        $this->assertDatabaseMissing('customer_addresses', ['customer_id' => $c->id]);
    }

    public function test_bloqueos_impiden_eliminar_en_el_servidor(): void
    {
        $this->enableClientsV2();
        $c = $this->makeCustomer();
        $this->makePayment($c);

        $res = $this->actingAs($this->makeAdmin())->deleteJson(route('admin.clients-v2.delete.destroy'), ['ids' => [$c->id], 'confirm' => 'LBA110823QX1'])
            ->assertStatus(422);
        $this->assertSame($c->id, $res->json('blocked.0.id'));
        $this->assertStringContainsString('No se puede eliminar definitivamente', $res->json('message'));
        $this->assertNotNull(Customer::find($c->id));
    }

    public function test_lote_sin_confirmacion_y_con_un_bloqueado_no_borra_nada(): void
    {
        $this->enableClientsV2();
        $a = $this->makeCustomer(['company' => 'A']);
        $b = $this->makeCustomer(['company' => 'B', 'rfc' => 'HSA0904152K7']);
        $blocked = $this->makeCustomer(['company' => 'C', 'rfc' => 'CCC010101AA1']);
        $this->makeReceivable($blocked);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->deleteJson(route('admin.clients-v2.delete.destroy'), ['ids' => [$a->id, $blocked->id]])->assertStatus(422);
        $this->assertNotNull(Customer::find($a->id));

        $this->actingAs($admin)->deleteJson(route('admin.clients-v2.delete.destroy'), ['ids' => [$a->id, $b->id]])
            ->assertOk()->assertJsonCount(2, 'deleted');
        $this->assertSame(1, Customer::count());
    }

    public function test_permisos(): void
    {
        $this->enableClientsV2();
        $c = $this->makeCustomer();

        $view = $this->userWith([['clients', 'view'], ['clients-v2', 'view']]);
        $this->actingAs($view)->postJson(route('admin.clients-v2.delete.dependencies'), ['ids' => [$c->id]])->assertOk();
        $this->actingAs($view)->postJson(route('admin.clients-v2.delete.inactivate'), ['ids' => [$c->id]])->assertForbidden();
        $this->actingAs($view)->deleteJson(route('admin.clients-v2.delete.destroy'), ['ids' => [$c->id], 'confirm' => 'LBA110823QX1'])->assertForbidden();

        $editor = $this->userWith([['clients', 'view'], ['clients', 'edit'], ['clients-v2', 'view']], 'Editor');
        $this->actingAs($editor)->postJson(route('admin.clients-v2.delete.inactivate'), ['ids' => [$c->id]])->assertOk();
        $this->actingAs($editor)->deleteJson(route('admin.clients-v2.delete.destroy'), ['ids' => [$c->id], 'confirm' => 'LBA110823QX1'])->assertForbidden();
        $this->assertNotNull(Customer::find($c->id));
    }
}
