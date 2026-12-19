<?php

namespace Tests\Feature\WarehouseTransfersV2;

use App\Models\InventoryMovement;
use App\Models\WarehouseTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Traspasos v2 · Ficha: crear, ver, editar (solo borrador), enviar, recibir con diferencias, cancelar, F4 de producto. */
class FichaTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;
    use TransfersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTransfers();
    }

    public function test_crear_pinta_el_formulario_con_f4_y_partidas(): void
    {
        $this->get(route('admin.warehouse-transfers-v2.create'))->assertOk()
            ->assertSee('Nuevo traspaso')->assertSee('Almacén origen')->assertSee('Almacén destino')
            ->assertSee('data-f4', false)->assertSee('trfLines', false)->assertSee('+ Agregar producto')->assertSee('Se asigna al guardar');
    }

    public function test_guardar_valida_como_el_diseno(): void
    {
        $url = route('admin.warehouse-transfers-v2.store');
        $this->postJson($url, ['from_warehouse_id' => $this->a->id, 'to_warehouse_id' => $this->a->id, 'lines' => []])->assertStatus(422)
            ->assertJsonPath('errors.to_warehouse_id.0', 'El almacén destino debe ser distinto al de origen.')
            ->assertJsonPath('errors.lines.0', 'Agrega al menos una partida.');
        $this->postJson($url, ['from_warehouse_id' => '', 'to_warehouse_id' => $this->b->id, 'lines' => [['product_id' => $this->p1->id, 'quantity' => 1]]])->assertStatus(422)
            ->assertJsonPath('errors.from_warehouse_id.0', 'Selecciona el almacén origen.');
        $this->postJson($url, ['from_warehouse_id' => $this->a->id, 'to_warehouse_id' => $this->b->id, 'lines' => [['product_id' => $this->p1->id, 'quantity' => '0']]])->assertStatus(422)
            ->assertJsonPath('errors.lines.0', 'Partida 1: la cantidad debe ser un entero mayor a cero.');
        $this->assertSame(0, WarehouseTransfer::count());
    }

    public function test_guardar_crea_borrador_con_el_servicio(): void
    {
        $res = $this->postJson(route('admin.warehouse-transfers-v2.store'), [
            'from_warehouse_id' => $this->a->id, 'to_warehouse_id' => $this->b->id, 'notes' => 'Temporada',
            'lines' => [['product_id' => $this->p1->id, 'quantity' => 2], ['product_id' => $this->p1->id, 'quantity' => 1], ['product_id' => $this->p2->id, 'quantity' => 1]],
        ])->assertOk();
        $t = WarehouseTransfer::firstOrFail();
        $this->assertSame('borrador', $t->status);
        $this->assertMatchesRegularExpression('/^TRA-\d{4}-0001$/', $t->number);
        $this->assertSame(3, (int) $t->lines()->where('product_id', $this->p1->id)->value('quantity')); // repetidos se unen
        $this->assertSame(route('admin.warehouse-transfers-v2.show', $t->id), $res->json('redirect'));
        $this->assertSame(10, $this->bal($this->a, $this->p1)); // borrador no mueve stock
    }

    public function test_ver_muestra_cabecera_pestanas_y_historial(): void
    {
        $t = $this->draft();
        $this->get(route('admin.warehouse-transfers-v2.show', $t->id))->assertOk()
            ->assertSee($t->number)->assertSee('Almacén Principal → Bodega Monterrey')->assertSee('Borrador')
            ->assertSee('Partidas')->assertSee('Movimientos')->assertSee('Historial')
            ->assertSee('Creó el traspaso en borrador')->assertSee($this->p1->sku)
            ->assertDontSee('data-sap-tab-panel="recepcion"', false);
    }

    public function test_copiar_trae_origen_destino_y_partidas(): void
    {
        $t = $this->draft();
        $this->get(route('admin.warehouse-transfers-v2.create', ['copiar' => $t->id]))->assertOk()->assertSee($this->p1->sku);
    }

    public function test_editar_solo_en_borrador_y_actualiza(): void
    {
        $t = $this->draft();
        $this->get(route('admin.warehouse-transfers-v2.edit', $t->id))->assertOk()->assertSee('Modo editar');
        $this->putJson(route('admin.warehouse-transfers-v2.update', $t->id), [
            'from_warehouse_id' => $this->a->id, 'to_warehouse_id' => $this->b->id, 'notes' => 'Cambiado',
            'lines' => [['product_id' => $this->p2->id, 'quantity' => 2]],
        ])->assertOk();
        $this->assertSame('Cambiado', $t->fresh()->notes);
        $this->assertSame([$this->p2->id], $t->lines()->pluck('product_id')->all());

        $this->svc()->ship($t->fresh(), $this->admin->id);
        $this->get(route('admin.warehouse-transfers-v2.edit', $t->id))->assertRedirect(route('admin.warehouse-transfers-v2.show', $t->id));
        $this->putJson(route('admin.warehouse-transfers-v2.update', $t->id), [
            'from_warehouse_id' => $this->a->id, 'to_warehouse_id' => $this->b->id, 'lines' => [['product_id' => $this->p2->id, 'quantity' => 1]],
        ])->assertStatus(422);
    }

    public function test_enviar_recibir_completo_mueve_stock_con_el_servicio(): void
    {
        $t = $this->draft([['product_id' => $this->p1->id, 'quantity' => 4]]);
        $this->postJson(route('admin.warehouse-transfers-v2.ship', $t->id))->assertOk();
        $this->assertSame('en_transito', $t->fresh()->status);
        $this->assertSame(6, $this->bal($this->a, $this->p1));

        $this->get(route('admin.warehouse-transfers-v2.show', $t->id))->assertOk()->assertSee('data-sap-tab-panel="recepcion"', false)->assertSee('Confirmar recepción');

        $this->postJson(route('admin.warehouse-transfers-v2.receive', $t->id), ['received' => [], 'receipt_notes' => ''])->assertOk();
        $this->assertSame('recibido', $t->fresh()->status);
        $this->assertSame(4, $this->bal($this->b, $this->p1));
        $this->assertSame(2, InventoryMovement::where('reference_type', WarehouseTransfer::class)->where('reference_id', $t->id)->count());

        $this->get(route('admin.warehouse-transfers-v2.show', $t->id))->assertOk()->assertSee('Confirmó la recepción')->assertSee('Envió el traspaso');
    }

    public function test_enviar_sin_saldo_falla_con_mensaje(): void
    {
        $t = $this->draft([['product_id' => $this->p2->id, 'quantity' => 50]]);
        $this->postJson(route('admin.warehouse-transfers-v2.ship', $t->id))->assertStatus(422)->assertJsonFragment(['message' => 'Saldo insuficiente en origen para "Válvula de seguridad": disponible 5, solicitado 50.']);
        $this->assertSame('borrador', $t->fresh()->status);
    }

    public function test_recepcion_con_diferencias_exige_nota(): void
    {
        $t = $this->draft([['product_id' => $this->p1->id, 'quantity' => 5]]);
        $this->svc()->ship($t, $this->admin->id);
        $line = $t->lines()->first();

        $this->postJson(route('admin.warehouse-transfers-v2.receive', $t->id), ['received' => [$line->id => 3], 'receipt_notes' => ''])->assertStatus(422)
            ->assertJsonPath('errors.receipt_notes.0', 'Hay diferencias entre lo enviado y lo recibido: la nota de recepción es obligatoria.');
        $this->postJson(route('admin.warehouse-transfers-v2.receive', $t->id), ['received' => [$line->id => 9], 'receipt_notes' => 'x'])->assertStatus(422);

        $this->postJson(route('admin.warehouse-transfers-v2.receive', $t->id), ['received' => [$line->id => 3], 'receipt_notes' => 'Llegaron 2 golpeadas'])->assertOk();
        $this->assertSame(3, $this->bal($this->b, $this->p1));
        $this->assertSame(3, (int) $line->fresh()->received_quantity);
        $this->get(route('admin.warehouse-transfers-v2.show', $t->id))->assertOk()->assertSee('Llegaron 2 golpeadas')->assertSee($this->p1->sku . ': 5 → 3');
        $row = collect($this->getJson(route('admin.warehouse-transfers-v2.data'))->json('rows'))->firstWhere('id', $t->id);
        $this->assertSame(1, $row['diffs']);
    }

    public function test_cancelar_en_transito_regresa_stock(): void
    {
        $t = $this->draft([['product_id' => $this->p1->id, 'quantity' => 4]]);
        $this->svc()->ship($t, $this->admin->id);
        $this->postJson(route('admin.warehouse-transfers-v2.cancel', $t->id))->assertOk();
        $this->assertSame('cancelado', $t->fresh()->status);
        $this->assertSame(10, $this->bal($this->a, $this->p1));
        $this->postJson(route('admin.warehouse-transfers-v2.cancel', $t->id))->assertOk(); // idempotente
    }

    public function test_f4_de_producto_trae_saldo_en_origen(): void
    {
        $res = $this->getJson(route('admin.warehouse-transfers-v2.f4.products', ['q' => $this->p1->sku, 'warehouse_id' => $this->a->id]))->assertOk();
        $this->assertTrue($res->json('serverSearch'));
        $this->assertSame(10, $res->json('rows.0.available'));
        $this->assertSame($this->p1->sku, $res->json('rows.0.sku'));

        $b = $this->getJson(route('admin.warehouse-transfers-v2.balances', ['warehouse_id' => $this->a->id, 'ids' => [$this->p1->id, $this->p2->id]]))->assertOk();
        $this->assertSame(5, $b->json('balances.' . $this->p2->id));
    }
}
