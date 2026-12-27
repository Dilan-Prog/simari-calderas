<?php

namespace Tests\Feature\ShippingRulesV2;

use App\Models\Brand;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Permission;
use App\Models\Products;
use App\Models\Role;
use App\Models\ShippingRule;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\Catalog\CatalogCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Reglas de Envío en vista SAP: hoja, ficha (crear, editar, copiar), lote, eliminar y cálculo de la tienda. */
class ShippingRulesV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private function admin(string $role = 'Administrador'): User
    {
        $role = Role::firstOrCreate(['name_role' => $role], ['name_role_es' => $role]);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'admin-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function brand(string $name, bool $active = true): Brand
    {
        return Brand::create(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'is_active' => $active]);
    }

    private function form(array $over = []): array
    {
        return $over + ['scope_type' => 'brand', 'brand_id' => '', 'category_id' => '', 'shipping_cost' => '350', 'free_shipping_threshold' => '8000', 'quote_separately' => '0', 'is_active' => '1'];
    }

    private function product(Brand $brand, array $extra = []): Products
    {
        $p = $this->makeProduct();
        $p->update(['brand_id' => $brand->id] + $extra);

        return $p->fresh();
    }

    private function shipping(Products $p, float $unit, int $qty = 1): float
    {
        $cart = Cart::create(['session_id' => uniqid(), 'status' => 'active']);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $p->id, 'quantity' => $qty, 'unit_price_snapshot' => $unit]);

        return (float) $cart->fresh()->shippingTotal();
    }

    private function rows(array $query = []): array
    {
        return $this->getJson(route('admin.shipping-rules-v2.data', $query))->assertOk()->json('rows');
    }

    public function test_hoja_lista_y_filtra(): void
    {
        $this->actingAs($this->admin());
        $pentair = $this->brand('Pentair');
        $this->product($pentair);
        $cat = $this->makeCategory(['name' => 'Químicos']);
        ShippingRule::create(['brand_id' => $pentair->id, 'shipping_cost' => 350, 'free_shipping_threshold' => 8000, 'is_active' => true]);
        ShippingRule::create(['category_id' => $cat->id, 'shipping_cost' => 90, 'quote_separately' => true, 'is_active' => false]);

        $this->get(route('admin.shipping-rules-v2.index'))->assertOk()->assertSee('Índice de reglas de envío');
        $rows = $this->rows();
        $this->assertSame(['Pentair', 'Químicos'], array_column($rows, 'target'));
        $this->assertSame(['$350.00', 'Se cotiza aparte'], array_column($rows, 'cost_label'));
        $this->assertSame(['$8,000.00', 'Sin umbral'], array_column($rows, 'free_label'));
        $this->assertSame([1, 0], array_column($rows, 'prods'));

        $only = fn (array $q) => array_column($this->rows($q), 'target');
        $this->assertSame(['Químicos'], $only(['q' => 'quimicos']));
        $this->assertSame(['Pentair'], $only(['scope' => 'brand']));
        $this->assertSame(['Químicos'], $only(['quote' => 'si']));
        $this->assertSame(['Químicos'], $only(['est' => 'off']));
        $this->assertSame(['Pentair'], $only(['cf' => ['cost' => '<500']]), 'Una regla cotizada no tiene monto');
        $this->assertSame(['Químicos', 'Pentair'], $only(['sort_col' => 'target', 'sort_dir' => 'desc']));
    }

    public function test_ficha_ver_editar_y_copiar(): void
    {
        $this->actingAs($this->admin());
        $b = $this->brand('Pentair');
        $this->brand('Hach');
        $p = $this->product($b);
        $r = ShippingRule::create(['brand_id' => $b->id, 'shipping_cost' => 350, 'free_shipping_threshold' => 8000, 'is_active' => true]);

        $this->get(route('admin.shipping-rules-v2.show', $r->id))->assertOk()->assertSee('Marca Pentair')->assertSee('$8,000.00')
            ->assertSee('Creó la regla')->assertSee('/producto/' . $p->slug, false);
        $this->get(route('admin.shipping-rules-v2.edit', $r->id))->assertOk()->assertSee('Selecciona una marca...')->assertSee('value="350.00"', false);
        // La copia trae los costos, sin marca y apagada; la marca con regla sale señalada.
        $this->get(route('admin.shipping-rules-v2.create', ['copy' => $r->id]))->assertOk()->assertSee('value="350.00"', false)
            ->assertSee('Pentair · ya tiene regla')->assertSee('Creando')->assertSee('Inactiva');
        $padre = $this->makeCategory(['name' => 'Albercas']);
        $this->makeCategory(['name' => 'Bombas', 'parent_id' => $padre->id]);
        $this->get(route('admin.shipping-rules-v2.create'))->assertOk()->assertSee('Albercas › Bombas');
        $this->get(route('admin.shipping-rules.index'))->assertOk();
    }

    public function test_crear_y_editar(): void
    {
        $this->actingAs($this->admin());
        $b = $this->brand('Pentair');
        $cat = $this->makeCategory(['name' => 'Albercas']);

        $id = $this->postJson(route('admin.shipping-rules-v2.store'), $this->form(['brand_id' => $b->id, 'category_id' => $cat->id, 'free_shipping_threshold' => '$8,000.50']))->assertOk()->json('id');
        $r = ShippingRule::findOrFail($id);
        $this->assertSame([$b->id, null, '350.00', '8000.50', false, true], [$r->brand_id, $r->category_id, $r->shipping_cost, $r->free_shipping_threshold, $r->quote_separately, $r->is_active]);

        $logs = SystemLog::where('entity_type', 'shipping_rule')->where('entity_id', $id)->count();
        $this->putJson(route('admin.shipping-rules-v2.update', $id), $this->form(['scope_type' => 'category', 'brand_id' => $b->id, 'category_id' => $cat->id,
            'shipping_cost' => '', 'free_shipping_threshold' => '', 'quote_separately' => '1', 'is_active' => '0']))->assertOk();
        $r->refresh();
        $this->assertSame([null, $cat->id, null, null, true, false], [$r->brand_id, $r->category_id, $r->shipping_cost, $r->free_shipping_threshold, $r->quote_separately, $r->is_active]);
        $this->assertSame($logs + 1, SystemLog::where('entity_type', 'shipping_rule')->where('entity_id', $id)->count());
        // Guardar otra vez la misma categoría no choca consigo misma.
        $this->putJson(route('admin.shipping-rules-v2.update', $id), $this->form(['scope_type' => 'category', 'category_id' => $cat->id]))->assertOk();
    }

    public function test_validaciones(): void
    {
        $this->actingAs($this->admin());
        $b = $this->brand('Rinnai');
        $free = $this->brand('Hach');
        $cat = $this->makeCategory();
        ShippingRule::create(['brand_id' => $b->id, 'is_active' => false]);
        ShippingRule::create(['category_id' => $cat->id, 'is_active' => true]);
        $post = fn (array $o) => $this->postJson(route('admin.shipping-rules-v2.store'), $this->form($o + ['brand_id' => $free->id]))->assertStatus(422);

        $post(['scope_type' => 'zona'])->assertJsonValidationErrors('scope_type');
        $post(['brand_id' => ''])->assertJsonValidationErrors(['brand_id' => 'Selecciona una marca.']);
        $post(['brand_id' => 999999])->assertJsonValidationErrors('brand_id');
        $post(['brand_id' => $b->id])->assertJsonValidationErrors(['brand_id' => 'Esta marca ya tiene una regla de envío configurada.']);
        $post(['scope_type' => 'category'])->assertJsonValidationErrors(['category_id' => 'Selecciona una categoría.']);
        $post(['scope_type' => 'category', 'category_id' => $cat->id])->assertJsonValidationErrors(['category_id' => 'Esta categoría ya tiene']);
        foreach (['-150', 'abc', '1,5', '1e3', '999999999'] as $bad) {
            $post(['shipping_cost' => $bad])->assertJsonValidationErrors('shipping_cost');
            $post(['free_shipping_threshold' => $bad])->assertJsonValidationErrors('free_shipping_threshold');
        }
        $this->assertSame(2, ShippingRule::count());
    }

    public function test_la_tienda_calcula_igual_y_se_entera_de_cada_cambio(): void
    {
        $this->actingAs($this->admin());
        $b = $this->brand('Pentair');
        $p = $this->product($b);
        $own = $this->product($b, ['shipping_cost' => 690]);
        $catRule = ShippingRule::create(['category_id' => $p->category_id, 'shipping_cost' => 100, 'is_active' => true]);
        $this->assertSame(100.0, $p->shippingInfo()['cost']);

        $id = $this->postJson(route('admin.shipping-rules-v2.store'), $this->form(['brand_id' => $b->id]))->assertOk()->json('id');
        $this->assertSame(['brand', 350.0, 8000.0], [$p->shippingInfo()['source'], $p->shippingInfo()['cost'], $p->shippingInfo()['threshold']]);
        $this->assertSame(350.0, $this->shipping($p, 1000));
        $this->assertSame(0.0, $this->shipping($p, 1000, 8), 'Llega al umbral');
        $this->assertSame(690.0, $this->shipping($own, 1000), 'El costo propio del producto manda');

        $version = CatalogCache::version();
        $this->postJson(route('admin.shipping-rules-v2.bulk'), ['action' => 'deactivate', 'ids' => [$id]])->assertOk();
        $this->assertNotSame($version, CatalogCache::version(), 'Se invalida la caché del catálogo');
        $this->assertSame(100.0, $p->shippingInfo()['cost'], 'Vuelve a la regla de su categoría');
        $this->postJson(route('admin.shipping-rules-v2.bulk'), ['action' => 'activate', 'ids' => [$id]])->assertOk();
        $this->assertSame(350.0, $p->shippingInfo()['cost']);

        $this->deleteJson(route('admin.shipping-rules-v2.destroy'), ['ids' => [$id, $catRule->id]])->assertOk()->assertJsonCount(2, 'deleted');
        $this->assertNull($p->shippingInfo()['source']);
        $this->assertSame(0.0, $this->shipping($p, 1000));
    }

    public function test_lote_solo_cambia_las_que_hacen_falta(): void
    {
        $this->actingAs($this->admin());
        $a = ShippingRule::create(['brand_id' => $this->brand('Uno')->id, 'is_active' => true]);
        $b = ShippingRule::create(['brand_id' => $this->brand('Dos')->id, 'is_active' => false]);
        $this->postJson(route('admin.shipping-rules-v2.bulk'), ['action' => 'activate', 'ids' => [$a->id, $b->id]])->assertOk()
            ->assertJson(['done' => 1, 'message' => '1 regla activada. Las demás ya estaban así.']);
        $this->assertTrue($b->fresh()->is_active);
        $this->postJson(route('admin.shipping-rules-v2.bulk'), ['action' => 'borrar', 'ids' => [$a->id]])->assertStatus(422);
    }

    public function test_eliminar_avisa_cuantos_productos_dejan_la_regla(): void
    {
        $this->actingAs($this->admin());
        $b = $this->brand('Pentair');
        $p = $this->product($b);
        $this->product($b, ['shipping_cost' => 690]);
        $r = ShippingRule::create(['brand_id' => $b->id, 'shipping_cost' => 350, 'is_active' => true]);
        $c = ShippingRule::create(['category_id' => $p->category_id, 'shipping_cost' => 100, 'is_active' => true]);
        $deps = fn (int $id) => $this->postJson(route('admin.shipping-rules-v2.dependencies'), ['ids' => [$id]])->assertOk();

        $this->assertStringStartsWith('1 producto deja', $deps($r->id)->json('items.0.warnings.0'), 'El que tiene costo propio no cuenta');
        $this->assertSame([], $deps($r->id)->json('items.0.blockers'));
        $this->assertSame('Desactivar en su lugar', $deps($r->id)->json('alternative.label'));
        $this->assertSame('Hoy ningún producto toma esta regla', $deps($c->id)->json('items.0.warnings.0'), 'La regla de la marca le gana');

        $r->update(['is_active' => false]);
        $this->assertNull($deps($r->id)->json('alternative'));
        $this->deleteJson(route('admin.shipping-rules-v2.destroy'), ['ids' => [$r->id]])->assertOk();
        $this->assertNull($r->fresh());
        $this->assertTrue(SystemLog::where('entity_type', 'shipping_rule')->where('entity_id', $r->id)->where('action', 'deleted')->exists());
    }

    public function test_permisos(): void
    {
        $r = ShippingRule::create(['brand_id' => $this->brand('Pentair')->id, 'is_active' => true]);
        $u = $this->admin('Vendedor');
        $this->actingAs($u)->getJson(route('admin.shipping-rules-v2.data'))->assertForbidden();

        $perm = Permission::firstOrCreate(['module' => 'shipping-rules', 'action' => 'view'], ['name' => 'shipping-rules.view']);
        $u->role->permissions()->syncWithoutDetaching([$perm->id]);
        cache()->flush();
        $this->actingAs($u->fresh());
        $this->assertSame(['view'], array_column($this->rows()[0]['menu'], 'id'));
        $this->get(route('admin.shipping-rules-v2.show', $r->id))->assertOk();
        $this->getJson(route('admin.shipping-rules-v2.create'))->assertForbidden();
        $this->postJson(route('admin.shipping-rules-v2.store'), $this->form())->assertForbidden();
        $this->getJson(route('admin.shipping-rules-v2.edit', $r->id))->assertForbidden();
        $this->putJson(route('admin.shipping-rules-v2.update', $r->id), $this->form())->assertForbidden();
        $this->postJson(route('admin.shipping-rules-v2.bulk'), ['action' => 'deactivate', 'ids' => [$r->id]])->assertForbidden();
        $this->deleteJson(route('admin.shipping-rules-v2.destroy'), ['ids' => [$r->id]])->assertForbidden();
        $this->assertNull($this->postJson(route('admin.shipping-rules-v2.dependencies'), ['ids' => [$r->id]])->json('alternative'));
        $this->assertTrue($r->fresh()->is_active);
    }
}
