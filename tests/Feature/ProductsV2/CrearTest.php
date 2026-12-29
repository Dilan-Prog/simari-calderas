<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos v2 · Crear (diseño ProductoCrear.dc.html): SKU automático, existencia inicial, imágenes. */
class CrearTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private ?string $uploadDir = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        $this->resetSettingCache();
    }

    protected function tearDown(): void
    {
        if ($this->uploadDir && is_dir($this->uploadDir)) {
            File::deleteDirectory($this->uploadDir);
        }
        parent::tearDown();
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

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX' . random_int(100000000, 999999999), 'role_id' => $role->id,
        ]);
    }

    private function payload(array $over = []): array
    {
        $brand = Brand::create(['name' => 'Grundfos ' . uniqid(), 'slug' => 'grundfos-' . uniqid(), 'is_active' => true]);

        return array_merge([
            'name' => 'Bomba centrífuga 5 HP', 'sku' => 'ALMC-' . random_int(5000, 9999), 'brand_id' => $brand->id,
            'category_id' => $this->makeCategory()->id, 'price' => '1250', 'stock' => '0', 'is_active' => '1',
            'publish_on_website' => '1', 'availability' => 'available',
        ], $over);
    }

    public function test_crear_muestra_sku_automatico_y_textos_del_diseno(): void
    {
        $this->makeProduct(['sku' => 'ALMC-0041']);

        $res = $this->actingAs($this->admin())->get(route('admin.products-v2.create'));

        $res->assertOk()
            ->assertSee('Automático')
            ->assertSee('Consecutivo automático · ALMC-0000')
            ->assertSee('id="sapfSku"', false)
            ->assertSee('readonly', false)
            ->assertSee('Existencia inicial')
            ->assertSee('Puede ser 0 si se vende bajo pedido.')
            ->assertSee('La primera imagen es la portada. JPG, PNG o WebP de hasta 5 MB.')
            ->assertSee('accept="image/jpeg,image/png,image/webp"', false)
            ->assertSee('aria-label="Acciones del nuevo producto"', false);
    }

    public function test_editar_conserva_su_etiqueta_de_acciones_y_ayuda_del_sku(): void
    {
        $p = $this->makeProduct(['sku' => 'ALMC-0100']);

        $this->actingAs($this->admin())->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']))
            ->assertOk()
            ->assertSee('No se cambia: lo usan cotizaciones y facturas.')
            ->assertDontSee('Consecutivo automático · ALMC-0000')
            ->assertSee('aria-label="Acciones del producto"', false);
    }

    public function test_crear_guarda_la_existencia_inicial(): void
    {
        $res = $this->actingAs($this->admin())->postJson(route('admin.products.store'), $this->payload(['stock' => '7']));

        $res->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(7, (int) Products::find($res->json('id'))->stock);
    }

    public function test_existencia_inicial_negativa_o_con_letras_se_rechaza(): void
    {
        $u = $this->admin();
        $this->actingAs($u)->postJson(route('admin.products.store'), $this->payload(['stock' => '-3']))
            ->assertStatus(422)->assertJsonValidationErrors(['stock']);
        $this->actingAs($u)->postJson(route('admin.products.store'), $this->payload(['stock' => 'diez']))
            ->assertStatus(422)->assertJsonValidationErrors(['stock']);
    }

    public function test_crear_acepta_webp_de_hasta_5_mb_y_rechaza_mas(): void
    {
        $this->uploadDir = storage_path('framework/testing/uploads-' . Str::random(8));
        File::ensureDirectoryExists($this->uploadDir);
        config(['uploads.base_path' => $this->uploadDir]);

        $ok = UploadedFile::fake()->image('portada.webp', 40, 30)->size(4000);
        $u = $this->admin();
        $res = $this->actingAs($u)->post(route('admin.products.store'), $this->payload(['images' => [$ok]]), ['Accept' => 'application/json']);
        $res->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(1, Products::find($res->json('id'))->images()->count());

        $big = UploadedFile::fake()->image('enorme.webp', 40, 30)->size(6000);
        $this->actingAs($u)->post(route('admin.products.store'), $this->payload(['images' => [$big]]), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['images.0']);
    }

    public function test_desde_cotizaciones_las_imagenes_y_el_seo_son_opcionales(): void
    {
        $admin = $this->admin();

        $normal = $this->actingAs($admin)->get(route('admin.products-v2.create'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/Título SEO <span class="sapf-req">/u', $normal);
        $this->assertMatchesRegularExpression('/"mediaSeoOptional":\s*false/', $normal);
        $this->assertStringContainsString('0 de 5', $normal);

        $popup = $this->actingAs($admin)->get(route('admin.products-v2.create', ['embed' => 1, 'popup' => 1]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/Título SEO <span class="sapf-opt">/u', $popup);
        $this->assertMatchesRegularExpression('/Meta descripción <span class="sapf-opt">/u', $popup);
        $this->assertMatchesRegularExpression('/id="sapfImgCount">0<\/span> <span class="sapf-opt">/', $popup);
        $this->assertMatchesRegularExpression('/"mediaSeoOptional":\s*true/', $popup);
        $this->assertStringContainsString('0 de 3', $popup);
    }
}
