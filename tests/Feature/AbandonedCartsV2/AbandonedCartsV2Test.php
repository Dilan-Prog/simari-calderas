<?php

namespace Tests\Feature\AbandonedCartsV2;

use App\Models\AdEvent;
use App\Models\AdVisit;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Carritos abandonados en vista SAP: hoja, ficha y Descartar. */
class AbandonedCartsV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        (new ReflectionProperty(Setting::class, 'cache'))->setValue(null, []);
        config(['mail.default' => 'array']);
    }

    private function user(string $role = 'Administrador', array $can = []): User
    {
        $r = Role::firstOrCreate(['name_role' => $role], ['name_role_es' => $role]);
        foreach ($can as $action) { // rol con solo estas acciones del módulo
            $r->permissions()->syncWithoutDetaching([Permission::firstOrCreate(['code' => 'abandoned-carts.' . $action], ['name' => $action, 'module' => 'abandoned-carts', 'action' => $action])->id]);
        }

        return User::create(['first_name' => 'Laura', 'last_name' => 'Mendoza', 'position' => 'x', 'phone' => '5555555555', 'email' => 'a-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'R' . strtoupper(substr(uniqid(), -12)), 'role_id' => $r->id]);
    }

    /** $hours = horas sin actividad. */
    private function cart(float $hours, array $over = [], int $qty = 2, float $price = 100): Cart
    {
        $c = Cart::create($over + ['session_id' => 'sesion-' . uniqid(), 'last_activity_at' => now()->subMinutes((int) ($hours * 60))]);
        CartItem::create(['cart_id' => $c->id, 'product_id' => $this->makeProduct()->id, 'quantity' => $qty, 'unit_price_snapshot' => $price]);

        return $c;
    }

    private function rows(array $q = []): array
    {
        return $this->getJson(route('admin.abandoned-carts-v2.data', $q))->assertOk()->json('rows');
    }

    private function dismiss(array $ids)
    {
        return $this->postJson(route('admin.abandoned-carts-v2.dismiss'), ['ids' => $ids]);
    }

    public function test_hoja_lista_solo_los_abandonados_y_no_filtra_el_token(): void
    {
        $this->actingAs($this->user());
        $a = $this->cart(30, ['contact_name' => 'Zoé Ruiz', 'contact_email' => 'zoe@cliente.test', 'checkout_started_at' => now()->subHours(31)]);
        $b = $this->cart(3);
        $this->cart(1);
        $this->cart(50, ['dismissed_at' => now()]);
        Cart::create(['session_id' => 'vacio', 'last_activity_at' => now()->subDays(9)]);

        $page = $this->get(route('admin.abandoned-carts-v2.index'))->assertOk()->assertSee('Índice de carritos abandonados')
            ->assertSee('js/admin/sap/abandoned-carts.js', false)->assertSee('"initialVariant":"carritos"', false);
        $res = $this->getJson(route('admin.abandoned-carts-v2.data'))->assertOk();
        $this->assertSame([$b->id, $a->id], array_column($res->json('rows'), 'id'), 'El más reciente primero');
        $this->assertSame('Zoé Ruiz', $res->json('rows.1.name'));
        $this->assertSame('Invitado', $res->json('rows.0.name'));
        $this->assertSame('Sin datos de contacto', $res->json('rows.0.contact'));
        $this->assertEquals(200, $res->json('rows.1.value'));
        $this->assertSame(2, $res->json('rows.1.items'));

        $ficha = $this->get(route('admin.abandoned-carts-v2.show', $a->id))->assertOk();
        foreach ([$page->getContent(), $res->getContent(), $ficha->getContent()] as $html) {
            $this->assertStringNotContainsString($a->recovery_token, $html);
            $this->assertStringNotContainsString($a->session_id, $html);
        }
    }

    public function test_filtros_e_indicadores_coinciden_y_siguen_la_antiguedad(): void
    {
        $this->actingAs($this->user());
        $cu = Customer::create(['first_name' => 'Mario', 'last_name' => 'Treviño', 'email' => 'mario@hotel.test', 'phone' => '2291407781', 'status' => 'active', 'document_type' => 'rfc', 'source' => 'web', 'company' => '']);
        $h2 = $this->cart(3);
        $h24 = $this->cart(30, ['customer_id' => $cu->id], 1, 500);
        $d3 = $this->cart(80, ['checkout_started_at' => now()->subHours(81)], 1, 50.5);
        $d7 = $this->cart(200);
        $ids = fn (array $q) => array_column($this->rows($q), 'id');

        $this->assertSame([$h2->id, $h24->id, $d3->id, $d7->id], $ids([]));
        $this->assertSame([$h24->id, $d3->id, $d7->id], $ids(['age' => 'h24']));
        $this->assertSame([$d7->id], $ids(['age' => 'd7']));
        $this->assertSame([$h2->id], $ids(['age' => 'reciente']));
        $this->assertSame([$d3->id], $ids(['tipo' => 'checkout']));
        $this->assertSame([$h24->id, $d7->id], $ids(['tipo' => 'carrito', 'age' => 'h24']));
        $this->assertSame([$h24->id], $ids(['q' => 'trevino']));
        $this->assertSame([$h24->id], $ids(['q' => '2291407781']));
        $this->assertSame([$d3->id], $ids(['cf' => ['age' => 'd3']]));
        $this->assertSame([$h24->id], $ids(['cf' => ['value' => '>400']]));
        $this->assertSame($h24->id, $ids(['sort_col' => 'value', 'sort_dir' => 'desc'])[0]);

        $kpis = $this->getJson(route('admin.abandoned-carts-v2.data', ['tipo' => 'carrito', 'age' => 'h24']))->json('kpis');
        $this->assertSame(['carritos' => '2', 'checkouts' => '1', 'valor' => '$750.50'], array_column($kpis, 'value', 'key'));
        foreach (array_slice($kpis, 0, 2) as $k) {
            $this->assertCount((int) $k['value'], $ids($k['filter']), 'El indicador y su filtro dan lo mismo');
        }
        // La pantalla clásica cuenta igual.
        $classic = $this->get(route('admin.abandoned-carts.index', ['horas' => 24]))->assertOk();
        $this->assertSame([2, 1], [$classic->viewData('kpis')['carrito_count'], $classic->viewData('kpis')['checkout_count']]);
    }

    public function test_descartar_hace_lo_mismo_que_la_clasica_y_queda_en_auditoria(): void
    {
        $this->actingAs($u = $this->user());
        AdVisit::create(['visitor_uuid' => $uuid = '11111111-1111-4111-8111-111111111111', 'first_seen_at' => now(), 'last_seen_at' => now(), 'expires_at' => now()->addDays(90)]);
        $ad = $this->cart(30, ['visitor_uuid' => $uuid]);
        $plain = $this->cart(30);
        $live = $this->cart(1);
        $this->assertStringContainsString('Vino de un anuncio', implode(' ', $this->rows(['cf' => ['folio' => '#' . $ad->id]])[0]['notes']));

        $this->dismiss([$ad->id, $plain->id, $live->id])->assertOk()->assertJsonPath('done', [$ad->id, $plain->id])->assertJsonPath('skipped.0.id', $live->id);
        foreach ([$ad, $plain] as $c) {
            $c->refresh();
            $this->assertNotNull($c->dismissed_at);
            $this->assertNull($c->last_activity_at);
            $this->assertSame(1, $c->items()->count(), 'El cliente conserva sus artículos');
        }
        $this->assertNull($live->fresh()->dismissed_at, 'Un carrito en uso no se toca');
        $this->assertSame(1, AdEvent::where('event_type', 'cart_abandoned')->count());
        $log = SystemLog::where('entity_type', 'cart')->where('entity_id', $ad->id)->sole();
        $this->assertSame($u->id, $log->performed_by_user_id);
        $this->assertStringNotContainsString($ad->recovery_token, json_encode($log->toArray()));
        $this->assertSame([], $this->rows());

        $this->dismiss([$ad->id])->assertStatus(422);
        $this->dismiss([$live->id])->assertStatus(422);
        $this->dismiss([999999])->assertStatus(422);
        $this->dismiss([])->assertStatus(422)->assertJsonValidationErrors('ids');
        $this->assertSame(1, AdEvent::count(), 'Descartar dos veces no repite el evento');

        $this->get(route('admin.abandoned-carts-v2.show', $ad->id))->assertOk()->assertSee('Descartado')->assertSee('Laura Mendoza')->assertSee('Descartó el carrito');
    }

    public function test_ficha_muestra_datos_reales_y_escapa(): void
    {
        $this->actingAs($this->user());
        $c = $this->cart(30, ['contact_name' => '<script>alert(1)</script>', 'contact_phone' => '3322901145', 'checkout_started_at' => now()->subHours(31)], 3, 1000);
        $c->items->first()->product->delete();

        $this->get(route('admin.abandoned-carts-v2.show', $c->id))->assertOk()
            ->assertSee('Checkout abandonado')->assertSee('3322901145')->assertSee('$3,000.00')->assertSee('Inició el checkout')
            ->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('Recuperación')->assertDontSee('cupón');
        $empty = Cart::create(['session_id' => 'vacio', 'last_activity_at' => now()]);
        $this->get(route('admin.abandoned-carts-v2.show', $empty->id))->assertNotFound();
        $this->get(route('admin.abandoned-carts-v2.show', 999999))->assertNotFound();
    }

    public function test_permisos(): void
    {
        $c = $this->cart(30);
        $this->actingAs($this->user('Consulta', ['view']));
        $this->get(route('admin.abandoned-carts-v2.index'))->assertOk();
        $this->assertNotContains('Descartar', array_column($this->rows()[0]['menu'], 'label'));
        $this->get(route('admin.abandoned-carts-v2.show', $c->id))->assertOk()->assertDontSee('data-sap-action="cart-dismiss"', false);
        $this->dismiss([$c->id])->assertForbidden();
        $this->assertNull($c->fresh()->dismissed_at);

        $this->actingAs($this->user('Ajeno'));
        $this->getJson(route('admin.abandoned-carts-v2.data'))->assertForbidden();
        $this->getJson(route('admin.abandoned-carts-v2.show', $c->id))->assertForbidden();
    }

    public function test_menu_y_clasica_siguen_funcionando(): void
    {
        $this->actingAs($this->user());
        $c = $this->cart(30);
        $this->assertContains('admin.abandoned-carts-v2.index', \Illuminate\Support\Arr::flatten(config('admin_nav')));
        $this->get(route('admin.abandoned-carts.index'))->assertOk();
        $this->post(route('admin.abandoned-carts.dismiss', $c))->assertRedirect();
        $this->assertNotNull($c->fresh()->dismissed_at);
    }
}
