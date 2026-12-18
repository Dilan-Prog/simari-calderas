/*
 * Cotizaciones v2 — Vista general («Índice de cotizaciones»), portada de VentasCRM-quotes.dc.html.
 * Conecta la página con SAP.Grid: indicadores clicables (Enviadas, Aceptadas, Vencidas, Seguimiento
 * pendiente, Total), «Mostrar» con «Otro…», barra de la hoja (detalle, orden, filtro por columna o campo
 * —Buscar, Estado, Fecha, Elaboró, Seguimiento—, Σ, columnas y variantes, guardar layout, Excel, imprimir,
 * acciones de la fila), chips «Filtros:», pie con paginación y total MXN, acciones en lote (marcar enviada
 * o vencida, PDF .zip, dar seguimiento, eliminar), menú de fila y acciones de la barra SAP.
 * Expone window.SAP_LIST = { grid, reload(), selectedIds(), clearSelection(), rowById(id) } para
 * quotes-delete.js.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-quotes-list]');
    if (!root || !window.SAP || !SAP.Grid) return;
    var cfg = JSON.parse(root.getAttribute('data-config'));
    var perms = cfg.perms || {};
    var urls = cfg.urls || {};
    var $ = function (sel, ctx) { return (ctx || root).querySelector(sel); };
    var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function fetchJson(url, opts) { return SAP.fetchJson(url, opts); }
    var intf = new Intl.NumberFormat('es-MX');
    var money2 = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function mxn(v) { return '$' + money2.format(+v || 0); }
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
        copy: 'M10 8h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2ZM4 16a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2',
        pdf: 'M12 15V3M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5',
        mail: 'M22 7l-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z',
        phone: 'M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z',
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        empty: 'm13.5 8.5-5 5M8.5 8.5l5 5M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        reset: 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5'
    };

    // ── Catálogos ─────────────────────────────────────────────────────────
    var STATUS = {};
    (cfg.statuses || []).forEach(function (s) { STATUS[s.value] = s; });
    var FOLLOW = { pending: ['Pendiente', 'warn'], today: ['Hoy', 'brand'], ok: ['Al día', 'ok'], none: ['—', 'neu'] };
    // Fechas visibles DD/MM/AAAA (+ « HH:MM» si el valor trae hora distinta de 00:00).
    /** Fechas: capa compartida SAP.date (DD/MM/AAAA y hora si la trae); el respaldo solo corre sin sap-datepicker.js. */
    function fmtDate(v) {
        if (window.SAP && SAP.date && SAP.date.format) { var t = String(v || ''); return SAP.date.format(t, /[T ]00:00(:00)?/.test(t) ? { time: false } : undefined); }
        var m = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/.exec(String(v || ''));
        if (!m) return String(v || '');
        return m[3] + '/' + m[2] + '/' + m[1] + (m[4] && (m[4] + m[5]) !== '0000' ? ' ' + m[4] + ':' + m[5] : '');
    }

    /** Filtros de campo (pop-up «Columna o campo», como el diseño). */
    var FIELDS = [
        { k: 'q', l: 'Buscar', search: true, ph: 'Buscar por folio, receptor o empresa…' },
        { k: 'status', l: 'Estado', all: 'Todos los estados', opts: (cfg.statuses || []).map(function (s) { return [s.value, s.label]; }) },
        { k: 'period', l: 'Fecha', all: 'Cualquier fecha', opts: [['today', 'Hoy'], ['7d', 'Últimos 7 días'], ['30d', 'Últimos 30 días'], ['month', 'Este mes']] },
        { k: 'seller', l: 'Elaboró', all: 'Todos los vendedores', opts: (cfg.sellers || []).map(function (s) { return [String(s.id), s.label]; }) },
        { k: 'follow_up', l: 'Seguimiento', all: 'Todo', opts: [['today', 'Toca hoy'], ['pending', 'Pendiente'], ['ok', 'Al día'], ['with_followup', 'Con seguimiento']] }
    ];
    function field(k) { return FIELDS.filter(function (f) { return f.k === k; })[0]; }
    function fieldText(f, v) {
        if (f.search) return f.l + ' contiene «' + v + '»';
        var o = (f.opts || []).filter(function (x) { return String(x[0]) === String(v); })[0];
        return f.l + ': ' + (o ? o[1] : v);
    }

    var KPI_LABEL = { sent: 'enviadas', accepted: 'aceptadas', expired: 'vencidas', followup: 'seguimiento pendiente', total: 'todas las cotizaciones' };

    // ── Columnas de la hoja ───────────────────────────────────────────────
    var canEdit = !!perms.edit;
    var columns = [
        { key: 'quote_number', label: 'Folio', title: 'Folio', type: 'text', frozen: true, link: true, width: 120, sortable: true, filterable: true },
        { key: 'guest_name', label: 'Receptor', title: 'Receptor', type: 'text', required: true, width: 190, sortable: true, filterable: true },
        { key: 'guest_company', label: 'Empresa', title: 'Empresa', type: 'text', width: 200, sortable: true, filterable: true },
        { key: 'total', label: 'Total MXN', title: 'Total (MXN)', type: 'money', sum: true, width: 130, sortable: true, filterable: true },
        {
            key: 'status', label: 'Estado', title: 'Estado', type: 'enum', width: 104, sortable: true, filterable: true, labelKey: 'status_label',
            // Desde la hoja solo se marca Enviada, Rechazada o Validez vencida (Tratada completamente genera el pedido en la cotización).
            options: (cfg.statuses || []).map(function (s) { return { value: s.value, label: s.label, inactive: s.value === 'draft' || s.value === 'accepted' }; })
        },
        { key: 'valid_until', label: 'Válido hasta', title: 'Válido hasta', type: 'date', width: 108, sortable: true, filterable: true },
        { key: 'created_by', label: 'Elaboró', title: 'Elaboró', type: 'text', width: 140, sortable: true, filterable: true },
        {
            key: 'follow_up', label: 'Seguimiento', title: 'Seguimiento', type: 'enum', width: 104,
            options: Object.keys(FOLLOW).map(function (k) { return { value: k, label: FOLLOW[k][0] }; })
        },
        { key: 'created_at', label: 'Fecha', title: 'Fecha de creación', type: 'date', width: 100, sortable: true, filterable: true }
    ];

    // ── Grid ───────────────────────────────────────────────────────────────
    var grid = new SAP.Grid($('[data-grid]'), {
        columns: columns,
        dataUrl: urls.data,
        saveUrl: urls.cells,
        perPage: cfg.perPageDefault || 20,
        canEdit: canEdit,
        initialActiveKey: 'guest_name',
        query: initialQuery(),
        onLink: function (row) { go(row.url); },
        onStatus: function (m, t) { status(m, t); },
        onChange: syncEditState,
        onData: function (d) { renderFooter(d); renderKpis(d.kpis); syncUrl(); if (window.__qlFlowSync) window.__qlFlowSync(true); },
        onCheck: function (ids) { renderBatch(ids); renderToolTips(); if (window.__qlFlowSync) window.__qlFlowSync(); },
        onSelectionInfo: function (txt) { $('[data-sel-info]').textContent = txt; renderToolTips(); },
        onFiltersChange: function () { renderChips(); },
        onLayoutChange: function () { markVariantDirty(); syncAlvPressed(); },
        onContextMenu: function (row, x, y) { openRowMenu(row, x, y); },
        emptyHtml: emptyHtml
    });
    grid.table.setAttribute('aria-label', 'Hoja de Cotizaciones: flechas para moverte, Shift para seleccionar un rango, F2 o doble clic para editar, clic en el folio abre la cotización');

    /*
     * La hoja compartida pinta texto plano: aquí se preparan las filas (nombre, liga, total en MXN) antes de
     * pintar y, después, se visten las celdas del diseño (chips de Estado y Seguimiento, fechas «08 ene 2027»,
     * importes con $ y la moneda original en el título).
     */
    var baseRender = grid.render;
    grid.render = function () {
        this.rows.forEach(prepRow);
        baseRender.apply(this, arguments);
        decorate();
    };
    function prepRow(r) {
        if (r._ql) return;
        r._ql = true;
        r.name = r.quote_number;
        r.sku = r.quote_number;
        r.url = (r.urls && r.urls.show) || idUrl(urls.show, r.id);
        r.total_doc = r.total;
        r.total = r.total_mxn != null ? r.total_mxn : r.total;
    }
    function decorate() {
        var cols = grid.visibleColumns();
        var idx = {};
        cols.forEach(function (c, i) { idx[c.key] = i; });
        $$('tr[data-ri]', grid.tbody).forEach(function (tr) {
            var row = grid.rows[+tr.getAttribute('data-ri')];
            if (!row) return;
            var cell = function (k) { return idx[k] === undefined ? null : tr.querySelector('td[data-ci="' + idx[k] + '"]'); };
            var span = function (td) { return td && !td.classList.contains('is-editing') ? td.querySelector(':scope > span:not(.sap-grid__chg), :scope > a') : null; };

            var td = cell('quote_number');
            if (td) td.classList.add('sap-grid__mono');

            td = cell('status');
            var s = span(td);
            if (s) {
                var st = STATUS[grid.cellValue(row, grid.col('status'))];
                s.className = 'ql-chip ql-chip--' + (st ? st.tone : 'neu');
                s.innerHTML = '<span class="ql-chip__dot"></span>' + esc(st ? st.label : (row.status_label || row.status || '—'));
            }
            td = cell('follow_up');
            s = span(td);
            if (s) {
                var fu = FOLLOW[row.follow_up] || FOLLOW.none;
                s.className = 'ql-chip ql-chip--' + fu[1] + (row.follow_up === 'none' ? ' ql-chip--plain' : '');
                s.textContent = fu[0];
                if (!td.title) td.title = row.follow_up === 'pending' ? 'Enviada sin seguimiento o con tarea vencida' : row.follow_up === 'today' ? 'La tarea de seguimiento vence hoy' : row.follow_up === 'ok' ? 'Seguimiento al día en la Bandeja de leads' : 'Sin seguimiento';
            }
            ['valid_until', 'created_at'].forEach(function (k) {
                var t = cell(k), sp = span(t);
                if (!sp) return;
                sp.textContent = fmtDate(grid.cellValue(row, grid.col(k)));
                if (k === 'valid_until' && row.is_expired && (row.status === 'draft' || row.status === 'sent')) {
                    sp.classList.add('ql-late');
                    if (!t.title) t.title = 'Pasó la vigencia';
                }
            });
            td = cell('total');
            s = span(td);
            if (s && s.textContent) {
                s.textContent = '$' + s.textContent;
                if (row.currency && row.currency !== 'MXN') {
                    s.insertAdjacentHTML('afterbegin', '<span class="ql-cur">' + esc(row.currency) + '</span>');
                    if (!td.title) td.title = 'Documento en ' + row.currency + ': ' + row.currency + ' ' + money2.format(+row.total_doc || 0) + ' · equivale a ' + mxn(row.total) + ' MXN';
                }
            }
        });
    }

    window.SAP_LIST = {
        grid: grid,
        reload: function () { return grid.reload(); },
        selectedIds: function () { return grid.checkedIds(); },
        clearSelection: function () { grid.setChecked([]); },
        rowById: function (id) { return grid.rowById(id); }
    };

    function go(url) { if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }
    function initialQuery() {
        var q = {};
        var src = cfg.query || {};
        ['q', 'status', 'period', 'seller', 'follow_up', 'kpi'].forEach(function (k) { if (src[k] !== undefined && src[k] !== null && src[k] !== '') q[k] = src[k]; });
        return q;
    }

    // ── Estado de edición (Guardar / Descartar / Deshacer / Rehacer) ───────
    function syncEditState() {
        var n = grid.editCount();
        if (SAP.actions) {
            SAP.actions.setEnabled('save', n > 0);
            SAP.actions.setEnabled('discard', n > 0);
            SAP.actions.setEnabled('undo', grid.undoStack.length > 0);
            SAP.actions.setEnabled('redo', grid.redoStack.length > 0);
            SAP.actions.setLabel('save', n > 0 ? plural(n, 'cambio', 'cambios') + ' · Guardar' : 'Guardar');
        }
        if (SAP.dirty) SAP.dirty.set(n > 0);
        $('[data-changes]').hidden = n === 0;
        $('[data-changes-n]').textContent = n ? plural(n, 'cambio', 'cambios') + ' sin guardar' : '';
    }
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return grid.save(); });

    // ── Indicadores (filtros rápidos) ──────────────────────────────────────
    function kpi(id) { return $('[data-kpi="' + id + '"]'); }
    function renderKpis(k) {
        if (!k) return;
        Object.keys(k).forEach(function (id) {
            var b = kpi(id);
            if (!b) return;
            b.querySelector('[data-kpi-v]').textContent = intf.format(k[id] || 0);
            b.title = b.querySelector('.pl-kpi__l').textContent + ': ' + intf.format(k[id] || 0) + ' · ' + b.querySelector('.pl-kpi__s').textContent;
        });
        syncKpiPressed();
    }
    function syncKpiPressed() {
        var on = grid.query.kpi || '';
        $$('[data-kpi]').forEach(function (c) { c.setAttribute('aria-pressed', c.getAttribute('data-kpi') === on ? 'true' : 'false'); });
    }
    $$('[data-kpi]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            var kind = chip.getAttribute('data-kpi');
            if (kind === 'total') { clearAll(); return; }
            var on = grid.query.kpi !== kind;
            // El indicador sustituye a Estado y Seguimiento (en el diseño, el KPI aplica ese filtro).
            grid.setQuery({ kpi: on ? kind : null, status: null, follow_up: null }).then(function () {
                syncKpiPressed(); renderChips();
                status(on ? 'Filtro rápido: ' + KPI_LABEL[kind] + ' · ' + plural(grid.total, 'cotización', 'cotizaciones') : 'Filtro rápido quitado', 'info');
            });
        });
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
        // «Todos» = hasta 1000 filas (tope del servidor) con scroll en la hoja.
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
        ['q', 'status', 'period', 'seller', 'follow_up', 'kpi'].forEach(function (k) {
            var v = grid.query[k];
            if (v !== undefined && v !== null && v !== '') p.set(k, v);
        });
        var qs = p.toString();
        var url = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
        if (url !== window.location.pathname + window.location.search + window.location.hash) history.replaceState(history.state, '', url);
    }

    // ── Variantes (layouts) ───────────────────────────────────────────────
    // Del diseño: Estándar, Enviadas por cerrar, Seguimiento pendiente, Borradores; más las guardadas.
    var BUILTIN = [
        { id: '', name: 'Estándar', d: 'Todas las cotizaciones', q: {} },
        { id: 'b:enviadas', name: 'Enviadas por cerrar', d: 'Esperando respuesta del cliente', q: { status: 'sent' } },
        { id: 'b:seguimiento', name: 'Seguimiento pendiente', d: 'Toca llamar o escribir', q: { kpi: 'followup' } },
        { id: 'b:borradores', name: 'Borradores', d: 'Sin enviar', q: { status: 'draft' } }
    ];
    var layouts = [];
    var currentVariant = '';
    var variantDirty = false;
    function loadLayouts(selectId) {
        return fetchJson(urls.layouts).then(function (res) {
            layouts = (res.ok && res.data && res.data.layouts) || [];
            if (selectId !== undefined) currentVariant = selectId ? String(selectId) : '';
            return layouts;
        });
    }
    function variantName() {
        var b = BUILTIN.filter(function (x) { return x.id === currentVariant; })[0];
        if (b) return b.name;
        var l = layouts.filter(function (x) { return String(x.id) === currentVariant; })[0];
        return l ? l.name : 'Estándar';
    }
    function applyVariant(id) {
        currentVariant = id ? String(id) : '';
        var b = BUILTIN.filter(function (x) { return x.id === currentVariant; })[0];
        var l = b ? null : layouts.filter(function (x) { return String(x.id) === currentVariant; })[0];
        var conf = l ? l.config : null;
        grid.query = Object.assign({}, b ? b.q : ((conf && conf.query) || {}));
        var per = conf && conf.perPage ? conf.perPage : (cfg.perPageDefault || 20);
        if (+per >= 1000) perSel.value = 'all'; else { ensurePerOption(+per); perSel.value = String(per); }
        variantDirty = false;
        syncStatusMeta();
        var p = grid.applyLayout(conf);
        syncAlvPressed(); syncKpiPressed(); renderChips();
        if (b && b.id) status('Variante «' + b.name + '»: ' + b.d.toLowerCase(), 'info');
        else if (l) status('Layout «' + l.name + '» aplicado', 'info');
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
        var nf = Object.keys(grid.filters).length + FIELDS.filter(function (f) { return grid.query[f.k]; }).length;
        setTip('filter', 'Filtro por columna o campo' + (nf ? ' (' + nf + ' activo' + (nf > 1 ? 's' : '') + ')' : ''));
        $('[data-detail-tip]').textContent = row ? 'Abre la cotización «' + row.quote_number + '». También: clic en el folio.' : 'Elige una fila para abrir su cotización. También: clic en el folio.';
        alvBtn('detail').setAttribute('aria-label', 'Detalle: abrir la cotización ' + (row ? row.quote_number : 'de la fila activa'));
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
                if (!grid.sums.length && (!col || col.key !== 'total')) {
                    var ci = grid.visibleColumns().map(function (c) { return c.key; }).indexOf('total');
                    if (ci < 0) { status('Σ Total: muestra la columna Total MXN.', 'warn'); return; }
                    if (grid.active) grid.active.c = ci; else grid.active = { r: 0, c: ci };
                    grid.anchor = { r: grid.active.r, c: ci };
                }
                if (grid.sums.length && (!col || !col.sum)) { grid.sums = []; grid.render(); grid.layoutChanged(); status('Se quitó el total', 'info'); syncAlvPressed(); return; }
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
            case 'help': openHelp(); return;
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
    function toggleFilterPop() {
        if (filterPop) { closeFilterPop(); return; }
        var cols = grid.visibleColumns().filter(function (c) { return c.filterable; });
        var col = grid.activeColumn();
        var first = col && col.filterable ? 'c:' + col.key : 'f:status';
        filterPop = document.createElement('div');
        filterPop.className = 'pl-pop ql-pop';
        filterPop.setAttribute('role', 'dialog');
        filterPop.setAttribute('aria-label', 'Filtro por columna');
        filterPop.innerHTML = '<span class="pl-pop__t">Filtro por columna</span>' +
            '<label>Columna o campo<select data-f4-select class="pl-fld" data-f-col>' +
            '<optgroup label="Campos">' + FIELDS.map(function (f) {
                return '<option value="f:' + f.k + '"' + ('f:' + f.k === first ? ' selected' : '') + '>' + esc(f.l + (f.search ? ' (cualquier campo)' : '')) + '</option>';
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
                var num = c.type === 'money';
                var hint = num ? 'Valor (número, >, <, >=, <= o rango a..b)' : c.type === 'enum' ? 'Estado (texto)' : c.type === 'date' ? 'Fecha (DD/MM/AAAA o parte)' : 'Contiene el texto';
                var ph = num ? 'Ej. >100000 o 50000..200000' : c.type === 'date' ? 'Ej. 2026-12' : c.key === 'quote_number' ? 'Ej. COT-2026' : 'Ej. Lácteos';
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
                if (val && (t.f.k === 'status' || t.f.k === 'follow_up')) patch.kpi = null;
                grid.setQuery(patch).then(function () {
                    syncKpiPressed(); renderChips();
                    status(val ? 'Filtro «' + t.f.l + '»: ' + plural(grid.total, 'cotización', 'cotizaciones') : 'Filtro «' + t.f.l + '» quitado', val && !grid.total ? 'warn' : (val ? 'ok' : 'info'));
                });
                markVariantDirty();
                return;
            }
            var c = t.c;
            if (val && c.type === 'money' && !/^(>=|<=|>|<)?\s*-?[\d,.$]+$|^-?[\d.]+\s*\.\.\s*-?[\d.]+$/.test(val)) {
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
            if (t.f) { var p = {}; p[t.f.k] = null; grid.setQuery(p).then(renderChips); status('Filtro «' + t.f.l + '» quitado', 'info'); }
            else { grid.setFilter(t.c.key, null); status('Filtro de ' + (t.c.title || t.c.label) + ' quitado', 'info'); }
            markVariantDirty();
        });
        document.addEventListener('mousedown', outsidePop, true);
    }

    var XS = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + I.x + '"></path></svg>';
    function renderChips() {
        var box = $('[data-chips]');
        var chips = [];
        if (grid.query.kpi) chips.push(['kpi', 'Indicador: ' + KPI_LABEL[grid.query.kpi]]);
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
        else if (k.indexOf('f:') === 0) { var p = {}; p[k.slice(2)] = null; grid.setQuery(p).then(renderChips); }
        else grid.setFilter(k.slice(3), null);
        markVariantDirty();
    });
    function clearAll() {
        grid.filters = {};
        grid.setQuery({ q: null, status: null, period: null, seller: null, follow_up: null, kpi: null }).then(function () { syncKpiPressed(); renderChips(); });
        status('Se quitaron todos los filtros', 'info');
    }
    function resetAll() {
        applyVariant(currentVariant).then(function () { status('Se restableció la variante «' + variantName() + '»', 'info'); });
    }

    function emptyHtml() {
        var hasCol = Object.keys(grid.filters).length > 0;
        var other = hasFieldFilters() || !!grid.query.kpi;
        if (!hasCol && !other) return 'Aún no hay cotizaciones.' + (perms.create ? ' Usa «Crear» para la primera.' : '');
        if (hasCol && !other) return 'Ninguna fila cumple los filtros de columna. <button type="button" class="pl-btn2" data-alv="clear-filters">Quitar filtros de columna</button>';
        var why = [];
        if (grid.query.kpi) why.push(KPI_LABEL[grid.query.kpi]);
        FIELDS.forEach(function (f) { if (grid.query[f.k]) why.push(fieldText(f, grid.query[f.k]).toLowerCase()); });
        Object.keys(grid.filters).forEach(function (k) { why.push(k + ': ' + grid.filters[k]); });
        return '<div class="pl-noresults"><span class="pl-noresults__ic">' + svg(I.empty, 30, ' stroke-width="1.8"') + '</span>' +
            '<h3>Sin resultados con estos filtros</h3>' +
            '<p>Ninguna cotización cumple con ' + esc(why.join(', ')) + '. Quita algún filtro o vuelve a la variante guardada.</p>' +
            '<div class="pl-noresults__btns"><button type="button" class="pl-btn2" data-alv="clear-all">Quitar todos los filtros</button>' +
            '<button type="button" class="pl-btnp" data-alv="reset">' + svg(I.reset, 15) + ' Restablecer</button></div></div>';
    }

    // ── Paginación y pie ──────────────────────────────────────────────────
    function renderFooter(d) {
        var per = grid.perPage;
        var from = d.total ? (d.page - 1) * per + 1 : 0;
        var to = Math.min(d.total, d.page * per);
        var multiPg = d.last_page > 1;
        var t = d.totals || {};
        $('[data-pager]').hidden = !d.total || !multiPg;
        $('[data-page-info]').textContent = d.total ? 'Filas ' + intf.format(from) + '–' + intf.format(to) + ' de ' + intf.format(d.total) : 'Sin filas';
        var pageInput = $('[data-page]');
        pageInput.value = d.page;
        pageInput.max = d.last_page;
        $('[data-last-page]').textContent = d.last_page;
        $('[data-pg="first"]').disabled = $('[data-pg="prev"]').disabled = d.page <= 1;
        $('[data-pg="next"]').disabled = $('[data-pg="last"]').disabled = d.page >= d.last_page;
        $('[data-pg-hint]').textContent = multiPg ? 'Totales del pie: del total filtrado · ↓ en la última fila pasa a la siguiente página' : '';
        $('[data-foot-rows]').textContent = plural(grid.rows.length, 'fila', 'filas') + ' de ' + intf.format(d.total);
        $('[data-foot-system]').textContent = d.system_total != null ? 'de ' + intf.format(d.system_total) + ' en el sistema' : '';
        $$('[data-tot-lbl]').forEach(function (s) { s.textContent = multiPg ? 'del total' : 'total'; });
        $('[data-foot-total]').textContent = mxn(t.total_mxn != null ? t.total_mxn : t.total) + ' MXN';
        renderToolTips();
        syncShell(d);
    }
    function syncShell(d) {
        if (SAP.stb && SAP.stb.setPositions) {
            var pp = grid.perPage || 1, items = [];
            for (var i = 1; i <= d.last_page && i <= 200; i++) items.push({ n: i, t: 'Filas ' + intf.format((i - 1) * pp + 1) + '–' + intf.format(Math.min(d.total, i * pp)) });
            SAP.stb.setPositions(d.total ? {
                cur: d.page, total: d.last_page, unit: 'página', items: items,
                title: 'Índice de páginas de la hoja', prevTip: 'Página anterior', nextTip: 'Página siguiente',
                go: function (n) { grid.goPage(n); }
            } : null);
        }
        syncStatusMeta();
    }
    if (SAP.statusHint) SAP.statusHint('Hoja (Excel) · clic en una celda; Shift+clic o Shift+flechas seleccionan un rango; doble clic o F2 para editar');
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
        var ids = grid.checkedIds();
        switch (b.getAttribute('data-batch-act')) {
            case 'sent': batchStatus(ids, 'sent'); break;
            case 'expired': batchStatus(ids, 'expired'); break;
            case 'pdf': downloadZip(ids); break;
            case 'followup': followUp(ids); break;
            case 'delete': action('delete'); break;
            case 'clear': grid.setChecked([]); status('Selección quitada', 'info'); break;
        }
    });
    function batchStatus(ids, st) {
        if (!ids.length) return;
        var label = st === 'sent' ? 'enviada' : 'vencida';
        var accepted = ids.filter(function (id) { var r = grid.rowById(id); return r && r.status === 'accepted'; }).length;
        SAP.confirm({
            title: 'Marcar como ' + label,
            message: plural(ids.length, 'cotización', 'cotizaciones') + ' pasarán a «' + (st === 'sent' ? 'Enviada' : 'Validez vencida') + '».' + (accepted ? ' Las aceptadas (' + accepted + ') se omiten.' : ''),
            confirmLabel: 'Marcar como ' + label
        }).then(function (ok) {
            if (!ok) return;
            fetchJson(urls.batchStatus, { method: 'POST', body: { ids: ids, status: st } }).then(function (res) {
                if (!res.ok || !res.data) { status((res.data && res.data.message) || 'No se pudo cambiar el estatus.', 'bad'); return; }
                var sk = (res.data.skipped || []).length;
                status(plural(res.data.updated || 0, 'cotización marcada', 'cotizaciones marcadas') + ' como ' + label + (sk ? ' · ' + sk + ' omitida(s): ' + res.data.skipped.join(', ') : ''), sk ? 'warn' : 'ok');
                grid.reload();
            });
        });
    }
    /** «Descargar PDF» en lote: el servidor responde un .zip (formulario POST para que el navegador lo descargue). */
    function downloadZip(ids) {
        if (!ids.length) return;
        if (ids.length > 50) { status('Descargar PDF: máximo 50 cotizaciones por .zip (elegiste ' + ids.length + ').', 'warn'); return; }
        var f = document.createElement('form');
        f.method = 'POST'; f.action = urls.batchPdf; f.style.display = 'none';
        f.innerHTML = '<input type="hidden" name="_token" value="' + esc(csrf()) + '">' + ids.map(function (id) { return '<input type="hidden" name="ids[]" value="' + (+id) + '">'; }).join('');
        document.body.appendChild(f); f.submit(); f.remove();
        status('Preparando el .zip con ' + plural(ids.length, 'PDF', 'PDF') + '…', 'info');
    }
    /** «Dar seguimiento»: lead + negocio + tarea en la Bandeja de leads (uno por cotización). */
    function followUp(ids) {
        if (!urls.followUp || !perms.followup) { status('Tu rol no puede crear seguimientos en la Bandeja de leads.', 'warn'); return; }
        if (!ids.length) return;
        var done = 0, fail = [], last = null;
        var chain = Promise.resolve();
        ids.forEach(function (id) {
            chain = chain.then(function () {
                return fetchJson(idUrl(urls.followUp, id), { method: 'POST' }).then(function (res) {
                    if (res.ok) { done++; last = res.data; } else { var r = grid.rowById(id); fail.push((r ? r.quote_number : '#' + id) + ': ' + ((res.data && res.data.message) || 'error')); }
                });
            });
        });
        status('Creando seguimiento…', 'info');
        chain.then(function () {
            if (ids.length === 1 && last) {
                status(last.message || 'Seguimiento creado', 'ok', last.lead_url ? { actions: [{ label: 'Abrir en la Bandeja', onClick: function () { go(last.lead_url); } }] } : {});
            } else {
                status(plural(done, 'seguimiento creado', 'seguimientos creados') + (fail.length ? ' · ' + fail.length + ' con error: ' + fail.join(' · ') : ''), fail.length ? (done ? 'warn' : 'bad') : 'ok');
            }
            grid.reload();
        });
    }

    // ── Acciones de una cotización ────────────────────────────────────────
    function copyQuote(row) {
        if (!perms.create) return;
        SAP.confirm({ title: 'Copiar cotización', message: 'Se creará una copia de «' + row.quote_number + '» como Abierta, con folio nuevo y la vigencia vacía.', confirmLabel: 'Copiar' })
            .then(function (ok) {
                if (!ok) return;
                fetchJson(idUrl(urls.copy, row.id), { method: 'POST' }).then(function (res) {
                    if (!res.ok || !res.data) { status((res.data && res.data.message) || 'No se pudo copiar.', 'bad'); return; }
                    status(res.data.message || ('Copia creada: ' + res.data.quote_number), 'ok');
                    if (res.data.redirect) go(res.data.redirect);
                });
            });
    }
    function sendEmail(row) {
        if (!perms.edit) return;
        if (!row.has_email) { status('«' + row.quote_number + '» no tiene correo del cliente: agrégalo en la cotización para enviarla.', 'warn'); return; }
        SAP.confirm({
            title: 'Enviar por correo',
            message: 'Se enviará «' + row.quote_number + '» con su PDF al correo de ' + (row.guest_name || 'el cliente') + '. La cotización queda como Enviada.',
            confirmLabel: 'Enviar'
        }).then(function (ok) {
            if (!ok) return;
            status('Enviando «' + row.quote_number + '»…', 'info');
            fetchJson(idUrl(urls.sendEmail, row.id), { method: 'POST' }).then(function (res) {
                status((res.data && res.data.message) || (res.ok ? 'Cotización enviada.' : 'No se pudo enviar el correo.'), res.ok ? 'ok' : 'bad');
                if (res.ok) grid.reload();
            });
        });
    }
    function pdf(row) { window.open(row.urls && row.urls.pdf ? row.urls.pdf : idUrl(urls.pdf, row.id), '_blank', 'noopener'); }

    // ── Menú de la fila (clic derecho o «Acciones de la fila») ─────────────
    var rowMenu = null;
    function closeRowMenu() { if (rowMenu) { rowMenu.remove(); rowMenu = null; document.removeEventListener('mousedown', outsideRowMenu, true); } }
    function outsideRowMenu(e) { if (rowMenu && !rowMenu.contains(e.target)) closeRowMenu(); }
    function openRowMenu(row, x, y) {
        closeRowMenu();
        var n = grid.checkedIds().length;
        var many = n > 1;
        var item = function (k, icon, label, extra) { return '<button type="button" role="menuitem" class="pl-mi' + (extra || '') + '" data-rm="' + k + '">' + svg(icon) + ' ' + esc(label) + '</button>'; };
        rowMenu = document.createElement('div');
        rowMenu.className = 'pl-menu pl-menu--row';
        rowMenu.setAttribute('role', 'menu');
        rowMenu.setAttribute('aria-label', 'Acciones de ' + row.quote_number);
        rowMenu.innerHTML =
            '<a role="menuitem" class="pl-mi" href="' + esc(row.url) + '" data-rm="view">' + svg(I.eye) + ' Ver</a>' +
            (perms.edit ? '<a role="menuitem" class="pl-mi" href="' + esc((row.urls && row.urls.edit) || idUrl(urls.edit, row.id)) + '" data-rm="edit">' + svg(I.pencil) + ' Editar</a>' : '') +
            (perms.create ? item('copy', I.copy, 'Copiar') : '') +
            item('pdf', I.pdf, many ? 'Descargar PDF (' + n + ', .zip)' : 'Descargar PDF') +
            (perms.edit ? item('email', I.mail, 'Enviar por correo') : '') +
            (perms.followup && urls.followUp ? item('followup', I.phone, many ? 'Dar seguimiento (' + n + ')' : 'Dar seguimiento') : '') +
            (perms['delete'] ? item('delete', I.trash, many ? 'Eliminar ' + plural(n, 'cotización', 'cotizaciones') : 'Eliminar', ' pl-mi--danger') : '');
        document.body.appendChild(rowMenu);
        var w = rowMenu.offsetWidth, h = rowMenu.offsetHeight;
        rowMenu.style.left = Math.max(8, Math.min(x, window.innerWidth - w - 8)) + 'px';
        rowMenu.style.top = (y + h > window.innerHeight - 8 ? Math.max(8, y - h) : y) + 'px';
        rowMenu.addEventListener('click', function (e) {
            var it = e.target.closest('[data-rm]');
            if (!it) return;
            var k = it.getAttribute('data-rm');
            if (k === 'view' || k === 'edit') { if (!e.ctrlKey && !e.metaKey) { e.preventDefault(); go(it.getAttribute('href')); } closeRowMenu(); return; }
            closeRowMenu();
            var ids = many ? grid.checkedIds() : [row.id];
            if (k === 'copy') copyQuote(row);
            if (k === 'pdf') { if (many) downloadZip(ids); else pdf(row); }
            if (k === 'email') sendEmail(row);
            if (k === 'followup') followUp(ids);
            if (k === 'delete') action('delete');
        });
        rowMenu.addEventListener('keydown', function (e) {
            var items = $$('.pl-mi', rowMenu), i = items.indexOf(document.activeElement);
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

    // Elegir columnas y layout
    function openColumnsDialog() {
        var h = modal({
            labelId: 'ql-shc-t', width: 580, top: 120,
            html: '<div class="pl-dlg__head"><div class="pl-dlg__titles"><h2 id="ql-shc-t" class="pl-dlg__title">Elegir columnas y layout</h2>' +
                '<span class="pl-dlg__sub">Folio es la columna clave: siempre visible y fija a la izquierda.</span></div>' +
                '<button type="button" class="pl-dlg__x" data-dlg-close aria-label="Cerrar elegir columnas">' + svg(I.x, 18) + '</button></div>' +
                '<div class="pl-cols__bar"><label>Layout <select data-f4-select data-c-lay></select></label><span class="pl-cols__count" data-c-count></span></div>' +
                '<ul class="pl-cols" data-c-list></ul>' +
                '<div class="pl-dlg__foot pl-dlg__foot--split"><div><button type="button" class="pl-btn2 pl-btn2--lg" data-c-reset>Restablecer layout</button>' +
                '<button type="button" class="pl-btn2 pl-btn2--lg" data-c-save>Guardar como variante…</button></div>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-dlg-close>Listo</button></div>'
        });
        var el = h.el;
        var laySel = el.querySelector('[data-c-lay]');
        if (window.SAP && window.SAP.layoutDefault) window.SAP.layoutDefault(laySel, { layouts: function () { return layouts; }, url: function (id) { return urls.layouts + '/' + id; } });
        function drawLay() {
            laySel.innerHTML = BUILTIN.map(function (b) { return '<option value="' + b.id + '" title="' + esc(b.d) + '">' + esc(b.name) + '</option>'; }).join('') +
                (layouts.length ? '<optgroup label="Mis variantes">' + layouts.map(function (l) {
                    return '<option value="' + l.id + '">' + esc(l.name) + (l.is_default ? ' (predeterminada)' : '') + '</option>';
                }).join('') + '</optgroup>' : '');
            laySel.value = currentVariant;
            laySel.classList.toggle('is-dirty', variantDirty);
            laySel.title = variantDirty ? 'El layout tiene cambios sin guardar' : '';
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
        var sc = s.sort.col ? grid.col(s.sort.col) : null;
        var nf = Object.keys(s.filters).length + FIELDS.filter(function (f) { return grid.query[f.k]; }).length + (grid.query.kpi ? 1 : 0);
        return plural(grid.visibleColumns().length, 'columna visible', 'columnas visibles') + ' y su orden, anchos' + (sc ? ', orden por ' + (sc.title || sc.label).toLowerCase() : '') +
            (nf ? ', ' + plural(nf, 'filtro', 'filtros') : '') + (s.sums.length ? ', Σ total' : '') +
            ', ' + (+s.perPage >= 1000 ? 'todas las filas' : s.perPage + ' filas por página');
    }

    // Guardar layout como variante
    function openSaveLayoutDialog() {
        var cur = layouts.filter(function (l) { return String(l.id) === currentVariant; })[0];
        var h = modal({
            labelId: 'ql-sl-t', width: 460, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="ql-sl-t" class="pl-dlg__title">Guardar layout como variante</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>Nombre del layout</span>' +
                '<input class="pl-in" type="text" maxlength="60" data-l-name autofocus placeholder="Ej. Mis pendientes" value="' + esc(cur ? cur.name : '') + '"></label>' +
                '<label class="pl-chk"><input type="checkbox" data-l-default' + (cur && cur.is_default ? ' checked' : '') + '> Usar como predeterminada al abrir Cotizaciones</label>' +
                '<p class="pl-note">Se guarda: ' + esc(laySummary()) + '.</p><span class="pl-err" data-l-error hidden></span></div>' +
                '<div class="pl-dlg__foot"><button type="button" class="pl-btn2 pl-btn2--lg" data-dlg-close>Cancelar</button>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-l-save>Guardar layout</button></div>'
        });
        var el = h.el;
        var name = el.querySelector('[data-l-name]');
        var saveBtn = el.querySelector('[data-l-save]');
        var sync = function () { saveBtn.disabled = !name.value.trim(); };
        name.addEventListener('input', sync); sync();
        var save = function () {
            var n = name.value.trim();
            var err = el.querySelector('[data-l-error]');
            if (!n) { err.textContent = 'Escribe un nombre para el layout.'; err.hidden = false; return; }
            var conf = grid.layoutSnapshot();
            conf.query = {};
            ['q', 'status', 'period', 'seller', 'follow_up', 'kpi'].forEach(function (k) { if (grid.query[k]) conf.query[k] = grid.query[k]; });
            var body = { name: n, is_default: el.querySelector('[data-l-default]').checked, config: conf };
            var same = layouts.filter(function (l) { return l.name.toLowerCase() === n.toLowerCase(); })[0];
            var req = same ? fetchJson(urls.layouts + '/' + same.id, { method: 'PUT', body: body }) : fetchJson(urls.layouts, { method: 'POST', body: body });
            saveBtn.disabled = true;
            req.then(function (res) {
                if (!res.ok) {
                    var errs = res.data && res.data.errors;
                    err.textContent = errs ? errs[Object.keys(errs)[0]][0] : ((res.data && res.data.message) || 'No se guardó el layout.');
                    err.hidden = false; saveBtn.disabled = false;
                    return;
                }
                var id = same ? same.id : res.data.id;
                h.close();
                loadLayouts(id).then(function () { currentVariant = String(id); variantDirty = false; syncStatusMeta(); });
                status('Layout «' + n + '» guardado como variante de la hoja', 'ok');
            });
        };
        name.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
        saveBtn.addEventListener('click', save);
    }

    // Buscar (acción «Buscar» de la barra)
    function openSearch() {
        var cur = grid.query.q || '';
        var h = modal({
            labelId: 'ql-bs-t', width: 460, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="ql-bs-t" class="pl-dlg__title">Buscar cotizaciones</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>Folio, receptor o empresa</span>' +
                '<input class="pl-in" type="search" data-s-q autofocus autocomplete="off" placeholder="Buscar por folio, receptor o empresa…" value="' + esc(cur) + '"></label>' +
                '<p class="pl-note">Busca en todas las cotizaciones; se suma a los demás filtros activos.</p></div>' +
                '<div class="pl-dlg__foot"><button type="button" class="pl-btn2 pl-btn2--lg" data-dlg-close>Cancelar</button>' +
                (cur ? '<button type="button" class="pl-btn2 pl-btn2--lg" data-s-clear>Quitar búsqueda</button>' : '') +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-s-go>Buscar</button></div>'
        });
        var q = h.el.querySelector('[data-s-q]');
        var run = function (t) {
            h.close();
            grid.setQuery({ q: t || null }).then(function () {
                renderChips();
                if (t) status(grid.total ? plural(grid.total, 'cotización encontrada', 'cotizaciones encontradas') : 'Sin resultados con estos filtros', grid.total ? 'ok' : 'warn');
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
                if (c.key === 'follow_up') return (FOLLOW[v] || FOLLOW.none)[0];
                if (c.type === 'date') return fmtDate(v);
                return grid.display(r, c, v);
            });
        });
        if (!urls.tableExport) {
            var blob = new Blob([grid.toCsv()], { type: 'text/csv;charset=utf-8' });
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob); a.download = 'cotizaciones_hoja.csv';
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
            status('Hoja descargada (.csv): filas de esta página con las columnas visibles.', 'ok');
            return;
        }
        var f = document.createElement('form');
        f.method = 'POST'; f.action = urls.tableExport; f.style.display = 'none';
        var add = function (n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
        add('_token', csrf());
        add('title', 'Cotizaciones hoja');
        add('payload', JSON.stringify({ columns: cols.map(function (c) { return c.key === 'total' ? 'Total MXN' : (c.title || c.label); }), rows: rows }));
        document.body.appendChild(f); f.submit(); f.remove();
        status('Exportando a Excel: ' + plural(rows.length, 'fila', 'filas') + ' con el layout actual.', 'ok');
    }

    function openHelp() {
        var wrap = document.createElement('div');
        wrap.innerHTML = '<ul class="sap-help-list">' +
            '<li><b>Editar:</b> doble clic, F2 o empieza a teclear en Receptor, Empresa, Válido hasta (DD/MM/AAAA) o Estado. Enter baja, Tab a la derecha, Esc cancela.</li>' +
            '<li><b>Estado:</b> desde la hoja solo se marca Enviada, Rechazada o Validez vencida; «Tratada completamente» se hace en la cotización porque genera la requisición.</li>' +
            '<li><b>Seleccionar:</b> clic en una celda; Shift+clic o Shift+flechas para un rango; clic en el número de fila para la fila completa; Ctrl+clic agrega filas sueltas.</li>' +
            '<li><b>Copiar:</b> Ctrl+C copia la selección para pegarla en Excel.</li>' +
            '<li><b>Guardar:</b> «Guardar» aplica los cambios marcados. Ctrl+Z / Ctrl+Y deshacen y rehacen.</li>' +
            '<li>Clic derecho en una fila: Ver, Editar, Copiar, Descargar PDF, Enviar por correo, Dar seguimiento, Eliminar.</li></ul>';
        SAP.dialog.open({ title: 'Edición en celda', content: wrap, width: 500, buttons: [{ label: 'Entendido', primary: true }] });
    }

    // ── Panel lateral «Flujo de documentos» de la fila activa ─────────────
    // Sigue la fila activa (o la única marcada): Cotización → Requisición → OC → Entrega → Factura/CxC.
    // Abierto por omisión; «Flujo de documentos» (barra) o × lo ocultan y se recuerda en este navegador.
    var flowBody = $('[data-ql-body]'), flowBox = $('[data-flow]'), flowCache = {}, flowId = null, flowTimer = null;
    var FLOW_KEY = 'quotes-v2.flow-panel';
    function flowOn() { return !flowBody.classList.contains('is-flow-off'); }
    function setFlow(on, quiet) {
        flowBody.classList.toggle('is-flow-off', !on);
        try { localStorage.setItem(FLOW_KEY, on ? '1' : '0'); } catch (e) {}
        if (SAP.actions && SAP.actions.setLabel) SAP.actions.setLabel('flow', on ? 'Ocultar flujo' : 'Flujo de documentos');
        if (on) { flowId = null; syncFlow(); }
        if (!quiet) status(on ? 'Panel Flujo de documentos visible: sigue la fila activa.' : 'Panel Flujo de documentos oculto.', 'info');
    }
    function flowRow() {
        var ids = grid.checkedIds();
        if (ids.length === 1) return grid.rowById(ids[0]);
        return grid.activeRow();
    }
    function syncFlow() {
        if (!flowOn() || !urls.flow) return;
        clearTimeout(flowTimer);
        flowTimer = setTimeout(function () {
            var row = flowRow();
            var id = row && row.id ? row.id : null;
            if (id === flowId) return;
            flowId = id;
            if (!id) { renderFlow(null); return; }
            if (flowCache[id]) { renderFlow(flowCache[id]); return; }
            $('[data-flow-num]').textContent = row.quote_number || '';
            $('[data-flow-body]').innerHTML = '<p class="ql-flow__empty">Cargando flujo…</p>';
            fetch(idUrl(urls.flow, id), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (d) { flowCache[id] = d; if (flowId === id) renderFlow(d); })
                .catch(function () { if (flowId === id) $('[data-flow-body]').innerHTML = '<p class="ql-flow__empty">No se pudo cargar el flujo de esta cotización.</p>'; });
        }, 120);
    }
    function renderFlow(d) {
        $('[data-flow-num]').textContent = d ? d.number : '';
        if (!d) { $('[data-flow-body]').innerHTML = '<p class="ql-flow__empty">Elige una fila para ver su flujo: Cotización → Requisición → Orden de compra → Entrega → Factura/CxC.</p>'; return; }
        $('[data-flow-body]').innerHTML = '<ol class="ql-flow__steps">' + d.steps.map(function (s) {
            var nodes = (s.nodes || []).map(function (n) {
                var num = n.url ? '<a href="' + esc(n.url) + '" data-flow-link>' + esc(n.number) + '</a>' : '<b>' + esc(n.number) + '</b>';
                var chip = n.status ? '<span class="ql-chip ql-chip--' + esc(n.tone || 'neu') + '"><span class="ql-chip__dot"></span>' + esc(n.status) + '</span>' : '';
                return '<div class="ql-flow__node' + (n.current ? ' is-current' : '') + '">' + num + chip + (n.sub ? '<span class="ql-flow__sub">' + esc(n.sub) + '</span>' : '') + '</div>';
            }).join('');
            return '<li class="ql-flow__step' + (s.nodes && s.nodes.length ? ' is-done' : '') + '" data-flow-step="' + esc(s.key) + '"><div class="ql-flow__lbl">' + esc(s.label) + '</div>'
                + (nodes || '<div class="ql-flow__none">' + esc(s.empty || '—') + '</div>') + '</li>';
        }).join('') + '</ol>';
    }
    flowBox.addEventListener('click', function (e) {
        if (e.target.closest('[data-flow-close]')) { setFlow(false); return; }
        var a = e.target.closest('[data-flow-link]');
        if (a && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.button === 0) { e.preventDefault(); go(a.getAttribute('href')); }
    });
    grid.el.addEventListener('click', syncFlow);
    grid.el.addEventListener('keyup', syncFlow);
    // Tras recargar la hoja (Actualizar, Guardar, filtros) el flujo se vuelve a pedir.
    window.__qlFlowSync = function (fresh) { if (fresh) { flowCache = {}; flowId = null; } syncFlow(); };
    (function () { var on = true; try { on = localStorage.getItem(FLOW_KEY) !== '0'; } catch (e) {} setFlow(on, true); })();

    /** «Exportar» (barra): Excel o CSV en el servidor con las columnas visibles; filas marcadas o, sin marca, todas las filtradas. */
    function exportList(format) {
        if (!urls.export) { exportSheet(); return; }
        var p = grid.params();
        ['page', 'per_page'].forEach(function (k) { p.delete(k); });
        p.set('format', format === 'csv' ? 'csv' : 'xlsx');
        grid.visibleColumns().forEach(function (c) { p.append('cols[]', c.key); });
        var ids = grid.checkedIds();
        ids.forEach(function (id) { p.append('ids[]', id); });
        var n = ids.length || grid.total || 0;
        status('Exportando ' + plural(n, 'cotización', 'cotizaciones') + (ids.length ? ' seleccionadas' : ' filtradas') + ' a ' + (format === 'csv' ? 'CSV' : 'Excel') + ' con las columnas visibles.', 'ok');
        window.location.href = urls.export + '?' + p.toString();
    }

    // ── Acciones de la barra SAP ──────────────────────────────────────────
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        var ids = grid.checkedIds();
        var one = ids.length === 1 ? grid.rowById(ids[0]) : null;
        switch (id) {
            case 'view': if (one) go(one.url); break;
            case 'edit': if (one && perms.edit) go((one.urls && one.urls.edit) || idUrl(urls.edit, one.id)); break;
            case 'copy': if (one) copyQuote(one); break;
            case 'save': grid.commitEditor(); grid.save(); break;
            case 'discard':
                if (!grid.editCount()) break;
                SAP.confirm({ title: 'Descartar cambios', message: 'Se perderán ' + plural(grid.editCount(), 'cambio', 'cambios') + ' sin guardar de la hoja.', confirmLabel: 'Descartar', danger: true })
                    .then(function (ok) { if (ok) { var n = grid.editCount(); grid.discard(); status('Se descartaron ' + plural(n, 'cambio', 'cambios') + ' de la hoja', 'info'); } });
                break;
            case 'undo': grid.undo(); break;
            case 'redo': grid.redo(); break;
            case 'search': openSearch(); break;
            case 'refresh': grid.reload().then(function () { status('Datos actualizados · ' + (SAP.util ? SAP.util.hhmm() : ''), 'ok'); }); break;
            case 'export': exportList(e.detail.menuId === 'csv' ? 'csv' : 'xlsx'); break;
            case 'flow': setFlow(!flowOn()); break;
            case 'print': window.print(); break;
            case 'preview': if (one) window.open(idUrl(urls.pdfPreview, one.id), '_blank', 'noopener'); break;
        }
    });

    grid.focusEl.addEventListener('keydown', function (e) {
        if (!(e.ctrlKey || e.metaKey) || e.target.closest('.sap-grid__editor')) return;
        var k = e.key.toLowerCase();
        if (k === 's') { e.preventDefault(); e.stopPropagation(); grid.save(); }
        else if (k === 'z' && !e.shiftKey) { e.preventDefault(); e.stopPropagation(); grid.undo(); }
        else if (k === 'y') { e.preventDefault(); e.stopPropagation(); grid.redo(); }
    });

    // ── Arranque ──────────────────────────────────────────────────────────
    syncEditState();
    syncAlvPressed();
    syncKpiPressed();
    renderChips();
    loadLayouts().then(function (ls) {
        var def = ls.filter(function (l) { return l.is_default; })[0];
        var hasUrlFilters = Object.keys(grid.query).length > 0;
        if (def && !hasUrlFilters) return applyVariant(def.id);
        return grid.load();
    }, function () { return grid.load(); });
})();
