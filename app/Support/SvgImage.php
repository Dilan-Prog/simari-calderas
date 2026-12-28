<?php

namespace App\Support;

use DOMAttr;
use DOMDocument;
use DOMElement;

/**
 * Un SVG es un documento, no una foto: puede traer código y cargar cosas de otros sitios, y aquí se sirve desde el mismo
 * dominio del panel. Antes de guardarlo se reescribe solo con dibujo (lista de lo permitido, lo demás se quita).
 */
class SvgImage
{
    private const TAGS = [
        'svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'textpath',
        'defs', 'use', 'symbol', 'clippath', 'mask', 'pattern', 'marker', 'lineargradient', 'radialgradient', 'stop',
        'filter', 'image', 'title', 'desc', 'style', 'switch',
    ];

    private const NS = 'http://www.w3.org/2000/svg';

    /** ¿El contenido es un SVG? Se mira el archivo, no la extensión ni lo que declara el navegador. */
    public static function is(string $content): bool
    {
        $head = preg_replace('/^\xEF\xBB\xBF/', '', substr($content, 0, 65536));

        return (bool) preg_match('/^\s*(?:<\?xml[^>]*\?>\s*|<!--.*?-->\s*|<!DOCTYPE\s+svg[^>\[]*(?:\[.*?\]\s*)?>\s*)*<svg[\s>]/is', $head);
    }

    /** El SVG limpio, o null si no se puede leer. */
    public static function clean(string $content): ?string
    {
        if (! self::is($content) || str_contains($content, "\0")) {
            return null;
        }

        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadXML(self::withoutDoctype($content), LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->documentElement;
        if (! $ok || ! $root || $doc->doctype || strtolower($root->localName) !== 'svg') {
            return null;
        }
        if ($root->namespaceURI !== self::NS) {
            // Sin su xmlns el navegador no lo dibuja como imagen.
            if ($root->namespaceURI !== null) {
                return null;
            }
            $root->setAttribute('xmlns', self::NS);
            $again = $doc->saveXML($root);

            return str_contains((string) $again, 'xmlns="' . self::NS . '"') ? self::clean($again) : null;
        }

        self::walk($root);

        return $doc->saveXML($root) ?: null;
    }

    /** Illustrator declara ahí sus direcciones (&ns_svg;): se sustituyen a mano y se quita, para no resolver entidades. */
    private static function withoutDoctype(string $xml): string
    {
        if (! preg_match('/<!DOCTYPE[^>\[]*(?:\[(.*?)\]\s*)?>/is', $xml, $m)) {
            return $xml;
        }
        $xml = str_replace($m[0], '', $xml);
        preg_match_all('/<!ENTITY\s+([\w.\-]+)\s+(["\'])([^"\'&%<]{0,200})\2\s*>/', $m[1] ?? '', $ents, PREG_SET_ORDER);

        return strtr($xml, array_column(array_map(fn ($e) => ['&' . $e[1] . ';', $e[3]], $ents), 1, 0));
    }

    private static function walk(DOMElement $el): void
    {
        foreach (iterator_to_array($el->attributes) as $attr) {
            if (! self::attributeOk($attr)) {
                $el->removeAttributeNode($attr);
            }
        }

        if (strtolower($el->localName) === 'style') {
            $css = preg_replace('/@import[^;]*;?/i', '', $el->textContent);
            $el->textContent = self::cssOk($css) ? $css : '';

            return;
        }

        foreach (iterator_to_array($el->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->localName);
                if ($child->namespaceURI === self::NS && $tag === 'a') {
                    // El enlace se quita, su dibujo se queda.
                    $g = $el->ownerDocument->createElementNS(self::NS, 'g');
                    foreach (iterator_to_array($child->attributes) as $attr) {
                        if (! $attr->namespaceURI && ! in_array(strtolower($attr->name), ['href', 'target'], true)) {
                            $g->setAttribute($attr->name, $attr->value);
                        }
                    }
                    while ($child->firstChild) {
                        $g->appendChild($child->firstChild);
                    }
                    $el->replaceChild($g, $child);
                    self::walk($g);
                } elseif ($child->namespaceURI === self::NS && (in_array($tag, self::TAGS, true) || preg_match('/^fe[a-z]+$/', $tag))) {
                    self::walk($child);
                } else {
                    $el->removeChild($child);
                }
            } elseif ($child->nodeType !== XML_TEXT_NODE && $child->nodeType !== XML_CDATA_SECTION_NODE) {
                $el->removeChild($child);
            }
        }
    }

    private static function attributeOk(DOMAttr $attr): bool
    {
        $name = strtolower($attr->localName);
        if (str_starts_with($name, 'on')) {
            return false;
        }
        if ($name === 'href' || $name === 'src') {
            // Solo piezas del mismo dibujo o una foto incrustada; nunca otra dirección.
            return (bool) preg_match('~^\s*(?:#|data:image/(?:png|jpe?g|webp|gif);base64,)~i', $attr->value);
        }
        if ($attr->namespaceURI && $attr->prefix !== 'xml') {
            return false;
        }

        return self::cssOk($attr->value);
    }

    private static function cssOk(string $css): bool
    {
        return ! preg_match('~javascript:|expression\s*\(|@import|\\\\|url\(\s*["\']?\s*(?!["\'\s]|#|data:(?:image/(?:png|jpe?g|webp|gif)|font/|application/(?:x-)?font))~i', $css);
    }
}
