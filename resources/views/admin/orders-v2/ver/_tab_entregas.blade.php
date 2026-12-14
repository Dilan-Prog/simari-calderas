{{-- 3 · ENTREGAS: parcialidades ENT-…-1, 2, … (8, ALV) · Pendiente por posición (4). Cada entrega puede llevar varias
     posiciones (sales_order_deliveries.delivery_number); las de antes, sin folio, salen una por fila. --}}
@php
    $dRows = $dl['rows'] ?? [];
    $legacyN = (int) ($dl['legacy'] ?? collect($itemRows)->sum(fn ($i) => (int) ($i['legacy_delivered'] ?? 0)));
    $matRows = collect($itemRows)->filter(fn ($i) => empty($i['is_service']))->values();
    $pendTot = $dl['pendingTotal'] ?? $matRows->sum(fn ($i) => (float) ($i['qty_pending'] ?? 0));
    $entGroups = collect($dRows)->groupBy(fn ($w) => ! empty($w['number']) ? $w['number'] : 'id:' . ($w['id'] ?? ''))->map(function ($g, $k) {
        $f = $g->first();
        return [
            'number' => ! empty($f['number']) ? $f['number'] : null,
            'date' => $f['date'] ?? null,
            'lines' => $g->map(fn ($w) => 'pos. ' . ($w['pos'] ?? '') . ': ' . ($w['qty'] ?? 0))->implode(', '),
            'pz' => (int) $g->sum('qty'),
            'wh' => $g->pluck('warehouse_code')->filter()->unique()->implode(', '),
            'rem' => $f['remision'] ?? null,
            'user' => $f['user'] ?? null,
            'names' => $g->pluck('name')->filter()->implode(' · '),
        ];
    })->values();
    $dlWhy = $dl['why'] ?? null;
@endphp
<div class="ov-grid">
    <section class="ov-box ov-s8" aria-label="Entregas (parcialidades)">
        <div class="ov-box__hd">
            <span class="ov-box__t">Entregas (parcialidades)</span>
            <span class="ov-box__r">
                <span class="ov-count">{{ $entGroups->count() }}</span>
                @if ($canEdit)
                    <button type="button" class="lnk" data-ov-delivery @disabled(! $canRegister)
                            title="{{ $canRegister ? 'Crear entrega (parcial): elige cuánto entregar de cada posición con pendiente · se crea ' . ($dl['next'] ?? '') : ($dlWhy ?? 'No hay material pendiente') }}">Crear entrega (parcial)…</button>
                @endif
            </span>
        </div>
        <div class="ov-box__bd">
            <div class="ov-alv" role="table" aria-label="Entregas (parcialidades)">
                <div class="ov-alv__hd ov-cols-ent" role="row">
                    <span class="ov-c" role="columnheader">Entrega</span><span class="ov-c" role="columnheader">Posiciones / cantidades</span>
                    <span class="ov-c r" role="columnheader">Piezas</span><span class="ov-c" role="columnheader">Almacén</span>
                    <span class="ov-c" role="columnheader">Remisión</span><span class="ov-c" role="columnheader">Estado</span>
                </div>
                @foreach ($entGroups as $w)
                    <div class="ov-alv__row dv-row ov-cols-ent" role="row">
                        <span class="ov-c" role="cell" title="{{ $w['user'] ? 'Registró ' . $w['user'] : '' }}"><b class="ov-mono">{{ $w['number'] ?? 'Entrega' }}</b><span class="ov-sub">{{ $txt($w['date']) }}</span></span>
                        <span class="ov-c" role="cell" title="{{ $w['names'] }}">{{ $w['lines'] }}</span>
                        <span class="ov-c r b7 good" role="cell">{{ $qty($w['pz']) }}</span>
                        <span class="ov-c mono" role="cell">{{ $txt($w['wh'] ?: null) }}</span>
                        <span class="ov-c mono b6" role="cell" title="{{ $w['rem'] ?? '' }}">{{ $txt($w['rem']) }}</span>
                        <span class="ov-c" role="cell"><span class="ov-pill" style="color: #15803d; background: #e6f4ea;"><i style="background: #16a34a;"></i>Entregada</span></span>
                    </div>
                @endforeach
                @if ($legacyN > 0)
                    <div class="ov-alv__row ov-cols-ent is-legacy" role="row">
                        <span class="ov-c none" role="cell">—</span>
                        <span class="ov-c mute" role="cell">Entregas anteriores al registro: {{ $legacyN }}</span>
                        <span class="ov-c r b7" role="cell">{{ $legacyN }}</span><span class="ov-c none" role="cell">—</span>
                        <span class="ov-c none" role="cell">—</span><span class="ov-c none" role="cell">sin fecha</span>
                    </div>
                @endif
                @if ($entGroups->isEmpty() && $legacyN <= 0)
                    <div class="ov-alv__empty">Sin entregas. Usa «Crear entrega (parcial)» para entregar parte o todo lo pendiente.</div>
                @endif
            </div>
            <div class="ov-foot">Cada entrega lleva su folio (ENT), fecha, almacén de salida y remisión; descuenta el inventario y recalcula el estado (Entregada parcialmente o Entregada).@if ($dlWhy && ! $canRegister) {{ $dlWhy }}.@endif</div>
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
