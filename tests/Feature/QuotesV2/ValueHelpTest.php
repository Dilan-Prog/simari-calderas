<?php

namespace Tests\Feature\QuotesV2;

use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\Quote;
use App\Models\ServiceType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ayudas de búsqueda (F4) de Cotizaciones v2, alta rápida de cliente, CRUD de tipos de servicio y contexto del cliente. */
class ValueHelpTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_todas_las_listas_responden_con_columnas_y_filas(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        foreach (['customers', 'currencies', 'warranties', 'tax-regimes', 'cfdi-uses', 'sat-payment-methods', 'sat-payment-forms',
                     'isr-rates', 'carriers', 'shipping-methods', 'addresses', 'contacts', 'deals', 'projects', 'service-types',
                     'technicians', 'materials', 'service-pages'] as $entity) {
            $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', ['entity' => $entity, 'customer_id' => $c->id]))
                ->assertOk()->assertJsonStructure(['columns', 'rows']);
        }
        $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', ['entity' => 'nada']))->assertNotFound();
    }

    public function test_materiales_traen_id_con_prefijo_precio_y_unidad(): void
    {
        $admin = $this->makeAdmin();
        $p = new \App\Models\Products();
        $cat = \App\Models\Category::create(['name' => 'Calderas', 'slug' => 'calderas-' . uniqid(), 'is_active' => true]);
        $p->forceFill(['category_id' => $cat->id, 'slug' => 'cal-vt-015-' . uniqid(), 'name' => 'Caldera vertical 15 CC', 'sku' => 'CAL-VT-015', 'price' => 1160, 'price_includes_tax' => true, 'stock' => 3, 'stock_unit' => 'pieza', 'is_active' => 1, 'currency' => 'MXN'])->save();
        $rows = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', ['entity' => 'materials', 'q' => 'CAL-VT', 'currency' => 'MXN']))->assertOk()->json('rows');
        $row = collect($rows)->firstWhere('sku', 'CAL-VT-015');
        $this->assertSame('p' . $p->id, $row['id']);
        $this->assertSame($p->id, $row['product_id']);
        $this->assertSame('pieza', $row['unit']);
        $this->assertEquals(1000.0, $row['price']); // sin IVA, con IVA 16 %
    }

    public function test_contactos_filtrados_por_cliente(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $other = $this->makeCustomer(['company' => 'Otra']);
        CustomerContact::create(['customer_id' => $c->id, 'name' => 'Rocío Medina']);
        CustomerContact::create(['customer_id' => $other->id, 'name' => 'No debe salir']);
        $rows = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', ['entity' => 'contacts', 'customer_id' => $c->id]))->json('rows');
        $labels = array_column($rows, 'label');
        $this->assertContains('Rocío Medina', $labels);
        $this->assertNotContains('No debe salir', $labels);
    }

    public function test_alta_rapida_de_cliente(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->postJson(route('admin.quotes-v2.f4.store', 'customers'), [
            'full_name' => 'Héctor Lozano', 'company' => 'Textiles Lozano', 'email' => 'hector@textiles.test', 'phone' => '3312345678',
        ]);
        $r->assertCreated();
        $this->assertTrue(Customer::where('email', 'hector@textiles.test')->exists());
        $this->assertNotEmpty($r->json('row.id'));
    }

    public function test_tipos_de_servicio_crear_editar_y_eliminar_o_desactivar(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->postJson(route('admin.quotes-v2.service-types.store'), ['code' => 'srv-arr', 'name' => 'Arranque'])->assertCreated();
        $type = ServiceType::findOrFail($r->json('row.id'));
        $this->assertSame('SRV-ARR', $type->code);

        $this->actingAs($admin)->putJson(route('admin.quotes-v2.service-types.update', $type), ['code' => 'SRV-ARR', 'name' => 'Arranque en sitio'])->assertOk();
        $this->assertSame('Arranque en sitio', $type->fresh()->name);

        // En uso por una cotización → se desactiva, no se borra.
        $this->makeQuote(['service_type_id' => $type->id], $admin);
        $this->actingAs($admin)->deleteJson(route('admin.quotes-v2.service-types.destroy', $type))->assertOk()->assertJsonPath('deleted', false);
        $this->assertFalse($type->fresh()->is_active);

        $free = ServiceType::create(['name' => 'Libre', 'is_active' => true]);
        $this->assertNotEmpty($free->code);
        $this->actingAs($admin)->deleteJson(route('admin.quotes-v2.service-types.destroy', $free))->assertOk()->assertJsonPath('deleted', true);
        $this->assertNull(ServiceType::find($free->id));
    }

    public function test_tipos_de_servicio_sin_permiso_de_configuracion_no_se_editan(): void
    {
        $u = $this->userWith([['quotes', 'view'], ['quotes-v2', 'view']]);
        $this->actingAs($u)->postJson(route('admin.quotes-v2.service-types.store'), ['code' => 'SRV-X', 'name' => 'X'])->assertForbidden();
        $r = $this->actingAs($u)->getJson(route('admin.quotes-v2.f4', 'service-types'))->assertOk();
        $this->assertNull($r->json('deleteUrl'));
    }

    public function test_contexto_del_cliente_y_disponibilidad(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        CustomerContact::create(['customer_id' => $c->id, 'name' => 'Rocío Medina']);
        $this->actingAs($admin)->getJson(route('admin.quotes-v2.customer-context', $c))->assertOk()
            ->assertJsonStructure(['addresses', 'contacts', 'deals', 'projects', 'receivables' => ['balance', 'aging']]);
        $this->actingAs($admin)->getJson(route('admin.quotes-v2.availability', ['product_ids' => [999]]))->assertOk()->assertJsonStructure(['warehouses']);
    }

    public function test_la_ficha_muestra_direcciones_tareas_e_historial(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $addr = \App\Models\CustomerAddress::create(['customer_id' => $c->id, 'label' => 'planta', 'address_line1' => 'Blvd. Torres Landa 1200', 'city' => 'León', 'state' => 'Gto', 'postal_code' => '37500', 'country' => 'MX']);
        $lead = \App\Models\Lead::create(['source' => 'correo', 'status' => 'nuevo', 'contact_email' => 'x@b.test', 'contact_name' => 'A', 'last_activity_at' => now()]);
        \App\Models\Task::create(['taskable_type' => \App\Models\Lead::class, 'taskable_id' => $lead->id, 'title' => 'Llamar a compras', 'due_at' => now()->addDay(), 'status' => 'open']);
        $q = $this->makeQuote(['lead_id' => $lead->id, 'shipping_address_id' => $addr->id], $admin, $c);
        \App\Models\SystemLog::create(['entity_type' => 'quote', 'entity_id' => $q->id, 'action' => 'sent', 'description' => 'Enviada por correo a compras', 'performed_by_user_id' => $admin->id, 'performed_at' => now()]);

        $html = $this->actingAs($admin)->get(route('admin.quotes-v2.show', $q))->assertOk()->getContent();
        $this->assertStringContainsString('Planta · Blvd. Torres Landa 1200, León', html_entity_decode($html));
        $this->assertStringContainsString('Llamar a compras', $html);
        $this->assertStringContainsString('Enviada por correo a compras', $html);
    }

    public function test_el_permiso_de_costos_controla_el_margen(): void
    {
        $u = $this->userWith([['quotes', 'view'], ['quotes-v2', 'view'], ['quotes', 'edit']]);
        $q = $this->makeQuote([], $this->makeAdmin());
        $html = $this->actingAs($u)->get(route('admin.quotes-v2.show', $q))->assertOk()->getContent();
        $this->assertStringContainsString('"costs":false', $html);
    }
}
