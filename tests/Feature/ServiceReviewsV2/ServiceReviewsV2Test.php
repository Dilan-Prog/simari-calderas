<?php

namespace Tests\Feature\ServiceReviewsV2;

use App\Models\Permission;
use App\Models\Role;
use App\Models\ServicePage;
use App\Models\ServicePageReview;
use App\Models\ServiceRating;
use App\Models\ServiceSection;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Ecommerce › Páginas de Servicio › Reseñas en vista SAP: hoja, ficha, cambio de servicio, reseñas de encuesta, borrado y permisos. */
class ServiceReviewsV2Test extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->person('Administrador');
        $this->actingAs($this->user);
    }

    private function person(string $role): User
    {
        $role = Role::firstOrCreate(['name_role' => $role], ['name_role_es' => $role]);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => $role->name_role, 'phone' => '5555555555', 'email' => 'u-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'XAXX' . random_int(100000000, 999999999), 'role_id' => $role->id,
        ]);
    }

    private function page(string $name = 'Mantenimiento', array $o = []): ServicePage
    {
        return ServicePage::create($o + ['name' => $name, 'slug' => \Str::slug($name), 'page_type' => ServicePage::TYPE_SERVICE, 'is_active' => true]);
    }

    private function review(?ServicePage $p, array $o = []): ServicePageReview
    {
        return ServicePageReview::create($o + ['service_page_id' => $p?->id, 'customer_name' => 'Sofía M.', 'customer_company' => 'Hotel Sierra', 'rating' => 5,
            'comment' => 'Excelente servicio', 'is_visible' => true, 'sort_order' => 1, 'source' => 'manual']);
    }

    /** Reseña publicada desde una encuesta, enlazada en los dos sentidos. */
    private function survey(ServicePage $p, array $o = []): array
    {
        $report = DB::table('service_reports')->insertGetId([
            'report_number' => 'SR-' . uniqid(), 'created_by_user_id' => $this->user->id, 'assigned_user_id' => $this->user->id, 'customer_name' => 'Ramiro T.',
            'service_type' => 'cleaning', 'service_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rating = ServiceRating::create(['service_report_id' => $report, 'service_page_id' => $p->id, 'customer_name' => 'Ramiro T.', 'rating' => 3, 'card_label' => 'Regular',
            'comment' => 'Llegaron tarde', 'status' => ServiceRating::STATUS_SUBMITTED, 'submitted_at' => now()]);
        $review = $this->review($p, $o + ['customer_name' => 'Ramiro T.', 'customer_company' => null, 'rating' => 3, 'comment' => 'Llegaron tarde', 'source' => 'client', 'service_rating_id' => $rating->id, 'is_verified' => true]);
        $rating->update(['service_page_review_id' => $review->id]);

        return [$review, $rating];
    }

    private function form(array $o = []): array
    {
        return $o + ['customer_name' => 'Carlos D.', 'customer_role' => '', 'customer_company' => 'Lavandería', 'customer_city' => 'Saltillo', 'customer_state' => 'Coah.', 'rating' => '4',
            'review_date' => '2026-10-30', 'comment' => 'Cumplieron', 'business_response' => '', 'service_page_id' => '', 'sort_order' => '', 'is_visible' => '1', 'is_verified' => '0'];
    }

    private function r(string $name, $p = []): string
    {
        return route('admin.service-reviews-v2.' . $name, $p);
    }

    public function test_hoja_lista_todas_y_filtra(): void
    {
        $a = $this->page('Mantenimiento');
        $b = $this->page('Análisis de agua');
        $this->review($a, ['customer_name' => 'Uno', 'customer_city' => 'León', 'sort_order' => 2]);
        $this->review($a, ['customer_name' => 'Dos', 'rating' => 4, 'is_visible' => false, 'sort_order' => 1]);
        $this->review(null, ['customer_name' => 'Huérfana']); // sigue marcada como visible, pero no hay dónde verla
        [$s] = $this->survey($b);

        $this->get($this->r('index'))->assertOk()->assertSee('Índice de reseñas')->assertSee('Sin servicio');
        $names = fn (array $q = []) => array_column($this->getJson($this->r('data', $q))->assertOk()->json('rows'), 'who');
        $this->assertSame(['Huérfana', 'Ramiro T.', 'Dos', 'Uno'], $names());
        $this->assertSame(['Dos', 'Uno'], $names(['svc' => $a->id]));
        $this->assertSame(['Huérfana'], $names(['svc' => '0']));
        $this->assertSame(['Dos'], $names(['rk' => '4']));
        $this->assertSame(['Ramiro T.'], $names(['origin' => 'survey']));
        $this->assertSame(['Huérfana', 'Dos'], $names(['est' => 'off']));
        $this->assertSame(['Uno'], $names(['q' => 'leon']));
        $this->assertSame(['Dos'], $names(['cf' => ['ord' => '1', 'svc' => (string) $a->id]]));
        $this->assertSame('Uno', $names(['sort_col' => 'who', 'sort_dir' => 'desc'])[0]);

        $rows = collect($this->getJson($this->r('data'))->json('rows'))->keyBy('who');
        $this->assertSame(['Sin servicio', 'Oculta'], [$rows['Huérfana']['svc_label'], $rows['Huérfana']['est_label']]);
        $this->assertSame(['Encuesta', '★★★☆☆', 'Análisis de agua'], [$rows['Ramiro T.']['origin_label'], $rows['Ramiro T.']['rating_label'], $rows['Ramiro T.']['svc_label']]);
        $this->assertNotContains('copy', array_column($rows['Ramiro T.']['menu'], 'id'));
        $this->assertContains('copy', array_column($rows['Uno']['menu'], 'id'));
        $this->assertSame($s->id, $rows['Ramiro T.']['id']);
    }

    public function test_mostrar_y_ocultar_en_lote(): void
    {
        $p = $this->page();
        $a = $this->review($p);
        $b = $this->review($p, ['is_visible' => false]);
        $c = $this->review(null, ['is_visible' => false]);
        $this->postJson($this->r('bulk'), ['action' => 'show', 'ids' => [$a->id, $b->id, $c->id]])->assertOk()->assertJson(['done' => 1])->assertJsonCount(1, 'skipped');
        $this->assertSame([true, false], [$b->fresh()->is_visible, $c->fresh()->is_visible]);
        $this->assertStringContainsString('no tiene servicio', $this->postJson($this->r('bulk'), ['action' => 'show', 'ids' => [$c->id]])->assertStatus(422)->json('message'));
        $this->postJson($this->r('bulk'), ['action' => 'hide', 'ids' => [$a->id, $b->id]])->assertOk()->assertJson(['done' => 2]);
        $this->postJson($this->r('bulk'), ['action' => 'x', 'ids' => [$a->id]])->assertStatus(422);
        $this->postJson($this->r('bulk'), ['action' => 'hide', 'ids' => [999999]])->assertStatus(422);
    }

    public function test_crear_valida_y_guarda(): void
    {
        $p = $this->page();
        $this->review($p, ['sort_order' => 7]);
        $post = fn (array $o = []) => $this->postJson($this->r('store'), $this->form($o));
        $post(['customer_name' => ' '])->assertJsonValidationErrors(['customer_name' => 'El nombre del cliente es obligatorio.']);
        $post(['comment' => ''])->assertJsonValidationErrors(['comment' => 'El comentario es obligatorio.']);
        $post(['comment' => str_repeat('á', 241)])->assertJsonValidationErrors(['comment' => 'tiene 241 caracteres; el máximo es 240']);
        $post(['rating' => '6'])->assertJsonValidationErrors('rating');
        $post(['review_date' => 'ayer'])->assertJsonValidationErrors('review_date');
        $post(['service_page_id' => 999999])->assertJsonValidationErrors('service_page_id');
        $post(['sort_order' => '-1'])->assertJsonValidationErrors('sort_order');
        $this->assertSame(1, ServicePageReview::count());

        // Un salto de línea del navegador (\r\n) cuenta como un carácter.
        $id = $post(['service_page_id' => $p->id, 'comment' => str_repeat('a', 238) . "\r\nb", 'business_response' => 'Gracias'])->assertOk()->json('id');
        $r = ServicePageReview::find($id);
        $this->assertSame([$p->id, 8, true, false, 'manual', 4], [$r->service_page_id, $r->sort_order, $r->is_visible, $r->is_verified, $r->source, $r->rating]);
        $this->assertSame([240, '2026-10-30', now()->toDateString()], [mb_strlen($r->comment), $r->review_date->toDateString(), $r->business_response_date->toDateString()]);

        $this->assertSame(0, ServicePageReview::find($post(['service_page_id' => $p->id, 'sort_order' => '0'])->assertOk()->json('id'))->sort_order);
        $hidden = $post(['service_page_id' => $p->id, 'is_visible' => '0'])->assertOk()->json('id');
        $this->assertFalse(ServicePageReview::find($hidden)->is_visible);

        $res = $post()->assertOk(); // sin servicio: se guarda oculta
        $this->assertStringContainsString('no tiene servicio', $res->json('message'));
        $this->assertSame([null, false], array_values(ServicePageReview::find($res->json('id'))->only(['service_page_id', 'is_visible'])));
    }

    public function test_editar_una_manual_y_cambiarla_de_servicio(): void
    {
        $a = $this->page('A');
        $b = $this->page('B');
        $this->review($b, ['sort_order' => 4]);
        $r = $this->review($a, ['sort_order' => 3, 'categories' => ['trato'], 'photo_urls' => ['uploads/x.jpg'], 'business_response' => 'Hola', 'business_response_date' => '2026-01-02']);
        $put = fn (array $o) => $this->putJson($this->r('update', $r->id), $this->form($o + ['service_page_id' => $a->id, 'sort_order' => '3', 'business_response' => 'Hola']));

        $put([])->assertOk();
        $r->refresh();
        $this->assertSame(['Carlos D.', 4, 'Cumplieron', 3], [$r->customer_name, $r->rating, $r->comment, $r->sort_order]);
        $this->assertSame([['trato'], ['uploads/x.jpg'], '2026-01-02'], [$r->categories, $r->photo_urls, $r->business_response_date->toDateString()], 'Lo que la ficha no muestra se conserva');

        $put(['sort_order' => '9'])->assertOk();
        $this->assertSame(9, $r->fresh()->sort_order);
        $put(['service_page_id' => $b->id, 'sort_order' => '9'])->assertOk(); // no tocó el orden: al final de B
        $this->assertSame([$b->id, 5, true], array_values($r->fresh()->only(['service_page_id', 'sort_order', 'is_visible'])));
        $put(['service_page_id' => $a->id, 'sort_order' => '2', 'is_visible' => '0'])->assertOk();
        $this->assertSame([$a->id, 2, false], array_values($r->fresh()->only(['service_page_id', 'sort_order', 'is_visible'])));
        $put(['service_page_id' => ''])->assertOk();
        $this->assertSame([null, false], array_values($r->fresh()->only(['service_page_id', 'is_visible'])));
        $this->get($this->r('show', $r->id))->assertOk()->assertSee('SIN SERVICIO')->assertSee('La quitó de su servicio');
    }

    public function test_la_palabra_del_cliente_no_se_edita(): void
    {
        $a = $this->page('A');
        $b = $this->page('B');
        [$r, $rating] = $this->survey($a);
        $this->get($this->r('edit', $r->id))->assertOk()->assertSee('no se modifica')->assertSee('name="service_page_id"', false)->assertSee('name="sort_order"', false)
            ->assertDontSee('name="customer_name"', false)->assertDontSee('name="comment"', false)->assertDontSee('name="rating"', false)->assertDontSee('name="business_response"', false);

        $this->putJson($this->r('update', $r->id), $this->form(['service_page_id' => $b->id, 'sort_order' => '6', 'rating' => '5', 'business_response' => 'x']))->assertOk();
        $r->refresh();
        $this->assertSame(['Ramiro T.', 3, 'Llegaron tarde', null, null, true], [$r->customer_name, $r->rating, $r->comment, $r->customer_company, $r->business_response, $r->is_verified]);
        $this->assertSame([$b->id, 6, true], [$r->service_page_id, $r->sort_order, $r->is_visible]);
        $this->assertSame([$b->id, 'Llegaron tarde', 3], array_values($rating->fresh()->only(['service_page_id', 'comment', 'rating'])));

        // Basta con mandar lo que sí se edita.
        $this->putJson($this->r('update', $r->id), ['service_page_id' => $b->id, 'sort_order' => '6', 'is_visible' => '0'])->assertOk();
        $this->assertFalse($r->fresh()->is_visible);
        $this->get($this->r('create', ['copy' => $r->id]))->assertRedirect($this->r('show', $r->id));
    }

    public function test_eliminar_conserva_la_respuesta_de_la_encuesta(): void
    {
        $p = $this->page();
        $m = $this->review($p);
        [$r, $rating] = $this->survey($p);
        $d = $this->postJson($this->r('dependencies'), ['ids' => [$r->id]])->assertOk();
        $this->assertSame(['Viene de una opinión de cliente: la opinión no se borra, queda disponible para volver a publicarse', 'Es una de las 2 reseñas visibles del servicio'], $d->json('items.0.warnings'));
        $this->assertSame('hide', $d->json('alternative.body.action'));

        $this->deleteJson($this->r('destroy'), ['ids' => [$r->id]])->assertOk()->assertJson(['deleted' => [$r->id]]);
        $this->assertNull($r->fresh());
        $this->assertNotNull($m->fresh());
        $this->assertSame(['Llegaron tarde', null], array_values($rating->fresh()->only(['comment', 'service_page_review_id'])));
        $this->assertTrue(SystemLog::where('entity_type', 'service_page_review')->where('entity_id', $r->id)->where('action', 'deleted')->exists());
        $this->deleteJson($this->r('destroy'), ['ids' => [$r->id]])->assertStatus(422);
    }

    public function test_ficha_copia_e_historial(): void
    {
        $p = $this->page();
        $r = $this->review($p, ['customer_name' => 'Sofía <b>', 'comment' => 'Muy bien']);
        $this->get($this->r('show', $r->id))->assertOk()->assertSee('Sofía &lt;b&gt;', false)->assertDontSee('Sofía <b>', false)->assertSee('Creó la reseña')
            ->assertSee('no tiene activo el bloque de reseñas');
        $s = ServiceSection::create(['service_page_id' => $p->id, 'type' => 'rating_reviews', 'config' => ['mode' => 'selected', 'review_ids' => []], 'sort_order' => 0, 'is_active' => true]);
        $this->get($this->r('show', $r->id))->assertSee('muestra solo reseñas elegidas');
        $s->update(['config' => ['mode' => 'selected', 'review_ids' => [$r->id]]]);
        $this->get($this->r('show', $r->id))->assertDontSee('No se ve en el sitio.');

        $this->get($this->r('edit', $r->id))->assertOk()->assertSee('name="customer_name"', false)->assertSee('8 / 240');
        $this->get($this->r('create'))->assertOk()->assertSee('Nueva reseña');
        $html = $this->get($this->r('create', ['servicio' => $p->id]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="' . $p->id . '"\s+selected/', $html);
        $this->get($this->r('create', ['copy' => $r->id]))->assertOk()->assertSee('(copia)');
        $this->get($this->r('show', 999999))->assertNotFound();
    }

    public function test_permisos(): void
    {
        $p = $this->page();
        $r = $this->review($p);
        $u = $this->person('Vendedor');
        $this->actingAs($u)->getJson($this->r('data'))->assertForbidden();

        $perm = Permission::firstOrCreate(['module' => 'service-pages', 'action' => 'view'], ['name' => 'service-pages.view']);
        $u->role->permissions()->syncWithoutDetaching([$perm->id]);
        cache()->flush();
        $this->actingAs($u->fresh());
        $this->assertSame(['view', 'site'], array_column($this->getJson($this->r('data'))->assertOk()->json('rows.0.menu'), 'id'));
        $this->get($this->r('show', $r->id))->assertOk();
        $this->assertNull($this->postJson($this->r('dependencies'), ['ids' => [$r->id]])->assertOk()->json('alternative'));
        foreach ([['get', 'create', []], ['post', 'store', []], ['get', 'edit', $r->id], ['put', 'update', $r->id], ['post', 'bulk', []], ['delete', 'destroy', []]] as [$verb, $name, $param]) {
            $this->json($verb, $this->r($name, $param), ['ids' => [$r->id], 'action' => 'hide'])->assertForbidden();
        }
        $this->assertTrue($r->fresh()->is_visible);
    }
}
