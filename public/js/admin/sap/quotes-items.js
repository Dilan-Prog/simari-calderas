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
 * api.setHeader({currency, exchangeRate, taxRate, isrRate, discountPercent, generalLead, warehouse_id, warehouse_code})
 *   (también window.QuoteItems = última rejilla montada)
 * Fecha de entrega por posición: items[].delivery_date ('Y-m-d' o ''); delivery_time queda como texto del catálogo (tooltip).
 * Descripción: no se edita en líneas de catálogo (product_id). Disponibilidad: by_warehouse acepta número u objeto
 * {free, reserved, quality, blocked}; la situación usa el almacén de la línea (warehouse_id || cabecera || primero).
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
        file: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M9 15l2 2 4-4',
        cal: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z'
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

    // ---------- fechas de entrega por posición: se guardan ISO aaaa-mm-dd, se muestran y se copian dd/mm/aaaa ----------
    var MES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    var DATE_FMTS = 'usa dd/mm/aaaa, d/m/aa, aaaa-mm-dd, dd-mm-aaaa o «13 dic 2026»';
    function isIso(x) { return /^\d{4}-\d{2}-\d{2}$/.test(String(x || '')); }
    function dTxt(iso) { return dSlash(iso); }
    function dSlash(iso) { if (!isIso(iso)) return ''; if (window.SAP && SAP.date && SAP.date.format) return SAP.date.format(iso); var p = iso.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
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
    // Acepta dd/mm/aaaa, d/m/aa, aaaa-mm-dd, dd-mm-aaaa, dd.mm.aaaa y «13 dic 2026» (o «13 de diciembre de 2026»). Vacío → ''. Inválida → null.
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
    // Tiempo de entrega del catálogo → fecha: «3 a 4 semanas» = hoy + 4 semanas (el número mayor); «Inmediato» = hoy;
    // «5 días hábiles» = 5 días de lunes a viernes; «N días» = N días naturales; «N meses» = N × 30 días; sin número → ''.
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
    function leadMsg(txt) {
        var d = leadIso(txt);
        if (d) return 'fecha de entrega ' + dTxt(d) + ' (catálogo: ' + txt + ')';
        return txt ? 'entrega «' + txt + '» sin fecha: toma el general' : 'sin tiempo de entrega en el catálogo: toma el general';
    }
    // Existencia de un almacén: número (formato anterior) u objeto {free, reserved, quality, blocked}.
    function stockOf(v) {
        if (v == null || v === '') return { free: 0, reserved: 0, quality: 0, blocked: 0 };
        if (typeof v !== 'object') return { free: Number(v) || 0, reserved: 0, quality: 0, blocked: 0 };
        return { free: Number(v.free) || 0, reserved: Number(v.reserved) || 0, quality: Number(v.quality) || 0, blocked: Number(v.blocked) || 0 };
    }
    function whCode(w) {
        if (!w) return '';
        if (w.code) return String(w.code);
        return norm(w.name || '').replace(/[^a-z]/g, '').slice(0, 3).toUpperCase();
    }

    // Columnas (CQ_COLS del diseño sin «Por» ni «Almacén»; IVA y Margen agregados).
    var COLS = [
        { k: 'pos', l: 'Pos', tip: 'Número de posición; avanza de 10 en 10, como en SAP.', w: 44, a: 'right' },
        { k: 'sku', l: 'SKU', tip: 'SKU del producto o servicio del catálogo; F4 o doble clic lo busca.', w: 112, ed: true },
        { k: 'name', l: 'Descripción', tip: 'Descripción que sale en el PDF. Con SKU del catálogo viene del catálogo y no se modifica; en líneas libres se escribe.', w: 0, ed: true },
        { k: 'qty', l: 'Cantidad', tip: 'Cantidad cotizada (número entero), en la unidad de medida de la posición.', w: 66, a: 'right', ed: true },
        { k: 'unit', l: 'UM', tip: 'Unidad de medida de venta: la unidad del producto (pieza, servicio, kg…).', w: 44, nosort: true },
        { k: 'lead', l: 'Fecha de entrega', tip: 'Fecha de entrega de la posición. Calendario: icono, F4 o Alt+↓; también se escribe (dd/mm/aaaa) o se pega de Excel. Vacía: toma el tiempo de entrega general.', w: 118, ed: true },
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
    var FIELD_LBL = { sku: 'SKU', name: 'Descripción', qty: 'Cantidad', price: 'Precio neto', disc: 'Desc. %', date: 'Fecha de entrega', notes: 'Texto de posición' };
    var HELP_EDIT = 'SKU: lupa, F4 o doble clic busca el producto · Fecha: F4 calendario, Ctrl+V pega de Excel · F2 edita · Esc cancela';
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
            productCreateUrl: opts.productCreateUrl || '',
            serviceNewMode: !!opts.serviceNewMode,
            selRow: null, selCol: 'sku', editing: null, draft: '',
            marks: {}, sortKey: '', sortDir: 1, filterQ: '', filterOpen: false, colsOpen: false,
            hidden: hidden, showTotals: true, detOpen: true, pTab: 0,
            validated: false, avail: {}, warehouses: null, listeners: [], pending: 0,
            // Almacén de la cabecera (lo manda quotes-doc.js con setHeader({warehouse_id, warehouse_code})).
            whId: headWh(opts), whCode: opts.warehouseCode || opts.warehouse_code || '',
            // Popover «Fechas de entrega…»: modo all|grp, incluir servicios, textos escritos por clave y claves con error.
            blkOpen: false, blkMode: 'all', blkSvc: false, blkD: {}, blkErr: []
        };
        function headWh(o) {
            var v = o.warehouseId != null ? o.warehouseId : o.warehouse_id;
            if (v == null) { var D = window.QV2_DOC; v = D && D.quote ? D.quote.warehouse_id : null; }
            return v ? parseInt(v, 10) || null : null;
        }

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
            // lead = texto del catálogo («3 a 4 semanas», delivery_time); date = fecha de entrega de la posición (delivery_date).
            var lead = p.lead != null ? p.lead : (p.delivery_time != null ? p.delivery_time : (p.lead_time || ''));
            var date = p.date != null ? p.date : (p.delivery_date != null ? p.delivery_date : '');
            date = String(date || '').slice(0, 10);
            if (!isIso(date) || kind === 'cargo') date = '';
            var wid = p.warehouse_id ? parseInt(p.warehouse_id, 10) || null : null;
            var dl = num(p.delivered != null ? p.delivered : (p.delivered_quantity != null ? p.delivered_quantity : p.qty_delivered));
            return {
                date: date,
                warehouse_id: wid,
                supplier_sku: p.supplier_sku ? String(p.supplier_sku) : '',
                delivered: dl == null ? 0 : dl,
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
        // Línea de catálogo (product_id / from_catalog): su descripción viene del catálogo y no se modifica.
        function isCat(l) { return !!(l && l.product_id); }
        var CAT_TIP = 'Viene del catálogo; no se modifica';
        function lineByUid(uid) { for (var i = 0; i < st.lines.length; i++) if (st.lines[i].uid === uid) return st.lines[i]; return null; }
        function idxOf(uid) { for (var i = 0; i < st.lines.length; i++) if (st.lines[i].uid === uid) return i; return -1; }
        function posOf(uid) { var i = idxOf(uid); return i < 0 ? 0 : (i + 1) * 10; }
        function isItem(rk) { return !!lineByUid(rk); }
        function fmtVal(k, v) {
            if (k === 'price') return money(v || 0, st.currency);
            if (k === 'disc') return FP.format(v || 0) + ' %';
            if (k === 'date') return v ? dTxt(v) : 'vacía';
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
                if (!l.name.trim()) add('name', 'escribe la descripción.');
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
            if (!x.l.name.trim()) miss.push('descripción');
            if (!(x.l.qty > 0)) miss.push('cantidad');
            if (!(x.l.price > 0)) miss.push('precio neto');
            if (miss.length) return ['warn', 'Incompleta: falta ' + miss.join(', '), 'Incompleta'];
            var si = situationOf(x.l);
            if (si) return si.tone === 'ok' ? ['ok', 'Completa · ' + si.label + ': ' + si.tip, 'Completa'] : ['warn', si.label + ': ' + si.tip, si.label];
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
                d = d.filter(function (x) { return norm(x.l.sku + ' ' + x.l.name + ' ' + grpOf(x.l) + ' ' + dTxt(x.l.date) + ' ' + dSlash(x.l.date)).indexOf(q) >= 0; });
            }
            if (st.sortKey) {
                var k = st.sortKey, dir = st.sortDir;
                var val = function (x) {
                    return { pos: x.pos, sku: x.l.sku, name: x.l.name, qty: x.l.qty, lead: x.l.date || '', price: x.l.price, disc: x.l.disc, iva: x.iva, imp: x.imp, grp: grpOf(x.l), margin: x.margin == null ? -1e9 : x.margin }[k];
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
                case 'name': return l.name ? [l.name, ''] : ['Sin descripción', 'muted'];
                case 'qty': return [FI.format(l.qty || 0), ''];
                case 'unit': return [umOf(l.unit)[0], ''];
                case 'lead':
                    if (l.kind === 'cargo') return ['—', 'muted'];
                    return l.date ? [dTxt(l.date), ''] : [st.generalLead ? st.generalLead + ' (gral.)' : '—', 'muted'];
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
            if (!l) return ck === 'sku' || ck === 'name' ? [true, ''] : [false, 'Fila vacía: empieza por el material o la descripción'];
            if (ck === 'name' && isCat(l)) return [false, 'Pos. ' + posOf(rk) + ' · Descripción: viene del catálogo; no se modifica'];
            if (ck === 'lead' && l.kind === 'cargo') return [false, 'Pos. ' + posOf(rk) + ' · el flete no lleva fecha de entrega'];
            if (ck === 'sku' && l.kind === 'cargo') return [false, 'El flete se controla desde Envío / Dirección'];
            return [true, ''];
        }
        function rawOf(rk, ck) {
            var l = lineByUid(rk);
            if (!l) return '';
            if (ck === 'price') return l.price ? String(l.price) : '';
            if (ck === 'disc') return l.disc ? String(l.disc) : '';
            if (ck === 'qty') return String(l.qty || '');
            if (ck === 'lead') return dSlash(l.date);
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
            var catName = !!l && col.k === 'name' && isCat(l);
            var ro = !!l && (!col.ed || (col.k === 'sku' && l.kind === 'cargo') || catName || (col.k === 'lead' && l.kind === 'cargo'));
            var t = x ? cellView(x, col.k, C) : ['', ''];
            var cls = 'qi-c' + (col.a === 'right' ? ' qi-c--r' : '') + (ro ? ' qi-c--ro' : '') + (isSel ? ' is-sel' : '') + (err ? ' is-err' : '') + (isEd ? ' is-ed' : '');
            var title;
            if (err) title = err.msg;
            else if (l) title = colLbl(col.k) + ' · pos. ' + x.pos + (catName ? ' · ' + CAT_TIP : (col.k === 'lead' ? ' · ' + leadTip(l) : (ro ? ' (solo lectura)' : (col.k === 'sku' ? ' · lupa, F4 o doble clic para cambiar el producto · F2 escribe el SKU' : (col.k === 'name' ? ' · clic para editar la descripción' : ' · doble clic o F2 para editar')))));
            else title = col.k === 'sku' ? 'Fila vacía: lupa, F4 o doble clic para agregar productos · o escribe el SKU' : (col.k === 'name' ? 'Fila vacía: escribe una descripción' : '');
            var aria = (l ? 'Posición ' + x.pos : 'Fila vacía') + ', ' + colLbl(col.k) + (t[0] ? ': ' + t[0] : '') + (err ? ', error' : '');
            var h = '<div class="' + cls + '" id="' + cellId(rk, col.k) + '" role="gridcell" data-r="' + esc(rk) + '" data-k="' + col.k + '" title="' + esc(title) + '" aria-label="' + esc(aria) + '"' + (isSel ? ' aria-selected="true"' : '') + '>';
            if (isEd) {
                var ph = !l && col.k === 'sku' ? 'SKU o nombre…' : (col.k === 'lead' ? 'dd/mm/aaaa' : '');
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
            if (col.k === 'lead' && !isEd && st.editable && l && l.kind !== 'cargo') {
                var cl = 'Calendario · fecha de entrega de la pos. ' + x.pos + ' (F4)';
                h += '<button type="button" class="qi-lupa qi-cal" tabindex="-1" data-qi-cal="' + esc(rk) + '" aria-label="' + esc(cl) + '" title="' + esc(cl) + '">' + svg(IC.cal, 12) + '</button>';
            }
            return h + '</div>';
        }
        function leadTip(l) {
            if (l.kind === 'cargo') return 'El flete no lleva fecha de entrega';
            var T = todayIso();
            return (l.date ? dTxt(l.date) + (l.date < T ? ' · anterior a hoy' : '') + ' · ' : 'Sin fecha propia: toma el general «' + (st.generalLead || '—') + '» · ') +
                (l.lead ? 'catálogo: «' + l.lead + '» · ' : '') +
                (st.editable ? 'icono, F4 o Alt+↓ abre el calendario · F2 o escribe dd/mm/aaaa · Ctrl+C / Ctrl+V (varias filas de Excel llenan hacia abajo) · Supr la vacía' : 'solo lectura');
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
            padRows();
            gridEl.scrollTop = sc; gridEl.scrollLeft = sl;
        }

        // Relleno: filas vacías (solo rejilla, sin edición) hasta llenar el alto de la tabla, para que la fila Σ
        // quede pegada abajo, justo encima de la barra Detalle / Ordenar / Totales. Se recalcula al cambiar el alto.
        function padRows() {
            if (!gridEl) return;
            gridEl.querySelectorAll('.qi-row--pad').forEach(function (r) { r.remove(); });
            var tot = gridEl.querySelector('.qi-row--tot');
            var rows = gridEl.querySelectorAll('.qi-row:not(.qi-row--tot)');
            var model = rows[rows.length - 1];
            if (!model) return;
            var used = 0; [].forEach.call(gridEl.children, function (c) { used += c.offsetHeight; });
            var rh = model.offsetHeight || 22, free = gridEl.clientHeight - used, n = Math.floor(free / rh), rest = free - n * rh;
            if (free <= 0) return;
            var frag = document.createDocumentFragment();
            for (var i = 0; i < Math.min(n, 200) + (rest > 0 ? 1 : 0); i++) {
                var r = document.createElement('div');
                r.className = 'qi-row qi-row--pad';
                r.setAttribute('aria-hidden', 'true');
                r.setAttribute('style', model.getAttribute('style') || '');
                if (i >= Math.min(n, 200)) r.style.height = rest + 'px';
                [].forEach.call(model.children, function (c) { var sp = document.createElement('span'); sp.className = c.className.replace(/\bis-\S+/g, ''); r.appendChild(sp); });
                frag.appendChild(r);
            }
            gridEl.insertBefore(frag, tot || null);
            // Ajuste fino: si los bordes o el redondeo dejan unos px de más, se recortan de la última fila de relleno.
            var ov = gridEl.scrollHeight - gridEl.clientHeight, pads = gridEl.querySelectorAll('.qi-row--pad');
            while (ov > 0 && pads.length) {
                var last = pads[pads.length - 1], lh = last.offsetHeight;
                if (lh <= ov) { last.remove(); ov -= lh; pads = gridEl.querySelectorAll('.qi-row--pad'); }
                else { last.style.height = (lh - ov) + 'px'; ov = 0; }
            }
        }
        if (gridEl && window.ResizeObserver) { var padH = 0; new ResizeObserver(function () { if (gridEl.clientHeight !== padH) { padH = gridEl.clientHeight; padRows(); } }).observe(gridEl); }

        function renderHead(C) {
            if (infoEl) infoEl.textContent = st.lines.length + (st.lines.length === 1 ? ' posición' : ' posiciones') + ' · ' + st.currency + (st.editable ? '' : ' · solo lectura');
            if (!chipsEl) return;
            var h = '';
            if (st.filterQ.trim()) h += '<button type="button" class="qi-chip qi-chip--accent" data-qi-act="clearFilter" title="Quitar filtro">Filtro: ' + esc(st.filterQ.trim()) + ' ' + svg(IC.x, 10) + '</button>';
            if (st.sortKey) h += '<button type="button" class="qi-chip" data-qi-act="clearSort" title="Volver al orden por posición">' + esc(colLbl(st.sortKey)) + ' ' + (st.sortDir === 1 ? '▲' : '▼') + ' ' + svg(IC.x, 10) + '</button>';
            var mk = markedUids().length;
            if (mk) h += '<span class="qi-marks">' + mk + (mk === 1 ? ' marcada' : ' marcadas') + '</span>';
            chipsEl.innerHTML = h;
            if (helpEl && SAP.status) helpEl.textContent = st.editable ? HELP_EDIT : 'Visualizar · flechas para moverte · RePág/AvPág cambian de posición';
        }

        // on: botón de alternar (Ordenar, Filtrar, Totales, Elegir columnas) → queda marcado mientras está activo.
        function btn(act, label, icon, title, extra, on) {
            var pr = on == null ? '' : ' aria-pressed="' + (on ? 'true' : 'false') + '"';
            return '<button type="button" class="qi-gb' + (extra || '') + (on ? ' is-on' : '') + '" data-qi-act="' + act + '"' + pr + ' title="' + esc(title) + (on ? ' · activo' : '') + '">' + svg(icon, 13) + esc(label) + '</button>';
        }
        function renderBar(C) {
            var h = btn('detail', 'Detalle', IC.detail, 'Abrir el detalle de la posición seleccionada');
            if (st.editable) {
                h += btn('add', 'Agregar', IC.plus, 'Agregar materiales del catálogo (F4, selección múltiple)');
                h += btn('copy', 'Copiar', IC.copy, 'Copiar las posiciones marcadas o la seleccionada');
                h += btn('delete', 'Borrar', IC.trash, 'Borrar las posiciones marcadas o la seleccionada', ' qi-gb--bad');
                h += '<button type="button" class="qi-gb qi-gb--ic" data-qi-act="up" title="Subir la posición seleccionada (Ctrl+Mayús+↑)" aria-label="Subir la posición">' + svg(IC.up, 13, 2.4) + '</button>';
                h += '<button type="button" class="qi-gb qi-gb--ic" data-qi-act="down" title="Bajar la posición seleccionada (Ctrl+Mayús+↓)" aria-label="Bajar la posición">' + svg(IC.down, 13, 2.4) + '</button>';
                h += '<button type="button" class="qi-gb" data-qi-act="bulk" aria-haspopup="dialog" aria-expanded="' + (st.blkOpen ? 'true' : 'false') + '" title="Poner la misma fecha de entrega a todas las posiciones o una fecha por grupo de artículos">' + svg(IC.cal, 13) + 'Fechas de entrega…</button>';
            }
            h += '<span class="qi-sep" aria-hidden="true"></span>';
            var hid = COLS.filter(function (c) { return (!c.costs || perms.costs) && st.hidden.indexOf(c.k) >= 0; }).length;
            h += btn('sort', 'Ordenar', IC.sort, 'Ordenar por la columna seleccionada (asc. → desc. → posición)', '', !!st.sortKey);
            h += btn('filter', 'Filtrar', IC.filter, 'Filtrar', '', !!(st.filterOpen || st.filterQ.trim()));
            h += btn('totals', 'Totales', IC.sigma, 'Mostrar u ocultar la fila de totales', '', !!st.showTotals);
            h += btn('cols', 'Elegir columnas', IC.cols, 'Elegir columnas', '', !!(st.colsOpen || hid));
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
                    '<label for="qi-filter-' + rootId + '" class="qi-cap">FILTRAR POR MATERIAL, DESCRIPCIÓN, FECHA O GRUPO</label>' +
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
            if (st.blkOpen && st.editable) h += blkHtml();
            var ae = document.activeElement, keepBlk = ae && barEl.contains(ae) ? ae.getAttribute('data-qi-blk') : null;
            barEl.innerHTML = h;
            if (st.filterOpen) { var fi = barEl.querySelector('[data-qi-filter]'); if (fi) { fi.focus(); fi.select(); } }
            if (st.blkOpen) {
                var pop = barEl.querySelector('[data-qi-blkpop]'), bb = barEl.querySelector('[data-qi-act="bulk"]');
                if (pop && bb) pop.style.left = Math.max(6, Math.min(bb.offsetLeft, barEl.clientWidth - pop.offsetWidth - 6)) + 'px';
                if (keepBlk) { var kb = blkInput(keepBlk); if (kb) kb.focus(); }
                else if (!barEl.contains(document.activeElement)) { var fb = barEl.querySelector('[data-qi-blk]'); if (fb && st.blkFocus) { st.blkFocus = false; fb.focus(); fb.select(); } }
            }
        }

        // ---------- «Fechas de entrega…»: misma fecha a todas o una por grupo de artículos (el flete nunca lleva fecha) ----------
        var BLK_ALL = '*todas*';
        function blkInput(k) { var ins = barEl.querySelectorAll('[data-qi-blk]'); for (var i = 0; i < ins.length; i++) if (ins[i].getAttribute('data-qi-blk') === k) return ins[i]; return null; }
        function blkLines() { return st.lines.filter(function (l) { return l.kind !== 'cargo'; }); }
        function blkGroups() { var g = []; blkLines().forEach(function (l) { var k = grpOf(l); if (g.indexOf(k) < 0) g.push(k); }); return g; }
        function blkOf(k) {
            return blkLines().filter(function (l) { return k === BLK_ALL ? (st.blkSvc || l.kind !== 'servicio') : grpOf(l) === k; });
        }
        function blkTxt(k) {
            if (st.blkD[k] !== undefined) return st.blkD[k];
            var ds = blkOf(k).map(function (l) { return l.date || ''; });
            return ds.length && ds[0] && ds.every(function (d) { return d === ds[0]; }) ? dSlash(ds[0]) : '';
        }
        function blkRowHtml(k, i) {
            var ls = blkOf(k), all = k === BLK_ALL, err = st.blkErr.indexOf(k) >= 0, id = 'qi-blk-' + rootId + '-' + i;
            var ds = ls.map(function (l) { return l.date || ''; }), mixed = ds.length > 1 && ds.some(function (d) { return d !== ds[0]; });
            var name = all ? 'Fecha' : k;
            var tip = (all ? '' : k + ': pos. ' + ls.map(function (l) { return posOf(l.uid); }).join(', ') + ' · ') + 'Escribe dd/mm/aaaa o abre el calendario (F4) · vacía no cambia nada';
            return '<div class="qi-blk__row"><label for="' + id + '" title="' + esc(tip) + '">' + esc(name) + '</label>' +
                '<span class="qi-blk__n">' + ls.length + ' pos.</span>' +
                '<span class="qi-blk__in"><input id="' + id + '" class="qi-fld' + (err ? ' is-bad' : '') + '" data-qi-blk="' + esc(k) + '" value="' + esc(blkTxt(k)) + '" placeholder="' + (mixed ? 'Varias fechas · dd/mm/aaaa' : 'dd/mm/aaaa') + '" title="' + esc(tip) + '" aria-invalid="' + (err ? 'true' : 'false') + '" autocomplete="off">' +
                '<button type="button" class="qi-blk__cal" tabindex="-1" data-qi-blkcal="' + esc(k) + '" aria-label="Abrir calendario · ' + esc(name) + ' (F4)" title="Abrir calendario (F4)">' + svg(IC.cal, 12) + '</button></span></div>';
        }
        function blkHtml() {
            var lines = blkLines(), svcN = lines.filter(function (l) { return l.kind === 'servicio'; }).length;
            var h = '<div class="qi-pop qi-pop--blk" role="dialog" aria-label="Fechas de entrega" data-qi-blkpop><span class="qi-cap">FECHAS DE ENTREGA</span>';
            h += '<div class="qi-blk__modes" role="radiogroup" aria-label="Modo">' + [['all', 'Misma fecha a todas'], ['grp', 'Por grupo de artículos']].map(function (m) {
                var on = st.blkMode === m[0];
                return '<button type="button" class="qi-blk__mode' + (on ? ' is-on' : '') + '" role="radio" aria-checked="' + (on ? 'true' : 'false') + '" data-qi-blkmode="' + m[0] + '">' + m[1] + '</button>';
            }).join('') + '</div>';
            if (!lines.length) h += '<span class="qi-v--muted">No hay posiciones de producto o servicio.</span>';
            else if (st.blkMode === 'all') {
                h += blkRowHtml(BLK_ALL, 0);
                if (svcN) h += '<label class="qi-colopt"><input type="checkbox" data-qi-blksvc' + (st.blkSvc ? ' checked' : '') + '>Incluir servicios (' + svcN + ')</label>';
            } else {
                h += '<div class="qi-blk__list">' + blkGroups().map(function (k, i) { return blkRowHtml(k, i + 1); }).join('') + '</div>';
            }
            h += '<span class="qi-v--muted qi-blk__hint">' + (st.blkMode === 'all'
                ? 'Aplica a ' + blkOf(BLK_ALL).length + ' posiciones' + (st.blkSvc ? ' de producto y servicio' : ' de producto') + ' · el flete no lleva fecha'
                : 'Cada grupo con fecha se aplica a sus posiciones · los grupos vacíos no cambian') + '</span>';
            h += '<span class="qi-pop__btns"><button type="button" class="qi-pbtn" data-qi-act="blkClose">Cancelar</button><button type="button" class="qi-pbtn qi-pbtn--pri" data-qi-act="blkApply">Aplicar</button></span></div>';
            return h;
        }
        function blkClose(silent) { st.blkOpen = false; st.blkD = {}; st.blkErr = []; focusAfter = true; render(); if (!silent) say('info', 'Fechas de entrega: sin cambios'); }
        function blkApply() {
            var keys = st.blkMode === 'all' ? [BLK_ALL] : blkGroups(), parsed = {}, bad = [];
            keys.forEach(function (k) { var d = parseD(blkTxt(k)); if (d === null) bad.push(k); else if (d) parsed[k] = d; });
            if (bad.length) {
                st.blkErr = bad; render();
                say('bad', 'Fechas de entrega: ' + bad.map(function (k) { return k === BLK_ALL ? 'la fecha' : '«' + k + '»'; }).join(', ') + (bad.length === 1 ? ' no es una fecha válida' : ' no son fechas válidas') + ' · ' + DATE_FMTS);
                return;
            }
            if (!Object.keys(parsed).length) { say('warn', st.blkMode === 'all' ? 'Fechas de entrega: elige una fecha' : 'Fechas de entrega: pon la fecha de al menos un grupo'); return; }
            var done = {}, skipped = [], n = 0, T = todayIso(), past = false;
            st.lines.forEach(function (l) {
                if (l.kind === 'cargo') return;
                var k = st.blkMode === 'all' ? BLK_ALL : grpOf(l);
                if (st.blkMode === 'all' && !st.blkSvc && l.kind === 'servicio') { skipped.push(posOf(l.uid)); return; }
                var d = parsed[k];
                if (!d) return;
                setField(l, 'date', d);
                (done[k] = done[k] || []).push(posOf(l.uid)); n++;
                if (d < T) past = true;
            });
            if (!n) { say('warn', 'Fechas de entrega: no hay posiciones a las que aplicar'); return; }
            var msg = st.blkMode === 'all'
                ? 'Fecha de entrega ' + dTxt(parsed[BLK_ALL]) + ' aplicada a ' + n + (n === 1 ? ' posición' : ' posiciones') + ' (pos. ' + done[BLK_ALL].join(', ') + ')' + (skipped.length ? ' · servicios sin cambio (pos. ' + skipped.join(', ') + ')' : '')
                : 'Fechas de entrega por grupo: ' + Object.keys(done).map(function (k) { return k + ' ' + dTxt(parsed[k]) + ' (pos. ' + done[k].join(', ') + ')'; }).join(' · ') + (keys.length > Object.keys(done).length ? ' · grupos sin fecha, sin cambio' : '');
            st.blkOpen = false; st.blkD = {}; st.blkErr = []; focusAfter = true;
            render(); changed('edit');
            say(past ? 'warn' : 'ok', msg + (past ? ' · hay fechas anteriores a hoy' : ''));
        }
        function blkCal(k) {
            if (!SAP.datepicker) { say('bad', 'El calendario no está disponible · escribe la fecha dd/mm/aaaa'); return; }
            var cur = parseD(blkTxt(k));
            SAP.datepicker.open({
                title: k === BLK_ALL ? 'Fecha de entrega · misma a todas' : 'Fecha de entrega · ' + k,
                value: cur || '',
                onSelect: function (iso) { st.blkD[k] = iso ? dSlash(iso) : ''; st.blkErr = st.blkErr.filter(function (x) { return x !== k; }); render(); var inp = blkInput(k); if (inp) inp.focus(); }
            });
        }

        // ---------- detalle de posición ----------
        function fld(id, label, value, o) {
            o = o || {};
            var ro = !st.editable || o.ro;
            var input = o.area
                ? '<textarea class="qi-fld qi-fld--area" data-d="' + id + '" id="qi-d-' + rootId + '-' + id + '" rows="3" placeholder="' + esc(o.ph || '') + '"' + (ro ? ' readonly' : '') + '>' + esc(value) + '</textarea>'
                : '<input class="qi-fld' + (o.r ? ' qi-fld--r' : '') + (o.icon ? ' qi-fld--ic' : '') + '" data-d="' + id + '" id="qi-d-' + rootId + '-' + id + '" value="' + esc(value) + '" placeholder="' + esc(o.ph || '') + '"' + (o.title ? ' title="' + esc(o.title) + '"' : '') + (o.mode ? ' inputmode="' + o.mode + '"' : '') + (o.list ? ' list="' + o.list + '"' : '') + (ro ? ' readonly' : '') + (o.attrs || '') + ' autocomplete="off">';
            if (o.icon) input = '<span class="qi-fldwrap">' + input + o.icon + '</span>';
            return '<div class="qi-cf' + (o.cls ? ' ' + o.cls : '') + '"><label class="qi-lbl" for="qi-d-' + rootId + '-' + id + '">' + esc(label) + '</label>' + input + (o.after || '') + '</div>';
        }
        function box(title, inner) {
            return '<section class="qi-box"><span class="qi-box__t">' + esc(title) + '</span>' + inner + '</section>';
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
            var whs = st.warehouses || [], by = a.by_warehouse || {}, h = '';
            var sit = situationOf(l);
            h += '<div class="qi-avail"><div class="qi-avail__row qi-avail__row--head"><span>ALMACÉN</span><span title="Libre utilización: existencia que se puede surtir hoy">LIBRE</span><span title="Reservado para otros documentos">RESERV.</span><span title="Existencia en inspección de calidad: está en almacén pero todavía no se puede surtir">CALIDAD</span><span title="Existencia bloqueada (dañada, en reclamo o apartada): no se puede surtir">BLOQ.</span></div>';
            var tf = 0, tr = 0, tq = 0, tb = 0;
            whs.forEach(function (w) {
                var s = stockOf(by[w.id]), mine = sit && sit.wh && String(sit.wh.id) === String(w.id);
                tf += s.free; tr += s.reserved; tq += s.quality; tb += s.blocked;
                h += '<div class="qi-avail__row' + (mine ? ' is-mine' : '') + '"' + (mine ? ' title="Almacén de la posición"' : '') + '><span>' + esc(whCode(w)) + ' · ' + esc(w.name) + (mine ? ' ◂' : '') + '</span>' +
                    '<b class="' + (mine && s.free < sit.need ? 'qi-bad' : '') + '">' + FI.format(s.free) + '</b><span>' + FI.format(s.reserved) + '</span>' +
                    '<span class="' + (s.quality ? 'qi-warn' : 'qi-v--muted') + '">' + FI.format(s.quality) + '</span><span class="' + (s.blocked ? 'qi-bad' : 'qi-v--muted') + '">' + FI.format(s.blocked) + '</span></div>';
            });
            var tot = a.total != null ? Number(a.total) || 0 : tf;
            h += '<div class="qi-avail__row qi-avail__row--tot"><span>Total</span><span>' + FI.format(tot) + '</span><span>' + FI.format(tr) + '</span><span>' + FI.format(tq) + '</span><span>' + FI.format(tb) + '</span></div></div>';
            if (!sit) return h + '<span class="qi-note">Sin almacenes para calcular la situación.</span>';
            return h + '<span class="qi-note qi-note--' + (sit.tone === 'ok' ? 'good' : sit.tone) + '" title="' + esc(sit.tip) + '"><b>' + esc(sit.label) + '</b> · ' + esc(sit.tip) + '</span>';
        }
        // Situación de la posición en SU almacén (item.warehouse_id || almacén de la cabecera || primer almacén).
        // necesidad = cantidad − entregado; 1) libre < necesidad → Sin inventario; 2) calidad + bloqueado + necesidad > libre → Revisar con almacén; 3) Libre utilización.
        function lineWh(l) {
            var whs = st.warehouses || [], id = l.warehouse_id || st.whId;
            for (var i = 0; i < whs.length; i++) if (id && String(whs[i].id) === String(id)) return whs[i];
            if (id) return { id: id, name: st.whCode || ('Almacén ' + id), code: id === st.whId ? st.whCode : '' };
            return whs[0] || null;
        }
        function situationOf(l) {
            if (!l || !l.product_id) return null;
            var a = st.avail[l.product_id];
            if (!a || typeof a !== 'object') return null;
            var w = lineWh(l);
            if (!w) return null;
            var s = stockOf((a.by_warehouse || {})[w.id]), W = whCode(w) || w.name;
            var need = Math.max(0, (Number(l.qty) || 0) - (Number(l.delivered) || 0));
            if (s.free < need) return { tone: 'bad', label: 'Sin inventario', wh: w, need: need, s: s, tip: 'Libre ' + FI.format(s.free) + ' < necesidad ' + FI.format(need) + ' en ' + W + ' · MRP generará orden de compra al aceptar' };
            if (s.quality + s.blocked + need > s.free) return { tone: 'warn', label: 'Revisar con almacén', wh: w, need: need, s: s, tip: 'Calidad ' + FI.format(s.quality) + ' + bloqueado ' + FI.format(s.blocked) + ' + necesidad ' + FI.format(need) + ' > libre ' + FI.format(s.free) + ' en ' + W + ' · confirma con almacén antes de reservar' };
            return { tone: 'ok', label: 'Libre utilización', wh: w, need: need, s: s, tip: 'Libre ' + FI.format(s.free) + ' ≥ necesidad ' + FI.format(need) + ' en ' + W + ' · se surte de almacén' };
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
                // Estructura en recuadros con título (como Condiciones comerciales): etiqueta a la izquierda con ancho
                // fijo y el valor junto a ella, sin el espacio en blanco de la rejilla de 4 columnas.
                case 0:
                    return '<div class="qi-dgrid qi-dgrid--boxes">' +
                        box('Material',
                            fld('name', 'Descripción', l.name, { ro: isCat(l), title: isCat(l) ? CAT_TIP : (st.editable ? 'Línea libre: escribe la descripción' : '') }) +
                            kv('SKU', '', { html: matHtml }) +
                            kv('Tipo de posición', KIND_LBL[l.kind] || '—') +
                            kv('Grupo de artículos', grpOf(l))) +
                        box('Inventario',
                            kv('Existencia total', l.kind === 'producto' && l.product_id && l.stock != null ? FI.format(l.stock) + ' ' + um[0] : 'No aplica (servicio o línea libre)', { muted: !(l.kind === 'producto' && l.product_id) }) +
                            kv('Unidad de medida', um[0] + ' · ' + um[1])) +
                        '</div>';
                case 1:
                    return '<div class="qi-dgrid qi-dgrid--boxes">' +
                        box('Cantidad',
                            fld('qty', 'Cantidad', String(l.qty || ''), { r: true, mode: 'numeric', cls: 'qi-cf--num' }) +
                            kv('Unidad de medida', um[0] + ' · ' + um[1])) +
                        box('Entregas',
                            kv('Entregado', 'Sin entregas (cotización)', { muted: true }) +
                            kv('Pendiente de entregar', FI.format(l.qty || 0) + ' ' + um[0])) +
                        '</div>';
                case 2:
                    var T = todayIso(), left;
                    if (l.kind === 'cargo') {
                        left = '<span class="qi-note">El flete no lleva fecha de entrega.</span>';
                    } else {
                        var dd = l.date ? dDays(T, l.date) : 0;
                        var eff = l.date ? dTxt(l.date) + (dd >= 0 ? ' · en ' + dd + (dd === 1 ? ' día' : ' días') : ' · anterior a hoy') : (st.generalLead ? st.generalLead + ' (toma el general)' : 'Sin fecha de entrega');
                        var catIso = leadIso(l.lead, T);
                        var qk = [];
                        if (catIso) qk.push(['Catálogo', catIso, 'Catálogo «' + l.lead + '» · ' + dTxt(catIso)]);
                        // Sin atajos Hoy / +1 sem… (se quitaron el 16 dic 2026): la fecha se elige con el calendario.
                        var chips = st.editable ? '<span class="qi-chipsrow">' + qk.map(function (c) {
                            return '<button type="button" class="qi-lchip' + (l.date === c[1] ? ' is-on' : '') + '" data-qi-ldate="' + c[1] + '" title="' + esc(c[2]) + '">' + esc(c[0]) + '</button>';
                        }).join('') + '</span>' : '';
                        var calBtn = st.editable ? '<button type="button" class="qi-fldbtn" tabindex="-1" data-qi-dcal aria-label="Abrir calendario · fecha de entrega (F4)" title="Abrir calendario · fecha de entrega (F4)">' + svg(IC.cal, 12) + '</button>' : '';
                        left = fld('date', 'Fecha de la posición', dTxt(l.date), {
                            ro: true, icon: calBtn, title: leadTip(l),
                            ph: st.generalLead ? 'Vacía · toma el general: ' + st.generalLead : 'dd/mm/aaaa',
                            attrs: st.editable ? ' aria-haspopup="dialog" data-qi-dlead' : ''
                        }) + chips +
                            '<span class="qi-eff">Efectivo: <b>' + esc(eff) + '</b></span>' +
                            '<span class="qi-eff">Catálogo: ' + (l.lead ? '<b>' + esc(l.lead) + '</b>' + (catIso ? '' : ' <span class="qi-v--muted">(sin fecha calculable)</span>') : '<span class="qi-v--muted">sin tiempo de entrega</span>') + '</span>';
                    }
                    return '<div class="qi-dgrid qi-dgrid--boxes">' +
                        box('Fecha de entrega', '<div class="qi-dcol">' + left + '</div>') +
                        box('Disponibilidad', availHtml(x)) + '</div>';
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
                if (!isCat(l)) did = setField(l, 'name', v);
            } else if (ck === 'lead') {
                var dt = parseD(v);
                if (dt === null) { ok = false; say('bad', 'Pos. ' + pos + ': «' + v + '» no es una fecha válida · ' + DATE_FMTS); }
                else if (dt !== l.date) { setField(l, 'date', dt); changed('edit'); say(dateTone(dt), datePosMsg(pos, dt)); }
            }
            if (did) {
                if (ck !== 'disc' || (l.disc >= 0 && l.disc <= 100)) say('info', 'Pos. ' + pos + ' · ' + colLbl(ck) + ': ' + (v || 'vacío'));
                changed('edit');
            }
            if (!ok) { finishMove(rk, ck, 0, 0); return; }
            finishMove(rk, ck, dr, dc);
        }
        // ---------- fecha de entrega: calendario, borrar, copiar y pegar ----------
        function dateTone(d) { return d && d < todayIso() ? 'warn' : 'info'; }
        function datePosMsg(pos, d) {
            return 'Pos. ' + pos + ' · fecha de entrega: ' + (d ? dTxt(d) + (d < todayIso() ? ' · anterior a hoy' : '') : 'vacía · toma el general «' + (st.generalLead || '—') + '»');
        }
        function setLeadDate(uid, iso) {
            var l = lineByUid(uid);
            if (!l || !st.editable) return;
            if (l.kind === 'cargo') { say('info', 'Pos. ' + posOf(uid) + ' · el flete no lleva fecha de entrega'); return; }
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
            if (l.kind === 'cargo') { say('info', 'Pos. ' + posOf(uid) + ' · el flete no lleva fecha de entrega'); return; }
            if (!SAP.datepicker) { say('bad', 'El calendario no está disponible · escribe la fecha dd/mm/aaaa (F2)'); return; }
            var catIso = leadIso(l.lead);
            SAP.datepicker.open({
                title: 'Fecha de entrega · pos. ' + posOf(uid),
                value: l.date || catIso || '',
                // Atajo «Catálogo» (si sap-datepicker acepta atajos extra; si no, se ignora).
                extraQuick: catIso ? [['Catálogo', catIso]] : [],
                onSelect: function (iso) { setLeadDate(uid, iso); },
                onClose: function () {
                    setTimeout(function () {
                        if (fromDetail) { var d = detEl && detEl.querySelector('[data-qi-dlead]'); if (d) { d.focus(); return; } }
                        if (!st.editing) { try { gridEl.focus({ preventScroll: true }); } catch (e) { gridEl.focus(); } }
                    }, 0);
                }
            });
        }
        function leadCopyIds() {
            var ms = dispRows(calc()).filter(function (x) { return st.marks[x.l.uid]; }).map(function (x) { return x.l.uid; });
            return ms.length > 1 && ms.indexOf(st.selRow) >= 0 ? ms : (isItem(st.selRow) ? [st.selRow] : []);
        }
        function leadCopyTxt() {
            var ids = leadCopyIds();
            if (!ids.length) return null;
            return ids.map(function (id) { return dSlash(lineByUid(id).date); }).join('\r\n');
        }
        function leadCopied(txt) {
            var ids = leadCopyIds();
            say('ok', ids.length > 1 ? 'Copiadas ' + ids.length + ' fechas de entrega (pos. ' + posList(ids) + ')' : 'Pos. ' + posList(ids) + ' · fecha copiada: ' + (txt || 'vacía'));
        }
        // Pegar: un renglón → a la seleccionada (o a las marcadas); varios renglones (Excel) → hacia abajo desde la seleccionada,
        // saltando el flete. Todo o nada: si un renglón no es fecha, no se pega ninguno.
        function pasteLead(text) {
            if (!st.editable) return;
            if (!isItem(st.selRow)) { say('info', 'Pegar: selecciona la fecha de una posición con material'); return; }
            var rows = String(text || '').replace(/\r/g, '').split('\n').map(function (x) { return x.split('\t')[0].trim(); });
            while (rows.length > 1 && !rows[rows.length - 1]) rows.pop();
            var order = dispRows(calc()).map(function (x) { return x.l; }).filter(function (l) { return l.kind !== 'cargo'; }).map(function (l) { return l.uid; });
            var ms = order.filter(function (id) { return st.marks[id]; });
            var start = order.indexOf(st.selRow);
            if (start < 0) { say('info', 'Pos. ' + posOf(st.selRow) + ' · el flete no lleva fecha de entrega'); return; }
            var ids = rows.length === 1 && ms.length > 1 && ms.indexOf(st.selRow) >= 0 ? ms : order.slice(start, start + rows.length);
            var bad = [], map = {};
            ids.forEach(function (id, i) {
                var raw = rows.length === 1 ? rows[0] : rows[i], d = parseD(raw);
                if (d === null) bad.push('«' + raw + '»'); else map[id] = d;
            });
            if (bad.length) {
                say('bad', 'Pegar: ' + bad.slice(0, 3).join(', ') + (bad.length > 3 ? '…' : '') + (bad.length === 1 ? ' no es una fecha válida' : ' no son fechas válidas') + ' · ' + DATE_FMTS + ' · no se pegó nada');
                return;
            }
            ids.forEach(function (id) { setField(lineByUid(id), 'date', map[id]); });
            var extra = rows.length - ids.length;
            focusAfter = true; render(); changed('edit');
            say('ok', ids.length === 1
                ? 'Pos. ' + posList(ids) + ' · fecha de entrega pegada: ' + (map[ids[0]] ? dTxt(map[ids[0]]) : 'vacía, toma el general')
                : 'Pegadas ' + ids.length + ' fechas de entrega en pos. ' + posList(ids) + (extra > 0 ? ' · ' + extra + (extra === 1 ? ' renglón sobró' : ' renglones sobraron') + ': no hay más posiciones' : ''));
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
            leadCopied(txt);
        });
        document.addEventListener('paste', function (e) {
            if (!gridHasFocus() || st.selCol !== 'lead') return;
            e.preventDefault();
            clip.pasted = true;
            pasteLead(e.clipboardData ? e.clipboardData.getData('text/plain') : '');
        });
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
                lead: r.lead_time || '', category: r.category || '', stock: r.stock != null ? Number(r.stock) : null, cost: r.cost != null ? Number(r.cost) : null,
                // Fecha de entrega prellenada con el tiempo de entrega del catálogo (fila F4: lead_time).
                date: leadIso(r.lead_time || ''), supplier_sku: r.supplier_sku && r.supplier_sku !== '—' ? r.supplier_sku : ''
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
                    ['product_id', 'service_page_id', 'sku', 'name', 'kind', 'unit', 'price', 'listPrice', 'lead', 'date', 'supplier_sku', 'category', 'stock', 'cost'].forEach(function (k) { l[k] = p[k]; });
                    say('ok', 'Pos. ' + pos + ' · material cambiado a ' + (p.sku || p.name) + ' «' + p.name + '» · precio y ' + leadMsg(p.lead));
                    changed('material');
                }
                st.selRow = l.uid; st.selCol = 'qty';
            } else {
                var added = rows.map(function (r) { var nl = lineFrom(patchFromRow(r)); nl.qty = 1; st.lines.push(nl); return nl; });
                var a = added[0];
                if (added.length === 1) say('ok', 'Pos. ' + posOf(a.uid) + ' · ' + (a.sku ? a.sku + ' ' : '') + '«' + a.name + '» · ' + money(a.price, st.currency) + ' · ' + leadMsg(a.lead));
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
                onCreate: st.productCreateUrl ? function () { openNewProduct(rk); } : null,
                createLabel: 'Crear material',
                createTip: 'Abre la ficha completa de Nuevo producto en una ventana grande; al guardarlo se agrega a la partida.',
                onClear: function () {},
                onClose: function () { setTimeout(function () { if (!st.editing) { try { gridEl.focus({ preventScroll: true }); } catch (e) { gridEl.focus(); } } }, 30); }
            });
        }
        // «Crear material» (lupa de partidas): la ficha completa de Nuevo producto en una ventana de casi toda la
        // pantalla (iframe con embed=1&popup=1). Al guardar, la ficha avisa con postMessage y el material se
        // busca por SKU y se pone en la partida (o en una nueva).
        function openNewProduct(rk) {
            if (!SAP.dialog || !st.productCreateUrl) return;
            var frame = document.createElement('iframe');
            frame.className = 'qi-newmat__frame';
            frame.title = 'Nuevo producto';
            frame.src = st.productCreateUrl;
            var wrap = document.createElement('div');
            wrap.className = 'qi-newmat__body';
            wrap.appendChild(frame);
            var done = false;
            function onMsg(e) {
                if (e.source !== frame.contentWindow || e.origin !== window.location.origin) return;
                var d = e.data || {};
                if (d.type !== 'sap:product-created') return;
                done = true;
                h.close();
                if (d.active === false) { say('info', 'Se creó ' + (d.sku || 'el producto') + ' como borrador (inactivo): actívalo en Productos para poder cotizarlo'); return; }
                if (d.sku) resolveMaterial(d.sku, rk);
            }
            window.addEventListener('message', onMsg);
            var h = SAP.dialog.open({
                title: 'Crear material · Nuevo producto',
                hint: 'Al guardar, el producto se agrega a la partida · Esc cierra',
                content: wrap,
                className: 'qi-newmat',
                onClose: function () {
                    window.removeEventListener('message', onMsg);
                    if (!done) say('info', 'Alta de material cancelada');
                    setTimeout(function () { try { gridEl.focus({ preventScroll: true }); } catch (x) { gridEl.focus(); } }, 30);
                }
            });
            say('info', 'Captura el nuevo producto; al guardarlo se agrega a la partida');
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
                case 'filter': st.filterOpen = !st.filterOpen; st.colsOpen = false; st.blkOpen = false; render(); return;
                case 'bulk':
                    if (!st.editable) return;
                    if (st.blkOpen) { blkClose(true); return; }
                    st.blkOpen = true; st.blkD = {}; st.blkErr = []; st.blkFocus = true; st.filterOpen = st.colsOpen = false; render();
                    say('info', 'Fechas de entrega: misma fecha a todas o una por grupo de artículos · Enter aplica, Esc cancela');
                    return;
                case 'blkClose': blkClose(); return;
                case 'blkApply': blkApply(); return;
                case 'applyFilter':
                    var fi = barEl.querySelector('[data-qi-filter]');
                    st.filterQ = fi ? fi.value : st.filterQ; st.filterOpen = false; focusAfter = true; render();
                    say('info', st.filterQ.trim() ? 'Filtro «' + st.filterQ.trim() + '» aplicado' : 'Sin filtro');
                    return;
                case 'clearFilter': st.filterQ = ''; st.filterOpen = false; focusAfter = true; render(); say('info', 'Sin filtro'); return;
                case 'clearSort': st.sortKey = ''; st.sortDir = 1; render(); say('info', 'Orden original por posición'); return;
                case 'totals': st.showTotals = !st.showTotals; render(); return;
                case 'cols': st.colsOpen = !st.colsOpen; st.filterOpen = false; st.blkOpen = false; render(); return;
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
            var lp = t.closest('[data-qi-lupa], [data-qi-cal]');
            if (lp) {
                e.preventDefault();
                var cal = lp.getAttribute('data-qi-cal');
                if (cal) { st.selRow = cal; st.selCol = 'lead'; st.editing = null; render(); openLeadCal(cal); return; }
                var rk = lp.getAttribute('data-qi-lupa'); st.selRow = rk; st.selCol = 'sku'; render(); openF4(rk); return;
            }
            if (t.closest('.qi-link')) { e.stopPropagation(); return; }
            var cell = t.closest('[data-k]');
            if (!cell) return;
            var r = cell.getAttribute('data-r'), k = cell.getAttribute('data-k');
            if (k === 'name' && isItem(r) && st.editable && !isCat(lineByUid(r))) { startEdit(r, k, null); return; }
            // Cantidad: un clic ya la abre para editar (antes pedía doble clic, F2 o teclear encima).
            if (k === 'qty' && isItem(r) && canEdit(r, k)[0]) { if (!(st.editing && st.editing.row === r && st.editing.col === k)) startEdit(r, k, null); return; }
            selectCell(r, k);
        });
        gridEl.addEventListener('dblclick', function (e) {
            var cell = e.target.closest('[data-k]');
            if (!cell || e.target.closest('[data-qi-ed], [data-qi-cal], [data-qi-lupa]')) return;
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
                } else if ((k === 'F4' || (e.altKey && k === 'ArrowDown')) && st.editing && st.editing.col === 'lead') {
                    e.preventDefault(); e.stopPropagation();
                    var rk1 = st.editing.row;
                    st.editing = null; st.draft = ''; render(); openLeadCal(rk1);
                } else if (!(k === 'F3' || k === 'F12' || ((e.ctrlKey || e.metaKey) && /^[pfgsPFGS]$/.test(k)))) e.stopPropagation();
                return;
            }
            if (e.target !== gridEl) return;
            if (st.editing) return;
            var C = calc(), keys = rowKeys(C), cols = colKeys();
            var mv = function (dr, dc) { e.preventDefault(); var nx = moveFrom(st.selRow, st.selCol, dr, dc, keys); selectCell(nx[0], nx[1]); };
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && (k === 'ArrowUp' || k === 'ArrowDown')) { e.preventDefault(); moveLine(k === 'ArrowUp' ? -1 : 1); return; }
            if (k === 'ArrowDown' && e.altKey) {
                if (st.selCol === 'sku') { e.preventDefault(); openF4(st.selRow); }
                else if (st.selCol === 'lead') { e.preventDefault(); openLeadCal(st.selRow); }
                return;
            }
            if ((e.ctrlKey || e.metaKey) && !e.altKey && (k === 'c' || k === 'C') && st.selCol === 'lead') {
                // Respaldo si el navegador no dispara «copy» sobre la rejilla.
                clip.copied = false;
                var ctxt = leadCopyTxt();
                setTimeout(function () {
                    if (clip.copied || ctxt === null) return;
                    clip.copied = true;
                    try { navigator.clipboard.writeText(ctxt).then(function () { leadCopied(ctxt); }, function () { say('warn', 'Copiar: el navegador no dio acceso al portapapeles'); }); }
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
            if ((k === 'Delete' || k === 'Backspace') && st.selCol === 'lead' && isItem(st.selRow) && st.editable) {
                e.preventDefault();
                var dl0 = lineByUid(st.selRow);
                if (dl0.kind === 'cargo') say('info', 'Pos. ' + posOf(st.selRow) + ' · el flete no lleva fecha de entrega');
                else setLeadDate(st.selRow, '');
                return;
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
            else if (k === 'F4') { e.preventDefault(); if (st.selCol === 'sku') openF4(st.selRow); else if (st.selCol === 'lead') openLeadCal(st.selRow); else say('info', 'F4 busca en «Material» y abre el calendario en «Fecha de entrega»'); }
            else if (k === 'Home') { e.preventDefault(); selectCell(st.selRow, cols[0]); }
            else if (k === 'End') { e.preventDefault(); selectCell(st.selRow, cols[cols.length - 1]); }
            else if (k === 'PageUp' || k === 'PageDown') { e.preventDefault(); if (e.ctrlKey || e.metaKey) goPos(0, k === 'PageUp' ? 0 : st.lines.length - 1); else goPos(k === 'PageUp' ? -1 : 1); focusAfter = true; render(); }
            else if (k === 'Escape') { if (st.filterOpen || st.colsOpen || st.blkOpen) { st.filterOpen = st.colsOpen = st.blkOpen = false; st.blkD = {}; st.blkErr = []; render(); } }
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
            var bm = e.target.closest('[data-qi-blkmode]');
            if (bm) { st.blkMode = bm.getAttribute('data-qi-blkmode'); st.blkErr = []; st.blkFocus = true; render(); return; }
            var bc = e.target.closest('[data-qi-blkcal]');
            if (bc) { blkCal(bc.getAttribute('data-qi-blkcal')); return; }
        });
        barEl.addEventListener('input', function (e) {
            var k = e.target.getAttribute && e.target.getAttribute('data-qi-blk');
            if (k == null) return;
            st.blkD[k] = e.target.value;
            if (st.blkErr.indexOf(k) >= 0) { st.blkErr = st.blkErr.filter(function (x) { return x !== k; }); e.target.classList.remove('is-bad'); e.target.setAttribute('aria-invalid', 'false'); }
        });
        barEl.addEventListener('change', function (e) {
            if (e.target.hasAttribute && e.target.hasAttribute('data-qi-blksvc')) { st.blkSvc = !!e.target.checked; render(); return; }
            var c = e.target.getAttribute && e.target.getAttribute('data-qi-col');
            if (!c) return;
            var on = e.target.checked;
            st.hidden = on ? st.hidden.filter(function (x) { return x !== c; }) : st.hidden.concat([c]);
            try { localStorage.setItem(HIDDEN_KEY, JSON.stringify(st.hidden)); } catch (er) { /* */ }
            render();
            say('info', 'Columna «' + colLbl(c) + '» ' + (on ? 'visible' : 'oculta') + ' · disposición del usuario');
        });
        barEl.addEventListener('keydown', function (e) {
            var bk = e.target.getAttribute && e.target.getAttribute('data-qi-blk');
            if (bk != null) {
                if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); e.stopPropagation(); st.blkD[bk] = e.target.value; blkCal(bk); }
                else if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); st.blkD[bk] = e.target.value; blkApply(); }
                else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); blkClose(); }
                return;
            }
            if (e.key === 'Escape' && st.blkOpen) { e.preventDefault(); e.stopPropagation(); blkClose(); return; }
            if (e.target.hasAttribute && e.target.hasAttribute('data-qi-filter')) {
                if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); act('applyFilter'); }
                else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); st.filterOpen = false; focusAfter = true; render(); }
            } else if (e.key === 'Escape' && (st.colsOpen || st.filterOpen)) { e.stopPropagation(); st.colsOpen = st.filterOpen = false; focusAfter = true; render(); }
        });
        if (chipsEl) chipsEl.addEventListener('click', function (e) { var b = e.target.closest('[data-qi-act]'); if (b) act(b.getAttribute('data-qi-act')); });
        document.addEventListener('mousedown', function (e) {
            if (e.target.closest && e.target.closest('.sap-dp-back')) return; // el calendario (sap-datepicker) vive en <body>
            if ((st.filterOpen || st.colsOpen || st.blkOpen) && !barEl.contains(e.target)) { st.filterOpen = st.colsOpen = st.blkOpen = false; st.blkD = {}; st.blkErr = []; render(); }
        });

        // ---------- eventos: detalle ----------
        if (detEl) {
            detEl.addEventListener('click', function (e) {
                var b = e.target.closest('[data-qi-act]');
                if (b) { act(b.getAttribute('data-qi-act')); return; }
                var pt = e.target.closest('[data-qi-ptab]');
                if (pt) { st.pTab = +pt.getAttribute('data-qi-ptab'); render(); maybeLoadAvail(); return; }
                var lc = e.target.closest('[data-qi-ldate]');
                if (lc && st.editable) { setLeadDate(st.selRow, lc.getAttribute('data-qi-ldate')); return; }
                if (e.target.closest('[data-qi-dcal], [data-qi-dlead]') && st.editable) { openLeadCal(st.selRow, true); return; }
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
                } else if (k === 'name') {
                    if (isCat(l)) { t.value = l.name; say('info', 'Pos. ' + pos + ' · Descripción: viene del catálogo; no se modifica'); return; }
                    did = setField(l, 'name', v.trim());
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
                if (t.hasAttribute('data-qi-dlead') && st.editable) {
                    if (e.key === 'F4' || e.key === 'Enter' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); e.stopPropagation(); openLeadCal(st.selRow, true); return; }
                    if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); setLeadDate(st.selRow, ''); var dlf = detEl.querySelector('[data-qi-dlead]'); if (dlf) dlf.focus(); return; }
                }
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
                        // delivery_time = texto del catálogo (tooltip, vista y PDF clásicos); delivery_date = fecha de la posición ('Y-m-d' o '').
                        delivery_time: l.lead.trim() ? l.lead.trim() : null,
                        delivery_date: l.kind === 'cargo' ? '' : (l.date || ''),
                        warehouse_id: l.warehouse_id || null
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
                // Almacén de la cabecera (puente con quotes-doc.js): {warehouse_id, warehouse_code} o {warehouseId, warehouseCode}.
                var wid = h.warehouse_id !== undefined ? h.warehouse_id : h.warehouseId;
                if (wid !== undefined) st.whId = wid ? parseInt(wid, 10) || null : null;
                var wc = h.warehouse_code !== undefined ? h.warehouse_code : h.warehouseCode;
                if (wc !== undefined) st.whCode = wc || '';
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
                var map = { product_name: 'name', name: 'name', unit_price: 'price', price: 'price', quantity: 'qty', qty: 'qty', discount_percent: 'disc', disc: 'disc', delivery_time: 'lead', lead: 'lead', delivery_date: 'date', date: 'date', warehouse_id: 'warehouse_id', notes: 'notes', product_sku: 'sku', sku: 'sku', unit: 'unit', category: 'category', kind: 'kind' };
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
                        delivery_date: l.date || '', delivery_date_txt: dTxt(l.date), warehouse_id: l.warehouse_id, situation: (function (s) { return s ? { label: s.label, tone: s.tone, tip: s.tip } : null; })(situationOf(l)),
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
        // Alias del contrato (window.QuoteItems.setHeader({warehouse_id, warehouse_code})): la última rejilla montada.
        window.QuoteItems = api;
        render();
        return api;
    }

    window.QuotesItems = { mount: mount, version: '2026-12-13' };
})();
