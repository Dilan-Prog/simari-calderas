<?php

namespace Tests\Feature\DealsV2;

use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\Pipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Negocios v2 · ayuda de valores F4 (misma forma que Productos v2: {columns, rows, createFields, meta}). */
class ValueHelpTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
    }

    private function f4(string $entity, array $q = [])
    {
        return $this->getJson('/admin/negocios-v2/f4/' . $entity . ($q ? '?' . http_build_query($q) : ''));
    }

    public function test_entidad_desconocida_da_404_y_sin_interruptor_tambien(): void
    {
        $this->f4('productos')->assertNotFound();
        \App\Models\Setting::set('ui.sap_deals', '0');
        $this->resetSettingCache();
        $this->f4('pipelines')->assertNotFound();
    }

    public function test_pipelines_solo_de_negocios_y_etapas_del_pipeline(): void
    {
        [$p, $s] = $this->makePipeline('Ventas directas');
        Pipeline::create(['name' => 'Embudo WhatsApp', 'channel' => 'whatsapp', 'is_active' => true]);

        $res = $this->f4('pipelines')->assertOk()->assertJsonStructure(['columns', 'rows', 'meta']);
        $this->assertSame(['Ventas directas'], collect($res->json('rows'))->pluck('label')->all());

        $st = $this->f4('stages', ['pipeline_id' => $p->id])->assertOk();
        $this->assertSame('Prospecto · 10 %', $st->json('rows.0.label'));
        $this->assertSame('won', $st->json('rows.3.kind'));
        $this->assertCount(5, $st->json('rows'));
        $this->assertCount(0, $this->f4('stages')->json('rows'));
    }

    public function test_catalogos_fijos(): void
    {
        $this->assertSame(config('deals.lost_reasons'), collect($this->f4('lost-reasons')->json('rows'))->pluck('id')->all());
        $this->assertSame(['MXN', 'USD'], collect($this->f4('currencies')->json('rows'))->pluck('id')->all());
        $this->assertSame(['open', 'won', 'lost'], collect($this->f4('statuses')->json('rows'))->pluck('id')->all());
        $this->assertNotEmpty($this->f4('owners')->json('rows'));
        $this->f4('tags')->assertOk();
    }

    public function test_clientes_busca_sin_acentos_por_nombre_empresa_correo_telefono_y_rfc(): void
    {
        $a = $this->makeCustomer(['first_name' => 'Gabriela', 'company' => 'Lácteos del Bajío', 'email' => 'compras@lacteos.mx', 'phone' => '4773901244']);
        $a->forceFill(['rfc' => 'LBA010101AB1'])->save();
        $this->makeCustomer(['first_name' => 'José', 'company' => 'Hotel Sierra Azul', 'email' => 'jose@hotel.mx', 'phone' => '5551112222']);

        $ids = fn ($q) => collect($this->f4('customers', ['q' => $q])->assertOk()->json('rows'))->pluck('id')->map(fn ($v) => (int) $v)->all();

        $this->assertSame([$a->id], $ids('lacteos bajio'));
        $this->assertSame([$a->id], $ids('compras@lacteos'));
        $this->assertSame([$a->id], $ids('390 1244'));
        $this->assertSame([$a->id], $ids('lba010101'));
        $this->assertCount(1, $ids('jose'));
        $this->assertCount(2, $ids(''));
    }

    public function test_clientes_pagina_de_50(): void
    {
        for ($i = 0; $i < 55; $i++) {
            $this->makeCustomer(['company' => 'Empresa ' . $i]);
        }
        $res = $this->f4('customers')->assertOk();
        $this->assertCount(50, $res->json('rows'));
        $this->assertSame(55, $res->json('meta.total'));
        $this->assertCount(5, $this->f4('customers', ['page' => 2])->json('rows'));
        $this->assertNotEmpty($res->json('createFields'));
    }

    public function test_crear_cliente_en_linea_y_deduplica(): void
    {
        $res = $this->postJson('/admin/negocios-v2/f4/customers', ['name' => 'Gabriela Ortiz', 'company' => 'Lácteos del Bajío', 'email' => 'gaby@lacteos.mx', 'phone' => '477 390 1244']);
        $res->assertCreated()->assertJsonPath('row.linked', false);
        $c = Customer::where('email', 'gaby@lacteos.mx')->first();
        $this->assertNotNull($c);
        $this->assertSame('Lácteos del Bajío', $c->company);

        $again = $this->postJson('/admin/negocios-v2/f4/customers', ['name' => 'Otra persona', 'phone' => '4773901244']);
        $again->assertOk()->assertJsonPath('row.id', $c->id)->assertJsonPath('row.linked', true);
        $this->assertStringContainsString('Se ligó al cliente existente', $again->json('message'));
        $this->assertSame(1, Customer::count());

        $this->postJson('/admin/negocios-v2/f4/customers', ['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/admin/negocios-v2/f4/stages', ['name' => 'x'])->assertStatus(405);
    }

    public function test_crear_cliente_requiere_permiso(): void
    {
        $this->actingAs($this->userWith([['deals', 'view'], ['deals-v2', 'view']]));
        $this->postJson('/admin/negocios-v2/f4/customers', ['name' => 'X'])->assertForbidden();
    }

    public function test_contactos_del_cliente(): void
    {
        $c = $this->makeCustomer();
        $o = $this->makeCustomer();
        CustomerContact::create(['customer_id' => $c->id, 'name' => 'Ing. Saúl Herrera', 'position' => 'Jefe de mantenimiento', 'email' => 'm@x.mx']);
        CustomerContact::create(['customer_id' => $o->id, 'name' => 'Ajeno']);

        $rows = $this->f4('contacts', ['customer_id' => $c->id])->assertOk()->json('rows');
        // El cliente ya trae su contacto principal (espejo de sus datos, Clientes v2) y el que se agregó.
        $labels = collect($rows)->pluck('label')->all();
        $this->assertContains('Ing. Saúl Herrera', $labels);
        $this->assertNotContains('Ajeno', $labels);
        $this->assertSame('Jefe de mantenimiento', collect($rows)->firstWhere('label', 'Ing. Saúl Herrera')['position']);
        $this->assertCount(0, $this->f4('contacts')->json('rows'));
    }
}
