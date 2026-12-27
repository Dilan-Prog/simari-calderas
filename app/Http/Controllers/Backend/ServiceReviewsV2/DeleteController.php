<?php

namespace App\Http\Controllers\Backend\ServiceReviewsV2;

use App\Http\Controllers\Controller;
use App\Models\ServicePageReview;
use App\Models\ServiceRating;
use App\Support\LogisticsV2\Grid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Reseñas de servicio v2 — Eliminar (definitivo). La respuesta de la encuesta nunca se borra: queda libre para volver a publicarse. */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $all = ServicePageReview::with('servicePage')->whereIn('id', $this->ids($request))->orderBy('sort_order')->orderBy('id')->get();
        $one = $all->count() === 1 ? $all->first() : null;
        $counts = ServicePageReview::whereIn('service_page_id', $all->pluck('service_page_id')->filter()->unique())->where('is_visible', true)
            ->groupBy('service_page_id')->selectRaw('service_page_id, count(*) as n')->pluck('n', 'service_page_id');

        return response()->json([
            'items' => $all->map(fn (ServicePageReview $r) => [
                'id' => $r->id,
                'label' => Reviews::label($r),
                'meta' => ($r->servicePage?->name ?? Reviews::NO_SERVICE) . ' · ' . $r->rating . ' ★',
                'blockers' => [],
                'warnings' => $this->warnings($r, (int) ($counts[$r->service_page_id] ?? 0)),
            ])->values(),
            'note' => 'Se borra la reseña de la página de servicio. Si venía de una opinión de cliente, esa opinión queda libre para volver a publicarse. Queda registrado en Auditoría.',
            'alternative' => $one && Reviews::visible($one) && Grid::can('service-pages', 'edit') ? [
                'label' => 'Ocultar en su lugar', 'url' => route('admin.service-reviews-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'hide', 'ids' => [$one->id]],
                'message' => 'Reseña oculta: deja de verse sin perder el texto.',
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $all = ServicePageReview::whereIn('id', $this->ids($request))->get();
        if ($all->isEmpty()) {
            return response()->json(['message' => 'Las reseñas ya no existen.', 'deleted' => [], 'skipped' => []], 422);
        }
        DB::transaction(function () use ($all) {
            ServiceRating::whereIn('service_page_review_id', $all->modelKeys())->update(['service_page_review_id' => null]);
            $all->each(fn (ServicePageReview $r) => $r->delete());
        });
        $n = $all->count();

        return response()->json(['ok' => true, 'deleted' => $all->modelKeys(), 'skipped' => [], 'message' => $n === 1 ? 'Reseña eliminada.' : $n . ' reseñas eliminadas.']);
    }

    private function warnings(ServicePageReview $r, int $visible): array
    {
        $out = [];
        if (Reviews::fromSurvey($r)) {
            $out[] = 'Viene de una opinión de cliente: la opinión no se borra, queda disponible para volver a publicarse';
        }
        if (Reviews::visible($r)) {
            $out[] = $visible === 1 ? 'Es la única reseña visible del servicio' : 'Es una de las ' . $visible . ' reseñas visibles del servicio';
        }

        return $out;
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
