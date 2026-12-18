{{-- Una fila etiqueta/valor del modo ver (PedidoVer.dc.html · pvR). $r: l, v, sub, mono, strong, strike, tone|pill{fg,bg,dot},
     chips[{t,tip,tone}], href. Sin valor ni chips → «—». --}}
@php
    $rv = $r['v'] ?? null;
    $rv = ($rv === null || $rv === '') ? null : (string) $rv;
    $rChips = $r['chips'] ?? [];
    $rPill = $r['pill'] ?? null;
    if (! $rPill && ! empty($r['tone'])) $rPill = $pill($r['tone']);
    if (is_string($rPill)) $rPill = $pill($rPill);
    $rEmpty = $rv === null && empty($rChips);
    $rSub = (string) ($r['sub'] ?? '');
    $rStrong = $r['strong'] ?? false;
    $rW = is_numeric($rStrong) ? (int) $rStrong : ($rStrong ? 600 : null);
@endphp
<div class="dv-row">
    <span class="dv-lbl" title="{{ $r['l'] ?? '' }}">{{ $r['l'] ?? '' }}</span>
    <span class="dv-val">
        @if ($rEmpty)
            <span class="ov-empty" title="Sin dato">—</span>
        @elseif ($rPill && $rv !== null)
            <span class="ov-pill" style="color: {{ $rPill['fg'] ?? '#4b5563' }}; background: {{ $rPill['bg'] ?? '#f0f1f3' }};"><i style="background: {{ $rPill['dot'] ?? '#9ca3af' }};"></i>{{ $rv }}</span>
        @elseif (! empty($r['href']) && $rv !== null)
            <a class="lnk" href="{{ $r['href'] }}">{{ $rv }}</a>
        @elseif ($rv !== null)
            <span class="ov-txt{{ ! empty($r['mono']) ? ' is-mono' : '' }}{{ ! empty($r['strike']) ? ' is-strike' : '' }}" title="{{ $rv }}"
                  @if ($rW) style="font-weight: {{ $rW }};" @endif>{{ $rv }}</span>
        @endif
        @foreach ($rChips as $c)
            @php $cp = $pill($c['tone'] ?? 'orange'); $orange = ! isset($c['tone']); @endphp
            <span class="ov-chip{{ $orange ? ' is-orange' : '' }}" title="{{ $c['tip'] ?? ($c['t'] ?? '') }}"
                  @unless ($orange) style="color: {{ $cp['fg'] }}; background: {{ $cp['bg'] }}; border-color: {{ $cp['dot'] }}33;" @endunless>{{ $c['t'] ?? '' }}</span>
        @endforeach
        @if ($rSub !== '')
            <span class="ov-sub">{{ $rSub }}</span>
        @endif
    </span>
</div>
