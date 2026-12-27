<?php

namespace App\Http\Controllers\Backend\BlogV2;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Support\InternalLinks;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Blog v2 — Eliminar (a la papelera, con lo que se afecta de verdad y «Pasar a borrador» como alternativa) y Restaurar. */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $all = BlogPost::withTrashed()->whereIn('id', $this->ids($request))->withCount('products')->orderBy('title')->get();
        $one = $all->count() === 1 ? $all->first() : null;
        $left = BlogPost::public()->whereNotIn('id', $all->modelKeys())->exists();

        return response()->json([
            'items' => $all->map(fn (BlogPost $p) => [
                'id' => $p->id,
                'label' => $p->title,
                'meta' => $p->trashed() ? 'En la papelera' : BlogPost::STATUSES[$p->shownStatus()][0],
                'blockers' => $p->trashed() ? ['ya está en la papelera'] : [],
                'warnings' => $p->trashed() ? [] : $this->warnings($p, $left, $all->count() <= 20),
            ])->values(),
            'note' => 'Se puede restaurar desde la variante «Papelera». Queda registrado en Auditoría.',
            'alternative' => $one && ! $one->trashed() && $one->status !== 'draft' && Grid::can('blog', 'edit') ? [
                'label' => 'Pasar a borrador', 'url' => route('admin.blog-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'draft', 'ids' => [$one->id]],
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $all = BlogPost::whereIn('id', $this->ids($request))->get();
        DB::transaction(fn () => $all->each(fn (BlogPost $p) => $p->delete()));
        $n = $all->count();

        return response()->json([
            'ok' => true, 'deleted' => $all->modelKeys(), 'skipped' => [],
            'message' => $n === 1 ? 'Artículo enviado a la papelera.' : $n . ' artículos enviados a la papelera.',
        ]);
    }

    public function restore(int $id): JsonResponse
    {
        $p = BlogPost::onlyTrashed()->findOrFail($id);
        $p->restore();

        return response()->json([
            'ok' => true,
            'message' => 'Artículo restaurado: ' . ($p->isPublic() ? 'vuelve a ser público en /blog/' . $p->slug : 'quedó como ' . mb_strtolower(BlogPost::STATUSES[$p->shownStatus()][0])) . '.',
            'redirect' => route('admin.blog-v2.show', $p->id),
        ]);
    }

    private function warnings(BlogPost $p, bool $left, bool $links): array
    {
        $url = '/blog/' . $p->slug;
        $n = fn (int $k, string $one, string $many) => number_format($k) . ' ' . ($k === 1 ? $one : $many);
        $out = [$p->isPublic()
            ? $url . ($left ? ' redirige a /blog' : ' y /blog responderán 404: es lo último publicado') . ' (' . $n($p->views_count, 'visita', 'visitas') . ')'
            : 'No es público: ' . $url . ' ya responde 404'];
        if ($p->products_count) {
            $out[] = $n($p->products_count, 'producto relacionado: no se borra', 'productos relacionados: no se borran');
        }
        if ($links && ($found = InternalLinks::find($url))['links']) {
            $where = collect($found['items'])->take(3)->map(fn ($i) => $i['type'] . ' «' . $i['name'] . '»')->implode(', ');
            $out[] = $n($found['links'], 'enlace del sitio apunta', 'enlaces del sitio apuntan') . ' aquí (' . $where . (count($found['items']) > 3 ? '…' : '') . ')';
        }

        return $out;
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
