<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Interruptor ui.sap_clients + permiso clients-v2 y vista predeterminada ui.sap_clients_default. */
class SwitchTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_apagado_da_404_y_la_clasica_no_redirige(): void
    {
        \App\Models\Setting::set(\App\Support\SapClientsUi::SETTING_KEY, '0');
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $this->actingAs($admin)->get(route('admin.clients-v2.index'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.clients-v2.show', $c->id))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.clients.index'))->assertOk();
    }

    public function test_encendido_el_administrador_entra(): void
    {
        $this->enableClientsV2();
        $c = $this->makeCustomer();
        $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.index'))->assertOk();
        $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.show', $c->id))->assertOk();
    }

    public function test_un_rol_sin_el_modulo_clients_v2_no_entra(): void
    {
        $this->enableClientsV2();
        $role = Role::create(['name_role' => 'Vendedor', 'name_role_es' => 'Vendedor']);
        $this->grant($role, 'clients', ['view']);
        $u = $this->makeUser($role);
        $this->actingAs($u)->get(route('admin.clients-v2.index'))->assertNotFound();

        $this->grant($role, 'clients-v2', ['view']);
        \Illuminate\Support\Facades\Cache::flush();
        $this->actingAs($u->fresh())->get(route('admin.clients-v2.index'))->assertOk();
    }

    public function test_predeterminada_redirige_listado_y_ficha_clasicos_y_clasica_1_se_queda(): void
    {
        $this->enableClientsV2(true);
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $this->actingAs($admin)->get(route('admin.clients.index'))->assertRedirect(route('admin.clients-v2.index'));
        $this->actingAs($admin)->get(route('admin.clients.information', $c->id))->assertRedirect(route('admin.clients-v2.show', $c->id));
        $this->actingAs($admin)->get(route('admin.clients.index', ['clasica' => 1]))->assertOk();
        $this->actingAs($admin)->get(route('admin.clients.index'))->assertOk();
        // Las llamadas JSON (modal de edición clásico) nunca redirigen.
        $this->actingAs($admin)->getJson(route('admin.clients.edit', $c->id))->assertOk();
    }
}
