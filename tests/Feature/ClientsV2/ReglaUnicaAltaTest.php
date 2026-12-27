<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Customer;
use App\Models\Lead;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Regla pareja: en Clientes, Cotizaciones y las bandejas solo el nombre es indispensable (sin teléfono, correo ni empresa). */
class ReglaUnicaAltaTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableClientsV2();
        \App\Models\Setting::set('ui.sap_quotes', '1');
    }

    private function assertSoloNombre(Customer $c): void
    {
        $this->assertSame('Ing. Luis Rodríguez', $c->fullName());
        $this->assertNull($c->email);
        $this->assertSame('', (string) $c->phone);
        $this->assertSame('', (string) $c->company);
    }

    public function test_ficha_de_clientes(): void
    {
        $r = $this->actingAs($this->makeAdmin())->postJson(route('admin.clients-v2.store'), ['name' => 'Ing. Luis Rodríguez', 'src' => 'correo', 'status' => 'active']);
        $r->assertCreated();
        $this->assertSoloNombre(Customer::latest('id')->first());
    }

    public function test_cotizaciones(): void
    {
        $this->actingAs($this->makeAdmin())->postJson(route('admin.quotes-v2.f4.store', 'customers'), ['full_name' => 'Ing. Luis Rodríguez'])->assertCreated();
        $this->assertSoloNombre(Customer::latest('id')->first());
        $this->postJson(route('admin.quotes-v2.f4.store', 'customers'), ['company' => 'ELIS, S.A. de C.V.'])->assertStatus(422)->assertJsonValidationErrors('full_name');
    }

    public function test_alta_clasica(): void
    {
        $this->actingAs($this->makeAdmin())->post(action([\App\Http\Controllers\Backend\ClientManageController::class, 'store']), ['full_name' => 'Luis Rodríguez', 'source' => 'admin', 'status' => 'active'])->assertSessionHasNoErrors();
        $c = Customer::latest('id')->first();
        $this->assertSame('Luis', $c->first_name);
        $this->assertSame('', $c->phone);
    }

    public function test_bandeja_de_leads_y_su_conversion(): void
    {
        $lead = Lead::create(['source' => 'correo', 'status' => 'nuevo', 'contact_name' => 'Ing. Luis Rodríguez']);
        $c = app(LeadService::class)->convertToCustomer($lead);
        $this->assertSoloNombre($c);
        $this->assertSame('correo', $c->source);

        $otro = Lead::create(['source' => 'whatsapp', 'status' => 'nuevo', 'contact_name' => 'X']);
        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-inbox.customer.store', $otro), ['full_name' => 'Ing. Luis Rodríguez'])->assertOk();
        $this->assertSoloNombre(Customer::latest('id')->first());
    }

    public function test_un_cliente_que_vino_de_un_lead_se_puede_editar_sin_telefono(): void
    {
        $c = $this->makeCustomer(['phone' => '', 'company' => '', 'source' => 'lead:correo']);
        $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.show', $c) . '?modo=editar')->assertOk()->assertDontSee('lead:correo');
        $src = \App\Services\Customers\ClientV2Form::values($c)['src'];
        $this->putJson(route('admin.clients-v2.update', $c), ['name' => 'Ing. Luis Rodríguez', 'email' => 'luis@elis.test', 'src' => $src, 'status' => 'active'])->assertOk();
        $this->assertSame('correo', $c->fresh()->source);
        $this->assertSame('luis@elis.test', $c->fresh()->email);
    }
}
