<?php

namespace Tests\Feature\QuotesV2;

use App\Models\QuotePaymentTerm;
use App\Support\QuoteCatalogs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Catálogo de formas de pago desde la F4 «Forma de pago» de Cotizaciones v2 (reemplaza los chips fijos). */
class PaymentTermCatalogTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    public function test_la_f4_lista_las_formas_de_pago_sembradas_con_su_anticipo(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'payment-terms'))->assertOk();

        $this->assertSame(['100 % anticipado', '50 % de anticipo y 50 % contra entrega', 'Crédito a 30 días'], array_column($r->json('rows'), 'id'));
        $this->assertSame(array_column($r->json('rows'), 'id'), array_column($r->json('rows'), 'label'));
        $this->assertSame([100, 50, 0], array_column($r->json('rows'), 'advance_percent'));
        $this->assertSame(['Forma de pago', 'Anticipo %', 'Origen', 'Estatus'], array_column($r->json('columns'), 'label'));
        $this->assertNotNull($r->json('createUrl'));
        $this->assertNotNull($r->json('editUrl'));
        $this->assertNotNull($r->json('toggleUrl'));
        $this->assertNotNull($r->json('deleteUrl'));
        $this->assertSame(['name', 'advance_percent'], array_column($r->json('createFields'), 'key'));
        $this->assertSame(['name', 'advance_percent'], array_column($r->json('editFields'), 'key'));
    }

    public function test_crear_editar_y_desactivar_una_forma_de_pago(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->postJson(route('admin.quotes-v2.payment-terms.store'), ['name' => '  30 %   de anticipo ', 'advance_percent' => '30'])->assertCreated();
        $this->assertSame('30 % de anticipo', $r->json('row.id'));
        $this->assertSame(30, $r->json('row.advance_percent'));
        $this->assertFalse($r->json('row.inactive'));

        // Sin anticipo: opcional.
        $r = $this->actingAs($admin)->postJson(route('admin.quotes-v2.payment-terms.store'), ['name' => 'Contado', 'advance_percent' => ''])->assertCreated();
        $this->assertNull(QuotePaymentTerm::where('name', 'Contado')->value('advance_percent'));

        // Duplicado sin importar mayúsculas, vacío, muy largo, anticipo fuera de rango o no numérico.
        $store = route('admin.quotes-v2.payment-terms.store');
        $this->actingAs($admin)->postJson($store, ['name' => 'CRÉDITO A 30 DÍAS'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson($store, ['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson($store, ['name' => str_repeat('x', 192)])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson($store, ['name' => 'Crédito a 60/90'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson($store, ['name' => 'A', 'advance_percent' => '101'])->assertStatus(422)->assertJsonValidationErrors('advance_percent');
        $this->actingAs($admin)->postJson($store, ['name' => 'B', 'advance_percent' => '-5'])->assertStatus(422)->assertJsonValidationErrors('advance_percent');
        $this->actingAs($admin)->postJson($store, ['name' => 'C', 'advance_percent' => '50 %'])->assertStatus(422)->assertJsonValidationErrors('advance_percent');
        $this->actingAs($admin)->postJson($store, ['name' => 'D', 'advance_percent' => '12.5'])->assertStatus(422)->assertJsonValidationErrors('advance_percent');

        // Editar: la URL de la ayuda lleva el texto de la fila en lugar del 0 (el texto lleva %).
        $editUrl = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'payment-terms'))->json('editUrl');
        $this->actingAs($admin)->putJson(preg_replace('#/0$#', '/' . rawurlencode('30 % de anticipo'), $editUrl), ['name' => '40 % de anticipo', 'advance_percent' => '40'])
            ->assertOk()->assertJsonPath('row.id', '40 % de anticipo')->assertJsonPath('row.advance_percent', 40);
        $this->assertTrue(QuotePaymentTerm::where('name', '40 % de anticipo')->exists());
        // Mismo nombre con otra capitalización sobre sí misma: permitido; quitar el anticipo también.
        $this->actingAs($admin)->putJson(route('admin.quotes-v2.payment-terms.update', '40 % de anticipo'), ['name' => '40 % De anticipo', 'advance_percent' => ''])->assertOk();
        $this->assertNull(QuotePaymentTerm::where('name', '40 % De anticipo')->value('advance_percent'));

        // Desactivar: sigue en la lista, en gris, al final.
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.payment-terms.toggle', '100 % anticipado'))->assertOk()->assertJsonPath('row.inactive', true);
        $rows = collect($this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'payment-terms'))->json('rows'));
        $full = $rows->firstWhere('id', '100 % anticipado');
        $this->assertTrue($full['inactive']);
        $this->assertSame('Inactivo', $full['status']);
        $this->assertSame('100 % anticipado', $rows->last()['id']);
        $this->assertArrayNotHasKey('100 % anticipado', QuotePaymentTerm::activeMap());

        // Reactivar (también por id numérico).
        $id = QuotePaymentTerm::where('name', '100 % anticipado')->value('id');
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.payment-terms.toggle', $id))->assertOk()->assertJsonPath('row.inactive', false);
    }

    public function test_sin_permiso_de_crear_o_editar_cotizaciones_no_se_administran(): void
    {
        $u = $this->userWith([['quotes', 'view'], ['quotes-v2', 'view']]);
        $this->actingAs($u)->postJson(route('admin.quotes-v2.payment-terms.store'), ['name' => 'Contado'])->assertForbidden();
        $this->actingAs($u)->putJson(route('admin.quotes-v2.payment-terms.update', 'Crédito a 30 días'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($u)->postJson(route('admin.quotes-v2.payment-terms.toggle', 'Crédito a 30 días'))->assertForbidden();
        $this->actingAs($u)->deleteJson(route('admin.quotes-v2.payment-terms.destroy', 'Crédito a 30 días'))->assertForbidden();

        $r = $this->actingAs($u)->getJson(route('admin.quotes-v2.f4', 'payment-terms'))->assertOk();
        $this->assertCount(count(QuoteCatalogs::PAYMENT_TERMS), $r->json('rows'));
        $this->assertNull($r->json('createUrl'));
        $this->assertNull($r->json('editUrl'));
        $this->assertNull($r->json('toggleUrl'));
        $this->assertNull($r->json('deleteUrl'));

        // Con permiso de editar cotizaciones sí puede.
        $editor = $this->userWith([['quotes', 'view'], ['quotes', 'edit'], ['quotes-v2', 'view']], 'Editor');
        $this->actingAs($editor)->postJson(route('admin.quotes-v2.payment-terms.store'), ['name' => 'Contado'])->assertCreated();
    }

    public function test_una_cotizacion_se_guarda_con_una_forma_de_pago_nueva_y_con_texto_anterior(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.payment-terms.store'), ['name' => 'Crédito a 60 días', 'advance_percent' => 0])->assertCreated();

        $c = $this->makeCustomer();
        $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['payment_terms' => 'Crédito a 60 días', 'advance_percent' => 0]))->assertSuccessful();
        $this->assertSame('Crédito a 60 días', \App\Models\Quote::latest('id')->first()->payment_terms);

        // Una forma de pago capturada antes como texto libre (no está en el catálogo) se sigue guardando.
        $q = $this->makeQuote(['payment_terms' => 'Contado anticipado contra factura'], $admin);
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($q->customer, ['payment_terms' => 'Contado anticipado contra factura']))->assertSuccessful();
        $this->assertSame('Contado anticipado contra factura', $q->fresh()->payment_terms);
    }

    public function test_solo_se_eliminan_las_creadas_y_las_cotizaciones_conservan_el_texto(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->postJson(route('admin.quotes-v2.payment-terms.store'), ['name' => 'Crédito a 45 días', 'advance_percent' => 0])->assertCreated();
        $q = $this->makeQuote(['payment_terms' => 'Crédito a 45 días'], $admin);

        $rows = collect($this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'payment-terms'))->assertOk()->json('rows'))->keyBy('id');
        $this->assertSame('Creada', $rows['Crédito a 45 días']['origin']);
        $this->assertArrayNotHasKey('inUse', $rows['Crédito a 45 días']);
        $this->assertSame('Estándar', $rows['Crédito a 30 días']['origin']);
        $this->assertNotEmpty($rows['Crédito a 30 días']['inUse']);

        $this->actingAs($admin)->deleteJson(route('admin.quotes-v2.payment-terms.destroy', 'Crédito a 30 días'))->assertStatus(422);
        $this->assertTrue(QuotePaymentTerm::where('name', 'Crédito a 30 días')->exists());

        $this->actingAs($admin)->deleteJson(route('admin.quotes-v2.payment-terms.destroy', 'Crédito a 45 días'))->assertOk()->assertJson(['deleted' => true]);
        $this->assertFalse(QuotePaymentTerm::where('name', 'Crédito a 45 días')->exists());
        $this->assertSame('Crédito a 45 días', $q->fresh()->payment_terms);
    }

    public function test_la_pantalla_muestra_la_f4_sin_chips_y_conserva_el_texto_anterior(): void
    {
        $admin = $this->makeAdmin();
        $q = $this->makeQuote(['payment_terms' => 'Contado anticipado contra factura'], $admin);

        $res = $this->actingAs($admin)->get(route('admin.quotes-v2.edit', $q))->assertOk();
        $html = $res->getContent();
        $this->assertStringContainsString('id="f4-payment_terms"', $html);
        $this->assertStringContainsString('data-entity="payment-terms"', $html);
        $this->assertStringNotContainsString('data-set-field="payment_terms"', $html);
        $this->assertStringNotContainsString('id="qd-pay"', $html);
        // El texto que ya tenía la cotización se muestra y va en el campo oculto que se guarda.
        $this->assertStringContainsString('value="Contado anticipado contra factura"', $html);
        // El catálogo con el anticipo viaja al navegador para llenar «Anticipo» al elegir.
        $this->assertEquals(QuoteCatalogs::PAYMENT_TERMS, (array) $res->viewData('doc')['catalogs']['payment_terms']);
    }
}
