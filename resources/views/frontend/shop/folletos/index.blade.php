@extends('frontend.shop.layouts.master')

{{--
  Folletos por marca + visor. Los folletos se arman con los productos de la tienda
  (App\Support\Brochures); cada hoja es HTML de 612 x 792 pt que se pinta dentro de
  un shadow root para que sus estilos no se mezclen con los de la tienda.
  El visor vive en public/js/frontend/folletos.js.
--}}
@php
    // about.css solo aporta aquí los estilos comunes (shared.css): sus reglas van bajo .eq-shop-about.
    $shopVite = ['resources/css/frontend/shop/about.css', 'resources/js/frontend/shop/base.js'];

    $folletos = array_values(collect($folletos)->all());
    $abierto = $abierto ?? null;
    $proximos = $proximos ?? [];
    $pagina = max(1, (int) ($pagina ?? 1));
    $actual = $abierto ? collect($folletos)->firstWhere('slug', $abierto) : null;
    $destacado = $folletos[0] ?? null;
    $otros = array_slice($folletos, 1);

    $metaTitle = ($actual['title'] ?? 'Folletos y catálogos') . ' — Equiterm Industries';
    $metaDescription = $actual
        ? $actual['title'] . ': ' . $actual['products'] . ' productos con modelos, características y precios. Hojéalo en línea o descarga el PDF.'
        : 'Hojea en línea los catálogos por marca de Equiterm Industries: productos, modelos, precios y servicios. También puedes descargarlos en PDF.';
    $canonicalUrl = $actual ? route('folletos.show', $actual['slug']) : route('folletos.index');

    // Datos que usa el visor; las hojas se piden hasta que se abre un folleto.
    $visor = [
        'inicio' => route('folletos.index'),
        'abierto' => $actual['slug'] ?? null,
        'pagina' => $pagina,
        'folletos' => array_map(fn ($f) => [
            'slug' => $f['slug'],
            'title' => $f['title'],
            'logo' => $f['logo_url'] ?? null,
            'brand' => $f['brand'] ?? '',
            'url' => route('folletos.show', $f['slug']),
            'hojas' => route('folletos.pages', $f['slug']),
            'pdf' => route('folletos.pdf', $f['slug']),
        ], $folletos),
    ];

    $hoja = fn (string $html): string => '<span class="fol-mini" inert aria-hidden="true"><span class="fol-host"><template shadowrootmode="open"><style>:host{all:initial;display:block}'
        . ($css ?? '') . '</style>' . $html . '</template></span></span>';
    $asset = fn (string $path): string => asset($path) . '?v=' . @filemtime(public_path($path));
    $icono = fn (string $d): string => '<svg class="fol-i" viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';
    $bajar = $icono('<path d="M12 4v11m-5-4l5 5 5-5M5 20h14"/>');
@endphp

@section('title', $metaTitle)
@section('description', $metaDescription)
@section('canonical', $canonicalUrl)
@section('og_title', $metaTitle)
@section('og_description', $metaDescription)
@section('og_url', $canonicalUrl)

@section('content')
<link rel="stylesheet" href="{{ $asset('css/frontend/folletos.css') }}">
<div class="fol">
    <div class="fol-w">
        <nav class="fol-crumbs" aria-label="Ruta de navegación">
            <a href="{{ route('home') }}">Inicio</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Folletos</span>
        </nav>
        <h1>Folletos</h1>

        @if ($destacado)
            <p class="fol-lead">Hojea nuestros catálogos por marca, busca un modelo o descarga el PDF para compartirlo.</p>

            <section class="fol-main" aria-labelledby="fol-destacado" style="--c: {{ $destacado['color'] ?? '#141516' }}">
                <a class="fol-stage" href="{{ route('folletos.show', $destacado['slug']) }}" data-folleto="{{ $destacado['slug'] }}" aria-label="Abrir {{ $destacado['title'] }}">
                    @if (! empty($destacado['second']))
                        <span class="fol-second">{!! $hoja($destacado['second']) !!}</span>
                    @endif
                    <span class="fol-first">{!! $hoja($destacado['cover']) !!}</span>
                </a>
                <div class="fol-info">
                    @if (! empty($destacado['logo_url']))
                        <img class="fol-logo" src="{{ $destacado['logo_url'] }}" alt="{{ $destacado['brand'] }}">
                    @endif
                    <h2 id="fol-destacado">{{ $destacado['title'] }}</h2>
                    <p>{{ $destacado['description'] }}</p>
                    <ul class="fol-facts">
                        <li><b>{{ $destacado['products'] }}</b> productos</li>
                        <li><b>{{ $destacado['pages'] }}</b> hojas</li>
                        <li><b>{{ $destacado['updated'] }}</b> actualizado</li>
                    </ul>
                    <div class="fol-btns">
                        <a class="fol-btn fol-btn--main" href="{{ route('folletos.show', $destacado['slug']) }}" data-folleto="{{ $destacado['slug'] }}">Ver folleto</a>
                        <a class="fol-btn fol-btn--line" href="{{ route('folletos.pdf', $destacado['slug']) }}" rel="nofollow" download>{!! $bajar !!}Descargar PDF</a>
                    </div>
                </div>
            </section>

            @if ($otros || $proximos)
                <section class="fol-grid" aria-label="Más folletos">
                    @foreach ($otros as $f)
                        <article class="fol-card">
                            <a class="fol-cover" href="{{ route('folletos.show', $f['slug']) }}" data-folleto="{{ $f['slug'] }}" aria-label="Abrir {{ $f['title'] }}">{!! $hoja($f['cover']) !!}</a>
                            <h3>{{ $f['title'] }}</h3>
                            <p>{{ $f['description'] }}</p>
                            <div class="fol-btns">
                                <a class="fol-btn fol-btn--line" href="{{ route('folletos.show', $f['slug']) }}" data-folleto="{{ $f['slug'] }}">Ver folleto</a>
                                <a class="fol-btn" href="{{ route('folletos.pdf', $f['slug']) }}" rel="nofollow" download aria-label="Descargar PDF de {{ $f['title'] }}">Descargar PDF</a>
                            </div>
                        </article>
                    @endforeach
                    @foreach ($proximos as $f)
                        <article class="fol-card">
                            <div class="fol-cover">{!! $hoja($f['cover']) !!}</div>
                            <h3>{{ $f['title'] }}, próximamente</h3>
                            <p>{{ $f['description'] }}</p>
                            <div class="fol-btns">
                                <a class="fol-btn fol-btn--line" href="{{ $f['whatsapp'] }}" target="_blank" rel="noopener">Preguntar por WhatsApp</a>
                            </div>
                        </article>
                    @endforeach
                </section>
            @endif

            <p class="fol-note">Los folletos en línea muestran los productos y precios vigentes de la tienda. El PDF conserva la información del día en que lo descargas. Los precios pueden cambiar sin previo aviso.</p>
        @else
            <p class="fol-lead">Por ahora no hay folletos publicados. Mientras tanto, puedes ver todos los productos en el <a href="{{ route('catalog.index') }}">catálogo de la tienda</a>.</p>
        @endif
    </div>
</div>

@if ($destacado)
<div class="fol-v" id="fol-v" role="dialog" aria-modal="true" aria-labelledby="fol-t">
    <div class="fol-top">
        <h2><span class="fol-chip" id="fol-chip"><img id="fol-logo" alt=""></span><span id="fol-t"></span></h2>
        <div class="fol-find">
            {!! $icono('<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>') !!}
            <input id="fol-q" type="search" placeholder="Buscar en el folleto" aria-label="Buscar en el folleto" autocomplete="off" aria-controls="fol-hits">
        </div>
        <button type="button" class="fol-ib" id="fol-share" aria-label="Compartir" title="Compartir" aria-expanded="false" aria-controls="fol-menu">{!! $icono('<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 10.5l6.8-4M8.6 13.5l6.8 4"/>') !!}</button>
        <a class="fol-btn fol-pdf" id="fol-pdf" rel="nofollow" download aria-label="Descargar PDF">{!! $bajar !!}<span>Descargar PDF</span></a>
        <button type="button" class="fol-ib" id="fol-close" aria-label="Cerrar folleto" title="Cerrar">{!! $icono('<path d="M6 6l12 12M18 6L6 18"/>') !!}</button>
        <div class="fol-pop fol-hits" id="fol-hits" aria-live="polite"></div>
        <div class="fol-pop fol-menu" id="fol-menu">
            <button type="button" id="fol-copy">{!! $icono('<path d="M10 14a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-5.7-5.7l-1.5 1.5M14 10a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 5.7 5.7l1.5-1.5"/>') !!}Copiar enlace</button>
            <a id="fol-wa" target="_blank" rel="noopener">{!! $icono('<path d="M4 20l1.3-4A8 8 0 1 1 8.3 18.9z"/>') !!}Enviar por WhatsApp</a>
        </div>
    </div>
    <div class="fol-sg" id="fol-sg">
        <div class="fol-zm" id="fol-zm"><div class="fol-bk" id="fol-bk"></div></div>
        <div class="fol-state" id="fol-state" role="status"></div>
        <button type="button" class="fol-ar fol-ar--p" id="fol-prev" aria-label="Página anterior">{!! $icono('<path d="M15 5l-7 7 7 7"/>') !!}</button>
        <button type="button" class="fol-ar fol-ar--n" id="fol-next" aria-label="Página siguiente">{!! $icono('<path d="M9 5l7 7-7 7"/>') !!}</button>
        <div class="fol-all" id="fol-all"><ol aria-label="Todas las páginas"></ol></div>
    </div>
    <div class="fol-bar" id="fol-bar">
        <button type="button" class="fol-ib fol-end" id="fol-start" aria-label="Primera página" title="Primera página">{!! $icono('<path d="M18 5l-7 7 7 7M7 5v14"/>') !!}</button>
        <label class="fol-num"><span class="sr-only">Ir a la página</span><input id="fol-p" inputmode="numeric" autocomplete="off"><span>de <span id="fol-total"></span></span></label>
        <button type="button" class="fol-ib fol-end" id="fol-last" aria-label="Última página" title="Última página">{!! $icono('<path d="M6 5l7 7-7 7M17 5v14"/>') !!}</button>
        <i class="fol-sep"></i>
        <button type="button" class="fol-ib" id="fol-out" aria-label="Alejar" title="Alejar">{!! $icono('<path d="M5 12h14"/>') !!}</button>
        <span class="fol-pc" id="fol-pc">100%</span>
        <button type="button" class="fol-ib" id="fol-in" aria-label="Acercar" title="Acercar">{!! $icono('<path d="M5 12h14M12 5v14"/>') !!}</button>
        <i class="fol-sep"></i>
        <button type="button" class="fol-ib" id="fol-thumbs" aria-label="Ver todas las páginas" title="Todas las páginas" aria-pressed="false">{!! $icono('<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"/>') !!}</button>
        <button type="button" class="fol-ib" id="fol-full" aria-label="Pantalla completa" title="Pantalla completa">{!! $icono('<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>') !!}</button>
    </div>
    <div class="fol-toast" id="fol-toast" role="status"></div>
</div>
<script type="application/json" id="fol-data">{!! json_encode($visor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script src="{{ $asset('js/frontend/folletos.js') }}" defer></script>
@endif
@endsection
