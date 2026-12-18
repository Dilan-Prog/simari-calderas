<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\MaterialType;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\ActivityContext;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Núcleo de la vista SAP de Productos: tipo de material, JSON, 409, bitácora con origen y lote. */
class CoreTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private function admin(): User
    {
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Válvula de bola 1/2"',
            'sku' => 'VAL-' . random_int(1000, 9999),
            'category_id' => $this->makeCategory()->id,
            'brand_id' => Brand::create(['name' => 'B' . uniqid(), 'slug' => 'b-' . uniqid(), 'is_active' => true])->id,
            'price' => '350',
            'stock' => '0',
        ], $overrides);
    }

    private function type(string $code): MaterialType
    {
        return MaterialType::where('code', $code)->firstOrFail();
    }

    public function test_migracion_siembra_los_siete_tipos_estandar(): void
    {
        $this->assertSame(['DIEN', 'ERSA', 'FERT', 'HIBE', 'QUIM', 'RENT', 'ROH'],
            MaterialType::orderBy('code')->pluck('code')->all());
        $this->assertTrue($this->type('FERT')->is_standard);
        $this->assertFalse($this->type('DIEN')->tracksStock());
    }

    public function test_alta_sin_tipo_queda_como_producto_terminado(): void
    {
        $data = $this->payload();
        $this->actingAs($this->admin())->post(route('admin.products.store'), $data)->assertRedirect();

        $this->assertSame($this->type('FERT')->id, Products::where('sku', $data['sku'])->value('material_type_id'));
    }

    public function test_alta_json_con_tipo_y_proveedor_responde_ok(): void
    {
        $supplier = Supplier::create(['company_name' => 'Proveedor SA', 'contact_name' => 'X', 'phone' => '1', 'email' => 'p@example.com']);
        $data = $this->payload(['material_type_id' => $this->type('ERSA')->id, 'primary_supplier_id' => $supplier->id,
            'primary_supplier_sku' => 'PRV-1', 'weight' => '2.5']);

        $res = $this->actingAs($this->admin())->postJson(route('admin.products.store'), $data);

        $res->assertOk()->assertJsonPath('ok', true)->assertJsonPath('sku', $data['sku']);
        $p = Products::findOrFail($res->json('id'));
        $this->assertSame($this->type('ERSA')->id, $p->material_type_id);
        $this->assertEquals(2.5, (float) $p->weight);
        $this->assertNotNull($res->json('redirect'));
        $row = SupplierProduct::where('product_id', $p->id)->first();
        $this->assertTrue((bool) $row->is_primary);
        $this->assertSame('PRV-1', $row->sku);
    }

    public function test_alta_con_tipo_inactivo_se_rechaza(): void
    {
        $type = $this->type('HIBE');
        $type->update(['is_active' => false]);

        $this->actingAs($this->admin())->postJson(route('admin.products.store'), $this->payload(['material_type_id' => $type->id]))
            ->assertStatus(422)->assertJsonValidationErrors(['material_type_id']);
    }

    public function test_edicion_sin_campo_de_tipo_conserva_el_tipo(): void
    {
        $p = $this->makeProduct(['brand_id' => Brand::create(['name' => 'B', 'slug' => 'b-' . uniqid()])->id,
            'material_type_id' => $this->type('QUIM')->id]);
        $data = $this->payload(['sku' => $p->sku, 'category_id' => $p->category_id, 'brand_id' => $p->brand_id]);

        $this->actingAs($this->admin())->put(route('admin.products.update', $p->id), $data)->assertRedirect();
        $this->assertSame($this->type('QUIM')->id, $p->fresh()->material_type_id);
    }

    public function test_edicion_con_version_vieja_da_409(): void
    {
        $admin = $this->admin();
        $p = $this->makeProduct(['brand_id' => Brand::create(['name' => 'B', 'slug' => 'b-' . uniqid()])->id]);
        $opened = $p->updated_at->copy()->subMinutes(5)->toIso8601String();
        $data = $this->payload(['sku' => $p->sku, 'category_id' => $p->category_id, 'brand_id' => $p->brand_id,
            'name' => 'Cambio que no debe entrar', 'expected_updated_at' => $opened]);

        $this->actingAs($admin)->putJson(route('admin.products.update', $p->id), $data)
            ->assertStatus(409)->assertJsonStructure(['message', 'updated_by', 'updated_at']);
        $this->assertNotSame('Cambio que no debe entrar', $p->fresh()->name);

        $data['expected_updated_at'] = $p->fresh()->updated_at->toIso8601String();
        $this->actingAs($admin)->putJson(route('admin.products.update', $p->id), $data)->assertOk()->assertJsonPath('ok', true);
    }

    public function test_bitacora_guarda_origen_y_categorias_adicionales(): void
    {
        $p = $this->makeProduct(['brand_id' => Brand::create(['name' => 'B', 'slug' => 'b-' . uniqid()])->id]);
        $extra = $this->makeCategory();
        $data = $this->payload(['sku' => $p->sku, 'category_id' => $p->category_id, 'brand_id' => $p->brand_id,
            'additional_categories_present' => '1', 'additional_category_ids' => [$extra->id]]);

        $this->actingAs($this->admin())->put(route('admin.products.update', $p->id), $data)->assertRedirect();

        $log = SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)
            ->whereJsonContainsKey('new_value->additional_categories')->first();
        $this->assertNotNull($log);
        $this->assertSame([$extra->id], $log->new_value['additional_categories']);
        $this->assertSame('ficha', $log->source);
        $this->assertNotNull($log->batch_id);
        $this->assertSame('ficha', SystemLog::where('entity_id', $p->id)->where('action', 'updated')
            ->whereJsonContainsKey('new_value->name')->value('source'));
    }

    public function test_lote_asigna_tipo_de_material_con_un_solo_batch(): void
    {
        $a = $this->makeProduct();
        $b = $this->makeProduct();
        $quim = $this->type('QUIM');

        $res = $this->actingAs($this->admin())->postJson(route('admin.products.bulk.save'), ['changes' => [
            ['id' => $a->id, 'field' => 'material_type_id', 'value' => $quim->id],
            ['id' => $b->id, 'field' => 'material_type_id', 'value' => $quim->id],
            ['id' => $b->id, 'field' => 'material_type_id', 'value' => 999999],
        ]]);

        $res->assertOk();
        $batch = $res->json('batch_id');
        $this->assertNotEmpty($batch);
        $this->assertSame($quim->id, $a->fresh()->material_type_id);
        $logs = SystemLog::where('entity_type', 'product')->whereIn('entity_id', [$a->id, $b->id])->where('action', 'updated')->get();
        $this->assertCount(2, $logs);
        $this->assertSame([$batch], $logs->pluck('batch_id')->unique()->values()->all());
        $this->assertSame(['lote'], $logs->pluck('source')->unique()->values()->all());
    }

    public function test_contexto_de_actividad_se_restaura_despues_de_run(): void
    {
        $inner = ActivityContext::run('importacion', fn () => [ActivityContext::source(), ActivityContext::batchId()], 'b-1');
        $this->assertSame(['importacion', 'b-1'], $inner);
        $this->assertNotSame('importacion', ActivityContext::source());
    }

    public function test_sap_ui_requiere_ajuste_y_permiso(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $this->resetSettingCache(); // la caché estática de Setting sobrevive entre pruebas
        $this->assertFalse(SapUi::enabled());

        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        $this->resetSettingCache();
        $this->assertTrue(SapUi::enabled());
    }

    private function resetSettingCache(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
    }
}
