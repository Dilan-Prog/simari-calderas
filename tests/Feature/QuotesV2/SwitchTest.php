<?php

namespace Tests\Feature\QuotesV2;

use App\Models\Role;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Interruptor ui.sap_quotes + permiso quotes-v2 y vista predeterminada ui.sap_quotes_default. */
class SwitchTest extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_apagado_da_404_y_la_clasica_sigue(): void
    {
        Setting::set('ui.sap_quotes', '0');
        $admin = $this->makeAdmin();
        $q = $this->makeQuote([], $admin);
        $this->actingAs($admin)->get(route('admin.quotes-v2.index'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.quotes-v2.show', $q))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.quotes.index'))->assertOk();
    }

    public function test_encendido_el_administrador_entra_a_todas_las_pantallas(): void
    {
        $this->enableQuotesV2();
        $admin = $this->makeAdmin();
        $q = $this->makeQuote([], $admin);
        $this->actingAs($admin)->get(route('admin.quotes-v2.index'))->assertOk()->assertSee('Índice de cotizaciones');
        $this->actingAs($admin)->get(route('admin.quotes-v2.create'))->assertOk()->assertSee('Datos de cabecera');
        $this->actingAs($admin)->get(route('admin.quotes-v2.show', $q))->assertOk()->assertSee($q->quote_number);
        $this->actingAs($admin)->get(route('admin.quotes-v2.edit', $q))->assertOk()->assertSee($q->quote_number);
    }

    public function test_un_rol_sin_quotes_v2_no_entra_y_con_el_si(): void
    {
        $this->enableQuotesV2();
        $role = Role::create(['name_role' => 'Vendedor', 'name_role_es' => 'Vendedor']);
        $this->grant($role, 'quotes', ['view']);
        $u = $this->makeUser($role);
        $this->actingAs($u)->get(route('admin.quotes-v2.index'))->assertNotFound();

        $this->grant($role, 'quotes-v2', ['view']);
        $this->actingAs($u->fresh())->get(route('admin.quotes-v2.index'))->assertOk();
        // Sin permiso de crear, «Crear» no abre (el middleware de permisos regresa con aviso).
        $this->actingAs($u->fresh())->get(route('admin.quotes-v2.create'))->assertRedirect();
    }

    public function test_predeterminada_redirige_las_clasicas_y_clasica_1_se_queda(): void
    {
        $this->enableQuotesV2(true);
        $admin = $this->makeAdmin();
        $q = $this->makeQuote([], $admin);

        $this->actingAs($admin)->get(route('admin.quotes.index'))->assertRedirect(route('admin.quotes-v2.index'));
        $this->actingAs($admin)->get(route('admin.quotes.create'))->assertRedirect(route('admin.quotes-v2.create'));
        $this->actingAs($admin)->get(route('admin.quotes.show', $q))->assertRedirect(route('admin.quotes-v2.show', $q));
        $this->actingAs($admin)->get(route('admin.quotes.edit', $q))->assertRedirect(route('admin.quotes-v2.edit', $q));

        $this->actingAs($admin)->get(route('admin.quotes.index', ['clasica' => 1]))->assertOk();
        $this->actingAs($admin)->get(route('admin.quotes.show', $q))->assertOk();
        // El modo incrustado (modal de la Bandeja/Negocios) nunca redirige.
        $this->withSession([])->actingAs($admin)->get(route('admin.quotes.create', ['embed' => 1]))->assertOk();
    }

    public function test_el_menu_lleva_a_la_vista_nueva_solo_con_el_interruptor(): void
    {
        $admin = $this->makeAdmin();
        Setting::set('ui.sap_quotes', '0');
        $this->assertFalse(\App\Support\SapQuotesUi::enabled($admin));
        $this->enableQuotesV2();
        $this->assertTrue(\App\Support\SapQuotesUi::enabled($admin));
    }
}
