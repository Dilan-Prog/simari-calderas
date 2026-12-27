<?php

namespace App\Http\Controllers\Backend\ServicePagesV2;

use App\Http\Controllers\Controller;
use App\Models\ServicePage;
use App\Models\ServicePageReview;
use App\Models\ServiceRating;
use App\Services\ServiceReviewLinker;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Páginas de servicio v2 — pestaña «Rating y reseñas»: hoja de reseñas asociadas (mostrar u ocultar, quitar del servicio,
 * orden) y ventana «Asociar reseñas». Todo se guarda al momento con ServiceReviewLinker. Un id negativo es una respuesta
 * de encuesta que todavía no tiene reseña pública (ver ServiceReviews).
 */
class ReviewsController extends Controller
{
    /** Tope de filas de la ventana «Asociar reseñas» (las más recientes). */
    private const POOL = 1000;

    public function __construct(private ServiceReviewLinker $linker)
    {
    }

    public function index(Request $request, ServicePage $servicePage): JsonResponse
    {
        $rows = ServiceReviews::of($servicePage);
        $stat = ServiceReviews::stat($servicePage, $rows);
        $rows = Grid::filterColumns($rows, self::columns(), $request);
        $rows = Grid::sort($rows, $request, ['who' => 'who', 'city' => 'city', 'stars' => 'stars', 'text' => 'text', 'date' => 'date_iso', 'src' => 'src_label', 'folio' => 'folio', 'vis' => 'vis_label']);

        return Grid::respond($rows, $request, self::summary($servicePage, $stat));
    }

    public static function columns(): array
    {
        return Grid::columns([
            ['key' => 'who', 'label' => 'Cliente', 'type' => 'text', 'width' => 190, 'frozen' => true, 'bold' => true],
            ['key' => 'city', 'label' => 'Ciudad', 'type' => 'text', 'width' => 130],
            ['key' => 'stars', 'label' => 'Calificación', 'type' => 'int', 'width' => 100, 'render' => 'stars'],
            ['key' => 'text', 'label' => 'Comentario', 'type' => 'text', 'width' => 340, 'titleKey' => 'text'],
            ['key' => 'date', 'label' => 'Fecha', 'type' => 'text', 'width' => 95],
            ['key' => 'src', 'label' => 'Origen', 'type' => 'enum', 'width' => 90, 'render' => 'pill', 'options' => [['value' => 'enc', 'label' => 'Encuesta'], ['value' => 'man', 'label' => 'Manual']]],
            ['key' => 'folio', 'label' => 'Folio', 'type' => 'text', 'width' => 120, 'mono' => true],
            ['key' => 'vis', 'label' => 'En el sitio', 'type' => 'enum', 'width' => 95, 'render' => 'pill', 'options' => [['value' => 'on', 'label' => 'Visible'], ['value' => 'off', 'label' => 'Oculta']]],
        ]);
    }

    /** Reseñas que se pueden asociar: las que no son de esta página, publicadas o no. */
    public function available(ServicePage $servicePage): JsonResponse
    {
        $other = fn ($q) => $q->where(fn ($w) => $w->whereNull('service_page_id')->orWhere('service_page_id', '!=', $servicePage->id));
        $reviews = $other(ServicePageReview::query())->with('serviceRating.report:id,report_number')->orderByDesc('review_date')->orderByDesc('id')->limit(self::POOL + 1)->get();
        $ratings = $other(ServiceReviews::unpublished())->with('report:id,report_number')->orderByDesc('submitted_at')->orderByDesc('id')->limit(self::POOL + 1)->get();
        $rows = $reviews->toBase()->map(fn ($r) => ServiceReviews::reviewRow($r))->concat($ratings->toBase()->map(fn ($r) => ServiceReviews::ratingRow($r)))
            ->sortByDesc('date_iso')->values();
        $names = ServicePage::whereIn('id', $rows->pluck('page_id')->filter()->unique())->pluck('name', 'id');

        return response()->json([
            'rows' => $rows->take(self::POOL)->map(fn ($r) => [
                'id' => $r['id'], 'who' => $r['who'], 'city' => $r['city'], 'stars' => $r['stars'], 'text' => $r['text'], 'date' => $r['date'], 'src' => $r['src_label'],
                'folio' => $r['folio'], 'page_id' => $r['page_id'], 'page' => $r['page_id'] ? ($names[$r['page_id']] ?? '—') : 'Sin servicio',
            ])->values(),
            'more' => $rows->count() > self::POOL,
        ]);
    }

    public function attach(Request $request, ServicePage $servicePage): JsonResponse
    {
        [$reviews, $ratings] = $this->ids($request);
        $n = $this->linker->attach($servicePage, $reviews, $ratings, $request->user());
        if (! $n) {
            return response()->json(['message' => 'No se asoció ninguna reseña: ya eran de este servicio o dejaron de existir.'], 422);
        }

        return $this->done($servicePage, ($n === 1 ? '1 reseña asociada' : $n . ' reseñas asociadas') . ' a «' . $servicePage->name . '»' . $this->where($servicePage, $n));
    }

    public function detach(Request $request, ServicePage $servicePage): JsonResponse
    {
        [$reviews, $ratings] = $this->own($request, $servicePage);
        DB::transaction(function () use ($reviews, $ratings) {
            $reviews->each(fn ($r) => $this->linker->detach($r));
            $ratings->each(fn ($r) => $this->linker->detachRating($r));
        });
        $all = $reviews->toBase()->concat($ratings);

        return $this->done($servicePage, $all->count() === 1
            ? 'Reseña de ' . $all->first()->customer_name . ': quedó sin servicio. La puedes asociar otra vez'
            : $all->count() . ' reseñas quedaron sin servicio. Las puedes asociar otra vez');
    }

    /** Mostrar u ocultar. Mostrar una respuesta de encuesta sin publicar la publica. */
    public function visibility(Request $request, ServicePage $servicePage): JsonResponse
    {
        $on = $request->validate(['visible' => ['required', 'boolean']])['visible'];
        [$reviews, $ratings] = $this->own($request, $servicePage);
        DB::transaction(function () use ($reviews, $ratings, $servicePage, $on, $request) {
            $reviews->each(fn ($r) => $this->linker->setVisible($r, (bool) $on));
            if ($on && $ratings->isNotEmpty()) {
                $this->linker->attach($servicePage, [], $ratings->modelKeys(), $request->user());
            }
        });
        $all = $reviews->toBase()->concat($ratings);
        $n = $all->count();
        $who = $n === 1 ? 'Reseña de ' . $all->first()->customer_name : $n . ' reseñas';

        return $this->done($servicePage, $on ? $who . ($this->shown($servicePage) ? ($n === 1 ? ': ya se ve en el sitio' : ': ya se ven en el sitio') : ($n === 1 ? ': visible' : ': visibles') . $this->where($servicePage, $n))
            : $who . ($n === 1 ? ': ya no se ve en el sitio' : ': ya no se ven en el sitio'));
    }

    public function reorder(Request $request, ServicePage $servicePage): JsonResponse
    {
        $order = array_map('intval', $request->validate(['order' => ['required', 'array', 'min:1', 'max:5000'], 'order.*' => ['integer', 'distinct']])['order']);

        return DB::transaction(function () use ($servicePage, $order) {
            $reviews = ServicePageReview::where('service_page_id', $servicePage->id)->lockForUpdate()->get()->keyBy('id');
            if (count($order) !== $reviews->count() || $reviews->keys()->diff($order)->isNotEmpty()) {
                return response()->json(['message' => 'La lista de reseñas cambió mientras la ordenabas. Actualiza y vuelve a intentar.'], 422);
            }
            foreach ($order as $i => $id) {
                if ((int) $reviews[$id]->sort_order !== $i) {
                    $reviews[$id]->update(['sort_order' => $i]);
                }
            }

            return $this->done($servicePage, 'Orden de las reseñas guardado');
        });
    }

    /** Datos de la sección «Rating del servicio» que se repintan después de cada cambio. */
    public static function summary(ServicePage $page, array $stat): array
    {
        return [
            'stat' => view('admin.service-pages-v2._rating', ['s' => $stat])->render(),
            'count' => $stat['all'],
            'average' => $page->isAutoRating() ? ($stat['average'] === null ? '—' : number_format($stat['average'], 1) . ' ★') : null,
        ];
    }

    private function done(ServicePage $page, string $message): JsonResponse
    {
        return response()->json(['ok' => true, 'message' => $message] + self::summary($page, ServiceReviews::stat($page, ServiceReviews::of($page))));
    }

    /** ¿La página pública enseña hoy sus reseñas visibles? */
    private function shown(ServicePage $page): bool
    {
        $block = $page->sections()->where('type', 'rating_reviews')->where('is_active', true)->first();

        return $page->is_active && $block && ($block->config['mode'] ?? 'auto') !== 'selected';
    }

    /** « · ya se ven en el sitio», o qué falta para que se vean. */
    private function where(ServicePage $page, int $n): string
    {
        if ($this->shown($page)) {
            return $n === 1 ? ' · ya se ve en el sitio' : ' · ya se ven en el sitio';
        }
        if (! $page->is_active) {
            return ' · se verán cuando actives la página';
        }

        return $page->sections()->where('type', 'rating_reviews')->where('is_active', true)->exists()
            ? ' · el bloque «Rating y reseñas» muestra solo las elegidas en el editor en vivo'
            : ' · agrega el bloque «Rating y reseñas» en el editor en vivo para que se vean';
    }

    /** @return array{0: int[], 1: int[]} ids de reseñas e ids de respuestas de encuesta */
    private function ids(Request $request): array
    {
        $ids = collect($request->validate(['ids' => ['required', 'array', 'min:1', 'max:' . self::POOL], 'ids.*' => ['integer', 'not_in:0']], ['ids.required' => 'Elige al menos una reseña.'])['ids'])->map(fn ($i) => (int) $i)->unique();

        return [$ids->filter(fn ($i) => $i > 0)->values()->all(), $ids->filter(fn ($i) => $i < 0)->map(fn ($i) => -$i)->values()->all()];
    }

    /** Las elegidas que de verdad son de esta página. */
    private function own(Request $request, ServicePage $page): array
    {
        [$reviews, $ratings] = $this->ids($request);
        $out = [
            ServicePageReview::where('service_page_id', $page->id)->whereIn('id', $reviews)->get(),
            ServiceRating::submitted()->whereNotNull('rating')->where('service_page_id', $page->id)->whereIn('id', $ratings)->get(),
        ];
        abort_if($out[0]->isEmpty() && $out[1]->isEmpty(), 404, 'Esa reseña ya no es de este servicio.');

        return $out;
    }
}
