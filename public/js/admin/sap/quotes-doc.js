/*
 * Cotizaciones v2 · documento (Crear / Editar / Ver en una sola pantalla). Porta la cabecera, las 13 pestañas,
 * la barra de acciones y el guardado de Cotizacion-crear.dc.html / Cotizacion-editar.dc.html con las decisiones
 * aprobadas. Las posiciones (rejilla, detalle y totales) son de quotes-items.js (window.QuotesItems), que se monta
 * aquí sobre [data-qv2-items]; sin él la pantalla sigue funcionando con las partidas guardadas.
 *
 * Datos: window.QV2_DOC (QuoteV2Presenter::document + urls). Guardado: POST urls.store / PUT urls.update en JSON
 * (201/200 ok · 422 errores · 409 conflicto · 403 no editable). Estado: PATCH urls.status. Correo: POST sendEmail.
 * ES5, sin build. Depende de la capa SAP (sap-shell, sap-f4) y de sap-datepicker.js.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    var DOC = window.QV2_DOC;
    if (!DOC || SAP.quotesDoc) return;

    var U = DOC.urls || {};
    var Q = DOC.quote || {};
    var P = DOC.permissions || {};
    var MODE = DOC.mode;
    var isCreate = MODE === 'crear', isView = MODE === 'ver', isEdit = MODE === 'editar';
    var RFC_RE = /^([A-ZÑ&]{3,4})\d{6}[A-Z0-9]{3}$/;
    var TAB_NAMES = {
        line: 'Cabecera', items: 'Partidas', condiciones: 'Condiciones comerciales', facturacion: 'Facturación (CFDI)', cxc: 'Cuentas por cobrar',
        envio: 'Envío / Dirección', interlocutor: 'Interlocutor / Contacto', pedido: 'Requisición y entrega', servicio: 'Servicio técnico',
        proyecto: 'Proyecto', seguimiento: 'Seguimiento', aprobacion: 'Aprobación', status: 'Status', documentos: 'Documentos', historial: 'Historial'
    };
    var FIELD_LBL = {
        customer_id: 'Cliente', contact_id: 'Contacto', valid_until: 'Vigencia', currency: 'Moneda', exchange_rate: 'Tipo de cambio', tax_rate: 'IVA',
        discount_percent: 'Desc. global', delivery_time: 'Entrega general', delivery_date: 'Entrega general', warranty: 'Garantía', payment_terms: 'Forma de pago',
        notes: 'Notas para el cliente', internal_notes: 'Notas internas', term_ids: 'Términos', terms_custom: 'Texto adicional', guest_rfc: 'RFC',
        tax_regime: 'Régimen', cfdi_use: 'Uso CFDI', fiscal_zip: 'CP fiscal', sat_payment_method: 'Método de pago', sat_payment_form: 'Forma de pago SAT',
        isr_retention_rate: 'Ret. ISR', advance_percent: 'Anticipo', credit_days: 'Días de crédito', shipping_method: 'Envío',
        shipping_carrier: 'Paquetería', shipping_address_id: 'Dirección de entrega', shipping_cost: 'Costo de envío', service_type_id: 'Tipo de servicio',
        service_date: 'Fecha del servicio', service_time: 'Hora del servicio', service_duration: 'Duración', technician_user_id: 'Técnico',
        service_address_id: 'Dirección del servicio', service_page_id: 'Servicio ID', project_id: 'Proyecto', deal_id: 'Negocio', items_json: 'Partidas',
        warehouse_id: 'Almacén', service_technician_ids: 'Técnicos', quote_origin_id: 'Origen de la cotización'
    };
    // Campo del servidor (422) → campo de la pantalla
    var SERVER_FIELD = { items_json: 'items', guest_name: 'customer_id', guest_email: 'contact_id', term_ids: 'terms', terms_present: 'terms' };

    var root, form, items, ctx = null, baseline = null, baseObj = null, expected = Q.updated_at || null;
    var readonly = false, validated = false, busy = false, lastErrors = [], errIdx = 0, headerKey = '', availTimer = null, availKey = '';
    var currentTab = 'condiciones';

    // ---------- utilidades ----------
    function $(s, c) { return (c || document).querySelector(s); }
    function $$(s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function num(v) {
        if (typeof v === 'number') return isFinite(v) ? v : null;
        var s = String(v == null ? '' : v).replace(/[$,\s%]/g, '');
        if (s === '' || s === '-' || s === '.') return null;
        var n = Number(s);
        return isFinite(n) ? n : null;
    }
    function r2(n) { return Math.round((Number(n) || 0) * 100) / 100; }
    function money(n, cur) {
        var s = '$' + (Number(n) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return cur === 'USD' ? s + ' USD' : s;
    }
    // Fechas visibles DD/MM/AAAA.
    function dtxt(iso) { if (window.SAP && SAP.date && SAP.date.format) return SAP.date.format(iso, { time: false }); var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso || '')); return m ? m[3] + '/' + m[2] + '/' + m[1] : (iso || ''); }
    function today() { return DOC.today || (SAP.datepicker ? SAP.datepicker.today() : new Date().toISOString().slice(0, 10)); }
    function hhmm() { return SAP.util && SAP.util.hhmm ? SAP.util.hhmm() : ''; }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone, opts); }
    function joinY(list) { return list.length < 2 ? list.join('') : list.slice(0, -1).join(', ') + ' y ' + list[list.length - 1]; }
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }

    // ---------- campos ----------
    function f4(name) { return form.querySelector('[data-sap-f4][data-name="' + name + '"]'); }
    function f4Row(name) { var w = f4(name); var r = w && SAP.f4 ? SAP.f4.field.get(w) : []; return r[0] || null; }
    function f4Set(name, row, silent) { var w = f4(name); if (w && SAP.f4) SAP.f4.field.set(w, row ? [row] : [], silent); }
    function f4Params(name, params) { var w = f4(name); if (w) w.setAttribute('data-params', JSON.stringify(params || {})); }
    function dp(name) { return form.querySelector('[data-sap-dp][data-name="' + name + '"]'); }
    function input(name) { return form.querySelector('input[name="' + name + '"]:not([type="hidden"]), textarea[name="' + name + '"], select[name="' + name + '"]') || form.querySelector('input[type="hidden"][name="' + name + '"]'); }
    function get(name) {
        var w = f4(name);
        if (w) { var r = f4Row(name); return r ? String(r.id) : ''; }
        var d = dp(name);
        if (d) return SAP.datepicker.get(d);
        var radios = $$('input[type="radio"][name="' + name + '"]', form);
        if (radios.length) { var c = radios.filter(function (x) { return x.checked; })[0]; return c ? c.value : ''; }
        var i = input(name);
        return i ? String(i.value).trim() : '';
    }
    /** Entrega general para la rejilla: la fecha DD/MM/AAAA; sin fecha, el texto anterior de la cotización (delivery_time). */
    function generalLead() { var d = get('delivery_date'); return d ? dtxt(d) : String(Q.delivery_time || ''); }
    function setInput(name, value) { var i = input(name); if (i) i.value = value == null ? '' : value; }
    function setRadio(name, value) { $$('input[type="radio"][name="' + name + '"]', form).forEach(function (r) { r.checked = r.value === value; }); }

    // ---------- partidas (QuotesItems o respaldo con las guardadas) ----------
    function stubItems() {
        var list = (Q.items || []).slice();
        var T = Q.totals || { subtotal: 0, discount_total: 0, tax_total: 0, isr_retention_total: 0, total: 0 };
        var lines = function () {
            return list.map(function (l, i) {
                return { uid: 'S' + i, pos: (i + 1) * 10, product_id: l.product_id, service_page_id: l.service_page_id, sku: l.product_sku || '', name: l.product_name,
                    qty: l.quantity, price: l.unit_price, disc: l.discount_percent, lead: l.delivery_time || '', kind: l.type, unit: l.unit, category: l.category, line_total: l.line_total,
                    delivery_date: l.delivery_date || '', warehouse_id: l.warehouse_id || null };
            });
        };
        return {
            stub: true,
            getItems: function () {
                return list.map(function (l) {
                    return { product_id: l.product_id, service_page_id: l.service_page_id, product_name: l.product_name, product_sku: l.product_sku,
                        quantity: l.quantity, unit_price: l.unit_price, discount_percent: l.discount_percent, tax_percent: l.tax_percent,
                        line_total: l.line_total, notes: l.notes, delivery_time: l.delivery_time, delivery_date: l.delivery_date || '', warehouse_id: l.warehouse_id || '' };
                });
            },
            getTotals: function () { return T; },
            getLines: lines,
            setHeader: function () {}, addLine: function () { status('Las partidas no están disponibles en esta pantalla.', 'warn'); return null; },
            updateLine: function () { return false; }, removeLine: function () { return false; }, findLine: function () { return null; },
            validate: function () { return []; }, onChange: function () {}, focus: function () {}, setEditable: function () {},
            productIds: function () { var s = {}; return list.filter(function (l) { return l.product_id && !s[l.product_id] && (s[l.product_id] = 1); }).map(function (l) { return l.product_id; }); },
            count: function () { return list.length; }
        };
    }
    function lines() { return items.getLines ? items.getLines() : []; }
    function totals() {
        var t = items.getTotals() || {};
        return { subtotal: Number(t.subtotal) || 0, discount_total: Number(t.discount_total) || 0, tax_total: Number(t.tax_total) || 0,
            isr_retention_total: Number(t.isr_retention_total) || 0, total: Number(t.total) || 0 };
    }
    /** Almacén de la cabecera: {id, code} o null. La clave (QRO, MTY…) viene en la fila del F4 o al inicio de su etiqueta. */
    function headerWarehouse() {
        var r = f4Row('warehouse_id');
        if (!r) return null;
        var w = Q.warehouse && String(Q.warehouse.id) === String(r.id) ? Q.warehouse : null;
        var code = r.code || (w && w.code) || String(r.label || '').split(' · ')[0];
        return { id: parseInt(r.id, 10) || null, code: code || '' };
    }
    function techIds() { return window.QuoteTechs ? window.QuoteTechs.ids() : (Q.service_technician_ids || []).map(Number); }
    function pushHeader(force) {
        var wh = headerWarehouse();
        var h = { currency: get('currency') || 'MXN', exchangeRate: get('exchange_rate'), taxRate: get('tax_rate'), isrRate: get('isr_retention_rate') || 0,
            discountPercent: get('discount_percent') || 0, generalLead: generalLead(), warehouse_id: wh ? wh.id : null, warehouse_code: wh ? wh.code : '' };
        var k = JSON.stringify(h);
        if (!force && k === headerKey) return;
        headerKey = k;
        items.setHeader(h);
    }

    // ---------- payload ----------
    function termApplies() {
        var ls = lines();
        if (!ls.length) return { product: true, service: true };
        return {
            product: ls.some(function (l) { return l.product_id || l.kind === 'producto'; }),
            service: ls.some(function (l) { return l.service_page_id || l.kind === 'servicio'; })
        };
    }
    function collect() {
        var o = {};
        var fd = new FormData(form);
        fd.forEach(function (v, k) {
            if (k.charAt(0) === '_') return;
            if (k.slice(-2) === '[]') { k = k.slice(0, -2); (o[k] = o[k] || []).push(v); } else o[k] = typeof v === 'string' ? v.trim() : v;
        });
        return o;
    }
    function payload() {
        var o = collect();
        var T = totals();
        o.currency = o.currency || 'MXN';
        o.exchange_rate = num(o.exchange_rate) || (o.currency === 'USD' ? '' : (DOC.defaults.exchange_rate || 1));
        o.tax_rate = num(o.tax_rate) != null ? num(o.tax_rate) : DOC.defaults.tax_rate;
        var dg = num(o.discount_percent);
        o.discount_percent = dg == null ? '' : dg;
        o.discount_total = dg ? r2(T.discount_total) : 0;
        o.isr_retention_rate = num(o.isr_retention_rate) || 0;
        o.guest_rfc = (o.guest_rfc || '').toUpperCase();
        if (!o.guest_name) { var c = f4Row('customer_id'); o.guest_name = c ? c.label : ''; }
        o.items_json = JSON.stringify(items.getItems());
        o.terms_present = 1;
        o.term_ids = (o.term_ids || []).map(function (x) { return parseInt(x, 10); });
        if (isCreate) { if (get('_deal_mode') !== 'link') o.deal_id = ''; } else delete o.deal_id;
        if (get('_proj_mode') !== 'link') o.project_id = '';
        if (o.shipping_method !== 'paqueteria') o.shipping_carrier = '';
        o.warehouse_id = parseInt(o.warehouse_id, 10) || '';
        o.quote_origin_id = parseInt(o.quote_origin_id, 10) || '';
        o.service_technician_ids = techIds();
        o.technician_user_id = o.service_technician_ids.length ? o.service_technician_ids[0] : '';
        if (!isCreate && expected) o.expected_updated_at = expected;
        return o;
    }
    function snapshot() { var o = payload(); delete o.expected_updated_at; return o; }
    function isDirty() { return baseline !== null && JSON.stringify(snapshot()) !== baseline; }
    function changedFields() {
        if (!baseObj) return [];
        var cur = snapshot();
        return Object.keys(FIELD_LBL).filter(function (k) { return JSON.stringify(cur[k] == null ? '' : cur[k]) !== JSON.stringify(baseObj[k] == null ? '' : baseObj[k]); })
            .map(function (k) { return FIELD_LBL[k]; });
    }
    function resetBaseline() { baseObj = snapshot(); baseline = JSON.stringify(baseObj); }

    // ---------- validación ----------
    function validate(kind) {
        var E = [];
        function add(field, tab, msg) { E.push({ field: field, tab: tab, msg: msg }); }
        var v = function (n) { return get(n); };
        if (!v('customer_id')) add('customer_id', 'line', 'Elige el cliente de la cotización.');
        var cur = v('currency') || 'MXN';
        var fx = num(v('exchange_rate'));
        if (cur === 'USD' && !(fx > 0)) add('exchange_rate', 'condiciones', 'Con USD escribe el tipo de cambio (MXN por dólar).');
        var iva = num(v('tax_rate'));
        if (iva == null || iva < 0 || iva > 100) add('tax_rate', 'condiciones', 'El IVA va de 0 a 100 %.');
        var dg = num(v('discount_percent'));
        if (v('discount_percent') !== '' && (dg == null || dg < 0 || dg > 30)) add('discount_percent', 'condiciones', 'El descuento global va de 0 a 30 %.');
        var adv = num(v('advance_percent'));
        if (v('advance_percent') !== '' && (adv == null || adv < 0 || adv > 100)) add('advance_percent', 'cxc', 'El anticipo va de 0 a 100 %.');
        var cd = num(v('credit_days'));
        if (v('credit_days') !== '' && (cd == null || cd < 0 || cd > 365 || Math.round(cd) !== cd)) add('credit_days', 'cxc', 'Los días de crédito van de 0 a 365.');
        var zip = v('fiscal_zip');
        if (zip && !/^\d{5}$/.test(zip)) add('fiscal_zip', 'facturacion', 'El código postal fiscal debe tener 5 dígitos.');
        var rfc = v('guest_rfc').toUpperCase();
        if (rfc && !RFC_RE.test(rfc)) add('guest_rfc', 'facturacion', 'El RFC no tiene formato válido: 12 caracteres para persona moral, 13 para persona física.');
        var sc = v('shipping_cost');
        if (sc !== '' && (num(sc) == null || num(sc) < 0)) add('shipping_cost', 'envio', 'Escribe el costo de envío (0 si va incluido).');
        var dlv = v('delivery_date');
        if (dlv && dlv < today() && dlv !== (Q.delivery_date || '') && Q.status !== 'accepted') add('delivery_date', 'condiciones', 'La entrega general (' + dtxt(dlv) + ') ya pasó; elige hoy o una fecha posterior.');
        if (!items.count()) add('items', 'items', 'Agrega al menos una partida: escribe un material en la primera fila vacía.');
        if (kind === 'send') {
            var vu = v('valid_until');
            if (!vu) add('valid_until', 'line', 'Indica hasta cuándo es válida la cotización.');
            else if (vu < today() && Q.status !== 'accepted') add('valid_until', 'line', 'La vigencia ya pasó (' + dtxt(vu) + '); elige una fecha futura.');
            if (!v('payment_terms')) add('payment_terms', 'condiciones', 'Elige la forma de pago que verá el cliente (F4).');
            var anyTerm = $$('#fld-terms input[type="checkbox"]', form).filter(function (c) { return !c.disabled; });
            if (anyTerm.length && !anyTerm.some(function (c) { return c.checked; })) add('terms', 'condiciones', 'Marca al menos un término y condición.');
            if (v('shipping_method') && v('shipping_method') !== 'almacen' && sc === '') add('shipping_cost', 'envio', 'Escribe el costo de envío (0 si va incluido).');
            if (items.count()) items.validate().forEach(function (m) { add('items', 'items', m); });
        }
        return E;
    }
    /** Avisos del CFDI: nunca bloquean (decisión D1). */
    function cfdiWarnings() {
        var W = [];
        var rfc = get('guest_rfc').toUpperCase();
        if (!rfc) W.push('Falta el RFC del cliente: no se podrá facturar. Captúralo o usa XAXX010101000 (público en general).');
        if (!get('tax_regime')) W.push('Elige el régimen fiscal del receptor; el CFDI 4.0 lo exige.');
        if (!get('cfdi_use')) W.push('Elige el uso de CFDI.');
        if (!get('fiscal_zip')) W.push('Falta el código postal fiscal.');
        if (get('sat_payment_method') === 'PPD' && get('sat_payment_form') && get('sat_payment_form') !== '99') W.push('Con método PPD la forma de pago debe ser «99 · Por definir».');
        return W;
    }

    function fieldWraps(field) {
        if (field === 'valid_until') return $$('#fld-valid_until, #fld-valid_until2', form);
        if (field === 'terms') return $$('#fld-terms', form);
        var w = form.querySelector('#fld-' + field);
        return w ? [w] : [];
    }
    function clearMarks() {
        $$('.is-invalid', form).forEach(function (w) { w.classList.remove('is-invalid'); });
        $$('.qd-msg', form).forEach(function (m) { m.remove(); });
        var le = $('#qdLineErr'); if (le) { le.hidden = true; le.textContent = ''; }
        $$('[data-qd-tab] [data-err]', form).forEach(function (b) { b.hidden = true; });
    }
    function markErrors(E) {
        clearMarks();
        var byTab = {}, lineMsgs = [];
        E.forEach(function (e) {
            byTab[e.tab] = (byTab[e.tab] || 0) + 1;
            if (e.tab === 'line') lineMsgs.push(e.msg);
            fieldWraps(e.field).forEach(function (w) {
                w.classList.add('is-invalid');
                if (e.tab !== 'line' && !w.querySelector('.qd-msg')) {
                    var m = document.createElement('span');
                    m.className = 'qd-msg'; m.textContent = e.msg; m.title = e.msg;
                    w.appendChild(m);
                }
            });
        });
        var le = $('#qdLineErr');
        if (le && lineMsgs.length) { le.textContent = lineMsgs.join(' · '); le.hidden = false; }
        Object.keys(byTab).forEach(function (t) {
            var b = form.querySelector('[data-qd-tab="' + t + '"] [data-err]');
            if (b) { b.textContent = byTab[t]; b.hidden = false; }
        });
    }
    function banner(tone, html, actions) {
        var b = $('#qdBanner');
        if (!b) return;
        if (!html) { b.hidden = true; b.innerHTML = ''; return; }
        b.setAttribute('data-tone', tone);
        b.innerHTML = '<span class="qd-banner__txt">' + html + '</span>';
        (actions || []).forEach(function (a) {
            var x = document.createElement('button');
            x.type = 'button'; x.className = 'qd-banner__act'; x.textContent = a.label;
            x.addEventListener('click', a.onClick);
            b.appendChild(x);
        });
        var close = document.createElement('button');
        close.type = 'button'; close.className = 'qd-banner__x'; close.setAttribute('aria-label', 'Cerrar aviso'); close.innerHTML = '&times;';
        close.addEventListener('click', function () { banner(); });
        b.appendChild(close);
        b.hidden = false;
    }
    function showErrors(E, verb) {
        lastErrors = E; errIdx = 0;
        markErrors(E);
        if (!E.length) { banner(); return; }
        var zones = [];
        E.forEach(function (e) { var z = TAB_NAMES[e.tab] || e.tab; if (zones.indexOf(z) < 0) zones.push(z); });
        var head = verb || 'No se guardó';
        var txt = E.length === 1
            ? '<b>' + esc(head) + ':</b> 1 error en ' + esc(zones[0]) + ' — ' + esc(E[0].msg)
            : '<b>' + esc(head) + ':</b> ' + E.length + ' errores en ' + esc(joinY(zones)) + '. Guardar revisa cabecera, rejilla y posiciones.';
        var acts = [{ label: 'Ir al error →', onClick: function () { goError(0); } }];
        if (E.length > 1) acts.push({ label: 'Siguiente · 1 de ' + E.length, onClick: function (ev) { errIdx = (errIdx + 1) % lastErrors.length; goError(errIdx); ev.target.textContent = 'Siguiente · ' + (errIdx + 1) + ' de ' + lastErrors.length; } });
        banner('bad', txt, acts);
        status(head + ': ' + E.length + (E.length === 1 ? ' error' : ' errores') + ' · ' + E[0].msg, 'bad', { actions: [{ label: 'Ir al error →', onClick: function () { goError(0); } }] });
    }
    function goError(i) {
        var e = lastErrors[i];
        if (!e) return;
        errIdx = i;
        status('Error ' + (i + 1) + ' de ' + lastErrors.length + ' · ' + (TAB_NAMES[e.tab] || '') + ': ' + e.msg, 'bad');
        if (e.tab === 'items') { items.focus(); return; }
        if (e.tab !== 'line') { unfoldHead(); showTab(e.tab); }
        var w = fieldWraps(e.field)[0];
        if (!w) return;
        var f = w.querySelector('input:not([type="hidden"]):not([disabled]), textarea, [data-f4-display], [data-dp-display]');
        if (f) try { f.focus(); } catch (x) {}
        if (w.scrollIntoView) w.scrollIntoView({ block: 'nearest' });
        w.classList.add('is-flash');
        setTimeout(function () { w.classList.remove('is-flash'); }, 1600);
    }

    // ---------- pestañas ----------
    function showTab(key) {
        if (!form.querySelector('[data-qd-panel="' + key + '"]')) return;
        currentTab = key;
        $$('[data-qd-tab]', form).forEach(function (t) {
            var on = t.getAttribute('data-qd-tab') === key;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            if (on && t.scrollIntoView) t.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        });
        $$('[data-qd-panel]', form).forEach(function (p) { p.hidden = p.getAttribute('data-qd-panel') !== key; });
        try { var u = new URL(window.location.href); u.searchParams.set('cab', key); history.replaceState(history.state, '', u.toString()); } catch (e) {}
        if (window.QuoteTechs) window.QuoteTechs.onTab(key);
        if (key === 'pedido') loadAvailability(true);
        // Documentos: partidas al 60 % y la columna Descargas + PDF al 40 %.
        var docs = key === 'documentos', row = $('#qdItemsRow'), side = $('#qdDocSide');
        if (row) row.classList.toggle('is-docs', docs);
        if (side) side.hidden = !docs;
        if (docs) { var fr = $('#qdPdfThumb'); if (fr && !fr.getAttribute('src')) fr.setAttribute('src', fr.getAttribute('data-src')); }
    }
    function unfoldHead() { var b = $('#qdHeadToggle'); if (b && b.getAttribute('aria-expanded') === 'false') toggleHead(); }
    function toggleHead() {
        var b = $('#qdHeadToggle');
        var open = b.getAttribute('aria-expanded') !== 'true';
        b.setAttribute('aria-expanded', open ? 'true' : 'false');
        var lbl = open ? 'Plegar cabecera' : 'Desplegar cabecera';
        b.setAttribute('aria-label', lbl); b.title = lbl;
        $('#qdHead').classList.toggle('is-folded', !open);
        $('#qdFolded').hidden = open;
    }

    // ---------- cliente y su contexto ----------
    function customerUi(c) {
        var chip = $('#qdRfcChip');
        if (chip) { chip.textContent = c ? (c.rfc || 'Sin RFC') : 'Sin RFC'; chip.classList.toggle('is-bad', !(c && c.rfc)); chip.hidden = !c; }
        var raz = $('#qdRazon');
        if (raz) {
            var name = c ? String(c.company || c.label || '').replace(/\s*,?\s*(S\.?A\.?\s*DE\s*C\.?V\.?|S\.?\s*DE\s*R\.?L\.?(\s*DE\s*C\.?V\.?)?|A\.?C\.?)\s*$/i, '').toUpperCase() : '—';
            raz.innerHTML = '<b>' + esc(name || '—') + '</b>';
        }
        var per = $('#qdPersona');
        if (per) { var tp = String((c && c.tipo_persona) || '').toLowerCase(); per.textContent = tp === 'moral' ? 'Persona moral' : (tp.indexOf('sica') > -1 ? 'Persona física' : '—'); }
        var params = c ? { customer_id: c.id } : {};
        ['contact_id', 'shipping_address_id', 'service_address_id', 'deal_id', 'project_id'].forEach(function (n) { f4Params(n, params); });
    }
    function contactUi() {
        var c = f4Row('contact_id');
        var cc = ctx && c ? (ctx.contacts || []).filter(function (x) { return String(x.id) === String(c.id); })[0] : null;
        var cust = f4Row('customer_id');
        var card = $('#qdContactCard');
        var name = c ? c.label : (cust ? (get('guest_name') || cust.label) : '—');
        var email = (cc && cc.email) || (!c && ctx && ctx.customer ? ctx.customer.email : '') || get('guest_email');
        var phone = (cc && cc.phone) || (!c && ctx && ctx.customer ? ctx.customer.phone : '') || get('guest_phone');
        if (card) {
            var set = function (k, t) { var e = card.querySelector('[data-k="' + k + '"]'); if (e) e.textContent = t || '—'; };
            set('name', name); set('position', cc ? cc.position : ''); set('email', email); set('phone', phone);
        }
    }
    function onCustomer(row, userAction) {
        customerUi(row);
        if (userAction) {
            ['contact_id', 'shipping_address_id', 'service_address_id', 'deal_id', 'project_id'].forEach(function (n) { f4Set(n, null, true); });
            setInput('guest_rfc', row ? (row.rfc || '') : '');
            setInput('guest_company', row ? (row.company || '') : '');
            setInput('guest_name', row ? (row.name || row.label || '') : '');
            setInput('guest_email', row ? (row.email || '') : '');
            setInput('guest_phone', row ? (row.phone || '') : '');
            ctx = null;
            if (row) status('Cliente: ' + row.label + ' · se copiaron su RFC y sus datos de contacto; revisa Facturación y Cuentas por cobrar', 'ok', { timeout: 6000 });
        }
        if (row) loadContext(row.id, !userAction); else { paintCredit(); contactUi(); refresh(); }
    }
    function loadContext(id, initial) {
        if (!U.customerContext) return;
        SAP.fetchJson(U.customerContext.replace('__ID__', id)).then(function (r) {
            if (!r.ok || !r.data) return;
            if (String(get('customer_id')) !== String(id)) return; // cambió mientras cargaba
            ctx = r.data;
            var addrs = ctx.addresses || [];
            // Etiquetas de las direcciones guardadas (el documento trae solo el id).
            ['shipping_address_id', 'service_address_id'].forEach(function (n) {
                var row = f4Row(n);
                if (!row) return;
                var a = addrs.filter(function (x) { return String(x.id) === String(row.id); })[0];
                if (a) f4Set(n, { id: a.id, label: a.label }, true);
            });
            if (!initial) {
                var cs = ctx.contacts || [];
                var prim = cs.filter(function (c) { return c.is_primary; })[0] || cs[0];
                if (prim && !get('contact_id')) { f4Set('contact_id', { id: prim.id, label: prim.label }, true); onContact(); }
                var def = addrs.filter(function (a) { return a.is_default; })[0] || addrs[0];
                if (def) {
                    if (!get('shipping_address_id')) f4Set('shipping_address_id', { id: def.id, label: def.label }, true);
                    if (!get('service_address_id')) f4Set('service_address_id', { id: def.id, label: def.label }, true);
                    if (!get('fiscal_zip') && def.postal_code && /^\d{5}$/.test(def.postal_code)) setInput('fiscal_zip', def.postal_code);
                }
                var R = ctx.receivables || {};
                if (R.credit_days != null) setInput('credit_days', R.credit_days);
                if (isCreate && (ctx.deals || []).length && !get('deal_id')) {
                    var d = ctx.deals[0];
                    f4Set('deal_id', { id: d.id, label: d.label }, true);
                    setRadio('_deal_mode', 'link');
                }
            }
            paintCredit();
            contactUi();
            refresh();
        });
    }
    function onContact() {
        var c = f4Row('contact_id');
        var cc = ctx && c ? (ctx.contacts || []).filter(function (x) { return String(x.id) === String(c.id); })[0] : null;
        var cust = (ctx && ctx.customer) || f4Row('customer_id') || {};
        setInput('guest_name', c ? c.label : (cust.name || cust.label || ''));
        setInput('guest_email', (cc && cc.email) || cust.email || '');
        setInput('guest_phone', (cc && cc.phone) || cust.phone || '');
        contactUi();
    }

    // ---------- Cuentas por cobrar ----------
    function paintCredit() {
        var box = $('#qdCredit');
        var icon = $('#qdCreditIcon');
        if (!box) return;
        var k = function (n) { return box.querySelector('[data-k="' + n + '"]'); };
        var R = ctx && ctx.receivables;
        if (!R) {
            k('days').textContent = '—'; k('balance').textContent = '—'; k('overdue').textContent = '—'; k('overdueSub').textContent = '—';
            k('aging').innerHTML = '';
            k('msg').textContent = get('customer_id') ? 'Cargando el saldo del cliente…' : 'Elige el cliente para ver su saldo.';
            if (icon) icon.hidden = true;
            return;
        }
        var A = R.aging || {};
        var over = (Number(A.d30) || 0) + (Number(A.d60) || 0) + (Number(A.d90) || 0) + (Number(A.over90) || 0);
        k('days').textContent = R.credit_days != null ? R.credit_days + ' días' : 'Contado';
        k('balance').textContent = money(R.balance);
        k('overdue').textContent = money(over);
        k('overdueSub').textContent = over > 0 ? 'con atraso' : 'Sin saldo vencido';
        box.querySelector('.qd-kpi:nth-child(3)').classList.toggle('is-bad', over > 0);
        var buckets = [['current', 'Corriente'], ['d30', '1 a 30 días'], ['d60', '31 a 60'], ['d90', '61 a 90'], ['over90', 'Más de 90']];
        var max = Math.max.apply(null, buckets.map(function (b) { return Number(A[b[0]]) || 0; }).concat([1]));
        k('aging').innerHTML = buckets.map(function (b, i) {
            var v = Number(A[b[0]]) || 0;
            return '<div class="qd-age' + (i && v > 0 ? ' is-late' : '') + '"><span>' + esc(b[1]) + '</span><i style="width:' + Math.round(v / max * 100) + '%"></i><b>' + esc(money(v)) + '</b></div>';
        }).join('');
        k('msg').textContent = over > 0 ? 'El cliente tiene ' + money(over) + ' vencido. Finanzas puede retener la requisición hasta regularizar.'
            : (R.balance > 0 ? 'Al corriente · saldo por cobrar ' + money(R.balance) + '.' : 'Sin saldo por cobrar.');
        k('msg').classList.toggle('is-bad', over > 0);
        if (icon) {
            icon.hidden = false;
            icon.classList.toggle('is-bad', over > 0);
            var last = (R.open || []).slice(0, 3).map(function (o) { return o.number + ' ' + money(o.balance, o.currency); }).join(', ');
            icon.title = (over > 0 ? money(over) + ' vencido' : 'Al corriente') + ' · Saldo por cobrar ' + money(R.balance) +
                (R.credit_days != null ? ' · ' + R.credit_days + ' días' : ' · contado') + (last ? ' · Abiertas: ' + last : '') + ' (detalle en la pestaña Cuentas por cobrar)';
        }
    }
    function paintCxcPlan() {
        var tb = $('#qdCxcPlan tbody');
        if (!tb) return;
        var T = totals();
        var cur = get('currency') || 'MXN';
        var fx = cur === 'USD' ? (num(get('exchange_rate')) || 0) : 1;
        var total = r2(T.total * fx);
        var adv = Math.max(0, Math.min(100, num(get('advance_percent')) || 0));
        var days = num(get('credit_days')) || 0;
        var st = (Q.sales_orders || []).length ? 'Ver Finanzas' : 'Se generará';
        var rows = [];
        if (adv > 0) rows.push(['Anticipo ' + adv + ' %', 'Al aceptar la cotización', 'Contado', r2(total * adv / 100)]);
        if (adv < 100) rows.push([(adv > 0 ? 'Saldo ' + (100 - adv) + ' %' : 'Total'), 'Al confirmar la entrega', days ? 'Entrega + ' + days + ' días' : 'Contado', r2(total * (100 - adv) / 100)]);
        tb.innerHTML = rows.map(function (r) {
            return '<tr><td>' + esc(r[0]) + '</td><td>' + esc(r[1]) + '</td><td>' + esc(r[2]) + '</td><td class="qd-r qd-mono">' + esc(money(r[3])) + '</td><td><span class="qd-chip" data-tone="neu"><span class="qd-chip__dot"></span>' + esc(st) + '</span></td></tr>';
        }).join('');
        $('#qdCxcPlan [data-k="total"]').textContent = money(total);
        var echo = $('#qdPayEcho');
        if (echo) echo.textContent = get('payment_terms') ? 'Forma de pago para el cliente: «' + get('payment_terms') + '»' : 'Sin forma de pago para el cliente (Condiciones comerciales).';
    }

    // ---------- Envío ----------
    function shipUi() {
        var m = get('shipping_method');
        $$('#qd-panel-envio [data-show-when]', form).forEach(function (e) { e.hidden = e.getAttribute('data-show-when') !== m; });
        $$('#qd-panel-envio [data-hide-when]', form).forEach(function (e) { e.hidden = e.getAttribute('data-hide-when') === m; });
        var s = $('#qdShipSummary');
        if (s) {
            var lab = ((DOC.catalogs.shipping_methods || []).filter(function (x) { return x.id === m; })[0] || {}).label || 'Sin método';
            var cost = num(get('shipping_cost'));
            var addr = f4Row('shipping_address_id');
            s.textContent = 'RESUMEN · ' + lab + (m === 'almacen' ? '' : (' · ' + (cost ? money(cost) + ' MXN' : 'sin costo') + (addr ? ' · ' + addr.label : '')));
        }
    }
    // Partida automática del envío: SKU «ENVIO» (18 dic 2026, antes «FLETE»; las cotizaciones viejas con FLETE se siguen reconociendo).
    function fleteUid() { return items.findLine ? items.findLine(function (l) { var k = String(l.sku || '').toUpperCase(); return k === 'ENVIO' || k === 'FLETE'; }) : null; }
    function envioName() {
        var m = get('shipping_method');
        var lab = ((DOC.catalogs.shipping_methods || []).filter(function (x) { return x.id === m; })[0] || {}).label;
        return lab ? 'Envío (' + lab + ')' : 'Envío';
    }
    function syncFlete(on) {
        var uid = fleteUid();
        var cost = num(get('shipping_cost')) || 0;
        if (on && !uid) items.addLine({ sku: 'ENVIO', name: envioName(), qty: 1, price: cost, kind: 'cargo' });
        else if (on && uid) items.updateLine(uid, { price: cost, name: envioName() });
        else if (!on && uid) items.removeLine(uid);
    }

    // ---------- Pedido: disponibilidad ----------
    // Columnas y textos de Cotizacion-crear.dc.html (ORD_H). Cada encabezado lleva su globo de ayuda.
    var AVAIL_H = [
        ['SKU', '', 'Clave del material en el catálogo'],
        ['Producto', '', 'Descripción del material de la posición'],
        ['Cant.', 'r', 'Cantidad cotizada de la posición'],
        ['Dispon.', 'r', 'Libre utilización: existencia que se puede surtir hoy en el almacén de la posición'],
        ['Reserva', 'r', 'Piezas que se apartan para esta cotización al aceptarla: lo menor entre necesidad y libre utilización'],
        ['Calidad', 'r', 'Existencia en inspección de calidad: está en almacén pero todavía no se puede surtir'],
        ['Bloqueado', 'r', 'Existencia bloqueada (dañada, en reclamo o apartada para otra requisición): no se puede surtir'],
        ['Necesidad', 'r', 'Piezas que faltan por entregar de la posición: cantidad menos lo ya entregado'],
        ['Situación', '', 'Libre utilización: la libre alcanza · Revisar con almacén: calidad + bloqueado + necesidad superan la libre · Sin inventario: la libre no alcanza y el MRP genera la compra'],
        ['Fecha entrega', '', 'Fecha de entrega de la posición; vacía toma el tiempo de entrega general de Condiciones']
    ];
    var SIT_TONE = { bad: ['#b91c1c', '#fde8e8'], warn: ['#a16207', '#fef3c7'], ok: ['#15803d', '#e6f4ea'] };
    function availHead() {
        return '<tr>' + AVAIL_H.map(function (h, i) {
            var side = i < AVAIL_H.length / 2 ? 'tl' : 'tr';
            return '<th class="' + (h[1] === 'r' ? 'qd-r' : '') + '"><span class="qd-ghw" tabindex="0" aria-description="' + esc(h[2]) + '"><span class="qd-ghw__l">' + esc(h[0]) +
                '</span><span class="qd-ghtip ' + side + '" role="tooltip">' + esc(h[2]) + '</span></span></th>';
        }).join('') + '</tr>';
    }
    /** by_warehouse[wid]: número (formato anterior = libre) u objeto {free, reserved, quality, blocked}. */
    function whStock(s, wid) {
        var v = s && s.by_warehouse ? s.by_warehouse[wid] : null;
        if (v == null) return { free: 0, reserved: 0, quality: 0, blocked: 0, none: true };
        if (typeof v === 'object') return { free: Number(v.free) || 0, reserved: Number(v.reserved) || 0, quality: Number(v.quality) || 0, blocked: Number(v.blocked) || 0 };
        return { free: Number(v) || 0, reserved: 0, quality: 0, blocked: 0 };
    }
    function whTag(w) { return w ? (w.code || String(w.name || '').replace(/[^A-Za-z]/g, '').slice(0, 3).toUpperCase() || ('#' + w.id)) : ''; }
    /** Situación de la línea (contrato): 1) libre < necesidad → Sin inventario; 2) calidad + bloqueado + necesidad > libre → Revisar; 3) Libre utilización. */
    function situation(av, qc, qb, need, W, catalog) {
        if (av < need) return ['Sin inventario', 'bad', 'Libre ' + av + ' < necesidad ' + need + ' en ' + W + (catalog ? ' · MRP generará orden de compra al aceptar' : ' · línea libre: compra directa')];
        if (qc + qb + need > av) return ['Revisar con almacén', 'warn', 'Calidad ' + qc + ' + bloqueado ' + qb + ' + necesidad ' + need + ' > libre ' + av + ' en ' + W + ' · confirma con almacén antes de reservar'];
        return ['Libre utilización', 'ok', 'Libre ' + av + ' ≥ necesidad ' + need + ' en ' + W + ' · se surte de almacén'];
    }
    function lineWarehouseId(l) {
        var hw = headerWarehouse();
        return l.warehouse_id || l.warehouseId || (hw && hw.id) || null;
    }
    function loadAvailability(now) {
        clearTimeout(availTimer);
        if (currentTab !== 'pedido') return;
        availTimer = setTimeout(function () {
            var ids = items.productIds();
            var tbl = $('#qdAvail');
            var chip = $('#qdAvailChip');
            var ot = $('#qdOrderText');
            var ls = lines();
            var svc = ls.filter(function (l) { return l.kind === 'servicio' || l.service_page_id; }).length;
            if (ot) ot.textContent = ids.length
                ? 'Al aceptar, las partidas con producto generan la requisición.' + (svc ? ' ' + svc + (svc === 1 ? ' servicio no entra' : ' servicios no entran') + ' a la requisición: van a Servicio técnico.' : '')
                : 'Sin partidas de producto: al aceptar no se generará requisición.';
            if (!ids.length) {
                tbl.querySelector('thead').innerHTML = '';
                tbl.querySelector('tbody').innerHTML = '<tr><td class="qd-muted">Sin partidas de producto: al aceptar no se generará requisición.</td></tr>';
                chip.setAttribute('data-tone', 'neu'); chip.querySelector('[data-text]').textContent = 'Sin productos';
                availKey = '';
                return;
            }
            var key = ids.join(',') + '|' + ls.map(function (l) { return l.product_id + ':' + l.qty + ':' + (lineWarehouseId(l) || '') + ':' + (l.delivery_date || l.lead || ''); }).join(',') + '|' + get('delivery_date');
            if (key === availKey && !now) return;
            availKey = key;
            var qs = ids.map(function (id) { return 'product_ids[]=' + encodeURIComponent(id); }).join('&');
            SAP.fetchJson(U.availability + (U.availability.indexOf('?') > -1 ? '&' : '?') + qs).then(function (r) {
                if (!r.ok || !r.data) return;
                var W = r.data.warehouses || [], S = r.data.stock || {};
                var byId = {};
                W.forEach(function (w) { byId[w.id] = w; });
                var general = generalLead();
                var short = 0, review = 0;
                var body = ls.filter(function (l) { return l.product_id; }).map(function (l) {
                    var s = S[l.product_id] || { total: 0, by_warehouse: {} };
                    var wid = lineWarehouseId(l);
                    var w = (wid && byId[wid]) || W[0] || null;
                    var tag = whTag(w) || '—';
                    var st = w ? whStock(s, w.id) : { free: 0, reserved: 0, quality: 0, blocked: 0, none: true };
                    var qty = Number(l.qty) || 0;
                    var dl = Number(l.delivered) || 0; // entregado: 0 mientras no haya dato por posición
                    var need = Math.max(0, qty - dl);
                    var av = st.free, qc = st.quality, qb = st.blocked;
                    var res = Math.min(need, av);
                    var sit = situation(av, qc, qb, need, tag, true);
                    if (sit[1] === 'bad') short++; else if (sit[1] === 'warn') review++;
                    var others = W.filter(function (x) { return !w || x.id !== w.id; }).map(function (x) { return whTag(x) + ' ' + whStock(s, x.id).free; }).join(' · ');
                    var avTip = 'Libre en ' + tag + ': ' + av + (st.reserved ? ' · reservado ' + st.reserved : '') + (others ? ' · otros: ' + others : '') + ' · total ' + (Number(s.total) || 0);
                    var lead = l.delivery_date ? dtxt(l.delivery_date) : (l.lead ? l.lead : (general ? general + ' (gral.)' : '—'));
                    var tone = SIT_TONE[sit[1]];
                    return '<tr' + (sit[1] === 'bad' ? ' class="is-short"' : '') + '><td class="qd-mono">' + esc(l.sku || '—') + '</td><td title="' + esc(l.name) + '">' + esc(l.name) + '</td>' +
                        '<td class="qd-r">' + esc(qty) + '</td>' +
                        '<td class="qd-r" title="' + esc(avTip) + '">' + esc(av) + ' <span class="qd-whtag">' + esc(tag) + '</span></td>' +
                        '<td class="qd-r">' + esc(res) + '</td>' +
                        '<td class="qd-r" style="color:' + (qc ? '#a16207' : '#9ca3af') + '">' + (qc ? esc(qc) : '0') + '</td>' +
                        '<td class="qd-r" style="color:' + (qb ? '#b91c1c' : '#9ca3af') + '">' + (qb ? esc(qb) : '0') + '</td>' +
                        '<td class="qd-r"><b style="color:' + (need > av ? '#b91c1c' : '#17191c') + '">' + esc(need) + '</b></td>' +
                        '<td><span class="qd-sit" title="' + esc(sit[2]) + '" style="color:' + tone[0] + ';background:' + tone[1] + '">' + esc(sit[0]) + '</span></td>' +
                        '<td title="' + esc(lead) + '">' + esc(lead) + '</td></tr>';
                }).join('');
                tbl.querySelector('thead').innerHTML = availHead();
                tbl.querySelector('tbody').innerHTML = body;
                chip.setAttribute('data-tone', short ? 'bad' : (review ? 'warn' : 'ok'));
                chip.querySelector('[data-text]').textContent = short ? short + (short === 1 ? ' partida sin inventario' : ' partidas sin inventario') + (review ? ' · ' + review + ' por revisar' : '')
                    : (review ? review + (review === 1 ? ' partida por revisar con almacén' : ' partidas por revisar con almacén') : 'Sin faltantes');
                chip.title = 'Libre utilización contra la necesidad de cada posición en su almacén (o el de la cabecera); el faltante se pide al aceptar (MRP / compras).';
            });
        }, now ? 0 : 400);
    }

    // ---------- Servicio, términos, avance, status ----------
    function paintServices() {
        var ul = $('#qdSvcLines');
        if (!ul) return;
        var svc = lines().filter(function (l) { return l.kind === 'servicio' || l.service_page_id; });
        ul.innerHTML = svc.length ? svc.map(function (l) {
            return '<li><b>' + esc(l.name || 'Servicio') + '</b><span>cant. ' + esc(l.qty) + (l.delivery_date ? ' · ' + esc(dtxt(l.delivery_date)) : (l.lead ? ' · ' + esc(l.lead) : '')) + '</span><span class="qd-chip" data-tone="warn"><span class="qd-chip__dot"></span>Por programar</span></li>';
        }).join('') : '<li class="qd-muted">Esta cotización no incluye instalación, arranque ni mantenimiento. Si agregas una partida de servicio, aquí programas el servicio técnico.</li>';
        var c = form.querySelector('[data-qd-tab="servicio"] [data-count]');
        if (c) { c.textContent = svc.length; c.hidden = !svc.length; }
    }
    function paintTerms() {
        var ap = termApplies();
        var na = 0;
        $$('#fld-terms .qd-term', form).forEach(function (l) {
            var a = l.getAttribute('data-applies');
            var ok = a === 'both' || (a === 'product' && ap.product) || (a === 'service' && ap.service);
            l.classList.toggle('is-na', !ok);
            var cb = l.querySelector('input');
            if (!readonly) cb.disabled = !ok;
            if (!ok) na++;
        });
        var n = $('#qdTermsNote');
        if (n && !n.classList.contains('is-err')) n.textContent = na ? na + (na === 1 ? ' término no aplica' : ' términos no aplican') + ' a las partidas actuales y no se imprime' + (na === 1 ? '.' : 'n.') : 'Todos los términos aplican a las partidas actuales.';
    }
    function sections() {
        var S = [];
        var p1 = [];
        if (!get('customer_id')) p1.push('cliente');
        if (!get('valid_until')) p1.push('vigencia');
        S.push({ key: 'line', name: 'Cabecera (cliente y vigencia)', pending: p1 });
        S.push({ key: 'items', name: 'Partidas', pending: items.count() ? [] : ['al menos una partida'] });
        var p3 = [];
        if (!get('payment_terms')) p3.push('forma de pago');
        var tcs = $$('#fld-terms input[type="checkbox"]', form).filter(function (c) { return !c.closest('.qd-term').classList.contains('is-na'); });
        if (tcs.length && !tcs.some(function (c) { return c.checked; })) p3.push('términos');
        if (get('currency') === 'USD' && !(num(get('exchange_rate')) > 0)) p3.push('tipo de cambio');
        S.push({ key: 'condiciones', name: 'Condiciones comerciales', pending: p3 });
        var p4 = [];
        if (!get('guest_rfc')) p4.push('RFC');
        if (!get('tax_regime')) p4.push('régimen');
        if (!get('cfdi_use')) p4.push('uso CFDI');
        if (!/^\d{5}$/.test(get('fiscal_zip'))) p4.push('CP fiscal');
        S.push({ key: 'facturacion', name: 'Facturación (CFDI)', pending: p4 });
        var p5 = [];
        if (get('advance_percent') === '') p5.push('anticipo');
        if (get('credit_days') === '') p5.push('días de crédito');
        S.push({ key: 'cxc', name: 'Cuentas por cobrar', pending: p5 });
        return S;
    }
    function paintProgress(S) {
        var done = S.filter(function (s) { return !s.pending.length; }).length;
        var errTabs = {};
        lastErrors.forEach(function (e) { errTabs[e.tab] = 1; });
        S.forEach(function (s) {
            var seg = form.querySelector('.qd-prog__seg[data-sec="' + s.key + '"]');
            if (seg) {
                seg.setAttribute('data-state', errTabs[s.key] ? 'bad' : (s.pending.length ? 'pending' : 'ok'));
                seg.title = s.name + (s.pending.length ? ' · falta: ' + s.pending.join(', ') : ' · completa');
            }
            var tab = form.querySelector('[data-qd-tab="' + s.key + '"]');
            if (tab) {
                tab.querySelector('[data-done]').hidden = !!s.pending.length;
                var dot = tab.querySelector('[data-dot]');
                dot.hidden = !s.pending.length;
                dot.title = s.pending.length + (s.pending.length === 1 ? ' pendiente: ' : ' pendientes: ') + s.pending.join(', ');
            }
        });
        var n = $('#qdProgress [data-n]');
        if (n) n.textContent = done + ' de 5';
        return done;
    }
    function paintStatusTab(S, done, dirty) {
        var g = $('#qdStatusGeneral');
        if (g) {
            var ls = lines();
            var prod = ls.filter(function (l) { return l.product_id; }).length;
            var svc = ls.filter(function (l) { return l.kind === 'servicio' || l.service_page_id; }).length;
            var so = (Q.sales_orders || []).map(function (o) { return o.number + ' (' + (o.status_label || o.status) + ')'; }).join(', ');
            var rows = [
                ['Documento', isCreate ? 'Nueva · sin guardar' : (Q.status_label || Q.status) + (dirty ? ' · cambios sin guardar' : '')],
                ['Requisición', so || (prod ? 'No iniciada · se generará al aceptar' : 'Sin productos: no habrá requisición')],
                ['Servicio', svc ? svc + (svc === 1 ? ' servicio por programar' : ' servicios por programar') : 'Sin servicios en partidas'],
                ['Facturación', 'Se factura desde la requisición'],
                ['Integridad', done + ' de 5 secciones completas']
            ];
            g.innerHTML = rows.map(function (r) { return '<div class="qd-f"><span class="qd-f__l">' + esc(r[0]) + '</span><span class="qd-ro">' + esc(r[1]) + '</span></div>'; }).join('');
        }
        var s = $('#qdStatusSections');
        if (s) {
            s.innerHTML = S.map(function (x) {
                return '<button type="button" class="qd-secbtn" data-sec="' + x.key + '"><span class="qd-chip" data-tone="' + (x.pending.length ? 'warn' : 'ok') + '"><span class="qd-chip__dot"></span>' +
                    (x.pending.length ? 'Pendiente' : 'Completa') + '</span><b>' + esc(x.name) + '</b><span class="qd-muted">' + esc(x.pending.join(', ')) + '</span></button>';
            }).join('');
        }
    }
    function goSection(key) {
        if (key === 'items') { items.focus(); return; }
        if (key === 'line') { var d = $('#f4-customer_id-input'); if (d) d.focus(); return; }
        unfoldHead(); showTab(key);
    }

    // ---------- refresco general ----------
    function refresh() {
        if (!form) return;
        pushHeader();
        paintTerms();
        shipUi();
        paintServices();
        paintCxcPlan();
        var W = cfdiWarnings();
        var w = $('#qdCfdiWarn');
        if (w) { w.hidden = !W.length; w.textContent = W.length ? 'Aviso (no bloquea): ' + W.join(' · ') : ''; }
        var rs = $('#qdRfcStatus');
        if (rs) {
            var rfc = get('guest_rfc').toUpperCase();
            rs.textContent = !rfc ? 'Sin RFC: no se podrá timbrar la factura' : (rfc === 'XAXX010101000' ? 'RFC genérico · factura a público en general' : (RFC_RE.test(rfc) ? 'Formato correcto · falta validar contra el SAT' : 'Formato inválido'));
            rs.setAttribute('data-tone', !rfc || !RFC_RE.test(rfc) ? 'warn' : 'ok');
        }
        if (validated) {
            var E = validate(lastErrors.some(function (e) { return e.kind === 'send'; }) ? 'send' : 'draft');
            lastErrors = E; markErrors(E);
            if (!E.length) banner();
        }
        var S = sections();
        var done = paintProgress(S);
        var dirty = isDirty();
        if (baseline !== null && !readonly) {
            if (SAP.dirty && SAP.dirty.get() !== dirty) SAP.dirty.set(dirty);
            if (isEdit) {
                SAP.actions.setEnabled('save', dirty);
                SAP.actions.setEnabled('discard', dirty);
                var band = $('#qdEditBand');
                if (band) {
                    var ch = changedFields();
                    band.querySelector('[data-text]').textContent = dirty
                        ? ch.length + (ch.length === 1 ? ' cambio sin guardar: ' : ' cambios sin guardar: ') + ch.slice(0, 6).join(', ') + (ch.length > 6 ? '…' : '')
                        : 'Sin cambios: lo que edites aquí se guarda sobre ' + (Q.quote_number || 'la cotización') + '.';
                    band.querySelector('[data-count]').hidden = !dirty;
                    band.classList.toggle('is-dirty', dirty);
                }
                var chip = $('#qdStatusChip');
                if (chip) {
                    chip.querySelector('[data-text]').textContent = (Q.status_label || Q.status) + (dirty ? ' · editando' : '');
                    chip.setAttribute('data-tone', dirty ? 'warn' : (Q.status_tone || 'neu'));
                }
            }
        }
        paintStatusTab(S, done, dirty);
        var T = totals();
        var cur = get('currency') || 'MXN';
        if (SAP.statusMeta) SAP.statusMeta('Total ' + money(T.total, cur) + (cur === 'USD' && num(get('exchange_rate')) ? ' ≈ ' + money(T.total * num(get('exchange_rate'))) + ' MXN' : ''));
        if (currentTab === 'pedido') loadAvailability(false);
    }

    // ---------- guardar ----------
    function save(kind, opts) {
        opts = opts || {};
        if (busy || readonly) return Promise.resolve(false);
        validated = true;
        var E = validate(kind);
        E.forEach(function (e) { e.kind = kind; });
        showErrors(E);
        if (E.length) return Promise.resolve(false);
        if (isEdit && !isDirty() && kind !== 'send') {
            status('No hay cambios que guardar', 'info', { timeout: 4000 });
            return Promise.resolve(true);
        }
        busy = true;
        status('Guardando…', 'info');
        var body = payload();
        return SAP.fetchJson(isCreate ? U.store : U.update, { method: isCreate ? 'POST' : 'PUT', body: body }).then(function (r) {
            busy = false;
            return afterSave(r, kind, opts);
        }, function () {
            busy = false;
            banner('bad', '<b>No se guardó:</b> no se pudo conectar con el servidor. Revisa tu conexión e intenta de nuevo.');
            status('No se guardó: sin conexión con el servidor', 'bad');
            return false;
        });
    }
    function flash(msg, tone) { try { sessionStorage.setItem('qv2-flash', JSON.stringify({ msg: msg, tone: tone || 'ok' })); } catch (e) {} }
    function leave(url) { if (SAP.dirty) SAP.dirty.set(false); window.location.href = url; }
    function afterSave(r, kind, opts) {
        var d = r.data || {};
        if (r.status === 200 || r.status === 201) {
            expected = d.updated_at || expected;
            if (kind === 'send') {
                return sendEmail(d.id, d.quote_number, true).then(function (sent) {
                    if (!sent) flash(d.message + ' No se envió el correo: revisa el correo del cliente y usa «Enviar al cliente».', 'warn');
                    leave(d.redirect || d.edit_url);
                    return true;
                });
            }
            if (isCreate) {
                if (opts.stay) return true; // «¿Desea guardar los cambios?» → Sí: la barra navega a su destino
                flash(d.message + ' No se envió al cliente.');
                leave(d.edit_url || d.redirect);
                return true;
            }
            resetBaseline();
            validated = false;
            clearMarks(); lastErrors = [];
            banner('ok', '<b>' + esc(d.message || 'Cotización guardada.') + '</b> Cambios guardados · ' + esc(d.quote_number || '') + ' · ' + hhmm());
            status('Cambios guardados · ' + (d.quote_number || '') + ' · ' + hhmm(), 'ok');
            refresh();
            return true;
        }
        if (r.status === 422) {
            var errs = d.errors || {};
            var E = Object.keys(errs).map(function (k) {
                var base = k.replace(/\.\d+$/, '');
                var f = SERVER_FIELD[base] || base;
                var w = fieldWraps(f)[0];
                var tab = f === 'items' ? 'items' : (w ? (w.getAttribute('data-tab') || 'line') : 'line');
                return { field: f, tab: tab, msg: (errs[k] || [])[0] || d.message, kind: kind };
            });
            if (!E.length) E = [{ field: '', tab: 'line', msg: d.message || 'Revisa los datos.', kind: kind }];
            showErrors(E);
            return false;
        }
        if (r.status === 409) { conflict(d); return false; }
        if (r.status === 403) {
            banner('bad', '<b>No se guardó:</b> ' + esc(d.message || 'Esta cotización ya no se puede editar en su estatus actual.'), U.show ? [{ label: 'Ver la cotización', onClick: function () { leave(U.show); } }] : []);
            status(d.message || 'No se puede editar', 'bad');
            setReadonly();
            return false;
        }
        if (r.status === 419) {
            banner('bad', '<b>No se guardó:</b> la sesión expiró. Copia tus cambios importantes y recarga la página.');
            return false;
        }
        banner('bad', '<b>No se guardó:</b> ' + esc(d.message || ('error ' + r.status + ' del servidor')) + '.');
        status('No se guardó (error ' + r.status + ')', 'bad');
        return false;
    }
    function conflict(d) {
        var box = document.createElement('div');
        box.className = 'sap-ask';
        box.innerHTML = '<span class="sap-ask__icon" aria-hidden="true">!</span><div class="sap-ask__txt"><b>Alguien más guardó esta cotización</b><span>' +
            esc(d.message || 'Otro usuario guardó la cotización después de que la abriste.') + ' «Recargar» trae su versión y descarta tus cambios; «Seguir editando» te deja aquí para copiar lo que necesites.</span></div>';
        SAP.dialog.open({
            title: 'Conflicto al guardar', content: box, layer: 'confirm', className: 'sap-dialog--ask', closeOnBackdrop: false,
            buttons: [
                { id: 'stay', label: 'Seguir editando' },
                { id: 'reload', label: 'Recargar', primary: true, onClick: function () { leave(window.location.href); } }
            ]
        });
        banner('bad', '<b>No se guardó:</b> ' + esc(d.message || 'conflicto con otro usuario') + (d.updated_by ? ' (' + esc(d.updated_by) + ')' : ''),
            [{ label: 'Recargar', onClick: function () { leave(window.location.href); } }]);
        status('Conflicto: otro usuario guardó la cotización', 'bad');
    }
    function setReadonly() {
        readonly = true;
        root.setAttribute('data-readonly', '1');
        $$('input, textarea, select, button.qd-qchip, button.qd-btn', form).forEach(function (i) { if (i.type !== 'hidden') i.disabled = true; });
        $$('[data-sap-f4]', form).forEach(function (w) { SAP.f4.field.setDisabled(w, true); });
        $$('[data-sap-dp]', form).forEach(function (w) { SAP.datepicker.setDisabled(w, true); });
        items.setEditable(false);
        if (window.QuoteTechs) window.QuoteTechs.setReadonly(true);
        ['save', 'save-draft', 'save-send', 'discard'].forEach(function (id) { SAP.actions.setEnabled(id, false); });
        if (SAP.dirty) SAP.dirty.set(false);
    }

    // ---------- correo, estado, copia, PDF, seguimiento ----------
    function recipient() { return get('guest_email') || (ctx && ctx.customer && ctx.customer.email) || ((f4Row('customer_id') || {}).email) || ''; }
    function sendEmail(id, folio, silent) {
        var tpl = U.sendEmailTpl || U.sendEmail;
        if (!tpl || !id) return Promise.resolve(false);
        status('Enviando ' + (folio || 'la cotización') + ' al cliente…', 'info');
        return SAP.fetchJson(tpl.replace('__ID__', id), { method: 'POST' }).then(function (r) {
            if (r.ok) {
                var m = (r.data && r.data.message) || ('Cotización ' + folio + ' enviada.');
                flash(m);
                if (!silent) leave(window.location.href);
                return true;
            }
            var msg = (r.data && r.data.message) || 'No se pudo enviar el correo.';
            status(msg, 'bad');
            banner('bad', '<b>No se envió:</b> ' + esc(msg));
            return false;
        }, function () { status('No se pudo enviar: sin conexión', 'bad'); return false; });
    }
    function askSend(after) {
        var to = recipient();
        if (!to) {
            status('El cliente no tiene correo: elige un contacto con correo o captúralo en la ficha del cliente.', 'bad');
            unfoldHead(); showTab('interlocutor');
            return Promise.resolve(false);
        }
        return SAP.confirm({
            title: '¿Enviar la cotización al cliente?',
            message: 'Se enviará ' + (Q.quote_number || 'la cotización') + ' con el PDF a ' + to + '. Queda como Enviada y empieza el seguimiento automático.',
            confirmLabel: after ? 'Guardar y enviar' : 'Enviar'
        });
    }
    function changeStatus(st) {
        if (!U.status) return;
        // Con cambios sin guardar el aviso iba solo a la barra de estado y parecía que el botón no hacía nada:
        // ahora un modal ofrece guardar primero y luego seguir con el cambio de estado.
        if (isDirty()) {
            SAP.confirm({ title: 'Tienes cambios sin guardar', message: 'Para cambiar el estado primero hay que guardar la cotización.', confirmLabel: 'Guardar y continuar' }).then(function (ok) {
                if (!ok) return;
                save('draft', { stay: true }).then(function (saved) { if (saved && !isDirty()) changeStatus(st); });
            });
            return;
        }
        var msgs = {
            sent: ['¿Marcar como enviada?', 'La cotización pasa a Enviada (no manda correo) y reinicia el seguimiento automático.'],
            accepted: ['¿Marcar como aceptada?', 'Al aceptar se genera la requisición con las partidas de producto, en estado Revisión (por aprobar). No se puede deshacer.'],
            rejected: ['¿Marcar como rechazada?', 'La cotización pasa a Rechazada y deja de editarse.'],
            expired: ['¿Marcar como vencida?', 'La cotización pasa a Vencida.']
        };
        var m = msgs[st];
        if (!m) return;
        SAP.confirm({ title: m[0], message: m[1], confirmLabel: st === 'accepted' ? 'Aceptar y generar requisición' : 'Cambiar estado', danger: st === 'rejected' }).then(function (ok) {
            if (!ok) return;
            status('Cambiando el estado…', 'info');
            SAP.fetchJson(U.status, { method: 'PATCH', body: { status: st } }).then(function (r) {
                if (!r.ok) { status((r.data && r.data.message) || 'No se pudo cambiar el estado.', 'bad'); return; }
                var so = (r.data.sales_orders || []).map(function (o) { return o.number; });
                flash((r.data.message || 'Estado actualizado.') + (st === 'accepted' && so.length ? (so.length === 1 ? ' Requisición ' + so[0] + ' generada' : ' Requisiciones ' + so.join(', ') + ' generadas') + ' · estado Revisión (por aprobar).' : ''));
                leave(U.show || window.location.href);
            });
        });
    }
    function copyQuote() {
        if (!U.copy) return;
        SAP.confirm({ title: '¿Copiar como nueva?', message: 'Se crea un borrador nuevo con estas partidas y condiciones, sin vigencia ni documentos ligados.', confirmLabel: 'Copiar' }).then(function (ok) {
            if (!ok) return;
            SAP.fetchJson(U.copy, { method: 'POST' }).then(function (r) {
                if (!r.ok) { status((r.data && r.data.message) || 'No se pudo copiar.', 'bad'); return; }
                flash(r.data.message, 'ok');
                window.location.href = r.data.redirect;
            });
        });
    }
    function pdfDialog(src, folio, download) {
        var fr = document.createElement('iframe');
        fr.className = 'qd-pdfframe'; fr.title = 'Vista previa del PDF'; fr.src = src;
        SAP.dialog.open({
            title: 'Vista previa del PDF · ' + (folio || 'COT-BORRADOR'), content: fr, width: 900, className: 'qd-pdfdlg',
            hint: download ? null : 'Vista previa: refleja lo capturado, sin guardar',
            buttons: [
                download ? { id: 'dl', label: 'Descargar PDF', left: true, onClick: function () { window.open(download, '_blank'); return false; } } : null,
                { id: 'close', label: 'Cerrar', primary: true }
            ].filter(Boolean),
            onClose: function () { if (src.indexOf('blob:') === 0) URL.revokeObjectURL(src); }
        });
    }
    function pdf() {
        if (Q.id && !isDirty() && U.pdfPreview) { pdfDialog(U.pdfPreview, Q.quote_number, U.pdf ? U.pdf + '?descargar=1' : null); return; }
        if (!U.pdfDraft) return;
        var body = payload();
        if (Q.id) body.quote_id = Q.id;
        status('Armando la vista previa del PDF…', 'info');
        fetch(U.pdfDraft, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/pdf', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body)
        }).then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.blob();
        }).then(function (b) {
            status('Vista previa del PDF · ' + (Q.quote_number || 'COT-BORRADOR'), 'ok', { timeout: 4000 });
            pdfDialog(URL.createObjectURL(b), Q.quote_number, null);
        }).catch(function () { status('No se pudo armar la vista previa del PDF.', 'bad'); });
    }
    function followUp() {
        if (isCreate) return;
        if (!(U.followUp && P.followup)) { unfoldHead(); showTab('seguimiento'); return; }
        var run = function () {
            SAP.fetchJson(U.followUp, { method: 'POST' }).then(function (r) {
                if (!r.ok) { status((r.data && r.data.message) || 'No se pudo dar seguimiento.', 'bad'); return; }
                SAP.toast(r.data.message, { tone: 'ok', title: 'Seguimiento', action: r.data.lead_url ? { label: 'Abrir', onClick: function () { SAP.navigate(r.data.lead_url); } } : null });
                status(r.data.message, 'ok');
            });
        };
        if (Q.lead_id) { run(); return; }
        SAP.confirm({ title: '¿Dar seguimiento?', message: (Q.quote_number || '') + ' pasa a la Bandeja de leads: lead + negocio + tarea «Dar seguimiento».', confirmLabel: 'Dar seguimiento' })
            .then(function (ok) { if (ok) run(); });
    }
    function discard() {
        SAP.confirm(isCreate
            ? { title: '¿Cancelar la cotización nueva?', message: 'No se ha guardado nada: se perderán las partidas y la configuración de las pestañas.', confirmLabel: 'Descartar', cancelLabel: 'Seguir editando', danger: true }
            : { title: '¿Descartar los cambios de ' + (Q.quote_number || 'la cotización') + '?', message: 'La cotización regresa a lo último que guardaste.' + (changedFields().length ? ' Se pierden ' + changedFields().length + ' cambios.' : ''), confirmLabel: 'Descartar', cancelLabel: 'Seguir editando', danger: true }
        ).then(function (ok) { if (ok) leave(isCreate ? U.create : window.location.href); });
    }

    // ---------- eventos ----------
    // Origen de la cotización (Seguimiento): al elegir, muestra su ID y grupo; «Lo asignó» se llena al guardar.
    function onOrigin(row) {
        var set = function (k, v) { var el = form.querySelector('[data-qd-origin="' + k + '"]'); if (el) el.textContent = v; };
        set('code', row && row.code ? row.code : '—');
        set('group', row && row.group ? row.group : '—');
        set('set', row ? 'Se registra al guardar' : '—');
    }
    function onF4Change(name, rows) {
        var row = rows && rows[0] ? rows[0] : null;
        if (name === 'quote_origin_id') onOrigin(row);
        else if (name === 'customer_id') onCustomer(row, true);
        else if (name === 'contact_id') onContact();
        else if (name === 'currency') {
            var fx = input('exchange_rate');
            if (fx) {
                fx.readOnly = !row || row.id !== 'USD';
                if (row && row.id === 'USD' && !(num(fx.value) > 1) && row.fx) fx.value = row.fx;
            }
            $$('[data-mirror="currency"]', form).forEach(function (m) { m.textContent = row ? row.id : 'MXN'; });
        } else if (name === 'sat_payment_method') {
            if (row && row.id === 'PPD' && get('sat_payment_form') !== '99') {
                f4Set('sat_payment_form', { id: '99', label: '99 · ' + (DOC.catalogs.sat_payment_forms['99'] || 'Por definir') }, true);
                status('PPD: la forma de pago pasa a 99 · Por definir; se emitirá complemento de pago por cada cobro', 'info', { timeout: 6000 });
            } else if (row && row.id === 'PUE' && get('sat_payment_form') === '99') {
                f4Set('sat_payment_form', { id: '03', label: '03 · ' + (DOC.catalogs.sat_payment_forms['03'] || 'Transferencia') }, true);
            }
        } else if (name === 'shipping_address_id') {
            if (row && !get('service_address_id')) f4Set('service_address_id', { id: row.id, label: row.label }, true);
        } else if (name === 'deal_id') {
            if (row) setRadio('_deal_mode', 'link');
        } else if (name === 'project_id') {
            setRadio('_proj_mode', row ? 'link' : get('_proj_mode'));
        } else if (name === 'payment_terms') {
            // La forma de pago elegida en la F4 fija el anticipo, como lo hacían los chips (si la forma de pago lo trae).
            if (row) {
                var pt = (DOC.catalogs && DOC.catalogs.payment_terms) || {};
                var adv = row.advance_percent != null ? row.advance_percent : pt[row.id];
                if (adv != null && adv !== '') setInput('advance_percent', String(adv));
            }
        }
        refresh();
    }
    function wire() {
        form.addEventListener('sap:f4-change', function (e) {
            var w = e.target.closest('[data-sap-f4]');
            if (w) onF4Change(w.getAttribute('data-name'), e.detail && e.detail.rows);
        });
        form.addEventListener('sap:date-change', function (e) {
            var w = e.target.closest('[data-sap-dp]');
            var bind = w && w.getAttribute('data-bind');
            if (bind) $$('[data-sap-dp][data-bind="' + bind + '"]', form).forEach(function (o) { if (o !== w) SAP.datepicker.set(o, e.detail.value, true); });
            refresh();
        });
        var t = null;
        form.addEventListener('input', function (e) {
            if (e.target.name === 'guest_rfc') { var p = e.target.selectionStart; e.target.value = e.target.value.toUpperCase(); try { e.target.setSelectionRange(p, p); } catch (x) {} }
            if (e.target.name === 'shipping_cost' && $('#qdShipAsLine') && $('#qdShipAsLine').checked) syncFlete(true);
            clearTimeout(t); t = setTimeout(refresh, 120);
        });
        form.addEventListener('change', function (e) {
            var n = e.target.name;
            if (n === 'shipping_method' && e.target.value === 'almacen') {
                setInput('shipping_cost', '0');
                var sw = $('#qdShipAsLine'); if (sw && sw.checked) { sw.checked = false; syncFlete(false); }
            }
            if (n === '_deal_mode' && e.target.value === 'none') f4Set('deal_id', null, true);
            if (n === '_proj_mode') {
                var on = e.target.value === 'link';
                if (!on) f4Set('project_id', null, true);
                SAP.f4.field.setDisabled(f4('project_id'), !on || readonly);
                if (on) SAP.f4.field.open(f4('project_id'));
            }
            if (e.target.id === 'qdShipAsLine') syncFlete(e.target.checked);
            refresh();
        });
        form.addEventListener('click', function (e) {
            var chip = e.target.closest('[data-set-field]');
            if (chip && !chip.disabled) {
                setInput(chip.getAttribute('data-set-field'), chip.getAttribute('data-value'));
                if (chip.hasAttribute('data-advance')) setInput('advance_percent', chip.getAttribute('data-advance'));
                refresh();
                return;
            }
            var tab = e.target.closest('[data-qd-tab]');
            if (tab) { showTab(tab.getAttribute('data-qd-tab')); return; }
            var arr = e.target.closest('.qd-tarr');
            if (arr) { var tl = $('#qdTabs'); tl.scrollBy ? tl.scrollBy({ left: 320 * Number(arr.getAttribute('data-scroll')), behavior: 'smooth' }) : (tl.scrollLeft += 320 * Number(arr.getAttribute('data-scroll'))); return; }
            var step = e.target.closest('.qd-fstep');
            if (step) { unfoldHead(); showTab(step.getAttribute('data-tab')); return; }
            var seg = e.target.closest('[data-sec]');
            if (seg) { goSection(seg.getAttribute('data-sec')); return; }
            if (e.target.closest('#qdHeadToggle')) { toggleHead(); return; }
            if (e.target.closest('#qdRfcGeneric')) {
                setInput('guest_rfc', 'XAXX010101000');
                f4Set('tax_regime', { id: '616', label: '616 · ' + (DOC.catalogs.tax_regimes['616'] || 'Sin obligaciones fiscales') }, true);
                f4Set('cfdi_use', { id: 'S01', label: 'S01 · ' + (DOC.catalogs.cfdi_uses.S01 || 'Sin efectos fiscales') }, true);
                status('RFC genérico XAXX010101000 · factura a público en general, sin efectos fiscales para el cliente', 'info', { timeout: 6000 });
                refresh(); return;
            }
            if (e.target.closest('#qdRfcValidate')) {
                var rfc = get('guest_rfc').toUpperCase();
                status(!rfc ? 'Sin RFC: captúralo o usa el genérico.' : (RFC_RE.test(rfc) ? 'RFC ' + rfc + ' con formato correcto · la validación contra el padrón del SAT llegará con el timbrado' : 'El RFC no tiene formato válido: 12 caracteres para persona moral, 13 para persona física.'),
                    !rfc || !RFC_RE.test(rfc) ? 'warn' : 'ok', { timeout: 6000 });
                return;
            }
            var act = e.target.closest('[data-qd-act]');
            if (act) { var a = act.getAttribute('data-qd-act'); if (a === 'pdf') pdf(); else if (a === 'followup-run') followUp(); }
        });
        // Campos numéricos (IVA %, Desc. global %, Tipo de cambio): solo dígitos y un punto decimal. Se bloquea la
        // tecla y, al pegar o autollenar, se limpia lo que no sea número (la coma se toma como punto).
        form.addEventListener('keydown', function (e) {
            var t = e.target;
            if (!t.classList || !t.classList.contains('qd-num') || e.ctrlKey || e.metaKey || e.altKey || e.key.length !== 1) return;
            if (/[0-9]/.test(e.key)) return;
            if ((e.key === '.' || e.key === ',') && t.value.indexOf('.') < 0) return;
            e.preventDefault();
            status('Solo números en «' + ((t.closest('.qd-f') || {}).textContent || '').trim().split('\n')[0] + '»', 'warn', { timeout: 2500 });
        }, true);
        form.addEventListener('input', function (e) {
            var t = e.target;
            if (!t.classList || !t.classList.contains('qd-num')) return;
            var v = t.value.replace(/,/g, '.').replace(/[^0-9.]/g, '');
            var i = v.indexOf('.');
            if (i >= 0) v = v.slice(0, i + 1) + v.slice(i + 1).replace(/\./g, '');
            if (v !== t.value) t.value = v;
        }, true);
        // Notas (cliente e internas): solo letras, números, espacios y puntuación común (igual que
        // QuoteCatalogs::NOTE_REGEX); lo demás se quita al escribir o pegar, con aviso.
        var NOTE_BAD = /[^\p{L}\p{M}\p{N}\s.,;:¿?¡!()\-_\/%$"'@+*=&°#º–—•“”‘’…·×]/gu;
        form.addEventListener('input', function (e) {
            var t = e.target;
            if (!t.hasAttribute || !t.hasAttribute('data-qd-note')) return;
            var v = t.value.replace(NOTE_BAD, '');
            if (v !== t.value) {
                var pos = t.selectionStart - (t.value.length - v.length);
                t.value = v;
                try { t.setSelectionRange(pos, pos); } catch (x) { /* sin cursor */ }
                status('Caracter no permitido en las notas: solo letras, números y puntuación común', 'warn', { timeout: 3000 });
            }
        }, true);
        var sideEl = document.getElementById('qdDocSide');
        if (sideEl) sideEl.addEventListener('click', function (e) { if (e.target.closest('[data-qd-act="pdf"]')) pdf(); });
        form.addEventListener('keydown', function (e) {
            var tab = e.target.closest('[data-qd-tab]');
            if (!tab) return;
            var all = $$('[data-qd-tab]', form);
            var i = all.indexOf(tab), n = null;
            if (e.key === 'ArrowRight') n = all[(i + 1) % all.length];
            else if (e.key === 'ArrowLeft') n = all[(i - 1 + all.length) % all.length];
            else if (e.key === 'Home') n = all[0];
            else if (e.key === 'End') n = all[all.length - 1];
            if (n) { e.preventDefault(); n.focus(); showTab(n.getAttribute('data-qd-tab')); }
        });
        // Acciones de la barra (las que tienen href las resuelve sap-shell respetando cambios sin guardar).
        document.addEventListener('sap:action', function (e) {
            var id = e.detail.id, menu = e.detail.menuId;
            if (id === 'save' || id === 'save-draft') save('draft');
            else if (id === 'save-send') askSend(true).then(function (ok) { if (ok) save('send'); });
            else if (id === 'send') {
                if (isDirty()) { status('Guarda los cambios antes de reenviar: el PDF saldría con la versión anterior', 'warn'); return; }
                askSend(false).then(function (ok) { if (ok) sendEmail(Q.id, Q.quote_number, false); });
            } else if (id === 'pdf') pdf();
            else if (id === 'print') { if (U.pdf) window.open(U.pdf, '_blank'); }
            else if (id === 'discard') discard();
            else if (id === 'copy') copyQuote();
            else if (id === 'status' && menu) changeStatus(menu);
            else if (id === 'followup') followUp();
        });
        if (SAP.dirty) SAP.dirty.onSave(function () { return save('draft', { stay: true }); });
        // Salir con cambios (Directorios, logo, barra…): modal propio «Tienes cambios sin guardar», no el del navegador.
        if (SAP.dirty && SAP.dirty.onLeave) SAP.dirty.onLeave(function () {
            if (isCreate) return { title: 'Tienes cambios sin guardar', message: 'Si sales ahora se pierde lo que capturaste en la cotización. Guárdala antes con «Guardar borrador» o sigue editando.' };
            var n = changedFields().length;
            n = Math.max(n, 1);
            return { title: 'Tienes cambios sin guardar', message: 'Si sales de ' + (Q.quote_number || 'la cotización') + ' se pierden ' + n + (n === 1 ? ' cambio' : ' cambios') + '. Guárdalos antes con «Guardar» o sigue editando.' };
        });
    }

    // ---------- inicio ----------
    function init() {
        root = $('#qdRoot');
        form = $('#qdForm');
        if (!root || !form) return;
        readonly = root.getAttribute('data-readonly') === '1';
        var itemsEl = document.querySelector('[data-qv2-items]');
        var wh0 = headerWarehouse();
        var head = { currency: get('currency') || 'MXN', exchangeRate: get('exchange_rate'), taxRate: get('tax_rate'), isrRate: get('isr_retention_rate') || 0,
            discountPercent: get('discount_percent') || 0, generalLead: generalLead(), warehouse_id: wh0 ? wh0.id : null, warehouse_code: wh0 ? wh0.code : '' };
        if (window.QuotesItems && itemsEl) {
            try {
                items = window.QuotesItems.mount(itemsEl, {
                    items: Q.items || [], editable: !readonly, currency: head.currency, exchangeRate: head.exchangeRate, taxRate: head.taxRate,
                    isrRate: head.isrRate, discountPercent: head.discountPercent, generalLead: head.generalLead, warehouse_id: head.warehouse_id, warehouse_code: head.warehouse_code, perms: P, f4Url: U.f4,
                    availabilityUrl: U.availability, serviceNewMode: DOC.service_new_mode, catalogs: DOC.catalogs, productCreateUrl: U.productCreate || ''
                });
            } catch (err) { if (window.console) console.error(err); items = null; }
        }
        if (!items) items = stubItems();
        pushHeader(true); // incluye el almacén de cabecera (warehouse_id / warehouse_code) para la rejilla
        items.onChange(function () { refresh(); });
        if (window.QuoteTechs) window.QuoteTechs.onChange(function () { refresh(); });
        wire();
        showTab(form.querySelector('[data-qd-tab][aria-selected="true"]') ? form.querySelector('[data-qd-tab][aria-selected="true"]').getAttribute('data-qd-tab') : 'condiciones');
        var cust = f4Row('customer_id');
        if (cust) {
            customerUi(Q.customer || cust);
            loadContext(cust.id, !isCreate || !!Q.contact);
        } else customerUi(null);
        var sw = $('#qdShipAsLine');
        if (sw) sw.checked = !!fleteUid();
        if (readonly) setReadonly();
        refresh();
        resetBaseline();
        if (SAP.dirty) SAP.dirty.set(false);
        refresh();
        try {
            var fl = JSON.parse(sessionStorage.getItem('qv2-flash') || 'null');
            if (fl && fl.msg) { sessionStorage.removeItem('qv2-flash'); status(fl.msg, fl.tone || 'ok'); SAP.toast(fl.msg, { tone: fl.tone || 'ok' }); }
        } catch (e) {}
        if (isCreate) setTimeout(function () { if (!get('customer_id')) { var d = $('#f4-customer_id-input'); if (d) try { d.focus(); } catch (x) {} } }, 60);
    }

    SAP.quotesDoc = { save: save, refresh: refresh, showTab: showTab, payload: payload, items: function () { return items; } };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();

    // Sin scroll de página: la tabla de partidas toma la altura que sobra (o cede la que falta) para que
    // cabecera + partidas + detalle de la posición quepan en la pantalla. Si el usuario arrastra el borde
    // de la tabla (resize), se respeta su altura hasta recargar.
    (function fitItemsGrid() {
        var main = document.querySelector('.admin-main') || document.scrollingElement;
        var qd = document.getElementById('qdRoot');
        if (!main || !qd || !window.ResizeObserver) return;
        var userSized = false, busyFit = false, raf = 0;
        function grid() { return qd.querySelector('#qdItems .qi-grid'); }
        function fit() {
            raf = 0;
            var g = grid(), row = document.getElementById('qdItemsRow');
            if (!g || userSized) return;
            var sb = document.querySelector('.sap-statusbar');
            var mTop = main.getBoundingClientRect ? main.getBoundingClientRect().top : 0;
            var qBottom = qd.getBoundingClientRect().bottom + (main.scrollTop || 0) - mTop;
            var avail = main.clientHeight - (sb ? sb.offsetHeight : 0) - 12;
            var h = g.offsetHeight, nh = Math.max(110, Math.round(h + avail - qBottom));
            if (Math.abs(nh - h) < 2) return;
            busyFit = true;
            qd.style.setProperty('--qi-grid-h', nh + 'px');
            setTimeout(function () { busyFit = false; }, 0);
        }
        function later() { if (!raf) raf = setTimeout(fit, 30); }
        var ro = new ResizeObserver(function (ents) {
            ents.forEach(function (e) {
            });
            later();
        });
        // Se observa la raíz: avisa cuando las partidas terminan de montarse o cambian de alto (detalle, cabecera).
        ro.observe(qd);
        qd.addEventListener('mousedown', function (e) { var g0 = e.target.closest && e.target.closest('.qi-grid'); if (!g0) return; var r = g0.getBoundingClientRect(); if (e.clientY > r.bottom - 16 && e.clientX > r.right - 16) userSized = true; });
        window.addEventListener('resize', later);
        document.addEventListener('click', function () { setTimeout(later, 0); });
        later(); setTimeout(later, 300);
    })();

    // Anticipo %: lupa (F4) con la lista 0 % a 100 % de 10 en 10; también se puede escribir cualquier valor.
    (function advanceF4() {
        var inp = document.getElementById('qd-adv');
        if (!inp || !SAP.f4) return;
        function openAdv() {
            if (inp.disabled) return;
            var rows = [];
            for (var p = 0; p <= 100; p += 10) rows.push({ id: String(p), label: p + ' %', pct: p + ' %', desc: p === 0 ? 'Sin anticipo (todo al facturar)' : p === 100 ? 'Pago total anticipado' : p + ' % antes de la entrega, ' + (100 - p) + ' % al facturar' });
            SAP.f4.open({ title: 'Seleccionar anticipo', selected: [String(inp.value || '')], data: { columns: [{ key: 'pct', label: 'Anticipo', width: '90px' }, { key: 'desc', label: 'Plan de cobro' }], rows: rows },
                onSelect: function (sel) { if (!sel || !sel[0]) return; inp.value = sel[0].id; inp.dispatchEvent(new Event('input', { bubbles: true })); inp.dispatchEvent(new Event('change', { bubbles: true })); inp.focus(); } });
        }
        var b = document.querySelector('[data-qd-adv-f4]');
        if (b) b.addEventListener('click', openAdv);
        inp.addEventListener('keydown', function (e) { if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); openAdv(); } });
    })();
    // Servicio técnico · Hora y duración: modal propio (en lugar del reloj nativo del navegador).
    // Hora en bloques (mañana / tarde), minutos 00-15-30-45, duración en botones o escrita, y resumen con la hora de término.
    (function serviceTimePicker() {
        var tin = document.getElementById('qd-svctime'), din = document.getElementById('qd-svcdur');
        if (!tin || !SAP.dialog) return;
        var DUR = ['1 h', '2 h', '3 h', '4 h', '6 h', '8 h', '1 día', '2 días'];
        function pad(n) { return (n < 10 ? '0' : '') + n; }
        function parseT(v) { var m = /^(\d{1,2}):?(\d{2})$/.exec(String(v || '').trim()); if (!m) return null; var h = +m[1], mi = +m[2]; return h < 24 && mi < 60 ? [h, mi] : null; }
        function durH(v) { var m = /^(\d+(?:[.,]\d+)?)\s*(h|hr|hrs|horas?|d|días?|dias?)$/i.exec(String(v || '').trim()); if (!m) return null; var n = parseFloat(m[1].replace(',', '.')); return /^d/i.test(m[2]) ? n * 8 : n; }
        function fire(el) { el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); }
        // Escribir a mano: solo dígitos y «:»; al salir se normaliza a HH:MM (930 → 09:30).
        tin.addEventListener('input', function () { var c = tin.value.replace(/[^\d:]/g, ''); if (c !== tin.value) tin.value = c; });
        tin.addEventListener('blur', function () { var t = parseT(tin.value); if (t) tin.value = pad(t[0]) + ':' + pad(t[1]); });
        function open() {
            if (tin.disabled) return;
            var cur = parseT(tin.value) || [9, 0], h = cur[0], mi = cur[1], dur = (din && din.value) || '';
            var w = document.createElement('div');
            w.className = 'qd-tp';
            function hourBtns(from, to) { var o = ''; for (var x = from; x <= to; x++) o += '<button type="button" class="qd-tp__b" data-h="' + x + '">' + pad(x) + ':00</button>'; return o; }
            w.innerHTML =
                '<div class="qd-tp__sum" data-sum></div>' +
                '<div class="qd-tp__grid">' +
                '  <section class="qd-tp__col"><span class="qd-tp__t">Hora de inicio</span>' +
                '    <span class="qd-tp__sub">Mañana</span><div class="qd-tp__hours">' + hourBtns(6, 11) + '</div>' +
                '    <span class="qd-tp__sub">Tarde</span><div class="qd-tp__hours">' + hourBtns(12, 17) + '</div>' +
                '    <span class="qd-tp__sub">Noche</span><div class="qd-tp__hours">' + hourBtns(18, 22) + '</div>' +
                '    <span class="qd-tp__sub">Minutos</span><div class="qd-tp__mins">' + [0, 15, 30, 45].map(function (m) { return '<button type="button" class="qd-tp__b" data-m="' + m + '">:' + pad(m) + '</button>'; }).join('') + '</div>' +
                '  </section>' +
                '  <section class="qd-tp__col"><span class="qd-tp__t">Duración estimada</span>' +
                '    <div class="qd-tp__durs">' + DUR.map(function (d) { return '<button type="button" class="qd-tp__b" data-d="' + d + '">' + d + '</button>'; }).join('') + '</div>' +
                '    <label class="qd-tp__sub" for="qd-tp-other">Otra duración</label>' +
                '    <input id="qd-tp-other" class="qd-in" maxlength="20" placeholder="p. ej. 5 h o 3 días" data-other>' +
                '    <span class="qd-tp__hint">Un día de servicio cuenta como 8 h de trabajo.</span>' +
                '  </section>' +
                '</div>';
            var other = w.querySelector('[data-other]');
            if (DUR.indexOf(dur) < 0) other.value = dur;
            function paint() {
                [].forEach.call(w.querySelectorAll('[data-h]'), function (b) { b.classList.toggle('is-on', +b.getAttribute('data-h') === h); });
                [].forEach.call(w.querySelectorAll('[data-m]'), function (b) { b.classList.toggle('is-on', +b.getAttribute('data-m') === mi); });
                [].forEach.call(w.querySelectorAll('[data-d]'), function (b) { b.classList.toggle('is-on', b.getAttribute('data-d') === dur); });
                var dh = durH(dur), fin = '';
                if (dh != null && dh <= 8) { var end = h * 60 + mi + Math.round(dh * 60); fin = ' · termina aprox. <b>' + pad(Math.floor(end / 60) % 24) + ':' + pad(end % 60) + '</b>'; }
                else if (dh != null) fin = ' · <b>' + (Math.round(dh / 8 * 10) / 10) + ' días</b> de trabajo';
                w.querySelector('[data-sum]').innerHTML = 'Inicio <b>' + pad(h) + ':' + pad(mi) + '</b>' + (dur ? ' · duración <b>' + esc(dur) + '</b>' + fin : ' · <span class="qd-tp__muted">sin duración</span>');
            }
            w.addEventListener('click', function (e) {
                var b = e.target.closest('.qd-tp__b'); if (!b) return;
                if (b.hasAttribute('data-h')) h = +b.getAttribute('data-h');
                else if (b.hasAttribute('data-m')) mi = +b.getAttribute('data-m');
                else if (b.hasAttribute('data-d')) { dur = b.getAttribute('data-d'); other.value = ''; }
                paint();
            });
            other.addEventListener('input', function () { dur = other.value.trim(); paint(); });
            paint();
            var dlg = SAP.dialog.open({
                title: 'Hora y duración del servicio', hint: 'Clic elige · Enter aplica · Esc cierra', content: w, className: 'qd-tpdlg',
                buttons: [
                    { label: 'Cancelar', onClick: function () { dlg.close(); } },
                    { label: 'Aplicar', primary: true, onClick: function () {
                        tin.value = pad(h) + ':' + pad(mi); fire(tin);
                        if (din) { din.value = dur.slice(0, 20); fire(din); }
                        dlg.close(); tin.focus();
                    } }
                ]
            });
            w.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target !== other) { e.preventDefault(); dlg.buttons && dlg.buttons[1] && dlg.buttons[1].click(); } });
        }
        var btn = document.querySelector('[data-qd-tp]');
        if (btn) btn.addEventListener('click', open);
        tin.addEventListener('keydown', function (e) { if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); open(); } });
    })();
})();
