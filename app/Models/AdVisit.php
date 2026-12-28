<?php

namespace App\Models;

use App\Support\TrafficChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Una fila por visitor_uuid, con o sin anuncio. gclid, utm y landing_url son solo del anuncio; el canal de
 * llegada (anuncio, Google orgánico, redes, directo…) va en first_channel/channel.
 * La identidad se guarda en localStorage del navegador. first_* nunca se sobreescribe una vez creada la fila; los
 * campos sin prefijo (gclid, utm_*, etc.) son last-touch y sí se actualizan
 * en cada visita posterior que traiga parámetros de ad nuevos. Ver
 * AdTrackingController::storeVisit().
 */
class AdVisit extends Model
{
    // La tabla no tiene created_at/updated_at -- first_seen_at/last_seen_at
    // ya cumplen ese rol -- sin esto, ::create()/->save() truena.
    public $timestamps = false;

    protected $fillable = [
        'visitor_uuid',
        'first_gclid', 'first_wbraid', 'first_gbraid',
        'first_utm_source', 'first_utm_medium', 'first_utm_campaign',
        'first_utm_content', 'first_utm_term', 'first_utm_matchtype',
        'first_landing_url', 'first_seen_at',
        'gclid', 'wbraid', 'gbraid',
        'utm_source', 'utm_medium', 'utm_campaign',
        'utm_content', 'utm_term', 'utm_matchtype',
        'landing_url', 'last_seen_at', 'expires_at',
        'ref', 'first_channel', 'first_referrer', 'first_page_url', 'channel', 'referrer', 'page_url', 'click_ids',
        'first_ad_click_at', 'ad_click_at',
    ];

    protected $casts = [
        'first_seen_at' => 'datetime',
        'last_seen_at'  => 'datetime',
        'expires_at'    => 'datetime',
        'first_ad_click_at' => 'datetime',
        'ad_click_at'       => 'datetime',
        'click_ids'         => 'array',
    ];

    /** Sin 0/O/1/I/L para que el folio se lea bien si alguien lo dicta. */
    private const REF_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public const REF_PATTERN = '/\bWEB-[2-9A-HJKMNP-Z]{6}\b/';

    /**
     * En producción las migraciones no corren solas: mientras las columnas del canal no existan, solo se
     * registran visitas de anuncio, como antes.
     */
    public static function supportsChannel(): bool
    {
        return (bool) Cache::remember('traffic_channel.ready', 600, fn () => Schema::hasColumn('ad_visits', 'channel') && Schema::hasColumn('leads', 'channel_manual') && Schema::hasColumn('customers', 'channel'));
    }

    public static function generateRef(): string
    {
        do {
            $ref = 'WEB-';
            for ($i = 0; $i < 6; $i++) {
                $ref .= self::REF_ALPHABET[random_int(0, strlen(self::REF_ALPHABET) - 1)];
            }
        } while (self::where('ref', $ref)->exists());

        return $ref;
    }

    /** Visita cuyo folio viene en el texto de un mensaje, o null. */
    public static function findByRefIn(?string $text): ?self
    {
        if (! $text || ! preg_match(self::REF_PATTERN, strtoupper($text), $m) || ! self::supportsChannel()) {
            return null;
        }

        return self::where('ref', $m[0])->first();
    }

    public function getChannelLabelAttribute(): ?string
    {
        return TrafficChannel::label($this->channel);
    }

    public function events()
    {
        return $this->hasMany(AdEvent::class);
    }

    // El identificador de clic real a mostrar (gclid gana sobre wbraid/gbraid
    // si por alguna razón más de uno está presente en la misma visita).
    public function getPrimaryClickIdAttribute(): ?string
    {
        return $this->gclid ?: ($this->wbraid ?: $this->gbraid);
    }

    // Etiqueta de tipo de clic + fuente real (nunca "Google Ads" fijo --
    // utm_source puede ser bing/facebook/etc, no solo Google).
    public function getIdentifierKindAttribute(): string
    {
        $source = $this->utm_source ?: 'directo';

        if ($this->gclid) {
            return 'GCLID · ' . $source;
        }

        if ($this->wbraid) {
            return 'WBRAID (web-to-app) · ' . $source;
        }

        if ($this->gbraid) {
            return 'GBRAID (app-to-web) · ' . $source;
        }

        return 'Sin identificador de clic';
    }
}
