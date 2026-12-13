{{-- Pestaña 3 · Precio e inventario (incluye peso/medidas, garantía y existencias por almacén). --}}
@php
    $money = fn ($v) => $v === null || $v === '' ? '' : number_format((float) $v, 2, '.', '');
@endphp
<section class="sapf-panel" data-sap-tab-panel="precio" id="sapfPanelPrecio" hidden>
    <div class="sapf-grid-main">
        <div>
            <div class="sapf-card">
                <h2 class="sapf-card-title">Precio</h2>
                <div class="sapf-row">
                    <div class="sapf-field" id="fld-price" data-field="price" data-tab="precio" data-required>
                        <label for="sapfPrice">Precio de venta <span class="sapf-req">*</span></label>
                        <div class="sapf-money"><span>$</span>
                            <input type="text" inputmode="decimal" id="sapfPrice" name="price" value="{{ $money($product->price) }}" data-track data-money>
                            <em data-currency-code>{{ $product->currency ?: 'MXN' }}</em></div>
                        <p class="sapf-help">Lo que paga el cliente.</p>
                    </div>
                    @if ($canSeeCosts)
                        <div class="sapf-field" id="fld-cost" data-field="cost" data-tab="precio" data-required>
                            <label for="sapfCost">Costo del artículo <span class="sapf-req">*</span></label>
                            <div class="sapf-money"><span>$</span>
                                <input type="text" inputmode="decimal" id="sapfCost" name="cost" value="{{ $money($product->cost) }}" data-track data-money>
                                <em data-currency-code>{{ $product->currency ?: 'MXN' }}</em></div>
                            <p class="sapf-help">No se muestra en la tienda.</p>
                        </div>
                    @else
                        {{-- Sin «Ver costos»: el costo viaja sin cambios para que update() no lo ponga en 0. --}}
                        <input type="hidden" name="cost" value="{{ $money($product->cost) }}">
                    @endif
                    <div class="sapf-field" id="fld-compare_price" data-field="compare_price" data-tab="precio">
                        <label for="sapfCompare">Precio de comparación</label>
                        <div class="sapf-money"><span>$</span>
                            <input type="text" inputmode="decimal" id="sapfCompare" name="compare_price" value="{{ $money($product->compare_price) }}" data-track data-money>
                        </div>
                        <p class="sapf-help">Se muestra tachado como «antes».</p>
                    </div>
                </div>
                <div class="sapf-row">
                    <div class="sapf-field" id="fld-currency" data-field="currency" data-tab="precio">
                        <label for="sapfCurrency">Moneda</label>
                        <select id="sapfCurrency" name="currency" data-track>
                            <option value="MXN" @selected(($product->currency ?: 'MXN') === 'MXN')>MXN · Peso mexicano</option>
                            <option value="USD" @selected($product->currency === 'USD')>USD · Dólar (TC {{ number_format($usdRate, 2) }})</option>
                        </select>
                    </div>
                    <div class="sapf-field sapf-check" id="fld-price_includes_tax" data-field="price_includes_tax" data-tab="precio">
                        <label><input type="checkbox" name="price_includes_tax" value="1" data-bool data-track @checked($product->price_includes_tax)>
                            El precio incluye IVA ({{ rtrim(rtrim(number_format($ivaRate, 2), '0'), '.') }} %)</label>
                    </div>
                </div>
            </div>

            <div class="sapf-card">
                <h2 class="sapf-card-title">Inventario</h2>
                <div class="sapf-row">
                    <div class="sapf-field" id="fld-stock" data-field="stock" data-tab="precio" data-required data-stock>
                        <label for="sapfStock">{{ $isCreate ? 'Existencia inicial' : 'Existencia' }} <span class="sapf-req" data-stock-req>*</span></label>
                        <input type="text" inputmode="numeric" id="sapfStock" name="stock" value="{{ (int) $product->stock }}" data-track data-int>
                        <p class="sapf-help" data-stock-help>Puede ser 0.</p>
                    </div>
                    <div class="sapf-field" id="fld-stock_unit" data-field="stock_unit" data-tab="precio">
                        <label for="sapfUnit">Unidad de medida</label>
                        <select id="sapfUnit" name="stock_unit" data-track>
                            @foreach (['pieza', 'juego', 'kit', 'metro', 'kg', 'litro'] as $u)
                                <option value="{{ $u }}" @selected(($product->stock_unit ?: 'pieza') === $u)>{{ ucfirst($u) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sapf-field" id="fld-reorder_point" data-field="reorder_point" data-tab="precio">
                        <label for="sapfReorder">Punto de reorden</label>
                        <input type="text" inputmode="numeric" id="sapfReorder" name="reorder_point" value="{{ $product->reorder_point }}" data-track data-int>
                    </div>
                </div>
                <p class="sapf-help">Disponibilidad: <strong data-avail-echo></strong> · se cambia en Información básica.</p>

                @if (!$isCreate)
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
                @endif
            </div>

            <div class="sapf-card">
                <h2 class="sapf-card-title">Envío, peso y medidas</h2>
                <div class="sapf-row">
                    <div class="sapf-field" id="fld-shipping_cost" data-field="shipping_cost" data-tab="precio">
                        <label for="sapfShip">Costo de envío adicional</label>
                        <div class="sapf-money"><span>$</span>
                            <input type="text" inputmode="decimal" id="sapfShip" name="shipping_cost" value="{{ $money($product->shipping_cost) }}" data-track data-money></div>
                        <p class="sapf-help">Vacío = envío estándar.</p>
                    </div>
                    <div class="sapf-field" id="fld-free_shipping_threshold" data-field="free_shipping_threshold" data-tab="precio">
                        <label for="sapfFree">Envío gratis a partir de</label>
                        <div class="sapf-money"><span>$</span>
                            <input type="text" inputmode="decimal" id="sapfFree" name="free_shipping_threshold" value="{{ $money($product->free_shipping_threshold) }}" data-track data-money></div>
                        <p class="sapf-help">Subtotal antes de IVA.</p>
                    </div>
                </div>
                <div class="sapf-row is-4">
                    @foreach (['weight' => 'Peso (kg)', 'height' => 'Alto (cm)', 'width' => 'Ancho (cm)', 'length' => 'Largo (cm)'] as $dim => $dimLabel)
                        <div class="sapf-field" id="fld-{{ $dim }}" data-field="{{ $dim }}" data-tab="precio">
                            <label for="sapf-{{ $dim }}">{{ $dimLabel }}</label>
                            <input type="text" inputmode="decimal" id="sapf-{{ $dim }}" name="{{ $dim }}" value="{{ $product->{$dim} !== null ? rtrim(rtrim((string) $product->{$dim}, '0'), '.') : '' }}" data-track data-decimal>
                        </div>
                    @endforeach
                </div>
                <div class="sapf-field is-wide" id="fld-warranty_text" data-field="warranty_text" data-tab="precio">
                    <label for="sapfWarranty">Garantía</label>
                    <textarea id="sapfWarranty" name="warranty_text" rows="2" maxlength="1000" data-track
                              placeholder="Ej. 1 año contra defectos de fabricación">{{ $product->warranty_text }}</textarea>
                </div>
            </div>
        </div>

        @if ($canSeeCosts)
            <aside class="sapf-side">
                <div class="sapf-card sapf-margin" id="sapfMargin">
                    <h3 class="sapf-card-title">Margen calculado <span class="sapf-light" data-margin-light></span></h3>
                    <p class="sapf-help" data-margin-empty>Escribe precio y costo para ver el desglose.</p>
                    <dl class="sapf-margin-rows" data-margin-rows hidden></dl>
                    <p class="sapf-help">
                        @if ($gateway)
                            Comisión de pasarela estimada con «{{ $gateway['name'] }}» ({{ rtrim(rtrim(number_format($gateway['percent'], 2), '0'), '.') }} % + ${{ number_format($gateway['fixed'], 2) }}), de Tienda › Métodos de pago. Con meses sin intereses es mayor.
                        @else
                            Sin pasarela con comisión configurada en Tienda › Métodos de pago: la utilidad neta no descuenta comisión.
                        @endif
                    </p>
                </div>
            </aside>
        @endif
    </div>
</section>
