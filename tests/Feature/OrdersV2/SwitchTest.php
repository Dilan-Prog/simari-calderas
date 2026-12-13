<?php

namespace Tests\Feature\OrdersV2;

use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Interruptor ui.sap_orders + permiso orders-v2 y vista predeterminada ui.sap_orders_default. */
class SwitchTest extends TestCase
{
    use RefreshDatabase;
    use OrdersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function order(): SalesOrder
    {
        [$quote] = $this->acceptedQuote();

        return app(SalesOrderService::class)->createFromQuote($quote);
    }

    public function test_apagado_da_404_y_la_clasica_sigue(): void
    {
        Setting::set('ui.sap_orders', '0');
        $admin = $this->makeAdmin();
        $order = $this->order();
        $this->actingAs($admin)->get(route('admin.orders-v2.index'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.orders-v2.show', $order))->assertNotFound();
        $this->actingAs($admin)->getJson(route('admin.orders-v2.data'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.sales-orders.index'))->assertOk()->assertDontSee('Probar la vista nueva');
        $this->actingAs($admin)->get(route('admin.sales-orders.show', $order))->assertOk();
    }

    public function test_encendido_el_administrador_entra_a_todas_las_pantallas(): void
    {
        $this->enableOrdersV2();
        $admin = $this->makeAdmin();
        $order = $this->order();

        $this->actingAs($admin)->get(route('admin.orders-v2.index'))->assertOk()
            ->assertViewIs('admin.orders-v2.index')->assertViewHas('config', fn ($c) => isset($c['urls']['data'], $c['statuses'], $c['can']['create']));
        $this->actingAs($admin)->get(route('admin.orders-v2.create'))->assertOk()
            ->assertViewIs('admin.orders-v2.document')->assertViewHas('doc', fn ($d) => $d['mode'] === 'crear' && $d['order']['items'] === [] && isset($d['urls']['store'], $d['urls']['fromQuote']));
        $this->actingAs($admin)->get(route('admin.orders-v2.edit', $order))->assertOk()
            ->assertViewIs('admin.orders-v2.document')->assertViewHas('doc', fn ($d) => $d['mode'] === 'editar' && $d['order']['id'] === $order->id && isset($d['urls']['update'], $d['urls']['delivery'], $d['urls']['status']));
        $this->actingAs($admin)->get(route('admin.orders-v2.show', $order))->assertOk()
            ->assertViewIs('admin.orders-v2.ver.show')->assertViewHas('page', fn ($p) => $p['header']['number'] === $order->order_number && count($p['tiles']) === 6 && count($p['tabs']) === 6);
        // Enlace «Probar la vista nueva» en la clásica.
        $this->actingAs($admin)->get(route('admin.sales-orders.index'))->assertOk()->assertSee('Probar la vista nueva');
        $this->actingAs($admin)->get(route('admin.sales-orders.show', $order))->assertOk()->assertSee(route('admin.orders-v2.show', $order));
    }

    public function test_un_rol_sin_orders_v2_no_entra_y_con_el_si(): void
    {
        $this->enableOrdersV2();
        $role = Role::create(['name_role' => 'Almacén', 'name_role_es' => 'Almacén']);
        $this->grant($role, 'sales-orders', ['view']);
        $u = $this->makeUser($role);
        $this->actingAs($u)->get(route('admin.orders-v2.index'))->assertNotFound();

        $this->grant($role, 'orders-v2', ['view']);
        $this->actingAs($u->fresh())->get(route('admin.orders-v2.index'))->assertOk();
        // Sin permiso de crear/editar: Crear no abre y guardar se rechaza.
        $this->actingAs($u->fresh())->get(route('admin.orders-v2.create'))->assertRedirect();
        $this->actingAs($u->fresh())->postJson(route('admin.orders-v2.store'), [])->assertStatus(403);
    }

    public function test_predeterminada_redirige_las_clasicas_y_clasica_1_se_queda(): void
    {
        $this->enableOrdersV2(true);
        $admin = $this->makeAdmin();
        $order = $this->order();

        $this->actingAs($admin)->get(route('admin.sales-orders.index'))->assertRedirect(route('admin.orders-v2.index'));
        $this->actingAs($admin)->get(route('admin.sales-orders.show', $order))->assertRedirect(route('admin.orders-v2.show', $order));

        $this->actingAs($admin)->get(route('admin.sales-orders.index', ['clasica' => 1]))->assertOk();
        $this->actingAs($admin)->get(route('admin.sales-orders.show', $order))->assertOk();
        // Abrir la vista nueva quita la preferencia por la clásica.
        $this->actingAs($admin)->get(route('admin.orders-v2.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.sales-orders.index'))->assertRedirect(route('admin.orders-v2.index'));
    }

    public function test_el_menu_y_el_modulo_de_permisos(): void
    {
        $admin = $this->makeAdmin();
        Setting::set('ui.sap_orders', '0');
        $this->assertFalse(\App\Support\SapOrdersUi::enabled($admin));
        $this->enableOrdersV2();
        $this->assertTrue(\App\Support\SapOrdersUi::enabled($admin));
        $this->assertArrayHasKey('orders-v2', config('modules'));
        $this->assertTrue(\App\Models\Permission::where('module', 'orders-v2')->where('action', 'view')->exists());
    }
}
