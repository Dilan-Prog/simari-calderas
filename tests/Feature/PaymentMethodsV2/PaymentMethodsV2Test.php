<?php

namespace Tests\Feature\PaymentMethodsV2;

use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\DealsV2\DealsV2Helpers;
use Tests\TestCase;

/** Métodos de Pago v2: hoja, ficha por tipo, reglas de guardado, lote, eliminar y menú. */
class PaymentMethodsV2Test extends TestCase
{
    use DealsV2Helpers, RefreshDatabase;

    private const ALL = [['payment-methods', 'view'], ['payment-methods', 'create'], ['payment-methods', 'edit'], ['payment-methods', 'delete']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
        config(['services.mercadopago.api.access_token' => null, 'services.mercadopago.api.public_key' => null, 'services.mercadopago.checkout_pro.access_token' => null]);
        DB::table('payment_methods')->delete();
        $this->actingAs($this->userWith(self::ALL, 'Pagos'));
    }

    private function body(array $over = []): array
    {
        return array_replace_recursive([
            'type' => 'transferencia', 'name' => 'Transferencia BBVA', 'description' => 'Paga por SPEI', 'logo_url' => '', 'sort_order' => '1', 'is_active' => true,
            'bank_name' => 'BBVA', 'clabe' => '012 180 00123456441 7', 'account_number' => '', 'beneficiary_name' => 'Equiterm',
            'channels' => ['online'], 'min_amount' => '', 'max_amount' => '', 'allows_invoicing' => true,
            'details' => ['moneda' => 'MXN', 'swift_aba' => '', 'processor' => '', 'comision_percent' => '', 'comision_fija' => '', 'msi' => [], 'captura_manual' => false,
                'convenio' => '', 'vigencia' => '72h', 'instrucciones' => '', 'plazo_credito' => '30', 'linea_credito' => '', 'requiere_aprobacion' => false],
        ], $over);
    }

    private function make(array $a = []): PaymentMethod
    {
        return PaymentMethod::create($a + ['type' => 'otro', 'name' => 'Efectivo', 'is_active' => true, 'sort_order' => 1, 'channels' => ['online']]);
    }

    private function mp(array $a = []): PaymentMethod
    {
        return $this->make($a + ['type' => 'pasarela', 'name' => 'Mercado Pago', 'details' => ['processor' => 'mercadopago', 'comision_percent' => 3.49, 'comision_fija' => 4, 'msi' => [3, 6], 'llave_publica' => 'vieja']]);
    }

    public function test_permisos(): void
    {
        $m = $this->make();
        $this->actingAs($this->userWith([['payment-methods', 'view']], 'SoloVe'));
        $this->get(route('admin.payment-methods-v2.index'))->assertOk();
        $this->get(route('admin.payment-methods-v2.show', $m))->assertOk();
        $this->getJson(route('admin.payment-methods-v2.create'))->assertForbidden();
        $this->getJson(route('admin.payment-methods-v2.edit', $m))->assertForbidden();
        $this->putJson(route('admin.payment-methods-v2.update', $m), $this->body())->assertForbidden();
        $this->postJson(route('admin.payment-methods-v2.bulk'), ['action' => 'deactivate', 'ids' => [$m->id]])->assertForbidden();
        $this->deleteJson(route('admin.payment-methods-v2.destroy', $m), ['confirm' => 'Efectivo'])->assertForbidden();
        $this->actingAs($this->userWith([['deals', 'view']], 'Ajeno'));
        $this->getJson(route('admin.payment-methods-v2.data'))->assertForbidden();
    }

    public function test_crear_y_editar_transferencia(): void
    {
        $res = $this->postJson(route('admin.payment-methods-v2.store'), $this->body())->assertOk();
        $m = PaymentMethod::findOrFail($res->json('id'));
        $this->assertSame('012180001234564417', $m->clabe);
        $this->assertSame(['moneda' => 'MXN', 'swift_aba' => null], $m->details);
        $this->assertTrue((bool) $m->allows_invoicing);

        $this->putJson(route('admin.payment-methods-v2.update', $m), $this->body(['name' => 'Transferencia', 'min_amount' => '100', 'max_amount' => '5000']))->assertOk();
        $m->refresh();
        $this->assertSame('Transferencia', $m->name);
        $this->assertEquals(5000, $m->max_amount);

        $html = $this->get(route('admin.payment-methods-v2.show', $m))->assertOk()->assertSee('Cambió el nombre')->getContent();
        $this->assertStringNotContainsString('Llave pública', $html);
    }

    public function test_errores_con_su_campo(): void
    {
        $this->make(['name' => 'Repetido']);
        $url = route('admin.payment-methods-v2.store');
        $this->postJson($url, $this->body(['name' => ' ']))->assertJsonValidationErrors('name');
        $this->postJson($url, $this->body(['name' => 'REPETIDO']))->assertJsonValidationErrors('name');
        $this->postJson($url, $this->body(['clabe' => '0121800012345644']))->assertJsonValidationErrors(['clabe' => 'tiene 16']);
        $this->postJson($url, $this->body(['bank_name' => '', 'clabe' => '']))->assertJsonValidationErrors('clabe');
        $this->postJson($url, $this->body(['description' => str_repeat('a', 141)]))->assertJsonValidationErrors('description');
        $this->postJson($url, $this->body(['min_amount' => '5000', 'max_amount' => '2000']))->assertJsonValidationErrors('max_amount');
        $this->postJson($url, ['channels' => []] + $this->body())->assertJsonValidationErrors('channels.online');
        $this->postJson($url, $this->body(['type' => 'pasarela']))->assertJsonValidationErrors('details.processor');
        $this->postJson($url, $this->body(['type' => 'pasarela', 'details' => ['processor' => 'stripe', 'comision_percent' => '120']]))->assertJsonValidationErrors('details.comision_percent');
        $this->assertSame(1, PaymentMethod::count());
    }

    public function test_cambiar_de_tipo_limpia_lo_que_ya_no_aplica(): void
    {
        $id = $this->postJson(route('admin.payment-methods-v2.store'), $this->body())->json('id');
        $this->putJson(route('admin.payment-methods-v2.update', $id), $this->body(['type' => 'credito', 'details' => ['linea_credito' => '250000', 'requiere_aprobacion' => true]]))->assertOk();
        $m = PaymentMethod::find($id);
        $this->assertNull($m->clabe);
        $this->assertSame('30', $m->details['plazo_credito']);
        $this->assertArrayNotHasKey('moneda', $m->details);
    }

    public function test_pasarela_conserva_la_llave_de_la_pantalla_clasica(): void
    {
        $m = $this->mp();
        $b = $this->body(['type' => 'pasarela', 'name' => 'Mercado Pago', 'details' => ['processor' => 'mercadopago', 'comision_percent' => '3.5', 'msi' => [3, 12]]]);
        $this->putJson(route('admin.payment-methods-v2.update', $m), $b)->assertOk();
        $m->refresh();
        $this->assertSame('vieja', $m->details['llave_publica']);
        $this->assertSame([3, 12], $m->details['msi']);
        $this->get(route('admin.payment-methods-v2.edit', $m))->assertOk()->assertDontSee('vieja');

        $b['details']['processor'] = 'stripe';
        $this->putJson(route('admin.payment-methods-v2.update', $m), $b)->assertOk();
        $this->assertNull($m->refresh()->details['llave_publica']);
    }

    public function test_la_hoja_dice_lo_mismo_que_la_tienda(): void
    {
        $this->mp(['sort_order' => 3]);
        $this->make(['sort_order' => 1]);
        $this->make(['name' => 'Apagado', 'is_active' => false, 'sort_order' => 2]);
        $this->make(['name' => 'Stripe', 'type' => 'pasarela', 'details' => ['processor' => 'stripe'], 'sort_order' => 4]);

        $check = function (string $mp) {
            $rows = collect($this->getJson(route('admin.payment-methods-v2.data'))->assertOk()->json('rows'));
            $this->assertSame(['Efectivo', 'Apagado', 'Mercado Pago', 'Stripe'], $rows->pluck('name')->all());
            $this->assertSame(['si', 'no', $mp, 'sin-cobro'], $rows->pluck('shop')->all());
            $this->assertSame(PaymentMethod::availableInShop()->pluck('id')->all(), $rows->whereIn('shop', ['si', 'sin-cobro'])->pluck('id')->values()->all());
        };
        $check('claves');
        config(['services.mercadopago.checkout_pro.access_token' => 'TEST-x']);
        $check('si');

        PaymentMethod::where('name', 'Efectivo')->first()->forceFill(['channels' => ['mostrador']])->save();
        PaymentMethod::where('name', 'Stripe')->first()->forceFill(['max_amount' => 10000])->save();
        $rows = collect($this->getJson(route('admin.payment-methods-v2.data'))->json('rows'))->keyBy('name');
        $this->assertSame('no', $rows['Efectivo']['shop']);
        $this->assertStringContainsString('hasta $10,000.00', $rows['Stripe']['shop_why']);

        $names = fn (array $q) => array_column($this->getJson(route('admin.payment-methods-v2.data', $q))->json('rows'), 'name');
        $this->assertSame(['Mercado Pago', 'Stripe'], $names(['type' => 'pasarela']));
        $this->assertSame(['Apagado'], $names(['est' => 'off']));
        $this->assertSame(['Mercado Pago'], $names(['q' => '3.49']));
        $this->assertSame(['Stripe', 'Mercado Pago', 'Apagado', 'Efectivo'], $names(['sort_col' => 'sort_order', 'sort_dir' => 'desc']));
        $this->assertSame(['Stripe'], $names(['cf' => ['shop' => 'sin-cobro']]));
    }

    public function test_celdas_y_lote(): void
    {
        $m = $this->make();
        $res = $this->postJson(route('admin.payment-methods-v2.cells'), ['changes' => [
            ['id' => $m->id, 'field' => 'sort_order', 'value' => '7'], ['id' => $m->id, 'field' => 'sort_order', 'value' => '-1'], ['id' => $m->id, 'field' => 'name', 'value' => 'X'],
        ]])->assertOk();
        $this->assertSame([true, false, false], array_column($res->json('results'), 'ok'));
        $this->assertSame(7, (int) $m->refresh()->sort_order);
        $this->postJson(route('admin.payment-methods-v2.bulk'), ['action' => 'deactivate', 'ids' => [$m->id]])->assertOk();
        $this->assertFalse($m->refresh()->is_active);
        $this->assertSame('Efectivo', $m->name);
    }

    public function test_eliminar(): void
    {
        $used = $this->make();
        $free = $this->make(['name' => 'Libre', 'is_active' => false]);
        DB::table('store_orders')->insert(['order_number' => 'PW-1', 'payment_method_id' => $used->id, 'contact_name' => 'A', 'contact_email' => 'a@example.test', 'contact_phone' => '1',
            'shipping_address_line1' => 'x', 'shipping_city' => 'x', 'shipping_state' => 'x', 'shipping_postal_code' => '1', 'subtotal' => 1, 'tax_total' => 0, 'total' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->getJson(route('admin.payment-methods-v2.dependencies', $used))->assertJsonPath('can_delete', false)->assertJsonPath('blockers.0.label', '1 pedido de la tienda')->assertJsonPath('warnings.0.key', 'only');
        $this->deleteJson(route('admin.payment-methods-v2.destroy', $used), ['confirm' => 'Efectivo'])->assertStatus(422);
        $this->assertDatabaseHas('store_orders', ['order_number' => 'PW-1', 'payment_method_id' => $used->id]);
        $this->deleteJson(route('admin.payment-methods-v2.destroy', $free), ['confirm' => 'otro'])->assertStatus(422);
        $this->deleteJson(route('admin.payment-methods-v2.destroy', $free), ['confirm' => 'Libre'])->assertOk();
        $this->assertNull(PaymentMethod::find($free->id));
    }

    public function test_paginas_de_cada_tipo_y_copia(): void
    {
        foreach (['transferencia' => 'Cuenta bancaria', 'pasarela' => 'Faltan claves', 'referencia' => 'Convenio', 'credito' => 'Plazo de crédito', 'digital' => 'Procesador', 'otro' => 'no tiene más datos'] as $type => $text) {
            $m = $this->make(['type' => $type, 'name' => 'M ' . $type, 'details' => null, 'channels' => null]);
            $this->get(route('admin.payment-methods-v2.show', $m))->assertOk()->assertSee($text);
            $this->get(route('admin.payment-methods-v2.edit', $m))->assertOk();
        }
        $this->get(route('admin.payment-methods-v2.create', ['copiar' => $m->id]))->assertOk()->assertSee('M otro (copia)')->assertSee('nace inactiva');
        $this->get(route('admin.payment-methods.index'))->assertOk();
    }

    public function test_menu(): void
    {
        Setting::set('ui.sap_nav_only_v2', '1');
        $this->resetSettingCache();
        $admin = $this->userWith(self::ALL, 'PagosMenu');
        $node = null;
        foreach (app(AdminNav::class)->tree($admin) as $s) {
            foreach ($s['modules'] as $mod) {
                $node = $mod['key'] === 'ecommerce.payment-methods' ? $mod : $node;
            }
        }
        $this->assertNull($node['status']);
        $this->assertStringContainsString('metodos-pago-v2', $node['url']);
        $this->assertCount(4, $node['actions']);
    }

    public function test_recorrido_en_la_hoja_y_en_la_ficha(): void
    {
        $this->actingAs($this->makeAdmin());
        foreach (['admin.payment-methods-v2.index', 'admin.payment-methods-v2.create'] as $name) {
            $this->get(route($name))->assertOk()->assertSeeInOrder(['data-sap-tour', 'id="eqNotifBtn"', 'id="sapTourData"'], false);
        }
    }
}
