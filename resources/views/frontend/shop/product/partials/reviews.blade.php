{{-- Reseñas de productos · sección «Opiniones de clientes» de la ficha (diseños 6-tienda y 7-foto-ampliada). Solo se
     pinta con reseñas publicadas ($rvSummary de show.blade.php). Promedio, barras 5 ★…1 ★, tira «Fotos de clientes»,
     cada opinión (estrellas, título, nombre corto, fecha, «Compra verificada», comentario, fotos, respuesta de Equiterm)
     y «Ver las N opiniones» (carga más de /producto/{slug}/opiniones). Visor de fotos: reviews.js (flechas / Esc). --}}
@php
    $rvMax = max(1, max($rvSummary['dist']));
    $rvJson = [
        'more' => route('product.reviews', $product->slug),
        'next' => 2,
        'total' => $rvSummary['count'],
        'reviews' => collect($rvPhotos['reviews'])->union(collect($rvPage['items'])->keyBy('id'))->all(),
    ];
    $rvStarsHtml = function (float $v, string $cls = '') {
        $pct = max(0, min(100, $v / 5 * 100));
        return '<span class="eq-rvs ' . $cls . '" role="img" aria-label="' . number_format($v, 1) . ' de 5 estrellas"><span class="eq-rvs__bg">★★★★★</span><span class="eq-rvs__fg" style="width:' . $pct . '%">★★★★★</span></span>';
    };
@endphp
<section class="eq-rv-section" id="opiniones" aria-labelledby="rv-title" data-rv-section>
    <script type="application/json" data-rv-data>{!! json_encode($rvJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <div class="eq-rv-sum">
        <h2 class="eq-rv-title" id="rv-title">Opiniones de clientes</h2>
        <div class="eq-rv-avg">
            <span class="eq-rv-avg__n">{{ number_format($rvSummary['avg'], 1) }}</span>
            <div>
                {!! $rvStarsHtml($rvSummary['avg'], 'eq-rvs--md') !!}
                <div class="eq-rv-avg__c">{{ $rvSummary['count'] }} {{ $rvSummary['count'] === 1 ? 'opinión de compra verificada' : 'opiniones de compras verificadas' }}</div>
            </div>
        </div>
        <ul class="eq-rv-dist" aria-label="Distribución de calificaciones">
            @foreach ($rvSummary['dist'] as $s => $n)
                <li><span class="eq-rv-dist__l">{{ $s }} ★</span><span class="eq-rv-dist__bar"><span style="width: {{ round($n / $rvMax * 100) }}%"></span></span><span class="eq-rv-dist__n">{{ $n }}</span></li>
            @endforeach
        </ul>
        <p class="eq-rv-note">Solo opinan clientes que compraron este producto en Equiterm.</p>
    </div>

    <div class="eq-rv-body">
        @if ($rvPhotos['total'] > 0)
            <div class="eq-rv-strip">
                <div class="eq-rv-strip__h"><h3>Fotos de clientes <span>({{ $rvPhotos['total'] }})</span></h3>
                    @if ($rvSummary['count'] > count($rvPage['items']))<a href="#rv-list" data-rv-all>Ver todas</a>@endif
                </div>
                <div class="eq-rv-strip__row">
                    @foreach ($rvPhotos['items'] as $ph)
                        <button type="button" class="eq-rv-ph" data-rv-photo data-review="{{ $ph['review'] }}" data-src="{{ $ph['url'] }}" aria-label="Ampliar foto de cliente {{ $loop->iteration }}">
                            <img src="{{ $ph['url'] }}" alt="Foto de un cliente" loading="lazy">
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="eq-rv-list" id="rv-list" data-rv-list>
            @foreach ($rvPage['items'] as $rv)
                <article class="eq-rv-item">
                    <div class="eq-rv-item__h">{!! $rvStarsHtml($rv['rating']) !!}@if ($rv['title'])<h4>{{ $rv['title'] }}</h4>@endif</div>
                    <div class="eq-rv-item__meta">{{ $rv['name'] }} · <time datetime="{{ $rv['iso'] }}">{{ $rv['date'] }}</time>
                        <span class="eq-rv-ok"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/></svg> Compra verificada</span>
                    </div>
                    @if ($rv['body'])<p class="eq-rv-item__body">{{ $rv['body'] }}</p>@endif
                    @if ($rv['photos'])
                        <div class="eq-rv-item__photos">
                            @foreach ($rv['photos'] as $ph)
                                <button type="button" class="eq-rv-ph eq-rv-ph--sm" data-rv-photo data-review="{{ $rv['id'] }}" data-src="{{ $ph['url'] }}" aria-label="Ampliar foto {{ $loop->iteration }} de la opinión de {{ $rv['name'] }}">
                                    <img src="{{ $ph['url'] }}" alt="Foto de {{ $rv['name'] }}" loading="lazy">
                                </button>
                            @endforeach
                        </div>
                    @endif
                    @if ($rv['reply'])
                        <div class="eq-rv-reply"><b>Respuesta de Equiterm Industries</b><p>{{ $rv['reply'] }}</p></div>
                    @endif
                </article>
            @endforeach
        </div>
        @if ($rvPage['more'])
            <button type="button" class="eq-rv-more" data-rv-more>Ver las {{ $rvSummary['count'] }} opiniones</button>
        @endif
    </div>
</section>
