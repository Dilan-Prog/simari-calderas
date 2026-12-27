<?php

namespace App\Support;

use HTMLPurifier;
use HTMLPurifier_Config;
use HTMLPurifier_TagTransform_Simple;

/**
 * Cuerpo HTML de los artículos del blog. HTMLPurifier (el mismo saneador de Gestión de correos) con una lista blanca corta:
 * solo formato de texto, listas, enlaces, tablas e imágenes. Fuera scripts, manejadores on*, javascript:, data:, iframes,
 * formularios y estilos en línea.
 */
class BlogHtml
{
    private const ALLOWED = 'h2[class],h3[class],h4[class],p[class],br,hr,strong,b,em,i,u,s,sub,sup,blockquote[class],pre,code,ul,ol[start],li[class],'
        . 'a[href|title],img[src|alt|title|width|height],table,caption,thead,tbody,tr,th[colspan|rowspan|scope],td[colspan|rowspan]';

    private const CLASSES = ['ql-align-center', 'ql-align-right', 'ql-align-justify', 'ql-indent-1', 'ql-indent-2', 'ql-indent-3'];

    private static ?HTMLPurifier $purifier = null;

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }
        if (! mb_check_encoding($html, 'UTF-8')) {
            $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8');
        }
        $clean = trim(self::purifier()->purify($html));

        return self::isEmpty($clean) ? '' : $clean;
    }

    public static function isEmpty(?string $html): bool
    {
        return self::text($html) === '' && ! preg_match('/<(img|hr)\b/i', (string) $html);
    }

    /** Texto plano, con un espacio entre bloques. */
    public static function text(?string $html): string
    {
        $t = html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $t));
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier) {
            return self::$purifier;
        }
        $c = HTMLPurifier_Config::createDefault();
        $c->set('Cache.DefinitionImpl', null); // solo corre al guardar
        $c->set('HTML.DefinitionID', 'blog-cuerpo');
        $c->set('Core.Encoding', 'UTF-8');
        $c->set('HTML.Doctype', 'XHTML 1.0 Transitional');
        $c->set('HTML.Allowed', self::ALLOWED);
        $c->set('Attr.AllowedClasses', self::CLASSES);
        $c->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $c->set('URI.Host', parse_url((string) config('app.url'), PHP_URL_HOST) ?: null);
        // Los enlaces a otros sitios abren en pestaña nueva.
        $c->set('HTML.TargetBlank', true);
        $c->set('HTML.TargetNoreferrer', false);
        // El título del artículo es el único h1 de la página.
        $c->maybeGetRawHTMLDefinition()->info_tag_transform['h1'] = new HTMLPurifier_TagTransform_Simple('h2');

        return self::$purifier = new HTMLPurifier($c);
    }
}
