{{-- Pestaña 1 · Facturación (CFDI): se guarda y es opcional; avisa pero nunca bloquea (decisión D1).
     La previsualización del CFDI es «Próximamente». --}}
@php
    $persona = ['moral' => 'Persona moral', 'fisica' => 'Persona física', 'física' => 'Persona física'][strtolower((string) ($cust['tipo_persona'] ?? ''))] ?? '—';
    $razon = $cust ? strtoupper(preg_replace('/\s*,?\s*(S\.?A\.?\s*DE\s*C\.?V\.?|S\.?\s*DE\s*R\.?L\.?(\s*DE\s*C\.?V\.?)?|A\.?C\.?)\s*$/i', '', (string) ($cust['company'] ?: $cust['label']))) : '—';
@endphp
<section class="qd-panel" data-qd-panel="facturacion" id="qd-panel-facturacion" role="tabpanel" aria-labelledby="qd-tab-facturacion" @if ($activeTab !== 'facturacion') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1.45fr) minmax(0, .8fr) minmax(0, 1.45fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Receptor del CFDI</span></div>
            <div class="qd-card__b">
                <div class="qd-f qd-f--cf" id="fld-guest_rfc" data-field="guest_rfc" data-tab="facturacion">
                    <label for="qd-rfc">RFC</label>
                    <span class="qd-inrow">
                        <input id="qd-rfc" class="qd-in qd-up" name="guest_rfc" maxlength="13" value="{{ $v['rfc'] }}" placeholder="Ej.: LES980312KJ4" @disabled($ro)>
                        <button type="button" class="qd-btn" id="qdRfcValidate" @disabled($ro) title="Revisa el formato del RFC">Validar</button>
                        <button type="button" class="qd-btn" id="qdRfcGeneric" @disabled($ro) title="Usar RFC genérico XAXX010101000 (público en general)">Genérico</button>
                    </span>
                    <span class="qd-status" id="qdRfcStatus" title="El RFC vive en la ficha del cliente."></span>
                </div>
                <div class="qd-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 3px 8px;">
                    <div class="qd-f qd-f--cf"><span class="qd-f__l">Razón social</span>
                        <span class="qd-ro" id="qdRazon" title="Sin «SA de CV», como pide el CFDI 4.0"><b>{{ $razon }}</b></span></div>
                    <div class="qd-f qd-f--cf"><span class="qd-f__l">Persona</span><span class="qd-ro" id="qdPersona">{{ $persona }}</span></div>
                    <div class="qd-fw" id="fld-tax_regime" data-field="tax_regime" data-tab="facturacion">
                        <x-sap.f4-field class="qd-f qd-f--cf" id="f4-tax_regime" name="tax_regime" label="Régimen" entity="tax-regimes" :url="$f4('tax-regimes')"
                            :value="$v['tax_regime']" :display="$kv($cat['tax_regimes'], $v['tax_regime'])" :disabled="$ro"
                            placeholder="Elegir… (F4)" title="Seleccionar régimen fiscal" clear-label="Limpiar régimen" />
                    </div>
                    <div class="qd-fw" id="fld-cfdi_use" data-field="cfdi_use" data-tab="facturacion">
                        <x-sap.f4-field class="qd-f qd-f--cf" id="f4-cfdi_use" name="cfdi_use" label="Uso CFDI" entity="cfdi-uses" :url="$f4('cfdi-uses')"
                            :value="$v['cfdi_use']" :display="$kv($cat['cfdi_uses'], $v['cfdi_use'])" :disabled="$ro"
                            placeholder="Elegir… (F4)" title="Seleccionar uso del CFDI" clear-label="Limpiar uso" />
                    </div>
                    <div class="qd-f qd-f--cf" id="fld-fiscal_zip" data-field="fiscal_zip" data-tab="facturacion">
                        <label for="qd-zip">CP fiscal <span class="qd-info" title="Debe coincidir con la Constancia de Situación Fiscal.">i</span></label>
                        <input id="qd-zip" class="qd-in qd-num" name="fiscal_zip" inputmode="numeric" maxlength="5" value="{{ $v['fiscal_zip'] }}" placeholder="5 dígitos" @disabled($ro)>
                    </div>
                </div>
                <span class="qd-warn" id="qdCfdiWarn" hidden></span>
            </div>
        </section>

        <section class="qd-card">
            <div class="qd-card__h"><span>Pago del CFDI</span></div>
            <div class="qd-card__b">
                <div class="qd-fw" id="fld-sat_payment_method" data-field="sat_payment_method" data-tab="facturacion">
                    <x-sap.f4-field class="qd-f qd-f--cf" id="f4-sat_payment_method" name="sat_payment_method" label="Método" entity="sat-payment-methods" :url="$f4('sat-payment-methods')"
                        :value="$v['sat_payment_method']" :display="$kv($cat['sat_payment_methods'], $v['sat_payment_method'])" :disabled="$ro"
                        placeholder="Elegir… (F4)" title="Seleccionar método de pago" />
                </div>
                <div class="qd-fw" id="fld-sat_payment_form" data-field="sat_payment_form" data-tab="facturacion">
                    <x-sap.f4-field class="qd-f qd-f--cf" id="f4-sat_payment_form" name="sat_payment_form" label="Forma" entity="sat-payment-forms" :url="$f4('sat-payment-forms')"
                        :value="$v['sat_payment_form']" :display="$kv($cat['sat_payment_forms'], $v['sat_payment_form'])" :disabled="$ro"
                        placeholder="Elegir… (F4)" title="Seleccionar forma de pago (SAT)" />
                </div>
                <div class="qd-fw" id="fld-isr_retention_rate" data-field="isr_retention_rate" data-tab="facturacion">
                    <x-sap.f4-field class="qd-f qd-f--cf" id="f4-isr_retention_rate" name="isr_retention_rate" label="Ret. ISR" entity="isr-rates" :url="$f4('isr-rates')"
                        :value="$v['isr']" :display="$kv($isrMap, $v['isr']) ?? ($v['isr'] . ' %')" :disabled="$ro"
                        placeholder="Elegir… (F4)" title="Seleccionar retención de ISR" />
                </div>
                <div class="qd-f qd-f--cf"><span class="qd-f__l">Moneda</span><span class="qd-ro"><span data-mirror="currency">{{ $v['currency'] }}</span>&nbsp;· de Condiciones</span></div>
            </div>
        </section>

        <section class="qd-card" aria-label="Previsualización del CFDI · próximamente">
            <div class="qd-card__h"><span class="qd-card__ht">Previsualización del CFDI <span class="qd-pill">Próximamente</span></span></div>
            <div class="qd-notice">
                <span class="qd-notice__ic" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 15l2 2 4-4"/></svg>
                </span>
                <span class="qd-notice__t">Próximamente podremos timbrar las facturas.</span>
            </div>
        </section>
    </div>
</section>
