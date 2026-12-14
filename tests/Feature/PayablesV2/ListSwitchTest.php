<?php

namespace Tests\Feature\PayablesV2;

use App\Models\Setting;
use App\Support\SapPayablesUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Interruptor ui.sap_payables + permisos payables / payables-v2 en las rutas del listado. */
class ListSwitchTest extends TestCase
{
    use RefreshDatabase;
    use ListPayablesHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_apagado_da_404_en_listado_datos_y_exportar(): void
    {
        Setting::set(SapPayablesUi::SETTING_KEY, '0');
        $admin = $this->adminUser();
        $this->actingAs($admin)->get(route('admin.payables-v2.index'))->assertNotFound();
        $this->actingAs($admin)->getJson(route('admin.payables-v2.data'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.payables-v2.export'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.payables.index'))->assertOk();
    }

    public function test_encendido_el_administrador_ve_la_vista_general(): void
    {
        $this->enablePayablesV2();
        $s = $this->supplier();
        $this->payable($s, ['number' => 'CXP-2026-0093']);
        $this->actingAs($this->adminUser())->get(route('admin.payables-v2.index'))
            ->assertOk()
            ->assertSee('Índice de cuentas por pagar')
            ->assertSee('POR PAGAR')
            ->assertSee('VENCIDO')
            ->assertSee('FLUJO PRÓXIMOS 30 DÍAS')
            ->assertSee('MÁS DE 90 DÍAS')
            ->assertSee('Ver antigüedad de saldos')
            ->assertSee('Próximamente')
            ->assertSee('data-payables-delete', false)
            ->assertSee('payables-list.js', false);
    }

    public function test_sin_modulo_payables_v2_no_entra_y_con_el_si(): void
    {
        $this->enablePayablesV2();
        $u = $this->userWithPerms([['payables', 'view']]);
        $this->actingAs($u)->get(route('admin.payables-v2.index'))->assertNotFound();

        $u2 = $this->userWithPerms([['payables', 'view'], ['payables-v2', 'view']], 'Tesorería 2');
        $this->actingAs($u2)->get(route('admin.payables-v2.index'))->assertOk();
        $this->actingAs($u2)->getJson(route('admin.payables-v2.data'))->assertOk();
    }

    public function test_sin_permiso_clasico_payables_no_entra(): void
    {
        $this->enablePayablesV2();
        $u = $this->userWithPerms([['payables-v2', 'view']]);
        $r = $this->actingAs($u)->getJson(route('admin.payables-v2.data'));
        $this->assertContains($r->status(), [302, 403, 404]);
    }

    public function test_lote_cancelar_y_eliminar_exigen_editar_y_eliminar(): void
    {
        $this->enablePayablesV2();
        $p = $this->payable($this->supplier());
        $u = $this->userWithPerms([['payables', 'view'], ['payables-v2', 'view']]);
        $this->assertContains($this->actingAs($u)->postJson(route('admin.payables-v2.bulk.cancel'), ['ids' => [$p->id]])->status(), [302, 403]);
        $this->assertContains($this->actingAs($u)->deleteJson(route('admin.payables-v2.delete.destroy'), ['ids' => [$p->id]])->status(), [302, 403]);
        $this->assertSame('pendiente', $p->fresh()->status);

        // Sin «Eliminar» ni «Cancelar» en la barra de lote de un rol de solo consulta.
        $html = $this->actingAs($u)->get(route('admin.payables-v2.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-batch-act="cancel"', $html);
        $this->assertStringNotContainsString('data-batch-act="delete"', $html);
    }
}
