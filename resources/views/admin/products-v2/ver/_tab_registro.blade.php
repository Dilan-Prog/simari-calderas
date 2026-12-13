{{-- 7 · REGISTRO: Datos del registro (4) · Cambios recientes (8, ALV) --}}
@php $log = $page['log'] ?? []; $chg = $log['changes'] ?? []; @endphp
<div class="pv-grid">
    <section class="pv-box pv-s4" aria-label="Datos del registro">
        <div class="pv-box__hd">
            <span class="pv-box__t">Datos del registro</span>
            <span class="pv-box__r"></span>
        </div>
        <div class="pv-box__bd">
            @include('admin.products-v2.ver._rows', ['rows' => $log['rows'] ?? [], 'lw' => '150px', 'cols' => 1])
        </div>
    </section>
    <section class="pv-box pv-s8" aria-label="Cambios recientes">
        <div class="pv-box__hd">
            <span class="pv-box__t">Cambios recientes</span>
            <span class="pv-box__r"><span class="pv-count">{{ count($chg) }}</span>@if (!empty($log['historyHref']))<a class="lnk" href="{{ $log['historyHref'] }}" style="font-size: 12px;">Ver historial completo</a>@endif</span>
        </div>
        <div class="pv-box__bd">
            <div class="pv-alv" role="table" aria-label="Cambios recientes">
                <div class="pv-alv__hd pv-cols-chg" role="row"><span class="pv-c" role="columnheader">Fecha</span><span class="pv-c" role="columnheader">Usuario</span><span class="pv-c" role="columnheader">Campo</span><span class="pv-c" role="columnheader">Antes</span><span class="pv-c" role="columnheader">Después</span></div>
                @forelse ($chg as $w)
                    <div class="pv-alv__row dv-row pv-cols-chg" role="row">
                        <span class="pv-c mute" role="cell" title="{{ $w['date'] ?? '' }}">{{ $w['date'] ?? '' }}</span>
                        <span class="pv-c" role="cell" title="{{ $w['user'] ?? '' }}">{{ $w['user'] ?? '' }}</span>
                        <span class="pv-c b6" role="cell" title="{{ $w['field'] ?? '' }}">{{ $w['field'] ?? '' }}</span>
                        <span class="pv-c strike" role="cell" title="{{ $w['before'] ?? '' }}">{{ ($w['before'] ?? '') !== '' ? $w['before'] : '—' }}</span>
                        <span class="pv-c b6" role="cell" title="{{ $w['after'] ?? '' }}">{{ ($w['after'] ?? '') !== '' ? $w['after'] : '—' }}</span>
                    </div>
                @empty
                    <div class="pv-alv__empty">Sin cambios registrados.</div>
                @endforelse
            </div>
        </div>
    </section>
</div>
