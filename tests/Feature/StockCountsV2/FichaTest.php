<?php

namespace Tests\Feature\StockCountsV2;

use App\Models\InventoryMovement;
use App\Models\StockCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Conteos v2 · Ficha: crear (validaciones), captura por línea, cerrar, generar ajustes con motivo, eliminar. */
class FichaTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;
    use CountsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCounts();
    }

    public function test_crear_pinta_formulario(): void
    {
        $this->get(route('admin.stock-counts-v2.create'))->assertOk()
            ->assertSee('Nuevo conteo')->assertSee('Qué productos contar')->assertSee('Todos los productos con saldo en el almacén')
            ->assertSee('data-f4', false)->assertSee('Se asigna al guardar');
    }

    public function test_crear_valida_como_el_diseno(): void
    {
        $url = route('admin.stock-counts-v2.store');
        $this->postJson($url, ['warehouse_id' => '', 'mode' => 'all'])->assertStatus(422)->assertJsonPath('errors.warehouse_id.0', 'Selecciona el almacén a contar.');
        $this->postJson($url, ['warehouse_id' => $this->w->id, 'mode' => 'category'])->assertStatus(422)->assertJsonPath('errors.category_id.0', 'Elegiste contar una categoría: selecciona cuál.');
        $this->postJson($url, ['warehouse_id' => $this->w->id, 'mode' => 'products', 'product_ids' => []])->assertStatus(422)->assertJsonPath('errors.product_ids.0', 'Agrega al menos un producto a contar.');
        $empty = \App\Models\Warehouse::create(['name' => 'Vacío', 'is_active' => true]);
        $this->postJson($url, ['warehouse_id' => $empty->id, 'mode' => 'all'])->assertStatus(422)->assertJsonPath('errors.mode.0', 'No hay productos para contar con ese criterio.');
        $this->assertSame(0, StockCount::count());
    }

    public function test_crear_toma_la_foto_del_stock(): void
    {
        $res = $this->postJson(route('admin.stock-counts-v2.store'), ['warehouse_id' => $this->w->id, 'mode' => 'all', 'notes' => 'Fin de año'])->assertOk();
        $c = StockCount::firstOrFail();
        $this->assertSame('abierto', $c->status);
        $this->assertSame(2, $c->lines()->count());
        $this->assertSame(10, $this->lineOf($c, $this->p1)->system_quantity);
        $this->assertStringContainsString('?tab=captura', $res->json('redirect'));

        $this->postJson(route('admin.stock-counts-v2.store'), ['warehouse_id' => $this->w->id, 'mode' => 'products', 'product_ids' => [$this->p2->id]])->assertOk();
        $this->assertSame(1, StockCount::latest('id')->first()->lines()->count());
    }

    public function test_ver_captura_cerrar_y_ajustar_con_motivo(): void
    {
        $c = $this->newCount();
        $this->get(route('admin.stock-counts-v2.show', $c->id))->assertOk()
            ->assertSee($c->number)->assertSee('Bodega Monterrey')->assertSee('Productos a contar')->assertSee('data-count=', false)->assertSee('Creó el conteo');

        $l1 = $this->lineOf($c, $this->p1);
        $l2 = $this->lineOf($c, $this->p2);
        $this->patchJson(route('admin.stock-counts-v2.lines.update', [$c->id, $l1->id]), ['counted_quantity' => 'x'])->assertStatus(422);
        $r = $this->patchJson(route('admin.stock-counts-v2.lines.update', [$c->id, $l1->id]), ['counted_quantity' => '7'])->assertOk();
        $this->assertSame(-3, $r->json('difference'));
        $this->assertEquals(-300, $r->json('value'));
        $this->assertSame(1, $r->json('counted'));
        $this->assertSame('en_conteo', $r->json('status'));
        $this->patchJson(route('admin.stock-counts-v2.lines.update', [$c->id, $l2->id]), ['counted_quantity' => '5'])->assertOk()->assertJsonPath('diffs', 2);

        // Generar ajustes antes de cerrar → error del servicio
        $this->postJson(route('admin.stock-counts-v2.adjust', $c->id), ['adj_note' => 'x'])->assertStatus(422);

        $this->postJson(route('admin.stock-counts-v2.close', $c->id))->assertOk();
        $this->assertSame('cerrado', $c->fresh()->status);
        $this->patchJson(route('admin.stock-counts-v2.lines.update', [$c->id, $l1->id]), ['counted_quantity' => '9'])->assertStatus(422);
        $this->get(route('admin.stock-counts-v2.show', $c->id))->assertOk()->assertSee('Por ajustar')->assertSee('Generar ajustes')->assertSee('−$250.00');

        $this->postJson(route('admin.stock-counts-v2.adjust', $c->id), ['adj_note' => ''])->assertStatus(422)
            ->assertJsonPath('errors.adj_note.0', 'Hay 2 diferencias: escribe el motivo antes de generar los ajustes.');
        $this->postJson(route('admin.stock-counts-v2.adjust', $c->id), ['adj_note' => 'Merma por cubetas dañadas'])->assertOk();

        $this->assertSame('ajustado', $c->fresh()->status);
        $this->assertSame(7, $this->bal($this->p1));
        $this->assertSame(5, $this->bal($this->p2));
        $moves = InventoryMovement::where('reference_type', StockCount::class)->where('reference_id', $c->id)->get();
        $this->assertCount(2, $moves);
        $this->assertTrue($moves->every(fn ($m) => str_contains($m->notes, 'Motivo: Merma por cubetas dañadas')));
        $this->assertStringContainsString('Motivo del ajuste: Merma', $c->fresh()->notes);
        $this->get(route('admin.stock-counts-v2.show', $c->id))->assertOk()->assertSee('Movimientos de ajuste generados')->assertSee('Disminuir')->assertSee('Generó los ajustes de inventario')->assertSee('Cerró el conteo');

        // Idempotente: otro «Generar ajustes» no vuelve a mover stock
        $this->postJson(route('admin.stock-counts-v2.adjust', $c->id), ['adj_note' => ''])->assertOk();
        $this->assertSame(7, $this->bal($this->p1));
    }

    public function test_ajustar_sin_diferencias_no_pide_motivo(): void
    {
        $c = $this->newCount();
        $this->svc()->saveLine($c, $this->lineOf($c, $this->p1)->id, 10);
        $this->svc()->close($c, $this->admin->id);
        $this->postJson(route('admin.stock-counts-v2.adjust', $c->id), [])->assertOk();
        $this->assertSame('ajustado', $c->fresh()->status);
        $this->assertSame(0, InventoryMovement::where('reference_type', StockCount::class)->count());
    }

    public function test_eliminar_solo_abiertos_con_dependencias(): void
    {
        $open = $this->newCount();
        $this->svc()->saveLine($open, $this->lineOf($open, $this->p1)->id, 8);
        $closed = $this->newCount();
        $this->svc()->saveLine($closed, $this->lineOf($closed, $this->p1)->id, 10);
        $this->svc()->close($closed, $this->admin->id);

        $items = collect($this->postJson(route('admin.stock-counts-v2.delete.dependencies'), ['ids' => [$open->id, $closed->id]])->assertOk()->json('items'))->keyBy('id');
        $this->assertTrue($items[$open->id]['deletable']);
        $this->assertStringContainsString('1 diferencia capturadas sin ajustar (−$200.00)', $items[$open->id]['warnings'][0]);
        $this->assertStringContainsString('1 línea capturada (se borra en cascada)', $items[$open->id]['warnings'][1]);
        $this->assertFalse($items[$closed->id]['deletable']);
        $this->assertStringContainsString('solo se pueden eliminar conteos abiertos o en conteo', $items[$closed->id]['blockers'][0]);

        $this->deleteJson(route('admin.stock-counts-v2.delete.destroy'), ['ids' => [$open->id, $closed->id]])->assertOk()->assertJsonPath('deleted', [$open->id]);
        $this->assertNull(StockCount::find($open->id));
        $this->assertNotNull(StockCount::find($closed->id));
        $this->deleteJson(route('admin.stock-counts-v2.delete.destroy'), ['ids' => [$closed->id]])->assertStatus(422);
    }

    public function test_f4_de_productos(): void
    {
        $res = $this->getJson(route('admin.stock-counts-v2.f4.products', ['q' => $this->p2->sku, 'warehouse_id' => $this->w->id]))->assertOk();
        $this->assertSame(4, $res->json('rows.0.balance'));
        $this->assertTrue($res->json('serverSearch'));
    }
}
