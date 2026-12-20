{{-- Pestaña 3 · Envío / Dirección: shipping_method, shipping_carrier, shipping_address_id, shipping_cost.
     «Cobrar el envío como partida» agrega una partida ENVIO (antes FLETE) a las posiciones (QuotesItems.addLine). --}}
@php
    $shipIcons = [
        'almacen' => 'M22 8.35V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8.35A2 2 0 0 1 3.26 6.5l8-3.2a2 2 0 0 1 1.48 0l8 3.2A2 2 0 0 1 22 8.35ZM6 18h12M6 14h12',
        'paqueteria' => 'M16.5 9.4 7.55 4.24M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z',
        'flete' => 'M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2M15 18H9M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14',
        'recoleccion' => 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z',
    ];
    $carrierLabel = $v['shipping_carrier'] ? (\App\Support\QuoteCatalogs::carriers()[$v['shipping_carrier']] ?? $v['shipping_carrier']) : null;
@endphp
<section class="qd-panel" data-qd-panel="envio" id="qd-panel-envio" role="tabpanel" aria-labelledby="qd-tab-envio" @if ($activeTab !== 'envio') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Cómo llega el material</span></div>
            <div class="qd-card__b">
                <div class="qd-radios qd-radios--4" role="radiogroup" aria-label="Cómo llega el material" id="fld-shipping_method" data-field="shipping_method" data-tab="envio">
                    @foreach ($cat['shipping_methods'] as $m)
                        <label class="qd-rcard">
                            <input type="radio" name="shipping_method" value="{{ $m['id'] }}" @checked($v['shipping_method'] === $m['id']) @disabled($ro)>
                            <span class="qd-rcard__t"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $shipIcons[$m['id']] ?? $shipIcons['flete'] }}"/></svg>{{ $m['label'] }}</span>
                            <span class="qd-rcard__d">{{ $m['description'] }}</span>
                        </label>
                    @endforeach
                </div>
                <span class="qd-note">Envíos B2B y recolecciones se registran en Logística; desde la cotización se preconfigura el destino y el costo.</span>
            </div>
        </section>

        <section class="qd-card">
            <div class="qd-card__h"><span>Datos del envío</span></div>
            <div class="qd-card__b" id="qdShipData">
                <div class="qd-fw" id="fld-shipping_carrier" data-field="shipping_carrier" data-tab="envio" data-show-when="paqueteria">
                    <x-sap.f4-field class="qd-f" id="f4-shipping_carrier" name="shipping_carrier" label="Paquetería" entity="carriers" :url="$f4('carriers')"
                        :value="$v['shipping_carrier']" :display="$carrierLabel" :disabled="$ro" placeholder="Elegir… (F4)" title="Seleccionar paquetería" clear-label="Limpiar paquetería" />
                </div>
                <div class="qd-fw" id="fld-shipping_address_id" data-field="shipping_address_id" data-tab="envio" data-hide-when="almacen">
                    <x-sap.f4-field class="qd-f" id="f4-shipping_address_id" name="shipping_address_id" label="Dirección de entrega" entity="addresses" :url="$f4('addresses')"
                        :value="$q['shipping_address_id'] ?? null" :display="$q['shipping_address'] ?? (($q['shipping_address_id'] ?? null) ? 'Dirección #' . $q['shipping_address_id'] : null)"
                        :params="$custParams" :disabled="$ro" placeholder="Elegir… (F4)" title="Seleccionar dirección" clear-label="Limpiar dirección" />
                </div>
                <div class="qd-f" id="fld-shipping_cost" data-field="shipping_cost" data-tab="envio" data-hide-when="almacen">
                    <label for="qd-shipcost">Costo de envío MXN <span class="qd-info" title="0 si el flete va incluido en el precio.">i</span></label>
                    <input id="qd-shipcost" class="qd-in qd-num" name="shipping_cost" inputmode="decimal" value="{{ $v['shipping_cost'] !== null ? $num($v['shipping_cost']) : '' }}" placeholder="0.00" @disabled($ro)>
                </div>
                <div class="qd-f" data-hide-when="almacen">
                    <span class="qd-f__l">Partida</span>
                    <label class="qd-switch" title="Agrega «Flete a sitio» a Partidas con este costo.">
                        <input type="checkbox" id="qdShipAsLine" @disabled($ro)><span class="qd-switch__k" aria-hidden="true"></span>
                        <span>Cobrar el envío como partida</span>
                    </label>
                </div>
                <span class="qd-note" data-show-when="almacen" hidden>El cliente recoge en el almacén que surte la requisición; no hay costo de envío.</span>
                <span class="qd-note" id="qdShipSummary"></span>
            </div>
        </section>
    </div>
</section>
