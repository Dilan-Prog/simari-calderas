{{-- Pestaña 2 · Cuentas por cobrar: saldo y antigüedad reales del cliente (customerContext.receivables), días de
     crédito y anticipo. Sin límite de crédito (decisión aprobada). Las CxC que se generarán son una vista previa. --}}
<section class="qd-panel" data-qd-panel="cxc" id="qd-panel-cxc" role="tabpanel" aria-labelledby="qd-tab-cxc" @if ($activeTab !== 'cxc') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1.1fr) minmax(0, .8fr) minmax(0, 1.3fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Crédito del cliente</span>
                <span class="qd-info" title="Saldo y antigüedad salen de las CxC abiertas del cliente (Finanzas), en MXN. Los días de crédito son los de su CxC más reciente.">i</span></div>
            <div class="qd-card__b" id="qdCredit">
                <div class="qd-kpis">
                    <div class="qd-kpi"><span>DÍAS</span><b data-k="days">—</b><small>de su última CxC</small></div>
                    <div class="qd-kpi"><span>SALDO</span><b data-k="balance">—</b><small>por cobrar (MXN)</small></div>
                    <div class="qd-kpi"><span>VENCIDO</span><b data-k="overdue">—</b><small data-k="overdueSub">—</small></div>
                </div>
                <div class="qd-aging" data-k="aging" aria-label="Antigüedad de saldos"></div>
                <span class="qd-note" data-k="msg">Elige el cliente para ver su saldo.</span>
            </div>
        </section>

        <section class="qd-card">
            <div class="qd-card__h"><span>Plan de cobro</span></div>
            <div class="qd-card__b">
                <div class="qd-f" id="fld-advance_percent" data-field="advance_percent" data-tab="cxc">
                    <label for="qd-adv">Anticipo %</label>
                    <span class="sap-dp qd-advwrap {{ $ro ? 'sap-dp--disabled' : '' }}">
                        <input id="qd-adv" class="qd-in qd-num sap-dp__display" name="advance_percent" inputmode="decimal" value="{{ $v['advance_percent'] !== null ? $num($v['advance_percent']) : '' }}" placeholder="0" title="Anticipo % · F4 abre la lista" @disabled($ro)>
                        <button type="button" class="sap-dp__btn" data-qd-adv-f4 tabindex="-1" @disabled($ro) aria-label="Elegir el anticipo (F4)" title="Elegir el anticipo (F4)">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                        </button>
                    </span>
                </div>
                <div class="qd-f" id="fld-credit_days" data-field="credit_days" data-tab="cxc">
                    <label for="qd-cdays">Días de crédito</label>
                    <input id="qd-cdays" class="qd-in qd-num" name="credit_days" inputmode="numeric" value="{{ $v['credit_days'] }}" placeholder="0" @disabled($ro)>
                </div>
                <span class="qd-note" id="qdPayEcho"></span>
            </div>
        </section>

        <section class="qd-card">
            <div class="qd-card__h"><span>Cuentas por cobrar que se generarán</span></div>
            <div class="qd-card__b">
                <table class="qd-tbl" id="qdCxcPlan">
                    <thead><tr>
                        <th title="Anticipo o saldo de la cotización">Concepto</th>
                        <th title="Cuándo nace la cuenta por cobrar">Nace</th>
                        <th title="Cuándo vence: contado o entrega más los días de crédito">Vence</th>
                        <th class="qd-r" title="Importe en pesos (con USD, al tipo de cambio de Condiciones)">Monto MXN</th>
                        <th title="Se generará al aceptar · ver Finanzas si ya existe la requisición">Estatus</th>
                    </tr></thead>
                    <tbody></tbody>
                    <tfoot><tr><td colspan="3">Total</td><td class="qd-r" data-k="total">—</td><td></td></tr></tfoot>
                </table>
                <span class="qd-note">Hoy el sistema genera una sola CxC por requisición (botón «Generar cuenta por cobrar», con días de crédito). El anticipo es la referencia para Finanzas.</span>
            </div>
        </section>
    </div>
</section>
