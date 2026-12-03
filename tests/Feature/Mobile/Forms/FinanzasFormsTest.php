<?php

namespace Tests\Feature\Mobile\Forms;

use App\Models\Customer;
use App\Models\Goal;
use App\Models\Payable;
use App\Models\Payment;
use App\Models\PaymentApplication;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\Quote;
use App\Models\Receivable;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Workflow;
use App\Services\FinanceService;
use App\Services\Mobile\Forms\Adapters\Finanzas\GoalAdapter;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\FormDefinitionValidator;
use App\Services\Mobile\Forms\ModuleFormAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Escrituras de la app móvil — Finanzas y administración
 * (config/mobile_forms/finanzas.php, docs/api-movil-modulos/finanzas.md).
 */
class FinanzasFormsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/mobile/v1';

    private FinanceService $finance;

    private User $admin;

    private string $uploads;

    protected function setUp(): void
    {
        parent::setUp();
        $this->finance = app(FinanceService::class);
        $this->admin = $this->staff('Administrador');
        // Los comprobantes van a una carpeta temporal, no a public/.
        $this->uploads = storage_path('framework/testing/finanzas-uploads');
        config(['uploads.base_path' => $this->uploads]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->uploads);
        parent::tearDown();
    }

    // ── Ayudas ─────────────────────────────────────────────────────────────

    private function staff(string $roleName, array $permissions = []): User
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
            'first_name' => 'Staff', 'last_name' => $roleName, 'position' => $roleName, 'phone' => '5555555555',
            'email' => 'staff-' . uniqid() . '@example.com', 'password' => 'secret-123',
            'status' => 'active', 'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    private function adapter(string $module): ModuleFormAdapter
    {
        $def = config("mobile_forms.finanzas.$module");
        $def['model'] ??= collect(config('mobile_modules'))->collapse()->get($module)['model'];

        return app($def['adapter'])->setDefinition($module, $def);
    }

    private function ctx(array $over = []): WriteContext
    {
        return WriteContext::for($this->admin, $over);
    }

    private function customer(string $company = 'ACME'): Customer
    {
        return Customer::create([
            'first_name' => 'Cli', 'last_name' => 'Ente', 'email' => uniqid() . '@example.com', 'phone' => '5511111111',
            'password_hash' => 'x', 'document_type' => 'RFC', 'document_numer' => 'X', 'birth_date' => '1990-01-01',
            'status' => 'active', 'source' => 'test', 'company' => $company,
        ]);
    }

    private function supplier(string $name = 'Proveedor SA'): Supplier
    {
        return Supplier::create(['company_name' => $name, 'status' => 'active', 'payment_terms' => 'Crédito 30 días']);
    }

    private function receivable(Customer $c, float $subtotal = 1000): Receivable
    {
        return $this->finance->createReceivable([
            'customer_id' => $c->id, 'issue_date' => now()->toDateString(), 'credit_days' => 30,
            'currency' => 'MXN', 'subtotal' => $subtotal, 'tax_total' => round($subtotal * 0.16, 2),
        ]);
    }

    private function salesOrder(Customer $c, string $status = 'pendiente'): SalesOrder
    {
        $quote = Quote::create([
            'quote_number' => 'COT-TEST-' . random_int(1000, 9999), 'guest_name' => 'Invitado', 'guest_email' => 'g@example.com',
            'guest_phone' => '555', 'created_by_user_id' => $this->admin->id, 'customer_id' => $c->id, 'status' => 'accepted',
            'currency' => 'MXN', 'exchange_rate' => 1, 'subtotal' => 1000, 'discount_total' => 0, 'tax_rate' => 16,
            'tax_total' => 160, 'total' => 1160,
        ]);

        return SalesOrder::create([
            'order_number' => SalesOrder::generateOrderNumber(), 'quote_id' => $quote->id, 'customer_id' => $c->id, 'status' => $status,
        ]);
    }

    private function purchaseOrder(Supplier $s, string $status = 'accepted'): PurchaseOrder
    {
        return PurchaseOrder::create([
            'po_number' => 'PO-' . date('Y') . '-' . random_int(1000, 9999), 'supplier_id' => $s->id,
            'created_by_user_id' => $this->admin->id, 'status' => $status, 'order_date' => now()->toDateString(),
            'currency' => 'MXN', 'subtotal' => 2000, 'tax_total' => 320, 'total' => 2320,
        ]);
    }

    private function incoming(Customer $c, float $amount, array $allocations = []): Payment
    {
        return $this->finance->registerPayment([
            'direction' => 'in', 'customer_id' => $c->id, 'payment_date' => now()->toDateString(),
            'amount' => $amount, 'currency' => 'MXN',
        ], null, $allocations);
    }

    private function headersFor(User $user, string $key): array
    {
        // Varios usuarios en la misma prueba: que el guard no reuse al anterior.
        $this->app['auth']->forgetGuards();

        return [
            'Authorization'   => 'Bearer ' . $user->createToken('test-device', ['mobile'])->plainTextToken,
            'Idempotency-Key' => $key,
        ];
    }

    // ── Definición ─────────────────────────────────────────────────────────

    public function test_definicion_de_finanzas_es_valida(): void
    {
        // Solo este grupo (los demás los revisan sus propias pruebas).
        config(['mobile_forms' => ['finanzas' => config('mobile_forms.finanzas')]]);
        $errors = array_intersect_key(
            app(FormDefinitionValidator::class)->validate(),
            array_flip(['receivables', 'payables', 'payments', 'automations'])
        );

        $this->assertSame([], $errors, json_encode($errors, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->assertTrue(config('mobile_forms.finanzas.automations.online_only'));
        $this->assertArrayNotHasKey('update', config('mobile_forms.finanzas.payments'));
        $this->assertArrayNotHasKey('audit', config('mobile_forms.finanzas'));
        $this->assertTrue($this->adapter('receivables')->alwaysCheckVersion);
    }

    // ── Cuentas por cobrar ─────────────────────────────────────────────────

    public function test_alta_manual_de_cxc_con_folio_y_fecha_del_telefono(): void
    {
        $c = $this->customer();
        $when = Carbon::now()->subDays(2);

        $r = $this->adapter('receivables')->create([
            'origin' => 'manual', 'customer_id' => $c->id, 'credit_days' => 15,
            'currency' => 'MXN', 'subtotal' => 1000, 'tax_total' => 160,
        ], $this->ctx(['occurredAt' => $when]));

        $this->assertMatchesRegularExpression('/^CXC-\d{4}-0001$/', $r->number);
        $this->assertSame($when->toDateString(), $r->issue_date->toDateString());
        $this->assertSame($when->copy()->addDays(15)->toDateString(), $r->due_date->toDateString());
        $this->assertEquals(1160, (float) $r->balance);
        $this->assertSame($this->admin->id, (int) $r->created_by_user_id);
        $this->assertNull($r->source_type);
    }

    public function test_alta_de_cxc_valida_con_las_reglas_del_panel(): void
    {
        try {
            $this->adapter('receivables')->create(['origin' => 'manual', 'currency' => 'EUR'], $this->ctx());
            $this->fail('Debió fallar la validación');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer_id', $e->errors());
            $this->assertArrayHasKey('subtotal', $e->errors());
            $this->assertArrayHasKey('currency', $e->errors());
        }

        $this->expectException(DomainException::class);
        $this->adapter('receivables')->create([
            'origin' => 'manual', 'customer_id' => $this->customer()->id, 'currency' => 'USD', 'subtotal' => 100,
        ], $this->ctx()); // USD sin tipo de cambio (FinanceService)
    }

    public function test_generar_cxc_desde_pedido_y_conflicto_si_ya_existe(): void
    {
        $c = $this->customer();
        $order = $this->salesOrder($c);
        $adapter = $this->adapter('receivables');

        $r = $adapter->create(['origin' => 'sales_order', 'sales_order_id' => $order->id, 'credit_days' => 45], $this->ctx());

        $this->assertSame('sales_order', $r->source_type);
        $this->assertSame($order->id, (int) $r->source_id);
        $this->assertEquals(1160, (float) $r->total);
        $this->assertSame(45, $r->credit_days);

        try {
            $adapter->create(['origin' => 'sales_order', 'sales_order_id' => $order->id], $this->ctx());
            $this->fail('Debió responder conflicto');
        } catch (ConflictException $e) {
            $this->assertStringContainsString($r->number, $e->getMessage());
            $this->assertSame($r->id, $e->serverValues['id']);
            $this->assertSame(1, Receivable::count());
        }

        $cancelled = $this->salesOrder($c, 'cancelado');
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('cancelado');
        $adapter->create(['origin' => 'sales_order', 'sales_order_id' => $cancelled->id], $this->ctx());
    }

    public function test_edicion_de_cxc_y_conflictos_por_pagos_aplicados(): void
    {
        $c = $this->customer();
        $r = $this->receivable($c);
        $adapter = $this->adapter('receivables');

        $values = $adapter->values($r);
        $this->assertSame('manual', $values['origin']);
        $this->assertSame('pendiente', $values['status']);

        $updated = $adapter->update($r, array_merge($values, ['subtotal' => 2000, 'tax_total' => 320, 'total' => null, 'notes' => 'Ajuste']), $this->ctx());
        $this->assertEquals(2320, (float) $updated->total);
        $this->assertSame('Ajuste', $updated->notes);

        // Se pagan 1,500 desde el panel; la app intenta bajar el total a 1,160.
        $this->incoming($c, 1500, [['id' => $r->id, 'amount' => 1500]]);
        try {
            $adapter->update($r->fresh(), array_merge($values, ['subtotal' => 1000, 'tax_total' => 160, 'total' => null]), $this->ctx());
            $this->fail('Debió responder conflicto');
        } catch (ConflictException $e) {
            $this->assertEquals(1500, $e->serverValues['paid_amount']);
            $this->assertEquals(820, $e->serverValues['balance']);
        }

        // Tampoco se cambia el cliente con pagos aplicados.
        $this->expectException(ConflictException::class);
        $adapter->update($r->fresh(), array_merge($values, ['customer_id' => $this->customer('Otro')->id]), $this->ctx());
    }

    public function test_cancelar_y_borrar_cxc(): void
    {
        $c = $this->customer();
        $adapter = $this->adapter('receivables');

        $libre = $this->receivable($c);
        $this->assertTrue($adapter->actionEnabled('cancel', $libre));
        $cancelada = $adapter->action('cancel', $libre, [], $this->ctx());
        $this->assertSame('cancelada', $cancelada->status);
        $this->assertEquals(0, (float) $cancelada->balance);
        // Repetirla no falla (la Bandeja puede reenviar).
        $this->assertSame('cancelada', $adapter->action('cancel', $cancelada, [], $this->ctx())->status);

        $pagada = $this->receivable($c);
        $this->incoming($c, 100, [['id' => $pagada->id, 'amount' => 100]]);
        $this->assertFalse($adapter->actionEnabled('cancel', $pagada->fresh()));
        try {
            $adapter->action('cancel', $pagada, [], $this->ctx());
            $this->fail('Debió responder conflicto');
        } catch (ConflictException $e) {
            $this->assertEquals(100, $e->serverValues['paid_amount']);
        }
        try {
            $adapter->delete($pagada, $this->ctx());
            $this->fail('No se borra con pagos aplicados');
        } catch (ConflictException) {
            $this->assertNotNull($pagada->fresh());
        }

        $adapter->delete($cancelada, $this->ctx());
        $this->assertNull(Receivable::find($cancelada->id));
    }

    // ── Cuentas por pagar ──────────────────────────────────────────────────

    public function test_cxp_manual_y_desde_orden_de_compra(): void
    {
        $s = $this->supplier();
        $adapter = $this->adapter('payables');

        $manual = $adapter->create([
            'origin' => 'manual', 'supplier_id' => $s->id, 'supplier_invoice' => 'F-123', 'issue_date' => now()->toDateString(),
            'currency' => 'MXN', 'subtotal' => 500, 'tax_total' => 80,
            'purchase_order_id' => $this->purchaseOrder($s)->id, // se ignora en el alta manual
        ], $this->ctx());
        $this->assertMatchesRegularExpression('/^CXP-\d{4}-0001$/', $manual->number);
        $this->assertSame('F-123', $manual->supplier_invoice);
        $this->assertNull($manual->purchase_order_id);

        $pending = $this->purchaseOrder($s, 'pending');
        try {
            $adapter->create(['origin' => 'purchase_order', 'purchase_order_id' => $pending->id], $this->ctx());
            $this->fail('Una OC pendiente no genera CxP');
        } catch (DomainException $e) {
            $this->assertStringContainsString('aceptada', $e->getMessage());
        }

        $po = $this->purchaseOrder($s);
        $cxp = $adapter->create(['origin' => 'purchase_order', 'purchase_order_id' => $po->id], $this->ctx());
        $this->assertSame($po->id, (int) $cxp->purchase_order_id);
        $this->assertSame(30, $cxp->credit_days); // de las condiciones del proveedor
        $this->assertEquals(2320, (float) $cxp->total);

        $this->expectException(ConflictException::class);
        $adapter->create(['origin' => 'purchase_order', 'purchase_order_id' => $po->id], $this->ctx());
    }

    // ── Pagos ──────────────────────────────────────────────────────────────

    public function test_registrar_pago_con_comprobante_y_aplicacion(): void
    {
        $c = $this->customer();
        $r = $this->receivable($c);
        $when = Carbon::now()->subDay();

        $p = $this->adapter('payments')->create([
            'direction' => 'in', 'customer_id' => $c->id, 'supplier_id' => $this->supplier()->id,
            'amount' => 1160, 'currency' => 'MXN', 'reference' => 'SPEI 123',
            'allocations' => [['document_type' => 'receivable', 'document_id' => $r->id, 'amount' => 1160]],
        ], $this->ctx([
            'occurredAt' => $when,
            'files'      => ['proof' => UploadedFile::fake()->create('comprobante.pdf', 100, 'application/pdf')],
        ]));

        $this->assertMatchesRegularExpression('/^PAG-\d{4}-0001$/', $p->number);
        $this->assertSame($when->toDateString(), $p->payment_date->toDateString());
        $this->assertNull($p->supplier_id);
        $this->assertSame('aplicado', $p->status);
        $this->assertSame('pagada', $r->fresh()->status);
        $this->assertNotNull($p->proof_path);
        $this->assertFileExists($this->uploads . '/' . $p->proof_path);

        $values = $this->adapter('payments')->values($p);
        $this->assertSame($r->id, $values['applications'][0]['document_id']);
        $this->assertSame($r->number, $values['applications'][0]['number']);
    }

    public function test_registrar_pago_valida_tipo_de_documento_y_comprobante(): void
    {
        $c = $this->customer();
        try {
            $this->adapter('payments')->create([
                'direction' => 'in', 'customer_id' => $c->id, 'amount' => 100, 'currency' => 'MXN',
                'allocations' => [['document_type' => 'payable', 'document_id' => 1, 'amount' => 100]],
            ], $this->ctx());
            $this->fail('Un cobro no se aplica a CxP');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('allocations.0.document_type', $e->errors());
        }

        $this->expectException(ValidationException::class);
        $this->adapter('payments')->create([
            'direction' => 'in', 'customer_id' => $c->id, 'amount' => 100, 'currency' => 'MXN',
        ], $this->ctx(['files' => ['proof' => UploadedFile::fake()->create('virus.exe', 10)]]));
    }

    public function test_registrar_pago_con_saldo_cambiado_responde_conflicto_y_no_registra_nada(): void
    {
        $c = $this->customer();
        $r = $this->receivable($c);
        // Mientras el teléfono estaba sin internet, el panel cobró 1,000.
        $this->incoming($c, 1000, [['id' => $r->id, 'amount' => 1000]]);
        $before = Payment::count();

        try {
            $this->adapter('payments')->create([
                'direction' => 'in', 'customer_id' => $c->id, 'amount' => 1160, 'currency' => 'MXN',
                'allocations' => [['document_type' => 'receivable', 'document_id' => $r->id, 'amount' => 1160]],
            ], $this->ctx(['files' => ['proof' => UploadedFile::fake()->image('foto.jpg')]]));
            $this->fail('Debió responder conflicto');
        } catch (ConflictException $e) {
            $this->assertStringContainsString('No se registró el pago', $e->getMessage());
            $this->assertStringContainsString($r->number, $e->getMessage());
            $this->assertEquals(160, $e->serverValues['documents'][0]['balance']);
            $this->assertEquals(1160, $e->serverValues['documents'][0]['requested']);
        }

        $this->assertSame($before, Payment::count());
        $this->assertDirectoryDoesNotExist($this->uploads . '/finance-proofs');
    }

    public function test_aplicar_pago_con_conflicto_por_saldo_y_luego_fifo(): void
    {
        $c = $this->customer();
        $r1 = $this->receivable($c);
        $r2 = $this->receivable($c, 500);
        $p = $this->incoming($c, 2000);
        $adapter = $this->adapter('payments');
        $this->assertTrue($adapter->actionEnabled('apply', $p));

        // Otro pago saldó r1 desde el panel.
        $this->incoming($c, 1160, [['id' => $r1->id, 'amount' => 1160]]);

        try {
            $adapter->action('apply', $p, ['allocations' => [
                ['document_type' => 'receivable', 'document_id' => $r1->id, 'amount' => 1160],
                ['document_type' => 'receivable', 'document_id' => $r2->id, 'amount' => 580],
            ]], $this->ctx());
            $this->fail('Debió responder conflicto');
        } catch (ConflictException $e) {
            $this->assertStringContainsString('ya está pagada', $e->getMessage());
            $this->assertSame('pendiente', $e->serverValues['status']);
            $this->assertEquals(2000, $e->serverValues['unapplied']);
            $docs = collect($e->serverValues['documents'])->keyBy('document_id');
            $this->assertSame('pagada', $docs[$r1->id]['status']);
            $this->assertEquals(580, $docs[$r2->id]['balance']);
        }
        // Nada se aplicó (ni siquiera la parte que sí cabía).
        $this->assertSame(0, PaymentApplication::where('payment_id', $p->id)->count());

        // Excede el disponible del pago.
        try {
            $adapter->action('apply', $p, ['allocations' => [
                ['document_type' => 'receivable', 'document_id' => $r2->id, 'amount' => 580],
                ['document_type' => 'receivable', 'document_id' => $this->receivable($c, 2000)->id, 'amount' => 2320],
            ]], $this->ctx());
            $this->fail('Debió responder conflicto');
        } catch (ConflictException $e) {
            $this->assertStringContainsString('disponibles', $e->getMessage());
        }

        $applied = $adapter->action('apply', $p, ['fifo' => true], $this->ctx());
        $this->assertSame('aplicado', $applied->status);
        $this->assertSame('pagada', $r2->fresh()->status);
        $this->assertEquals(2000, (float) $applied->applied_amount);
    }

    public function test_desaplicar_conciliar_y_cancelar_pago(): void
    {
        $c = $this->customer();
        $r = $this->receivable($c);
        $adapter = $this->adapter('payments');

        // Parcialmente aplicado: el panel lo dejaría conciliar (D-03); la app no.
        $p = $this->incoming($c, 2000, [['id' => $r->id, 'amount' => 1160]]);
        $this->assertFalse($adapter->actionEnabled('reconcile', $p));
        try {
            $adapter->action('reconcile', $p, [], $this->ctx());
            $this->fail('No se concilia un pago parcialmente aplicado');
        } catch (DomainException $e) {
            $this->assertStringContainsString('840.00', $e->getMessage());
        }

        // Desaplicar por documento.
        $p = $adapter->action('unapply', $p, ['document_id' => $r->id], $this->ctx());
        $this->assertSame('pendiente', $p->status);
        $this->assertEquals(1160, (float) $r->fresh()->balance);
        // Repetirlo: la aplicación ya no existe → conflicto.
        try {
            $adapter->action('unapply', $p, ['document_id' => $r->id], $this->ctx());
            $this->fail('Debió responder conflicto');
        } catch (ConflictException $e) {
            $this->assertSame([], $e->serverValues['applications']);
        }

        // Totalmente aplicado → se concilia; conciliado no se cancela.
        $full = $this->incoming($c, 1160, [['id' => $r->id, 'amount' => 1160]]);
        $this->assertTrue($adapter->actionEnabled('reconcile', $full));
        $full = $adapter->action('reconcile', $full, [], $this->ctx());
        $this->assertSame('conciliado', $full->status);
        $this->assertNotNull($full->reconciled_at);
        try {
            $adapter->action('cancel', $full, [], $this->ctx());
            $this->fail('Un pago conciliado no se cancela');
        } catch (DomainException) {
            $this->assertSame('conciliado', $full->fresh()->status);
        }

        $full = $adapter->action('unreconcile', $full, [], $this->ctx());
        $this->assertSame('aplicado', $full->status);
        try {
            $adapter->delete($full, $this->ctx());
            $this->fail('Un pago aplicado no se borra');
        } catch (DomainException) {
        }
        $full = $adapter->action('cancel', $full, [], $this->ctx());
        $this->assertSame('cancelado', $full->status);
        $this->assertEquals(1160, (float) $r->fresh()->balance);

        $adapter->delete($full, $this->ctx());
        $this->assertNull(Payment::find($full->id));
    }

    public function test_un_pago_no_se_edita(): void
    {
        $p = $this->incoming($this->customer(), 100);

        $this->expectException(DomainException::class);
        $this->adapter('payments')->update($p, ['amount' => 50], $this->ctx());
    }

    // ── Automatizaciones ───────────────────────────────────────────────────

    public function test_encender_y_apagar_automatizacion(): void
    {
        $wf = Workflow::create(['name' => 'Bienvenida', 'type' => 'deal', 'enrollment_trigger' => [], 'is_active' => false]);
        $adapter = $this->adapter('automations');

        $this->assertTrue($adapter->actionEnabled('activate', $wf));
        $this->assertFalse($adapter->actionEnabled('deactivate', $wf));
        $this->assertTrue($adapter->action('activate', $wf, [], $this->ctx())->is_active);
        // Explícito, no alterna: repetir deja el mismo estado.
        $this->assertTrue($adapter->action('activate', $wf->fresh(), [], $this->ctx())->is_active);
        $this->assertFalse($adapter->action('deactivate', $wf->fresh(), [], $this->ctx())->is_active);

        $template = Workflow::create(['name' => 'Plantilla', 'type' => 'deal', 'enrollment_trigger' => [], 'is_active' => false, 'is_template' => true]);
        $this->expectException(NotFoundHttpException::class);
        $adapter->action('activate', $template, [], $this->ctx());
    }

    // ── Metas (adaptador listo, módulo aún no declarado) ────────────────────

    public function test_metas_con_las_reglas_del_panel(): void
    {
        $adapter = app(GoalAdapter::class)->setDefinition('goals', GoalAdapter::definition());
        $data = ['name' => 'Ventas Q1', 'metric_type' => 'deals_won_amount', 'target_value' => 100000,
                 'period_start' => '2027-01-01', 'period_end' => '2027-03-31'];

        $goal = $adapter->create($data, $this->ctx());
        $this->assertSame('Ventas Q1', $goal->name);

        $goal = $adapter->update($goal, ['target_value' => 150000] + $data, $this->ctx());
        $this->assertEquals(150000, $adapter->values($goal)['target_value']);

        try {
            $adapter->create(['metric_type' => 'inventado', 'period_end' => '2026-01-01'] + $data, $this->ctx());
            $this->fail('Debió fallar la validación');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('metric_type', $e->errors());
            $this->assertArrayHasKey('period_end', $e->errors());
        }

        $adapter->delete($goal, $this->ctx());
        $this->assertSame(0, Goal::count());
    }

    // ── HTTP (motor + permisos) ────────────────────────────────────────────

    public function test_http_permisos_y_alta_de_cxc(): void
    {
        $c = $this->customer();
        $body = ['data' => ['origin' => 'manual', 'customer_id' => $c->id, 'currency' => 'MXN', 'subtotal' => 100, 'tax_total' => 16]];

        $soloVer = $this->staff('Consulta', [['receivables', 'view']]);
        $this->postJson(self::BASE . '/modulos/receivables', $body, $this->headersFor($soloVer, 'cxc-1'))->assertForbidden();

        $this->app['auth']->forgetGuards(); // otro usuario: que no se reuse el guard resuelto
        $cobranza = $this->staff('Cobranza', [['receivables', 'view'], ['receivables', 'create']]);
        $this->postJson(self::BASE . '/modulos/receivables', $body + ['occurred_at' => now()->toIso8601String()], $this->headersFor($cobranza, 'cxc-2'))
            ->assertCreated()
            ->assertJsonPath('data.title', 'CXC-' . date('Y') . '-0001');

        // Sin `receivables,edit` no se cancela.
        $this->app['auth']->forgetGuards();
        $id = Receivable::first()->id;
        $this->postJson(self::BASE . "/modulos/receivables/$id/acciones/cancel", ['data' => []], $this->headersFor($cobranza, 'cxc-3'))
            ->assertForbidden();
    }

    public function test_http_aplicar_pago_con_saldo_cambiado_responde_409(): void
    {
        $c = $this->customer();
        $r = $this->receivable($c);
        $p = $this->incoming($c, 1160);
        $version = $p->updated_at->toIso8601String();
        $this->incoming($c, 1000, [['id' => $r->id, 'amount' => 1000]]); // el panel cobró antes

        $user = $this->staff('Tesoreria', [['payments', 'view'], ['payments', 'edit']]);
        $this->postJson(self::BASE . "/modulos/payments/{$p->id}/acciones/apply", [
            'base_version' => $version,
            'data'         => ['allocations' => [['document_type' => 'receivable', 'document_id' => $r->id, 'amount' => 1160]]],
        ], $this->headersFor($user, 'pag-apply-1') + ['X-Queued' => '1'])
            ->assertStatus(409)
            ->assertJsonPath('conflict.server_values.status', 'pendiente')
            ->assertJsonPath('conflict.server_values.documents.0.balance', 160);

        $this->assertSame(0, PaymentApplication::where('payment_id', $p->id)->count());
    }

    public function test_http_automatizaciones_solo_encender_apagar(): void
    {
        $wf = Workflow::create(['name' => 'Seguimiento', 'type' => 'deal', 'enrollment_trigger' => [], 'is_active' => false]);
        $user = $this->staff('Marketing', [['automations', 'view'], ['automations', 'edit']]);

        $this->postJson(self::BASE . "/modulos/automations/{$wf->id}/acciones/activate", ['data' => []], $this->headersFor($user, 'wf-1'))
            ->assertOk();
        $this->assertTrue($wf->fresh()->is_active);

        $status = $this->postJson(self::BASE . '/modulos/automations', ['data' => ['name' => 'Nueva']], $this->headersFor($user, 'wf-2'))->status();
        $this->assertContains($status, [403, 404, 405]);
        $this->assertSame(1, Workflow::count());
    }
}
