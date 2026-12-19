<?php

namespace Tests\Feature\StockCountsV2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Conteos v2 · Vista general: hoja, filtros, KPIs, variantes, menú de fila, cerrar en lote, exportar y permisos. */
class ListTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;
    use CountsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCounts();
    }

    public function test_index_pinta_hoja_kpis_y_variantes(): void
    {
        $this->get(route('admin.stock-counts-v2.index'))->assertOk()
            ->assertSee('Conteos físicos')->assertSee('POR AJUSTAR')->assertSee('AJUSTADOS')->assertSee('EN CONTEO')
            ->assertSee('Exportar diferencias')->assertSee('sap-f4-selects', false)->assertSee('stock-docs-list.js', false);
    }

    public function test_data_avance_diferencias_y_filtros(): void
    {
        $c = $this->newCount();
        $this->svc()->saveLine($c, $this->lineOf($c, $this->p1)->id, 8);
        $other = $this->newCount();

        $rows = collect($this->getJson(route('admin.stock-counts-v2.data'))->assertOk()->json('rows'))->keyBy('id');
        $r = $rows[$c->id];
        $this->assertSame('Bodega Monterrey', $r['warehouse']);
        $this->assertSame('1 / 2 (50 %)', $r['progress']);
        $this->assertSame(1, $r['diffs']);
        $this->assertSame('En conteo', $r['status_label']);
        $this->assertSame('Abierto', $rows[$other->id]['status_label']);

        $this->assertSame([$c->id], array_column($this->getJson(route('admin.stock-counts-v2.data', ['est' => 'en_conteo']))->json('rows'), 'id'));
        $this->assertCount(2, $this->getJson(route('admin.stock-counts-v2.data', ['est' => 'activos']))->json('rows'));
        $this->assertCount(2, $this->getJson(route('admin.stock-counts-v2.data', ['wh' => $this->w->id]))->json('rows'));
        $this->assertCount(0, $this->getJson(route('admin.stock-counts-v2.data', ['wh' => 999999]))->json('rows'));
        $this->assertSame([$other->id], array_column($this->getJson(route('admin.stock-counts-v2.data', ['q' => $other->number]))->json('rows'), 'id'));
        $k = collect($this->getJson(route('admin.stock-counts-v2.data'))->json('kpis'))->keyBy('key');
        $this->assertSame('2', $k['todos']['value']);
        $this->assertSame('1', $k['conteo']['value']);
    }

    public function test_menu_de_fila_y_cerrar_en_lote(): void
    {
        $c = $this->newCount();
        $menu = fn () => collect(collect($this->getJson(route('admin.stock-counts-v2.data'))->json('rows'))->firstWhere('id', $c->id)['menu'])->keyBy('id');
        $this->assertNotNull($menu()['close']['disabled']); // sin capturas no se cierra
        $this->assertNull($menu()['delete']['disabled']);

        $this->postJson(route('admin.stock-counts-v2.bulk'), ['action' => 'cerrar', 'ids' => [$c->id]])->assertStatus(422);
        $this->svc()->saveLine($c, $this->lineOf($c, $this->p1)->id, 10);
        $this->assertNull($menu()['close']['disabled']);
        $this->postJson(route('admin.stock-counts-v2.bulk'), ['action' => 'cerrar', 'ids' => [$c->id]])->assertOk()->assertJsonPath('done', [$c->id]);
        $this->assertSame('cerrado', $c->fresh()->status);
        $m = $menu();
        $this->assertNull($m['adjust']['disabled']);
        $this->assertNotNull($m['capture']['disabled']);
        $this->assertNotNull($m['delete']['disabled']);
    }

    public function test_exportar_diferencias_csv_de_varios(): void
    {
        $a = $this->newCount();
        $this->svc()->saveLine($a, $this->lineOf($a, $this->p1)->id, 7);
        $b = $this->newCount();
        $this->svc()->saveLine($b, $this->lineOf($b, $this->p2)->id, 5);

        $res = $this->get(route('admin.stock-counts-v2.export', ['ids' => $a->id . ',' . $b->id]))->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString($a->number, $csv);
        $this->assertStringContainsString($b->number, $csv);
        $this->assertStringContainsString('-300.00', $csv); // 3 faltantes × $100
        $this->assertStringContainsString('50.00', $csv);
        $this->assertStringContainsString('Total faltantes', $csv);
    }

    public function test_permisos(): void
    {
        $viewer = $this->userWithPerms([['stock-counts', 'view']]);
        $this->actingAs($viewer);
        $this->get(route('admin.stock-counts-v2.index'))->assertOk();
        $c = $this->newCount();
        $this->postJson(route('admin.stock-counts-v2.bulk'), ['action' => 'cerrar', 'ids' => [$c->id]])->assertForbidden();
        $this->patchJson(route('admin.stock-counts-v2.lines.update', [$c->id, $this->lineOf($c, $this->p1)->id]), ['counted_quantity' => 1])->assertForbidden();
        $this->deleteJson(route('admin.stock-counts-v2.delete.destroy'), ['ids' => [$c->id]])->assertForbidden();
        $this->assertContains($this->get(route('admin.stock-counts-v2.create'))->status(), [302, 403]);
    }
}
