{{-- 1 · INFORMACIÓN BÁSICA: Datos generales (8) · Estado (4) · Descripción (8) · Proveedor principal (4) --}}
@php
    $info = $page['info'] ?? [];
    $sp = $page['statePill'] ?? null;
    $desc = $info['desc'] ?? [];
    $sup = $info['supplier'] ?? null;
@endphp
<div class="pv-grid">
    <section class="pv-box pv-s8" aria-label="Datos generales">
        <div class="pv-box__hd">
            <span class="pv-box__t">Datos generales</span>
            <span class="pv-box__r"><span class="pv-count">ID {{ $h['id'] ?? '' }}</span></span>
        </div>
        <div class="pv-box__bd">
            @include('admin.products-v2.ver._rows', ['rows' => $info['gen'] ?? [], 'lw' => '140px', 'cols' => 2])
        </div>
    </section>
    <section class="pv-box pv-s4" aria-label="Estado">
        <div class="pv-box__hd">
            <span class="pv-box__t">Estado</span>
            <span class="pv-box__r">@if ($sp)<span class="pv-hpill" style="color: {{ $sp['fg'] ?? '#4b5563' }}; background: {{ $sp['bg'] ?? '#f0f1f3' }};"><i style="background: {{ $sp['dot'] ?? '#9ca3af' }};"></i>{{ $sp['t'] ?? '' }}</span>@endif</span>
        </div>
        <div class="pv-box__bd">
            @include('admin.products-v2.ver._rows', ['rows' => $info['state'] ?? [], 'lw' => '120px', 'cols' => 1])
        </div>
    </section>
    <section class="pv-box pv-s8" aria-label="Descripción">
        <div class="pv-box__hd">
            <span class="pv-box__t">Descripción</span>
            <span class="pv-box__r"><span class="pv-count">{{ number_format((int) ($desc['chars'] ?? 0)) }} car.</span></span>
        </div>
        <div class="pv-box__bd">
            <div class="pv-desc">
                @if (($desc['short'] ?? '') !== '')
                    <p class="pv-desc__short">{{ $desc['short'] }}</p>
                @endif
                @if (trim(strip_tags((string) ($desc['longHtml'] ?? ''))) !== '')
                    <div class="pv-desc__long">{!! $desc['longHtml'] !!}</div>
                @endif
                @if (($desc['short'] ?? '') === '' && trim(strip_tags((string) ($desc['longHtml'] ?? ''))) === '')
                    <span class="pv-empty" title="Sin dato">—</span>
                @endif
            </div>
        </div>
    </section>
    <section class="pv-box pv-s4" aria-label="Proveedor principal">
        <div class="pv-box__hd">
            <span class="pv-box__t">Proveedor principal</span>
            <span class="pv-box__r">@if (!empty($sup['href']))<a class="lnk" href="{{ $sup['href'] }}" style="font-size: 12px;">Abrir proveedor</a>@endif</span>
        </div>
        <div class="pv-box__bd">
            @if ($sup)
                @include('admin.products-v2.ver._rows', ['rows' => $sup['rows'] ?? [], 'lw' => '120px', 'cols' => 1])
            @else
                <span class="pv-none">Sin proveedor principal</span>
            @endif
        </div>
    </section>
</div>
