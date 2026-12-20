<?php

namespace Tests\Feature\PaymentsV2;

use App\Http\Controllers\Backend\PaymentsV2\ListController;
use App\Models\Payment;
use App\Models\SapCatalogOption;
use App\Support\SapCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lupa «Tipo» de Finanzas › Pagos (19 dic 2026): tipos de pago editables (crear, editar, activar/desactivar,
 * eliminar). Cada tipo se liga a cobro (in · cliente · CxC) o pago (out · proveedor · CxP), y esa base manda.
 */
class PaymentTypesTest extends TestCase
{
    use RefreshDatabase;
    use PaymentsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enablePaymentsV2();
        SapCatalogOption::flushTableCache();
        SapCatalog::flushBaseCache();
    }

    public function test_la_lupa_tipo_trae_los_dos_del_sistema_y_la_barra_de_edicion(): void
    {
        $admin = $this->adminUser();
        $r = $this->actingAs($admin)->getJson(route('admin.sap-catalogs.index', 'payment-types'))->assertOk();
        $this->assertSame(['in', 'out'], array_column($r->json('rows'), 'id'));
        $this->assertSame('out', $r->json('rows.1.dataAttrs.base'));
        $this->assertSame('pago', $r->json('rows.1.base'));
        foreach (['createUrl', 'editUrl', 'toggleUrl', 'deleteUrl', 'createFields'] as $k) {
            $this->assertNotNull($r->json($k), 'sin ' . $k);
        }
        $this->assertContains('base', array_column($r->json('createFields'), 'key'));

        // La ficha Crear usa la lupa del catálogo y cada opción lleva su base.
        $this->actingAs($admin)->get(route('admin.payments-v2.create'))->assertOk()
            ->assertSee('catalogos-sap/payment-types', false)
            ->assertSee('data-base="out"', false);
    }

    public function test_crear_editar_desactivar_y_eliminar_un_tipo(): void
    {
        $admin = $this->adminUser();
        $store = route('admin.sap-catalogs.store', 'payment-types');

        $this->actingAs($admin)->postJson($store, ['code' => 'Anticipo', 'name' => 'Anticipo de cliente', 'base' => 'cobro'])
            ->assertOk()->assertJsonPath('row.id', 'anticipo')->assertJsonPath('row.dataAttrs.base', 'in')->assertJsonPath('row.origin', 'Creada');
        // Sin base, clave con espacios o duplicada.
        $this->actingAs($admin)->postJson($store, ['code' => 'devolucion', 'name' => 'Devolución'])->assertStatus(422)->assertJsonValidationErrors('base');
        $this->actingAs($admin)->postJson($store, ['code' => 'mi tipo', 'name' => 'X', 'base' => 'pago'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->actingAs($admin)->postJson($store, ['code' => 'anticipo', 'name' => 'X', 'base' => 'pago'])->assertStatus(422)->assertJsonValidationErrors('code');

        // Editar: nombre y base del creado.
        $this->actingAs($admin)->putJson(route('admin.sap-catalogs.update', ['payment-types', 'anticipo']), ['code' => 'anticipo', 'name' => 'Anticipo a proveedor', 'base' => 'pago'])
            ->assertOk()->assertJsonPath('row.dataAttrs.base', 'out');
        $this->assertSame(['Anticipo a proveedor', 'out'], SapCatalog::paymentTypes()['anticipo']);

        // Los del sistema: se renombran, su base no cambia y no se eliminan (quedan desactivados).
        $this->actingAs($admin)->putJson(route('admin.sap-catalogs.update', ['payment-types', 'in']), ['name' => 'Cobro', 'base' => 'pago'])->assertOk();
        $this->assertSame(['Cobro', 'in'], SapCatalog::paymentTypes()['in']);
        $this->actingAs($admin)->deleteJson(route('admin.sap-catalogs.destroy', ['payment-types', 'out']))->assertOk()->assertJsonPath('deleted', false);
        $this->assertArrayNotHasKey('out', SapCatalog::paymentTypes(true));
        $this->actingAs($admin)->postJson(route('admin.sap-catalogs.toggle', ['payment-types', 'out']))->assertOk();

        // El creado sí se elimina.
        $this->actingAs($admin)->deleteJson(route('admin.sap-catalogs.destroy', ['payment-types', 'anticipo']))->assertOk()->assertJsonPath('deleted', true);
        $this->assertArrayNotHasKey('anticipo', SapCatalog::paymentTypes());
    }

    public function test_un_pago_con_tipo_creado_usa_su_base_y_lo_muestra_en_el_listado(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin)->postJson(route('admin.sap-catalogs.store', 'payment-types'), ['code' => 'anticipo', 'name' => 'Anticipo de cliente', 'base' => 'cobro'])->assertOk();
        $c = $this->customer();

        $id = $this->actingAs($admin)->postJson(route('admin.payments-v2.store'), [
            'direction' => 'anticipo', 'customer_id' => $c->id, 'payment_date' => now()->format('d/m/Y'), 'amount' => '500', 'currency' => 'MXN',
        ])->assertCreated()->json('payment.id');
        $p = Payment::findOrFail($id);
        $this->assertSame('in', $p->direction);
        $this->assertSame('anticipo', $p->payment_type);
        $this->assertSame((int) $c->id, (int) $p->customer_id);
        $this->assertSame('Anticipo de cliente', ListController::row($p)['direction_label']);

        // Un tipo que no existe se rechaza.
        $this->actingAs($admin)->postJson(route('admin.payments-v2.store'), [
            'direction' => 'nada', 'customer_id' => $c->id, 'payment_date' => now()->format('d/m/Y'), 'amount' => '500', 'currency' => 'MXN',
        ])->assertStatus(422)->assertJsonValidationErrors('direction');
    }
}
