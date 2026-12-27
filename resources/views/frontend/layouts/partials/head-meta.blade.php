{{-- SEO Global (Ecommerce › SEO Global): $seo aplica los ajustes guardados; sin ajustes imprime lo mismo que @yield. --}}
@php $seo = \App\Support\Seo\GlobalSeo::head($__env); @endphp
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<title>{!! $seo->title() !!}</title>
<meta name="description" content="{!! $seo->description('description', 'Equiterm Industries con 35 años de experiencia en ingeniería térmica industrial. Diseñamos, instalamos y mantenemos sistemas de calderas, calentadores y tratamiento de agua para los sectores industrial, alimentario, hotelero y metalmecánico. Soporte técnico especializado disponible 24/7.') !!}" />
<meta name="robots" content="@yield('robots', 'index,follow')" />
<meta name="author" content="Equiterm Industries" />
<meta name="theme-color" content="#1a2940" />
<meta name="google-site-verification" content="B_dbp2j3sqJ2DiovD6PaWCMgvrD_dh-GRtEW3pILS78" />
@if ($seo->google() !== '')
<meta name="google-site-verification" content="{!! $seo->google() !!}" />
@endif
@if ($seo->bing() !== '')
<meta name="msvalidate.01" content="{!! $seo->bing() !!}" />
@endif
<link rel="canonical" href="{!! $seo->url('canonical', 'https://equitermindustries.com.mx/') !!}" />
<link rel="shortcut icon"        type="image/x-icon"  href="{{ asset('images/logo/icon-web/favicon.ico') }}" />
<link rel="icon" type="image/png" sizes="16x16"  href="{{ asset('images/logo/icon-web/favicon-16x16.png') }}" />
<link rel="icon" type="image/png" sizes="32x32"  href="{{ asset('images/logo/icon-web/favicon-32x32.png') }}" />
<link rel="icon" type="image/png" sizes="96x96"  href="{{ asset('images/logo/icon-web/favicon-96x96.png') }}" />
<link rel="icon" type="image/png" sizes="256x256" href="{{ asset('images/logo/icon-web/favicon-256x256.png') }}" />
<link rel="apple-touch-icon"      sizes="57x57"  href="{{ asset('images/logo/icon-web/apple-icon-57x57.png') }}" />
<link rel="apple-touch-icon"      sizes="60x60"  href="{{ asset('images/logo/icon-web/apple-icon-60x60.png') }}" />
<link rel="apple-touch-icon"      sizes="72x72"  href="{{ asset('images/logo/icon-web/apple-icon-72x72.png') }}" />
<link rel="apple-touch-icon"      sizes="76x76"  href="{{ asset('images/logo/icon-web/apple-icon-76x76.png') }}" />
<link rel="apple-touch-icon"      sizes="114x114" href="{{ asset('images/logo/icon-web/apple-icon-114x114.png') }}" />
<link rel="apple-touch-icon"      sizes="120x120" href="{{ asset('images/logo/icon-web/apple-icon-120x120.png') }}" />
<link rel="apple-touch-icon"      sizes="144x144" href="{{ asset('images/logo/icon-web/apple-icon-144x144.png') }}" />
<link rel="apple-touch-icon"      sizes="152x152" href="{{ asset('images/logo/icon-web/apple-icon-152x152.png') }}" />
<link rel="apple-touch-icon"      sizes="180x180" href="{{ asset('images/logo/icon-web/apple-icon-180x180.png') }}" />
<meta name="msapplication-TileImage"   content="{{ asset('images/logo/icon-web/ms-icon-144x144.png') }}" />
<meta name="msapplication-square70x70logo"  content="{{ asset('images/logo/icon-web/ms-icon-70x70.png') }}" />
<meta name="msapplication-square150x150logo" content="{{ asset('images/logo/icon-web/ms-icon-150x150.png') }}" />
<meta name="msapplication-square310x310logo" content="{{ asset('images/logo/icon-web/ms-icon-310x310.png') }}" />
<meta property="og:type"        content="website" />
<meta property="og:locale"      content="es_MX" />
<meta property="og:site_name"   content="Equiterm Industries" />
<meta property="og:title"       content="{!! $seo->ogTitle('Diseñamos, instalamos y mantenemos sistemas de calderas, calentadores y tratamiento de agua para los sectores industrial, alimentario, hotelero y metalmecánico. Soporte técnico especializado disponible 24/7 | Equiterm Industries') !!}" />
<meta property="og:description" content="{!! $seo->description('og_description', 'Diseñamos, instalamos y mantenemos sistemas de calderas, calentadores y tratamiento de agua para los sectores industrial, alimentario, hotelero y metalmecánico. Soporte técnico especializado disponible 24/7') !!}" />
<meta property="og:url"         content="{!! $seo->url('og_url', 'https://equitermindustries.com.mx/') !!}" />
<meta property="og:image"       content="{!! $seo->ogImage('https://equitermindustries.com.mx/images/og-home.jpg') !!}" />
<meta property="og:image:width"  content="1200" />
<meta property="og:image:height" content="630" />
<meta property="og:image:alt"   content="@yield('og_image_alt', 'Equiterm Industries — mantenimiento y servicio de calderas industriales en México')" />
<meta name="twitter:card"        content="summary_large_image" />
<meta name="twitter:title"       content="{!! $seo->ogTitle('Diseñamos, instalamos y mantenemos sistemas de calderas, calentadores y tratamiento de agua para los sectores industrial, alimentario, hotelero y metalmecánico. Soporte técnico especializado disponible 24/7 | Equiterm Industries') !!}" />
<meta name="twitter:description" content="{!! $seo->description('og_description', 'Diseñamos, instalamos y mantenemos sistemas de calderas, calentadores y tratamiento de agua para los sectores industrial, alimentario, hotelero y metalmecánico. Soporte técnico especializado disponible 24/7') !!}" />
<meta name="twitter:image"       content="{!! $seo->ogImage('https://equitermindustries.com.mx/images/og-home.jpg') !!}" />
<meta name="twitter:image:alt"   content="@yield('og_image_alt', 'Equiterm Industries — mantenimiento y servicio de calderas industriales en México')" />
<link rel="preconnect" href="https://www.googletagmanager.com">
<link rel="preconnect" href="https://www.google-analytics.com">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&display=swap" media="print" onload="this.media='all'">
{{--
  Organization, no LocalBusiness: a petición del negocio, por seguridad
  (llamadas de extorsión al número público) no se publica dirección ni
  teléfono en ningún punto del sitio, incluido este bloque leído por
  buscadores. Google exige "address" como campo obligatorio para el tipo
  LocalBusiness (confirmado vía Search Console — sin él, marca el bloque
  como estructurado inválido) — Organization no tiene ese requisito y
  conserva el resto de la información (nombre, logo, sitio, redes) sin
  necesidad de publicar el domicilio.
  Desde SEO Global se puede autorizar publicar teléfono y dirección; solo
  entonces salen aquí y el tipo pasa a LocalBusiness.
--}}
<script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "{!! $seo->orgType() !!}",
    "name": "Equiterm Industries",
    "legalName": {!! $seo->json($seo->orgLegalName()) !!},
@if ($seo->orgPhone() !== '')
    "telephone": {!! $seo->json($seo->orgPhone()) !!},
@endif
@if ($seo->orgAddress() !== '')
    "address": {
      "@type": "PostalAddress",
      "streetAddress": {!! $seo->json($seo->orgAddress()) !!},
      "addressCountry": "MX"
    },
@else
    "address": {
      "@type": "PostalAddress",
      "addressLocality": "Tlaquiltenango",
      "addressRegion": "Morelos",
      "postalCode": "62980",
      "addressCountry": "MX"
    },
@endif
    "url": {!! $seo->json($seo->site()) !!},
    "logo": "{{ asset('images/logo/equiterm-logo-blanco-color-3x.png') }}",
    "email": "administracion@equitermindustries.com.mx",
    "description": "Diseñamos, instalamos y mantenemos sistemas de calderas, calentadores y tratamiento de agua para los sectores industrial, alimentario, hotelero y metalmecánico. Soporte técnico especializado disponible 24/7",
    "sameAs": [
      "https://www.facebook.com/simaricalderas"
    ]
  }
</script>
<script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "WebSite",
    "name": "Equiterm Industries",
    "url": {!! $seo->json($seo->site()) !!},
    "inLanguage": "es-MX",
    "potentialAction": {
      "@type": "SearchAction",
      "target": {!! $seo->json($seo->site() . '/catalogo?q={search_term_string}') !!},
      "query-input": "required name=search_term_string"
    }
  }
</script>
@yield('schema')
{{--
  GA4 (G-RVXX78K31C) y Google Ads (AW-18401897625) ya no se configuran aquí
  directo -- se disparan desde las etiquetas correspondientes dentro de
  Google Tag Manager (contenedor GTM-MXFK4BK9, ver
  frontend.shop.layouts.master). Tenerlos también aquí duplicaba cada
  pageview/conversión: dataLayer recibía dos 'config' por el mismo ID, uno
  de este script y otro del propio GTM.
--}}
