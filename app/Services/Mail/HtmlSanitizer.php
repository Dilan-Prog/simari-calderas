<?php

namespace App\Services\Mail;

use DOMDocument;
use DOMElement;
use DOMXPath;
use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Limpia el HTML de un correo para mostrarlo dentro del sistema.
 *
 * - HTMLPurifier: tablas, formato e estilos en línea seguros; nada de scripts,
 *   formularios, iframes, objetos ni manejadores on*. Los enlaces abren en
 *   pestaña nueva con rel="noopener noreferrer".
 * - Imágenes incrustadas (cid:) se reemplazan por las URLs del mapa $cidMap
 *   (content_id => url de descarga autenticada); si no hay URL se quita la imagen.
 * - Imágenes remotas (rastreadores) se bloquean salvo $allowRemoteImages: el
 *   src original pasa a data-src, se pone un pixel transparente y la clase
 *   "mail-remote-blocked" para que la vista ofrezca «Mostrar imágenes».
 *
 * El resultado debe mostrarse igualmente dentro de un iframe aislado (sandbox).
 */
class HtmlSanitizer
{
    public const BLOCKED_CLASS = 'mail-remote-blocked';

    private const PLACEHOLDER = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    /** Host ficticio para que las referencias cid: sobrevivan a HTMLPurifier. */
    private const CID_HOST = 'https://cid.mail.invalid/';

    private ?HTMLPurifier $purifier = null;

    public function clean(string $html, bool $allowRemoteImages = false, array $cidMap = []): string
    {
        if (trim($html) === '') {
            return '';
        }

        // Asegurar UTF-8 válido (HTMLPurifier lo exige).
        if (! mb_check_encoding($html, 'UTF-8')) {
            $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
        }

        // cid:xxx → URL marcadora (se resuelve después de purificar).
        $html = preg_replace_callback(
            '/(["\'(=\s])cid:([^"\'\s)>]+)/i',
            fn ($m) => $m[1] . self::CID_HOST . rawurlencode(trim(rawurldecode($m[2]), '<>')),
            $html
        );

        $clean = $this->purifier()->purify($html);

        return $this->postProcess($clean, $allowRemoteImages, $this->normalizeCidMap($cidMap));
    }

    /** ¿El HTML (crudo o limpio) trae imágenes remotas? Para mostrar el aviso «Mostrar imágenes». */
    public static function hasRemoteImages(string $html): bool
    {
        return (bool) preg_match('/<img[^>]+(?:src|data-src)\s*=\s*["\']?\s*(https?:)?\/\//i', $html)
            || (bool) preg_match('/url\(\s*["\']?\s*(https?:)?\/\//i', $html);
    }

    private function purifier(): HTMLPurifier
    {
        if ($this->purifier) {
            return $this->purifier;
        }

        $config = HTMLPurifier_Config::createDefault();
        $cacheDir = storage_path('framework/cache/htmlpurifier');
        if (! is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }
        if (is_dir($cacheDir) && is_writable($cacheDir)) {
            $config->set('Cache.SerializerPath', $cacheDir);
        } else {
            $config->set('Cache.DefinitionImpl', null);
        }
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('HTML.Doctype', 'XHTML 1.0 Transitional');
        $config->set('HTML.Trusted', false);
        $config->set('HTML.ForbiddenElements', ['script', 'form', 'input', 'button', 'select', 'textarea', 'iframe', 'object', 'embed', 'applet', 'base', 'meta', 'link']);
        $config->set('HTML.TargetBlank', true);
        $config->set('HTML.TargetNoopener', true);
        $config->set('HTML.TargetNoreferrer', true);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('Attr.EnableID', false);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true, 'data' => true]);
        $config->set('CSS.AllowImportant', true);
        $config->set('CSS.AllowTricky', true);   // display/visibility/overflow (comunes en correos)
        $config->set('CSS.Proprietary', false);
        $config->set('AutoFormat.RemoveEmpty', false);
        $config->set('Output.TidyFormat', false);

        return $this->purifier = new HTMLPurifier($config);
    }

    private function postProcess(string $html, bool $allowRemote, array $cidMap): string
    {
        if (trim($html) === '') {
            return '';
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="mail-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xpath = new DOMXPath($dom);

        /** @var DOMElement $img */
        foreach (iterator_to_array($xpath->query('//img')) as $img) {
            $src = trim($img->getAttribute('src'));
            if (str_starts_with($src, self::CID_HOST)) {
                $cid = strtolower(rawurldecode(substr($src, strlen(self::CID_HOST))));
                if (isset($cidMap[$cid])) {
                    $img->setAttribute('src', $cidMap[$cid]);
                } else {
                    $img->parentNode?->removeChild($img);
                }
                continue;
            }
            if (! $allowRemote && preg_match('#^(https?:)?//#i', $src)) {
                $img->setAttribute('data-src', $src);
                $img->setAttribute('src', self::PLACEHOLDER);
                $img->setAttribute('class', trim($img->getAttribute('class') . ' ' . self::BLOCKED_CLASS));
            }
        }

        // Fondos remotos en estilos en línea (también rastrean aperturas).
        foreach (iterator_to_array($xpath->query('//*[@style]')) as $el) {
            $style = $el->getAttribute('style');
            if (! str_contains(strtolower($style), 'url(')) {
                continue;
            }
            $style = preg_replace_callback('/url\(\s*([\'"]?)(.*?)\1\s*\)/i', function ($m) use ($cidMap, $allowRemote) {
                $u = trim($m[2]);
                if (str_starts_with($u, self::CID_HOST)) {
                    $cid = strtolower(rawurldecode(substr($u, strlen(self::CID_HOST))));

                    return isset($cidMap[$cid]) ? 'url("' . $cidMap[$cid] . '")' : 'none';
                }
                if (! $allowRemote && preg_match('#^(https?:)?//#i', $u)) {
                    return 'none';
                }

                return $m[0];
            }, $style);
            $el->setAttribute('style', $style);
        }

        // Enlaces: siempre en pestaña nueva y sin referer (HTMLPurifier ya lo hace para http; reforzar).
        foreach ($xpath->query('//a[@href]') as $a) {
            $href = strtolower($a->getAttribute('href'));
            if (str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) {
                continue;
            }
            $a->setAttribute('target', '_blank');
            $a->setAttribute('rel', 'noopener noreferrer');
        }

        $root = $dom->getElementById('mail-root') ?? $xpath->query('//div[@id="mail-root"]')->item(0);
        $out = '';
        foreach ($root?->childNodes ?? [] as $child) {
            $out .= $dom->saveHTML($child);
        }

        return $out;
    }

    private function normalizeCidMap(array $cidMap): array
    {
        $out = [];
        foreach ($cidMap as $cid => $url) {
            $out[strtolower(trim((string) $cid, " <>"))] = (string) $url;
        }

        return $out;
    }
}
