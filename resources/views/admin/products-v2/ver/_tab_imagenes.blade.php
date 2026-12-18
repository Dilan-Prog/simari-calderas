{{-- 2 · IMÁGENES: Galería (12) · Textos alternativos (12, ALV) --}}
@php $imgs = $page['images']['items'] ?? []; $nImg = count($imgs); @endphp
<div class="pv-grid">
    <section class="pv-box pv-s12" aria-label="Galería">
        <div class="pv-box__hd">
            <span class="pv-box__t">Galería</span>
            <span class="pv-box__r"><span class="pv-count">{{ $nImg }} {{ $nImg === 1 ? 'imagen' : 'imágenes' }}</span><span>La primera es la portada</span></span>
        </div>
        <div class="pv-box__bd">
            @if ($nImg)
                <div class="pv-gal">
                    @foreach ($imgs as $i => $m)
                        <figure class="pv-fig dv-tile">
                            <div class="pv-fig__img{{ !empty($m['url']) ? ' has-img' : '' }}" role="img" aria-label="{{ $m['alt'] ?? '' }}">
                                @if (!empty($m['url']))
                                    <img src="{{ $m['url'] }}" alt="{{ $m['alt'] ?? '' }}" loading="lazy">
                                @else
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fi['img'] }}"></path></svg>
                                    {{ pathinfo($m['file'] ?? '', PATHINFO_FILENAME) }}
                                @endif
                                <span class="pv-fig__pos">{{ $m['pos'] ?? ($i + 1) }}</span>
                                @if (!empty($m['cover']))<span class="pv-fig__cover">Portada</span>@endif
                            </div>
                            <figcaption>
                                <span class="pv-fig__f" title="{{ $m['file'] ?? '' }}">{{ $m['file'] ?? '' }}</span>
                                <span class="pv-fig__m">{{ ($m['meta'] ?? '') !== '' ? $m['meta'] : '—' }}</span>
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            @else
                <span class="pv-none">El producto no tiene imágenes.</span>
            @endif
        </div>
    </section>
    <section class="pv-box pv-s12" aria-label="Textos alternativos">
        <div class="pv-box__hd">
            <span class="pv-box__t">Textos alternativos</span>
            <span class="pv-box__r"><span class="pv-count">{{ $nImg }}</span></span>
        </div>
        <div class="pv-box__bd">
            <div class="pv-alv" role="table" aria-label="Textos alternativos">
                <div class="pv-alv__hd pv-cols-img" role="row"><span class="pv-c r" role="columnheader">Pos.</span><span class="pv-c" role="columnheader">Archivo</span><span class="pv-c" role="columnheader">Medidas · peso</span><span class="pv-c" role="columnheader">Texto alternativo</span><span class="pv-c" role="columnheader">Uso</span></div>
                @forelse ($imgs as $i => $m)
                    <div class="pv-alv__row dv-row pv-cols-img" role="row">
                        <span class="pv-c r" role="cell">{{ $m['pos'] ?? ($i + 1) }}</span>
                        <span class="pv-c mono" role="cell" title="{{ $m['file'] ?? '' }}">{{ $m['file'] ?? '' }}</span>
                        <span class="pv-c mute" role="cell" title="{{ $m['meta'] ?? '' }}">{{ ($m['meta'] ?? '') !== '' ? $m['meta'] : '—' }}</span>
                        @if (($m['alt'] ?? '') !== '')
                            <span class="pv-c" role="cell" title="{{ $m['alt'] }}">{{ $m['alt'] }}</span>
                        @else
                            <span class="pv-c none" role="cell" title="Sin dato">—</span>
                        @endif
                        <span class="pv-c mute" role="cell">{{ !empty($m['cover']) ? 'Portada' : 'Galería' }}</span>
                    </div>
                @empty
                    <div class="pv-alv__empty">Sin imágenes.</div>
                @endforelse
            </div>
        </div>
    </section>
</div>
