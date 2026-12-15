{{-- Pestaña 0 · Condiciones comerciales: Datos comerciales (Moneda y precio · Plazos · Forma de pago · Notas) | Términos. --}}
@php
    $termSel = $q['term_ids'] ?? null;
    $appliesTxt = ['product' => 'Solo productos', 'service' => 'Solo servicios', 'both' => 'Productos y servicios'];
    // Entrega rápida: fechas calculadas desde hoy (llenan «Entrega general» con DD/MM/AAAA).
    $deliveryChips = [['Hoy', 0], ['+1 semana', 7], ['+2 semanas', 14], ['+3 semanas', 21], ['+4 semanas', 28], ['+6 semanas', 42]];
    $payChips = [['100 % anticipado', 100], ['50 % de anticipo y 50 % contra entrega', 50], ['Crédito a 30 días', 0]];
@endphp
<section class="qd-panel" data-qd-panel="condiciones" id="qd-panel-condiciones" role="tabpanel" aria-labelledby="qd-tab-condiciones" @if ($activeTab !== 'condiciones') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Datos comerciales</span></div>
            <div class="qd-card__b">
                <div class="qd-grid" style="grid-template-columns: minmax(0, .8fr) minmax(0, 1.2fr); gap: 8px;">
                    <div class="qd-box"><span class="qd-box__t">Moneda y precio</span>
                        <div class="qd-fw" id="fld-currency" data-field="currency" data-tab="condiciones">
                            <x-sap.f4-field class="qd-f" id="f4-currency" name="currency" label="Moneda" entity="currencies" :url="$f4('currencies')"
                                :value="$v['currency']" :display="$currencyLabels[$v['currency']] ?? $v['currency']" :disabled="$ro"
                                placeholder="Elegir… (F4)" title="Seleccionar moneda" />
                        </div>
                        <div class="qd-f" id="fld-exchange_rate" data-field="exchange_rate" data-tab="condiciones">
                            <label for="qd-fx">Tipo de cambio</label>
                            <input id="qd-fx" class="qd-in qd-num" name="exchange_rate" inputmode="decimal" value="{{ $v['exchange_rate'] }}"
                                   @if ($ro) disabled @elseif ($v['currency'] !== 'USD') readonly @endif title="MXN por dólar; solo aplica con USD">
                        </div>
                        <div class="qd-f" id="fld-tax_rate" data-field="tax_rate" data-tab="condiciones">
                            <label for="qd-iva">IVA %</label>
                            <input id="qd-iva" class="qd-in qd-num" name="tax_rate" inputmode="decimal" value="{{ $num($v['tax_rate']) }}" @disabled($ro)
                                   title="Tasa de IVA de la cotización (Configuración: {{ $num($d['tax_rate']) }} %)">
                        </div>
                        <div class="qd-f" id="fld-discount_percent" data-field="discount_percent" data-tab="condiciones">
                            <label for="qd-dg">Desc. global %</label>
                            <input id="qd-dg" class="qd-in qd-num" name="discount_percent" inputmode="decimal" value="{{ $v['discount_percent'] !== null ? $num($v['discount_percent']) : '' }}"
                                   placeholder="0" @disabled($ro) title="Descuento sobre el subtotal de las partidas (0 a 30 %); se guarda el porcentaje y el importe">
                        </div>
                    </div>
                    <div class="qd-box"><span class="qd-box__t">Plazos</span>
                        <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 2px 8px;">
                            <div class="qd-f" id="fld-valid_until2" data-field="valid_until" data-tab="condiciones">
                                <label for="qd-valid2">Vigencia</label>
                                @include('admin.quotes-v2.partials.date', ['name' => 'valid_until', 'id' => 'qd-valid2', 'title' => 'Vigencia', 'value' => $v['valid_until'], 'minToday' => ! $ro && $status !== 'accepted', 'disabled' => $ro, 'required' => true, 'bind' => 'valid_until', 'noName' => true])
                            </div>
                            <div class="qd-fw qd-fw--short" id="fld-warranty" data-field="warranty" data-tab="condiciones">
                                <x-sap.f4-field class="qd-f" id="f4-warranty" name="warranty" label="Garantía" entity="warranties" :url="$f4('warranties')"
                                    :value="$v['warranty']" :display="$v['warranty']" :disabled="$ro" placeholder="Elegir… (F4)" title="Seleccionar garantía" clear-label="Limpiar garantía" />
                            </div>
                        </div>
                        <div class="qd-f" id="fld-delivery_date" data-field="delivery_date" data-tab="condiciones">
                            <label for="qd-lead">Entrega general
                                <span class="qd-info" title="Opcional. Las posiciones sin fecha de entrega propia toman esta fecha (en gris en la rejilla).">i</span></label>
                            <span class="qd-inrow">
                                @include('admin.quotes-v2.partials.date', ['name' => 'delivery_date', 'id' => 'qd-lead', 'title' => 'Entrega general', 'value' => $v['delivery_date'], 'minToday' => ! $ro && $status !== 'accepted', 'disabled' => $ro])
                                @if (filled($v['delivery_time']))
                                    {{-- Cotizaciones anteriores: el tiempo de entrega era texto; se muestra como nota, no se edita. --}}
                                    <span class="qd-muted qd-lead-old" data-lead-old title="Tiempo de entrega capturado antes como texto; elige una fecha para reemplazarlo">Antes: «{{ $v['delivery_time'] }}»</span>
                                @endif
                            </span>
                        </div>
                        @unless ($ro)
                        <div class="qd-f">
                            <span class="qd-f__l">Entrega rápida</span>
                            <span class="qd-chips" role="group" aria-label="Entrega rápida">
                                @foreach ($deliveryChips as [$cl, $cd])
                                    <button type="button" class="qd-qchip" data-set-date="delivery_date" data-days="{{ $cd }}" @disabled($ro)
                                            title="{{ $cd ? 'Entrega general = hoy + ' . $cd . ' días' : 'Entrega general = hoy' }}">{{ $cl }}</button>
                                @endforeach
                            </span>
                        </div>
                        @endunless
                    </div>
                </div>
                <div class="qd-sep">
                    <div class="qd-f" id="fld-payment_terms" data-field="payment_terms" data-tab="condiciones">
                        <label for="qd-pay">Forma de pago <span class="qd-req" aria-hidden="true">*</span></label>
                        <span class="qd-inrow">
                            <input id="qd-pay" class="qd-in" name="payment_terms" maxlength="500" value="{{ $v['payment_terms'] }}" placeholder="Ej.: 50 % de anticipo y 50 % contra entrega" @disabled($ro)>
                            <span class="qd-chips" role="group" aria-label="Formas de pago frecuentes (fijan el anticipo)">
                                @foreach ($payChips as [$pl, $pa])
                                    <button type="button" class="qd-qchip" data-set-field="payment_terms" data-value="{{ $pl }}" data-advance="{{ $pa }}" @disabled($ro)
                                            title="Fija el anticipo en {{ $pa }} %">{{ $pl }}</button>
                                @endforeach
                            </span>
                        </span>
                    </div>
                    <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 3px 8px;">
                        <div class="qd-f" id="fld-internal_notes" data-field="internal_notes" data-tab="condiciones">
                            <label for="qd-inotes">Notas internas</label>
                            <textarea id="qd-inotes" class="qd-in qd-ta" name="internal_notes" rows="1" placeholder="Opcional · solo para el equipo, no sale en el PDF" @disabled($ro)>{{ $v['internal_notes'] }}</textarea>
                        </div>
                        <div class="qd-f" id="fld-notes" data-field="notes" data-tab="condiciones">
                            <label for="qd-notes" title="Notas para el cliente (se imprimen)">Notas para el cliente <span class="qd-opt">(se imprimen)</span></label>
                            <textarea id="qd-notes" class="qd-in qd-ta" name="notes" rows="1" placeholder="Opcional · salen en el PDF" @disabled($ro)>{{ $v['notes'] }}</textarea>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="qd-card">
            <div class="qd-card__h"><span>Términos y condiciones</span>
                <span class="qd-muted" title="Los términos salen del catálogo de Configuración ERP; pasa el mouse sobre cada uno para leer el texto completo.">Catálogo ERP</span></div>
            <div class="qd-card__b">
                <input type="hidden" name="terms_present" value="1">
                <div class="qd-terms" id="fld-terms" data-field="terms" data-tab="condiciones" tabindex="-1">
                    @forelse ($doc['terms'] as $t)
                        @php $checked = $isCreate ? true : (is_array($termSel) && in_array($t['id'], $termSel, true)); @endphp
                        <label class="qd-term" title="{{ $t['body'] }}" data-applies="{{ $t['applies_to'] }}">
                            <input type="checkbox" name="term_ids[]" value="{{ $t['id'] }}" @checked($checked) @disabled($ro)>
                            <b>{{ $t['title'] }}</b>
                            <span class="qd-badge">{{ $appliesTxt[$t['applies_to']] ?? $t['applies_to'] }}</span>
                        </label>
                    @empty
                        <span class="qd-muted">No hay términos activos en Configuración ERP › Términos de cotización.</span>
                    @endforelse
                </div>
                <span class="qd-note" id="qdTermsNote"></span>
                <div class="qd-f qd-f--wide" id="fld-terms_custom" data-field="terms_custom" data-tab="condiciones">
                    <label for="qd-tcustom">Texto adicional <span class="qd-opt" title="opcional">(opc.)</span></label>
                    <textarea id="qd-tcustom" class="qd-in qd-ta" name="terms_custom" rows="1" placeholder="Condición especial solo para esta cotización" @disabled($ro)>{{ $q['terms_custom'] ?? '' }}</textarea>
                </div>
            </div>
        </section>
    </div>
</section>
