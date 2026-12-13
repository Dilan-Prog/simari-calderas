{{-- Pestaña 5 · Pedido y entrega: qué genera la aceptación y disponibilidad por almacén (solo lectura, urls.availability). --}}
<section class="qd-panel" data-qd-panel="pedido" id="qd-panel-pedido" role="tabpanel" aria-labelledby="qd-tab-pedido" @if ($activeTab !== 'pedido') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, .8fr) minmax(0, 1.6fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Así quedará el pedido</span></div>
            <div class="qd-card__b">
                @if (! empty($q['sales_orders']) && count($q['sales_orders']))
                    @foreach ($q['sales_orders'] as $so)
                        <div class="qd-fixed"><b class="qd-mono">{{ $so['number'] }}</b> <span class="qd-chip" data-tone="info"><span class="qd-chip__dot"></span>{{ $so['status'] }}</span></div>
                    @endforeach
                    <span class="qd-note">Pedido generado al aceptar la cotización. Las entregas se registran en el pedido.</span>
                @else
                    <span class="qd-note" id="qdOrderText">Al aceptar, las partidas con producto generan el pedido.</span>
                @endif
            </div>
        </section>

        <section class="qd-card">
            <div class="qd-card__h"><span>Disponibilidad por partida</span>
                <span class="qd-chip" data-tone="neu" id="qdAvailChip"><span class="qd-chip__dot"></span><span data-text>—</span></span></div>
            <div class="qd-card__b">
                <div class="qd-scroll">
                    <table class="qd-tbl" id="qdAvail">
                        <thead></thead>
                        <tbody><tr><td class="qd-muted">Agrega partidas con producto para ver su disponibilidad.</td></tr></tbody>
                    </table>
                </div>
                <span class="qd-note">Existencias por almacén del Inventario, solo lectura. El faltante se pide al aceptar (MRP / compras).</span>
            </div>
        </section>
    </div>
</section>
