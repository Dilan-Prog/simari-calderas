{{-- Encabezado de la requisición (modo ver): ícono REQ, folio + estado + «Modo ver», Cliente/Clase/OC/Almacén, 6 datos clave y pestañas. --}}
@php
    $st = $h['status'] ?? null;
    $stLabel = (string) ($st['label'] ?? '');
    $stP = $pill($st['tone'] ?? 'neu');
    $cust = $h['customer'] ?? null;
    $quote = $h['quote'] ?? null;
    $po = $h['po'] ?? null;
    $wh = $h['warehouse'] ?? null;
    $whTxt = $wh ? trim(($wh['code'] ?? '') . (($wh['code'] ?? '') !== '' && ($wh['name'] ?? '') !== '' ? ' · ' : '') . ($wh['name'] ?? '')) : '';
    $toneCls = ['ok' => ' is-good', 'good' => ' is-good', 'warn' => ' is-warn', 'bad' => ' is-bad', 'info' => ' is-info', 'link' => ' is-link'];
    $barC = function ($p) { return (float) $p >= 100 ? '#16a34a' : '#f59e0b'; };
@endphp
<section class="ov-head" aria-label="Encabezado de la requisición">
    <div class="ov-head__grid">
        <div class="ov-id">
            <button type="button" class="ov-badge" data-ov-goto="resumen"
                    aria-label="Cliente: {{ $cust['name'] ?? 'sin cliente' }}. Abrir Resumen" title="{{ $cust['name'] ?? 'Resumen' }}">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fi['cart'] }}"></path></svg>
                <span>REQ</span>
            </button>
            <div class="ov-id__txt">
                <div class="ov-id__line">
                    <h1 class="ov-h1" title="Requisición {{ $number }}">{{ $number !== '' ? $number : '—' }}</h1>
                    @if ($stLabel !== '')
                        <span class="ov-stpill" title="Estado de la requisición · Revisión → Aprobada → En orden de compra → entregas" style="color: {{ $stP['fg'] }}; background: {{ $stP['bg'] }};"><i style="background: {{ $stP['dot'] }};"></i>{{ $stLabel }}</span>
                    @endif
                    <span class="ov-modechip" title="Modo ver: solo lectura"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fi['eye'] }}"></path></svg>Modo ver</span>
                </div>
                <div class="ov-idgrid">
                    <span class="ov-idgrid__l">Cliente</span>
                    @if (! empty($cust['name']))
                        @if (! empty($cust['href']))
                            <a class="ov-idgrid__v is-strong lnk-plain" href="{{ $cust['href'] }}" title="{{ $cust['name'] }}">{{ $cust['name'] }}</a>
                        @else
                            <b class="ov-idgrid__v is-strong" title="{{ $cust['name'] }}">{{ $cust['name'] }}</b>
                        @endif
                    @else
                        <span class="ov-empty" title="Sin dato">—</span>
                    @endif
                    <span class="ov-idgrid__l">Clase</span>
                    <span class="ov-idgrid__v"><b class="ov-cls">REQ</b> · Requisición estándar · OC
                        @if (! empty($po['number']))
                            @if (! empty($po['href']))<a class="lnk" href="{{ $po['href'] }}" target="_blank" rel="noopener" title="Abrir la orden de compra del cliente">{{ $po['number'] }}</a>@else<span class="ov-mono">{{ $po['number'] }}</span>@endif
                        @else<span class="ov-empty" title="Sin OC del cliente">—</span>@endif
                    </span>
                    <span class="ov-idgrid__l">Origen</span>
                    <span class="ov-idgrid__v">
                        @if (! empty($quote['number']))
                            @if (! empty($quote['href']))<a class="lnk" href="{{ $quote['href'] }}" title="Abrir la cotización {{ $quote['number'] }}">{{ $quote['number'] }}</a>@else<span class="ov-mono">{{ $quote['number'] }}</span>@endif
                        @else<span class="ov-empty" title="Sin cotización de origen">—</span>@endif
                        · Almacén @if ($whTxt !== '')<span title="{{ $whTxt }}">{{ $whTxt }}</span>@else<span class="ov-empty" title="Sin almacén">—</span>@endif
                    </span>
                </div>
            </div>
        </div>
        <div class="ov-tiles" aria-label="Datos clave">
            @foreach (($page['tiles'] ?? []) as $k)
                @php
                    $kv = ($k['v'] ?? null) === null || ($k['v'] ?? '') === '' ? null : (string) $k['v'];
                    $kHref = $k['href'] ?? null;
                    $kTone = (string) ($k['tone'] ?? '');
                    $kBar = $k['bar'] ?? null;
                @endphp
                @if ($kHref)
                    <a class="dv-tile" href="{{ $kHref }}" title="{{ $k['tip'] ?? ($k['l'] ?? '') }}">
                @else
                    <button type="button" class="dv-tile" data-ov-goto="{{ $k['tab'] ?? 'resumen' }}" title="{{ $k['tip'] ?? ($k['l'] ?? '') }}">
                @endif
                    <span class="ov-tile__l">{{ $k['l'] ?? '' }}</span>
                    @if (! empty($k['pill']) && $kv !== null)
                        @php $kp = is_array($k['pill']) ? $k['pill'] + $pill('neu') : $pill($k['pill']); @endphp
                        <span class="ov-tile__pill" style="color: {{ $kp['fg'] }}; background: {{ $kp['bg'] }};"><i style="background: {{ $kp['dot'] }};"></i>{{ $kv }}</span>
                    @elseif ($kv === null || $kv === '—')
                        <span class="ov-tile__v is-empty" title="Sin dato">—</span>
                    @else
                        <span class="ov-tile__v{{ $toneCls[$kTone] ?? '' }}">{{ $kv }}</span>
                    @endif
                    @if ($kBar !== null && $kBar !== '' && is_numeric($kBar))
                        <span class="ov-bar" aria-hidden="true"><span style="width: {{ max(2, min(100, (float) $kBar)) }}%; background: {{ $barC($kBar) }};"></span></span>
                    @endif
                    <span class="ov-tile__s">{{ $k['s'] ?? '' }}</span>
                @if ($kHref)
                    </a>
                @else
                    </button>
                @endif
            @endforeach
        </div>
    </div>
    @if (! empty($flow))
        @include('admin.orders-v2.ver._flow', ['flow' => $flow])
    @endif
    <div class="ov-tabsrow">
        <div class="ov-tabs" role="tablist" aria-label="Secciones de la requisición">
            @foreach ($tabs as $t)
                @php
                    $on = $t['key'] === $activeTab;
                    $ic = $fi[$t['icon'] ?? ''] ?? ($fi[$tabIcon[$t['key']] ?? 'info'] ?? $fi['info']);
                    $cnt = $t['count'] ?? null;
                @endphp
                <button type="button" class="ftab" role="tab" id="ov-tab-{{ $t['key'] }}" aria-controls="ov-panel-{{ $t['key'] }}"
                        aria-selected="{{ $on ? 'true' : 'false' }}" tabindex="{{ $on ? '0' : '-1' }}" data-ov-tab="{{ $t['key'] }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $ic }}"></path></svg>
                    {{ $t['label'] ?? $t['key'] }}
                    @if ($cnt !== null && $cnt !== '' && (string) $cnt !== '0')
                        <span class="ov-tabcount">{{ $cnt }}</span>
                    @endif
                </button>
            @endforeach
        </div>
        <span class="ov-mod">Modificado {{ $h['updated'] ?? '—' }}@if (! empty($h['updatedBy'])) · {{ $h['updatedBy'] }}@endif</span>
    </div>
</section>
