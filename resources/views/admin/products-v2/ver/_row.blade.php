{{-- Una fila etiqueta/valor del modo ver (ProductoVer.dc.html · pvR). Lee $r con la forma del contrato:
     l, v, sub, mono, strong, strike, pill{fg,bg,dot}, chips[{t,tip,kind}], href. Sin valor ni chips → «—». --}}
@php
    $rv = $r['v'] ?? null;
    $rv = ($rv === null || $rv === '') ? null : (string) $rv;
    $rChips = $r['chips'] ?? [];
    $rPill = $r['pill'] ?? null;
    $rEmpty = $rv === null && empty($rChips);
    $rSub = (string) ($r['sub'] ?? '');
@endphp
<div class="dv-row">
    <span class="dv-lbl" title="{{ $r['l'] ?? '' }}">{{ $r['l'] ?? '' }}</span>
    <span class="dv-val">
        @if ($rEmpty)
            <span class="pv-empty" title="Sin dato">—</span>
        @elseif ($rPill && $rv !== null)
            <span class="pv-pill" style="color: {{ $rPill['fg'] ?? '#4b5563' }}; background: {{ $rPill['bg'] ?? '#f0f1f3' }};"><i style="background: {{ $rPill['dot'] ?? '#9ca3af' }};"></i>{{ $rv }}</span>
        @elseif (!empty($r['href']) && $rv !== null)
            <a class="lnk" href="{{ $r['href'] }}">{{ $rv }}</a>
        @elseif ($rv !== null)
            <span class="pv-txt{{ !empty($r['strong']) ? ' is-strong' : '' }}{{ !empty($r['mono']) ? ' is-mono' : '' }}{{ !empty($r['strike']) ? ' is-strike' : '' }}" title="{{ $rv }}"
                  @if (is_numeric($r['strong'] ?? null)) style="font-weight: {{ (int) $r['strong'] }};" @endif>{{ $rv }}</span>
        @endif
        @foreach ($rChips as $c)
            <span class="pv-chip k-{{ $c['kind'] ?? 'tag' }}" title="{{ $c['tip'] ?? ($c['t'] ?? '') }}">{{ $c['t'] ?? '' }}</span>
        @endforeach
        @if ($rSub !== '')
            <span class="pv-sub">{{ $rSub }}</span>
        @endif
    </span>
</div>
