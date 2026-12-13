<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos v2 (vista SAP): apoyo del diálogo «Editar en lote» e «Historial de cambios». */
class BulkAndHistoryTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private function admin(string $first = 'Ana', string $last = 'Ruiz'): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => $first, 'last_name' => $last, 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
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

    private function enableSap(): void
    {
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        $this->resetSettingCache();
    }

    private function log(Products $p, array $old, array $new, ?User $user, array $extra = []): SystemLog
    {
        $row = array_merge([
            'entity_type' => 'product', 'entity_id' => $p->id, 'action' => 'updated',
            'description' => 'Producto actualizado', 'old_value' => $old, 'new_value' => $new,
            'performed_by_user_id' => $user?->id, 'performed_at' => now(), 'ip_address' => '10.0.0.7',
        ], $extra);
        if (!Schema::hasColumn('system_logs', 'source')) {
            unset($row['source']);
        }
        if (!Schema::hasColumn('system_logs', 'batch_id')) {
            unset($row['batch_id']);
        }

        return SystemLog::forceCreate($row);
    }

    // ---------------- Editar en lote ----------------

    public function test_valores_del_lote_devuelven_producto_y_faltantes(): void
    {
        $this->enableSap();
        $brand = Brand::create(['name' => 'Siemens', 'slug' => 'siemens', 'is_active' => true]);
        $p = $this->makeProduct(['brand_id' => $brand->id, 'cost' => 60, 'tags' => ['vapor', 'industrial']]);

        $res = $this->actingAs($this->admin())->getJson(route('admin.products-v2.bulk-values', ['ids' => [$p->id, 999999]]));

        $res->assertOk()
            ->assertJsonPath('products.0.id', $p->id)
            ->assertJsonPath('products.0.sku', $p->sku)
            ->assertJsonPath('products.0.brand_label', 'Siemens')
            ->assertJsonPath('missing', [999999]);
        $this->assertEquals(16, $res->json('iva_rate'));
        $this->assertSame(['vapor', 'industrial'], $res->json('products.0.tags'));
    }

    public function test_valores_del_lote_requieren_la_vista_sap(): void
    {
        $p = $this->makeProduct();
        $this->actingAs($this->admin())
            ->get(route('admin.products-v2.bulk-values', ['ids' => [$p->id]]))
            ->assertNotFound();
    }

    public function test_categorias_adicionales_reemplazar_omite_la_principal(): void
    {
        $this->enableSap();
        $main = $this->makeCategory();
        $a = $this->makeCategory();
        $b = $this->makeCategory();
        $c = $this->makeCategory();
        $p = $this->makeProduct(['category_id' => $main->id]);
        $p->syncAdditionalCategories([$a->id]);

        $res = $this->actingAs($this->admin())->postJson(route('admin.products-v2.bulk-categories'), [
            'ids' => [$p->id], 'category_ids' => [$b->id, $c->id, $main->id], 'mode' => 'replace',
        ]);

        $res->assertOk()->assertJsonPath('changed', 1);
        $ids = DB::table('product_category_map')->where('product_id', $p->id)->pluck('category_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $this->assertSame(collect([$b->id, $c->id])->sort()->values()->all(), $ids);
    }

    public function test_categorias_adicionales_agregar_sin_categorias_es_422(): void
    {
        $this->enableSap();
        $p = $this->makeProduct();
        SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)->delete();
        $this->actingAs($this->admin())->postJson(route('admin.products-v2.bulk-categories'), [
            'ids' => [$p->id], 'category_ids' => [], 'mode' => 'add',
        ])->assertStatus(422);
    }

    // ---------------- Historial ----------------

    public function test_historial_traduce_campos_y_valores(): void
    {
        $this->enableSap();
        $admin = $this->admin('Laura', 'Méndez');
        $brandA = Brand::create(['name' => 'Spirax', 'slug' => 'spirax', 'is_active' => true]);
        $brandB = Brand::create(['name' => 'Armstrong', 'slug' => 'armstrong', 'is_active' => true]);
        $p = $this->makeProduct();
        SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)->delete();
        $this->log($p, ['price' => 1000, 'brand_id' => $brandA->id, 'is_featured' => false],
            ['price' => 1250, 'brand_id' => $brandB->id, 'is_featured' => true], $admin, ['source' => 'ficha', 'batch_id' => 'b-1']);

        $res = $this->actingAs($admin)->getJson(route('admin.products-v2.history.data', $p->id));

        $res->assertOk()->assertJsonPath('summary.total', 3)->assertJsonPath('summary.last_by', 'Laura Méndez');
        $entries = collect($res->json('entries'))->keyBy('field');
        $this->assertSame('Precio de venta', $entries['price']['label']);
        $this->assertSame('precio', $entries['price']['tab']);
        $this->assertSame('$1,000.00', $entries['price']['old_display']);
        $this->assertSame('$1,250.00', $entries['price']['new_display']);
        $this->assertEquals(250, $entries['price']['delta']['diff']);
        $this->assertSame('Spirax', $entries['brand_id']['old_display']);
        $this->assertSame('Armstrong', $entries['brand_id']['new_display']);
        $this->assertSame('Sí', $entries['is_featured']['new_display']);
        $this->assertSame('organizacion', $entries['is_featured']['tab']);
        $this->assertFalse($entries['price']['restorable']);
        if (Schema::hasColumn('system_logs', 'source')) {
            $this->assertSame('Ficha', $entries['price']['source_label']);
            $this->assertSame('b-1', $entries['price']['group']);
        }
        // Admin ve la IP.
        $this->assertSame('10.0.0.7', $entries['price']['ip']);
    }

    public function test_historial_filtra_por_pestana_y_busqueda(): void
    {
        $this->enableSap();
        $admin = $this->admin();
        $p = $this->makeProduct();
        SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)->delete();
        $this->log($p, ['price' => 10], ['price' => 20], $admin);
        $this->log($p, ['name' => 'Viejo'], ['name' => 'Nuevo nombre'], $admin);

        $byTab = $this->actingAs($admin)->getJson(route('admin.products-v2.history.data', ['id' => $p->id, 'tab' => 'precio']));
        $byTab->assertOk();
        $this->assertCount(1, $byTab->json('entries'));
        $this->assertSame('price', $byTab->json('entries.0.field'));
        $tabs = collect($byTab->json('tabs'))->keyBy('key');
        $this->assertSame(1, $tabs['informacion']['count']);

        $byQ = $this->actingAs($admin)->getJson(route('admin.products-v2.history.data', ['id' => $p->id, 'q' => 'nuevo']));
        $this->assertCount(1, $byQ->json('entries'));
        $this->assertSame('name', $byQ->json('entries.0.field'));
    }

    public function test_historial_sin_origen_muestra_sin_registrar_y_creacion(): void
    {
        $this->enableSap();
        $admin = $this->admin();
        $p = $this->makeProduct();
        SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)->delete();
        $this->log($p, [], ['name' => $p->name], $admin, ['action' => 'created', 'description' => 'Producto creado']);

        $res = $this->actingAs($admin)->getJson(route('admin.products-v2.history.data', $p->id));
        $res->assertOk();
        $this->assertSame('__created', $res->json('entries.0.field'));
        $this->assertSame('Sin registrar', $res->json('entries.0.source_label'));
    }

    public function test_historial_csv_y_pagina(): void
    {
        $this->enableSap();
        $admin = $this->admin();
        $p = $this->makeProduct();
        SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)->delete();
        $this->log($p, ['price' => 10], ['price' => 20], $admin);

        $csv = $this->actingAs($admin)->get(route('admin.products-v2.history.csv', $p->id));
        $csv->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString('Precio de venta', $body);
        $this->assertStringContainsString('$20.00', $body);

        if (view()->exists('components.sap.page')) {
            $this->actingAs($admin)->get(route('admin.products-v2.history', $p->id))
                ->assertOk()
                ->assertSee('Historial de cambios')
                ->assertSee('data-sap-history-page="' . $p->id . '"', false);
        }
    }

    public function test_historial_producto_inexistente_es_404(): void
    {
        $this->enableSap();
        $this->actingAs($this->admin())->getJson(route('admin.products-v2.history.data', 987654))->assertNotFound();
    }
}
