<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Permission;
use App\Models\ProductDocument;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\SapUi;
use App\Support\UploadPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** «Quitar» de la Documentación técnica en la ficha SAP (20 dic 2026): también el PDF roto (producto 449). */
class BrokenDocsRemoveTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/uploads-' . uniqid());
        config(['uploads.base_path' => $this->dir]);
        $this->resetSettingCache();
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        $this->resetSettingCache();
        File::ensureDirectoryExists(UploadPath::full('product-documents'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function resetSettingCache(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $p = $ref->getProperty('cache'); $p->setAccessible(true); $p->setValue(null, []);
        }
    }

    private function user(string $roleName, array $perms = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($perms as [$module, $action]) {
            $perm = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$action $module", 'code' => "$module.$action"]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => $roleName, 'last_name' => 'Test', 'position' => $roleName, 'phone' => '5555555555',
            'email' => strtolower($roleName) . '-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    public function test_quitar_pdf_roto_borra_el_renglon_sin_error_y_deja_de_contar(): void
    {
        $admin = $this->user('Administrador');
        $p = $this->makeProduct(['name' => 'REU-11 natural', 'slug' => 'reu-11-' . uniqid()]);
        $doc = ProductDocument::create(['product_id' => $p->id, 'type' => 'ficha', 'path' => 'product-documents/perdido.pdf', 'original_name' => 'FICHA TECNICA - REU-11.pdf']);

        $html = $this->actingAs($admin)->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']))->assertOk()->getContent();
        $this->assertStringContainsString('PDF roto: FICHA TECNICA - REU-11.pdf', $html);
        $this->assertStringContainsString(route('admin.products-v2.documents.destroy', ['id' => $p->id, 'doc' => $doc->id]), $html);
        $this->actingAs($admin)->getJson(route('admin.products-v2.kpis'))->assertJsonPath('docs_broken', 1);

        $this->actingAs($admin)->deleteJson(route('admin.products-v2.documents.destroy', ['id' => $p->id, 'doc' => $doc->id]))
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('count', 0)->assertJsonPath('brokenDocs', []);

        $this->assertDatabaseMissing('product_documents', ['id' => $doc->id]);
        $this->assertSame([], ProductDocument::brokenByProduct());
        $this->actingAs($admin)->getJson(route('admin.products-v2.kpis'))->assertJsonPath('docs_broken', 0);
        $row = collect($this->actingAs($admin)->getJson(route('admin.products-v2.data'))->json('rows'))->firstWhere('id', $p->id);
        $this->assertSame('', $row['docs_broken']);
        $html = $this->actingAs($admin)->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']))->getContent();
        $this->assertStringNotContainsString('PDF roto', $html);
        $this->assertTrue(SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)->exists());
    }

    public function test_quitar_documento_sano_borra_el_archivo_solo_si_nadie_mas_lo_usa(): void
    {
        $admin = $this->user('Administrador');
        $a = $this->makeProduct(['name' => 'A', 'slug' => 'a-' . uniqid()]);
        $b = $this->makeProduct(['name' => 'B', 'slug' => 'b-' . uniqid()]);
        $file = UploadPath::full('product-documents/comun.pdf');
        file_put_contents($file, '%PDF-1.4');
        $da = ProductDocument::create(['product_id' => $a->id, 'type' => 'manual', 'path' => 'product-documents/comun.pdf', 'original_name' => 'comun.pdf']);
        $db = ProductDocument::create(['product_id' => $b->id, 'type' => 'manual', 'path' => 'product-documents/comun.pdf', 'original_name' => 'comun.pdf']);

        $this->actingAs($admin)->deleteJson(route('admin.products-v2.documents.destroy', ['id' => $a->id, 'doc' => $da->id]))->assertOk();
        $this->assertDatabaseMissing('product_documents', ['id' => $da->id]);
        $this->assertFileExists($file, 'B todavía usa el archivo');

        $this->actingAs($admin)->deleteJson(route('admin.products-v2.documents.destroy', ['id' => $b->id, 'doc' => $db->id]))->assertOk();
        $this->assertFileDoesNotExist($file);
    }

    public function test_documento_de_otro_producto_da_404(): void
    {
        $admin = $this->user('Administrador');
        $a = $this->makeProduct(['name' => 'A', 'slug' => 'a-' . uniqid()]);
        $b = $this->makeProduct(['name' => 'B', 'slug' => 'b-' . uniqid()]);
        $doc = ProductDocument::create(['product_id' => $b->id, 'type' => 'ficha', 'path' => 'product-documents/x.pdf', 'original_name' => 'x.pdf']);

        $this->actingAs($admin)->deleteJson(route('admin.products-v2.documents.destroy', ['id' => $a->id, 'doc' => $doc->id]))->assertNotFound();
        $this->assertDatabaseHas('product_documents', ['id' => $doc->id]);
    }

    public function test_sin_permiso_de_editar_no_quita_ni_ve_el_boton(): void
    {
        $viewer = $this->user('Consulta', [['products', 'view'], ['products-v2', 'view']]);
        $p = $this->makeProduct(['name' => 'Roto', 'slug' => 'roto-' . uniqid()]);
        $doc = ProductDocument::create(['product_id' => $p->id, 'type' => 'ficha', 'path' => 'product-documents/perdido.pdf', 'original_name' => 'Ficha.pdf']);

        $this->actingAs($viewer)->deleteJson(route('admin.products-v2.documents.destroy', ['id' => $p->id, 'doc' => $doc->id]))->assertForbidden();
        $this->assertDatabaseHas('product_documents', ['id' => $doc->id]);

        $html = $this->actingAs($viewer)->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-doc-remove', $html);
    }
}
