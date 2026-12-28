<?php

namespace Tests\Feature\PaymentsV2;

use App\Models\Setting;
use App\Support\SapNav;
use App\Support\SapPaymentsUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Interruptor ui.sap_payments + permisos payments / payments-v2, redirección de la clásica y navegación. */
class SwitchTest extends TestCase
{
    use RefreshDatabase;
    use PaymentsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        // Setting guarda caché estática por proceso: no dejar «solo v2» ni la v2 predeterminada para otras pruebas.
        Setting::set(SapNav::ONLY_V2_KEY, '0');
        Setting::set(SapPaymentsUi::DEFAULT_KEY, '0');
        Setting::set(SapPaymentsUi::SETTING_KEY, '0');
        parent::tearDown();
    }

    public function test_apagado_da_404_y_la_clasica_sigue(): void
    {
        Setting::set(SapPaymentsUi::SETTING_KEY, '0');
        $admin = $this->adminUser();
        $this->actingAs($admin)->get(route('admin.payments-v2.index'))->assertNotFound();
        $this->actingAs($admin)->getJson(route('admin.payments-v2.data'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.payments-v2.create'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk();
    }

    public function test_encendido_el_administrador_ve_la_vista_general(): void
    {
        $this->enablePaymentsV2();
        $this->incoming($this->customer(), 500);
        $this->actingAs($this->adminUser())->get(route('admin.payments-v2.index'))
            ->assertOk()
            ->assertSee('Índice de pagos')
            ->assertSee('COBRADO ESTE MES')
            ->assertSee('PAGADO ESTE MES')
            ->assertSee('POR CONCILIAR')
            ->assertSee('SIN APLICAR')
            ->assertSee('Quitar conciliación')
            ->assertSee('Generar complemento de pago')
            ->assertSee('data-payments-delete', false)
            ->assertSee('data-pm-export', false)
            ->assertSee('payments-list.js', false);
    }

    public function test_sin_modulo_payments_v2_no_entra_y_con_el_si(): void
    {
        $this->enablePaymentsV2();
        $u = $this->userWithPerms([['payments', 'view']]);
        $this->actingAs($u)->get(route('admin.payments-v2.index'))->assertNotFound();

        $u2 = $this->userWithPerms([['payments', 'view'], ['payments-v2', 'view']], 'Tesorería 2');
        $this->actingAs($u2)->get(route('admin.payments-v2.index'))->assertOk();
        $this->actingAs($u2)->getJson(route('admin.payments-v2.data'))->assertOk();
        // Sin editar ni eliminar: no hay lote de conciliar / cancelar ni Eliminar.
        $html = $this->actingAs($u2)->get(route('admin.payments-v2.index'))->getContent();
        $this->assertStringNotContainsString('data-batch-act="conciliar"', $html);
        $this->assertStringNotContainsString('data-batch-act="delete"', $html);
        $p = $this->incoming($this->customer(), 100);
        $this->assertContains($this->actingAs($u2)->postJson(route('admin.payments-v2.bulk'), ['action' => 'cancelar', 'ids' => [$p->id]])->status(), [302, 403]);
        $this->assertContains($this->actingAs($u2)->deleteJson(route('admin.payments-v2.delete.destroy'), ['ids' => [$p->id]])->status(), [302, 403]);
        $this->assertNotNull($p->fresh());
    }

    public function test_predeterminada_la_clasica_redirige_a_la_v2_y_clasica_1_se_queda(): void
    {
        $this->enablePaymentsV2(true);
        $admin = $this->adminUser();
        $c = $this->customer();
        $r = $this->receivable($c);
        $p = $this->incoming($c, 300);

        $this->actingAs($admin)->get(route('admin.payments.index'))->assertRedirect(route('admin.payments-v2.index'));
        $this->actingAs($admin)->get(route('admin.payments.show', $p->id))->assertRedirect(route('admin.payments-v2.show', $p->id));
        $this->actingAs($admin)->get(route('admin.payments.create', ['direction' => 'in', 'customer_id' => $c->id, 'doc' => $r->id]))
            ->assertRedirect(route('admin.payments-v2.create', ['direction' => 'in', 'customer_id' => $c->id, 'doc' => $r->id]));

        $this->actingAs($admin)->get(route('admin.payments.index', ['clasica' => 1]))->assertOk();
        $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk(); // la sesión recuerda la clásica
    }

    public function test_solo_v2_tambien_hace_predeterminada_la_v2(): void
    {
        $this->enablePaymentsV2(false);
        Setting::set(SapNav::ONLY_V2_KEY, '1');
        $this->actingAs($this->adminUser())->get(route('admin.payments.index'))->assertRedirect(route('admin.payments-v2.index'));
    }

    public function test_directorios_finanzas_lleva_a_la_v2_y_los_enlaces_de_cxc_cxp_tambien(): void
    {
        $this->enablePaymentsV2();
        $admin = $this->adminUser();
        $this->actingAs($admin);
        $nav = json_encode(app(\App\Support\AdminNav::class)->tree($admin), JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('/admin/pagos-v2', $nav);

        $s = $this->supplier();
        $doc = $this->payable($s);
        $p = $this->outgoing($s, 200, [['id' => $doc->id, 'amount' => 200]]);
        $this->assertSame(route('admin.payments-v2.show', $p->id), \App\Support\SapPaymentsUi::showUrl($p->id));
        $this->assertStringStartsWith(route('admin.payments-v2.create'), \App\Support\SapPaymentsUi::createUrl(['direction' => 'out']));
        // La ficha clásica del documento enlaza al pago v2.
        $this->get(route('admin.payables.show', ['id' => $doc->id, 'clasica' => 1]))->assertOk()
            ->assertSee(route('admin.payments-v2.show', $p->id), false);
        // Estado de cuenta de la ficha CxP v2: la línea del pago abre el pago v2, no la clásica.
        Setting::set(\App\Support\SapPayablesUi::SETTING_KEY, '1');
        $html = $this->get(route('admin.payables-v2.show', $doc->id))->assertOk()->getContent();
        $this->assertStringContainsString(route('admin.payments-v2.show', $p->id), $html);
        $this->assertStringNotContainsString('href="' . route('admin.payments.show', $p->id) . '"', $html);
    }

    public function test_recorrido_en_la_hoja_y_en_la_ficha(): void
    {
        $this->enablePaymentsV2();
        $this->actingAs($this->adminUser());
        $in = $this->incoming($this->customer(), 100);
        $out = $this->outgoing($this->supplier(), 100);
        $urls = [route('admin.payments-v2.index') => 'Seguir en Crear', route('admin.payments-v2.create') => 'Distribuir automáticamente', route('admin.payments-v2.show', $in) => 'Complemento de pago', route('admin.payments-v2.show', $out) => 'Cancelar pago'];
        foreach ($urls as $url => $text) {
            $html = $this->get($url)->assertOk()->assertSeeInOrder(['data-sap-tour', 'id="eqNotifBtn"', 'id="sapTourData"', $text], false)->getContent();
            // Cada pestaña de la ficha tiene su paso.
            preg_match_all('/<(?:div|section)[^>]*data-sap-tab-panel="([a-z]+)"/', $html, $panels);
            preg_match('/id="sapTourData">(.*?)<\/script>/s', $html, $m);
            $sels = array_column(json_decode($m[1], true)['steps'], 'sel');
            foreach (array_diff($panels[1], ['resumen']) as $panel) {
                $this->assertContains('[data-sap-tab-panel="' . $panel . '"]', $sels);
            }
        }
    }
}
