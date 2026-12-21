<?php

namespace Tests\Feature\ProductsV2;

use App\Models\ProductDocument;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SapUi;
use App\Support\UploadPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Índice de productos (20 dic 2026): marca los productos con un PDF cuyo archivo ya no está en el servidor. */
class BrokenDocsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/uploads-' . uniqid());
        config(['uploads.base_path' => $this->dir]);
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $p = $ref->getProperty('cache'); $p->setAccessible(true); $p->setValue(null, []);
        }
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        if ($ref->hasProperty('cache')) {
            $p = $ref->getProperty('cache'); $p->setAccessible(true); $p->setValue(null, []);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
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

    public function test_marca_pdf_roto_en_indice_indicador_filtro_y_ficha(): void
    {
        $admin = $this->admin();
        $ok = $this->makeProduct(['name' => 'Con PDF', 'slug' => 'con-pdf-' . uniqid()]);
        $roto = $this->makeProduct(['name' => 'Sin PDF', 'slug' => 'sin-pdf-' . uniqid()]);
        File::ensureDirectoryExists(UploadPath::full('product-documents'));
        file_put_contents(UploadPath::full('product-documents/bueno.pdf'), '%PDF-1.4');
        ProductDocument::create(['product_id' => $ok->id, 'type' => 'ficha', 'path' => 'product-documents/bueno.pdf', 'original_name' => 'bueno.pdf']);
        ProductDocument::create(['product_id' => $roto->id, 'type' => 'ficha', 'path' => 'product-documents/perdido.pdf', 'original_name' => 'Ficha_32.pdf']);

        $this->actingAs($admin)->getJson(route('admin.products-v2.kpis'))->assertOk()->assertJsonPath('docs_broken', 1);

        $rows = collect($this->actingAs($admin)->getJson(route('admin.products-v2.data', ['docs' => 'rotos']))->assertOk()->json('rows'));
        $this->assertSame([$roto->id], $rows->pluck('id')->all());
        $this->assertSame('⚠ Ficha Técnica', $rows[0]['docs_broken']);

        $all = collect($this->actingAs($admin)->getJson(route('admin.products-v2.data'))->json('rows'))->keyBy('id');
        $this->assertSame('', $all[$ok->id]['docs_broken']);

        $html = $this->actingAs($admin)->get(route('admin.products-v2.show', ['id' => $roto->id, 'modo' => 'editar']))->assertOk()->getContent();
        $this->assertStringContainsString('PDF roto: Ficha_32.pdf', $html);
        $this->assertStringContainsString('"brokenDocs":["Ficha T', $html);
    }
}
