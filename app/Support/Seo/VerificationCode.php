<?php

namespace App\Support\Seo;

/** Código de verificación de Google o Bing: acepta el contenido de la meta o la etiqueta completa; devuelve solo el código. */
class VerificationCode
{
    private const RULES = [
        'google' => ['google-site-verification', '/^[A-Za-z0-9_\-]{20,100}$/', 'Google Search Console'],
        'bing' => ['msvalidate.01', '/^[A-Za-z0-9]{16,64}$/', 'Bing Webmaster Tools'],
    ];

    /** @return array{0: string, 1: ?string} [código limpio, error] */
    public static function parse(string $engine, ?string $input): array
    {
        [$meta, $pattern, $name] = self::RULES[$engine];
        $code = trim((string) $input);
        if ($code === '') {
            return ['', null];
        }
        if (str_contains($code, '<')) {
            if (! preg_match('/^<meta\s[^<>]*>$/i', $code)) {
                return ['', 'Pega solo la etiqueta <meta …> de ' . $name . ' o el código que trae en content.'];
            }
            if (strtolower(self::attr($code, 'name')) !== $meta) {
                return ['', 'Esa etiqueta no es de ' . $name . ': debe decir name="' . $meta . '".'];
            }
            $code = trim(self::attr($code, 'content'));
        }

        return preg_match($pattern, $code) ? [$code, null] : ['', 'El código de ' . $name . ' no es válido: copia el contenido de la meta ' . $meta . '.'];
    }

    private static function attr(string $tag, string $name): string
    {
        return preg_match('/\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m) ? ($m[2] ?? '') . $m[1] : '';
    }
}
