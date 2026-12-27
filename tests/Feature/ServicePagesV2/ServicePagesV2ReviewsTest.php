<?php

namespace Tests\Feature\ServicePagesV2;

use App\Models\ServicePageReview;
use App\Models\ServiceSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pestaña «Rating y reseñas»: asociar, quitar, mostrar u ocultar, orden, promedio automático o a mano y JSON-LD. */
class ServicePagesV2ReviewsTest extends TestCase
{
    use RefreshDatabase;
    use ServicePagesFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = $this->login();
    }

    private function act(string $a, $p, array $body)
    {
        return $this->postJson(route('admin.service-pages-v2.reviews.' . $a, $p->id), $body);
    }

    public function test_asociar_publica_encuestas_y_mueve_de_otro_servicio(): void
    {
        [$a, $b] = [$this->page('a'), $this->page('b')];
        $free = $this->review(null, ['customer_name' => 'Libre', 'is_visible' => false]);
        $other = $this->review($b, ['customer_name' => 'DeB']);
        $rating = $this->rating(null, ['comment' => str_repeat('x', 300)]);
        $pending = $this->rating(null, ['status' => 'pending', 'customer_name' => 'Pendiente']);
        $mine = $this->review($a, ['customer_name' => 'Mia', 'sort_order' => 4]);

        $rows = $this->getJson(route('admin.service-pages-v2.reviews.available', $a->id))->assertOk()->json('rows');
        $this->assertEqualsCanonicalizing(['Libre', 'DeB', 'Luis'], array_column($rows, 'who'));
        $this->assertSame('B', collect($rows)->firstWhere('who', 'DeB')['page']);

        $this->act('attach', $a, ['ids' => [$free->id, $other->id, -$rating->id, -$pending->id]])->assertOk()->assertJson(['count' => 4])
            ->assertJsonFragment(['message' => '3 reseñas asociadas a «A» · agrega el bloque «Rating y reseñas» en el editor en vivo para que se vean']);
        $this->assertSame(['Mia', 'Libre', 'DeB', 'Luis'], $a->reviews()->pluck('customer_name')->all());
        $pub = ServicePageReview::where('service_rating_id', $rating->id)->sole();
        $this->assertTrue($pub->is_visible);
        $this->assertSame(240, mb_strlen($pub->comment));
        $this->assertSame([$a->id, $pub->id], [$rating->fresh()->service_page_id, $rating->fresh()->service_page_review_id]);
        $this->assertNull($pending->fresh()->service_page_review_id);
        $this->act('attach', $a, ['ids' => [$mine->id]])->assertStatus(422);
        $this->act('attach', $a, [])->assertStatus(422);

        $this->get(route('admin.service-pages-v2.show', $a->id))->assertOk()->assertSee('Asoció 3 reseñas');
        ServiceSection::create(['service_page_id' => $b->id, 'type' => 'rating_reviews', 'config' => [], 'sort_order' => 0, 'is_active' => true]);
        $this->act('attach', $b, ['ids' => [$mine->id]])->assertOk()->assertJsonFragment(['message' => '1 reseña asociada a «B» · ya se ve en el sitio']);
    }

    public function test_ocultar_mostrar_quitar_y_ordenar(): void
    {
        [$a, $b] = [$this->page('a'), $this->page('b')];
        [$r1, $r2] = [$this->review($a, ['customer_name' => 'Uno']), $this->review($a, ['customer_name' => 'Dos', 'sort_order' => 1])];
        $ajena = $this->review($b);
        $rating = $this->rating($a);

        $rows = fn (array $q = []) => $this->getJson(route('admin.service-pages-v2.reviews.index', ['servicePage' => $a->id] + $q))->assertOk()->json('rows');
        $this->assertSame([$r1->id, $r2->id, -$rating->id], array_column($rows(), 'id'));
        $this->assertSame(['on', 'on', 'off'], array_column($rows(), 'vis'));
        $this->assertSame([-$rating->id], array_column($rows(['cf' => ['src' => 'enc']]), 'id'));

        $this->act('reorder', $a, ['order' => [$r2->id, $r1->id]])->assertOk();
        $this->assertSame([$r2->id, $r1->id], $a->reviews()->pluck('id')->all());
        $this->act('reorder', $a, ['order' => [$r2->id, $ajena->id]])->assertStatus(422);

        $this->act('visibility', $a, ['ids' => [$r1->id], 'visible' => false])->assertOk()->assertJsonFragment(['message' => 'Reseña de Uno: ya no se ve en el sitio']);
        $this->assertFalse($r1->fresh()->is_visible);
        $this->act('visibility', $a, ['ids' => [-$rating->id], 'visible' => true])->assertOk()->assertJson(['average' => '4.0 ★']);
        $this->assertTrue(ServicePageReview::where('service_rating_id', $rating->id)->sole()->is_visible);

        $this->act('detach', $a, ['ids' => [$ajena->id]])->assertNotFound();
        $this->act('detach', $a, ['ids' => [$r2->id]])->assertOk()->assertJsonFragment(['message' => 'Reseña de Dos: quedó sin servicio. La puedes asociar otra vez']);
        $this->assertNull($r2->fresh()->service_page_id);
        $sin = $this->rating($a);
        $this->act('detach', $a, ['ids' => [-$sin->id]])->assertOk();
        $this->assertNull($sin->fresh()->service_page_id);
        $this->assertSame($b->id, $ajena->fresh()->service_page_id);
    }

    public function test_promedio_automatico_solo_encuestas_visibles_y_manual(): void
    {
        $p = $this->page('a');
        $this->review($p, ['rating' => 1]);                                   // a mano: se ve, no cuenta
        $this->review($p, ['rating' => 5, 'source' => 'client']);
        $this->review($p, ['rating' => 4, 'source' => 'client']);
        $this->review($p, ['rating' => 1, 'source' => 'client', 'is_visible' => false]);
        $this->assertSame(['average' => 4.5, 'total' => 2], array_intersect_key($p->displayedRating(), ['average' => 1, 'total' => 1]));
        $html = $this->block($p);
        $this->assertStringContainsString('<div class="svc-rating__score">4.5</div>', $html);
        $this->assertStringContainsString('2 servicios calificados', $html);

        $this->putJson(route('admin.service-pages-v2.update', $p->id), $this->body(['slug' => 'a', 'rating_source' => 'manual', 'rating_average_displayed' => '4.8', 'rating_total_rated' => '126']))->assertOk();
        $html = $this->block($p);
        $this->assertStringContainsString('<div class="svc-rating__score">4.8</div>', $html);
        $this->assertStringContainsString('126 servicios calificados', $html);

        $empty = $this->page('b');
        $this->review($empty);
        $this->assertStringNotContainsString('svc-rating__score', $this->block($empty));
    }

    public function test_json_ld_sale_de_las_resenas_visibles_y_nunca_de_las_cifras_a_mano(): void
    {
        $p = $this->page('a', ['rating_average_displayed' => 4.9, 'rating_total_rated' => 500]);
        ServiceSection::create(['service_page_id' => $p->id, 'type' => 'rating_reviews', 'config' => [], 'sort_order' => 0, 'is_active' => true]);
        $this->assertStringNotContainsString('AggregateRating', $this->get($p->publicPath())->assertOk()->getContent());

        $this->review($p, ['customer_name' => 'Capturada']);
        $this->review($p, ['customer_name' => 'Encuestado', 'source' => 'client', 'rating' => 3]);
        $html = $this->get($p->publicPath())->assertOk()->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $ld = implode('', $m[1]);
        $this->assertStringContainsString('AggregateRating', $ld);
        $this->assertStringContainsString('Encuestado', $ld);
        $this->assertStringContainsString('Capturada', $ld);
        $this->assertStringNotContainsString('500', $ld);
    }
}
