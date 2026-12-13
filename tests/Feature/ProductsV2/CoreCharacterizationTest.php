<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\Products;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/**
 * Pruebas de caracterización del alta, edición, borrado y edición en lote del panel clásico,
 * escritas ANTES de adaptar esos métodos para la vista SAP. Fijan lo que la pantalla clásica y la
 * app móvil (que llama a los mismos métodos) esperan: redirecciones, nombres de campo y efectos.
 */
class CoreCharacterizationTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private function admin(): User
    {
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function brand(): Brand
    {
        return Brand::create(['name' => 'Marca ' . uniqid(), 'slug' => 'marca-' . uniqid(), 'is_active' => true]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Bomba centrífuga 3 HP',
            'sku' => 'ALMC-' . random_int(1000, 9999),
            'category_id' => $this->makeCategory()->id,
            'brand_id' => $this->brand()->id,
            'price' => '18450.00',
            'cost' => '12000',
            'stock' => '14',
            'currency' => 'MXN',
            'stock_unit' => 'pieza',
            'availability' => 'available',
            'tags' => json_encode(['bomba', 'agua']),
            'spec_key' => ['Potencia', 'Alimentación'],
            'spec_value' => ['3 HP', '220 V'],
            'is_active' => '1',
            'publish_on_website' => '1',
        ], $overrides);
    }

    public function test_store_crea_el_producto_y_redirige_al_listado(): void
    {
        $data = $this->payload();
        $res = $this->actingAs($this->admin())->post(route('admin.products.store'), $data);

        $res->assertRedirect(route('admin.products.index'));
        $res->assertSessionHas('success');
        $p = Products::where('sku', $data['sku'])->firstOrFail();
        $this->assertSame('Bomba centrífuga 3 HP', $p->name);
        $this->assertSame('bomba-centrifuga-3-hp', $p->slug);
        $this->assertEquals(18450.00, (float) $p->price);
        $this->assertSame(14, (int) $p->stock);
        $this->assertSame(['bomba', 'agua'], $p->tags);
        $this->assertSame('available', $p->availability);
        $specs = json_decode($p->specifications, true);
        $this->assertSame('Potencia', $specs[0]['key']);
        $this->assertTrue((bool) $p->is_active);
    }

    public function test_store_sin_campos_obligatorios_regresa_con_errores(): void
    {
        $res = $this->actingAs($this->admin())->from(route('admin.products.create'))
            ->post(route('admin.products.store'), ['name' => '']);

        $res->assertRedirect(route('admin.products.create'));
        $res->assertSessionHasErrors(['name', 'sku', 'category_id', 'brand_id', 'price']);
    }

    public function test_store_json_sin_campos_obligatorios_da_422(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('admin.products.store'), ['name' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'sku', 'category_id', 'brand_id', 'price']);
    }

    public function test_update_cambia_campos_y_redirige_al_listado(): void
    {
        $admin = $this->admin();
        $p = $this->makeProduct(['brand_id' => $this->brand()->id]);
        $data = $this->payload(['sku' => $p->sku, 'name' => 'Nombre nuevo', 'price' => '999.50', 'category_id' => $p->category_id]);

        $res = $this->actingAs($admin)->put(route('admin.products.update', $p->id), $data);

        $res->assertRedirect(route('admin.products.index'));
        $p->refresh();
        $this->assertSame('Nombre nuevo', $p->name);
        $this->assertEquals(999.50, (float) $p->price);
    }

    public function test_update_sin_specs_las_limpia(): void
    {
        $p = $this->makeProduct(['brand_id' => $this->brand()->id, 'specifications' => json_encode([['key' => 'A', 'value' => 'B']])]);
        $data = $this->payload(['sku' => $p->sku, 'category_id' => $p->category_id]);
        unset($data['spec_key'], $data['spec_value']);

        $this->actingAs($this->admin())->put(route('admin.products.update', $p->id), $data)->assertRedirect();
        $this->assertNull($p->fresh()->specifications);
    }

    public function test_update_deja_bitacora_con_antes_y_despues(): void
    {
        $p = $this->makeProduct(['brand_id' => $this->brand()->id, 'price' => 100]);
        $data = $this->payload(['sku' => $p->sku, 'category_id' => $p->category_id, 'price' => '150']);

        $this->actingAs($this->admin())->put(route('admin.products.update', $p->id), $data)->assertRedirect();

        $log = \App\Models\SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)
            ->where('action', 'updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertEquals(150, (float) $log->new_value['price']);
        $this->assertEquals(100, (float) $log->old_value['price']);
    }

    public function test_destroy_borra_un_producto_sin_dependencias(): void
    {
        $p = $this->makeProduct();

        $this->actingAs($this->admin())->deleteJson(route('admin.products.destroy', $p->id))->assertOk()->assertJsonPath('success', true);
        $this->assertNull(Products::find($p->id));
    }

    public function test_bulk_edit_save_guarda_por_celda_y_reporta_resultado(): void
    {
        $p = $this->makeProduct(['price' => 100]);

        $res = $this->actingAs($this->admin())->postJson(route('admin.products.bulk.save'), ['changes' => [
            ['id' => $p->id, 'field' => 'price', 'value' => '250.5'],
            ['id' => $p->id, 'field' => 'currency', 'value' => 'EUR'],
        ]]);

        $res->assertOk()->assertJsonPath('success', true);
        $results = collect($res->json('results'));
        $this->assertTrue($results->firstWhere('field', 'price')['ok']);
        $this->assertFalse($results->firstWhere('field', 'currency')['ok']);
        $this->assertEquals(250.5, (float) $p->fresh()->price);
        $this->assertSame('MXN', $p->fresh()->currency ?? 'MXN');
    }
}
