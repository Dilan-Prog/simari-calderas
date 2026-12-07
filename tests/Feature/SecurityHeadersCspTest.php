<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

/**
 * El CSP bloqueaba en silencio los hits de GA4 (que van a
 * region1.google-analytics.com, no a www) y las conversiones de Google Ads:
 * GA no registraba visitas reales de México. Estas aserciones evitan que una
 * edición futura del CSP vuelva a dejar fuera esos dominios.
 */
class SecurityHeadersCspTest extends TestCase
{
    private function directiva(string $nombre): string
    {
        $respuesta = (new SecurityHeaders())->handle(
            Request::create('/', 'GET'),
            fn () => new Response('ok')
        );

        foreach (explode(';', $respuesta->headers->get('Content-Security-Policy')) as $d) {
            $d = trim($d);
            if (str_starts_with($d, $nombre . ' ')) {
                return $d;
            }
        }

        $this->fail("El CSP no tiene la directiva {$nombre}");
    }

    public function test_connect_src_permite_los_envios_de_ga4_y_google_ads(): void
    {
        $connect = $this->directiva('connect-src');

        foreach ([
            'https://*.google-analytics.com',
            'https://*.analytics.google.com',
            'https://*.googletagmanager.com',
            'https://www.google.com',
            'https://*.g.doubleclick.net',
            'https://www.googleadservices.com',
        ] as $origen) {
            $this->assertStringContainsString($origen, $connect);
        }
    }

    public function test_frame_src_permite_el_iframe_de_google_ads(): void
    {
        $this->assertStringContainsString('https://td.doubleclick.net', $this->directiva('frame-src'));
    }

    public function test_script_src_mantiene_gtm(): void
    {
        $this->assertStringContainsString('https://www.googletagmanager.com', $this->directiva('script-src'));
    }
}
