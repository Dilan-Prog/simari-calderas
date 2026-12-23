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

    private function brand(string $name, ?string $slug = null): Brand
    {
        return Brand::create(['name' => $name, 'slug' => $slug ?? \Illuminate\Support\Str::slug($name), 'is_active' => true, 'logo_url' => $this->image(uniqid() . '.jpg', 0xffffff, random_int(0, 0xffff))]);
    }

    private function pages(string $slug = 'rinnai'): array
    {
        return $this->getJson("/folletos/$slug/hojas")->assertOk()->json();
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

    public function test_masstercal_shows_every_model_and_no_warranty(): void
    {
        $b = $this->brand('Masstercal');
        $names = ['Calentador LC II 650-CR EI/IO GAS LP ALTURA DE 0-800 MSNM', 'LC II 750 EI/IO SMART', 'LC IV 3000-CF/IO', 'AFJ II 650-CR EI/IO GAS LP', 'Bomba de calor BCP 110', 'Bomba de Calor BCP 50', 'Bomba de calor BCP 200', 'Calentador Masstercal E Solar 150', 'Equipo desconocido'];
        foreach ([100, 200, 300, 400, 500] as $c) {
            foreach (['Gas LP -800', 'Gas LP + 800', 'Gas Natural -800', 'Gas Natural +800msnm'] as $g) {
                $names[] = "MINIMASSTER PRO MMS-II $c EI-D (I.TIRO) $g";
            }
        }
        for ($i = 0; $i < 14; $i++) {
            $names[] = "LC IV 90$i-CF/IO";
        }
        foreach ($names as $i => $n) {
            $this->item($b, $n, ['sku' => "MC-$i-X", 'seo_description' => "$n con 5 años de garantía."]);
        }
        $all = implode(' ', $this->pages('masstercal')['text']);
        foreach (array_keys($names) as $i) {
            $this->assertStringContainsString("MC-$i-X", $all, $names[$i]);
        }
        $this->assertDoesNotMatchRegularExpression('/garant[ií]a/iu', $all);
    }

    public function test_aquaplus_merges_repeated_models_and_keeps_every_sku(): void
    {
        $b = $this->brand('Aquaplus');
        $this->item($b, 'LPF-09 AQT-56SE', ['sku' => 'ALMC-9001', 'price' => 9700]);
        $this->item($b, 'FILTRO AQUAPLUS LPF 09 AQT56SE', ['sku' => 'ALMC-9002', 'price' => 9700]);
        foreach (['TXF 09 1”', 'CAF-48 WS3', 'SF-90 AQT-275', 'SF-TWIN-60 WS 1 EE', '4-SS/UV - S/G 15 LPM', 'Tanque especial'] as $i => $n) {
            $this->item($b, $n, ['sku' => 'ALMC-91' . $i . '0']);
        }
        for ($i = 0; $i < 45; $i++) {
            $this->item($b, "SF $i 1.5”", ['sku' => sprintf('ALMC-8%03d', $i), 'price' => 1000 + $i]);
        }
        $all = implode(' ', $this->pages('aquaplus')['text']);
        $this->assertMatchesRegularExpression('/ALMC-900[12] y 900[12]/', $all);
        for ($i = 0; $i < 45; $i++) {
            $this->assertStringContainsString(sprintf('ALMC-8%03d', $i), $all);
        }
        for ($i = 0; $i < 6; $i++) {
            $this->assertStringContainsString("ALMC-91{$i}0", $all);
        }
    }

    public function test_general_uses_live_prices_and_every_brand_logo(): void
    {
        $r = $this->rinnai();
        $p = $this->item($r, 'CALENTADOR REU-9 GAS LP', ['price' => 4340]);
        $this->item($this->brand('Masstercal'), 'MINIMASSTER PRO MMS-II 100 EI-D Gas LP -800', ['price' => 67020]);
        $this->item($this->brand('Aquaplus'), 'LPF-09 AQT-56SE', ['price' => 9700]);
        $h = $this->brand('Honeywell');
        $this->item($h, 'Pressuretrol Honeywell L404F1102', ['price' => 5818]);
        $this->item($this->brand('mcdonnell & miller'), '157S Control de Nivel McDonnell & Miller', ['price' => 44192]);
        $this->item($this->brand('Industrias Mass'), 'SF-60 AQT-56', ['price' => 19560]);
        $d = $this->pages('general');
        $all = implode(' ', $d['text']);
        foreach (['$4,340', '$67,020', '$9,700', '$5,818', '$44,192', '$19,560', 'Servicios industriales'] as $t) {
            $this->assertStringContainsString($t, $all);
        }
        $p->update(['price' => 4999]);
        $this->assertStringContainsString('$4,999', implode(' ', $this->pages('general')['text']));
        $v = $this->pages('general')['version'];
        $h->update(['logo_url' => $this->image('otro.jpg', 0xffffff, 0x118811)]);
        $this->assertNotSame($v, $this->pages('general')['version']);

        $this->get('/folletos')->assertOk()->assertSeeInOrder(['Catálogo Rinnai', 'Catálogo MassterCal', 'Catálogo Aquaplus', 'Catálogo general']);
        foreach (['masstercal', 'aquaplus', 'general'] as $s) {
            $this->get("/folletos/$s/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
    }

    public function test_general_works_with_a_single_brand(): void
    {
        $this->item($this->brand('Honeywell'), 'Modutrol M7284A1004 Honeywell', ['price' => 15371]);
        $all = implode(' ', $this->pages('general')['text']);
        $this->assertStringContainsString('$15,371', $all);
        $this->assertStringNotContainsString('Rinnai en casa', $all);
        $this->get('/folletos/masstercal')->assertNotFound();
    }

    public function test_honeywell_and_mcdonnell_show_every_model(): void
    {
        $h = $this->brand('Honeywell');
        foreach (['Control de flama RM7890A1015 Honeywell', 'Pressuretrol L404F1102', 'Válvula de gas V5055A1020', 'Controlador DC1202-1000-1400', 'Módulo 900H01-0202', 'Variador MVH1004-0055-CMNGS-E0', 'Pieza desconocida'] as $i => $n) {
            $this->item($h, $n, ['sku' => "HW-$i-X"]);
        }
        for ($i = 0; $i < 60; $i++) {
            $this->item($h, "Controlador DC2800-CE-$i", ['sku' => "HD-$i-X"]);
        }
        $m = $this->brand('mcdonnell & miller', 'mcdonnell-&-miller');
        foreach (['157S Control de Nivel McDonnell & Miller', 'Interruptor de flujo FS8-W', 'Flotador SA150-11', 'Producto raro'] as $i => $n) {
            $this->item($m, $n, ['sku' => "MM-$i-X"]);
        }
        $all = implode(' ', $this->pages('honeywell')['text']);
        foreach ([...array_map(fn ($i) => "HW-$i-X", range(0, 6)), ...array_map(fn ($i) => "HD-$i-X", range(0, 59))] as $sku) {
            $this->assertStringContainsString($sku, $all);
        }
        $all = implode(' ', $this->pages('mcdonnell-miller')['text']);
        for ($i = 0; $i < 4; $i++) {
            $this->assertStringContainsString("MM-$i-X", $all);
        }
        foreach (['honeywell', 'mcdonnell-miller'] as $s) {
            $this->get("/folletos/$s/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
    }

    public function test_ecoflam_is_announced_until_it_has_products(): void
    {
        $this->item($this->rinnai(), 'CALENTADOR RINNAI REU-13 GAS LP');
        $this->get('/folletos')->assertOk()->assertSee('Ecoflam, próximamente')->assertSee('Preguntar por WhatsApp');
        $this->get('/folletos/ecoflam')->assertNotFound();

        $this->item($this->brand('Ecoflam'), 'Quemador de prueba', ['sku' => 'ECO-1']);
        $this->get('/folletos')->assertOk()->assertSee('Catálogo Ecoflam')->assertDontSee('Ecoflam, próximamente');
        $this->assertStringContainsString('ECO-1', implode(' ', $this->pages('ecoflam')['text']));
    }

    public function test_every_brochure_presents_equiterm(): void
    {
        $this->item($this->rinnai(), 'CALENTADOR RINNAI REU-13 GAS LP');
        foreach (['Masstercal' => 'LC IV 3000-CF/IO', 'Aquaplus' => 'LPF-09 AQT-56SE', 'Honeywell' => 'Pressuretrol L404F1102', 'McDonnell Miller' => '157S Control de Nivel'] as $b => $n) {
            $this->item($this->brand($b), $n);
        }
        foreach (['rinnai', 'masstercal', 'aquaplus', 'honeywell', 'mcdonnell-miller', 'general'] as $s) {
            $t = $this->pages($s)['text'];
            $this->assertStringContainsString('Venta, instalación y servicio', $t[0], $s);
            $this->assertStringContainsString('Quiénes somos y qué hacemos', $t[1], $s);
            $this->assertStringContainsString('Empresa mexicana con sede en Aguascalientes', $t[count($t) - 2], $s);
        }
    }
}
