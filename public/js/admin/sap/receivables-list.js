/*
 * Cuentas por Cobrar v2 — hoja «Cuentas por cobrar», portada de Finanzas-receivables.dc.html (pantalla listado).
 * Misma hoja ALV que Clientes (SAP.Grid), de SOLO LECTURA (sin edición en celda): «Mostrar» con «Otro…», orden, filtro por
 * columna o por campo, Σ Total / Pagado / Saldo (del total filtrado), subtotales, columnas y layout/variante, Excel, imprimir,
 * acciones de la fila. Filas vencidas (vencimiento < hoy con saldo) en rojo claro (rowClass → sap-row-late).
 * Indicadores (KPI) que filtran, variantes del diseño (Todas, Abiertas, Vencidas, Pagadas, Cartera crítica +90) y layouts
 * guardados (grid=receivables-v2). Eliminar: SAP.deleteDialog con dependencias. «Enviar recordatorio»: Próximamente.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-receivables-list]');
    if (!root) return;
    var SAP = window.SAP = window.SAP || {};
    var cfg = JSON.parse(root.getAttribute('data-config'));
    var GRID = cfg.gridKey || 'receivables-v2';
    var $ = function (sel, ctx) { return (ctx || root).querySelector(sel); };
    var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function fetchJson(url, opts) { return SAP.fetchJson(url, opts); }
    var intf = new Intl.NumberFormat('es-MX');
    function plural(n, one, many) { return intf.format(n) + ' ' + (n === 1 ? one : many); }
    function svg(d, size, extra) {
        return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' + (extra || '') + '><path d="' + d + '"></path></svg>';
    }
    var I = {
        x: 'M18 6 6 18M6 6l12 12',
        up: 'm18 15-6-6-6 6',
        down: 'm6 9 6 6 6-6',
        empty: 'm13.5 8.5-5 5M8.5 8.5l5 5M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3'
    };
    var FIELDS = cfg.filters || [];
    function field(k) { return FIELDS.filter(function (f) { return f.key === k; })[0] || null; }
    function optLabel(f, v) { var o = (f.options || []).filter(function (x) { return String(x.value) === String(v); })[0]; return o ? o.label : v; }

    // ── Grid ───────────────────────────────────────────────────────────────
    var groupKey = '';   // columna de los subtotales (la activa al pulsar «Subtotales»)
    var grid = new SAP.Grid($('[data-grid]'), {
        columns: cfg.columns,
        dataUrl: cfg.urls.data,
        perPage: cfg.perPageDefault,
        canEdit: false,
        initialActiveKey: 'number',
        rowClass: function (r) { return r && r.late ? 'sap-row-late' : ''; },
        query: Object.assign({}, cfg.initialQuery || {}),
        onLink: function (row) { go(row.url); },
        onStatus: function (m, t) { status(docText(m), t); },
        onChange: syncEditState,
        onData: function (d) { renderFooter(d); syncUrl(); },
        onCheck: function (ids) { renderBatch(ids); renderToolTips(); },
        onSelectionInfo: function (txt) { $('[data-sel-info]').textContent = txt; renderToolTips(); },
        onFiltersChange: function () { renderChips(); },
        onLayoutChange: function () { markVariantDirty(); syncAlvPressed(); },
        onContextMenu: function (row, x, y) { openRowMenu(row, { x: x, y: y }); },
        emptyHtml: emptyHtml
    });
    grid.table.setAttribute('aria-label', 'Hoja de Cuentas por cobrar (solo lectura): flechas para moverte, Shift para seleccionar un rango, Enter en el folio abre la ficha. Filas en rojo: vencidas');

    /** El motor de la hoja nació en Productos: sus mensajes se traducen al vocabulario de Cuentas por cobrar. */
    function docText(m) {
        return String(m || '')
            .replace(/^Edición masiva: /, '')
            .replace(/Tu rol no puede editar productos\.?/, 'La hoja de cuentas por cobrar es de consulta: abre la ficha para editar o registrar un cobro.')
            .replace('Existencia, Precio o Costo', 'Total, Pagado o Saldo')
            .replace(/productos/g, 'documentos').replace(/producto/g, 'documento');
    }

    // Subtotales por la columna elegida (el motor agrupa por row.category_label y ordena por «category_id»).
    var baseParams = grid.params;
    grid.params = function () {
        var p = baseParams.call(this);
        if (this.subtotals && groupKey) { p.set('sort_col', groupKey); p.set('sort_dir', this.sort.col === groupKey ? this.sort.dir : 'asc'); }
        return p;
    };
    var baseRender = grid.render;
    grid.render = function () {
        var self = this;
        if (this.subtotals && groupKey) {
            var gc = this.col(groupKey);
            this.rows.forEach(function (r) { r.category_label = (gc ? self.display(r, gc, self.cellValue(r, gc)) : '') || '(vacío)'; });
        }
        baseRender.apply(this, arguments);
        decorate();
    };

    /** Clases por columna (estatus con el color de su tono, saldo en negritas) y «documentos» en los subtotales. */
    function decorate() {
        var cols = grid.visibleColumns();
        $$('tr[data-ri]', grid.tbody).forEach(function (tr) {
            var row = grid.rows[+tr.getAttribute('data-ri')];
            if (!row) return;
            $$('td[data-ci]', tr).forEach(function (td) {
                var c = cols[+td.getAttribute('data-ci')];
                if (!c) return;
                td.classList.add('rl-c-' + c.key);
                if (c.key === 'status') {
                    var o = grid.option(c, grid.cellValue(row, c));
                    if (o && o.tone) td.classList.add('rl-tone', 'rl-tone--' + o.tone);
                }
            });
        });
        $$('tr.sap-grid__sum td', grid.tbody).forEach(function (td) {
            if (/\d producto/.test(td.textContent)) td.textContent = td.textContent.replace(/(\d) productos\b/, '$1 documentos').replace(/(\d) producto\b/, '$1 documento');
        });
    }

    window.SAP_LIST = {
        grid: grid,
        reload: function () { return grid.reload(); },
        selectedIds: function () { return grid.checkedIds(); },
        clearSelection: function () { grid.setChecked([]); }
    };

    function go(url) { if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }
    function withQuery(url, q) {
        var qs = Object.keys(q).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(q[k]); }).join('&');
        return qs ? url + (url.indexOf('?') >= 0 ? '&' : '?') + qs : url;
    }
    function showUrl(id, q) { return withQuery(cfg.urls.show.replace('__ID__', id), q || {}); }
    function rowName(r) { return r ? (r.number || r.label) : ''; }
    /** Fila sobre la que actúan Ver / Editar / Copiar / Vista previa: la única seleccionada o la activa. */
    function curRow() {
        var ids = grid.checkedIds();
        if (ids.length === 1) return grid.rowById(ids[0]);
        if (!ids.length) return grid.activeRow();
        return null;
    }

    // ── Estado de edición (Guardar / Descartar / Deshacer / Rehacer) ───────
    function syncEditState() {
        var n = 0;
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
        perSel.title = n === 'all' ? 'Se muestran todas las filas' : 'Se muestran ' + n + ' filas por página';
        markVariantDirty();
    }
    perSel.addEventListener('change', function () {
        var v = perSel.value;
        if (v === 'other') {
            otherBox.hidden = false;
            otherIn.value = grid.perPage === 'all' ? '' : String(grid.perPage);
            otherIn.focus(); otherIn.select();
            return;
        }
        setPer(v === 'all' ? 'all' : parseInt(v, 10));
    });
    function applyOther() {
        var n = parseInt(String(otherIn.value).trim(), 10);
        if (!(n >= 1)) { status('Escribe un número entero mayor que 0 · Esc cancela', 'warn'); otherIn.focus(); return; }
        setPer(Math.min(n, 9999));
    }
    function cancelOther() { otherBox.hidden = true; perSel.value = grid.perPage === 'all' ? 'all' : String(grid.perPage); }
    $('[data-per-other-apply]').addEventListener('click', applyOther);
    otherIn.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); applyOther(); }
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); cancelOther(); }
    });

    // ── URL: filtros y variante (recargar y compartir conservan la vista) ──
    function syncUrl() {
        if (!window.history || !history.replaceState) return;
        var p = new URLSearchParams();
        FIELDS.map(function (f) { return f.key; }).forEach(function (k) { var v = grid.query[k]; if (v !== undefined && v !== null && v !== '') p.set(k, v); });
        var v = curVariantDef();
        if (v && v.builtin && v.slug !== 'todas') p.set('variante', v.slug);
        var qs = p.toString();
        var url = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
        if (url !== window.location.pathname + window.location.search + window.location.hash) history.replaceState(history.state, '', url);
    }

    // ── Variantes: las del diseño + layouts guardados ─────────────────────
    var layouts = [];
    var currentVariant = 'v:todas';
    var variantDirty = false;
    function layoutsUrl(id) { return cfg.urls.layouts + (id ? '/' + id : '') + '?grid=' + encodeURIComponent(GRID); }
    function loadLayouts(selectId) {
        return fetchJson(layoutsUrl()).then(function (res) {
            layouts = (res.ok && res.data && res.data.layouts) || [];
            if (selectId !== undefined) currentVariant = String(selectId);
            return layouts;
        });
    }
    function allVariants() {
        return (cfg.variants || []).map(function (v) { return { id: 'v:' + v.slug, slug: v.slug, name: v.name, desc: v.desc, builtin: true, query: v.query || {} }; })
            .concat(layouts.map(function (l) { return { id: String(l.id), name: l.name, builtin: false, is_default: l.is_default, config: l.config || {} }; }));
    }
    function curVariantDef() { return allVariants().filter(function (v) { return v.id === currentVariant; })[0] || allVariants()[0]; }
    function variantName() { var v = curVariantDef(); return v ? v.name : 'Todas'; }
    function applyVariant(id) {
        currentVariant = String(id || 'v:todas');
        var v = curVariantDef();
        var conf = v && !v.builtin ? v.config : null;
        grid.query = Object.assign({}, v && v.builtin ? v.query : ((conf && conf.query) || {}));
        groupKey = conf && conf.subKey ? conf.subKey : '';
        if (conf && conf.perPage) { if (conf.perPage !== 'all') ensurePerOption(+conf.perPage); perSel.value = String(conf.perPage); }
        else perSel.value = String(cfg.perPageDefault);
        if (!conf) grid.perPage = cfg.perPageDefault;
        variantDirty = false;
        syncStatusMeta();
        var p = grid.applyLayout(conf && conf.subtotals && !groupKey ? Object.assign({}, conf, { subtotals: false }) : conf);
        syncAlvPressed();
        renderChips();
        renderKpis();
        if (v && currentVariant !== 'v:todas') status('Layout «' + v.name + '» aplicado', 'info');
        return p;
    }
    function markVariantDirty() { if (!variantDirty) { variantDirty = true; syncStatusMeta(); } }

    // ── Barra de la hoja (ALV) ────────────────────────────────────────────
    function alvBtn(id) { return $('[data-alv="' + id + '"]'); }
    function nFilters() { return Object.keys(grid.filters).length + FIELDS.filter(function (f) { return grid.query[f.key]; }).length; }
    function syncAlvPressed() {
        alvBtn('filter').setAttribute('aria-pressed', filterPop || nFilters() ? 'true' : 'false');
        alvBtn('sums').setAttribute('aria-pressed', grid.sums && grid.sums.length ? 'true' : 'false');
        alvBtn('subtotals').setAttribute('aria-pressed', grid.subtotals ? 'true' : 'false');
        alvBtn('row-menu').setAttribute('aria-pressed', rowMenu && rowMenu.inBar ? 'true' : 'false');
    }
    /** Las descripciones de la barra nombran la columna y la fila activas, como el diseño. */
    function renderToolTips() {
        var col = grid.activeColumn(), row = grid.activeRow();
        var colName = col ? '«' + (col.title || col.label) + '»' : 'la columna activa';
        var setTip = function (id, txt) { var b = alvBtn(id), d = b && b.querySelector('[data-tip-d]'); if (d) d.textContent = txt; };
        setTip('sort-asc', 'Orden ascendente por ' + colName);
        setTip('sort-desc', 'Orden descendente por ' + colName);
        var nf = nFilters();
        setTip('filter', 'Filtro por columna o por campo' + (nf ? ' (' + nf + ' activo' + (nf > 1 ? 's' : '') + ')' : ''));
        setTip('sums', 'Σ Total: suma ' + (col && col.sum ? '«' + (col.title || col.label) + '»' : 'Total, Pagado o Saldo (elige una celda)') + ' del total filtrado');
        var gc = groupKey ? grid.col(groupKey) : null;
        setTip('subtotals', 'Subtotales: agrupa por ' + (grid.subtotals && gc ? (gc.title || gc.label).toLowerCase() : 'la columna activa') + ' con fila de subtotal');
        setTip('row-menu', row ? 'Acciones de «' + rowName(row) + '»' : 'Acciones de la fila activa');
        $('[data-detail-tip]').textContent = row ? 'Abre la ficha de «' + rowName(row) + '». También: clic en la liga de la columna clave o Enter.' : 'Elige una fila para abrir su ficha. También: clic en la liga de la columna clave o Enter.';
        alvBtn('detail').setAttribute('aria-label', 'Detalle: abrir la ficha de ' + (row ? rowName(row) : 'la fila activa'));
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
            case 'sums': grid.toggleSum(); syncAlvPressed(); markVariantDirty(); return;
            case 'subtotals': toggleSubtotals(); return;
            case 'columns': openColumnsDialog(); return;
            case 'save-layout': openSaveLayoutDialog(); return;
            case 'excel': exportSheet(); return;
            case 'print': window.print(); return;
            case 'row-menu':
                if (rowMenu && rowMenu.inBar) { closeRowMenu(); syncAlvPressed(); return; }
                var ar = grid.activeRow();
                if (!ar) { status('Elige una fila para ver sus acciones.', 'warn'); return; }
                openRowMenu(ar, null); return;
            case 'help': openHelp(); return;
            case 'clear-filters': grid.clearFilters(); markVariantDirty(); return;
            case 'clear-all': clearAll(); return;
            case 'reset': resetAll(); return;
        }
    });

    function toggleSubtotals() {
        if (grid.subtotals) {
            grid.subtotals = false; groupKey = '';
            status('Sin subtotales', 'info');
        } else {
            var c = grid.activeColumn();
            if (!c || c.frozen) { status('Subtotales: primero elige una celda de la columna por la que quieres agrupar (texto, no número)', 'warn'); return; }
            groupKey = c.key; grid.subtotals = true;
            status('Subtotales por ' + (c.title || c.label).toLowerCase(), 'info');
        }
        grid.page = 1; grid.pendingActive = { r: 0 };
        markVariantDirty(); syncAlvPressed();
        grid.load();
    }

    // Filtro por columna o por campo: ventana flotante bajo el botón (como el diseño).
    var filterPop = null;
    function closeFilterPop() {
        if (!filterPop) return;
        filterPop.remove(); filterPop = null;
        alvBtn('filter').classList.remove('is-popover-open');
        syncAlvPressed();
        document.removeEventListener('mousedown', outsidePop, true);
    }
    function outsidePop(e) { if (e.target.closest && e.target.closest('.sap-backdrop--f4, .sap-vh')) return; if (filterPop && !filterPop.contains(e.target) && !alvBtn('filter').contains(e.target)) closeFilterPop(); }
    /** k0: 'f:q' | 'f:status' | 'c:company'… (sin k0: la columna activa). */
    function toggleFilterPop(k0) {
        if (filterPop && !k0) { closeFilterPop(); return; }
        closeFilterPop();
        var cols = grid.visibleColumns().filter(function (c) { return c.filterable; });
        var defs = FIELDS.map(function (f) { return { v: 'f:' + f.key, t: f.label + (f.type === 'search' ? ' (cualquier campo)' : ''), f: f }; })
            .concat(cols.map(function (c) { return { v: 'c:' + c.key, t: c.title || c.label, c: c }; }));
        var col = grid.activeColumn();
        var k = k0 || (col && col.filterable ? 'c:' + col.key : defs[0].v);
        filterPop = document.createElement('div');
        filterPop.className = 'pl-pop';
        filterPop.setAttribute('role', 'dialog');
        filterPop.setAttribute('aria-label', 'Filtro por columna');
        filterPop.innerHTML = '<span class="pl-pop__t">Filtro por columna</span>' +
            '<label>Columna o campo<select class="pl-fld" data-f-col>' + defs.map(function (d) {
                return '<option value="' + esc(d.v) + '"' + (d.v === k ? ' selected' : '') + '>' + esc(d.t) + '</option>';
            }).join('') + '</select></label>' +
            '<label data-f-box></label>' +
            '<div class="pl-pop__btns"><button type="button" class="pl-btn2" data-f-clear>Quitar filtro</button><button type="button" class="pl-btnp" data-f-apply>Aplicar</button></div>';
        $('[data-filter-wrap]').appendChild(filterPop);
        alvBtn('filter').classList.add('is-popover-open');
        syncAlvPressed();
        var colSel = filterPop.querySelector('[data-f-col]');
        var def = function () { return defs.filter(function (d) { return d.v === colSel.value; })[0]; };
        var draw = function () {
            var d = def();
            var box = filterPop.querySelector('[data-f-box]');
            var cur, opts = null, hint, ph;
            if (d.f) {
                cur = grid.query[d.f.key] || '';
                if (d.f.type === 'search') { hint = d.f.label; ph = d.f.placeholder; }
                else { hint = 'Es igual a'; opts = [{ value: '', label: d.f.all }].concat(d.f.options || []); }
            } else {
                cur = grid.filters[d.c.key] || '';
                if (d.c.type === 'enum') { hint = 'Es igual a'; opts = [{ value: '', label: '(todos)' }].concat(d.c.options || []).concat([{ value: '__null__', label: '(vacío)' }]); }
                else { hint = 'Contiene el texto'; ph = 'Ej. ' + (d.c.key === 'number' ? 'CXC-2026' : d.c.key === 'currency' ? 'USD' : 'Lácteos'); }
            }
            if (opts) {
                box.innerHTML = esc(hint) + '<select class="pl-fld" data-f-input>' + opts.map(function (o) {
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
                    renderChips();
                    status(val ? 'Filtro «' + d.f.label + '» aplicado: ' + plural(grid.total, 'fila', 'filas') : 'Filtro «' + d.f.label + '» quitado', val ? (grid.total ? 'ok' : 'warn') : 'info');
                });
            } else {
                grid.setFilter(d.c.key, val).then(function () {
                    status(val ? 'Filtro en ' + (d.c.title || d.c.label) + ': ' + plural(grid.total, 'fila', 'filas') : 'Filtro de ' + (d.c.title || d.c.label) + ' quitado', val ? (grid.total ? 'ok' : 'warn') : 'info');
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
            if (d.f) { var patch = {}; patch[d.f.key] = null; grid.setQuery(patch).then(renderChips); status('Filtro «' + d.f.label + '» quitado', 'info'); }
            else { grid.setFilter(d.c.key, null); status('Filtro de ' + (d.c.title || d.c.label) + ' quitado', 'info'); }
            markVariantDirty();
        });
        document.addEventListener('mousedown', outsidePop, true);
    }

    function colFilterText(k) {
        var c = grid.col(k);
        var val = grid.filters[k];
        if (c && c.type === 'enum') {
            return (c.title || c.label) + ': ' + String(val).split(',').map(function (v) { var o = grid.option(c, v); return o ? o.label : (v === '__null__' ? '(vacío)' : v); }).join(', ');
        }
        return (c ? (c.title || c.label) : k) + ' contiene «' + val + '»';
    }
    function fieldFilterText(f) {
        var v = grid.query[f.key];
        return f.type === 'search' ? f.label + ' contiene «' + v + '»' : f.label + ': ' + optLabel(f, v);
    }
    var XS = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + I.x + '"></path></svg>';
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
        syncAlvPressed();
        renderToolTips();
    }
    root.addEventListener('click', function (e) {
        var x = e.target.closest('[data-chip-remove]');
        if (!x) return;
        var k = x.getAttribute('data-chip-remove');
        if (k.indexOf('f:') === 0) {
            var f = field(k.slice(2)), patch = {}; patch[k.slice(2)] = null;
            grid.setQuery(patch).then(renderChips);
            if (f) status('Filtro «' + f.label + '» quitado', 'info');
        } else { grid.setFilter(k.slice(2), null); }
        markVariantDirty();
    });
    function clearAll() {
        grid.filters = {};
        var patch = {}; FIELDS.forEach(function (f) { patch[f.key] = null; });
        grid.setQuery(patch).then(renderKpis);
        renderChips();
        status('Se quitaron todos los filtros', 'info');
    }
    function resetAll() {
        applyVariant(currentVariant).then(function () { status('Se restableció la variante «' + variantName() + '»', 'info'); });
    }

    /** Vacío: solo filtros de columna → aviso corto; con otros filtros → «Sin resultados con estos filtros». */
    function emptyHtml() {
        var nCol = Object.keys(grid.filters).length;
        var nF = FIELDS.filter(function (f) { return grid.query[f.key]; }).length;
        if (nCol && !nF) {
            return 'Ninguna fila cumple los filtros de columna. <button type="button" class="pl-btn2" data-alv="clear-filters">Quitar filtros</button>';
        }
        if (!nCol && !nF) return 'Aún no hay cuentas por cobrar registradas.';
        var n = nCol + nF;
        return '<div class="pl-noresults"><span class="pl-noresults__ic">' + svg(I.empty, 28, ' stroke-width="1.8"') + '</span>' +
            '<h3>Sin resultados con estos filtros</h3>' +
            '<p>Ningún registro cumple con ' + esc(plural(n, 'filtro activo', 'filtros activos')) + '. Quita algún filtro o vuelve a la variante guardada.</p>' +
            '<div class="pl-noresults__btns"><button type="button" class="pl-btn2" data-alv="clear-all">Quitar todos los filtros</button>' +
            '<button type="button" class="pl-btnp" data-alv="reset">Restablecer</button></div></div>';
    }

    // ── Paginación y pie ──────────────────────────────────────────────────
    function renderFooter(d) {
        var all = d.per_page >= d.total || grid.perPage === 'all';
        var from = d.total ? (d.page - 1) * d.per_page + 1 : 0;
        var to = Math.min(d.total, d.page * d.per_page);
        var multiPg = d.last_page > 1;
        $('[data-pager]').hidden = !d.total || grid.perPage === 'all';
        $('[data-page-info]').textContent = d.total ? 'Filas ' + intf.format(from) + '–' + intf.format(to) + ' de ' + intf.format(d.total) : 'Sin filas';
        var pageInput = $('[data-page]');
        pageInput.value = d.page;
        pageInput.max = d.last_page;
        $('[data-last-page]').textContent = d.last_page;
        $('[data-pg="first"]').disabled = $('[data-pg="prev"]').disabled = d.page <= 1;
        $('[data-pg="next"]').disabled = $('[data-pg="last"]').disabled = d.page >= d.last_page;
        $('[data-pg-hint]').textContent = multiPg ? 'Totales del pie: del total filtrado · RePág / AvPág cambian de página' : 'RePág / AvPág cambian de página cuando hay más de una';
        $('[data-foot-rows]').textContent = plural(d.total, 'fila', 'filas') + (multiPg && !all ? ' en total' : '');
        renderToolTips();
        syncShell(d);
    }

    /** Barra estándar (|◀ ◀ 1 / 2 ▶ ▶|) = páginas de la hoja; barra de estado = «Hoja · Variante «…»». */
    function syncShell(d) {
        if (SAP.stb && SAP.stb.setPositions) {
            var pp = d.per_page || 1, items = [];
            for (var i = 1; i <= d.last_page && i <= 200; i++) {
                items.push({ n: i, t: 'Filas ' + intf.format((i - 1) * pp + 1) + '–' + intf.format(Math.min(d.total, i * pp)) });
            }
            SAP.stb.setPositions(d.total ? {
                cur: d.page, total: d.last_page, unit: 'página', items: items,
                title: 'Índice de páginas de la hoja', prevTip: 'Página anterior', nextTip: 'Página siguiente',
                go: function (n) { grid.goPage(n); }
            } : null);
        }
        syncStatusMeta();
    }
    if (SAP.statusHint) SAP.statusHint('Hoja de consulta · clic en el folio o Enter abre la ficha; filas en rojo = vencidas; Σ suma Total, Pagado o Saldo');
    function syncStatusMeta() {
        var v = curVariantDef();
        if (SAP.statusMeta) SAP.statusMeta('Hoja · Variante «' + variantName() + '»' + (variantDirty ? ' (modificada)' : '') + (v && v.builtin ? ' · ?variante=' + v.slug : ''));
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
    var stMenu = null;
    function renderBatch(ids) {
        var show = ids.length > 1;
        batch.hidden = !show;
        if (!show && stMenu) stMenu.hidden = true;
        $('[data-batch-n]').textContent = plural(ids.length, 'seleccionado', 'seleccionados');
    }
    batch.addEventListener('click', function (e) {
        var b = e.target.closest('[data-batch-act]');
        if (!b || b.disabled) return;
        switch (b.getAttribute('data-batch-act')) {
            case 'statement': statement(grid.checkedIds()); break;
            case 'excel': exportSheet(grid.checkedIds()); break;
            case 'delete': askDelete(grid.checkedIds()); break;
            case 'clear': grid.setChecked([]); status('Selección quitada', 'info'); break;
        }
    });
    /** Estado de cuenta: del cliente de la fila (si las seleccionadas son de un solo cliente). */
    function statement(ids) {
        var rows = (ids || []).map(function (id) { return grid.rowById(id); }).filter(Boolean);
        var cust = rows.map(function (r) { return r.customer_id; }).filter(function (v, i, a) { return a.indexOf(v) === i; });
        if (cust.length !== 1) { status('Estado de cuenta: elige documentos de un solo cliente', 'warn'); return; }
        window.open(cfg.urls.statement.replace('__ID__', cust[0]), '_blank', 'noopener');
    }

    // ── Eliminar (diálogo del sistema con dependencias) ───────────────────
    function money(n, cur) { return '$' + Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + (cur && cur !== 'MXN' ? ' ' + cur : ''); }
    function askDelete(ids) {
        ids = (ids || []).filter(Boolean);
        if (!ids.length) { status('Eliminar: selecciona una o más filas', 'warn'); return; }
        fetchJson(cfg.urls.deps, { method: 'POST', body: { ids: ids } }).then(function (res) {
            if (!res.ok) { status((res.data && res.data.message) || 'No se pudieron revisar las dependencias.', 'bad'); return; }
            var items = res.data.items || [];
            var deps = [];
            items.forEach(function (it) { (it.deps || []).forEach(function (d) { deps.push({ t: (items.length > 1 ? it.number + ': ' : '') + d.t, block: d.block }); }); });
            var one = items.length === 1;
            SAP.deleteDialog({
                title: one ? 'Eliminar cuenta por cobrar' : 'Eliminar ' + items.length + ' cuentas por cobrar',
                lead: one ? 'Se eliminará la cuenta por cobrar:' : 'Se eliminarán estas cuentas por cobrar:',
                items: items.map(function (it) { return { t: it.number, s: it.customer + ' · ' + money(it.total) }; }),
                deps: deps,
                note: 'No se puede deshacer. Para conservar el historial, mejor cancela el documento desde la ficha.',
                help: 'Enter elimina · Esc cancela',
                okLabel: 'Eliminar',
                onConfirm: function () {
                    var done = 0, fail = [];
                    return ids.reduce(function (p, id) {
                        return p.then(function () {
                            return fetchJson(cfg.urls.destroy.replace('__ID__', id), { method: 'DELETE' }).then(function (r) { if (r.ok) done++; else fail.push((r.data && r.data.message) || ('#' + id)); });
                        });
                    }, Promise.resolve()).then(function () {
                        grid.setChecked([]); grid.reload(); reloadKpis();
                        if (fail.length) status(fail[0], 'bad');
                        else status(done === 1 ? 'Cuenta por cobrar eliminada' : plural(done, 'cuenta por cobrar eliminada', 'cuentas por cobrar eliminadas'), 'ok');
                        return true;
                    });
                }
            });
        });
    }
    // ── Acciones de la fila (menú de la barra ALV y clic derecho) ─────────
    var rowMenu = null;
    function closeRowMenu() {
        if (!rowMenu) return;
        rowMenu.el.remove(); rowMenu = null;
        document.removeEventListener('mousedown', outsideRowMenu, true);
        syncAlvPressed();
    }
    function outsideRowMenu(e) { if (rowMenu && !rowMenu.el.contains(e.target) && !(rowMenu.inBar && alvBtn('row-menu').contains(e.target))) closeRowMenu(); }
    /** [clave, etiqueta, url|null, deshabilitado?, insignia?] */
    function rowItems(row) {
        var canPay = cfg.canPay && row.open && row.balance > 0;
        return [
            ['view', 'Ver', showUrl(row.id)],
            cfg.canPay ? ['edit', 'Editar', showUrl(row.id, { modo: 'editar' })] : null,
            cfg.canPay ? ['pay', 'Registrar cobro', canPay ? showUrl(row.id, { cobro: 1 }) : null, !canPay, canPay ? '' : (row.status === 'pagada' ? 'Pagada' : 'Sin saldo')] : null,
            ['cobranza', 'Cobranza', showUrl(row.id, { tab: 'cobranza' })],
            ['cfdi', 'Factura (CFDI)', showUrl(row.id, { tab: 'factura' })],
            ['statement', 'Estado de cuenta del cliente', cfg.urls.statement.replace('__ID__', row.customer_id)],
            ['remind', 'Enviar recordatorio de cobranza', null, true, 'Próximamente'],
            cfg.canDelete ? ['delete', 'Eliminar', null] : null
        ].filter(Boolean);
    }    /** pos = {x, y} (clic derecho) o null (botón «Acciones de la fila» de la barra). */
    function openRowMenu(row, pos) {
        closeRowMenu();
        var el = document.createElement('div');
        el.className = 'pl-menu rl-rowmenu' + (pos ? ' pl-menu--row' : '');
        el.setAttribute('role', 'menu');
        el.setAttribute('aria-label', 'Acciones de ' + rowName(row));
        el.innerHTML = rowItems(row).map(function (it) {
            var badge = it[4] ? ' <span class="sap-soon">' + esc(it[4]) + '</span>' : '';
            if (it[3]) return '<button type="button" role="menuitem" class="pl-mi rl-mi--off" aria-disabled="true" data-rm-off="' + it[0] + '" title="' + esc(it[0] === 'remind' ? 'Los recordatorios automáticos de cobranza llegarán pronto' : 'No hay saldo por cobrar') + '">' + esc(it[1]) + badge + '</button>';
            return it[2]
                ? '<a role="menuitem" class="pl-mi" href="' + esc(it[2]) + '" data-rm="' + it[0] + '"' + (it[0] === 'statement' ? ' target="_blank" rel="noopener"' : '') + '>' + esc(it[1]) + '</a>'
                : '<button type="button" role="menuitem" class="pl-mi pl-mi--danger" data-rm="' + it[0] + '">' + esc(it[1]) + '</button>';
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
            if (e.target.closest('[data-rm-off]')) { e.preventDefault(); var off = e.target.closest('[data-rm-off]').getAttribute('data-rm-off'); status(off === 'remind' ? 'Enviar recordatorio de cobranza: próximamente' : 'Este documento no tiene saldo por cobrar', 'info'); return; }
            var it = e.target.closest('[data-rm]');
            if (!it) return;
            if (it.getAttribute('target')) { closeRowMenu(); return; }
            var k = it.getAttribute('data-rm');
            if (k === 'delete') { e.preventDefault(); closeRowMenu(); askDelete([row.id]); return; }
            if (!e.ctrlKey && !e.metaKey) { e.preventDefault(); closeRowMenu(); go(it.getAttribute('href')); return; }
            closeRowMenu();
        });
        el.addEventListener('keydown', function (e) {
            var items = $$('.pl-mi', el), i = items.indexOf(document.activeElement);
            if (e.key === 'Escape') { e.preventDefault(); closeRowMenu(); grid.focusEl.focus(); }
            if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
        });
        var first = el.querySelector('.pl-mi'); if (first) first.focus();
        document.addEventListener('mousedown', outsideRowMenu, true);
    }
    grid.focusEl.addEventListener('keydown', function (e) {
        // Mayús+F10 o la tecla de menú abren el menú de la fila activa; Enter en la columna clave abre la ficha.
        if ((e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) && grid.activeRow()) {
            e.preventDefault();
            var td = grid.tbody.querySelector('tr[data-ri="' + grid.active.r + '"] td[data-ci="' + grid.active.c + '"]');
            var r = td ? td.getBoundingClientRect() : { left: 100, bottom: 100 };
            openRowMenu(grid.activeRow(), { x: r.left, y: r.bottom });
            return;
        }
        if (e.key === 'Enter' && !e.shiftKey && !e.ctrlKey && e.target === grid.table) {
            var c = grid.activeColumn();
            if (c && c.frozen && grid.activeRow()) { e.preventDefault(); e.stopImmediatePropagation(); go(grid.activeRow().url); }
        }
    }, true);

    // ── Diálogos propios del diseño (columnas, layout) ────────────────────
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
        var h = {
            el: dlg,
            close: function () { back.remove(); document.removeEventListener('keydown', onKey, true); if (prev && prev.focus) prev.focus(); }
        };
        function onKey(e) {
            if (document.querySelector('.sap-backdrop--f4')) return; // la ayuda F4 abierta encima maneja su teclado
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
            labelId: 'rl-shc-t', width: 580, top: 120,
            html: '<div class="pl-dlg__head"><div class="pl-dlg__titles"><h2 id="rl-shc-t" class="pl-dlg__title">Elegir columnas y layout</h2>' +
                '<span class="pl-dlg__sub">Folio es la columna clave: siempre visible y fija a la izquierda.</span></div>' +
                '<button type="button" class="pl-dlg__x" data-dlg-close aria-label="Cerrar elegir columnas">' + svg(I.x, 18) + '</button></div>' +
                '<div class="pl-cols__bar"><label>Layout <select data-c-lay></select></label>' +
                '<span class="pl-cols__count" data-c-count></span></div>' +
                '<ul class="pl-cols" data-c-list></ul>' +
                '<div class="pl-dlg__foot pl-dlg__foot--split"><div><button type="button" class="pl-btn2 pl-btn2--lg" data-c-reset>Restablecer layout</button>' +
                '<button type="button" class="pl-btn2 pl-btn2--lg" data-c-save>Guardar como variante…</button></div>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-dlg-close>Listo</button></div>'
        });
        var el = h.el;
        var laySel = el.querySelector('[data-c-lay]');
        if (window.SAP && window.SAP.layoutDefault) window.SAP.layoutDefault(laySel, { layouts: function () { return layouts; }, url: function (id) { return layoutsUrl(id); } });
        function drawLay() {
            laySel.innerHTML = allVariants().map(function (v) {
                return '<option value="' + esc(v.id) + '"' + (v.desc ? ' title="' + esc(v.desc) + '"' : '') + '>' + esc(v.name) + (v.is_default ? ' (predeterminada)' : '') + (v.id === currentVariant && variantDirty ? ' *' : '') + '</option>';
            }).join('');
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
        var nC = grid.visibleColumns().length;
        var sc = s.sort.col ? grid.col(s.sort.col) : null;
        var nf = nFilters();
        var gc = grid.subtotals && groupKey ? grid.col(groupKey) : null;
        return plural(nC, 'columna visible', 'columnas visibles') + ' y su orden, anchos' + (sc ? ', orden por ' + (sc.title || sc.label).toLowerCase() : '') +
            (nf ? ', ' + plural(nf, 'filtro', 'filtros') : '') + (gc ? ', subtotales por ' + (gc.title || gc.label).toLowerCase() : '') +
            ', ' + (s.perPage === 'all' ? 'todas las filas' : s.perPage + ' filas por página');
    }

    // Guardar layout como variante
    function openSaveLayoutDialog() {
        var cur = layouts.filter(function (l) { return String(l.id) === currentVariant; })[0];
        var h = modal({
            labelId: 'rl-sl-t', width: 460, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="rl-sl-t" class="pl-dlg__title">Guardar layout como variante</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>Nombre del layout</span>' +
                '<input class="pl-in" type="text" maxlength="60" data-l-name autofocus placeholder="Ej. Vencidas en USD" value="' + esc(cur ? cur.name : '') + '"></label>' +
                '<label class="pl-chk"><input type="checkbox" data-l-default' + (cur && cur.is_default ? ' checked' : '') + '> Usar como predeterminada al abrir Cuentas por cobrar</label>' +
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
            FIELDS.forEach(function (f) { if (grid.query[f.key]) conf.query[f.key] = grid.query[f.key]; });
            conf.subKey = grid.subtotals ? groupKey : '';
            var body = { grid: GRID, name: n, is_default: el.querySelector('[data-l-default]').checked, config: conf };
            var same = layouts.filter(function (l) { return l.name.toLowerCase() === n.toLowerCase(); })[0];
            var req = same
                ? fetchJson(layoutsUrl(same.id), { method: 'PUT', body: body })
                : fetchJson(layoutsUrl(), { method: 'POST', body: body });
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
                loadLayouts(id).then(function () { currentVariant = String(id); variantDirty = false; syncStatusMeta(); syncUrl(); });
                status('Layout «' + n + '» guardado como variante de la hoja', 'ok');
            });
        };
        name.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
        saveBtn.addEventListener('click', save);
    }

    // Exportar a Excel: el servidor arma el .xlsx con los filtros, el orden y las columnas visibles.
    function exportSheet(ids) {
        var p = new URLSearchParams();
        (ids || []).forEach(function (id) { p.append('ids[]', id); });
        FIELDS.forEach(function (f) { if (grid.query[f.key]) p.append(f.key, grid.query[f.key]); });
        Object.keys(grid.filters).forEach(function (k) { if (grid.filters[k]) p.append('cf[' + k + ']', grid.filters[k]); });
        if (grid.sort.col) { p.append('sort_col', grid.sort.col); p.append('sort_dir', grid.sort.dir); }
        var cols = grid.visibleColumns();
        cols.forEach(function (c) { p.append('cols[]', c.key); });
        var d = new Date();
        var fname = 'cuentas_por_cobrar_' + d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0') + '.xlsx';
        status('Exportando ' + plural(ids && ids.length ? ids.length : grid.total, 'fila', 'filas') + ' × ' + plural(cols.length, 'columna', 'columnas') + ' a Excel · ' + fname + ' · layout «' + variantName() + '»', 'ok');
        window.location.href = cfg.urls.export + '?' + p.toString();
    }

    function openHelp() {
        var wrap = document.createElement('div');
        wrap.innerHTML = '<ul class="sap-help-list">' +
            '<li><b>Solo lectura:</b> la hoja no se edita en celda. Abre la ficha (clic en el folio, Enter o Detalle) para editar, registrar un cobro o una gestión.</li>' +
            '<li><b>Filas en rojo:</b> vencidas (vencimiento anterior a hoy con saldo).</li>' +
            '<li><b>Σ Total:</b> elige una celda de Total, Pagado o Saldo y pulsa Σ; suma el total filtrado (equivalente en MXN).</li>' +
            '<li><b>Seleccionar:</b> Shift+clic o Shift+flechas para un rango; clic en el número de fila para la fila completa; Ctrl+C copia para Excel.</li>' +
            '<li><b>Menú de la fila:</b> clic derecho o Mayús+F10.</li></ul>';
        SAP.dialog.open({ title: 'Solo lectura', content: wrap, width: 480, buttons: [{ label: 'Entendido', primary: true }] });
    }

    // ── Indicadores (KPI): clic filtra la hoja ────────────────────────────
    var kpiBox = document.querySelector('[data-kpis]');
    function renderKpis() {
        if (!kpiBox) return;
        Array.prototype.forEach.call(kpiBox.querySelectorAll('[data-kpi-q]'), function (b) {
            var q = JSON.parse(b.getAttribute('data-kpi-q') || '{}');
            var on = Object.keys(q).length && Object.keys(q).every(function (k) { return String(grid.query[k] || '') === String(q[k]); });
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }
    function reloadKpis() { /* los indicadores se recalculan al recargar la página */ }
    if (kpiBox) kpiBox.addEventListener('click', function (e) {
        var b = e.target.closest('[data-kpi-q]');
        if (!b) return;
        var q = JSON.parse(b.getAttribute('data-kpi-q') || '{}');
        var patch = {};
        FIELDS.forEach(function (f) { if (f.type !== 'search') patch[f.key] = null; });
        var on = b.getAttribute('aria-pressed') === 'true';
        if (!on) Object.keys(q).forEach(function (k) { patch[k] = q[k]; });
        grid.setQuery(patch).then(function () {
            renderChips(); renderKpis(); markVariantDirty();
            status(on ? 'Indicador «' + b.getAttribute('data-kpi-l') + '» quitado' : 'Indicador «' + b.getAttribute('data-kpi-l') + '»: ' + plural(grid.total, 'documento', 'documentos'), 'info');
        });
    });
    // ── Acciones de la barra SAP ──────────────────────────────────────────
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        var one = curRow();
        switch (id) {
            case 'view': if (one) go(showUrl(one.id)); break;
            case 'edit': if (one) go(showUrl(one.id, { modo: 'editar' })); break;
            case 'pay':
                if (!one) { status('Registrar cobro: selecciona una sola fila', 'warn'); break; }
                if (!(one.open && one.balance > 0)) { status(one.number + ' no tiene saldo por cobrar', 'warn'); break; }
                go(showUrl(one.id, { cobro: 1 })); break;
            case 'delete':
                var ids = grid.checkedIds();
                if (!ids.length && grid.activeRow()) ids = [grid.activeRow().id];
                askDelete(ids);
                break;
            case 'search':
                toggleFilterPop('f:q');
                status('Escribe para buscar por folio o cliente · Enter aplica', 'info');
                break;
            case 'refresh': grid.reload(); status('Datos actualizados · ' + (SAP.util ? SAP.util.hhmm() : ''), 'ok'); break;
            case 'print': window.print(); break;
            case 'export': exportSheet(); break;
            case 'aging': go(cfg.urls.aging); break;
            case 'remind': status('Enviar recordatorio de cobranza: próximamente', 'info'); break;
        }
    });
    // ── Arranque: ?variante= o la predeterminada del usuario; si la URL trae filtros, se respetan ──
    syncEditState();
    syncAlvPressed();
    loadLayouts().then(function (ls) {
        var slug = cfg.initialVariant || '';
        var fromUrl = Object.keys(cfg.initialQuery || {}).length > 0;
        var builtin = slug && allVariants().filter(function (v) { return v.builtin && v.slug === slug; })[0];
        if (builtin) return applyVariant(builtin.id);
        var def = ls.filter(function (l) { return l.is_default; })[0];
        if (def && !fromUrl) return applyVariant(def.id);
        renderChips();
        renderKpis();
        syncStatusMeta();
        return grid.load();
    });
})();
