<?php

namespace Tests\Feature\ServicePagesV2;

use App\Models\ServicePage;
use App\Models\ServicePageReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** La migración es reversible y las páginas que ya existen se ven igual en el sitio. */
class RatingSourceMigrationTest extends TestCase
{
    use RefreshDatabase;
    use ServicePagesFixtures;

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false; // las migraciones confirman la transacción: la siguiente prueba parte de cero
        parent::tearDown();
    }

    public function test_reversible_y_valor_inicial_por_pagina(): void
    {
        $this->withoutVite();
        $this->login();
        $m = require database_path('migrations/2026_12_28_100000_loosen_service_page_reviews_and_add_rating_source.php');
        $m->down();
        $this->assertFalse(Schema::hasColumn('service_pages', 'rating_source'));

        $page = fn (string $slug, array $o = []) => DB::table('service_pages')->insertGetId($o + ['name' => $slug, 'slug' => $slug, 'page_type' => 'service', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $rev = fn (int $p, string $src, int $vis = 1) => DB::table('service_page_reviews')->insertGetId(['service_page_id' => $p, 'customer_name' => 'Ana', 'rating' => 5, 'comment' => 'Bien', 'source' => $src, 'is_visible' => $vis, 'created_at' => now(), 'updated_at' => now()]);
        $written = $page('escrita', ['rating_average_displayed' => 4.7, 'rating_total_rated' => 80, 'rating_distribution' => json_encode(['5' => 70, '4' => 10])]);
        $rev($written, 'client');
        $client = $page('cliente');
        $rev($client, 'client');
        $hidden = $page('oculta');
        $rev($hidden, 'client', 0);
        $total = $page('solo-total', ['rating_total_rated' => 30]);
        $rev($total, 'manual');
        $none = $page('nada');

        $m->up();
        $this->assertSame(['escrita' => 'manual', 'cliente' => 'manual', 'oculta' => 'auto', 'solo-total' => 'manual', 'nada' => 'auto'], ServicePage::orderBy('id')->pluck('rating_source', 'slug')->all());

        // Igual que con la plantilla anterior: promedio escrito tal cual, y sin promedio donde no lo había.
        $html = $this->block(ServicePage::find($written));
        $this->assertStringContainsString('<div class="svc-rating__score">4.7</div>', $html);
        $this->assertStringContainsString('80 servicios calificados', $html);
        $this->assertStringContainsString('width: 88%', $html);
        $this->assertStringNotContainsString('svc-rating__score', $this->block(ServicePage::find($client)));
        $this->assertStringContainsString('30', $this->block(ServicePage::find($total)));
        $this->assertSame('', trim($this->block(ServicePage::find($none))));
        if ($old = getenv('OLD_RATING_VIEW')) {
            foreach ([$written, $client, $hidden, $total, $none] as $id) {
                $this->assertSame(view()->file($old, ['section' => (object) ['id' => 1, 'title' => null, 'config' => []], 'servicePage' => ServicePage::find($id), 'previewMode' => false])->render(), $this->block(ServicePage::find($id)));
            }
        }

        // Borrar la página deja la reseña; y con reseñas sin servicio, regresar no borra ninguna.
        DB::table('service_pages')->where('id', $client)->delete();
        $n = ServicePageReview::count();
        $this->assertSame(1, ServicePageReview::whereNull('service_page_id')->count());
        $m->down();
        $this->assertSame($n, ServicePageReview::count());
        $m->up();
    }
}
