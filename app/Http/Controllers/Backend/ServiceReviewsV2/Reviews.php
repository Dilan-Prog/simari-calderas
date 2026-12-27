<?php

namespace App\Http\Controllers\Backend\ServiceReviewsV2;

use App\Models\ServicePage;
use App\Models\ServicePageReview;
use App\Models\ServiceRating;
use App\Models\ServiceSection;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;

/** Reseñas de servicio v2 — reglas y textos que comparten la hoja, la ficha y el borrado. */
class Reviews
{
    public const NO_SERVICE = 'Sin servicio';

    private const LABELS = [
        'customer_name' => 'el cliente', 'customer_role' => 'el puesto', 'customer_company' => 'la empresa', 'customer_city' => 'la ciudad', 'customer_state' => 'el estado',
        'review_date' => 'la fecha', 'rating' => 'la calificación', 'comment' => 'el comentario', 'categories' => 'las categorías', 'is_verified' => 'la verificación',
        'photo_urls' => 'las fotos', 'business_response' => 'la respuesta del negocio', 'sort_order' => 'el orden',
    ];

    /** Viene de una encuesta: es palabra del cliente y no se edita. */
    public static function fromSurvey(ServicePageReview $r): bool
    {
        return $r->source === 'client' || $r->service_rating_id !== null;
    }

    /** Respuesta de encuesta de la que salió. */
    public static function rating(ServicePageReview $r): ?ServiceRating
    {
        return ($r->service_rating_id ? ServiceRating::find($r->service_rating_id) : null) ?? ($r->exists ? ServiceRating::where('service_page_review_id', $r->id)->first() : null);
    }

    /** Sin servicio no hay página donde verla: cuenta como oculta aunque la marca siga encendida. */
    public static function visible(ServicePageReview $r): bool
    {
        return $r->is_visible && $r->service_page_id !== null;
    }

    public static function stars(int $n): string
    {
        $n = max(0, min(5, $n));

        return str_repeat('★', $n) . str_repeat('☆', 5 - $n);
    }

    public static function place(ServicePageReview $r): string
    {
        return implode(', ', array_filter([$r->customer_city, $r->customer_state]));
    }

    public static function label(ServicePageReview $r): string
    {
        return $r->customer_name . ($r->customer_company ? ' · ' . $r->customer_company : '');
    }

    /** Páginas elegibles: id => nombre (las que no son un servicio lo dicen; los nombres repetidos llevan su categoría). */
    public static function services(): array
    {
        $pages = ServicePage::with('parent:id,name')->orderBy('name')->get(['id', 'name', 'page_type', 'parent_id']);
        $twice = $pages->countBy('name');

        return $pages->mapWithKeys(fn (ServicePage $p) => [$p->id => $p->name . match (true) {
            $p->page_type === ServicePage::TYPE_CATEGORY => ' (categoría)',
            $p->page_type === ServicePage::TYPE_HUB => ' (página principal)',
            $twice[$p->name] > 1 => ' (' . ($p->parent?->name ?? '#' . $p->id) . ')',
            default => '',
        }])->all();
    }

    /** URL pública si la reseña se puede ver hoy en su página. */
    public static function siteUrl(ServicePageReview $r): ?string
    {
        return self::visible($r) && $r->servicePage?->is_active ? url($r->servicePage->publicPath()) : null;
    }

    /** Por qué no se ve en el sitio (null = se ve). */
    public static function hiddenReason(ServicePageReview $r): ?string
    {
        if (! $r->service_page_id || ! $r->servicePage) {
            return 'No tiene servicio: elígele uno para poder mostrarla.';
        }
        if (! $r->is_visible) {
            return 'Está oculta.';
        }
        if (! $r->servicePage->is_active) {
            return 'La página «' . $r->servicePage->name . '» está inactiva.';
        }
        $block = ServiceSection::where('service_page_id', $r->service_page_id)->where('type', 'rating_reviews')->where('is_active', true)->orderBy('sort_order')->first();
        if (! $block) {
            return 'La página «' . $r->servicePage->name . '» no tiene activo el bloque de reseñas.';
        }
        $config = (array) $block->config;
        if (($config['mode'] ?? 'auto') === 'selected' && ! in_array($r->id, array_map('intval', (array) ($config['review_ids'] ?? [])), true)) {
            return 'El bloque de reseñas de «' . $r->servicePage->name . '» muestra solo reseñas elegidas y esta no está entre ellas.';
        }

        return null;
    }

    /** Pestaña «Historial», desde Auditoría. */
    public static function history(ServicePageReview $r): array
    {
        $logs = SystemLog::where('entity_type', 'service_page_review')->where('entity_id', $r->id)->orderByDesc('performed_at')->orderByDesc('id')->limit(100)->get();
        $users = User::whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $pages = ServicePage::pluck('name', 'id');

        return $logs->map(fn ($l) => [
            SapDate::dt($l->performed_at),
            isset($users[$l->performed_by_user_id]) ? Grid::userName($users[$l->performed_by_user_id]) : 'Sistema',
            self::describe($l->action, (array) ($l->new_value ?? []), $pages),
            $l->action === 'created' ? '#15803d' : '#2563eb',
        ])->all();
    }

    private static function describe(string $action, array $new, $pages): string
    {
        if ($action === 'created') {
            return ($new['source'] ?? '') === 'client' ? 'Publicó la opinión del cliente como reseña' : 'Creó la reseña';
        }
        $parts = [];
        if (array_key_exists('service_page_id', $new)) {
            $id = $new['service_page_id'];
            $parts[] = $id ? 'la pasó a «' . ($pages[$id] ?? 'servicio #' . $id) . '»' : 'la quitó de su servicio';
            unset($new['sort_order']); // al cambiar de servicio se va al final: no es un cambio aparte
        }
        if (array_key_exists('is_visible', $new)) {
            $parts[] = $new['is_visible'] ? 'la mostró' : 'la ocultó';
        }
        if ($names = array_values(array_intersect_key(self::LABELS, $new))) {
            $parts[] = 'cambió ' . (count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' y ' . end($names) : $names[0]);
        }

        return $parts ? mb_strtoupper(mb_substr($parts[0], 0, 1)) . mb_substr(implode('; ', $parts), 1) : 'Actualizó la reseña';
    }
}
