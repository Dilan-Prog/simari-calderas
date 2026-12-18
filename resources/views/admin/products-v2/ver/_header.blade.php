{{-- Encabezado del producto (modo ver): portada, nombre + «Modo ver», SKU/Tipo, 6 datos clave y pestañas. --}}
@php
    $cover = $h['cover'] ?? null;
    $coverFile = $cover['file'] ?? '';
    $coverShort = $coverFile !== '' ? pathinfo($coverFile, PATHINFO_FILENAME) : 'Sin imagen';
    $toneCls = ['good' => ' is-good', 'warn' => ' is-warn', 'bad' => ' is-bad'];
@endphp
<section class="pv-head" aria-label="Encabezado del producto">
    <div class="pv-head__grid">
        <div class="pv-id">
            <button type="button" class="pv-cover{{ !empty($cover['url']) ? ' has-img' : '' }}" data-pv-goto="imagenes"
                    aria-label="Portada: {{ $coverFile ?: 'sin imagen' }}. Abrir Imágenes" title="Portada · {{ $coverFile ?: 'sin imagen' }}">
                @if (!empty($cover['url']))
                    <img src="{{ $cover['url'] }}" alt="{{ $cover['alt'] ?? '' }}" loading="lazy">
                @else
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fi['img'] }}"></path></svg>
                    <span class="pv-cover__n">{{ $coverShort }}</span>
                @endif
            </button>
            <div class="pv-id__txt">
                <div class="pv-id__line">
                    <h1 class="pv-h1" title="{{ $h['name'] ?? '' }}">{{ $h['name'] ?? '' }}</h1>
                    <span class="pv-modechip" title="Modo ver: solo lectura"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fi['eye'] }}"></path></svg>Modo ver</span>
                </div>
                <div class="pv-idgrid">
                    <span class="pv-idgrid__l">SKU</span><b class="pv-idgrid__sku">{{ $h['sku'] ?? '' }}</b>
                    <span class="pv-idgrid__l">Tipo</span>
                    <span class="pv-idgrid__tipo">@if (!empty($h['typeCode']))<b>{{ $h['typeCode'] }}</b> · {{ $h['typeName'] ?? '' }}@else<span class="pv-empty" title="Sin dato">—</span>@endif</span>
                </div>
            </div>
        </div>
        <div class="pv-tiles" aria-label="Datos clave">
            @foreach (($page['tiles'] ?? []) as $k)
                @php $kv = ($k['v'] ?? '') === '' || ($k['v'] ?? null) === null ? null : (string) $k['v']; @endphp
                <button type="button" class="dv-tile" data-pv-goto="{{ $k['tab'] ?? 'precio' }}" title="{{ $k['l'] ?? '' }}">
                    <span class="pv-tile__l">{{ $k['l'] ?? '' }}</span>
                    @if (!empty($k['pill']) && $kv !== null)
                        <span class="pv-tile__pill" style="color: {{ $k['pill']['fg'] ?? '#4b5563' }}; background: {{ $k['pill']['bg'] ?? '#f0f1f3' }};"><i style="background: {{ $k['pill']['dot'] ?? '#9ca3af' }};"></i>{{ $kv }}</span>
                    @elseif ($kv === null || $kv === '—')
                        <span class="pv-tile__v is-empty" title="Sin dato">—</span>
                    @else
                        <span class="pv-tile__v{{ $toneCls[$k['tone'] ?? 'default'] ?? '' }}">{{ $kv }}</span>
                    @endif
                    <span class="pv-tile__s">{{ $k['s'] ?? '' }}</span>
                </button>
            @endforeach
        </div>
    </div>
    <div class="pv-tabsrow">
        <div class="pv-tabs" role="tablist" aria-label="Secciones del producto">
            @foreach (($page['tabs'] ?? []) as $t)
                @php
                    $on = $t['key'] === $activeTab;
                    $ic = $fi[$t['icon'] ?? ''] ?? ($fi[$tabIcon[$t['key']] ?? 'info'] ?? $fi['info']);
                @endphp
                <button type="button" class="ftab" role="tab" id="pv-tab-{{ $t['key'] }}" aria-controls="pv-panel-{{ $t['key'] }}"
                        aria-selected="{{ $on ? 'true' : 'false' }}" tabindex="{{ $on ? '0' : '-1' }}" data-pv-tab="{{ $t['key'] }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $ic }}"></path></svg>
                    {{ $t['label'] }}
                    @if (($t['count'] ?? null) !== null && ($t['count'] ?? '') !== '')
                        <span class="pv-tabcount">{{ $t['count'] }}</span>
                    @endif
                </button>
            @endforeach
        </div>
        <span class="pv-mod">Modificado {{ $h['updated'] ?? '—' }}@if (!empty($h['updatedBy'])) · {{ $h['updatedBy'] }}@endif</span>
    </div>
</section>
