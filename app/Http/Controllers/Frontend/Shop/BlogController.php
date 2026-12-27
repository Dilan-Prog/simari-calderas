<?php

namespace App\Http\Controllers\Frontend\Shop;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Redirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Blog público (/blog y /blog/{slug}). Solo muestra lo que BlogPost::scopePublic deja ver; sin artículos publicados
 * (o sin la migración del blog) /blog responde 404, como antes de que existiera.
 */
class BlogController extends Controller
{
    private const PER_PAGE = 12;

    /** Robots, vistas previas de enlaces y herramientas: no cuentan como visita. */
    private const BOTS = '/bot|crawl|spider|slurp|scan|monitor|preview|fetch|facebookexternalhit|whatsapp|telegram|lighthouse|pagespeed|headless|phantom|python|curl|wget|java\/|okhttp|go-http|axios|node|libwww|httpclient|postman/i';

    public function index(Request $request)
    {
        if (! BlogPost::ready() || ! BlogPost::public()->exists()) {
            return $this->missing($request);
        }
        $categories = BlogCategory::whereHas('posts', fn ($q) => $q->public())->withCount(['posts' => fn ($q) => $q->public()])->orderBy('name')->get();
        $slug = $request->query('categoria');
        $category = null;
        if ($slug !== null && $slug !== '') {
            $category = is_string($slug) ? $categories->firstWhere('slug', $slug) : null;
            abort_unless($category, 404);
        }
        $posts = BlogPost::public()->with(['category:id,name,slug'])
            ->when($category, fn ($q) => $q->where('category_id', $category->id))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE)->appends($category ? ['categoria' => $category->slug] : []);
        abort_if($posts->isEmpty(), 404);

        return view('frontend.shop.blog.index', compact('posts', 'categories', 'category'));
    }

    public function show(Request $request, string $slug)
    {
        if (! BlogPost::ready()) {
            return $this->missing($request);
        }
        $post = BlogPost::withTrashed()->where('slug', $slug)->with(['category', 'author:id,first_name,last_name', 'tags'])->first();
        if (! $post) {
            return $this->missing($request);
        }
        // Borradores, en revisión y programados a futuro: 404, también si están en la papelera.
        abort_unless($post->isPublic(), 404);
        if ($post->trashed()) {
            // 302 y no 301: se puede restaurar y el navegador recordaría un 301. Sin nada publicado, /blog tampoco existe.
            abort_unless(BlogPost::public()->exists(), 404);

            return redirect()->route('blog.index');
        }
        $this->countView($request, $post);

        $related = $post->products()->where('is_active', true)->where('publish_on_website', true)->with('images')->get();
        $more = BlogPost::public()->where('id', '!=', $post->id)->with('category:id,name,slug')
            ->when($post->category_id, fn ($q) => $q->orderByRaw('category_id = ? desc', [$post->category_id]))
            ->orderByDesc('published_at')->limit(3)->get();

        return view('frontend.shop.blog.show', compact('post', 'related', 'more'));
    }

    /** Una visita por sesión del navegador; ni robots conocidos ni personal con sesión del panel. */
    private function countView(Request $request, BlogPost $post): void
    {
        $agent = (string) $request->userAgent();
        if (! $request->isMethod('GET') || $agent === '' || preg_match(self::BOTS, $agent) || Auth::guard('web')->check()) {
            return;
        }
        $seen = (array) $request->session()->get('blog_seen', []);
        if (in_array($post->id, $seen, true)) {
            return;
        }
        $request->session()->put('blog_seen', array_slice([...$seen, $post->id], -100));
        rescue(fn () => $post->countView()); // contar nunca debe tirar la página
    }

    /** Sin artículo: la redirección guardada para esa URL, si existe; si no, 404. */
    private function missing(Request $request)
    {
        if ($redirect = Redirect::resolve($request->path())) {
            return redirect($redirect->new_path, $redirect->status_code);
        }
        abort(404);
    }
}
