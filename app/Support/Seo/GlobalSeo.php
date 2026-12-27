<?php

namespace App\Support\Seo;

use App\Models\Setting;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Facades\Cache;

/**
 * SEO Global (Ecommerce › SEO Global): ajustes de todo el sitio y cómo se aplican en las páginas públicas.
 *
 * Regla de oro: un ajuste vacío = el sitio se comporta EXACTAMENTE como antes de que existiera este módulo. Los valores
 * viven en `settings` con prefijo «seo.»; se leen todos juntos y se guardan en caché, así que una página pública no
 * agrega consultas. Si la base o la caché fallan, se usan los valores de siempre en lugar de tirar la página.
 */
class GlobalSeo
{
    public const PREFIX = 'seo.';

    public const CACHE_KEY = 'seo_global.settings';

    private const MEMO = 'seo_global.memo';

    public const BRAND = 'Equiterm Industries';

    public const SITE_HOST = 'equitermindustries.com.mx';

    public const DEFAULT_TEMPLATE = '{titulo} {sep} ' . self::BRAND;

    public const DEFAULT_SEPARATOR = '—';

    public const SEPARATORS = ['—', '|', '–', '·'];

    /** Valores que el sitio ya trae escritos y que se usan mientras no se guarde otro. */
    public const DEFAULT_OG_IMAGE = 'images/og-home.jpg';

    public const DEFAULT_LEGAL_NAME = 'Dilan Yovani Garcia Gonzalez';

    public const BUILT_IN_GOOGLE = 'B_dbp2j3sqJ2DiovD6PaWCMgvrD_dh-GRtEW3pILS78';

    /** @return array<string, string> clave sin prefijo => valor (solo los que tienen algo) */
    public static function all(): array
    {
        if (app()->bound(self::MEMO)) {
            return app(self::MEMO);
        }
        try {
            $values = Cache::remember(self::CACHE_KEY, 3600, fn () => Setting::where('key', 'like', self::PREFIX . '%')->pluck('value', 'key')
                ->filter(fn ($v) => $v !== null && $v !== '')
                ->mapWithKeys(fn ($v, $k) => [substr($k, strlen(self::PREFIX)) => (string) $v])->all());
        } catch (\Throwable $e) {
            report($e);
            $values = [];
        }
        app()->instance(self::MEMO, $values);

        return $values;
    }

    public static function get(string $key): string
    {
        return self::all()[$key] ?? '';
    }

    public static function put(string $key, ?string $value, ?int $userId): void
    {
        Setting::updateOrCreate(['key' => self::PREFIX . $key], [
            'value' => $value === '' ? null : $value, 'type' => 'string', 'group_name' => 'seo', 'is_public' => false, 'updated_by_user_id' => $userId,
        ]);
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        app()->forgetInstance(self::MEMO);
    }

    // ── Título ────────────────────────────────────────────────────────────────

    /**
     * Aplica la plantilla a los títulos que terminan con el nombre de la marca («Bombas — Equiterm Industries»): se
     * quita ese final y se pone el de la plantilla, así la marca nunca sale dos veces. Un título SEO escrito a mano sin
     * la marca, o el de Inicio (que empieza con ella), se respeta tal cual.
     */
    public static function title(string $title, bool $escaped = false): string
    {
        $template = self::get('title_template') ?: (self::get('title_separator') !== '' ? self::DEFAULT_TEMPLATE : '');
        if ($template === '' || ! preg_match('/^(.*\S)\s+[—–\-|·]\s+Equiterm(?: Industries)?\s*$/su', $title, $m)) {
            return $title;
        }
        $template = str_replace('{sep}', self::get('title_separator') ?: self::DEFAULT_SEPARATOR, $template);

        return str_replace('{titulo}', $m[1], $escaped ? e($template) : $template);
    }

    // ── Dominio canónico ──────────────────────────────────────────────────────

    /** Dominios que son este mismo sitio (sin «www.»). */
    public static function ownHosts(): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($h) => preg_replace('/^www\./', '', strtolower((string) $h)),
            [parse_url((string) config('app.url'), PHP_URL_HOST), request()?->getHost(), self::SITE_HOST]
        ))));
    }

    /** Cambia el dominio de una URL de este sitio por el canónico; las canónicas hacia otro sitio no se tocan. */
    public static function canonicalUrl(string $url): string
    {
        $domain = self::get('canonical_domain');
        if ($domain === '' || ! preg_match('~^https?://([^/:?#]+)(?::\d+)?(.*)$~is', $url, $m)) {
            return $url;
        }

        return in_array(preg_replace('/^www\./', '', strtolower($m[1])), self::ownHosts(), true) ? $domain . $m[2] : $url;
    }

    // ── Indexación ────────────────────────────────────────────────────────────

    /** ¿Las variantes del catálogo con filtros u orden llevan noindex? Sin guardar nada: sí, como siempre. */
    public static function noindexFilters(): bool
    {
        return self::get('noindex_filters') !== '0';
    }

    // ── <head> público (frontend/layouts/partials/head-meta) ──────────────────

    /** Todo lo que devuelve ya viene escapado para imprimirse dentro de un atributo o etiqueta. */
    public static function head(Factory $view): SeoHead
    {
        return new SeoHead($view);
    }

    public static function ogImage(): string
    {
        $v = self::get('og_image');

        return $v === '' || preg_match('~^https?://~i', $v) ? $v : url($v);
    }
}
