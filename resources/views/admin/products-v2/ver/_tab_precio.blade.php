{{-- 3 · PRECIO E INVENTARIO: Precio (6) · Margen (6) · Existencia por almacén (12) · Reposición (6) · Envío (6) --}}
@php
    $pr = $page['price'] ?? [];
    $mg = $pr['margin'] ?? null;
    $wh = $pr['warehouses'] ?? [];
    $whRows = $wh['rows'] ?? [];
    $whTot = $wh['total'] ?? null;
    $pvNum = function ($n) {
        if ($n === null || $n === '') return '—';
        return is_numeric($n) ? number_format((float) $n, fmod((float) $n, 1) ? 2 : 0) : (string) $n;
    };
    $mgLvl = (int) ($mg['level'] ?? 0);
    $mgPct = $mg['pct'] ?? null;
    $mgTxt = $mgPct === null || $mgPct === '' ? '—' : (is_numeric($mgPct) ? number_format((float) $mgPct, 1) . ' %' : (string) $mgPct);
    $mgW = $mg['widthPct'] ?? 0;
    $mgW = is_numeric($mgW) ? max(0, min(100, (float) $mgW)) . '%' : (string) $mgW;
    $wMap = ['600' => ' w6', '700' => ' w7', '800' => ' w8'];
@endphp
<div class="pv-grid">
    <section class="pv-box pv-s6" aria-label="Precio">
        <div class="pv-box__hd">
            <span class="pv-box__t">Precio</span>
            <span class="pv-box__r"><span class="pv-count">{{ $pr['currency'] ?? 'MXN' }} · lista pública</span></span>
        </div>
        <div class="pv-box__bd">
            @include('admin.products-v2.ver._rows', ['rows' => $pr['rows'] ?? [], 'lw' => '170px', 'cols' => 1])
        </div>
    </section>
    <section class="pv-box pv-s6" aria-label="Margen">
        <div class="pv-box__hd">
            <span class="pv-box__t">Margen</span>
            <span class="pv-box__r pv-mgh l{{ $mgLvl }}">
                @if ($mg && ($mg['tag'] ?? '') !== '')<span class="pv-mg__tag" title="Semáforo del margen: menos de 15 % rojo · de 15 a 30 % ámbar · 30 % o más verde">{{ $mg['tag'] }}</span>@endif
                <b class="pv-mg__pct">{{ $mgTxt }}</b>
            </span>
        </div>
        <div class="pv-box__bd">
            @if ($mg)
                <div class="pv-mg l{{ $mgLvl }}">
                    <span class="pv-mg__bar" aria-hidden="true" title="Semáforo del margen: menos de 15 % rojo · de 15 a 30 % ámbar · 30 % o más verde"><span style="width: {{ $mgW }};"></span></span>
                    <div class="pv-mg__rows" role="table" aria-label="Desglose del margen">
                        @foreach (($mg['rows'] ?? []) as $r)
                            @php
                                $st = $r['strong'] ?? false;
                                $wc = is_numeric($st) ? ($wMap[(string) (int) $st] ?? '') : ($st ? ' w7' : '');
                            @endphp
                            <div class="pv-mg__row dv-row{{ $wc }}{{ !empty($r['sep']) ? ' is-sep' : '' }}" role="row" title="{{ ($r['l'] ?? '') . ': ' . ($r['v'] ?? '') }}">
                                <span role="cell">{{ $r['l'] ?? '' }}@if (!empty($r['est'])) <span class="pv-est">estimado</span>@endif</span>
                                <span role="cell">{{ ($r['v'] ?? '') !== '' ? $r['v'] : '—' }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                <span class="pv-none">Sin datos de costo para calcular el margen.</span>
            @endif
        </div>
    </section>
    <section class="pv-box pv-s12" aria-label="Existencia por almacén">
        <div class="pv-box__hd">
            <span class="pv-box__t">Existencia por almacén</span>
            <span class="pv-box__r"><span class="pv-count">{{ count($whRows) }} {{ count($whRows) === 1 ? 'almacén' : 'almacenes' }}</span>@if (!empty($wh['movementsHref']))<a class="lnk" href="{{ $wh['movementsHref'] }}" style="font-size: 12px;">Ver movimientos</a>@endif</span>
        </div>
        <div class="pv-box__bd">
            <div class="pv-alv" role="table" aria-label="Existencia por almacén">
                <div class="pv-alv__hd pv-cols-wh" role="row"><span class="pv-c" role="columnheader">Almacén</span><span class="pv-c" role="columnheader">Nombre</span><span class="pv-c r" role="columnheader">Existencia</span><span class="pv-c r" role="columnheader">Apartado</span><span class="pv-c r" role="columnheader">Disponible</span><span class="pv-c" role="columnheader">Unidad</span><span class="pv-c" role="columnheader">Ubicación</span></div>
                @forelse ($whRows as $w)
                    <div class="pv-alv__row dv-row pv-cols-wh" role="row" style="font-weight: 500;">
                        <span class="pv-c code" role="cell" title="{{ $w['code'] ?? '' }}">{{ ($w['code'] ?? '') !== '' ? $w['code'] : '—' }}</span>
                        <span class="pv-c" role="cell" title="{{ $w['name'] ?? '' }}">{{ $w['name'] ?? '' }}</span>
                        <span class="pv-c r" role="cell">{{ $pvNum($w['qty'] ?? null) }}</span>
                        <span class="pv-c r res{{ (float) ($w['reserved'] ?? 0) > 0 ? ' has' : '' }}" role="cell">{{ $pvNum($w['reserved'] ?? 0) }}</span>
                        <span class="pv-c r b7" role="cell">{{ $pvNum($w['available'] ?? null) }}</span>
                        <span class="pv-c mute" role="cell">{{ $wh['unit'] ?? '' }}</span>
                        <span class="pv-c mono mute" role="cell" title="{{ $w['location'] ?? '' }}">{{ ($w['location'] ?? '') !== '' ? $w['location'] : '—' }}</span>
                    </div>
                @empty
                    <div class="pv-alv__empty">Sin existencia registrada en almacenes.</div>
                @endforelse
                @if ($whRows && $whTot)
                    <div class="pv-alv__row dv-row pv-cols-wh is-total" role="row">
                        <span class="pv-c code" role="cell">Σ</span>
                        <span class="pv-c" role="cell">Total</span>
                        <span class="pv-c r" role="cell">{{ $pvNum($whTot['qty'] ?? null) }}</span>
                        <span class="pv-c r res{{ (float) ($whTot['reserved'] ?? 0) > 0 ? ' has' : '' }}" role="cell">{{ $pvNum($whTot['reserved'] ?? 0) }}</span>
                        <span class="pv-c r b7" role="cell">{{ $pvNum($whTot['available'] ?? null) }}</span>
                        <span class="pv-c mute" role="cell">{{ $wh['unit'] ?? '' }}</span>
                        <span class="pv-c mono mute" role="cell"></span>
                    </div>
                @endif
            </div>
        </div>
    </section>
    <section class="pv-box pv-s6" aria-label="Reposición">
        <div class="pv-box__hd">
            <span class="pv-box__t">Reposición</span>
            <span class="pv-box__r"></span>
        </div>
        <div class="pv-box__bd">
            @include('admin.products-v2.ver._rows', ['rows' => $pr['replenish'] ?? [], 'lw' => '170px', 'cols' => 1])
        </div>
    </section>
    <section class="pv-box pv-s6" aria-label="Envío">
        <div class="pv-box__hd">
            <span class="pv-box__t">Envío</span>
            <span class="pv-box__r"></span>
        </div>
        <div class="pv-box__bd">
            @include('admin.products-v2.ver._rows', ['rows' => $pr['shipping'] ?? [], 'lw' => '170px', 'cols' => 1])
        </div>
    </section>
</div>
