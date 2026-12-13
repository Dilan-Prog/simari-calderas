<?php

namespace Tests\Feature\QuotesV2;

use App\Models\CustomerAddress;
use App\Models\CustomerContact;
use App\Models\Quote;
use App\Models\ServiceType;
use App\Services\QuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Guardado de la vista SAP: mismo store/update del módulo con JSON, campos nuevos, 409 y compatibilidad. */
class SaveTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_crear_por_json_guarda_borrador_con_los_campos_sap(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $contact = CustomerContact::create(['customer_id' => $c->id, 'name' => 'Ing. Rocío Medina', 'email' => 'rocio@lacteos.test']);
        $addr = CustomerAddress::create(['customer_id' => $c->id, 'label' => 'Planta León', 'address_line1' => 'Blvd. Torres Landa 1200', 'city' => 'León', 'state' => 'Guanajuato', 'postal_code' => '37500', 'country' => 'MX']);
        $type = ServiceType::create(['name' => 'Arranque de caldera', 'is_active' => true]);

        $r = $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, [
            'contact_id' => $contact->id, 'discount_percent' => 5, 'warranty' => '12 meses',
            'payment_terms' => '50% anticipo, 50% contra entrega', 'internal_notes' => 'Revisar margen con dirección',
            'notes' => 'Precios sujetos a cambio', 'cfdi_use' => 'G03', 'tax_regime' => '601', 'fiscal_zip' => '37500',
            'sat_payment_method' => 'PPD', 'sat_payment_form' => '99', 'credit_days' => 30, 'advance_percent' => 50,
            'shipping_method' => 'paqueteria', 'shipping_carrier' => 'Estafeta', 'shipping_address_id' => $addr->id, 'shipping_cost' => 850,
            'service_type_id' => $type->id, 'service_date' => '2026-12-20', 'service_time' => '09:30', 'service_duration' => '4 h',
            'technician_user_id' => $admin->id, 'service_address_id' => $addr->id,
        ]));

        $r->assertCreated()->assertJsonPath('ok', true)->assertJsonStructure(['id', 'quote_number', 'redirect', 'updated_at']);
        $q = Quote::findOrFail($r->json('id'));
        $this->assertSame('draft', $q->status);
        $this->assertSame($contact->id, $q->contact_id);
        $this->assertSame('12 meses', $q->warranty);
        $this->assertSame('Revisar margen con dirección', $q->internal_notes);
        $this->assertSame('G03', $q->cfdi_use);
        $this->assertSame(30, (int) $q->credit_days);
        $this->assertSame('Estafeta', $q->shipping_carrier);
        $this->assertSame('09:30', substr((string) $q->service_time, 0, 5));
        $this->assertSame('2026-12-20', $q->service_date->toDateString());
        $this->assertSame($type->id, $q->serviceType->id);
        $this->assertSame($admin->id, $q->technician->id);
        $this->assertStringContainsString('cotizaciones-v2', $r->json('redirect'));
    }

    public function test_sin_partidas_da_422_en_json(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['items_json' => '[]']))
            ->assertStatus(422)->assertJsonPath('errors.items_json.0', 'Debe agregar al menos un producto.');
        $this->assertSame(0, Quote::count());
    }

    public function test_catalogos_invalidos_se_rechazan(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['shipping_method' => 'cohete', 'sat_payment_method' => 'XXX']))
            ->assertStatus(422)->assertJsonValidationErrors(['shipping_method', 'sat_payment_method']);
    }

    public function test_actualizar_por_json_y_conflicto_409_si_otro_guardo_despues(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote([], $admin);
        $opened = $q->updated_at->toIso8601String();

        $this->travel(5)->seconds();
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($q->customer, ['warranty' => '6 meses', 'expected_updated_at' => $opened]))
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('6 meses', $q->fresh()->warranty);

        // Con la fecha vieja (otra pestaña abierta antes del guardado) → 409 y no cambia nada.
        $this->travel(5)->seconds();
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($q->customer, ['warranty' => '24 meses', 'expected_updated_at' => $opened]))
            ->assertStatus(409);
        $this->assertSame('6 meses', $q->fresh()->warranty);
    }

    public function test_el_guardado_clasico_y_el_servicio_no_borran_los_campos_sap(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['warranty' => '12 meses', 'internal_notes' => 'nota', 'cfdi_use' => 'G03', 'shipping_method' => 'flete'], $admin);

        // Asistente clásico: no manda esos campos.
        $this->actingAs($admin)->put(route('admin.quotes.update', $q), $this->payload($q->customer))->assertRedirect();
        // App móvil / API: QuoteService::update sin esos campos.
        app(QuoteService::class)->update($q->fresh(), ['guest_name' => 'Otro', 'currency' => 'MXN', 'exchange_rate' => 17, 'tax_rate' => 16, 'items' => $this->items()]);

        $q = $q->fresh();
        $this->assertSame('12 meses', $q->warranty);
        $this->assertSame('nota', $q->internal_notes);
        $this->assertSame('G03', $q->cfdi_use);
        $this->assertSame('flete', $q->shipping_method);
    }

    public function test_vacio_limpia_el_campo(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['warranty' => '12 meses'], $admin);
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($q->customer, ['warranty' => '']))->assertOk();
        $this->assertNull($q->fresh()->warranty);
    }

    public function test_cancelar_clasico_pone_fecha_de_rechazo(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['status' => 'sent'], $admin);
        $this->actingAs($admin)->deleteJson(route('admin.quotes.destroy', $q))->assertOk();
        $q = $q->fresh();
        $this->assertSame('rejected', $q->status);
        $this->assertNotNull($q->rejected_at);
    }

    public function test_cambiar_estado_responde_json(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote([], $admin);
        $this->actingAs($admin)->patchJson(route('admin.quotes.update-status', $q), ['status' => 'sent'])
            ->assertOk()->assertJsonPath('status', 'sent');
    }

    public function test_el_pdf_lleva_garantia_y_forma_de_pago(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['warranty' => '18 meses', 'payment_terms' => 'Contado anticipado'], $admin);
        $html = view('admin.quotes.pdf', ['quote' => $q->load('items', 'createdBy', 'customer', 'servicePage')])->render();
        $this->assertStringContainsString('18 meses', $html);
        $this->assertStringContainsString('Contado anticipado', $html);
        $this->assertStringContainsString('Forma de pago', $html);
    }
}
