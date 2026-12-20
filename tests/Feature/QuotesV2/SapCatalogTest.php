<?php

namespace Tests\Feature\QuotesV2;

use App\Models\PaymentMethod;
use App\Models\SapCatalogOption;
use App\Models\Setting;
use App\Support\QuoteCatalogs;
use App\Support\SapCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Catálogos editables de las lupas F4 (19 dic 2026): régimen fiscal, uso CFDI, método/forma de pago SAT, ISR,
 * paquetería, método de envío y método de cobro (sap_catalog_options), métodos de pago (payment_methods) y el
 * tipo de cambio USD desde la lupa Moneda.
 */
class SapCatalogTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
        SapCatalogOption::flushTableCache();
    }

    public function test_las_lupas_de_cotizaciones_traen_crear_editar_activar_y_eliminar(): void
    {
        $admin = $this->makeAdmin();
        foreach (['tax-regimes', 'cfdi-uses', 'sat-payment-methods', 'sat-payment-forms', 'isr-rates', 'carriers', 'shipping-methods'] as $e) {
            $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', $e))->assertOk();
            $this->assertNotEmpty($r->json('rows'), $e);
            foreach (['createUrl', 'editUrl', 'toggleUrl', 'deleteUrl', 'createFields', 'editFields'] as $k) {
                $this->assertNotNull($r->json($k), $e . ' sin ' . $k);
            }
            $this->assertSame('Estándar', $r->json('rows.0.origin'), $e);
        }
        // Se sembró la unión de Cotizaciones y CxC: 17 Compensación (de CxC) y 01 Efectivo (de los dos).
        $forms = SapCatalog::map('sat-payment-forms');
        $this->assertArrayHasKey('17', $forms);
        $this->assertSame('Efectivo', $forms['01']);
        $this->assertArrayHasKey('CP01', SapCatalog::map('cfdi-uses'));
    }

    public function test_crear_editar_desactivar_y_eliminar_una_opcion(): void
    {
        $admin = $this->makeAdmin();
        $store = route('admin.sap-catalogs.store', 'sat-payment-forms');

        $this->actingAs($admin)->postJson($store, ['code' => '05', 'name' => 'Monedero electrónico'])
            ->assertOk()->assertJsonPath('row.id', '05')->assertJsonPath('row.label', '05 · Monedero electrónico')->assertJsonPath('row.origin', 'Creada');
        // Clave inválida, duplicada o vacía.
        $this->actingAs($admin)->postJson($store, ['code' => '5', 'name' => 'X'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->actingAs($admin)->postJson($store, ['code' => '03', 'name' => 'X'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->actingAs($admin)->postJson($store, ['code' => '06', 'name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');

        // La nueva clave ya vale al guardar una cotización.
        $this->assertContains('05', array_keys(QuoteCatalogs::satPaymentForms()));

        $this->actingAs($admin)->putJson(route('admin.sap-catalogs.update', ['sat-payment-forms', '05']), ['code' => '05', 'name' => 'Monedero'])
            ->assertOk()->assertJsonPath('row.name', 'Monedero');
        $this->actingAs($admin)->postJson(route('admin.sap-catalogs.toggle', ['sat-payment-forms', '05']))->assertOk()->assertJsonPath('row.inactive', true);
        $this->assertArrayNotHasKey('05', SapCatalog::map('sat-payment-forms', true));
        $this->assertArrayHasKey('05', SapCatalog::map('sat-payment-forms'));   // la validación aún la acepta

        $this->actingAs($admin)->deleteJson(route('admin.sap-catalogs.destroy', ['sat-payment-forms', '05']))->assertOk()->assertJsonPath('deleted', true);
        $this->assertArrayNotHasKey('05', SapCatalog::map('sat-payment-forms'));
    }

    public function test_las_estandar_no_cambian_clave_ni_se_eliminan(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->putJson(route('admin.sap-catalogs.update', ['isr-rates', '1.25']), ['code' => '9', 'name' => 'RESICO 1.25 %'])
            ->assertOk()->assertJsonPath('row.id', '1.25')->assertJsonPath('row.name', 'RESICO 1.25 %');
        $this->actingAs($admin)->deleteJson(route('admin.sap-catalogs.destroy', ['isr-rates', '1.25']))->assertOk()->assertJsonPath('deleted', false);
        $o = SapCatalogOption::of('isr-rates')->where('code', '1.25')->first();
        $this->assertNotNull($o);
        $this->assertFalse($o->is_active);

        // Paquetería con espacios en la clave; método de envío en minúsculas.
        $this->actingAs($admin)->postJson(route('admin.sap-catalogs.store', 'carriers'), ['code' => 'Fedex Ground', 'name' => 'FedEx Ground'])->assertOk();
        $this->actingAs($admin)->deleteJson(route('admin.sap-catalogs.destroy', ['carriers', 'Fedex Ground']))->assertOk()->assertJsonPath('deleted', true);
        $this->actingAs($admin)->postJson(route('admin.sap-catalogs.store', 'shipping-methods'), ['code' => 'Mensajeria', 'name' => 'Mensajería', 'description' => 'Moto'])
            ->assertOk()->assertJsonPath('row.id', 'mensajeria');
        $this->assertSame(['Mensajería', 'Moto'], QuoteCatalogs::shippingMethods()['mensajeria']);
    }

    public function test_sin_permiso_no_se_cambia(): void
    {
        $user = $this->userWith([]);
        $this->actingAs($user)->postJson(route('admin.sap-catalogs.store', 'carriers'), ['code' => 'X', 'name' => 'X'])->assertForbidden();
        $r = $this->actingAs($user)->getJson(route('admin.sap-catalogs.index', 'carriers'))->assertOk();
        $this->assertNull($r->json('createUrl'));
        $this->assertNotNull($r->json('meta.locked.new'));
    }

    public function test_metodos_de_pago_desde_la_lupa(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->postJson(route('admin.sap-catalogs.payment-methods.store'), ['name' => 'Terminal BBVA', 'type' => 'otro', 'description' => 'Mostrador'])
            ->assertOk()->assertJsonPath('row.label', 'Terminal BBVA');
        $id = (int) $r->json('row.id');
        $this->actingAs($admin)->postJson(route('admin.sap-catalogs.payment-methods.store'), ['name' => 'terminal bbva', 'type' => 'otro'])->assertStatus(422);
        $this->actingAs($admin)->putJson(route('admin.sap-catalogs.payment-methods.update', $id), ['name' => 'Terminal Santander', 'type' => 'otro'])->assertOk();
        $this->actingAs($admin)->postJson(route('admin.sap-catalogs.payment-methods.toggle', $id))->assertOk()->assertJsonPath('row.inactive', true);
        $this->actingAs($admin)->getJson(route('admin.sap-catalogs.payment-methods.index'))->assertOk()->assertJsonPath('meta.noun.0', 'método de pago');
        $this->actingAs($admin)->deleteJson(route('admin.sap-catalogs.payment-methods.destroy', $id))->assertOk()->assertJsonPath('deleted', true);
        $this->assertNull(PaymentMethod::find($id));
    }

    public function test_tipo_de_cambio_usd_desde_la_lupa_moneda(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'currencies'))->assertOk();
        $this->assertNotNull($r->json('editUrl'));
        $this->assertNotNull($r->json('meta.locked.new'));
        $this->actingAs($admin)->putJson(route('admin.sap-catalogs.currency-rate', 'USD'), ['fx' => '18.25'])->assertOk();
        $this->assertSame(18.25, (float) Setting::get('ecommerce.usd_to_mxn_rate'));
        $this->actingAs($admin)->putJson(route('admin.sap-catalogs.currency-rate', 'MXN'), ['fx' => '2'])->assertStatus(422);
        $this->actingAs($admin)->putJson(route('admin.sap-catalogs.currency-rate', 'USD'), ['fx' => '0'])->assertStatus(422);
    }
}
