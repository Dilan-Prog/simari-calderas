<?php

namespace Tests\Feature\Shop;

use App\Models\Brand;
use App\Models\Products;
use App\Models\Setting;
use App\Support\Brochures\Brochure;
use App\Support\Brochures\Canvas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Folletos por marca (/folletos): se arman con los productos públicos, el precio y el logo que tenga la tienda. */
class BrochuresTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private string $uploads;
    private string $oldStorage;
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploads = str_replace('\\', '/', storage_path('framework/testing/fol-up-' . uniqid()));
        $this->oldStorage = storage_path();
        $this->storage = str_replace('\\', '/', storage_path('framework/testing/fol-st-' . uniqid()));
        File::ensureDirectoryExists($this->uploads . '/uploads');
        File::ensureDirectoryExists($this->storage . '/app');
        File::ensureDirectoryExists($this->storage . '/framework/views');
        config(['uploads.base_path' => $this->uploads]);
        $this->app->useStoragePath($this->storage);
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->oldStorage);
        File::deleteDirectory($this->uploads);
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    private function image(string $name, int $bg, int $fg = 0x3366aa): string
    {
        $im = imagecreatetruecolor(200, 200);
        imagefill($im, 0, 0, $bg);
        imagefilledrectangle($im, 60, 40, 140, 160, $fg);
        imagejpeg($im, $this->uploads . '/uploads/' . $name);

        return 'uploads/' . $name;
    }

    private function rinnai(array $extra = []): Brand
    {
        return Brand::create($extra + ['name' => 'Rinnai', 'slug' => 'rinnai', 'is_active' => true, 'logo_url' => $this->image('logo.jpg', 0xffffff, 0xcc0000)]);
    }

    private function item(Brand $b, string $name, array $extra = []): Products
    {
        return $this->makeProduct($extra + ['brand_id' => $b->id, 'name' => $name]);
    }

    private function pages(): array
    {
        return $this->getJson('/folletos/rinnai/hojas')->assertOk()->json();
    }

    public function test_without_products_there_is_no_brochure(): void
    {
        $this->get('/folletos')->assertOk()->assertSee('no hay folletos');
        $this->rinnai();
        $this->get('/folletos/rinnai')->assertNotFound();
        $this->getJson('/folletos/rinnai/hojas')->assertNotFound();
        $this->get('/folletos/rinnai/pdf')->assertNotFound();
    }

    public function test_page_menu_and_viewer_data(): void
    {
        $this->item($this->rinnai(), 'CALENTADOR RINNAI REU-13 GAS LP', ['sku' => 'ALMC-1', 'price' => 7320]);
        $this->get('/folletos')->assertOk()->assertSee('Catálogo Rinnai ' . now()->year)->assertSee('/folletos/rinnai/pdf')->assertSee('>Folletos</a>', false);
        $this->get('/folletos/rinnai?pagina=4')->assertOk();
        $this->get('/folletos/nadie')->assertNotFound();

        $d = $this->pages();
        $this->assertSameSize($d['pages'], $d['text']);
        $all = implode(' ', $d['text']);
        $this->assertStringContainsString('$7,320', $all);
        $this->assertStringContainsString('ALMC-1', $all);
        $this->assertStringContainsString('Catálogo ' . now()->year, $d['text'][0]);
        $this->assertStringContainsString('Los precios pueden cambiar sin previo aviso', end($d['text']));
        $this->assertStringNotContainsStringIgnoringCase('garantía', $all);
        $this->assertStringNotContainsString(Canvas::TOKEN, implode('', $d['pages']));
        // Las secciones sin productos no salen ni en el índice.
        $this->assertStringNotContainsString('Masster System', $all);
        $this->assertStringContainsString('Serie Comfort', $d['text'][1]);

        preg_match('~/folletos/img/[a-f0-9]{32}\.(?:jpg|png)~', $d['pages'][0], $m);
        $this->get($m[0])->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
        $this->get('/folletos/img/..%2F..%2F.env')->assertNotFound();
    }

    public function test_every_public_product_appears_and_hidden_ones_do_not(): void
    {
        $b = $this->rinnai();
        foreach (['CALENTADOR REU-9 GAS LP', 'CALENTADOR RACK TYPE-RS07 EXTERIOR GAS NA', 'Equipo totalmente nuevo', 'CABLE PARA CASCADA 3 MTS', 'Calentador REU-50 GAS LP', 'EPower EPT-200-220', 'REM 199iP GAS LP INTERIOR'] as $i => $n) {
            $this->item($b, $n, ['sku' => "VIS-$i"]);
        }
        $this->item($b, 'Borrador REU-13', ['sku' => 'OCULTO-1', 'publish_on_website' => false]);
        $this->item($b, 'Inactivo REU-13', ['sku' => 'OCULTO-2', 'is_active' => false]);
        $all = implode(' ', $this->pages()['text']);
        for ($i = 0; $i < 7; $i++) {
            $this->assertStringContainsString("VIS-$i", $all);
        }
        $this->assertStringNotContainsString('OCULTO', $all);
    }

    public function test_long_families_keep_every_model(): void
    {
        $b = $this->rinnai();
        for ($i = 0; $i < 9; $i++) {
            $this->item($b, "CALENTADOR REU-13 GAS LP v$i", ['sku' => "REU13-$i-X"]);
            $this->item($b, "RACK TYPE-RS02 INTERIOR GAS LP v$i", ['sku' => "RS02-$i-X"]);
            $this->item($b, "CXP 199 v$i", ['sku' => "CXP-$i-X"]);
        }
        $all = implode(' ', $this->pages()['text']);
        for ($i = 0; $i < 9; $i++) {
            foreach (['REU13', 'RS02', 'CXP'] as $k) {
                $this->assertStringContainsString("$k-$i-X", $all);
            }
        }
    }

    public function test_changes_in_the_store_refresh_it(): void
    {
        $b = $this->rinnai();
        $p = $this->item($b, 'CALENTADOR REU-13 GAS LP', ['price' => 7320]);
        $v1 = $this->pages();
        $this->assertSame($v1['version'], $this->pages()['version']);

        $p->update(['price' => 8000]);
        $v2 = $this->pages();
        $this->assertNotSame($v1['version'], $v2['version']);
        $this->assertStringContainsString('$8,000', implode(' ', $v2['text']));

        $b->update(['logo_url' => $this->image('logo2.jpg', 0xffffff, 0x0000cc)]);
        $v3 = $this->pages();
        $this->assertNotSame($v2['pages'][0], $v3['pages'][0]);

        $this->item($b, 'Producto recién agregado', ['sku' => 'NUEVO-9']);
        $this->assertStringContainsString('NUEVO-9', implode(' ', $this->pages()['text']));
    }

    public function test_usd_products_use_the_store_price(): void
    {
        Setting::updateOrCreate(['key' => 'ecommerce.usd_to_mxn_rate'], ['value' => '20', 'group' => 'ecommerce', 'type' => 'text']);
        $p = $this->item($this->rinnai(), 'CALENTADOR REU-13 GAS LP', ['price' => 100, 'currency' => 'USD']);
        $this->assertStringContainsString(Canvas::money($p->fresh()->base_price), implode(' ', $this->pages()['text']));
    }

    public function test_pdf_downloads_once_generated(): void
    {
        $this->item($this->rinnai(), 'CALENTADOR REU-13 GAS LP <script>alert(1)</script>', ['cover_image_url' => $this->image('p.jpg', 0xffffff)]);
        $r = $this->get('/folletos/rinnai/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('Catalogo-Rinnai-' . now()->year . '-Equiterm.pdf');
        $this->assertStringStartsWith('%PDF', file_get_contents($r->baseResponse->getFile()->getPathname()));
        $this->assertStringNotContainsString('<script', implode('', $this->pages()['pages']));
        $f = Brochure::find('rinnai')->pdf();
        $t = filemtime($f);
        $this->assertSame($t, filemtime(Brochure::find('rinnai')->pdf()));
    }

    public function test_photo_with_black_background_is_rejected_and_side_bars_are_trimmed(): void
    {
        $im = imagecreatetruecolor(200, 200);
        imagefilledellipse($im, 100, 100, 120, 150, 0xdddddd);
        imagejpeg($im, $black = $this->uploads . '/uploads/black.jpg');
        $this->assertNull(Canvas::photo($black, 620, null, true, true, true));
        $im = imagecreatetruecolor(300, 200);
        imagefilledrectangle($im, 50, 0, 249, 199, 0xffffff);
        imagefilledrectangle($im, 120, 50, 180, 150, 0xaa3333);
        imagepng($im, $this->uploads . '/uploads/bars.png');
        $n = Canvas::photo($this->uploads . '/uploads/bars.png', 620, null, true, false, true);
        [$w, $h] = getimagesize(Canvas::dir('img') . '/' . $n);
        $this->assertLessThan(90, $w);
        $this->assertLessThan(130, $h);
    }

    /** Las hojas usan :host{all:initial}: si no heredan visibility, al cerrar el visor siguen encima y bloquean los menús. */
    public function test_closed_viewer_does_not_cover_the_page(): void
    {
        $css = file_get_contents(public_path('css/frontend/folletos.css'));
        $this->assertMatchesRegularExpression('/\.fol-host\{[^}]*visibility:inherit;pointer-events:inherit/', $css);
    }
}
