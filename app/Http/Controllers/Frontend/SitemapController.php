<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Products;
use App\Models\ServicePage;
use App\Support\Seo\GlobalSeo;
use Carbon\Carbon;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

class SitemapController extends Controller
{
    public function index()
    {
        return self::build()->toResponse(request());
    }

    /** El sitemap completo; SEO Global lo usa para contar las URLs reales. */
    public static function build(): Sitemap
    {
        $sitemap = Sitemap::create();

        $hoy = Carbon::parse('2026-03-30');
        $legal = Carbon::parse('2026-01-01');

        // Páginas estáticas
        $sitemap->add(Url::create('/')->setPriority(1.0)->setChangeFrequency('weekly')->setLastModificationDate($hoy));
        $sitemap->add(Url::create('/nosotros')->setPriority(0.5)->setChangeFrequency('yearly')->setLastModificationDate($hoy));
        $sitemap->add(Url::create('/folletos')->setPriority(0.6)->setChangeFrequency('weekly')->setLastModificationDate(now()));
        $sitemap->add(Url::create('/aviso-privacidad')->setPriority(0.3)->setChangeFrequency('yearly')->setLastModificationDate($legal));
        $sitemap->add(Url::create('/terminos-condiciones')->setPriority(0.3)->setChangeFrequency('yearly')->setLastModificationDate($legal));

        // ── Rutas dinámicas del e-commerce ──

        // Catálogo (raíz del listado de productos)
        $ultimoProductoPublicado = Products::where('is_active', true)
            ->where('publish_on_website', true)
            ->max('updated_at');
        $sitemap->add(
            Url::create(route('catalog.index'))
                ->setPriority(0.9)
                ->setChangeFrequency('daily')
                ->setLastModificationDate($ultimoProductoPublicado ? Carbon::parse($ultimoProductoPublicado) : now())
        );

        // Colecciones (páginas SEO /coleccion/{slug})
        foreach (Collection::where('is_active', true)->get(['slug', 'updated_at']) as $collection) {
            $sitemap->add(
                Url::create(route('collection.show', $collection->slug))
                    ->setPriority(0.8)
                    ->setChangeFrequency('weekly')
                    ->setLastModificationDate($collection->updated_at ?? now())
            );
        }

        // Categorías del catálogo
        foreach (Category::where('is_active', true)->get(['slug', 'updated_at']) as $category) {
            $sitemap->add(
                Url::create(route('catalog.category', $category->slug))
                    ->setPriority(0.8)
                    ->setChangeFrequency('weekly')
                    ->setLastModificationDate($category->updated_at ?? now())
            );
        }

        // Productos publicados
        foreach (Products::where('is_active', true)->where('publish_on_website', true)->get(['slug', 'updated_at']) as $product) {
            $sitemap->add(
                Url::create(route('product.show', $product->slug))
                    ->setPriority(0.7)
                    ->setChangeFrequency('weekly')
                    ->setLastModificationDate($product->updated_at ?? now())
            );
        }

        // Páginas de Servicio (hub /servicios, categorías y servicios hoja).
        // whereNull('canonical_url'): una página con canonical_url apunta a
        // OTRA URL como su versión canónica (ver ServicePageController::
        // update, es_canonical desmarcado) -- listarla aquí duplicaría
        // contenido canónico hacia otra parte, mismo criterio que Google
        // recomienda para sitemaps.
        foreach (ServicePage::where('is_active', true)->whereNull('canonical_url')->get(['id', 'slug', 'page_type', 'parent_id', 'updated_at']) as $page) {
            $sitemap->add(
                Url::create(url($page->publicPath()))
                    ->setPriority($page->page_type === ServicePage::TYPE_SERVICE ? 0.7 : 0.8)
                    ->setChangeFrequency('weekly')
                    ->setLastModificationDate($page->updated_at ?? now())
            );
        }

        // Blog: solo lo que ya es público (App\Models\BlogPost::scopePublic). Sin artículos, /blog es 404 y no se lista.
        $posts = BlogPost::ready() ? BlogPost::public()->orderByDesc('published_at')->get(['slug', 'published_at', 'updated_at']) : collect();
        $modified = fn (BlogPost $p) => $p->updated_at > $p->published_at ? $p->updated_at : $p->published_at;
        if ($posts->isNotEmpty()) {
            $sitemap->add(Url::create(route('blog.index'))->setPriority(0.6)->setChangeFrequency('weekly')->setLastModificationDate($posts->map($modified)->max()));
        }
        foreach ($posts as $post) {
            $sitemap->add(Url::create(route('blog.show', $post->slug))->setPriority(0.6)->setChangeFrequency('monthly')->setLastModificationDate($modified($post)));
        }

        // Dominio canónico de SEO Global (sin configurar, las URLs quedan como están).
        if (GlobalSeo::get('canonical_domain') !== '') {
            foreach ($sitemap->getTags() as $tag) {
                $tag->setUrl(GlobalSeo::canonicalUrl(url($tag->url)));
            }
        }

        return $sitemap;
    }
}
