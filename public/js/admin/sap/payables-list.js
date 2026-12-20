/*
 * Cuentas por pagar v2 — Vista general «Índice de cuentas por pagar», portada de Finanzas-payables.dc.html (pantalla
 * listado). Conecta la página con SAP.Grid: indicadores que filtran (M.kpis), «Mostrar» con «Otro…», variantes del
 * diseño (M.variants) + layouts guardados (sap_grid_layouts, grid=payables-v2), barra de la hoja (detalle, orden,
 * filtro por columna o por campo, columnas, guardar layout, Excel, imprimir, acciones de la fila), chips de filtros,
 * pie con paginación y saldo en MXN equivalente, acciones en lote (M.bulk), menú de fila (M.rowMenu), panel Exportar
 * (M.exportar: CSV) y acciones de la barra SAP. Fila vencida en rojo (M.rowLate, row.late del servidor) con el gancho
 * compartido de la hoja: rowClass → «sap-row-late» (sap.css).
 * Eliminar: window.SAP.payablesDelete.open (payables-delete.js). Expone window.SAP_LIST = { grid, reload(), selectedIds(), clearSelection() }.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-payables-list]');
    if (!root || !window.SAP || !SAP.Grid) return;
    var cfg = JSON.parse(root.querySelector('[data-payables-config]').textContent);
    var U = cfg.urls;
    var GRID = cfg.gridKey || 'payables-v2';
    var $ = function (s, c) { return (c || root).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function fetchJson(url, opts) { return SAP.fetchJson(url, opts); }
    var intf = new Intl.NumberFormat('es-MX');
    var money = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function fmt$(n) { return '$' + money.format(+n || 0); }
    function plural(n, one, many) { return intf.format(n) + ' ' + (n === 1 ? one : many); }
    function svg(d, size, sw) { return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>'; }
    function tpl(u, id) { return u ? u.replace('__ID__', id) : null; }
    function go(url) { if (!url) return; if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }
    function withQuery(url, q) {
        var qs = Object.keys(q || {}).filter(function (k) { return q[k] !== null && q[k] !== undefined && q[k] !== ''; })
            .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(q[k]); }).join('&');
        return qs ? url + (url.indexOf('?') >= 0 ? '&' : '?') + qs : url;
    }
    var I = {
        x: 'M18 6 6 18M6 6l12 12', up: 'm18 15-6-6-6 6', down: 'm6 9 6 6 6-6',
        empty: 'm13.5 8.5-5 5M8.5 8.5l5 5M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3'
    };
    var FIELDS = cfg.filters || [];
    var FKEYS = FIELDS.map(function (f) { return f.key; });
    function field(k) { return FIELDS.filter(function (f) { return f.key === k; })[0] || null; }
    function optLabel(f, v) { var o = (f.options || []).filter(function (x) { return String(x.value) === String(v); })[0]; return o ? o.label : v; }
    function pill(text, tone, dot) { return '<span class="pv-pill pv-pill--' + (tone || 'neu') + '">' + (dot ? '<span class="pv-pill__dot"></span>' : '') + esc(text) + '</span>'; }

    // ── Hoja (SAP.Grid) ────────────────────────────────────────────────────
    var grid = new SAP.Grid($('[data-grid]'), {
        columns: cfg.columns,
        dataUrl: U.data,
        perPage: cfg.perPageDefault,
        canEdit: false,
        initialActiveKey: 'supplier',
        query: Object.assign({}, cfg.initialQuery || {}),
        onLink: function (row) { openDoc(row); },
        onStatus: function (m, t) { status(gridText(m), t); },
        onData: function (d) { renderFooter(d); renderKpis(d.kpis); syncUrl(); },
        onCheck: function (ids) { renderBatch(ids); renderToolTips(); },
        onSelectionInfo: function (txt) { $('[data-sel-info]').textContent = gridText(txt); renderToolTips(); },
        onFiltersChange: function () { renderChips(); },
        onLayoutChange: function () { markVariantDirty(); syncAlvPressed(); },
        onContextMenu: function (row, x, y) { openRowMenu(row, { x: x, y: y }); },
        rowClass: function (row) { return row.late ? 'sap-row-late' : ''; },
        emptyHtml: emptyHtml
    });
    grid.table.setAttribute('aria-label', 'Hoja de cuentas por pagar: flechas para moverte, Shift para seleccionar un rango, Enter o doble clic abre la ficha');

    /** El motor nació en Productos: sus mensajes se traducen al vocabulario de Cuentas por pagar. */
    function gridText(m) {
        return String(m || '')
            .replace('Tu rol no puede editar productos.', 'La hoja es de solo lectura: doble clic o Enter abre la ficha.')
            .replace(/ no se edita en la hoja\./, ' se cambia en la ficha (doble clic).')
            .replace(/No se pudieron cargar los productos/g, 'No se pudieron cargar las cuentas por pagar')
            .replace(/productos/g, 'documentos').replace(/producto/g, 'documento');
    }

    grid.onDblClick = function (e) {
        if (e.target.closest('[data-resize]')) return SAP.Grid.prototype.onDblClick.call(this, e);
        var cell = this.cellFromEvent(e);
        var row = cell && this.rows[cell.r];
        if (row) openDoc(row);
    };
    var baseRender = grid.render;
    grid.render = function () { baseRender.apply(this, arguments); decorate(); };

    /**
     * Celdas del diseño: folio mono, importes con «$» (Total con su moneda), plazo y antigüedad con tono, estatus en
     * píldora. La fila vencida la pinta la hoja (cfg.rowClass).
     */
    function decorate() {
        var cols = grid.visibleColumns();
        $$('tr[data-ri]', grid.tbody).forEach(function (tr) {
            var row = grid.rows[+tr.getAttribute('data-ri')];
            if (!row) return;
            $$('td[data-ci]', tr).forEach(function (td) {
                var c = cols[+td.getAttribute('data-ci')];
                if (!c) return;
                td.classList.add('pv-c-' + c.key);
                var sp = td.querySelector('span') || td;
                switch (c.key) {
                    case 'supplier': td.title = row.supplier; break;
                    case 'supplier_invoice': sp.textContent = row.invoice_text; break;
                    case 'total': sp.textContent = fmt$(row.total) + ' ' + row.currency; td.title = row.currency !== 'MXN' ? 'T. cambio ' + row.exchange_rate + ' · ' + fmt$(row.total * row.exchange_rate) + ' MXN' : ''; break;
                    case 'paid_amount': sp.textContent = fmt$(row.paid_amount); break;
                    case 'balance': sp.textContent = fmt$(row.balance); if (row.currency !== 'MXN') td.title = 'Saldo en MXN equivalente: ' + fmt$(row.balance_mxn); break;
                    case 'plazo': if (row.plazo_tone) sp.innerHTML = pill(row.plazo, row.plazo_tone, false); break;
                    case 'age': sp.innerHTML = row.age ? pill(row.age_label, row.age_tone, false) : '—'; break;
                    case 'status': sp.innerHTML = pill(row.status_label, row.status_tone, true); break;
                }
            });
        });
    }

    window.SAP_LIST = {
        grid: grid,
        reload: function () { return grid.reload(); },
        selectedIds: function () { return targetIds(); },
        clearSelection: function () { grid.setChecked([]); }
    };

    // ── Abrir ficha, selección ─────────────────────────────────────────────
    function openDoc(row, mode) {
        if (!row) return;
        go(mode === 'editar' && cfg.canEdit && row.status !== 'cancelada' ? tpl(U.edit, row.id) : tpl(U.show, row.id));
    }
    function targetIds() {
        var ids = grid.checkedIds();
        if (!ids.length && grid.activeRow()) ids = [grid.activeRow().id];
        return ids;
    }
    function targetRows() { return targetIds().map(function (id) { return grid.rowById(id); }).filter(Boolean); }
    function curRow() {
        var ids = grid.checkedIds();
        if (ids.length === 1) return grid.rowById(ids[0]);
        if (!ids.length) return grid.activeRow();
        return null;
    }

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
        if (n === 'all') { perSel.value = 'all'; grid.setPerPage('all'); status('Mostrando todas las filas con scroll en la hoja', 'info'); }
        else { ensurePerOption(n); perSel.value = String(n); grid.setPerPage(n); status('Mostrando ' + plural(n, 'fila', 'filas') + ' por página', 'info'); }
        markVariantDirty();
    }
    perSel.addEventListener('change', function () {
        var v = perSel.value;
        if (v === 'other') { otherBox.hidden = false; otherIn.value = grid.perPage === 'all' ? '' : String(grid.perPage); otherIn.focus(); otherIn.select(); return; }
        setPer(v === 'all' ? 'all' : parseInt(v, 10));
    });
    function applyOther() {
        var n = parseInt(String(otherIn.value).trim(), 10);
        if (!(n >= 1)) { status('Escribe un número entero mayor que 0 · Esc cancela', 'warn'); otherIn.focus(); return; }
        setPer(Math.min(n, 9999));
    }
    $('[data-per-other-apply]').addEventListener('click', applyOther);
    otherIn.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); applyOther(); }
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); otherBox.hidden = true; perSel.value = grid.perPage === 'all' ? 'all' : String(grid.perPage); }
    });

    // ── URL ────────────────────────────────────────────────────────────────
    function syncUrl() {
        if (!window.history || !history.replaceState) return;
        var p = new URLSearchParams();
        FKEYS.forEach(function (k) { var v = grid.query[k]; if (v !== undefined && v !== null && v !== '') p.set(k, v); });
        var v = curVariantDef();
        if (v && v.builtin && v.slug !== 'todas') p.set('variante', v.slug);
        var qs = p.toString();
        var url = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
        if (url !== window.location.pathname + window.location.search + window.location.hash) history.replaceState(history.state, '', url);
    }

    // ── Indicadores (M.kpis): clic aplica su filtro (y quita los demás) ─────
    var KPIS = cfg.kpis || [];
    function queryOnly() { var o = {}; FKEYS.forEach(function (k) { if (grid.query[k]) o[k] = String(grid.query[k]); }); return o; }
    function sameFilter(a, b) {
        var ka = Object.keys(a).sort(), kb = Object.keys(b).sort();
        return ka.length === kb.length && ka.every(function (k, i) { return k === kb[i] && String(a[k]) === String(b[k]); });
    }
    function renderKpis(list) {
        if (list) KPIS = list;
        var q = queryOnly();
        KPIS.forEach(function (k) {
            var b = $('[data-kpi="' + k.key + '"]');
            if (!b) return;
            b.querySelector('[data-kpi-v]').textContent = k.value;
            b.querySelector('[data-kpi-d]').textContent = k.desc;
            b.title = k.label + ': ' + k.value + ' · ' + k.desc;
            b.setAttribute('aria-pressed', sameFilter(q, k.filter || {}) && !Object.keys(grid.filters || {}).length ? 'true' : 'false');
        });
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-kpi]');
        if (!b) return;
        var k = KPIS.filter(function (x) { return x.key === b.getAttribute('data-kpi'); })[0];
        if (!k) return;
        var on = b.getAttribute('aria-pressed') === 'true';
        var patch = {};
        FKEYS.forEach(function (key) { patch[key] = on ? null : ((k.filter || {})[key] || null); });
        grid.filters = {};
        grid.setQuery(patch).then(function () {
            renderChips(); renderKpis();
            status(on ? 'Filtro rápido quitado' : 'Filtro rápido: ' + k.label.toLowerCase() + ' · ' + plural(grid.total, 'documento', 'documentos'), 'info');
        });
        markVariantDirty();
    });

    // ── Variantes: las del diseño + layouts guardados ─────────────────────
    var layouts = [];
    var currentVariant = 'v:todas';
    var variantDirty = false;
    var varSel = $('[data-variant]');
    function layoutsUrl(id) { return U.layouts + (id ? '/' + id : '') + '?grid=' + encodeURIComponent(GRID); }
    function loadLayouts(selectId) {
        return fetchJson(layoutsUrl()).then(function (res) {
            layouts = (res.ok && res.data && res.data.layouts) || [];
            if (selectId !== undefined) currentVariant = String(selectId);
            drawVariantSelect();
            return layouts;
        });
    }
    function allVariants() {
        return (cfg.variants || []).map(function (v) { return { id: 'v:' + v.slug, slug: v.slug, name: v.name, desc: v.desc, builtin: true, prop: !!v.prop, query: v.query || {} }; })
            .concat(layouts.map(function (l) { return { id: String(l.id), name: l.name, builtin: false, is_default: l.is_default, config: l.config || {} }; }));
    }
    function curVariantDef() { return allVariants().filter(function (v) { return v.id === currentVariant; })[0] || allVariants()[0]; }
    function variantName() { var v = curVariantDef(); return v ? v.name : 'Todas'; }
    function drawVariantSelect() {
        varSel.innerHTML = allVariants().map(function (v) {
            return '<option value="' + esc(v.id) + '" title="' + esc(v.desc || '') + '">' + esc(v.name) + (v.prop ? ' (propuesta)' : '') + (v.is_default ? ' (predeterminada)' : '') + (v.id === currentVariant && variantDirty ? ' *' : '') + '</option>';
        }).join('');
        varSel.value = currentVariant;
        var v = curVariantDef();
        varSel.title = (v && v.desc) ? v.desc : 'Variantes del diseño y layouts guardados';
    }
    varSel.addEventListener('change', function () { applyVariant(varSel.value); });
    function applyVariant(id) {
        currentVariant = String(id || 'v:todas');
        var v = curVariantDef();
        var conf = v && !v.builtin ? v.config : null;
        grid.query = Object.assign({}, v && v.builtin ? v.query : ((conf && conf.query) || {}));
        grid.filters = {};
        if (conf && conf.perPage) { if (conf.perPage !== 'all') ensurePerOption(+conf.perPage); perSel.value = String(conf.perPage); }
        else perSel.value = String(cfg.perPageDefault);
        if (!conf) grid.perPage = cfg.perPageDefault;
        variantDirty = false;
        var p = grid.applyLayout(conf);
        drawVariantSelect();
        syncStatusMeta(); syncAlvPressed(); renderChips(); renderKpis();
        if (v && currentVariant !== 'v:todas') status('Variante: ' + v.name + (v.desc ? ' · ' + v.desc : ''), 'info');
        return p;
    }
    function markVariantDirty() { if (!variantDirty) { variantDirty = true; syncStatusMeta(); drawVariantSelect(); } }

    // ── Barra de la hoja (ALV) ────────────────────────────────────────────
    function alvBtn(id) { return $('[data-alv="' + id + '"]'); }
    function nFilters() { return Object.keys(grid.filters).length + FIELDS.filter(function (f) { return grid.query[f.key]; }).length; }
    function syncAlvPressed() {
        alvBtn('filter').setAttribute('aria-pressed', filterPop || nFilters() ? 'true' : 'false');
        alvBtn('row-menu').setAttribute('aria-pressed', rowMenu && rowMenu.inBar ? 'true' : 'false');
    }
    function renderToolTips() {
        var col = grid.activeColumn(), row = grid.activeRow();
        var colName = col ? '«' + (col.title || col.label) + '»' : 'la columna activa';
        var setTip = function (id, txt) { var b = alvBtn(id), d = b && b.querySelector('[data-tip-d]'); if (d) d.textContent = txt; };
        setTip('sort-asc', 'Orden ascendente por ' + colName);
        setTip('sort-desc', 'Orden descendente por ' + colName);
        var nf = nFilters();
        setTip('filter', 'Filtro por columna o por campo' + (nf ? ' (' + nf + ' activo' + (nf > 1 ? 's' : '') + ')' : ''));
        setTip('row-menu', row ? 'Acciones de ' + row.number + ' · ' + row.supplier : 'Acciones de la fila activa');
        $('[data-detail-tip]').textContent = row ? 'Abre la ficha de ' + row.number + '. También: clic en el folio, Enter o doble clic.' : 'Elige una fila para abrir su ficha.';
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-alv]');
        if (!b) return;
        var cmd = b.getAttribute('data-alv');
        var col = grid.activeColumn();
        switch (cmd) {
            case 'detail':
                if (!grid.activeRow()) { status('Elige una fila para abrir su ficha.', 'warn'); return; }
                openDoc(grid.activeRow()); return;
            case 'sort-asc': case 'sort-desc':
                if (!col || !col.sortable) { status('Elige una celda de la columna que quieres ordenar.', 'warn'); return; }
                grid.sortBy(col.key, cmd === 'sort-asc' ? 'asc' : 'desc'); markVariantDirty(); return;
            case 'filter': toggleFilterPop(); return;
            case 'sums': status('Σ Total: los importes de la hoja están en la moneda de cada documento; el saldo filtrado en MXN equivalente está en el pie', 'info'); return;
            case 'columns': openColumnsDialog(); return;
            case 'save-layout': openSaveLayoutDialog(); return;
            case 'excel': exportSheet(); return;
            case 'print': window.print(); return;
            case 'row-menu':
                if (rowMenu && rowMenu.inBar) { closeRowMenu(); return; }
                if (!grid.activeRow()) { status('Elige una fila para ver sus acciones.', 'warn'); return; }
                openRowMenu(grid.activeRow(), null); return;
            case 'clear-filters': grid.clearFilters(); markVariantDirty(); return;
            case 'clear-all': clearAll(); return;
            case 'reset': applyVariant(currentVariant).then(function () { status('Se restableció la variante «' + variantName() + '»', 'info'); }); return;
        }
    });

    // Filtro por columna o por campo (ventana flotante bajo el botón, como Clientes).
    var filterPop = null;
    function closeFilterPop() {
        if (!filterPop) return;
        filterPop.remove(); filterPop = null;
        syncAlvPressed();
        document.removeEventListener('mousedown', outsidePop, true);
    }
    function outsidePop(e) { if (e.target.closest && e.target.closest('.sap-backdrop--f4, .sap-vh')) return; if (filterPop && !filterPop.contains(e.target) && !alvBtn('filter').contains(e.target)) closeFilterPop(); }
    function toggleFilterPop(k0) {
        if (filterPop && !k0) { closeFilterPop(); return; }
        closeFilterPop();
        var cols = grid.visibleColumns().filter(function (c) { return c.filterable; });
        var defs = FIELDS.map(function (f) { return { v: 'f:' + f.key, t: f.label + (f.type === 'search' ? ' (folio, proveedor, factura u OC)' : ''), f: f }; })
            .concat(cols.map(function (c) { return { v: 'c:' + c.key, t: (c.title || c.label) + ' (columna)', c: c }; }));
        var col = grid.activeColumn();
        var k = k0 || (col && col.filterable ? 'c:' + col.key : defs[0].v);
        filterPop = document.createElement('div');
        filterPop.className = 'pl-pop';
        filterPop.setAttribute('role', 'dialog');
        filterPop.setAttribute('aria-label', 'Filtro por columna');
        filterPop.innerHTML = '<span class="pl-pop__t">Filtro por columna o por campo</span>' +
            '<label>Columna o campo<select data-f4 class="pl-fld" data-f-col>' + defs.map(function (d) {
                return '<option value="' + esc(d.v) + '"' + (d.v === k ? ' selected' : '') + '>' + esc(d.t) + '</option>';
            }).join('') + '</select></label>' +
            '<label data-f-box></label>' +
            '<div class="pl-pop__btns"><button type="button" class="pl-btn2" data-f-clear>Quitar filtro</button><button type="button" class="pl-btnp" data-f-apply>Aplicar</button></div>';
        $('[data-filter-wrap]').appendChild(filterPop);
        syncAlvPressed();
        var colSel = filterPop.querySelector('[data-f-col]');
        var def = function () { return defs.filter(function (d) { return d.v === colSel.value; })[0]; };
        var draw = function () {
            var d = def(), box = filterPop.querySelector('[data-f-box]');
            var cur, opts = null, hint, ph;
            if (d.f) {
                cur = grid.query[d.f.key] || '';
                if (d.f.type === 'search') { hint = d.f.label; ph = d.f.placeholder; }
                else { hint = 'Es igual a'; opts = [{ value: '', label: d.f.all }].concat(d.f.options || []); }
            } else {
                cur = grid.filters[d.c.key] || '';
                if (d.c.type === 'enum') { hint = 'Es igual a'; opts = [{ value: '', label: '(todos)' }].concat(d.c.options || []); }
                else { hint = 'Contiene el texto'; ph = 'Ej. ' + ({ number: 'CXP-2026', supplier: 'Aceros', supplier_invoice: 'A-77', po_number: 'OC-2026' }[d.c.key] || ''); }
            }
            if (opts) {
                box.innerHTML = esc(hint) + '<select data-f4 class="pl-fld" data-f-input>' + opts.map(function (o) {
                    return '<option value="' + esc(o.value) + '"' + (String(cur) === String(o.value) ? ' selected' : '') + '>' + esc(o.label) + '</option>';
                }).join('') + '</select>';
            } else {
                box.innerHTML = esc(hint) + '<input type="text" data-f-input value="' + esc(cur) + '" placeholder="' + esc(ph || '') + '" autocomplete="off">';
            }
            setTimeout(function () { var i = box.querySelector('[data-f-input]'); if (i) { i.focus(); if (i.select) i.select(); } }, 0);
        };
        colSel.addEventListener('change', draw);
        draw();
        var apply = function () {
            var d = def();
            var val = String(filterPop.querySelector('[data-f-input]').value || '').trim();
            closeFilterPop();
            if (d.f) {
                var patch = {}; patch[d.f.key] = val || null;
                grid.setQuery(patch).then(function () {
                    renderChips(); renderKpis();
                    status(val ? 'Filtro «' + d.f.label + '» aplicado: ' + plural(grid.total, 'documento', 'documentos') : 'Filtro «' + d.f.label + '» quitado', val ? (grid.total ? 'ok' : 'warn') : 'info');
                });
            } else {
                grid.setFilter(d.c.key, val).then(function () {
                    renderKpis();
                    status(val ? 'Filtro en ' + (d.c.title || d.c.label) + ': ' + plural(grid.total, 'documento', 'documentos') : 'Filtro de ' + (d.c.title || d.c.label) + ' quitado', val ? (grid.total ? 'ok' : 'warn') : 'info');
                });
            }
            markVariantDirty();
        };
        filterPop.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.matches('[data-f-input]')) { e.preventDefault(); apply(); }
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeFilterPop(); alvBtn('filter').focus(); }
        });
        filterPop.querySelector('[data-f-apply]').addEventListener('click', apply);
        filterPop.querySelector('[data-f-clear]').addEventListener('click', function () {
            var d = def();
            closeFilterPop();
            if (d.f) { var patch = {}; patch[d.f.key] = null; grid.setQuery(patch).then(function () { renderChips(); renderKpis(); }); status('Filtro «' + d.f.label + '» quitado', 'info'); }
            else { grid.setFilter(d.c.key, null); status('Filtro de ' + (d.c.title || d.c.label) + ' quitado', 'info'); }
            markVariantDirty();
        });
        document.addEventListener('mousedown', outsidePop, true);
    }

    function colFilterText(k) {
        var c = grid.col(k), val = grid.filters[k];
        if (c && c.type === 'enum') return (c.title || c.label) + ': ' + String(val).split(',').map(function (v) { var o = grid.option(c, v); return o ? o.label : v; }).join(', ');
        return (c ? (c.title || c.label) : k) + ' contiene «' + val + '»';
    }
    function fieldFilterText(f) { var v = grid.query[f.key]; return f.type === 'search' ? f.label + ' contiene «' + v + '»' : f.label + ': ' + optLabel(f, v); }
    var XS = svg(I.x, 11, 2.4);
    function renderChips() {
        var box = $('[data-chips]');
        var chips = [];
        FIELDS.forEach(function (f) { if (grid.query[f.key]) chips.push(['f:' + f.key, fieldFilterText(f)]); });
        Object.keys(grid.filters || {}).forEach(function (k) { chips.push(['c:' + k, colFilterText(k)]); });
        if (!chips.length) { box.hidden = true; box.innerHTML = ''; syncAlvPressed(); return; }
        box.hidden = false;
        box.innerHTML = '<span class="pl-chips__l">Filtros:</span>' + chips.map(function (c) {
            return '<span class="pl-chip">' + esc(c[1]) + '<button type="button" data-chip-remove="' + esc(c[0]) + '" aria-label="Quitar filtro ' + esc(c[1]) + '">' + XS + '</button></span>';
        }).join('') + '<button type="button" class="pl-crumb pl-chips__clear" data-alv="clear-all">Quitar todos</button>';
        syncAlvPressed(); renderToolTips();
    }
    root.addEventListener('click', function (e) {
        var x = e.target.closest('[data-chip-remove]');
        if (!x) return;
        var k = x.getAttribute('data-chip-remove');
        if (k.indexOf('f:') === 0) { var patch = {}; patch[k.slice(2)] = null; grid.setQuery(patch).then(function () { renderChips(); renderKpis(); }); }
        else grid.setFilter(k.slice(2), null);
        markVariantDirty();
    });
    function clearAll() {
        grid.filters = {};
        var patch = {}; FKEYS.forEach(function (k) { patch[k] = null; });
        grid.setQuery(patch).then(function () { renderChips(); renderKpis(); });
        status('Se quitaron todos los filtros', 'info');
    }

    function emptyHtml() {
        var n = nFilters();
        if (!n) return 'Aún no hay cuentas por pagar. Se generan desde una orden de compra aceptada o con «Crear».';
        return '<div class="pl-noresults"><span class="pl-noresults__ic">' + svg(I.empty, 28, 1.8) + '</span>' +
            '<h3>Sin resultados con estos filtros</h3>' +
            '<p>Ningún documento cumple con ' + esc(plural(n, 'filtro activo', 'filtros activos')) + '. Quita algún filtro o vuelve a la variante.</p>' +
            '<div class="pl-noresults__btns"><button type="button" class="pl-btn2" data-alv="clear-all">Quitar todos los filtros</button>' +
            '<button type="button" class="pl-btnp" data-alv="reset">Restablecer</button></div></div>';
    }

    // ── Paginación y pie ──────────────────────────────────────────────────
    function renderFooter(d) {
        var from = d.total ? (d.page - 1) * d.per_page + 1 : 0;
        var to = Math.min(d.total, d.page * d.per_page);
        $('[data-pager]').hidden = !d.total || grid.perPage === 'all';
        $('[data-page-info]').textContent = d.total ? 'Filas ' + intf.format(from) + '–' + intf.format(to) + ' de ' + intf.format(d.total) : 'Sin filas';
        $('[data-page]').value = d.page;
        $('[data-page]').max = d.last_page;
        $('[data-last-page]').textContent = d.last_page;
        $('[data-pg="first"]').disabled = $('[data-pg="prev"]').disabled = d.page <= 1;
        $('[data-pg="next"]').disabled = $('[data-pg="last"]').disabled = d.page >= d.last_page;
        $('[data-foot-rows]').textContent = plural(d.total, 'documento', 'documentos') + (d.last_page > 1 ? ' en total' : '');
        var late = (d.rows || []).filter(function (r) { return r.late; }).length;
        $('[data-foot-balance]').textContent = d.totals ? 'Saldo filtrado: ' + fmt$(d.totals.balance_mxn) + ' MXN equivalente' + (late ? ' · ' + plural(late, 'vencida', 'vencidas') + ' en esta página' : '') : '';
        if (SAP.stb && SAP.stb.setPositions) {
            var pp = d.per_page || 1, items = [];
            for (var i = 1; i <= d.last_page && i <= 200; i++) items.push({ n: i, t: 'Filas ' + intf.format((i - 1) * pp + 1) + '–' + intf.format(Math.min(d.total, i * pp)) });
            SAP.stb.setPositions(d.total ? { cur: d.page, total: d.last_page, unit: 'página', items: items, title: 'Índice de páginas de la hoja', prevTip: 'Página anterior', nextTip: 'Página siguiente', go: function (n) { grid.goPage(n); } } : null);
        }
        syncStatusMeta();
        renderToolTips();
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-pg]');
        if (!b || b.disabled) return;
        grid.goPage({ first: 1, prev: grid.page - 1, next: grid.page + 1, last: grid.lastPage }[b.getAttribute('data-pg')]);
    });
    $('[data-page]').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); grid.goPage(parseInt(this.value, 10) || 1); } });

    if (SAP.statusHint) SAP.statusHint('Hoja de cuentas por pagar · clic en una celda; Shift+clic selecciona un rango; doble clic o Enter abre la ficha; clic derecho, acciones de la fila');
    function syncStatusMeta() {
        if (SAP.statusMeta) SAP.statusMeta('Hoja · Variante «' + variantName() + '»' + (variantDirty ? ' (modificada)' : '') + ' · montos de indicadores en MXN equivalente');
    }

    // ── Acciones en lote (M.bulk) ─────────────────────────────────────────
    var batch = $('[data-batch]');
    function renderBatch(ids) {
        batch.hidden = ids.length < 2;
        $('[data-batch-n]').textContent = plural(ids.length, 'seleccionado', 'seleccionados');
        var pb = batch.querySelector('[data-batch-act="pay"]');
        if (pb) {
            var why = payBlock(ids.map(function (id) { return grid.rowById(id); }).filter(Boolean));
            pb.disabled = !!why;
            pb.title = why || 'Registrar un pago al proveedor aplicado a los documentos elegidos (la más antigua primero)';
            pb.setAttribute('aria-label', why ? 'Registrar pago: ' + why : 'Registrar pago');
        }
    }
    /** Motivo por el que no se puede registrar un pago con esas filas, o '' si se puede. */
    function payBlock(rows) {
        if (!cfg.canPay || !cfg.pay || !U.payBatch) return 'Tu rol no puede registrar pagos';
        if (uniq(rows.map(function (r) { return r.supplier_id; })).length > 1) return 'Selecciona cuentas de un solo proveedor';
        var open = rows.filter(function (r) { return r.open && r.balance > 0; });
        if (!open.length) return 'Sin saldo por pagar en la selección';
        if (uniq(open.map(function (r) { return r.currency; })).length > 1) return 'Selecciona cuentas de una sola moneda';
        return '';
    }
    function uniq(a) { return a.filter(function (v, i) { return a.indexOf(v) === i; }); }
    batch.addEventListener('click', function (e) {
        var b = e.target.closest('[data-batch-act]');
        if (!b || b.disabled) return;
        var ids = grid.checkedIds();
        switch (b.getAttribute('data-batch-act')) {
            case 'pay': registerPayment(ids.map(function (id) { return grid.rowById(id); }).filter(Boolean)); break;
            case 'csv': exportCsv(ids); break;
            case 'aging': openAging(ids.map(function (id) { return grid.rowById(id); }).filter(Boolean)); break;
            case 'cancel': cancelDocs(ids); break;
            case 'delete': askDelete(ids); break;
            case 'clear': grid.setChecked([]); status('Selección quitada', 'info'); break;
        }
    });

    /**
     * Registrar pago (a proveedor): diálogo compartido SAP.payablesPayment (payables-payment.js), nunca la pantalla clásica.
     * Un pago aplicado a las cuentas abiertas elegidas del mismo proveedor y moneda, la más antigua primero
     * (vencimiento, emisión, id; igual que PaymentController::oldestFirst). Monto ≤ suma de saldos.
     */
    function registerPayment(rows) {
        var why = payBlock(rows);
        if (why) { status('Registrar pago: ' + why.charAt(0).toLowerCase() + why.slice(1) + '.', 'warn'); return; }
        var open = rows.filter(function (r) { return r.open && r.balance > 0; });
        var skipped = rows.length - open.length;
        open.sort(function (a, b) {
            return (a.due_iso || '9999-12-31').localeCompare(b.due_iso || '9999-12-31') || (a.issue_iso || '9999-12-31').localeCompare(b.issue_iso || '9999-12-31') || a.id - b.id;
        });
        var total = Math.round(open.reduce(function (t, r) { return t + r.balance; }, 0) * 100) / 100;
        var cur = open[0].currency || 'MXN';
        var one = open.length === 1;
        SAP.payablesPayment.open({
            url: U.payBatch, ids: open.map(function (r) { return r.id; }),
            title: 'Registrar pago · ' + (one ? open[0].number : open.length + ' cuentas'),
            sub: open[0].supplier + ' · ' + (one ? 'saldo ' : 'suma de saldos ') + fmtMoney(total) + ' ' + cur + (skipped ? ' · se omiten ' + plural(skipped, 'cuenta sin saldo', 'cuentas sin saldo') : ''),
            docs: open.map(function (r) { return { id: r.id, number: r.number, balance: r.balance, due: r.due_date }; }),
            balance: total, currency: cur, today: cfg.pay.today, methods: cfg.pay.methods || [], methodsUrl: cfg.pay.methodsUrl || null, accounts: cfg.pay.accounts || [],
            proofHint: one ? 'Queda en «Archivos», ligado a este pago' : 'Queda en «Archivos» de cada cuenta que recibe parte del pago',
            onDone: function (d) { status(d.message, 'ok'); grid.setChecked([]); grid.reload(); }
        });
    }
    function fmtMoney(n) { return '$' + Number(n || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
    function openAging(rows) {
        if (!U.aging) { status('El reporte de antigüedad de saldos no está disponible.', 'bad'); return; }
        var sups = rows.map(function (r) { return r.supplier_id; }).filter(function (v, i, a) { return v && a.indexOf(v) === i; });
        go(withQuery(U.aging, sups.length === 1 ? { party: sups[0] } : {}));
        if (sups.length > 1) status('Antigüedad de saldos: el reporte muestra todos los proveedores (elegiste ' + sups.length + ')', 'info');
    }
    function exportCsv(ids) {
        if (!ids.length) { status('Exportar CSV: selecciona al menos un documento.', 'warn'); return; }
        var p = new URLSearchParams();
        p.set('scope', 'seleccionados'); p.set('format', 'csv'); p.set('ids', ids.join(','));
        window.location.href = U.export + '?' + p.toString();
        status('Exportando ' + plural(ids.length, 'documento', 'documentos') + ' a CSV', 'ok');
    }
    function cancelDocs(ids) {
        ids = (ids || []).filter(Boolean);
        if (!ids.length) { status('Cancelar: selecciona al menos un documento.', 'warn'); return; }
        var rows = ids.map(function (id) { return grid.rowById(id); }).filter(Boolean);
        var ok = rows.filter(function (r) { return r.cancellable; }).length;
        SAP.confirm({
            title: 'Cancelar ' + plural(ids.length, 'cuenta por pagar', 'cuentas por pagar'),
            message: 'Solo se cancelan documentos sin pagos aplicados (' + ok + ' de ' + ids.length + '). Quedan con estatus «Cancelada» y conservan su folio y su historial.',
            confirmLabel: 'Cancelar documentos', danger: true
        }).then(function (yes) {
            if (!yes) return;
            fetchJson(U.bulkCancel, { method: 'POST', body: { ids: ids } }).then(function (res) {
                var d = res.data || {};
                if (!res.ok) { status(d.message || 'No se pudo cancelar.', 'bad'); return; }
                status(d.message, d.cancelled && d.cancelled.length ? 'ok' : 'warn');
                grid.setChecked([]); grid.reload();
            });
        });
    }
    function askDelete(ids) {
        ids = (ids || []).filter(Boolean);
        if (!ids.length) { status('Eliminar: selecciona una o más filas', 'warn'); return; }
        if (!SAP.payablesDelete) { status('El diálogo de eliminar no está disponible.', 'bad'); return; }
        SAP.payablesDelete.open({ ids: ids, onDone: function () { grid.setChecked([]); grid.reload(); } });
    }

    // ── Menú de la fila (M.rowMenu) ───────────────────────────────────────
    var rowMenu = null;
    function closeRowMenu() {
        if (!rowMenu) return;
        rowMenu.el.remove(); rowMenu = null;
        document.removeEventListener('mousedown', outsideRowMenu, true);
        syncAlvPressed();
    }
    function outsideRowMenu(e) { if (rowMenu && !rowMenu.el.contains(e.target) && !(rowMenu.inBar && alvBtn('row-menu').contains(e.target))) closeRowMenu(); }
    /** [id, texto, url|null, motivo deshabilitado|null, peligro]. Ver / Editar / Copiar + M.rowMenu + Eliminar. */
    function rowItems(row) {
        var payOk = cfg.canPay && cfg.pay && U.payBatch && row.open && row.balance > 0;
        return [
            ['view', 'Ver', tpl(U.show, row.id)],
            cfg.canEdit ? ['edit', 'Editar', row.status === 'cancelada' ? null : tpl(U.edit, row.id), row.status === 'cancelada' ? 'Un documento cancelado no se puede editar' : null] : null,
            cfg.canCreate ? ['copy', 'Copiar', withQuery(U.create, { copy: row.id })] : null,
            ['-'],
            ['statement', 'Estado de cuenta del proveedor', U.statement && row.supplier_id ? tpl(U.statement, row.supplier_id) : null, U.statement ? null : 'No disponible'],
            ['pay', 'Registrar pago', null,
                payOk ? null : (!cfg.canPay ? 'Tu rol no puede registrar pagos' : 'Sin saldo por pagar')],
            ['po', 'Ver orden de compra', row.purchase_order_id && U.po && cfg.canPo ? tpl(U.po, row.purchase_order_id) : null,
                !row.purchase_order_id ? 'Sin orden de compra ligada' : (!cfg.canPo ? 'Tu rol no puede ver órdenes de compra' : null)],
            ['aging', 'Antigüedad de saldos del proveedor', U.aging ? withQuery(U.aging, { party: row.supplier_id }) : null, U.aging ? null : 'No disponible'],
            cfg.canDelete ? ['-'] : null,
            cfg.canDelete ? ['delete', 'Eliminar', null, null, true] : null
        ].filter(Boolean);
    }
    function openRowMenu(row, pos) {
        closeRowMenu();
        var el = document.createElement('div');
        el.className = 'pl-menu pv-rowmenu' + (pos ? ' pl-menu--row' : '');
        el.setAttribute('role', 'menu');
        el.setAttribute('aria-label', 'Acciones de ' + row.number);
        el.innerHTML = rowItems(row).map(function (it) {
            if (it[0] === '-') return '<div class="pv-rowmenu__sep" role="separator"></div>';
            if (it[2]) return '<a role="menuitem" class="pl-mi" href="' + esc(it[2]) + '" data-rm="' + it[0] + '">' + esc(it[1]) + '</a>';
            return '<button type="button" role="menuitem" class="pl-mi' + (it[4] ? ' pl-mi--danger' : '') + '" data-rm="' + it[0] + '"' + (it[3] ? ' disabled title="' + esc(it[3]) + '"' : '') + '>' + esc(it[1]) + '</button>';
        }).join('');
        if (pos) {
            document.body.appendChild(el);
            var w = el.offsetWidth, h = el.offsetHeight;
            el.style.left = Math.min(pos.x, window.innerWidth - w - 8) + 'px';
            el.style.top = (pos.y + h > window.innerHeight - 8 ? Math.max(8, pos.y - h) : pos.y) + 'px';
        } else {
            $('[data-rowmenu-wrap]').appendChild(el);
        }
        rowMenu = { el: el, inBar: !pos };
        syncAlvPressed();
        el.addEventListener('click', function (e) {
            var it = e.target.closest('[data-rm]');
            if (!it || it.disabled) return;
            if (it.getAttribute('data-rm') === 'delete') { e.preventDefault(); closeRowMenu(); askDelete([row.id]); return; }
            if (it.getAttribute('data-rm') === 'pay') { e.preventDefault(); closeRowMenu(); registerPayment([row]); return; }
            if (!e.ctrlKey && !e.metaKey) { e.preventDefault(); closeRowMenu(); go(it.getAttribute('href')); return; }
            closeRowMenu();
        });
        el.addEventListener('keydown', function (e) {
            var items = $$('.pl-mi:not([disabled])', el), i = items.indexOf(document.activeElement);
            if (e.key === 'Escape') { e.preventDefault(); closeRowMenu(); grid.focusEl.focus(); }
            if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
        });
        var first = el.querySelector('.pl-mi:not([disabled])'); if (first) first.focus();
        document.addEventListener('mousedown', outsideRowMenu, true);
    }
    grid.focusEl.addEventListener('keydown', function (e) {
        if ((e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) && grid.activeRow()) {
            e.preventDefault();
            var td = grid.tbody.querySelector('tr[data-ri="' + grid.active.r + '"] td[data-ci="' + grid.active.c + '"]');
            var r = td ? td.getBoundingClientRect() : { left: 100, bottom: 100 };
            openRowMenu(grid.activeRow(), { x: r.left, y: r.bottom });
            return;
        }
        if (e.key === 'Enter' && !e.shiftKey && !e.ctrlKey && e.target === grid.table && grid.activeRow()) {
            e.preventDefault(); e.stopImmediatePropagation(); openDoc(grid.activeRow());
        }
        if (e.key === 'F2') { e.preventDefault(); e.stopImmediatePropagation(); if (grid.activeRow()) openDoc(grid.activeRow(), 'editar'); }
    }, true);

    // ── Diálogos de la hoja (columnas, guardar layout) ────────────────────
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
            if (document.querySelector('.sap-backdrop--f4')) return;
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
    function openColumnsDialog() {
        var h = modal({
            labelId: 'pv-shc-t', width: 580, top: 120,
            html: '<div class="pl-dlg__head"><div class="pl-dlg__titles"><h2 id="pv-shc-t" class="pl-dlg__title">Elegir columnas y layout</h2>' +
                '<span class="pl-dlg__sub">Folio es la columna clave: siempre visible y fija a la izquierda.</span></div>' +
                '<button type="button" class="pl-dlg__x" data-dlg-close aria-label="Cerrar elegir columnas">' + svg(I.x, 18) + '</button></div>' +
                '<div class="pl-cols__bar"><label>Layout <select data-f4 data-c-lay></select></label><span class="pl-cols__count" data-c-count></span></div>' +
                '<ul class="pl-cols" data-c-list></ul>' +
                '<div class="pl-dlg__foot pl-dlg__foot--split"><div><button type="button" class="pl-btn2 pl-btn2--lg" data-c-reset>Restablecer layout</button>' +
                '<button type="button" class="pl-btn2 pl-btn2--lg" data-c-save>Guardar como variante…</button></div>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-dlg-close>Listo</button></div>'
        });
        var el = h.el, laySel = el.querySelector('[data-c-lay]');
        if (window.SAP && window.SAP.layoutDefault) window.SAP.layoutDefault(laySel, { layouts: function () { return layouts; }, url: function (id) { return layoutsUrl(id); } });
        function draw() {
            var cols = grid.allColumns, nKey = cols.filter(function (c) { return c.frozen; }).length;
            el.querySelector('[data-c-count]').textContent = 'COLUMNAS · ' + cols.filter(function (c) { return c.visible; }).length + ' de ' + cols.length + ' visibles';
            el.querySelector('[data-c-list]').innerHTML = cols.map(function (c, i) {
                var name = c.title || c.label;
                return '<li><label><input type="checkbox" data-c-vis="' + c.key + '"' + (c.visible ? ' checked' : '') + (c.frozen ? ' disabled' : '') + '>' +
                    '<span style="font-weight:' + (c.frozen ? '700' : '400') + '">' + esc(name) + '</span>' + (c.frozen ? '<span class="pl-cols__key">Clave · fija</span>' : '') + '</label>' +
                    '<span class="pl-cols__w">' + grid.width(c) + ' px</span>' +
                    '<button type="button" class="pl-cols__mv" data-c-up="' + c.key + '" aria-label="Subir ' + esc(name) + '"' + (c.frozen || i <= nKey ? ' disabled' : '') + '>' + svg(I.up, 15) + '</button>' +
                    '<button type="button" class="pl-cols__mv" data-c-down="' + c.key + '" aria-label="Bajar ' + esc(name) + '"' + (c.frozen || i === cols.length - 1 ? ' disabled' : '') + '>' + svg(I.down, 15) + '</button></li>';
            }).join('');
            laySel.innerHTML = allVariants().map(function (v) { return '<option value="' + esc(v.id) + '">' + esc(v.name) + (v.is_default ? ' (predeterminada)' : '') + '</option>'; }).join('');
            laySel.value = currentVariant;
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
    function openSaveLayoutDialog() {
        var cur = layouts.filter(function (l) { return String(l.id) === currentVariant; })[0];
        var h = modal({
            labelId: 'pv-sl-t', width: 460, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="pv-sl-t" class="pl-dlg__title">Guardar layout como variante</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>Nombre del layout</span>' +
                '<input class="pl-in" type="text" maxlength="60" data-l-name autofocus placeholder="Ej. Vencidas en USD" value="' + esc(cur ? cur.name : '') + '"></label>' +
                '<label class="pl-chk"><input type="checkbox" data-l-default' + (cur && cur.is_default ? ' checked' : '') + '> Usar como predeterminada al abrir Cuentas por pagar</label>' +
                '<p class="pl-note">Se guarda: columnas visibles, orden y anchos, los filtros y las filas por página.</p>' +
                '<span class="pl-err" data-l-error hidden></span></div>' +
                '<div class="pl-dlg__foot"><button type="button" class="pl-btn2 pl-btn2--lg" data-dlg-close>Cancelar</button>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-l-save>Guardar layout</button></div>'
        });
        var el = h.el, name = el.querySelector('[data-l-name]'), saveBtn = el.querySelector('[data-l-save]');
        var sync = function () { saveBtn.disabled = !name.value.trim(); };
        name.addEventListener('input', sync); sync();
        var save = function () {
            var n = name.value.trim(), err = el.querySelector('[data-l-error]');
            if (!n) { err.textContent = 'Escribe un nombre para el layout.'; err.hidden = false; return; }
            var conf = grid.layoutSnapshot();
            conf.query = queryOnly();
            var body = { grid: GRID, name: n, is_default: el.querySelector('[data-l-default]').checked, config: conf };
            var same = layouts.filter(function (l) { return l.name.toLowerCase() === n.toLowerCase(); })[0];
            saveBtn.disabled = true;
            (same ? fetchJson(layoutsUrl(same.id), { method: 'PUT', body: body }) : fetchJson(layoutsUrl(), { method: 'POST', body: body })).then(function (res) {
                if (!res.ok) {
                    var errs = res.data && res.data.errors;
                    err.textContent = errs ? errs[Object.keys(errs)[0]][0] : ((res.data && res.data.message) || 'No se guardó el layout.');
                    err.hidden = false; saveBtn.disabled = false;
                    return;
                }
                var id = same ? same.id : res.data.id;
                h.close();
                variantDirty = false;
                loadLayouts(id).then(function () { syncStatusMeta(); syncUrl(); });
                status('Layout «' + n + '» guardado como variante de la hoja', 'ok');
            });
        };
        name.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
        saveBtn.addEventListener('click', save);
    }

    // Excel de la barra ALV: filas filtradas con las columnas visibles (exportación compartida de la capa SAP).
    function cellText(r, c) {
        switch (c.key) {
            case 'total': return fmt$(r.total) + ' ' + r.currency;
            case 'paid_amount': return fmt$(r.paid_amount);
            case 'balance': return fmt$(r.balance);
            case 'age': return r.age_label;
            case 'status': return r.status_label;
            case 'supplier_invoice': return r.invoice_text;
            default: return r[c.key] == null ? '' : String(r[c.key]);
        }
    }
    function exportSheet() {
        var p = grid.params();
        p.set('page', 1); p.set('per_page', 'all');
        var cols = grid.visibleColumns();
        if (!U.tableExport) { openExport(); status('Exportar a Excel: el formato del diseño de Cuentas por pagar es CSV', 'info'); return; }
        fetchJson(U.data + '?' + p.toString()).then(function (res) {
            if (!res.ok || !res.data) { status('No se pudo exportar la hoja.', 'bad'); return; }
            var rows = res.data.rows.map(function (r) { return cols.map(function (c) { return cellText(r, c); }); });
            var f = document.createElement('form');
            f.method = 'POST'; f.action = U.tableExport; f.style.display = 'none';
            var add = function (n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
            var mt = document.querySelector('meta[name="csrf-token"]');
            add('_token', mt ? mt.getAttribute('content') : '');
            add('title', 'Cuentas por pagar hoja');
            add('payload', JSON.stringify({ columns: cols.map(function (c) { return c.title || c.label; }), rows: rows }));
            document.body.appendChild(f); f.submit(); f.remove();
            status('Exportando ' + plural(rows.length, 'fila', 'filas') + ' × ' + plural(cols.length, 'columna', 'columnas') + ' a Excel', 'ok');
        });
    }

    // ── Panel «Exportar cuentas por pagar» (M.exportar: CSV · Documento / Importes) ──
    var EX = (function () {
        var box = document.querySelector('[data-pv-export]');
        if (!box) return null;
        var X = function (s) { return box.querySelector(s); };
        var ui = {
            headsub: X('[data-ex-headsub]'), scopes: X('[data-ex-scopes]'), formats: X('[data-ex-formats]'), name: X('[data-ex-name]'), ext: X('[data-ex-ext]'),
            colcount: X('[data-ex-colcount]'), q: X('[data-ex-q]'), groups: X('[data-ex-groups]'), running: X('[data-ex-running]'), idle: X('[data-ex-idle]'),
            runtext: X('[data-ex-runtext]'), pct: X('[data-ex-pct]'), bar: X('[data-ex-bar]'), summain: X('[data-ex-summain]'), sumsub: X('[data-ex-sumsub]'),
            err: X('[data-ex-err]'), go: X('[data-ex-go]')
        };
        var urls = { columns: box.getAttribute('data-columns-url'), exp: box.getAttribute('data-export-url') };
        var st = null, catalog = null, prevFocus = null, keepCols = null;
        function nrm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
        function fmt() { return (catalog && catalog.formats || [])[0] || { id: 'csv', label: 'CSV', ext: '.csv' }; }
        function count() { return st.scope === 'seleccionados' ? st.ids.length : (st.scope === 'filtrados' ? (st.counts.filtered || 0) : (st.counts.all || 0)); }
        function fileName() { return (ui.name.value.trim() || catalog.filename) + fmt().ext; }
        function cols() { return catalog.columns.filter(function (c) { return st.cols[c.id]; }).map(function (c) { return c.id; }); }
        function place() {
            var bar = document.querySelector('.sap-actionbar'), sb = document.querySelector('.sap-statusbar');
            box.style.setProperty('--dv2-ex-top', (bar ? Math.max(0, Math.round(bar.getBoundingClientRect().bottom)) : 108) + 'px');
            box.style.setProperty('--dv2-ex-bottom', (sb ? Math.max(0, Math.round(window.innerHeight - sb.getBoundingClientRect().top)) : 28) + 'px');
        }
        function dot() { return '<span class="dv2-ex__dot" aria-hidden="true"><span></span></span>'; }
        function renderScopes() {
            var list = [
                ['todos', 'Todas', st.counts.all || 0, 'Todas las cuentas por pagar', false],
                ['filtrados', 'Filtradas', st.counts.filtered || 0, st.filtered ? 'Los filtros activos de la hoja' : 'No hay filtros activos', !st.filtered || !st.counts.filtered],
                ['seleccionados', 'Seleccionadas', st.ids.length, st.ids.length ? 'Los documentos marcados' : 'Marca filas en la hoja', !st.ids.length]
            ];
            ui.scopes.innerHTML = list.map(function (s) {
                return '<button type="button" role="radio" class="dv2-ex__scope" data-scope="' + s[0] + '" aria-checked="' + (st.scope === s[0]) + '"' + (s[4] ? ' disabled' : '') + '>' + dot() +
                    '<span class="dv2-ex__scopebody"><span class="dv2-ex__scopetop"><b>' + s[1] + '</b><span class="dv2-ex__count">' + s[2] + '</span></span><span class="dv2-ex__scopesub">' + esc(s[3]) + '</span></span></button>';
            }).join('');
        }
        function renderFormats() {
            ui.formats.innerHTML = catalog.formats.map(function (f) {
                return '<button type="button" role="radio" class="dv2-ex__fmt" data-format="' + f.id + '" aria-checked="true" title="' + esc(f.help) + '">' + esc(f.label) + ' <span>' + esc(f.ext) + '</span></button>';
            }).join('');
            ui.ext.textContent = fmt().ext;
        }
        function renderGroups() {
            var q = nrm(ui.q.value.trim()), any = false;
            ui.groups.innerHTML = catalog.groups.map(function (g) {
                var cs = catalog.columns.filter(function (c) { return c.group === g.id; });
                var shown = cs.filter(function (c) { return !q || nrm(c.label).indexOf(q) >= 0; });
                if (shown.length) any = true;
                var n = cs.filter(function (c) { return st.cols[c.id]; }).length, allOn = n === cs.length;
                return '<div class="dv2-ex__group"' + (shown.length ? '' : ' hidden') + '><div class="dv2-ex__ghead"><b>' + esc(g.label) + '</b><span>' + n + ' de ' + cs.length + '</span>' +
                    '<button type="button" class="dv2-ex__gbtn" data-group="' + g.id + '" data-on="' + (allOn ? '0' : '1') + '">' + (allOn ? 'Ninguna' : 'Todas') + '</button></div>' +
                    '<div class="dv2-ex__gcols">' + shown.map(function (c) { return '<label class="dv2-ex__c"><input type="checkbox" data-col="' + c.id + '"' + (st.cols[c.id] ? ' checked' : '') + '>' + esc(c.label) + '</label>'; }).join('') + '</div></div>';
            }).join('') + '<div class="dv2-ex__nomatch"' + (q && !any ? '' : ' hidden') + '>Ninguna columna coincide con «' + esc(ui.q.value.trim()) + '».</div>';
        }
        function renderSummary() {
            var n = count(), c = cols().length;
            ui.colcount.textContent = c + ' de ' + catalog.columns.length + ' columnas';
            ui.headsub.textContent = plural(n, 'documento', 'documentos') + ' · ' + plural(c, 'columna', 'columnas') + ' · CSV';
            ui.summain.textContent = plural(n, 'documento', 'documentos') + ' · ' + plural(c, 'columna', 'columnas');
            ui.sumsub.textContent = fileName();
            ui.go.disabled = !c || !n || st.running;
        }
        function renderAll() { renderScopes(); renderFormats(); renderGroups(); renderSummary(); }
        function filtersQuery(f) {
            return Object.keys(f).map(function (k) { return 'filters[' + encodeURIComponent(k) + ']=' + encodeURIComponent(f[k]); }).join('&');
        }
        function open(o) {
            prevFocus = document.activeElement;
            var f = queryOnly();
            st = { scope: o.scope, ids: o.ids || [], filters: f, filtered: Object.keys(f).length > 0, counts: { all: 0, filtered: null }, cols: null, running: false, ctrl: null };
            place();
            box.hidden = false;
            ui.headsub.textContent = 'Contando documentos…';
            ui.err.hidden = true;
            status('Exportar cuentas por pagar: elige alcance, formato y columnas', 'info');
            var qs = filtersQuery(f);
            fetchJson(urls.columns + (qs ? '?' + qs : '')).then(function (r) {
                if (!st) return;
                if (!r.ok || !r.data) throw new Error((r.data && r.data.message) || 'No se pudo preparar la exportación.');
                catalog = r.data;
                st.counts = catalog.counts || st.counts;
                st.cols = {};
                catalog.columns.forEach(function (c) { st.cols[c.id] = keepCols ? !!keepCols[c.id] : !!c.default; });
                if (!ui.name.value.trim() || ui.name.getAttribute('data-auto') === '1') { ui.name.value = catalog.filename; ui.name.setAttribute('data-auto', '1'); }
                if (st.scope === 'seleccionados' && !st.ids.length) st.scope = st.filtered ? 'filtrados' : 'todos';
                if (st.scope === 'filtrados' && !(st.filtered && st.counts.filtered)) st.scope = 'todos';
                renderAll();
                var first = ui.scopes.querySelector('[aria-checked="true"]') || ui.scopes.querySelector('button:not([disabled])');
                if (first) first.focus();
            }).catch(function (e) { ui.headsub.textContent = ''; ui.err.textContent = e.message; ui.err.hidden = false; });
        }
        function close(msg) {
            if (!st) return;
            if (st.ctrl) st.ctrl.abort();
            if (st.cols) keepCols = st.cols;
            st = null;
            box.hidden = true;
            status(msg || 'Regresaste a Cuentas por pagar', 'info');
            if (prevFocus && prevFocus.focus) { try { prevFocus.focus(); } catch (e) { /* nada */ } }
        }
        function setRunning(on, file) {
            st.running = on; ui.running.hidden = !on; ui.idle.hidden = on;
            if (on) { ui.runtext.textContent = 'Generando ' + file + '…'; ui.pct.textContent = '60 %'; ui.bar.style.width = '60%'; }
            renderSummary();
        }
        function run() {
            if (!st || st.running || !catalog || !st.cols) return;
            var c = cols();
            if (!c.length || !count()) return;
            var file = fileName();
            var p = new URLSearchParams();
            p.set('scope', st.scope); p.set('format', 'csv'); p.set('filename', ui.name.value.trim() || catalog.filename);
            c.forEach(function (id) { p.append('columns[]', id); });
            if (st.scope === 'seleccionados') p.set('ids', st.ids.join(','));
            if (st.scope === 'filtrados') Object.keys(st.filters).forEach(function (k) { p.set('filters[' + k + ']', st.filters[k]); });
            var ctrl = window.AbortController ? new AbortController() : null;
            st.ctrl = ctrl;
            ui.err.hidden = true;
            setRunning(true, file);
            fetch(urls.exp + '?' + p.toString(), {
                credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/csv, application/json' }
            }).then(function (r) {
                var type = r.headers.get('Content-Type') || '';
                if (!r.ok || type.indexOf('application/json') >= 0) {
                    return r.text().then(function (t) { var msg = 'No se pudo exportar.'; try { msg = JSON.parse(t).message || msg; } catch (e) { /* nada */ } throw new Error(msg); });
                }
                return r.blob().then(function (blob) { return { blob: blob, name: file }; });
            }).then(function (f) {
                var url = URL.createObjectURL(f.blob);
                var a = document.createElement('a'); a.href = url; a.download = f.name; document.body.appendChild(a); a.click(); a.remove();
                setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
                if (st) { setRunning(false); close('Exportación lista · ' + f.name); }
                status('Exportación lista · ' + f.name, 'ok');
            }).catch(function (e) {
                if (!st) return;
                setRunning(false);
                if (e && e.name === 'AbortError') { status('Exportación cancelada', 'warn'); return; }
                ui.err.textContent = e.message || 'No se pudo exportar.'; ui.err.hidden = false;
                status(e.message || 'No se pudo exportar.', 'bad');
            });
        }
        box.addEventListener('mousedown', function (e) { if (e.target === box && st && !st.running) close(); });
        box.addEventListener('click', function (e) {
            if (!st) return;
            var t = e.target.closest('button');
            if (!t) return;
            if (t.hasAttribute('data-ex-close')) return close();
            if (t.hasAttribute('data-ex-go')) return run();
            if (t.hasAttribute('data-ex-cancelrun')) { if (st.ctrl) st.ctrl.abort(); return; }
            if (!catalog || !st.cols) return;
            if (t.hasAttribute('data-scope') && !t.disabled) { st.scope = t.getAttribute('data-scope'); renderScopes(); renderSummary(); return; }
            if (t.hasAttribute('data-ex-all') || t.hasAttribute('data-ex-none')) { var on = t.hasAttribute('data-ex-all'); catalog.columns.forEach(function (c) { st.cols[c.id] = on; }); renderGroups(); renderSummary(); return; }
            if (t.hasAttribute('data-group')) {
                var g = t.getAttribute('data-group'), v = t.getAttribute('data-on') === '1';
                catalog.columns.forEach(function (c) { if (c.group === g) st.cols[c.id] = v; });
                renderGroups(); renderSummary();
            }
        });
        box.addEventListener('change', function (e) {
            var c = e.target.closest('[data-col]');
            if (!c || !st || !st.cols) return;
            st.cols[c.getAttribute('data-col')] = c.checked;
            renderGroups(); renderSummary();
            var again = box.querySelector('[data-col="' + c.getAttribute('data-col') + '"]'); if (again) again.focus();
        });
        ui.q.addEventListener('input', function () { if (st && st.cols) renderGroups(); });
        ui.name.addEventListener('input', function () { ui.name.setAttribute('data-auto', '0'); if (st && catalog) renderSummary(); });
        document.addEventListener('keydown', function (e) {
            if (!st || box.hidden) return;
            if (SAP.dialog && SAP.dialog.top && SAP.dialog.top()) return;
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); e.stopPropagation(); run(); return; }
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if (st.running && st.ctrl) st.ctrl.abort(); else close(); return; }
            if (e.key === 'Tab') {
                var f = Array.prototype.slice.call(box.querySelectorAll('button:not([disabled]), input:not([disabled])')).filter(function (n) { return n.offsetParent !== null; });
                if (!f.length) return;
                if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
                else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
            }
        }, true);
        window.addEventListener('resize', function () { if (st) place(); });
        return { open: open };
    })();
    function openExport() {
        if (!EX) { status('El panel de exportar no está disponible.', 'bad'); return; }
        var ids = grid.checkedIds();
        EX.open({ scope: ids.length > 1 ? 'seleccionados' : 'filtrados', ids: ids.length > 1 ? ids : [] });
    }

    // ── Barra SAP ──────────────────────────────────────────────────────────
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        var one = curRow();
        switch (id) {
            case 'view': if (one) openDoc(one); else status('Ver: selecciona una sola fila', 'warn'); break;
            case 'edit': if (one) openDoc(one, 'editar'); else status('Editar: selecciona una sola fila', 'warn'); break;
            case 'copy': if (one) go(withQuery(U.create, { copy: one.id })); else status('Copiar: selecciona una sola fila', 'warn'); break;
            case 'delete': askDelete(targetIds()); break;
            case 'search': toggleFilterPop('f:q'); status('Escribe para buscar en cuentas por pagar · Enter aplica', 'info'); break;
            case 'refresh': grid.reload(); status('Datos actualizados · ' + (SAP.util && SAP.util.hhmm ? SAP.util.hhmm() : ''), 'ok'); break;
            case 'export': openExport(); break;
            case 'print': window.print(); break;
        }
    });

    // ── Arranque: ?variante=, filtros de la URL o el layout predeterminado del usuario ──
    syncAlvPressed();
    drawVariantSelect();
    loadLayouts().then(function (ls) {
        var slug = cfg.initialVariant || '';
        var fromUrl = Object.keys(cfg.initialQuery || {}).length > 0;
        var builtin = slug && allVariants().filter(function (v) { return v.builtin && v.slug === slug; })[0];
        if (builtin && !fromUrl) return applyVariant(builtin.id);
        var def = ls.filter(function (l) { return l.is_default; })[0];
        if (def && !fromUrl) return applyVariant(def.id);
        renderChips(); renderKpis(); syncStatusMeta();
        return grid.load();
    }).then(function () { if (cfg.openExport) openExport(); });
})();
