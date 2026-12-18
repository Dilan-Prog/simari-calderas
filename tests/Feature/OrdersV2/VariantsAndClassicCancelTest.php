<?php

namespace Tests\Feature\OrdersV2;

use App\Models\SalesOrder;
use App\Models\Setting;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Variantes guardadas de la hoja de Pedidos v2 (grid=orders-v2) y «Cancelar» con motivo en la vista clásica. */
class VariantsAndClassicCancelTest extends TestCase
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

    private function layoutConfig(): array
    {
        return [
            'columns' => [['key' => 'order_number', 'visible' => true, 'width' => 120], ['key' => 'customer', 'visible' => false]],
            'sort' => ['col' => 'order_number', 'dir' => 'desc'],
            'filters' => [],
            'perPage' => 50,
            'query' => ['status' => 'pendiente'],
        ];
    }

    public function test_variantes_guardadas_con_clave_orders_v2(): void
    {
        $this->enableOrdersV2();
        $admin = $this->makeAdmin();

        // La lista recibe la ruta de layouts y el botón «Guardar layout como variante».
        $this->actingAs($admin)->get(route('admin.orders-v2.index'))->assertOk()
            ->assertSee('Guardar layout como variante')
            ->assertSee(str_replace('/', '\/', route('admin.orders-v2.layouts.index')), false);

        // Crear (aunque el cliente mande otra clave, la ruta fija orders-v2).
        $id = $this->actingAs($admin)->postJson(route('admin.orders-v2.layouts.store'), [
            'grid' => 'quotes-v2', 'name' => 'Mis pendientes', 'is_default' => true, 'config' => $this->layoutConfig(),
        ])->assertOk()->json('id');
        $this->assertSame('orders-v2', DB::table('sap_grid_layouts')->where('id', $id)->value('grid_key'));

        // Otra hoja (cotizaciones) no la ve; la de pedidos sí, como predeterminada y con su consulta.
        $this->assertSame(0, DB::table('sap_grid_layouts')->where('grid_key', 'quotes-v2')->count());
        $this->actingAs($admin)->getJson(route('admin.orders-v2.layouts.index'))->assertOk()
            ->assertJsonCount(1, 'layouts')
            ->assertJsonPath('layouts.0.name', 'Mis pendientes')
            ->assertJsonPath('layouts.0.is_default', true)
            ->assertJsonPath('layouts.0.config.query.status', 'pendiente');

        // Nombre repetido en la misma hoja: 422.
        $this->actingAs($admin)->postJson(route('admin.orders-v2.layouts.store'), ['name' => 'mis pendientes', 'config' => $this->layoutConfig()])
            ->assertStatus(422)->assertJsonValidationErrors('name');

        // Actualizar y borrar.
        $this->actingAs($admin)->putJson(route('admin.orders-v2.layouts.update', $id), ['is_default' => false, 'config' => $this->layoutConfig()])->assertOk();
        $this->assertFalse((bool) DB::table('sap_grid_layouts')->where('id', $id)->value('is_default'));
        $this->actingAs($admin)->deleteJson(route('admin.orders-v2.layouts.destroy', $id))->assertOk();
        $this->assertDatabaseMissing('sap_grid_layouts', ['id' => $id]);
    }

    public function test_layouts_de_pedidos_respetan_el_interruptor_y_el_dueno(): void
    {
        $admin = $this->makeAdmin();
        Setting::set('ui.sap_orders', '0');
        $this->actingAs($admin)->getJson(route('admin.orders-v2.layouts.index'))->assertNotFound();

        $this->enableOrdersV2();
        $other = $this->makeAdmin();
        $id = $this->actingAs($other)->postJson(route('admin.orders-v2.layouts.store'), ['name' => 'Ajena', 'config' => $this->layoutConfig()])->assertOk()->json('id');
        $this->actingAs($admin)->getJson(route('admin.orders-v2.layouts.index'))->assertOk()->assertJsonCount(0, 'layouts');
        $this->actingAs($admin)->deleteJson(route('admin.orders-v2.layouts.destroy', $id))->assertNotFound();
    }

    public function test_clasica_cancelar_exige_motivo_y_lo_guarda(): void
    {
        $admin = $this->makeAdmin();
        $order = $this->order();

        // La ficha clásica trae el diálogo con el motivo obligatorio.
        $this->actingAs($admin)->get(route('admin.sales-orders.show', $order))->assertOk()
            ->assertSee('cancelOrderModal', false)->assertSee('Motivo de la cancelación (obligatorio)');

        $this->actingAs($admin)->patchJson(route('admin.sales-orders.update-status', $order), ['status' => 'cancelado'])
            ->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->actingAs($admin)->patchJson(route('admin.sales-orders.update-status', $order), ['status' => 'cancelado', 'reason' => '   '])
            ->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->assertNotSame('cancelado', $order->fresh()->status);

        $this->actingAs($admin)->patchJson(route('admin.sales-orders.update-status', $order), ['status' => 'cancelado', 'reason' => 'El cliente desistió'])
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('cancel_reason', 'El cliente desistió');
        $order->refresh();
        $this->assertSame('cancelado', $order->status);
        $this->assertSame('El cliente desistió', $order->cancel_reason);

        // La ficha clásica muestra el motivo y ya no ofrece cancelar.
        $this->actingAs($admin)->get(route('admin.sales-orders.show', $order))->assertOk()
            ->assertSee('Motivo de la cancelación:')->assertSee('El cliente desistió')->assertDontSee('id="btnCancelOrder"', false)->assertDontSee('id="cancelOrderModal"', false);
    }

    public function test_clasica_otros_estados_no_piden_motivo(): void
    {
        $admin = $this->makeAdmin();
        $order = $this->order();

        // «En preparación» ya no se pone a mano (flujo de Requisición); regresar a Revisión no pide motivo.
        $this->actingAs($admin)->patchJson(route('admin.sales-orders.update-status', $order), ['status' => 'en_preparacion'])->assertStatus(422);
        $order->update(['status' => 'aprobado']);
        $this->actingAs($admin)->patchJson(route('admin.sales-orders.update-status', $order), ['status' => 'pendiente'])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertNull($order->fresh()->cancel_reason);
        $this->actingAs($admin)->patchJson(route('admin.sales-orders.update-status', $order), ['status' => 'entregado'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
    }
}
