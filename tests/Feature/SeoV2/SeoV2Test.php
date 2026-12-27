<?php

namespace Tests\Feature\SeoV2;

use App\Models\Redirect;
use App\Models\Setting;
use App\Models\SystemLog;
use App\Support\Seo\GlobalSeo;
use App\Support\Seo\RobotsTxt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\Feature\DealsV2\DealsV2Helpers;
use Tests\TestCase;

/** Ecommerce › SEO Global: hoja, ficha, validación, permisos y, sobre todo, lo que cambia (y lo que no) en el sitio público. */
class SeoV2Test extends TestCase
{
    use CreatesProductBlockFixtures, DealsV2Helpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
        GlobalSeo::flush();
    }

    private function save(array $body, int $item = 1)
    {
        return $this->putJson(route('admin.seo-v2.update', $item), $body);
    }

    private function set(array $values): void
    {
        foreach ($values as $k => $v) {
            GlobalSeo::put($k, $v, null);
        }
        GlobalSeo::flush();
    }

    private function html(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();

        return preg_replace(['/(name="csrf-token" content=")[^"]*/', '/(name="_token" value=")[^"]*/'], '$1', $html);
    }

    /** Las URLs públicas que se comparan. */
    private function pages(): array
    {
        $cat = $this->makeCategory(['name' => 'Bombas & más', 'slug' => 'bombas-' . uniqid(), 'is_active' => true]);
        $p = $this->makeProduct(['name' => 'Caldera "15" HP <A>', 'slug' => 'caldera-' . uniqid(), 'is_active' => true, 'publish_on_website' => true, 'short_description' => 'Corta']);
        $sp = $this->makeServicePage(['is_active' => true]);
        $c = $this->makeCollection(['is_active' => true]);

        return ['/', '/nosotros', '/aviso-privacidad', '/folletos', '/catalogo', '/catalogo?q=caldera', '/catalogo/' . $cat->slug, '/producto/' . $p->slug, $sp->publicPath(), '/coleccion/' . $c->slug, '/finalizar-pedido'];
    }

    // ── Sin configurar: idéntico ──────────────────────────────────────────────

    public function test_sin_ajustes_el_html_publico_es_identico_al_original(): void
    {
        $pages = $this->pages();
        $now = array_map(fn ($u) => $this->html($u), $pages);
        $path = View::getFinder()->find('frontend.layouts.partials.head-meta');

        // Mismas páginas con el <head> tal como estaba antes de este módulo.
        View::getFinder()->prependLocation(base_path('tests/fixtures/seo-baseline'));
        View::getFinder()->flush();
        $this->assertNotSame($path, View::getFinder()->find('frontend.layouts.partials.head-meta'));
        foreach ($pages as $i => $url) {
            $this->assertSame($this->html($url), $now[$i], 'Cambió ' . $url);
        }
    }

    public function test_sin_ajustes_robots_es_el_archivo_y_guardar_sin_cambios_no_escribe(): void
    {
        $res = $this->get('/robots.txt')->assertOk();
        $this->assertSame(file_get_contents(public_path('robots.txt')), $res->getContent());
        $this->assertStringStartsWith('text/plain', $res->headers->get('Content-Type'));
        $this->assertEmpty($res->headers->getCookies());

        // Lo que manda el formulario recién abierto.
        $this->actingAs($this->makeAdmin());
        $this->save(['title_template' => '', 'title_separator' => '—', 'canonical_domain' => '', 'canonical_confirm' => '0', 'default_description' => '', 'og_image' => '',
            'robots_txt' => str_replace("\n", "\r\n", RobotsTxt::current()), 'noindex_filters' => '1', 'old_path' => '', 'new_path' => '', 'org_legal_name' => GlobalSeo::DEFAULT_LEGAL_NAME,
            'org_phone' => '', 'org_address' => '', 'org_publish_contact' => '0', 'google_verification' => '', 'bing_verification' => ''])->assertOk()->assertJsonPath('changed', 0);
        $this->assertSame(0, Setting::where('key', 'like', 'seo.%')->count());
        $this->assertSame(0, SystemLog::where('entity_type', 'seo_global')->count());
    }

    // ── Aplicado en el sitio ──────────────────────────────────────────────────

    public function test_titulo_descripcion_canonico_e_imagen_se_aplican(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->save(['title_template' => '{titulo} {sep} Equiterm Industries & Co', 'title_separator' => '|', 'canonical_domain' => 'https://EquitermIndustries.com.mx/',
            'default_description' => 'Respaldo "propio" & <b>', 'og_image' => '/images/about/hero.jpg'])->assertOk()->assertJsonPath('changed', 5);
        $this->assertSame('https://equitermindustries.com.mx', GlobalSeo::get('canonical_domain'));
        auth()->logout();

        $cat = $this->makeCategory(['name' => 'Bombas & más', 'slug' => 'bombas-x', 'is_active' => true]);
        $own = $this->makeCategory(['name' => 'Otra', 'slug' => 'otra-x', 'is_active' => true, 'seo_title' => 'Título hecho a mano']);
        $html = $this->html('/catalogo/' . $cat->slug);
        $this->assertStringContainsString('<title>Bombas &amp; más | Equiterm Industries &amp; Co</title>', $html);
        $this->assertStringContainsString('content="Bombas &amp; más | Equiterm Industries &amp; Co" />', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://equitermindustries.com.mx/catalogo/bombas-x" />', $html);
        $this->assertStringContainsString('<meta property="og:url"         content="https://equitermindustries.com.mx/catalogo/bombas-x" />', $html);
        $this->assertStringContainsString('content="' . url('/images/about/hero.jpg') . '"', $html);
        $this->assertStringContainsString('<title>Título hecho a mano</title>', $this->html('/catalogo/' . $own->slug));

        // Inicio ya trae la marca al principio: no se duplica. El checkout no tiene descripción: usa la de respaldo, escapada.
        $this->assertStringContainsString('<title>Equiterm Industries — Calderas, Calentadores y Tratamiento de Agua</title>', $this->html('/'));
        $this->assertStringContainsString('<meta name="description" content="Respaldo &quot;propio&quot; &amp; &lt;b&gt;" />', $this->html('/finalizar-pedido'));
        $this->assertSame('Bombas & más | Equiterm Industries & Co', $this->getJson('/catalogo/' . $cat->slug)->json('title'));
        $this->assertStringContainsString('<loc>https://equitermindustries.com.mx/catalogo/bombas-x</loc>', $this->get('/sitemap.xml')->getContent());
        $this->assertStringNotContainsString('<loc>' . url('/') . '/', $this->get('/sitemap.xml')->getContent());
    }

    public function test_canonica_manual_a_otro_sitio_se_respeta(): void
    {
        $p = $this->makeProduct(['name' => 'P', 'slug' => 'p-ext', 'is_active' => true, 'publish_on_website' => true, 'short_description' => 'Corta', 'canonical_url' => 'https://otro.example/x']);
        $this->set(['canonical_domain' => 'https://equitermindustries.com.mx']);
        $this->assertStringContainsString('<link rel="canonical" href="https://otro.example/x" />', $this->html('/producto/' . $p->slug));
    }

    public function test_filtros_se_pueden_indexar_pero_las_busquedas_no(): void
    {
        $meta = 'data-catalog-robots>';
        $this->makeProduct(['name' => 'P', 'slug' => 'p-f', 'is_active' => true, 'publish_on_website' => true, 'short_description' => 'Corta']);
        $this->assertStringContainsString($meta, $this->html('/catalogo?envio_gratis=1'));
        $this->set(['noindex_filters' => '0']);
        $this->assertStringNotContainsString($meta, $this->html('/catalogo?envio_gratis=1'));
        $this->assertStringContainsString($meta, $this->html('/catalogo?q=bomba'));
        $this->assertStringContainsString($meta, $this->html('/catalogo?page=99'));
    }

    public function test_verificacion_y_json_ld(): void
    {
        $this->actingAs($this->makeAdmin());
        $google = 'AbC_123-' . str_repeat('x', 35);
        $bing = str_repeat('A1', 16);
        $this->save(['google_verification' => '<meta name="google-site-verification" content="' . $google . '" />', 'bing_verification' => "<meta content='{$bing}' name='msvalidate.01'>"], 7)->assertOk();
        $this->assertSame([$google, $bing], [GlobalSeo::get('google_verification'), GlobalSeo::get('bing_verification')]);

        $evil = 'ACME </script><script>alert(1)</script> "S.A."';
        $this->save(['org_legal_name' => $evil, 'org_phone' => '477 123 4567', 'org_address' => 'Calle "Uno" 1, León'], 5)->assertOk();
        $html = $this->html('/nosotros');
        $this->assertStringContainsString('<meta name="google-site-verification" content="' . GlobalSeo::BUILT_IN_GOOGLE . '" />', $html);
        $this->assertStringContainsString('<meta name="google-site-verification" content="' . $google . '" />', $html);
        $this->assertStringContainsString('<meta name="msvalidate.01" content="' . $bing . '" />', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('477 123 4567', $this->jsonLd($html));   // sin autorizar, no se publica
        $org = json_decode($this->jsonLd($html), true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame(['Organization', $evil, 'Tlaquiltenango'], [$org['@type'], $org['legalName'], $org['address']['addressLocality']]);

        $this->save(['org_publish_contact' => '1'], 5)->assertOk();
        $html = $this->html('/nosotros');
        $org = json_decode($this->jsonLd($html), true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame(['LocalBusiness', '477 123 4567', 'Calle "Uno" 1, León'], [$org['@type'], $org['telephone'], $org['address']['streetAddress']]);
        $this->assertSame(1, substr_count($html, '"legalName"'));
    }

    private function jsonLd(string $html): string
    {
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m);

        return $m[1];
    }

    public function test_no_agrega_consultas_por_pagina(): void
    {
        $this->set(['title_template' => '{titulo} | Equiterm Industries']);
        $this->html('/nosotros');
        app()->forgetInstance('seo_global.memo');
        $n = 0;
        DB::listen(function ($q) use (&$n) {
            $n += (int) (str_contains($q->sql, 'settings') && in_array('seo.%', $q->bindings, true));
        });
        $this->html('/nosotros');
        $this->assertSame(0, $n);
    }

    // ── robots.txt ────────────────────────────────────────────────────────────

    public function test_robots_se_guarda_se_publica_y_no_deja_cerrar_el_sitio(): void
    {
        $this->actingAs($this->makeAdmin());
        $bad = [
            "User-agent: *\nDisallow: /", "user-agent : *\r\nDISALLOW:/ # todo", "User-agent: *\nDisallow: /*", "User-agent: *\nDisallow: *", "User-agent: Otro\nUser-agent: *\nAllow: /x\nDisallow: /",
            "User-agent: *\nDisallow: /admin\n\nUser-agent: Googlebot\nDisallow: /", 'Disallow: /admin', "User-agent: *\n<script>", "User-agent: *\nNoindex: /x", "User-agent: *\nSitemap: /sitemap.xml",
        ];
        foreach ($bad as $txt) {
            $this->save(['robots_txt' => $txt], 2)->assertStatus(422)->assertJsonValidationErrors('robots_txt');
        }
        $this->assertSame('', GlobalSeo::get('robots_txt'));

        $ok = "User-agent: *\nDisallow: /admin\nDisallow:\n\nUser-agent: GPTBot\nDisallow: /\n\nSitemap: https://equitermindustries.com.mx/sitemap.xml";
        $this->save(['robots_txt' => $ok], 2)->assertOk();
        $this->assertSame($ok . "\n", $this->get('/robots.txt')->getContent());
        $this->save(['robots_txt' => ''], 2)->assertOk();
        $this->assertSame(RobotsTxt::default(), $this->get('/robots.txt')->getContent());
    }

    // ── Validación ────────────────────────────────────────────────────────────

    public function test_validaciones(): void
    {
        $this->actingAs($this->makeAdmin());
        $cases = [
            ['title_template', 'Equiterm Industries'], ['title_template', '{titulo} {titulo}'], ['title_template', '{titulo} <b>'], ['title_template', '{titulo} {otro}'], ['title_separator', '#'],
            ['default_description', str_repeat('a', 161)], ['canonical_domain', 'http://equitermindustries.com.mx'], ['canonical_domain', 'https://equitermindustries.com.mx/tienda'],
            ['canonical_domain', 'https://www.equitermindustries.com.mx'], ['canonical_domain', 'https://x.com"><script>'], ['canonical_domain', 'https://otro-sitio.com'],
            ['og_image', 'javascript:alert(1)'], ['og_image', '//evil.example/x.jpg'], ['og_image', 'https://x.com/a"b.jpg'], ['org_phone', 'llámame'], ['org_publish_contact', '1'],
            ['google_verification', '"><script>alert(1)</script>'], ['google_verification', '<meta name="msvalidate.01" content="' . str_repeat('a', 43) . '">'],
            ['google_verification', '<meta name="google-site-verification" content="' . str_repeat('a', 43) . '"><script>x</script>'], ['bing_verification', 'corto'],
        ];
        foreach ($cases as [$k, $v]) {
            $this->save([$k => $v])->assertStatus(422)->assertJsonValidationErrors($k);
        }
        $this->assertSame(0, Setting::where('key', 'like', 'seo.%')->count());

        $this->save(['canonical_domain' => 'https://otro-sitio.com', 'canonical_confirm' => '1'])->assertOk();
        $this->assertSame('https://otro-sitio.com', GlobalSeo::get('canonical_domain'));
    }

    public function test_redireccion_usa_la_logica_del_modulo(): void
    {
        $this->actingAs($this->makeAdmin());
        $a = Redirect::record('/viejo-1', '/viejo-2');
        $this->save(['old_path' => '/viejo-2', 'new_path' => '/nosotros'], 4)->assertOk();
        $this->assertSame('/nosotros', $a->fresh()->new_path);
        $this->get('/viejo-2')->assertStatus(301)->assertRedirect('/nosotros');

        // Ciclo, duplicada o incompleta: no se guarda nada, tampoco los demás campos.
        $this->save(['old_path' => '/nosotros', 'new_path' => '/viejo-2', 'title_template' => '{titulo} | X'], 4)->assertStatus(422)->assertJsonValidationErrors('new_path');
        $this->save(['old_path' => '/viejo-2', 'new_path' => '/x'], 4)->assertStatus(422)->assertJsonValidationErrors('old_path');
        $this->save(['old_path' => '/solo', 'new_path' => ''], 4)->assertStatus(422)->assertJsonValidationErrors('new_path');
        $this->assertSame(2, Redirect::count());
        $this->assertSame('', GlobalSeo::get('title_template'));

        $this->actingAs($this->userWith([['settings', 'view'], ['settings', 'edit']], 'SoloAjustes'));
        $this->save(['old_path' => '/otra', 'new_path' => '/x'], 4)->assertStatus(422)->assertJsonValidationErrors('old_path');
        $this->get(route('admin.seo-v2.edit', ['item' => 4, 'tab' => 'redirecciones']))->assertOk()->assertDontSee('name="old_path"', false)->assertDontSee('/viejo-1');
    }

    // ── Panel ─────────────────────────────────────────────────────────────────

    public function test_lista_con_estado_real_filtros_y_revision(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->get(route('admin.seo-v2.index'))->assertOk()->assertSee('SEO Global')->assertDontSee('propuesta');
        $est = fn () => collect($this->getJson(route('admin.seo-v2.data'))->assertOk()->json('rows'))->pluck('est', 'id')->all();
        $before = $est();
        $this->assertCount(7, $before);
        $this->assertSame(['pend', 'ok', 'ok', 'pend', 'ok', 'pend'], [$before[1], $before[2], $before[3], $before[4], $before[5], $before[7]]);
        $this->assertSame(is_file(public_path('images/og-home.jpg')) ? 'ok' : 'pend', $before[6]);

        Redirect::record('/a', '/b');
        $this->set(['title_template' => '{titulo} | E', 'default_description' => 'D', 'canonical_domain' => 'https://equitermindustries.com.mx', 'og_image' => '/x.jpg', 'bing_verification' => str_repeat('A1', 16)]);
        $this->assertSame(['ok'], array_values(array_unique($est())));

        $this->getJson(route('admin.seo-v2.data', ['est' => 'pend']))->assertJsonPath('total', 0);
        $this->getJson(route('admin.seo-v2.data', ['grp' => 'meta']))->assertJsonPath('total', 2);
        $this->getJson(route('admin.seo-v2.data', ['q' => 'robots']))->assertJsonPath('rows.0.id', 2);

        $this->postJson(route('admin.seo-v2.bulk'), ['action' => 'review', 'ids' => [1, 2]])->assertOk();
        $this->postJson(route('admin.seo-v2.bulk'), ['action' => 'review', 'ids' => [99]])->assertStatus(422);
        $this->assertNotSame('—', $this->getJson(route('admin.seo-v2.data'))->json('rows.0.reviewed'));

        $csv = $this->get(route('admin.seo-v2.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Guardado en SEO Global', $csv);
    }

    public function test_ficha_sitemap_real_e_historial(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->makeProduct(['name' => 'P', 'slug' => 'p-s', 'is_active' => true, 'publish_on_website' => true, 'short_description' => 'Corta']);
        $this->save(['title_template' => '{titulo} | Nuevo'])->assertOk();
        foreach (range(1, 7) as $id) {
            $this->get(route('admin.seo-v2.show', $id))->assertRedirect();
            $this->followingRedirects()->get(route('admin.seo-v2.show', $id))->assertOk()->assertSee('/sitemap.xml')->assertDontSee('ropuesta');
            $this->followingRedirects()->get(route('admin.seo-v2.edit', $id))->assertOk()->assertSee('name="robots_txt"', false);
        }
        $this->get(route('admin.seo-v2.show', ['item' => 1, 'tab' => 'historial']))->assertOk()->assertSee('Cambió la plantilla de título: antes el valor del sitio, ahora «{titulo} | Nuevo»');
        $this->get('/admin/seo-v2/8')->assertNotFound();

        $n = collect(\App\Http\Controllers\Backend\SeoV2\SeoItems::sitemap());
        $this->assertSame(substr_count($this->get('/sitemap.xml')->getContent(), '<loc>'), $n->sum(1));
        $this->assertSame(1, $n->firstWhere(0, 'Productos')[1]);
    }

    public function test_permisos(): void
    {
        $this->actingAs($this->userWith([['products', 'view']], 'SinAjustes'));
        $this->getJson(route('admin.seo-v2.data'))->assertForbidden();
        $this->getJson(route('admin.seo-v2.show', 1))->assertForbidden();

        $this->actingAs($this->userWith([['settings', 'view']], 'SoloVe'));
        $this->get(route('admin.seo-v2.show', ['item' => 1, 'tab' => 'metadatos']))->assertOk()->assertDontSee('name="title_template"', false);
        $this->getJson(route('admin.seo-v2.edit', 1))->assertForbidden();
        $this->save(['title_template' => '{titulo} | X'])->assertForbidden();
        $this->postJson(route('admin.seo-v2.bulk'), ['action' => 'review', 'ids' => [1]])->assertForbidden();
        $this->assertSame(0, Setting::where('key', 'like', 'seo.%')->count());
    }
}
