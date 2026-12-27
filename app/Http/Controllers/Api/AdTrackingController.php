<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdEvent;
use App\Models\AdVisit;
use App\Support\TrafficChannel;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * Registra toda visita al sitio, con anuncio o sin él, y el canal por el que llegó.
 *
 * Endpoints públicos (sin auth) llamados por el JS de tracking del
 * frontend para persistir la identidad del visitante (visitor_uuid) y sus
 * eventos de interés relacionados con anuncios de Google Ads. Nunca deben
 * tronar visiblemente para el visitante -- los únicos 4xx esperados son
 * los 422 de validación estándar de Laravel.
 */
class AdTrackingController extends Controller
{
    private const LAST_TOUCH_FIELDS = [
        'gclid', 'wbraid', 'gbraid',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'utm_matchtype',
        'landing_url',
    ];

    private const AD_FIELDS = [
        'gclid', 'wbraid', 'gbraid',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'utm_matchtype',
    ];

    /** Robots: ejecutan el JS del sitio, pero no son posibles clientes. */
    private const BOTS = '/bot\b|bot\/|crawl|spider|slurp|lighthouse|headless|pagespeed|gtmetrix|pingdom|uptime|facebookexternalhit/i';

    public function storeVisit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'visitor_uuid'   => ['required', 'uuid'],
            'gclid'          => ['nullable', 'string', 'max:255'],
            'wbraid'         => ['nullable', 'string', 'max:255'],
            'gbraid'         => ['nullable', 'string', 'max:255'],
            'utm_source'     => ['nullable', 'string', 'max:255'],
            'utm_medium'     => ['nullable', 'string', 'max:255'],
            'utm_campaign'   => ['nullable', 'string', 'max:255'],
            'utm_content'    => ['nullable', 'string', 'max:255'],
            'utm_term'       => ['nullable', 'string', 'max:255'],
            'utm_matchtype'  => ['nullable', 'string', 'max:255'],
            'landing_url'    => ['nullable', 'string', 'max:2048'],
            'referrer'       => ['nullable', 'string', 'max:2048'],
            'srsltid'        => ['nullable', 'string', 'max:255'],
        ] + array_fill_keys(array_keys(TrafficChannel::CLICK_IDS), ['nullable', 'string', 'max:1000']));

        if (preg_match(self::BOTS, (string) $request->userAgent())) {
            return response()->json(['ok' => true]);
        }

        $hasAd = collect($validated)->only(self::AD_FIELDS)->filter()->isNotEmpty();
        $withChannel = AdVisit::supportsChannel();
        if (! $hasAd && ! $withChannel) {
            return response()->json(['ok' => true]); // falta la migración: solo anuncios, como antes
        }

        $origin = $withChannel ? $this->origin($validated, $request) : [];

        // last-touch: solo se pisan los campos si la request trae al menos
        // uno no vacío -- una visita de retorno sin parámetros de ad no debe
        // borrar el last-touch ya guardado.
        // La página de llegada de una visita sin anuncio va en page_url, no pisa la del anuncio.
        $lastTouch = ! $hasAd ? [] : collect($validated)
            ->only(self::LAST_TOUCH_FIELDS)
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->all();

        $now = now();
        $extendedExpiry = $now->copy()->addDays(90);

        try {
            $this->upsertVisit($validated['visitor_uuid'], $hasAd ? $validated : [], $lastTouch, $now, $extendedExpiry, $origin);
        } catch (QueryException $e) {
            // Condición de carrera: dos requests casi simultáneas (dos
            // pestañas abriendo la misma landing) intentaron crear la misma
            // fila y una de las dos chocó contra el unique de visitor_uuid.
            // Reintenta como actualización simple sobre la fila que sí se
            // alcanzó a crear.
            $visit = AdVisit::where('visitor_uuid', $validated['visitor_uuid'])->first();

            if ($visit) {
                $this->touchVisit($visit, $lastTouch, $now, $extendedExpiry, $origin);
            }
        }

        // El folio lo guarda el navegador y lo agrega al mensaje de los botones de WhatsApp.
        $ref = $withChannel ? AdVisit::where('visitor_uuid', $validated['visitor_uuid'])->value('ref') : null;

        return response()->json(['ok' => true, 'ref' => $ref]);
    }

    /** @return array{channel:string,referrer:?string,page_url:?string,click_ids:array} */
    private function origin(array $data, Request $request): array
    {
        $clickIds = TrafficChannel::clickIds($data);
        $channel = TrafficChannel::classify($data, $data['referrer'] ?? null, $request->getHost());

        return [
            'channel'  => $channel,
            'referrer' => $channel === TrafficChannel::DIRECT ? null
                : (TrafficChannel::host($data['referrer'] ?? null) ?? (TrafficChannel::CLICK_IDS[array_key_first($clickIds)] ?? null)),
            'page_url' => TrafficChannel::cleanUrl($data['landing_url'] ?? null),
            'click_ids' => $clickIds,
        ];
    }

    private function upsertVisit(string $visitorUuid, array $validated, array $lastTouch, $now, $extendedExpiry, array $origin): void
    {
        $visit = AdVisit::where('visitor_uuid', $visitorUuid)->first();

        if (! $visit) {
            AdVisit::create([
                'visitor_uuid' => $visitorUuid,

                'first_gclid'         => $validated['gclid'] ?? null,
                'first_wbraid'        => $validated['wbraid'] ?? null,
                'first_gbraid'        => $validated['gbraid'] ?? null,
                'first_utm_source'    => $validated['utm_source'] ?? null,
                'first_utm_medium'    => $validated['utm_medium'] ?? null,
                'first_utm_campaign'  => $validated['utm_campaign'] ?? null,
                'first_utm_content'   => $validated['utm_content'] ?? null,
                'first_utm_term'      => $validated['utm_term'] ?? null,
                'first_utm_matchtype' => $validated['utm_matchtype'] ?? null,
                'first_landing_url'   => $validated['landing_url'] ?? null,
                'first_seen_at'       => $now,

                'gclid'         => $validated['gclid'] ?? null,
                'wbraid'        => $validated['wbraid'] ?? null,
                'gbraid'        => $validated['gbraid'] ?? null,
                'utm_source'    => $validated['utm_source'] ?? null,
                'utm_medium'    => $validated['utm_medium'] ?? null,
                'utm_campaign'  => $validated['utm_campaign'] ?? null,
                'utm_content'   => $validated['utm_content'] ?? null,
                'utm_term'      => $validated['utm_term'] ?? null,
                'utm_matchtype' => $validated['utm_matchtype'] ?? null,
                'landing_url'   => $validated['landing_url'] ?? null,
                'last_seen_at'  => $now,

                'expires_at' => $extendedExpiry,
            ] + ($origin ? [
                'ref'               => AdVisit::generateRef(),
                'first_channel'     => $origin['channel'],
                'first_referrer'    => $origin['referrer'],
                'first_page_url'    => $origin['page_url'],
                'channel'           => $origin['channel'],
                'referrer'          => $origin['referrer'],
                'page_url'          => $origin['page_url'],
                'click_ids'         => $this->mergeClickIds(null, $origin['click_ids'], $now),
                'first_ad_click_at' => $lastTouch ? $now : null,
                'ad_click_at'       => $lastTouch ? $now : null,
            ] : []));

            return;
        }

        $this->touchVisit($visit, $lastTouch, $now, $extendedExpiry, $origin);
    }

    /** Guarda el último clic de cada red con su fecha; recargar la página no cambia la fecha del clic. */
    private function mergeClickIds(?array $current, array $new, $now): ?array
    {
        foreach ($new as $key => $value) {
            if (($current[$key]['value'] ?? null) !== $value) {
                $current[$key] = ['value' => $value, 'at' => $now->toIso8601String()];
            }
        }

        return $current ?: null;
    }

    private function touchVisit(AdVisit $visit, array $lastTouch, $now, $extendedExpiry, array $origin): void
    {
        $updates = array_merge(['last_seen_at' => $now, 'expires_at' => $extendedExpiry], $lastTouch);

        if ($origin) {
            $visit->ref ??= AdVisit::generateRef();
            $updates['click_ids'] = $this->mergeClickIds($visit->click_ids, $origin['click_ids'], $now);

            // Volver directo no borra cómo llegó (último canal conocido, igual que Google Analytics).
            if ($origin['channel'] !== TrafficChannel::DIRECT || ! $visit->channel) {
                $updates += $origin;
            }

            if ($lastTouch) {
                $updates['ad_click_at'] = $now;
                // Llegó primero sin anuncio: este es su primer clic de anuncio.
                if (! $visit->first_ad_click_at) {
                    $updates['first_ad_click_at'] = $now;
                    foreach ($lastTouch as $field => $value) {
                        $updates['first_' . $field] = $value;
                    }
                }
            }
        }

        $visit->update($updates);
    }

    public function storeEvent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'visitor_uuid' => ['required', 'uuid'],
            'event_type'   => ['required', Rule::in(AdEvent::EVENT_TYPES)],
            'url'          => ['required', 'string', 'max:2048'],
            'product_id'   => ['nullable', 'integer', 'exists:products,id'],
            'element'      => ['nullable', 'string', 'max:30'],
        ]);

        // Solo se guarda si es un elemento conocido; cualquier otro valor -> null.
        $element = in_array($validated['element'] ?? null, AdEvent::ELEMENTS, true)
            ? $validated['element']
            : null;

        // Segundo throttle, por visitor_uuid además del throttle:60,1 por IP
        // ya puesto en la ruta -- el de IP es fácil de esquivar con proxies.
        $throttleKey = 'ad-event:' . $validated['visitor_uuid'];
        if (RateLimiter::tooManyAttempts($throttleKey, 120)) {
            return response()->json(['ok' => true]);
        }
        RateLimiter::hit($throttleKey, 60);

        $visit = AdVisit::where('visitor_uuid', $validated['visitor_uuid'])->first();

        // Evento huérfano (visitor_uuid sin AdVisit todavía) se descarta en
        // silencio -- nunca debe fallar visiblemente para el visitante.
        if ($visit) {
            AdEvent::create([
                'ad_visit_id' => $visit->id,
                'event_type'  => $validated['event_type'],
                'url'         => $validated['url'],
                'product_id'  => $validated['product_id'] ?? null,
                'element'     => $element,
                // Siempre del servidor -- se ignora cualquier 'occurred_at'
                // u otro timestamp que venga en el request.
                'occurred_at' => now(),
            ]);
        }

        return response()->json(['ok' => true]);
    }
}
