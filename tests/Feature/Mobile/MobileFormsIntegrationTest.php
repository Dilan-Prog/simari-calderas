<?php

namespace Tests\Feature\Mobile;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Goal;
use App\Models\Permission;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Products;
use App\Models\Receivable;
use App\Models\Role;
use App\Models\User;
use App\Services\FinanceService;
use App\Services\Mobile\Forms\FormRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Integración del motor de escrituras (docs/api-movil-escrituras.md): permiso por
 * operación, catálogos dependientes (esquema, catálogo y validación al escribir),
 * check_version, búsqueda sin filtros en acciones `full`, target_module, Metas con
 * permiso `crm-reports` y errores sin prefijo `data.`.
 */
class MobileFormsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/mobile/v1';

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

    private function h(User $user, ?string $key = null): array
    {
        $token = $user->createToken('test-device', ['mobile'])->plainTextToken;
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer ' . $token, 'Idempotency-Key' => $key ?? (string) Str::uuid()];
    }

    private function customer(string $company = 'ACME'): Customer
    {
        return Customer::create([
            'first_name' => 'Cli', 'last_name' => 'Ente', 'email' => uniqid() . '@example.com', 'phone' => '5511111111',
            'password_hash' => 'x', 'document_type' => 'RFC', 'status' => 'active', 'source' => 'admin', 'company' => $company,
        ]);
    }

    /** @return array{0: Pipeline, 1: PipelineStage, 2: PipelineStage} */
    private function pipeline(string $name): array
    {
        $p = Pipeline::create(['name' => $name, 'channel' => 'deals', 'is_default' => false, 'is_active' => true]);
        $a = PipelineStage::create(['pipeline_id' => $p->id, 'name' => "$name 1", 'slug' => Str::slug("$name 1"), 'order' => 0]);
        $b = PipelineStage::create(['pipeline_id' => $p->id, 'name' => "$name 2", 'slug' => Str::slug("$name 2"), 'order' => 1]);

        return [$p, $a, $b];
    }

    private static function field(array $fields, string $key): array
    {
        foreach ($fields as $f) {
            if ($f['key'] === $key) {
                return $f;
            }
        }
        self::fail("Falta el campo $key");
    }

    private static function action(array $schema, string $key): array
    {
        foreach ($schema['actions'] as $a) {
            if ($a['key'] === $key) {
                return $a;
            }
        }
        self::fail("Falta la acción $key");
    }

    // ── Esquema ─────────────────────────────────────────────────────────────

    public function test_esquema_expone_dependencias_destino_y_check_version(): void
    {
        $admin = $this->staff('Administrador');
        $deals = $this->getJson(self::BASE . '/modulos/deals/esquema', $this->h($admin))->assertOk()->json();

        $stage = self::field($deals['fields'], 'pipeline_stage_id');
        $this->assertSame(['pipeline_id'], $stage['depends_on']);
        $this->assertFalse($stage['filter_by_record']);
        $this->assertArrayNotHasKey('source', $stage);
        $this->assertSame('clients', self::field($deals['fields'], 'customer_id')['target_module']);
        $this->assertSame('pipeline', self::field($deals['fields'], 'pipeline_id')['target_module']);

        $move = self::action($deals, 'move_stage');
        $this->assertTrue($move['fields'][0]['filter_by_record']);
        $this->assertSame([], $move['fields'][0]['depends_on']);
        $this->assertArrayNotHasKey('scope', $move['fields'][0]);
        $this->assertTrue($move['check_version']); // validate sin check_version explícito

        $orders = $this->getJson(self::BASE . '/modulos/sales-orders/esquema', $this->h($admin))->json();
        $delivery = self::action($orders, 'register_delivery');
        $this->assertFalse($delivery['check_version']);
        $this->assertTrue($delivery['fields'][0]['filter_by_record']);
        $this->assertArrayNotHasKey('options_from_values', $delivery['fields'][0]);
        $receivable = self::action($orders, 'generate_receivable');
        $this->assertSame('validate', $receivable['offline']);
        $this->assertFalse($receivable['check_version']);

        $monitoring = $this->getJson(self::BASE . '/modulos/monitoring/esquema', $this->h($admin))->json();
        $entry = self::action($monitoring, 'record_entry');
        $this->assertFalse($entry['check_version']);
        $this->assertTrue(self::field($entry['fields'], 'item_id')['filter_by_record']);

        $payments = $this->getJson(self::BASE . '/modulos/payments/esquema', $this->h($admin))->json();
        $doc = self::field(self::field($payments['fields'], 'allocations')['fields'], 'document_id');
        $this->assertSame('relation', $doc['type']);
        $this->assertSame(['document_type', 'direction', 'customer_id', 'supplier_id'], $doc['depends_on']);
        $this->assertNull($doc['target_module']);
        $this->assertFalse($payments['create']['check_version']);

        $materials = $this->getJson(self::BASE . '/modulos/material-delivery-reports/esquema', $this->h($admin))->json();
        $line = self::field(self::field($materials['fields'], 'items')['fields'], 'sales_order_item_id');
        $this->assertSame(['sales_order_id'], $line['depends_on']);

        $from = self::field(self::action($this->getJson(self::BASE . '/modulos/pickups/esquema', $this->h($admin))->json(), 'status')['fields'], 'from_status');
        $this->assertTrue($from['hidden']);
        $this->assertSame('status', $from['default_from_record']);

        $products = $this->getJson(self::BASE . '/modulos/products/esquema', $this->h($admin))->json();
        $this->assertTrue(self::field($products['fields'], 'cost')['write_only']);
    }

    // ── Catálogo dependiente ────────────────────────────────────────────────

    public function test_catalogo_dependiente_de_otro_campo_y_del_registro(): void
    {
        [$p1, $a1, $b1] = $this->pipeline('Norte');
        [$p2, $a2] = $this->pipeline('Sur');
        $user = $this->staff('Ventas', [['deals', 'view'], ['deals', 'create'], ['deals', 'edit']]);
        $h = $this->h($user);

        // Sin el campo del que depende: vacío.
        $this->getJson(self::BASE . '/modulos/deals/catalogo/pipeline_stage_id', $h)->assertOk()->assertJsonCount(0, 'data');
        $res = $this->getJson(self::BASE . "/modulos/deals/catalogo/pipeline_stage_id?depends[pipeline_id]={$p1->id}", $h)->assertOk();
        $this->assertEqualsCanonicalizing([$a1->id, $b1->id], array_column($res->json('data'), 'value'));

        $deal = Deal::create(['name' => 'N1', 'pipeline_id' => $p1->id, 'pipeline_stage_id' => $a1->id, 'status' => 'open', 'currency' => 'MXN']);

        // Acotado por el registro: record_id obligatorio.
        $this->getJson(self::BASE . '/modulos/deals/catalogo/move_stage.to_stage_id', $h)->assertStatus(422)->assertJsonValidationErrors('record_id');
        $res = $this->getJson(self::BASE . "/modulos/deals/catalogo/move_stage.to_stage_id?record_id={$deal->id}", $h)->assertOk();
        $this->assertEqualsCanonicalizing([$a1->id, $b1->id], array_column($res->json('data'), 'value'));
        // ids[] resuelve etiquetas aunque no cumplan el filtro.
        $this->getJson(self::BASE . "/modulos/deals/catalogo/move_stage.to_stage_id?ids[]={$a2->id}", $h)->assertOk()->assertJsonPath('data.0.value', $a2->id);
        $this->getJson(self::BASE . '/modulos/deals/catalogo/move_stage.to_stage_id?record_id=999999', $h)->assertNotFound();

        // Al escribir, el servidor valida el filtro (422 con la ruta del campo, sin prefijo data.).
        $this->postJson(self::BASE . "/modulos/deals/{$deal->id}/acciones/move_stage", ['data' => ['to_stage_id' => $a2->id]], $this->h($user))
            ->assertStatus(422)->assertJsonValidationErrors('to_stage_id');
        $this->postJson(self::BASE . '/modulos/deals', ['data' => ['name' => 'N2', 'pipeline_id' => $p1->id, 'pipeline_stage_id' => $a2->id]], $this->h($user))
            ->assertStatus(422)->assertJsonValidationErrors('pipeline_stage_id');
        $this->postJson(self::BASE . "/modulos/deals/{$deal->id}/acciones/move_stage", ['data' => ['to_stage_id' => $b1->id]], $this->h($user))
            ->assertOk();
        $this->assertSame($b1->id, (int) $deal->fresh()->pipeline_stage_id);
    }

    public function test_documentos_abiertos_de_la_contraparte_al_aplicar_pagos(): void
    {
        $finance = app(FinanceService::class);
        $mine = $this->customer('Mía');
        $other = $this->customer('Otra');
        $doc = fn (Customer $c) => $finance->createReceivable([
            'customer_id' => $c->id, 'issue_date' => now()->toDateString(), 'credit_days' => 30,
            'currency' => 'MXN', 'subtotal' => 100, 'tax_total' => 16,
        ]);
        $r1 = $doc($mine);
        $r2 = $doc($other);
        $user = $this->staff('Tesoreria', [['payments', 'view'], ['payments', 'create']]);

        $url = self::BASE . '/modulos/payments/catalogo/allocations.document_id';
        $this->getJson("$url?depends[direction]=in&depends[customer_id]={$mine->id}&depends[document_type]=receivable", $this->h($user))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.value', $r1->id)->assertJsonPath('data.0.label', $r1->number);
        $this->getJson("$url?depends[direction]=in&depends[customer_id]={$mine->id}&depends[document_type]=payable", $this->h($user))
            ->assertOk()->assertJsonCount(0, 'data');

        // Documento de otra contraparte → 422 en la ruta del renglón.
        $this->postJson(self::BASE . '/modulos/payments', ['data' => [
            'direction' => 'in', 'customer_id' => $mine->id, 'amount' => 116, 'currency' => 'MXN', 'payment_date' => now()->toDateString(),
            'allocations' => [['document_type' => 'receivable', 'document_id' => $r2->id, 'amount' => 116]],
        ]], $this->h($user))->assertStatus(422)->assertJsonValidationErrors('allocations.0.document_id');

        $this->postJson(self::BASE . '/modulos/payments', ['data' => [
            'direction' => 'in', 'customer_id' => $mine->id, 'amount' => 116, 'currency' => 'MXN', 'payment_date' => now()->toDateString(),
            'allocations' => [['document_type' => 'receivable', 'document_id' => $r1->id, 'amount' => 116]],
        ]], $this->h($user))->assertCreated();
        $this->assertEquals(0, (float) Receivable::find($r1->id)->balance);
    }

    // ── Permisos, versión y búsqueda ────────────────────────────────────────

    public function test_permiso_por_operacion(): void
    {
        $registry = app(FormRegistry::class);
        $this->assertSame(['chemical-planning', 'edit'], $registry->permissionFor('chemical-planning', $registry->find('chemical-planning'), 'create'));
        $this->assertSame(['suppliers', 'create'], $registry->permissionFor('suppliers', $registry->find('suppliers'), 'create'));

        $category = Category::create(['name' => 'Químicos', 'slug' => 'quimicos-' . uniqid(), 'is_active' => true]);
        $product = Products::create(['category_id' => $category->id, 'name' => 'Inhibidor', 'slug' => 'inh-' . uniqid(), 'sku' => 'INH-' . uniqid(),
            'price' => 10, 'stock' => 0, 'is_active' => true, 'currency' => 'MXN']);
        $body = ['data' => ['customer_id' => $this->customer()->id, 'product_id' => $product->id, 'projected_quantity' => 5]];

        $onlyCreate = $this->staff('Planeador', [['chemical-planning', 'view'], ['chemical-planning', 'create']]);
        $this->postJson(self::BASE . '/modulos/chemical-planning', $body, $this->h($onlyCreate))->assertForbidden();

        $editor = $this->staff('Planeador 2', [['chemical-planning', 'view'], ['chemical-planning', 'edit']]);
        $this->postJson(self::BASE . '/modulos/chemical-planning', $body, $this->h($editor))->assertCreated();
    }

    public function test_accion_full_busca_sin_filtros_de_lectura(): void
    {
        $category = Category::create(['name' => 'Bombas', 'slug' => 'bombas-' . uniqid(), 'is_active' => true]);
        $product = Products::create(['category_id' => $category->id, 'name' => 'Bomba', 'slug' => 'b-' . uniqid(), 'sku' => 'B-' . uniqid(),
            'price' => 10, 'stock' => 0, 'is_active' => true, 'currency' => 'MXN']);
        $cart = Cart::create(['session_id' => 's1', 'last_activity_at' => now()->subDays(2)]);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_price_snapshot' => 100]);
        $user = $this->staff('Ventas', [['abandoned-carts', 'view'], ['abandoned-carts', 'edit']]);

        $this->postJson(self::BASE . "/modulos/abandoned-carts/{$cart->id}/acciones/dismiss", ['data' => []], $this->h($user))->assertOk();
        // Reenvío con otra clave (p. ej. desde otro teléfono): ya no está en la lista, pero no da 404.
        $this->postJson(self::BASE . "/modulos/abandoned-carts/{$cart->id}/acciones/dismiss", ['data' => []], $this->h($user))->assertOk();
        // La lectura sí lo oculta.
        $this->getJson(self::BASE . "/modulos/abandoned-carts/{$cart->id}", $this->h($user))->assertNotFound();
    }

    // ── Metas (permiso crm-reports) ─────────────────────────────────────────

    public function test_metas_usan_el_permiso_crm_reports(): void
    {
        $body = ['data' => ['name' => 'Ventas Q1', 'metric_type' => 'deals_won_count', 'target_value' => 10,
            'period_start' => '2027-01-01', 'period_end' => '2027-03-31']];

        $nobody = $this->staff('Otro', [['deals', 'view']]);
        $this->postJson(self::BASE . '/modulos/goals', $body, $this->h($nobody))->assertForbidden();

        $crm = $this->staff('CRM', [['crm-reports', 'view'], ['crm-reports', 'create']]);
        $this->postJson(self::BASE . '/modulos/goals', $body, $this->h($crm))->assertCreated()->assertJsonPath('data.title', 'Ventas Q1');
        $this->assertSame(1, Goal::count());

        $modules = array_column($this->getJson(self::BASE . '/modulos', $this->h($crm))->assertOk()->json('data'), 'key');
        $this->assertContains('goals', $modules);
        $this->assertContains('crm-reports', $modules);
        $this->getJson(self::BASE . '/modulos/goals', $this->h($crm))->assertOk()->assertJsonPath('data.0.title', 'Ventas Q1');
        $forms = array_column($this->getJson(self::BASE . '/formularios', $this->h($crm))->json('data'), 'key');
        $this->assertContains('goals', $forms);
    }
}
