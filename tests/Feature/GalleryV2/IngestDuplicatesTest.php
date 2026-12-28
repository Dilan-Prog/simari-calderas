<?php

namespace Tests\Feature\GalleryV2;

use App\Services\ImagePerceptualHashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Al subir una imagen solo se reutiliza otra ya guardada si de verdad se ven iguales. */
class IngestDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/dups-' . uniqid());
        File::makeDirectory($this->dir . '/uploads', 0755, true);
        config(['uploads.base_path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** Logo de prueba: barras de un color sobre un fondo (null = transparente). */
    private function logo(string $name, array $ink, ?array $bg, bool $jpg = false): string
    {
        $im = imagecreatetruecolor(300, 120);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        imagefill($im, 0, 0, $bg ? imagecolorallocate($im, ...$bg) : imagecolorallocatealpha($im, 0, 0, 0, 127));
        foreach ([20, 90, 200] as $i => $x) {
            imagefilledrectangle($im, $x, 20 + $i * 10, $x + 40, 100, imagecolorallocate($im, ...$ink));
        }
        $path = $this->dir . '/uploads/' . $name;
        $jpg ? imagejpeg($im, $path, 70) : imagepng($im, $path);

        return $path;
    }

    public function test_solo_reutiliza_la_que_se_ve_igual(): void
    {
        $svc = app(ImagePerceptualHashService::class);
        $svc->getOrRefresh('uploads/azul.png', $this->logo('azul.png', [20, 60, 180], [255, 255, 255]));
        $svc->getOrRefresh('uploads/lisa.png', $this->logo('lisa.png', [30, 140, 70], [30, 140, 70]));

        $this->assertSame('uploads/azul.png', $svc->findNearDuplicateUrl($this->logo('otra.jpg', [20, 60, 180], [255, 255, 255], true)), 'La misma en JPG sí se reutiliza');
        $this->assertNull($svc->findNearDuplicateUrl($this->logo('rojo.png', [190, 30, 30], [255, 255, 255])), 'Mismo dibujo en otro color');
        $this->assertNull($svc->findNearDuplicateUrl($this->logo('blanco.png', [255, 255, 255], null)), 'Transparente contra una lisa');
    }
}
