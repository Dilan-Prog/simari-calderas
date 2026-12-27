<?php

namespace App\Http\Controllers\Backend\ServicePagesV2;

use App\Http\Controllers\Controller;
use App\Models\ServicePage;
use App\Support\InternalLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Páginas de servicio v2 — Eliminar (definitivo). Nada la bloquea: avisa de lo que se borra y de lo que pierde el vínculo,
 * pide escribir el slug (una sola fila) y ofrece desactivarla. Las reseñas quedan sin servicio (ServicePage::deleting).
 */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $all = ServicePage::whereIn('id', $this->ids($request))->with('parent')->withCount(['images', 'sections', 'children'])->orderBy('name')->get();
        $one = $all->count() === 1 ? $all->first() : null;
        $counts = ServiceReviews::counts();

        return response()->json([
            'items' => $all->map(fn (ServicePage $p) => [
                'id' => $p->id,
                'label' => $p->name . ' · ' . $p->publicPath(),
                'meta' => $p->is_active ? 'Activa' : 'Inactiva',
                'blockers' => [],
                'warnings' => $this->warnings($p, (int) ($counts[$p->id] ?? 0), $all->count() <= 20),
            ])->values(),
            'note' => 'Se borran la página, sus bloques y su galería; las reseñas quedan sin servicio. Si es una categoría, sus servicios hijos no se borran: quedan sin padre y el sistema crea redirecciones para sus URLs. Queda registrado en Auditoría.',
            'confirm' => $one?->slug,
            'alternative' => $one && $one->is_active && \App\Support\LogisticsV2\Grid::can('service-pages', 'edit') ? [
                'label' => 'Desactivar en su lugar (deja de ser pública sin perder reseñas ni galería)', 'url' => route('admin.service-pages-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]],
                'message' => 'Página desactivada: deja de ser pública y conserva sus reseñas y su galería.',
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        // Primero los servicios: si también se borra su categoría, no se crean redirecciones hacia páginas que ya no existen.
        $all = ServicePage::whereIn('id', $this->ids($request))->get()->sortBy(fn ($p) => $p->page_type === ServicePage::TYPE_SERVICE ? 0 : 1)->values();
        if ($all->count() === 1 && mb_strtolower(trim((string) $request->input('confirm'))) !== mb_strtolower($all->first()->slug)) {
            return response()->json(['message' => 'Escribe el slug «' . $all->first()->slug . '» para confirmar.', 'errors' => ['confirm' => ['Escribe el slug para confirmar.']]], 422);
        }
        DB::transaction(fn () => $all->each(fn (ServicePage $p) => $p->delete()));
        $n = $all->count();

        return response()->json(['ok' => true, 'deleted' => $all->modelKeys(), 'skipped' => [], 'message' => $n === 1 ? 'Página de servicio eliminada.' : $n . ' páginas de servicio eliminadas.']);
    }

    private function warnings(ServicePage $p, int $reviews, bool $links): array
    {
        $out = [];
        if ($p->children_count) {
            $out[] = $p->children_count === 1
                ? 'Su servicio hijo no se borra: queda sin categoría y su URL anterior redirige a la nueva'
                : 'Sus ' . $p->children_count . ' servicios hijos no se borran: quedan sin categoría y sus URLs anteriores redirigen a las nuevas';
        }
        if ($reviews) {
            $out[] = $reviews === 1 ? 'Su reseña queda sin servicio: no se borra y se puede asociar a otro'
                : 'Sus ' . $reviews . ' reseñas quedan sin servicio: no se borran y se pueden asociar a otro';
        }
        if ($p->images_count) {
            $out[] = self::n($p->images_count, 'imagen de su galería se quita', 'imágenes de su galería se quitan');
        }
        if ($p->sections_count) {
            $out[] = self::n($p->sections_count, 'bloque del editor en vivo se borra', 'bloques del editor en vivo se borran');
        }
        $quotes = DB::table('quote_items')->where('service_page_id', $p->id)->count();
        if ($quotes) {
            $out[] = self::n($quotes, 'partida de cotización que cita este servicio conserva su texto pero pierde el vínculo', 'partidas de cotización que citan este servicio conservan su texto pero pierden el vínculo');
        }
        $docs = DB::table('quotes')->where('service_page_id', $p->id)->count() + DB::table('services')->where('service_page_id', $p->id)->count() + DB::table('service_reports')->where('service_page_id', $p->id)->count();
        if ($docs) {
            $out[] = self::n($docs, 'documento (cotización, servicio técnico o reporte) queda sin este servicio web', 'documentos (cotizaciones, servicios técnicos y reportes) quedan sin este servicio web');
        }
        $url = $p->publicPath();
        $found = $links ? InternalLinks::find($url) : ['links' => 0, 'items' => []];
        $where = collect($found['items'])->take(3)->map(fn ($i) => $i['type'] . ' «' . $i['name'] . '»')->implode(', ');
        $out[] = ($p->page_type === ServicePage::TYPE_HUB ? $url . ' seguirá existiendo, pero solo con la lista de categorías' : $url . ' dejará de existir (404)')
            . ($found['links'] ? ': ' . self::n($found['links'], 'enlace del sitio apunta', 'enlaces del sitio apuntan') . ' aquí (' . $where . (count($found['items']) > 3 ? '…' : '') . ')' : '');

        return $out;
    }

    private static function n(int $n, string $one, string $many): string
    {
        return $n . ' ' . ($n === 1 ? $one : $many);
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
