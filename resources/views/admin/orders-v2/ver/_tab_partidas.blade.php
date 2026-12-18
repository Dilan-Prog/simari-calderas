{{-- 2 · PARTIDAS: ALV con entregado / pendiente, avance, precio, importe, situación y fila Σ --}}
@php
    $it = $page['items'] ?? [];
    $rows = $it['rows'] ?? [];
    $tot = $it['total'] ?? null;
@endphp
<div class="ov-grid">
    <section class="ov-box ov-s12" aria-label="Partidas de la requisición">
        <div class="ov-box__hd">
            <span class="ov-box__t">Partidas de la requisición</span>
            <span class="ov-box__r"><span class="ov-count">{{ count($rows) }}</span></span>
        </div>
        <div class="ov-box__bd">
            <div class="ov-alv ov-alv--scroll" role="table" aria-label="Partidas de la requisición">
                <div class="ov-alv__hd ov-cols-it" role="row">
                    <span class="ov-c r" role="columnheader">Pos</span><span class="ov-c" role="columnheader">Material</span><span class="ov-c" role="columnheader">Descripción</span>
                    <span class="ov-c r" role="columnheader" title="Cantidad requerida">Requerida</span><span class="ov-c r" role="columnheader">Entregada</span><span class="ov-c r" role="columnheader">Pendiente</span>
                    <span class="ov-c" role="columnheader" title="Unidad de medida">UM</span><span class="ov-c" role="columnheader">Almacén</span><span class="ov-c" role="columnheader">Avance</span>
                    <span class="ov-c" role="columnheader">Fecha de entrega</span><span class="ov-c r" role="columnheader">Precio</span><span class="ov-c r" role="columnheader">Importe</span>
                    <span class="ov-c" role="columnheader" title="Libre utilización · Revisar con almacén · Sin inventario · Entregada">Situación</span>
                </div>
                @forelse ($rows as $w)
                    @php
                        $svc = ! empty($w['is_service']);
                        $dlv = (float) ($w['qty_delivered'] ?? 0);
                        $pen = (float) ($w['qty_pending'] ?? 0);
                        $pct = $w['progress_pct'] ?? null;
                        $sit = $w['situation'] ?? null;
                        $sp = $pill($sit['tone'] ?? 'neu');
                        $legacy = (int) ($w['legacy_delivered'] ?? 0);
                    @endphp
                    <div class="ov-alv__row dv-row ov-cols-it" role="row">
                        <span class="ov-c r b7" role="cell">{{ $txt($w['pos'] ?? null) }}</span>
                        <span class="ov-c code" role="cell" title="{{ $w['sku'] ?? '' }}">{{ $txt($w['sku'] ?? null) }}</span>
                        <span class="ov-c" role="cell" title="{{ $w['name'] ?? '' }}">{{ $txt($w['name'] ?? null) }}</span>
                        <span class="ov-c r b7" role="cell">{{ $qty($w['qty_ordered'] ?? null) }}</span>
                        <span class="ov-c r b7 {{ $svc ? 'none' : ($dlv > 0 ? 'good' : 'none') }}" role="cell"
                              @if ($legacy > 0) title="Incluye {{ $legacy }} de entregas anteriores al registro" @endif>{{ $svc ? '—' : $qty($w['qty_delivered'] ?? null) }}</span>
                        <span class="ov-c r b7 {{ $svc ? 'none' : ($pen > 0 ? 'warn' : 'none') }}" role="cell">{{ $svc ? '—' : $qty($w['qty_pending'] ?? null) }}</span>
                        <span class="ov-c mute" role="cell">{{ $txt($w['unit'] ?? null) }}</span>
                        <span class="ov-c mono" role="cell">{{ $txt($w['warehouse_code'] ?? null) }}</span>
                        <span class="ov-c ov-av" role="cell" title="{{ $svc ? 'Servicio: no se entrega' : $qty($w['qty_delivered'] ?? 0) . ' de ' . $qty($w['qty_ordered'] ?? 0) . ' entregadas' }}">
                            @if ($svc || $pct === null || ! is_numeric($pct))
                                <span class="ov-c none">—</span>
                            @else
                                <span class="ov-bar"><span style="width: {{ max(0, min(100, (float) $pct)) }}%; background: {{ (float) $pct >= 100 ? '#16a34a' : '#f59e0b' }};"></span></span>
                                <span class="ov-av__n">{{ round((float) $pct) }} %</span>
                            @endif
                        </span>
                        <span class="ov-c" role="cell">{{ $txt($w['delivery_date'] ?? null) }}</span>
                        <span class="ov-c r" role="cell">{{ $money($w['unit_price'] ?? null) }}</span>
                        <span class="ov-c r b6" role="cell">{{ $money($w['amount'] ?? null) }}</span>
                        <span class="ov-c" role="cell">
                            @if (! empty($sit['label']))
                                <span class="ov-pill" style="color: {{ $sp['fg'] }}; background: {{ $sp['bg'] }};"><i style="background: {{ $sp['dot'] }};"></i>{{ $sit['label'] }}</span>
                            @else<span class="none">—</span>@endif
                        </span>
                    </div>
                @empty
                    <div class="ov-alv__empty">La requisición no tiene partidas.</div>
                @endforelse
                @if ($rows && $tot)
                    <div class="ov-alv__row ov-cols-it is-total" role="row">
                        <span class="ov-c r" role="cell">Σ</span><span class="ov-c" role="cell"></span>
                        <span class="ov-c" role="cell">{{ $tot['lines'] ?? count($rows) }} posiciones</span>
                        <span class="ov-c r" role="cell">{{ $qty($tot['qty_ordered'] ?? null) }}</span>
                        <span class="ov-c r" role="cell">{{ $qty($tot['qty_delivered'] ?? null) }}</span>
                        <span class="ov-c r" role="cell">{{ $qty($tot['qty_pending'] ?? null) }}</span>
                        <span class="ov-c" role="cell"></span><span class="ov-c" role="cell"></span>
                        <span class="ov-c" role="cell">{{ isset($tot['progress_pct']) && is_numeric($tot['progress_pct']) ? round((float) $tot['progress_pct']) . ' %' : '—' }}</span>
                        <span class="ov-c" role="cell"></span><span class="ov-c" role="cell"></span>
                        <span class="ov-c r" role="cell">{{ $money($tot['amount'] ?? null) }}</span>
                        <span class="ov-c" role="cell"></span>
                    </div>
                @endif
            </div>
            <div class="ov-foot">Cantidades en la unidad de cada partida. Un «—» en Precio indica una partida sin precio registrado.</div>
        </div>
    </section>
</div>
