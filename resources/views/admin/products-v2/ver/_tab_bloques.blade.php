{{-- 6 · BLOQUES: una caja de 6 columnas por zona, cada una con su tabla ALV --}}
@php $zones = $page['blocks']['zones'] ?? []; @endphp
<div class="pv-grid">
    @forelse ($zones as $z)
        <section class="pv-box pv-s6" aria-label="{{ $z['t'] ?? '' }}">
            <div class="pv-box__hd">
                <span class="pv-box__t">{{ $z['t'] ?? '' }}</span>
                <span class="pv-count">{{ $z['cnt'] ?? '' }}</span>
            </div>
            <div class="pv-zone__bd">
                @if (($z['d'] ?? '') !== '')<span class="pv-zone__d">{{ $z['d'] }}</span>@endif
                <div class="pv-alv" role="table" aria-label="{{ $z['t'] ?? '' }}">
                    <div class="pv-alv__hd pv-cols-blk" role="row"><span class="pv-c r" role="columnheader">Pos.</span><span class="pv-c" role="columnheader">Bloque</span><span class="pv-c" role="columnheader">Origen</span><span class="pv-c" role="columnheader">Estado</span></div>
                    @forelse (($z['items'] ?? []) as $i => $b)
                        @php $vis = !empty($b['visible']); @endphp
                        <div class="pv-alv__row dv-row pv-cols-blk" role="row" style="font-variant-numeric: normal;">
                            <span class="pv-c pv-blk__n" role="cell">{{ $b['n'] ?? ($i + 1) }}</span>
                            <span class="pv-c pv-blk__t{{ $vis ? '' : ' is-off' }}" role="cell" title="{{ $b['t'] ?? '' }}">{{ $b['t'] ?? '' }}</span>
                            <span role="cell"><span class="pv-kind{{ ($b['kindTone'] ?? '') === 'tpl' ? ' tpl' : '' }}">{{ $b['kind'] ?? '' }}</span></span>
                            <span role="cell"><span class="pv-st{{ $vis ? ' ok' : '' }}" style="height: auto; line-height: 18px;"><i></i>{{ $vis ? 'Visible' : 'Oculto' }}</span></span>
                        </div>
                    @empty
                        <div class="pv-alv__empty">Sin bloques en esta zona.</div>
                    @endforelse
                </div>
            </div>
        </section>
    @empty
        <section class="pv-box pv-s12" aria-label="Bloques">
            <div class="pv-box__hd"><span class="pv-box__t">Bloques</span><span class="pv-box__r"></span></div>
            <div class="pv-box__bd"><span class="pv-none">El producto no tiene bloques.</span></div>
        </section>
    @endforelse
</div>
