<?php

namespace Tests\Unit;

use App\Support\TrafficChannel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TrafficChannelTest extends TestCase
{
    /** @dataProvider cases */
    #[DataProvider('cases')]
    public function test_clasifica(string $expected, array $params, ?string $referrer): void
    {
        $this->assertSame($expected, TrafficChannel::classify($params, $referrer, 'www.equitermindustries.com.mx'));
    }

    public static function cases(): array
    {
        return [
            'google' => ['google_organico', [], 'https://www.google.com/'],
            'google mx' => ['google_organico', [], 'https://www.google.com.mx/'],
            'google es' => ['google_organico', [], 'https://www.google.es/'],
            'app de google' => ['google_organico', [], 'android-app://com.google.android.googlequicksearchbox/'],
            'listado gratuito' => ['google_organico', ['srsltid' => 'Afm'], null],
            'utm organico' => ['google_organico', ['utm_source' => 'google', 'utm_medium' => 'organic'], null],
            'gclid gana al referrer' => ['google_ads', ['gclid' => 'x'], 'https://www.google.com/'],
            'gbraid' => ['google_ads', ['gbraid' => 'x'], null],
            'cpc sin gclid' => ['google_ads', ['utm_source' => 'google', 'utm_medium' => 'cpc'], null],
            'perfil de negocio' => ['google_maps', ['utm_source' => 'google', 'utm_medium' => 'organic', 'utm_campaign' => 'gbp_perfil'], null],
            'maps' => ['google_maps', [], 'https://maps.google.com/'],
            'gmail no es busqueda' => ['correo', [], 'https://mail.google.com/'],
            'gemini' => ['ia', [], 'https://gemini.google.com/'],
            'chatgpt utm' => ['ia', ['utm_source' => 'chatgpt.com'], null],
            'bing' => ['buscador', [], 'https://www.bing.com/search?q=x'],
            'facebook' => ['redes', [], 'https://l.facebook.com/'],
            'dominio parecido a google' => ['referido', [], 'https://notgoogle.com/'],
            'subdominio falso' => ['referido', [], 'https://google.com.ejemplo.net/'],
            'otro sitio' => ['referido', [], 'https://directorio.mx/calderas'],
            'propio' => ['directo', [], 'https://equitermindustries.com.mx/catalogo'],
            'mercado pago' => ['directo', [], 'https://www.mercadopago.com.mx/checkout'],
            'facebook sin procedencia' => ['redes', ['fbclid' => 'x'], null],
            'fbclid con etiqueta de anuncio' => ['redes_ads', ['fbclid' => 'x', 'utm_source' => 'fb', 'utm_medium' => 'paid_social'], null],
            'publicacion etiquetada' => ['redes', ['utm_source' => 'facebook', 'utm_medium' => 'social'], null],
            'tiktok' => ['redes_ads', ['ttclid' => 'x'], null],
            'linkedin' => ['redes_ads', ['li_fat_id' => 'x'], null],
            'bing ads' => ['bing_ads', ['msclkid' => 'x'], 'https://www.bing.com/'],
            'nada' => ['directo', [], null],
        ];
    }

    public function test_limpia_la_url(): void
    {
        $this->assertSame('https://a.mx/b', TrafficChannel::cleanUrl('https://a.mx/b?email=x@y.com#z'));
        $this->assertNull(TrafficChannel::cleanUrl(''));
    }
}
