<?php

namespace Tests\Feature\StoreOrdersV2;

use App\Models\Delivery;
use App\Models\MercadoPagoPayment;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\StoreOrder;
use App\Models\StoreOrderEmail;
use App\Models\StoreOrderItem;
use App\Models\StoreOrderStatusLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Órdenes y Correos de pedidos (26 dic 2026) en vista SAP. El correo siempre va al transporte «array». */
class StoreOrdersV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freshSettings();
        config(['mail.default' => 'array', 'mail.from.address' => 'administracion@equiterm.test', 'mail.from.name' => 'Equiterm', 'order_emails.staff.enabled' => false]);
    }

    private function freshSettings(): void
    {
        (new ReflectionProperty(Setting::class, 'cache'))->setValue(null, []); // memoria estática entre peticiones
    }

    private function sent(): array
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
    }

    private function user(string $role = 'Administrador'): User
    {
        $r = Role::firstOrCreate(['name_role' => $role], ['name_role_es' => $role]);

        return User::create(['first_name' => 'Laura', 'last_name' => 'Mendoza', 'position' => 'x', 'phone' => '5555555555', 'email' => 'a-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'XAXX010101000', 'role_id' => $r->id]);
    }

    private function order(array $over = []): StoreOrder
    {
        static $n = 0;
        $n++;
        $pm = PaymentMethod::firstOrCreate(['name' => 'Transferencia bancaria'], ['type' => 'transferencia', 'is_active' => true, 'sort_order' => 1]);
        $o = StoreOrder::withoutEvents(fn () => StoreOrder::unguarded(fn () => StoreOrder::create($over + [
            'order_number' => 'PW-2026-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'contact_name' => 'Carlos Herrera', 'contact_email' => 'carlos@cliente.com', 'contact_phone' => '5551112222',
            'shipping_address_line1' => 'Calle 5 #10', 'shipping_address_line2' => 'Centro', 'shipping_city' => 'Aguascalientes', 'shipping_state' => 'Aguascalientes', 'shipping_postal_code' => '20000',
            'payment_method_id' => $pm->id, 'subtotal' => 1000, 'shipping_total' => 0, 'tax_total' => 160, 'total' => 1160, 'currency' => 'MXN', 'status' => 'pendiente_pago',
        ])));
        StoreOrderItem::create(['store_order_id' => $o->id, 'product_id' => $this->makeProduct()->id, 'product_name' => 'Caldera 10HP', 'product_sku' => 'CAL-1', 'quantity' => 2, 'unit_price' => 500, 'line_total' => 1000]);

        return $o;
    }

    private function form(StoreOrder $o, array $over = []): array
    {
        return $over + ['status_from' => $o->status, 'status' => $o->status, 'motivo' => '', 'note' => '', 'requires_invoice' => '0', 'fecha_envio' => '2026-12-26', 'bultos' => '1']
            + $o->only(['contact_name', 'contact_email', 'contact_phone', 'shipping_address_line1', 'shipping_address_line2', 'shipping_city', 'shipping_state', 'shipping_postal_code']);
    }

    public function test_hoja_filtra_por_estatus_fecha_y_tipo_y_exporta(): void
    {
        $this->actingAs($this->user());
        $this->order(['contact_name' => '=1+1', 'status' => 'pagado', 'created_at' => '2026-12-01 10:00:00']);
        $this->order(['contact_name' => 'Zoé Ruiz', 'status' => 'cancelado', 'created_at' => '2026-12-20 23:30:00']);

        $this->get(route('admin.store-orders-v2.index'))->assertOk()->assertSee('Índice de órdenes')->assertSee('js/admin/sap/store-orders.js', false);
        $names = fn (array $q) => array_column($this->getJson(route('admin.store-orders-v2.data', $q))->assertOk()->json('rows'), 'client');
        $this->assertSame(['Zoé Ruiz', '=1+1'], $names([]), 'La más nueva primero');
        $this->assertSame(['Zoé Ruiz'], $names(['q' => 'zoe']));
        $this->assertSame(['=1+1'], $names(['est' => 'pagadas']));
        $this->assertSame(['Zoé Ruiz'], $names(['from' => '2026-12-20', 'to' => '2026-12-20']));
        $this->assertSame([], $names(['acct' => 'cuenta']));

        $kpis = array_column($this->getJson(route('admin.store-orders-v2.data'))->json('kpis'), 'value', 'key');
        $this->assertSame(['total' => '2', 'pendientes' => '0', 'pagadas' => '1', 'canceladas' => '1'], $kpis);

        $csv = $this->get(route('admin.store-orders-v2.export', ['scope' => 'filtrados', 'est' => 'pagadas']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Folio,Cliente,Email,Tipo,Total,"Método de pago",Estatus,Fecha', $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringNotContainsString('Zoé', $csv);
    }

    public function test_cambiar_estatus_respeta_motivo_nota_y_transiciones(): void
    {
        $this->actingAs($u = $this->user());
        $o = $this->order(['status' => 'pagado']);
        $post = fn (array $d) => $this->postJson(route('admin.store-orders-v2.status'), $d + ['ids' => [$o->id]]);

        $post(['status' => 'cancelado'])->assertStatus(422)->assertJsonValidationErrors('motivo');
        $post(['status' => 'reembolsado'])->assertStatus(422)->assertJsonValidationErrors('status');
        $post(['status' => 'pendiente_pago'])->assertStatus(422)->assertJsonValidationErrors('note');
        $post(['status' => 'enviado', 'from' => 'pendiente_pago'])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame('pagado', $o->fresh()->status);
        $this->assertCount(0, $this->sent());

        $post(['status' => 'cancelado', 'motivo' => 'stock', 'note' => 'Sin piezas', 'from' => 'pagado'])->assertOk()->assertJsonPath('message', 'Estatus actualizado a «Cancelado».');
        $log = StoreOrderStatusLog::sole();
        $this->assertSame(['pagado', 'cancelado', 'stock', $u->id], [$log->from_status, $log->to_status, $log->motivo, $log->changed_by_user_id]);
        $this->assertCount(1, $this->sent(), 'Un solo aviso de cancelación al cliente');
    }

    public function test_lote_cambia_las_que_se_puede_y_dice_cuales_no(): void
    {
        $this->actingAs($this->user());
        $a = $this->order(['status' => 'pagado']);
        $b = $this->order(['status' => 'reembolsado']);
        $r = $this->postJson(route('admin.store-orders-v2.status'), ['ids' => [$a->id, $b->id], 'status' => 'en_preparacion'])->assertOk();
        $this->assertSame([$a->id], $r->json('done'));
        $this->assertStringContainsString($b->order_number, $r->json('message'));
        $this->assertSame('reembolsado', $b->fresh()->status);
    }

    public function test_ver_muestra_todo_y_avisa_del_cobro_al_cancelar(): void
    {
        $this->actingAs($this->user());
        $o = $this->order(['status' => 'pagado', 'contact_name' => '<script>x</script>']);
        MercadoPagoPayment::create(['store_order_id' => $o->id, 'charge_group' => 1, 'includes_msi' => false, 'store_order_item_ids' => [], 'amount' => 1160, 'currency' => 'MXN',
            'installments' => 3, 'mp_payment_id' => 'PAY-77', 'status' => 'approved', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'paid_at' => now()]);
        $this->get(route('admin.store-orders-v2.show', $o->id))->assertOk()->assertSee('PAY-77')->assertSee('3 meses')->assertSee('Caldera 10HP')
            ->assertSee('cancelar no devuelve el dinero', false)->assertDontSee('<script>x</script>', false);
        $this->get(route('admin.store-orders-v2.edit', $o->id))->assertOk()->assertSee('Registrar envío')->assertSee('name="status_from"', false);
    }

    public function test_editar_corrige_datos_registra_envio_y_avisa_una_vez_con_la_guia(): void
    {
        $this->actingAs($this->user());
        $o = $this->order(['status' => 'en_preparacion']);
        $url = route('admin.store-orders-v2.update', $o->id);
        $c = Delivery::create(['name' => 'Paquetería X', 'code' => 'paq-x', 'is_active' => true]);

        $this->putJson($url, $this->form($o, ['contact_name' => '', 'contact_email' => 'malo', 'shipping_postal_code' => '12']))->assertStatus(422)
            ->assertJsonValidationErrors(['contact_name', 'contact_email', 'shipping_postal_code']);
        $this->putJson($url, $this->form($o, ['guia' => '123']))->assertStatus(422)->assertJsonValidationErrors(['guia', 'carrier_id']);
        $this->putJson($url, $this->form($o, ['requires_invoice' => '1']))->assertStatus(422)->assertJsonValidationErrors(['rfc', 'uso_cfdi']);
        $this->putJson($url, $this->form($o, ['status' => 'cancelado']))->assertStatus(422)->assertJsonValidationErrors('motivo');
        $this->assertSame('en_preparacion', $o->fresh()->status);

        $this->putJson($url, $this->form($o, ['contact_email' => 'nuevo@cliente.com', 'guia' => '7712345678', 'carrier_id' => $c->id, 'status' => 'enviado', 'total' => 1, 'order_number' => 'X']))->assertOk();
        $o->refresh();
        $this->assertSame(['nuevo@cliente.com', 'enviado'], [$o->contact_email, $o->status]);
        $this->assertNotSame('X', $o->order_number);
        $this->assertEquals(1160, $o->total, 'Los importes no se editan');
        $this->assertSame('preparando', Shipment::where('store_order_id', $o->id)->sole()->status);
        $this->assertCount(1, $this->sent());
        $mail = $this->sent()[0]->getOriginalMessage();
        $this->assertSame('nuevo@cliente.com', $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString('7712345678', $mail->getHtmlBody());

        // Guardar otra vez no crea otro envío ni pisa un estatus que cambió por fuera.
        $form = $this->form($o);
        \DB::table('store_orders')->where('id', $o->id)->update(['status' => 'entregado']);
        $this->putJson($url, $form)->assertOk();
        $this->assertSame('entregado', $o->fresh()->status);
        $this->assertSame(1, Shipment::count());
        $this->putJson($url, ['status' => 'pagado', 'note' => 'x'] + $form)->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame('entregado', $o->fresh()->status);
    }

    public function test_sin_permiso_no_entra_ni_cambia(): void
    {
        $o = $this->order();
        $this->actingAs($this->user('Almacén de prueba'));
        $this->getJson(route('admin.store-orders-v2.data'))->assertForbidden();
        $this->postJson(route('admin.store-orders-v2.status'), ['ids' => [$o->id], 'status' => 'pagado'])->assertForbidden();
        $this->putJson(route('admin.order-emails-v2.update', 1), [])->assertForbidden();
        $this->assertSame('pendiente_pago', $o->fresh()->status);
    }

    // ── Correos de pedidos ────────────────────────────────────────────────

    public function test_correos_lista_lote_y_editar(): void
    {
        $this->actingAs($this->user());
        $this->get(route('admin.order-emails-v2.index'))->assertOk()->assertSee('Correos automáticos');
        $rows = fn () => collect($this->getJson(route('admin.order-emails-v2.data'))->assertOk()->json('rows'))->keyBy('key');
        $this->assertCount(6, $rows());

        $this->postJson(route('admin.order-emails-v2.bulk'), ['action' => 'disable', 'ids' => [2, 6]])->assertOk();
        $this->freshSettings();
        $this->assertSame('off', $rows()['paid']['state']);
        $this->freshSettings();
        $this->assertSame('on', $rows()['shipped']['state']);

        $data = ['event_enabled' => '1', 'all_enabled' => '0', 'subject' => 'Pago {{order_number}}', 'heading' => 'Listo', 'intro' => 'Hola', 'template' => 'verde', 'copy_to' => '', 'footer' => 'Pie', 'staff_to' => ''];
        $this->putJson(route('admin.order-emails-v2.update', 2), ['subject' => '', 'template' => 'nada', 'copy_to' => 'malo', 'staff_to' => 'x@'] + $data)
            ->assertStatus(422)->assertJsonValidationErrors(['subject', 'template', 'copy_to', 'staff_to']);
        $this->putJson(route('admin.order-emails-v2.update', 2), $data)->assertOk();
        $this->freshSettings();
        $r = $rows()['paid'];
        $this->assertSame(['paused', 'Verde', 'Pago {{order_number}}'], [$r['state'], $r['template'], $r['subject']]);
        foreach ([1, 2, 6] as $id) {
            $this->get(route('admin.order-emails-v2.show', $id))->assertOk();
            $this->get(route('admin.order-emails-v2.edit', $id))->assertOk();
        }
        $this->get(route('admin.order-emails-v2.show', 9))->assertNotFound();
    }

    public function test_vista_previa_prueba_y_reenviar(): void
    {
        $this->actingAs($this->user());
        $this->post(route('admin.order-emails-v2.preview', 2), ['heading' => 'Borrador <b>x</b>', 'intro' => 'Hola {{customer_name}}', 'template' => 'verde'])
            ->assertOk()->assertSee('Borrador &lt;b&gt;x', false)->assertSee('Hola Cliente de ejemplo');
        $this->get(route('admin.order-emails-v2.preview', 6))->assertOk()->assertSee('PW-EJEMPLO-0001');
        $this->assertCount(0, $this->sent());

        $this->postJson(route('admin.order-emails-v2.test', 6), ['to' => 'yo@equiterm.test'])->assertOk();
        $this->assertStringStartsWith('[PRUEBA] Nuevo pedido', $this->sent()[0]->getOriginalMessage()->getSubject());
        $this->postJson(route('admin.order-emails-v2.test', 1), ['to' => 'no'])->assertStatus(422);

        $o = $this->order();
        $log = StoreOrderEmail::create(['store_order_id' => $o->id, 'event' => 'paid', 'to_email' => 'carlos@cliente.com', 'status' => 'failed', 'error' => 'SMTP']);
        $this->get(route('admin.store-orders-v2.show', $o->id))->assertOk()->assertSee('SMTP');
        $this->postJson(route('admin.order-emails-v2.resend', $log->id))->assertOk()->assertJsonPath('message', 'Correo reenviado a carlos@cliente.com.');
        $this->assertSame(1, StoreOrderEmail::where('status', 'sent')->count());
    }
}
