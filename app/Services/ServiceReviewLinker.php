<?php

namespace App\Services;

use App\Models\ServicePage;
use App\Models\ServicePageReview;
use App\Models\ServiceRating;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\ActivityContext;
use Illuminate\Support\Facades\DB;

/**
 * Único punto donde una reseña cambia de servicio o de visibilidad. Mantiene de acuerdo la reseña pública
 * (service_page_reviews) con la respuesta de encuesta de la que salió (service_ratings).
 */
class ServiceReviewLinker
{
    /**
     * Asocia reseñas y respuestas de encuesta a la página y las deja visibles. Una respuesta sin reseña pública se
     * publica. Lo que ya es de esta página, no existe o no se puede publicar (encuesta sin enviar) se ignora.
     *
     * @return int cuántas cambiaron
     */
    public function attach(ServicePage $page, array $reviewIds, array $ratingIds = [], ?User $by = null): int
    {
        return DB::transaction(function () use ($page, $reviewIds, $ratingIds, $by) {
            // El candado sobre la página evita que dos asociaciones a la vez repitan el orden.
            ServicePage::whereKey($page->id)->lockForUpdate()->first();
            $names = $published = [];

            $reviews = ServicePageReview::whereIn('id', $this->ids($reviewIds))->lockForUpdate()->get()->keyBy('id');
            foreach ($this->ids($reviewIds) as $id) {
                $review = $reviews->get($id);
                if ($review && (int) $review->service_page_id !== (int) $page->id) {
                    $this->move($review, $page);
                    $names[] = $review->customer_name;
                }
            }

            $ratings = ServiceRating::whereIn('id', $this->ids($ratingIds))->lockForUpdate()->get()->keyBy('id');
            foreach ($this->ids($ratingIds) as $id) {
                $rating = $ratings->get($id);
                if (! $rating || $rating->status !== ServiceRating::STATUS_SUBMITTED || $rating->rating === null) {
                    continue;
                }
                $review = $this->reviewOf($rating);
                if ($review && (int) $review->service_page_id === (int) $page->id) {
                    continue; // ya está en la página (o la acaba de mover $reviewIds)
                }
                if (! $review && (int) $rating->service_page_id === (int) $page->id) {
                    $published[] = $rating->customer_name; // ya era de este servicio: solo faltaba publicarla
                } else {
                    $names[] = $rating->customer_name;
                }
                $this->publishRating($page, $rating);
            }

            if ($names) {
                $this->log($page->id, count($names) === 1 ? 'Asoció la reseña de ' . $names[0] : 'Asoció ' . count($names) . ' reseñas', $by);
            }

            foreach ($published as $name) {
                $this->log($page->id, 'Publicó la reseña de ' . $name, $by);
            }

            return count($names) + count($published);
        });
    }

    /** La reseña queda sin servicio y oculta; no se borra y se puede volver a asociar. */
    public function detach(ServicePageReview $review): void
    {
        DB::transaction(function () use ($review) {
            $pageId = $review->service_page_id;
            $review->update(['service_page_id' => null, 'is_visible' => false]);
            $this->ratingOf($review)?->update(['service_page_id' => null, 'service_page_review_id' => $review->id]);

            if ($pageId) {
                $this->log((int) $pageId, 'Quitó del servicio la reseña de ' . $review->customer_name);
            }
        });
    }

    /** Una respuesta de encuesta sin reseña pública deja de contar como de su servicio. */
    public function detachRating(ServiceRating $rating): void
    {
        if ($review = $this->reviewOf($rating)) {
            $this->detach($review);

            return;
        }
        $pageId = $rating->service_page_id;
        $rating->update(['service_page_id' => null]);
        if ($pageId) {
            $this->log((int) $pageId, 'Quitó del servicio la reseña de ' . $rating->customer_name);
        }
    }

    public function setVisible(ServicePageReview $review, bool $visible): void
    {
        if ((bool) $review->is_visible === $visible) {
            return;
        }
        $review->update(['is_visible' => $visible]);

        if ($review->service_page_id) {
            $this->log((int) $review->service_page_id, ($visible ? 'Mostró' : 'Ocultó') . ' en el sitio la reseña de ' . $review->customer_name);
        }
    }

    /**
     * Publica (o vuelve a publicar, sin duplicar) una respuesta de encuesta como reseña de la página. El nombre, la
     * calificación y el comentario son copia fiel de la encuesta; el comentario se recorta a lo que admite la reseña.
     */
    public function publishRating(ServicePage $page, ServiceRating $rating): ServicePageReview
    {
        return DB::transaction(function () use ($page, $rating) {
            $review = $this->reviewOf($rating);

            $comment = trim((string) $rating->comment);
            if (mb_strlen($comment) > 240) {
                $comment = mb_substr($comment, 0, 239) . '…';
            }
            $data = [
                'service_page_id' => $page->id,
                'customer_name'   => $rating->customer_name,
                'rating'          => $rating->rating,
                'comment'         => $comment,
                'review_date'     => ($rating->submitted_at ?? $rating->created_at)?->toDateString(),
                'is_verified'     => true,
                'is_visible'      => true,
            ];

            if ($review) {
                if ((int) $review->service_page_id !== (int) $page->id) {
                    $data['sort_order'] = $this->nextOrder($page);
                }
                $review->update($data);
            } else {
                $review = ServicePageReview::create($data + [
                    'service_rating_id' => $rating->id,
                    'source'            => 'client',
                    'sort_order'        => $this->nextOrder($page),
                ]);
            }

            $rating->update(['service_page_id' => $page->id, 'service_page_review_id' => $review->id]);

            return $review;
        });
    }

    private function move(ServicePageReview $review, ServicePage $page): void
    {
        $from = $review->service_page_id;
        $review->update(['service_page_id' => $page->id, 'is_visible' => true, 'sort_order' => $this->nextOrder($page)]);
        $this->ratingOf($review)?->update(['service_page_id' => $page->id, 'service_page_review_id' => $review->id]);

        if ($from) {
            $this->log((int) $from, 'La reseña de ' . $review->customer_name . ' pasó a «' . $page->name . '»');
        }
    }

    private function nextOrder(ServicePage $page): int
    {
        return (int) ServicePageReview::where('service_page_id', $page->id)->max('sort_order') + 1;
    }

    private function reviewOf(ServiceRating $rating): ?ServicePageReview
    {
        return ($rating->service_page_review_id ? ServicePageReview::find($rating->service_page_review_id) : null)
            ?? ServicePageReview::where('service_rating_id', $rating->id)->first();
    }

    private function ratingOf(ServicePageReview $review): ?ServiceRating
    {
        return ($review->service_rating_id ? ServiceRating::find($review->service_rating_id) : null)
            ?? ServiceRating::where('service_page_review_id', $review->id)->first();
    }

    /** @return int[] */
    private function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /** Queda en el historial de la página (Auditoría). */
    private function log(int $pageId, string $text, ?User $by = null): void
    {
        $user = $by ?? auth()->user();
        SystemLog::create([
            'entity_type'          => 'service_page',
            'entity_id'            => $pageId,
            'action'               => 'updated',
            'source'               => ActivityContext::source(),
            'batch_id'             => ActivityContext::batchId(),
            'description'          => $text,
            'performed_by_user_id' => $user instanceof User ? $user->id : null,
            'performed_at'         => now(),
            'ip_address'           => app()->runningInConsole() ? null : request()?->ip(),
            'user_agent'           => app()->runningInConsole() ? null : request()?->userAgent(),
        ]);
    }
}
