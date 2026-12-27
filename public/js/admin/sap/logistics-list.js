/*
 * Logística v2 — Vista general compartida por Envíos, Recolecciones y Paqueterías (Logistica-*.dc.html, pantalla listado).
 * Mismo motor que Pagos v2 (payments-list.js): SAP.Grid de solo lectura, indicadores que filtran (M.kpis), «Mostrar»
 * con «Otro…», variantes del diseño (M.variants) + layouts guardados (sap_grid_layouts, grid=<gridKey>), barra de la
 * hoja (detalle, orden, filtro por columna o por campo, Σ, columnas, guardar layout, Excel, imprimir, acciones de la
 * fila), chips de filtros, pie con paginación, acciones en lote (M.bulk), menú de fila (M.rowMenu, armado por el
 * servidor en row.menu) y, si la pantalla lo trae, Exportar (CSV con alcance y columnas por grupo).
 * Diálogos propios: «Cambiar estatus» (cfg.status) y «Asignar chofer» (cfg.driver). Eliminar: SAP.logisticsDelete.
 * Expone window.SAP_LIST = { grid, reload(), selectedIds(), clearSelection() }.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-lgx-list]');
    if (!root || !window.SAP || !SAP.Grid) return;
    var cfg = JSON.parse(root.querySelector('[data-lgx-config]').textContent);
    var U = cfg.urls;
    var GRID = cfg.gridKey;
    var N = cfg.noun || { one: 'fila', many: 'filas' };
    var DEFAULT_VARIANT = 'v:' + ((cfg.variants && cfg.variants[0] && cfg.variants[0].slug) || 'estandar');
    var $ = function (s, c) { return (c || root).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function fetchJson(url, opts) { return SAP.fetchJson(url, opts); }
    var intf = new Intl.NumberFormat('es-MX');
    var money = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function plural(n, one, many) { return intf.format(n) + ' ' + (n === 1 ? one : many); }
    function nouns(n) { return plural(n, N.one, N.many); }
    function svg(d, size, sw) { return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>'; }
    function tpl(u, id) { return u ? u.replace('__ID__', id) : null; }
    function go(url) { if (!url) return; if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }
    var I = { x: 'M18 6 6 18M6 6l12 12', up: 'm18 15-6-6-6 6', down: 'm6 9 6 6 6-6', empty: 'm13.5 8.5-5 5M8.5 8.5l5 5M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3' };
    var FIELDS = cfg.filters || [];
    var FKEYS = FIELDS.map(function (f) { return f.key; });
    function optLabel(f, v) { var o = (f.options || []).filter(function (x) { return String(x.value) === String(v); })[0]; return o ? o.label : v; }
    function pill(text, tone, dot) { return '<span class="pv-pill pv-pill--' + esc(tone || 'neu') + '">' + (dot ? '<span class="pv-pill__dot"></span>' : '') + esc(text) + '</span>'; }

    // ── Hoja (SAP.Grid) ────────────────────────────────────────────────────
    var grid = new SAP.Grid($('[data-grid]'), {
        columns: cfg.columns,
        dataUrl: U.data,
        perPage: cfg.perPageDefault,
        canEdit: false,
        initialActiveKey: cfg.keyCol,
        query: Object.assign({}, cfg.initialQuery || {}),
        onLink: function (row) { openDoc(row); },
        onStatus: function (m, t) { status(gridText(m), t); },
        onData: function (d) { renderFooter(d); renderKpis(d.kpis); syncUrl(); },
        onCheck: function (ids) { renderBatch(ids); renderToolTips(); },
        onSelectionInfo: function (txt) { $('[data-sel-info]').textContent = gridText(txt); renderToolTips(); },
        onFiltersChange: function () { renderChips(); },
        onLayoutChange: function () { markVariantDirty(); syncAlvPressed(); },
        onContextMenu: function (row, x, y) { openRowMenu(row, { x: x, y: y }); },
        rowClass: function (row) { return row.row_class || ''; },
        emptyHtml: emptyHtml
    });
    grid.table.setAttribute('aria-label', 'Hoja de ' + N.many + ': flechas para moverte, Shift para seleccionar un rango, Enter o doble clic abre la ficha');

    function gridText(m) {
        return String(m || '')
            .replace('Tu rol no puede editar productos.', 'La hoja es de solo lectura: doble clic o Enter abre la ficha.')
            .replace(/ no se edita en la hoja\./, ' se cambia en la ficha (doble clic).')
            .replace(/productos/g, N.many).replace(/producto/g, N.one);
    }
    grid.onDblClick = function (e) {
        if (e.target.closest('[data-resize]')) return SAP.Grid.prototype.onDblClick.call(this, e);
        var cell = this.cellFromEvent(e);
        var row = cell && this.rows[cell.r];
        if (row) openDoc(row);
    };
    var baseRender = grid.render;
    grid.render = function () { baseRender.apply(this, arguments); decorate(); };

    /** Celdas del diseño: píldoras (render:'pill'), insignia (render:'badge'), monoespaciado y negritas. */
    function decorate() {
        var cols = grid.visibleColumns();
        $$('tr[data-ri]', grid.tbody).forEach(function (tr) {
            var row = grid.rows[+tr.getAttribute('data-ri')];
            if (!row) return;
            $$('td[data-ci]', tr).forEach(function (td) {
                var c = cols[+td.getAttribute('data-ci')];
                if (!c) return;
                td.classList.add('lgx-c-' + c.key);
                if (c.mono) td.classList.add('lgx-mono');
                if (c.bold) td.classList.add('lgx-bold');
                var sp = td.querySelector('span') || td;
                if (c.render === 'pill') {
                    var lk = c.labelKey || (c.key + '_label'), tk = c.toneKey || (c.key + '_tone');
                    sp.innerHTML = pill(row[lk], row[tk], c.dot !== false);
                } else if (c.render === 'stars') {
                    var n = Math.max(0, Math.min(5, parseInt(row[c.key], 10) || 0));
                    sp.innerHTML = '<span class="lgx-stars" role="img" aria-label="' + n + ' de 5 estrellas"><span class="lgx-stars__on">' + '★★★★★'.slice(0, n) + '</span>' + '★★★★★'.slice(0, 5 - n) + '</span>';
                } else if (c.render === 'badge') {
                    sp.innerHTML = '<span class="lgx-badge" style="background:' + esc(row.bg_color || '#f0f1f3') + ';color:' + esc(row.text_color || '#374151') + '">' + esc(row.initials || '—') + '</span>';
                } else if (c.render === 'thumb') {
                    sp.innerHTML = row.thumb ? '<img class="lgx-thumb" src="' + esc(row.thumb) + '" alt="" loading="lazy">' : '<span class="lgx-badge" style="background:#f0f1f3;color:#4b5563">' + esc(row.initials || '—') + '</span>';
                } else if (c.titleKey && row[c.titleKey]) {
                    td.title = row[c.titleKey];
                }
                if (c.tree) td.style.paddingLeft = (8 + 18 * (+row.indent || 0)) + 'px';
                if (c.type === 'money' && row[c.key] !== null && row[c.key] !== undefined) sp.textContent = '$' + money.format(+row[c.key] || 0);
            });
        });
    }

    window.SAP_LIST = {
        grid: grid,
        reload: function () { return grid.reload(); },
        selectedIds: function () { return targetIds(); },
        clearSelection: function () { grid.setChecked([]); }
    };

    function openDoc(row, tab) { if (row) go(tpl(U.show, row.id) + (tab ? '?tab=' + tab : '')); }
    function targetIds() {
        var ids = grid.checkedIds();
        if (!ids.length && grid.activeRow()) ids = [grid.activeRow().id];
        return ids;
    }
    function curRow() {
        var ids = grid.checkedIds();
        if (ids.length === 1) return grid.rowById(ids[0]);
        if (!ids.length) return grid.activeRow();
        return null;
    }

    // ── «Mostrar:» ─────────────────────────────────────────────────────────
    var perSel = $('[data-per-page]');
    if (SAP.perPageDefault) SAP.perPageDefault(perSel, cfg);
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

    function syncUrl() {
        if (!window.history || !history.replaceState) return;
        var p = new URLSearchParams();
        FKEYS.forEach(function (k) { var v = grid.query[k]; if (v !== undefined && v !== null && v !== '') p.set(k, v); });
        var v = curVariantDef();
        if (v && v.builtin && v.id !== DEFAULT_VARIANT) p.set('variante', v.slug);
        var qs = p.toString();
        var url = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
        if (url !== window.location.pathname + window.location.search + window.location.hash) history.replaceState(history.state, '', url);
    }

    // ── Indicadores ────────────────────────────────────────────────────────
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
            b.setAttribute('aria-pressed', k.filter !== false && sameFilter(q, k.filter || {}) && !Object.keys(grid.filters || {}).length ? 'true' : 'false');
        });
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-kpi]');
        if (!b) return;
        var k = KPIS.filter(function (x) { return x.key === b.getAttribute('data-kpi'); })[0];
        if (!k || k.filter === false) return; // filter:false = indicador solo informativo
        var on = b.getAttribute('aria-pressed') === 'true' && Object.keys(k.filter || {}).length;
        var patch = {};
        FKEYS.forEach(function (key) { patch[key] = on ? null : ((k.filter || {})[key] || null); });
        grid.filters = {};
        grid.setQuery(patch).then(function () {
            renderChips(); renderKpis();
            status(on ? 'Filtro rápido quitado' : 'Filtro rápido: ' + k.label.toLowerCase() + ' · ' + nouns(grid.total), 'info');
        });
        markVariantDirty();
    });

    // ── Variantes ──────────────────────────────────────────────────────────
    var layouts = [];
    var currentVariant = DEFAULT_VARIANT;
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
        return (cfg.variants || []).map(function (v) { return { id: 'v:' + v.slug, slug: v.slug, name: v.name, desc: v.desc, builtin: true, query: v.query || {} }; })
            .concat(layouts.map(function (l) { return { id: String(l.id), name: l.name, builtin: false, is_default: l.is_default, config: l.config || {} }; }));
    }
    function curVariantDef() { return allVariants().filter(function (v) { return v.id === currentVariant; })[0] || allVariants()[0]; }
    function variantName() { var v = curVariantDef(); return v ? v.name : 'Estándar'; }
    function drawVariantSelect() {
        varSel.innerHTML = allVariants().map(function (v) {
            return '<option value="' + esc(v.id) + '" title="' + esc(v.desc || '') + '">' + esc(v.name) + (v.is_default ? ' (predeterminada)' : '') + (v.id === currentVariant && variantDirty ? ' *' : '') + '</option>';
        }).join('');
        varSel.value = currentVariant;
        var v = curVariantDef();
        varSel.title = (v && v.desc) ? v.desc : 'Variantes del diseño y layouts guardados';
    }
    varSel.addEventListener('change', function () { applyVariant(varSel.value); });
    function applyVariant(id) {
        currentVariant = String(id || DEFAULT_VARIANT);
        var v = curVariantDef();
        var conf = v && !v.builtin ? v.config : null;
        var q = Object.assign({}, v && v.builtin ? v.query : ((conf && conf.query) || {}));
        FKEYS.forEach(function (k) { if (!(k in q)) q[k] = null; });
        grid.query = q;
        grid.filters = {};
        if (conf && conf.perPage) { if (conf.perPage !== 'all') ensurePerOption(+conf.perPage); perSel.value = String(conf.perPage); }
        else perSel.value = String(cfg.perPageDefault);
        if (!conf) grid.perPage = cfg.perPageDefault;
        variantDirty = false;
        var p = grid.applyLayout(conf);
        drawVariantSelect();
        syncStatusMeta(); syncAlvPressed(); renderChips(); renderKpis();
        if (v && currentVariant !== DEFAULT_VARIANT) status('Variante: ' + v.name + (v.desc ? ' · ' + v.desc : ''), 'info');
        return p;
    }
    function markVariantDirty() { if (!variantDirty) { variantDirty = true; syncStatusMeta(); drawVariantSelect(); } }

    // ── Barra de la hoja (ALV) ─────────────────────────────────────────────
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
        setTip('row-menu', row ? 'Acciones de ' + row.name : 'Acciones de la fila activa');
        $('[data-detail-tip]').textContent = row ? 'Abre la ficha de ' + row.name + '. También: clic en la liga, Enter o doble clic.' : 'Elige una fila para abrir su ficha.';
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
            case 'sums': showSums(); return;
            case 'columns': openColumnsDialog(); return;
            case 'save-layout': openSaveLayoutDialog(); return;
            case 'excel': exportSheet(); return;
            case 'print': window.print(); return;
            case 'row-menu':
                if (rowMenu && rowMenu.inBar) { closeRowMenu(); return; }
                if (!grid.activeRow()) { status('Elige una fila para ver sus acciones.', 'warn'); return; }
                openRowMenu(grid.activeRow(), null); return;
            case 'clear-all': clearAll(); return;
            case 'reset': applyVariant(currentVariant).then(function () { status('Se restableció la variante «' + variantName() + '»', 'info'); }); return;
        }
    });

    var filterPop = null;
    function closeFilterPop() {
        if (!filterPop) return;
        filterPop.remove(); filterPop = null;
        syncAlvPressed();
        document.removeEventListener('mousedown', outsidePop, true);
    }
    function outsidePop(e) { if (e.target.closest && e.target.closest('.sap-backdrop--f4, .sap-vh, .sap-dp-back')) return; if (filterPop && !filterPop.contains(e.target) && !alvBtn('filter').contains(e.target)) closeFilterPop(); }
    function toggleFilterPop(k0) {
        if (filterPop && !k0) { closeFilterPop(); return; }
        closeFilterPop();
        var cols = grid.visibleColumns().filter(function (c) { return c.filterable; });
        var defs = FIELDS.map(function (f) { return { v: 'f:' + f.key, t: f.label, f: f }; })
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
                if (d.f.type === 'date') { hint = d.f.label + ' (DD/MM/AAAA)'; }
                else if (d.f.type === 'search') { hint = d.f.label; ph = d.f.placeholder; }
                else { hint = 'Es igual a'; opts = [{ value: '', label: d.f.all }].concat(d.f.options || []); }
            } else {
                cur = grid.filters[d.c.key] || '';
                if (d.c.type === 'enum') { hint = 'Es igual a'; opts = [{ value: '', label: '(todos)' }].concat(d.c.options || []); }
                else if (d.c.type === 'int' || d.c.type === 'money') { hint = 'Valor («>10», «<=5», «2-8»)'; ph = 'Ej. >1'; }
                else { hint = 'Contiene el texto'; ph = ''; }
            }
            if (opts) {
                box.innerHTML = esc(hint) + '<select data-f4 class="pl-fld" data-f-input>' + opts.map(function (o) {
                    return '<option value="' + esc(o.value) + '"' + (String(cur) === String(o.value) ? ' selected' : '') + '>' + esc(o.label) + '</option>';
                }).join('') + '</select>';
            } else {
                box.innerHTML = d.f && d.f.type === 'date' ? esc(hint) + '<input type="date" data-sap-date data-f-input value="' + esc(cur) + '" autocomplete="off">' : esc(hint) + '<input type="text" data-f-input value="' + esc(cur) + '" placeholder="' + esc(ph || '') + '" autocomplete="off">';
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
                    status(val ? 'Filtro «' + d.f.label + '» aplicado: ' + nouns(grid.total) : 'Filtro «' + d.f.label + '» quitado', val ? (grid.total ? 'ok' : 'warn') : 'info');
                });
            } else {
                grid.setFilter(d.c.key, val).then(function () {
                    renderKpis();
                    status(val ? 'Filtro en ' + (d.c.title || d.c.label) + ': ' + nouns(grid.total) : 'Filtro de ' + (d.c.title || d.c.label) + ' quitado', val ? (grid.total ? 'ok' : 'warn') : 'info');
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
    function fieldFilterText(f) { var v = grid.query[f.key]; if (f.type === 'date') return f.label + ' ' + String(v).split('-').reverse().join('/'); return f.type === 'search' ? f.label + ' contiene «' + v + '»' : f.label + ': ' + optLabel(f, v); }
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
        if (!n) return esc(cfg.emptyText || ('Aún no hay ' + N.many + '.'));
        return '<div class="pl-noresults"><span class="pl-noresults__ic">' + svg(I.empty, 28, 1.8) + '</span>' +
            '<h3>Sin resultados con estos filtros</h3>' +
            '<p>Ningún registro cumple con ' + esc(plural(n, 'filtro activo', 'filtros activos')) + '. Quita algún filtro o vuelve a la variante.</p>' +
            '<div class="pl-noresults__btns"><button type="button" class="pl-btn2" data-alv="clear-all">Quitar todos los filtros</button>' +
            '<button type="button" class="pl-btnp" data-alv="reset">Restablecer</button></div></div>';
    }

    // ── Paginación y pie ───────────────────────────────────────────────────
    var lastTotals = null;
    function totalsText(t) { return (t || []).map(function (x) { return x.label + ': ' + x.value; }).join(' · '); }
    function showSums() {
        if (!lastTotals || !lastTotals.length) { status('Σ Total: no hay columnas numéricas que sumar', 'info'); return; }
        status('Σ Total de ' + nouns(grid.total) + ' filtrados: ' + totalsText(lastTotals), 'info');
    }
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
        $('[data-foot-rows]').textContent = nouns(d.total) + (d.last_page > 1 ? ' en total' : '');
        lastTotals = d.totals || null;
        $('[data-foot-totals]').textContent = totalsText(lastTotals);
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

    if (SAP.statusHint) SAP.statusHint('Hoja de ' + N.many + ' · clic en una celda; Shift+clic selecciona un rango; doble clic o Enter abre la ficha; clic derecho, acciones de la fila');
    function syncStatusMeta() { if (SAP.statusMeta) SAP.statusMeta('Hoja · Variante «' + variantName() + '»' + (variantDirty ? ' (modificada)' : '')); }

    // ── Acciones en lote (M.bulk) ──────────────────────────────────────────
    var batch = $('[data-batch]');
    var BULK = {};
    (cfg.bulk || []).forEach(function (b) { BULK[b.id] = b; });
    function renderBatch(ids) {
        batch.hidden = ids.length < 2;
        $('[data-batch-n]').textContent = plural(ids.length, 'seleccionado', 'seleccionados');
    }
    batch.addEventListener('click', function (e) {
        var b = e.target.closest('[data-batch-act]');
        if (!b || b.disabled) return;
        var id = b.getAttribute('data-batch-act');
        if (id === 'clear') { grid.setChecked([]); status('Selección quitada', 'info'); return; }
        runBulk(BULK[id], grid.checkedIds());
    });
    function runBulk(def, ids) {
        if (!def) return;
        ids = (ids || []).filter(Boolean);
        if (!ids.length && def.kind !== 'link') { status(def.label + ': selecciona al menos una fila.', 'warn'); return; }
        switch (def.kind) {
            case 'delete': askDelete(ids); break;
            case 'status': statusDialog(ids); break;
            case 'driver': driverDialog(ids); break;
            case 'export': exportCsv(ids); break;
            case 'link': go(def.url); break;
            case 'post': if (def.motivos) motivoDialog(def, ids); else postBulk({ action: def.action || def.id, ids: ids }); break;
        }
    }
    function postBulk(body) {
        return fetchJson(U.bulk, { method: 'POST', body: body }).then(function (res) {
            var d = res.data || {};
            if (!res.ok) {
                var errs = d.errors; var m = errs ? errs[Object.keys(errs)[0]][0] : d.message;
                status(m || 'No se pudo completar la acción.', 'bad'); return false;
            }
            status(d.message || 'Listo', d.skipped && d.skipped.length ? 'warn' : 'ok', { timeout: 9000 });
            grid.setChecked([]); grid.reload();
            return true;
        });
    }
    // Acción en lote que pide motivo (M.bulk[].motivos, p. ej. Reseñas: Rechazar / Ocultar): diálogo con el motivo (F4).
    function motivoDialog(def, ids) {
        var box = document.createElement('div');
        box.className = 'lgx-dlg';
        box.innerHTML = '<p class="sap-confirm__msg">' + esc(plural(ids.length, N.one + ' seleccionada', N.many + ' seleccionadas')) + '. ' + esc(def.title || '') + '</p>' +
            '<label class="sap-label">' + esc(def.motivoLabel || 'Motivo') + '</label>' + selectHtml('motivo', def.motivos, '', def.motivoBlank || 'Elige un motivo…') +
            '<span class="lgx-dlg__err" role="alert" hidden></span>';
        var err = box.querySelector('.lgx-dlg__err');
        SAP.dialog.open({
            title: def.label, content: box, layer: 'confirm', width: 440,
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: def.label, primary: true, onClick: function () {
                    var el = box.querySelector('[name="motivo"]');
                    var m = el ? String(el.value || '').trim() : '';
                    if (!m) { err.textContent = def.motivoError || 'Elige el motivo.'; err.hidden = false; return false; }
                    return postBulk({ action: def.action || def.id, ids: ids, motivo: m });
                } }
            ]
        });
    }
    function askDelete(ids) {
        ids = (ids || []).filter(Boolean);
        if (!ids.length) { status('Eliminar: selecciona una o más filas', 'warn'); return; }
        if (!SAP.logisticsDelete) { status('El diálogo de eliminar no está disponible.', 'bad'); return; }
        SAP.logisticsDelete.open({ ids: ids, deps: U.deps, destroy: U.destroy, noun: N, alt: U.alt, onDone: function () { grid.setChecked([]); grid.reload(); } });
    }

    // «Cambiar estatus» (cfg.status): una fila → sus transiciones (row.next); varias → todas, el servidor salta las que no aplican.
    function selectHtml(name, opts, cur, blank) {
        return '<select class="sap-input lgx-dlg__in" data-f4 data-f4-block name="' + name + '">' + (blank ? '<option value="">' + esc(blank) + '</option>' : '') + opts.map(function (o) {
            return '<option value="' + esc(o.value) + '"' + (String(o.value) === String(cur || '') ? ' selected' : '') + '>' + esc(o.label) + '</option>';
        }).join('') + '</select>';
    }
    function statusDialog(ids, to) {
        var S = cfg.status;
        if (!S) return;
        // Diálogo propio de la pantalla (cfg.status.dialog, p. ej. Órdenes: SAP.storeOrderStatus en store-orders.js).
        if (S.dialog && SAP[S.dialog]) {
            ids = (ids || []).filter(Boolean);
            if (!ids.length) { status('Cambiar estatus: selecciona una o más filas', 'warn'); return; }
            SAP[S.dialog].open({ config: S, ids: ids, row: ids.length === 1 ? grid.rowById(ids[0]) : null, to: to || '', onDone: function (d) {
                status(d.message || 'Estatus actualizado', d.skipped && d.skipped.length ? 'warn' : 'ok', { timeout: 9000 });
                grid.setChecked([]); grid.reload();
            } });
            return;
        }
        var one = ids.length === 1 ? grid.rowById(ids[0]) : null;
        var opts = one ? (one.next || []) : S.options;
        if (!opts.length) { status((one ? one.name : 'La fila') + ': ya no cambia de estatus.', 'warn'); return; }
        var box = document.createElement('div');
        box.className = 'lgx-dlg';
        box.innerHTML = '<p class="sap-confirm__msg">' + esc(one ? one.name + ' · estatus actual: ' + one.status_label : plural(ids.length, N.one + ' seleccionado', N.many + ' seleccionados') + '. Solo cambian los que admiten el nuevo estatus.') + (S.hint ? ' ' + esc(S.hint) : '') + '</p>' +
            '<label class="sap-label">Nuevo estatus</label>' + selectHtml('status', opts, opts[0].value) +
            (S.motivos ? '<div data-motivo><label class="sap-label">Motivo (solo incidencia)</label>' + selectHtml('motivo', S.motivos, '', 'Sin motivo') + '</div>' : '') +
            '<label class="sap-label">' + esc(S.noteLabel || 'Nota') + '</label><textarea class="sap-input lgx-dlg__area" name="note" rows="3" maxlength="2000"></textarea>' +
            '<span class="lgx-dlg__err" role="alert" hidden></span>';
        var err = box.querySelector('.lgx-dlg__err');
        var val = function (n) { var el = box.querySelector('[name="' + n + '"]'); return el ? String(el.value || '').trim() : ''; };
        SAP.dialog.open({
            title: 'Cambiar estatus', content: box, layer: 'confirm', width: 460,
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Cambiar estatus', primary: true, onClick: function () {
                    var to = val('status');
                    var need = (S.requireNote || []).indexOf(to) >= 0 && !val('note');
                    var needM = (S.requireMotivo || []).indexOf(to) >= 0 && !val('motivo');
                    if (needM || need) { err.textContent = needM ? 'Para marcar incidencia elige el motivo.' : 'Para este estatus escribe la nota de lo que pasó.'; err.hidden = false; return false; }
                    var body = { ids: ids, status: to, motivo: val('motivo') || null, note: val('note') || null };
                    return fetchJson(U.status, { method: 'POST', body: body }).then(function (res) {
                        var d = res.data || {};
                        if (!res.ok) { var errs = d.errors; err.textContent = errs ? errs[Object.keys(errs)[0]][0] : (d.message || 'No se pudo cambiar el estatus.'); err.hidden = false; return false; }
                        status(d.message || 'Estatus actualizado', d.skipped && d.skipped.length ? 'warn' : 'ok', { timeout: 9000 });
                        grid.setChecked([]); grid.reload();
                        return true;
                    });
                } }
            ]
        });
    }
    function driverDialog(ids) {
        var D = cfg.driver;
        if (!D) return;
        var box = document.createElement('div');
        box.className = 'lgx-dlg';
        box.innerHTML = '<p class="sap-confirm__msg">' + esc(plural(ids.length, N.one + ' seleccionada', N.many + ' seleccionadas')) + '. Solo cambian las abiertas (programada, en ruta, recolectada o con incidencia).</p>' +
            '<label class="sap-label">Chofer</label>' + selectHtml('driver', D.options, '', 'Sin chofer');
        SAP.dialog.open({
            title: 'Asignar chofer', content: box, layer: 'confirm', width: 440,
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Asignar', primary: true, onClick: function () {
                    return postBulk({ action: 'driver', ids: ids, driver_user_id: box.querySelector('[name="driver"]').value || null });
                } }
            ]
        });
    }

    // ── Menú de la fila (row.menu del servidor) ────────────────────────────
    var rowMenu = null;
    function closeRowMenu() {
        if (!rowMenu) return;
        rowMenu.el.remove(); rowMenu = null;
        document.removeEventListener('mousedown', outsideRowMenu, true);
        syncAlvPressed();
    }
    function outsideRowMenu(e) { if (rowMenu && !rowMenu.el.contains(e.target) && !(rowMenu.inBar && alvBtn('row-menu').contains(e.target))) closeRowMenu(); }
    function openRowMenu(row, pos) {
        closeRowMenu();
        var el = document.createElement('div');
        el.className = 'pl-menu pv-rowmenu' + (pos ? ' pl-menu--row' : '');
        el.setAttribute('role', 'menu');
        el.setAttribute('aria-label', 'Acciones de ' + row.name);
        var items = row.menu || [];
        el.innerHTML = items.map(function (it, i) {
            if (it.id === '-') return '<div class="pv-rowmenu__sep" role="separator"></div>';
            var soon = it.soon ? ' <span class="pv-soon">Propuesta</span>' : '';
            if (it.url && !it.disabled) return '<a role="menuitem" class="pl-mi" href="' + esc(it.url) + '" data-rm="' + i + '"' + (it.blank ? ' target="_blank" rel="noopener"' : '') + '>' + esc(it.label) + '</a>';
            return '<button type="button" role="menuitem" class="pl-mi' + (it.danger ? ' pl-mi--danger' : '') + '" data-rm="' + i + '"' + (it.disabled ? ' disabled title="' + esc(it.disabled) + '"' : '') + '>' + esc(it.label) + soon + '</button>';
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
            var a = e.target.closest('[data-rm]');
            if (!a || a.disabled) return;
            var it = items[+a.getAttribute('data-rm')];
            if (it.url && it.blank) { closeRowMenu(); return; }
            e.preventDefault(); closeRowMenu();
            if (it.action === 'delete') { askDelete([row.id]); return; }
            if (it.action === 'status') { statusDialog([row.id], it.to); return; }
            if (it.action === 'post') { postRow(it, row); return; }
            if (it.action === 'bulk') { runBulk(BULK[it.bulk], [row.id]); return; }
            if (it.url) go(it.url);
        });
        el.addEventListener('keydown', function (e) {
            var list = $$('.pl-mi:not([disabled])', el), i = list.indexOf(document.activeElement);
            if (e.key === 'Escape') { e.preventDefault(); closeRowMenu(); grid.focusEl.focus(); }
            if (e.key === 'ArrowDown') { e.preventDefault(); list[(i + 1) % list.length].focus(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); list[(i - 1 + list.length) % list.length].focus(); }
        });
        var first = el.querySelector('.pl-mi:not([disabled])'); if (first) first.focus();
        document.addEventListener('mousedown', outsideRowMenu, true);
    }
    function postRow(it, row) {
        fetchJson(it.post, { method: 'POST', body: it.body || {} }).then(function (res) {
            var d = res.data || {};
            if (!res.ok) { status(d.message || 'No se pudo completar la acción.', 'bad'); return; }
            status(d.message || 'Listo', 'ok');
            if (d.redirect) go(d.redirect); else grid.reload();
        });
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
    }, true);

    // ── Diálogos de la hoja (columnas, guardar layout) ─────────────────────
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
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); h.close(); }
        }
        document.addEventListener('keydown', onKey, true);
        back.addEventListener('mousedown', function (e) { if (e.target === back) h.close(); });
        dlg.addEventListener('click', function (e) { if (e.target.closest('[data-dlg-close]')) h.close(); });
        setTimeout(function () { var f = dlg.querySelector('[autofocus]') || dlg.querySelector('input,select,button'); if (f) f.focus(); }, 0);
        return h;
    }
    function openColumnsDialog() {
        var h = modal({
            labelId: 'lgx-shc-t', width: 580, top: 120,
            html: '<div class="pl-dlg__head"><div class="pl-dlg__titles"><h2 id="lgx-shc-t" class="pl-dlg__title">Elegir columnas y layout</h2>' +
                '<span class="pl-dlg__sub">La columna clave queda siempre visible y fija a la izquierda.</span></div>' +
                '<button type="button" class="pl-dlg__x" data-dlg-close aria-label="Cerrar elegir columnas">' + svg(I.x, 18) + '</button></div>' +
                '<div class="pl-cols__bar"><label>Layout <select data-f4 data-c-lay></select></label><span class="pl-cols__count" data-c-count></span></div>' +
                '<ul class="pl-cols" data-c-list></ul>' +
                '<div class="pl-dlg__foot pl-dlg__foot--split"><div><button type="button" class="pl-btn2 pl-btn2--lg" data-c-reset>Restablecer layout</button>' +
                '<button type="button" class="pl-btn2 pl-btn2--lg" data-c-save>Guardar como variante…</button></div>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-dlg-close>Listo</button></div>'
        });
        var el = h.el, laySel = el.querySelector('[data-c-lay]');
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
            labelId: 'lgx-sl-t', width: 460, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="lgx-sl-t" class="pl-dlg__title">Guardar layout como variante</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>Nombre del layout</span>' +
                '<input class="pl-in" type="text" maxlength="60" data-l-name autofocus value="' + esc(cur ? cur.name : '') + '"></label>' +
                '<label class="pl-chk"><input type="checkbox" data-l-default' + (cur && cur.is_default ? ' checked' : '') + '> Usar como predeterminada al abrir la pantalla</label>' +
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
        if (c.render === 'pill') return r[c.labelKey || (c.key + '_label')] || '';
        if (c.render === 'badge') return r.initials || '';
        if (c.render === 'stars') return r[c.labelKey || (c.key + '_label')] || '';
        if (c.type === 'enum' && c.labelKey) return r[c.labelKey] || '';
        return r[c.key] == null ? '' : String(r[c.key]);
    }
    function exportSheet() {
        var p = grid.params();
        p.set('page', 1); p.set('per_page', 'all');
        var cols = grid.visibleColumns();
        fetchJson(U.data + '?' + p.toString()).then(function (res) {
            if (!res.ok || !res.data) { status('No se pudo exportar la hoja.', 'bad'); return; }
            var rows = res.data.rows.map(function (r) { return cols.map(function (c) { return cellText(r, c); }); });
            var f = document.createElement('form');
            f.method = 'POST'; f.action = U.tableExport; f.style.display = 'none';
            var add = function (n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
            var mt = document.querySelector('meta[name="csrf-token"]');
            add('_token', mt ? mt.getAttribute('content') : '');
            add('title', cfg.title || N.many);
            add('payload', JSON.stringify({ columns: cols.map(function (c) { return c.title || c.label; }), rows: rows }));
            document.body.appendChild(f); f.submit(); f.remove();
            status('Exportando ' + plural(rows.length, 'fila', 'filas') + ' × ' + plural(cols.length, 'columna', 'columnas') + ' a Excel', 'ok');
        });
    }

    // ── Exportar (M.exportar): alcance (todos / filtrados / seleccionados) y columnas por grupo · CSV ──
    function exportCsv(ids) { openExport(ids && ids.length ? 'seleccionados' : null, ids); }
    function openExport(scope, ids) {
        var X = cfg.export;
        if (!X) { status('Esta pantalla no exporta.', 'info'); return; }
        ids = ids || grid.checkedIds();
        var q = queryOnly(), filtered = Object.keys(q).length > 0;
        scope = scope || (ids.length > 1 ? 'seleccionados' : (filtered ? 'filtrados' : 'todos'));
        var box = document.createElement('div');
        box.className = 'lgx-dlg lgx-ex';
        var scopes = [['todos', 'Todos', 'Todos los ' + N.many, false], ['filtrados', 'Filtrados', filtered ? 'Los filtros activos de la hoja' : 'No hay filtros activos', !filtered], ['seleccionados', 'Seleccionados', ids.length ? plural(ids.length, 'marcado', 'marcados') : 'Marca filas en la hoja', !ids.length]];
        box.innerHTML = (X.note ? '<p class="sap-confirm__msg">' + esc(X.note) + '</p>' : '') +
            '<fieldset class="lgx-ex__fs"><legend>Alcance</legend>' + scopes.map(function (s) {
                return '<label class="lgx-ex__opt"><input type="radio" name="scope" value="' + s[0] + '"' + (s[0] === scope ? ' checked' : '') + (s[3] ? ' disabled' : '') + '> <b>' + s[1] + '</b> <span>' + esc(s[2]) + '</span></label>';
            }).join('') + '</fieldset>' +
            '<fieldset class="lgx-ex__fs"><legend>Formato</legend><label class="lgx-ex__opt"><input type="radio" name="format" value="csv" checked> <b>CSV</b> <span>.csv · se abre en Excel</span></label></fieldset>' +
            X.groups.map(function (g) {
                return '<fieldset class="lgx-ex__fs"><legend>' + esc(g.label) + '</legend><div class="lgx-ex__cols">' + g.columns.map(function (c) {
                    return '<label><input type="checkbox" name="col" value="' + esc(c.id) + '" checked> ' + esc(c.label) + '</label>';
                }).join('') + '</div></fieldset>';
            }).join('') + '<span class="lgx-dlg__err" role="alert" hidden></span>';
        SAP.dialog.open({
            title: 'Exportar ' + N.many, content: box, width: 520,
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Exportar', primary: true, onClick: function () {
                    var cols = $$('input[name="col"]:checked', box).map(function (i) { return i.value; });
                    var err = box.querySelector('.lgx-dlg__err');
                    if (!cols.length) { err.textContent = 'Elige al menos una columna.'; err.hidden = false; return false; }
                    var sc = (box.querySelector('input[name="scope"]:checked') || {}).value || 'todos';
                    var p = new URLSearchParams();
                    p.set('scope', sc); p.set('format', 'csv');
                    cols.forEach(function (c) { p.append('columns[]', c); });
                    if (sc === 'seleccionados') p.set('ids', ids.join(','));
                    if (sc === 'filtrados') Object.keys(q).forEach(function (k) { p.set(k, q[k]); });
                    window.location.href = U.export + '?' + p.toString();
                    status('Exportando ' + N.many + ' a CSV', 'ok');
                } }
            ]
        });
    }

    // ── Barra SAP ──────────────────────────────────────────────────────────
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        var one = curRow();
        switch (id) {
            case 'view': if (one) openDoc(one); else status('Ver: selecciona una sola fila', 'warn'); break;
            case 'edit': if (one) go(tpl(U.edit, one.id)); else status('Editar: selecciona una sola fila', 'warn'); break;
            case 'copy': if (one && U.copy) go(tpl(U.copy, one.id)); else status('Copiar: selecciona una sola fila', 'warn'); break;
            case 'delete': askDelete(targetIds()); break;
            case 'order-status': statusDialog(targetIds()); break;
            case 'order-cancel': statusDialog(targetIds(), 'cancelado'); break;
            case 'search': toggleFilterPop('f:q'); status('Escribe para buscar · Enter aplica', 'info'); break;
            case 'refresh': grid.reload(); status('Datos actualizados', 'ok'); break;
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
    });
})();
