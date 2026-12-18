<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Permission;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/**
 * Fase 6: «Restaurar este valor» desde el historial y «Deshacer» el último lote (15 minutos).
 */
class UndoTest extends TestCase
{
    use CreatesCatalogFixtures;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetCatalogState();
        $r = new \ReflectionProperty(Setting::class, 'cache');
        $r->setAccessible(true);
        $r->setValue(null, []);
        Setting::set(SapUi::SETTING_KEY, '1');
        $this->admin = $this->makeUser('Administrador');
    }

    private function makeUser(string $roleName, array $perms = []): User
    {
        $role = Role::create(['name_role' => $roleName, 'name_role_es' => $roleName]);
        foreach ($perms as [$module, $action]) {
            $perm = Permission::firstOrCreate(
                ['module' => $module, 'action' => $action],
                ['name' => "$action $module", 'code' => "$module.$action"]
            );
            $role->permissions()->attach($perm->id);
        }

        return User::create([
            'first_name' => $roleName, 'last_name' => 'Test', 'position' => $roleName,
            'phone' => '5555555555', 'email' => strtolower($roleName) . '-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAX' . str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT), 'role_id' => $role->id,
        ]);
    }

    private function bulk(array $changes)
    {
        return $this->actingAs($this->admin)->postJson(route('admin.products.bulk.save'), ['changes' => $changes])->assertOk();
    }

    private function priceLog(Products $p): SystemLog
    {
        return SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)->where('action', 'updated')
            ->orderByDesc('id')->get()->first(fn ($l) => array_key_exists('price', (array) $l->new_value));
    }

    public function test_historial_marca_restaurable_y_restaura_el_valor_anterior(): void
    {
        $p = $this->makeProduct(null, ['price' => 100]);
        $this->bulk([['id' => $p->id, 'field' => 'price', 'value' => 150]]);
        $log = $this->priceLog($p);

        $data = $this->actingAs($this->admin)->getJson(route('admin.products-v2.history.data', $p->id))->assertOk()->json();
        $entry = collect($data['entries'])->firstWhere('field', 'price');
        $this->assertTrue($entry['restorable']);
        $this->assertTrue($data['restore']['available']);

        $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.history.restore'), ['log_id' => $log->id, 'field' => 'price'])
            ->assertOk()->assertJsonPath('ok', true);

        $this->assertEquals(100, (float) $p->fresh()->price);
        $this->assertTrue(SystemLog::where('entity_id', $p->id)->where('source', 'restaurado')->exists());
    }

    public function test_restaurar_responde_409_si_el_campo_cambio_despues(): void
    {
        $p = $this->makeProduct(null, ['price' => 100]);
        $this->bulk([['id' => $p->id, 'field' => 'price', 'value' => 150]]);
        $log = $this->priceLog($p);
        $this->bulk([['id' => $p->id, 'field' => 'price', 'value' => 175]]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.history.restore'), ['log_id' => $log->id, 'field' => 'price'])
            ->assertStatus(409);
        $this->assertEquals(175, (float) $p->fresh()->price);
    }

    public function test_restaurar_campo_no_simple_es_422_y_requiere_permiso(): void
    {
        $p = $this->makeProduct(null, ['price' => 100]);
        $this->bulk([['id' => $p->id, 'field' => 'price', 'value' => 150]]);
        $log = $this->priceLog($p);

        $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.history.restore'), ['log_id' => $log->id, 'field' => 'slug'])
            ->assertStatus(422);

        $viewer = $this->makeUser('Ventas', [['products', 'view'], ['products-v2', 'view']]);
        $this->actingAs($viewer)
            ->postJson(route('admin.products-v2.history.restore'), ['log_id' => $log->id, 'field' => 'price'])
            ->assertForbidden();
    }

    public function test_deshacer_lote_regresa_valores_y_omite_lo_cambiado_despues(): void
    {
        $a = $this->makeProduct(null, ['price' => 100, 'is_featured' => false]);
        $b = $this->makeProduct(null, ['price' => 200]);
        $batch = $this->bulk([
            ['id' => $a->id, 'field' => 'price', 'value' => 110],
            ['id' => $a->id, 'field' => 'is_featured', 'value' => 1],
            ['id' => $b->id, 'field' => 'price', 'value' => 220],
        ])->json('batch_id');
        // Alguien cambia el precio de B después del lote.
        $this->bulk([['id' => $b->id, 'field' => 'price', 'value' => 999]]);

        $json = $this->actingAs($this->admin)
            ->postJson(route('admin.products-v2.bulk.undo'), ['batch_id' => $batch])
            ->assertOk()->json();

        $this->assertEquals(100, (float) $a->fresh()->price);
        $this->assertFalse((bool) $a->fresh()->is_featured);
        $this->assertEquals(999, (float) $b->fresh()->price);
        $this->assertSame([$a->id], $json['ids']);
        $this->assertNotEmpty(array_filter($json['skipped'], fn ($s) => $s['id'] === $b->id));

        // Solo una vez.
        $this->actingAs($this->admin)->postJson(route('admin.products-v2.bulk.undo'), ['batch_id' => $batch])->assertStatus(409);
    }

    public function test_deshacer_lote_vence_a_los_15_minutos_y_es_de_quien_lo_hizo(): void
    {
        $a = $this->makeProduct(null, ['price' => 100]);
        $batch = $this->bulk([['id' => $a->id, 'field' => 'price', 'value' => 110]])->json('batch_id');

        $editor = $this->makeUser('Editor', [['products', 'view'], ['products', 'edit'], ['products-v2', 'view']]);
        $this->actingAs($editor)->postJson(route('admin.products-v2.bulk.undo'), ['batch_id' => $batch])->assertForbidden();

        SystemLog::where('batch_id', $batch)->update(['performed_at' => now()->subMinutes(16)]);
        $this->actingAs($this->admin)->postJson(route('admin.products-v2.bulk.undo'), ['batch_id' => $batch])->assertStatus(410);
        $this->assertEquals(110, (float) $a->fresh()->price);
    }
}
