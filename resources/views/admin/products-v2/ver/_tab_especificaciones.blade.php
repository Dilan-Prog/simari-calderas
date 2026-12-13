{{-- 5 · ESPECIFICACIONES Y DOCUMENTACIÓN: Especificaciones técnicas por grupo (12) · Documentos (12, ALV) --}}
@php
    $sp = $page['specs'] ?? [];
    $groups = $sp['groups'] ?? [];
    $docs = $sp['docs'] ?? [];
    $docOn = collect($docs)->filter(fn ($d) => !empty($d['has']))->count();
@endphp
<div class="pv-grid">
    <section class="pv-box pv-s12" aria-label="Especificaciones técnicas">
        <div class="pv-box__hd">
            <span class="pv-box__t">Especificaciones técnicas</span>
            <span class="pv-box__r">@if (($sp['sub'] ?? '') !== '')<span class="pv-count">{{ $sp['sub'] }}</span>@endif</span>
        </div>
        <div class="pv-box__bd">
            @if ($groups)
                <div class="pv-specs">
                    @foreach ($groups as $g)
                        <div style="min-width: 0;">
                            <div class="pv-spec__hd"><span>{{ $g['t'] ?? '' }}</span><span>{{ $g['n'] ?? '' }}</span></div>
                            @foreach (($g['rows'] ?? []) as $r)
                                @php $has = ($r['v'] ?? '') !== '' && ($r['v'] ?? null) !== null; @endphp
                                <div class="pv-spec__row dv-row">
                                    <span class="pv-spec__l" title="{{ $r['l'] ?? '' }}">{{ $r['l'] ?? '' }}</span>
                                    @if ($has)
                                        <span class="pv-spec__v" title="{{ $r['v'] }}">{{ $r['v'] }}</span>
                                    @else
                                        <span class="pv-empty" title="Sin dato" style="color: #9ca3af;">—</span>
                                    @endif
                                    <span class="pv-spec__u">{{ $has ? ($r['u'] ?? '') : '' }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @else
                <span class="pv-none">Sin especificaciones capturadas.</span>
            @endif
        </div>
    </section>
    <section class="pv-box pv-s12" aria-label="Documentos">
        <div class="pv-box__hd">
            <span class="pv-box__t">Documentos</span>
            <span class="pv-box__r"><span class="pv-count">{{ $docOn }} de {{ count($docs) }}</span><span>PDF de hasta 10 MB</span></span>
        </div>
        <div class="pv-box__bd">
            <div class="pv-alv" role="table" aria-label="Documentos">
                <div class="pv-alv__hd pv-cols-doc" role="row"><span></span><span class="pv-c" role="columnheader">Tipo</span><span class="pv-c" role="columnheader">Archivo</span><span class="pv-c r" role="columnheader">Tamaño</span><span class="pv-c" role="columnheader">Subido</span><span class="pv-c" role="columnheader">Estado</span></div>
                @forelse ($docs as $d)
                    @php $has = !empty($d['has']); @endphp
                    <div class="pv-alv__row dv-row pv-cols-doc" role="row">
                        <span class="pv-docico{{ $has ? ' has' : '' }}" aria-hidden="true"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $fi['doc'] }}"></path></svg></span>
                        <span class="pv-c" role="cell" title="{{ $d['t'] ?? '' }}">{{ $d['t'] ?? '' }}</span>
                        <span class="pv-c" role="cell">@if ($has && !empty($d['url']))<a class="lnk dv-doc" href="{{ $d['url'] }}" target="_blank" rel="noopener" title="Abrir {{ $d['file'] ?? '' }}">{{ $d['file'] ?? '' }}</a>@elseif ($has){{ $d['file'] ?? '' }}@else<span title="Sin archivo" style="color: #9ca3af;">—</span>@endif</span>
                        <span class="pv-c r{{ $has ? '' : ' none' }}" role="cell">{{ $has && ($d['size'] ?? '') !== '' ? $d['size'] : '—' }}</span>
                        <span class="pv-c{{ $has ? '' : ' none' }}" role="cell">{{ $has && ($d['date'] ?? '') !== '' ? $d['date'] : '—' }}</span>
                        <span role="cell"><span class="pv-st{{ $has ? ' ok' : '' }}"><i></i>{{ $has ? 'Cargado' : 'Sin archivo' }}</span></span>
                    </div>
                @empty
                    <div class="pv-alv__empty">Sin documentos.</div>
                @endforelse
            </div>
        </div>
    </section>
</div>
