<?php

namespace Tests\Feature\BlogV2;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\Permission;
use App\Models\Redirect;
use App\Models\Role;
use App\Models\User;
use App\Support\BlogHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Ecommerce › Blog: panel (hoja, ficha, lote, papelera, lupas, permisos), saneado del cuerpo, /blog y sitemap. */
class BlogV2Test extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private const UA = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130 Safari/537.36'];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        BlogPost::forgetReady();
        $this->admin = $this->user(Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']));
    }

    protected function tearDown(): void
    {
        BlogPost::forgetReady();
        parent::tearDown();
    }

    private function user(Role $role, string $first = 'Admin'): User
    {
        return User::create([
            'first_name' => $first, 'last_name' => 'Test', 'position' => 'Puesto', 'phone' => '5555555555', 'email' => uniqid('u') . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => strtoupper(substr(uniqid('R'), -13)), 'role_id' => $role->id,
        ]);
    }

    private function post_(string $slug, array $over = []): BlogPost
    {
        return BlogPost::create($over + [
            'title' => ucfirst($slug), 'slug' => $slug, 'content' => '<p>Texto de ' . $slug . '</p>', 'author_user_id' => $this->admin->id,
            'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    private function body(array $over = []): array
    {
        return $over + ['title' => 'Cómo elegir una caldera', 'content' => '<p>Hola</p>', 'status' => 'draft', 'author_user_id' => $this->admin->id, 'products_present' => '1', 'tags_present' => '1'];
    }

    private function bulk(string $action, array $ids, array $more = [])
    {
        return $this->postJson(route('admin.blog-v2.bulk'), ['action' => $action, 'ids' => $ids] + $more);
    }

    // ---------------------------------------------------------------- panel

    public function test_hoja_filtros_y_papelera(): void
    {
        $this->actingAs($this->admin);
        $cat = BlogCategory::create(['name' => 'Guías', 'slug' => 'guias']);
        $this->post_('uno', ['category_id' => $cat->id]);
        $this->post_('futuro', ['status' => 'scheduled', 'published_at' => now()->addDay()]);
        $this->post_('ya-salio', ['status' => 'scheduled', 'published_at' => now()->subHour()]);
        $this->post_('rev', ['status' => 'review', 'published_at' => null]);
        $this->post_('tirado')->delete();

        $this->get(route('admin.blog-v2.index'))->assertOk()->assertSee('Índice de artículos');
        $slugs = fn (array $q = []) => collect($this->getJson(route('admin.blog-v2.data', $q))->assertOk()->json('rows'))->pluck('slug')->sort()->values()->all();
        $this->assertSame(['futuro', 'rev', 'uno', 'ya-salio'], $slugs());
        $this->assertSame(['uno', 'ya-salio'], $slugs(['est' => 'published']));
        $this->assertSame(['futuro'], $slugs(['est' => 'scheduled']));
        $this->assertSame(['tirado'], $slugs(['est' => 'trash']));
        $this->assertSame(['uno'], $slugs(['cat' => $cat->id]));
        $this->assertSame(['rev'], $slugs(['q' => 'rev']));
    }

    public function test_crear_con_todo_y_ver_en_los_tres_modos(): void
    {
        $this->actingAs($this->admin);
        $a = $this->makeProduct(['name' => 'Bomba A']);
        $b = $this->makeProduct(['name' => 'Bomba B']);
        $tag = BlogTag::create(['name' => 'Ahorro', 'slug' => 'ahorro']);
        $res = $this->postJson(route('admin.blog-v2.store'), $this->body(['status' => 'published', 'product_ids' => [$b->id, $a->id], 'tags' => [$tag->id]]))->assertOk();
        $p = BlogPost::findOrFail($res->json('id'));
        $this->assertSame('como-elegir-una-caldera', $p->slug);
        $this->assertTrue($p->isPublic());
        $this->assertSame([$b->id, $a->id], $p->products()->pluck('products.id')->all());
        $this->assertSame(['Ahorro'], $p->tags()->pluck('name')->all());

        // Reordenar y quitar.
        $this->putJson(route('admin.blog-v2.update', $p), $this->body(['status' => 'published', 'product_ids' => [$a->id, $b->id], 'tags' => [$tag->id]]))->assertOk();
        $this->assertSame([$a->id, $b->id], $p->products()->pluck('products.id')->all());

        $this->get(route('admin.blog-v2.create'))->assertOk()->assertSee('Nuevo artículo');
        $this->get(route('admin.blog-v2.show', $p))->assertOk()->assertSee('Bomba A')->assertSee('Historial de cambios')->assertSee('los productos relacionados');
        $this->get(route('admin.blog-v2.edit', $p))->assertOk()->assertSee('data-blx-editor', false);
        $this->get(route('admin.blog-v2.create', ['copy' => $p->id]))->assertOk()->assertSee('Cómo elegir una caldera (copia)')->assertSee('como-elegir-una-caldera-copia');
    }

    public function test_validaciones(): void
    {
        $this->actingAs($this->admin);
        $this->post_('usado');
        $store = fn (array $o) => $this->postJson(route('admin.blog-v2.store'), $this->body($o))->assertStatus(422);
        $store(['title' => ' '])->assertJsonPath('errors.title.0', 'El título es obligatorio.');
        $store(['slug' => 'Usado'])->assertJsonPath('errors.slug.0', 'El slug «usado» ya lo usa otro artículo.');
        $store(['status' => 'scheduled'])->assertJsonPath('errors.published_date.0', 'Un artículo programado necesita fecha de publicación.');
        $store(['status' => 'scheduled', 'published_date' => '2020-01-01'])->assertJsonValidationErrors('published_date');
        $store(['status' => 'published', 'published_date' => now()->addDays(3)->toDateString()])->assertJsonValidationErrors('published_date');
        $store(['status' => 'published', 'cover_image_url' => 'https://example.com/a.jpg'])->assertJsonPath('errors.cover_image_alt.0', 'Para publicar, la imagen de portada necesita texto ALT.');
        $store(['status' => 'published', 'content' => '<p><br></p>'])->assertJsonValidationErrors('content');
        $store(['seo_description' => str_repeat('a', 161)])->assertJsonPath('errors.seo_description.0', 'La meta descripción tiene 161 caracteres; Google muestra hasta 160.');
        $store(['cover_image_url' => 'javascript:alert(1)'])->assertJsonValidationErrors('cover_image_url');
        $store(['author_user_id' => ''])->assertJsonValidationErrors('author_user_id');
        $this->assertSame(1, BlogPost::count());
        $this->postJson(route('admin.blog-v2.store'), $this->body(['seo_description' => str_repeat('á', 160), 'cover_image_url' => 'https://example.com/a.jpg']))->assertOk();
    }

    public function test_cambiar_el_slug_publicado_deja_redireccion(): void
    {
        $this->actingAs($this->admin);
        $p = $this->post_('viejo');
        $this->putJson(route('admin.blog-v2.update', $p), $this->body(['slug' => 'nuevo', 'status' => 'published']))->assertOk();
        $this->get('/blog/viejo')->assertRedirect('/blog/nuevo');
        // De regreso al slug anterior: sin ciclo.
        $this->putJson(route('admin.blog-v2.update', $p), $this->body(['slug' => 'viejo', 'status' => 'published']))->assertOk();
        $this->get('/blog/viejo')->assertOk();
        $this->get('/blog/nuevo')->assertRedirect('/blog/viejo');

        $d = $this->post_('borrador', ['status' => 'draft', 'published_at' => null]);
        $this->putJson(route('admin.blog-v2.update', $d), $this->body(['slug' => 'otro']))->assertOk();
        $this->assertNull(Redirect::resolve('/blog/borrador'));
    }

    public function test_lote(): void
    {
        $this->actingAs($this->admin);
        $cat = BlogCategory::create(['name' => 'Guías', 'slug' => 'guias']);
        $ok = $this->post_('ok', ['status' => 'draft', 'published_at' => null]);
        $sinAlt = $this->post_('sin-alt', ['status' => 'draft', 'cover_image_url' => 'https://example.com/a.jpg']);
        $this->bulk('publish', [$ok->id, $sinAlt->id])->assertOk()->assertJsonPath('done', 1)->assertJsonPath('skipped.0.id', $sinAlt->id);
        $this->assertTrue($ok->fresh()->isPublic());
        $this->assertSame('draft', $sinAlt->fresh()->status);
        $this->bulk('category', [$ok->id, $sinAlt->id], ['category_id' => $cat->id])->assertOk()->assertJsonPath('done', 2);
        $this->bulk('category', [$ok->id], ['category_id' => null])->assertOk();
        $this->assertNull($ok->fresh()->category_id);
        $this->bulk('draft', [$ok->id])->assertOk();
        $this->assertSame('draft', $ok->fresh()->status);
        $this->bulk('borrar-todo', [$ok->id])->assertStatus(422);
    }

    public function test_eliminar_a_papelera_dependencias_y_restaurar(): void
    {
        $this->actingAs($this->admin);
        $this->post_('otro');
        $p = $this->post_('caldera');
        $p->products()->attach($this->makeProduct()->id, ['sort_order' => 0]);
        $deps = $this->postJson(route('admin.blog-v2.dependencies'), ['ids' => [$p->id]])->assertOk()->assertJsonPath('alternative.label', 'Pasar a borrador');
        $this->assertStringContainsString('/blog/caldera redirige a /blog', $deps->json('items.0.warnings.0'));
        $this->assertStringContainsString('1 producto relacionado', $deps->json('items.0.warnings.1'));

        $this->deleteJson(route('admin.blog-v2.destroy'), ['ids' => [$p->id]])->assertOk()->assertJsonPath('deleted', [$p->id]);
        $this->assertSoftDeleted('blog_posts', ['id' => $p->id]);
        $this->assertSame(1, DB::table('blog_post_products')->where('post_id', $p->id)->count());
        $this->get('/blog/caldera')->assertStatus(302)->assertRedirect(route('blog.index'));
        $this->get(route('admin.blog-v2.show', $p->id))->assertOk()->assertSee('En la papelera')->assertSee('Restaurar');
        $this->get(route('admin.blog-v2.edit', $p->id))->assertRedirect(route('admin.blog-v2.show', $p->id));
        $this->postJson(route('admin.blog-v2.store'), $this->body(['slug' => 'caldera']))->assertStatus(422);

        $this->postJson(route('admin.blog-v2.restore', $p->id))->assertOk();
        $this->get('/blog/caldera')->assertOk();
        $this->get(route('admin.blog-v2.show', $p->id))->assertSee('Lo restauró de la papelera')->assertSee('Lo envió a la papelera');
    }

    public function test_lupas(): void
    {
        $this->actingAs($this->admin);
        $id = $this->postJson(route('admin.blog-v2.f4.store', 'categories'), ['name' => 'Ahorro de gas'])->assertOk()->json('row.id');
        $this->assertDatabaseHas('blog_categories', ['id' => $id, 'slug' => 'ahorro-de-gas']);
        $this->postJson(route('admin.blog-v2.f4.store', 'categories'), ['name' => 'Ahorro de gas'])->assertStatus(422);
        $this->putJson(route('admin.blog-v2.f4.update', $id), ['name' => 'Ahorro'])->assertOk();
        $p = $this->post_('uno', ['category_id' => $id]);
        $this->deleteJson(route('admin.blog-v2.f4.destroy', $id))->assertStatus(422);
        $p->update(['category_id' => null]);
        $this->deleteJson(route('admin.blog-v2.f4.destroy', $id))->assertOk();
        $this->postJson(route('admin.blog-v2.f4.store', 'tags'), ['name' => 'Gas LP'])->assertOk();
        $this->postJson('/admin/blog-v2/f4/authors', ['name' => 'X'])->assertStatus(405);
        $x = $this->makeProduct(['name' => 'Bomba 100% cobre']);
        $this->makeProduct(['name' => 'Otra']);
        $this->assertSame([$x->id], array_column($this->getJson(route('admin.blog-v2.f4', ['entity' => 'products', 'q' => '100%']))->assertOk()->json('rows'), 'id'));
        foreach (['categories', 'tags', 'authors'] as $e) {
            $this->getJson(route('admin.blog-v2.f4', $e))->assertOk()->assertJsonStructure(['columns', 'rows', 'meta']);
        }
    }

    public function test_permisos(): void
    {
        $this->assertSame(['create', 'delete', 'edit', 'view'], Permission::where('module', 'blog')->whereIn('action', ['view', 'create', 'edit', 'delete'])->orderBy('action')->pluck('action')->all());
        $this->assertSame(0, DB::table('role_permissions')->whereIn('permission_id', Permission::where('module', 'blog')->pluck('id'))->count(), 'La migración no debe dar acceso a ningún rol.');
        $p = $this->post_('uno');
        $role = Role::create(['name_role' => 'Marketing', 'name_role_es' => 'Marketing']);
        $this->actingAs($this->user($role, 'Sin'));
        $this->getJson(route('admin.blog-v2.data'))->assertForbidden();

        $view = Role::create(['name_role' => 'Lector', 'name_role_es' => 'Lector']);
        $view->permissions()->attach(Permission::where('module', 'blog')->where('action', 'view')->value('id'));
        $this->actingAs($this->user($view, 'Lector'));
        $this->getJson(route('admin.blog-v2.data'))->assertOk();
        $this->get(route('admin.blog-v2.show', $p))->assertOk();
        $this->postJson(route('admin.blog-v2.store'), $this->body())->assertForbidden();
        $this->putJson(route('admin.blog-v2.update', $p), $this->body())->assertForbidden();
        $this->bulk('draft', [$p->id])->assertForbidden();
        $this->deleteJson(route('admin.blog-v2.destroy'), ['ids' => [$p->id]])->assertForbidden();
        $this->postJson(route('admin.blog-v2.f4.store', 'categories'), ['name' => 'X'])->assertForbidden();
        $this->postJson(route('admin.blog-v2.restore', $p->id))->assertForbidden();
    }

    // ---------------------------------------------------------------- saneado

    public function test_saneado_del_cuerpo(): void
    {
        $evil = '<h1>Uno</h1><p onclick="x()" style="position:fixed">Hola <strong>fuerte</strong></p><script>alert(1)</script><img src="x.jpg" onerror="alert(1)" alt="a">'
            . '<a href="javascript:alert(1)">j</a><a href="JaVa&#x09;Script:malo()">k</a><a href="data:text/html,<script>1</script>">d</a><iframe src="https://malo.test"></iframe>'
            . '<svg onload="alert(1)"><circle/></svg><img src="data:image/png;base64,AAAA"><form action="/x"><input name="a"></form><object data="x"></object><style>p{}</style>'
            . '<a href="https://example.com/x">fuera</a><a href="/catalogo">dentro</a><ul><li>v</li></ul><p class="ql-align-center otra">c</p>';
        $h = BlogHtml::clean($evil);
        foreach (['<script', 'alert', 'onclick', 'onerror', 'onload', 'style', 'javascript', 'data:', '<iframe', '<svg', '<form', '<input', '<object', '<h1', 'otra'] as $bad) {
            $this->assertStringNotContainsStringIgnoringCase($bad, $h);
        }
        // La tabulación dentro de «javascript:» queda como ruta relativa inofensiva: ningún enlace conserva otro esquema.
        preg_match_all('~(?:href|src)="([^"]*)"~', $h, $urls);
        foreach ($urls[1] as $u) {
            $this->assertDoesNotMatchRegularExpression('~^(?!https?:)[^/?#]*:~i', html_entity_decode($u));
        }
        $this->assertStringContainsString('<h2>Uno</h2>', $h);
        $this->assertStringContainsString('<strong>fuerte</strong>', $h);
        $this->assertStringContainsString('<ul><li>v</li></ul>', $h);
        $this->assertStringContainsString('class="ql-align-center"', $h);
        $this->assertStringContainsString('<a href="/catalogo">dentro</a>', $h);
        $this->assertMatchesRegularExpression('~<a href="https://example.com/x"[^>]*target="_blank"[^>]*noopener~', $h);
        $this->assertSame($h, BlogHtml::clean($h), 'Sanear dos veces no debe cambiar nada.');
        $this->assertSame('', BlogHtml::clean('<p><br></p>'));

        // También al guardar desde el panel y al pintarlo en el sitio.
        $this->actingAs($this->admin);
        $this->postJson(route('admin.blog-v2.store'), $this->body(['content' => $evil, 'title' => 'A </script><b>x', 'slug' => 'malo', 'status' => 'published']))->assertOk();
        $this->assertSame($h, BlogPost::where('slug', 'malo')->value('content'));
        $html = $this->get('/blog/malo')->assertOk()->getContent();
        $this->assertStringNotContainsString('A </script><b>x', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
    }

    // ---------------------------------------------------------------- sitio

    public function test_visibilidad_publica(): void
    {
        $this->get('/blog')->assertNotFound();
        $this->post_('borrador', ['status' => 'draft']);
        $this->post_('revision', ['status' => 'review']);
        $this->post_('futuro', ['status' => 'scheduled', 'published_at' => now()->addDay()]);
        $this->post_('borrador-tirado', ['status' => 'draft'])->delete();
        $this->post_('publico-tirado')->delete();
        $this->get('/blog')->assertNotFound();
        foreach (['borrador', 'revision', 'futuro', 'borrador-tirado', 'publico-tirado', 'no-existe'] as $s) {
            $this->get('/blog/' . $s)->assertNotFound();
        }
        $this->travel(2)->days();
        $this->get('/blog')->assertOk()->assertSee('Futuro')->assertDontSee('Revision')->assertDontSee('Publico-tirado');
        $this->get('/blog/futuro')->assertOk();
        $this->get('/blog/publico-tirado')->assertRedirect(route('blog.index'));
        $this->get('/blog/borrador-tirado')->assertNotFound();
    }

    public function test_listado_con_categorias_y_paginacion(): void
    {
        $cat = BlogCategory::create(['name' => 'Guías', 'slug' => 'guias']);
        BlogCategory::create(['name' => 'Vacía', 'slug' => 'vacia']);
        foreach (range(1, 13) as $i) {
            $this->post_('art-' . $i, ['category_id' => $i === 1 ? $cat->id : null, 'published_at' => now()->subDays($i)]);
        }
        $this->get('/blog')->assertOk()->assertSee('Art-1')->assertDontSee('Art-13')->assertDontSee('Vacía')->assertSee('<link rel="canonical" href="' . route('blog.index') . '"', false);
        $this->get('/blog?page=2')->assertOk()->assertSee('Art-13');
        $this->get('/blog?page=9')->assertNotFound();
        $this->get('/blog?categoria=guias')->assertOk()->assertSee('Art-1')->assertDontSee('Art-2');
        $this->get('/blog?categoria=vacia')->assertNotFound();
        $this->get('/blog?categoria[]=x')->assertNotFound();
    }

    public function test_metadatos_y_productos(): void
    {
        $si = $this->makeProduct(['name' => 'Bomba visible']);
        $no = $this->makeProduct(['name' => 'Bomba oculta', 'publish_on_website' => false]);
        $p = $this->post_('guia', ['title' => 'Guía', 'seo_title' => 'Título SEO', 'seo_description' => 'Meta de la guía', 'cover_image_url' => 'https://example.com/a.jpg', 'cover_image_alt' => 'Una caldera']);
        $p->products()->attach([$si->id => ['sort_order' => 0], $no->id => ['sort_order' => 1]]);
        $html = $this->get('/blog/guia')->assertOk()->assertSee('Bomba visible')->assertDontSee('Bomba oculta')->assertSee('<title>Título SEO</title>', false)
            ->assertSee('<meta name="description" content="Meta de la guía"', false)->assertSee('<link rel="canonical" href="' . route('blog.show', 'guia') . '"', false)
            ->assertSee('content="https://example.com/a.jpg"', false)->assertSee('alt="Una caldera"', false)->getContent();
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m);
        $article = collect($m[1])->map(fn ($j) => json_decode($j, true, 32, JSON_THROW_ON_ERROR))->firstWhere('@type', 'Article');
        $this->assertSame('Guía', $article['headline']);
        preg_match('~<nav class="collection-breadcrumb".*?</nav>~s', $html, $nav);
        $this->assertSame('Inicio › Blog › Guía', BlogHtml::text($nav[0]));
        $this->assertSame('Admin Test', $article['author']['name']);
        $this->assertSame(['https://example.com/a.jpg'], $article['image']);
    }

    public function test_visitas(): void
    {
        $p = $this->post_('guia');
        $stamp = $p->fresh()->updated_at;
        $this->travel(5)->minutes();
        $this->get('/blog/guia', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->assertOk();
        $this->assertSame(0, $p->fresh()->views_count);
        $this->get('/blog/guia', self::UA)->assertOk();
        $this->withSession(['blog_seen' => [$p->id]])->get('/blog/guia', self::UA)->assertOk();
        $this->assertSame(1, $p->fresh()->views_count);
        $this->withSession(['blog_seen' => []])->get('/blog/guia', self::UA)->assertOk();
        $this->actingAs($this->admin)->withSession(['blog_seen' => []])->get('/blog/guia', self::UA)->assertOk();
        $this->assertSame(2, $p->fresh()->views_count);
        $this->assertSame(2, (int) DB::table('blog_post_daily_views')->where('post_id', $p->id)->where('day', now()->toDateString())->value('views'));
        $this->assertEquals($stamp, $p->fresh()->updated_at);
    }

    public function test_sitemap(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/blog');
        $this->post_('publico');
        $this->post_('futuro', ['status' => 'scheduled', 'published_at' => now()->addDay()]);
        $this->post_('oculto', ['status' => 'draft']);
        $this->post_('tirado')->delete();
        $this->get('/sitemap.xml')->assertOk()->assertSee(route('blog.index') . '<', false)->assertSee('/blog/publico')
            ->assertDontSee('/blog/futuro')->assertDontSee('/blog/oculto')->assertDontSee('/blog/tirado');
    }

    public function test_redireccion_existente_de_blog_se_respeta_sin_articulos(): void
    {
        Redirect::record('/blog', '/catalogo');
        Redirect::record('/blog/entrada-vieja', '/catalogo');
        $this->get('/blog')->assertRedirect('/catalogo');
        $this->get('/blog/entrada-vieja')->assertRedirect('/catalogo');
        $this->post_('nuevo');
        $this->get('/blog')->assertOk();
        $this->get('/blog/entrada-vieja')->assertRedirect('/catalogo');
    }

    /** Último a propósito: cambia el esquema (en MySQL, el DDL cierra la transacción) y lo deja como estaba. */
    public function test_zz_migracion_reversible_e_idempotente_y_sitio_sin_ella(): void
    {
        $trash = $this->post_('tirado');
        $trash->delete();
        $ids = [$trash->id, $this->post_('publico')->id];
        $m = require database_path('migrations/2026_12_27_200000_complete_blog_tables.php');
        try {
            $m->down();
            BlogPost::forgetReady();
            $this->assertFalse(Schema::hasColumn('blog_posts', 'deleted_at'));
            $this->assertFalse(Schema::hasTable('blog_post_products'));
            $this->assertSame('draft', DB::table('blog_posts')->where('id', $trash->id)->value('status'));
            $this->get('/blog')->assertNotFound();
            $this->get('/blog/publico')->assertNotFound();
            $this->get('/sitemap.xml')->assertOk()->assertDontSee('/blog');
        } finally {
            $m->up();
            $m->up();
            BlogPost::forgetReady();
        }
        $this->assertTrue(Schema::hasColumns('blog_posts', ['cover_image_alt', 'views_count', 'deleted_at']));
        $this->assertTrue(Schema::hasTable('blog_post_daily_views'));
        $this->get('/blog/publico')->assertOk();
        DB::table('blog_posts')->whereIn('id', $ids)->delete();
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = false;
    }
}
