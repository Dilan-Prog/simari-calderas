/*
 * Requisiciones v2 — «Crear orden de compra» desde la requisición (porte de OrdenCompra-crear.dc.html, 14 dic 2026).
 * Datos: window.SAP_ORDER_OC (PurchaseOrderController::page). ES5, sin dependencias fuera de la capa SAP:
 * SAP.f4.open (lista fija) para Proveedor, Almacén y Condiciones; SAP.datepicker.open para la fecha requerida
 * (el campo visible es DD/MM/AAAA y también se escribe a mano); SAP.dirty para el aviso de cambios sin guardar.
 * Guardar → POST urls.store {supplier_id, expected_delivery_date, warehouse_id, payment_terms, notes, items[]}.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    var C = window.SAP_ORDER_OC;
    if (!C) return;

    var root, rowsEl;
    var st = {
        sup: null, wh: null, pay: null, date: C.dateDefault || '', dateTouched: false, note: '',
        lines: [], tried: false, saved: null, busy: false, serverErr: {}
    };

    // ---------- utilidades ----------
    function $(sel, ctx) { return (ctx || document).querySelector(sel); }
    function $all(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function money(n) {
        var v = Number(n) || 0;
        try { return '$' + v.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
        catch (e) { return '$' + v.toFixed(2); }
    }
    function num(s) { var t = String(s == null ? '' : s).replace(/[$,\s]/g, ''); return t === '' ? NaN : Number(t); }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    // Fechas con la capa compartida SAP.date (DD/MM/AAAA); los respaldos solo corren sin sap-datepicker.js.
    function isoToDmy(iso) { if (SAP.date && SAP.date.format) return SAP.date.format(iso, { time: false }); var p = String(iso || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ''; }
    function today() { return (SAP.datepicker && SAP.datepicker.today) ? SAP.datepicker.today() : C.today; }
    function status(msg, tone) { if (SAP.status) SAP.status(msg, tone || 'info'); }
    function setDirty(v) { if (SAP.dirty) SAP.dirty.set(!!v); }

    /** DD/MM/AAAA → {iso, err: ''|'empty'|'fmt'|'nx'} */
    function chkDate(t) {
        if (SAP.date && SAP.date.parse) { var r = SAP.date.parse(t) || {}; return { iso: r.err ? '' : (r.iso || ''), err: r.err || '' }; }
        var x = String(t || '').trim();
        if (!x) return { iso: '', err: 'empty' };
        var m = x.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        if (!m) return { iso: '', err: 'fmt' };
        var d = +m[1], mo = +m[2], y = +m[3];
        var dt = new Date(Date.UTC(y, mo - 1, d));
        if (mo < 1 || mo > 12 || dt.getUTCMonth() !== mo - 1 || dt.getUTCDate() !== d) return { iso: '', err: 'nx' };
        return { iso: y + '-' + pad(mo) + '-' + pad(d), err: '' };
    }

    // ---------- catálogos F4 ----------
    var KINDS = {
        sup: {
            title: 'Proveedor (F4)', field: 'supplier_id', noun: ['proveedor', 'proveedores'], width: '880px',
            columns: [{ key: 'code', label: 'ID', width: '52px' }, { key: 'name', label: 'Proveedor', width: '220px' }, { key: 'contact', label: 'Contacto', width: '150px' },
                { key: 'supplies', label: 'Suministra', width: '130px' }, { key: 'lead', label: 'Entrega', width: '76px' }, { key: 'terms', label: 'Condiciones', width: '120px' }],
            rows: function () { return (C.suppliers || []).map(function (s) { return { id: String(s.id), label: s.name, code: String(s.id), name: s.name, contact: s.contact || '', supplies: s.supplies || '', lead: s.lead || '', terms: s.terms || '', _o: s }; }); },
            text: function (s) { return s ? s.id + ' · ' + s.name : ''; }
        },
        wh: {
            title: 'Almacén de recepción (F4)', field: 'warehouse_id', noun: ['almacén', 'almacenes'],
            columns: [{ key: 'code', label: 'Clave', width: '70px' }, { key: 'name', label: 'Almacén' }, { key: 'location', label: 'Ubicación', width: '170px' }, { key: 'use', label: 'Uso', width: '180px' }],
            rows: function () { return (C.warehouses || []).map(function (w) { return { id: String(w.id), label: w.name, code: w.code, name: w.name, location: w.location || '', use: w.use || '', _o: w }; }); },
            text: function (w) { return w ? w.code + ' · ' + w.name : ''; }
        },
        pay: {
            title: 'Condiciones de pago (F4)', field: 'payment_terms', noun: ['condición', 'condiciones'],
            columns: [{ key: 'code', label: 'Clave', width: '70px' }, { key: 'name', label: 'Condición' }, { key: 'type', label: 'Tipo', width: '110px' }],
            rows: function () { return (C.payTerms || []).map(function (p) { return { id: String(p.id), label: p.name, code: p.id, name: p.name, type: p.type, _o: p }; }); },
            text: function (p) { return p ? p.id + ' · ' + p.name : ''; }
        }
    };
    var INPUT = { sup: 'oc-sup', wh: 'oc-wh', pay: 'oc-pay' };

    function openF4(kind) {
        if (st.saved || !SAP.f4) return;
        var K = KINDS[kind];
        var cur = st[kind];
        SAP.f4.open({
            title: K.title,
            width: K.width || null,
            data: { columns: K.columns, rows: K.rows(), meta: { noun: K.noun, placeholder: 'Buscar…' } },
            selected: cur ? [String(cur.id)] : [],
            onSelect: function (rows) {
                var r = rows && rows[0];
                if (!r) return;
                pick(kind, r._o || null);
                var inp = document.getElementById(INPUT[kind]);
                if (inp) setTimeout(function () { inp.focus(); }, 30);
            }
        });
    }
    function pick(kind, obj) {
        st[kind] = obj;
        delete st.serverErr[KINDS[kind].field];
        var inp = document.getElementById(INPUT[kind]);
        if (inp) { inp.value = KINDS[kind].text(obj); inp.title = inp.value || inp.title; }
        if (kind === 'sup') applySupplierCosts();
        setDirty(true);
        refresh();
    }

    // Precio propuesto: costo del proveedor elegido (suppliers_products.cost) o el de la requisición; no pisa lo que el usuario escribió.
    function applySupplierCosts() {
        var map = C.supplierCosts || {};
        st.lines.forEach(function (l) {
            if (l.pEdited) return;
            var byS = l.row.product_id != null ? map[l.row.product_id] : null;
            var c = st.sup && byS && byS[st.sup.id] != null ? Number(byS[st.sup.id]) : null;
            l.p = (c != null ? c : Number(l.row.price || 0)).toFixed(2);
            l.fromSup = c != null;
            var inp = $('[data-oc-p="' + l.row.id + '"]', rowsEl);
            if (inp) { inp.value = l.p; inp.title = priceTip(l); }
        });
    }
    function priceTip(l) { return l.fromSup ? 'Costo del proveedor ' + (st.sup ? st.sup.name : '') + ' · editable' : 'Costo del producto o precio de la requisición · editable'; }

    function openCal() {
        if (st.saved || !SAP.datepicker) return;
        var c = chkDate(st.date);
        SAP.datepicker.open({
            title: 'Fecha requerida',
            value: c.iso || '',
            minToday: true,
            today: today(),
            onSelect: function (iso) {
                st.date = iso ? isoToDmy(iso) : '';
                st.dateTouched = true;
                delete st.serverErr.expected_delivery_date;
                var inp = document.getElementById('oc-date');
                if (inp) { inp.value = st.date; setTimeout(function () { inp.focus(); }, 30); }
                setDirty(true);
                refresh();
            }
        });
    }

    // ---------- validación ----------
    function lineState(l) {
        var pos = l.row.pos, pend = Number(l.row.pending) || 0;
        var q = num(l.q), pr = num(l.p), qErr = '', pErr = '';
        if (l.on) {
            if (isNaN(q) || q < 0 || Math.round(q) !== q) qErr = 'Pos. ' + pos + ': la cantidad debe ser un entero de 0 en adelante.';
            else if (q > pend) qErr = 'Pos. ' + pos + ': la cantidad (' + q + ') no puede ser mayor a la pendiente (' + pend + ').';
            if (!qErr && q > 0 && (isNaN(pr) || pr < 0)) pErr = 'Pos. ' + pos + ': el precio unitario debe ser un número de 0 en adelante.';
        }
        var qv = l.on && !qErr ? q : 0;
        var pv = l.on && !pErr && !isNaN(pr) ? pr : 0;
        return { q: qv, pr: pv, qErr: qErr, pErr: pErr, imp: qv > 0 ? Math.round(qv * pv * 100) / 100 : 0, on: l.on && qv > 0 };
    }
    function fieldErrors() {
        var e = {};
        if (!st.sup) e.supplier_id = 'Proveedor: elígelo con la ayuda de búsqueda (F4).';
        var c = chkDate(st.date), raw = String(st.date || '').trim();
        if (c.err === 'empty') e.expected_delivery_date = 'Fecha requerida: escribe DD/MM/AAAA o elígela en el calendario (F4).';
        else if (c.err === 'fmt') e.expected_delivery_date = 'Fecha requerida: «' + raw + '» no tiene el formato DD/MM/AAAA.';
        else if (c.err === 'nx') e.expected_delivery_date = 'Fecha requerida: el ' + raw + ' no existe en el calendario.';
        else if (c.iso < today()) e.expected_delivery_date = 'Fecha requerida: no puede ser anterior a hoy (' + isoToDmy(today()) + ').';
        if (!st.wh) e.warehouse_id = 'Almacén de recepción: elígelo (F4).';
        if (!st.pay) e.payment_terms = 'Condiciones de pago: elígelas (F4).';
        return e;
    }
    function allErrors() {
        var fe = fieldErrors(), list = [], ls = st.lines.map(lineState);
        ['supplier_id', 'expected_delivery_date', 'warehouse_id', 'payment_terms'].forEach(function (k) { if (fe[k]) list.push(fe[k]); });
        var anyLineErr = false;
        ls.forEach(function (s) { if (s.qErr) { list.push(s.qErr); anyLineErr = true; } });
        ls.forEach(function (s) { if (s.pErr) { list.push(s.pErr); anyLineErr = true; } });
        if (!anyLineErr && !ls.some(function (s) { return s.on; })) list.push('Posiciones: indica la cantidad de al menos una posición.');
        return { fields: fe, lines: ls, list: list };
    }

    // ---------- pintado ----------
    function buildRows() {
        if (!st.lines.length) {
            rowsEl.innerHTML = '<div class="oc-empty">La requisición no tiene posiciones de material por comprar.</div>';
            return;
        }
        var h = '';
        st.lines.forEach(function (l, k) {
            var r = l.row, id = r.id;
            h += '<div class="oc-tr' + (k ? '' : ' is-first') + '" role="row" data-oc-row="' + id + '">' +
                '<span role="cell"><button type="button" class="oc-cb" role="checkbox" aria-checked="' + (l.on ? 'true' : 'false') + '" aria-label="Incluir pos. ' + esc(r.pos) + '" data-oc-cb="' + id + '">' + (l.on ? '✓' : '') + '</button></span>' +
                '<span role="cell" class="is-r oc-pos">' + esc(r.pos) + '</span>' +
                '<span role="cell" class="oc-sku" title="' + esc(r.sku || '') + '">' + esc(r.sku || '—') + '</span>' +
                '<span role="cell" class="oc-ell" title="' + esc(r.name) + '">' + esc(r.name) + '</span>' +
                '<span role="cell" class="is-r">' + esc(r.required + ' ' + r.unit) + '</span>' +
                '<span role="cell" class="is-r oc-pend" title="Requerida ' + r.required + ' · ya en OC ' + r.ordered + '">' + esc(r.pending) + '</span>' +
                '<span role="cell" class="is-end"><input class="oc-in oc-in--q" inputmode="numeric" value="' + esc(l.q) + '" data-oc-q="' + id + '" aria-label="Cantidad OC · pos. ' + esc(r.pos) + '" title="Máximo ' + r.pending + ' (pendiente) · 0 = la posición no va"></span>' +
                '<span role="cell" class="oc-um">' + esc(r.unit) + '</span>' +
                '<span role="cell" class="is-end"><input class="oc-in oc-in--p" inputmode="decimal" value="' + esc(l.p) + '" data-oc-p="' + id + '" aria-label="Precio unitario · pos. ' + esc(r.pos) + '" title="' + esc(priceTip(l)) + '"></span>' +
                '<b role="cell" class="is-r" data-oc-imp="' + id + '">—</b>' +
                '</div>';
        });
        rowsEl.innerHTML = h;
    }

    function markField(key, msg) {
        var f = $('[data-oc-field="' + key + '"]', root);
        if (!f) return;
        var fe = $('[data-oc-fe]', f), inp = $('input', f);
        f.classList.toggle('is-err', !!msg);
        if (inp) inp.setAttribute('aria-invalid', msg ? 'true' : 'false');
        if (fe) { fe.hidden = !msg; fe.textContent = msg || ''; }
    }

    function refresh() {
        var all = allErrors(), ro = !!st.saved;
        // Campos de cabecera: se marcan tras intentar guardar (la fecha también al escribirla).
        ['supplier_id', 'expected_delivery_date', 'warehouse_id', 'payment_terms'].forEach(function (k) {
            var show = k === 'expected_delivery_date' ? (st.tried || st.dateTouched) : st.tried;
            markField(k, ro ? '' : (st.serverErr[k] || (show ? all.fields[k] : '')));
        });
        var n = 0, sub = 0;
        st.lines.forEach(function (l, i) {
            var s = all.lines[i], id = l.row.id;
            var tr = $('[data-oc-row="' + id + '"]', rowsEl);
            if (!tr) return;
            var qErr = st.serverErr['items.' + i + '.quantity'] || (st.tried ? s.qErr : '');
            var pErr = st.serverErr['items.' + i + '.unit_price'] || (st.tried ? s.pErr : '');
            tr.classList.toggle('is-off', !l.on);
            tr.classList.toggle('is-err', !ro && !!(qErr || pErr));
            var cb = $('[data-oc-cb]', tr);
            cb.setAttribute('aria-checked', l.on ? 'true' : 'false');
            cb.textContent = l.on ? '✓' : '';
            cb.disabled = ro;
            var qi = $('[data-oc-q]', tr), pi = $('[data-oc-p]', tr);
            qi.disabled = ro || !l.on; pi.disabled = ro || !l.on;
            qi.classList.toggle('is-bad', !ro && !!qErr); qi.setAttribute('aria-invalid', qErr ? 'true' : 'false');
            pi.classList.toggle('is-bad', !ro && !!pErr); pi.setAttribute('aria-invalid', pErr ? 'true' : 'false');
            qi.title = qErr || ('Máximo ' + l.row.pending + ' (pendiente) · 0 = la posición no va');
            if (pErr) pi.title = pErr; else pi.title = priceTip(l);
            $('[data-oc-imp="' + id + '"]', tr).textContent = s.on && s.imp ? money(s.imp) : '—';
            if (s.on) { n++; sub += s.imp; }
        });
        sub = Math.round(sub * 100) / 100;
        var iva = Math.round(sub * (Number(C.taxRate) || 16)) / 100, tot = Math.round((sub + iva) * 100) / 100;
        var nTxt = n + (n === 1 ? ' posición' : ' posiciones');
        var set = function (k, v) { $all('[data-oc-kpi="' + k + '"]').forEach(function (e) { e.textContent = v; }); };
        set('n', String(n)); set('sub', money(sub)); set('tot', money(tot));
        set('lines', nTxt); set('lines2', nTxt); set('sub2', money(sub)); set('iva', money(iva)); set('tot2', money(tot));

        // Aviso de errores (solo tras intentar guardar)
        var errBox = $('[data-oc-err]', root);
        var serverList = [];
        Object.keys(st.serverErr).forEach(function (k) { serverList.push(st.serverErr[k]); });
        var list = st.tried ? all.list : [];
        serverList.forEach(function (m) { if (list.indexOf(m) < 0) list.push(m); });
        errBox.hidden = ro || !list.length;
        $('[data-oc-err-txt]', errBox).textContent = list.join(' ');

        ['oc-sup', 'oc-wh', 'oc-pay', 'oc-date', 'oc-note'].forEach(function (id) { var e = document.getElementById(id); if (e) e.disabled = ro; });
        $all('[data-oc-open]', root).forEach(function (b) { b.disabled = ro; });
        return all;
    }

    // ---------- guardar ----------
    function payload() {
        var c = chkDate(st.date);
        return {
            supplier_id: st.sup ? st.sup.id : null,
            expected_delivery_date: c.iso || String(st.date || '').trim(),
            warehouse_id: st.wh ? st.wh.id : null,
            payment_terms: st.pay ? st.pay.id : null,
            notes: st.note,
            items: st.lines.map(function (l) {
                var q = num(l.q), p = num(l.p);
                return { sales_order_item_id: l.row.id, quantity: l.on ? (isNaN(q) ? l.q : q) : 0, unit_price: isNaN(p) ? l.p : p };
            })
        };
    }
    function save() {
        if (st.saved || st.busy) return Promise.resolve(!!st.saved);
        st.tried = true;
        st.serverErr = {};
        var all = refresh();
        if (all.list.length) {
            var n = all.list.length;
            status('No se guardó: ' + n + (n === 1 ? ' dato por corregir' : ' datos por corregir'), 'bad');
            focusFirstError();
            return Promise.resolve(false);
        }
        st.busy = true;
        if (SAP.actions) SAP.actions.setEnabled('save', false);
        status('Guardando la orden de compra…', 'info');
        return SAP.fetchJson(C.urls.store, { method: 'POST', body: payload() }).then(function (r) {
            st.busy = false;
            if (r.ok && r.data && r.data.ok) { done(r.data); return true; }
            if (SAP.actions) SAP.actions.setEnabled('save', true);
            var errs = (r.data && r.data.errors) || {};
            Object.keys(errs).forEach(function (k) { st.serverErr[k] = [].concat(errs[k])[0]; });
            if (!Object.keys(st.serverErr).length) st.serverErr._ = (r.data && r.data.message) || 'No se pudo guardar (error ' + r.status + ').';
            refresh();
            var m = Object.keys(st.serverErr).length;
            status('No se guardó: ' + m + (m === 1 ? ' dato por corregir' : ' datos por corregir'), 'bad');
            focusFirstError();
            return false;
        }, function () {
            st.busy = false;
            if (SAP.actions) SAP.actions.setEnabled('save', true);
            status('No se guardó: sin conexión con el servidor. Intenta de nuevo.', 'bad');
            return false;
        });
    }
    function focusFirstError() {
        var el = $('.oc-f.is-err input, .oc-in.is-bad', root);
        if (el && !el.disabled) { try { el.focus(); } catch (e) {} }
    }
    function done(d) {
        st.saved = d;
        setDirty(false);
        if (SAP.actions) { SAP.actions.setEnabled('save', false); SAP.actions.setEnabled('oc-cancel', false); }
        var t = $('[data-oc-title]'); if (t) t.textContent = 'Orden de compra ' + d.po_number;
        var f = $('[data-oc-folio]'); if (f) f.textContent = d.po_number;
        var pill = $('[data-oc-stpill]'); if (pill) pill.classList.add('is-pending');
        var stx = $('[data-oc-st]'); if (stx) stx.textContent = 'Pendiente';
        var rq = $('[data-oc-reqst]'); if (rq) { rq.textContent = '· En orden de compra'; rq.style.color = '#1d4ed8'; }
        var org = $('[data-oc-origin-req]'); if (org) org.textContent = C.order.number + ' · En orden de compra';
        var box = $('[data-oc-saved]', root);
        $('[data-oc-saved-txt]', box).textContent = d.message || ('Orden de compra ' + d.po_number + ' guardada.');
        var lo = $('[data-oc-link-order]', box); if (lo && d.url_order) lo.href = d.url_order;
        box.hidden = false;
        refresh();
        status('Orden de compra ' + d.po_number + ' guardada · Pendiente · la requisición ' + C.order.number + ' pasa a En orden de compra', 'ok');
    }

    // ---------- eventos ----------
    function bind() {
        $all('[data-oc-f4]', root).forEach(function (inp) {
            var kind = inp.getAttribute('data-oc-f4');
            inp.addEventListener('click', function () { openF4(kind); });
            inp.addEventListener('keydown', function (e) {
                if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown') || e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); openF4(kind); }
                else if ((e.key === 'Delete' || e.key === 'Backspace') && st[kind]) { e.preventDefault(); pick(kind, null); }
            });
            var btn = inp.parentNode.querySelector('[data-oc-open]');
            if (btn) btn.addEventListener('click', function () { openF4(kind); });
        });
        var date = document.getElementById('oc-date');
        date.addEventListener('input', function () { st.date = date.value; st.dateTouched = true; delete st.serverErr.expected_delivery_date; setDirty(true); refresh(); });
        date.addEventListener('keydown', function (e) {
            if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); e.stopPropagation(); openCal(); }
        });
        var dBtn = date.parentNode.querySelector('[data-oc-open]');
        if (dBtn) dBtn.addEventListener('click', openCal);
        var note = document.getElementById('oc-note');
        note.addEventListener('input', function () { st.note = note.value; setDirty(true); });

        rowsEl.addEventListener('click', function (e) {
            var cb = e.target.closest && e.target.closest('[data-oc-cb]');
            if (!cb || st.saved) return;
            var l = lineById(cb.getAttribute('data-oc-cb'));
            if (!l) return;
            l.on = !l.on;
            if (l.on && !(num(l.q) > 0)) { l.q = String(l.row.pending); var qi = $('[data-oc-q="' + l.row.id + '"]', rowsEl); if (qi) qi.value = l.q; }
            clearLineErr(l);
            setDirty(true);
            refresh();
        });
        rowsEl.addEventListener('input', function (e) {
            var t = e.target, id;
            if ((id = t.getAttribute('data-oc-q'))) { var l = lineById(id); if (l) { l.q = t.value; clearLineErr(l); } }
            else if ((id = t.getAttribute('data-oc-p'))) { var m = lineById(id); if (m) { m.p = t.value; m.pEdited = true; clearLineErr(m); } }
            else return;
            setDirty(true);
            refresh();
        });
        rowsEl.addEventListener('change', function (e) {
            var t = e.target, id = t.getAttribute('data-oc-p');
            if (!id) return;
            var l = lineById(id), v = num(t.value);
            if (l && !isNaN(v) && v >= 0) { l.p = v.toFixed(2); t.value = l.p; }
        });

        document.addEventListener('sap:action', function (e) {
            if (e.detail && e.detail.id === 'save') { e.preventDefault(); save(); }
        });
        if (SAP.dirty) SAP.dirty.onSave(function () { return save(); });
        if (SAP.dirty && SAP.dirty.onLeave) SAP.dirty.onLeave(function () {
            return { title: 'Tienes cambios sin guardar', message: 'Si sales ahora no se crea la orden de compra de ' + C.order.number + '. Guárdala antes con «Guardar» o sigue editando.' };
        });
    }
    function lineById(id) { for (var i = 0; i < st.lines.length; i++) if (String(st.lines[i].row.id) === String(id)) return st.lines[i]; return null; }
    function clearLineErr(l) { var i = st.lines.indexOf(l); delete st.serverErr['items.' + i + '.quantity']; delete st.serverErr['items.' + i + '.unit_price']; delete st.serverErr.items; }

    function init() {
        root = document.getElementById('ocRoot');
        rowsEl = root && $('[data-oc-rows]', root);
        if (!root || !rowsEl) return;
        st.lines = (C.rows || []).map(function (r) {
            return { row: r, on: Number(r.pending) > 0, q: String(r.pending), p: Number(r.price || 0).toFixed(2), pEdited: false, fromSup: false };
        });
        if (C.order && C.order.warehouse_id) {
            (C.warehouses || []).forEach(function (w) { if (w.id === C.order.warehouse_id) st.wh = w; });
            if (st.wh) document.getElementById('oc-wh').value = KINDS.wh.text(st.wh);
        }
        buildRows();
        bind();
        refresh();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
