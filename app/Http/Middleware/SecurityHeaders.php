<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Cabeceras de seguridad base — no existía ninguna antes de esto, ni en
 * middleware ni en .htaccess, y no hay config de servidor versionada en el
 * repo que las delegue. El CSP incluye explícitamente los orígenes que la
 * app ya carga (Google Tag Manager/Analytics, Google Fonts — ver
 * resources/views/frontend/layouts/partials/head-meta.blade.php) para no
 * romper nada existente.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // En local, el servidor de Vite (npm run dev) sirve assets/HMR desde
        // un origen distinto (127.0.0.1:5173 por defecto) — sin permitirlo
        // explícitamente en el CSP, el navegador bloquea en silencio todos los
        // <script>/<link>/WebSocket de Vite y la página queda sin estilos ni
        // JS, aunque el servidor responda bien (se ve como "Failed to fetch"
        // en devtools, no un error de Laravel). No aplica en producción,
        // donde no corre ningún dev server.
        $viteDevOrigins = app()->environment('local')
            ? ['http://127.0.0.1:5173', 'http://localhost:5173', 'ws://127.0.0.1:5173', 'ws://localhost:5173']
            : [];

        // Payment Brick de Mercado Pago (checkout público) carga su SDK desde
        // sdk.mercadopago.com, hace llamadas de validación/BIN a
        // api.mercadopago.com, y renderiza los campos de tarjeta en un
        // iframe propio (cumplimiento PCI -- el número/CVV nunca tocan nuestro
        // DOM) servido desde mercadopago.com/mercadolibre.com; sus assets
        // estáticos (fuentes/íconos) viven en mlstatic.com. Se permiten los
        // subdominios completos de las 3 familias en vez de listar hosts
        // sueltos porque el SDK los reparte entre varios (http2.mlstatic.com,
        // www.mercadopago.com.mx, etc.) y no está documentado como una lista
        // cerrada -- sin esto el navegador bloquea el script en silencio
        // (se ve como fallo de red en devtools, no como error de CSP a
        // simple vista) sin importar si la página es HTTP o HTTPS.
        // Microsoft Clarity: la etiqueta sale de www.clarity.ms, carga su script
        // desde scripts.clarity.ms y envía los datos a subdominios *.clarity.ms
        // (y c.bing.com para el enlace con Bing Webmaster Tools).
        $clarity = 'https://*.clarity.ms';

        // GA4 y Google Ads (ambos disparados desde GTM). GA4 ya no envía los
        // hits a www.google-analytics.com sino a region1.google-analytics.com
        // (y en algunos casos a *.analytics.google.com); con solo el host www
        // en connect-src el navegador bloqueaba cada /g/collect en silencio y
        // la propiedad no registraba ninguna visita real de México. Ads manda
        // conversiones y remarketing a google.com, doubleclick y
        // googleadservices, y usa un iframe de td.doubleclick.net. Lista
        // tomada de la guía de CSP de Google Tag Platform.
        $googleConnect = 'https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com https://www.google.com https://*.g.doubleclick.net https://www.googleadservices.com https://pagead2.googlesyndication.com';
        $googleScript = 'https://www.googletagmanager.com https://www.google-analytics.com https://www.googleadservices.com https://www.google.com https://googleads.g.doubleclick.net';
        $googleFrame = 'https://td.doubleclick.net https://www.googletagmanager.com';

        $mercadoPagoScript = 'https://sdk.mercadopago.com https://*.mlstatic.com';
        $mercadoPagoConnect = 'https://*.mercadopago.com https://*.mlstatic.com';
        $mercadoPagoFrame = 'https://*.mercadopago.com https://*.mercadolibre.com';
        $mercadoPagoStyle = 'https://*.mlstatic.com';

        $csp = implode('; ', [
            "default-src 'self'",
            // 'unsafe-eval' es necesario porque Alpine.js (usado en todo el
            // storefront: mega-menú, carrito, checkout, galería de producto)
            // evalúa las expresiones de x-show/x-data/x-text con `new Function()`
            // internamente — sin esto, Alpine nunca lanza una excepción visible
            // al usuario, simplemente deja de evaluar condiciones y los
            // elementos x-show quedan permanentemente en su estado inicial del
            // DOM (visible), como el mega-menú "Próximamente" que nunca cierra.
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' {$googleScript} {$clarity} {$mercadoPagoScript}" . (app()->environment('local') ? ' http://127.0.0.1:5173 http://localhost:5173' : ''),
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com {$mercadoPagoStyle}" . (app()->environment('local') ? ' http://127.0.0.1:5173 http://localhost:5173' : ''),
            "font-src 'self' https://fonts.gstatic.com https://*.mlstatic.com",
            "img-src 'self' data: https:",
            "connect-src 'self' {$googleConnect} {$clarity} https://c.bing.com {$mercadoPagoConnect}" . (app()->environment('local') ? ' ' . implode(' ', $viteDevOrigins) : ''),
            "frame-src 'self' {$googleFrame} {$mercadoPagoFrame}",
            "frame-ancestors 'self'",
        ]);
        // Una respuesta que ya trae su propia política más estricta (p. ej. el cuerpo de un correo
        // en Gestión de correos, que se muestra en un iframe aislado) la conserva.
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $csp);
        }

        return $response;
    }
}
