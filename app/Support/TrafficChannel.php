<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Canal por el que llega un visitante al sitio («Llegó por»): anuncio, Google orgánico, redes, otro sitio, directo…
 * Se deduce de los parámetros de campaña de la URL y del sitio de procedencia (referrer) que manda el navegador.
 *
 * Google no comparte la búsqueda exacta de una visita orgánica: solo se sabe que vino de Google.
 */
class TrafficChannel
{
    public const DIRECT = 'directo';

    public const LABELS = [
        'google_ads'      => 'Google Ads',
        'redes_ads'       => 'Anuncio en redes',
        'bing_ads'        => 'Bing Ads',
        'google_organico' => 'Google orgánico',
        'google_maps'     => 'Google Maps',
        'buscador'        => 'Otro buscador',
        'ia'              => 'Asistente de IA',
        'redes'           => 'Redes sociales',
        'correo'          => 'Correo',
        'campana'         => 'Otra campaña',
        'referido'        => 'Otro sitio web',
        self::DIRECT      => 'Directo',
    ];

    /** Los que el sitio no puede detectar: solo se eligen a mano en la ficha o en la hoja. */
    public const MANUAL = [
        'web'           => 'Sitio web',
        'whatsapp'      => 'WhatsApp orgánico',
        'llamada'       => 'Llamada',
        'recomendacion' => 'Recomendación',
    ];

    /**
     * Identificadores de clic de otras redes => nombre. fbclid también viene en publicaciones normales, así que
     * no prueba que sea anuncio; los demás solo los ponen los anuncios.
     */
    public const CLICK_IDS = [
        'fbclid'    => 'Facebook / Instagram',
        'ttclid'    => 'TikTok',
        'msclkid'   => 'Bing',
        'li_fat_id' => 'LinkedIn',
    ];

    private const SOCIAL_SOURCES = ['fb', 'ig', 'an', 'msg', 'facebook', 'instagram', 'meta', 'messenger', 'tiktok', 'linkedin', 'youtube', 'twitter', 'x', 'pinterest', 'threads'];

    private const PAID_MEDIUMS = ['paid_social', 'paidsocial', 'paid-social', 'paid social', 'cpc', 'ppc', 'paid', 'paidsearch', 'paid_search', 'paid-search', 'display', 'cpm', 'pmax', 'shopping'];

    /** Dominios sin «www.»; coincide el dominio o cualquiera de sus subdominios. */
    private const AI = ['chatgpt.com', 'chat.openai.com', 'perplexity.ai', 'gemini.google.com', 'copilot.microsoft.com', 'claude.ai'];

    private const MAIL = ['mail.google.com', 'com.google.android.gm', 'outlook.live.com', 'outlook.office.com', 'outlook.office365.com', 'mail.yahoo.com'];

    private const SEARCH = ['bing.com', 'duckduckgo.com', 'search.yahoo.com', 'ecosia.org', 'search.brave.com', 'yandex.com', 'baidu.com'];

    private const SOCIAL = [
        'facebook.com', 'fb.com', 'fb.me', 'instagram.com', 'linkedin.com', 'lnkd.in', 'youtube.com', 'youtu.be', 'tiktok.com', 'twitter.com',
        'x.com', 't.co', 'pinterest.com', 'whatsapp.com', 'wa.me', 'threads.net', 'com.facebook.katana', 'com.instagram.android', 'com.linkedin.android',
    ];

    /** Pasarelas de pago e inicio de sesión: volver de ahí es seguir en la misma visita. */
    private const PASS_THROUGH = ['mercadopago.com', 'mercadopago.com.mx', 'mercadolibre.com', 'accounts.google.com'];

    /** `customers.source` (la antigua lista «¿Cómo nos conoció?») => canal. «referido» era una persona que recomienda, no otro sitio web. */
    private const FROM_SOURCE = ['web' => 'web', 'whatsapp' => 'whatsapp', 'correo' => 'correo', 'campaña' => 'campana', 'referido' => 'recomendacion'];

    /** Canal que corresponde al medio de captura; null si no dice por dónde llegó («admin»). */
    public static function fromSource(?string $source): ?string
    {
        $key = ClientCatalogs::sourceKey($source);

        return self::FROM_SOURCE[$key] ?? ($key !== '' && $key !== 'admin' && isset(self::all()[$key]) ? $key : null);
    }

    public static function label(?string $channel): ?string
    {
        return $channel ? (self::all()[$channel] ?? $channel) : null;
    }

    /** Opciones agregadas o renombradas por el equipo. El registro automático usa claves, así que renombrar no lo afecta. */
    private const OPTIONS_KEY = 'traffic.channels';

    /** @return array<string,string> todos los canales que se pueden elegir a mano; primero los agregados por el equipo */
    public static function all(): array
    {
        $base = self::MANUAL + self::LABELS;
        $all = EditableOptions::merge(self::OPTIONS_KEY, $base);

        return array_diff_key($all, $base) + $all;
    }

    /** @return array<string,string> solo los que detecta el sitio, con el nombre que les puso el equipo */
    public static function detected(): array
    {
        return array_intersect_key(self::all(), self::LABELS);
    }

    /** Agrega una opción ($code null) o cambia el nombre de una. */
    public static function saveOption(?string $code, string $name, ?int $userId = null): string
    {
        return EditableOptions::save(self::OPTIONS_KEY, self::MANUAL + self::LABELS, $code, $name, $userId, 30); // columna channel: 30
    }

    /** @return array<int,array{value:string,label:string}> opciones para las hojas SAP */
    public static function options(): array
    {
        return array_map(fn ($k, $l) => ['value' => $k, 'label' => $l], array_keys(self::all()), self::all());
    }

    /**
     * Corrige «Llegó por» a mano en un lead o cliente (sin guardar). Lo corregido ya no lo cambia el registro
     * automático; vacío = sin dato, y se vuelve a llenar solo.
     */
    public static function correct(Model $model, ?string $channel): void
    {
        $channel = (string) $channel;
        if ((string) $model->channel === $channel) {
            return;
        }
        $model->channel = $channel !== '' ? $channel : null;
        $model->channel_manual = $channel !== '';
    }

    /**
     * @param  array  $params  gclid, gbraid, wbraid, utm_x, srsltid y CLICK_IDS
     * @return string clave de LABELS («directo» si no hay ninguna pista)
     */
    public static function classify(array $params, ?string $referrer, ?string $ownHost = null): string
    {
        $get = fn (string $k) => mb_strtolower(trim((string) ($params[$k] ?? '')));

        if ($get('gclid') !== '' || $get('gbraid') !== '' || $get('wbraid') !== '') {
            return 'google_ads';
        }

        if ($get('msclkid') !== '') {
            return 'bing_ads';
        }
        if ($get('ttclid') !== '' || $get('li_fat_id') !== '') {
            return 'redes_ads';
        }

        $source = $get('utm_source');
        $medium = $get('utm_medium');
        $campaign = $get('utm_campaign');
        $isGoogle = str_contains($source, 'google') || $source === 'adwords';
        $isSocial = in_array($source, self::SOCIAL_SOURCES, true) || self::matches($source, self::SOCIAL);

        if ($source !== '' || $medium !== '' || $campaign !== '') {
            if (preg_match('/\b(gmb|gbp|maps)\b|google[-_ ]?(maps|business|my[-_ ]?business)/', str_replace(['_', '-'], ' ', "$source $medium $campaign"))) {
                return 'google_maps';
            }
            if (in_array($medium, self::PAID_MEDIUMS, true)) {
                return match (true) {
                    $isGoogle => 'google_ads',
                    $isSocial => 'redes_ads',
                    str_contains($source, 'bing') => 'bing_ads',
                    default => 'campana',
                };
            }
            if ($medium === 'organic') {
                return $isGoogle ? 'google_organico' : 'buscador';
            }
            if (in_array($medium, ['email', 'e-mail', 'correo', 'newsletter'], true)) {
                return 'correo';
            }
            if ($isSocial) {
                return 'redes';
            }
            // ChatGPT y otros asistentes agregan utm_source=chatgpt.com a sus enlaces.
            if (self::matches($source, self::AI)) {
                return 'ia';
            }

            return 'campana';
        }

        // Listados gratuitos de Google (Merchant Center) agregan srsltid a la URL.
        if ($get('srsltid') !== '') {
            return 'google_organico';
        }

        $channel = self::fromHost(self::host($referrer), $ownHost);

        // Las apps de Facebook e Instagram suelen abrir el enlace sin decir de dónde viene.
        return $channel === self::DIRECT && $get('fbclid') !== '' ? 'redes' : $channel;
    }

    /** @return array<string,string> identificadores de otras redes que traen valor */
    public static function clickIds(array $params): array
    {
        return array_filter(array_intersect_key($params, self::CLICK_IDS), fn ($v) => is_string($v) && $v !== '');
    }

    /** «Facebook / Instagram: IwAR… · TikTok: E.C.P…» a partir de la columna click_ids. */
    public static function clickIdsText(?array $clickIds): string
    {
        $parts = [];
        foreach (self::CLICK_IDS as $key => $label) {
            if (! empty($clickIds[$key]['value'])) {
                $parts[] = $label . ': ' . $clickIds[$key]['value'];
            }
        }

        return implode(' · ', $parts);
    }

    private static function fromHost(?string $host, ?string $ownHost): string
    {
        $own = $ownHost ? preg_replace('/^www\./', '', mb_strtolower($ownHost)) : null;
        if (! $host || ($own && self::matches($host, [$own])) || self::matches($host, self::PASS_THROUGH)) {
            return self::DIRECT;
        }
        if (self::matches($host, self::AI)) {
            return 'ia';
        }
        if (self::matches($host, self::MAIL)) {
            return 'correo';
        }
        if (preg_match('/^maps\.google\.[a-z.]+$|^com\.google\.android\.apps\.maps$/', $host)) {
            return 'google_maps';
        }
        // google.com, google.com.mx, news.google.com, la app de Google en Android…
        if (preg_match('/^((images|news|shopping|search|lens)\.)?google\.(com|[a-z]{2}|com?\.[a-z]{2})$|^com\.google\.android\.googlequicksearchbox$/', $host)) {
            return 'google_organico';
        }
        if (self::matches($host, self::SEARCH)) {
            return 'buscador';
        }
        if (self::matches($host, self::SOCIAL)) {
            return 'redes';
        }

        return 'referido';
    }

    /** Dominio del referrer sin «www.» (o el paquete de la app en android-app://…). */
    public static function host(?string $referrer): ?string
    {
        $host = $referrer ? parse_url($referrer, PHP_URL_HOST) : null;

        return is_string($host) && $host !== '' ? mb_substr(preg_replace('/^www\./', '', mb_strtolower($host)), 0, 191) : null;
    }

    /** Dirección sin parámetros: no se guardan búsquedas, tokens ni datos personales que vengan en la URL. */
    public static function cleanUrl(?string $url): ?string
    {
        $clean = $url ? preg_replace('/[?#].*$/s', '', $url) : null;

        return $clean !== null && $clean !== '' ? mb_substr($clean, 0, 500) : null;
    }

    private static function matches(string $host, array $domains): bool
    {
        foreach ($domains as $d) {
            if ($host === $d || str_ends_with($host, '.' . $d)) {
                return true;
            }
        }

        return false;
    }
}
