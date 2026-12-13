{{-- Tabla etiqueta / valor del diseño (dv-tbl / tvR de TareaVer.dc.html). $rows = [['l','v','pill'?,'href'?,'tab'?,'sub'?,'mono'?,'fg'?,'fw'?]],
     $cols = 1|2, $lw = ancho de la etiqueta. --}}
@php $cols = $cols ?? 2; $lw = $lw ?? 130; @endphp
<div class="tv2f-tbl" style="grid-template-columns: repeat({{ $cols }}, minmax(0, 1fr));">
    @foreach ($rows as $r)
        @php
            $v = (string) ($r['v'] ?? '');
            $empty = $v === '' && empty($r['pill']);
        @endphp
        <div class="tv2f-tbl__row" style="grid-template-columns: {{ $lw }}px minmax(0, 1fr);">
            <span class="tv2f-tbl__l" title="{{ $r['l'] }}">{{ $r['l'] }}</span>
            <span class="tv2f-tbl__v">
                @if ($empty)
                    <span class="tv2f-tbl__empty" title="Sin dato">—</span>
                @elseif (! empty($r['pill']))
                    <span class="tv2f-pill" style="color: {{ $r['pill'][0] }}; background: {{ $r['pill'][1] }};"><span style="background: {{ $r['pill'][2] }};"></span>{{ $v }}</span>
                @elseif (! empty($r['href']))
                    <a class="tv2f-lnk" href="{{ $r['href'] }}">{{ $v }}</a>
                @elseif (! empty($r['tab']))
                    <a class="tv2f-lnk" href="?tab={{ $r['tab'] }}" data-tv2f-tab="{{ $r['tab'] }}">{{ $v }}</a>
                @else
                    <span title="{{ $v }}" class="{{ ! empty($r['mono']) ? 'tv2f-mono' : '' }}" style="font-weight: {{ $r['fw'] ?? '500' }}; color: {{ $r['fg'] ?? '#17191c' }};">{{ $v }}</span>
                @endif
                @if (! empty($r['sub']))<span class="tv2f-tbl__sub">{{ $r['sub'] }}</span>@endif
            </span>
        </div>
    @endforeach
</div>
