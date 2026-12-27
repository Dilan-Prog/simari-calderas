<?php

namespace App\Http\Controllers\Backend\ServicePagesV2;

use App\Models\ServicePage;
use App\Models\ServicePageReview;
use App\Models\ServiceRating;
use App\Support\SapDate;
use Illuminate\Support\Collection;

/**
 * Reseñas de las páginas de servicio tal como las ve la pestaña «Rating y reseñas»: las reseñas públicas y las respuestas
 * de encuesta que todavía no se publican. Las respuestas usan id negativo para convivir en la misma hoja.
 */
class ServiceReviews
{
    /** Respuestas de encuesta enviadas que aún no tienen reseña pública. */
    public static function unpublished()
    {
        return ServiceRating::submitted()->whereNotNull('rating')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('service_page_reviews as r')
                ->where(fn ($w) => $w->whereColumn('r.service_rating_id', 'service_ratings.id')->orWhereColumn('r.id', 'service_ratings.service_page_review_id')));
    }

    /** Reseñas de la página en el orden del sitio; al final, las respuestas sin publicar de ese servicio. */
    public static function of(ServicePage $page): Collection
    {
        $reviews = ServicePageReview::where('service_page_id', $page->id)->with('serviceRating.report:id,report_number')->orderBy('sort_order')->orderBy('id')->get();
        $ratings = self::unpublished()->where('service_page_id', $page->id)->with('report:id,report_number')->orderByDesc('submitted_at')->orderByDesc('id')->get();

        return $reviews->toBase()->map(fn ($r) => self::reviewRow($r))->concat($ratings->toBase()->map(fn ($r) => self::ratingRow($r)))->values();
    }

    /** Cuántas reseñas tiene cada página (con las respuestas sin publicar): [id de página => n]. */
    public static function counts(): Collection
    {
        $a = ServicePageReview::whereNotNull('service_page_id')->toBase()->selectRaw('service_page_id, count(*) n')->groupBy('service_page_id')->pluck('n', 'service_page_id');
        $b = self::unpublished()->whereNotNull('service_page_id')->toBase()->selectRaw('service_page_id, count(*) n')->groupBy('service_page_id')->pluck('n', 'service_page_id');

        return $a->keys()->concat($b->keys())->unique()->mapWithKeys(fn ($id) => [$id => (int) ($a[$id] ?? 0) + (int) ($b[$id] ?? 0)]);
    }

    /** Sección «Rating del servicio»: el promedio solo cuenta las visibles que vienen de una encuesta. */
    public static function stat(ServicePage $page, Collection $rows): array
    {
        $auto = ServicePage::surveyRatings([$page->id])[$page->id] ?? ['average' => null, 'total' => 0, 'distribution' => []];

        return $auto + [
            'all' => $rows->count(),
            'visible' => $rows->where('vis', 'on')->count(),
            'survey' => $rows->where('src', 'enc')->count(),
            'manual' => $rows->where('src', 'man')->count(),
        ];
    }

    public static function reviewRow(ServicePageReview $r): array
    {
        return self::row($r->id, $r, $r->isFromSurvey(), $r->customer_name, (int) $r->rating, (string) $r->comment, $r->review_date,
            collect([$r->customer_city, $r->customer_state])->filter()->implode(', '), $r->serviceRating?->report?->report_number, (bool) $r->is_visible) + ['ord' => (int) $r->sort_order];
    }

    public static function ratingRow(ServiceRating $r): array
    {
        return self::row(-$r->id, $r, true, $r->customer_name, (int) $r->rating, (string) $r->comment, $r->submitted_at ?? $r->created_at, '', $r->report?->report_number, false) + ['ord' => null];
    }

    private static function row(int $id, $model, bool $survey, string $who, int $stars, string $text, $date, string $city, ?string $folio, bool $visible): array
    {
        return [
            'id' => $id, 'name' => $who, 'who' => $who, 'city' => $city ?: '—', 'stars' => $stars, 'text' => $text !== '' ? $text : '—',
            'date' => SapDate::d($date) ?: '—', 'date_iso' => SapDate::iso($date),
            'src' => $survey ? 'enc' : 'man', 'src_label' => $survey ? 'Encuesta' : 'Manual', 'src_tone' => $survey ? 'info' : 'neu',
            'folio' => $folio ?: '—',
            'vis' => $visible ? 'on' : 'off', 'vis_label' => $visible ? 'Visible' : 'Oculta', 'vis_tone' => $visible ? 'ok' : 'neu',
            'row_class' => $visible ? '' : 'lgx-row-off',
            'page_id' => $model->service_page_id,
        ];
    }
}
