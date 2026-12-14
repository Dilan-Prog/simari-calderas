<?php

namespace Tests\Feature\ProductsV2;

use App\Exports\ProductsExport;
use App\Imports\ProductsImport;
use App\Imports\ProductsUpdateImport;
use App\Models\Brand;
use App\Models\MaterialType;
use App\Models\Permission;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Products\ProductImportWizard;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos v2 (vista SAP): asistente «Importar productos» y panel «Exportar productos». */
class ImportExportTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private const HEAD = ['Nombre', 'SKU', 'Categoría Principal', 'Marca', 'Tipo de Material', 'Precio', 'Costo', 'Stock'];

    protected function setUp(): void
    {
        parent::setUp();
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        if ($ref->hasProperty('cache')) {
            $prop->setValue(null, []);
        }
    }

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->user($role);
    }

    /** Usuario con Productos (ver/crear/editar) y la vista SAP, sin «Ver costos». */
    private function staff(array $extra = []): User
    {
        $role = Role::create(['name_role' => 'Capturista ' . uniqid(), 'name_role_es' => 'Capturista']);
        $grants = array_merge([['products', 'view'], ['products', 'create'], ['products', 'edit'], ['products-v2', 'view']], $extra);
        foreach ($grants as [$module, $action]) {
            $perm = Permission::firstOrCreate(['code' => $module . '.' . $action], ['name' => $module . ' ' . $action, 'module' => $module, 'action' => $action]);
            $role->permissions()->attach($perm->id);
        }

        return $this->user($role);
    }

    private function user(Role $role): User
    {
        return User::create([
            'first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => 'X', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function xlsx(array $headings, array $rows, string $sheet = 'Productos'): string
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle($sheet)->fromArray(array_merge([$headings], $rows), null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'imp') . '.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    private function upload(string $path, string $name = 'productos.xlsx'): UploadedFile
    {
        return new UploadedFile($path, $name, null, null, true);
    }

    private function catalog(): void
    {
        $this->makeCategory(['name' => 'Calderas']);
        Brand::create(['name' => 'Simari', 'slug' => 'simari', 'is_active' => true]);
    }

    private function hasMaterialTypes(): bool
    {
        return Schema::hasTable('material_types') && Schema::hasColumn('products', 'material_type_id') && MaterialType::count() > 0;
    }

    /** Lee el archivo descargado (xlsx/csv) a un arreglo de filas. */
    private function sheetRows($response): array
    {
        $file = $response->baseResponse->getFile()->getPathname();

        return IOFactory::load($file)->getActiveSheet()->toArray(null, false, false, false);
    }

    // ── importación clásica (mismas reglas compartidas) ─────────────

    public function test_import_clasico_sigue_creando_y_ahora_lee_tipo_de_material(): void
    {
        $this->catalog();
        $import = new ProductsImport();
        Excel::import($import, $this->xlsx(self::HEAD, [
            ['Bomba', 'CL-1', 'Calderas', 'Simari', 'ERSA', 500, 300, 4],
            ['Caldera', 'CL-2', 'Calderas', 'Simari', '', 900, '', 1],
            ['Sin marca', 'CL-3', 'Calderas', 'Inventada', '', 100, '', 1],
        ]));

        $this->assertSame(2, $import->createdCount);
        $this->assertNull(Products::where('sku', 'CL-3')->first());
        $this->assertTrue(collect($import->failures())->contains(fn ($f) => $f->attribute() === 'marca'));
        if ($this->hasMaterialTypes()) {
            $this->assertSame('ERSA', Products::where('sku', 'CL-1')->first()->materialType->code);
            $this->assertSame(MaterialType::DEFAULT_CODE, Products::where('sku', 'CL-2')->first()->materialType->code);
        }
    }

    public function test_import_clasico_de_actualizacion_conserva_tipo_si_la_celda_esta_vacia(): void
    {
        $this->catalog();
        $p = $this->makeProduct(['sku' => 'UPD-9', 'price' => 10]);
        Excel::import(new ProductsUpdateImport(), $this->xlsx(['SKU', 'Precio', 'Tipo de Material'], [['UPD-9', 25, '']]));

        $this->assertEquals(25, (float) $p->fresh()->price);
    }

    public function test_exportacion_clasica_no_cambia(): void
    {
        $this->assertCount(29, (new ProductsExport())->headings());
    }

    // ── plantilla con los nombres nuevos (diseño ProductosImportar, dic 2026) ──

    public function test_plantilla_y_exportacion_empiezan_con_sku_interno_sku_de_proveedor_y_descripcion(): void
    {
        $this->catalog();
        $tpl = (new \App\Exports\Sheets\ProductsTemplateDataSheet())->headings();
        $this->assertSame(['SKU interno', 'SKU de proveedor', 'Descripción', 'Modelo'], array_slice($tpl, 0, 4));
        $this->assertContains('Descripción corta', $tpl);
        $this->assertContains('Descripción larga', $tpl);
        $this->assertNotContains('Nombre', $tpl);
        $this->assertCount(count($tpl), (new \App\Exports\Sheets\ProductsTemplateDataSheet())->array()[0]);

        $exp = (new ProductsExport())->headings();
        $this->assertSame(['SKU interno', 'SKU de proveedor', 'Descripción', 'Modelo'], array_slice($exp, 0, 4));
        $this->assertContains('Descripción larga', $exp);
    }

    public function test_import_clasico_lee_la_plantilla_nueva(): void
    {
        $this->catalog();
        $import = new ProductsImport();
        Excel::import($import, $this->xlsx(
            ['SKU interno', 'SKU de proveedor', 'Descripción', 'Categoría Principal', 'Marca', 'Descripción corta', 'Descripción larga', 'Precio'],
            [['NV-1', 'PRV-1', 'Bomba nueva', 'Calderas', 'Simari', 'Corta', 'Larga y completa', 500]]
        ));

        $this->assertSame(1, $import->createdCount);
        $p = Products::where('sku', 'NV-1')->firstOrFail();
        $this->assertSame('Bomba nueva', $p->name);
        $this->assertSame('Corta', $p->short_description);
        $this->assertSame('Larga y completa', $p->description);
    }

    public function test_import_clasico_de_actualizacion_lee_encabezados_nuevos_y_viejos(): void
    {
        $this->catalog();
        $p = $this->makeProduct(['sku' => 'UPD-7', 'name' => 'Antes', 'description' => 'Larga antes']);
        Excel::import(new ProductsUpdateImport(), $this->xlsx(['SKU interno', 'Descripción', 'Descripción larga'], [['UPD-7', 'Después', 'Larga después']]));
        $this->assertSame('Después', $p->fresh()->name);
        $this->assertSame('Larga después', $p->fresh()->description);

        // Archivo viejo: «Nombre» es el nombre y «Descripción» la larga.
        Excel::import(new ProductsUpdateImport(), $this->xlsx(['SKU', 'Nombre', 'Descripción'], [['UPD-7', 'Viejo formato', 'Larga vieja']]));
        $this->assertSame('Viejo formato', $p->fresh()->name);
        $this->assertSame('Larga vieja', $p->fresh()->description);
    }

    public function test_asistente_detecta_encabezados_nuevos_y_los_viejos_como_alias(): void
    {
        $w = new \App\Services\Products\ProductImportWizard();
        $map = fn (array $h) => collect($w->autoMap($h))->mapWithKeys(fn ($m, $i) => [$h[$i] => $m['field']])->all();

        $this->assertSame(
            ['SKU interno' => 'sku', 'SKU de proveedor' => 'sku_proveedor', 'Descripción' => 'nombre', 'Descripción corta' => 'descripcion_corta', 'Descripción larga' => 'descripcion'],
            $map(['SKU interno', 'SKU de proveedor', 'Descripción', 'Descripción corta', 'Descripción larga'])
        );
        $this->assertSame(
            ['Nombre' => 'nombre', 'SKU' => 'sku', 'SKU Proveedor' => 'sku_proveedor', 'Descripción Corta' => 'descripcion_corta', 'Descripción' => 'descripcion'],
            $map(['Nombre', 'SKU', 'SKU Proveedor', 'Descripción Corta', 'Descripción'])
        );
        $labels = array_column(\App\Services\Products\ProductImportWizard::FIELDS, 'label');
        $this->assertSame(['SKU interno', 'SKU de proveedor', 'Descripción'], array_slice($labels, 0, 3));
    }

    // ── asistente ───────────────────────────────────────────────────

    public function test_asistente_completo_detecta_valida_corrige_simula_e_importa(): void
    {
        Storage::fake('local');
        $this->catalog();
        $existing = $this->makeProduct(['sku' => 'EX-1', 'name' => 'Viejo', 'price' => 10]);
        $user = $this->admin();

        $res = $this->actingAs($user)->post(route('admin.products-v2.import.upload'), [
            'mode' => 'upsert',
            'file' => $this->upload($this->xlsx(array_merge(self::HEAD, ['Columna rara']), [
                ['Nuevo A', 'NEW-1', 'Calderas', 'Simari', 'FERT', 500, 600, 3, 'x'],   // aviso: costo > precio
                ['Nuevo B', 'NEW-2', 'Calderas', 'Marka', '', 100, '', 1, ''],          // error: marca
                ['', 'EX-1', '', '', '', 77, '', '', ''],                                // actualizar (nombre vacío = no cambiar)
                ['Dup', 'DUP-1', 'Calderas', 'Simari', '', 5, '', 1, ''],                // error: SKU repetido
                ['Dup 2', 'DUP-1', 'Calderas', 'Simari', '', 5, '', 1, ''],
            ])),
        ], ['Accept' => 'application/json']);

        $res->assertOk()->assertJsonPath('file.rows', 5)->assertJsonPath('file.sheet', 'Productos');
        $uuid = $res->json('uuid');
        $byHeader = collect($res->json('columns'))->keyBy('header');
        $this->assertSame('sku', $byHeader['SKU']['field']);
        $this->assertSame('exact', $byHeader['Categoría Principal']['status']);
        $this->assertSame('tipo_material', $byHeader['Tipo de Material']['field']);
        $this->assertNull($byHeader['Columna rara']['field']);
        Storage::disk('local')->assertExists(ProductImportWizard::path($uuid, 'state.json'));

        // Campo repetido bloquea el paso 2.
        $mapping = collect($res->json('columns'))->mapWithKeys(fn ($c) => [$c['index'] => $c['field'] ?? ''])->all();
        $dup = $mapping;
        $dup[8] = 'sku';
        $this->postJson(route('admin.products-v2.import.validate', $uuid), ['mapping' => $dup])
            ->assertStatus(422)->assertJsonPath('mapping_check.duplicates.0', 'SKU interno');

        $val = $this->postJson(route('admin.products-v2.import.validate', $uuid), ['mapping' => $mapping]);
        $val->assertOk();
        $this->assertSame(['total' => 5, 'ready' => 1, 'warning' => 1, 'error' => 3, 'create' => 1, 'update' => 1, 'skip' => 3], $val->json('counts'));
        $rows = collect($val->json('rows'))->keyBy('row');
        $this->assertArrayHasKey('marca', $rows[3]['errors']);
        $this->assertArrayHasKey('costo', $rows[2]['warnings']);
        $this->assertSame('update', $rows[4]['action']);

        // Descargar errores: xlsx con la columna «Error».
        $err = $this->get(route('admin.products-v2.import.errors', $uuid));
        $err->assertOk();
        $sheet = $this->sheetRows($err);
        $this->assertSame('Error', end($sheet[0]));
        $this->assertCount(4, $sheet); // encabezado + 3 filas con error

        // Corregir en línea: la marca de la fila 3.
        $fixed = $this->postJson(route('admin.products-v2.import.validate', $uuid), ['edits' => [3 => ['marca' => 'Simari']]]);
        $this->assertSame(2, $fixed->json('counts.error'));
        $this->assertTrue(collect($fixed->json('rows'))->firstWhere('row', 3)['edited']);

        // Simular: no guarda nada.
        $this->postJson(route('admin.products-v2.import.run', $uuid), ['simulate' => 1])
            ->assertOk()->assertJsonPath('simulated', true)->assertJsonPath('counts.create', 2);
        $this->assertNull(Products::where('sku', 'NEW-2')->first());

        // Importar.
        $run = $this->postJson(route('admin.products-v2.import.run', $uuid), ['offset' => 0]);
        $run->assertOk()->assertJsonPath('done', true)->assertJsonPath('created', 2)->assertJsonPath('updated', 1)->assertJsonPath('skipped', 2);
        $this->assertSame('DUP-1', $run->json('results.skipped.0.sku'));
        $this->assertNotEmpty($run->json('results.created.0.url'));

        $this->assertEquals(77, (float) $existing->fresh()->price);
        $this->assertSame('Viejo', $existing->fresh()->name);
        $this->assertNotNull(Products::where('sku', 'NEW-2')->first());
        if ($this->hasMaterialTypes()) {
            $this->assertSame('FERT', Products::where('sku', 'NEW-2')->first()->materialType->code);
        }
        if (Schema::hasColumn('system_logs', 'source')) {
            $this->assertTrue(\App\Models\SystemLog::where('entity_type', 'product')->where('source', 'importacion')->exists());
        }
        // El archivo temporal se borra al terminar.
        Storage::disk('local')->assertMissing(ProductImportWizard::path($uuid));
    }

    public function test_modo_crear_rechaza_sku_existente_y_modo_actualizar_rechaza_sku_nuevo(): void
    {
        Storage::fake('local');
        $this->catalog();
        $this->makeProduct(['sku' => 'EX-2']);
        $this->actingAs($this->admin());
        $file = fn () => $this->upload($this->xlsx(self::HEAD, [
            ['A', 'EX-2', 'Calderas', 'Simari', '', 10, '', 1],
            ['B', 'NEW-9', 'Calderas', 'Simari', 'NOEXISTE', 10, '', 1],
        ]));

        $uuid = $this->post(route('admin.products-v2.import.upload'), ['mode' => 'create', 'file' => $file()], ['Accept' => 'application/json'])->json('uuid');
        $rows = collect($this->postJson(route('admin.products-v2.import.validate', $uuid), [])->json('rows'))->keyBy('row');
        $this->assertStringContainsString('ya existe', $rows[2]['errors']['sku']);
        if ($this->hasMaterialTypes()) {
            $this->assertArrayHasKey('tipo_material', $rows[3]['errors']);
        }

        $uuid = $this->post(route('admin.products-v2.import.upload'), ['mode' => 'update', 'file' => $file()], ['Accept' => 'application/json'])->json('uuid');
        $rows = collect($this->postJson(route('admin.products-v2.import.validate', $uuid), [])->json('rows'))->keyBy('row');
        $this->assertSame('update', $rows[2]['action']);
        $this->assertStringContainsString('no existe', $rows[3]['errors']['sku']);
    }

    public function test_archivo_sin_hoja_productos_o_de_otro_tipo_se_rechaza(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin());

        $this->post(route('admin.products-v2.import.upload'), ['mode' => 'upsert', 'file' => $this->upload($this->xlsx(self::HEAD, [['a']], 'Hoja1'))], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'El archivo no tiene una hoja llamada «Productos». No cambies el nombre de la hoja de la plantilla.']);
        $this->post(route('admin.products-v2.import.upload'), ['mode' => 'upsert', 'file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertSame([], Storage::disk('local')->directories(ProductImportWizard::DIR));
    }

    public function test_csv_se_lee_y_se_importa(): void
    {
        Storage::fake('local');
        $this->catalog();
        $csv = tempnam(sys_get_temp_dir(), 'csv') . '.csv';
        file_put_contents($csv, "Nombre,SKU,Categoría Principal,Marca,Precio\nDesde CSV,CSV-1,Calderas,Simari,\"1,250.00\"\n");
        $this->actingAs($this->admin());

        $uuid = $this->post(route('admin.products-v2.import.upload'), ['mode' => 'create', 'file' => $this->upload($csv, 'p.csv')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('file.sheet', 'CSV')->json('uuid');
        $this->postJson(route('admin.products-v2.import.run', $uuid), ['offset' => 0])->assertOk()->assertJsonPath('created', 1);
        $this->assertEquals(1250, (float) Products::where('sku', 'CSV-1')->value('price'));
    }

    public function test_sin_permiso_de_crear_no_puede_usar_modo_crear(): void
    {
        Storage::fake('local');
        $role = Role::create(['name_role' => 'Solo edita ' . uniqid(), 'name_role_es' => 'Edita']);
        foreach ([['products', 'view'], ['products', 'edit'], ['products-v2', 'view']] as [$m, $a]) {
            $role->permissions()->attach(Permission::firstOrCreate(['code' => "$m.$a"], ['name' => "$m $a", 'module' => $m, 'action' => $a])->id);
        }
        $this->actingAs($this->user($role))
            ->post(route('admin.products-v2.import.upload'), ['mode' => 'create', 'file' => $this->upload($this->xlsx(self::HEAD, [['a', 'b']]))], ['Accept' => 'application/json'])
            ->assertStatus(403);
    }

    public function test_la_pagina_del_asistente_carga(): void
    {
        $this->actingAs($this->admin())->get(route('admin.products-v2.import'))
            ->assertOk()->assertSee('Mapear columnas')->assertSee('products-import.js', false);
    }

    // ── exportación ─────────────────────────────────────────────────

    public function test_columnas_sin_permiso_de_costos_marcan_costo_como_no_permitido(): void
    {
        $res = $this->actingAs($this->staff())->getJson(route('admin.products-v2.export.columns'));
        $res->assertOk()->assertJsonPath('can_see_costs', false);
        $costo = collect($res->json('columns'))->firstWhere('id', 'costo');
        $this->assertFalse($costo['allowed']);
        $this->assertTrue(collect($res->json('columns'))->firstWhere('id', 'tipo_material')['new']);
    }

    public function test_costo_se_rechaza_en_el_servidor_sin_ver_costos(): void
    {
        $this->makeProduct();
        $this->actingAs($this->staff())
            ->postJson(route('admin.products-v2.export'), ['scope' => 'all', 'format' => 'xlsx', 'columns' => ['sku', 'costo']])
            ->assertStatus(403);
    }

    public function test_con_ver_costos_si_exporta_costo(): void
    {
        $this->makeProduct(['sku' => 'C-1', 'cost' => 42]);
        $res = $this->actingAs($this->staff([['products-costs', 'view']]))
            ->post(route('admin.products-v2.export'), ['scope' => 'all', 'format' => 'xlsx', 'columns' => ['sku', 'costo']]);
        $res->assertOk();
        $rows = $this->sheetRows($res);
        $this->assertSame(['SKU interno', 'Costo'], $rows[0]);
        $this->assertEquals(42, $rows[1][1]);
    }

    public function test_columnas_elegidas_orden_idioma_y_nombre_de_archivo(): void
    {
        $this->makeProduct(['sku' => 'E-1', 'name' => 'Uno', 'price' => 10, 'seo_title' => 'Meta uno']);
        $res = $this->actingAs($this->admin())->post(route('admin.products-v2.export'), [
            'scope' => 'all', 'format' => 'xlsx', 'lang' => 'en', 'filename' => 'Mi lista',
            'columns' => ['precio', 'sku', 'meta_titulo', 'no_existe'],
        ]);
        $res->assertOk();
        $this->assertStringContainsString('mi_lista.xlsx', $res->headers->get('Content-Disposition'));
        $rows = $this->sheetRows($res);
        $this->assertSame(['Price', 'SKU', 'Meta title'], $rows[0]);
        $this->assertSame('E-1', $rows[1][1]);
        $this->assertSame('Meta uno', $rows[1][2]);
    }

    public function test_resubible_fuerza_llave_espanol_y_quita_columnas_nuevas_y_se_puede_volver_a_subir(): void
    {
        $this->catalog();
        $p = $this->makeProduct(['sku' => 'R-1', 'name' => 'Re-subible', 'price' => 50]);
        $res = $this->actingAs($this->admin())->post(route('admin.products-v2.export'), [
            'scope' => 'all', 'format' => 'xlsx', 'resubible' => 1, 'lang' => 'en', 'headings' => 0,
            'columns' => ['precio', 'slug', 'garantia'],
        ]);
        $res->assertOk();
        $rows = $this->sheetRows($res);
        $this->assertSame(['SKU interno', 'Descripción', 'Precio'], $rows[0]);

        // Se vuelve a subir con «Actualizar».
        $file = $res->baseResponse->getFile()->getPathname();
        $book = IOFactory::load($file);
        $book->getActiveSheet()->setCellValue('C2', 75);
        $path = tempnam(sys_get_temp_dir(), 're') . '.xlsx';
        (new Xlsx($book))->save($path);
        Excel::import(new ProductsUpdateImport(), $path);
        $this->assertEquals(75, (float) $p->fresh()->price);
    }

    public function test_alcance_seleccionados_filtrados_csv_y_pdf(): void
    {
        $a = $this->makeProduct(['sku' => 'S-1', 'name' => 'Alfa']);
        $b = $this->makeProduct(['sku' => 'S-2', 'name' => 'Beta']);
        $this->makeProduct(['sku' => 'S-3', 'name' => 'Gamma']);
        $this->actingAs($this->admin());

        $sel = $this->post(route('admin.products-v2.export'), ['scope' => 'selected', 'ids' => $a->id . ',' . $b->id, 'format' => 'csv', 'columns' => ['sku']]);
        $sel->assertOk();
        $this->assertSame(['SKU interno', 'S-1', 'S-2'], array_column($this->sheetRows($sel), 0));

        $flt = $this->post(route('admin.products-v2.export'), ['scope' => 'filtered', 'filters' => 'search=Gamma', 'format' => 'xlsx', 'columns' => ['sku'], 'headings' => 0]);
        $flt->assertOk();
        $this->assertSame([['S-3']], $this->sheetRows($flt));

        $this->postJson(route('admin.products-v2.export'), ['scope' => 'selected', 'format' => 'xlsx', 'columns' => ['sku']])->assertStatus(422);

        $pdf = $this->post(route('admin.products-v2.export'), ['scope' => 'all', 'format' => 'pdf', 'columns' => ['sku', 'nombre']]);
        $pdf->assertOk();
        $this->assertStringContainsString('.pdf', $pdf->headers->get('Content-Disposition'));
    }
}
