{{-- 4 · DOCUMENTOS: flujo del documento (ALV): cotización, OC del cliente, requisición, órdenes de compra, entregas, factura, servicio --}}
@php $docs = $page['documents'] ?? []; @endphp
<div class="ov-grid">
    <section class="ov-box ov-s12" aria-label="Flujo del documento">
        <div class="ov-box__hd">
            <span class="ov-box__t">Flujo del documento</span>
            <span class="ov-box__r"><span class="ov-count">{{ count($docs) }}</span></span>
        </div>
        <div class="ov-box__bd">
            <div class="ov-alv" role="table" aria-label="Documentos relacionados">
                <div class="ov-alv__hd ov-cols-doc" role="row">
                    <span class="ov-c" role="columnheader">Documento</span><span class="ov-c" role="columnheader">Folio</span><span class="ov-c" role="columnheader">Fecha</span>
                    <span class="ov-c r" role="columnheader">Importe</span><span class="ov-c" role="columnheader">Detalle</span><span class="ov-c" role="columnheader">Estado</span>
                </div>
                @forelse ($docs as $w)
                    @php $ds = $w['status'] ?? null; $dp = $pill($ds['tone'] ?? 'neu'); @endphp
                    <div class="ov-alv__row dv-row ov-cols-doc" role="row">
                        <span class="ov-c b7" role="cell" title="{{ $w['type'] ?? '' }}">{{ $txt($w['type'] ?? null) }}</span>
                        <span class="ov-c" role="cell">
                            @if (! empty($w['href']) && ($w['number'] ?? '') !== '')
                                <a class="lnk dv-doc" href="{{ $w['href'] }}" title="Abrir {{ $w['number'] }}">{{ $w['number'] }}</a>
                            @else
                                <span class="{{ ($w['number'] ?? '') === '' ? 'none' : '' }}">{{ $txt($w['number'] ?? null) }}</span>
                            @endif
                        </span>
                        <span class="ov-c" role="cell">{{ $txt($w['date'] ?? null) }}</span>
                        <span class="ov-c r" role="cell">{{ $money($w['amount'] ?? null) }}</span>
                        <span class="ov-c mute" role="cell" title="{{ $w['detail'] ?? '' }}">{{ $txt($w['detail'] ?? null) }}</span>
                        <span class="ov-c" role="cell">
                            @if (! empty($ds['label']))
                                <span class="ov-pill" style="color: {{ $dp['fg'] }}; background: {{ $dp['bg'] }};"><i style="background: {{ $dp['dot'] }};"></i>{{ $ds['label'] }}</span>
                            @else<span class="none">—</span>@endif
                        </span>
                    </div>
                @empty
                    <div class="ov-alv__empty">Sin documentos relacionados.</div>
                @endforelse
            </div>
        </div>
    </section>
</div>
