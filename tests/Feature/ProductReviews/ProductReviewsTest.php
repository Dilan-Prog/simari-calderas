<?php

namespace Tests\Feature\ProductReviews;

use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\ProductReview;
use App\Models\Products;
use App\Models\ReviewEvent;
use App\Models\ReviewRequest;
use App\Models\Role;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\User;
use App\Support\ProductReviews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/**
 * Reseñas de productos (21 dic 2026): «Pedir reseña» en el pedido, enlace público /r/{token}, «Mis compras» de la
 * cuenta, moderación en Ecommerce › Reseñas de productos y la sección «Opiniones de clientes» de la ficha del producto.
 */
class ProductReviewsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private string $uploads;

    protected function setUp(): void
    {
        parent::setUp();
        ProductReviews::flush();
        $this->uploads = storage_path('framework/testing/rv-uploads-' . uniqid());
        File::ensureDirectoryExists($this->uploads);
        config(['uploads.base_path' => $this->uploads]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->uploads);
        parent::tearDown();
    }

    // ── Datos ────────────────────────────────────────────────────────────────

    private function user(string $role, array $perms = []): User
    {
        $r = Role::create(['name_role' => $role, 'name_role_es' => $role]);
        foreach ($perms as [$module, $action]) {
            $p = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$action $module", 'code' => "$module.$action"]);
            $r->permissions()->attach($p->id);
        }

        return User::create([
            'first_name' => $role, 'last_name' => 'Test', 'position' => $role, 'phone' => '5555555555',
            'email' => strtolower(str_replace(' ', '', $role)) . '-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAX' . str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT), 'role_id' => $r->id,
        ]);
    }

    private function admin(): User
    {
        return $this->user('Administrador');
    }

    private function customer(string $first = 'Luis', string $last = 'Ramírez'): Customer
    {
        return Customer::create([
            'first_name' => $first, 'last_name' => $last, 'email' => strtolower($first) . '-' . uniqid() . '@example.com', 'phone' => '4491234521',
            'password_hash' => bcrypt('secret'), 'status' => 'active', 'source' => 'admin',
            'document_type' => 'RFC', 'document_numer' => 'XAXX010101000', 'birth_date' => '1990-01-01', 'company' => '',
        ]);
    }

    /** Pedido de la tienda con sus productos; entregado por omisión. */
    private function order(Customer $c, array $products, string $status = 'entregado'): StoreOrder
    {
        static $n = 0;
        $n++;
        $o = StoreOrder::create([
            'order_number' => 'PW-2026-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'customer_id' => $c->id, 'contact_name' => $c->first_name . ' ' . $c->last_name,
            'contact_email' => $c->email, 'contact_phone' => '4491234521', 'shipping_address_line1' => 'Calle 1', 'shipping_city' => 'Aguascalientes',
            'shipping_state' => 'Aguascalientes', 'shipping_postal_code' => '20000', 'shipping_country' => 'MX', 'subtotal' => 100, 'tax_total' => 16,
            'total' => 116, 'currency' => 'MXN', 'status' => $status, 'requires_invoice' => false,
        ]);
        foreach ($products as $p) {
            StoreOrderItem::create(['store_order_id' => $o->id, 'product_id' => $p->id, 'product_name' => $p->name, 'product_sku' => $p->sku, 'quantity' => 1, 'unit_price' => 100, 'line_total' => 100]);
        }

        return $o;
    }

    private function product(string $name = 'Boiler REU-24FEH'): Products
    {
        return $this->makeProduct(['name' => $name, 'slug' => 'p-' . uniqid(), 'sku' => 'ALMC-' . random_int(1000, 9999), 'price' => 1500, 'base_price' => 1500]);
    }

    private function request(StoreOrder $o, array $productIds = [], array $extra = []): ReviewRequest
    {
        return ReviewRequest::create($extra + [
            'token' => ReviewRequest::newToken(), 'order_type' => 'store', 'order_id' => $o->id, 'customer_id' => $o->customer_id,
            'contact_name' => $o->contact_name, 'product_ids' => $productIds ?: $o->items->pluck('product_id')->all(), 'expires_at' => now()->addDays(90),
        ]);
    }

    private function submitPayload(int $productId, array $review = [], array $extra = []): array
    {
        return $extra + [
            'display_name' => 'Luis R.', 'consent' => '1',
            'reviews' => [$productId => $review + ['rating' => 5, 'title' => 'Agua caliente al instante', 'body' => 'Excelente equipo, la instalación fue rápida.']],
        ];
    }

    private function review(Products $p, StoreOrder $o, array $attrs = []): ProductReview
    {
        return ProductReview::create($attrs + [
            'product_id' => $p->id, 'order_type' => 'store', 'order_id' => $o->id, 'origin' => 'enlace', 'rating' => 5, 'title' => 'Muy bueno',
            'body' => 'Funciona perfecto.', 'display_name' => 'Luis R.', 'status' => ProductReview::ST_PENDING, 'customer_id' => $o->customer_id,
        ]);
    }

    // ── «Pedir reseña» en el pedido ──────────────────────────────────────────

    public function test_pedir_resena_genera_enlace_unico_de_90_dias_y_queda_en_el_historial(): void
    {
        $admin = $this->admin();
        $p1 = $this->product();
        $p2 = $this->product('Kit de instalación');
        $o = $this->order($this->customer(), [$p1, $p2]);

        $this->actingAs($admin)->get(route('admin.orders.show', $o->id))->assertOk()->assertSee('Pedir reseña')
            ->assertSee(route('admin.product-reviews.request.prepare', ['store', $o->id]), false);

        $prep = $this->actingAs($admin)->getJson(route('admin.product-reviews.request.prepare', ['store', $o->id]))->assertOk()->json();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{4}-[A-Za-z0-9]{6}$/', $prep['token']);
        $this->assertCount(2, $prep['items']);
        $this->assertTrue($prep['items'][0]['checked']);
        $this->assertStringContainsString('/r/' . $prep['token'], $prep['templates'][0]['text']);
        $this->assertStringContainsString('Hola Luis', $prep['templates'][0]['text']);
        $this->assertSame(0, ReviewRequest::count(), 'Abrir el diálogo no crea el enlace todavía');

        $res = $this->actingAs($admin)->postJson($prep['store'], [
            'token' => $prep['token'], 'product_ids' => [$p1->id], 'contact_name' => 'Luis Ramírez', 'contact_phone' => '449 123 4521',
            'template' => 'entrega', 'message' => 'Hola Luis: ' . $prep['url'], 'channel' => 'whatsapp',
        ])->assertOk()->json();
        $this->assertStringStartsWith('https://wa.me/524491234521?text=', $res['wa_url']);
        $this->assertStringContainsString(rawurlencode($prep['url']), $res['wa_url']);

        $req = ReviewRequest::firstOrFail();
        $this->assertSame([$p1->id], $req->product_ids);
        $this->assertSame(1, $req->sent_count);
        $this->assertEqualsWithDelta(90, now()->diffInDays($req->expires_at), 1);
        $this->assertSame('pedida', ReviewEvent::where('review_request_id', $req->id)->value('event'));

        // Mismo pedido → mismo enlace mientras no venza; copiar también cuenta como envío.
        $again = $this->actingAs($admin)->getJson(route('admin.product-reviews.request.prepare', ['store', $o->id]))->json();
        $this->assertSame($req->token, $again['token']);
        $this->actingAs($admin)->postJson($prep['store'], ['token' => $req->token, 'product_ids' => [$p1->id, $p2->id], 'message' => 'x', 'channel' => 'copiar'])->assertOk();
        $this->assertSame(2, $req->fresh()->sent_count);
        $this->assertSame(1, ReviewRequest::count());

        // Correo sin dirección → error; producto ajeno al pedido → error.
        $this->actingAs($admin)->postJson($prep['store'], ['token' => $req->token, 'product_ids' => [$p1->id], 'message' => 'x', 'channel' => 'correo'])->assertStatus(422);
        $other = $this->product('Otro');
        $this->actingAs($admin)->postJson($prep['store'], ['token' => $req->token, 'product_ids' => [$other->id], 'message' => 'x', 'channel' => 'copiar'])
            ->assertStatus(422)->assertJsonValidationErrors('product_ids.0');
        $mail = $this->actingAs($admin)->postJson($prep['store'], ['token' => $req->token, 'product_ids' => [$p1->id], 'message' => 'x', 'channel' => 'correo', 'contact_email' => 'luis@example.com'])
            ->assertOk()->json('mailto');
        $this->assertStringStartsWith('mailto:luis%40example.com?subject=', $mail);
    }

    // ── Enlace público /r/{token} ────────────────────────────────────────────

    public function test_enlace_publico_guarda_pendiente_con_fotos_fuera_de_public(): void
    {
        $p = $this->product();
        $o = $this->order($this->customer(), [$p]);
        $req = $this->request($o);

        $this->get(route('reviews.link', $req->token))->assertOk()->assertSee('¿Cómo te fue con tu compra, Luis?')->assertSee($p->name)
            ->assertSee('Luis R.')->assertSee('noindex,nofollow', false);
        $this->assertNotNull($req->fresh()->opened_at);

        $this->post(route('reviews.link.submit', $req->token), $this->submitPayload($p->id, [
            'photos' => [UploadedFile::fake()->image('instalado.jpg', 800, 600), UploadedFile::fake()->image('equipo.png', 400, 400)],
        ]))->assertRedirect(route('reviews.link', $req->token));

        $r = ProductReview::firstOrFail();
        $this->assertSame(ProductReview::ST_PENDING, $r->status);
        $this->assertSame('enlace', $r->origin);
        $this->assertSame(5, $r->rating);
        $this->assertSame($req->id, $r->review_request_id);
        $this->assertNotNull($r->consent_at);
        $this->assertCount(2, $r->photos);
        foreach ($r->photos as $ph) {
            $this->assertStringStartsWith('review-photos/', $ph->path);
            $this->assertFileExists($this->uploads . '/' . $ph->path);
            $this->assertFileDoesNotExist(public_path($ph->path));
            $this->get('/media/' . $ph->path)->assertOk();
        }
        $this->assertSame('enviada', ReviewEvent::where('product_review_id', $r->id)->value('event'));

        // Nada público hasta aprobarla.
        $this->get(route('product.show', $p->slug))->assertOk()->assertDontSee('Opiniones de clientes')->assertDontSee('AggregateRating');
    }

    public function test_una_resena_por_producto_y_pedido_editable_solo_mientras_esta_pendiente(): void
    {
        $p = $this->product();
        $o = $this->order($this->customer(), [$p]);
        $req = $this->request($o);

        $this->post(route('reviews.link.submit', $req->token), $this->submitPayload($p->id));
        $this->post(route('reviews.link.submit', $req->token), $this->submitPayload($p->id, ['rating' => 4, 'title' => 'Cambié de opinión', 'body' => 'Bueno.']))
            ->assertSessionHas('review_status', 'thanks');
        $this->assertSame(1, ProductReview::count());
        $r = ProductReview::first();
        $this->assertSame(4, $r->rating);
        $this->assertSame('Cambié de opinión', $r->title);

        // Desde la cuenta tampoco se duplica: es la misma compra.
        $this->actingAs(Customer::find($o->customer_id), 'customer')
            ->post(route('shop.reviews.rate.store', ['store', $o->id, $p->id]), $this->submitPayload($p->id, ['rating' => 3]));
        $this->assertSame(1, ProductReview::count());

        ProductReviews::moderate($r->fresh(), ProductReview::ST_PUBLISHED, null, null, false, null);
        $this->post(route('reviews.link.submit', $req->token), $this->submitPayload($p->id, ['rating' => 1, 'body' => 'Otro texto']))
            ->assertSessionHas('review_status', 'locked');
        $this->assertSame(3, $r->fresh()->rating);
        $this->assertSame('Excelente equipo, la instalación fue rápida.', $r->fresh()->body);

        // Todo revisado → el enlace muestra la página de gracias.
        $this->get(route('reviews.link', $req->token))->assertOk()->assertSee('¡Gracias por tu opinión!');
    }

    public function test_enlace_vencido_o_inexistente_muestra_pagina_amable(): void
    {
        $p = $this->product();
        $o = $this->order($this->customer(), [$p]);
        $req = $this->request($o, [], ['expires_at' => now()->subDay()]);

        $this->get(route('reviews.link', $req->token))->assertStatus(410)->assertSee('Este enlace ya venció');
        $this->post(route('reviews.link.submit', $req->token), $this->submitPayload($p->id))->assertRedirect(route('reviews.link', $req->token));
        $this->assertSame(0, ProductReview::count());
        $this->get('/r/Abcd-123456')->assertNotFound()->assertSee('Este enlace no existe');
    }

    public function test_honeypot_y_validaciones_del_formulario(): void
    {
        $p = $this->product();
        $o = $this->order($this->customer(), [$p]);
        $req = $this->request($o);
        $url = route('reviews.link.submit', $req->token);

        $this->post($url, $this->submitPayload($p->id, [], ['website' => 'http://spam.example']))->assertSessionHas('review_status', 'thanks');
        $this->assertSame(0, ProductReview::count(), 'El honeypot no guarda nada');

        $this->post($url, $this->submitPayload($p->id, ['rating' => null]))->assertSessionHasErrors("reviews.{$p->id}.rating");
        $this->post($url, ['display_name' => 'Luis R.', 'consent' => '1', 'reviews' => [$p->id => ['rating' => '']]])->assertSessionHasErrors('reviews');
        $this->post($url, array_merge($this->submitPayload($p->id), ['consent' => null]))->assertSessionHasErrors('consent');
        $this->post($url, array_merge($this->submitPayload($p->id), ['display_name' => '']))->assertSessionHasErrors('display_name');
        $this->post($url, $this->submitPayload($p->id, ['photos' => [UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')]]))
            ->assertSessionHasErrors("reviews.{$p->id}.photos.0");
        $five = array_map(fn ($i) => UploadedFile::fake()->image("f$i.jpg"), range(1, 5));
        $this->post($url, $this->submitPayload($p->id, ['photos' => $five]))->assertSessionHasErrors("reviews.{$p->id}.photos");
        $this->assertSame(0, ProductReview::count());
    }

    // ── Moderación ───────────────────────────────────────────────────────────

    public function test_moderacion_publica_rechaza_con_motivo_y_no_edita_el_texto_del_cliente(): void
    {
        $admin = $this->admin();
        $p = $this->product();
        $o = $this->order($this->customer(), [$p]);
        $r = $this->review($p, $o, ['rating' => 2, 'title' => 'Llegó con un golpe', 'body' => 'La tapa llegó golpeada.']);

        $this->actingAs($admin)->get(route('admin.product-reviews.show', $r->id))->assertOk()
            ->assertSee('Reseña de ' . $p->name)->assertSee('La tapa llegó golpeada.')->assertSee('Compra verificada')
            ->assertSee('Respuesta pública de Equiterm')->assertSee('Elige un motivo…');

        $mod = route('admin.product-reviews.moderate', $r->id);
        $this->actingAs($admin)->postJson($mod, ['estado' => 'rechazada'])->assertStatus(422)->assertJsonValidationErrors('motivo');
        $this->actingAs($admin)->postJson($mod, ['estado' => 'oculta', 'motivo' => 'inventado'])->assertStatus(422);
        $this->assertSame(ProductReview::ST_PENDING, $r->fresh()->status);

        // El texto del cliente no se cambia aunque se mande.
        $this->actingAs($admin)->postJson($mod, ['estado' => 'publicada', 'body' => 'Texto cambiado', 'title' => 'X', 'rating' => 5,
            'reply' => 'Hola Jorge, ya te enviamos la tapa de reemplazo.'])->assertOk();
        $r->refresh();
        $this->assertSame(ProductReview::ST_PUBLISHED, $r->status);
        $this->assertSame('La tapa llegó golpeada.', $r->body);
        $this->assertSame('Llegó con un golpe', $r->title);
        $this->assertSame(2, $r->rating);
        $this->assertNotNull($r->published_at);
        $this->assertSame('Hola Jorge, ya te enviamos la tapa de reemplazo.', $r->reply);

        $html = $this->get(route('product.show', $p->slug))->assertOk()->getContent();
        $this->assertStringContainsString('Opiniones de clientes', $html);
        $this->assertStringContainsString('Respuesta de Equiterm Industries', $html);
        $this->assertStringContainsString('Compra verificada', $html);

        $this->actingAs($admin)->postJson($mod, ['estado' => 'oculta', 'motivo' => 'datos'])->assertOk();
        $this->assertSame('datos', $r->fresh()->status_reason);
        $this->get(route('product.show', $p->slug))->assertOk()->assertDontSee('Opiniones de clientes');
        $this->assertSame(['respondida', 'publicada', 'oculta'], ReviewEvent::where('product_review_id', $r->id)->orderBy('id')->pluck('event')->all());
    }

    public function test_ficha_del_producto_muestra_solo_publicadas_con_aggregate_rating(): void
    {
        $p = $this->product();
        $c = $this->customer();
        $o1 = $this->order($c, [$p]);
        $o2 = $this->order($c, [$p]);
        $o3 = $this->order($c, [$p]);
        $this->review($p, $o1, ['rating' => 5, 'title' => 'Agua caliente al instante', 'status' => 'publicada', 'published_at' => now()]);
        $this->review($p, $o2, ['rating' => 4, 'title' => 'Buen boiler', 'status' => 'publicada', 'published_at' => now()]);
        $this->review($p, $o3, ['rating' => 1, 'title' => 'Texto pendiente secreto', 'status' => 'pendiente']);

        $html = $this->get(route('product.show', $p->slug))->assertOk()->getContent();
        $this->assertStringContainsString('Agua caliente al instante', $html);
        $this->assertStringContainsString('Buen boiler', $html);
        $this->assertStringNotContainsString('Texto pendiente secreto', $html);
        $this->assertStringContainsString('2 opiniones', $html);
        $this->assertStringContainsString('5 ★', $html);

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $product = collect($m[1])->map(fn ($j) => json_decode(trim($j), true))->firstWhere('@type', 'Product');
        $this->assertNotNull($product);
        $this->assertSame('AggregateRating', $product['aggregateRating']['@type']);
        $this->assertSame('4.5', $product['aggregateRating']['ratingValue']);
        $this->assertSame(2, $product['aggregateRating']['reviewCount']);
        $this->assertCount(2, $product['review']);
        $this->assertSame('Review', $product['review'][0]['@type']);
        $this->assertSame('Luis R.', $product['review'][0]['author']['name']);

        // «Ver todas»: página siguiente en JSON, solo publicadas.
        $json = $this->getJson(route('product.reviews', $p->slug))->assertOk()->json();
        $this->assertSame(2, $json['total']);

        // Sin reseñas publicadas no hay nada (ni JSON-LD).
        $q = $this->product('Sin reseñas');
        $html = $this->get(route('product.show', $q->slug))->assertOk()->getContent();
        $this->assertStringNotContainsString('aggregateRating', $html);
        $this->assertStringNotContainsString('id="opiniones"', $html);
    }

    // ── Admin: índice, lote y permisos ───────────────────────────────────────

    public function test_indice_kpis_filtros_y_acciones_en_lote(): void
    {
        $admin = $this->admin();
        $p = $this->product();
        $c = $this->customer();
        $a = $this->review($p, $this->order($c, [$p]), ['rating' => 5]);
        $b = $this->review($p, $this->order($c, [$p]), ['rating' => 2, 'status' => 'publicada', 'origin' => 'cuenta']);
        $d = $this->review($p, $this->order($c, [$p]), ['rating' => 1]);

        $this->actingAs($admin)->get(route('admin.product-reviews.index'))->assertOk()->assertSee('Índice de reseñas de productos')
            ->assertSee('Pendientes de aprobar')->assertSee('Sin respuesta (1–2 ★)')->assertSee('Aprobar y publicar');

        $res = $this->actingAs($admin)->getJson(route('admin.product-reviews.data'))->assertOk()->json();
        $this->assertSame(3, $res['total']);
        $kpis = collect($res['kpis'])->keyBy('key');
        $this->assertSame('2', $kpis['pend']['value']);
        $this->assertSame('1', $kpis['pub']['value']);
        $this->assertSame('2.0 ★', $kpis['avg']['value']);
        $this->assertSame('1', $kpis['low']['value']);
        $row = collect($res['rows'])->firstWhere('id', $b->id);
        $this->assertSame('Cuenta', $row['origin_label']);
        $this->assertSame('Sin respuesta', $row['reply_label']);
        $this->assertStringStartsWith('#PW-2026-', $row['order']);

        $this->assertSame([$b->id], collect($this->actingAs($admin)->getJson(route('admin.product-reviews.data', ['resp' => 'sin']))->json('rows'))->pluck('id')->all());
        $this->assertCount(2, $this->actingAs($admin)->getJson(route('admin.product-reviews.data', ['estado' => 'pendiente']))->json('rows'));
        $this->assertCount(1, $this->actingAs($admin)->getJson(route('admin.product-reviews.data', ['origen' => 'cuenta']))->json('rows'));
        $this->assertCount(1, $this->actingAs($admin)->getJson(route('admin.product-reviews.data', ['cal' => '5']))->json('rows'));

        $this->actingAs($admin)->postJson(route('admin.product-reviews.bulk'), ['action' => 'reject', 'ids' => [$a->id, $d->id]])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.product-reviews.bulk'), ['action' => 'publish', 'ids' => [$a->id, $b->id]])->assertOk()
            ->assertJsonPath('message', '1 reseña publicada. 1 ya estaba así.');
        $this->actingAs($admin)->postJson(route('admin.product-reviews.bulk'), ['action' => 'reject', 'ids' => [$d->id], 'motivo' => 'spam'])->assertOk();
        $this->assertSame('publicada', $a->fresh()->status);
        $this->assertSame('rechazada', $d->fresh()->status);
        $this->assertSame('spam', $d->fresh()->status_reason);
        $this->actingAs($admin)->postJson(route('admin.product-reviews.bulk'), ['action' => 'hide', 'ids' => [$a->id], 'motivo' => 'otro-producto'])->assertOk();
        $this->assertSame('oculta', $a->fresh()->status);
    }

    public function test_permisos(): void
    {
        $p = $this->product();
        $o = $this->order($this->customer(), [$p]);
        $r = $this->review($p, $o);

        $nobody = $this->user('Sin permisos');
        $this->actingAs($nobody)->getJson(route('admin.product-reviews.index'))->assertForbidden();
        $this->actingAs($nobody)->getJson(route('admin.product-reviews.request.prepare', ['store', $o->id]))->assertForbidden();

        $viewer = $this->user('Solo ver', [['products', 'view']]);
        $this->actingAs($viewer)->get(route('admin.product-reviews.index'))->assertOk();
        $this->actingAs($viewer)->get(route('admin.product-reviews.show', $r->id))->assertOk()->assertDontSee('Elige un motivo…');
        $this->actingAs($viewer)->postJson(route('admin.product-reviews.bulk'), ['action' => 'publish', 'ids' => [$r->id]])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('admin.product-reviews.moderate', $r->id), ['estado' => 'publicada'])->assertForbidden();
        $this->assertSame('pendiente', $r->fresh()->status);

        // Pedir reseña usa el permiso del pedido (Órdenes), no el de Productos.
        $sales = $this->user('Ventas', [['orders', 'view'], ['orders', 'edit']]);
        $this->actingAs($sales)->getJson(route('admin.product-reviews.request.prepare', ['store', $o->id]))->assertOk();
        $this->actingAs($sales)->getJson(route('admin.product-reviews.request.prepare', ['sales', 999]))->assertForbidden();
        $this->actingAs($sales)->getJson(route('admin.product-reviews.index'))->assertForbidden();
    }

    // ── Cuenta: «Mis compras» ────────────────────────────────────────────────

    public function test_mis_compras_califica_productos_entregados_desde_la_cuenta(): void
    {
        $c = $this->customer();
        $p1 = $this->product('Boiler de Paso Rinnai');
        $p2 = $this->product('Calentador REU-11');
        $p3 = $this->product('Sin entregar');
        $o1 = $this->order($c, [$p1, $p2]);
        $o2 = $this->order($c, [$p3], 'enviado');
        $this->review($p1, $o1, ['status' => 'publicada', 'published_at' => now()]);

        $html = $this->actingAs($c, 'customer')->get(route('shop.account'))->assertOk()->getContent();
        $this->assertStringContainsString('Mis compras', $html);
        $this->assertStringContainsString('Tu opinión está publicada', $html);
        $this->assertStringContainsString(route('shop.reviews.rate', ['store', $o1->id, $p2->id]), $html);
        $this->assertStringNotContainsString(route('shop.reviews.rate', ['store', $o2->id, $p3->id]), $html);

        $this->actingAs($c, 'customer')->get(route('shop.reviews.rate', ['store', $o1->id, $p2->id]))->assertOk()
            ->assertSee('Califica tu compra')->assertSee('Calentador REU-11')->assertSee('Luis R.');
        $this->actingAs($c, 'customer')->post(route('shop.reviews.rate.store', ['store', $o1->id, $p2->id]), $this->submitPayload($p2->id, ['rating' => 4]))
            ->assertRedirect(route('shop.account') . '#compras');
        $r = ProductReview::where('product_id', $p2->id)->firstOrFail();
        $this->assertSame('cuenta', $r->origin);
        $this->assertSame($c->id, $r->customer_id);
        $this->assertSame(ProductReview::ST_PENDING, $r->status);

        // Producto no entregado o pedido de otro cliente → 404.
        $this->actingAs($c, 'customer')->get(route('shop.reviews.rate', ['store', $o2->id, $p3->id]))->assertNotFound();
        $other = $this->customer('Ana', 'Pérez');
        $this->actingAs($other, 'customer')->get(route('shop.reviews.rate', ['store', $o1->id, $p2->id]))->assertNotFound();
        $this->actingAs($other, 'customer')->post(route('shop.reviews.rate.store', ['store', $o1->id, $p1->id]), $this->submitPayload($p1->id))->assertNotFound();
    }

    // ── Sin migración ────────────────────────────────────────────────────────

    public function test_sin_tablas_nada_se_rompe(): void
    {
        $admin = $this->admin();
        $p = $this->product();
        $o = $this->order($this->customer(), [$p]);
        ProductReviews::flush();
        Cache::put('product_reviews.supported', false, 600);

        $this->get(route('product.show', $p->slug))->assertOk()->assertDontSee('Opiniones de clientes');
        $this->actingAs($admin)->get(route('admin.orders.show', $o->id))->assertOk()->assertDontSee('Pedir reseña');
        $this->actingAs($admin)->get(route('admin.product-reviews.index'))->assertOk()->assertSee('falta correr la migración');
        $this->actingAs($this->customer(), 'customer')->get(route('shop.account'))->assertOk();
        $this->get('/r/Abcd-123456')->assertNotFound();
        ProductReviews::flush();
    }

    public function test_formulario_usa_la_foto_de_la_galeria_si_no_hay_portada(): void
    {
        $p = $this->product();
        $p->forceFill(['cover_image_url' => null])->save();
        $p->images()->create(['image_url' => 'https://cdn.test/boiler-galeria.jpg', 'sort_order' => 0]);
        $req = $this->request($this->order($this->customer(), [$p]), [$p->id]);

        $this->get(route('reviews.link', $req->token))->assertOk()->assertSee('https://cdn.test/boiler-galeria.jpg', false);
    }

    public function test_resena_nueva_avisa_en_la_campana_una_sola_vez_a_quien_puede_aprobarla(): void
    {
        $editor = $this->user('editor', [['products', 'view'], ['products', 'edit']]);
        $lector = $this->user('lector', [['products', 'view']]);
        $p = $this->product();
        $req = $this->request($this->order($this->customer(), [$p]), [$p->id]);

        $this->post(route('reviews.link.submit', $req->token), $this->submitPayload($p->id))->assertRedirect();
        $review = ProductReview::firstOrFail();
        $n = AdminNotification::where('type', 'product_review')->get();
        $this->assertSame([$editor->id], $n->pluck('user_id')->all());
        $this->assertStringContainsString('5 ★', $n[0]->title);
        $this->assertStringContainsString($p->name, $n[0]->body);

        $this->post(route('reviews.link.submit', $req->token), $this->submitPayload($p->id, ['rating' => 4]))->assertRedirect();
        $this->assertSame(4, (int) $review->fresh()->rating);
        $this->assertSame(1, AdminNotification::where('type', 'product_review')->count(), 'Cambiar la reseña no repite el aviso');

        $feed = $this->actingAs($editor)->getJson(route('admin.notifications.feed'))->assertOk()->json();
        $this->assertSame(1, $feed['unread']);
        $this->actingAs($editor)->get($feed['items'][0]['url'])->assertOk();
        $this->assertNotNull($n[0]->fresh()->read_at, 'Abrir la reseña marca el aviso como leído');
        $this->actingAs($lector)->getJson(route('admin.notifications.feed'))->assertOk()->assertJson(['unread' => 0]);
    }
}
