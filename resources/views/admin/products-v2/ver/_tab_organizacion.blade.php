{{-- 4 · ORGANIZACIÓN: Clasificación (6) · Etiquetas (6) · Visibilidad en tienda (6) · SEO (6) --}}
@php
    $org = $page['org'] ?? [];
    $tagChips = $org['tags'] ?? [];
    $seoRows = $org['seo'] ?? [];
    $seoT = (string) ($seoRows[0]['v'] ?? '');
    $seoD = (string) ($seoRows[1]['v'] ?? '');
    $serpT = $seoT !== '' ? $seoT : ($h['name'] ?? '');
@endphp
<div class="pv-grid">
    <section class="pv-box pv-s6" aria-label="Clasificación">
        <div class="pv-box__hd">
            <span class="pv-box__t">Clasificación</span>
            <span class="pv-box__r"></span>
        </div>
        <div class="pv-box__bd">
            @include('admin.products-v2.ver._rows', ['rows' => $org['cls'] ?? [], 'lw' => '160px', 'cols' => 1])
        </div>
    </section>
    <section class="pv-box pv-s6" aria-label="Etiquetas">
        <div class="pv-box__hd">
            <span class="pv-box__t">Etiquetas</span>
            <span class="pv-box__r"><span class="pv-count">{{ count($tagChips) }}</span></span>
        </div>
        <div class="pv-box__bd">
            <div class="pv-stack8">
                <div class="pv-tagchips">
                    @forelse ($tagChips as $c)
                        <span class="pv-chip k-{{ $c['kind'] ?? 'tag' }}" title="{{ $c['tip'] ?? ($c['t'] ?? '') }}">{{ $c['t'] ?? '' }}</span>
                    @empty
                        <span class="pv-none">Sin etiquetas</span>
                    @endforelse
                </div>
                @if (!empty($org['tagRows']))
                    @include('admin.products-v2.ver._rows', ['rows' => $org['tagRows'], 'lw' => '160px', 'cols' => 1])
                @endif
            </div>
        </div>
    </section>
    <section class="pv-box pv-s6" aria-label="Visibilidad en tienda">
        <div class="pv-box__hd">
            <span class="pv-box__t">Visibilidad en tienda</span>
            <span class="pv-box__r"><span class="pv-count">{{ (int) ($org['visOn'] ?? 0) }} de {{ (int) ($org['visAll'] ?? count($org['vis'] ?? [])) }} activas</span></span>
        </div>
        <div class="pv-box__bd">
            @include('admin.products-v2.ver._rows', ['rows' => $org['vis'] ?? [], 'lw' => '160px', 'cols' => 1])
        </div>
    </section>
    <section class="pv-box pv-s6" aria-label="SEO">
        <div class="pv-box__hd">
            <span class="pv-box__t">SEO</span>
            <span class="pv-box__r">@if (($org['seoState'] ?? '') !== '')<span class="pv-count">{{ $org['seoState'] }}</span>@endif</span>
        </div>
        <div class="pv-box__bd">
            <div class="pv-stack12">
                @include('admin.products-v2.ver._rows', ['rows' => $seoRows, 'lw' => '160px', 'cols' => 1])
                <div class="pv-serp">
                    <span class="pv-serp__l">Vista previa en Google</span>
                    <div class="pv-serp__card">
                        <span class="pv-serp__url">equitermindustries.com.mx › producto › {{ $h['slug'] ?? '' }}</span>
                        <span class="pv-serp__t" title="{{ $serpT }}">{{ $serpT }}</span>
                        <span class="pv-serp__d">{{ $seoD }}</span>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
