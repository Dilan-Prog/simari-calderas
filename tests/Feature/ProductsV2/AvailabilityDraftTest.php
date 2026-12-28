<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Disponibilidad «Borrador» (draft), como el diseño: en captura, no se muestra ni se vende. */
class AvailabilityDraftTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    public function test_borrador_siempre_queda_inactivo_y_no_se_vende(): void
    {
        $p = $this->makeProduct(['sku' => 'DR-1', 'stock' => 5, 'is_active' => true]);
        $p->availability = 'draft';
        $p->is_active = true;
        $p->save();

        $p->refresh();
        $this->assertFalse((bool) $p->is_active);
        $this->assertFalse($p->is_purchasable);
        $this->assertSame('Borrador', $p->availability_label);
        $this->assertSame('out_of_stock', $p->google_merchant_availability);
    }

    public function test_salir_de_borrador_no_activa_solo(): void
    {
        $p = $this->makeProduct(['sku' => 'DR-2', 'stock' => 5]);
        $p->availability = 'draft';
        $p->save();
        $p->availability = 'available';
        $p->save();

        $this->assertFalse((bool) $p->fresh()->is_active);
        $this->assertSame('available', $p->fresh()->availability);
    }

    public function test_la_lista_avisa_en_vez_de_activar_un_borrador(): void
    {
        $draft = $this->makeProduct(['sku' => 'DR-3']);
        $draft->availability = 'draft';
        $draft->save();
        $ready = $this->makeProduct(['sku' => 'DR-4', 'is_active' => false]);
        $ready->availability = 'available';
        $ready->save();

        $res = $this->actingAs($this->admin())->postJson(route('admin.products.bulk.save'), ['changes' => [
            ['id' => $draft->id, 'field' => 'is_active', 'value' => 1],
            ['id' => $ready->id, 'field' => 'is_active', 'value' => 1],
        ]])->assertOk();

        $res->assertJsonPath('results.0.ok', false)->assertJsonPath('results.1.ok', true);
        $this->assertStringContainsString('Borrador', $res->json('results.0.error'));
        $this->assertFalse((bool) $draft->fresh()->is_active);
        $this->assertTrue((bool) $ready->fresh()->is_active);
    }

    public function test_la_lista_activa_si_en_el_mismo_guardado_sale_de_borrador(): void
    {
        $p = $this->makeProduct(['sku' => 'DR-5']);
        $p->availability = 'draft';
        $p->save();

        $this->actingAs($this->admin())->postJson(route('admin.products.bulk.save'), ['changes' => [
            ['id' => $p->id, 'field' => 'is_active', 'value' => 1],
            ['id' => $p->id, 'field' => 'availability', 'value' => 'on_order'],
        ]])->assertOk()->assertJsonPath('results.0.ok', true);

        $this->assertTrue((bool) $p->fresh()->is_active);
        $this->assertSame('on_order', $p->fresh()->availability);
    }

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }
}
