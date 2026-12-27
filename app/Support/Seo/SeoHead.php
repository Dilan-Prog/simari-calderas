<?php

namespace App\Support\Seo;

use Illuminate\Contracts\View\Factory;

/**
 * Valores del <head> público con los ajustes de SEO Global aplicados. Las secciones de Blade ya vienen escapadas
 * (@section('x', $valor)); lo que sale de los ajustes se escapa aquí. Sin ajustes, devuelve lo mismo que @yield.
 */
class SeoHead
{
    public function __construct(private Factory $view)
    {
    }

    public function title(): string
    {
        return GlobalSeo::title($this->view->yieldContent('title'), true);
    }

    /** El título al compartir sigue al de la página solo cuando son el mismo; uno propio se respeta. */
    public function ogTitle(string $default): string
    {
        $og = $this->view->yieldContent('og_title', $default);

        return $og === $this->view->yieldContent('title') ? $this->title() : $og;
    }

    /** Meta descripción (o la de Open Graph): la de la página; si no tiene, la de respaldo; si tampoco hay, la de siempre. */
    public function description(string $section, string $default): string
    {
        return $this->orSetting($section, $default, GlobalSeo::get('default_description'));
    }

    public function ogImage(string $default): string
    {
        return $this->orSetting('og_image', $default, GlobalSeo::ogImage());
    }

    public function url(string $section, string $default): string
    {
        return GlobalSeo::canonicalUrl($this->view->yieldContent($section, $default));
    }

    /** Código adicional de Google; el que el sitio ya trae escrito se conserva siempre, para no perder la verificación. */
    public function google(): string
    {
        $v = GlobalSeo::get('google_verification');

        return $v === GlobalSeo::BUILT_IN_GOOGLE ? '' : e($v);
    }

    public function bing(): string
    {
        return e(GlobalSeo::get('bing_verification'));
    }

    // ── JSON-LD de la empresa ─────────────────────────────────────────────────

    /** Teléfono y dirección solo salen si se autorizó publicarlos (ver el comentario de head-meta). */
    public function orgPhone(): string
    {
        return GlobalSeo::get('org_publish_contact') === '1' ? GlobalSeo::get('org_phone') : '';
    }

    public function orgAddress(): string
    {
        return GlobalSeo::get('org_publish_contact') === '1' ? GlobalSeo::get('org_address') : '';
    }

    /** LocalBusiness exige dirección; sin ella se queda en Organization. */
    public function orgType(): string
    {
        return $this->orgAddress() !== '' && $this->orgPhone() !== '' ? 'LocalBusiness' : 'Organization';
    }

    public function orgLegalName(): string
    {
        return GlobalSeo::get('org_legal_name') ?: GlobalSeo::DEFAULT_LEGAL_NAME;
    }

    /** Dominio que se declara en el JSON-LD del sitio. */
    public function site(): string
    {
        return GlobalSeo::canonicalUrl('https://' . GlobalSeo::SITE_HOST);
    }

    /** Literal JSON seguro dentro de <script>: «<», «>» y «&» salen como \u003C… */
    public static function json(string $v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function orSetting(string $section, string $default, string $setting): string
    {
        if ($setting !== '' && trim($this->view->yieldContent($section)) === '') {
            return e($setting);
        }

        return $this->view->yieldContent($section, $default);
    }
}
