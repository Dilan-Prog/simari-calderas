<?php

namespace Tests\Feature\Mobile\Forms;

use App\Models\AdVisit;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\Lead;
use App\Models\LeadNote;
use App\Models\Permission;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\PoolCalculatorLead;
use App\Models\Products;
use App\Models\Quote;
use App\Models\QuoteTerm;
use App\Models\Receivable;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\ServicePage;
use App\Models\Task;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseProductStock;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\DealService;
use App\Services\InventoryService;
use App\Services\Mobile\Forms\Adapters\Ventas\QuoteAdapter;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\ModuleFormAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Escrituras de la app móvil — grupo «Ventas y CRM» (config/mobile_forms/ventas.php).
 * Se prueban los adaptadores directamente (docs/api-movil-escrituras.md § 2).
 */
class VentasFormsTest extends TestCase
{
    use RefreshDatabase;

    // ── Utilidades ──────────────────────────────────────────────────────

    private function staff(array $permissions = [], string $roleName = 'Ventas'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(
                ['code' => "$module.$action"],
                ['name' => "$module $action", 'module' => $module, 'action' => $action]
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => 'Vendedor', 'last_name' => 'Movil', 'position' => $roleName, 'phone' => '5555555555',
            'email' => 'staff-' . uniqid() . '@example.com', 'password' => 'secret-123',
            'status' => 'active', 'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    private function admin(): User
    {
        return $this->staff([], 'Administrador');
    }

    private function adapter(string $module): ModuleFormAdapter
    {
        $def = config("mobile_forms.ventas.$module");
        $this->assertIsArray($def, "Falta config mobile_forms.ventas.$module");
        $def['model'] ??= collect(config('mobile_modules'))->collapse()->get($module)['model'];

        return app($def['adapter'])->setDefinition($module, $def);
    }

    private function ctx(User $user, array $over = []): WriteContext
    {
        return WriteContext::for($user, $over);
    }

    private function customer(array $over = []): Customer
    {
        return Customer::create(array_merge([
            'first_name' => 'Juan', 'last_name' => 'Pérez', 'email' => 'juan-' . uniqid() . '@example.com',
            'phone' => '5512345678', 'password_hash' => bcrypt('secret'), 'document_type' => 'RFC',
            'status' => 'active', 'source' => 'admin', 'company' => 'ACME', 'rfc' => 'ACM010101AA1',
        ], $over));
    }

    private function product(array $over = []): Products
    {
        $category = Category::firstOrCreate(['slug' => 'bombas'], ['name' => 'Bombas', 'is_active' => true]);

        return Products::create(array_merge([
            'category_id' => $category->id, 'name' => 'Bomba de calor 5HP', 'slug' => 'bomba-' . uniqid(),
            'sku' => 'BDC-' . uniqid(), 'price' => 1000, 'stock' => 0, 'is_active' => true, 'currency' => 'MXN',
        ], $over));
    }

    private function warehouseWith(Products $product, int $qty): Warehouse
    {
        // El almacén predeterminado del sistema (el que usa SalesOrderService::registerDelivery).
        if (! Warehouse::where('is_active', true)->exists()) {
            Warehouse::create(['name' => 'Principal', 'is_active' => true]);
        }
        $wh = Warehouse::findOrFail(app(InventoryService::class)->defaultWarehouseId());
        if ($qty > 0) {
            app(InventoryService::class)->applyMovement($wh->id, $product->id, 'entrada', $qty, null, null, 'seed');
        }

        return $wh;
    }

    private function quoteData(Customer $customer, array $items, array $over = []): array
    {
        return array_merge([
            'customer_id' => $customer->id, 'currency' => 'MXN', 'exchange_rate' => 18, 'tax_rate' => 16,
            'items' => $items,
        ], $over);
    }

    /** @return array{0: Pipeline, 1: PipelineStage, 2: PipelineStage, 3: PipelineStage} */
    private function dealsPipeline(): array
    {
        $p = Pipeline::create(['name' => 'Ventas', 'channel' => 'deals', 'is_default' => true, 'is_active' => true]);
        $s1 = PipelineStage::create(['pipeline_id' => $p->id, 'name' => 'Prospecto', 'slug' => 'prospecto', 'order' => 0]);
        $s2 = PipelineStage::create(['pipeline_id' => $p->id, 'name' => 'Propuesta', 'slug' => 'propuesta', 'order' => 1, 'required_fields' => ['expected_close_date']]);
        $s3 = PipelineStage::create(['pipeline_id' => $p->id, 'name' => 'Ganado', 'slug' => 'ganado', 'order' => 2, 'is_won' => true]);

        return [$p, $s1, $s2, $s3];
    }

    /** @return array{0: Pipeline, 1: PipelineStage, 2: PipelineStage, 3: PipelineStage} */
    private function whatsappPipeline(): array
    {
        $p = Pipeline::create(['name' => 'Embudo', 'channel' => 'whatsapp', 'is_default' => true, 'is_active' => true]);
        $s1 = PipelineStage::create(['pipeline_id' => $p->id, 'name' => 'Nuevo', 'slug' => 'nuevo', 'order' => 0]);
        $s2 = PipelineStage::create(['pipeline_id' => $p->id, 'name' => 'Contactado', 'slug' => 'contactado', 'order' => 1]);
        $s3 = PipelineStage::create(['pipeline_id' => $p->id, 'name' => 'Calificado', 'slug' => 'calificado', 'order' => 2]);

        return [$p, $s1, $s2, $s3];
    }

    // ── Configuración ───────────────────────────────────────────────────

    public function test_config_declares_valid_modules_and_adapters(): void
    {
        $forms = config('mobile_forms.ventas');
        $readModules = collect(config('mobile_modules'))->collapse();
        $types = ['text', 'longtext', 'email', 'phone', 'url', 'number', 'integer', 'money', 'percent', 'date', 'time', 'datetime',
                  'bool', 'select', 'multiselect', 'relation', 'lines', 'photo', 'photos', 'file', 'signature', 'secret', 'color', 'tags', 'keyvalue'];

        $this->assertSame(
            ['quotes', 'sales-orders', 'deals', 'sales-funnel', 'leads-inbox', 'abandoned-carts', 'pool-calculator-leads'],
            array_keys($forms)
        );
        $this->assertArrayNotHasKey('pipeline', $forms);
        $this->assertArrayNotHasKey('sales-products', $forms);

        $checkFields = function (array $fields, string $where) use (&$checkFields, $types) {
            foreach ($fields as $f) {
                $this->assertContains($f['type'] ?? 'text', $types, "$where.{$f['key']}");
                $this->assertNotContains($f['key'], ['cost', 'supplier_sku'], $where);
                if (($f['type'] ?? '') === 'relation') {
                    $this->assertTrue(class_exists($f['source']['model']), "$where.{$f['key']}");
                }
                if (($f['type'] ?? '') === 'lines') {
                    $checkFields($f['fields'], "$where.{$f['key']}");
                }
            }
        };

        foreach ($forms as $key => $def) {
            $this->assertTrue($readModules->has($key), "$key no existe en mobile_modules");
            $this->assertTrue(is_subclass_of($def['adapter'], ModuleFormAdapter::class), $key);
            $checkFields($def['fields'] ?? [], $key);
            foreach (['create', 'update', 'delete'] as $op) {
                if (isset($def[$op])) {
                    $this->assertContains($def[$op]['offline'], ['full', 'validate', 'online'], "$key.$op");
                }
            }
            foreach ($def['actions'] ?? [] as $a => $action) {
                $this->assertContains($action['offline'], ['full', 'validate', 'online'], "$key.$a");
                $checkFields($action['fields'] ?? [], "$key.$a");
                if (! empty($def['online_only'])) {
                    $this->assertSame('online', $action['offline'], "$key.$a");
                }
            }
        }

        $this->assertTrue($forms['sales-funnel']['online_only']);
        $this->assertSame('full', $forms['abandoned-carts']['actions']['dismiss']['offline']);
        $this->assertTrue($this->adapter('quotes')->alwaysCheckVersion);
    }

    // ── Cotizaciones ────────────────────────────────────────────────────

    public function test_quote_create_calculates_folio_totals_and_prefills_from_customer(): void
    {
        $user = $this->staff([['quotes', 'view'], ['quotes', 'create']]);
        $customer = $this->customer();
        $product = $this->product(['name' => 'Bomba 5HP', 'sku' => 'B5']);
        $service = ServicePage::create(['name' => 'Instalación', 'slug' => 'instalacion-' . uniqid(), 'page_type' => ServicePage::TYPE_SERVICE, 'is_active' => true]);
        $default = QuoteTerm::create(['title' => 'Garantía', 'body' => 'Un año de garantía.', 'is_default' => true, 'is_active' => true, 'sort_order' => 1]);
        QuoteTerm::create(['title' => 'Otro', 'body' => 'No predeterminado.', 'is_default' => false, 'is_active' => true, 'sort_order' => 2]);

        $quote = $this->adapter('quotes')->create($this->quoteData($customer, [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 1000, 'discount_percent' => 10, 'line_total' => 999999],
            ['service_page_id' => $service->id, 'quantity' => 1, 'unit_price' => 500],
            ['product_name' => 'Flete', 'quantity' => 1, 'unit_price' => 200],
        ], ['discount_total' => 100, 'isr_retention_rate' => 1.25]), $this->ctx($user));

        $this->assertMatchesRegularExpression('/^COT-\d{4}-0001$/', $quote->quote_number);
        $this->assertSame('draft', $quote->status);
        $this->assertSame($user->id, $quote->created_by_user_id);
        $this->assertSame('Juan Pérez', $quote->guest_name);
        $this->assertSame('ACME', $quote->guest_company);
        $this->assertSame($customer->email, $quote->guest_email);

        // 2×1000×0.9 = 1800 + 500 + 200 = 2500; base 2400; IVA 384; ISR 30; total 2754.
        $this->assertEquals(2500, (float) $quote->subtotal);
        $this->assertEquals(384, (float) $quote->tax_total);
        $this->assertEquals(30, (float) $quote->isr_retention_total);
        $this->assertEquals(2754, (float) $quote->total);

        $items = $quote->items;
        $this->assertCount(3, $items);
        $this->assertSame('Bomba 5HP', $items[0]->product_name);
        $this->assertSame('B5', $items[0]->product_sku);
        $this->assertEquals(1800, (float) $items[0]->line_total); // el line_total de la app se ignora
        $this->assertSame('Instalación', $items[1]->product_name);
        $this->assertEquals(16, (float) $items[2]->tax_percent);

        // Términos predeterminados compuestos por el servidor.
        $this->assertSame([$default->id], $quote->terms_selection['term_ids']);
        $this->assertStringContainsString('Un año de garantía.', $quote->terms_conditions);
        $this->assertStringNotContainsString('No predeterminado.', $quote->terms_conditions);
    }

    public function test_quote_create_rejects_invalid_data(): void
    {
        $user = $this->staff();
        $customer = $this->customer();
        $adapter = $this->adapter('quotes');

        $cases = [
            'sin partidas'      => [$this->quoteData($customer, []), 'items'],
            'sin cliente'       => [['currency' => 'MXN', 'items' => [['product_name' => 'X', 'quantity' => 1, 'unit_price' => 1]]], 'customer_id'],
            'sin concepto'      => [$this->quoteData($customer, [['quantity' => 1, 'unit_price' => 10]]), 'items.0.product_name'],
            'cantidad 0'        => [$this->quoteData($customer, [['product_name' => 'X', 'quantity' => 0, 'unit_price' => 10]]), 'items.0.quantity'],
            'moneda inválida'   => [$this->quoteData($customer, [['product_name' => 'X', 'quantity' => 1, 'unit_price' => 10]], ['currency' => 'EUR']), 'currency'],
        ];
        foreach ($cases as $name => [$data, $errorKey]) {
            try {
                $adapter->create($data, $this->ctx($user));
                $this->fail("Se esperaba error: $name");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($errorKey, $e->errors(), $name);
            }
        }
        $this->assertSame(0, Quote::count());
    }

    public function test_quote_create_respects_services_new_mode(): void
    {
        $user = $this->staff();
        app(\App\Services\ServiceMigration\ServiceIdService::class)->setNewMode(true);
        $service = ServicePage::create(['name' => 'Mantenimiento', 'slug' => 'mtto-' . uniqid(), 'page_type' => ServicePage::TYPE_SERVICE, 'is_active' => true]);

        $this->expectException(ValidationException::class);
        $this->adapter('quotes')->create($this->quoteData($this->customer(), [
            ['service_page_id' => $service->id, 'quantity' => 1, 'unit_price' => 100],
        ]), $this->ctx($user));
    }

    public function test_quote_update_replaces_items_keeps_terms_and_links_project_and_deal(): void
    {
        $user = $this->staff();
        $customer = $this->customer();
        [$pipeline] = $this->dealsPipeline();
        $deal = app(DealService::class)->create(['pipeline_id' => $pipeline->id, 'name' => 'Obra', 'amount' => 1, 'currency' => 'USD']);
        $adapter = $this->adapter('quotes');

        $quote = $adapter->create($this->quoteData($customer, [['product_name' => 'A', 'quantity' => 1, 'unit_price' => 100]], [
            'terms_custom' => 'Pago anticipado.', 'deal_id' => $deal->id,
        ]), $this->ctx($user));

        // Ligar el negocio sobrescribe su monto y moneda (LeadDealService::attachQuote).
        $this->assertEquals(116, (float) $deal->fresh()->amount);
        $this->assertSame('MXN', $deal->fresh()->currency);
        $this->assertSame($deal->id, $adapter->values($quote)['deal_id']);

        $project = \App\Models\Project::create(['project_number' => 'PRY-T-1', 'name' => 'Proyecto', 'status' => 'planeado']);

        $updated = $adapter->update($quote, [
            'items' => [
                ['product_name' => 'B', 'quantity' => 3, 'unit_price' => 50],
                ['product_name' => 'C', 'quantity' => 1, 'unit_price' => 10],
            ],
            'project_id' => $project->id,
        ], $this->ctx($user));

        $this->assertSame(['B', 'C'], $updated->items->pluck('product_name')->all());
        $this->assertEquals(160, (float) $updated->subtotal);
        $this->assertSame('Pago anticipado.', $updated->terms_conditions);
        $this->assertSame('Juan Pérez', $updated->guest_name);
        $this->assertSame($project->id, $updated->project_id);
        $this->assertSame($quote->quote_number, $updated->quote_number);
    }

    public function test_quote_update_conflicts_when_no_longer_editable(): void
    {
        $user = $this->staff();
        $quote = $this->adapter('quotes')->create($this->quoteData($this->customer(), [['product_name' => 'A', 'quantity' => 1, 'unit_price' => 100]]), $this->ctx($user));
        $quote->update(['status' => 'accepted']);

        try {
            $this->adapter('quotes')->update($quote, ['items' => [['product_name' => 'Z', 'quantity' => 1, 'unit_price' => 1]]], $this->ctx($user));
            $this->fail('Se esperaba conflicto');
        } catch (ConflictException $e) {
            $this->assertSame('A', $e->serverValues['items'][0]['product_name']);
            $this->assertNotNull($e->serverVersion);
        }
        $this->assertSame('A', $quote->fresh()->items->first()->product_name);

        // Un administrador sí puede (Quote::isEditable).
        $ok = $this->adapter('quotes')->update($quote, ['items' => [['product_name' => 'Z', 'quantity' => 1, 'unit_price' => 1]]], $this->ctx($this->admin()));
        $this->assertSame('Z', $ok->items->first()->product_name);
    }

    public function test_quote_status_actions_use_occurred_at_and_never_undo_acceptance(): void
    {
        $user = $this->staff();
        $adapter = $this->adapter('quotes');
        $quote = $adapter->create($this->quoteData($this->customer(), [['product_name' => 'A', 'quantity' => 1, 'unit_price' => 100]]), $this->ctx($user));
        $at = Carbon::now()->subHours(3)->startOfSecond();

        $sent = $adapter->action('mark_sent', $quote, [], $this->ctx($user, ['occurredAt' => $at]));
        $this->assertSame('sent', $sent->status);
        $this->assertTrue($sent->sent_at->equalTo($at));

        $rejected = $adapter->action('mark_rejected', $sent, [], $this->ctx($user, ['occurredAt' => $at]));
        $this->assertSame('rejected', $rejected->status);
        $this->assertTrue($rejected->rejected_at->equalTo($at));

        $rejected->update(['status' => 'accepted']);
        $this->expectException(ConflictException::class);
        $adapter->action('mark_rejected', $rejected, [], $this->ctx($user));
    }

    public function test_quote_accept_creates_sales_order_once(): void
    {
        $user = $this->staff();
        $this->actingAs($user);
        $product = $this->product();
        $adapter = $this->adapter('quotes');
        $quote = $adapter->create($this->quoteData($this->customer(), [
            ['product_id' => $product->id, 'quantity' => 4, 'unit_price' => 100],
            ['product_name' => 'Mano de obra', 'quantity' => 1, 'unit_price' => 300],
        ]), $this->ctx($user));

        $accepted = $adapter->action('accept', $quote, [], $this->ctx($user));
        $adapter->action('accept', $accepted, [], $this->ctx($user)); // reintento: no duplica

        $this->assertSame('accepted', $accepted->status);
        $this->assertNotNull($accepted->accepted_at);
        $this->assertSame(1, SalesOrder::where('quote_id', $quote->id)->count());
        $order = SalesOrder::where('quote_id', $quote->id)->first();
        $this->assertSame(1, $order->items()->count());
        $this->assertSame(4, (int) $order->items()->first()->quantity_ordered);
        $this->assertFalse($adapter->actionEnabled('accept', $accepted));
    }

    public function test_quote_product_catalog_converts_price_to_document_currency(): void
    {
        $this->product(['name' => 'Bomba USD', 'sku' => 'USD-1', 'price' => 100, 'currency' => 'USD', 'price_includes_tax' => false]);

        $out = QuoteAdapter::productOptions(['q' => 'Bomba USD', 'currency' => 'MXN', 'exchange_rate' => 20]);

        $this->assertSame('Bomba USD', $out['data'][0]['label']);
        $this->assertEquals(2000, $out['data'][0]['price']);
        $this->assertArrayNotHasKey('cost', $out['data'][0]);
    }

    // ── Pedidos ─────────────────────────────────────────────────────────

    private function acceptedOrder(User $user, Products $product, int $qty = 5): SalesOrder
    {
        $this->actingAs($user);
        $adapter = $this->adapter('quotes');
        $quote = $adapter->create($this->quoteData($this->customer(), [['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => 100]]), $this->ctx($user));
        $adapter->action('accept', $quote, [], $this->ctx($user));

        return SalesOrder::where('quote_id', $quote->id)->firstOrFail();
    }

    public function test_sales_order_register_delivery_discounts_stock_and_validates(): void
    {
        $user = $this->staff();
        $product = $this->product();
        $wh = $this->warehouseWith($product, 3);
        $order = $this->acceptedOrder($user, $product, 5);
        $item = $order->items()->first();
        $adapter = $this->adapter('sales-orders');

        $this->assertSame(5, $adapter->values($order)['items'][0]['pending']);

        $out = $adapter->action('register_delivery', $order, ['item_id' => $item->id, 'quantity' => 2], $this->ctx($user));
        $this->assertSame('parcialmente_entregado', $out->status);
        $this->assertSame(2, (int) $item->fresh()->quantity_delivered);
        $this->assertSame(1, (int) WarehouseProductStock::where('warehouse_id', $wh->id)->where('product_id', $product->id)->value('quantity'));

        // Más de lo pendiente → 422.
        try {
            $adapter->action('register_delivery', $order, ['item_id' => $item->id, 'quantity' => 4], $this->ctx($user));
            $this->fail('Se esperaba 422');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quantity', $e->errors());
        }

        // Sin existencia suficiente en el almacén → DomainException (StockGuard).
        try {
            $adapter->action('register_delivery', $order, ['item_id' => $item->id, 'quantity' => 2], $this->ctx($user));
            $this->fail('Se esperaba falta de existencia');
        } catch (DomainException $e) {
            $this->assertStringContainsString('hay 1', $e->getMessage());
        }

        // Partida de otro pedido → 422.
        $other = $this->acceptedOrder($user, $product, 1);
        try {
            $adapter->action('register_delivery', $order, ['item_id' => $other->items()->first()->id, 'quantity' => 1], $this->ctx($user));
            $this->fail('Se esperaba 422');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('item_id', $e->errors());
        }
        $this->assertSame(2, (int) $item->fresh()->quantity_delivered);
    }

    public function test_sales_order_cancelled_rejects_delivery_and_status_change_works(): void
    {
        $user = $this->staff();
        $product = $this->product();
        $this->warehouseWith($product, 10);
        $order = $this->acceptedOrder($user, $product, 2);
        $adapter = $this->adapter('sales-orders');

        $cancelled = $adapter->action('change_status', $order, ['status' => 'cancelado'], $this->ctx($user));
        $this->assertSame('cancelado', $cancelled->status);
        $this->assertFalse($adapter->actionEnabled('register_delivery', $cancelled));

        try {
            $adapter->action('register_delivery', $cancelled, ['item_id' => $order->items()->first()->id, 'quantity' => 1], $this->ctx($user));
            $this->fail('Se esperaba conflicto');
        } catch (ConflictException $e) {
            $this->assertSame('cancelado', $e->serverValues['status']);
        }
        $this->assertSame(0, (int) $order->items()->first()->quantity_delivered);

        $this->expectException(ValidationException::class);
        $adapter->action('change_status', $cancelled, ['status' => 'entregado'], $this->ctx($user));
    }

    public function test_sales_order_generate_receivable_requires_permission(): void
    {
        $product = $this->product();
        $seller = $this->staff([['sales-orders', 'view'], ['sales-orders', 'edit']]);
        $order = $this->acceptedOrder($seller, $product, 1);
        $adapter = $this->adapter('sales-orders');

        try {
            $adapter->action('generate_receivable', $order, ['credit_days' => 15], $this->ctx($seller));
            $this->fail('Se esperaba 403');
        } catch (AccessDeniedHttpException $e) {
            $this->assertSame(0, Receivable::count());
        }

        $finance = $this->staff([['receivables', 'create']], 'Finanzas');
        $adapter->action('generate_receivable', $order, ['credit_days' => 15], $this->ctx($finance));
        $r = Receivable::firstOrFail();
        $this->assertSame('sales_order', $r->source_type);
        $this->assertSame(15, (int) $r->credit_days);
        $this->assertEquals(116, (float) $r->total);

        // Ya tiene CXC → 409 con esa CXC (mismo camino que Cuentas por cobrar con origen pedido).
        try {
            $adapter->action('generate_receivable', $order, [], $this->ctx($finance));
            $this->fail('Se esperaba ConflictException');
        } catch (\App\Services\Mobile\Forms\ConflictException $e) {
            $this->assertSame($r->id, $e->serverValues['id']);
            $this->assertSame(1, Receivable::count());
        }
    }

    public function test_sales_orders_have_no_create(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->adapter('sales-orders')->create([], $this->ctx($this->staff()));
    }

    // ── Negocios ────────────────────────────────────────────────────────

    public function test_deal_create_uses_occurred_at_and_registers_customer(): void
    {
        $user = $this->staff();
        $this->actingAs($user);
        [$pipeline, $first] = $this->dealsPipeline();
        $at = Carbon::now()->subDay()->startOfSecond();

        $deal = $this->adapter('deals')->create([
            'name' => 'Caldera hotel', 'pipeline_id' => $pipeline->id, 'amount' => 50000, 'currency' => 'MXN',
            'contact_snapshot_name' => 'Laura Gómez', 'contact_snapshot_email' => 'laura@hotel.com', 'company_snapshot' => 'Hotel Sol',
        ], $this->ctx($user, ['occurredAt' => $at]));

        $this->assertMatchesRegularExpression('/^NEG-\d{4}-0001$/', $deal->folio);
        $this->assertSame($first->id, $deal->pipeline_stage_id);
        $this->assertNotNull($deal->customer_id);
        $this->assertSame('laura@hotel.com', Customer::find($deal->customer_id)->email);
        $history = DealStageHistory::where('deal_id', $deal->id)->first();
        $this->assertTrue($history->moved_at->equalTo($at));
        $this->assertSame($user->id, $history->moved_by);
    }

    public function test_deal_create_rejects_foreign_stage_and_whatsapp_pipeline(): void
    {
        $user = $this->staff();
        [$pipeline] = $this->dealsPipeline();
        [$wa, $waStage] = $this->whatsappPipeline();
        $adapter = $this->adapter('deals');

        foreach ([
            [['name' => 'X', 'pipeline_id' => $pipeline->id, 'pipeline_stage_id' => $waStage->id], 'pipeline_stage_id'],
            [['name' => 'X', 'pipeline_id' => $wa->id], 'pipeline_id'],
            [['pipeline_id' => $pipeline->id], 'name'],
            [['name' => 'X', 'pipeline_id' => $pipeline->id, 'amount' => -5], 'amount'],
        ] as [$data, $key]) {
            try {
                $adapter->create($data, $this->ctx($user));
                $this->fail("Se esperaba error en $key");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($key, $e->errors());
            }
        }
        $this->assertSame(0, Deal::count());
    }

    public function test_deal_update_never_changes_stage_or_status(): void
    {
        $user = $this->staff();
        [$pipeline, $first] = $this->dealsPipeline();
        $adapter = $this->adapter('deals');
        $deal = $adapter->create(['name' => 'Obra', 'pipeline_id' => $pipeline->id, 'register_customer' => false], $this->ctx($user));

        $updated = $adapter->update($deal, [
            'name' => 'Obra grande', 'amount' => 900, 'status' => 'won', 'pipeline_stage_id' => 999, 'pipeline_id' => 999,
        ], $this->ctx($user));

        $this->assertSame('Obra grande', $updated->name);
        $this->assertEquals(900, (float) $updated->amount);
        $this->assertSame('open', $updated->status);
        $this->assertSame($first->id, $updated->pipeline_stage_id);
        $this->assertSame($pipeline->id, $updated->pipeline_id);
        $this->assertNull($updated->customer_id);
    }

    public function test_deal_move_stage_uses_occurred_at_and_required_fields(): void
    {
        $user = $this->staff();
        [$pipeline, $first, $proposal, $won] = $this->dealsPipeline();
        [, $waStage] = $this->whatsappPipeline();
        $adapter = $this->adapter('deals');
        $created = Carbon::now()->subDays(3)->startOfSecond();
        $deal = $adapter->create(['name' => 'Obra', 'pipeline_id' => $pipeline->id, 'register_customer' => false], $this->ctx($user, ['occurredAt' => $created]));

        // required_fields de la etapa destino.
        try {
            $adapter->action('move_stage', $deal, ['to_stage_id' => $proposal->id], $this->ctx($user));
            $this->fail('Se esperaba 422');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pipeline_stage_id', $e->errors());
        }
        // Etapa de otro pipeline.
        try {
            $adapter->action('move_stage', $deal, ['to_stage_id' => $waStage->id], $this->ctx($user));
            $this->fail('Se esperaba 422');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('to_stage_id', $e->errors());
        }

        $at = Carbon::now()->subDay()->startOfSecond();
        $moved = $adapter->action('move_stage', $deal, ['to_stage_id' => $won->id], $this->ctx($user, ['occurredAt' => $at]));
        $this->assertSame('won', $moved->status);
        $this->assertTrue($moved->closed_at->equalTo($at));
        $last = DealStageHistory::where('deal_id', $deal->id)->where('to_stage_id', $won->id)->first();
        $this->assertTrue($last->moved_at->equalTo($at));
        $this->assertSame(2 * 86400, (int) $last->duration_in_previous_stage_seconds);

        // Reintento de la cola: ya está en la etapa, no duplica historial.
        $adapter->action('move_stage', $moved, ['to_stage_id' => $won->id], $this->ctx($user, ['occurredAt' => $at]));
        $this->assertSame(2, DealStageHistory::where('deal_id', $deal->id)->count());
    }

    public function test_deal_service_move_stage_stays_backward_compatible(): void
    {
        [$pipeline, $first, , $won] = $this->dealsPipeline();
        $deal = app(DealService::class)->create(['pipeline_id' => $pipeline->id, 'name' => 'Panel']);
        $before = Carbon::now()->subSecond();

        app(DealService::class)->moveStage($deal, $won);

        $h = DealStageHistory::where('deal_id', $deal->id)->where('to_stage_id', $won->id)->first();
        $this->assertTrue($h->moved_at->gte($before));
        $this->assertTrue($deal->fresh()->closed_at->gte($before));

        // Hora del teléfono anterior al último movimiento: no desordena el historial.
        $deal2 = app(DealService::class)->create(['pipeline_id' => $pipeline->id, 'name' => 'App']);
        app(DealService::class)->moveStage($deal2, $won, null, Carbon::now()->subYear());
        $h2 = DealStageHistory::where('deal_id', $deal2->id)->where('to_stage_id', $won->id)->first();
        $this->assertTrue($h2->moved_at->gte($before));
        $this->assertSame(0, (int) $h2->duration_in_previous_stage_seconds);
    }

    public function test_deal_delete_is_soft(): void
    {
        $user = $this->staff();
        [$pipeline] = $this->dealsPipeline();
        $deal = $this->adapter('deals')->create(['name' => 'Borrar', 'pipeline_id' => $pipeline->id], $this->ctx($user));

        $this->adapter('deals')->delete($deal, $this->ctx($user));

        $this->assertSoftDeleted('deals', ['id' => $deal->id]);
        $this->assertSame('online', config('mobile_forms.ventas.deals.delete.offline'));
    }

    // ── Embudo de Venta ─────────────────────────────────────────────────

    public function test_sales_funnel_move_stage_and_reassign_sync_lead(): void
    {
        $user = $this->staff();
        $agent = $this->staff([], 'Agente');
        [, $s1, , $s3] = $this->whatsappPipeline();
        [, $dealStage] = $this->dealsPipeline();
        $account = WhatsappAccount::create(['name' => 'QR', 'phone_number' => '+52 55 1111 2222', 'connection_type' => 'baileys_qr', 'is_active' => true]);
        $conv = WhatsappConversation::create(['account_id' => $account->id, 'contact_phone' => '5215511112222', 'status' => 'open', 'started_at' => now(), 'unread_count' => 0, 'pipeline_stage_id' => $s1->id, 'pipeline_id' => $s1->pipeline_id]);
        $lead = Lead::create(['source' => 'whatsapp', 'status' => 'nuevo', 'contact_phone' => '5511112222', 'whatsapp_conversation_id' => $conv->id, 'pipeline_stage_id' => $s1->id]);
        $adapter = $this->adapter('sales-funnel');

        $moved = $adapter->action('move_stage', $conv, ['to_stage_id' => $s3->id], $this->ctx($user));
        $this->assertSame($s3->id, $moved->pipeline_stage_id);
        $this->assertSame($s3->id, $lead->fresh()->pipeline_stage_id);
        $this->assertSame('calificado', $lead->fresh()->status);

        $adapter->action('reassign_agent', $conv, ['assigned_user_id' => $agent->id], $this->ctx($user));
        $this->assertSame($agent->id, $conv->fresh()->assigned_user_id);
        $this->assertSame($agent->id, $lead->fresh()->assigned_to);

        $this->expectException(ValidationException::class);
        $adapter->action('move_stage', $conv, ['to_stage_id' => $dealStage->id], $this->ctx($user));
    }

    // ── Bandeja de leads ────────────────────────────────────────────────

    public function test_lead_create_captures_and_deduplicates(): void
    {
        $user = $this->staff();
        $adapter = $this->adapter('leads-inbox');
        $at = Carbon::now()->subHours(2)->startOfSecond();

        $lead = $adapter->create(['name' => 'Ana', 'phone' => '55 1234 5678', 'company' => 'Spa Ana', 'notes' => 'Quiere cotizar'], $this->ctx($user, ['occurredAt' => $at]));
        $this->assertSame('manual', $lead->source);
        $this->assertSame('nuevo', $lead->status);
        $this->assertSame('Spa Ana', $lead->contact_company);
        $this->assertTrue($lead->last_activity_at->equalTo($at));

        // Mismo teléfono: LeadService::capture completa el lead abierto en vez de duplicarlo.
        $again = $adapter->create(['phone' => '5512345678', 'email' => 'ana@spa.com', 'notes' => 'Segunda vez'], $this->ctx($user));
        $this->assertSame($lead->id, $again->id);
        $this->assertSame('ana@spa.com', $again->contact_email);
        $this->assertSame(1, Lead::count());

        try {
            $adapter->create(['name' => 'Sin datos'], $this->ctx($user));
            $this->fail('Se esperaba 422');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }
    }

    public function test_lead_update_contact_normalizes_and_rejects_invalid(): void
    {
        $user = $this->staff();
        $adapter = $this->adapter('leads-inbox');
        $lead = $adapter->create(['name' => 'Ana', 'email' => 'ana@spa.com'], $this->ctx($user));

        $updated = $adapter->update($lead, ['website' => 'spa-ana.com', 'phone' => '55 8765 4321', 'notes' => 'Llamar el lunes'], $this->ctx($user));
        $this->assertSame('https://spa-ana.com', $updated->contact_website);
        $this->assertNotNull($updated->phone_normalized);
        $this->assertSame('Llamar el lunes', $updated->notes);
        $this->assertSame('ana@spa.com', $updated->contact_email); // lo que no llega se conserva

        $this->expectException(ValidationException::class);
        $adapter->update($lead, ['website' => 'no es sitio'], $this->ctx($user));
    }

    public function test_lead_actions_note_task_assign_and_stage(): void
    {
        $user = $this->staff();
        $agent = $this->staff([], 'Agente');
        [, , $s2] = $this->whatsappPipeline();
        [, $dealStage] = $this->dealsPipeline();
        $adapter = $this->adapter('leads-inbox');
        $lead = $adapter->create(['name' => 'Ana', 'email' => 'ana@spa.com'], $this->ctx($user));
        $at = Carbon::now()->subMinutes(30)->startOfSecond();

        $adapter->action('add_note', $lead, ['body' => 'Le interesa la bomba'], $this->ctx($user, ['occurredAt' => $at]));
        $note = LeadNote::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame($user->id, $note->user_id);
        $this->assertTrue($note->created_at->equalTo($at));

        $adapter->action('add_task', $lead, ['title' => 'Llamar', 'assigned_to' => $agent->id, 'priority' => 'alta'], $this->ctx($user));
        $task = Task::where('taskable_type', Lead::class)->where('taskable_id', $lead->id)->firstOrFail();
        $this->assertSame('open', $task->status);
        $this->assertSame($agent->id, $task->assigned_to);

        $assigned = $adapter->action('assign', $lead, ['assigned_to' => $agent->id], $this->ctx($user));
        $this->assertSame($agent->id, $assigned->assigned_to);
        $this->assertSame('contactado', $assigned->status);

        $staged = $adapter->action('change_stage', $lead, ['pipeline_stage_id' => $s2->id], $this->ctx($user));
        $this->assertSame($s2->id, $staged->pipeline_stage_id);

        foreach ([
            ['add_note', ['body' => ''], 'body'],
            ['add_task', ['title' => 'Sin responsable'], 'assigned_to'],
            ['change_stage', ['pipeline_stage_id' => $dealStage->id], 'pipeline_stage_id'],
        ] as [$action, $data, $key]) {
            try {
                $adapter->action($action, $lead, $data, $this->ctx($user));
                $this->fail("Se esperaba 422 en $action");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($key, $e->errors());
            }
        }
    }

    public function test_lead_online_conversions_check_extra_permissions(): void
    {
        $this->dealsPipeline();
        $seller = $this->staff([['leads-inbox', 'view'], ['leads-inbox', 'edit']]);
        $adapter = $this->adapter('leads-inbox');
        $lead = $adapter->create(['name' => 'Ana López', 'email' => 'ana@spa.com'], $this->ctx($seller));

        foreach (['convert_to_deal', 'add_as_customer'] as $action) {
            try {
                $adapter->action($action, $lead, [], $this->ctx($seller));
                $this->fail("Se esperaba 403 en $action");
            } catch (AccessDeniedHttpException) {
            }
        }

        $boss = $this->admin();
        $this->actingAs($boss);
        $withDeal = $adapter->action('convert_to_deal', $lead, [], $this->ctx($boss));
        $this->assertNotNull($withDeal->deal_id);
        $this->assertSame('calificado', $withDeal->status);
        $this->assertFalse($adapter->actionEnabled('convert_to_deal', $withDeal));

        $withCustomer = $adapter->action('add_as_customer', $withDeal, [], $this->ctx($boss));
        $this->assertSame('ana@spa.com', Customer::find($withCustomer->customer_id)->email);
    }

    // ── Carritos abandonados ────────────────────────────────────────────

    public function test_abandoned_cart_dismiss_is_idempotent_and_skips_non_pending(): void
    {
        $user = $this->staff();
        $product = $this->product();
        $uuid = (string) \Illuminate\Support\Str::uuid();
        AdVisit::create(['visitor_uuid' => $uuid, 'first_seen_at' => now(), 'last_seen_at' => now(), 'expires_at' => now()->addDays(90)]);
        $cart = Cart::create(['session_id' => 's1', 'visitor_uuid' => $uuid, 'last_activity_at' => now()->subDays(2)]);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_price_snapshot' => 100]);
        $adapter = $this->adapter('abandoned-carts');
        $at = Carbon::now()->subHour()->startOfSecond();

        $out = $adapter->action('dismiss', $cart, [], $this->ctx($user, ['occurredAt' => $at]));
        $this->assertTrue($out->dismissed_at->equalTo($at));
        $this->assertNull($out->last_activity_at);
        $this->assertSame(1, \App\Models\AdEvent::where('event_type', 'cart_abandoned')->count());

        // Reintento: ya no está pendiente → se ignora sin error ni otro evento.
        $adapter->action('dismiss', $out, [], $this->ctx($user));
        $this->assertSame(1, \App\Models\AdEvent::count());
        $this->assertTrue($out->fresh()->dismissed_at->equalTo($at));
    }

    // ── Calculadora de alberca ──────────────────────────────────────────

    public function test_pool_calculator_lead_links_quote(): void
    {
        $user = $this->staff();
        $quote = $this->adapter('quotes')->create($this->quoteData($this->customer(), [['product_name' => 'A', 'quantity' => 1, 'unit_price' => 100]]), $this->ctx($user));
        $pool = PoolCalculatorLead::create(['ref' => 'EQ-T1', 'payload' => ['datos' => []], 'status' => 'nuevo']);
        $adapter = $this->adapter('pool-calculator-leads');

        $out = $adapter->action('link_quote', $pool, ['quote_id' => $quote->id], $this->ctx($user));
        $this->assertSame('cotizado', $out->status);
        $this->assertSame($quote->id, $out->matched_quote_id);

        $this->expectException(ValidationException::class);
        $adapter->action('link_quote', $pool, ['quote_id' => 999999], $this->ctx($user));
    }

    // ── HTTP (motor + adaptadores) ──────────────────────────────────────

    private array $tokens = [];

    private function h(User $user, ?string $key = null): array
    {
        $this->app['auth']->forgetGuards();
        $this->tokens[$user->id] ??= $user->createToken('test-device', ['mobile'])->plainTextToken;

        return ['Authorization' => 'Bearer ' . $this->tokens[$user->id], 'Idempotency-Key' => $key ?? 'k-' . uniqid('', true)];
    }

    public function test_engine_validator_accepts_ventas_definitions(): void
    {
        $errors = app(\App\Services\Mobile\Forms\FormDefinitionValidator::class)->validate();
        foreach (array_keys(config('mobile_forms.ventas')) as $key) {
            $this->assertArrayNotHasKey($key, $errors, json_encode($errors[$key] ?? [], JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_http_quote_create_catalog_and_idempotent_replay(): void
    {
        $user = $this->staff([['quotes', 'view'], ['quotes', 'create'], ['quotes', 'edit']]);
        $customer = $this->customer();
        $this->product(['name' => 'Bomba USD', 'sku' => 'USD-2', 'price' => 50, 'currency' => 'USD', 'price_includes_tax' => false]);

        $this->getJson('/api/mobile/v1/modulos/quotes/catalogo/items.product_id?q=Bomba&currency=MXN&exchange_rate=20', $this->h($user))
            ->assertOk()->assertJsonPath('data.0.label', 'Bomba USD')->assertJsonPath('data.0.price', 1000);

        $body = ['data' => $this->quoteData($customer, [['product_name' => 'Flete', 'quantity' => 2, 'unit_price' => 100]]), 'client_id' => (string) \Illuminate\Support\Str::uuid()];
        $res = $this->postJson('/api/mobile/v1/modulos/quotes', $body, $this->h($user, 'quote-1'))->assertCreated();
        $id = $res->json('data.id');
        $this->assertMatchesRegularExpression('/^COT-/', (string) $res->json('data.title'));

        // Reintento de la Bandeja con la misma llave: misma respuesta, sin otra cotización.
        $this->postJson('/api/mobile/v1/modulos/quotes', $body, $this->h($user, 'quote-1'))
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $id);
        $this->assertSame(1, Quote::count());

        // Edición con versión vieja → 409 (las partidas se reemplazan completas).
        $quote = Quote::findOrFail($id);
        $old = $quote->updated_at->copy()->subMinute()->toIso8601String();
        $this->putJson("/api/mobile/v1/modulos/quotes/$id", ['data' => ['items' => [['product_name' => 'X', 'quantity' => 1, 'unit_price' => 1]]], 'base_version' => $old], $this->h($user))
            ->assertStatus(409);
        $this->assertSame('Flete', $quote->fresh()->items->first()->product_name);
    }

    public function test_http_deal_move_stage_and_permissions(): void
    {
        [$pipeline, , , $won] = $this->dealsPipeline();
        $viewer = $this->staff([['deals', 'view']], 'Consulta');
        $seller = $this->staff([['deals', 'view'], ['deals', 'create'], ['deals', 'edit']]);
        $deal = $this->adapter('deals')->create(['name' => 'Obra', 'pipeline_id' => $pipeline->id, 'register_customer' => false], $this->ctx($seller, ['occurredAt' => now()->subDay()]));

        $this->postJson("/api/mobile/v1/modulos/deals/{$deal->id}/acciones/move_stage", ['data' => ['to_stage_id' => $won->id]], $this->h($viewer))
            ->assertForbidden();

        $at = now()->subHours(5)->startOfSecond();
        $this->postJson("/api/mobile/v1/modulos/deals/{$deal->id}/acciones/move_stage", [
            'data' => ['to_stage_id' => $won->id], 'base_version' => $deal->fresh()->updated_at->toIso8601String(), 'occurred_at' => $at->toIso8601String(),
        ], $this->h($seller))->assertOk();

        $this->assertSame('won', $deal->fresh()->status);
        $this->assertTrue($deal->fresh()->closed_at->equalTo($at));
    }
}
