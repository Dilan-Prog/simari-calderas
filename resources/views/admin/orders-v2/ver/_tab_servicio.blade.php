{{-- 5 · SERVICIO TÉCNICO: Datos del servicio (6) · Partidas de servicio (6) --}}
@php
    $sv = $page['service'] ?? null;
    $svItems = $sv['items'] ?? collect($itemRows)->filter(fn ($i) => ! empty($i['is_service']))->map(fn ($i) => [
        'pos' => $i['pos'] ?? null, 'sku' => $i['sku'] ?? null, 'name' => $i['name'] ?? null, 'qty' => $i['qty_ordered'] ?? null, 'tech' => null,
    ])->values()->all();
    $svSt = $sv['status'] ?? null;
    $svP = $pill($svSt['tone'] ?? 'neu');
@endphp
<div class="ov-grid">
    <section class="ov-box ov-s6" aria-label="Datos del servicio">
        <div class="ov-box__hd">
            <span class="ov-box__t">Datos del servicio</span>
            <span class="ov-box__r">
                @if (! empty($svSt['label']))
                    <span class="ov-pill" style="color: {{ $svP['fg'] }}; background: {{ $svP['bg'] }};"><i style="background: {{ $svP['dot'] }};"></i>{{ $svSt['label'] }}</span>
                @endif
                @if (! empty($sv['href']))<a class="lnk" href="{{ $sv['href'] }}">Abrir servicio{{ ! empty($sv['number']) ? ' ' . $sv['number'] : '' }}</a>@endif
                @if (! empty($sv['generateUrl']))
                    <button type="button" class="lnk" data-ov-service title="Crea la orden de servicio técnico de la requisición con sus técnicos"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9a5 5 0 0 1 10 0M5 9h14M12 4v2.5M8.5 9.5a3.5 3.5 0 0 0 7 0M4 21v-1a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v1"/></svg> Generar servicio</button>
                @endif
            </span>
        </div>
        <div class="ov-box__bd">
            @include('admin.orders-v2.ver._rows', ['rows' => $sv['rows'] ?? [], 'lw' => '160px', 'none' => 'Esta requisición no tiene servicio técnico.' . (! empty($urls['service']) && $canEdit ? ' Usa «Generar servicio» para crear la orden de servicio.' : '')])
        </div>
    </section>
    <section class="ov-box ov-s6" aria-label="Partidas de servicio">
        <div class="ov-box__hd">
            <span class="ov-box__t">Partidas de servicio</span>
            <span class="ov-box__r"><span class="ov-count">{{ count($svItems) }}</span></span>
        </div>
        <div class="ov-box__bd">
            <div class="ov-alv" role="table" aria-label="Partidas de servicio">
                <div class="ov-alv__hd ov-cols-svc" role="row">
                    <span class="ov-c r" role="columnheader">Pos</span><span class="ov-c" role="columnheader">Material</span><span class="ov-c" role="columnheader">Descripción</span>
                    <span class="ov-c r" role="columnheader" title="Cantidad">Cant.</span><span class="ov-c" role="columnheader">Técnico</span>
                </div>
                @forelse ($svItems as $w)
                    <div class="ov-alv__row dv-row ov-cols-svc" role="row">
                        <span class="ov-c r b7" role="cell">{{ $txt($w['pos'] ?? null) }}</span>
                        <span class="ov-c code" role="cell" title="{{ $w['sku'] ?? '' }}">{{ $txt($w['sku'] ?? null) }}</span>
                        <span class="ov-c" role="cell" title="{{ $w['name'] ?? '' }}">{{ $txt($w['name'] ?? null) }}</span>
                        <span class="ov-c r b7" role="cell">{{ $qty($w['qty'] ?? null) }}</span>
                        <span class="ov-c mute" role="cell" title="{{ $w['tech'] ?? '' }}">{{ $txt($w['tech'] ?? null) }}</span>
                    </div>
                @empty
                    <div class="ov-alv__empty">Sin partidas de servicio.</div>
                @endforelse
            </div>
        </div>
    </section>
</div>
