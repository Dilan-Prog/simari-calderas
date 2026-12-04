<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\MaterialDeliveryReport;
use App\Models\MaterialDeliveryReportImage;
use App\Models\Permission;
use App\Models\Pickup;
use App\Models\PickupEvidence;
use App\Models\Products;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\UploadPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesBadgeFixtures;
use Tests\TestCase;

/**
 * «Modo gallo» (repartidores): GET /modo-gallo/entregas y acciones
 * pickups.start_route / pickups.deliver (Entrega de Material automática).
 */
class MobileModoGalloTest extends TestCase
{
    use RefreshDatabase, CreatesBadgeFixtures;

    private const BASE = '/api/mobile/v1';

    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private User $driver;
    private User $otherDriver;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = $this->staff('Chofer', [['pickups', 'view'], ['pickups', 'edit']]);
        $this->otherDriver = $this->staff('Chofer', []);
        $this->customer = Customer::create([
            'first_name' => 'Ana', 'last_name' => 'López', 'email' => uniqid() . '@example.com', 'phone' => '5511111111',
            'password_hash' => 'x', 'document_type' => 'RFC', 'status' => 'active', 'source' => 'admin', 'company' => 'ACME',
        ]);
    }

    protected function tearDown(): void
    {
        $paths = array_merge(
            PickupEvidence::pluck('path')->all(),
            MaterialDeliveryReportImage::pluck('path')->all(),
        );
        foreach (array_unique($paths) as $path) {
            @unlink(UploadPath::full($path));
        }
        foreach (Pickup::pluck('id') as $id) {
            @rmdir(UploadPath::full("pickups/{$id}"));
        }
        foreach (MaterialDeliveryReport::pluck('id') as $id) {
            @rmdir(UploadPath::full("material-delivery-reports/{$id}"));
        }
        parent::tearDown();
    }

    // ── utilidades ──────────────────────────────────────────────────────────

    private function staff(string $roleName, array $permissions): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(['code' => "$module.$action"], ['name' => "$module $action", 'module' => $module, 'action' => $action]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Staff', 'last_name' => $roleName, 'position' => $roleName, 'phone' => '5555555555',
            'email' => 'staff-' . uniqid() . '@example.com', 'password' => 'secret-123',
            'status' => 'active', 'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    private function h(User $user, ?string $key = null): array
    {
        $token = $user->createToken('test-device', ['mobile'])->plainTextToken;
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer ' . $token, 'Idempotency-Key' => $key ?? (string) Str::uuid(), 'Accept' => 'application/json'];
    }

    private function pickup(User $driver, string $status = 'programada', string $date = '2026-12-05', array $items = [], ?string $window = null): Pickup
    {
        $p = Pickup::create([
            'number' => 'REC-' . uniqid(), 'type' => 'pedidos', 'customer_id' => $this->customer->id,
            'contact_name' => 'Juan', 'contact_phone' => '5512345678', 'address' => 'Av. Siempre Viva 742',
            'scheduled_date' => $date, 'time_window' => $window, 'driver_user_id' => $driver->id, 'status' => $status,
        ]);
        foreach ($items as $item) {
            $p->items()->create($item + ['quantity' => 1]);
        }

        return $p;
    }

    private function order(string $status = 'en_preparacion'): SalesOrder
    {
        return SalesOrder::create(['order_number' => 'PED-' . uniqid(), 'customer_id' => $this->customer->id,
            'status' => $status, 'created_by_user_id' => $this->driver->id]);
    }

    private function line(SalesOrder $order, ?Products $product, int $ordered, int $delivered): SalesOrderItem
    {
        return SalesOrderItem::create(['sales_order_id' => $order->id, 'product_id' => $product?->id,
            'product_name' => $product?->name ?? 'Libre', 'product_sku' => 'SKU', 'unit' => 'pza',
            'quantity_ordered' => $ordered, 'quantity_delivered' => $delivered, 'sort_order' => 0]);
    }

    private function stock(Products $product, int $qty): void
    {
        $inv = app(InventoryService::class);
        $inv->applyMovement($inv->defaultWarehouseId(), $product->id, 'entrada', $qty, null, null, 'seed');
    }

    private function onHand(Products $product): int
    {
        return (int) \App\Models\WarehouseProductStock::where('warehouse_id', app(InventoryService::class)->defaultWarehouseId())
            ->where('product_id', $product->id)->value('quantity');
    }

    private function action(Pickup $p, string $action, User $user, array $data = [], array $files = [], ?string $key = null, ?string $occurredAt = null): TestResponse
    {
        $body = ['data' => (object) $data, 'occurred_at' => $occurredAt];
        $url = self::BASE . "/modulos/pickups/{$p->id}/acciones/{$action}";
        if ($files) {
            return $this->post($url, ['payload' => json_encode($body), 'files' => $files], $this->h($user, $key));
        }

        return $this->postJson($url, $body, $this->h($user, $key));
    }

    private function photos(int $n = 2): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->image("entrega{$i}.jpg", 60 + $i * 10, 40), range(1, $n));
    }

    private function requireGd(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD no disponible');
        }
    }

    // ── lista ───────────────────────────────────────────────────────────────

    public function test_lista_solo_las_del_chofer_en_estatus_pendientes_y_ordenadas(): void
    {
        $product = $this->makeProduct(['name' => 'Inhibidor']);
        $order = $this->order();
        $late = $this->pickup($this->driver, 'en_ruta', '2026-12-06');
        $b = $this->pickup($this->driver, 'recolectada', '2026-12-05', [], '12:00-14:00');
        $a = $this->pickup($this->driver, 'programada', '2026-12-05',
            [['description' => 'Inhibidor 20 L', 'quantity' => 2.5, 'unit' => 'L', 'product_id' => $product->id, 'sales_order_id' => $order->id]], '09:00-11:00');
        $this->pickup($this->driver, 'entregada');
        $this->pickup($this->driver, 'cancelada');
        $this->pickup($this->driver, 'incidencia');
        $this->pickup($this->otherDriver, 'programada');

        $res = $this->getJson(self::BASE . '/modo-gallo/entregas', $this->h($this->driver))->assertOk();
        $this->assertSame([$a->id, $b->id, $late->id], array_column($res->json('data'), 'id'));

        $first = $res->json('data.0');
        $this->assertSame(['id', 'number', 'type', 'type_label', 'status', 'status_label', 'scheduled_date', 'time_window',
            'counterpart', 'contact_name', 'contact_phone', 'address', 'notes', 'updated_at', 'items'], array_keys($first));
        $this->assertSame('Pedidos', $first['type_label']);
        $this->assertSame('Programada', $first['status_label']);
        $this->assertSame('2026-12-05', $first['scheduled_date']);
        $this->assertSame('Ana López · ACME', $first['counterpart']);
        $this->assertSame($a->fresh()->updated_at->toIso8601String(), $first['updated_at']);
        $this->assertSame([[
            'id' => $a->items()->first()->id, 'description' => 'Inhibidor 20 L', 'quantity' => 2.5, 'unit' => 'L',
            'product_id' => $product->id, 'product_name' => 'Inhibidor', 'sales_order_id' => $order->id,
            'sales_order_number' => $order->order_number,
        ]], $first['items']);
        $this->assertArrayNotHasKey('signature_data', $first);
    }

    public function test_otro_usuario_no_ve_las_entregas_ajenas_y_sin_permiso_403(): void
    {
        $this->pickup($this->driver);
        $viewer = $this->staff('Chofer B', [['pickups', 'view']]);
        $this->pickup($viewer, 'en_ruta');

        $res = $this->getJson(self::BASE . '/modo-gallo/entregas', $this->h($viewer))->assertOk();
        $this->assertCount(1, $res->json('data'));
        $this->assertSame('en_ruta', $res->json('data.0.status'));

        $this->getJson(self::BASE . '/modo-gallo/entregas', $this->h($this->staff('Sin permisos', [])))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson(self::BASE . '/modo-gallo/entregas')->assertUnauthorized();
    }

    // ── iniciar ruta ────────────────────────────────────────────────────────

    public function test_iniciar_ruta(): void
    {
        $p = $this->pickup($this->driver);
        $this->action($p, 'start_route', $this->driver)->assertOk()->assertJsonPath('data.id', $p->id);
        $this->assertSame('en_ruta', $p->fresh()->status);
        $this->assertDatabaseHas('pickup_status_logs', ['pickup_id' => $p->id, 'from_status' => 'programada', 'to_status' => 'en_ruta', 'changed_by_user_id' => $this->driver->id]);

        // reintento con otra clave: ya está en ruta, no se repite la bitácora
        $this->action($p, 'start_route', $this->driver)->assertOk();
        $this->assertSame(1, $p->statusLogs()->where('to_status', 'en_ruta')->count());

        // desde «recolectada» también (sale a entregar lo recolectado)
        $r = $this->pickup($this->driver, 'recolectada');
        $this->action($r, 'start_route', $this->driver)->assertOk();
        $this->assertSame('en_ruta', $r->fresh()->status);

        // otro chofer (con permiso) no puede
        $intruder = $this->staff('Chofer C', [['pickups', 'view'], ['pickups', 'edit']]);
        $q = $this->pickup($this->driver);
        $this->action($q, 'start_route', $intruder)->assertStatus(422)
            ->assertJsonPath('message', 'Solo el chofer asignado o un administrador puede registrar esta entrega.');
        $this->assertSame('programada', $q->fresh()->status);

        // un administrador sí
        $this->action($q, 'start_route', $this->staff('Administrador', []))->assertOk();
        $this->assertSame('en_ruta', $q->fresh()->status);
    }

    // ── entregar ────────────────────────────────────────────────────────────

    public function test_entregar_con_fotos_y_firma_genera_entrega_de_material(): void
    {
        $this->requireGd();
        $pA = $this->makeProduct(['name' => 'Inhibidor']);
        $pB = $this->makeProduct(['name' => 'Biocida']);
        $pC = $this->makeProduct(['name' => 'Bomba']);

        $order = $this->order();
        $lineA = $this->line($order, $pA, 10, 4);   // pendiente 6
        $this->line($order, $pB, 5, 5);             // pendiente 0
        $other = $this->order();
        $this->line($other, $pA, 3, 0);             // no coincide con lo que se lleva (pC)
        $this->stock($pA, 20);

        $p = $this->pickup($this->driver, 'en_ruta', '2026-12-05', [
            ['description' => 'Inhibidor', 'product_id' => $pA->id, 'quantity' => 8, 'sales_order_id' => $order->id],
            ['description' => 'Biocida', 'product_id' => $pB->id, 'quantity' => 2, 'sales_order_id' => $order->id],
            ['description' => 'Texto libre', 'quantity' => 1, 'sales_order_id' => $order->id],
            ['description' => 'Bomba', 'product_id' => $pC->id, 'quantity' => 1, 'sales_order_id' => $other->id],
        ]);
        $at = Carbon::now()->subHour()->startOfSecond();

        $res = $this->action($p, 'deliver', $this->driver,
            ['signature_data' => self::SIGNATURE, 'signed_by_name' => 'Pedro Recibe'],
            ['photos' => $this->photos(2)], null, $at->toIso8601String())->assertOk();

        $p->refresh();
        $this->assertSame('entregada', $p->status);
        $this->assertSame('Pedro Recibe', $p->signed_by_name);
        $this->assertSame(self::SIGNATURE, $p->signature_data);
        $this->assertSame($at->getTimestamp(), $p->signed_at->getTimestamp());
        $this->assertSame(2, $p->evidences()->count());
        $this->assertSame($this->driver->id, $p->evidences()->first()->uploaded_by_user_id);
        $this->assertDatabaseHas('pickup_status_logs', ['pickup_id' => $p->id, 'from_status' => 'en_ruta', 'to_status' => 'entregada']);

        $report = MaterialDeliveryReport::where('sales_order_id', $order->id)->firstOrFail();
        $this->assertSame('signed', $report->status);
        $this->assertSame('Pedro Recibe', $report->received_by_name);
        $this->assertSame($at->format('Y-m-d'), $report->delivery_date->format('Y-m-d'));
        $this->assertSame('Av. Siempre Viva 742', $report->delivery_location);
        $this->assertSame([[$lineA->id, 6]], $report->items()->get()
            ->map(fn ($i) => [$i->sales_order_item_id, (int) $i->quantity_delivered_in_event])->all());
        $this->assertSame(2, $report->images()->count());
        $this->assertSame(0, MaterialDeliveryReport::where('sales_order_id', $other->id)->count());

        // la entrega también se registró en el pedido (misma lógica que «Registrar entrega»)
        $this->assertSame(10, (int) $lineA->fresh()->quantity_delivered);
        $this->assertSame(0, $lineA->fresh()->pending);
        $this->assertSame('entregado', $order->fresh()->status);   // B ya estaba completa
        $this->assertSame(14, $this->onHand($pA));                  // salida de inventario
        $this->assertSame('en_preparacion', $other->fresh()->status);
        $res->assertJsonPath('result.sales_order_deliveries', [
            ['sales_order_id' => $order->id, 'sales_order_item_id' => $lineA->id, 'quantity' => 6],
        ]);

        $res->assertJsonPath('result.material_delivery_reports.0.id', $report->id)
            ->assertJsonPath('result.material_delivery_reports.0.report_number', $report->report_number)
            ->assertJsonCount(1, 'result.material_delivery_reports');
        $warnings = $res->json('warnings');
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString($other->order_number, $warnings[0]);

        // repetido con otra Idempotency-Key → 422
        $this->action($p, 'deliver', $this->driver, ['signature_data' => self::SIGNATURE, 'signed_by_name' => 'Pedro'],
            ['photos' => $this->photos(1)])->assertStatus(422)->assertJsonPath('message', 'Esta entrega ya se registró.');
        $this->assertSame(1, MaterialDeliveryReport::where('sales_order_id', $order->id)->count());
    }

    public function test_una_segunda_recoleccion_no_vuelve_a_cargar_lo_ya_entregado(): void
    {
        $this->requireGd();
        $prod = $this->makeProduct(['name' => 'Inhibidor']);
        $order = $this->order();
        $line = $this->line($order, $prod, 5, 0);
        $this->stock($prod, 20);
        $items = [['description' => 'Inhibidor', 'product_id' => $prod->id, 'quantity' => 3, 'sales_order_id' => $order->id]];
        $data = ['signature_data' => self::SIGNATURE, 'signed_by_name' => 'Pedro'];

        $first = $this->pickup($this->driver, 'en_ruta', '2026-12-05', $items);
        $this->action($first, 'deliver', $this->driver, $data, ['photos' => $this->photos(1)])->assertOk();
        $this->assertSame(3, (int) $line->fresh()->quantity_delivered);
        $this->assertSame('parcialmente_entregado', $order->fresh()->status);

        // la segunda lleva 3 más, pero solo quedan 2 pendientes
        $second = $this->pickup($this->driver, 'en_ruta', '2026-12-06', $items);
        $this->action($second, 'deliver', $this->driver, $data, ['photos' => $this->photos(1)])->assertOk();
        $this->assertSame(5, (int) $line->fresh()->quantity_delivered);
        $this->assertSame('entregado', $order->fresh()->status);
        $this->assertSame([3, 2], MaterialDeliveryReport::where('sales_order_id', $order->id)->orderBy('id')->get()
            ->map(fn ($r) => (int) $r->items()->sum('quantity_delivered_in_event'))->all());

        // la tercera ya no encuentra pendiente: sin reporte ni entrega en el pedido, con aviso
        $third = $this->pickup($this->driver, 'en_ruta', '2026-12-07', $items);
        $res = $this->action($third, 'deliver', $this->driver, $data, ['photos' => $this->photos(1)])->assertOk();
        $this->assertSame('entregada', $third->fresh()->status);
        $this->assertSame(5, (int) $line->fresh()->quantity_delivered);
        $this->assertSame(2, MaterialDeliveryReport::count());
        $this->assertStringContainsString('no hay partidas pendientes', $res->json('warnings.0'));
    }

    public function test_sin_existencia_el_pedido_no_se_toca_pero_la_entrega_y_el_reporte_si(): void
    {
        $this->requireGd();
        $prod = $this->makeProduct(['name' => 'Inhibidor']);
        $order = $this->order();
        $line = $this->line($order, $prod, 5, 0);   // sin existencia en el almacén predeterminado
        $p = $this->pickup($this->driver, 'en_ruta', '2026-12-05', [
            ['description' => 'Inhibidor', 'product_id' => $prod->id, 'quantity' => 2, 'sales_order_id' => $order->id],
        ]);

        $res = $this->action($p, 'deliver', $this->driver, ['signature_data' => self::SIGNATURE, 'signed_by_name' => 'Pedro'],
            ['photos' => $this->photos(1)])->assertOk();
        $this->assertSame('entregada', $p->fresh()->status);
        $this->assertSame(1, MaterialDeliveryReport::where('sales_order_id', $order->id)->count());
        $this->assertSame(0, (int) $line->fresh()->quantity_delivered);
        $this->assertSame('en_preparacion', $order->fresh()->status);
        $res->assertJsonCount(0, 'result.sales_order_deliveries');
        $this->assertStringContainsString('No hay existencia suficiente', $res->json('warnings.0'));
    }

    public function test_entregar_reenvio_con_la_misma_clave_no_duplica(): void
    {
        $this->requireGd();
        $p = $this->pickup($this->driver, 'programada');
        $key = (string) Str::uuid();
        $data = ['signature_data' => self::SIGNATURE, 'signed_by_name' => 'Pedro'];
        $photo = UploadedFile::fake()->image('entrega.jpg', 50, 50);

        $this->action($p, 'deliver', $this->driver, $data, ['photos' => [$photo]], $key)->assertOk();
        $this->action($p, 'deliver', $this->driver, $data, ['photos' => [$photo]], $key)
            ->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, $p->evidences()->count());
        $this->assertSame('entregada', $p->fresh()->status);
    }

    public function test_entregar_sin_foto_o_sin_firma_es_422(): void
    {
        $p = $this->pickup($this->driver, 'en_ruta');
        $this->action($p, 'deliver', $this->driver, ['signature_data' => self::SIGNATURE, 'signed_by_name' => 'Pedro'])
            ->assertStatus(422)->assertJsonValidationErrors(['photos']);

        $this->requireGd();
        $this->action($p, 'deliver', $this->driver, ['signed_by_name' => 'Pedro'], ['photos' => $this->photos(1)])
            ->assertStatus(422)->assertJsonValidationErrors(['signature_data']);
        $this->action($p, 'deliver', $this->driver, ['signature_data' => self::SIGNATURE], ['photos' => $this->photos(1)])
            ->assertStatus(422)->assertJsonValidationErrors(['signed_by_name']);
        $this->assertSame('en_ruta', $p->fresh()->status);
        $this->assertSame(0, $p->evidences()->count());
    }

    public function test_entregar_de_otro_chofer_es_422(): void
    {
        $this->requireGd();
        $intruder = $this->staff('Chofer C', [['pickups', 'view'], ['pickups', 'edit']]);
        $p = $this->pickup($this->driver, 'en_ruta');

        $this->action($p, 'deliver', $intruder, ['signature_data' => self::SIGNATURE, 'signed_by_name' => 'Pedro'], ['photos' => $this->photos(1)])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Solo el chofer asignado o un administrador puede registrar esta entrega.');
        $this->assertSame('en_ruta', $p->fresh()->status);
        $this->assertSame(0, $p->evidences()->count());

        // sin permiso de edición: 403 del motor
        $this->action($p, 'deliver', $this->staff('Solo ver', [['pickups', 'view']]), [], [])->assertForbidden();
    }

    public function test_falla_de_la_entrega_de_material_no_impide_la_entrega(): void
    {
        $this->requireGd();
        $prod = $this->makeProduct(['name' => 'Inhibidor']);
        $order = $this->order('cancelado'); // fuera de los estatus elegibles del reporte
        $this->line($order, $prod, 5, 0);
        $p = $this->pickup($this->driver, 'en_ruta', '2026-12-05', [
            ['description' => 'Inhibidor', 'product_id' => $prod->id, 'quantity' => 2, 'sales_order_id' => $order->id],
        ]);

        $res = $this->action($p, 'deliver', $this->driver, ['signature_data' => self::SIGNATURE, 'signed_by_name' => 'Pedro'],
            ['photos' => $this->photos(1)])->assertOk();
        $this->assertSame('entregada', $p->fresh()->status);
        $this->assertSame(0, MaterialDeliveryReport::count());
        $this->assertStringContainsString($order->order_number, $res->json('warnings.0'));
        $res->assertJsonCount(0, 'result.material_delivery_reports');
    }

    public function test_esquema_expone_las_acciones_del_modo_gallo(): void
    {
        $schema = $this->getJson(self::BASE . '/modulos/pickups/esquema', $this->h($this->driver))->assertOk()->json();
        $actions = collect($schema['actions'])->keyBy('key');
        $this->assertFalse($actions['start_route']['check_version']);
        $this->assertSame(['programada', 'recolectada'], $actions['start_route']['visible_when']['status']);
        $deliver = $actions['deliver'];
        $this->assertSame('validate', $deliver['offline']);
        $this->assertSame(['photos', 'signature_data', 'signed_by_name'], array_column($deliver['fields'], 'key'));
    }
}
