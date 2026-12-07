<?php

namespace App\Http\Controllers\Backend\Mail\Support;

use App\Models\Mail\EmailMessage;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Cuerpo de un correo listo para mostrarse: HTML limpio (App\Services\Mail\HtmlSanitizer del módulo
 * CORE; si aún no existe, una limpieza básica equivalente), imágenes incrustadas (cid:) apuntando a la
 * descarga autenticada del adjunto, o el texto plano escapado con saltos de línea y enlaces.
 *
 * Siempre se muestra dentro de un iframe aislado (sandbox sin scripts + CSP), así que esta limpieza
 * es una capa más, no la única.
 */
class MailBodyRenderer
{
    public const SANITIZER = 'App\\Services\\Mail\\HtmlSanitizer';

    /** ¿El HTML original carga imágenes remotas (que se ocultan hasta «Mostrar imágenes»)? */
    public static function hasRemoteImages(?string $html): bool
    {
        return (bool) preg_match('/<img\b[^>]*\bsrc\s*=\s*["\']?\s*(https?:)?\/\//i', (string) $html)
            || (bool) preg_match('/url\(\s*["\']?\s*(https?:)?\/\//i', (string) $html)
            || (bool) preg_match('/\bbackground\s*=\s*["\']?\s*https?:/i', (string) $html);
    }

    /** HTML del cuerpo (fragmento) seguro para el iframe. */
    public static function render(EmailMessage $message, bool $allowRemoteImages): string
    {
        $html = (string) $message->html_body;
        if (trim(strip_tags($html, '<img>')) === '') {
            return self::textToHtml((string) $message->text_body);
        }

        $cidMap = self::cidMap($message);
        $clean = self::sanitize($html, $allowRemoteImages, $cidMap);

        // Respaldo por si quedó alguna referencia cid: sin resolver.
        return self::mapCidImages($clean, $message);
    }

    /** content_id del adjunto → URL de descarga autenticada (imágenes incrustadas). */
    public static function cidMap(EmailMessage $message): array
    {
        $map = [];
        foreach ($message->attachments as $a) {
            $cid = strtolower(trim((string) $a->content_id, " <>\t"));
            if ($cid !== '') {
                $map[$cid] = route('admin.emails.attachments.show', ['attachment' => $a->id, 'inline' => 1]);
            }
        }

        return $map;
    }

    /** Texto plano → HTML escapado, con saltos de línea y enlaces http(s). */
    public static function textToHtml(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $escaped = e($text);
        $linked = preg_replace('~(https?://[^\s<>"\']+)~i', '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', $escaped);

        return '<div style="white-space:pre-wrap;word-wrap:break-word;font-family:inherit">' . $linked . '</div>';
    }

    public static function sanitize(string $html, bool $allowRemoteImages, array $cidMap = []): string
    {
        if (class_exists(self::SANITIZER) || app()->bound(self::SANITIZER)) {
            $out = app(self::SANITIZER)->clean($html, $allowRemoteImages, $cidMap);
            if (is_array($out)) {
                $out = $out['html'] ?? '';
            }

            return (string) $out;
        }

        return self::basicClean($html, $allowRemoteImages);
    }

    /** cid:xxx → URL de descarga autenticada del adjunto incrustado. */
    public static function mapCidImages(string $html, EmailMessage $message): string
    {
        if (! str_contains(strtolower($html), 'cid:')) {
            return $html;
        }
        $map = self::cidMap($message);

        return preg_replace_callback('/cid:([^"\'\s)>]+)/i', function ($m) use ($map) {
            $key = strtolower(trim(html_entity_decode($m[1]), '<>'));

            return isset($map[$key]) ? e($map[$key]) : 'data:,';
        }, $html);
    }

    /**
     * Limpieza básica de respaldo: quita scripts, formularios, objetos, marcos y manejadores on*,
     * neutraliza javascript: y (sin permiso) las imágenes remotas.
     */
    public static function basicClean(string $html, bool $allowRemoteImages): string
    {
        $prev = libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="mx-root">' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xp = new DOMXPath($doc);
        foreach (['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta', 'base', 'svg', 'math', 'title', 'head'] as $tag) {
            foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }
        /** @var DOMElement $el */
        foreach (iterator_to_array($xp->query('//*[@*]')) as $el) {
            foreach (iterator_to_array($el->attributes) as $attr) {
                $name = strtolower($attr->name);
                $val = trim((string) $attr->value);
                if (str_starts_with($name, 'on') || in_array($name, ['srcdoc', 'formaction', 'xmlns'], true)) {
                    $el->removeAttribute($attr->name);
                    continue;
                }
                if (in_array($name, ['href', 'src', 'action', 'background', 'poster', 'xlink:href'], true)
                    && preg_match('/^\s*(javascript|vbscript|data:text\/html)/i', html_entity_decode($val))) {
                    $el->removeAttribute($attr->name);
                    continue;
                }
                if ($name === 'style' && preg_match('/expression\s*\(|javascript:|behavior\s*:|-moz-binding/i', $val)) {
                    $el->removeAttribute($attr->name);
                    continue;
                }
                if (! $allowRemoteImages && ($name === 'src' || $name === 'background') && preg_match('#^(https?:)?//#i', $val)) {
                    $el->setAttribute('data-mx-blocked', '1');
                    $el->removeAttribute($attr->name);
                }
                if (! $allowRemoteImages && $name === 'style' && preg_match('#url\(\s*["\']?\s*(https?:)?//#i', $val)) {
                    $el->setAttribute('style', preg_replace('#url\(\s*["\']?\s*(https?:)?//[^)]*\)#i', 'none', $val));
                }
            }
            if (strtolower($el->tagName) === 'a') {
                $el->setAttribute('target', '_blank');
                $el->setAttribute('rel', 'noopener noreferrer');
            }
        }
        if (! $allowRemoteImages) {
            foreach (iterator_to_array($doc->getElementsByTagName('style')) as $style) {
                $style->textContent = preg_replace('#url\(\s*["\']?\s*(https?:)?//[^)]*\)#i', 'none', (string) $style->textContent);
            }
        }

        $root = $doc->getElementById('mx-root');
        $out = '';
        foreach ($root ? iterator_to_array($root->childNodes) : [] as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    /** Política para el documento del iframe: sin scripts, sin formularios, imágenes según permiso. */
    public static function csp(bool $allowRemoteImages): string
    {
        $img = "'self' data: cid:" . ($allowRemoteImages ? ' https: http:' : '');

        return implode('; ', [
            "default-src 'none'",
            "img-src $img",
            "style-src 'unsafe-inline'" . ($allowRemoteImages ? ' https:' : ''),
            "font-src data:" . ($allowRemoteImages ? ' https:' : ''),
            "media-src 'none'",
            "script-src 'none'",
            "form-action 'none'",
            "base-uri 'none'",
            "frame-ancestors 'self'",
            'sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox',
        ]);
    }
}
