<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Customer;
use App\Models\Setting;
use App\Support\ClientCatalogs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Agregar y renombrar opciones de «¿Cómo nos conoció?» desde la ayuda F4. */
class ClientSourcesTest extends TestCase
{
    use ClientsV2Helpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettings();
        Setting::set('ui.sap_clients', '1');
    }

    protected function tearDown(): void
    {
        $this->resetSettings(); // la caché estática vive entre pruebas
        parent::tearDown();
    }

    private function resetSettings(): void
    {
        (new \ReflectionClass(Setting::class))->setStaticPropertyValue('cache', []);
        \Illuminate\Support\Facades\Cache::flush();
    }

    public function test_agregar_renombrar_y_usar_una_opcion(): void
    {
        $this->actingAs($this->makeAdmin());
        $code = $this->postJson(route('admin.clients-v2.f4.store', 'src'), ['name' => ' Feria  Industrial '])->assertCreated()->assertJsonPath('row.label', 'Feria Industrial')->json('row.id');
        $this->assertSame('feria_industrial', $code);

        $form = ['name' => 'Ana L', 'company' => 'ACME', 'phone' => '4491112233', 'src' => $code, 'status' => 'active', 'same' => true];
        $id = $this->postJson(route('admin.clients-v2.store'), $form)->assertCreated()->json('id');
        $this->assertSame($code, Customer::find($id)->source);

        $this->putJson(route('admin.clients-v2.f4.src.update', $code), ['name' => 'Expo León'])->assertOk();
        $this->putJson(route('admin.clients-v2.f4.src.update', 'campaña'), ['name' => 'Publicidad'])->assertOk();
        $this->assertSame('Expo León', ClientCatalogs::sourceLabel($code));
        $this->assertSame('Publicidad', ClientCatalogs::sourceLabel('campaña'));
        $this->assertSame($code, Customer::find($id)->source);

        $this->getJson(route('admin.clients-v2.f4', 'src'))->assertOk()->assertJsonPath('allowCreate', true)->assertJsonFragment(['label' => 'Expo León']);
        $this->getJson(route('admin.clients-v2.data', ['src' => $code]))->assertOk()->assertJsonCount(1, 'rows');
        $this->get(route('admin.clients-v2.show', $id))->assertOk()->assertSee('Expo León');
        $this->get(route('admin.clients.index', ['clasica' => 1]))->assertOk()->assertSee('Expo León');
    }

    public function test_rechaza_repetidas_vacias_y_sin_permiso(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->postJson(route('admin.clients-v2.f4.store', 'src'), ['name' => 'whatsapp'])->assertStatus(422)->assertJsonPath('errors.name.0', 'Ya existe la opción «WhatsApp».');
        $this->postJson(route('admin.clients-v2.f4.store', 'src'), ['name' => ''])->assertStatus(422);
        $this->postJson(route('admin.clients-v2.f4.store', 'src'), ['name' => '2026'])->assertCreated()->assertJsonPath('row.id', 'op_2026');
        $this->putJson(route('admin.clients-v2.f4.src.update', 'nada'), ['name' => 'X'])->assertNotFound();
        $this->postJson(route('admin.clients-v2.f4.store', 'doc'), ['name' => 'X'])->assertStatus(405);

        $reader = $this->userWith([['clients', 'view'], ['clients-v2', 'view']]);
        $this->actingAs($reader)->getJson(route('admin.clients-v2.f4', 'src'))->assertOk()->assertJsonMissingPath('allowCreate');
        $this->postJson(route('admin.clients-v2.f4.store', 'src'), ['name' => 'Otra'])->assertForbidden();
        $this->putJson(route('admin.clients-v2.f4.src.update', 'web'), ['name' => 'Otra'])->assertForbidden();
    }
}
