/*
 * Cotizaciones v2 · Partidas (rejilla ALV de posiciones, detalle de posición y totales).
 * Porta la Zona 2 / Zona 3 de Cotizacion-crear.dc.html con las decisiones aprobadas:
 * sin columna «Por», sin almacén por partida, UM = unidad del producto, Grupo art. = categoría,
 * cantidad entera, margen solo con permiso de costos.
 *
 * var api = window.QuotesItems.mount(rootEl, {
 *   items, editable, currency, exchangeRate, taxRate, isrRate, discountPercent, generalLead,
 *   perms, f4Url ('…/__ENTITY__'), availabilityUrl, serviceNewMode, catalogs, productUrl ('…/__ID__')
 * });
 * api.getItems()      → items_json de QuoteService::store/update
 * api.getTotals()     → {subtotal, discount_total, tax_total, isr_retention_total, total, …} (= QuoteService::calculateTotals)
 * api.setHeader({currency, exchangeRate, taxRate, isrRate, discountPercent, generalLead})
 * api.addLine(partial) → uid · api.updateLine(uid, partial) · api.removeLine(uid) · api.findLine(fn) → uid|null
 * api.validate() → [mensajes] · api.onChange(fn) · api.productIds() · api.focus() · api.setEditable(bool)
 * api.getLines() · api.hasServiceLines() · api.count()
 * Sin dependencias obligatorias; usa SAP.f4, SAP.status y SAP.fetchJson (capa SAP) si existen. ES5.
 */
(function () {
    'use strict';
    if (window.QuotesItems) return;
    var SAP = window.SAP = window.SAP || {};

    // ---------- utilidades ----------
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function norm(s) {
        return String(s == null ? '' : s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    }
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
            if (Object.prototype.toString.call(v) === '[object Array]') v.forEach(function (x) { parts.push(encodeURIComponent(k + '[]') + '=' + encodeURIComponent(x)); });
            else parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v));
        });
        return parts.length ? '?' + parts.join('&') : '';
    }
    function svg(d, w, sw) {
        return '<svg width="' + (w || 13) + '" height="' + (w || 13) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>';
    }
    var IC = {
        search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        detail: 'M15 12h-5M15 8h-5M19 17V5a2 2 0 0 0-2-2H4M8 21h12a2 2 0 0 0 2-2v-1a1 1 0 0 0-1-1H11a1 1 0 0 0-1 1v1a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v2a1 1 0 0 0 1 1h3',
        copy: 'M10 8h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2ZM4 16a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2',
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        sort: 'm21 16-4 4-4-4M17 20V4M3 8l4-4 4 4M7 4v16',
        filter: 'M22 3H2l8 9.46V19l4 2v-8.54L22 3z',
        sigma: 'M18 7V5a1 1 0 0 0-1-1H6.5a.5.5 0 0 0-.4.8l4.5 6a2 2 0 0 1 0 2.4l-4.5 6a.5.5 0 0 0 .4.8H17a1 1 0 0 0 1-1v-2',
        cols: 'M12 3v18M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z',
        plus: 'M12 5v14M5 12h14',
        up: 'm18 15-6-6-6 6',
        down: 'm6 9 6 6 6-6',
        x: 'M18 6 6 18M6 6l12 12',
        text: 'M4 7V4h16v3M9 20h6M12 4v16',
        file: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M9 15l2 2 4-4'
    };

    // UM = unidad del producto (stock_unit) → clave corta y nombre.
    var UMC = {
        pieza: ['PZA', 'Pieza'], juego: ['JGO', 'Juego'], kit: ['KIT', 'Kit'], metro: ['M', 'Metro'], kg: ['KG', 'Kilogramo'],
        litro: ['L', 'Litro'], servicio: ['SER', 'Unidad de servicio'], cubeta: ['CUB', 'Cubeta']
    };
    function umOf(unit) {
        var k = String(unit || 'pieza').toLowerCase();
        if (UMC[k]) return UMC[k];
        return [String(unit).slice(0, 4).toUpperCase(), String(unit)];
    }
    var KIND_LBL = { producto: 'Producto', servicio: 'Servicio', cargo: 'Cargo', libre: 'Línea libre' };

    // Columnas (CQ_COLS del diseño sin «Por» ni «Almacén»; IVA y Margen agregados).
    var COLS = [
        { k: 'pos', l: 'Pos', tip: 'Número de posición; avanza de 10 en 10, como en SAP.', w: 44, a: 'right' },
        { k: 'sku', l: 'Material', tip: 'Clave del producto o servicio del catálogo; F4 o doble clic lo busca.', w: 112, ed: true },
        { k: 'name', l: 'Texto breve', tip: 'Descripción corta que sale en el PDF; se puede ajustar por posición.', w: 0, ed: true },
        { k: 'qty', l: 'Cantidad', tip: 'Cantidad cotizada (número entero), en la unidad de medida de la posición.', w: 66, a: 'right', ed: true },
        { k: 'unit', l: 'UM', tip: 'Unidad de medida de venta: la unidad del producto (pieza, servicio, kg…).', w: 44, nosort: true },
        { k: 'lead', l: 'Entrega', tip: 'Tiempo de entrega de la posición; si está vacío toma la entrega general.', w: 112, ed: true },
        { k: 'price', l: 'Precio neto', tip: 'Precio unitario antes de descuento e IVA, en la moneda del documento.', w: 96, a: 'right', ed: true },
        { k: 'cur', l: 'Mon.', tip: 'Moneda del documento (MXN o USD).', w: 42, nosort: true },
        { k: 'disc', l: 'Desc. %', tip: 'Descuento de la posición, en porcentaje sobre el precio neto.', w: 54, a: 'right', ed: true },
        { k: 'iva', l: 'IVA', tip: 'IVA trasladado de la posición: tasa de la cabecera sobre el importe, después del descuento global.', w: 84, a: 'right' },
        { k: 'imp', l: 'Importe', tip: 'Importe de la posición: cantidad × precio, menos descuento, sin IVA.', w: 104, a: 'right' },
        { k: 'grp', l: 'Grupo art.', tip: 'Grupo de artículos: la categoría del catálogo (Calderas, Bombas, Químicos…).', w: 96 },
        { k: 'margin', l: 'Margen', tip: 'Margen de la posición: (valor neto − costo estándar × cantidad) ÷ valor neto.', w: 64, a: 'right', costs: true }
    ];
    var LOCKED = ['pos', 'sku', 'name', 'imp'];
    var EMPTY = ['new-0', 'new-1', 'new-2'];
    var PTABS = [
        { n: 'Datos del material' }, { n: 'Cantidades' }, { n: 'Entrega' }, { n: 'Factura', soon: true },
        { n: 'Condiciones' }, { n: 'Historial de la partida' }, { n: 'Textos' }
    ];
    var LEAD_CHIPS = ['Inmediato', '1 semana', '2 a 3 semanas', '3 a 4 semanas', '4 a 6 semanas'];
    var FIELD_LBL = { sku: 'Material', name: 'Texto breve', qty: 'Cantidad', price: 'Precio neto', disc: 'Desc. %', lead: 'Entrega', notes: 'Texto de posición' };
    var HIDDEN_KEY = 'qv2.items.hidden';

    function colLbl(k) { for (var i = 0; i < COLS.length; i++) if (COLS[i].k === k) return COLS[i].l; return k; }
    function colOf(k) { for (var i = 0; i < COLS.length; i++) if (COLS[i].k === k) return COLS[i]; return null; }

    function mount(root, opts) {
        opts = opts || {};
        if (root && root.__qiApi) return root.__qiApi;
        var gridEl = root.querySelector('[data-qi-grid]');
        var barEl = root.querySelector('[data-qi-bar]');
        var detEl = root.querySelector('[data-qi-detail]');
        var infoEl = root.querySelector('[data-qi-info]');
        var chipsEl = root.querySelector('[data-qi-chips]');
        var helpEl = root.querySelector('[data-qi-help]');
        var perms = opts.perms || {};
        var hidden = [];
        try { hidden = JSON.parse(localStorage.getItem(HIDDEN_KEY) || '[]') || []; } catch (e) { hidden = []; }

        var st = {
            lines: [], seq: 0,
            editable: opts.editable !== undefined ? !!opts.editable : root.getAttribute('data-editable') !== '0',
            currency: opts.currency || 'MXN',
            fx: num(opts.exchangeRate) || 0,
            taxRate: num(opts.taxRate) != null ? num(opts.taxRate) : 16,
            isrRate: num(opts.isrRate) || 0,
            dg: num(opts.discountPercent) || 0,
            generalLead: opts.generalLead || '',
            f4Url: opts.f4Url || '',
            availabilityUrl: opts.availabilityUrl || '',
            productUrl: opts.productUrl || root.getAttribute('data-product-url') || '',
            serviceNewMode: !!opts.serviceNewMode,
            selRow: null, selCol: 'sku', editing: null, draft: '',
            marks: {}, sortKey: '', sortDir: 1, filterQ: '', filterOpen: false, colsOpen: false,
            hidden: hidden, showTotals: true, detOpen: true, pTab: 0,
            validated: false, avail: {}, warehouses: null, listeners: [], pending: 0
        };

        // ---------- líneas ----------
        function newUid() { st.seq += 1; return 'L' + st.seq; }
        function lineFrom(p) {
            p = p || {};
            var sku = p.sku != null ? p.sku : (p.product_sku != null ? p.product_sku : '');
            if (sku === '—') sku = '';
            var pid = p.product_id ? parseInt(p.product_id, 10) || null : null;
            var spid = p.service_page_id ? parseInt(p.service_page_id, 10) || null : null;
            var kind = p.kind || p.type || (spid ? 'servicio' : (pid ? 'producto' : 'libre'));
            if (String(sku).toUpperCase() === 'FLETE' && !pid) kind = 'cargo';
            if (!KIND_LBL[kind]) kind = pid ? 'producto' : (spid ? 'servicio' : 'libre');
            var qty = num(p.qty != null ? p.qty : p.quantity);
            var price = num(p.price != null ? p.price : p.unit_price);
            var lead = p.lead != null ? p.lead : (p.delivery_time != null ? p.delivery_time : (p.lead_time || ''));
            return {
                uid: newUid(),
                product_id: pid,
                service_page_id: spid,
                sku: String(sku || ''),
                name: String(p.name != null ? p.name : (p.product_name || '')),
                qty: qty == null ? 1 : Math.round(qty),
                price: price == null ? 0 : price,
                disc: num(p.disc != null ? p.disc : p.discount_percent) || 0,
                lead: String(lead || ''),
                notes: String(p.notes || p.text || ''),
                unit: p.unit || (kind === 'servicio' || kind === 'cargo' ? 'servicio' : 'pieza'),
                category: p.category || (kind === 'servicio' ? 'Servicios' : (kind === 'cargo' ? 'Cargos' : '')),
                kind: kind,
                stock: p.stock != null && p.stock !== '' ? Number(p.stock) : null,
                cost: p.cost != null && p.cost !== '' ? Number(p.cost) : null,
                listPrice: p.list_price != null ? Number(p.list_price) : (p.listPrice != null ? Number(p.listPrice) : null),
                hist: []
            };
        }
        function lineByUid(uid) { for (var i = 0; i < st.lines.length; i++) if (st.lines[i].uid === uid) return st.lines[i]; return null; }
        function idxOf(uid) { for (var i = 0; i < st.lines.length; i++) if (st.lines[i].uid === uid) return i; return -1; }
        function posOf(uid) { var i = idxOf(uid); return i < 0 ? 0 : (i + 1) * 10; }
        function isItem(rk) { return !!lineByUid(rk); }
        function fmtVal(k, v) {
            if (k === 'price') return money(v || 0, st.currency);
            if (k === 'disc') return FP.format(v || 0) + ' %';
            return v === '' || v == null ? 'vacío' : String(v);
        }
        function setField(l, k, v, silentHist) {
            var old = l[k];
            if (String(old) === String(v)) return false;
            l[k] = v;
            if (!silentHist && FIELD_LBL[k]) l.hist.push({ f: FIELD_LBL[k], a: fmtVal(k, old), b: fmtVal(k, v) });
            return true;
        }

        (opts.items || []).forEach(function (it) { st.lines.push(lineFrom(it)); });
        st.selRow = st.lines.length ? st.lines[0].uid : (st.editable ? 'new-0' : null);

        // ---------- cálculos (QuoteService::calculateTotals + cqTotals del diseño) ----------
        function calc() {
            var dg = clamp(st.dg, 0, 100), rate = Number(st.taxRate) || 0, isr = Number(st.isrRate) || 0;
            var sub = 0, gross = 0, by = {};
            var rows = st.lines.map(function (l, i) {
                var q = Number(l.qty) || 0, p = Number(l.price) || 0, d = clamp(l.disc, 0, 100);
                var g = q * p, imp = r2(g * (1 - d / 100));
                sub += imp; gross += g;
                var x = { l: l, pos: (i + 1) * 10, imp: imp, g: g };
                by[l.uid] = x;
                return x;
            });
            sub = r2(sub);
            var dgAmt = r2(sub * dg / 100);
            var taxable = r2(sub - dgAmt);
            var tax = r2(taxable * rate / 100);
            var isrT = r2(taxable * isr / 100);
            var total = r2(taxable + tax - isrT);
            rows.forEach(function (x) {
                x.net = x.imp * (1 - dg / 100);
                x.iva = x.net * rate / 100;
                x.margin = (perms.costs && x.l.cost != null && x.net > 0) ? (x.net - x.l.cost * (Number(x.l.qty) || 0)) / x.net : null;
            });
            var fx = st.currency === 'USD' ? (Number(st.fx) || 0) : 1;
            return {
                rows: rows, by: by, subtotal: sub, gross: r2(gross), lineDisc: r2(gross - sub), dg: dg, dgAmt: dgAmt, taxable: taxable,
                tax: tax, isr: isrT, total: total, fx: fx, totalMxn: r2(total * fx), rate: rate, isrRate: isr
            };
        }

        // ---------- validación ----------
        function computeErrors() {
            var E = [];
            if (!st.lines.length) E.push({ uid: 'new-0', col: 'sku', msg: 'Agrega al menos una partida: escribe un material en la primera fila vacía.' });
            st.lines.forEach(function (l, i) {
                var pos = (i + 1) * 10, nm = l.name.trim() || 'sin texto';
                var add = function (col, m) { E.push({ uid: l.uid, col: col, msg: 'Partida ' + pos + ' («' + nm + '»): ' + m }); };
                if (!l.name.trim()) add('name', 'escribe el texto breve.');
                if (!(l.qty > 0) || Math.round(l.qty) !== l.qty) add('qty', 'la cantidad debe ser un entero mayor a 0.');
                if (!(l.price > 0)) add('price', 'no tiene precio neto.');
                if (l.disc < 0 || l.disc > 100) add('disc', 'el descuento va de 0 a 100 %.');
            });
            return E;
        }
        function errorsNow() { return st.validated ? computeErrors() : []; }
        function cellErr(E, uid, col) { for (var i = 0; i < E.length; i++) if (E[i].uid === uid && E[i].col === col) return E[i]; return null; }

        function semOf(x, E) {
            var errs = E.filter(function (e) { return e.uid === x.l.uid; });
            if (errs.length) return ['bad', 'Error: ' + errs.map(function (e) { return e.msg.split('): ').slice(1).join('): '); }).join(' · '), 'Error'];
            var miss = [];
            if (!x.l.name.trim()) miss.push('texto breve');
            if (!(x.l.qty > 0)) miss.push('cantidad');
            if (!(x.l.price > 0)) miss.push('precio neto');
            if (miss.length) return ['warn', 'Incompleta: falta ' + miss.join(', '), 'Incompleta'];
            if (x.l.kind === 'producto' && x.l.stock != null && x.l.qty > x.l.stock) {
                return ['warn', 'Faltante: se piden ' + FI.format(x.l.qty) + ' y hay ' + FI.format(x.l.stock) + ' en existencia (MRP al aceptar)', 'Faltante'];
            }
            return ['ok', 'Completa' + (x.l.kind === 'producto' && x.l.stock != null ? ' · disponible en existencia' : ''), 'Completa'];
        }

        // ---------- estado de la barra (capa SAP) ----------
        function say(tone, msg, o) {
            tone = tone === 'note' ? 'info' : (tone || 'info');
            if (SAP.status) SAP.status(msg, tone, o || {});
            if (helpEl && !SAP.status) { helpEl.textContent = msg; helpEl.setAttribute('data-tone', tone); }
        }
        function changed(reason) {
            st.listeners.forEach(function (fn) { try { fn(api, reason || 'items'); } catch (e) { if (window.console) console.error(e); } });
        }

        // ---------- vista (filtro y orden; la posición no cambia) ----------
        function visCols() {
            return COLS.filter(function (c) { return (!c.costs || perms.costs) && st.hidden.indexOf(c.k) < 0; });
        }
        function grpOf(l) { return l.category || (l.kind === 'servicio' ? 'Servicios' : (l.kind === 'cargo' ? 'Cargos' : '—')); }
        function dispRows(C) {
            var d = C.rows.slice();
            if (st.filterQ.trim()) {
                var q = norm(st.filterQ);
                d = d.filter(function (x) { return norm(x.l.sku + ' ' + x.l.name + ' ' + grpOf(x.l)).indexOf(q) >= 0; });
            }
            if (st.sortKey) {
                var k = st.sortKey, dir = st.sortDir;
                var val = function (x) {
                    return { pos: x.pos, sku: x.l.sku, name: x.l.name, qty: x.l.qty, lead: x.l.lead || '', price: x.l.price, disc: x.l.disc, iva: x.iva, imp: x.imp, grp: grpOf(x.l), margin: x.margin == null ? -1e9 : x.margin }[k];
                };
                d.sort(function (a, b) {
                    var x = val(a), y = val(b);
                    return (typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), 'es')) * dir;
                });
            }
            return d;
        }
        function rowKeys(C) {
            var keys = dispRows(C).map(function (x) { return x.l.uid; });
            return st.editable ? keys.concat(EMPTY) : keys;
        }
        function colKeys() { return visCols().map(function (c) { return c.k; }); }

        // ---------- celdas ----------
        function cellView(x, k, C) {
            var l = x.l;
            switch (k) {
                case 'pos': return [String(x.pos), ''];
                case 'sku':
                    if (l.sku) return [l.sku, l.product_id && st.productUrl ? 'link' : 'mono'];
                    if (l.kind === 'servicio') return ['Servicio', 'muted'];
                    return ['Libre', 'muted'];
                case 'name': return l.name ? [l.name, ''] : ['Sin texto breve', 'muted'];
                case 'qty': return [FI.format(l.qty || 0), ''];
                case 'unit': return [umOf(l.unit)[0], ''];
                case 'lead': return l.lead ? [l.lead, ''] : [st.generalLead ? st.generalLead + ' (gral.)' : '—', 'muted'];
                case 'price': return l.price > 0 ? [fmtN(l.price), ''] : ['', ''];
                case 'cur': return [st.currency, ''];
                case 'disc': return [l.disc ? FP.format(l.disc) : '', ''];
                case 'iva': return [fmtN(x.iva), ''];
                case 'imp': return [fmtN(x.imp), 'strong'];
                case 'grp': return [grpOf(l), l.category ? '' : 'muted'];
                case 'margin':
                    if (x.margin == null) return ['—', 'muted'];
                    return [FP.format(Math.round(x.margin * 1000) / 10) + ' %', x.margin < 0.15 ? 'bad' : (x.margin < 0.25 ? 'warn' : 'good')];
                default: return ['', ''];
            }
        }
        function canEdit(rk, ck) {
            if (!st.editable) return [false, 'Visualizar: la cotización no se puede modificar aquí'];
            var col = colOf(ck);
            if (!col || !col.ed) return [false, '«' + colLbl(ck) + '» se calcula: no se edita en la celda'];
            var l = lineByUid(rk);
            if (!l) return ck === 'sku' || ck === 'name' ? [true, ''] : [false, 'Fila vacía: empieza por el material o el texto breve'];
            if (ck === 'sku' && l.kind === 'cargo') return [false, 'El flete se controla desde Envío / Dirección'];
            return [true, ''];
        }
        function rawOf(rk, ck) {
            var l = lineByUid(rk);
            if (!l) return '';
            if (ck === 'price') return l.price ? String(l.price) : '';
            if (ck === 'disc') return l.disc ? String(l.disc) : '';
            if (ck === 'qty') return String(l.qty || '');
            return String(l[ck] == null ? '' : l[ck]);
        }
        function cellId(rk, ck) { return 'qi-' + rootId + '-' + rk + '-' + ck; }

        function gridTemplate(cols) {
            return '26px 22px ' + cols.map(function (c) { return c.w ? c.w + 'px' : 'minmax(150px, 1fr)'; }).join(' ');
        }
        function gridMinWidth(cols) {
            return 48 + cols.reduce(function (a, c) { return a + (c.w || 150); }, 0);
        }

        function cellHtml(rk, x, col, C, E) {
            var isSel = rk === st.selRow && col.k === st.selCol;
            var isEd = !!(st.editing && st.editing.row === rk && st.editing.col === col.k);
            var l = x ? x.l : null;
            var err = l ? cellErr(E, l.uid, col.k) : (rk === 'new-0' && col.k === 'sku' ? cellErr(E, 'new-0', 'sku') : null);
            var ce = canEdit(rk, col.k);
            var ro = !!l && (!col.ed || (col.k === 'sku' && l.kind === 'cargo'));
            var t = x ? cellView(x, col.k, C) : ['', ''];
            var cls = 'qi-c' + (col.a === 'right' ? ' qi-c--r' : '') + (ro ? ' qi-c--ro' : '') + (isSel ? ' is-sel' : '') + (err ? ' is-err' : '') + (isEd ? ' is-ed' : '');
            var title;
            if (err) title = err.msg;
            else if (l) title = colLbl(col.k) + ' · pos. ' + x.pos + (ro ? ' (solo lectura)' : (col.k === 'sku' ? ' · lupa, F4 o doble clic para cambiar el producto · F2 escribe el SKU' : (col.k === 'name' ? ' · clic para editar el texto breve' : ' · doble clic o F2 para editar')));
            else title = col.k === 'sku' ? 'Fila vacía: lupa, F4 o doble clic para agregar productos · o escribe el SKU' : (col.k === 'name' ? 'Fila vacía: escribe un texto breve' : '');
            var aria = (l ? 'Posición ' + x.pos : 'Fila vacía') + ', ' + colLbl(col.k) + (t[0] ? ': ' + t[0] : '') + (err ? ', error' : '');
            var h = '<div class="' + cls + '" id="' + cellId(rk, col.k) + '" role="gridcell" data-r="' + esc(rk) + '" data-k="' + col.k + '" title="' + esc(title) + '" aria-label="' + esc(aria) + '"' + (isSel ? ' aria-selected="true"' : '') + '>';
            if (isEd) {
                var ph = !l && col.k === 'sku' ? 'SKU o nombre…' : (col.k === 'lead' && st.generalLead ? 'General: ' + st.generalLead : '');
                h += '<input class="qi-in' + (col.a === 'right' ? ' qi-in--r' : '') + '" data-qi-ed value="' + esc(st.draft) + '" placeholder="' + esc(ph) + '" aria-label="Editar ' + esc(aria) + '"' + (col.k === 'qty' ? ' inputmode="numeric"' : (col.k === 'price' || col.k === 'disc' ? ' inputmode="decimal"' : '')) + ' autocomplete="off">';
            } else if (!l) {
                if (col.k === 'sku' && rk === 'new-0') h += '<span class="qi-t qi-t--ph">Nuevo material…</span>';
                else h += '<span class="qi-t"></span>';
            } else if (t[1] === 'link') {
                h += '<span class="qi-t"><a class="qi-link" tabindex="-1" target="_blank" rel="noopener" href="' + esc(st.productUrl.replace('__ID__', l.product_id)) + '" title="Abrir el material ' + esc(t[0]) + '">' + esc(t[0]) + '</a></span>';
            } else {
                h += '<span class="qi-t qi-t--' + (t[1] || 'plain') + (col.k === 'pos' || col.k === 'sku' ? ' qi-t--mono' : '') + '">' + esc(t[0]) + '</span>';
            }
            if (col.k === 'sku' && !isEd && st.editable && !(l && l.kind === 'cargo')) {
                var lbl = l ? (l.sku || l.product_id || l.service_page_id ? 'Cambiar el producto de la pos. ' + x.pos + ' (F4)' : 'Elegir producto para la pos. ' + x.pos + ' (F4)') : 'Buscar producto para agregar una partida (F4)';
                h += '<button type="button" class="qi-lupa" tabindex="-1" data-qi-lupa="' + esc(rk) + '" aria-label="' + esc(lbl) + '" title="' + esc(lbl) + '">' + svg(IC.search, 12) + '</button>';
            }
            return h + '</div>';
        }

        // ---------- render ----------
        var rootId = 'g' + Math.floor(Math.random() * 1e6).toString(36);
        var focusAfter = false;

        function renderGrid(C, E) {
            var cols = visCols();
            var tpl = gridTemplate(cols);
            var minW = gridMinWidth(cols);
            var rs = 'grid-template-columns:' + tpl + ';min-width:' + minW + 'px';
            var disp = dispRows(C);
            var allMarked = disp.length > 0 && disp.every(function (x) { return st.marks[x.l.uid]; });
            var h = '<div class="qi-row qi-row--head" role="row" style="' + rs + '">';
            h += '<span class="qi-hc" role="columnheader">' + (st.editable ? '<input type="checkbox" data-qi-markall' + (allMarked ? ' checked' : '') + ' aria-label="Marcar todas las posiciones" tabindex="-1">' : '') + '</span>';
            h += '<span class="qi-hc" role="columnheader" aria-label="Semáforo" title="Semáforo de estatus"><span class="qi-semhd"></span></span>';
            cols.forEach(function (c, ci) {
                var arrow = st.sortKey === c.k ? (st.sortDir === 1 ? '▲' : '▼') : '';
                h += '<span class="qi-ghw"><button type="button" class="qi-gh' + (c.a === 'right' ? ' qi-gh--r' : '') + (c.k === st.selCol ? ' is-col' : '') + '" role="columnheader" tabindex="-1" data-qi-sort="' + c.k + '" title="' + esc(c.tip + ' · Clic ordena por ' + c.l) + '">' +
                    esc(c.l) + (arrow ? '<span class="qi-arrow">' + arrow + '</span>' : '') + '</button><span role="tooltip" class="qi-tip ' + (ci >= cols.length / 2 ? 'qi-tip--r' : 'qi-tip--l') + '">' + esc(c.tip) + '</span></span>';
            });
            h += '</div>';
            if (!disp.length && !st.editable) {
                h += '<div class="qi-empty">' + (st.lines.length ? 'Ninguna posición coincide con el filtro.' : 'La cotización no tiene partidas.') + '</div>';
            }
            disp.forEach(function (x) {
                var sem = semOf(x, E), sel = x.l.uid === st.selRow, marked = !!st.marks[x.l.uid];
                h += '<div class="qi-row' + (sel ? ' is-row' : '') + (marked ? ' is-marked' : '') + '" role="row" aria-selected="' + (sel ? 'true' : 'false') + '" style="' + rs + '">';
                h += '<span class="qi-mc">' + (st.editable ? '<input type="checkbox" tabindex="-1" data-qi-mark="' + x.l.uid + '"' + (marked ? ' checked' : '') + ' aria-label="Marcar la posición ' + x.pos + '">' : '') + '</span>';
                h += '<span class="qi-mc" title="' + esc(sem[1]) + '" aria-label="' + esc(sem[2]) + '"><span class="qi-sem qi-sem--' + sem[0] + '"></span></span>';
                cols.forEach(function (c) { h += cellHtml(x.l.uid, x, c, C, E); });
                h += '</div>';
            });
            if (st.editable) {
                EMPTY.forEach(function (rk) {
                    var sel = rk === st.selRow;
                    h += '<div class="qi-row qi-row--new' + (sel ? ' is-row' : '') + '" role="row" style="' + rs + '"><span class="qi-mc"></span><span class="qi-mc"></span>';
                    cols.forEach(function (c) { h += cellHtml(rk, null, c, C, E); });
                    h += '</div>';
                });
            }
            if (st.showTotals) {
                var qty = 0, imp = 0, iva = 0;
                disp.forEach(function (x) { qty += Number(x.l.qty) || 0; imp += x.imp; iva += x.iva; });
                h += '<div class="qi-row qi-row--tot" role="row" aria-label="Totales" style="' + rs + '"><span></span><span></span>';
                cols.forEach(function (c) {
                    var t = '';
                    if (c.k === 'pos') t = 'Σ';
                    else if (c.k === 'name') t = disp.length + (disp.length === 1 ? ' posición' : ' posiciones') + (st.filterQ.trim() ? ' (filtradas)' : '');
                    else if (c.k === 'qty') t = FI.format(qty);
                    else if (c.k === 'cur') t = st.currency;
                    else if (c.k === 'imp') t = fmtN(imp);
                    else if (c.k === 'iva') t = fmtN(iva);
                    h += '<span class="qi-tc' + (c.a === 'right' ? ' qi-tc--r' : '') + (c.k === 'imp' || c.k === 'pos' ? ' qi-tc--b' : '') + '">' + esc(t) + '</span>';
                });
                h += '</div>';
            }
            var sc = gridEl.scrollTop, sl = gridEl.scrollLeft;
            gridEl.innerHTML = h;
            gridEl.scrollTop = sc; gridEl.scrollLeft = sl;
        }

        function renderHead(C) {
            if (infoEl) infoEl.textContent = st.lines.length + (st.lines.length === 1 ? ' posición' : ' posiciones') + ' · ' + st.currency + (st.editable ? '' : ' · solo lectura');
            if (!chipsEl) return;
            var h = '';
            if (st.filterQ.trim()) h += '<button type="button" class="qi-chip qi-chip--accent" data-qi-act="clearFilter" title="Quitar filtro">Filtro: ' + esc(st.filterQ.trim()) + ' ' + svg(IC.x, 10) + '</button>';
            if (st.sortKey) h += '<button type="button" class="qi-chip" data-qi-act="clearSort" title="Volver al orden por posición">' + esc(colLbl(st.sortKey)) + ' ' + (st.sortDir === 1 ? '▲' : '▼') + ' ' + svg(IC.x, 10) + '</button>';
            var mk = markedUids().length;
            if (mk) h += '<span class="qi-marks">' + mk + (mk === 1 ? ' marcada' : ' marcadas') + '</span>';
            chipsEl.innerHTML = h;
            if (helpEl && SAP.status) helpEl.textContent = st.editable ? 'Material: lupa, F4 o doble clic busca el producto · fila vacía al final agrega · F2 edita · Esc cancela' : 'Visualizar · flechas para moverte · RePág/AvPág cambian de posición';
        }

        function btn(act, label, icon, title, extra) {
            return '<button type="button" class="qi-gb' + (extra || '') + '" data-qi-act="' + act + '" title="' + esc(title) + '">' + svg(icon, 13) + esc(label) + '</button>';
        }
        function renderBar(C) {
            var h = btn('detail', 'Detalle', IC.detail, 'Abrir el detalle de la posición seleccionada');
            if (st.editable) {
                h += btn('add', 'Agregar', IC.plus, 'Agregar materiales del catálogo (F4, selección múltiple)');
                h += btn('copy', 'Copiar', IC.copy, 'Copiar las posiciones marcadas o la seleccionada');
                h += btn('delete', 'Borrar', IC.trash, 'Borrar las posiciones marcadas o la seleccionada', ' qi-gb--bad');
                h += '<button type="button" class="qi-gb qi-gb--ic" data-qi-act="up" title="Subir la posición seleccionada (Ctrl+Mayús+↑)" aria-label="Subir la posición">' + svg(IC.up, 13, 2.4) + '</button>';
                h += '<button type="button" class="qi-gb qi-gb--ic" data-qi-act="down" title="Bajar la posición seleccionada (Ctrl+Mayús+↓)" aria-label="Bajar la posición">' + svg(IC.down, 13, 2.4) + '</button>';
            }
            h += '<span class="qi-sep" aria-hidden="true"></span>';
            h += btn('sort', 'Ordenar', IC.sort, 'Ordenar por la columna seleccionada (asc. → desc. → posición)');
            h += btn('filter', 'Filtrar', IC.filter, 'Filtrar');
            h += btn('totals', 'Totales', IC.sigma, 'Mostrar u ocultar la fila de totales');
            h += btn('cols', 'Elegir columnas', IC.cols, 'Elegir columnas');
            var hid = COLS.filter(function (c) { return (!c.costs || perms.costs) && st.hidden.indexOf(c.k) >= 0; }).length;
            if (hid) h += '<span class="qi-hid">' + hid + (hid === 1 ? ' oculta' : ' ocultas') + '</span>';
            h += '<span class="qi-totals" data-qi-totals>';
            h += '<span>Subtotal <b>' + money(C.subtotal, st.currency) + '</b></span>';
            if (C.dgAmt > 0) h += '<span title="Descuento global ' + FP.format(C.dg) + ' % de Condiciones comerciales">Desc. global <b>-' + money(C.dgAmt, st.currency) + '</b></span>';
            h += '<span title="IVA ' + FP.format(C.rate) + ' % sobre ' + money(C.taxable, st.currency) + '">IVA <b>' + money(C.tax, st.currency) + '</b></span>';
            if (C.isr > 0) h += '<span title="Retención de ISR ' + FP.format(C.isrRate) + ' %">Ret. ISR <b>-' + money(C.isr, st.currency) + '</b></span>';
            h += '<span>Total <b class="qi-total">' + money(C.total, st.currency) + '</b></span>';
            if (st.currency === 'USD') h += '<span class="qi-mxn" title="Equivalente en pesos con el tipo de cambio de la cabecera">' + (C.fx > 0 ? '≈ ' + money(C.totalMxn, 'MXN') + ' MXN · TC ' + FP.format(C.fx) : 'Sin tipo de cambio') + '</span>';
            h += '</span>';
            if (st.filterOpen) {
                h += '<div class="qi-pop qi-pop--filter" role="group" aria-label="Filtrar">' +
                    '<label for="qi-filter-' + rootId + '" class="qi-cap">FILTRAR POR MATERIAL, TEXTO O GRUPO</label>' +
                    '<input id="qi-filter-' + rootId + '" class="qi-fld" data-qi-filter value="' + esc(st.filterQ) + '" placeholder="Ej.: bomba, FILT, CAL-" autocomplete="off">' +
                    '<span class="qi-pop__btns"><button type="button" class="qi-pbtn" data-qi-act="clearFilter">Quitar</button><button type="button" class="qi-pbtn qi-pbtn--pri" data-qi-act="applyFilter">Aplicar</button></span></div>';
            }
            if (st.colsOpen) {
                h += '<div class="qi-pop qi-pop--cols" role="group" aria-label="Elegir columnas"><span class="qi-cap qi-cap--full">COLUMNAS VISIBLES</span>';
                COLS.forEach(function (c) {
                    if (c.costs && !perms.costs) return;
                    var lock = LOCKED.indexOf(c.k) >= 0, on = st.hidden.indexOf(c.k) < 0;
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
            var input = o.area
                ? '<textarea class="qi-fld qi-fld--area" data-d="' + id + '" id="qi-d-' + rootId + '-' + id + '" rows="3" placeholder="' + esc(o.ph || '') + '"' + (ro ? ' readonly' : '') + '>' + esc(value) + '</textarea>'
                : '<input class="qi-fld' + (o.r ? ' qi-fld--r' : '') + '" data-d="' + id + '" id="qi-d-' + rootId + '-' + id + '" value="' + esc(value) + '" placeholder="' + esc(o.ph || '') + '"' + (o.mode ? ' inputmode="' + o.mode + '"' : '') + (o.list ? ' list="' + o.list + '"' : '') + (ro ? ' readonly' : '') + ' autocomplete="off">';
            return '<div class="qi-cf' + (o.cls ? ' ' + o.cls : '') + '"><label class="qi-lbl" for="qi-d-' + rootId + '-' + id + '">' + esc(label) + '</label>' + input + (o.after || '') + '</div>';
        }
        function kv(label, value, o) {
            o = o || {};
            return '<span class="qi-kv"><span class="qi-lbl">' + esc(label) + '</span><span class="qi-v' + (o.muted ? ' qi-v--muted' : '') + '" title="' + esc(value) + '">' + (o.html || esc(value)) + '</span></span>';
        }

        function availHtml(x) {
            var l = x.l;
            if (l.kind === 'servicio' || l.kind === 'cargo') return '<span class="qi-note">Los servicios no reservan inventario: generan servicio técnico.</span>';
            if (!l.product_id) return '<span class="qi-note">Línea libre: no está en el catálogo, no se revisa la existencia.</span>';
            var a = st.avail[l.product_id];
            if (!a || a === 'loading') { loadAvail([l.product_id]); return '<span class="qi-note">Consultando disponibilidad…</span>'; }
            if (a === 'error') return '<span class="qi-note qi-note--bad">No se pudo consultar la disponibilidad.</span>';
            var need = Number(l.qty) || 0, h = '';
            var whs = st.warehouses || [];
            h += '<div class="qi-avail"><div class="qi-avail__row qi-avail__row--head"><span>ALMACÉN</span><span>EXISTENCIA</span><span>FALTANTE</span></div>';
            if (whs.length) {
                whs.forEach(function (w) {
                    var q = Number((a.by_warehouse || {})[w.id] || 0);
                    var sh = Math.max(0, need - q);
                    h += '<div class="qi-avail__row"><span>' + esc(w.name) + '</span><span>' + FI.format(q) + '</span><b class="' + (sh ? 'qi-bad' : 'qi-good') + '">' + (sh ? FI.format(sh) : '—') + '</b></div>';
                });
            }
            var tot = Number(a.total) || 0, short = Math.max(0, need - tot);
            h += '<div class="qi-avail__row qi-avail__row--tot"><span>Total</span><span>' + FI.format(tot) + '</span><b class="' + (short ? 'qi-bad' : 'qi-good') + '">' + (short ? FI.format(short) : '—') + '</b></div></div>';
            var best = null;
            whs.forEach(function (w) { var q = Number((a.by_warehouse || {})[w.id] || 0); if (q >= need && !best) best = w; });
            var note = short
                ? ['bad', 'Faltan ' + FI.format(short) + ' ' + umOf(l.unit)[0] + ': MRP sugerirá orden de compra al aceptar']
                : (best ? ['good', 'Se surte completo de ' + best.name] : ['warn', whs.length ? 'Hay existencia total, pero repartida: traspaso entre almacenes' : 'Hay existencia suficiente']);
            return h + '<span class="qi-note qi-note--' + note[0] + '">' + esc(note[1]) + '</span>';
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
            h += '<select class="qi-fld qi-pos" id="qi-pos-' + rootId + '" data-qi-pos' + (n ? '' : ' disabled') + '>';
            if (!selX) h += '<option value="">' + (n ? 'Elegir…' : 'Sin posiciones') + '</option>';
            C.rows.forEach(function (x) { h += '<option value="' + x.l.uid + '"' + (selX && selX.l.uid === x.l.uid ? ' selected' : '') + '>' + x.pos + ' · ' + esc(x.l.sku || KIND_LBL[x.l.kind]) + ' · ' + esc(x.l.name || 'sin texto') + '</option>'; });
            h += '</select>';
            h += '<button type="button" class="qi-zt" data-qi-act="prev" aria-label="Posición anterior" title="Posición anterior (RePág)"' + (idx <= 0 ? ' disabled' : '') + '>' + svg(IC.up, 14, 2.4) + '</button>';
            h += '<button type="button" class="qi-zt" data-qi-act="next" aria-label="Posición siguiente" title="Posición siguiente (AvPág)"' + (idx < 0 || idx >= n - 1 ? ' disabled' : '') + '>' + svg(IC.down, 14, 2.4) + '</button>';
            h += '<span class="qi-zinfo">' + (selX ? (idx + 1) + ' de ' + n : (n ? n + (n === 1 ? ' posición' : ' posiciones') : '')) + '</span>';
            if (sem) h += '<span class="qi-semtxt" title="' + esc(sem[1]) + '"><span class="qi-sem qi-sem--' + sem[0] + '"></span>' + esc(sem[2]) + '</span>';
            h += '<span class="qi-zhelp">Detalle de posición · se alimenta de la fila seleccionada</span></div>';
            if (st.detOpen) {
                h += '<div class="qi-ptabs" role="tablist" aria-label="Pestañas de posición">';
                PTABS.forEach(function (t, i) {
                    h += '<button type="button" class="qi-ptab' + (i === st.pTab ? ' is-on' : '') + '" role="tab" aria-selected="' + (i === st.pTab ? 'true' : 'false') + '" data-qi-ptab="' + i + '">' + esc(t.n) + (t.soon ? '<span class="qi-badge">Próximamente</span>' : '') + '</button>';
                });
                h += '</div><div class="qi-dpanel" role="tabpanel">';
                h += selX ? detailPanel(selX, C) : '<div class="qi-dempty">Selecciona una posición en la rejilla (o escribe un material en una fila vacía) para ver su detalle.</div>';
                h += '</div>';
            }
            detEl.innerHTML = h;
            detEl.classList.toggle('is-closed', !st.detOpen);
            if (keepD) { var back = detEl.querySelector('[data-d="' + keepD + '"]'); if (back) back.focus(); }
        }

        function detailPanel(x, C) {
            var l = x.l, um = umOf(l.unit), cur = st.currency;
            var matHtml = l.sku
                ? (l.product_id && st.productUrl ? '<a class="qi-link" target="_blank" rel="noopener" href="' + esc(st.productUrl.replace('__ID__', l.product_id)) + '">' + esc(l.sku) + '</a>' : '<span class="qi-mono">' + esc(l.sku) + '</span>')
                : '<span class="qi-v--muted"><i>' + (l.kind === 'servicio' ? 'Servicio (página de servicio #' + esc(l.service_page_id) + ')' : 'Línea libre') + '</i></span>';
            switch (st.pTab) {
                case 0:
                    return '<div class="qi-dgrid qi-dgrid--mat">' +
                        fld('name', 'TEXTO BREVE', l.name, { cls: 'qi-cf--wide' }) +
                        kv('MATERIAL', '', { html: matHtml }) +
                        kv('TIPO DE POSICIÓN', KIND_LBL[l.kind] || '—') +
                        kv('GRUPO DE ARTÍCULOS', grpOf(l)) +
                        kv('EXISTENCIA TOTAL', l.kind === 'producto' && l.product_id && l.stock != null ? FI.format(l.stock) + ' ' + um[0] : 'No aplica (servicio o línea libre)', { muted: !(l.kind === 'producto' && l.product_id) }) +
                        kv('UNIDAD DE MEDIDA', um[0] + ' · ' + um[1]) +
                        '</div>';
                case 1:
                    return '<div class="qi-dgrid">' +
                        fld('qty', 'CANTIDAD', String(l.qty || ''), { r: true, mode: 'numeric' }) +
                        kv('UNIDAD DE MEDIDA', um[0] + ' · ' + um[1]) +
                        kv('ENTREGADO', 'Sin entregas (cotización)', { muted: true }) +
                        kv('PENDIENTE DE ENTREGAR', FI.format(l.qty || 0) + ' ' + um[0]) +
                        '</div>';
                case 2:
                    var eff = l.lead || (st.generalLead ? st.generalLead + ' (general)' : 'Sin tiempo de entrega');
                    var chips = st.editable ? '<span class="qi-chipsrow">' + LEAD_CHIPS.map(function (c) {
                        return '<button type="button" class="qi-lchip' + (l.lead === c ? ' is-on' : '') + '" data-qi-lead="' + esc(c) + '">' + esc(c) + '</button>';
                    }).join('') + '</span>' : '';
                    return '<div class="qi-dgrid qi-dgrid--2">' +
                        '<div class="qi-dcol">' + fld('lead', 'TIEMPO DE ENTREGA DE LA POSICIÓN', l.lead, { ph: st.generalLead ? 'General: ' + st.generalLead : 'Ej. Inmediato', list: 'qi-leads-' + rootId }) + chips +
                        '<span class="qi-eff">Efectivo: <b>' + esc(eff) + '</b></span>' +
                        '<datalist id="qi-leads-' + rootId + '">' + LEAD_CHIPS.map(function (c) { return '<option value="' + esc(c) + '"></option>'; }).join('') + '</datalist></div>' +
                        '<div class="qi-dcol"><span class="qi-cap">DISPONIBILIDAD</span>' + availHtml(x) + '</div></div>';
                case 3:
                    return '<div class="qi-soon">' + '<span class="qi-soon__ic">' + svg(IC.file, 16) + '</span><span><b>Factura <span class="qi-badge qi-badge--pill">Próximamente</span></b><br><span class="qi-v--muted">Próximamente podremos timbrar las facturas.</span></span></div>';
                case 4:
                    var rows = [];
                    if (l.listPrice != null) rows.push(['PR00', 'Precio de lista (catálogo)', money(l.listPrice, cur), 'por ' + um[0], money(l.listPrice * l.qty, cur)]);
                    rows.push(['ZPRN', 'Precio neto negociado', money(l.price, cur), 'por ' + um[0], money(x.g, cur)]);
                    if (l.disc) rows.push(['K007', 'Descuento de la partida', '-' + FP.format(l.disc) + ' %', 'sobre el precio neto', '-' + money(x.g - x.imp, cur)]);
                    if (C.dg > 0) rows.push(['RB00', 'Descuento global (prorrateado)', '-' + FP.format(C.dg) + ' %', 'de Condiciones comerciales', '-' + money(x.imp - x.net, cur)]);
                    rows.push(['NETW', 'Valor neto de la posición', '', '', money(x.net, cur), 'strong']);
                    rows.push(['MWST', 'IVA traslado', FP.format(C.rate) + ' %', 'objeto 02', money(x.iva, cur)]);
                    if (perms.costs && l.cost != null) rows.push(['VPRS', 'Costo estándar (Inventario)', money(l.cost, cur), 'por ' + um[0], money(l.cost * l.qty, cur), 'muted']);
                    var tbl = '<div class="qi-cond"><div class="qi-cond__row qi-cond__row--head"><span>CLASE</span><span>DENOMINACIÓN</span><span>IMPORTE</span><span>UNIDAD</span><span>VALOR</span></div>' +
                        rows.map(function (r) { return '<div class="qi-cond__row' + (r[5] ? ' qi-cond__row--' + r[5] : '') + '"><b class="qi-mono">' + r[0] + '</b><span>' + esc(r[1]) + '</span><span class="qi-num">' + esc(r[2]) + '</span><span class="qi-v--muted">' + esc(r[3]) + '</span><b class="qi-num">' + esc(r[4]) + '</b></div>'; }).join('') + '</div>';
                    var diff = l.listPrice != null ? (Math.abs(l.price - l.listPrice) < 0.005 ? 'Igual al precio de lista' : 'Ajuste manual: ' + (l.price > l.listPrice ? '+' : '') + money(l.price - l.listPrice, cur) + ' vs. lista') : 'Sin precio de lista (se capturó a mano o se cargó de la cotización)';
                    var right = '<div class="qi-dcol"><div class="qi-dgrid qi-dgrid--pair">' + fld('price', 'PRECIO NETO', l.price ? String(l.price) : '', { r: true, mode: 'decimal', ph: '0.00' }) + fld('disc', 'DESC. %', l.disc ? String(l.disc) : '', { r: true, mode: 'decimal' }) + '</div>' +
                        '<span class="qi-v--muted">' + esc(diff) + '</span>';
                    if (perms.costs) {
                        var m = C.by[l.uid].margin;
                        var mt = m == null ? '—' : FP.format(Math.round(m * 1000) / 10) + ' %';
                        var mc = m == null ? '' : (m < 0.15 ? 'qi-bad' : (m < 0.25 ? 'qi-warn' : 'qi-good'));
                        var mn = m == null ? 'Sin costo estándar en Inventario.' : (m < 0.15 ? 'Debajo del 15 % mínimo: pedirá liberación de Dirección (propuesta)' : (m < 0.25 ? 'Margen bajo (menos de 25 %).' : 'Margen sano.'));
                        right += '<span class="qi-margin"><span class="qi-cap">MARGEN</span><b class="' + mc + '">' + mt + '</b></span><span class="qi-v--muted">' + esc(mn) + '</span>';
                    }
                    return '<div class="qi-dgrid qi-dgrid--cond">' + tbl + right + '</div></div>';
                case 5:
                    var hist = l.hist.length ? l.hist.map(function (e) {
                        return '<li><span class="qi-dot"></span><span class="qi-when">Sin guardar</span><span>' + esc(e.f) + ': «' + esc(e.a) + '» → «' + esc(e.b) + '»</span></li>';
                    }).join('') : '<li class="qi-v--muted">Sin cambios en esta sesión.</li>';
                    return '<ol class="qi-hist">' + hist + '<li class="qi-v--muted qi-hist__foot">Los cambios «Sin guardar» se registran al guardar la versión.</li></ol>';
                case 6:
                    return '<div class="qi-dgrid qi-dgrid--text">' +
                        fld('notes', 'TEXTO DE POSICIÓN · SE IMPRIME EN EL PDF', l.notes, { area: true, ph: 'Especificación, alcance o aclaración para el cliente', after: '<span class="qi-v--muted" data-qi-count>' + FI.format(l.notes.length) + ' caracteres</span>' }) +
                        '<div class="qi-pdf"><span class="qi-cap">ASÍ SALE EN EL PDF</span><b>' + x.pos + ' · ' + esc(l.name || 'sin texto') + '</b><span class="qi-pdf__txt" data-qi-pdftxt>' + esc(l.notes) + '</span></div></div>';
            }
            return '';
        }

        function render() {
            var C = calc(), E = errorsNow();
            var keys = rowKeys(C);
            if (st.selRow && keys.indexOf(st.selRow) < 0) st.selRow = keys[0] || null;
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
        }
        function scrollSel() {
            var c = document.getElementById(cellId(st.selRow, st.selCol));
            if (c && c.scrollIntoView) {
                // Evita que la fila fija de encabezado tape la celda.
                var g = gridEl.getBoundingClientRect(), r = c.getBoundingClientRect();
                if (r.top < g.top + 24) gridEl.scrollTop -= (g.top + 24 - r.top);
                else if (r.bottom > g.bottom - (st.showTotals ? 22 : 0)) gridEl.scrollTop += r.bottom - g.bottom + (st.showTotals ? 22 : 0);
                if (r.left < g.left + 48) gridEl.scrollLeft -= (g.left + 48 - r.left);
                else if (r.right > g.right) gridEl.scrollLeft += r.right - g.right;
            }
        }

        // ---------- selección y edición ----------
        function selectCell(rk, ck) {
            if (st.editing) commitEdit(0, 0);
            st.selRow = rk; st.selCol = ck; st.editing = null; focusAfter = true;
            render();
            maybeLoadAvail();
        }
        function moveFrom(rk, ck, dr, dc, keys) {
            var C = calc(); keys = keys || rowKeys(C);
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
            if (!ce[0]) { st.selRow = rk; st.selCol = ck; focusAfter = true; render(); say('info', ce[1]); return; }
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
            maybeLoadAvail();
        }
        function commitEdit(dr, dc) {
            var ed = st.editing;
            if (!ed) return;
            var inp = gridEl.querySelector('[data-qi-ed]');
            if (inp) st.draft = inp.value;
            var val = String(st.draft), v = val.trim(), rk = ed.row, ck = ed.col;
            st.editing = null;
            var l = lineByUid(rk);
            if (!l) {
                if (!v) { finishMove(rk, ck, dr, dc); return; }
                if (ck === 'sku') { st.draft = ''; focusAfter = true; render(); resolveMaterial(v, rk); return; }
                var nl = lineFrom({ name: v, kind: 'libre', qty: 1, price: 0 });
                st.lines.push(nl);
                say('info', 'Pos. ' + posOf(nl.uid) + ' · línea libre «' + v + '»: falta el precio neto');
                changed('add');
                var keys = rowKeys(calc());
                finishMove(nl.uid, ck, dr, dc, keys);
                return;
            }
            var pos = posOf(rk), ok = true, did = false;
            if (ck === 'sku') {
                if (v.toUpperCase() !== String(l.sku).toUpperCase() && v) { st.draft = ''; focusAfter = true; render(); resolveMaterial(v, rk); return; }
            } else if (ck === 'qty') {
                var q = num(v);
                if (v === '') q = 0;
                if (q == null || q < 0 || Math.round(q) !== q) { ok = false; say('bad', 'Pos. ' + pos + ': la cantidad es un número entero mayor a 0 («' + v + '» no es válido)'); }
                else did = setField(l, 'qty', q);
            } else if (ck === 'price') {
                var p = v === '' ? 0 : num(v);
                if (p == null || p < 0) { ok = false; say('bad', 'Pos. ' + pos + ': el precio neto «' + v + '» no es un importe válido'); }
                else did = setField(l, 'price', r2(p) === p ? p : Math.round(p * 10000) / 10000);
            } else if (ck === 'disc') {
                var d = v === '' ? 0 : num(v);
                if (d == null) { ok = false; say('bad', 'Pos. ' + pos + ': el descuento «' + v + '» no es un número'); }
                else { did = setField(l, 'disc', d); if (d < 0 || d > 100) say('bad', 'Pos. ' + pos + ': el descuento va de 0 a 100 %'); }
            } else if (ck === 'name') {
                did = setField(l, 'name', v);
            } else if (ck === 'lead') {
                did = setField(l, 'lead', v);
            }
            if (did) {
                if (ck !== 'disc' || (l.disc >= 0 && l.disc <= 100)) say('info', 'Pos. ' + pos + ' · ' + colLbl(ck) + ': ' + (v || 'vacío'));
                changed('edit');
            }
            if (!ok) { finishMove(rk, ck, 0, 0); return; }
            finishMove(rk, ck, dr, dc);
        }
        function cancelEdit() {
            if (!st.editing) return;
            var ed = st.editing;
            st.editing = null; st.draft = '';
            st.selRow = ed.row; st.selCol = ed.col; focusAfter = true;
            render();
            say('info', 'Edición cancelada');
        }

        // ---------- materiales (F4 y búsqueda escrita) ----------
        function f4url(entity) { return st.f4Url ? st.f4Url.replace('__ENTITY__', entity) : ''; }
        function matParams(q) {
            var p = { currency: st.currency };
            if (st.fx > 0) p.exchange_rate = st.fx;
            if (q) p.q = q;
            return p;
        }
        function patchFromRow(r) {
            return {
                product_id: r.product_id || null, service_page_id: r.service_page_id || null,
                sku: r.sku && r.sku !== '—' ? r.sku : '', name: r.name || r.label || '', kind: r.kind || (r.service_page_id ? 'servicio' : 'producto'),
                unit: r.unit || (r.service_page_id ? 'servicio' : 'pieza'), price: Number(r.price) || 0, listPrice: Number(r.price) || 0,
                lead: r.lead_time || '', category: r.category || '', stock: r.stock != null ? Number(r.stock) : null, cost: r.cost != null ? Number(r.cost) : null
            };
        }
        function applyRows(rk, rows) {
            rows = (rows || []).filter(function (r) { return r && (r.product_id || r.service_page_id); });
            if (!rows.length) return;
            var l = lineByUid(rk);
            if (l) {
                var p = patchFromRow(rows[0]);
                var pos = posOf(l.uid);
                if (l.sku !== p.sku || l.product_id !== p.product_id || l.service_page_id !== p.service_page_id) {
                    l.hist.push({ f: 'Material', a: l.sku || l.name || 'libre', b: p.sku || p.name });
                    // Cambio de material: conserva cantidad, desc. y texto; toma precio, nombre, tipo, unidad y entrega del catálogo.
                    ['product_id', 'service_page_id', 'sku', 'name', 'kind', 'unit', 'price', 'listPrice', 'lead', 'category', 'stock', 'cost'].forEach(function (k) { l[k] = p[k]; });
                    say('ok', 'Pos. ' + pos + ' · material cambiado a ' + (p.sku || p.name) + ' «' + p.name + '» · precio y entrega del catálogo');
                    changed('material');
                }
                st.selRow = l.uid; st.selCol = 'qty';
            } else {
                var added = rows.map(function (r) { var nl = lineFrom(patchFromRow(r)); nl.qty = 1; st.lines.push(nl); return nl; });
                var a = added[0];
                if (added.length === 1) say('ok', 'Pos. ' + posOf(a.uid) + ' · ' + (a.sku ? a.sku + ' ' : '') + '«' + a.name + '» · ' + money(a.price, st.currency) + (a.lead ? ' · entrega ' + a.lead : ''));
                else say('ok', 'Se agregaron ' + added.length + ' partidas: pos. ' + added.map(function (n) { return posOf(n.uid); }).join(', '));
                st.selRow = a.uid; st.selCol = 'qty';
                changed('add');
            }
            st.editing = null; focusAfter = true;
            render();
            maybeLoadAvail();
        }
        function openF4(rk, q) {
            if (!st.editable) return;
            var l = lineByUid(rk);
            if (l && l.kind === 'cargo') { say('info', 'El flete se controla desde Envío / Dirección'); return; }
            if (!SAP.f4 || !st.f4Url) { say('bad', 'La ayuda de búsqueda (F4) no está disponible'); return; }
            var multi = !l;
            SAP.f4.open({
                title: 'Seleccionar material',
                url: f4url('materials'),
                multi: multi,
                selected: l ? (l.product_id ? ['p' + l.product_id] : (l.service_page_id ? ['s' + l.service_page_id] : [])) : [],
                params: matParams(q),
                clearLabel: 'Limpiar',
                onSelect: function (rows) { applyRows(rk, rows); },
                onClear: function () {},
                onClose: function () { setTimeout(function () { if (!st.editing) { try { gridEl.focus({ preventScroll: true }); } catch (e) { gridEl.focus(); } } }, 30); }
            });
        }
        function resolveMaterial(text, rk) {
            var url = f4url('materials');
            if (!url) { say('bad', 'La búsqueda de materiales no está disponible'); return; }
            say('info', 'Buscando «' + text + '» en el catálogo…');
            st.pending += 1;
            getJson(url + qs(matParams(text))).then(function (r) {
                st.pending -= 1;
                var rows = (r && r.ok && r.data && r.data.rows) || [];
                var T = String(text).trim().toUpperCase();
                var exact = rows.filter(function (x) { return String(x.sku || '').toUpperCase() === T; });
                if (exact.length === 1) { applyRows(rk, exact); return; }
                if (rows.length === 1) { applyRows(rk, rows); return; }
                if (rows.length > 1) { say('info', rows.length + ' materiales coinciden con «' + text + '» · elige en la lista'); openF4(rk, text); return; }
                var l = lineByUid(rk);
                say('bad', l ? 'Pos. ' + posOf(rk) + ': el material «' + text + '» no existe en el catálogo' : 'El material «' + text + '» no existe en el catálogo · escribe un SKU o parte del nombre');
                st.selRow = rk; st.selCol = 'sku'; focusAfter = true; render();
            }, function () {
                st.pending -= 1;
                say('bad', 'No se pudo consultar el catálogo de materiales');
            });
        }

        // ---------- disponibilidad (solo lectura) ----------
        var availTimer = null;
        function loadAvail(ids) {
            ids = (ids || []).filter(function (id) { return id && !st.avail[id]; });
            if (!ids.length || !st.availabilityUrl) return;
            ids.forEach(function (id) { st.avail[id] = 'loading'; });
            getJson(st.availabilityUrl + qs({ product_ids: ids })).then(function (r) {
                if (!r || !r.ok || !r.data) { ids.forEach(function (id) { st.avail[id] = 'error'; }); }
                else {
                    st.warehouses = r.data.warehouses || [];
                    ids.forEach(function (id) {
                        var s = (r.data.stock || {})[id];
                        st.avail[id] = s || { total: 0, by_warehouse: {} };
                        if (s) st.lines.forEach(function (l) { if (l.product_id === id) l.stock = Number(s.total) || 0; });
                    });
                }
                if (!st.editing) { var C = calc(), E = errorsNow(); renderDetail(C, E); if (!gridEl.contains(document.activeElement) || document.activeElement === gridEl) renderGrid(C, E); }
            }, function () { ids.forEach(function (id) { st.avail[id] = 'error'; }); });
        }
        function maybeLoadAvail() {
            if (!st.detOpen || st.pTab !== 2) return;
            var l = lineByUid(st.selRow);
            if (!l || !l.product_id || st.avail[l.product_id]) return;
            clearTimeout(availTimer);
            availTimer = setTimeout(function () { loadAvail([l.product_id]); }, 120);
        }

        // ---------- acciones de rejilla ----------
        function markedUids() { return st.lines.filter(function (l) { return st.marks[l.uid]; }).map(function (l) { return l.uid; }); }
        function targets() { var m = markedUids(); return m.length ? m : (isItem(st.selRow) ? [st.selRow] : []); }
        function posList(ids) { return ids.map(posOf).join(', '); }
        function act(a) {
            var ids;
            switch (a) {
                case 'detail':
                    if (!isItem(st.selRow)) { say('warn', 'Detalle: selecciona una posición con material'); return; }
                    st.detOpen = true; render();
                    say('info', 'Detalle de la posición ' + posOf(st.selRow));
                    if (detEl && detEl.scrollIntoView) detEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                    return;
                case 'add': openF4('new-0'); return;
                case 'copy':
                    if (!st.editable) return;
                    ids = targets();
                    if (!ids.length) { say('warn', 'Copiar: selecciona una fila o marca posiciones'); return; }
                    var copies = ids.map(function (id) {
                        var src = lineByUid(id), c = JSON.parse(JSON.stringify(src));
                        c.uid = newUid(); c.hist = [];
                        st.lines.push(c);
                        return c;
                    });
                    say('ok', 'Copiar: pos. ' + posList(ids) + ' → pos. ' + copies.map(function (c) { return posOf(c.uid); }).join(', '));
                    st.marks = {}; st.selRow = copies[0].uid; focusAfter = true;
                    render(); changed('copy');
                    return;
                case 'delete':
                    if (!st.editable) return;
                    ids = targets();
                    if (!ids.length) { say('warn', 'Borrar: selecciona una fila o marca posiciones'); return; }
                    var before = st.lines.slice(), label = posList(ids);
                    st.lines = st.lines.filter(function (l) { return ids.indexOf(l.uid) < 0; });
                    st.marks = {};
                    st.selRow = st.lines[0] ? st.lines[0].uid : 'new-0';
                    focusAfter = true; render(); changed('delete');
                    say('warn', 'Borradas pos. ' + label + ' · las demás se renumeran · Deshacer las recupera', {
                        actions: [{ label: 'Deshacer', onClick: function () { st.lines = before; st.selRow = ids[0]; focusAfter = true; render(); changed('undo'); say('ok', 'Se recuperaron las pos. ' + label); } }]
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
                case 'toggleDet': st.detOpen = !st.detOpen; render(); maybeLoadAvail(); return;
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
            st.selRow = l.uid; st.editing = null; render(); maybeLoadAvail();
            say('info', 'Posición ' + ((n + 1) * 10) + ' · ' + (l.sku || KIND_LBL[l.kind]) + ' · ' + (l.name || 'sin texto'));
        }

        // ---------- eventos: rejilla ----------
        gridEl.addEventListener('click', function (e) {
            var t = e.target;
            if (t.closest('[data-qi-ed]')) return;
            var mk = t.closest('[data-qi-mark]');
            if (mk) { var id = mk.getAttribute('data-qi-mark'); if (mk.checked) st.marks[id] = true; else delete st.marks[id]; render(); return; }
            var ma = t.closest('[data-qi-markall]');
            if (ma) {
                var disp = dispRows(calc());
                var on = ma.checked;
                st.marks = {};
                if (on) disp.forEach(function (x) { st.marks[x.l.uid] = true; });
                render(); say('info', on ? disp.length + ' posiciones marcadas' : 'Ninguna posición marcada');
                return;
            }
            var sb = t.closest('[data-qi-sort]');
            if (sb) { sortBy(sb.getAttribute('data-qi-sort')); return; }
            var lp = t.closest('[data-qi-lupa]');
            if (lp) { e.preventDefault(); var rk = lp.getAttribute('data-qi-lupa'); st.selRow = rk; st.selCol = 'sku'; render(); openF4(rk); return; }
            if (t.closest('.qi-link')) { e.stopPropagation(); return; }
            var cell = t.closest('[data-k]');
            if (!cell) return;
            var r = cell.getAttribute('data-r'), k = cell.getAttribute('data-k');
            if (k === 'name' && isItem(r) && st.editable) { startEdit(r, k, null); return; }
            selectCell(r, k);
        });
        gridEl.addEventListener('dblclick', function (e) {
            var cell = e.target.closest('[data-k]');
            if (!cell || e.target.closest('[data-qi-ed]')) return;
            var r = cell.getAttribute('data-r'), k = cell.getAttribute('data-k');
            if (k === 'sku') { var l = lineByUid(r); if (!(l && l.kind === 'cargo')) { st.selRow = r; st.selCol = k; render(); openF4(r); return; } }
            startEdit(r, k, null);
        });
        gridEl.addEventListener('focusout', function (e) {
            if (!e.target.hasAttribute || !e.target.hasAttribute('data-qi-ed')) return;
            // Blur confirma la edición (si no la cerró ya Enter/Tab/Esc).
            setTimeout(function () { if (st.editing && !gridEl.querySelector('[data-qi-ed]:focus')) commitEdit(0, 0); }, 0);
        });
        gridEl.addEventListener('input', function (e) { if (e.target.hasAttribute('data-qi-ed')) st.draft = e.target.value; });
        gridEl.addEventListener('keydown', function (e) {
            var k = e.key;
            if (e.target.hasAttribute && e.target.hasAttribute('data-qi-ed')) {
                if (k === 'Enter') { e.preventDefault(); e.stopPropagation(); commitEdit(e.shiftKey ? -1 : 1, 0); }
                else if (k === 'Tab') { e.preventDefault(); e.stopPropagation(); commitEdit(0, e.shiftKey ? -1 : 1); }
                else if (k === 'Escape') { e.preventDefault(); e.stopPropagation(); cancelEdit(); }
                else if ((k === 'F4' || (e.altKey && k === 'ArrowDown')) && st.editing && st.editing.col === 'sku') {
                    e.preventDefault(); e.stopPropagation();
                    var q = e.target.value.trim(), rk0 = st.editing.row;
                    st.editing = null; st.draft = ''; render(); openF4(rk0, q);
                } else if (!(k === 'F3' || k === 'F12' || ((e.ctrlKey || e.metaKey) && /^[pfgsPFGS]$/.test(k)))) e.stopPropagation();
                return;
            }
            if (e.target !== gridEl) return;
            if (st.editing) return;
            var C = calc(), keys = rowKeys(C), cols = colKeys();
            var mv = function (dr, dc) { e.preventDefault(); var nx = moveFrom(st.selRow, st.selCol, dr, dc, keys); selectCell(nx[0], nx[1]); };
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && (k === 'ArrowUp' || k === 'ArrowDown')) { e.preventDefault(); moveLine(k === 'ArrowUp' ? -1 : 1); return; }
            if (k === 'ArrowDown' && e.altKey) { if (st.selCol === 'sku') { e.preventDefault(); openF4(st.selRow); } return; }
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
            else if (k === 'F4') { e.preventDefault(); if (st.selCol === 'sku') openF4(st.selRow); else say('info', 'F4 busca en «Material»'); }
            else if (k === 'Home') { e.preventDefault(); selectCell(st.selRow, cols[0]); }
            else if (k === 'End') { e.preventDefault(); selectCell(st.selRow, cols[cols.length - 1]); }
            else if (k === 'PageUp' || k === 'PageDown') { e.preventDefault(); if (e.ctrlKey || e.metaKey) goPos(0, k === 'PageUp' ? 0 : st.lines.length - 1); else goPos(k === 'PageUp' ? -1 : 1); focusAfter = true; render(); }
            else if (k === 'Escape') { if (st.filterOpen || st.colsOpen) { st.filterOpen = st.colsOpen = false; render(); } }
            else if (k === ' ' && isItem(st.selRow) && st.editable) { e.preventDefault(); if (st.marks[st.selRow]) delete st.marks[st.selRow]; else st.marks[st.selRow] = true; focusAfter = true; render(); }
            else if (k.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
                if (canEdit(st.selRow, st.selCol)[0]) { e.preventDefault(); startEdit(st.selRow, st.selCol, k); }
                else if (st.editable) say('info', canEdit(st.selRow, st.selCol)[1]);
            }
        });

        // ---------- eventos: barra ----------
        barEl.addEventListener('click', function (e) {
            var b = e.target.closest('[data-qi-act]');
            if (b) { act(b.getAttribute('data-qi-act')); return; }
        });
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
            if ((st.filterOpen || st.colsOpen) && !barEl.contains(e.target)) { st.filterOpen = st.colsOpen = false; render(); }
        });

        // ---------- eventos: detalle ----------
        if (detEl) {
            detEl.addEventListener('click', function (e) {
                var b = e.target.closest('[data-qi-act]');
                if (b) { act(b.getAttribute('data-qi-act')); return; }
                var pt = e.target.closest('[data-qi-ptab]');
                if (pt) { st.pTab = +pt.getAttribute('data-qi-ptab'); render(); maybeLoadAvail(); return; }
                var lc = e.target.closest('[data-qi-lead]');
                if (lc && st.editable) {
                    var l = lineByUid(st.selRow);
                    if (l && setField(l, 'lead', lc.getAttribute('data-qi-lead'))) { render(); changed('edit'); say('info', 'Pos. ' + posOf(l.uid) + ' · entrega: ' + l.lead); }
                }
            });
            detEl.addEventListener('change', function (e) {
                var t = e.target;
                if (t.hasAttribute('data-qi-pos')) { if (t.value) { st.selRow = t.value; render(); maybeLoadAvail(); } return; }
                var k = t.getAttribute('data-d');
                var l = lineByUid(st.selRow);
                if (!k || !l || !st.editable) return;
                var v = t.value, pos = posOf(l.uid), did = false;
                if (k === 'qty') {
                    var q = v.trim() === '' ? 0 : num(v);
                    if (q == null || q < 0 || Math.round(q) !== q) { say('bad', 'Pos. ' + pos + ': la cantidad es un número entero mayor a 0'); t.value = String(l.qty); return; }
                    did = setField(l, 'qty', q);
                } else if (k === 'price') {
                    var p = v.trim() === '' ? 0 : num(v);
                    if (p == null || p < 0) { say('bad', 'Pos. ' + pos + ': el precio neto no es un importe válido'); t.value = l.price ? String(l.price) : ''; return; }
                    did = setField(l, 'price', p);
                } else if (k === 'disc') {
                    var d = v.trim() === '' ? 0 : num(v);
                    if (d == null) { say('bad', 'Pos. ' + pos + ': el descuento no es un número'); t.value = l.disc ? String(l.disc) : ''; return; }
                    did = setField(l, 'disc', d);
                    if (d < 0 || d > 100) say('bad', 'Pos. ' + pos + ': el descuento va de 0 a 100 %');
                } else if (k === 'name' || k === 'lead') {
                    did = setField(l, k, v.trim());
                } else if (k === 'notes') {
                    did = setField(l, 'notes', v);
                }
                if (did) {
                    changed('edit');
                    // Se repinta después de que el foco se movió (Tab) para no perderlo.
                    setTimeout(render, 0);
                }
            });
            detEl.addEventListener('input', function (e) {
                var t = e.target;
                if (t.getAttribute('data-d') !== 'notes') return;
                var c = detEl.querySelector('[data-qi-count]'), p = detEl.querySelector('[data-qi-pdftxt]');
                if (c) c.textContent = FI.format(t.value.length) + ' caracteres';
                if (p) p.textContent = t.value;
            });
            detEl.addEventListener('keydown', function (e) {
                var t = e.target;
                if (t.tagName === 'INPUT' && t.hasAttribute('data-d') && e.key === 'Enter') { e.preventDefault(); t.blur(); t.focus(); }
                if ((e.key === 'PageUp' || e.key === 'PageDown') && t.tagName !== 'TEXTAREA') { e.preventDefault(); if (e.ctrlKey || e.metaKey) goPos(0, e.key === 'PageUp' ? 0 : st.lines.length - 1); else goPos(e.key === 'PageUp' ? -1 : 1); }
            });
        }

        // ---------- API ----------
        var api = {
            getItems: function () {
                var C = calc(), rate = Number(st.taxRate) || 0;
                return C.rows.map(function (x) {
                    var l = x.l;
                    return {
                        product_id: l.product_id || null,
                        service_page_id: l.service_page_id || null,
                        product_name: l.name.trim(),
                        product_sku: l.sku ? l.sku : null,
                        quantity: Math.round(Number(l.qty) || 0),
                        unit_price: Number(l.price) || 0,
                        discount_percent: Number(l.disc) || 0,
                        tax_percent: rate,
                        line_total: x.imp,
                        notes: l.notes.trim() ? l.notes : null,
                        delivery_time: l.lead.trim() ? l.lead.trim() : null
                    };
                });
            },
            getTotals: function () {
                var C = calc();
                return {
                    subtotal: C.subtotal,
                    // = QuoteService::calculateTotals: discount_total es el descuento GLOBAL (el de partida ya va en line_total).
                    discount_total: C.dgAmt,
                    discount_percent: C.dg,
                    line_discount_total: C.lineDisc,
                    all_discounts_total: r2(C.lineDisc + C.dgAmt),
                    gross: C.gross,
                    taxable: C.taxable,
                    tax_total: C.tax,
                    isr_retention_total: C.isr,
                    total: C.total,
                    total_mxn: C.totalMxn,
                    exchange_rate: C.fx,
                    currency: st.currency,
                    count: st.lines.length
                };
            },
            setHeader: function (h) {
                h = h || {};
                if (h.currency) st.currency = h.currency === 'USD' ? 'USD' : 'MXN';
                if (h.exchangeRate !== undefined) st.fx = num(h.exchangeRate) || 0;
                if (h.taxRate !== undefined) st.taxRate = num(h.taxRate) != null ? num(h.taxRate) : 0;
                if (h.isrRate !== undefined) st.isrRate = num(h.isrRate) || 0;
                if (h.discountPercent !== undefined) st.dg = num(h.discountPercent) || 0;
                if (h.generalLead !== undefined) st.generalLead = h.generalLead || '';
                if (!st.editing) render();
            },
            addLine: function (p) {
                var l = lineFrom(p || {});
                st.lines.push(l);
                if (!st.editing) render();
                changed('add');
                return l.uid;
            },
            updateLine: function (uid, p) {
                var l = lineByUid(uid);
                if (!l) return false;
                var n = lineFrom(p || {});
                var map = { product_name: 'name', name: 'name', unit_price: 'price', price: 'price', quantity: 'qty', qty: 'qty', discount_percent: 'disc', disc: 'disc', delivery_time: 'lead', lead: 'lead', notes: 'notes', product_sku: 'sku', sku: 'sku', unit: 'unit', category: 'category', kind: 'kind' };
                Object.keys(p || {}).forEach(function (k) { var f = map[k]; if (f) l[f] = n[f]; });
                if (!st.editing) render();
                changed('update');
                return true;
            },
            removeLine: function (uid) {
                var i = idxOf(uid);
                if (i < 0) return false;
                st.lines.splice(i, 1);
                delete st.marks[uid];
                if (!st.editing) render();
                changed('delete');
                return true;
            },
            findLine: function (fn) {
                var ls = api.getLines();
                for (var i = 0; i < ls.length; i++) if (fn(ls[i])) return ls[i].uid;
                return null;
            },
            getLines: function () {
                var C = calc();
                return C.rows.map(function (x) {
                    var l = x.l;
                    return {
                        uid: l.uid, pos: x.pos, product_id: l.product_id, service_page_id: l.service_page_id, sku: l.sku, name: l.name,
                        qty: l.qty, price: l.price, disc: l.disc, lead: l.lead, notes: l.notes, unit: l.unit, um: umOf(l.unit)[0],
                        category: l.category, kind: l.kind, stock: l.stock, line_total: x.imp, net: r2(x.net), tax: r2(x.iva)
                    };
                });
            },
            validate: function () {
                st.validated = true;
                var E = computeErrors();
                if (!st.editing) render();
                return E.map(function (e) { return e.msg; });
            },
            clearErrors: function () { st.validated = false; if (!st.editing) render(); },
            onChange: function (fn) { if (typeof fn === 'function') st.listeners.push(fn); return api; },
            productIds: function () {
                var seen = {}, out = [];
                st.lines.forEach(function (l) { if (l.product_id && !seen[l.product_id]) { seen[l.product_id] = 1; out.push(l.product_id); } });
                return out;
            },
            hasServiceLines: function () { return st.lines.some(function (l) { return !!l.service_page_id; }); },
            count: function () { return st.lines.length; },
            focus: function () {
                var E = computeErrors();
                var first = st.validated && E.length ? E[0] : null;
                if (first) { st.selRow = first.uid; st.selCol = first.col; }
                else if (!st.selRow) st.selRow = st.lines.length ? st.lines[0].uid : (st.editable ? 'new-0' : null);
                focusAfter = true; render();
                if (root.scrollIntoView) root.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                if (first) say('bad', first.msg);
            },
            setEditable: function (on) {
                st.editable = !!on;
                st.editing = null;
                root.setAttribute('data-editable', st.editable ? '1' : '0');
                if (!st.editable && !isItem(st.selRow)) st.selRow = st.lines.length ? st.lines[0].uid : null;
                render();
            },
            isEditable: function () { return st.editable; },
            render: function () { render(); },
            el: root
        };
        root.__qiApi = api;
        render();
        return api;
    }

    window.QuotesItems = { mount: mount, version: '2026-12-13' };
})();
