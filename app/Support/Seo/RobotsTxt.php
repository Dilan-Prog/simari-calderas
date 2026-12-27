<?php

namespace App\Support\Seo;

/**
 * robots.txt del sitio. Sin nada guardado se entrega el archivo public/robots.txt tal cual; el archivo se conserva como
 * respaldo aunque se guarde otro. public/.htaccess manda /robots.txt a Laravel (si no, el servidor entregaría el archivo).
 */
class RobotsTxt
{
    private const FALLBACK = "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /administrador\nDisallow: /login\nDisallow: /register\nDisallow: /dashboard\nDisallow: /api/\n# Sitemap\nSitemap: https://equitermindustries.com.mx/sitemap.xml\n";

    private const DIRECTIVES = ['user-agent', 'allow', 'disallow', 'sitemap', 'crawl-delay', 'host', 'clean-param'];

    public const MAX = 20000;

    public static function default(): string
    {
        $file = public_path('robots.txt');
        $text = is_file($file) ? @file_get_contents($file) : false;

        return is_string($text) && trim($text) !== '' ? $text : self::FALLBACK;
    }

    public static function current(): string
    {
        $saved = GlobalSeo::get('robots_txt');

        return $saved === '' ? self::default() : $saved . "\n";
    }

    public static function normalize(?string $text): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r", "\u{FEFF}"], ["\n", "\n", ''], (string) $text));

        return trim(implode("\n", array_map('rtrim', $lines)));
    }

    /** Primer problema del texto, en español, o null si se puede publicar. */
    public static function problem(string $text): ?string
    {
        $agent = false;
        foreach (explode("\n", self::normalize($text)) as $i => $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if ($line === '') {
                continue;
            }
            $n = 'Línea ' . ($i + 1) . ': ';
            [$key, $value] = array_map('trim', explode(':', $line, 2)) + [1 => null];
            $key = strtolower($key);
            if ($value === null || ! in_array($key, self::DIRECTIVES, true)) {
                return $n . '«' . mb_substr($line, 0, 60) . '» no es una regla de robots.txt (User-agent, Allow, Disallow, Sitemap…).';
            }
            if ($key === 'user-agent') {
                $agent = true;
            } elseif (in_array($key, ['allow', 'disallow'], true) && ! $agent) {
                return $n . 'falta un «User-agent:» antes de esta regla.';
            }
            if ($key === 'sitemap' && ! preg_match('~^https?://\S+$~i', $value)) {
                return $n . 'el Sitemap debe ser una dirección completa https://…';
            }
        }
        if (! $agent) {
            return 'Falta la línea «User-agent: *».';
        }
        if ($who = self::blocksSite($text)) {
            return 'No se puede publicar: «Disallow: /» para ' . ($who === '*' ? 'todos los buscadores (User-agent: *)' : $who)
                . ' sacaría todo el sitio de los resultados. Bloquea solo las rutas que no quieras, por ejemplo Disallow: /admin.';
        }

        return null;
    }

    /** Buscador al que se le cierra el sitio completo («*», googlebot o bingbot), o null. */
    public static function blocksSite(string $text): ?string
    {
        $agents = [];
        $inRules = false;
        foreach (explode("\n", self::normalize($text)) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if (! str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode(':', $line, 2));
            $key = strtolower($key);
            if ($key === 'user-agent') {
                if ($inRules) {
                    $agents = [];
                    $inRules = false;
                }
                $agents[] = strtolower($value);
            } elseif (in_array($key, ['allow', 'disallow'], true)) {
                $inRules = true;
                if ($key === 'disallow' && $value !== '' && in_array(rtrim($value, '*'), ['', '/'], true)) {
                    foreach ($agents as $a) {
                        if (in_array($a, ['*', 'googlebot', 'bingbot'], true)) {
                            return $a;
                        }
                    }
                }
            }
        }

        return null;
    }
}
