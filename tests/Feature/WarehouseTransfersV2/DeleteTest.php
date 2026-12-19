<?php

namespace Tests\Feature\WarehouseTransfersV2;

use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Traspasos v2 · Eliminar: solo borradores; dependencias que bloquean (estado, movimientos) y cascada de partidas. */
class DeleteTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;
    use TransfersV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTransfers();
    }

    public function test_dependencias_bloquean_si_no_es_borrador(): void
    {
        $draft = $this->draft();
        $sent = $this->draft([['product_id' => $this->p1->id, 'quantity' => 1], ['product_id' => $this->p2->id, 'quantity' => 1]]);
        $this->svc()->ship($sent, $this->admin->id);

        $items = collect($this->postJson(route('admin.warehouse-transfers-v2.delete.dependencies'), ['ids' => [$draft->id, $sent->id]])->assertOk()->json('items'))->keyBy('id');
        $this->assertTrue($items[$draft->id]['deletable']);
        $this->assertSame([], $items[$draft->id]['blockers']);
        $this->assertStringContainsString('se borra en cascada', $items[$draft->id]['warnings'][0]);

        $this->assertFalse($items[$sent->id]['deletable']);
        $this->assertSame('Estatus «En tránsito»: solo se pueden eliminar traspasos en borrador', $items[$sent->id]['blockers'][0]);
        $this->assertStringContainsString('2 movimientos de inventario ligados', $items[$sent->id]['blockers'][1]);
        $this->assertStringContainsString('Cancelar traspaso', $items[$sent->id]['alternative']);
    }

    public function test_elimina_borradores_y_sus_partidas(): void
    {
        $draft = $this->draft();
        $sent = $this->draft();
        $this->svc()->ship($sent, $this->admin->id);

        $res = $this->deleteJson(route('admin.warehouse-transfers-v2.delete.destroy'), ['ids' => [$draft->id, $sent->id]])->assertOk();
        $this->assertSame([$draft->id], $res->json('deleted'));
        $this->assertNull(WarehouseTransfer::find($draft->id));
        $this->assertSame(0, WarehouseTransferLine::where('transfer_id', $draft->id)->count());
        $this->assertNotNull(WarehouseTransfer::find($sent->id));
    }

    public function test_no_elimina_si_ninguno_es_borrador(): void
    {
        $sent = $this->draft();
        $this->svc()->ship($sent, $this->admin->id);
        $this->deleteJson(route('admin.warehouse-transfers-v2.delete.destroy'), ['ids' => [$sent->id]])->assertStatus(422);
        $this->assertNotNull(WarehouseTransfer::find($sent->id));
    }
}
