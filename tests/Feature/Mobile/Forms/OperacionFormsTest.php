<?php

namespace Tests\Feature\Mobile\Forms;

use App\Models\Bom;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\InventoryMovement;
use App\Models\MaterialRequirement;
use App\Models\Payable;
use App\Models\Permission;
use App\Models\Pickup;
use App\Models\Products;
use App\Models\ProductionOrder;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Quote;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\StockCount;
use App\Models\StoreOrder;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseProductStock;
use App\Models\WarehouseTransfer;
use App\Services\InventoryService;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\WriteContext;
use App\Support\UploadPath;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesBadgeFixtures;
use Tests\TestCase;

/**
 * Adaptadores de escritura de la app móvil, grupo «Operación»
 * (config/mobile_forms/operacion.php). Se llaman directamente, sin HTTP.
 */
class OperacionFormsTest extends TestCase
{
    use RefreshDatabase, CreatesBadgeFixtures;

    private const OLD_VERSION = '2000-01-01T00:00:00+00:00';

    private User $admin;
    private Warehouse $wh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('Administrador');
        // La migración siembra el almacén por defecto (OC aceptadas y producción lo usan).
        $this->wh = Warehouse::findOrFail(app(InventoryService::class)->defaultWarehouseId());
        $this->actingAs($this->admin);
    }

    // ───────────────────────── utilidades ─────────────────────────

    private function user(string $roleName, array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(['code' => "$module.$action"], ['name' => "$module $action", 'module' => $module, 'action' => $action]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'U', 'last_name' => $roleName, 'position' => $roleName, 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => strtoupper(substr(md5(uniqid('', true)), 0, 13)), 'role_id' => $role->id,
        ]);
    }

    private function adapter(string $module): BaseAdapter
    {
        $def = config("mobile_forms.operacion.$module");
        $this->assertIsArray($def, "Falta la definición de $module");
        $def['model'] ??= collect(config('mobile_modules'))->collapse()->get($module)['model'];

        return app($def['adapter'])->setDefinition($module, $def);
    }

    private function ctx(array $over = [], ?User $user = null): WriteContext
    {
        return WriteContext::for($user ?? $this->admin, $over);
    }

    private function product(string $name = 'Producto', int $stock = 0): Products
    {
        $p = $this->makeProduct(['name' => $name, 'stock' => 0]);
        if ($stock > 0) {
            $this->stock($p, $stock);
        }

        return $p;
    }

    private function stock(Products $p, int $qty, ?Warehouse $wh = null): void
    {
        app(InventoryService::class)->applyMovement(($wh ?? $this->wh)->id, $p->id, 'entrada', $qty, null, null, 'seed');
    }

    private function onHand(Products $p, ?Warehouse $wh = null): int
    {
        return (int) WarehouseProductStock::where('warehouse_id', ($wh ?? $this->wh)->id)->where('product_id', $p->id)->value('quantity');
    }

    private function supplier(array $over = []): Supplier
    {
        return Supplier::create(array_merge(['company_name' => 'Calderas del Norte', 'status' => 'active', 'payment_terms' => '30 días'], $over));
    }

    private function customer(): Customer
    {
        return Customer::create(['first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana-' . uniqid() . '@example.com', 'phone' => '5511112222',
            'company' => 'ACME', 'document_type' => 'RFC', 'status' => 'active', 'source' => 'admin']);
    }

    private function expectConflict(callable $fn): ConflictException
    {
        try {
            $fn();
        } catch (ConflictException $e) {
            $this->assertNotNull($e->serverVersion);
            $this->assertNotEmpty($e->serverValues);

            return $e;
        }
        $this->fail('Se esperaba ConflictException.');
    }

    // ───────────────────────── configuración ─────────────────────────

    public function test_cada_modulo_declara_adaptador_y_modelo_existentes(): void
    {
        $modules = ['suppliers', 'purchase-orders', 'inventory', 'warehouse-transfers', 'stock-counts', 'projects', 'boms', 'mrp',
            'production-orders', 'pickups', 'shipments', 'carriers', 'orders'];
        $this->assertEqualsCanonicalizing($modules, array_keys(config('mobile_forms.operacion')));
        $catalog = collect(config('mobile_modules'))->collapse();
        foreach ($modules as $m) {
            $def = config("mobile_forms.operacion.$m");
            $this->assertTrue(class_exists($def['adapter']), $m);
            $this->assertNotNull($catalog->get($m), "$m no está en mobile_modules");
            foreach (['create', 'update', 'delete'] as $op) {
                if (isset($def[$op])) {
                    $this->assertContains($def[$op]['offline'], ['full', 'validate', 'online'], "$m.$op");
                }
            }
            foreach ($def['actions'] ?? [] as $k => $a) {
                $this->assertContains($a['offline'], ['full', 'validate', 'online'], "$m.$k");
                $this->assertMatchesRegularExpression('/^(view|create|edit|delete|log|[a-z-]+,[a-z]+)$/', $a['permission'], "$m.$k");
            }
            $this->assertInstanceOf(BaseAdapter::class, $this->adapter($m));
        }
        $this->assertTrue(config('mobile_forms.operacion.mrp.online_only'));
    }

    // ───────────────────────── proveedores ─────────────────────────

    public function test_proveedores_alta_edicion_precio_y_borrado_con_bloqueos(): void
    {
        $a = $this->adapter('suppliers');
        $s = $a->create(['company_name' => 'Aceros MX', 'contact_name' => 'Luis Paz', 'status' => 'active', 'email' => 'a@x.com'], $this->ctx());
        $this->assertSame(0, (int) $s->rating_quality);

        $a->update($s, ['company_name' => 'Aceros MX SA', 'status' => 'inactive', 'email' => 'a@x.com'], $this->ctx());
        $this->assertSame('inactive', $s->fresh()->status);

        // reglas del panel
        $this->expectValidation(fn () => $a->create(['company_name' => 'Mal<>', 'status' => 'active'], $this->ctx()), 'company_name');
        $this->expectValidation(fn () => $a->create(['company_name' => 'Otro', 'status' => 'active', 'email' => 'a@x.com'], $this->ctx()), 'email');

        // lista de precios: principal único por producto
        $p = $this->product();
        $otro = $this->supplier(['company_name' => 'Otro']);
        SupplierProduct::create(['supplier_id' => $otro->id, 'product_id' => $p->id, 'is_primary' => true]);
        $a->action('price', $s, ['product_id' => $p->id, 'cost' => 12.5, 'is_primary' => true], $this->ctx());
        $this->assertTrue((bool) SupplierProduct::where('supplier_id', $s->id)->value('is_primary'));
        $this->assertFalse((bool) SupplierProduct::where('supplier_id', $otro->id)->value('is_primary'));
        $a->action('price', $s, ['product_id' => $p->id, 'remove' => true], $this->ctx());
        $this->assertFalse(SupplierProduct::where('supplier_id', $s->id)->exists());
        $this->assertArrayNotHasKey('cost', $a->values($s));

        // borrar: bloqueado con OC
        PurchaseOrder::create(['po_number' => 'PO-X-0001', 'supplier_id' => $s->id, 'status' => 'pending', 'order_date' => today(),
            'currency' => 'MXN', 'exchange_rate' => 1, 'subtotal' => 0, 'tax_rate' => 16, 'tax_total' => 0, 'total' => 0, 'created_by_user_id' => $this->admin->id]);
        $this->expectException(DomainException::class);
        $a->delete($s, $this->ctx());
    }

    public function test_proveedor_sin_documentos_se_borra(): void
    {
        $s = $this->supplier();
        $this->adapter('suppliers')->delete($s, $this->ctx());
        $this->assertNull(Supplier::find($s->id));
    }

    // ───────────────────────── órdenes de compra ─────────────────────────

    private function poData(Supplier $s, Products $p, array $over = []): array
    {
        return array_merge([
            'supplier_id' => $s->id, 'order_date' => '2026-12-01', 'currency' => 'MXN', 'exchange_rate' => 1,
            'tax_rate' => 16, 'discount_total' => 10,
            'items' => [
                ['product_id' => $p->id, 'product_name' => 'Válvula', 'quantity' => 2, 'unit_price' => 100, 'discount_percent' => 50],
                ['product_name' => 'Flete', 'quantity' => 1, 'unit_price' => 100],
            ],
        ], $over);
    }

    public function test_orden_de_compra_borrador_con_folio_y_totales_del_servidor(): void
    {
        $a = $this->adapter('purchase-orders');
        $this->assertTrue($a->alwaysCheckVersion);
        $s = $this->supplier();
        $p = $this->product();

        $po = $a->create($this->poData($s, $p, ['status' => 'accepted', 'total' => 1]), $this->ctx());
        $this->assertSame('pending', $po->status); // la app no puede crear aceptadas
        $this->assertMatchesRegularExpression('/^PO-\d{4}-\d{4}$/', $po->po_number);
        $this->assertSame('200.00', (string) $po->subtotal);       // 2×100×50% + 100
        $this->assertSame('28.80', (string) $po->tax_total);       // (200-10%)×16%
        $this->assertSame('208.80', (string) $po->total);
        $this->assertCount(2, $po->items);
        $this->assertSame(0, InventoryMovement::count());

        // edición: reemplaza partidas; versión vieja → conflicto
        $this->expectConflict(fn () => $a->update($po, $this->poData($s, $p), $this->ctx(['baseVersion' => self::OLD_VERSION])));
        $po = $a->update($po->fresh(), $this->poData($s, $p, ['items' => [['product_name' => 'Solo una', 'quantity' => 3, 'unit_price' => 10]]]),
            $this->ctx(['baseVersion' => $po->fresh()->updated_at->toIso8601String()]));
        $this->assertCount(1, $po->items()->get());

        // reglas: sin partidas, cantidad decimal
        $this->expectValidation(fn () => $a->create($this->poData($s, $p, ['items' => []]), $this->ctx()), 'items');
        $this->expectValidation(fn () => $a->create($this->poData($s, $p, ['items' => [['product_name' => 'x', 'quantity' => 1.5, 'unit_price' => 1]]]), $this->ctx()), 'items.0.quantity');
    }

    public function test_orden_de_compra_aceptar_mete_inventario_y_genera_cxp(): void
    {
        $a = $this->adapter('purchase-orders');
        $s = $this->supplier();
        $p = $this->product();
        $po = $a->create($this->poData($s, $p), $this->ctx());

        $this->assertTrue($a->actionEnabled('accept', $po));
        $this->assertFalse($a->actionEnabled('payable', $po));
        $po = $a->action('accept', $po, [], $this->ctx());
        $this->assertSame('accepted', $po->status);
        $this->assertSame(2, $this->onHand($p));
        $a->action('accept', $po, [], $this->ctx()); // reintento idempotente
        $this->assertSame(2, $this->onHand($p));

        // ya aceptada: no se edita desde la app
        $this->expectConflict(fn () => $a->update($po, $this->poData($s, $p), $this->ctx()));

        // CxP: exige payables,create
        $compras = $this->user('Compras', [['purchase-orders', 'view'], ['purchase-orders', 'edit']]);
        try {
            $a->action('payable', $po, [], $this->ctx([], $compras));
            $this->fail('Debía exigir payables,create');
        } catch (AuthorizationException) {
        }
        $a->action('payable', $po, [], $this->ctx());
        $payable = Payable::where('purchase_order_id', $po->id)->firstOrFail();
        $this->assertSame(30, (int) $payable->credit_days);
        $this->expectException(DomainException::class);
        $a->action('payable', $po, [], $this->ctx()); // ya tiene CxP
    }

    // ───────────────────────── inventario ─────────────────────────

    public function test_inventario_movimientos_manuales_sin_saldo_negativo(): void
    {
        $a = $this->adapter('inventory');
        $p = $this->product();

        $row = $a->create(['warehouse_id' => $this->wh->id, 'product_id' => $p->id, 'movement_type' => 'entrada', 'quantity' => 5], $this->ctx());
        $this->assertInstanceOf(WarehouseProductStock::class, $row);
        $this->assertSame(5, (int) $row->quantity);

        $a->create(['warehouse_id' => $this->wh->id, 'product_id' => $p->id, 'movement_type' => 'ajuste', 'adjustment_direction' => 'decrease', 'quantity' => 2], $this->ctx());
        $this->assertSame(3, $this->onHand($p));

        // salida mayor al saldo: rechazada sin mover nada
        try {
            $a->create(['warehouse_id' => $this->wh->id, 'product_id' => $p->id, 'movement_type' => 'salida', 'quantity' => 4], $this->ctx());
            $this->fail('Debía rechazar la salida');
        } catch (DomainException $e) {
            $this->assertStringContainsString('hay 3', $e->getMessage());
        }
        $this->assertSame(3, $this->onHand($p));
        $this->assertSame(3, (int) $p->fresh()->stock);

        // ajuste negativo mayor al saldo también
        $this->expectDomain(fn () => $a->create(['warehouse_id' => $this->wh->id, 'product_id' => $p->id, 'movement_type' => 'ajuste', 'adjustment_direction' => 'decrease', 'quantity' => 9], $this->ctx()));
        // solo enteros y ajuste exige dirección
        $this->expectValidation(fn () => $a->create(['warehouse_id' => $this->wh->id, 'product_id' => $p->id, 'movement_type' => 'entrada', 'quantity' => 1.5], $this->ctx()), 'quantity');
        $this->expectValidation(fn () => $a->create(['warehouse_id' => $this->wh->id, 'product_id' => $p->id, 'movement_type' => 'ajuste', 'quantity' => 1], $this->ctx()), 'adjustment_direction');
        // la cantidad absoluta (edición masiva) no existe en la app
        $this->expectDomain(fn () => $a->update($row, ['quantity' => 100], $this->ctx()));
        $this->assertSame(3, $this->onHand($p));
    }

    // ───────────────────────── traspasos ─────────────────────────

    public function test_traspaso_borrador_envio_recepcion_y_cancelacion(): void
    {
        $a = $this->adapter('warehouse-transfers');
        $dest = Warehouse::create(['name' => 'Sucursal', 'is_active' => true]);
        $p = $this->product('Tubo', 5);

        $t = $a->create(['from_warehouse_id' => $this->wh->id, 'to_warehouse_id' => $dest->id,
            'lines' => [['product_id' => $p->id, 'quantity' => 3], ['product_id' => $p->id, 'quantity' => 4]]], $this->ctx());
        $this->assertSame('borrador', $t->status);
        $this->assertSame(7, (int) $t->lines()->sum('quantity')); // repetidos se suman

        $this->expectValidation(fn () => $a->create(['from_warehouse_id' => $this->wh->id, 'to_warehouse_id' => $this->wh->id,
            'lines' => [['product_id' => $p->id, 'quantity' => 1]]], $this->ctx()), 'to_warehouse_id');
        $this->expectConflict(fn () => $a->update($t, ['from_warehouse_id' => $this->wh->id, 'to_warehouse_id' => $dest->id,
            'lines' => [['product_id' => $p->id, 'quantity' => 1]]], $this->ctx(['baseVersion' => self::OLD_VERSION])));

        // enviar sin saldo suficiente (7 > 5): rechazado, nada se mueve
        $this->expectDomain(fn () => $a->action('ship', $t, [], $this->ctx()));
        $this->assertSame(5, $this->onHand($p));

        $t = $a->update($t->fresh(), ['from_warehouse_id' => $this->wh->id, 'to_warehouse_id' => $dest->id,
            'lines' => [['product_id' => $p->id, 'quantity' => 4]]], $this->ctx());
        $t = $a->action('ship', $t, [], $this->ctx());
        $this->assertSame('en_transito', $t->status);
        $this->assertSame(1, $this->onHand($p));
        $this->expectConflict(fn () => $a->update($t->fresh(), ['from_warehouse_id' => $this->wh->id, 'to_warehouse_id' => $dest->id,
            'lines' => [['product_id' => $p->id, 'quantity' => 1]]], $this->ctx()));

        $lineId = $t->lines()->value('id');
        $this->expectDomain(fn () => $a->action('receive', $t->fresh(), ['received' => [['line_id' => $lineId, 'received_quantity' => 3]]], $this->ctx()));
        $t = $a->action('receive', $t->fresh(), ['received' => [['line_id' => $lineId, 'received_quantity' => 3]], 'receipt_notes' => 'Llegó una rota'], $this->ctx());
        $this->assertSame('recibido', $t->status);
        $this->assertSame(3, $this->onHand($p, $dest));
        $a->action('receive', $t->fresh(), [], $this->ctx()); // reintento: idempotente
        $this->assertSame(3, $this->onHand($p, $dest));

        // cancelar un traspaso recibido: conflicto
        $this->expectConflict(fn () => $a->action('cancel', $t->fresh(), [], $this->ctx()));
    }

    public function test_traspaso_cancelado_en_transito_regresa_stock(): void
    {
        $a = $this->adapter('warehouse-transfers');
        $dest = Warehouse::create(['name' => 'Sucursal', 'is_active' => true]);
        $p = $this->product('Tubo', 5);
        $t = $a->create(['from_warehouse_id' => $this->wh->id, 'to_warehouse_id' => $dest->id, 'lines' => [['product_id' => $p->id, 'quantity' => 2]]], $this->ctx());
        $a->action('ship', $t, [], $this->ctx());
        $this->assertSame(3, $this->onHand($p));
        $t = $a->action('cancel', $t->fresh(), [], $this->ctx());
        $this->assertSame('cancelado', $t->status);
        $this->assertSame(5, $this->onHand($p));
    }

    // ───────────────────────── conteos físicos ─────────────────────────

    public function test_conteo_captura_cierre_y_ajuste_sin_negativos(): void
    {
        $a = $this->adapter('stock-counts');
        $p = $this->product('Codo', 10);
        $q = $this->product('Niple', 4);

        $count = $a->create(['warehouse_id' => $this->wh->id, 'mode' => 'all'], $this->ctx());
        $this->assertSame('abierto', $count->status);
        $lines = $count->lines()->get()->keyBy('product_id');

        $count = $a->action('capture', $count, ['lines' => [
            ['line_id' => $lines[$p->id]->id, 'counted_quantity' => 7],
            ['line_id' => $lines[$q->id]->id, 'counted_quantity' => 4],
        ]], $this->ctx());
        $this->assertSame('en_conteo', $count->status);
        $this->assertSame(-3, (int) $lines[$p->id]->fresh()->difference);
        $this->expectValidation(fn () => $a->action('capture', $count, ['lines' => [['line_id' => $lines[$p->id]->id, 'counted_quantity' => -1]]], $this->ctx()), 'lines.0.counted_quantity');
        $this->expectDomain(fn () => $a->action('capture', $count, ['lines' => [['line_id' => 999999, 'counted_quantity' => 1]]], $this->ctx()));

        $count = $a->action('close', $count, [], $this->ctx());
        $this->assertSame('cerrado', $count->status);
        $this->expectConflict(fn () => $a->action('capture', $count, ['lines' => [['line_id' => $lines[$p->id]->id, 'counted_quantity' => 1]]], $this->ctx()));

        // el almacén se movió después del conteo: el ajuste de -3 dejaría el saldo en -1
        app(InventoryService::class)->applyMovement($this->wh->id, $p->id, 'salida', 8, null, null, 'venta');
        $this->expectDomain(fn () => $a->action('adjust', $count, [], $this->ctx()));
        $this->assertSame(2, $this->onHand($p));
        $this->assertSame('cerrado', $count->fresh()->status);

        $this->stock($p, 5);
        $count = $a->action('adjust', $count, [], $this->ctx());
        $this->assertSame('ajustado', $count->status);
        $this->assertSame(4, $this->onHand($p));
    }

    // ───────────────────────── proyectos ─────────────────────────

    public function test_proyecto_alta_fases_conflicto_y_estado(): void
    {
        $a = $this->adapter('projects');
        $tech = $this->user('Tecnico');
        $pr = $a->create(['name' => 'Planta norte', 'company' => 'ACME', 'start_date' => '2026-12-01', 'due_date' => '2026-12-20',
            'phases' => [['name' => 'Levantamiento', 'assignees' => [$tech->id]], ['name' => ''], ['name' => 'Instalación', 'status' => 'completada']]], $this->ctx());
        $this->assertMatchesRegularExpression('/^PRY-\d{4}-\d{4}$/', $pr->project_number);
        $this->assertSame(2, $pr->phases()->count());
        $this->assertSame(100, (int) $pr->phases()->where('name', 'Instalación')->value('progress'));
        $this->assertSame([$tech->id], $a->values($pr)['phases'][0]['assignees']);

        $this->expectValidation(fn () => $a->create(['name' => 'X', 'start_date' => '2026-12-10', 'due_date' => '2026-12-01'], $this->ctx()), 'due_date');

        // edición sin fases: las conserva aunque la versión sea vieja (modo full)
        $a->update($pr, ['name' => 'Planta norte 2'], $this->ctx(['baseVersion' => self::OLD_VERSION]));
        $this->assertSame(2, $pr->phases()->count());
        $this->assertSame('Planta norte 2', $pr->fresh()->name);

        // edición con fases y versión vieja: conflicto
        $this->expectConflict(fn () => $a->update($pr->fresh(), ['name' => 'X', 'phases' => []], $this->ctx(['baseVersion' => self::OLD_VERSION])));
        $this->assertSame(2, $pr->phases()->count());
        $a->update($pr->fresh(), ['name' => 'Planta norte 2', 'phases' => [['name' => 'Única']]], $this->ctx(['baseVersion' => $pr->fresh()->updated_at->toIso8601String()]));
        $this->assertSame(['Única'], $pr->phases()->pluck('name')->all());

        $pr = $a->action('status', $pr->fresh(), ['status' => 'en_ejecucion'], $this->ctx());
        $this->assertSame('en_ejecucion', $pr->status);
        $this->expectValidation(fn () => $a->action('status', $pr, ['status' => 'inventado'], $this->ctx()), 'status');
    }

    // ───────────────────────── listas de materiales ─────────────────────────

    public function test_bom_alta_sin_activar_ciclos_conflicto_y_activar(): void
    {
        $a = $this->adapter('boms');
        $caldera = $this->product('Caldera');
        $acero = $this->product('Acero');

        $bom = $a->create(['product_id' => $caldera->id, 'yield_quantity' => 1, 'is_active' => true,
            'lines' => [['component_product_id' => $acero->id, 'quantity' => 2.5]]], $this->ctx());
        $this->assertFalse((bool) $bom->is_active); // activar es solo con internet
        $this->assertSame(1, (int) $bom->version);

        $this->expectValidation(fn () => $a->create(['product_id' => $caldera->id, 'yield_quantity' => 1,
            'lines' => [['component_product_id' => $caldera->id, 'quantity' => 1]]], $this->ctx()), 'lines');

        $this->expectConflict(fn () => $a->update($bom, ['yield_quantity' => 2, 'lines' => [['component_product_id' => $acero->id, 'quantity' => 1]]],
            $this->ctx(['baseVersion' => self::OLD_VERSION])));

        $bom = $a->action('activate', $bom->fresh(), [], $this->ctx());
        $this->assertTrue((bool) $bom->is_active);
        $bom = $a->update($bom, ['yield_quantity' => 2, 'lines' => [['component_product_id' => $acero->id, 'quantity' => 3]]], $this->ctx());
        $this->assertTrue((bool) $bom->fresh()->is_active); // editar no cambia la vigencia
        $this->assertSame(3.0, (float) $bom->lines()->value('quantity'));

        // ciclo en la edición: el acero no puede llevar caldera
        $this->expectValidation(fn () => $a->create(['product_id' => $acero->id, 'yield_quantity' => 1,
            'lines' => [['component_product_id' => $caldera->id, 'quantity' => 1]]], $this->ctx()), 'lines');
    }

    // ───────────────────────── MRP ─────────────────────────

    public function test_mrp_requerimiento_manual_y_recalculo(): void
    {
        $a = $this->adapter('mrp');
        $p = $this->product('Arena', 3);
        $req = $a->create(['warehouse_id' => $this->wh->id, 'lines' => [['product_id' => $p->id, 'quantity' => 5]]], $this->ctx());
        $this->assertInstanceOf(MaterialRequirement::class, $req);
        $this->assertSame('manual', $req->origin_type);
        $this->assertMatchesRegularExpression('/^REQ-\d{4}-\d{4}$/', $req->number);
        $this->assertSame(1, $req->lines()->count());

        $req = $a->action('recalculate', $req, [], $this->ctx());
        $this->assertNotSame('cancelado', $req->status);
        $this->expectValidation(fn () => $a->create(['lines' => []], $this->ctx()), 'lines');
    }

    // ───────────────────────── órdenes de producción ─────────────────────────

    private function productionFixture(int $acero = 10): array
    {
        $caldera = $this->product('Caldera');
        $a = $this->product('Acero', $acero);
        $this->adapter('boms'); // asegura config
        $bom = app(\App\Services\BomService::class)->create(['product_id' => $caldera->id, 'is_active' => true],
            [['component_product_id' => $a->id, 'quantity' => 2]]);

        return [$caldera, $a, $bom];
    }

    public function test_produccion_borrador_edicion_y_ciclo_online_sin_negativos(): void
    {
        $ad = $this->adapter('production-orders');
        $sinBom = $this->product('Sin receta');
        $this->expectValidation(fn () => $ad->create(['product_id' => $sinBom->id, 'quantity' => 1], $this->ctx()), 'product_id');

        [$caldera, $acero] = $this->productionFixture(3);
        $po = $ad->create(['product_id' => $caldera->id, 'quantity' => 2, 'warehouse_id' => $this->wh->id], $this->ctx());
        $this->assertSame('borrador', $po->status);
        $this->assertMatchesRegularExpression('/^PRD-\d{4}-\d{4}$/', $po->number);

        $po = $ad->update($po, ['notes' => 'Urgente', 'due_date' => '2026-12-31', 'quantity' => 999], $this->ctx());
        $this->assertSame('Urgente', $po->notes);
        $this->assertSame(2.0, (float) $po->fresh()->quantity_planned);

        $po = $ad->action('release', $po, [], $this->ctx());
        $this->assertSame('liberada', $po->status);

        // consumir 4 de acero con 3 en almacén: rechazado, nada se mueve
        $this->expectValidation(fn () => $ad->action('consume', $po, [], $this->ctx()), 'stock_' . $po->components()->value('id'));
        $this->assertSame(3, $this->onHand($acero));

        $this->stock($acero, 1);
        $po = $ad->action('finish', $po, ['quantity' => 1], $this->ctx(['idempotencyKey' => 'k-1']));
        $this->assertSame(1, $this->onHand($caldera));
        $ad->action('finish', $po, ['quantity' => 1], $this->ctx(['idempotencyKey' => 'k-1'])); // mismo token: no duplica
        $this->assertSame(1, $this->onHand($caldera));
        $this->assertSame(2, $this->onHand($acero));

        $this->expectValidation(fn () => $ad->action('cancel', $po->fresh(), [], $this->ctx()), 'status');
        $this->expectDomain(fn () => $ad->delete($po->fresh(), $this->ctx()));
    }

    // ───────────────────────── recolecciones ─────────────────────────

    public function test_recoleccion_alta_partidas_conflicto_y_estatus(): void
    {
        $a = $this->adapter('pickups');
        $p = $a->create(['type' => 'material', 'address' => 'Calle 1', 'scheduled_date' => '2026-12-05',
            'items' => [['description' => 'Bomba', 'quantity' => 1.5], ['description' => '']]], $this->ctx());
        $this->assertSame('programada', $p->status);
        $this->assertMatchesRegularExpression('/^REC-\d{4}-\d{4}$/', $p->number);
        $this->assertSame(1, $p->items()->count());

        // edición sin partidas: las conserva aunque la versión sea vieja
        $a->update($p, ['type' => 'material', 'address' => 'Calle 2', 'scheduled_date' => '2026-12-05'], $this->ctx(['baseVersion' => self::OLD_VERSION]));
        $this->assertSame(1, $p->items()->count());
        $this->assertSame('Calle 2', $p->fresh()->address);
        // con partidas y versión vieja: conflicto
        $this->expectConflict(fn () => $a->update($p->fresh(), ['type' => 'material', 'address' => 'X', 'scheduled_date' => '2026-12-05', 'items' => []],
            $this->ctx(['baseVersion' => self::OLD_VERSION])));

        $this->expectValidation(fn () => $a->action('status', $p->fresh(), ['status' => 'incidencia'], $this->ctx()), 'note');
        $p = $a->action('status', $p->fresh(), ['status' => 'en_ruta', 'from_status' => 'programada'], $this->ctx());
        $this->assertSame('en_ruta', $p->status);
        $a->action('status', $p, ['status' => 'en_ruta', 'from_status' => 'programada'], $this->ctx()); // reintento
        $this->assertSame(2, $p->statusLogs()->count());

        $p = $a->action('sign', $p, ['signature_data' => 'data:image/png;base64,iVBORw0KGgo=', 'signed_by_name' => 'Juan'], $this->ctx());
        $this->assertSame('Juan', $p->signed_by_name);
        $this->expectDomain(fn () => $a->action('sign', $p, ['signature_data' => 'no-es-png'], $this->ctx()));

        $p = $a->action('status', $p, ['status' => 'entregada'], $this->ctx());
        // otro usuario la entregó: la transición encolada desde «en_ruta» ya no aplica
        $this->expectConflict(fn () => $a->action('status', $p, ['status' => 'cancelada', 'from_status' => 'en_ruta'], $this->ctx()));
        $this->expectDomain(fn () => $a->action('status', $p, ['status' => 'cancelada'], $this->ctx()));
        $this->expectConflict(fn () => $a->update($p, ['type' => 'material', 'address' => 'X', 'scheduled_date' => '2026-12-05'], $this->ctx()));
    }

    public function test_recoleccion_evidencia_foto(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD no disponible');
        }
        $a = $this->adapter('pickups');
        $p = $a->create(['type' => 'otro', 'address' => 'Calle 1', 'scheduled_date' => '2026-12-05'], $this->ctx());

        $this->expectValidation(fn () => $a->action('evidence', $p, [], $this->ctx()), 'photo');
        $a->action('evidence', $p, ['caption' => 'Carga'], $this->ctx(['files' => ['photo' => UploadedFile::fake()->image('f.jpg', 40, 40)]]));
        $ev = $p->evidences()->firstOrFail();
        $this->assertSame('Carga', $ev->caption);
        @unlink(UploadPath::full($ev->path));
        @rmdir(UploadPath::full("pickups/{$p->id}"));
    }

    // ───────────────────────── envíos ─────────────────────────

    private function storeOrder(string $status = 'pagado'): StoreOrder
    {
        return StoreOrder::unguarded(fn () => StoreOrder::create([
            'order_number' => 'WEB-' . uniqid(), 'contact_name' => 'Cliente Web', 'contact_email' => 'w@example.com', 'contact_phone' => '555',
            'shipping_address_line1' => 'x', 'shipping_city' => 'x', 'shipping_state' => 'x', 'shipping_postal_code' => '1',
            'subtotal' => 100, 'tax_total' => 16, 'total' => 116, 'status' => $status,
        ]));
    }

    public function test_envio_tienda_uno_por_orden_y_estatus_hacia_adelante(): void
    {
        $a = $this->adapter('shipments');
        $order = $this->storeOrder();
        $base = ['kind' => 'tienda', 'store_order_id' => $order->id, 'fecha_envio' => '2026-12-03', 'bultos' => 1];

        $this->expectValidation(fn () => $a->create($base + ['guia' => 'AB 12 3'], $this->ctx()), 'guia');
        $s = $a->create($base + ['guia' => 'ABCD 1234 5678', 'avanzar' => true], $this->ctx());
        $this->assertSame('preparando', $s->status);
        $this->assertSame('enviado', $order->fresh()->status);
        $this->expectDomain(fn () => $a->create($base + ['guia' => 'OTRA-GUIA-123'], $this->ctx()));
        $this->expectDomain(fn () => $a->update($s, ['guia' => 'CAMBIO-12345'], $this->ctx()));

        $s = $a->action('status', $s, ['status' => 'en_transito', 'from_status' => 'preparando'], $this->ctx());
        $this->assertSame('en_transito', $s->status);
        $this->expectValidation(fn () => $a->action('status', $s, ['status' => 'incidencia', 'note' => 'x'], $this->ctx()), 'motivo');
        // hacia atrás: no
        $this->expectDomain(fn () => $a->action('status', $s, ['status' => 'enviado'], $this->ctx()));
        // la app veía «preparando» pero ya va en tránsito → conflicto
        $this->expectConflict(fn () => $a->action('status', $s, ['status' => 'enviado', 'from_status' => 'preparando'], $this->ctx()));

        $a->action('status', $s, ['status' => 'entregado'], $this->ctx());
        $this->assertSame('entregado', $order->fresh()->status); // avanza la orden de tienda
        $this->expectDomain(fn () => $a->delete($s->fresh(), $this->ctx()));
    }

    public function test_envio_b2b_desde_pedido_o_cotizacion(): void
    {
        $a = $this->adapter('shipments');
        $c = $this->customer();
        $so = SalesOrder::create(['order_number' => 'PED-T-1', 'customer_id' => $c->id, 'status' => 'pendiente', 'created_by_user_id' => $this->admin->id]);
        $base = ['kind' => 'b2b', 'guia' => 'G1', 'fecha_envio' => '2026-12-03', 'bultos' => 2, 'recipient_name' => 'Ana', 'delivery_address' => 'Calle 1'];

        $this->expectValidation(fn () => $a->create(array_diff_key($base, ['recipient_name' => 1]) + ['sales_order_id' => $so->id], $this->ctx()), 'recipient_name');
        $this->expectValidation(fn () => $a->create($base, $this->ctx()), 'sales_order_id');

        $s = $a->create($base + ['sales_order_id' => $so->id], $this->ctx());
        $this->assertTrue($s->isB2b());
        $this->assertSame('sales_order', $s->shippable_type);
        $this->assertSame($c->id, $s->customer_id);

        $s = $a->update($s, ['guia' => 'G2', 'fecha_envio' => '2026-12-04', 'bultos' => 3, 'recipient_name' => 'Ana', 'delivery_address' => 'Calle 9'], $this->ctx());
        $this->assertSame('G2', $s->guia);
        $this->assertSame('b2b', $a->values($s)['kind']);

        $q = Quote::create(['quote_number' => 'COT-T-1', 'status' => 'accepted', 'created_by_user_id' => $this->admin->id, 'guest_name' => 'Pedro', 'guest_email' => 'p@example.com']);
        $s2 = $a->create($base + ['quote_id' => $q->id], $this->ctx());
        $this->assertSame('quote', $s2->shippable_type);

        $a->delete($s2, $this->ctx());
        $this->assertNull(Shipment::find($s2->id));
    }

    // ───────────────────────── paqueterías ─────────────────────────

    public function test_paqueterias_alta_edicion_y_borrado_bloqueado(): void
    {
        $a = $this->adapter('carriers');
        $d = $a->create(['name' => 'Paquetería Prueba', 'code' => 'PPR', 'bg_color' => '#112233'], $this->ctx());
        $this->assertTrue((bool) $d->is_active);
        $this->expectValidation(fn () => $a->create(['name' => 'Paquetería Prueba', 'code' => 'OTRA'], $this->ctx()), 'name');
        $this->expectValidation(fn () => $a->create(['name' => 'Paq Roja', 'code' => 'PROJA', 'bg_color' => 'rojo'], $this->ctx()), 'bg_color');

        $a->update($d, ['name' => 'Paquetería Prueba 2', 'code' => 'PPR', 'is_active' => false], $this->ctx());
        $this->assertFalse((bool) $d->fresh()->is_active);

        Shipment::create(['guia' => 'ENVIO-1', 'status' => 'enviado', 'fecha_envio' => today(), 'recipient_name' => 'Zed', 'created_by_user_id' => $this->admin->id, 'bultos' => 1, 'carrier_id' => $d->id]);
        $this->expectDomain(fn () => $a->delete($d->fresh(), $this->ctx()));

        $libre = Delivery::create(['name' => 'Paq Libre', 'code' => 'PLIBRE', 'is_active' => true]);
        $a->delete($libre, $this->ctx());
        $this->assertNull(Delivery::find($libre->id));
    }

    // ───────────────────────── órdenes de la tienda ─────────────────────────

    public function test_orden_tienda_cambio_de_estatus_y_conflicto(): void
    {
        $a = $this->adapter('orders');
        $o = $this->storeOrder('pagado');

        $o = $a->action('status', $o, ['status' => 'en_preparacion', 'from_status' => 'pagado'], $this->ctx());
        $this->assertSame('en_preparacion', $o->status);
        $a->action('status', $o, ['status' => 'en_preparacion', 'from_status' => 'pagado'], $this->ctx()); // reintento
        $this->assertSame(1, \App\Models\StoreOrderStatusLog::where('store_order_id', $o->id)->count());

        // retroceso sin nota y cancelar sin motivo: reglas del panel
        $this->expectValidation(fn () => $a->action('status', $o, ['status' => 'pagado', 'from_status' => 'en_preparacion'], $this->ctx()), 'note');
        $this->expectValidation(fn () => $a->action('status', $o, ['status' => 'cancelado', 'from_status' => 'en_preparacion'], $this->ctx()), 'motivo');

        // Mercado Pago / otro usuario la movió: la de la Bandeja se rechaza
        $o->update(['status' => 'enviado']);
        $this->expectConflict(fn () => $a->action('status', $o, ['status' => 'cancelado', 'motivo' => 'cliente', 'from_status' => 'en_preparacion'], $this->ctx()));
        $this->assertSame('enviado', $o->fresh()->status);
        $this->expectValidation(fn () => $a->action('status', $o->fresh(), ['status' => 'cancelado', 'motivo' => 'cliente'], $this->ctx()), 'status');
        $this->expectDomain(fn () => $a->create([], $this->ctx()));
    }

    // ───────────────────────── validador y HTTP (humo) ─────────────────────────

    public function test_definicion_de_operacion_es_valida(): void
    {
        config(['mobile_forms' => ['operacion' => config('mobile_forms.operacion')]]);
        $errors = app(\App\Services\Mobile\Forms\FormDefinitionValidator::class)->validate();

        $this->assertSame([], $errors, json_encode($errors, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    private function http(User $user, ?string $key = null): array
    {
        $this->app['auth']->forgetGuards();

        return [
            'Authorization'   => 'Bearer ' . $user->createToken('test-device', ['mobile'])->plainTextToken,
            'Idempotency-Key' => $key ?? 'k-' . uniqid('', true),
            'Accept'          => 'application/json',
        ];
    }

    public function test_http_alta_de_proveedor_e_idempotencia(): void
    {
        $headers = $this->http($this->admin, 'prov-1');
        $body = ['data' => ['company_name' => 'Bombas del Bajío', 'status' => 'active']];

        $this->postJson('/api/mobile/v1/modulos/suppliers', $body, $headers)
            ->assertCreated()->assertJsonPath('data.title', 'Bombas del Bajío');
        $this->postJson('/api/mobile/v1/modulos/suppliers', $body, $headers)
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, Supplier::where('company_name', 'Bombas del Bajío')->count());
    }

    public function test_http_salida_sin_existencia_es_422_y_orden_con_estatus_viejo_es_409(): void
    {
        $p = $this->product('Filtro', 1);
        $this->postJson('/api/mobile/v1/modulos/inventory', ['data' => [
            'warehouse_id' => $this->wh->id, 'product_id' => $p->id, 'movement_type' => 'salida', 'quantity' => 2,
        ]], $this->http($this->admin))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'hay 1'));
        $this->assertSame(1, $this->onHand($p));

        $o = $this->storeOrder('pagado');
        $o->update(['status' => 'enviado']);
        $this->postJson("/api/mobile/v1/modulos/orders/{$o->id}/acciones/status", [
            'data' => ['status' => 'cancelado', 'motivo' => 'cliente', 'from_status' => 'pagado'],
        ], $this->http($this->admin))->assertStatus(409)->assertJsonPath('conflict.server_values.status', 'enviado');
    }

    public function test_http_cxp_desde_oc_exige_permiso_de_cuentas_por_pagar(): void
    {
        $po = $this->adapter('purchase-orders')->create($this->poData($this->supplier(), $this->product()), $this->ctx());
        $po = $this->adapter('purchase-orders')->action('accept', $po, [], $this->ctx());
        $compras = $this->user('Compras', [['purchase-orders', 'view'], ['purchase-orders', 'edit']]);

        $this->postJson("/api/mobile/v1/modulos/purchase-orders/{$po->id}/acciones/payable", ['data' => []], $this->http($compras))
            ->assertForbidden();
        $this->assertSame(0, Payable::count());
    }

    // ───────────────────────── helpers de aserción ─────────────────────────

    private function expectValidation(callable $fn, string $key): void
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors(), json_encode($e->errors(), JSON_UNESCAPED_UNICODE));

            return;
        }
        $this->fail("Se esperaba ValidationException en «{$key}».");
    }

    private function expectDomain(callable $fn): void
    {
        try {
            $fn();
        } catch (ConflictException $e) {
            $this->fail('Se esperaba DomainException y llegó un conflicto: ' . $e->getMessage());
        } catch (DomainException $e) {
            $this->assertNotSame('', $e->getMessage());

            return;
        }
        $this->fail('Se esperaba DomainException.');
    }
}
