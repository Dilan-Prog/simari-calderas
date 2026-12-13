<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\ImportBatch;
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
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos v2 · fase 6: «Deshacer importación» durante 15 minutos. */
class ImportUndoTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private const HEAD = ['Nombre', 'SKU', 'Categoría Principal', 'Marca', 'Precio', 'Stock'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        $this->resetSettingCache();
        Storage::fake('local');
        $this->makeCategory(['name' => 'Calderas']);
        Brand::create(['name' => 'Simari', 'slug' => 'simari', 'is_active' => true]);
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

    private function user(string $roleName, array $grants = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($grants as [$module, $action]) {
            $perm = Permission::firstOrCreate(['code' => $module . '.' . $action], ['name' => $module . ' ' . $action, 'module' => $module, 'action' => $action]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => 'X', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);
    }

    private function staff(): User
    {
        return $this->user('Capturista', [['products', 'view'], ['products', 'create'], ['products', 'edit'], ['products-v2', 'view']]);
    }

    private function file(array $rows): UploadedFile
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle('Productos')->fromArray(array_merge([self::HEAD], $rows), null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'imp') . '.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'productos.xlsx', null, null, true);
    }

    /** Sube, valida y ejecuta; devuelve la respuesta del último lote. */
    private function import(User $user, array $rows, string $mode = 'upsert')
    {
        $up = $this->actingAs($user)->post(route('admin.products-v2.import.upload'), ['mode' => $mode, 'file' => $this->file($rows)], ['Accept' => 'application/json']);
        $up->assertOk();
        $uuid = $up->json('uuid');
        $mapping = collect($up->json('columns'))->mapWithKeys(fn ($c) => [$c['index'] => $c['field'] ?? ''])->all();
        $this->postJson(route('admin.products-v2.import.validate', $uuid), ['mapping' => $mapping])->assertOk();

        return $this->postJson(route('admin.products-v2.import.run', $uuid), ['offset' => 0])->assertOk();
    }

    public function test_simular_no_crea_lote_y_la_importacion_real_si(): void
    {
        $user = $this->staff();
        $up = $this->actingAs($user)->post(route('admin.products-v2.import.upload'), ['mode' => 'create', 'file' => $this->file([['A', 'U-1', 'Calderas', 'Simari', 10, 1]])], ['Accept' => 'application/json']);
        $uuid = $up->json('uuid');
        $mapping = collect($up->json('columns'))->mapWithKeys(fn ($c) => [$c['index'] => $c['field'] ?? ''])->all();
        $this->postJson(route('admin.products-v2.import.validate', $uuid), ['mapping' => $mapping])->assertOk();
        $this->postJson(route('admin.products-v2.import.run', $uuid), ['simulate' => 1])->assertOk();
        $this->assertSame(0, ImportBatch::count());

        $run = $this->postJson(route('admin.products-v2.import.run', $uuid), ['offset' => 0])->assertOk();
        $this->assertTrue($run->json('done'));
        $this->assertSame($uuid, $run->json('undo.uuid'));
        $batch = ImportBatch::findOrFail($uuid);
        $this->assertSame(1, $batch->rows_created);
        $this->assertSame((int) $user->id, (int) $batch->user_id);
    }

    public function test_deshacer_elimina_creados_y_regresa_actualizados(): void
    {
        $user = $this->staff();
        $old = $this->makeProduct(['sku' => 'EX-1', 'name' => 'Viejo', 'price' => 10, 'stock' => 2]);
        $this->travel(-1)->minutes();
        $old->forceFill(['updated_at' => now()])->save();
        $this->travelBack();

        $run = $this->import($user, [
            ['Nuevo', 'NEW-1', 'Calderas', 'Simari', 500, 3],
            ['', 'EX-1', '', '', 77, ''],
        ]);
        $this->assertNotNull(Products::where('sku', 'NEW-1')->first());
        $this->assertEquals(77, (float) $old->fresh()->price);

        $undo = $this->postJson($run->json('undo.url'))->assertOk();
        $this->assertSame(1, $undo->json('deleted'));
        $this->assertSame(1, $undo->json('restored'));
        $this->assertNull(Products::where('sku', 'NEW-1')->first());
        $this->assertEquals(10, (float) $old->fresh()->price);
        $this->assertSame('Viejo', $old->fresh()->name);
        $this->assertNotNull(ImportBatch::find($run->json('undo.uuid'))->undone_at);

        // Bitácora con origen propio; y no se puede deshacer dos veces.
        $this->assertTrue(DB::table('system_logs')->where('source', 'importacion-deshacer')->exists());
        $this->postJson($run->json('undo.url'))->assertStatus(409);
    }

    public function test_omite_productos_modificados_despues_o_con_dependencias(): void
    {
        $user = $this->staff();
        $this->makeProduct(['sku' => 'EX-2', 'price' => 10]);
        $run = $this->import($user, [
            ['Nuevo 1', 'NEW-A', 'Calderas', 'Simari', 100, 1],
            ['Nuevo 2', 'NEW-B', 'Calderas', 'Simari', 100, 1],
            ['', 'EX-2', '', '', 55, ''],
        ]);

        // NEW-A se editó después; EX-2 también.
        $this->travel(2)->seconds();
        Products::where('sku', 'NEW-A')->first()->forceFill(['price' => 999])->save();
        Products::where('sku', 'EX-2')->first()->forceFill(['name' => 'Editado a mano'])->save();
        $this->travelBack();

        $undo = $this->postJson($run->json('undo.url'))->assertOk();
        $this->assertSame(1, $undo->json('deleted'));
        $this->assertSame(0, $undo->json('restored'));
        $this->assertCount(2, $undo->json('skipped'));
        $this->assertNotNull(Products::where('sku', 'NEW-A')->first());
        $this->assertNull(Products::where('sku', 'NEW-B')->first());
        $this->assertEquals(55, (float) Products::where('sku', 'EX-2')->first()->price);
    }

    public function test_creado_con_existencia_en_almacen_no_se_borra(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('warehouse_product_stock') || !\Illuminate\Support\Facades\Schema::hasTable('warehouses')) {
            $this->markTestSkipped('Sin almacenes.');
        }
        $user = $this->staff();
        $run = $this->import($user, [['Nuevo', 'NEW-W', 'Calderas', 'Simari', 100, 1]]);
        $p = Products::where('sku', 'NEW-W')->first();
        $wh = DB::table('warehouses')->insertGetId(array_filter([
            'name' => 'Principal', 'code' => 'PR', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], fn ($v, $k) => \Illuminate\Support\Facades\Schema::hasColumn('warehouses', $k), ARRAY_FILTER_USE_BOTH));
        DB::table('warehouse_product_stock')->insert(array_filter([
            'warehouse_id' => $wh, 'product_id' => $p->id, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now(),
        ], fn ($v, $k) => \Illuminate\Support\Facades\Schema::hasColumn('warehouse_product_stock', $k), ARRAY_FILTER_USE_BOTH));

        $undo = $this->postJson($run->json('undo.url'))->assertOk();
        $this->assertSame(0, $undo->json('deleted'));
        $this->assertNotNull($p->fresh());
        $this->assertStringContainsString('se usa en', $undo->json('skipped.0.reason'));
    }

    public function test_vence_a_los_15_minutos_y_solo_lo_deshace_quien_importo_o_un_admin(): void
    {
        $user = $this->staff();
        $run = $this->import($user, [['Nuevo', 'NEW-T', 'Calderas', 'Simari', 100, 1]]);
        $url = $run->json('undo.url');

        $other = $this->user('Otro capturista', [['products', 'view'], ['products', 'create'], ['products', 'edit'], ['products-v2', 'view']]);
        $this->actingAs($other)->postJson($url)->assertStatus(403);

        $this->travel(16)->minutes();
        $this->actingAs($user)->postJson($url)->assertStatus(410);
        $this->travelBack();

        $admin = $this->user('Administrador');
        $this->actingAs($admin)->postJson($url)->assertOk()->assertJsonPath('deleted', 1);
    }

    public function test_purga_borra_lotes_viejos(): void
    {
        ImportBatch::create(['id' => (string) \Illuminate\Support\Str::uuid(), 'mode' => 'create', 'rows_created' => 1, 'created_at' => now()->subDays(8)]);
        ImportBatch::create(['id' => (string) \Illuminate\Support\Str::uuid(), 'mode' => 'create', 'rows_created' => 1, 'created_at' => now()]);
        $this->artisan('exports:purge')->assertSuccessful();
        $this->assertSame(1, ImportBatch::count());
    }
}
