<?php

namespace Tests\Feature\Pickups;

use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Pickup;
use App\Models\Products;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel de Recolecciones: chofer, «Cargar partidas del pedido» (cantidades pendientes)
 * y precarga de la dirección del cliente.
 */
class PickupOrderItemsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(string $first = 'Admin'): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => $first, 'last_name' => 'Test', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'a-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX' . strtoupper(substr(uniqid(), -9)), 'role_id' => $role->id,
        ]);
    }

    private function product(string $name): Products
    {
        $category = Category::firstOrCreate(['slug' => 'calderas-test'], ['name' => 'Calderas', 'is_active' => true]);

        return Products::create([
            'category_id' => $category->id, 'name' => $name, 'slug' => 'p-' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'price' => 1000, 'stock' => 10, 'is_active' => true,
        ]);
    }

    /** Pedido con 3 líneas: 10 pedidas/4 entregadas, 5/5 (completa) y 2/0 sin producto ligado. */
    private function order(User $u, bool $withAddress = true): SalesOrder
    {
        $c = Customer::create(['first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana-' . uniqid() . '@example.com', 'phone' => '5511112222', 'company' => 'ACME', 'document_type' => 'RFC', 'status' => 'active', 'source' => 'admin']);
        if ($withAddress) {
            CustomerAddress::create(['customer_id' => $c->id, 'country' => 'MX', 'address_line1' => 'Av. Reforma 100', 'city' => 'CDMX', 'state' => 'CDMX', 'postal_code' => '06600', 'is_default' => true]);
        }

        $order = SalesOrder::create(['order_number' => 'PED-T-' . uniqid(), 'customer_id' => $c->id, 'status' => 'parcialmente_entregado', 'created_by_user_id' => $u->id]);
        $p1 = $this->product('Sal industrial');
        $p2 = $this->product('Resina');
        SalesOrderItem::create(['sales_order_id' => $order->id, 'product_id' => $p1->id, 'product_name' => 'Sal industrial', 'unit' => 'saco', 'quantity_ordered' => 10, 'quantity_delivered' => 4, 'sort_order' => 1]);
        SalesOrderItem::create(['sales_order_id' => $order->id, 'product_id' => $p2->id, 'product_name' => 'Resina', 'unit' => 'lt', 'quantity_ordered' => 5, 'quantity_delivered' => 5, 'sort_order' => 2]);
        SalesOrderItem::create(['sales_order_id' => $order->id, 'product_id' => null, 'product_name' => 'Válvula especial', 'unit' => 'pza', 'quantity_ordered' => 2, 'quantity_delivered' => 0, 'sort_order' => 3]);

        return $order;
    }

    public function test_cargar_partidas_devuelve_solo_pendientes_ligadas_al_pedido_y_producto(): void
    {
        $admin = $this->admin();
        $order = $this->order($admin);
        $sal = $order->items()->where('product_name', 'Sal industrial')->first();

        $res = $this->actingAs($admin)->getJson(route('admin.pickups.order-items', ['salesOrder' => $order->id]))->assertOk();

        $res->assertJsonPath('data.sales_order_id', $order->id)
            ->assertJsonPath('data.order_number', $order->order_number)
            ->assertJsonPath('data.customer_id', $order->customer_id)
            ->assertJsonPath('data.contact_name', 'Ana Lopez')
            ->assertJsonPath('data.contact_phone', '5511112222')
            ->assertJsonPath('data.address', 'Av. Reforma 100, CDMX, CDMX, 06600')
            ->assertJsonCount(2, 'data.items');

        $items = collect($res->json('data.items'));
        $this->assertEquals(
            ['description' => 'Sal industrial', 'product_id' => $sal->product_id, 'quantity' => 6, 'unit' => 'saco', 'sales_order_id' => $order->id],
            $items->firstWhere('description', 'Sal industrial')
        );
        $this->assertNull($items->firstWhere('description', 'Resina'), 'La línea ya entregada completa no debe cargarse.');
        $this->assertSame(2, $items->firstWhere('description', 'Válvula especial')['quantity']);
        $this->assertNull($items->firstWhere('description', 'Válvula especial')['product_id']);
    }

    public function test_cargar_partidas_sin_direccion_ni_pendientes(): void
    {
        $admin = $this->admin();
        $order = $this->order($admin, withAddress: false);
        $order->items()->update(['quantity_delivered' => \DB::raw('quantity_ordered')]);

        $this->actingAs($admin)->getJson(route('admin.pickups.order-items', ['salesOrder' => $order->id]))
            ->assertOk()->assertJsonPath('data.address', null)->assertJsonCount(0, 'data.items');

        $this->actingAs($admin)->getJson(route('admin.pickups.order-items', ['salesOrder' => 999999]))->assertNotFound();
    }

    public function test_crear_desde_pedido_precarga_partidas_pendientes_y_direccion(): void
    {
        $admin = $this->admin();
        $order = $this->order($admin);

        $this->actingAs($admin)->get(route('admin.pickups.create', ['sales_order' => $order->id]))
            ->assertOk()
            ->assertSee('Av. Reforma 100, CDMX, CDMX, 06600')
            ->assertSee('value="Sal industrial"', false)
            ->assertSee('value="Válvula especial"', false)
            ->assertDontSee('value="Resina"', false)
            ->assertSee('Cargar partidas del pedido')
            ->assertSee($order->order_number)
            ->assertSee('data-address="Av. Reforma 100, CDMX, CDMX, 06600"', false);
    }

    public function test_crear_desde_pedido_sin_pendientes_conserva_linea_generica(): void
    {
        $admin = $this->admin();
        $order = $this->order($admin);
        $order->items()->update(['quantity_delivered' => \DB::raw('quantity_ordered')]);

        $this->actingAs($admin)->get(route('admin.pickups.create', ['sales_order' => $order->id]))
            ->assertOk()->assertSee('value="Pedido ' . $order->order_number . '"', false);
    }

    public function test_guardar_con_partidas_del_pedido_y_chofer_y_filtrar_por_chofer(): void
    {
        $admin = $this->admin();
        $chofer = $this->admin('Gallo');
        $otro = $this->admin('Otro');
        $order = $this->order($admin);
        $items = $this->actingAs($admin)->getJson(route('admin.pickups.order-items', ['salesOrder' => $order->id]))->json('data.items');

        $this->actingAs($admin)->post(route('admin.pickups.store'), [
            'type' => 'pedidos', 'customer_id' => $order->customer_id, 'address' => 'Av. Reforma 100, CDMX',
            'scheduled_date' => today()->toDateString(), 'driver_user_id' => $chofer->id, 'items' => $items,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $p = Pickup::with('items')->firstOrFail();
        $this->assertSame($chofer->id, (int) $p->driver_user_id);
        $this->assertCount(2, $p->items);
        $sal = $p->items->firstWhere('description', 'Sal industrial');
        $this->assertEquals(6, $sal->quantity);
        $this->assertSame($order->id, (int) $sal->sales_order_id);
        $this->assertNotNull($sal->product_id);

        $other = Pickup::create(['number' => 'REC-X-0001', 'type' => 'pedidos', 'status' => 'programada', 'address' => 'Otra', 'scheduled_date' => today(), 'driver_user_id' => $otro->id]);

        // Lista: filtro por chofer y nombre del chofer en la fila.
        $this->actingAs($admin)->get(route('admin.pickups.index', ['driver_user_id' => $chofer->id]))
            ->assertOk()->assertSee($p->number)->assertDontSee($other->number)->assertSee('Gallo Test');

        // Editar: selector de chofer con el asignado y partidas ligadas conservadas.
        $this->actingAs($admin)->get(route('admin.pickups.edit', $p))
            ->assertOk()->assertSee('name="driver_user_id"', false)
            ->assertSee('<option value="' . $chofer->id . '" selected', false)
            ->assertSee('value="Sal industrial"', false);
    }
}
