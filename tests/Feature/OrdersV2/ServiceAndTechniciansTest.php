<?php

namespace Tests\Feature\OrdersV2;

use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\ServiceType;
use App\Models\TechnicalService;
use App\Models\User;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Técnicos guardados en el pedido y «Generar servicio» (POST /pedidos-v2/{order}/servicio). */
class ServiceAndTechniciansTest extends TestCase
{
    use RefreshDatabase;
    use OrdersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableOrdersV2();
    }

    private function techs(int $n = 2): array
    {
        $role = Role::firstOrCreate(['name_role' => 'Técnico'], ['name_role_es' => 'Técnico']);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = $this->makeUser($role, ['first_name' => 'Téc' . $i, 'last_name' => 'Campo', 'position' => 'Técnico']);
        }

        return $out;
    }

    /** Cotización aceptada con datos de servicio y técnicos → pedido por el camino único. */
    private function orderWithTechs(User $admin, array $techs): array
    {
        [$quote] = $this->acceptedQuote($admin);
        $type = ServiceType::create(['code' => 'SRV-ARRQ', 'name' => 'Arranque', 'is_active' => true]);
        $quote->forceFill([
            'service_type_id' => $type->id, 'service_date' => '2027-01-15', 'service_time' => '09:00', 'service_duration' => '6 h',
            'service_technician_ids' => array_map(fn ($t) => $t->id, $techs), 'technician_user_id' => $techs[0]->id,
        ])->save();
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createFromQuote($quote->fresh());

        return [$order->fresh(), $quote->fresh(), $type];
    }

    public function test_create_from_quote_copia_los_tecnicos_y_editar_los_cambia(): void
    {
        $admin = $this->makeAdmin();
        [$t1, $t2, $t3] = $this->techs(3);
        [$order, $quote] = $this->orderWithTechs($admin, [$t1, $t2]);

        $this->assertSame([$t1->id, $t2->id], $order->service_technician_ids);
        $this->assertSame($t1->id, (int) $order->technician_user_id);

        // Prellenado desde cotización y documento Editar traen los técnicos.
        $state = \App\Services\Orders\OrderPresenter::fromQuoteState($quote);
        $this->assertSame([$t1->id, $t2->id], $state['service_technician_ids']);
        $doc = $this->actingAs($admin)->get(route('admin.orders-v2.edit', $order))->assertOk()->viewData('doc');
        $this->assertSame([$t1->id, $t2->id], $doc['order']['service_technician_ids']);
        $this->assertSame('Téc0 Campo', $doc['order']['service_technicians'][0]['name']);
        $this->assertStringContainsString('/servicio', $doc['urls']['service']);

        // Guardar con otra lista: valida ids y guarda el primero en technician_user_id.
        $items = $order->items->map(fn ($i) => ['id' => $i->id, 'product_id' => $i->product_id, 'name' => $i->product_name, 'qty_ordered' => $i->quantity_ordered,
            'warehouse_id' => $i->warehouse_id, 'unit_price' => $i->unit_price])->all();
        $base = ['customer_id' => $order->customer_id, 'quote_id' => $quote->id, 'items' => $items];

        $this->actingAs($admin)->putJson(route('admin.orders-v2.update', $order), $base + ['technician_ids' => [$t3->id, 999999]])
            ->assertStatus(422)->assertJsonValidationErrors(['technician_ids.1']);

        $this->actingAs($admin)->putJson(route('admin.orders-v2.update', $order), $base + ['technician_ids' => [$t3->id, $t1->id]])->assertOk();
        $order->refresh();
        $this->assertSame([$t3->id, $t1->id], $order->service_technician_ids);
        $this->assertSame($t3->id, (int) $order->technician_user_id);

        // Sin la clave no se tocan; lista vacía = quitar todos (Ver ya no cae a los de la cotización).
        $this->actingAs($admin)->putJson(route('admin.orders-v2.update', $order), $base)->assertOk();
        $this->assertSame([$t3->id, $t1->id], $order->fresh()->service_technician_ids);
        $this->actingAs($admin)->putJson(route('admin.orders-v2.update', $order), $base + ['technician_ids' => []])->assertOk();
        $order->refresh();
        $this->assertNull($order->service_technician_ids);
        $this->assertNull($order->technician_user_id);

        // F4 de técnicos servida desde orders-v2.
        $rows = $this->actingAs($admin)->getJson(route('admin.orders-v2.f4', 'technicians'))->assertOk()->json('rows');
        $this->assertContains($t1->id, array_column($rows, 'id'));
    }

    public function test_ver_muestra_los_tecnicos_del_pedido_y_cae_a_los_de_la_cotizacion(): void
    {
        $admin = $this->makeAdmin();
        [$t1, $t2] = $this->techs(2);
        [$order] = $this->orderWithTechs($admin, [$t1]);
        $order->forceFill(['service_technician_ids' => [$t2->id], 'technician_user_id' => $t2->id])->save();

        $page = $this->actingAs($admin)->get(route('admin.orders-v2.show', $order))->assertOk()->viewData('page');
        $row = collect($page['service']['rows'])->firstWhere('l', 'Técnicos');
        $this->assertSame('Téc1 Campo', $row['v']);

        // Pedido viejo (columna null): los de la cotización.
        DB::table('sales_orders')->where('id', $order->id)->update(['service_technician_ids' => null, 'technician_user_id' => null]);
        $page = $this->actingAs($admin)->get(route('admin.orders-v2.show', $order))->assertOk()->viewData('page');
        $this->assertSame('Téc0 Campo', collect($page['service']['rows'])->firstWhere('l', 'Técnicos')['v']);
        $this->assertNotNull($page['service']['generateUrl']);
    }

    public function test_generar_servicio_crea_la_orden_ligada_con_tecnicos_y_no_duplica(): void
    {
        $admin = $this->makeAdmin();
        [$t1, $t2] = $this->techs(2);
        [$order, $quote, $type] = $this->orderWithTechs($admin, [$t1, $t2]);

        $res = $this->actingAs($admin)->postJson(route('admin.orders-v2.service', $order))->assertCreated()
            ->assertJsonPath('created', true)->json();
        $service = TechnicalService::findOrFail($res['service']['id']);
        $this->assertSame($order->customer_id, (int) $service->customer_id);
        $this->assertSame($quote->id, (int) $service->from_quote_id);
        $this->assertSame($type->id, (int) $service->service_type_id);
        $this->assertSame('2027-01-15', $service->service_date->toDateString());
        $this->assertEquals(6.0, (float) $service->estimated_duration);
        $this->assertStringContainsString($order->order_number, $service->description);
        $this->assertEqualsCanonicalizing([$t1->id, $t2->id], $service->assignedTechnicians()->pluck('users.id')->all());
        $this->assertTrue(DB::table('document_links')->where('from_type', 'sales_order')->where('from_id', $order->id)
            ->where('to_type', 'technical_service')->where('to_id', $service->id)->exists());

        // Segunda vez: devuelve el existente, sin duplicar.
        $this->actingAs($admin)->postJson(route('admin.orders-v2.service', $order))->assertOk()
            ->assertJsonPath('created', false)->assertJsonPath('service.id', $service->id);
        $this->assertSame(1, TechnicalService::count());

        // Ver: pestaña Servicio técnico y Documentos con la liga.
        $page = $this->actingAs($admin)->get(route('admin.orders-v2.show', $order))->assertOk()->viewData('page');
        $this->assertSame($service->service_number, $page['service']['number']);
        $this->assertNotNull($page['service']['href']);
        $this->assertNull($page['service']['generateUrl']);
        $doc = collect($page['documents'])->firstWhere('type', 'Servicio técnico');
        $this->assertSame($service->service_number, $doc['number']);
        $this->assertNotNull($doc['href']);
        $this->actingAs($admin)->get(route('admin.orders-v2.show', ['order' => $order->id, 'tab' => 'servicio']))->assertOk()->assertSee($service->service_number);

        // Editar: el estado trae el servicio generado.
        $d = $this->actingAs($admin)->get(route('admin.orders-v2.edit', $order))->assertOk()->viewData('doc');
        $this->assertSame($service->id, $d['order']['service']['id']);
    }

    public function test_generar_servicio_sin_cotizacion_usa_tipo_activo_y_respeta_permisos(): void
    {
        $admin = $this->makeAdmin();
        [$t1] = $this->techs(1);
        $customer = $this->makeCustomer();
        $this->actingAs($admin);
        $order = app(SalesOrderService::class)->createManual(['customer_id' => $customer->id, 'items' => [['name' => 'Refacción', 'qty_ordered' => 1]], 'technician_ids' => [$t1->id]]);
        $this->assertSame([$t1->id], $order->fresh()->service_technician_ids);

        // Sin tipos de servicio: 422 con mensaje.
        $this->actingAs($admin)->postJson(route('admin.orders-v2.service', $order))->assertStatus(422)->assertJsonValidationErrors(['service_type_id']);

        ServiceType::create(['code' => 'SRV-MANT', 'name' => 'Mantenimiento', 'is_active' => true]);
        $res = $this->actingAs($admin)->postJson(route('admin.orders-v2.service', $order))->assertCreated()->json('service');
        $service = TechnicalService::findOrFail($res['id']);
        $this->assertNull($service->from_quote_id);
        $this->assertSame([$t1->id], $service->assignedTechnicians()->pluck('users.id')->all());

        // Pedido cancelado: no genera.
        $other = app(SalesOrderService::class)->createManual(['customer_id' => $customer->id, 'items' => [['name' => 'X', 'qty_ordered' => 1]]]);
        $other->forceFill(['status' => 'cancelado'])->save();
        $this->actingAs($admin)->postJson(route('admin.orders-v2.service', $other))->assertStatus(422);

        // Solo lectura de pedidos: 403.
        $role = Role::create(['name_role' => 'Consulta pedidos', 'name_role_es' => 'Consulta pedidos']);
        $this->grant($role, 'sales-orders', ['view']);
        $this->grant($role, 'orders-v2', ['view']);
        $viewer = $this->makeUser($role);
        $this->actingAs($viewer)->postJson(route('admin.orders-v2.service', $order))->assertForbidden();
    }
}
