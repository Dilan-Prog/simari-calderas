<?php

namespace Tests\Feature\ProductsV2;

use App\Models\ExportRun;
use App\Models\ExportTemplate;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos v2 · fase 6: plantillas de exportación e historial de 7 días. */
class ExportTemplatesTest extends TestCase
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

    private function staff(string $name = 'Capturista', array $extra = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $name], ['name_role_es' => $name]);
        foreach (array_merge([['products', 'view'], ['products-v2', 'view']], $extra) as [$module, $action]) {
            $perm = Permission::firstOrCreate(['code' => $module . '.' . $action], ['name' => $module . ' ' . $action, 'module' => $module, 'action' => $action]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => 'X', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);
    }

    private function body(array $over = []): array
    {
        return array_merge(['name' => 'Precios', 'shared' => false, 'columns' => ['sku', 'nombre', 'precio', 'inventada'], 'format' => 'xlsx', 'options' => ['headings' => true, 'lang' => 'es']], $over);
    }

    public function test_plantillas_privadas_compartidas_y_solo_el_dueno_las_cambia(): void
    {
        $ana = $this->staff();
        $res = $this->actingAs($ana)->postJson(route('admin.products-v2.export.templates.store'), $this->body())->assertOk();
        $this->assertSame(['sku', 'nombre', 'precio'], $res->json('template.columns')); // columna desconocida fuera
        $id = $res->json('template.id');
        $this->postJson(route('admin.products-v2.export.templates.store'), $this->body())->assertStatus(422); // nombre repetido
        $this->postJson(route('admin.products-v2.export.templates.store'), $this->body(['name' => 'Para todos', 'shared' => true]))->assertOk();

        $luis = $this->staff('Ventas');
        $list = $this->actingAs($luis)->getJson(route('admin.products-v2.export.templates'))->assertOk();
        $this->assertSame(['Para todos'], collect($list->json('templates'))->pluck('name')->all());
        $this->assertFalse($list->json('templates.0.can_edit'));

        $shared = ExportTemplate::where('name', 'Para todos')->value('id');
        $this->putJson(route('admin.products-v2.export.templates.update', $shared), $this->body(['name' => 'Hackeada']))->assertStatus(403);
        $this->deleteJson(route('admin.products-v2.export.templates.destroy', $shared))->assertStatus(403);

        $this->actingAs($ana)->putJson(route('admin.products-v2.export.templates.update', $id), $this->body(['columns' => ['sku', 'nombre'], 'format' => 'csv']))
            ->assertOk()->assertJsonPath('template.format', 'csv');
        $this->deleteJson(route('admin.products-v2.export.templates.destroy', $id))->assertOk();
        $this->assertNull(ExportTemplate::find($id));
    }

    public function test_exportar_guarda_historial_y_se_vuelve_a_descargar(): void
    {
        $this->makeProduct(['sku' => 'H-1', 'name' => 'Uno']);
        $ana = $this->staff();
        $tpl = ExportTemplate::create(['name' => 'Base', 'user_id' => $ana->id, 'columns' => ['sku', 'nombre'], 'format' => 'xlsx']);

        $this->actingAs($ana)->post(route('admin.products-v2.export'), [
            'scope' => 'all', 'format' => 'xlsx', 'columns' => ['sku', 'nombre'], 'filename' => 'mi archivo', 'template_id' => $tpl->id,
        ])->assertOk()->assertDownload('mi_archivo.xlsx');

        $run = ExportRun::firstOrFail();
        $this->assertSame((int) $ana->id, (int) $run->user_id);
        $this->assertSame($tpl->id, $run->template_id);
        $this->assertSame(1, $run->rows);
        Storage::disk('local')->assertExists($run->file_path);

        $hist = $this->getJson(route('admin.products-v2.export.history'))->assertOk();
        $this->assertSame('mi_archivo.xlsx', $hist->json('runs.0.file_name'));
        $this->assertSame('Base', $hist->json('runs.0.template'));
        $this->assertTrue($hist->json('runs.0.available'));
        $this->assertFalse($hist->json('runs.0.confidential'));

        $this->get(route('admin.products-v2.export.history.download', $run->id))->assertOk()->assertDownload('mi_archivo.xlsx');

        // Otro usuario no ve ni descarga mi historial.
        $luis = $this->staff('Ventas');
        $this->actingAs($luis)->getJson(route('admin.products-v2.export.history'))->assertJsonCount(0, 'runs');
        $this->get(route('admin.products-v2.export.history.download', $run->id))->assertNotFound();
    }

    public function test_costo_marca_confidencial_y_purga_a_los_7_dias(): void
    {
        $this->makeProduct(['sku' => 'C-1']);
        $boss = $this->staff('Gerente', [['products-costs', 'view']]);
        $this->actingAs($boss)->post(route('admin.products-v2.export'), [
            'scope' => 'all', 'format' => 'csv', 'columns' => ['sku', 'costo'],
        ])->assertOk();
        $this->assertTrue($this->getJson(route('admin.products-v2.export.history'))->json('runs.0.confidential'));

        $run = ExportRun::firstOrFail();
        $path = $run->file_path;
        $run->forceFill(['created_at' => now()->subDays(8)])->save();
        $this->get(route('admin.products-v2.export.history.download', $run->id))->assertStatus(410);
        $this->assertCount(0, $this->getJson(route('admin.products-v2.export.history'))->json('runs'));

        $this->artisan('exports:purge')->assertSuccessful();
        $this->assertSame(0, ExportRun::count());
        Storage::disk('local')->assertMissing($path);
    }
}
