<?php

namespace Tests\Feature\GalleryV2;

use App\Models\Brand;
use App\Models\GalleryImage;
use App\Models\ImageDuplicateGroup;
use App\Models\ProductImage;
use App\Models\Role;
use App\Models\User;
use App\Support\UploadPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Galería (aprobado el 26 dic 2026): hoja con vista previa, subir, ficha y eliminar sin romper usos. */
class GalleryV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private User $admin;

    /** @var string[] archivos creados en la carpeta de subidas */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);
        $this->admin = User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function img(string $path, ?string $name = null): GalleryImage
    {
        return GalleryImage::create(['path' => $path, 'original_name' => $name, 'uploaded_by' => $this->admin->id]);
    }

    private function file(string $path): string
    {
        $full = UploadPath::full($path);
        @mkdir(dirname($full), 0777, true);
        file_put_contents($full, str_repeat('x', 2048));

        return $this->files[] = $full;
    }

    private function rows(array $q = [])
    {
        return collect($this->getJson(route('admin.gallery-v2.data', $q + ['per_page' => 'all']))->assertOk()->json('rows'));
    }

    private function del(array $ids, ?string $confirm = null)
    {
        return $this->deleteJson(route('admin.gallery-v2.destroy'), ['ids' => $ids, 'confirm' => $confirm]);
    }

    public function test_hoja_una_fila_por_archivo_con_todos_sus_usos(): void
    {
        $g = $this->img('uploads/caldera.jpg', 'caldera-15hp.jpg');
        $this->img('uploads/sola.jpg', 'sola.jpg');
        $p = $this->makeProduct(['name' => 'Caldera Pirotubular', 'sku' => 'CAL-15']);
        $p2 = $this->makeProduct(['name' => 'Otra']);
        ProductImage::create(['product_id' => $p->id, 'image_url' => 'uploads/caldera.jpg', 'sort_order' => 1, 'alt_text' => 'Caldera de 15 HP']);
        // El mismo archivo guardado con el dominio es la misma imagen.
        ProductImage::create(['product_id' => $p2->id, 'image_url' => 'https://ejemplo.mx/media/uploads/caldera.jpg', 'sort_order' => 1]);
        Brand::create(['name' => 'Honeywell', 'slug' => 'honeywell', 'logo_url' => 'uploads/logo.png', 'is_active' => true]);

        $this->get(route('admin.gallery-v2.index'))->assertOk()->assertSee('Índice de galería')->assertSee('gallery-v2.js')->assertSee('Escanear duplicados');

        $rows = $this->rows()->keyBy('path');
        $this->assertCount(1, $this->rows(['q' => 'CAL-15']));
        $c = $rows['uploads/caldera.jpg'];
        $this->assertSame($g->id, $c['id']);
        $this->assertSame('Biblioteca, Productos', $c['src']);
        $this->assertSame('Usado en 2', $c['uso']);
        $this->assertSame('Caldera de 15 HP', $c['alt']);
        $this->assertSame('En uso', $c['est_label']);
        $this->assertSame('Sin uso', $rows['uploads/sola.jpg']['est_label']);
        $this->assertArrayNotHasKey('_search', $c);

        $this->assertSame(['uploads/logo.png'], $this->rows(['src' => 'marcas'])->pluck('path')->all());
        $this->assertTrue($this->rows(['src' => 'productos'])->pluck('path')->contains('uploads/caldera.jpg'));
        $this->assertSame(['uploads/sola.jpg'], $this->rows(['use' => 'no'])->pluck('path')->all());
        $this->getJson(route('admin.gallery-v2.data', ['per_page' => 1]))->assertJsonCount(1, 'rows');
    }

    public function test_banners_y_duplicadas(): void
    {
        $a = $this->img('uploads/a.jpg', 'a.jpg');
        $this->img('uploads/b.jpg', 'b.jpg');
        DB::table('home_sections')->insert(['type' => 'banner', 'title' => 'Promo', 'config' => json_encode(['image_url' => 'uploads/promo.jpg']), 'sort_order' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $gr = ImageDuplicateGroup::create(['status' => 'pending']);
        foreach (['uploads/a.jpg', 'uploads/b.jpg'] as $u) {
            $gr->images()->create(['image_url' => $u]);
        }
        $solo = ImageDuplicateGroup::create(['status' => 'pending']);
        foreach (['uploads/promo.jpg', 'uploads/ya-no-existe.jpg'] as $u) {
            $solo->images()->create(['image_url' => $u]);
        }

        $this->assertTrue($this->rows(['src' => 'banners'])->pluck('path')->contains('uploads/promo.jpg'));
        $this->assertEqualsCanonicalizing(['uploads/a.jpg', 'uploads/b.jpg'], $this->rows(['dup' => 'si'])->pluck('path')->all());
        $this->get(route('admin.gallery-v2.show', $a->id))->assertOk()->assertSee('IMAGEN · BIBLIOTECA')->assertSee('b.jpg')->assertSee('tab=duplicados');
    }

    public function test_ficha_de_una_imagen_fuera_de_la_biblioteca(): void
    {
        $p = $this->makeProduct(['name' => 'Bomba dosificadora']);
        ProductImage::create(['product_id' => $p->id, 'image_url' => 'products/bomba.png', 'sort_order' => 3]);
        $row = $this->rows()->firstWhere('path', 'products/bomba.png');
        $this->get(route('admin.gallery-v2.show', $row['id']))->assertOk()->assertSee('Bomba dosificadora')->assertSee('Orden 3')->assertSee('Fuera de la biblioteca')
            ->assertSee(route('admin.products-v2.show', $p->id));
        $this->get(route('admin.gallery-v2.show', 987654))->assertNotFound();
        $this->del([$row['id']], 'bomba.png')->assertStatus(422);
        $this->assertDatabaseHas('product_images', ['image_url' => 'products/bomba.png']);
    }

    public function test_eliminar_borra_registro_y_archivo_solo_si_nadie_la_usa(): void
    {
        $full = $this->file('uploads/gv2-test-libre.jpg');
        $g = $this->img('uploads/gv2-test-libre.jpg', 'libre.jpg');

        $this->postJson(route('admin.gallery-v2.dependencies'), ['ids' => [$g->id]])->assertOk()->assertJsonPath('confirm', 'libre.jpg')->assertJsonPath('items.0.blockers', []);
        $this->del([$g->id], 'otra')->assertStatus(422);
        $this->assertFileExists($full);
        $this->del([$g->id], 'libre.jpg')->assertOk()->assertJsonPath('message', 'Imagen eliminada.');
        $this->assertDatabaseMissing('gallery_images', ['id' => $g->id]);
        $this->assertFileDoesNotExist($full);
    }

    public function test_no_elimina_imagenes_en_uso_en_ningun_lugar(): void
    {
        $p = $this->makeProduct(['name' => 'Con descripción', 'description' => '<img src="/media/uploads/gv2-texto.jpg">']);
        $papelera = $this->makeProduct(['name' => 'Borrado']);
        ProductImage::create(['product_id' => $papelera->id, 'image_url' => 'uploads/gv2-papelera.jpg', 'sort_order' => 1]);
        $papelera->delete();
        DB::table('payment_methods')->insert(['name' => 'Tarjeta', 'type' => 'card', 'logo_url' => 'https://ejemplo.mx/media/uploads/gv2-pago.jpg', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('category_sections')->insert(['category_id' => $p->category_id, 'type' => 'banner', 'config' => json_encode(['img' => '/media/uploads/gv2-bloque.jpg']), 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);

        foreach (['gv2-texto', 'gv2-papelera', 'gv2-pago', 'gv2-bloque'] as $n) {
            $full = $this->file("uploads/$n.jpg");
            $g = $this->img("uploads/$n.jpg", "$n.jpg");
            $this->assertNotEmpty($this->postJson(route('admin.gallery-v2.dependencies'), ['ids' => [$g->id]])->json('items.0.blockers'), $n);
            $this->del([$g->id], "$n.jpg")->assertStatus(422);
            $this->assertDatabaseHas('gallery_images', ['id' => $g->id]);
            $this->assertFileExists($full);
        }

        $libre = $this->img('uploads/gv2-nada.jpg', 'nada.jpg');
        $this->del([$libre->id, $g->id])->assertOk()->assertJsonPath('deleted', [$libre->id])->assertJsonPath('skipped.0.id', $g->id);
    }

    public function test_subir_y_no_repetir(): void
    {
        $this->get(route('admin.gallery-v2.create'))->assertOk()->assertSee('Subir a la biblioteca');
        $this->postJson(route('admin.gallery-v2.store'), [])->assertStatus(422);
        $this->postJson(route('admin.gallery-v2.store'), ['files' => [UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')]])->assertStatus(422);

        $src = tempnam(sys_get_temp_dir(), 'gv');
        $im = imagecreatetruecolor(60, 40);
        for ($i = 0; $i < 200; $i++) {
            imagesetpixel($im, random_int(0, 59), random_int(0, 39), random_int(0, 0xffffff));
        }
        imagepng($im, $src);
        $this->files[] = $src;
        $up = fn () => $this->post(route('admin.gallery-v2.store'), ['files' => [new UploadedFile($src, 'foto.png', 'image/png', null, true)]], ['Accept' => 'application/json']);

        copy($src, $src . '2');
        $res = $up()->assertOk();
        $g = GalleryImage::latest('id')->first();
        $this->files[] = UploadPath::full($g->path);
        $this->assertSame(route('admin.gallery-v2.show', $g->id), $res->json('redirect'));
        $this->assertSame('foto.png', $g->original_name);
        rename($src . '2', $src);
        $again = $up()->assertOk();
        $this->files[] = UploadPath::full(GalleryImage::latest('id')->first()->path);
        $this->assertSame(1, GalleryImage::count());
        $this->assertSame(1, $again->json('repeated'));
        $this->assertSame(1, $this->rows()->count());

        $this->getJson(route('admin.gallery-v2.detail', ['path' => $g->path]))->assertOk()->assertJsonPath('size', fn ($s) => str_ends_with((string) $s, 'KB'));
        $this->getJson(route('admin.gallery-v2.detail', ['path' => '../.env']))->assertJsonPath('size', null);
    }

    public function test_permisos(): void
    {
        $role = Role::create(['name_role' => 'Ventas', 'name_role_es' => 'Ventas']);
        $this->actingAs(User::create(['first_name' => 'V', 'last_name' => 'T', 'position' => 'V', 'phone' => '5555555556', 'email' => 'v@example.com', 'password' => bcrypt('x'),
            'status' => 'active', 'rfc' => 'XAXX010101001', 'role_id' => $role->id]));
        $g = $this->img('uploads/x.jpg', 'x.jpg');
        $this->getJson(route('admin.gallery-v2.data'))->assertForbidden();
        $this->del([$g->id], 'x.jpg')->assertForbidden();
        $this->assertDatabaseHas('gallery_images', ['id' => $g->id]);
    }

    public function test_no_borra_una_imagen_usada_en_los_ajustes(): void
    {
        $g = \App\Models\GalleryImage::create(['path' => 'uploads/logo-ajuste.png', 'original_name' => 'logo-ajuste.png']);
        \App\Models\Setting::set('prueba.logo', '/media/uploads/logo-ajuste.png');
        $dep = $this->postJson(route('admin.gallery-v2.dependencies'), ['ids' => [$g->id]])->assertOk();
        $this->assertStringContainsString('Ajuste del sitio «prueba.logo»', $dep->json('items.0.blockers.0'));
        $this->deleteJson(route('admin.gallery-v2.destroy'), ['ids' => [$g->id], 'confirm' => 'logo-ajuste.png'])->assertStatus(422);
        $this->assertNotNull($g->fresh());
    }
}
