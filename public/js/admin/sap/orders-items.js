/*
 * Pedidos v2 · Partidas (rejilla ALV de posiciones + detalle de posición). Porta la Zona 2 / Zona 3 de
 * Pedido-crear.dc.html (derivada de Cotizacion-crear) sobre las mismas clases qi- de quotes-items.css.
 *
 * var api = window.OrdersItems.mount(rootEl, {
 *   items, editable, currency, f4Url ('…/__ENTITY__'), warehouses [{id, code, name}], productUrl ('…/__ID__'),
 *   warehouse_id, warehouse_code (cabecera), generalDate ('Y-m-d' de la cabecera),
 *   canDeliver(line) → [bool, motivo], onDeliver(line)
 * });
 * Cada item (contrato QV2_ORDER_DOC): {id, quote_item_id, product_id, sku, name, unit, qty_ordered, qty_delivered, qty_pending,
 *   warehouse_id, delivery_date, unit_price|null, discount_percent|null, amount|null, situation:{key,label,tone},
 *   deliveries:[{id, quantity, delivered_on, remision, warehouse_code, user}], legacy_delivered, locked}
 * api.getItems()   → items del payload de guardado ({id?, quote_item_id?, product_id, name, unit, qty_ordered, warehouse_id,
 *                    delivery_date, unit_price, discount_percent})
 * api.replaceAll(items) · api.applyServerItem(item) · api.setHeader({warehouse_id, warehouse_code, generalDate, currency})
 * api.getLines() · api.selectedLine() · api.validate() → [mensajes] · api.markServerErrors([{index, msg}]) · api.count()
 * api.onChange(fn) · api.onSelect(fn) · api.focus() · api.setEditable(bool) · api.render()
 * Reglas de Editar: una posición con entregas (locked) no se borra, no cambia material ni almacén y su cantidad
 * no baja de lo entregado; el motivo sale en la barra de estado. ES5, sin build. Usa SAP.f4, SAP.status, SAP.datepicker.
 */
(function () {
    'use strict';
    if (window.OrdersItems) return;
    var SAP = window.SAP = window.SAP || {};

    // ---------- utilidades ----------
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function norm(s) { return String(s == null ? '' : s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); }
    function num(v) {
        if (typeof v === 'number') return isFinite(v) ? v : null;
        var s = String(v == null ? '' : v).replace(/[$,\s%]/g, '').replace(/(USD|MXN)$/i, '');
        if (s === '' || s === '-' || s === '.') return null;
        var n = Number(s);
        return isFinite(n) ? n : null;
    }
    function r2(n) { return Math.round((Number(n) || 0) * 100 + (n >= 0 ? 1e-9 : -1e-9)) / 100; }
    function clamp(n, a, b) { return Math.min(Math.max(Number(n) || 0, a), b); }
    var F2 = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    var FI = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 });
    var FP = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 2 });
    function fmtN(n) { return F2.format(Number(n) || 0); }
    function money(n, cur) { return (n < 0 ? '-$' : '$') + F2.format(Math.abs(Number(n) || 0)) + (cur === 'USD' ? ' USD' : ''); }
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }
    function getJson(url) {
        if (SAP.fetchJson) return SAP.fetchJson(url);
        return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() }, credentials: 'same-origin' })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, status: r.status, data: d }; }, function () { return { ok: false, status: r.status, data: null }; }); });
    }
    function qs(params) {
        var parts = [];
        Object.keys(params).forEach(function (k) {
            var v = params[k];
            if (v == null || v === '') return;
            parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v));
        });
        return parts.length ? '?' + parts.join('&') : '';
    }
    function svg(d, w, sw) {
        return '<svg width="' + (w || 13) + '" height="' + (w || 13) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>';
    }
    var IC = {
        search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        detail: 'M15 12h-5M15 8h-5M19 17V5a2 2 0 0 0-2-2H4M8 21h12a2 2 0 0 0 2-2v-1a1 1 0 0 0-1-1H11a1 1 0 0 0-1 1v1a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v2a1 1 0 0 0 1 1h3',
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        sort: 'm21 16-4 4-4-4M17 20V4M3 8l4-4 4 4M7 4v16',
        filter: 'M22 3H2l8 9.46V19l4 2v-8.54L22 3z',
        sigma: 'M18 7V5a1 1 0 0 0-1-1H6.5a.5.5 0 0 0-.4.8l4.5 6a2 2 0 0 1 0 2.4l-4.5 6a.5.5 0 0 0 .4.8H17a1 1 0 0 0 1-1v-2',
        cols: 'M12 3v18M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z',
        plus: 'M12 5v14M5 12h14',
        up: 'm18 15-6-6-6 6',
        down: 'm6 9 6 6 6-6',
        x: 'M18 6 6 18M6 6l12 12',
        cal: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z',
        truck: 'M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2M15 18H9M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14M17 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM7 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z',
        lock: 'M5 11h14a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2ZM7 11V7a5 5 0 0 1 10 0v4'
    };
    var UMC = {
        pieza: ['PZA', 'Pieza'], juego: ['JGO', 'Juego'], kit: ['KIT', 'Kit'], metro: ['M', 'Metro'], kg: ['KG', 'Kilogramo'],
        litro: ['L', 'Litro'], servicio: ['SER', 'Unidad de servicio'], cubeta: ['CUB', 'Cubeta']
    };
    function umOf(unit) {
        var k = String(unit || 'pieza').toLowerCase();
        if (UMC[k]) return UMC[k];
        return [String(unit).slice(0, 4).toUpperCase(), String(unit)];
    }

    // ---------- fechas: ISO aaaa-mm-dd, se muestran «06 ene 2027», se copian dd/mm/aaaa ----------
    var MES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    var DATE_FMTS = 'usa dd/mm/aaaa, d/m/aa, aaaa-mm-dd, dd-mm-aaaa o «13 dic 2026»';
    function isIso(x) { return /^\d{4}-\d{2}-\d{2}$/.test(String(x || '')); }
    function dTxt(iso) { if (!isIso(iso)) return ''; var p = iso.split('-'); return p[2] + ' ' + MES[Number(p[1]) - 1] + ' ' + p[0]; }
    function dSlash(iso) { if (!isIso(iso)) return ''; var p = iso.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
    function dAdd(iso, n) { var p = iso.split('-').map(Number); return new Date(Date.UTC(p[0], p[1] - 1, p[2] + n)).toISOString().slice(0, 10); }
    function dDays(a, b) { var x = a.split('-').map(Number), y = b.split('-').map(Number); return Math.round((Date.UTC(y[0], y[1] - 1, y[2]) - Date.UTC(x[0], x[1] - 1, x[2])) / 864e5); }
    function mkD(y, m, d) {
        if (!(y >= 2000 && y <= 2099 && m >= 1 && m <= 12 && d >= 1 && d <= 31)) return null;
        var x = new Date(Date.UTC(y, m - 1, d));
        return x.getUTCMonth() === m - 1 && x.getUTCDate() === d ? x.toISOString().slice(0, 10) : null;
    }
    function yy(s) { return s.length === 2 ? 2000 + Number(s) : Number(s); }
    function todayIso() {
        if (SAP.datepicker && SAP.datepicker.today) return SAP.datepicker.today();
        if (window.SAP_TODAY && isIso(window.SAP_TODAY)) return window.SAP_TODAY;
        var n = new Date();
        return n.getFullYear() + '-' + (n.getMonth() < 9 ? '0' : '') + (n.getMonth() + 1) + '-' + (n.getDate() < 10 ? '0' : '') + n.getDate();
    }
    function parseD(txt) {
        var t = String(txt == null ? '' : txt).trim().replace(/^"|"$/g, '').trim();
        if (!t) return '';
        var m = t.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/);
        if (m) return mkD(+m[1], +m[2], +m[3]);
        m = t.match(/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2}|\d{4})$/);
        if (m) return mkD(yy(m[3]), +m[2], +m[1]);
        m = norm(t).match(/^(\d{1,2})[\s\-\/.]*(?:de\s+)?([a-z]{3})[a-z]*\.?(?:\s+de)?[\s\-\/.]+(\d{2}|\d{4})$/);
        if (m) { var i = MES.indexOf(m[2] === 'set' ? 'sep' : m[2]); return i < 0 ? null : mkD(yy(m[3]), i + 1, +m[1]); }
        return null;
    }
    // Tiempo de entrega del catálogo → fecha (misma regla que Cotizaciones).
    function leadIso(txt, base) {
        var b = base || todayIso(), s = norm(txt);
        if (!s) return '';
        if (isIso(s)) return s;
        if (/inmediat/.test(s)) return b;
        var ns = (s.match(/\d+/g) || []).map(Number);
        if (!ns.length) return '';
        var n = Math.max.apply(null, ns);
        if (/habil/.test(s)) {
            var d = b, k = 0;
            while (k < n) { d = dAdd(d, 1); var w = new Date(d + 'T00:00:00Z').getUTCDay(); if (w !== 0 && w !== 6) k++; }
            return d;
        }
        if (/semana/.test(s)) return dAdd(b, n * 7);
        if (/mes/.test(s)) return dAdd(b, n * 30);
        if (/dia/.test(s)) return dAdd(b, n);
        return '';
    }

    // Columnas (CQ_COLS de Pedido-crear.dc.html).
    var COLS = [
        { k: 'pos', l: 'Pos', tip: 'Número de posición; avanza de 10 en 10, como en SAP. El candado marca las posiciones con entregas.', w: 50, a: 'right' },
        { k: 'sku', l: 'Material', tip: 'Clave del producto del catálogo; F4 o doble clic lo busca. Con entregas registradas no se cambia.', w: 112, ed: true },
        { k: 'name', l: 'Descripción', tip: 'Descripción del material. Con SKU del catálogo viene del catálogo y no se modifica; en líneas libres se escribe.', w: 0, ed: true },
        { k: 'qty', l: 'Cant. pedida', tip: 'Cantidad pedida (entero). No puede quedar por debajo de lo ya entregado.', w: 80, a: 'right', ed: true },
        { k: 'dlv', l: 'Entregada', tip: 'Cantidad entregada: suma de las entregas registradas con «Registrar entrega…» (más las anteriores al registro).', w: 74, a: 'right' },
        { k: 'pen', l: 'Pendiente', tip: 'Pendiente = pedida − entregada.', w: 74, a: 'right' },
        { k: 'unit', l: 'UM', tip: 'Unidad de medida (unidad del producto).', w: 44, nosort: true },
        { k: 'wh', l: 'Almacén', tip: 'Almacén que surte la posición; F4 lo busca. Vacío: toma el de la cabecera. Con entregas registradas no se cambia.', w: 70, ed: true },
        { k: 'lead', l: 'Fecha de entrega', tip: 'Fecha de entrega de la posición. Calendario: icono, F4 o Alt+↓; también se escribe (dd/mm/aaaa) o se pega de Excel. Vacía: toma la fecha general de la cabecera.', w: 118, ed: true },
        { k: 'price', l: 'Precio', tip: 'Precio unitario sin IVA, copiado de la cotización. «—» cuando el pedido no tiene precio registrado.', w: 96, a: 'right', ed: true },
        { k: 'imp', l: 'Importe', tip: 'Importe de la posición: cantidad × precio, menos descuento, sin IVA. «—» sin precio.', w: 104, a: 'right' },
        { k: 'sit', l: 'Situación', tip: 'Pendiente · Parcial (con entregas) · Atrasado (la fecha de entrega ya pasó con pendiente) · Completo (sin pendiente) · Cancelado.', w: 136, nosort: true }
    ];
    var LOCKED_COLS = ['pos', 'sku', 'name', 'qty', 'imp'];
    var EMPTY = ['new-0', 'new-1', 'new-2'];
    var PTABS = [{ n: 'Datos del material' }, { n: 'Cantidades' }, { n: 'Entrega' }, { n: 'Condiciones' }, { n: 'Historial de la partida' }];
    var FIELD_LBL = { sku: 'Material', name: 'Descripción', qty: 'Cant. pedida', price: 'Precio', disc: 'Desc. %', date: 'Fecha de entrega', wh: 'Almacén' };
    var HELP_EDIT = 'Material y Almacén: lupa, F4 o doble clic · Fecha: F4 calendario, Ctrl+V pega de Excel · F2 edita · Esc cancela';
    var HIDDEN_KEY = 'ov2.items.hidden';
    var TONE_CLS = { ok: 'good', warn: 'warn', bad: 'bad', info: 'plain', neu: 'muted' };

    function colLbl(k) { for (var i = 0; i < COLS.length; i++) if (COLS[i].k === k) return COLS[i].l; return k; }
    function colOf(k) { for (var i = 0; i < COLS.length; i++) if (COLS[i].k === k) return COLS[i]; return null; }

    function mount(root, opts) {
        opts = opts || {};
        if (root && root.__oiApi) return root.__oiApi;
        var gridEl = root.querySelector('[data-qi-grid]');
        var barEl = root.querySelector('[data-qi-bar]');
        var detEl = root.querySelector('[data-qi-detail]');
        var infoEl = root.querySelector('[data-qi-info]');
        var chipsEl = root.querySelector('[data-qi-chips]');
        var helpEl = root.querySelector('[data-qi-help]');
        var hidden = [];
        try { hidden = JSON.parse(localStorage.getItem(HIDDEN_KEY) || '[]') || []; } catch (e) { hidden = []; }

        var st = {
            lines: [], seq: 0,
            editable: opts.editable !== undefined ? !!opts.editable : root.getAttribute('data-editable') !== '0',
            currency: opts.currency || 'MXN',
            f4Url: opts.f4Url || '',
            productUrl: opts.productUrl || root.getAttribute('data-product-url') || '',
            warehouses: (opts.warehouses || []).slice(),
            whId: opts.warehouse_id ? parseInt(opts.warehouse_id, 10) || null : null,
            whCode: opts.warehouse_code || '',
            generalDate: isIso(opts.generalDate) ? opts.generalDate : '',
            cancelled: !!opts.cancelled,
            selRow: null, selCol: 'sku', editing: null, draft: '',
            sortKey: '', sortDir: 1, filterQ: '', filterOpen: false, colsOpen: false,
            hidden: hidden, showTotals: true, detOpen: true, pTab: 0,
            validated: false, serverErr: {}, listeners: [], selListeners: []
        };

        // ---------- almacenes ----------
        function whById(id) {
            if (!id) return null;
            for (var i = 0; i < st.warehouses.length; i++) if (String(st.warehouses[i].id) === String(id)) return st.warehouses[i];
            return null;
        }
        function whCodeOf(w) { return w ? (w.code || norm(w.name || '').replace(/[^a-z]/g, '').slice(0, 3).toUpperCase() || ('#' + w.id)) : ''; }
        function lineWhCode(l) {
            if (l.warehouse_id) { var w = whById(l.warehouse_id); return w ? whCodeOf(w) : (l.whCode || ('#' + l.warehouse_id)); }
            return '';
        }
        function headWhCode() {
            if (!st.whId) return '';
            var w = whById(st.whId);
            return w ? whCodeOf(w) : (st.whCode || ('#' + st.whId));
        }
        function resolveWh(txt) {
            var t = norm(txt);
            if (!t) return { id: null };
            for (var i = 0; i < st.warehouses.length; i++) {
                var w = st.warehouses[i];
                if (norm(whCodeOf(w)) === t || norm(w.name) === t || String(w.id) === t) return w;
            }
            var hits = st.warehouses.filter(function (w) { return norm(w.name).indexOf(t) >= 0 || norm(whCodeOf(w)).indexOf(t) === 0; });
            return hits.length === 1 ? hits[0] : null;
        }

        // ---------- líneas ----------
        function newUid() { st.seq += 1; return 'L' + st.seq; }
        function pick(o, keys) { for (var i = 0; i < keys.length; i++) if (o[keys[i]] !== undefined && o[keys[i]] !== null) return o[keys[i]]; return null; }
        function lineFrom(p) {
            p = p || {};
            var sku = pick(p, ['sku', 'product_sku']) || '';
            if (sku === '—') sku = '';
            var qty = num(pick(p, ['qty_ordered', 'qty', 'quantity_ordered', 'quantity']));
            var dl = num(pick(p, ['qty_delivered', 'delivered', 'quantity_delivered']));
            var price = num(pick(p, ['unit_price', 'price']));
            var disc = num(pick(p, ['discount_percent', 'disc']));
            var date = String(pick(p, ['delivery_date', 'date']) || '').slice(0, 10);
            var dels = Array.isArray(p.deliveries) ? p.deliveries.slice() : [];
            var legacy = num(p.legacy_delivered) || 0;
            var l = {
                uid: newUid(),
                id: p.id ? parseInt(p.id, 10) || null : null,
                quote_item_id: p.quote_item_id ? parseInt(p.quote_item_id, 10) || null : null,
                product_id: p.product_id ? parseInt(p.product_id, 10) || null : null,
                sku: String(sku || ''),
                name: String(pick(p, ['name', 'product_name']) || ''),
                unit: p.unit || 'pieza',
                qty: qty == null ? 1 : Math.round(qty),
                delivered: dl == null ? 0 : Math.round(dl),
                warehouse_id: p.warehouse_id ? parseInt(p.warehouse_id, 10) || null : null,
                whCode: p.warehouse_code || (p.warehouse && p.warehouse.code) || '',
                date: isIso(date) ? date : '',
                price: price,
                disc: disc,
                lead: String(pick(p, ['lead', 'lead_time', 'delivery_time']) || ''),
                situation: p.situation && typeof p.situation === 'object' ? p.situation : null,
                deliveries: dels,
                legacy: legacy,
                locked: !!p.locked || dels.length > 0 || (dl || 0) > 0,
                stale: false,
                hist: []
            };
            return l;
        }
        function isCat(l) { return !!(l && l.product_id); }
        function lineByUid(uid) { for (var i = 0; i < st.lines.length; i++) if (st.lines[i].uid === uid) return st.lines[i]; return null; }
        function idxOf(uid) { for (var i = 0; i < st.lines.length; i++) if (st.lines[i].uid === uid) return i; return -1; }
        function posOf(uid) { var i = idxOf(uid); return i < 0 ? 0 : (i + 1) * 10; }
        function isItem(rk) { return !!lineByUid(rk); }
        function pending(l) { return Math.max(0, (Number(l.qty) || 0) - (Number(l.delivered) || 0)); }
        function fmtVal(k, v) {
            if (k === 'price') return v == null ? 'sin precio' : money(v, st.currency);
            if (k === 'disc') return v == null ? '—' : FP.format(v) + ' %';
            if (k === 'date') return v ? dTxt(v) : 'vacía';
            return v === '' || v == null ? 'vacío' : String(v);
        }
        function setField(l, k, v, label) {
            var old = l[k];
            if (String(old) === String(v)) return false;
            l[k] = v;
            var f = FIELD_LBL[label || k];
            if (f) l.hist.push({ f: f, a: label === 'wh' ? (whCodeOf(whById(old)) || 'cabecera') : fmtVal(k, old), b: label === 'wh' ? (whCodeOf(whById(v)) || 'cabecera') : fmtVal(k, v) });
            if (k === 'qty' || k === 'warehouse_id' || k === 'product_id') l.stale = true;
            return true;
        }
        function loadItems(items) {
            st.lines = [];
            (items || []).forEach(function (it) { st.lines.push(lineFrom(it)); });
            st.selRow = st.lines.length ? st.lines[0].uid : (st.editable ? 'new-0' : null);
            st.serverErr = {};
        }
        loadItems(opts.items);

        // ---------- cálculos ----------
        function calc() {
            var sub = 0, noPrice = 0, qty = 0, dlv = 0;
            var rows = st.lines.map(function (l, i) {
                var q = Number(l.qty) || 0;
                var imp = null;
                if (l.price != null) { imp = r2(q * l.price * (1 - clamp(l.disc || 0, 0, 100) / 100)); sub += imp; } else noPrice++;
                qty += q; dlv += Number(l.delivered) || 0;
                return { l: l, pos: (i + 1) * 10, imp: imp };
            });
            var by = {};
            rows.forEach(function (x) { by[x.l.uid] = x; });
            return { rows: rows, by: by, subtotal: r2(sub), noPrice: noPrice, qty: qty, dlv: dlv, pen: Math.max(0, qty - dlv) };
        }

        // ---------- validación ----------
        function computeErrors() {
            var E = [];
            if (!st.lines.length) E.push({ uid: 'new-0', col: 'sku', msg: 'Agrega al menos una partida: escribe un material en la primera fila vacía o usa «Agregar».' });
            st.lines.forEach(function (l, i) {
                var pos = (i + 1) * 10, nm = l.name.trim() || 'sin texto';
                var add = function (col, m) { E.push({ uid: l.uid, col: col, msg: 'Partida ' + pos + ' («' + nm + '»): ' + m }); };
                if (!l.name.trim()) add('name', 'escribe la descripción.');
                if (!(l.qty > 0) || Math.round(l.qty) !== l.qty) add('qty', 'la cantidad pedida debe ser un entero mayor a 0.');
                else if (l.qty < l.delivered) add('qty', 'la cantidad pedida no puede quedar por debajo de lo entregado (' + FI.format(l.delivered) + ').');
                if (l.price != null && l.price < 0) add('price', 'el precio no puede ser negativo.');
                if (l.disc != null && (l.disc < 0 || l.disc > 100)) add('price', 'el descuento va de 0 a 100 %.');
            });
            Object.keys(st.serverErr).forEach(function (uid) {
                if (lineByUid(uid)) E.push({ uid: uid, col: st.serverErr[uid].col || 'qty', msg: st.serverErr[uid].msg });
            });
            return E;
        }
        function errorsNow() { return st.validated || Object.keys(st.serverErr).length ? computeErrors() : []; }
        function cellErr(E, uid, col) { for (var i = 0; i < E.length; i++) if (E[i].uid === uid && E[i].col === col) return E[i]; return null; }

        // Situación de la posición: misma regla que OrderPresenter::situation (cancelado → completo → atrasado → parcial → pendiente),
        // calculada aquí para que siga a la cantidad y la fecha mientras se edita.
        function sitOf(l) {
            if (st.cancelled || (l.situation && l.situation.key === 'cancelado')) return { label: 'Cancelado', tone: 'bad', tip: 'El pedido está cancelado' };
            var q = Number(l.qty) || 0, d = Number(l.delivered) || 0, T = todayIso();
            if (q > 0 && d >= q) return { label: 'Completo', tone: 'ok', tip: 'Sin pendiente: se entregó todo lo pedido' };
            if (l.date && l.date < T) return { label: 'Atrasado', tone: 'bad', tip: 'La fecha de entrega (' + dTxt(l.date) + ') ya pasó y quedan ' + FI.format(q - d) + ' por entregar' };
            if (d > 0) return { label: 'Parcial', tone: 'warn', tip: 'Entregadas ' + FI.format(d) + ' de ' + FI.format(q) + ' · pendiente ' + FI.format(q - d) };
            return { label: 'Pendiente', tone: 'neu', tip: 'Sin entregas todavía' + (l.date ? ' · entrega ' + dTxt(l.date) : '') };
        }
        function semOf(x, E) {
            var errs = E.filter(function (e) { return e.uid === x.l.uid; });
            if (errs.length) return ['bad', 'Error: ' + errs.map(function (e) { return e.msg.split('): ').slice(1).join('): ') || e.msg; }).join(' · '), 'Error'];
            if (!x.l.name.trim()) return ['warn', 'Incompleta: falta la descripción', 'Incompleta'];
            if (x.l.price == null) return ['warn', 'Sin precio registrado: el importe sale como «—»', 'Sin precio'];
            var s = sitOf(x.l);
            if (s.tone === 'bad') return ['warn', s.label + ': ' + s.tip, s.label];
            return ['ok', 'Completa' + (x.l.locked ? ' · con entregas registradas' : ''), 'Completa'];
        }

        // ---------- barra de estado ----------
        function say(tone, msg, o) {
            tone = tone === 'note' ? 'info' : (tone || 'info');
            if (SAP.status) SAP.status(msg, tone, o || {});
            else if (helpEl) { helpEl.textContent = msg; helpEl.setAttribute('data-tone', tone); }
        }
        function changed(reason) {
            st.listeners.forEach(function (fn) { try { fn(api, reason || 'items'); } catch (e) { if (window.console) console.error(e); } });
        }
        var lastSel = null;
        function selChanged() {
            var l = lineByUid(st.selRow);
            var key = l ? l.uid + ':' + l.qty + ':' + l.delivered : '';
            if (key === lastSel) return;
            lastSel = key;
            st.selListeners.forEach(function (fn) { try { fn(l ? lineApi(l) : null); } catch (e) { if (window.console) console.error(e); } });
        }

        // ---------- vista ----------
        function visCols() { return COLS.filter(function (c) { return st.hidden.indexOf(c.k) < 0; }); }
        function dispRows(C) {
            var d = C.rows.slice();
            if (st.filterQ.trim()) {
                var q = norm(st.filterQ);
                d = d.filter(function (x) { return norm(x.l.sku + ' ' + x.l.name + ' ' + lineWhCode(x.l) + ' ' + dTxt(x.l.date) + ' ' + dSlash(x.l.date) + ' ' + sitOf(x.l).label).indexOf(q) >= 0; });
            }
            if (st.sortKey) {
                var k = st.sortKey, dir = st.sortDir;
                var val = function (x) {
                    return { pos: x.pos, sku: x.l.sku, name: x.l.name, qty: x.l.qty, dlv: x.l.delivered, pen: pending(x.l), wh: lineWhCode(x.l) || headWhCode(), lead: x.l.date || '', price: x.l.price == null ? -1 : x.l.price, imp: x.imp == null ? -1 : x.imp }[k];
                };
                d.sort(function (a, b) {
                    var x = val(a), y = val(b);
                    return (typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), 'es')) * dir;
                });
            }
            return d;
        }
        function rowKeys(C) { var keys = dispRows(C).map(function (x) { return x.l.uid; }); return st.editable ? keys.concat(EMPTY) : keys; }
        function colKeys() { return visCols().map(function (c) { return c.k; }); }

        // ---------- celdas ----------
        function cellView(x, k) {
            var l = x.l;
            switch (k) {
                case 'pos': return [String(x.pos), ''];
                case 'sku': return l.sku ? [l.sku, l.product_id && st.productUrl ? 'link' : 'mono'] : ['Libre', 'muted'];
                case 'name': return l.name ? [l.name, ''] : ['Sin descripción', 'muted'];
                case 'qty': return [FI.format(l.qty || 0), ''];
                case 'dlv': return [FI.format(l.delivered || 0), l.delivered ? '' : 'muted'];
                case 'pen': var p = pending(l); return [FI.format(p), p ? 'strong' : 'muted'];
                case 'unit': return [umOf(l.unit)[0], ''];
                case 'wh':
                    var c = lineWhCode(l);
                    if (c) return [c, 'mono'];
                    var hc = headWhCode();
                    return [hc ? hc + ' (cab.)' : '—', 'muted'];
                case 'lead': return l.date ? [dTxt(l.date), ''] : [st.generalDate ? dTxt(st.generalDate) + ' (gral.)' : '—', 'muted'];
                case 'price': return l.price != null ? [fmtN(l.price), ''] : ['—', 'muted'];
                case 'imp': return x.imp != null ? [fmtN(x.imp), 'strong'] : ['—', 'muted'];
                case 'sit': var s = sitOf(l); return [s.label, TONE_CLS[s.tone] || 'plain'];
                default: return ['', ''];
            }
        }
        function lockMsg(rk, what) { return 'Pos. ' + posOf(rk) + ' tiene entregas registradas: ' + what; }
        function canEdit(rk, ck) {
            if (!st.editable) return [false, 'Visualizar: el pedido no se puede modificar aquí'];
            var col = colOf(ck);
            if (ck === 'dlv') return [false, '«Entregada» se registra con «Registrar entrega…» (posición seleccionada)'];
            if (ck === 'pen') return [false, '«Pendiente» = pedida − entregada: se calcula'];
            if (ck === 'sit') return [false, '«Situación» se calcula con la existencia del almacén al guardar'];
            if (!col || !col.ed) return [false, '«' + colLbl(ck) + '» se calcula: no se edita en la celda'];
            var l = lineByUid(rk);
            if (!l) return ck === 'sku' || ck === 'name' ? [true, ''] : [false, 'Fila vacía: empieza por el material o la descripción'];
            if (ck === 'sku' && l.locked) return [false, lockMsg(rk, 'no se cambia el material')];
            if (ck === 'wh' && l.locked) return [false, lockMsg(rk, 'no se cambia el almacén')];
            if (ck === 'name' && isCat(l)) return [false, 'Pos. ' + posOf(rk) + ' · Descripción: viene del catálogo; no se modifica'];
            return [true, ''];
        }
        function rawOf(rk, ck) {
            var l = lineByUid(rk);
            if (!l) return '';
            if (ck === 'price') return l.price != null ? String(l.price) : '';
            if (ck === 'qty') return String(l.qty || '');
            if (ck === 'lead') return dSlash(l.date);
            if (ck === 'wh') return lineWhCode(l);
            return String(l[ck] == null ? '' : l[ck]);
        }
        var rootId = 'o' + Math.floor(Math.random() * 1e6).toString(36);
        function cellId(rk, ck) { return 'oi-' + rootId + '-' + rk + '-' + ck; }
        function gridTemplate(cols) { return '26px 22px ' + cols.map(function (c) { return c.w ? c.w + 'px' : 'minmax(150px, 1fr)'; }).join(' '); }
        function gridMinWidth(cols) { return 48 + cols.reduce(function (a, c) { return a + (c.w || 150); }, 0); }

        function leadTip(l) {
            var T = todayIso();
            return (l.date ? dTxt(l.date) + ' (' + dSlash(l.date) + ')' + (l.date < T ? ' · anterior a hoy' : '') + ' · ' : 'Sin fecha propia: toma la general ' + (st.generalDate ? dTxt(st.generalDate) : '—') + ' · ') +
                (st.editable ? 'icono, F4 o Alt+↓ abre el calendario · F2 o escribe dd/mm/aaaa · Ctrl+C / Ctrl+V (varias filas de Excel llenan hacia abajo) · Supr la vacía' : 'solo lectura');
        }
        function cellHtml(rk, x, col, E) {
            var isSel = rk === st.selRow && col.k === st.selCol;
            var isEd = !!(st.editing && st.editing.row === rk && st.editing.col === col.k);
            var l = x ? x.l : null;
            var err = l ? cellErr(E, l.uid, col.k) : (rk === 'new-0' && col.k === 'sku' ? cellErr(E, 'new-0', 'sku') : null);
            var ce = l ? canEdit(rk, col.k) : [true, ''];
            var ro = !!l && !ce[0];
            var t = x ? cellView(x, col.k) : ['', ''];
            var cls = 'qi-c' + (col.a === 'right' ? ' qi-c--r' : '') + (ro ? ' qi-c--ro' : '') + (isSel ? ' is-sel' : '') + (err ? ' is-err' : '') + (isEd ? ' is-ed' : '');
            var title;
            if (err) title = err.msg;
            else if (l) title = colLbl(col.k) + ' · pos. ' + x.pos + (col.k === 'lead' ? ' · ' + leadTip(l) : (ro ? ' · ' + ce[1] : (col.k === 'sku' || col.k === 'wh' ? ' · lupa, F4 o doble clic para buscar · F2 escribe la clave' : ' · doble clic o F2 para editar')));
            else title = col.k === 'sku' ? 'Fila vacía: lupa, F4 o doble clic para agregar materiales · o escribe el SKU' : (col.k === 'name' ? 'Fila vacía: escribe una descripción (línea libre)' : '');
            if (l && col.k === 'sit') title = sitOf(l).tip;
            var aria = (l ? 'Posición ' + x.pos : 'Fila vacía') + ', ' + colLbl(col.k) + (t[0] ? ': ' + t[0] : '') + (err ? ', error' : '');
            var h = '<div class="' + cls + '" id="' + cellId(rk, col.k) + '" role="gridcell" data-r="' + esc(rk) + '" data-k="' + col.k + '" title="' + esc(title) + '" aria-label="' + esc(aria) + '"' + (isSel ? ' aria-selected="true"' : '') + '>';
            if (isEd) {
                var ph = !l && col.k === 'sku' ? 'SKU o nombre…' : (col.k === 'lead' ? 'dd/mm/aaaa' : (col.k === 'wh' ? 'Clave' : ''));
                h += '<input class="qi-in' + (col.a === 'right' ? ' qi-in--r' : '') + '" data-qi-ed value="' + esc(st.draft) + '" placeholder="' + esc(ph) + '" aria-label="Editar ' + esc(aria) + '"' + (col.k === 'qty' ? ' inputmode="numeric"' : (col.k === 'price' ? ' inputmode="decimal"' : '')) + ' autocomplete="off">';
            } else if (!l) {
                h += col.k === 'sku' && rk === 'new-0' ? '<span class="qi-t qi-t--ph">Nuevo material…</span>' : '<span class="qi-t"></span>';
            } else if (t[1] === 'link') {
                h += '<span class="qi-t"><a class="qi-link" tabindex="-1" target="_blank" rel="noopener" href="' + esc(st.productUrl.replace('__ID__', l.product_id)) + '" title="Abrir el material ' + esc(t[0]) + '">' + esc(t[0]) + '</a></span>';
            } else if (col.k === 'pos' && l.locked) {
                h += '<span class="qi-t qi-t--mono oi-lockpos" title="' + esc('Pos. ' + x.pos + ' con entregas: no se borra, no cambia material ni almacén, la cantidad no baja de lo entregado') + '">' + svg(IC.lock, 10, 2.4) + esc(t[0]) + '</span>';
            } else {
                h += '<span class="qi-t qi-t--' + (t[1] || 'plain') + (col.k === 'pos' || col.k === 'sku' ? ' qi-t--mono' : '') + '">' + esc(t[0]) + '</span>';
            }
            if ((col.k === 'sku' || col.k === 'wh') && !isEd && st.editable && !(l && l.locked) && (col.k === 'sku' || l)) {
                var lbl = col.k === 'wh' ? 'Elegir almacén de la pos. ' + x.pos + ' (F4)' : (l ? 'Cambiar el material de la pos. ' + x.pos + ' (F4)' : 'Buscar materiales para agregar partidas (F4)');
                h += '<button type="button" class="qi-lupa" tabindex="-1" data-qi-lupa="' + esc(rk) + '" data-col="' + col.k + '" aria-label="' + esc(lbl) + '" title="' + esc(lbl) + '">' + svg(IC.search, 12) + '</button>';
            }
            if (col.k === 'lead' && !isEd && st.editable && l) {
                var cl = 'Calendario · fecha de entrega de la pos. ' + x.pos + ' (F4)';
                h += '<button type="button" class="qi-lupa qi-cal" tabindex="-1" data-qi-cal="' + esc(rk) + '" aria-label="' + esc(cl) + '" title="' + esc(cl) + '">' + svg(IC.cal, 12) + '</button>';
            }
            return h + '</div>';
        }

        // ---------- render ----------
        var focusAfter = false;
        function renderGrid(C, E) {
            var cols = visCols();
            var rs = 'grid-template-columns:' + gridTemplate(cols) + ';min-width:' + gridMinWidth(cols) + 'px';
            var disp = dispRows(C);
            var h = '<div class="qi-row qi-row--head" role="row" style="' + rs + '"><span class="qi-hc" role="columnheader"></span>';
            h += '<span class="qi-hc" role="columnheader" aria-label="Semáforo" title="Semáforo de estatus"><span class="qi-semhd"></span></span>';
            cols.forEach(function (c, ci) {
                var arrow = st.sortKey === c.k ? (st.sortDir === 1 ? '▲' : '▼') : '';
                h += '<span class="qi-ghw"><button type="button" class="qi-gh' + (c.a === 'right' ? ' qi-gh--r' : '') + (c.k === st.selCol ? ' is-col' : '') + '" role="columnheader" tabindex="-1" data-qi-sort="' + c.k + '" title="' + esc(c.tip + (c.nosort ? '' : ' · Clic ordena por ' + c.l)) + '">' +
                    esc(c.l) + (arrow ? '<span class="qi-arrow">' + arrow + '</span>' : '') + '</button><span role="tooltip" class="qi-tip ' + (ci >= cols.length / 2 ? 'qi-tip--r' : 'qi-tip--l') + '">' + esc(c.tip) + '</span></span>';
            });
            h += '</div>';
            if (!disp.length && !st.editable) h += '<div class="qi-empty">' + (st.lines.length ? 'Ninguna posición coincide con el filtro.' : 'El pedido no tiene partidas.') + '</div>';
            disp.forEach(function (x) {
                var sem = semOf(x, E), sel = x.l.uid === st.selRow;
                h += '<div class="qi-row' + (sel ? ' is-row' : '') + (x.l.locked ? ' oi-row--locked' : '') + '" role="row" aria-selected="' + (sel ? 'true' : 'false') + '" style="' + rs + '">';
                h += '<span class="qi-mc"></span>';
                h += '<span class="qi-mc" title="' + esc(sem[1]) + '" aria-label="' + esc(sem[2]) + '"><span class="qi-sem qi-sem--' + sem[0] + '"></span></span>';
                cols.forEach(function (c) { h += cellHtml(x.l.uid, x, c, E); });
                h += '</div>';
            });
            if (st.editable) {
                EMPTY.forEach(function (rk) {
                    var sel = rk === st.selRow;
                    h += '<div class="qi-row qi-row--new' + (sel ? ' is-row' : '') + '" role="row" style="' + rs + '"><span class="qi-mc"></span><span class="qi-mc"></span>';
                    cols.forEach(function (c) { h += cellHtml(rk, null, c, E); });
                    h += '</div>';
                });
            }
            if (st.showTotals) {
                var q = 0, d = 0, imp = 0, np = 0;
                disp.forEach(function (x) { q += Number(x.l.qty) || 0; d += Number(x.l.delivered) || 0; if (x.imp != null) imp += x.imp; else np++; });
                h += '<div class="qi-row qi-row--tot" role="row" aria-label="Totales" style="' + rs + '"><span></span><span></span>';
                cols.forEach(function (c) {
                    var t = '';
                    if (c.k === 'pos') t = 'Σ';
                    else if (c.k === 'name') t = disp.length + (disp.length === 1 ? ' posición' : ' posiciones') + (st.filterQ.trim() ? ' (filtradas)' : '');
                    else if (c.k === 'qty') t = FI.format(q);
                    else if (c.k === 'dlv') t = FI.format(d);
                    else if (c.k === 'pen') t = FI.format(Math.max(0, q - d));
                    else if (c.k === 'imp') t = fmtN(imp) + (np ? ' *' : '');
                    h += '<span class="qi-tc' + (c.a === 'right' ? ' qi-tc--r' : '') + (c.k === 'imp' || c.k === 'pos' ? ' qi-tc--b' : '') + '"' + (c.k === 'imp' && np ? ' title="' + np + ' posiciones sin precio no suman"' : '') + '>' + esc(t) + '</span>';
                });
                h += '</div>';
            }
            var sc = gridEl.scrollTop, sl = gridEl.scrollLeft;
            gridEl.innerHTML = h;
            gridEl.scrollTop = sc; gridEl.scrollLeft = sl;
        }
        function renderHead(C) {
            if (infoEl) {
                var pct = C.qty > 0 ? Math.round(C.dlv / C.qty * 100) : 0;
                infoEl.textContent = st.lines.length + (st.lines.length === 1 ? ' posición' : ' posiciones') + ' · ' + st.currency + ' · ' + pct + ' % entregado' + (st.editable ? '' : ' · solo lectura');
            }
            if (!chipsEl) return;
            var h = '';
            if (st.filterQ.trim()) h += '<button type="button" class="qi-chip qi-chip--accent" data-qi-act="clearFilter" title="Quitar filtro">Filtro: ' + esc(st.filterQ.trim()) + ' ' + svg(IC.x, 10) + '</button>';
            if (st.sortKey) h += '<button type="button" class="qi-chip" data-qi-act="clearSort" title="Volver al orden por posición">' + esc(colLbl(st.sortKey)) + ' ' + (st.sortDir === 1 ? '▲' : '▼') + ' ' + svg(IC.x, 10) + '</button>';
            var lk = st.lines.filter(function (l) { return l.locked; }).length;
            if (lk) h += '<span class="qi-marks" title="Posiciones con entregas registradas: no se borran, no cambian material ni almacén">' + svg(IC.lock, 10, 2.4) + ' ' + lk + (lk === 1 ? ' con entregas' : ' con entregas') + '</span>';
            chipsEl.innerHTML = h;
            if (helpEl) helpEl.textContent = st.editable ? HELP_EDIT : 'Visualizar · flechas para moverte · RePág/AvPág cambian de posición';
        }
        function btn(act, label, icon, title, extra, dis) {
            return '<button type="button" class="qi-gb' + (extra || '') + '" data-qi-act="' + act + '" title="' + esc(title) + '"' + (dis ? ' aria-disabled="true"' : '') + '>' + svg(icon, 13) + esc(label) + '</button>';
        }
        function deliverState() {
            var l = lineByUid(st.selRow);
            if (!l) return [false, 'Selecciona una posición'];
            return typeof opts.canDeliver === 'function' ? opts.canDeliver(lineApi(l)) : [false, 'Disponible al editar un pedido guardado'];
        }
        function renderBar(C) {
            var h = btn('detail', 'Detalle', IC.detail, 'Abrir el detalle de la posición seleccionada');
            if (st.editable) {
                h += btn('add', 'Agregar', IC.plus, 'Agregar materiales del catálogo (F4, selección múltiple)');
                h += btn('delete', 'Borrar', IC.trash, 'Borrar la posición seleccionada (las que tienen entregas no se borran)', ' qi-gb--bad');
                h += '<button type="button" class="qi-gb qi-gb--ic" data-qi-act="up" title="Subir la posición seleccionada (Ctrl+Mayús+↑)" aria-label="Subir la posición">' + svg(IC.up, 13, 2.4) + '</button>';
                h += '<button type="button" class="qi-gb qi-gb--ic" data-qi-act="down" title="Bajar la posición seleccionada (Ctrl+Mayús+↓)" aria-label="Bajar la posición">' + svg(IC.down, 13, 2.4) + '</button>';
            }
            var ds = deliverState();
            if (typeof opts.canDeliver === 'function') h += btn('deliver', 'Registrar entrega…', IC.truck, ds[0] ? 'Registrar entrega de la posición seleccionada' : 'Registrar entrega: ' + ds[1], ds[0] ? '' : ' oi-gb--off', !ds[0]);
            h += '<span class="qi-sep" aria-hidden="true"></span>';
            h += btn('sort', 'Ordenar', IC.sort, 'Ordenar por la columna seleccionada (asc. → desc. → posición)');
            h += btn('filter', 'Filtrar', IC.filter, 'Filtrar');
            h += btn('totals', 'Totales', IC.sigma, 'Mostrar u ocultar la fila de totales');
            h += btn('cols', 'Elegir columnas', IC.cols, 'Elegir columnas');
            var hid = COLS.filter(function (c) { return st.hidden.indexOf(c.k) >= 0; }).length;
            if (hid) h += '<span class="qi-hid">' + hid + (hid === 1 ? ' oculta' : ' ocultas') + '</span>';
            h += '<span class="qi-totals" data-qi-totals>';
            h += '<span title="Pedida · entregada · pendiente">Pedida <b>' + FI.format(C.qty) + '</b> · Entregada <b>' + FI.format(C.dlv) + '</b> · Pendiente <b>' + FI.format(C.pen) + '</b></span>';
            h += '<span title="Suma de importes sin IVA' + (C.noPrice ? ' · ' + C.noPrice + ' posiciones sin precio no suman' : '') + '">Subtotal <b class="qi-total">' + (C.noPrice === C.rows.length && C.rows.length ? '—' : money(C.subtotal, st.currency)) + '</b>' + (C.noPrice && C.noPrice < C.rows.length ? ' *' : '') + '</span>';
            h += '</span>';
            if (st.filterOpen) {
                h += '<div class="qi-pop qi-pop--filter" role="group" aria-label="Filtrar">' +
                    '<label for="qi-filter-' + rootId + '" class="qi-cap">FILTRAR POR MATERIAL, DESCRIPCIÓN, ALMACÉN, FECHA O SITUACIÓN</label>' +
                    '<input id="qi-filter-' + rootId + '" class="qi-fld" data-qi-filter value="' + esc(st.filterQ) + '" placeholder="Ej.: bomba, QRO, entregada" autocomplete="off">' +
                    '<span class="qi-pop__btns"><button type="button" class="qi-pbtn" data-qi-act="clearFilter">Quitar</button><button type="button" class="qi-pbtn qi-pbtn--pri" data-qi-act="applyFilter">Aplicar</button></span></div>';
            }
            if (st.colsOpen) {
                h += '<div class="qi-pop qi-pop--cols" role="group" aria-label="Elegir columnas"><span class="qi-cap qi-cap--full">COLUMNAS VISIBLES</span>';
                COLS.forEach(function (c) {
                    var lock = LOCKED_COLS.indexOf(c.k) >= 0, on = st.hidden.indexOf(c.k) < 0;
                    h += '<label class="qi-colopt"><input type="checkbox" data-qi-col="' + c.k + '"' + (on ? ' checked' : '') + (lock ? ' disabled' : '') + '>' + esc(c.l) + '</label>';
                });
                h += '</div>';
            }
            barEl.innerHTML = h;
            if (st.filterOpen) { var fi = barEl.querySelector('[data-qi-filter]'); if (fi) { fi.focus(); fi.select(); } }
        }

        // ---------- detalle de posición ----------
        function fld(id, label, value, o) {
            o = o || {};
            var ro = !st.editable || o.ro;
            var input = '<input class="qi-fld' + (o.r ? ' qi-fld--r' : '') + (o.icon ? ' qi-fld--ic' : '') + '" data-d="' + id + '" id="qi-d-' + rootId + '-' + id + '" value="' + esc(value) + '" placeholder="' + esc(o.ph || '') + '"' + (o.title ? ' title="' + esc(o.title) + '"' : '') + (o.mode ? ' inputmode="' + o.mode + '"' : '') + (ro ? ' readonly' : '') + (o.attrs || '') + ' autocomplete="off">';
            if (o.icon) input = '<span class="qi-fldwrap">' + input + o.icon + '</span>';
            return '<div class="qi-cf' + (o.cls ? ' ' + o.cls : '') + '"><label class="qi-lbl" for="qi-d-' + rootId + '-' + id + '">' + esc(label) + '</label>' + input + (o.after || '') + '</div>';
        }
        function kv(label, value, o) {
            o = o || {};
            return '<span class="qi-kv"><span class="qi-lbl">' + esc(label) + '</span><span class="qi-v' + (o.muted ? ' qi-v--muted' : '') + (o.cls ? ' ' + o.cls : '') + '" title="' + esc(value) + '">' + (o.html || esc(value)) + '</span></span>';
        }
        function deliveriesHtml(l) {
            var um = umOf(l.unit)[0];
            var ds = deliverState();
            var h = '<div class="qi-dcol"><span class="qi-cap oi-dlvcap">ENTREGAS DE LA POSICIÓN' +
                (typeof opts.canDeliver === 'function' ? '<button type="button" class="oi-lnk" data-qi-act="deliver"' + (ds[0] ? '' : ' aria-disabled="true"') + ' title="' + esc(ds[0] ? 'Registrar entrega de la pos. ' + posOf(l.uid) + ' (pendiente ' + pending(l) + ')' : ds[1]) + '">Registrar entrega…</button>' : '') + '</span>';
            if (!l.deliveries.length && !l.legacy) {
                h += '<span class="qi-note">' + (l.id ? 'Sin entregas registradas. Almacén las registra con «Registrar entrega…»; el estado cambia solo a Parcialmente entregado o Entregado.' : 'Las entregas se registran después de guardar el pedido.') + '</span>';
            } else {
                h += '<div class="qi-cond oi-dlv"><div class="qi-cond__row qi-cond__row--head"><span>FECHA</span><span>CANTIDAD</span><span>REMISIÓN</span><span>ALMACÉN</span><span>REGISTRÓ</span></div>';
                l.deliveries.forEach(function (d) {
                    var who = d.user && typeof d.user === 'object' ? (d.user.name || '') : (d.user || '');
                    h += '<div class="qi-cond__row"><span>' + esc(dTxt(String(d.delivered_on || '').slice(0, 10)) || '—') + '</span><b class="qi-num">' + esc(FI.format(Number(d.quantity) || 0)) + ' ' + esc(um) + '</b><span class="qi-mono">' + esc(d.remision || '—') + '</span><span class="qi-mono">' + esc(d.warehouse_code || '—') + '</span><span class="qi-v--muted">' + esc(who || '—') + '</span></div>';
                });
                if (l.legacy) h += '<div class="qi-cond__row qi-cond__row--muted"><span>—</span><b class="qi-num">' + esc(FI.format(l.legacy)) + ' ' + esc(um) + '</b><span class="qi-v--muted oi-span3">Entregas anteriores al registro: ' + esc(FI.format(l.legacy)) + '</span></div>';
                h += '</div>';
                if (l.legacy) h += '<span class="qi-note">Entregas anteriores al registro: ' + FI.format(l.legacy) + ' ' + esc(um) + ' (sin fecha: se capturaron antes de que existiera el registro de entregas).</span>';
            }
            return h + '</div>';
        }
        function renderDetail(C, E) {
            if (!detEl) return;
            var ae = document.activeElement, keepD = ae && detEl.contains(ae) ? ae.getAttribute('data-d') : null;
            var selX = C.by[st.selRow] || null;
            var n = st.lines.length, idx = selX ? idxOf(selX.l.uid) : -1;
            var sem = selX ? semOf(selX, E) : null;
            var h = '<div class="qi-zhead qi-zhead--det">';
            h += '<button type="button" class="qi-zt" data-qi-act="toggleDet" aria-expanded="' + (st.detOpen ? 'true' : 'false') + '" title="' + (st.detOpen ? 'Plegar el detalle' : 'Desplegar el detalle') + '" aria-label="' + (st.detOpen ? 'Plegar el detalle' : 'Desplegar el detalle') + '">' + svg(st.detOpen ? IC.up : IC.down, 14, 2.4) + '</button>';
            h += '<label class="qi-ztitle" for="qi-pos-' + rootId + '">Posición</label>';
            h += '<select data-f4-select data-f4-title="Posición" class="qi-fld qi-pos" id="qi-pos-' + rootId + '" data-qi-pos' + (n ? '' : ' disabled') + '>';
            if (!selX) h += '<option value="">' + (n ? 'Elegir…' : 'Sin posiciones') + '</option>';
            C.rows.forEach(function (x) { h += '<option value="' + x.l.uid + '"' + (selX && selX.l.uid === x.l.uid ? ' selected' : '') + '>' + x.pos + ' · ' + esc(x.l.sku || 'Libre') + ' · ' + esc(x.l.name || 'sin texto') + '</option>'; });
            h += '</select>';
            h += '<button type="button" class="qi-zt" data-qi-act="prev" aria-label="Posición anterior" title="Posición anterior (RePág)"' + (idx <= 0 ? ' disabled' : '') + '>' + svg(IC.up, 14, 2.4) + '</button>';
            h += '<button type="button" class="qi-zt" data-qi-act="next" aria-label="Posición siguiente" title="Posición siguiente (AvPág)"' + (idx < 0 || idx >= n - 1 ? ' disabled' : '') + '>' + svg(IC.down, 14, 2.4) + '</button>';
            h += '<span class="qi-zinfo">' + (selX ? (idx + 1) + ' de ' + n : (n ? n + (n === 1 ? ' posición' : ' posiciones') : '')) + '</span>';
            if (sem) h += '<span class="qi-semtxt" title="' + esc(sem[1]) + '"><span class="qi-sem qi-sem--' + sem[0] + '"></span>' + esc(sem[2]) + '</span>';
            if (selX && selX.l.locked) h += '<span class="qi-semtxt oi-locktxt" title="No se borra, no cambia material ni almacén y la cantidad no baja de lo entregado">' + svg(IC.lock, 11, 2.4) + 'Con entregas</span>';
            h += '<span class="qi-zhelp">Detalle de posición · se alimenta de la fila seleccionada</span></div>';
            if (st.detOpen) {
                h += '<div class="qi-ptabs" role="tablist" aria-label="Pestañas de posición">';
                PTABS.forEach(function (t, i) {
                    var cnt = i === 2 && selX ? selX.l.deliveries.length + (selX.l.legacy ? 1 : 0) : 0;
                    h += '<button type="button" class="qi-ptab' + (i === st.pTab ? ' is-on' : '') + '" role="tab" aria-selected="' + (i === st.pTab ? 'true' : 'false') + '" data-qi-ptab="' + i + '">' + esc(t.n) + (cnt ? ' <span class="qi-badge">' + cnt + '</span>' : '') + '</button>';
                });
                h += '</div><div class="qi-dpanel" role="tabpanel">';
                h += selX ? detailPanel(selX, C) : '<div class="qi-dempty">Selecciona una posición en la rejilla (o escribe un material en una fila vacía) para ver su detalle.</div>';
                h += '</div>';
            }
            detEl.innerHTML = h;
            detEl.classList.toggle('is-closed', !st.detOpen);
            if (keepD) { var back = detEl.querySelector('[data-d="' + keepD + '"]'); if (back) back.focus(); }
        }
        function detailPanel(x) {
            var l = x.l, um = umOf(l.unit), cur = st.currency;
            var matHtml = l.sku
                ? (l.product_id && st.productUrl ? '<a class="qi-link" target="_blank" rel="noopener" href="' + esc(st.productUrl.replace('__ID__', l.product_id)) + '">' + esc(l.sku) + '</a>' : '<span class="qi-mono">' + esc(l.sku) + '</span>')
                : '<span class="qi-v--muted"><i>Línea libre</i></span>';
            var whTxt = lineWhCode(l) ? (function () { var w = whById(l.warehouse_id); return w ? whCodeOf(w) + ' · ' + (w.name || '') : lineWhCode(l); })() : (headWhCode() ? headWhCode() + ' (de la cabecera)' : '—');
            var s = sitOf(l);
            switch (st.pTab) {
                case 0:
                    return '<div class="qi-dgrid qi-dgrid--mat">' +
                        fld('name', 'DESCRIPCIÓN', l.name, { cls: 'qi-cf--wide', ro: isCat(l), title: isCat(l) ? 'Viene del catálogo; no se modifica' : (st.editable ? 'Línea libre: escribe la descripción' : '') }) +
                        kv('MATERIAL', '', { html: matHtml + (l.locked ? ' <span class="qi-v--muted">· con entregas, no se cambia</span>' : '') }) +
                        kv('ALMACÉN', whTxt) +
                        kv('UNIDAD DE MEDIDA', um[0] + ' · ' + um[1]) +
                        kv('SITUACIÓN', s.label + (s.tip ? ' · ' + s.tip : ''), { cls: 'qi-' + (TONE_CLS[s.tone] || 'plain') }) +
                        kv('ORIGEN', l.quote_item_id ? 'Partida de la cotización #' + l.quote_item_id : (l.id ? 'Capturada en el pedido' : 'Nueva (sin guardar)'), { muted: !l.quote_item_id }) +
                        '</div>';
                case 1:
                    return '<div class="qi-dgrid">' +
                        fld('qty', 'CANTIDAD PEDIDA', String(l.qty || ''), { r: true, mode: 'numeric', title: l.delivered ? 'No puede quedar por debajo de lo entregado (' + l.delivered + ')' : '' }) +
                        kv('UNIDAD DE MEDIDA', um[0] + ' · ' + um[1]) +
                        kv('ENTREGADA', FI.format(l.delivered) + ' ' + um[0] + (l.legacy ? ' (incluye ' + FI.format(l.legacy) + ' anteriores al registro)' : ''), { muted: !l.delivered }) +
                        kv('PENDIENTE DE ENTREGAR', FI.format(pending(l)) + ' ' + um[0]) +
                        (l.delivered ? '<span class="qi-note">Mínimo ' + FI.format(l.delivered) + ' ' + um[0] + ': la cantidad pedida no baja de lo entregado.</span>' : '') +
                        '</div>';
                case 2:
                    var T = todayIso(), left;
                    var dd = l.date ? dDays(T, l.date) : 0;
                    var eff = l.date ? dTxt(l.date) + (dd >= 0 ? ' · en ' + dd + (dd === 1 ? ' día' : ' días') : ' · anterior a hoy') : (st.generalDate ? dTxt(st.generalDate) + ' (toma la general)' : 'Sin fecha de entrega');
                    var catIso = leadIso(l.lead, T);
                    var qk = [];
                    if (catIso) qk.push(['Catálogo', catIso, 'Catálogo «' + l.lead + '» · ' + dTxt(catIso)]);
                    [['Hoy', 0], ['+1 sem', 7], ['+2 sem', 14], ['+4 sem', 28], ['+6 sem', 42]].forEach(function (c) { var d = dAdd(T, c[1]); qk.push([c[0], d, dTxt(d)]); });
                    var chips = st.editable ? '<span class="qi-chipsrow">' + qk.map(function (c) {
                        return '<button type="button" class="qi-lchip' + (l.date === c[1] ? ' is-on' : '') + '" data-qi-ldate="' + c[1] + '" title="' + esc(c[2]) + '">' + esc(c[0]) + '</button>';
                    }).join('') + '</span>' : '';
                    var calBtn = st.editable ? '<button type="button" class="qi-fldbtn" tabindex="-1" data-qi-dcal aria-label="Abrir calendario · fecha de entrega (F4)" title="Abrir calendario · fecha de entrega (F4)">' + svg(IC.cal, 12) + '</button>' : '';
                    left = fld('date', 'FECHA DE ENTREGA DE LA POSICIÓN', dTxt(l.date), {
                        ro: true, icon: calBtn, title: leadTip(l),
                        ph: st.generalDate ? 'Vacía · toma la general: ' + dTxt(st.generalDate) : 'dd mmm aaaa',
                        attrs: st.editable ? ' aria-haspopup="dialog" data-qi-dlead' : ''
                    }) + chips + '<span class="qi-eff">Efectivo: <b>' + esc(eff) + '</b></span>' +
                        '<span class="qi-eff">Almacén: <b>' + esc(whTxt) + '</b></span>';
                    return '<div class="qi-dgrid qi-dgrid--2"><div class="qi-dcol">' + left + '</div>' + deliveriesHtml(l) + '</div>';
                case 3:
                    var rows = [];
                    if (l.price != null) {
                        var g = (Number(l.qty) || 0) * l.price;
                        rows.push(['ZPRN', 'Precio neto', money(l.price, cur), 'por ' + um[0], money(g, cur)]);
                        if (l.disc) rows.push(['K007', 'Descuento de la partida', '-' + FP.format(l.disc) + ' %', 'sobre el precio', '-' + money(g - x.imp, cur)]);
                        rows.push(['NETW', 'Valor neto de la posición', '', 'sin IVA', money(x.imp, cur), 'strong']);
                    }
                    var tbl = rows.length ? '<div class="qi-cond"><div class="qi-cond__row qi-cond__row--head"><span>CLASE</span><span>DENOMINACIÓN</span><span>IMPORTE</span><span>UNIDAD</span><span>VALOR</span></div>' +
                        rows.map(function (r) { return '<div class="qi-cond__row' + (r[5] ? ' qi-cond__row--' + r[5] : '') + '"><b class="qi-mono">' + r[0] + '</b><span>' + esc(r[1]) + '</span><span class="qi-num">' + esc(r[2]) + '</span><span class="qi-v--muted">' + esc(r[3]) + '</span><b class="qi-num">' + esc(r[4]) + '</b></div>'; }).join('') + '</div>'
                        : '<span class="qi-note">Sin precio registrado: el pedido se capturó antes de guardar precios y no hay cotización de donde leerlo. El importe sale como «—».</span>';
                    var right = '<div class="qi-dcol"><div class="qi-dgrid qi-dgrid--pair">' +
                        fld('price', 'PRECIO', l.price != null ? String(l.price) : '', { r: true, mode: 'decimal', ph: '—' }) +
                        fld('disc', 'DESC. %', l.disc != null && l.disc !== 0 ? String(l.disc) : '', { r: true, mode: 'decimal', ph: '0' }) + '</div>' +
                        '<span class="qi-v--muted">Precio sin IVA en ' + esc(cur) + '. Vacío: sin precio («—»).</span></div>';
                    return '<div class="qi-dgrid qi-dgrid--cond">' + tbl + right + '</div>';
                case 4:
                    var hist = l.hist.length ? l.hist.map(function (e) {
                        return '<li><span class="qi-dot"></span><span class="qi-when">Sin guardar</span><span>' + esc(e.f) + ': «' + esc(e.a) + '» → «' + esc(e.b) + '»</span></li>';
                    }).join('') : '<li class="qi-v--muted">Sin cambios en esta sesión.</li>';
                    var dl = l.deliveries.map(function (d) {
                        return '<li><span class="qi-dot"></span><span class="qi-when">' + esc(dTxt(String(d.delivered_on || '').slice(0, 10)) || '—') + '</span><span>Entrega de ' + esc(FI.format(Number(d.quantity) || 0)) + ' ' + esc(um[0]) + (d.remision ? ' · ' + esc(d.remision) : '') + '</span></li>';
                    }).join('');
                    return '<ol class="qi-hist">' + hist + dl + '<li class="qi-v--muted qi-hist__foot">Los cambios «Sin guardar» se registran al guardar el pedido.</li></ol>';
            }
            return '';
        }

        function render() {
            var C = calc(), E = errorsNow();
            var keys = rowKeys(C);
            if (st.selRow && keys.indexOf(st.selRow) < 0) st.selRow = keys[0] || null;
            if (!st.selRow && keys.length) st.selRow = keys[0];
            var ck = colKeys();
            if (ck.indexOf(st.selCol) < 0) st.selCol = ck[1] || ck[0];
            renderHead(C);
            renderGrid(C, E);
            renderBar(C);
            renderDetail(C, E);
            if (st.editing) {
                var inp = gridEl.querySelector('[data-qi-ed]');
                if (inp) {
                    inp.focus();
                    if (st.editing.selectAll) inp.select(); else { var n = inp.value.length; try { inp.setSelectionRange(n, n); } catch (e) { /* */ } }
                }
            } else if (focusAfter) {
                focusAfter = false;
                if (document.activeElement !== gridEl) { try { gridEl.focus({ preventScroll: true }); } catch (e) { gridEl.focus(); } }
            }
            scrollSel();
            selChanged();
        }
        function scrollSel() {
            var c = document.getElementById(cellId(st.selRow, st.selCol));
            if (!c) return;
            var g = gridEl.getBoundingClientRect(), r = c.getBoundingClientRect();
            if (r.top < g.top + 24) gridEl.scrollTop -= (g.top + 24 - r.top);
            else if (r.bottom > g.bottom - (st.showTotals ? 22 : 0)) gridEl.scrollTop += r.bottom - g.bottom + (st.showTotals ? 22 : 0);
            if (r.left < g.left + 48) gridEl.scrollLeft -= (g.left + 48 - r.left);
            else if (r.right > g.right) gridEl.scrollLeft += r.right - g.right;
        }

        // ---------- selección y edición ----------
        function selectCell(rk, ck) {
            if (st.editing) commitEdit(0, 0);
            st.selRow = rk; st.selCol = ck; st.editing = null; focusAfter = true;
            render();
        }
        function moveFrom(rk, ck, dr, dc, keys) {
            keys = keys || rowKeys(calc());
            var cols = colKeys();
            var r = Math.max(keys.indexOf(rk), 0), c = Math.max(cols.indexOf(ck), 0);
            r += dr; c += dc;
            if (c >= cols.length) { c = 0; r += 1; }
            if (c < 0) { c = cols.length - 1; r -= 1; }
            r = Math.min(Math.max(r, 0), keys.length - 1);
            return [keys[r], cols[c]];
        }
        function startEdit(rk, ck, initial) {
            if (st.editing) commitEdit(0, 0);
            var ce = canEdit(rk, ck);
            if (!ce[0]) { st.selRow = rk; st.selCol = ck; focusAfter = true; render(); say(st.editable ? 'warn' : 'info', ce[1]); return; }
            st.selRow = rk; st.selCol = ck;
            st.editing = { row: rk, col: ck, selectAll: initial == null };
            st.draft = initial != null ? initial : rawOf(rk, ck);
            render();
            say('info', (isItem(rk) ? 'Pos. ' + posOf(rk) : 'Fila nueva') + ' · editando «' + colLbl(ck) + '» · Enter o Tab confirman, Esc cancela');
        }
        function finishMove(rk, ck, dr, dc, keys) {
            var nx = (dr || dc) ? moveFrom(rk, ck, dr, dc, keys) : [rk, ck];
            st.editing = null; st.draft = '';
            st.selRow = nx[0]; st.selCol = nx[1]; focusAfter = true;
            render();
        }
        function clearServerErr(uid) { if (st.serverErr[uid]) delete st.serverErr[uid]; }
        function setQty(l, q, pos) {
            if (q == null || q < 0 || Math.round(q) !== q) { say('bad', 'Pos. ' + pos + ': la cantidad pedida es un número entero mayor a 0'); return null; }
            if (q < l.delivered) { say('bad', 'Pos. ' + pos + ': la cantidad pedida no puede quedar por debajo de lo entregado (' + FI.format(l.delivered) + ' ' + umOf(l.unit)[0] + ')'); return null; }
            return setField(l, 'qty', q);
        }
        function setWh(l, w, pos) {
            if (l.locked) { say('warn', lockMsg(l.uid, 'no se cambia el almacén')); return false; }
            var id = w && w.id ? parseInt(w.id, 10) || null : null;
            if (w && w.code) l.whCode = w.code;
            var did = setField(l, 'warehouse_id', id, 'wh');
            if (did) say('info', 'Pos. ' + pos + ' · almacén: ' + (id ? whCodeOf(whById(id) || w) : 'vacío · toma el de la cabecera' + (headWhCode() ? ' (' + headWhCode() + ')' : '')));
            return did;
        }
        function commitEdit(dr, dc) {
            var ed = st.editing;
            if (!ed) return;
            var inp = gridEl.querySelector('[data-qi-ed]');
            if (inp) st.draft = inp.value;
            var v = String(st.draft).trim(), rk = ed.row, ck = ed.col;
            st.editing = null;
            var l = lineByUid(rk);
            if (!l) {
                if (!v) { finishMove(rk, ck, dr, dc); return; }
                if (ck === 'sku') { st.draft = ''; focusAfter = true; render(); resolveMaterial(v, rk); return; }
                var nl = lineFrom({ name: v, qty: 1, unit_price: null });
                st.lines.push(nl);
                say('info', 'Pos. ' + posOf(nl.uid) + ' · línea libre «' + v + '» (sin material del catálogo)');
                changed('add');
                finishMove(nl.uid, ck, dr, dc, rowKeys(calc()));
                return;
            }
            var pos = posOf(rk), ok = true, did = false;
            if (ck === 'sku') {
                if (v && v.toUpperCase() !== String(l.sku).toUpperCase()) { st.draft = ''; focusAfter = true; render(); resolveMaterial(v, rk); return; }
            } else if (ck === 'qty') {
                var r = setQty(l, v === '' ? 0 : num(v), pos);
                if (r === null) ok = false; else did = r;
            } else if (ck === 'price') {
                var p = v === '' ? null : num(v);
                if (v !== '' && (p == null || p < 0)) { ok = false; say('bad', 'Pos. ' + pos + ': el precio «' + v + '» no es un importe válido'); }
                else did = setField(l, 'price', p == null ? null : Math.round(p * 10000) / 10000);
            } else if (ck === 'name') {
                if (!isCat(l)) did = setField(l, 'name', v);
            } else if (ck === 'wh') {
                var w = resolveWh(v);
                if (w === null) { ok = false; say('bad', 'Pos. ' + pos + ': no hay un almacén «' + v + '» · usa F4 para buscarlo'); }
                else did = setWh(l, w, pos);
            } else if (ck === 'lead') {
                var dt = parseD(v);
                if (dt === null) { ok = false; say('bad', 'Pos. ' + pos + ': «' + v + '» no es una fecha válida · ' + DATE_FMTS); }
                else if (dt !== l.date) { setField(l, 'date', dt); changed('edit'); say(dateTone(dt), datePosMsg(pos, dt)); }
            }
            if (did) {
                clearServerErr(l.uid);
                if (ck !== 'wh') say('info', 'Pos. ' + pos + ' · ' + colLbl(ck) + ': ' + (v || 'vacío'));
                changed('edit');
            }
            finishMove(rk, ck, ok ? dr : 0, ok ? dc : 0);
        }
        function cancelEdit() {
            if (!st.editing) return;
            var ed = st.editing;
            st.editing = null; st.draft = '';
            st.selRow = ed.row; st.selCol = ed.col; focusAfter = true;
            render();
            say('info', 'Edición cancelada');
        }

        // ---------- fecha de entrega: calendario, borrar, copiar y pegar ----------
        function dateTone(d) { return d && d < todayIso() ? 'warn' : 'info'; }
        function datePosMsg(pos, d) { return 'Pos. ' + pos + ' · fecha de entrega: ' + (d ? dTxt(d) + (d < todayIso() ? ' · anterior a hoy' : '') : 'vacía · toma la general'); }
        function setLeadDate(uid, iso) {
            var l = lineByUid(uid);
            if (!l || !st.editable) return;
            if ((l.date || '') === (iso || '')) { say('info', 'Pos. ' + posOf(uid) + ' · fecha de entrega sin cambio'); return; }
            setField(l, 'date', iso || '');
            focusAfter = !detEl || !detEl.contains(document.activeElement);
            render(); changed('edit');
            say(dateTone(iso), datePosMsg(posOf(uid), iso));
        }
        function openLeadCal(uid, fromDetail) {
            var l = lineByUid(uid);
            if (!l) { say('info', 'Fila vacía: primero agrega el material'); return; }
            if (!st.editable) return;
            if (!SAP.datepicker) { say('bad', 'El calendario no está disponible · escribe la fecha dd/mm/aaaa (F2)'); return; }
            SAP.datepicker.open({
                title: 'Fecha de entrega · pos. ' + posOf(uid),
                value: l.date || st.generalDate || '',
                onSelect: function (iso) { setLeadDate(uid, iso); },
                onClose: function () {
                    setTimeout(function () {
                        if (fromDetail) { var d = detEl && detEl.querySelector('[data-qi-dlead]'); if (d) { d.focus(); return; } }
                        if (!st.editing) { try { gridEl.focus({ preventScroll: true }); } catch (e) { gridEl.focus(); } }
                    }, 0);
                }
            });
        }
        function leadCopyTxt() { var l = lineByUid(st.selRow); return l ? dSlash(l.date) : null; }
        function pasteLead(text) {
            if (!st.editable) return;
            if (!isItem(st.selRow)) { say('info', 'Pegar: selecciona la fecha de una posición con material'); return; }
            var rows = String(text || '').replace(/\r/g, '').split('\n').map(function (x) { return x.split('\t')[0].trim(); });
            while (rows.length > 1 && !rows[rows.length - 1]) rows.pop();
            var order = dispRows(calc()).map(function (x) { return x.l.uid; });
            var start = order.indexOf(st.selRow);
            var ids = order.slice(start, start + rows.length);
            var bad = [], map = {};
            ids.forEach(function (id, i) { var raw = rows[i], d = parseD(raw); if (d === null) bad.push('«' + raw + '»'); else map[id] = d; });
            if (bad.length) { say('bad', 'Pegar: ' + bad.slice(0, 3).join(', ') + (bad.length > 3 ? '…' : '') + (bad.length === 1 ? ' no es una fecha válida' : ' no son fechas válidas') + ' · ' + DATE_FMTS + ' · no se pegó nada'); return; }
            ids.forEach(function (id) { setField(lineByUid(id), 'date', map[id]); });
            var extra = rows.length - ids.length;
            focusAfter = true; render(); changed('edit');
            say('ok', ids.length === 1 ? 'Pos. ' + posOf(ids[0]) + ' · fecha de entrega pegada: ' + (map[ids[0]] ? dTxt(map[ids[0]]) : 'vacía, toma la general')
                : 'Pegadas ' + ids.length + ' fechas de entrega en pos. ' + ids.map(posOf).join(', ') + (extra > 0 ? ' · ' + extra + (extra === 1 ? ' renglón sobró' : ' renglones sobraron') : ''));
        }
        var clip = { copied: false, pasted: false };
        function gridHasFocus() { return document.activeElement === gridEl && !st.editing; }
        document.addEventListener('copy', function (e) {
            if (!gridHasFocus() || st.selCol !== 'lead') return;
            var txt = leadCopyTxt();
            if (txt === null || !e.clipboardData) return;
            e.clipboardData.setData('text/plain', txt);
            e.preventDefault();
            clip.copied = true;
            say('ok', 'Pos. ' + posOf(st.selRow) + ' · fecha copiada: ' + (txt || 'vacía'));
        });
        document.addEventListener('paste', function (e) {
            if (!gridHasFocus() || st.selCol !== 'lead') return;
            e.preventDefault();
            clip.pasted = true;
            pasteLead(e.clipboardData ? e.clipboardData.getData('text/plain') : '');
        });

        // ---------- F4: materiales y almacenes ----------
        function f4url(entity) {
            if (!st.f4Url) return '';
            return st.f4Url.indexOf('__ENTITY__') >= 0 ? st.f4Url.replace('__ENTITY__', entity) : st.f4Url.replace(/\/$/, '') + '/' + entity;
        }
        function matParams(q) { var p = { currency: st.currency }; if (q) p.q = q; return p; }
        function patchFromRow(r) {
            return {
                product_id: r.product_id || null, sku: r.sku && r.sku !== '—' ? r.sku : '', name: r.name || r.label || '',
                unit: r.unit || 'pieza', price: r.price != null && r.price !== '' ? Number(r.price) : null, lead: r.lead_time || '',
                date: leadIso(r.lead_time || '')
            };
        }
        function applyRows(rk, rows) {
            var all = rows || [];
            rows = all.filter(function (r) { return r && r.product_id; });
            if (all.length > rows.length) say('warn', 'Los servicios no entran al pedido: se programan en Servicio técnico');
            if (!rows.length) return;
            var l = lineByUid(rk);
            if (l) {
                if (l.locked) { say('warn', lockMsg(rk, 'no se cambia el material')); return; }
                var p = patchFromRow(rows[0]), pos = posOf(l.uid);
                if (l.product_id !== p.product_id) {
                    l.hist.push({ f: 'Material', a: l.sku || l.name || 'libre', b: p.sku || p.name });
                    ['product_id', 'sku', 'name', 'unit', 'price', 'lead'].forEach(function (k) { l[k] = p[k]; });
                    if (!l.date && p.date) l.date = p.date;
                    l.quote_item_id = null; l.stale = true;
                    clearServerErr(l.uid);
                    say('ok', 'Pos. ' + pos + ' · material cambiado a ' + (p.sku || p.name) + ' «' + p.name + '»');
                    changed('material');
                }
                st.selRow = l.uid; st.selCol = 'qty';
            } else {
                var added = rows.map(function (r) { var p2 = patchFromRow(r); var nl = lineFrom({ product_id: p2.product_id, sku: p2.sku, name: p2.name, unit: p2.unit, unit_price: p2.price, lead: p2.lead, delivery_date: p2.date, qty: 1 }); nl.stale = true; st.lines.push(nl); return nl; });
                var a = added[0];
                say('ok', added.length === 1 ? 'Pos. ' + posOf(a.uid) + ' · ' + (a.sku ? a.sku + ' ' : '') + '«' + a.name + '»' + (a.price != null ? ' · ' + money(a.price, st.currency) : '') : 'Se agregaron ' + added.length + ' partidas: pos. ' + added.map(function (n) { return posOf(n.uid); }).join(', '));
                st.selRow = a.uid; st.selCol = 'qty';
                changed('add');
            }
            st.editing = null; focusAfter = true;
            render();
        }
        function refocus() { setTimeout(function () { if (!st.editing) { try { gridEl.focus({ preventScroll: true }); } catch (e) { gridEl.focus(); } } }, 30); }
        function openF4(rk, q) {
            if (!st.editable) return;
            var l = lineByUid(rk);
            if (l && l.locked) { say('warn', lockMsg(rk, 'no se cambia el material')); return; }
            if (!SAP.f4 || !st.f4Url) { say('bad', 'La ayuda de búsqueda (F4) no está disponible'); return; }
            SAP.f4.open({
                title: 'Seleccionar material', url: f4url('materials'), multi: !l,
                selected: l && l.product_id ? ['p' + l.product_id] : [],
                params: matParams(q), clearLabel: 'Limpiar',
                onSelect: function (rows) { applyRows(rk, rows); }, onClear: function () {}, onClose: refocus
            });
        }
        function openWhF4(rk) {
            var l = lineByUid(rk);
            if (!l || !st.editable) return;
            if (l.locked) { say('warn', lockMsg(rk, 'no se cambia el almacén')); return; }
            if (!SAP.f4 || !st.f4Url) { say('bad', 'La ayuda de búsqueda (F4) no está disponible'); return; }
            SAP.f4.open({
                title: 'Almacén · pos. ' + posOf(rk), url: f4url('warehouses'), multi: false,
                selected: l.warehouse_id ? [String(l.warehouse_id)] : [], clearLabel: 'Usar el de la cabecera',
                onSelect: function (rows) {
                    var r = rows && rows[0];
                    if (r && !whById(r.id)) st.warehouses.push({ id: r.id, code: r.code || '', name: r.name || r.label || '' });
                    if (setWh(l, r || null, posOf(rk))) { clearServerErr(l.uid); changed('edit'); }
                    st.selRow = rk; st.selCol = 'wh'; render();
                },
                onClear: function () { if (setWh(l, null, posOf(rk))) changed('edit'); render(); },
                onClose: refocus
            });
        }
        function resolveMaterial(text, rk) {
            var url = f4url('materials');
            if (!url) { say('bad', 'La búsqueda de materiales no está disponible'); return; }
            say('info', 'Buscando «' + text + '» en el catálogo…');
            getJson(url + qs(matParams(text))).then(function (r) {
                var rows = ((r && r.ok && r.data && r.data.rows) || []).filter(function (x) { return x.product_id; });
                var T = String(text).trim().toUpperCase();
                var exact = rows.filter(function (x) { return String(x.sku || '').toUpperCase() === T; });
                if (exact.length === 1) { applyRows(rk, exact); return; }
                if (rows.length === 1) { applyRows(rk, rows); return; }
                if (rows.length > 1) { say('info', rows.length + ' materiales coinciden con «' + text + '» · elige en la lista'); openF4(rk, text); return; }
                say('bad', 'El material «' + text + '» no existe en el catálogo · escribe un SKU o parte del nombre');
                st.selRow = rk; st.selCol = 'sku'; focusAfter = true; render();
            }, function () { say('bad', 'No se pudo consultar el catálogo de materiales'); });
        }

        // ---------- acciones de rejilla ----------
        function act(a) {
            var l;
            switch (a) {
                case 'detail':
                    if (!isItem(st.selRow)) { say('warn', 'Detalle: selecciona una posición'); return; }
                    st.detOpen = true; render();
                    if (detEl && detEl.scrollIntoView) detEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                    return;
                case 'add': openF4('new-0'); return;
                case 'deliver':
                    var ds = deliverState();
                    if (!ds[0]) { say('warn', 'Registrar entrega: ' + ds[1]); return; }
                    if (typeof opts.onDeliver === 'function') opts.onDeliver(lineApi(lineByUid(st.selRow)));
                    return;
                case 'delete':
                    if (!st.editable) return;
                    l = lineByUid(st.selRow);
                    if (!l) { say('warn', 'Borrar: selecciona una posición'); return; }
                    if (l.locked) { say('warn', lockMsg(l.uid, 'no se borra (tiene ' + FI.format(l.delivered) + ' ' + umOf(l.unit)[0] + ' entregadas)')); return; }
                    var before = st.lines.slice(), pos = posOf(l.uid), uid = l.uid;
                    st.lines = st.lines.filter(function (x) { return x.uid !== uid; });
                    clearServerErr(uid);
                    st.selRow = st.lines[0] ? st.lines[0].uid : 'new-0';
                    focusAfter = true; render(); changed('delete');
                    say('warn', 'Borrada la pos. ' + pos + ' · las demás se renumeran · Deshacer la recupera', {
                        actions: [{ label: 'Deshacer', onClick: function () { st.lines = before; st.selRow = uid; focusAfter = true; render(); changed('undo'); say('ok', 'Se recuperó la pos. ' + pos); } }]
                    });
                    return;
                case 'up': case 'down': moveLine(a === 'up' ? -1 : 1); return;
                case 'sort': sortBy(st.selCol); return;
                case 'filter': st.filterOpen = !st.filterOpen; st.colsOpen = false; render(); return;
                case 'applyFilter':
                    var fi = barEl.querySelector('[data-qi-filter]');
                    st.filterQ = fi ? fi.value : st.filterQ; st.filterOpen = false; focusAfter = true; render();
                    say('info', st.filterQ.trim() ? 'Filtro «' + st.filterQ.trim() + '» aplicado' : 'Sin filtro');
                    return;
                case 'clearFilter': st.filterQ = ''; st.filterOpen = false; focusAfter = true; render(); say('info', 'Sin filtro'); return;
                case 'clearSort': st.sortKey = ''; st.sortDir = 1; render(); say('info', 'Orden original por posición'); return;
                case 'totals': st.showTotals = !st.showTotals; render(); return;
                case 'cols': st.colsOpen = !st.colsOpen; st.filterOpen = false; render(); return;
                case 'toggleDet': st.detOpen = !st.detOpen; render(); return;
                case 'prev': goPos(-1); return;
                case 'next': goPos(1); return;
            }
        }
        function moveLine(d) {
            if (!st.editable) return;
            if (st.sortKey) { say('info', 'Quita el orden por columna para mover posiciones'); return; }
            var i = idxOf(st.selRow);
            if (i < 0) { say('warn', 'Selecciona una posición para moverla'); return; }
            var j = i + d;
            if (j < 0 || j >= st.lines.length) return;
            var t = st.lines[i]; st.lines[i] = st.lines[j]; st.lines[j] = t;
            focusAfter = true; render(); changed('move');
            say('info', '«' + (t.name || t.sku || 'sin texto') + '» pasa a la pos. ' + ((j + 1) * 10) + ' · las demás se renumeran');
        }
        function sortBy(k) {
            var c = colOf(k);
            if (!c || c.nosort) { say('info', 'Ordenar por «' + colLbl(k) + '» no aplica'); return; }
            var nk = k, nd = 1;
            if (st.sortKey === k) { if (st.sortDir === 1) nd = -1; else { nk = ''; nd = 1; } }
            st.sortKey = nk; st.sortDir = nd; render();
            say('info', nk ? 'Ordenado por «' + colLbl(nk) + '» ' + (nd === 1 ? 'ascendente' : 'descendente') + ' · la posición no cambia' : 'Orden original por posición');
        }
        function goPos(d, abs) {
            if (!st.lines.length) return;
            var i = idxOf(st.selRow);
            var n = abs != null ? abs : (i < 0 ? 0 : i + d);
            n = Math.min(Math.max(n, 0), st.lines.length - 1);
            var l = st.lines[n];
            st.selRow = l.uid; st.editing = null; render();
            say('info', 'Posición ' + ((n + 1) * 10) + ' · ' + (l.sku || 'Libre') + ' · ' + (l.name || 'sin texto') + (l.locked ? ' · con entregas' : ''));
        }

        // ---------- eventos: rejilla ----------
        gridEl.addEventListener('click', function (e) {
            var t = e.target;
            if (t.closest('[data-qi-ed]')) return;
            var sb = t.closest('[data-qi-sort]');
            if (sb) { sortBy(sb.getAttribute('data-qi-sort')); return; }
            var lp = t.closest('[data-qi-lupa], [data-qi-cal]');
            if (lp) {
                e.preventDefault();
                var cal = lp.getAttribute('data-qi-cal');
                if (cal) { st.selRow = cal; st.selCol = 'lead'; st.editing = null; render(); openLeadCal(cal); return; }
                var rk = lp.getAttribute('data-qi-lupa'), col = lp.getAttribute('data-col') || 'sku';
                st.selRow = rk; st.selCol = col; render();
                if (col === 'wh') openWhF4(rk); else openF4(rk);
                return;
            }
            if (t.closest('.qi-link')) { e.stopPropagation(); return; }
            var cell = t.closest('[data-k]');
            if (!cell) return;
            var r = cell.getAttribute('data-r'), k = cell.getAttribute('data-k');
            if (k === 'name' && isItem(r) && st.editable && !isCat(lineByUid(r))) { startEdit(r, k, null); return; }
            selectCell(r, k);
            var ce = canEdit(r, k);
            if (isItem(r) && st.editable && !ce[0] && lineByUid(r).locked && (k === 'sku' || k === 'wh')) say('warn', ce[1]);
        });
        gridEl.addEventListener('dblclick', function (e) {
            var cell = e.target.closest('[data-k]');
            if (!cell || e.target.closest('[data-qi-ed], [data-qi-cal], [data-qi-lupa]')) return;
            var r = cell.getAttribute('data-r'), k = cell.getAttribute('data-k');
            if (k === 'sku' || k === 'wh') {
                st.selRow = r; st.selCol = k;
                var ce = canEdit(r, k);
                if (!ce[0] && isItem(r)) { render(); say('warn', ce[1]); return; }
                render();
                if (k === 'wh') openWhF4(r); else openF4(r);
                return;
            }
            startEdit(r, k, null);
        });
        gridEl.addEventListener('focusout', function (e) {
            if (!e.target.hasAttribute || !e.target.hasAttribute('data-qi-ed')) return;
            setTimeout(function () { if (st.editing && !gridEl.querySelector('[data-qi-ed]:focus')) commitEdit(0, 0); }, 0);
        });
        gridEl.addEventListener('input', function (e) { if (e.target.hasAttribute('data-qi-ed')) st.draft = e.target.value; });
        gridEl.addEventListener('keydown', function (e) {
            var k = e.key;
            if (e.target.hasAttribute && e.target.hasAttribute('data-qi-ed')) {
                var isF4 = k === 'F4' || (e.altKey && k === 'ArrowDown');
                if (k === 'Enter') { e.preventDefault(); e.stopPropagation(); commitEdit(e.shiftKey ? -1 : 1, 0); }
                else if (k === 'Tab') { e.preventDefault(); e.stopPropagation(); commitEdit(0, e.shiftKey ? -1 : 1); }
                else if (k === 'Escape') { e.preventDefault(); e.stopPropagation(); cancelEdit(); }
                else if (isF4 && st.editing && (st.editing.col === 'sku' || st.editing.col === 'lead' || st.editing.col === 'wh')) {
                    e.preventDefault(); e.stopPropagation();
                    var q = e.target.value.trim(), rk0 = st.editing.row, c0 = st.editing.col;
                    st.editing = null; st.draft = ''; render();
                    if (c0 === 'sku') openF4(rk0, q); else if (c0 === 'wh') openWhF4(rk0); else openLeadCal(rk0);
                } else if (!(k === 'F3' || k === 'F12' || ((e.ctrlKey || e.metaKey) && /^[pfgsPFGS]$/.test(k)))) e.stopPropagation();
                return;
            }
            if (e.target !== gridEl || st.editing) return;
            var keys = rowKeys(calc()), cols = colKeys();
            var mv = function (dr, dc) { e.preventDefault(); var nx = moveFrom(st.selRow, st.selCol, dr, dc, keys); selectCell(nx[0], nx[1]); };
            var openHere = function () {
                if (st.selCol === 'sku') openF4(st.selRow);
                else if (st.selCol === 'wh') openWhF4(st.selRow);
                else if (st.selCol === 'lead') openLeadCal(st.selRow);
                else say('info', 'F4 busca en «Material» y «Almacén» y abre el calendario en «Fecha de entrega»');
            };
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && (k === 'ArrowUp' || k === 'ArrowDown')) { e.preventDefault(); moveLine(k === 'ArrowUp' ? -1 : 1); return; }
            if (k === 'ArrowDown' && e.altKey) { e.preventDefault(); openHere(); return; }
            if ((e.ctrlKey || e.metaKey) && !e.altKey && (k === 'c' || k === 'C') && st.selCol === 'lead') {
                clip.copied = false;
                var ctxt = leadCopyTxt();
                setTimeout(function () {
                    if (clip.copied || ctxt === null) return;
                    clip.copied = true;
                    try { navigator.clipboard.writeText(ctxt).then(function () { say('ok', 'Fecha copiada: ' + (ctxt || 'vacía')); }, function () { say('warn', 'Copiar: el navegador no dio acceso al portapapeles'); }); }
                    catch (er) { say('warn', 'Copiar: el navegador no dio acceso al portapapeles'); }
                }, 120);
                return;
            }
            if ((e.ctrlKey || e.metaKey) && !e.altKey && (k === 'v' || k === 'V')) {
                clip.pasted = false;
                setTimeout(function () {
                    if (clip.pasted) return;
                    clip.pasted = true;
                    if (st.selCol !== 'lead') { say('info', 'Pegar: solo aplica en «Fecha de entrega» · para lo demás usa F2'); return; }
                    if (!st.editable) return;
                    try { navigator.clipboard.readText().then(pasteLead, function () { say('warn', 'Pegar: el navegador no dio acceso al portapapeles · usa F2 y escribe la fecha'); }); }
                    catch (er) { say('warn', 'Pegar: el navegador no dio acceso al portapapeles · usa F2 y escribe la fecha'); }
                }, 150);
                return;
            }
            if ((k === 'Delete' || k === 'Backspace') && isItem(st.selRow) && st.editable) {
                if (st.selCol === 'lead') { e.preventDefault(); setLeadDate(st.selRow, ''); return; }
                if (st.selCol === 'wh') { e.preventDefault(); var lw = lineByUid(st.selRow); if (setWh(lw, null, posOf(lw.uid))) { changed('edit'); render(); } return; }
            }
            if (k === 'ArrowDown') mv(1, 0);
            else if (k === 'ArrowUp') mv(-1, 0);
            else if (k === 'ArrowRight') mv(0, 1);
            else if (k === 'ArrowLeft') mv(0, -1);
            else if (k === 'Enter') mv(e.shiftKey ? -1 : 1, 0);
            else if (k === 'Tab') {
                var r = keys.indexOf(st.selRow), c = cols.indexOf(st.selCol);
                if ((!e.shiftKey && r === keys.length - 1 && c === cols.length - 1) || (e.shiftKey && r <= 0 && c <= 0)) return;
                mv(0, e.shiftKey ? -1 : 1);
            }
            else if (k === 'F2') { e.preventDefault(); startEdit(st.selRow, st.selCol, null); }
            else if (k === 'F4') { e.preventDefault(); openHere(); }
            else if (k === 'Home') { e.preventDefault(); selectCell(st.selRow, cols[0]); }
            else if (k === 'End') { e.preventDefault(); selectCell(st.selRow, cols[cols.length - 1]); }
            else if (k === 'PageUp' || k === 'PageDown') { e.preventDefault(); if (e.ctrlKey || e.metaKey) goPos(0, k === 'PageUp' ? 0 : st.lines.length - 1); else goPos(k === 'PageUp' ? -1 : 1); focusAfter = true; render(); }
            else if (k === 'Escape') { if (st.filterOpen || st.colsOpen) { st.filterOpen = st.colsOpen = false; render(); } }
            else if (k.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
                var ce = canEdit(st.selRow, st.selCol);
                if (ce[0]) { e.preventDefault(); startEdit(st.selRow, st.selCol, k); }
                else if (st.editable) say('warn', ce[1]);
            }
        });

        // ---------- eventos: barra ----------
        barEl.addEventListener('click', function (e) { var b = e.target.closest('[data-qi-act]'); if (b) act(b.getAttribute('data-qi-act')); });
        barEl.addEventListener('change', function (e) {
            var c = e.target.getAttribute && e.target.getAttribute('data-qi-col');
            if (!c) return;
            var on = e.target.checked;
            st.hidden = on ? st.hidden.filter(function (x) { return x !== c; }) : st.hidden.concat([c]);
            try { localStorage.setItem(HIDDEN_KEY, JSON.stringify(st.hidden)); } catch (er) { /* */ }
            render();
            say('info', 'Columna «' + colLbl(c) + '» ' + (on ? 'visible' : 'oculta') + ' · disposición del usuario');
        });
        barEl.addEventListener('keydown', function (e) {
            if (e.target.hasAttribute && e.target.hasAttribute('data-qi-filter')) {
                if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); act('applyFilter'); }
                else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); st.filterOpen = false; focusAfter = true; render(); }
            } else if (e.key === 'Escape' && (st.colsOpen || st.filterOpen)) { e.stopPropagation(); st.colsOpen = st.filterOpen = false; focusAfter = true; render(); }
        });
        if (chipsEl) chipsEl.addEventListener('click', function (e) { var b = e.target.closest('[data-qi-act]'); if (b) act(b.getAttribute('data-qi-act')); });
        document.addEventListener('mousedown', function (e) {
            if (e.target.closest && e.target.closest('.sap-dp-back')) return;
            if ((st.filterOpen || st.colsOpen) && !barEl.contains(e.target)) { st.filterOpen = st.colsOpen = false; render(); }
        });

        // ---------- eventos: detalle ----------
        if (detEl) {
            detEl.addEventListener('click', function (e) {
                var b = e.target.closest('[data-qi-act]');
                if (b) { act(b.getAttribute('data-qi-act')); return; }
                var pt = e.target.closest('[data-qi-ptab]');
                if (pt) { st.pTab = +pt.getAttribute('data-qi-ptab'); render(); return; }
                var lc = e.target.closest('[data-qi-ldate]');
                if (lc && st.editable) { setLeadDate(st.selRow, lc.getAttribute('data-qi-ldate')); return; }
                if (e.target.closest('[data-qi-dcal], [data-qi-dlead]') && st.editable) openLeadCal(st.selRow, true);
            });
            detEl.addEventListener('change', function (e) {
                var t = e.target;
                if (t.hasAttribute('data-qi-pos')) { if (t.value) { st.selRow = t.value; render(); } return; }
                var k = t.getAttribute('data-d');
                var l = lineByUid(st.selRow);
                if (!k || !l || !st.editable) return;
                var v = t.value.trim(), pos = posOf(l.uid), did = false;
                if (k === 'qty') {
                    var r = setQty(l, v === '' ? 0 : num(v), pos);
                    if (r === null) { t.value = String(l.qty); return; }
                    did = r;
                } else if (k === 'price') {
                    var p = v === '' ? null : num(v);
                    if (v !== '' && (p == null || p < 0)) { say('bad', 'Pos. ' + pos + ': el precio no es un importe válido'); t.value = l.price != null ? String(l.price) : ''; return; }
                    did = setField(l, 'price', p);
                } else if (k === 'disc') {
                    var d = v === '' ? null : num(v);
                    if (v !== '' && d == null) { say('bad', 'Pos. ' + pos + ': el descuento no es un número'); t.value = l.disc != null ? String(l.disc) : ''; return; }
                    did = setField(l, 'disc', d);
                    if (d != null && (d < 0 || d > 100)) say('bad', 'Pos. ' + pos + ': el descuento va de 0 a 100 %');
                } else if (k === 'name') {
                    if (isCat(l)) { t.value = l.name; say('info', 'Pos. ' + pos + ' · Descripción: viene del catálogo; no se modifica'); return; }
                    did = setField(l, 'name', v);
                }
                if (did) { clearServerErr(l.uid); changed('edit'); setTimeout(render, 0); }
            });
            detEl.addEventListener('keydown', function (e) {
                var t = e.target;
                if (t.hasAttribute('data-qi-dlead') && st.editable) {
                    if (e.key === 'F4' || e.key === 'Enter' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); e.stopPropagation(); openLeadCal(st.selRow, true); return; }
                    if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); setLeadDate(st.selRow, ''); return; }
                }
                if (t.tagName === 'INPUT' && t.hasAttribute('data-d') && e.key === 'Enter') { e.preventDefault(); t.blur(); t.focus(); }
                if (e.key === 'PageUp' || e.key === 'PageDown') { e.preventDefault(); goPos(e.key === 'PageUp' ? -1 : 1); }
            });
        }

        // ---------- API ----------
        function lineApi(l) {
            var i = idxOf(l.uid);
            return {
                uid: l.uid, id: l.id, index: i, pos: (i + 1) * 10, product_id: l.product_id, sku: l.sku, name: l.name, unit: l.unit, um: umOf(l.unit)[0],
                qty: l.qty, delivered: l.delivered, pending: pending(l), warehouse_id: l.warehouse_id, warehouse_code: lineWhCode(l) || headWhCode(),
                effective_warehouse_id: l.warehouse_id || st.whId || null, delivery_date: l.date, price: l.price, locked: l.locked,
                deliveries: l.deliveries.slice(), legacy: l.legacy
            };
        }
        var api = {
            getItems: function () {
                return st.lines.map(function (l) {
                    var o = {
                        product_id: l.product_id || null,
                        name: l.name.trim(),
                        unit: l.unit || null,
                        qty_ordered: Math.round(Number(l.qty) || 0),
                        warehouse_id: l.warehouse_id || null,
                        delivery_date: l.date || null,
                        unit_price: l.price == null ? null : Number(l.price),
                        discount_percent: l.disc == null ? null : Number(l.disc)
                    };
                    if (l.id) o.id = l.id;
                    if (l.quote_item_id) o.quote_item_id = l.quote_item_id;
                    if (l.sku) o.sku = l.sku;
                    return o;
                });
            },
            getLines: function () { return st.lines.map(lineApi); },
            selectedLine: function () { var l = lineByUid(st.selRow); return l ? lineApi(l) : null; },
            replaceAll: function (items) { st.editing = null; loadItems(items); st.lines.forEach(function (l) { l.stale = !l.situation; }); render(); changed('replace'); },
            applyServerItem: function (it) {
                if (!it || !it.id) return false;
                for (var i = 0; i < st.lines.length; i++) {
                    if (st.lines[i].id === parseInt(it.id, 10)) {
                        var nl = lineFrom(it);
                        nl.uid = st.lines[i].uid;
                        nl.hist = st.lines[i].hist;
                        st.lines[i] = nl;
                        lastSel = null;
                        if (!st.editing) render();
                        return true;
                    }
                }
                return false;
            },
            setHeader: function (h) {
                h = h || {};
                if (h.currency) st.currency = h.currency;
                if (h.warehouse_id !== undefined) st.whId = h.warehouse_id ? parseInt(h.warehouse_id, 10) || null : null;
                if (h.warehouse_code !== undefined) st.whCode = h.warehouse_code || '';
                if (h.generalDate !== undefined) st.generalDate = isIso(h.generalDate) ? h.generalDate : '';
                if (h.warehouse && h.warehouse.id && !whById(h.warehouse.id)) st.warehouses.push(h.warehouse);
                if (!st.editing) render();
            },
            validate: function () {
                st.validated = true;
                var E = computeErrors();
                if (!st.editing) render();
                return E.map(function (e) { return e.msg; });
            },
            /** Errores 422 del servidor por posición: [{index, msg, col}]. */
            markServerErrors: function (list) {
                st.serverErr = {};
                (list || []).forEach(function (e) {
                    var l = st.lines[e.index];
                    if (l) st.serverErr[l.uid] = { msg: 'Partida ' + ((e.index + 1) * 10) + ': ' + e.msg, col: e.col || 'qty' };
                });
                var first = st.lines[(list && list[0] && list[0].index) || 0];
                if (first && list && list.length) st.selRow = first.uid;
                render();
            },
            clearErrors: function () { st.validated = false; st.serverErr = {}; if (!st.editing) render(); },
            onChange: function (fn) { if (typeof fn === 'function') st.listeners.push(fn); return api; },
            onSelect: function (fn) { if (typeof fn === 'function') st.selListeners.push(fn); return api; },
            count: function () { return st.lines.length; },
            focus: function () {
                var E = computeErrors();
                var first = (st.validated || Object.keys(st.serverErr).length) && E.length ? E[0] : null;
                if (first) { st.selRow = first.uid; st.selCol = first.col; }
                else if (!st.selRow) st.selRow = st.lines.length ? st.lines[0].uid : (st.editable ? 'new-0' : null);
                focusAfter = true; render();
                if (root.scrollIntoView) root.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                if (first) say('bad', first.msg);
            },
            setEditable: function (on) {
                st.editable = !!on; st.editing = null;
                root.setAttribute('data-editable', st.editable ? '1' : '0');
                if (!st.editable && !isItem(st.selRow)) st.selRow = st.lines.length ? st.lines[0].uid : null;
                render();
            },
            isEditable: function () { return st.editable; },
            render: function () { lastSel = null; render(); },
            el: root
        };
        root.__oiApi = api;
        render();
        return api;
    }

    window.OrdersItems = { mount: mount, version: '2026-12-13' };
})();
