{{-- Pestaña 5 · Pedido y entrega: qué genera la aceptación, almacén de cabecera (warehouse_id, F4 «warehouses»)
     y disponibilidad por partida (solo lectura, urls.availability; la pinta quotes-doc.js). --}}
@php
    $wh = $q['warehouse'] ?? null;
    $whLabel = $wh ? trim(($wh['code'] ?? '') !== '' ? $wh['code'] . ' · ' . ($wh['name'] ?? '') : ($wh['name'] ?? '')) : null;
@endphp
<section class="qd-panel" data-qd-panel="pedido" id="qd-panel-pedido" role="tabpanel" aria-labelledby="qd-tab-pedido" @if ($activeTab !== 'pedido') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, .8fr) minmax(0, 1.6fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Así quedará la requisición</span></div>
            <div class="qd-card__b">
                @if (! empty($q['sales_orders']) && count($q['sales_orders']))
                    @foreach ($q['sales_orders'] as $so)
                        <div class="qd-fixed"><b class="qd-mono">{{ $so['number'] }}</b> <span class="qd-chip" data-tone="{{ $so['status_tone'] ?? 'neu' }}"><span class="qd-chip__dot"></span>{{ $so['status_label'] ?? $so['status'] }}</span></div>
                    @endforeach
                    <span class="qd-note">Requisición generada al aceptar la cotización. Las entregas se registran en la requisición.</span>
                @else
                    <span class="qd-note" id="qdOrderText">Al aceptar, las partidas con producto generan la requisición.</span>
                @endif
                <div class="qd-fw" id="fld-warehouse_id" data-field="warehouse_id" data-tab="pedido" title="Almacén que surte la requisición (clave · nombre); las posiciones sin almacén propio toman este. Vacío: el primer almacén.">
                    <x-sap.f4-field class="qd-f" id="f4-warehouse_id" name="warehouse_id" label="Almacén" entity="warehouses" :url="$f4('warehouses')"
                        :value="$wh['id'] ?? ($q['warehouse_id'] ?? null)" :display="$whLabel ?? (($q['warehouse_id'] ?? null) ? 'Almacén #' . $q['warehouse_id'] : null)"
                        :disabled="$ro" placeholder="Elegir… (F4)" clear-label="Limpiar almacén"
                        title="Seleccionar almacén" />
                </div>
            </div>
        </section>

        <section class="qd-card">
            <div class="qd-card__h"><span>Disponibilidad por partida</span>
                <span class="qd-chip" data-tone="neu" id="qdAvailChip"><span class="qd-chip__dot"></span><span data-text>—</span></span></div>
            <div class="qd-card__b">
                <div class="qd-scroll qd-scroll--tips">
                    <table class="qd-tbl" id="qdAvail">
                        <thead></thead>
                        <tbody><tr><td class="qd-muted">Agrega partidas con producto para ver su disponibilidad.</td></tr></tbody>
                    </table>
                </div>
                <span class="qd-note">Existencias por almacén del Inventario, solo lectura. Cada posición se revisa en su almacén (o el de la cabecera). El faltante se pide al aceptar (MRP / compras).</span>
            </div>
        </section>
    </div>
</section>
