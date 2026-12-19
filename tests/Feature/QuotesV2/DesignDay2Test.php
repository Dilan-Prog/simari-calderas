<?php

namespace Tests\Feature\QuotesV2;

use App\Models\Quote;
use App\Models\Role;
use App\Models\ServiceType;
use App\Models\Warehouse;
use App\Services\Quotes\QuoteV2Presenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cambios de diseño del 13 dic (Cotizaciones v2): fecha de entrega y almacén por posición, almacén de cabecera,
 * varios técnicos, descripción de catálogo no editable, SKU del proveedor, ayudas de almacenes y técnicos con
 * situación, y disponibilidad por almacén con libre / reservado / calidad / bloqueado.
 */
class DesignDay2Test extends TestCase
{
    use RefreshDatabase;
    use QuotesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableQuotesV2();
    }

    private function makeProduct(array $attrs = []): \App\Models\Products
    {
        $cat = \App\Models\Category::firstOrCreate(['name' => 'Calderas'], ['slug' => 'calderas-' . uniqid(), 'is_active' => true]);
        $p = new \App\Models\Products();
        $p->forceFill(array_merge([
            'category_id' => $cat->id, 'slug' => 'p-' . uniqid(), 'name' => 'Caldera vertical 15 CC', 'sku' => 'CAL-VT-' . random_int(100, 999),
            'price' => 1160, 'price_includes_tax' => true, 'stock' => 3, 'stock_unit' => 'pieza', 'is_active' => 1, 'currency' => 'MXN',
        ], $attrs))->save();

        return $p;
    }

    private function makeWarehouse(string $name, ?string $code = null, ?string $location = null): Warehouse
    {
        $w = Warehouse::create(['name' => $name, 'location' => $location, 'is_active' => true]);
        if ($code !== null) {
            DB::table('warehouses')->where('id', $w->id)->update(['code' => $code]);
        }

        return $w;
    }

    private function makeTechnician(array $attrs = []): \App\Models\User
    {
        $role = Role::firstOrCreate(['name_role' => 'Técnico'], ['name_role_es' => 'Técnico']);

        return $this->makeUser($role, array_merge(['first_name' => 'Luis', 'last_name' => 'Técnico', 'position' => 'Calderas'], $attrs));
    }

    private function makeService(\App\Models\User $tech, string $date, string $status = 'scheduled'): int
    {
        $c = $this->makeCustomer();
        $type = ServiceType::firstOrCreate(['name' => 'Mantenimiento'], ['is_active' => true]);
        $id = DB::table('services')->insertGetId([
            'service_code' => 'SRV-' . uniqid(), 'service_number' => substr('S' . uniqid(), 0, 20),
            'customer_id' => $c->id, 'service_type_id' => $type->id, 'status' => $status, 'service_date' => $date,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('service_technicians')->insert(['service_id' => $id, 'user_id' => $tech->id]);

        return $id;
    }

    public function test_guarda_y_lee_fecha_de_entrega_y_almacen_por_posicion_y_de_cabecera(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $qro = $this->makeWarehouse('Querétaro', 'QRO');
        $mty = $this->makeWarehouse('Monterrey');
        $items = $this->items();
        $items[0]['delivery_date'] = '2027-01-06';
        $items[0]['warehouse_id'] = $mty->id;
        $items[1]['delivery_date'] = '';
        $items[1]['warehouse_id'] = null;

        $r = $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, [
            'items_json' => json_encode($items), 'warehouse_id' => $qro->id,
        ]))->assertCreated();
        $q = Quote::findOrFail($r->json('id'));
        $this->assertSame($qro->id, (int) $q->warehouse_id);

        $state = QuoteV2Presenter::quoteState($q);
        $this->assertSame($qro->id, $state['warehouse_id']);
        $this->assertSame(['id' => $qro->id, 'code' => 'QRO', 'name' => 'Querétaro'], $state['warehouse']);
        $it = $state['items']->all();
        $this->assertSame('2027-01-06', $it[0]['delivery_date']);
        $this->assertSame($mty->id, $it[0]['warehouse_id']);
        $this->assertSame('3 a 4 semanas', $it[0]['delivery_time']);
        $this->assertFalse($it[0]['from_catalog']);
        $this->assertNull($it[0]['supplier_sku']);
        $this->assertNull($it[1]['delivery_date']);
        $this->assertNull($it[1]['warehouse_id']);

        // Clave del almacén sin code: 3 primeras letras del nombre.
        $this->assertSame('MON', QuoteV2Presenter::warehouseChip($mty->id)['code']);

        // El PDF imprime la fecha corta en español en lugar del texto del catálogo.
        $html = view('admin.quotes.pdf', ['quote' => $q->fresh(['items', 'createdBy'])])->render();
        $this->assertStringContainsString('06 ene 2027', $html);

        // Una actualización que no manda las claves (vista clásica / app) las conserva.
        $legacy = array_map(fn ($i) => array_diff_key($i, ['delivery_date' => 1, 'warehouse_id' => 1]), $items);
        app(\App\Services\QuoteService::class)->update($q->fresh(), ['guest_name' => 'X', 'items' => $legacy, 'tax_rate' => 16]);
        $first = $q->fresh('items')->items->sortBy('sort_order')->first();
        $this->assertSame('2027-01-06', $first->delivery_date->toDateString());
        $this->assertSame($mty->id, (int) $first->warehouse_id);
    }

    public function test_fecha_o_almacen_invalidos_dan_422(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $items = $this->items();
        $items[0]['delivery_date'] = '2027-02-31';
        $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['items_json' => json_encode($items)]))
            ->assertStatus(422)->assertJsonPath('errors.items_json.0', 'La fecha de entrega de la posición 1 no es válida.');

        $items = $this->items();
        $items[1]['warehouse_id'] = 99999;
        $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['items_json' => json_encode($items)]))
            ->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['warehouse_id' => 99999]))
            ->assertStatus(422)->assertJsonValidationErrors(['warehouse_id']);
        $this->assertSame(0, Quote::count());
    }

    public function test_la_descripcion_de_una_linea_de_catalogo_no_la_cambia_el_navegador(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $p = $this->makeProduct(['name' => 'Caldera vertical 15 CC']);
        $items = $this->items();
        $items[0]['product_id'] = $p->id;
        $items[0]['product_name'] = 'Texto inventado por el cliente';
        $items[1]['product_name'] = 'Flete a sitio especial'; // línea libre: se respeta

        $r = $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['items_json' => json_encode($items)]))->assertCreated();
        $q = Quote::with('items')->findOrFail($r->json('id'));
        $names = $q->items->sortBy('sort_order')->pluck('product_name')->values()->all();
        $this->assertSame(['Caldera vertical 15 CC', 'Flete a sitio especial'], $names);

        // Y al editar tampoco.
        $items[0]['product_name'] = 'Otro texto';
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($c, ['items_json' => json_encode($items)]))->assertOk();
        $this->assertSame('Caldera vertical 15 CC', $q->fresh('items')->items->sortBy('sort_order')->first()->product_name);
        $this->assertTrue(QuoteV2Presenter::quoteState($q->fresh())['items'][0]['from_catalog']);
    }

    public function test_varios_tecnicos_y_el_primero_queda_como_technician_user_id(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $t1 = $this->makeTechnician(['first_name' => 'Ana']);
        $t2 = $this->makeTechnician(['first_name' => 'Beto']);

        $r = $this->actingAs($admin)->postJson(route('admin.quotes.store'), $this->payload($c, ['service_technician_ids' => [$t2->id, $t1->id]]))->assertCreated();
        $q = Quote::findOrFail($r->json('id'));
        $this->assertSame([$t2->id, $t1->id], $q->service_technician_ids);
        $this->assertSame($t2->id, (int) $q->technician_user_id);

        $state = QuoteV2Presenter::quoteState($q);
        $this->assertSame([$t2->id, $t1->id], $state['service_technician_ids']);
        $this->assertSame(['id' => $t2->id, 'name' => 'Beto Técnico', 'code' => sprintf('U-%04d', $t2->id)], $state['service_technicians'][0]);

        // Lista vacía → sin técnico.
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($c, ['service_technician_ids' => []]))->assertOk();
        $this->assertNull($q->fresh()->technician_user_id);
        $this->assertSame([], $q->fresh()->service_technician_ids);

        // Ids que no existen → 422.
        $this->actingAs($admin)->putJson(route('admin.quotes.update', $q), $this->payload($c, ['service_technician_ids' => [999999]]))
            ->assertStatus(422)->assertJsonValidationErrors(['service_technician_ids.0']);
    }

    public function test_materiales_traen_sku_del_proveedor_y_se_buscan_por_el(): void
    {
        $admin = $this->makeAdmin();
        $own = $this->makeProduct(['name' => 'Bomba A', 'sku' => 'BOM-A', 'supplier_sku' => 'GRF-778']);
        $viaSupplier = $this->makeProduct(['name' => 'Bomba B', 'sku' => 'BOM-B']);
        $none = $this->makeProduct(['name' => 'Bomba C', 'sku' => 'BOM-C']);
        $sup = DB::table('suppliers')->insertGetId(['company_name' => 'Grundfos', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('suppliers_products')->insert(['supplier_id' => $sup, 'product_id' => $viaSupplier->id, 'sku' => 'SP-55', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);

        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', ['entity' => 'materials', 'q' => 'BOM']))->assertOk();
        $keys = array_column($r->json('columns'), 'key');
        $this->assertSame(['sku', 'supplier_sku', 'name'], array_slice($keys, 0, 3));
        $this->assertSame('SKU Prov.', $r->json('columns.1.label'));
        $this->assertSame('Descripción', $r->json('columns.2.label'));
        $rows = collect($r->json('rows'))->keyBy('product_id');
        $this->assertSame('GRF-778', $rows[$own->id]['supplier_sku']);
        $this->assertSame('SP-55', $rows[$viaSupplier->id]['supplier_sku']);
        $this->assertSame('—', $rows[$none->id]['supplier_sku']);
        $this->assertArrayHasKey('lead_time', $rows[$own->id]);

        $found = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', ['entity' => 'materials', 'q' => 'GRF-778']))->json('rows');
        $this->assertSame([$own->id], array_values(array_filter(array_column($found, 'product_id'))));
        $found = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', ['entity' => 'materials', 'q' => 'SP-55']))->json('rows');
        $this->assertSame([$viaSupplier->id], array_values(array_filter(array_column($found, 'product_id'))));

        // La partida guardada también trae el SKU del proveedor.
        $q = $this->makeQuote([], $admin);
        $q->items()->first()->update(['product_id' => $viaSupplier->id]);
        $this->actingAs($admin);
        $this->assertSame('SP-55', QuoteV2Presenter::quoteState($q->fresh())['items'][0]['supplier_sku']);
    }

    public function test_ayuda_de_almacenes(): void
    {
        $admin = $this->makeAdmin();
        $this->makeWarehouse('Querétaro', 'QRO', 'Parque Industrial Bernardo Quintana');
        $this->makeWarehouse('Ñuñoa Bodega');
        $inactive = $this->makeWarehouse('Viejo');
        $inactive->update(['is_active' => false]);

        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', 'warehouses'))->assertOk();
        $this->assertSame(['code', 'name', 'location', 'status'], array_column($r->json('columns'), 'key'));
        $this->assertSame(['Clave', 'Almacén', 'Ubicación', 'Estatus'], array_column($r->json('columns'), 'label'));
        $rows = collect($r->json('rows'))->keyBy('name');
        $this->assertSame('QRO · Querétaro', $rows['Querétaro']['label']);
        $this->assertSame('Parque Industrial Bernardo Quintana', $rows['Querétaro']['location']);
        $this->assertSame('NUN', $rows['Ñuñoa Bodega']['code']);
        // Desde el 18 dic 2026 el inactivo se lista en gris (para reactivarlo) y no se puede elegir.
        $this->assertTrue($rows['Viejo']['inactive']);
        $this->assertSame('Inactivo', $rows['Viejo']['status']);
        $this->assertSame('Seleccionar almacén', $r->json('meta.title'));
        // Crear / Editar / Activar con las rutas de Inventario.
        $this->assertSame(route('admin.inventory.warehouses.store'), $r->json('createUrl'));
        $this->assertNotNull($r->json('editUrl'));
        $this->assertNotNull($r->json('toggleUrl'));
        $this->actingAs($admin)->postJson(route('admin.inventory.warehouses.toggle', $inactive->id))->assertOk();
        $this->assertTrue((bool) $inactive->fresh()->is_active);
        $this->actingAs($admin)->putJson(route('admin.inventory.warehouses.update', $inactive->id), ['name' => 'Viejo 2'])->assertOk();
        $this->assertTrue((bool) $inactive->fresh()->is_active, 'Editar sin is_active conserva el estatus');
    }

    public function test_ayuda_de_tecnicos_con_situacion_en_la_fecha(): void
    {
        $admin = $this->makeAdmin();
        $free = $this->makeTechnician(['first_name' => 'Ana']);
        $busy = $this->makeTechnician(['first_name' => 'Beto']);
        $off = $this->makeTechnician(['first_name' => 'Carla', 'status' => 'inactive']);
        $this->makeService($busy, '2027-01-06');
        $this->makeService($free, '2027-01-06', 'cancelled'); // cancelado: no ocupa

        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', ['entity' => 'technicians', 'date' => '2027-01-06']))->assertOk();
        $this->assertSame(['code', 'name', 'position', 'zone', 'week', 'status'], array_column($r->json('columns'), 'key'));
        $rows = collect($r->json('rows'))->keyBy('id');
        $this->assertSame('Disponible', $rows[$free->id]['status']);
        $this->assertTrue($rows[$free->id]['available']);
        $this->assertSame('Ocupado', $rows[$busy->id]['status']);
        $this->assertFalse($rows[$busy->id]['available']);
        $this->assertSame(1, $rows[$busy->id]['week']);
        $this->assertSame('Inactivo', $rows[$off->id]['status']);
        $this->assertTrue($rows[$off->id]['inactive']);
        $this->assertSame('—', $rows[$free->id]['zone']);
        $this->assertSame(sprintf('U-%04d', $free->id), $rows[$free->id]['code']);

        // Otro día: el ocupado está disponible.
        $rows = collect($this->actingAs($admin)->getJson(route('admin.quotes-v2.f4', ['entity' => 'technicians', 'date' => '2027-01-07']))->json('rows'))->keyBy('id');
        $this->assertSame('Disponible', $rows[$busy->id]['status']);
        $this->assertSame(1, $rows[$busy->id]['week']); // misma semana
    }

    public function test_disponibilidad_por_almacen_con_libre_reservado_calidad_y_bloqueado(): void
    {
        $admin = $this->makeAdmin();
        $p = $this->makeProduct(['stock' => 7]);
        $qro = $this->makeWarehouse('Querétaro', 'QRO');
        $mty = $this->makeWarehouse('Monterrey');
        DB::table('warehouse_product_stock')->insert(['warehouse_id' => $qro->id, 'product_id' => $p->id, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('stock_reservations')->insert(['product_id' => $p->id, 'warehouse_id' => $qro->id, 'quantity' => 2, 'status' => 'activa', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('stock_reservations')->insert(['product_id' => $p->id, 'warehouse_id' => $qro->id, 'quantity' => 9, 'status' => 'liberada', 'created_at' => now(), 'updated_at' => now()]);

        $r = $this->actingAs($admin)->getJson(route('admin.quotes-v2.availability', ['product_ids' => [$p->id]]))->assertOk();
        $ws = collect($r->json('warehouses'))->keyBy('id');
        $this->assertSame(['id' => $qro->id, 'name' => 'Querétaro', 'code' => 'QRO'], $ws[$qro->id]);
        $this->assertSame('MON', $ws[$mty->id]['code']);
        $this->assertSame(7, $r->json("stock.{$p->id}.total"));
        $this->assertSame(['free' => 5, 'reserved' => 2, 'quality' => 0, 'blocked' => 0], $r->json("stock.{$p->id}.by_warehouse.{$qro->id}"));
        $this->assertSame(['free' => 0, 'reserved' => 0, 'quality' => 0, 'blocked' => 0], $r->json("stock.{$p->id}.by_warehouse.{$mty->id}"));
    }
}
