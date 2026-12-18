/*
 * Requisiciones v2 (antes Pedidos) — Vista general («Índice de requisiciones»), VentasCRM-sales-orders.dc.html.
 * Sin Crear ni Editar (se generan desde una cotización aceptada). «Aprobar (n)» (POST urls.approve {ids}) aprueba las que
 * están en Revisión y omite el resto; «Crear Orden de Compra» (#ff6213) aparece con UNA sola fila Aprobada seleccionada.
 * Adapta la Vista general de Cotizaciones v2 (quotes-list.js) con SAP.Grid: indicadores (solo si el servidor
 * manda kpis), «Mostrar» con «Otro…», barra de la hoja (detalle, orden, filtro por columna o campo —Buscar,
 * Estado—, Σ, columnas, variantes fijas del diseño + guardadas (sap_grid_layouts, grid=orders-v2), Excel, imprimir, acciones de la fila), chips «Filtros:»,
 * pie con paginación, acciones en lote y menú de fila.
 * Eliminar del diseño = «Cancelar requisición»: no se borra; pasa a Cancelada con motivo (POST urls.status).
 * Config: window.QV2_ORDERS_LIST = {urls:{data, show, status, approve, purchaseOrder, f4, layouts?, tableExport?}, can:{edit, purchase},
 * statuses:[{key,label,tone}], kpis?, query?}.
 * Expone window.SAP_LIST = { grid, reload(), selectedIds(), clearSelection(), rowById(id) }.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-orders-list]');
    if (!root || !window.SAP || !SAP.Grid) return;
    var cfg = window.QV2_ORDERS_LIST || {};
    var can = cfg.can || {};
    var urls = cfg.urls || {};
    var $ = function (sel, ctx) { return (ctx || root).querySelector(sel); };
    var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function fetchJson(url, opts) { return SAP.fetchJson(url, opts); }
    var intf = new Intl.NumberFormat('es-MX');
    var money2 = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function money(v, cur) { return (cur && cur !== 'MXN' ? cur + ' ' : '$') + money2.format(+v || 0); }
    function plural(n, one, many) { return intf.format(n) + ' ' + (n === 1 ? one : many); }
    function action(id) { document.dispatchEvent(new CustomEvent('sap:action', { detail: { id: id, menuId: null } })); }
    function idUrl(tpl, id) { return String(tpl || '').replace('__ID__', id); }
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }
    function svg(d, size, extra) {
        return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' + (extra || '') + '><path d="' + d + '"></path></svg>';
    }
    var I = {
        x: 'M18 6 6 18M6 6l12 12',
        up: 'm18 15-6-6-6 6',
        down: 'm6 9 6 6 6-6',
        eye: 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        pencil: 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        truck: 'M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2M15 18H9M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14M7 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM17 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z',
        ban: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM4.9 4.9l14.2 14.2',
        check: 'M20 6 9 17l-5-5',
        cart: 'M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4ZM3 6h18M16 10a4 4 0 0 1-8 0',
        kpi: 'M3 3v16a2 2 0 0 0 2 2h16M7 14l4-4 3 3 5-6',
        empty: 'm13.5 8.5-5 5M8.5 8.5l5 5M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        reset: 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5'
    };

    // ── Catálogos ─────────────────────────────────────────────────────────
    var STATUS = {};
    (cfg.statuses || []).forEach(function (s) { STATUS[s.key] = s; });
    if (!STATUS.borrador) STATUS.borrador = { key: 'borrador', label: 'Borrador', tone: 'neu' };
    var TONE_COLOR = { ok: '#15803d', bad: '#b91c1c', warn: '#a16207', info: '#1d4ed8', neu: '#374151', brand: '#c2410c' };
    /** Fechas DD/MM/AAAA (como todo Ventas y CRM). */
    function fmtDate(v) {
        if (window.SAP && SAP.date && SAP.date.format) return SAP.date.format(v, { time: false });
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v || ''));
        return m ? m[3] + '/' + m[2] + '/' + m[1] : String(v || '');
    }

    /** Filtros de campo del diseño (Buscar, Estado). */
    var FIELDS = [
        { k: 'q', l: 'Buscar', search: true, ph: 'Buscar por folio o cliente…' },
        { k: 'status', l: 'Estado', all: 'Todos los estados', opts: (cfg.statuses || []).map(function (s) { return [s.key, s.label]; }) }
    ];
    var QUERY_KEYS = ['q', 'status', 'kpi', 'period'];
    function field(k) { return FIELDS.filter(function (f) { return f.k === k; })[0]; }
    function fieldText(f, v) {
        if (f.search) return f.l + ' contiene «' + v + '»';
        var o = (f.opts || []).filter(function (x) { return String(x[0]) === String(v); })[0];
        return f.l + ': ' + (o ? o[1] : v);
    }
    var KPI_NAMES = { total: 'Total', por_entregar: 'Por entregar', atrasados: 'Atrasadas', pendiente: 'En revisión', aprobado: 'Aprobadas', en_orden_compra: 'En orden de compra', parcialmente_entregado: 'Entregas parciales' };
    var KPI_TONE = { por_entregar: 'info', atrasados: 'bad' };
    // Indicadores del diseño (en este orden): En revisión · Aprobadas · En orden de compra · Entregas parciales.
    var KPI_SHOW = ['pendiente', 'aprobado', 'en_orden_compra', 'parcialmente_entregado', 'atrasados', 'total'];
    function kpiLabel(k) { return KPI_NAMES[k] || (STATUS[k] ? STATUS[k].label : String(k).replace(/_/g, ' ')); }

    // ── Columnas de la hoja (del diseño: Folio, Cliente, Cotización, Productos, Total —oculta—, Estado, Orden de compra, Fecha) ──
    // Ordenables y filtrables solo las que el servidor atiende (ListController: SORTABLE y cf[...]).
    var columns = [
        { key: 'order_number', label: 'Folio', title: 'Folio', type: 'text', frozen: true, link: true, width: 130, sortable: true, filterable: true },
        { key: 'customer', label: 'Cliente', title: 'Cliente', type: 'text', width: 220, filterable: true },
        { key: 'quote', label: 'Cotización', title: 'Cotización de origen', type: 'text', width: 130, filterable: true },
        { key: 'lines', label: 'Productos', title: 'Productos (partidas)', type: 'int', sum: true, width: 90 },
        { key: 'total', label: 'Total', title: 'Total', type: 'money', sum: true, width: 130, visible: false },
        {
            key: 'status', label: 'Estado', title: 'Estado', type: 'enum', width: 170, sortable: true, filterable: true, labelKey: 'status_label',
            options: Object.keys(STATUS).map(function (k) { return { value: k, label: STATUS[k].label }; })
        },
        { key: 'purchase_order', label: 'Orden de compra', title: 'Orden de compra (proveedor)', type: 'text', width: 140, filterable: true },
        { key: 'created_at', label: 'Fecha', title: 'Fecha de la requisición', type: 'date', width: 104, sortable: true },
        // Columnas extra (ocultas; se muestran en «Elegir columnas»)
        { key: 'progress_pct', label: 'Avance', title: 'Avance de entrega (%)', type: 'int', width: 120, visible: false },
        { key: 'qty_ordered', label: 'Requerido', title: 'Cantidad requerida', type: 'int', sum: true, width: 90, visible: false },
        { key: 'qty_delivered', label: 'Entregado', title: 'Cantidad entregada', type: 'int', sum: true, width: 96, visible: false },
        { key: 'qty_pending', label: 'Pendiente', title: 'Cantidad pendiente', type: 'int', sum: true, width: 96, visible: false },
        { key: 'delivery_date', label: 'Entrega', title: 'Fecha de entrega', type: 'date', width: 104, sortable: true, visible: false },
        { key: 'po_number', label: 'OC cliente', title: 'Orden de compra del cliente', type: 'text', width: 130, filterable: true, visible: false },
        { key: 'warehouse_code', label: 'Almacén', title: 'Almacén', type: 'text', width: 100, visible: false },
        { key: 'created_by', label: 'Elaboró', title: 'Elaboró', type: 'text', width: 140, sortable: true, filterable: true, visible: false }
    ];

    // ── Grid ───────────────────────────────────────────────────────────────
    var grid = new SAP.Grid($('[data-grid]'), {
        columns: columns,
        dataUrl: urls.data,
        perPage: cfg.perPageDefault || 20,
        canEdit: false,
        initialActiveKey: 'customer',
        query: initialQuery(),
        onLink: function (row) { go(row.url); },
        onStatus: function (m, t) { status(m, t); },
        onData: function (d) { renderFooter(d); renderKpis(d.kpis); syncUrl(); syncRqActions(); },
        onCheck: function (ids) { renderBatch(ids); renderToolTips(); syncRqActions(); },
        onSelectionInfo: function (txt) { $('[data-sel-info]').textContent = txt; renderToolTips(); syncRqActions(); },
        onFiltersChange: function () { renderChips(); },
        onLayoutChange: function () { markVariantDirty(); syncAlvPressed(); },
        onContextMenu: function (row, x, y) { openRowMenu(row, x, y); },
        emptyHtml: emptyHtml
    });
    grid.table.setAttribute('aria-label', 'Hoja de Requisiciones: flechas para moverte, Shift para seleccionar un rango, clic en el folio o doble clic en la fila abre la requisición');

    /*
     * La hoja compartida pinta texto plano: aquí se aplanan las filas (cliente, cotización, estado «borrador» si
     * is_draft) antes de pintar y, después, se visten las celdas (chip de Estado, fechas «08 dic 2026», importes
     * con $ y la moneda, barra de avance).
     */
    var baseRender = grid.render;
    grid.render = function () {
        this.rows.forEach(prepRow);
        baseRender.apply(this, arguments);
        decorate();
    };
    function prepRow(r) {
        if (r._ol) return;
        r._ol = true;
        r.sku = r.order_number; // la rejilla compartida muestra row.sku en la barra de estado
        // customer:{id,name} y quote:{id,number} → texto en la celda (el objeto queda en customer_ref / quote_ref).
        r.customer_ref = r.customer && typeof r.customer === 'object' ? r.customer : null;
        r.quote_ref = r.quote && typeof r.quote === 'object' ? r.quote : null;
        r.customer = r.customer_ref ? (r.customer_ref.name || '') : (r.customer || '');
        r.po_ref = r.purchase_order && typeof r.purchase_order === 'object' ? r.purchase_order : null;
        r.purchase_order = r.po_ref ? (r.po_ref.number || '') + (r.po_ref.count > 1 ? ' +' + (r.po_ref.count - 1) : '') : (r.purchase_order || '');
        r.quote = r.quote_ref ? (r.quote_ref.number || '') : (r.quote || '');
        r.customer_name = r.customer;
        // El servidor ya manda el estado mostrado (borrador si is_draft); por si no, se deriva aquí.
        if (r.is_draft && r.status !== 'cancelado' && r.status !== 'borrador') { r.status = 'borrador'; r.status_label = STATUS.borrador.label; r.status_tone = STATUS.borrador.tone; }
        r.name = r.order_number;
        r.url = idUrl(urls.show, r.id);
    }
    function statusOf(row) {
        var key = row.status;
        var st = STATUS[key];
        return { key: key, label: (st && st.label) || row.status_label || key || '—', tone: (st && st.tone) || row.status_tone || 'neu' };
    }
    function decorate() {
        var cols = grid.visibleColumns();
        var idx = {};
        cols.forEach(function (c, i) { idx[c.key] = i; });
        $$('tr[data-ri]', grid.tbody).forEach(function (tr) {
            var row = grid.rows[+tr.getAttribute('data-ri')];
            if (!row) return;
            var cell = function (k) { return idx[k] === undefined ? null : tr.querySelector('td[data-ci="' + idx[k] + '"]'); };
            var span = function (td) { return td ? td.querySelector(':scope > span:not(.sap-grid__chg), :scope > a') : null; };

            ['order_number', 'quote', 'purchase_order'].forEach(function (k) { var t = cell(k); if (t) t.classList.add('sap-grid__mono'); });
            var tpo = cell('purchase_order'), spo = span(tpo);
            if (spo && !row.po_ref) spo.textContent = '—';

            var td = cell('status');
            var s = span(td);
            if (s) {
                var st = statusOf(row);
                s.className = 'ol-chip ol-chip--' + st.tone;
                s.innerHTML = '<span class="ol-chip__dot"></span>' + esc(st.label);
                if (st.key === 'cancelado' && row.cancel_reason && !td.title) td.title = 'Motivo: ' + row.cancel_reason;
            }
            ['created_at', 'delivery_date'].forEach(function (k) {
                var t = cell(k), sp = span(t);
                if (sp) sp.textContent = fmtDate(grid.cellValue(row, grid.col(k)));
            });
            td = cell('total');
            s = span(td);
            if (s && s.textContent) {
                s.textContent = '$' + s.textContent;
                if (row.currency && row.currency !== 'MXN') {
                    s.insertAdjacentHTML('afterbegin', '<span class="ol-cur">' + esc(row.currency) + '</span>');
                    if (!td.title) td.title = 'Requisición en ' + row.currency + ': ' + money(row.total, row.currency);
                }
            }
            td = cell('progress_pct');
            s = span(td);
            if (s && row.progress_pct != null) {
                var p = Math.max(0, Math.min(100, Math.round(+row.progress_pct || 0)));
                s.className = 'ol-prog';
                s.innerHTML = '<span class="ol-prog__bar"><span class="ol-prog__fill' + (p >= 100 ? ' is-done' : '') + '" style="width:' + p + '%"></span></span><span class="ol-prog__n">' + p + ' %</span>';
                if (!td.title) td.title = 'Entregado ' + intf.format(+row.qty_delivered || 0) + ' de ' + intf.format(+row.qty_ordered || 0) + ' · pendiente ' + intf.format(+row.qty_pending || 0);
            }
            td = cell('qty_pending');
            if (td && +row.qty_pending > 0 && row.status !== 'cancelado') td.classList.add('ol-pending');
        });
    }

    window.SAP_LIST = {
        grid: grid,
        reload: function () { return grid.reload(); },
        selectedIds: function () { return grid.checkedIds(); },
        clearSelection: function () { grid.setChecked([]); },
        rowById: function (id) { return grid.rowById(id); }
    };

    function go(url) { if (!url) return; if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }
    function initialQuery() {
        var q = {};
        var src = cfg.query || {};
        QUERY_KEYS.forEach(function (k) { if (src[k] !== undefined && src[k] !== null && src[k] !== '') q[k] = src[k]; });
        return q;
    }

    // Doble clic en una fila = Ver (la hoja no edita en celda). El borde de ancho conserva su doble clic.
    grid.el.addEventListener('dblclick', function (e) {
        if (e.target.closest('[data-resize]')) return;
        var tr = e.target.closest('tr[data-ri]');
        if (!tr) return;
        e.stopPropagation();
        e.preventDefault();
        var row = grid.rows[+tr.getAttribute('data-ri')];
        if (row) go(row.url);
    }, true);

    // ── Indicadores (solo si el servidor manda kpis) ──────────────────────
    var kpiBox = $('[data-kpis]');
    function kpiValue(v) { return v && typeof v === 'object' ? (+v.value || +v.count || 0) : (+v || 0); }
    function renderKpis(k) {
        if (!k || typeof k !== 'object' || !Object.keys(k).length) { kpiBox.hidden = true; return; }
        var keys = KPI_SHOW.filter(function (id) { return k[id] !== undefined; });
        if (!keys.length) keys = Object.keys(k);
        kpiBox.innerHTML = keys.map(function (id) {
            var v = kpiValue(k[id]);
            var lbl = (k[id] && typeof k[id] === 'object' && k[id].label) || kpiLabel(id);
            var tone = KPI_TONE[id] || (STATUS[id] ? STATUS[id].tone : 'neu');
            var color = TONE_COLOR[tone] || TONE_COLOR.neu;
            return '<button type="button" class="pl-kpi ol-kpi" data-kpi="' + esc(id) + '" aria-pressed="false" title="' + esc(lbl + ': ' + intf.format(v)) + '">' +
                svg(I.kpi, 13, ' style="color:' + color + '"') +
                '<span class="pl-kpi__l">' + esc(String(lbl).toUpperCase()) + '</span>' +
                '<span class="pl-kpi__v" style="color:' + color + '">' + intf.format(v) + '</span></button>';
        }).join('');
        kpiBox.hidden = false;
        syncKpiPressed();
    }
    function kpiActive() { return grid.query.kpi || grid.query.status || ''; }
    function syncKpiPressed() {
        var on = kpiActive();
        $$('[data-kpi]').forEach(function (c) { c.setAttribute('aria-pressed', c.getAttribute('data-kpi') === on ? 'true' : 'false'); });
    }
    kpiBox.addEventListener('click', function (e) {
        var chip = e.target.closest('[data-kpi]');
        if (!chip) return;
        var kind = chip.getAttribute('data-kpi');
        if (kind === 'total') { clearAll(); return; }
        var on = kpiActive() !== kind;
        // Un indicador de estado aplica el filtro Estado; uno que no es estado va como «kpi» al servidor.
        var patch = STATUS[kind] ? { status: on ? kind : null, kpi: null } : { kpi: on ? kind : null, status: null };
        grid.setQuery(patch).then(function () {
            syncKpiPressed(); renderChips();
            status(on ? 'Filtro rápido: ' + kpiLabel(kind).toLowerCase() + ' · ' + plural(grid.total, 'requisición', 'requisiciones') : 'Filtro rápido quitado', 'info');
        });
        markVariantDirty();
    });

    // ── «Mostrar:» filas por página (con «Otro…») ─────────────────────────
    var perSel = $('[data-per-page]');
    if (window.SAP && window.SAP.perPageDefault) window.SAP.perPageDefault(perSel, cfg);
    var otherBox = $('[data-per-other]');
    var otherIn = $('[data-per-other-n]');
    function ensurePerOption(n) {
        if (!perSel.querySelector('option[value="' + n + '"]')) {
            var o = document.createElement('option'); o.value = String(n); o.textContent = String(n);
            var before = $$('option', perSel).filter(function (x) { return /^\d+$/.test(x.value) && +x.value > n; })[0] || perSel.querySelector('option[value="all"]');
            perSel.insertBefore(o, before);
        }
    }
    function setPer(n) {
        otherBox.hidden = true;
        if (n === 'all') { perSel.value = 'all'; grid.setPerPage(1000); status('Mostrando todas las filas con scroll en la hoja (hasta 1,000)', 'info'); }
        else { ensurePerOption(n); perSel.value = String(n); grid.setPerPage(n); status('Mostrando ' + plural(n, 'fila', 'filas') + ' por página', 'info'); }
        markVariantDirty();
    }
    perSel.addEventListener('change', function () {
        var v = perSel.value;
        if (v === 'other') { otherBox.hidden = false; otherIn.value = String(grid.perPage); otherIn.focus(); otherIn.select(); return; }
        setPer(v === 'all' ? 'all' : parseInt(v, 10));
    });
    function applyOther() {
        var n = parseInt(String(otherIn.value).trim(), 10);
        if (!(n >= 1)) { status('Escribe un número entero mayor que 0 · Esc cancela', 'warn'); otherIn.focus(); return; }
        setPer(Math.min(n, 1000));
    }
    function cancelOther() { otherBox.hidden = true; perSel.value = grid.perPage >= 1000 ? 'all' : String(grid.perPage); }
    $('[data-per-other-apply]').addEventListener('click', applyOther);
    otherIn.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); applyOther(); }
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); cancelOther(); }
    });

    /** La URL refleja la búsqueda y los filtros para recargar o compartir. */
    function syncUrl() {
        if (!window.history || !history.replaceState) return;
        var p = new URLSearchParams();
        QUERY_KEYS.forEach(function (k) {
            var v = grid.query[k];
            if (v !== undefined && v !== null && v !== '') p.set(k, v);
        });
        var qs = p.toString();
        var url = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
        if (url !== window.location.pathname + window.location.search + window.location.hash) history.replaceState(history.state, '', url);
    }

    // ── Variantes: las fijas del diseño + las guardadas por el usuario (sap_grid_layouts, grid=orders-v2) ──
    var BUILTIN = [
        { id: '', name: 'Estándar', d: 'Todas las requisiciones', q: {} },
        { id: 'b:en-revision', name: 'En revisión', d: 'Por aprobar (Aprobar (n) en lote)', q: { status: 'pendiente' } },
        { id: 'b:aprobadas', name: 'Aprobadas', d: 'Listas para crear la orden de compra', q: { status: 'aprobado' } },
        { id: 'b:en-oc', name: 'En orden de compra', d: 'Con orden de compra, sin entregas', q: { status: 'en_orden_compra' } },
        { id: 'b:parciales', name: 'Entregas parciales', d: 'Falta material por entregar', q: { status: 'parcialmente_entregado' } }
    ];
    var GRID = 'orders-v2';
    var layouts = [];
    var currentVariant = '';
    var variantDirty = false;
    function layoutsUrl(id) { return urls.layouts + (id ? '/' + id : '') + '?grid=' + encodeURIComponent(GRID); }
    function loadLayouts(selectId) {
        if (!urls.layouts) return Promise.resolve(layouts);
        return fetchJson(layoutsUrl()).then(function (res) {
            layouts = (res.ok && res.data && res.data.layouts) || [];
            if (selectId !== undefined) currentVariant = selectId ? String(selectId) : '';
            return layouts;
        });
    }
    function savedLayout(id) { return layouts.filter(function (x) { return String(x.id) === String(id); })[0]; }
    function variantName() {
        var b = BUILTIN.filter(function (x) { return x.id === currentVariant; })[0];
        if (b) return b.name;
        var l = savedLayout(currentVariant);
        return l ? l.name : 'Estándar';
    }
    function applyVariant(id) {
        currentVariant = id ? String(id) : '';
        var b = BUILTIN.filter(function (x) { return x.id === currentVariant; })[0];
        var l = b ? null : savedLayout(currentVariant);
        if (!b && !l) { b = BUILTIN[0]; currentVariant = ''; }
        var conf = l ? l.config : null;
        grid.query = Object.assign({}, b ? b.q : ((conf && conf.query) || {}));
        var per = conf && conf.perPage ? conf.perPage : (cfg.perPageDefault || 20);
        if (+per >= 1000) perSel.value = 'all'; else { ensurePerOption(+per); perSel.value = String(per); }
        variantDirty = false;
        syncStatusMeta();
        var p = grid.applyLayout(conf);
        syncAlvPressed(); syncKpiPressed(); renderChips();
        if (b && b.id) status('Variante «' + b.name + '»: ' + b.d.toLowerCase(), 'info');
        else if (l) status('Variante «' + l.name + '» aplicada', 'info');
        return p;
    }
    function markVariantDirty() { if (!variantDirty) { variantDirty = true; syncStatusMeta(); } }

    // ── Barra de la hoja (ALV) ────────────────────────────────────────────
    function alvBtn(id) { return $('[data-alv="' + id + '"]'); }
    function hasFieldFilters() { return FIELDS.some(function (f) { return grid.query[f.k]; }); }
    function syncAlvPressed() {
        alvBtn('filter').setAttribute('aria-pressed', filterPop || Object.keys(grid.filters).length || hasFieldFilters() ? 'true' : 'false');
        alvBtn('sums').setAttribute('aria-pressed', grid.sums.length ? 'true' : 'false');
    }
    function renderToolTips() {
        var col = grid.activeColumn(), row = grid.activeRow();
        var colName = col ? '«' + (col.title || col.label) + '»' : 'la columna activa';
        var setTip = function (id, txt) { var b = alvBtn(id); if (b) b.querySelector('[data-tip-d]').textContent = txt; };
        setTip('sort-asc', 'Orden ascendente por ' + colName);
        setTip('sort-desc', 'Orden descendente por ' + colName);
        setTip('sums', 'Σ Total: suma ' + (col && col.sum ? colName : 'la columna activa (Productos, Total, Requerido, Entregado, Pendiente)'));
        var nf = Object.keys(grid.filters).length + FIELDS.filter(function (f) { return grid.query[f.k]; }).length;
        setTip('filter', 'Filtro por columna o campo' + (nf ? ' (' + nf + ' activo' + (nf > 1 ? 's' : '') + ')' : ''));
        $('[data-detail-tip]').textContent = row ? 'Abre la ficha de «' + row.order_number + '». También: clic en la liga de la columna clave o Enter.' : 'Elige una fila para abrir su requisición. También: clic en el folio.';
        alvBtn('detail').setAttribute('aria-label', 'Detalle: abrir la requisición ' + (row ? row.order_number : 'de la fila activa'));
    }

    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-alv]');
        if (!b) return;
        var cmd = b.getAttribute('data-alv');
        var col = grid.activeColumn();
        switch (cmd) {
            case 'detail':
                var row = grid.activeRow();
                if (!row) { status('Elige una celda o una fila para ver su detalle.', 'warn'); return; }
                go(row.url); return;
            case 'sort-asc': case 'sort-desc':
                if (!col || !col.sortable) { status('Elige una celda de la columna que quieres ordenar.', 'warn'); return; }
                grid.sortBy(col.key, cmd === 'sort-asc' ? 'asc' : 'desc'); markVariantDirty(); return;
            case 'filter': toggleFilterPop(); return;
            case 'sums':
                if (grid.sums.length && (!col || !col.sum)) { grid.sums = []; grid.render(); grid.layoutChanged(); status('Se quitó el total', 'info'); syncAlvPressed(); return; }
                if (!col || !col.sum) {
                    var target = grid.visibleColumns().filter(function (c) { return c.sum; })[0];
                    if (!target) { status('Σ Total: muestra una columna numérica (Productos, Total, Pendiente…).', 'warn'); return; }
                    var ci = grid.visibleColumns().indexOf(target);
                    if (grid.active) grid.active.c = ci; else grid.active = { r: 0, c: ci };
                    grid.anchor = { r: grid.active.r, c: ci };
                }
                grid.toggleSum(); syncAlvPressed(); return;
            case 'columns': openColumnsDialog(); return;
            case 'save-layout': openSaveLayoutDialog(); return;
            case 'excel': exportSheet(); return;
            case 'print': window.print(); return;
            case 'row-actions':
                var r = grid.activeRow();
                if (!r) { status('Elige una fila para ver sus acciones.', 'warn'); return; }
                var rect = b.getBoundingClientRect();
                openRowMenu(r, rect.left, rect.bottom + 4);
                return;
            case 'clear-filters': grid.clearFilters(); markVariantDirty(); return;
            case 'clear-all': clearAll(); return;
            case 'reset': resetAll(); return;
        }
    });

    // Filtro por columna o campo: ventana flotante bajo el botón (como el diseño).
    var filterPop = null;
    function closeFilterPop() {
        if (!filterPop) return;
        filterPop.remove(); filterPop = null;
        alvBtn('filter').classList.remove('is-popover-open');
        syncAlvPressed();
        document.removeEventListener('mousedown', outsidePop, true);
    }
    function outsidePop(e) { if (filterPop && !filterPop.contains(e.target) && !alvBtn('filter').contains(e.target)) closeFilterPop(); }
    function toggleFilterPop(firstKey) {
        if (filterPop) { closeFilterPop(); return; }
        var cols = grid.visibleColumns().filter(function (c) { return c.filterable; });
        var col = grid.activeColumn();
        var first = firstKey || (col && col.filterable ? 'c:' + col.key : 'f:status');
        filterPop = document.createElement('div');
        filterPop.className = 'pl-pop ol-pop';
        filterPop.setAttribute('role', 'dialog');
        filterPop.setAttribute('aria-label', 'Filtro por columna');
        filterPop.innerHTML = '<span class="pl-pop__t">Filtro por columna</span>' +
            '<label>Columna o campo<select data-f4-select class="pl-fld" data-f-col>' +
            '<optgroup label="Campos">' + FIELDS.map(function (f) {
                return '<option value="f:' + f.k + '"' + ('f:' + f.k === first ? ' selected' : '') + '>' + esc(f.l + (f.search ? ' (folio, cliente o cotización)' : '')) + '</option>';
            }).join('') + '</optgroup><optgroup label="Columnas de la hoja">' + cols.map(function (c) {
                return '<option value="c:' + c.key + '"' + ('c:' + c.key === first ? ' selected' : '') + '>' + esc(c.title || c.label) + '</option>';
            }).join('') + '</optgroup></select></label>' +
            '<label data-f-box></label>' +
            '<div class="pl-pop__btns"><button type="button" class="pl-btn2" data-f-clear>Quitar filtro</button><button type="button" class="pl-btnp" data-f-apply>Aplicar</button></div>';
        $('[data-filter-wrap]').appendChild(filterPop);
        alvBtn('filter').classList.add('is-popover-open');
        syncAlvPressed();
        var colSel = filterPop.querySelector('[data-f-col]');
        var target = function () {
            var v = colSel.value;
            return v.indexOf('f:') === 0 ? { f: field(v.slice(2)) } : { c: grid.col(v.slice(2)) };
        };
        var draw = function () {
            var t = target();
            var box = filterPop.querySelector('[data-f-box]');
            if (t.f) {
                var cur = grid.query[t.f.k] || '';
                if (t.f.search) {
                    box.innerHTML = 'Contiene el texto<input type="text" data-f-input value="' + esc(cur) + '" placeholder="' + esc(t.f.ph) + '" autocomplete="off">';
                } else {
                    box.innerHTML = 'Es igual a<select data-f4-select data-f-input><option value="">' + esc(t.f.all) + '</option>' + t.f.opts.map(function (o) {
                        return '<option value="' + esc(o[0]) + '"' + (String(cur) === String(o[0]) ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
                    }).join('') + '</select>';
                }
            } else {
                var c = t.c, cv = grid.filters[c.key] || '';
                var num = c.type === 'money' || c.type === 'int';
                var hint = num ? 'Valor (número, >, <, >=, <= o rango a..b)' : c.type === 'enum' ? 'Estado (texto)' : c.type === 'date' ? 'Fecha (AAAA-MM-DD o parte)' : 'Contiene el texto';
                var ph = num ? 'Ej. >100000 o 5..20' : c.type === 'date' ? 'Ej. 2026-12' : c.key === 'order_number' ? 'Ej. PED-2026' : c.key === 'quote' ? 'Ej. COT-2026' : 'Ej. Lácteos';
                box.innerHTML = esc(hint) + '<input type="text" data-f-input value="' + esc(cv) + '" placeholder="' + esc(ph) + '" autocomplete="off">';
            }
            setTimeout(function () { var i = box.querySelector('[data-f-input]'); if (i) i.focus(); }, 0);
        };
        colSel.addEventListener('change', draw);
        draw();
        var apply = function () {
            var t = target();
            var val = String(filterPop.querySelector('[data-f-input]').value || '').trim();
            if (t.f) {
                closeFilterPop();
                var patch = {}; patch[t.f.k] = val || null;
                if (val && t.f.k === 'status') patch.kpi = null;
                grid.setQuery(patch).then(function () {
                    syncKpiPressed(); renderChips();
                    status(val ? 'Filtro «' + t.f.l + '»: ' + plural(grid.total, 'requisición', 'requisiciones') : 'Filtro «' + t.f.l + '» quitado', val && !grid.total ? 'warn' : (val ? 'ok' : 'info'));
                });
                markVariantDirty();
                return;
            }
            var c = t.c;
            if (val && (c.type === 'money' || c.type === 'int') && !/^(>=|<=|>|<)?\s*-?[\d,.$]+$|^-?[\d.]+\s*\.\.\s*-?[\d.]+$/.test(val)) {
                status('Filtro no válido para «' + (c.title || c.label) + '». Usa >, <, >=, <= o un rango a..b.', 'bad');
                return;
            }
            closeFilterPop();
            grid.setFilter(c.key, val).then(function () {
                status(val ? 'Filtro en ' + (c.title || c.label) + ': ' + plural(grid.total, 'fila', 'filas') : 'Filtro de ' + (c.title || c.label) + ' quitado', val && !grid.total ? 'warn' : (val ? 'ok' : 'info'));
            });
            markVariantDirty();
        };
        filterPop.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.matches('[data-f-input]')) { e.preventDefault(); apply(); }
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeFilterPop(); alvBtn('filter').focus(); }
        });
        filterPop.querySelector('[data-f-apply]').addEventListener('click', apply);
        filterPop.querySelector('[data-f-clear]').addEventListener('click', function () {
            var t = target();
            closeFilterPop();
            if (t.f) { var p = {}; p[t.f.k] = null; grid.setQuery(p).then(function () { syncKpiPressed(); renderChips(); }); status('Filtro «' + t.f.l + '» quitado', 'info'); }
            else { grid.setFilter(t.c.key, null); status('Filtro de ' + (t.c.title || t.c.label) + ' quitado', 'info'); }
            markVariantDirty();
        });
        document.addEventListener('mousedown', outsidePop, true);
    }

    var XS = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + I.x + '"></path></svg>';
    function renderChips() {
        var box = $('[data-chips]');
        var chips = [];
        if (grid.query.kpi) chips.push(['kpi', 'Indicador: ' + kpiLabel(grid.query.kpi).toLowerCase()]);
        FIELDS.forEach(function (f) { if (grid.query[f.k]) chips.push(['f:' + f.k, fieldText(f, grid.query[f.k])]); });
        Object.keys(grid.filters || {}).forEach(function (k) { var c = grid.col(k); chips.push(['cf:' + k, (c ? (c.title || c.label) : k) + ': ' + grid.filters[k]]); });
        if (!chips.length) { box.hidden = true; box.innerHTML = ''; syncAlvPressed(); return; }
        box.hidden = false;
        box.innerHTML = '<span class="pl-chips__l">Filtros:</span>' + chips.map(function (c) {
            return '<span class="pl-chip">' + esc(c[1]) + '<button type="button" data-chip-remove="' + esc(c[0]) + '" aria-label="Quitar filtro ' + esc(c[1]) + '">' + XS + '</button></span>';
        }).join('') + '<button type="button" class="pl-crumb pl-chips__clear" data-alv="clear-all">Quitar todos</button>';
        syncAlvPressed();
        renderToolTips();
    }
    root.addEventListener('click', function (e) {
        var x = e.target.closest('[data-chip-remove]');
        if (!x) return;
        var k = x.getAttribute('data-chip-remove');
        if (k === 'kpi') { grid.setQuery({ kpi: null }).then(function () { syncKpiPressed(); renderChips(); }); }
        else if (k.indexOf('f:') === 0) { var p = {}; p[k.slice(2)] = null; grid.setQuery(p).then(function () { syncKpiPressed(); renderChips(); }); }
        else grid.setFilter(k.slice(3), null);
        markVariantDirty();
    });
    function clearAll() {
        grid.filters = {};
        grid.setQuery({ q: null, status: null, kpi: null }).then(function () { syncKpiPressed(); renderChips(); });
        status('Se quitaron todos los filtros', 'info');
    }
    function resetAll() {
        applyVariant(currentVariant).then(function () { status('Se restableció la variante «' + variantName() + '»', 'info'); });
    }

    function emptyHtml() {
        var hasCol = Object.keys(grid.filters).length > 0;
        var other = hasFieldFilters() || !!grid.query.kpi;
        if (!hasCol && !other) return 'Aún no hay requisiciones. Se generan al aceptar una cotización.';
        if (hasCol && !other) return 'Ninguna fila cumple los filtros de columna. <button type="button" class="pl-btn2" data-alv="clear-filters">Quitar filtros de columna</button>';
        var why = [];
        if (grid.query.kpi) why.push(kpiLabel(grid.query.kpi).toLowerCase());
        FIELDS.forEach(function (f) { if (grid.query[f.k]) why.push(fieldText(f, grid.query[f.k]).toLowerCase()); });
        Object.keys(grid.filters).forEach(function (k) { why.push(k + ': ' + grid.filters[k]); });
        return '<div class="pl-noresults"><span class="pl-noresults__ic">' + svg(I.empty, 30, ' stroke-width="1.8"') + '</span>' +
            '<h3>Sin resultados con estos filtros</h3>' +
            '<p>Ninguna requisición cumple con ' + esc(why.join(', ')) + '. Quita algún filtro o vuelve a la variante.</p>' +
            '<div class="pl-noresults__btns"><button type="button" class="pl-btn2" data-alv="clear-all">Quitar todos los filtros</button>' +
            '<button type="button" class="pl-btnp" data-alv="reset">' + svg(I.reset, 15) + ' Restablecer</button></div></div>';
    }

    // ── Paginación y pie ──────────────────────────────────────────────────
    function renderFooter(d) {
        var per = grid.perPage;
        var total = d.total != null ? d.total : (d.rows || []).length;
        var page = d.page || 1, last = d.last_page || 1;
        var from = total ? (page - 1) * per + 1 : 0;
        var to = Math.min(total, page * per);
        var multiPg = last > 1;
        var t = d.totals || {};
        $('[data-pager]').hidden = !total || !multiPg;
        $('[data-page-info]').textContent = total ? 'Filas ' + intf.format(from) + '–' + intf.format(to) + ' de ' + intf.format(total) : 'Sin filas';
        var pageInput = $('[data-page]');
        pageInput.value = page;
        pageInput.max = last;
        $('[data-last-page]').textContent = last;
        $('[data-pg="first"]').disabled = $('[data-pg="prev"]').disabled = page <= 1;
        $('[data-pg="next"]').disabled = $('[data-pg="last"]').disabled = page >= last;
        $('[data-pg-hint]').textContent = multiPg ? 'Total del pie: de la página mostrada · ↓ en la última fila pasa a la siguiente página' : '';
        $('[data-foot-rows]').textContent = plural(grid.rows.length, 'fila', 'filas') + ' de ' + intf.format(total);
        $('[data-foot-system]').textContent = d.system_total != null ? 'de ' + intf.format(d.system_total) + ' en el sistema' : '';
        // totals.total del servidor = suma de la página mostrada (puede mezclar monedas); si no viene, se suma aquí (solo MXN).
        var tot = t.total_mxn != null ? t.total_mxn : t.total;
        if (tot == null) { tot = 0; grid.rows.forEach(function (r) { if (!r.currency || r.currency === 'MXN') tot += +r.total || 0; }); }
        $$('[data-tot-lbl]').forEach(function (x) { x.textContent = multiPg ? 'de la página' : 'total'; });
        $('[data-foot-total]').textContent = money(tot);
        renderToolTips();
        syncShell(d);
    }
    function syncShell(d) {
        if (SAP.stb && SAP.stb.setPositions) {
            var pp = grid.perPage || 1, items = [];
            var last = d.last_page || 1, total = d.total || 0;
            for (var i = 1; i <= last && i <= 200; i++) items.push({ n: i, t: 'Filas ' + intf.format((i - 1) * pp + 1) + '–' + intf.format(Math.min(total, i * pp)) });
            SAP.stb.setPositions(total ? {
                cur: d.page || 1, total: last, unit: 'página', items: items,
                title: 'Índice de páginas de la hoja', prevTip: 'Página anterior', nextTip: 'Página siguiente',
                go: function (n) { grid.goPage(n); }
            } : null);
        }
        syncStatusMeta();
    }
    if (SAP.statusHint) SAP.statusHint('Hoja (Excel) · clic en una celda; Shift+clic o Shift+flechas seleccionan un rango; doble clic abre la requisición');
    function syncStatusMeta() {
        if (SAP.statusMeta) SAP.statusMeta('Hoja · Variante «' + variantName() + '»' + (variantDirty ? ' (modificada)' : ''));
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-pg]');
        if (!b || b.disabled) return;
        var to = { first: 1, prev: grid.page - 1, next: grid.page + 1, last: grid.lastPage }[b.getAttribute('data-pg')];
        grid.goPage(to);
    });
    var pageIn = $('[data-page]');
    pageIn.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); grid.goPage(parseInt(pageIn.value, 10) || 1); } });
    pageIn.addEventListener('change', function () { grid.goPage(parseInt(pageIn.value, 10) || 1); });

    // ── Acciones en lote (2 o más filas) ──────────────────────────────────
    var batch = $('[data-batch]');
    function renderBatch(ids) {
        batch.hidden = ids.length < 2;
        $('[data-batch-n]').textContent = plural(ids.length, 'seleccionado', 'seleccionados');
    }
    batch.addEventListener('click', function (e) {
        var b = e.target.closest('[data-batch-act]');
        if (!b) return;
        switch (b.getAttribute('data-batch-act')) {
            case 'cancel': openCancel(grid.checkedIds()); break;
            case 'clear': grid.setChecked([]); status('Selección quitada', 'info'); break;
        }
    });

    // ── Cancelar requisición (= «Eliminar» del diseño) ─────────────────────────
    function isCancelled(r) { return !!r && r.status === 'cancelado'; }
    function openCancel(ids) {
        if (!can.edit) { status('Tu rol no puede cancelar requisiciones.', 'warn'); return; }
        if (!urls.status) { status('Cancelar requisición: falta la ruta de cambio de estado.', 'bad'); return; }
        var rows = (ids || []).map(function (id) { return grid.rowById(id); }).filter(Boolean);
        if (!rows.length) { status('Elige una o más requisiciones para cancelar.', 'warn'); return; }
        var ok = rows.filter(function (r) { return !isCancelled(r); });
        var skip = rows.filter(isCancelled);
        if (!ok.length) { status(rows.length === 1 ? '«' + rows[0].order_number + '» ya está cancelada.' : 'Las requisiciones elegidas ya están canceladas.', 'warn'); return; }
        var many = ok.length > 1;
        var withDeliveries = ok.filter(function (r) { return +r.qty_delivered > 0; });
        var wrap = document.createElement('div');
        wrap.className = 'ol-cancel';
        wrap.innerHTML =
            '<p class="ol-cancel__lead">' + (many
                ? plural(ok.length, 'requisición pasará', 'requisiciones pasarán') + ' a <b>Cancelada</b>.'
                : 'La requisición <b class="ol-mono">' + esc(ok[0].order_number) + '</b>' + (ok[0].customer_name ? ' de ' + esc(ok[0].customer_name) : '') + ' pasará a <b>Cancelada</b>.') + '</p>' +
            (many ? '<ul class="ol-cancel__list">' + ok.map(function (r) {
                var st = statusOf(r);
                return '<li><span class="ol-mono">' + esc(r.order_number) + '</span><span class="ol-cancel__cust">' + esc(r.customer_name || '—') + '</span><span class="ol-chip ol-chip--' + st.tone + '"><span class="ol-chip__dot"></span>' + esc(st.label) + '</span></li>';
            }).join('') + '</ul>' : '') +
            '<ul class="ol-cancel__notes">' +
            '<li>Una requisición no se borra: queda en la lista como «Cancelada» y conserva su historial.</li>' +
            (withDeliveries.length ? '<li class="is-warn">' + (many ? plural(withDeliveries.length, 'requisición tiene', 'requisiciones tienen') + ' entregas registradas' : 'Tiene entregas registradas') + ': no se revierten ni regresan al inventario.</li>' : '') +
            '<li>Si hay una cuenta por cobrar ligada, sigue abierta y se cancela en Finanzas.</li>' +
            '</ul>' +
            (skip.length ? '<p class="ol-cancel__skip">Se omiten ' + plural(skip.length, 'requisición ya cancelada', 'requisiciones ya canceladas') + ': ' + esc(skip.map(function (r) { return r.order_number; }).join(', ')) + '.</p>' : '') +
            '<label class="ol-cancel__lbl" for="ol-cancel-reason">Motivo de la cancelación <span aria-hidden="true">*</span></label>' +
            '<textarea id="ol-cancel-reason" class="sap-input ol-cancel__reason" rows="3" maxlength="500" required autofocus placeholder="Ej. El cliente canceló la compra"></textarea>' +
            '<span class="ol-cancel__err" role="alert" data-c-err hidden></span>';
        var reason = wrap.querySelector('textarea');
        var err = wrap.querySelector('[data-c-err]');
        var h = SAP.dialog.open({ closeOnBackdrop: false,
            title: many ? 'Cancelar ' + plural(ok.length, 'requisición', 'requisiciones') : 'Cancelar requisición',
            content: wrap, width: 560, layer: 'confirm', className: 'ol-cancel-dlg',
            buttons: [
                { id: 'no', label: 'No cancelar' },
                { id: 'ok', label: many ? 'Cancelar ' + plural(ok.length, 'requisición', 'requisiciones') : 'Cancelar requisición', primary: true, danger: true, disabled: true, onClick: function () { return run(); } }
            ]
        });
        reason.addEventListener('input', function () { h.buttons.ok.disabled = !reason.value.trim(); err.hidden = true; });
        function run() {
            var why = reason.value.trim();
            if (!why) { err.textContent = 'Escribe el motivo de la cancelación.'; err.hidden = false; reason.focus(); return false; }
            var done = 0, fail = [];
            var chain = Promise.resolve();
            ok.forEach(function (r) {
                chain = chain.then(function () {
                    return fetchJson(idUrl(urls.status, r.id), { method: 'POST', body: { status: 'cancelado', reason: why } }).then(function (res) {
                        if (res.ok && (!res.data || res.data.ok !== false)) { done++; return; }
                        var d = res.data || {};
                        var msg = d.errors ? d.errors[Object.keys(d.errors)[0]][0] : (d.message || 'error ' + res.status);
                        fail.push(r.order_number + ': ' + msg);
                    });
                });
            });
            return chain.then(function () {
                if (!done) {
                    err.textContent = 'No se canceló: ' + fail.join(' · ');
                    err.hidden = false;
                    return false;
                }
                status(plural(done, 'requisición cancelada', 'requisiciones canceladas') + (fail.length ? ' · ' + fail.length + ' con error: ' + fail.join(' · ') : ''), fail.length ? 'warn' : 'ok');
                grid.setChecked([]);
                grid.reload();
                return true;
            });
        }
    }

    // ── Aprobar (n) y Crear Orden de Compra ───────────────────────────────
    /** Fila Aprobada para «Crear Orden de Compra»: exactamente una seleccionada (o la activa si no hay casillas). */
    function poRow() {
        if (!grid) return null;
        var ids = targetRows();
        if (ids.length !== 1) return null;
        var r = grid.rowById(ids[0]);
        return r && r.status === 'aprobado' ? r : null;
    }
    function actionBtns(id) { return Array.prototype.slice.call(document.querySelectorAll('[data-sap-action="' + id + '"]')); }
    function syncRqActions() {
        if (!grid) return;
        // Aprobar (n): n = requisiciones en Revisión entre las marcadas (o la fila activa); sin ninguna, deshabilitado.
        var n = targetRows().filter(function (id) { var r = grid.rowById(id); return r && r.status === 'pendiente'; }).length;
        actionBtns('rq-approve').forEach(function (b) {
            var lbl = b.querySelector('.sap-btn__label');
            if (lbl) lbl.textContent = n ? 'Aprobar (' + n + ')' : 'Aprobar';
            b.title = n ? '' : 'Marca requisiciones en Revisión para aprobarlas';
            b.setAttribute('aria-label', lbl ? lbl.textContent : 'Aprobar');
        });
        if (SAP.actions) SAP.actions.setEnabled('rq-approve', !!can.edit && n > 0);
        var show = !!(can.purchase && urls.purchaseOrder && poRow());
        actionBtns('rq-po').forEach(function (b) { b.hidden = !show; b.classList.add('ol-po-btn'); });
        if (SAP.actions) SAP.actions.setEnabled('rq-po', show);
        if (window.SAP_ORDERS_FIT) window.SAP_ORDERS_FIT();
    }
    /** Confirmación del diseño «Aprobar en lote»: folio, cliente, estado actual y resultado; Enter aprueba. */
    function openApprove(ids) {
        if (!can.edit) { status('Tu rol no puede aprobar requisiciones.', 'warn'); return; }
        if (!urls.approve) { status('Aprobar: falta la ruta.', 'bad'); return; }
        var rows = (ids || []).map(function (id) { return grid.rowById(id); }).filter(Boolean);
        if (!rows.length) { status('Aprobar: marca una o varias requisiciones (casillas o Mayús+clic) y apruébalas de un clic', 'warn'); return; }
        var ok = rows.filter(function (r) { return r.status === 'pendiente'; });
        var skip = rows.filter(function (r) { return r.status !== 'pendiente'; });
        var res = function (r) { return r.status === 'pendiente' ? '<b class="ol-res ol-res--ok">Se aprueba</b>' : '<span class="ol-res">Se omite · ' + esc(r.status === 'aprobado' ? 'ya aprobada' : statusOf(r).label.toLowerCase()) + '</span>'; };
        var wrap = document.createElement('div');
        wrap.className = 'ol-cancel ol-approve';
        wrap.innerHTML = '<p class="ol-cancel__lead">' + (ok.length
            ? plural(ok.length, 'requisición pasa', 'requisiciones pasan') + ' de <b>Revisión</b> a <b>Aprobada</b>' + (skip.length ? '; ' + plural(skip.length, 'se omite', 'se omiten') + ' porque no está' + (skip.length > 1 ? 'n' : '') + ' en Revisión.' : '.')
            : 'Ninguna de las elegidas está en Revisión: no hay nada que aprobar.') + '</p>' +
            '<div class="ol-apr" role="table" aria-label="Requisiciones a aprobar"><div class="ol-apr__hd" role="row"><span>Folio</span><span>Cliente</span><span>Estado actual</span><span>Resultado</span></div>' +
            rows.map(function (r) {
                var st = statusOf(r);
                return '<div class="ol-apr__row" role="row"><span class="ol-mono">' + esc(r.order_number) + '</span><span class="ol-cancel__cust">' + esc(r.customer_name || '—') + '</span>' +
                    '<span><span class="ol-chip ol-chip--' + st.tone + '"><span class="ol-chip__dot"></span>' + esc(st.label) + '</span></span><span>' + res(r) + '</span></div>';
            }).join('') + '</div>' +
            '<span class="ol-cancel__err" role="alert" data-a-err hidden></span>' +
            '<span class="ol-apr__hint">Enter aprueba · Esc cancela</span>';
        var err = wrap.querySelector('[data-a-err]');
        var h = SAP.dialog.open({
            title: rows.length === 1 ? 'Aprobar requisición' : 'Aprobar ' + plural(rows.length, 'requisición', 'requisiciones'),
            content: wrap, width: 620, layer: 'confirm', className: 'ol-cancel-dlg',
            buttons: [
                { id: 'no', label: 'Cancelar' },
                { id: 'ok', label: ok.length ? 'Aprobar' + (ok.length > 1 ? ' ' + ok.length : '') : 'Aprobar', primary: true, disabled: !ok.length, onClick: function () { return run(); } }
            ]
        });
        wrap.addEventListener('keydown', function (e) { if (e.key === 'Enter' && h.buttons.ok && !h.buttons.ok.disabled) { e.preventDefault(); h.buttons.ok.click(); } });
        setTimeout(function () { if (h.buttons.ok && !h.buttons.ok.disabled) h.buttons.ok.focus(); }, 30);
        function run() {
            return fetchJson(urls.approve, { method: 'POST', body: { ids: rows.map(function (r) { return r.id; }) } }).then(function (r) {
                var d = r.data || {};
                if (!r.ok || d.ok === false) {
                    err.textContent = (d.errors && d.errors[Object.keys(d.errors)[0]][0]) || d.message || 'No se aprobó.';
                    err.hidden = false;
                    return false;
                }
                status(d.message || 'Aprobadas', d.tone || 'ok', { timeout: 8000 });
                grid.setChecked([]);
                grid.reload().then(syncRqActions);
                return true;
            }, function () { err.textContent = 'Sin conexión: no se aprobó.'; err.hidden = false; return false; });
        }
    }

    // ── Menú de la fila (clic derecho o «Acciones de la fila») ─────────────
    var rowMenu = null;
    function closeRowMenu() { if (rowMenu) { rowMenu.remove(); rowMenu = null; document.removeEventListener('mousedown', outsideRowMenu, true); } }
    function outsideRowMenu(e) { if (rowMenu && !rowMenu.contains(e.target)) closeRowMenu(); }
    function openRowMenu(row, x, y) {
        closeRowMenu();
        var n = grid.checkedIds().length;
        var many = n > 1;
        var cancelled = isCancelled(row);
        var item = function (k, icon, label, extra, dis) { return '<button type="button" role="menuitem" class="pl-mi' + (extra || '') + '" data-rm="' + k + '"' + (dis ? ' disabled title="' + esc(dis) + '"' : '') + '>' + svg(icon) + ' ' + esc(label) + '</button>'; };
        rowMenu = document.createElement('div');
        rowMenu.className = 'pl-menu pl-menu--row';
        rowMenu.setAttribute('role', 'menu');
        rowMenu.setAttribute('aria-label', 'Acciones de ' + row.order_number);
        rowMenu.innerHTML =
            '<a role="menuitem" class="pl-mi" href="' + esc(row.url) + '" data-rm="view">' + svg(I.eye) + ' Ver</a>' +
            (can.edit ? item('approve', I.check, many ? 'Aprobar (' + n + ')' : 'Aprobar', '', !many && row.status !== 'pendiente' ? 'Solo una requisición en Revisión' : '') : '') +
            (can.purchase && urls.purchaseOrder ? item('po', I.cart, 'Crear Orden de Compra', '', many || row.status !== 'aprobado' ? 'Solo con una requisición Aprobada' : '') : '') +
            (can.edit ? item('cancel', I.ban, many ? 'Cancelar ' + plural(n, 'requisición', 'requisiciones') : 'Cancelar requisición', ' pl-mi--danger', !many && cancelled ? 'Ya está cancelada' : '') : '');
        document.body.appendChild(rowMenu);
        var w = rowMenu.offsetWidth, h = rowMenu.offsetHeight;
        rowMenu.style.left = Math.max(8, Math.min(x, window.innerWidth - w - 8)) + 'px';
        rowMenu.style.top = (y + h > window.innerHeight - 8 ? Math.max(8, y - h) : y) + 'px';
        rowMenu.addEventListener('click', function (e) {
            var it = e.target.closest('[data-rm]');
            if (!it || it.disabled) return;
            var k = it.getAttribute('data-rm');
            if (k === 'view') { if (!e.ctrlKey && !e.metaKey) { e.preventDefault(); go(it.getAttribute('href')); } closeRowMenu(); return; }
            closeRowMenu();
            if (k === 'approve') openApprove(many ? grid.checkedIds() : [row.id]);
            if (k === 'po') go(idUrl(urls.purchaseOrder, row.id));
            if (k === 'cancel') openCancel(many ? grid.checkedIds() : [row.id]);
        });
        rowMenu.addEventListener('keydown', function (e) {
            var items = $$('.pl-mi:not([disabled])', rowMenu), i = items.indexOf(document.activeElement);
            if (e.key === 'Escape') { e.preventDefault(); closeRowMenu(); grid.focusEl.focus(); }
            if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
        });
        rowMenu.querySelector('.pl-mi').focus();
        document.addEventListener('mousedown', outsideRowMenu, true);
    }
    grid.focusEl.addEventListener('keydown', function (e) {
        if ((e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) && grid.activeRow()) {
            e.preventDefault();
            var td = grid.tbody.querySelector('tr[data-ri="' + grid.active.r + '"] td[data-ci="' + grid.active.c + '"]');
            var r = td ? td.getBoundingClientRect() : { left: 100, bottom: 100 };
            openRowMenu(grid.activeRow(), r.left, r.bottom);
        }
    });

    // ── Diálogos propios (estilo del diseño) ──────────────────────────────
    function modal(o) {
        var prev = document.activeElement;
        var back = document.createElement('div');
        back.className = 'pl-modal';
        back.style.paddingTop = (o.top || 120) + 'px';
        var dlg = document.createElement('section');
        dlg.className = 'pl-dlg';
        dlg.setAttribute('role', 'dialog');
        dlg.setAttribute('aria-modal', 'true');
        dlg.setAttribute('aria-labelledby', o.labelId);
        dlg.style.width = o.width + 'px';
        dlg.innerHTML = o.html;
        back.appendChild(dlg);
        document.body.appendChild(back);
        var h = { el: dlg, close: function () { back.remove(); document.removeEventListener('keydown', onKey, true); if (prev && prev.focus) prev.focus(); } };
        function onKey(e) {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); h.close(); return; }
            if (e.key === 'Tab') {
                var f = $$('button:not([disabled]),input:not([disabled]),select:not([disabled]),a[href]', dlg).filter(function (x) { return x.offsetParent !== null; });
                if (!f.length) return;
                if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
                else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
            }
        }
        document.addEventListener('keydown', onKey, true);
        back.addEventListener('mousedown', function (e) { if (e.target === back) h.close(); });
        dlg.addEventListener('click', function (e) { if (e.target.closest('[data-dlg-close]')) h.close(); });
        setTimeout(function () { var f = dlg.querySelector('[autofocus]') || dlg.querySelector('input,select,button'); if (f) f.focus(); }, 0);
        return h;
    }

    // Elegir columnas y variante
    function openColumnsDialog() {
        var h = modal({
            labelId: 'ol-shc-t', width: 580, top: 120,
            html: '<div class="pl-dlg__head"><div class="pl-dlg__titles"><h2 id="ol-shc-t" class="pl-dlg__title">Elegir columnas y layout</h2>' +
                '<span class="pl-dlg__sub">Folio es la columna clave: siempre visible y fija a la izquierda.</span></div>' +
                '<button type="button" class="pl-dlg__x" data-dlg-close aria-label="Cerrar elegir columnas">' + svg(I.x, 18) + '</button></div>' +
                '<div class="pl-cols__bar"><label>Variante <select data-f4-select data-c-lay></select></label><span class="pl-cols__count" data-c-count></span></div>' +
                '<ul class="pl-cols" data-c-list></ul>' +
                '<div class="pl-dlg__foot pl-dlg__foot--split"><div><button type="button" class="pl-btn2 pl-btn2--lg" data-c-reset>Restablecer layout</button>' +
                (urls.layouts ? '<button type="button" class="pl-btn2 pl-btn2--lg" data-c-save>Guardar como variante…</button>' : '') + '</div>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-dlg-close>Listo</button></div>'
        });
        var el = h.el;
        var laySel = el.querySelector('[data-c-lay]');
        if (window.SAP && window.SAP.layoutDefault) window.SAP.layoutDefault(laySel, { layouts: function () { return layouts; }, url: function (id) { return layoutsUrl(id); } });
        function drawLay() {
            laySel.innerHTML = '<optgroup label="Variantes del sistema">' + BUILTIN.map(function (b) { return '<option value="' + b.id + '" title="' + esc(b.d) + '">' + esc(b.name) + '</option>'; }).join('') + '</optgroup>' +
                (layouts.length ? '<optgroup label="Mis variantes">' + layouts.map(function (l) {
                    return '<option value="' + l.id + '">' + esc(l.name) + (l.is_default ? ' (predeterminada)' : '') + '</option>';
                }).join('') + '</optgroup>' : '');
            laySel.value = currentVariant;
            laySel.classList.toggle('is-dirty', variantDirty);
            laySel.title = variantDirty ? 'La variante tiene cambios (columnas, orden o filtros)' : '';
        }
        function draw() {
            var cols = grid.allColumns;
            var nKey = cols.filter(function (c) { return c.frozen; }).length;
            el.querySelector('[data-c-count]').textContent = 'COLUMNAS · ' + cols.filter(function (c) { return c.visible; }).length + ' de ' + cols.length + ' visibles';
            el.querySelector('[data-c-list]').innerHTML = cols.map(function (c, i) {
                var name = c.title || c.label;
                return '<li><label><input type="checkbox" data-c-vis="' + c.key + '"' + (c.visible ? ' checked' : '') + (c.frozen ? ' disabled' : '') + '>' +
                    '<span style="font-weight:' + (c.frozen ? '700' : '400') + '">' + esc(name) + '</span>' + (c.frozen ? '<span class="pl-cols__key">Clave · fija</span>' : '') + '</label>' +
                    '<span class="pl-cols__w">' + grid.width(c) + ' px</span>' +
                    '<button type="button" class="pl-cols__mv" data-c-up="' + c.key + '" aria-label="Subir ' + esc(name) + '"' + (c.frozen || i <= nKey ? ' disabled' : '') + '>' + svg(I.up, 15) + '</button>' +
                    '<button type="button" class="pl-cols__mv" data-c-down="' + c.key + '" aria-label="Bajar ' + esc(name) + '"' + (c.frozen || i === cols.length - 1 ? ' disabled' : '') + '>' + svg(I.down, 15) + '</button></li>';
            }).join('');
            drawLay();
        }
        draw();
        laySel.addEventListener('change', function () { applyVariant(laySel.value).then(draw); });
        el.addEventListener('change', function (e) {
            var k = e.target.getAttribute('data-c-vis');
            if (!k) return;
            var c = grid.col(k);
            c.visible = e.target.checked;
            if (!grid.visibleColumns().length) { c.visible = true; e.target.checked = true; return; }
            grid.render(); grid.reportSelection(); markVariantDirty(); draw();
        });
        el.addEventListener('click', function (e) {
            var up = e.target.closest('[data-c-up]'), down = e.target.closest('[data-c-down]');
            if (up) { grid.moveColumn(up.getAttribute('data-c-up'), -1); draw(); }
            if (down) { grid.moveColumn(down.getAttribute('data-c-down'), 1); draw(); }
            if (e.target.closest('[data-c-reset]')) { applyVariant(currentVariant).then(draw); status('Layout restablecido', 'info'); }
            if (e.target.closest('[data-c-save]')) { h.close(); openSaveLayoutDialog(); }
        });
    }

    function laySummary() {
        var s = grid.layoutSnapshot();
        var sc = s.sort && s.sort.col ? grid.col(s.sort.col) : null;
        var nf = Object.keys(s.filters || {}).length + FIELDS.filter(function (f) { return grid.query[f.k]; }).length + (grid.query.kpi ? 1 : 0);
        return plural(grid.visibleColumns().length, 'columna visible', 'columnas visibles') + ' y su orden, anchos' + (sc ? ', orden por ' + (sc.title || sc.label).toLowerCase() : '') +
            (nf ? ', ' + plural(nf, 'filtro', 'filtros') : '') + (s.sums && s.sums.length ? ', Σ total' : '') +
            ', ' + (+s.perPage >= 1000 ? 'todas las filas' : s.perPage + ' filas por página');
    }

    // Guardar layout como variante (mismo flujo que Cotizaciones v2; se guarda por usuario en la hoja orders-v2)
    function openSaveLayoutDialog() {
        if (!urls.layouts) { status('Guardar variante: falta la ruta de layouts.', 'bad'); return; }
        var cur = savedLayout(currentVariant);
        var h = modal({
            labelId: 'ol-sl-t', width: 460, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="ol-sl-t" class="pl-dlg__title">Guardar layout como variante</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>Nombre de la variante</span>' +
                '<input class="pl-in" type="text" maxlength="60" data-l-name autofocus placeholder="Ej. Mis pendientes" value="' + esc(cur ? cur.name : '') + '"></label>' +
                '<label class="pl-chk"><input type="checkbox" data-l-default' + (cur && cur.is_default ? ' checked' : '') + '> Usar como predeterminada al abrir Requisiciones</label>' +
                '<p class="pl-note">Se guarda: ' + esc(laySummary()) + '. Si ya tienes una variante con ese nombre, se reemplaza.</p><span class="pl-err" data-l-error hidden></span></div>' +
                '<div class="pl-dlg__foot">' + (cur ? '<button type="button" class="pl-btn2 pl-btn2--lg pl-btn2--danger" data-l-del>Borrar «' + esc(cur.name) + '»</button>' : '') +
                '<button type="button" class="pl-btn2 pl-btn2--lg" data-dlg-close>Cancelar</button>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-l-save>Guardar variante</button></div>'
        });
        var el = h.el;
        var name = el.querySelector('[data-l-name]');
        var saveBtn = el.querySelector('[data-l-save]');
        var err = el.querySelector('[data-l-error]');
        var sync = function () { saveBtn.disabled = !name.value.trim(); };
        name.addEventListener('input', sync); sync();
        var save = function () {
            var n = name.value.trim();
            if (!n) { err.textContent = 'Escribe un nombre para la variante.'; err.hidden = false; return; }
            var conf = grid.layoutSnapshot();
            conf.query = {};
            QUERY_KEYS.forEach(function (k) { if (grid.query[k]) conf.query[k] = grid.query[k]; });
            var body = { grid: GRID, name: n, is_default: el.querySelector('[data-l-default]').checked, config: conf };
            var same = layouts.filter(function (l) { return l.name.toLowerCase() === n.toLowerCase(); })[0];
            var req = same ? fetchJson(layoutsUrl(same.id), { method: 'PUT', body: body }) : fetchJson(layoutsUrl(), { method: 'POST', body: body });
            saveBtn.disabled = true;
            req.then(function (res) {
                if (!res.ok) {
                    var errs = res.data && res.data.errors;
                    err.textContent = errs ? errs[Object.keys(errs)[0]][0] : ((res.data && res.data.message) || 'No se guardó la variante.');
                    err.hidden = false; saveBtn.disabled = false;
                    return;
                }
                var id = same ? same.id : res.data.id;
                h.close();
                loadLayouts(id).then(function () { currentVariant = String(id); variantDirty = false; syncStatusMeta(); });
                status('Variante «' + n + '» guardada en tus variantes de Requisiciones', 'ok');
            });
        };
        name.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
        saveBtn.addEventListener('click', save);
        var del = el.querySelector('[data-l-del]');
        if (del) del.addEventListener('click', function () {
            del.disabled = true;
            fetchJson(layoutsUrl(cur.id), { method: 'DELETE' }).then(function (res) {
                if (!res.ok) { err.textContent = (res.data && res.data.message) || 'No se borró la variante.'; err.hidden = false; del.disabled = false; return; }
                h.close();
                loadLayouts('').then(function () { applyVariant(''); });
                status('Variante «' + cur.name + '» borrada', 'info');
            });
        });
    }

    // Buscar (acción «Buscar» de la barra)
    function openSearch() {
        var cur = grid.query.q || '';
        var h = modal({
            labelId: 'ol-bs-t', width: 460, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="ol-bs-t" class="pl-dlg__title">Buscar requisiciones</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>Folio, cliente o cotización</span>' +
                '<input class="pl-in" type="search" data-s-q autofocus autocomplete="off" placeholder="Buscar por folio, cliente o cotización…" value="' + esc(cur) + '"></label>' +
                '<p class="pl-note">Busca en todas las requisiciones; se suma a los demás filtros activos.</p></div>' +
                '<div class="pl-dlg__foot"><button type="button" class="pl-btn2 pl-btn2--lg" data-dlg-close>Cancelar</button>' +
                (cur ? '<button type="button" class="pl-btn2 pl-btn2--lg" data-s-clear>Quitar búsqueda</button>' : '') +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-s-go>Buscar</button></div>'
        });
        var q = h.el.querySelector('[data-s-q]');
        var run = function (t) {
            h.close();
            grid.setQuery({ q: t || null }).then(function () {
                renderChips();
                if (t) status(grid.total ? plural(grid.total, 'requisición encontrada', 'requisiciones encontradas') : 'Sin resultados con estos filtros', grid.total ? 'ok' : 'warn');
            });
        };
        q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); run(q.value.trim()); } });
        h.el.querySelector('[data-s-go]').addEventListener('click', function () { run(q.value.trim()); });
        var cl = h.el.querySelector('[data-s-clear]');
        if (cl) cl.addEventListener('click', function () { run(''); });
    }

    /** Exportar a Excel (.xlsx) con el layout actual: filas cargadas y columnas visibles (ruta compartida admin.sap.table-export). */
    function exportSheet() {
        var cols = grid.visibleColumns();
        var rows = grid.rows.map(function (r) {
            return cols.map(function (c) {
                var v = grid.cellValue(r, c);
                if (c.key === 'total') return v == null ? '' : String(v);
                if (c.key === 'status') return statusOf(r).label;
                if (c.type === 'date') return fmtDate(v);
                return grid.display(r, c, v);
            });
        });
        if (!urls.tableExport) {
            var blob = new Blob([grid.toCsv()], { type: 'text/csv;charset=utf-8' });
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob); a.download = 'requisiciones_hoja.csv';
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
            status('Hoja descargada (.csv): filas de esta página con las columnas visibles.', 'ok');
            return;
        }
        var f = document.createElement('form');
        f.method = 'POST'; f.action = urls.tableExport; f.style.display = 'none';
        var add = function (n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
        add('_token', csrf());
        add('title', 'Requisiciones hoja');
        add('payload', JSON.stringify({ columns: cols.map(function (c) { return c.title || c.label; }), rows: rows }));
        document.body.appendChild(f); f.submit(); f.remove();
        status('Exportando a Excel: ' + plural(rows.length, 'fila', 'filas') + ' con el layout actual.', 'ok');
    }

    // ── Acciones de la barra SAP ──────────────────────────────────────────
    function targetRows() {
        var ids = grid.checkedIds();
        if (!ids.length && grid.activeRow()) ids = [grid.activeRow().id];
        return ids;
    }
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        var ids = targetRows();
        var one = ids.length === 1 ? grid.rowById(ids[0]) : null;
        switch (id) {
            case 'view': if (one) go(one.url); else status('Elige una sola fila para ver la requisición.', 'warn'); break;
            case 'rq-approve': openApprove(ids); break;
            case 'rq-po': {
                var apr = poRow();
                if (apr) { status('Abriendo «Crear orden de compra» con ' + apr.order_number, 'info'); go(idUrl(urls.purchaseOrder, apr.id)); }
                else status('Crear Orden de Compra: selecciona una sola requisición Aprobada.', 'warn');
                break;
            }
            case 'delete': openCancel(ids); break;
            case 'search': openSearch(); break;
            case 'refresh': grid.reload().then(function () { status('Datos actualizados · ' + (SAP.util ? SAP.util.hhmm() : ''), 'ok'); }); break;
            case 'print': window.print(); break;
        }
    });

    // ── Arranque ──────────────────────────────────────────────────────────
    syncAlvPressed();
    syncKpiPressed();
    renderChips();
    renderKpis(cfg.kpis);
    syncStatusMeta();
    if (!urls.data) { status('Requisiciones: falta la ruta de datos de la hoja.', 'bad'); return; }
    // Variante predeterminada del usuario (si la hay y la URL no trae filtros); si falla la carga, la hoja abre en Estándar.
    loadLayouts().then(function (ls) {
        var def = ls.filter(function (l) { return l.is_default; })[0];
        if (def && !Object.keys(grid.query).length) return applyVariant(def.id);
        return grid.load();
    }, function () { return grid.load(); });
})();
