<?php

namespace App\Http\Controllers\Frontend\Shop;

use App\Http\Controllers\Controller;
use App\Support\Brochures\Brochure;
use App\Support\Brochures\Canvas;
use Illuminate\Http\Request;

/** Folletos por marca: página con las portadas, hojas para el visor y PDF. Ver App\Support\Brochures\Brochure. */
class BrochureController extends Controller
{
    public function index(Request $request, ?string $slug = null)
    {
        $ready = Brochure::ready();
        abort_if($slug !== null && !$ready->contains(fn (Brochure $b) => $b::slug() === $slug), 404);

        return view('frontend.shop.folletos.index', [
            'folletos' => $ready->map(fn (Brochure $b) => $b->card())->all(),
            'proximos' => Brochure::upcoming(),
            'css' => $ready->first()?->css() ?? '',
            'abierto' => $slug,
            'pagina' => max(1, (int) $request->query('pagina', 1)),
        ]);
    }

    public function pages(string $slug)
    {
        $b = Brochure::find($slug) ?? abort(404);

        return response()->json([
            'slug' => $slug, 'title' => $b->title(), 'css' => $b->css(), 'pages' => $b->pages(), 'text' => $b->texts(), 'version' => $b->signature(),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function pdf(string $slug)
    {
        $b = Brochure::find($slug) ?? abort(404);

        return response()->download($b->pdf(), $b->filename(), ['Content-Type' => 'application/pdf', 'X-Robots-Tag' => 'noindex']);
    }

    /** Fotos ya preparadas de las hojas; el nombre es una huella, así que nunca cambian de contenido. */
    public function image(string $file)
    {
        $path = Canvas::dir('img') . '/' . $file;
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=31536000, immutable']);
    }
}
