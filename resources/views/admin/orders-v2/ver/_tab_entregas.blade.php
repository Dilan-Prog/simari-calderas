{{-- 3 · ENTREGAS: Entregas registradas (8, ALV) · Pendiente por entregar (4) --}}
@php
    $dRows = $dl['rows'] ?? [];
    $legacyN = (int) ($dl['legacy'] ?? collect($itemRows)->sum(fn ($i) => (int) ($i['legacy_delivered'] ?? 0)));
    $matRows = collect($itemRows)->filter(fn ($i) => empty($i['is_service']))->values();
    $pendTot = $dl['pendingTotal'] ?? $matRows->sum(fn ($i) => (float) ($i['qty_pending'] ?? 0));
@endphp
<div class="ov-grid">
    <section class="ov-box ov-s8" aria-label="Entregas registradas">
        <div class="ov-box__hd">
            <span class="ov-box__t">Entregas registradas</span>
            <span class="ov-box__r">
                <span class="ov-count">{{ count($dRows) }}</span>
                @if ($canEdit)
                    <button type="button" class="lnk" data-ov-delivery @disabled(! $canRegister)
                            title="{{ $canRegister ? 'Registrar entrega de las posiciones con pendiente' : 'No hay material pendiente' }}">Registrar entrega…</button>
                @endif
            </span>
        </div>
        <div class="ov-box__bd">
            <div class="ov-alv" role="table" aria-label="Entregas registradas">
                <div class="ov-alv__hd ov-cols-dl" role="row">
                    <span class="ov-c" role="columnheader">Fecha</span><span class="ov-c" role="columnheader">Remisión</span><span class="ov-c r" role="columnheader">Pos</span>
                    <span class="ov-c" role="columnheader">Material</span><span class="ov-c r" role="columnheader">Cantidad</span><span class="ov-c" role="columnheader">Usuario</span>
                </div>
                @foreach ($dRows as $w)
                    <div class="ov-alv__row dv-row ov-cols-dl" role="row">
                        <span class="ov-c mute" role="cell">{{ $txt($w['date'] ?? null) }}</span>
                        <span class="ov-c mono b6" role="cell" title="{{ $w['remision'] ?? '' }}">{{ $txt($w['remision'] ?? null) }}</span>
                        <span class="ov-c r b7" role="cell">{{ $txt($w['pos'] ?? null) }}</span>
                        <span class="ov-c" role="cell" title="{{ $w['name'] ?? '' }}">{{ $txt($w['name'] ?? null) }}@if (! empty($w['warehouse_code'])) <span class="ov-sub">· {{ $w['warehouse_code'] }}</span>@endif</span>
                        <span class="ov-c r b7 good" role="cell">{{ $qty($w['qty'] ?? null) }} {{ $w['unit'] ?? '' }}</span>
                        <span class="ov-c mute" role="cell" title="{{ $w['user'] ?? '' }}">{{ $txt($w['user'] ?? null) }}</span>
                    </div>
                @endforeach
                @if ($legacyN > 0)
                    <div class="ov-alv__row ov-cols-dl is-legacy" role="row">
                        <span class="ov-c none" role="cell">—</span><span class="ov-c none" role="cell">—</span><span class="ov-c" role="cell"></span>
                        <span class="ov-c mute" role="cell">Entregas anteriores al registro: {{ $legacyN }}</span>
                        <span class="ov-c r b7" role="cell">{{ $legacyN }}</span><span class="ov-c none" role="cell">sin fecha</span>
                    </div>
                @endif
                @if (! $dRows && $legacyN <= 0)
                    <div class="ov-alv__empty">Sin entregas registradas.</div>
                @endif
            </div>
            <div class="ov-foot">Cada entrega se registra por posición y recalcula el estado del pedido (Parcialmente entregado o Entregado).</div>
        </div>
    </section>
    <section class="ov-box ov-s4" aria-label="Pendiente por entregar">
        <div class="ov-box__hd">
            <span class="ov-box__t">Pendiente por entregar</span>
            <span class="ov-box__r"><span class="ov-count">{{ $qty($pendTot) }} pzas</span></span>
        </div>
        <div class="ov-box__bd">
            <div class="ov-alv" role="table" aria-label="Pendiente por posición">
                <div class="ov-alv__hd ov-cols-pend" role="row">
                    <span class="ov-c r" role="columnheader">Pos</span><span class="ov-c" role="columnheader">Material</span>
                    <span class="ov-c r" role="columnheader" title="Pendiente">Pend.</span><span class="ov-c" role="columnheader">Avance</span>
                </div>
                @forelse ($matRows as $w)
                    @php $pen = (float) ($w['qty_pending'] ?? 0); $pct = $w['progress_pct'] ?? null; @endphp
                    <div class="ov-alv__row dv-row ov-cols-pend" role="row">
                        <span class="ov-c r b7" role="cell">{{ $txt($w['pos'] ?? null) }}</span>
                        <span class="ov-c" role="cell" title="{{ $w['name'] ?? '' }}">{{ $txt($w['name'] ?? null) }}</span>
                        <span class="ov-c r b7 {{ $pen > 0 ? 'warn' : 'none' }}" role="cell">{{ $qty($w['qty_pending'] ?? null) }}</span>
                        <span class="ov-c ov-av" role="cell" title="{{ $qty($w['qty_delivered'] ?? 0) }} de {{ $qty($w['qty_ordered'] ?? 0) }} entregadas">
                            @if ($pct !== null && is_numeric($pct))
                                <span class="ov-bar"><span style="width: {{ max(0, min(100, (float) $pct)) }}%; background: {{ (float) $pct >= 100 ? '#16a34a' : '#f59e0b' }};"></span></span>
                                <span class="ov-av__n">{{ round((float) $pct) }} %</span>
                            @else<span class="none">—</span>@endif
                        </span>
                    </div>
                @empty
                    <div class="ov-alv__empty">Sin partidas de material.</div>
                @endforelse
            </div>
        </div>
    </section>
</div>
