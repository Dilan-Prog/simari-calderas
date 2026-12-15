{{-- Pestaña 3 · Precio e inventario (porte de Ficha.dc.html: Precio con margen a la izquierda; Inventario y
     Envío a la derecha). Extras aprobados (D2): peso/medidas, garantía y existencias por almacén. --}}
@php
    $money = fn ($v) => $v === null || $v === '' ? '' : number_format((float) $v, 2, '.', '');
    $cur = $product->currency ?: 'MXN';
@endphp
<section class="sapf-panel" data-sap-tab-panel="precio" id="sapfPanelPrecio" hidden>
    <div class="sapf-grid2">
        <div class="sapf-card has-bar">
            <div class="sapf-card-bar"><h2 class="sapf-card-title">Precio</h2></div>
            <div class="sapf-card-body sapf-grid2f">
                <div class="sapf-field" id="fld-price" data-field="price" data-tab="precio" data-required>
                    <label for="sapfPrice">Precio de venta <span class="sapf-req">*</span></label>
                    <div class="sapf-money"><span>$</span>
                        <input type="text" inputmode="decimal" autocomplete="off" id="sapfPrice" name="price" value="{{ $money($product->price) }}" data-track data-money>
                        <em data-currency-code>{{ $cur }}</em></div>
                    <p class="sapf-help">Lo que paga el cliente.</p>
                </div>
                @if ($canSeeCosts)
                    <div class="sapf-field" id="fld-cost" data-field="cost" data-tab="precio" data-required>
                        <label for="sapfCost">Costo del artículo <span class="sapf-req">*</span></label>
                        <div class="sapf-money"><span>$</span>
                            <input type="text" inputmode="decimal" autocomplete="off" id="sapfCost" name="cost" value="{{ $money($product->cost) }}" data-track data-money>
                            <em data-currency-code>{{ $cur }}</em></div>
                        <p class="sapf-help">No se muestra en la tienda.</p>
                    </div>
                @else
                    {{-- Sin «Ver costos»: el costo viaja sin cambios para que update() no lo ponga en 0. --}}
                    <input type="hidden" name="cost" value="{{ $money($product->cost) }}">
                @endif
                <div class="sapf-field" id="fld-compare_price" data-field="compare_price" data-tab="precio">
                    <label for="sapfCompare">Precio de comparación <span class="sapf-opt">(opcional)</span></label>
                    <div class="sapf-money"><span>$</span>
                        <input type="text" inputmode="decimal" autocomplete="off" id="sapfCompare" name="compare_price" value="{{ $money($product->compare_price) }}" data-track data-money>
                        <em data-currency-code>{{ $cur }}</em></div>
                    <p class="sapf-help">Se muestra tachado como «antes».</p>
                </div>
                <div class="sapf-field sapf-f4wrap" id="fld-currency" data-field="currency" data-tab="precio">
                    <x-sap.f4-field id="f4-currency" :disabled="$isView" name="currency" label="Moneda" entity="currencies"
                        :value="$cur ?: 'MXN'" :display="($cur === 'USD') ? 'USD · Dólar estadounidense' : 'MXN · Peso mexicano'" default="MXN" required
                        title="Seleccionar moneda" clear-label="Usar predeterminada (MXN)" placeholder="MXN · Peso mexicano" />
                    <p class="sapf-help">F4 o lupa · USD usa el tipo de cambio {{ number_format($usdRate, 2) }}</p>
                </div>
                <div class="sapf-field sapf-check is-full" id="fld-price_includes_tax" data-field="price_includes_tax" data-tab="precio">
                    <label class="sapf-checkbox"><input type="checkbox" name="price_includes_tax" value="1" data-bool data-track @checked($product->price_includes_tax)>
                        <span>El precio incluye IVA ({{ rtrim(rtrim(number_format($ivaRate, 2), '0'), '.') }} %)</span></label>
                </div>

                @if ($canSeeCosts)
                    <div class="sapf-margin is-full" id="sapfMargin">
                        <div class="sapf-margin-head">
                            <span class="sapf-margin-lbl">Margen calculado</span>
                            <span class="sapf-light" data-margin-light hidden title="Semáforo del margen: menos de 15 % rojo · de 15 a 30 % ámbar · más de 30 % verde"></span>
                            <span class="sapf-margin-bar" aria-hidden="true"><span data-margin-bar></span></span>
                            <strong class="sapf-margin-big" data-margin-big>—</strong>
                        </div>
                        <dl class="sapf-margin-rows" data-margin-rows hidden></dl>
                        <p class="sapf-margin-empty" data-margin-empty>Escribe precio y costo para ver el desglose.</p>
                        <p class="sapf-margin-note">
                            @if ($gateway)
                                Comisión estimada con «{{ $gateway['name'] }}» ({{ rtrim(rtrim(number_format($gateway['percent'], 2), '0'), '.') }} % + ${{ number_format($gateway['fixed'], 2) }}), de Tienda › Métodos de pago. Con meses sin intereses es mayor.
                            @else
                                Sin pasarela con comisión configurada en Tienda › Métodos de pago: la utilidad neta no descuenta comisión.
                            @endif
                        </p>
                    </div>
                @endif
            </div>
        </div>

        <div class="sapf-stack">
            <div class="sapf-card has-bar">
                <div class="sapf-card-bar"><h2 class="sapf-card-title">Inventario</h2></div>
                <div class="sapf-card-body sapf-grid2f">
                    <div class="sapf-field" id="fld-stock" data-field="stock" data-tab="precio" data-required data-stock>
                        <label for="sapfStock">{{ $isCreate ? 'Existencia inicial' : 'Existencia' }} <span class="sapf-req" data-stock-req>*</span></label>
                        <input type="text" inputmode="numeric" id="sapfStock" name="stock" value="{{ (int) $product->stock }}" data-track data-int>
                        <p class="sapf-help" data-stock-help>Puede ser 0 si se vende bajo pedido.</p>
                    </div>
                    @php
                        $unitCode = $product->stock_unit ?: 'pieza';
                        $unitNames = ['pieza' => 'Pieza', 'juego' => 'Juego', 'kit' => 'Kit', 'metro' => 'Metro', 'kg' => 'Kilogramo', 'litro' => 'Litro'];
                    @endphp
                    <div class="sapf-field sapf-f4wrap" id="fld-stock_unit" data-field="stock_unit" data-tab="precio">
                        <x-sap.f4-field id="f4-stock_unit" :disabled="$isView" name="stock_unit" label="Unidad de medida" entity="units"
                            :value="$unitCode" :display="$unitNames[$unitCode] ?? $unitCode" default="pieza" required
                            title="Seleccionar unidad de medida" clear-label="Usar predeterminada (Pieza)" placeholder="Pieza" />
                    </div>
                    <div class="sapf-field" id="fld-reorder_point" data-field="reorder_point" data-tab="precio">
                        <label for="sapfReorder">Punto de reorden <span class="sapf-opt">(opcional)</span></label>
                        <input type="text" inputmode="numeric" id="sapfReorder" name="reorder_point" value="{{ $product->reorder_point }}" data-track data-int>
                    </div>
                    <p class="sapf-help is-full">Disponibilidad: <strong data-avail-echo></strong> · se cambia en Información básica.</p>
                </div>

                @if (!$isCreate)
                    <div class="sapf-card-body is-sub">
                        <h3 class="sapf-sub">Existencias por almacén <span class="sapf-badge">Solo lectura</span></h3>
                        @if ($warehouseStock->isEmpty())
                            <p class="sapf-help">Sin existencias registradas por almacén.</p>
                        @else
                            <table class="sapf-table">
                                <thead><tr><th>Almacén</th><th class="num">Cantidad</th></tr></thead>
                                <tbody>
                                @foreach ($warehouseStock as $row)
                                    <tr><td>{{ $row['warehouse'] }}</td><td class="num">{{ rtrim(rtrim(number_format($row['quantity'], 2), '0'), '.') }}</td></tr>
                                @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                @endif
            </div>

            <div class="sapf-card has-bar">
                <div class="sapf-card-bar"><h2 class="sapf-card-title">Envío, peso y medidas</h2></div>
                <div class="sapf-card-body sapf-grid2f">
                    <div class="sapf-field" id="fld-shipping_cost" data-field="shipping_cost" data-tab="precio">
                        <label for="sapfShip">Costo de envío adicional <span class="sapf-opt">(opcional)</span></label>
                        <div class="sapf-money"><span>$</span>
                            <input type="text" inputmode="decimal" autocomplete="off" id="sapfShip" name="shipping_cost" value="{{ $money($product->shipping_cost) }}" data-track data-money>
                            <em data-currency-code>{{ $cur }}</em></div>
                        <p class="sapf-help">Vacío = envío estándar.</p>
                    </div>
                    <div class="sapf-field" id="fld-free_shipping_threshold" data-field="free_shipping_threshold" data-tab="precio">
                        <label for="sapfFree">Envío gratis a partir de <span class="sapf-opt">(opcional)</span></label>
                        <div class="sapf-money"><span>$</span>
                            <input type="text" inputmode="decimal" autocomplete="off" id="sapfFree" name="free_shipping_threshold" value="{{ $money($product->free_shipping_threshold) }}" data-track data-money>
                            <em data-currency-code>{{ $cur }}</em></div>
                        <p class="sapf-help">Subtotal antes de IVA.</p>
                    </div>
                    <div class="sapf-row is-4 is-full">
                        @foreach (['weight' => 'Peso (kg)', 'height' => 'Alto (cm)', 'width' => 'Ancho (cm)', 'length' => 'Largo (cm)'] as $dim => $dimLabel)
                            <div class="sapf-field" id="fld-{{ $dim }}" data-field="{{ $dim }}" data-tab="precio">
                                <label for="sapf-{{ $dim }}">{{ $dimLabel }}</label>
                                <input type="text" inputmode="decimal" id="sapf-{{ $dim }}" name="{{ $dim }}" value="{{ $product->{$dim} !== null ? rtrim(rtrim((string) $product->{$dim}, '0'), '.') : '' }}" data-track data-decimal>
                            </div>
                        @endforeach
                    </div>
                    <div class="sapf-field is-full" id="fld-warranty_text" data-field="warranty_text" data-tab="precio">
                        <label for="sapfWarranty">Garantía <span class="sapf-opt">(opcional)</span></label>
                        <textarea id="sapfWarranty" name="warranty_text" rows="2" maxlength="1000" data-track
                                  placeholder="Ej. 1 año contra defectos de fabricación">{{ $product->warranty_text }}</textarea>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
