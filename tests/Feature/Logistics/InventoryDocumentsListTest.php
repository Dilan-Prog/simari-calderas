<?php

namespace Tests\Feature\Logistics;

use App\Models\InventoryDocument;
use App\Models\InventoryDocumentItem;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Documentos de inventario · Vista general en la hoja ALV compartida: datos, filtros, indicadores y eliminar. */
class InventoryDocumentsListTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wh;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);
        $this->actingAs(User::create([
            'first_name' => 'Mariana', 'last_name' => 'Ruiz', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]));
        $this->wh = Warehouse::first() ?? Warehouse::create(['name' => 'Almacén Principal', 'is_active' => true]);
    }

    private function doc(string $number, array $over = [], array $items = []): InventoryDocument
    {
        $d = InventoryDocument::create($over + [
            'number' => $number, 'doc_date' => '2026-12-20', 'plan_date' => '2026-12-21', 'center' => '1000',
            'warehouse_id' => $this->wh->id, 'status' => 'por_contar', 'created_by_user_id' => auth()->id(),
        ]);
        foreach ($items as $i => [$counted, $recount, $book]) {
            InventoryDocumentItem::create(['document_id' => $d->id, 'position' => $i + 1, 'sku' => 'S' . $i, 'description' => 'x',
                'counted_qty' => $counted, 'recount_qty' => $recount, 'book_qty' => $book]);
        }

        return $d;
    }

    private function rows(array $q = []): array
    {
        return $this->getJson(route('admin.inventory.docs.data', $q))->assertOk()->json('rows');
    }

    public function test_index_usa_la_hoja_compartida(): void
    {
        $this->get(route('admin.inventory.docs.index', ['estado' => 'contado']))->assertOk()
            ->assertSee('data-sdl', false)->assertSee('stock-docs-list.js', false)->assertSee('Documentos de inventario')
            ->assertSee('"initialQuery":{"est":"contado"}', false)->assertSee('"editSuffix":""', false);
    }

    public function test_datos_filtros_orden_e_indicadores(): void
    {
        // Diferencias: el reconteo manda; sin contar no cuenta.
        $a = $this->doc('INV-2026-0001', ['inv_reference' => 'Anual'], [[5, null, 5], [4, null, 5], [4, 5, 5], [null, null, 9]]);
        $b = $this->doc('INV-2026-0002', ['status' => 'contado', 'doc_date' => '2026-12-22']);

        $res = $this->getJson(route('admin.inventory.docs.data'))->assertOk()->json();
        $this->assertSame([$b->id, $a->id], array_column($res['rows'], 'id'));
        $this->assertSame(['2', '1', '1', '0'], array_column($res['kpis'], 'value'));
        $row = $res['rows'][1];
        $this->assertSame([4, 1], [$row['items'], $row['diffs']]);
        $this->assertSame('20/12/2026', $row['doc_date']);
        $this->assertSame('Mariana Ruiz', $row['who']);
        $this->assertSame(route('admin.inventory.docs.edit', $a), $row['url']);

        $this->assertSame([$b->id], array_column($this->rows(['est' => 'contado']), 'id'));
        $this->assertSame([$a->id], array_column($this->rows(['q' => 'anual']), 'id'));
        $this->assertSame([], $this->rows(['alm' => $this->wh->id + 99]));
        $this->assertSame([$a->id], array_column($this->rows(['cf' => ['number' => '0001']]), 'id'));
        foreach (['number', 'doc_date', 'plan_date', 'center', 'warehouse', 'items', 'diffs', 'reference', 'who', 'status'] as $col) {
            $this->assertCount(2, $this->rows(['sort_col' => $col, 'sort_dir' => 'asc']), $col);
        }
        $this->assertSame([$b->id, $a->id], array_column($this->rows(['sort_col' => 'items', 'sort_dir' => 'asc']), 'id'));
    }

    public function test_eliminar_solo_sin_contabilizar(): void
    {
        $open = $this->doc('INV-2026-0001', [], [[1, null, 1]]);
        $posted = $this->doc('INV-2026-0002', ['status' => 'contabilizado', 'posted_at' => now()]);
        $ids = ['ids' => [$open->id, $posted->id]];

        $deps = collect($this->postJson(route('admin.inventory.docs.delete.dependencies'), $ids)->assertOk()->json('items'))->keyBy('id');
        $this->assertTrue($deps[$open->id]['deletable']);
        $this->assertCount(1, $deps[$open->id]['warnings']);
        $this->assertFalse($deps[$posted->id]['deletable']);

        $this->deleteJson(route('admin.inventory.docs.delete.destroy'), $ids)->assertOk()->assertJson(['deleted' => [$open->id]]);
        $this->assertDatabaseMissing('inventory_documents', ['id' => $open->id]);
        $this->assertDatabaseMissing('inventory_document_items', ['document_id' => $open->id]);
        $this->assertDatabaseHas('inventory_documents', ['id' => $posted->id]);
        $this->deleteJson(route('admin.inventory.docs.delete.destroy'), ['ids' => [$posted->id]])->assertStatus(422);
    }
}
