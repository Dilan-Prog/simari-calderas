{{-- 6 · REGISTRO: Datos del registro (4) · Cambios de estado y entregas (8, ALV) --}}
@php $log = $page['log'] ?? []; $chg = $log['changes'] ?? []; @endphp
<div class="ov-grid">
    <section class="ov-box ov-s4" aria-label="Datos del registro">
        <div class="ov-box__hd">
            <span class="ov-box__t">Datos del registro</span>
            <span class="ov-box__r"></span>
        </div>
        <div class="ov-box__bd">
            @include('admin.orders-v2.ver._rows', ['rows' => $log['rows'] ?? [], 'lw' => '150px', 'none' => 'Sin datos del registro.'])
        </div>
    </section>
    <section class="ov-box ov-s8" aria-label="Cambios de estado y entregas">
        <div class="ov-box__hd">
            <span class="ov-box__t">Cambios de estado y entregas</span>
            <span class="ov-box__r"><span class="ov-count">{{ count($chg) }}</span>@if (! empty($urls['history']))<a class="lnk" href="{{ $urls['history'] }}">Ver historial completo</a>@endif</span>
        </div>
        <div class="ov-box__bd">
            <div class="ov-alv" role="table" aria-label="Cambios de estado">
                <div class="ov-alv__hd ov-cols-log" role="row">
                    <span class="ov-c" role="columnheader">Fecha</span><span class="ov-c" role="columnheader">Usuario</span><span class="ov-c" role="columnheader">Evento</span>
                    <span class="ov-c" role="columnheader">De</span><span class="ov-c" role="columnheader">A</span><span class="ov-c" role="columnheader">Detalle</span>
                </div>
                @forelse ($chg as $w)
                    @php $lp = $pill($w['tone'] ?? 'ok'); @endphp
                    <div class="ov-alv__row dv-row ov-cols-log" role="row">
                        <span class="ov-c mute" role="cell" title="{{ $w['date'] ?? '' }}">{{ $txt($w['date'] ?? null) }}</span>
                        <span class="ov-c" role="cell" title="{{ $w['user'] ?? '' }}">{{ $txt($w['user'] ?? null) }}</span>
                        <span class="ov-c b7" role="cell" title="{{ $w['event'] ?? '' }}">{{ $txt($w['event'] ?? null) }}</span>
                        <span class="ov-c mute" role="cell" title="{{ $w['before'] ?? '' }}">{{ $txt($w['before'] ?? null) }}</span>
                        <span class="ov-c" role="cell">
                            @if (($w['after'] ?? '') !== '')
                                <span class="ov-pill" style="color: {{ $lp['fg'] }}; background: {{ $lp['bg'] }};"><i style="background: {{ $lp['dot'] }};"></i>{{ $w['after'] }}</span>
                            @else<span class="none">—</span>@endif
                        </span>
                        <span class="ov-c mute" role="cell" title="{{ $w['detail'] ?? '' }}">{{ $txt($w['detail'] ?? null) }}</span>
                    </div>
                @empty
                    <div class="ov-alv__empty">Sin cambios registrados.</div>
                @endforelse
            </div>
        </div>
    </section>
</div>
