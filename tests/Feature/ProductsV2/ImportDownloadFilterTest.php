<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\Permission;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/**
 * Importar › «Descargar productos con filtro» (18 dic 2026): filtro «vacío o en 0» del exportador
 * y la importación de Proveedor principal, SKU de proveedor, Garantía y Meta título / descripción.
 */
class ImportDownloadFilterTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        $this->resetSettingCache();
        Storage::fake('local');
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

    private function staff(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Capturista'], ['name_role_es' => 'Capturista']);
        foreach ([['products', 'view'], ['products', 'create'], ['products', 'edit'], ['products-v2', 'view']] as [$m, $a]) {
            $perm = Permission::firstOrCreate(['code' => "$m.$a"], ['name' => "$m $a", 'module' => $m, 'action' => $a]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => 'X', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);
    }

    private function supplier(string $name): int
    {
        $cols = ['company_name' => $name, 'created_at' => now(), 'updated_at' => now()];
        foreach (['code' => 'PRV-' . substr(md5($name), 0, 5), 'is_active' => 1, 'status' => 'active'] as $c => $v) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('suppliers', $c)) {
                $cols[$c] = $v;
            }
        }

        return (int) DB::table('suppliers')->insertGetId($cols);
    }

    private function csv(array $head, array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
        $fh = fopen($path, 'w');
        fputcsv($fh, $head);
        foreach ($rows as $r) {
            fputcsv($fh, $r);
        }
        fclose($fh);

        return new UploadedFile($path, 'productos.csv', 'text/csv', null, true);
    }

    public function test_filtro_vacio_o_en_cero_en_el_conteo_de_exportar(): void
    {
        $user = $this->staff();
        $a = $this->makeProduct(['sku' => 'F-1', 'price' => 0, 'seo_title' => 'T']);
        $b = $this->makeProduct(['sku' => 'F-2', 'price' => 100, 'seo_title' => null]);
        $sup = $this->supplier('Prov Uno');
        DB::table('suppliers_products')->insert(['supplier_id' => $sup, 'product_id' => $b->id, 'is_primary' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $count = fn ($q) => $this->actingAs($user)->getJson(route('admin.products-v2.export.columns', ['filters' => $q]))->assertOk()->json('counts.filtered');
        $this->assertSame(1, $count('vacios=price'));
        $this->assertSame(1, $count('vacios=seo_title'));
        $this->assertSame(1, $count('vacios=supplier'));
        $this->assertSame(2, $count('vacios=price,seo_title'));
        $this->assertSame(2, $count('vacios=supplier_sku'));
        $this->assertSame(1, $count('cf[price]=0'));
    }

    public function test_columnas_reimportables_traen_campos_simples_y_obligatorios(): void
    {
        $user = $this->staff();
        $cols = collect($this->actingAs($user)->getJson(route('admin.products-v2.export.columns'))->assertOk()->json('columns'))->keyBy('id');
        foreach (['proveedor', 'sku_proveedor', 'garantia', 'slug', 'peso', 'acepta_msi', 'etiquetas', 'palabras_clave', 'og_titulo', 'url_canonica', 'tiempo_entrega'] as $id) {
            $this->assertTrue($cols[$id]['resubible'] ?? false, $id . ' debe ser re-subible');
        }
        $this->assertSame(['nombre', 'sku', 'categoria_principal', 'marca', 'precio'], \App\Services\Products\ProductExportColumns::REQUIRED_CREATE);
    }

    public function test_importa_proveedor_sku_de_proveedor_garantia_y_meta(): void
    {
        $user = $this->staff();
        $p = $this->makeProduct(['sku' => 'IMP-1']);
        $old = $this->supplier('Viejo SA');
        $new = $this->supplier('Nuevo SA');
        DB::table('suppliers_products')->insert(['supplier_id' => $old, 'product_id' => $p->id, 'is_primary' => 1, 'sku' => 'V-1', 'created_at' => now(), 'updated_at' => now()]);

        $file = $this->csv(
            ['SKU interno', 'Proveedor principal', 'SKU de proveedor', 'Garantía', 'Meta Título', 'Meta Descripción', 'Peso (kg)', 'Acepta MSI', 'Etiquetas', 'Slug', 'OG Título'],
            [['IMP-1', 'nuevo sa', 'N-77', '1 año', 'Título SEO', 'Descripción SEO', '12.5', 'Si', 'calderas, gas; industrial', 'Caldera Nueva 1', 'OG T'],
             ['IMP-1X', 'No existe SA', '', '', '', '', '', '', '', '', '']]
        );
        $up = $this->actingAs($user)->post(route('admin.products-v2.import.upload'), ['mode' => 'update', 'file' => $file], ['Accept' => 'application/json'])->assertOk();
        $uuid = $up->json('uuid');
        $mapping = collect($up->json('columns'))->mapWithKeys(fn ($c) => [$c['index'] => $c['field'] ?? ''])->all();
        $this->assertEqualsCanonicalizing(['sku', 'proveedor', 'sku_proveedor', 'garantia', 'meta_titulo', 'meta_descripcion', 'peso', 'acepta_msi', 'etiquetas', 'slug', 'og_titulo'], array_values(array_filter($mapping)));
        $this->postJson(route('admin.products-v2.import.validate', $uuid), ['mapping' => $mapping])->assertOk();
        $this->postJson(route('admin.products-v2.import.run', $uuid), ['offset' => 0])->assertOk();

        $p->refresh();
        $this->assertSame('1 año', $p->warranty_text);
        $this->assertSame('Título SEO', $p->seo_title);
        $this->assertSame('Descripción SEO', $p->seo_description);
        $this->assertEquals(12.5, (float) $p->weight);
        $this->assertTrue((bool) $p->accepts_msi);
        $this->assertSame(['calderas', 'gas', 'industrial'], $p->tags);
        $this->assertSame('caldera-nueva-1', $p->slug);
        $this->assertSame('OG T', $p->og_title);
        $rows = DB::table('suppliers_products')->where('product_id', $p->id)->get()->keyBy('supplier_id');
        $this->assertSame(1, (int) $rows[$new]->is_primary);
        $this->assertSame('N-77', $rows[$new]->sku);
        $this->assertSame(0, (int) $rows[$old]->is_primary, 'El proveedor anterior deja de ser el principal');
    }
}
