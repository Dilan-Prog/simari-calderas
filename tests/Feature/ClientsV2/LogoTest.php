<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Logo del cliente: subir, cambiar, quitar y permisos. */
class LogoTest extends TestCase
{
    use ClientsV2Helpers;
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        \Illuminate\Support\Facades\Cache::flush();
        Setting::set('ui.sap_clients', '1');
        $this->dir = storage_path('framework/testing/logos-' . uniqid());
        File::makeDirectory($this->dir, 0755, true);
        config(['uploads.base_path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function files(): int
    {
        return count(glob($this->dir . '/uploads/customer-logos/*'));
    }

    private function png(string $name = 'logo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    }

    public function test_subir_cambiar_y_quitar(): void
    {
        $c = $this->makeCustomer(['updated_at' => now()->subDay()]);
        $stamp = $c->fresh()->updated_at->timestamp;
        $this->actingAs($this->makeAdmin());

        $url = $this->post(route('admin.clients-v2.logo.store', $c), ['logo' => $this->png()], ['Accept' => 'application/json'])->assertOk()->json('url');
        $this->assertSame(1, $this->files());
        $this->assertSame($stamp, $c->fresh()->updated_at->timestamp);
        $this->get($url)->assertOk();
        $this->get(route('admin.clients-v2.show', $c))->assertOk()->assertSee($url)->assertDontSee('clfLogoFile');
        $this->get(route('admin.clients-v2.show', [$c, 'modo' => 'editar']))->assertOk()->assertSee('clfLogoFile');

        $this->post(route('admin.clients-v2.logo.store', $c), ['logo' => $this->png()], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, $this->files());

        $this->deleteJson(route('admin.clients-v2.logo.destroy', $c))->assertOk();
        $this->assertNull($c->fresh()->logo_url);
        $this->assertSame(0, $this->files());
        $this->get(route('admin.clients-v2.create'))->assertOk();
    }

    public function test_rechaza_otros_archivos_y_sin_permiso(): void
    {
        $c = $this->makeCustomer();
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>');
        file_put_contents($this->dir . '/falso', '<?php echo 1;');
        $php = new UploadedFile($this->dir . '/falso', 'logo.png', 'image/png', null, true); // archivo real: el tipo sale del contenido
        $this->actingAs($this->makeAdmin());
        foreach ([$svg, $php, null] as $file) {
            $this->post(route('admin.clients-v2.logo.store', $c), ['logo' => $file], ['Accept' => 'application/json'])->assertStatus(422);
        }
        $this->actingAs($this->userWith([['clients', 'view'], ['clients-v2', 'view']]))
            ->post(route('admin.clients-v2.logo.store', $c), ['logo' => $this->png()], ['Accept' => 'application/json'])->assertForbidden();
        $this->assertSame(0, $this->files());
    }

    public function test_al_eliminar_el_cliente_se_borra_su_logo(): void
    {
        $c = $this->makeCustomer();
        $this->actingAs($this->makeAdmin())->post(route('admin.clients-v2.logo.store', $c), ['logo' => $this->png()], ['Accept' => 'application/json'])->assertOk();
        $c->fresh()->delete();
        $this->assertSame(0, $this->files());
    }
}
