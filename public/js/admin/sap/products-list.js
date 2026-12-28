/*
 * Productos v2 — Vista general (List Report), portada de ProductosVistaGeneral.dc.html.
 * Conecta la página con SAP.Grid: indicadores (chips) clicables, «Mostrar» con «Otro…»,
 * barra de la hoja (detalle, orden, filtro por columna en ventana flotante, Σ, subtotales,
 * columnas y layout/variante, guardar layout, Excel, imprimir), chips de filtros, pie con
 * paginación y totales, barra de acciones en lote (2+ filas), menú de fila (clic derecho),
 * acciones de la barra SAP, «Buscar» y «Administrar tipos de material».
 * Expone window.SAP_LIST = { grid, reload(), selectedIds(), clearSelection() } para los
 * diálogos de otros módulos (lote, eliminar, exportar, historial).
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-products-list]');
    if (!root) return;
    var SAP = window.SAP = window.SAP || {};
    var cfg = JSON.parse(root.getAttribute('data-config'));
    var $ = function (sel, ctx) { return (ctx || root).querySelector(sel); };
    var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function fetchJson(url, opts) { return SAP.fetchJson(url, opts); }
    var money = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 0 });
    var intf = new Intl.NumberFormat('es-MX');
    function plural(n, one, many) { return intf.format(n) + ' ' + (n === 1 ? one : many); }
    function action(id) { document.dispatchEvent(new CustomEvent('sap:action', { detail: { id: id, menuId: null } })); }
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
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        empty: 'm13.5 8.5-5 5M8.5 8.5l5 5M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        reset: 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5'
    };
    var canDelete = !!cfg.canDelete;

    // ── Grid ───────────────────────────────────────────────────────────────
    var grid = new SAP.Grid($('[data-grid]'), {
        columns: cfg.columns,
        dataUrl: cfg.urls.data,
        saveUrl: cfg.urls.save,
        cellTextUrl: cfg.urls.cellText,
        favoriteUrl: cfg.urls.favorite,
        perPage: cfg.perPageDefault,
        canEdit: !!cfg.canCellEdit,
        headerFilters: true,   // embudo en cada encabezado (ordenar, buscar, marcar varias marcas…)
        readonlyMsg: cfg.canEdit
            ? 'Tu rol no tiene «Productos: editar en DataTable». Pídelo en Roles y permisos.'
            : 'Tu rol no puede editar productos.',
        initialActiveKey: 'name',
        query: Object.assign({}, cfg.initialQuery || {}),
        onLink: function (row) { go(row.url); },
        onStatus: function (m, t) { status(m, t); },
        onChange: syncEditState,
        onData: function (d) { renderFooter(d); syncUrl(); saveFilters(); },
        onCheck: function (ids) { renderBatch(ids); renderToolTips(); },
        onSelectionInfo: function (txt) { $('[data-sel-info]').textContent = txt; renderToolTips(); },
        onFiltersChange: function () { renderChips(); },
        onLayoutChange: function () { markVariantDirty(); syncAlvPressed(); },
        onContextMenu: openRowMenu,
        emptyHtml: emptyHtml
    });

    window.SAP_LIST = {
        grid: grid,
        reload: function () { loadKpis(); return grid.reload(); },
        selectedIds: function () { return grid.checkedIds(); },
        clearSelection: function () { grid.setChecked([]); }
    };

    function go(url) {
        if (SAP.navigate) SAP.navigate(url); else window.location.href = url;
    }
    function showUrl(id, edit) {
        return cfg.urls.show.replace('__ID__', id) + (edit ? (cfg.urls.show.indexOf('?') >= 0 ? '&' : '?') + 'modo=editar' : '');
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
        var box = $('[data-changes]');
        box.hidden = n === 0;
        $('[data-changes-n]').textContent = n ? plural(n, 'cambio', 'cambios') + ' sin guardar' : '';
    }
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return grid.save(); });

    // ── Indicadores (chips) ───────────────────────────────────────────────
    var kpiOn = '';
    function kpi(id) { return $('[data-kpi="' + id + '"]'); }
    function loadKpis() {
        return fetchJson(cfg.urls.kpis).then(function (res) {
            if (!res.ok || !res.data) return;
            var k = res.data;
            var set = function (id, v, sub) {
                kpi(id).querySelector('[data-kpi-v]').textContent = v;
                if (sub !== undefined) kpi(id).querySelector('[data-kpi-s]').textContent = sub;
                var b = kpi(id);
                b.title = b.querySelector('.pl-kpi__l').textContent + ': ' + v + ' · ' + b.querySelector('[data-kpi-s]').textContent;
            };
            set('total', intf.format(k.total));
            set('active', intf.format(k.active), k.published_pct + ' % publicados en tienda');
            set('out', intf.format(k.out_of_stock));
            set('low', intf.format(k.low));
            set('value', money.format(k.inventory_value));
            if (kpi('docs')) { set('docs', intf.format(k.docs_broken || 0)); kpi('docs').hidden = !k.docs_broken && kpiOn !== 'docs'; }
        });
    }
    var KPI_MSG = { total: 'Mostrando todo el catálogo', active: 'Filtrado: productos activos', out: 'Filtrado: productos sin existencia', low: 'Filtrado: productos bajo mínimo', docs: 'Filtrado: productos con PDF roto · selecciona la celda «PDF roto» para ver cuál', value: 'Ordenado por valor de inventario (mayor a menor)' };
    $$('[data-kpi]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            var kind = chip.getAttribute('data-kpi');
            var on = kpiOn !== kind;
            kpiOn = on ? kind : '';
            $$('[data-kpi]').forEach(function (c) { c.setAttribute('aria-pressed', c === chip && on ? 'true' : 'false'); });
            var patch = { status: null, stock: null, docs: null };
            if (on && kind === 'active') patch.status = 'active';
            if (on && kind === 'out') patch.stock = 'out_of_stock';
            if (on && kind === 'low') patch.stock = 'low';
            if (on && kind === 'docs') {
                patch.docs = 'rotos';
                var dc = grid.col('docs_broken');
                if (dc && !dc.visible) { dc.visible = true; }
            }
            if (kind === 'value' && on) {
                grid.sort = { col: 'inventory_value', dir: 'desc' };
                var vc = grid.col('inventory_value');
                if (vc && !vc.visible) { vc.visible = true; }
            } else if (grid.sort.col === 'inventory_value') { grid.sort = { col: '', dir: 'asc' }; }
            grid.setQuery(patch).then(function () { if (on) status(KPI_MSG[kind], 'info'); });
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

    // ── Búsqueda y favoritos (estado de la consulta) ──────────────────────
    function searchTerm() { return grid.query.search || ''; }
    function setSearch(t) { grid.setQuery({ search: t || null }); renderChips(); }
    function setFav(on) { grid.setQuery({ fav: on ? 1 : null }); renderChips(); }

    /** La URL refleja búsqueda/KPI/favoritos para que «Exportar · filtrados» y recargar los conserven. */
    function syncUrl() {
        if (!window.history || !history.replaceState) return;
        var p = new URLSearchParams();
        ['search', 'status', 'stock', 'category_id', 'brand_id', 'availability', 'fav'].forEach(function (k) {
            var v = grid.query[k];
            if (v !== undefined && v !== null && v !== '') p.set(k, v);
        });
        var qs = p.toString();
        var url = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
        if (url !== window.location.pathname + window.location.search + window.location.hash) history.replaceState(history.state, '', url);
    }

    // ── Filtros guardados (18 dic 2026) ─────────────────────────────────────
    // Búsqueda, KPI, favoritos y filtros por columna se quedan guardados en este navegador (por usuario y hoja)
    // hasta que el usuario los cambie, los quite o pulse «Quitar todos». Un enlace con filtros en la URL manda.
    var FKEY = 'sap.filters.' + (cfg.gridKey || 'products') + '.' + (cfg.userId || '0');
    var QKEYS = ['search', 'status', 'stock', 'category_id', 'brand_id', 'availability', 'fav'];
    var restoringFilters = true;
    function saveFilters() {
        if (restoringFilters) return;
        try {
            var q = {};
            QKEYS.forEach(function (k) { var v = grid.query[k]; if (v !== undefined && v !== null && v !== '') q[k] = v; });
            var f = Object.assign({}, grid.filters);
            if (!Object.keys(f).length && !Object.keys(q).length && !kpiOn) localStorage.removeItem(FKEY);
            else localStorage.setItem(FKEY, JSON.stringify({ f: f, q: q, kpi: kpiOn, sort: kpiOn === 'value' ? grid.sort : null }));
        } catch (e) { /* almacenamiento lleno o bloqueado: se sigue sin guardar */ }
    }
    function readSavedFilters() {
        try { var v = JSON.parse(localStorage.getItem(FKEY) || 'null'); return v && typeof v === 'object' ? v : null; } catch (e) { return null; }
    }
    /** Pone los filtros guardados en la hoja (sin cargar). Devuelve cuántos se restauraron. */
    function restoreSavedFilters(saved) {
        var n = 0;
        Object.keys(saved.f || {}).forEach(function (k) { if (grid.col(k)) { grid.filters[k] = saved.f[k]; n++; } });
        Object.keys(saved.q || {}).forEach(function (k) { if (QKEYS.indexOf(k) >= 0) { grid.query[k] = saved.q[k]; n++; } });
        if (saved.kpi && kpi(saved.kpi)) {
            kpiOn = saved.kpi;
            $('[data-kpi]').forEach(function (c) { c.setAttribute('aria-pressed', c.getAttribute('data-kpi') === kpiOn ? 'true' : 'false'); });
            if (kpiOn === 'value' && saved.sort) grid.sort = saved.sort;
            n++;
        }
        return n;
    }

    // ── Variantes (layouts) ───────────────────────────────────────────────
    var layouts = [];
    var currentVariant = '';
    var variantDirty = false;
    function loadLayouts(selectId) {
        return fetchJson(cfg.urls.layouts).then(function (res) {
            layouts = (res.ok && res.data && res.data.layouts) || [];
            if (selectId !== undefined) currentVariant = selectId ? String(selectId) : '';
            return layouts;
        });
    }
    function variantName() {
        var l = layouts.filter(function (x) { return String(x.id) === currentVariant; })[0];
        return l ? l.name : 'Estándar';
    }
    function applyVariant(id, noLoad) {
        currentVariant = id ? String(id) : '';
        var l = layouts.filter(function (x) { return String(x.id) === currentVariant; })[0];
        var conf = l ? l.config : null;
        if (conf && conf.perPage) { if (conf.perPage !== 'all') ensurePerOption(+conf.perPage); perSel.value = String(conf.perPage); }
        else perSel.value = String(cfg.perPageDefault);
        if (conf && conf.fav !== undefined) grid.query.fav = conf.fav ? 1 : undefined;
        variantDirty = false;
        syncStatusMeta();
        var p = grid.applyLayout(conf, noLoad);
        syncAlvPressed();
        renderChips();
        if (l) status('Layout «' + l.name + '» aplicado', 'info');
        return p;
    }
    function markVariantDirty() { if (!variantDirty) { variantDirty = true; syncStatusMeta(); } }

    // ── Barra de la hoja (ALV) ────────────────────────────────────────────
    function alvBtn(id) { return $('[data-alv="' + id + '"]'); }
    function syncAlvPressed() {
        alvBtn('filter').setAttribute('aria-pressed', filterPop || Object.keys(grid.filters).length ? 'true' : 'false');
        alvBtn('sums').setAttribute('aria-pressed', grid.sums.length ? 'true' : 'false');
        alvBtn('subtotals').setAttribute('aria-pressed', grid.subtotals ? 'true' : 'false');
    }
    /** Las descripciones de la barra nombran la columna y la fila activas, como el diseño. */
    function renderToolTips() {
        var col = grid.activeColumn(), row = grid.activeRow();
        var colName = col ? '«' + (col.title || col.label) + '»' : 'la columna activa';
        var setTip = function (id, txt) { var b = alvBtn(id); if (b) b.querySelector('[data-tip-d]').textContent = txt; };
        setTip('sort-asc', 'Orden ascendente por ' + colName);
        setTip('sort-desc', 'Orden descendente por ' + colName);
        var nf = Object.keys(grid.filters).length;
        setTip('filter', 'Filtro por columna' + (nf ? ' (' + nf + ' activo' + (nf > 1 ? 's' : '') + ')' : ''));
        setTip('sums', 'Σ Total: suma ' + (col && col.sum ? colName : 'la columna activa (Existencia, Precio o Costo)'));
        var det = $('[data-detail-tip]');
        det.textContent = row ? 'Abre la ficha de «' + row.name + '». También: clic en el SKU.' : 'Elige una fila para abrir su ficha. También: clic en el SKU.';
        alvBtn('detail').setAttribute('aria-label', 'Detalle: abrir la ficha de ' + (row ? row.name : 'la fila activa'));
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
            case 'sums': grid.toggleSum(); syncAlvPressed(); return;
            case 'subtotals': grid.toggleSubtotals(); syncAlvPressed(); return;
            case 'columns': openColumnsDialog(); return;
            case 'save-layout': openSaveLayoutDialog(); return;
            case 'excel': exportSheet(); return;
            case 'print': window.print(); return;
            case 'help': openHelp(); return;
            case 'material-types': openMaterialTypes(); return;
            case 'clear-filters': grid.clearFilters(); markVariantDirty(); return;
            case 'clear-all': clearAll(); return;
            case 'reset': resetAll(); return;
        }
    });

    var I_SEARCH_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35"></path></svg>';
    // Filtro por columna: ventana flotante bajo el botón (como el diseño).
    var filterPop = null;
    function closeFilterPop() {
        if (!filterPop) return;
        filterPop.remove(); filterPop = null;
        alvBtn('filter').classList.remove('is-popover-open');
        syncAlvPressed();
        document.removeEventListener('mousedown', outsidePop, true);
    }
    function outsidePop(e) { if (e.target.closest && e.target.closest('.sap-backdrop--f4, .sap-vh')) return; if (filterPop && !filterPop.contains(e.target) && !alvBtn('filter').contains(e.target)) closeFilterPop(); }
    function toggleFilterPop() {
        if (filterPop) { closeFilterPop(); return; }
        var cols = grid.visibleColumns().filter(function (c) { return c.filterable; });
        if (!cols.length) return;
        var col = grid.activeColumn();
        if (!col || !col.filterable) col = cols[0];
        filterPop = document.createElement('div');
        filterPop.className = 'pl-pop';
        filterPop.setAttribute('role', 'dialog');
        filterPop.setAttribute('aria-label', 'Filtro por columna');
        filterPop.innerHTML = '<span class="pl-pop__t">Filtro por columna</span>' +
            '<label>Columna<select class="pl-fld" data-f-col>' + cols.map(function (c) {
                return '<option value="' + c.key + '"' + (c.key === col.key ? ' selected' : '') + '>' + esc(c.title || c.label) + '</option>';
            }).join('') + '</select></label>' +
            '<label data-f-box></label>' +
            '<div class="pl-pop__btns"><button type="button" class="pl-btn2" data-f-clear>Quitar filtro</button><button type="button" class="pl-btnp" data-f-apply>Aplicar</button></div>';
        $('[data-filter-wrap]').appendChild(filterPop);
        alvBtn('filter').classList.add('is-popover-open');
        syncAlvPressed();
        var colSel = filterPop.querySelector('[data-f-col]');
        var draw = function () {
            var c = grid.col(colSel.value);
            var cur = grid.filters[c.key] || '';
            var box = filterPop.querySelector('[data-f-box]');
            if (c.type === 'enum') {
                // Varios valores (p. ej. N marcas): campo con lupa F4 de selección múltiple; se guardan separados por coma.
                var opts = (c.options || []).map(function (o) { return { id: String(o.value), value: String(o.value), label: o.label }; })
                    .concat([{ id: '__null__', value: '__null__', label: '(vacío)' }]);
                var picked = String(cur || '').split(',').filter(function (v) { return v !== ''; });
                var txtOf = function () {
                    if (!picked.length) return '(todos)';
                    var names = picked.map(function (v) { var o = opts.find(function (x) { return x.id === v; }); return o ? o.label : v; });
                    return names.length > 2 ? names.slice(0, 2).join(', ') + ' y ' + (names.length - 2) + ' más' : names.join(', ');
                };
                box.innerHTML = 'Es igual a (uno o varios)<input type="hidden" data-f-input value="' + esc(picked.join(',')) + '">' +
                    '<span class="sap-f4s is-block"><button type="button" class="pl-fld sap-f4s__disp" data-f-multi aria-haspopup="dialog">' +
                    '<span class="sap-f4s__txt"></span><span class="sap-f4s__lupa">' + I_SEARCH_SVG + '</span></button></span>';
                var hid = box.querySelector('[data-f-input]'), mb = box.querySelector('[data-f-multi]');
                var paintMulti = function () {
                    var t = mb.querySelector('.sap-f4s__txt');
                    t.textContent = txtOf(); t.classList.toggle('is-ph', !picked.length);
                    mb.title = (c.title || c.label) + ': ' + (picked.length ? picked.length + ' elegido' + (picked.length > 1 ? 's' : '') : 'todos') + ' · F4 abre la lista para marcar varios';
                };
                var openMulti = function () {
                    SAP.f4.open({
                        title: 'Seleccionar ' + String(c.title || c.label).toLowerCase() + ' · varios',
                        multi: true,
                        data: { columns: [{ key: 'label', label: c.title || c.label }], rows: opts, meta: { noun: ['valor', 'valores'], placeholder: 'Buscar en ' + String(c.title || c.label).toLowerCase() + '…' } },
                        selected: picked.slice(),
                        clearLabel: 'Quitar todos',
                        onClear: function () { picked = []; hid.value = ''; paintMulti(); },
                        onSelect: function (rows) { picked = (rows || []).map(function (r) { return String(r.id); }); hid.value = picked.join(','); paintMulti(); },
                        onClose: function () { try { mb.focus(); } catch (e) {} }
                    });
                };
                mb.addEventListener('click', openMulti);
                mb.addEventListener('keydown', function (e) { if (e.key === 'F4' || e.key === 'Enter' || e.key === ' ') { e.preventDefault(); e.stopPropagation(); openMulti(); } });
                paintMulti();
                setTimeout(function () { mb.focus(); }, 0);
                return;
            } else {
                var num = c.type === 'int' || c.type === 'money';
                var hint = num ? 'Valor (número, >, <, >=, <= o rango)' : c.type === 'date' ? 'Fecha DD/MM/AAAA (>=01/11/2026 o rango a..b)' : 'Contiene el texto';
                var ph = num ? 'Ej. >10, <=5 o 10-20' : c.type === 'date' ? 'Ej. >=01/11/2026' : 'Ej. bomba';
                box.innerHTML = esc(hint) + '<input type="text" data-f-input value="' + esc(cur) + '" placeholder="' + esc(ph) + '" autocomplete="off">';
            }
            setTimeout(function () { var i = box.querySelector('[data-f-input]'); if (i) i.focus(); }, 0);
        };
        colSel.addEventListener('change', draw);
        draw();
        var apply = function () {
            var c = grid.col(colSel.value);
            var val = String(filterPop.querySelector('[data-f-input]').value || '').trim();
            if (val && (c.type === 'int' || c.type === 'money') && !/^(>=|<=|>|<|=)?\s*-?[\d,.$]+$|^-?[\d.]+\s*-\s*-?[\d.]+$/.test(val)) {
                status('Filtro no válido para «' + (c.title || c.label) + '». Usa >, <, >=, <=, = o un rango a-b.', 'bad');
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
            var c = grid.col(colSel.value);
            closeFilterPop();
            grid.setFilter(c.key, null); markVariantDirty();
            status('Filtro de ' + (c.title || c.label) + ' quitado', 'info');
        });
        document.addEventListener('mousedown', outsidePop, true);
    }

    function filterText(k) {
        var c = grid.col(k);
        var val = grid.filters[k];
        if (c && c.type === 'enum') {
            val = String(val).split(',').map(function (v) { var o = grid.option(c, v); return o ? o.label : (v === '__null__' ? '(vacío)' : v); }).join(', ');
        }
        return (c ? (c.title || c.label) : k) + ': ' + val;
    }
    var XS = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + I.x + '"></path></svg>';
    function renderChips() {
        var box = $('[data-chips]');
        var chips = [];
        if (searchTerm()) chips.push(['search', 'Búsqueda: «' + searchTerm() + '»']);
        if (grid.query.fav) chips.push(['fav', 'Solo mis favoritos']);
        Object.keys(grid.filters || {}).forEach(function (k) { chips.push(['cf:' + k, filterText(k)]); });
        if (!chips.length) { box.hidden = true; box.innerHTML = ''; return; }
        box.hidden = false;
        box.innerHTML = '<span class="pl-chips__l">Filtros de columna:</span>' + chips.map(function (c) {
            return '<span class="pl-chip">' + esc(c[1]) + '<button type="button" data-chip-remove="' + esc(c[0]) + '" aria-label="Quitar filtro ' + esc(c[1]) + '">' + XS + '</button></span>';
        }).join('') + '<button type="button" class="pl-crumb pl-chips__clear" data-alv="clear-all">Quitar todos</button>';
        syncAlvPressed();
        renderToolTips();
    }
    root.addEventListener('click', function (e) {
        var x = e.target.closest('[data-chip-remove]');
        if (!x) return;
        var k = x.getAttribute('data-chip-remove');
        if (k === 'search') setSearch('');
        else if (k === 'fav') setFav(false);
        else { grid.setFilter(k.slice(3), null); markVariantDirty(); }
    });
    function clearAll() {
        grid.filters = {};
        kpiOn = '';
        $$('[data-kpi]').forEach(function (c) { c.setAttribute('aria-pressed', 'false'); });
        if (grid.sort.col === 'inventory_value') grid.sort = { col: '', dir: 'asc' };
        grid.setQuery({ search: null, fav: null, status: null, stock: null, category_id: null, brand_id: null, availability: null });
        renderChips();
        status('Se quitaron todos los filtros', 'info');
    }
    function resetAll() {
        kpiOn = '';
        $$('[data-kpi]').forEach(function (c) { c.setAttribute('aria-pressed', 'false'); });
        grid.query = {};
        applyVariant(currentVariant).then(function () { status('Se restableció la variante «' + variantName() + '»', 'info'); });
    }

    /** Vacío: solo filtros de columna → aviso corto; con otros filtros → «Sin resultados con estos filtros». */
    function emptyHtml() {
        var hasCol = Object.keys(grid.filters).length > 0;
        var q = grid.query;
        var other = !!(q.search || q.fav || q.status || q.stock || q.category_id || q.brand_id || q.availability);
        if (hasCol && !other) {
            return 'Ninguna fila cumple los filtros de columna. <button type="button" class="pl-btn2" data-alv="clear-filters">Quitar filtros de columna</button>';
        }
        if (!hasCol && !other) return 'Aún no hay productos en el catálogo.';
        var why = [];
        if (q.search) why.push('la búsqueda «' + q.search + '»');
        if (q.fav) why.push('solo mis favoritos');
        if (kpiOn) why.push($('[data-kpi="' + kpiOn + '"] .pl-kpi__l').textContent.toLowerCase());
        Object.keys(grid.filters).forEach(function (k) { why.push(filterText(k)); });
        return '<div class="pl-noresults"><span class="pl-noresults__ic">' + svg(I.empty, 30, ' stroke-width="1.8"') + '</span>' +
            '<h3>Sin resultados con estos filtros</h3>' +
            '<p>Ningún producto cumple con ' + esc(why.length ? why.join(', ') : 'los filtros actuales') + '. Quita algún filtro o vuelve a la variante guardada.</p>' +
            '<div class="pl-noresults__btns"><button type="button" class="pl-btn2" data-alv="clear-all">Quitar todos los filtros</button>' +
            '<button type="button" class="pl-btnp" data-alv="reset">' + svg(I.reset, 15) + ' Restablecer</button></div></div>';
    }

    // ── Paginación y pie ──────────────────────────────────────────────────
    function renderFooter(d) {
        var all = d.per_page >= d.total || grid.perPage === 'all';
        var from = d.total ? (d.page - 1) * d.per_page + 1 : 0;
        var to = Math.min(d.total, d.page * d.per_page);
        var multiPg = d.last_page > 1;
        var t = d.totals || {};
        $('[data-pager]').hidden = !d.total || grid.perPage === 'all';
        $('[data-page-info]').textContent = d.total ? 'Filas ' + intf.format(from) + '–' + intf.format(to) + ' de ' + intf.format(d.total) : 'Sin filas';
        var pageInput = $('[data-page]');
        pageInput.value = d.page;
        pageInput.max = d.last_page;
        $('[data-last-page]').textContent = d.last_page;
        $('[data-pg="first"]').disabled = $('[data-pg="prev"]').disabled = d.page <= 1;
        $('[data-pg="next"]').disabled = $('[data-pg="last"]').disabled = d.page >= d.last_page;
        $('[data-pg-hint]').textContent = multiPg ? 'Totales del pie: del total filtrado · ↓ en la última fila pasa a la siguiente página' : '';
        $('[data-foot-rows]').textContent = plural(d.total, 'fila', 'filas') + (multiPg && !all ? ' en total' : '');
        $$('[data-tot-lbl]').forEach(function (s) { s.textContent = multiPg ? 'del total' : 'total'; });
        $('[data-foot-stock]').textContent = intf.format(t.stock || 0) + ' unid.';
        $('[data-foot-value]').textContent = money.format(Math.round(t.inventory_value || 0)) + ' MXN';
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
    var stMenu = $('[data-status-menu]');
    function renderBatch(ids) {
        var show = ids.length > 1;
        batch.hidden = !show;
        if (!show && stMenu) { stMenu.hidden = true; }
        $('[data-batch-n]').textContent = plural(ids.length, 'seleccionado', 'seleccionados');
    }
    batch.addEventListener('click', function (e) {
        var b = e.target.closest('[data-batch-act]');
        var st = e.target.closest('[data-set-status]');
        if (st) { stMenu.hidden = true; setStatusBatch(st.getAttribute('data-set-status')); return; }
        if (!b) return;
        switch (b.getAttribute('data-batch-act')) {
            case 'bulk-edit': action('bulk-edit'); break;
            case 'status':
                stMenu.hidden = !stMenu.hidden;
                b.setAttribute('aria-expanded', stMenu.hidden ? 'false' : 'true');
                if (!stMenu.hidden) { var f = stMenu.querySelector('button'); if (f) f.focus(); }
                break;
            case 'export': action('export'); break;
            case 'delete': action('delete'); break;
            case 'clear': grid.setChecked([]); status('Selección quitada', 'info'); break;
        }
    });
    document.addEventListener('mousedown', function (e) { if (stMenu && !stMenu.hidden && !e.target.closest('[data-batch]')) stMenu.hidden = true; });
    function setStatusBatch(v) {
        var ids = grid.checkedIds();
        if (!ids.length) return;
        var label = v === '1' ? 'Activo' : 'Borrador';
        fetchJson(cfg.urls.save, { method: 'POST', body: { changes: ids.map(function (id) { return { id: id, field: 'is_active', value: +v }; }) } }).then(function (res) {
            if (!res.ok) { status((res.data && res.data.message) || 'No se pudo cambiar el estatus.', 'bad'); return; }
            var failed = ((res.data && res.data.results) || []).filter(function (r) { return !r.ok; });
            var bad = failed.length;
            status(bad ? 'Estatus «' + label + '»: ' + bad + ' de ' + plural(ids.length, 'producto', 'productos') + ' sin cambiar. ' + (failed[0].error || '') : 'Estatus «' + label + '» aplicado a ' + plural(ids.length, 'producto', 'productos'), bad ? 'warn' : 'ok');
            window.SAP_LIST.reload();
        });
    }

    // ── Menú de fila (clic derecho): Ver, Editar, Copiar, Eliminar ────────
    var rowMenu = null;
    function closeRowMenu() { if (rowMenu) { rowMenu.remove(); rowMenu = null; document.removeEventListener('mousedown', outsideRowMenu, true); } }
    function outsideRowMenu(e) { if (rowMenu && !rowMenu.contains(e.target)) closeRowMenu(); }
    function openRowMenu(row, x, y) {
        closeRowMenu();
        var many = grid.checkedIds().length > 1;
        rowMenu = document.createElement('div');
        rowMenu.className = 'pl-menu pl-menu--row';
        rowMenu.setAttribute('role', 'menu');
        rowMenu.setAttribute('aria-label', 'Acciones de ' + row.name);
        rowMenu.innerHTML =
            '<button type="button" role="menuitem" class="pl-mi" data-rm="copy-cells">' + svg(I.copy) + ' Copiar celdas <span style="margin-left:auto;padding-left:14px;color:#6b7280;font-size:11.5px">Ctrl+C</span></button>' +
            '<a role="menuitem" class="pl-mi" href="' + esc(showUrl(row.id, false)) + '" data-rm="view">' + svg(I.eye) + ' Ver</a>' +
            (cfg.canEdit ? '<a role="menuitem" class="pl-mi" href="' + esc(showUrl(row.id, true)) + '" data-rm="edit">' + svg(I.pencil) + ' Editar</a>' : '') +
            (cfg.canCreate ? '<button type="button" role="menuitem" class="pl-mi" data-rm="copy">' + svg(I.copy) + ' Copiar producto</button>' : '') +
            (canDelete ? '<button type="button" role="menuitem" class="pl-mi pl-mi--danger" data-rm="delete">' + svg(I.trash) + (many ? ' Eliminar ' + plural(grid.checkedIds().length, 'producto', 'productos') : ' Eliminar') + '</button>' : '');
        document.body.appendChild(rowMenu);
        var w = rowMenu.offsetWidth, h = rowMenu.offsetHeight;
        rowMenu.style.left = Math.min(x, window.innerWidth - w - 8) + 'px';
        rowMenu.style.top = (y + h > window.innerHeight - 8 ? Math.max(8, y - h) : y) + 'px';
        rowMenu.addEventListener('click', function (e) {
            var it = e.target.closest('[data-rm]');
            if (!it) return;
            var k = it.getAttribute('data-rm');
            if (k === 'view' || k === 'edit') { if (!e.ctrlKey && !e.metaKey) { e.preventDefault(); go(it.getAttribute('href')); } closeRowMenu(); return; }
            closeRowMenu();
            if (k === 'copy-cells') { grid.copyCells(); try { grid.focusEl.focus(); } catch (er) {} }
            if (k === 'copy') copyProduct(row);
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
    // Teclado: Mayús+F10 o la tecla de menú abren el menú de la fila activa.
    grid.focusEl.addEventListener('keydown', function (e) {
        if ((e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) && grid.activeRow()) {
            e.preventDefault();
            var td = grid.tbody.querySelector('tr[data-ri="' + grid.active.r + '"] td[data-ci="' + grid.active.c + '"]');
            var r = td ? td.getBoundingClientRect() : { left: 100, bottom: 100 };
            openRowMenu(grid.activeRow(), r.left, r.bottom);
        }
    });

    function copyProduct(one) {
        SAP.confirm({ title: 'Copiar producto', message: 'Se creará una copia de «' + (one ? one.name : 'el producto') + '» como Borrador (inactiva), con SKU nuevo, existencia 0 y sin imágenes.', confirmLabel: 'Copiar' })
            .then(function (ok) {
                if (!ok) return;
                fetchJson(cfg.urls.copy, { method: 'POST', body: { id: one.id } }).then(function (res) {
                    if (!res.ok) { status((res.data && res.data.message) || 'No se pudo copiar.', 'bad'); return; }
                    status('Copia creada: ' + res.data.sku, 'ok');
                    go(res.data.redirect);
                });
            });
    }

    // ── Diálogos propios (estilo del diseño) ──────────────────────────────
    function modal(o) {
        var prev = document.activeElement;
        var back = document.createElement('div');
        back.className = 'pl-modal';
        back.style.paddingTop = (o.top || 120) + 'px';
        var dlg = document.createElement('section');
        dlg.className = 'pl-dlg' + (o.className ? ' ' + o.className : '');
        dlg.setAttribute('role', 'dialog');
        dlg.setAttribute('aria-modal', 'true');
        dlg.setAttribute('aria-labelledby', o.labelId);
        dlg.style.width = o.width + 'px';
        dlg.innerHTML = o.html;
        back.appendChild(dlg);
        document.body.appendChild(back);
        var h = {
            el: dlg,
            close: function () { back.remove(); document.removeEventListener('keydown', onKey, true); if (o.onClose) o.onClose(); if (prev && prev.focus) prev.focus(); }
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
    var X16 = svg(I.x, 18);

    // Elegir columnas y layout
    function openColumnsDialog() {
        var h = modal({
            labelId: 'pl-shc-t', width: 580, top: 120,
            html: '<div class="pl-dlg__head"><div class="pl-dlg__titles"><h2 id="pl-shc-t" class="pl-dlg__title">Elegir columnas y layout</h2>' +
                '<span class="pl-dlg__sub">SKU es la columna clave: siempre visible y fija a la izquierda.</span></div>' +
                '<button type="button" class="pl-dlg__x" data-dlg-close aria-label="Cerrar elegir columnas">' + X16 + '</button></div>' +
                '<div class="pl-cols__bar"><label>Layout <select data-c-lay></select></label>' +
                '<label class="pl-chk" style="font-size:12.5px;font-weight:600;color:#374151"><input type="checkbox" data-c-fav> Solo mis favoritos</label>' +
                '<span class="pl-cols__count" data-c-count></span></div>' +
                '<ul class="pl-cols" data-c-list></ul>' +
                '<div class="pl-dlg__foot pl-dlg__foot--split"><div><button type="button" class="pl-btn2 pl-btn2--lg" data-c-reset>Restablecer layout</button>' +
                '<button type="button" class="pl-btn2 pl-btn2--lg" data-c-save>Guardar como variante…</button></div>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-dlg-close>Listo</button></div>'
        });
        var el = h.el;
        var laySel = el.querySelector('[data-c-lay]');
        if (window.SAP && window.SAP.layoutDefault) window.SAP.layoutDefault(laySel, { layouts: function () { return layouts; }, url: function (id) { return cfg.urls.layouts + '/' + id; } });
        function drawLay() {
            laySel.innerHTML = '<option value="">Estándar</option>' + layouts.map(function (l) {
                return '<option value="' + l.id + '">' + esc(l.name) + (l.is_default ? ' (predeterminada)' : '') + '</option>';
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
            el.querySelector('[data-c-fav]').checked = !!grid.query.fav;
            drawLay();
        }
        draw();
        laySel.addEventListener('change', function () { applyVariant(laySel.value).then(draw); });
        el.addEventListener('change', function (e) {
            if (e.target.matches('[data-c-fav]')) { setFav(e.target.checked); markVariantDirty(); drawLay(); return; }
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
        var nf = Object.keys(s.filters).length;
        return plural(nC, 'columna visible', 'columnas visibles') + ' y su orden, anchos' + (sc ? ', orden por ' + (sc.title || sc.label).toLowerCase() : '') +
            (nf ? ', ' + plural(nf, 'filtro de columna', 'filtros de columna') : '') + (s.sums.length ? ', Σ totales' : '') + (s.subtotals ? ', subtotales por categoría' : '') +
            ', ' + (s.perPage === 'all' ? 'todas las filas' : s.perPage + ' filas por página');
    }

    // Guardar layout como variante
    function openSaveLayoutDialog() {
        var cur = layouts.filter(function (l) { return String(l.id) === currentVariant; })[0];
        var h = modal({
            labelId: 'pl-sl-t', width: 460, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="pl-sl-t" class="pl-dlg__title">Guardar layout como variante</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>Nombre del layout</span>' +
                '<input class="pl-in" type="text" maxlength="60" data-l-name autofocus placeholder="Ej. Inventario con costos" value="' + esc(cur ? cur.name : '') + '"></label>' +
                '<label class="pl-chk"><input type="checkbox" data-l-default' + (cur && cur.is_default ? ' checked' : '') + '> Usar como predeterminada al abrir Productos</label>' +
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
            conf.fav = !!grid.query.fav;
            var body = { name: n, is_default: el.querySelector('[data-l-default]').checked, config: conf };
            var same = layouts.filter(function (l) { return l.name.toLowerCase() === n.toLowerCase(); })[0];
            var req = same
                ? fetchJson(cfg.urls.layouts + '/' + same.id, { method: 'PUT', body: body })
                : fetchJson(cfg.urls.layouts, { method: 'POST', body: body });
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
        var h = modal({
            labelId: 'pl-bs-t', width: 460, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="pl-bs-t" class="pl-dlg__title">Buscar productos</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>SKU, nombre o modelo</span>' +
                '<input class="pl-in" type="search" data-s-q autofocus autocomplete="off" placeholder="Ej. BOM-CEN o bomba" value="' + esc(searchTerm()) + '"></label>' +
                '<p class="pl-note">Busca en todo el catálogo; se suma a los filtros de columna activos.</p></div>' +
                '<div class="pl-dlg__foot"><button type="button" class="pl-btn2 pl-btn2--lg" data-dlg-close>Cancelar</button>' +
                (searchTerm() ? '<button type="button" class="pl-btn2 pl-btn2--lg" data-s-clear>Quitar búsqueda</button>' : '') +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-s-go>Buscar</button></div>'
        });
        var q = h.el.querySelector('[data-s-q]');
        var run = function () {
            var t = q.value.trim();
            h.close();
            grid.setQuery({ search: t || null }).then(function () {
                renderChips();
                if (t) status(grid.total ? plural(grid.total, 'producto encontrado', 'productos encontrados') : 'Sin resultados con estos filtros', grid.total ? 'ok' : 'warn');
            });
        };
        q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); run(); } });
        h.el.querySelector('[data-s-go]').addEventListener('click', run);
        var cl = h.el.querySelector('[data-s-clear]');
        if (cl) cl.addEventListener('click', function () { h.close(); setSearch(''); });
    }

    // Exportar a Excel con el layout actual: usa el panel de exportación si existe.
    function exportSheet() {
        if (window.SAP_EXPORT && window.SAP_EXPORT.open) { action('export'); return; }
        var blob = new Blob([grid.toCsv()], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a');
        var d = new Date();
        a.href = URL.createObjectURL(blob);
        a.download = 'Productos_hoja_' + d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0') + '.csv';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
        status('Hoja descargada: filas de esta página con las columnas visibles.', 'ok');
    }

    function openHelp() {
        var wrap = document.createElement('div');
        wrap.innerHTML = '<ul class="sap-help-list">' +
            '<li><b>Editar:</b> doble clic, F2 o empieza a teclear. Enter baja, Tab a la derecha, Esc cancela.</li>' +
            '<li><b>Seleccionar:</b> clic en una celda; Shift+clic o Shift+flechas para un rango; clic en el número de fila para la fila completa; Ctrl+clic en el número agrega filas sueltas.</li>' +
            '<li><b>Moverte:</b> ↓ en la última fila pasa a la página siguiente; AvPág / RePág cambian de página.</li>' +
            '<li><b>Copiar:</b> Ctrl+C copia la selección para pegarla en Excel.</li>' +
            '<li><b>Guardar:</b> «Guardar» usa la Edición masiva existente. Ctrl+Z / Ctrl+Y deshacen y rehacen.</li>' +
            '<li>La celda cambiada queda marcada en la esquina; pasa el mouse para ver el valor anterior.</li>' +
            '<li>Clic derecho en una fila: Ver, Editar, Copiar, Eliminar.</li></ul>';
        SAP.dialog.open({ title: 'Edición en celda', content: wrap, width: 480, buttons: [{ label: 'Entendido', primary: true }] });
    }

    // ── Administrar tipos de material ─────────────────────────────────────
    function openMaterialTypes() {
        if (!cfg.materialTypes) { status('Los tipos de material aún no están disponibles.', 'warn'); return; }
        var types = [];
        var editing = null; // null | {id?:..}
        var err = '';
        var h = modal({
            labelId: 'pl-tm-t', width: 760, top: 150, className: 'pl-dlg--tm',
            html: '<div class="pl-dlg__head pl-dlg__head--center"><h2 id="pl-tm-t" class="pl-dlg__title">Administrar tipos de material</h2>' +
                '<span class="pl-tm__count" data-t-count></span>' +
                '<button type="button" class="pl-dlg__x pl-dlg__x--sm" data-dlg-close aria-label="Cerrar">' + svg(I.x, 16) + '</button></div>' +
                '<p class="pl-tm__intro">El tipo de material se elige al crear un producto y define qué pestañas y campos pide la ficha (como en SAP). Desactivar un tipo lo quita de «Crear», pero los productos que ya lo tienen lo conservan.</p>' +
                '<div class="pl-tm__wrap"><table class="pl-tm"><thead><tr><th>CÓDIGO</th><th>NOMBRE</th><th>DESCRIPCIÓN</th><th class="pl-tm__num">PRODUCTOS</th><th>ESTATUS</th><th></th></tr></thead><tbody data-t-rows></tbody></table></div>' +
                '<div data-t-form></div>' +
                '<div class="pl-tm__foot">' + (cfg.canEdit ? '<button type="button" class="pl-tm__add" data-t-new>+ Agregar tipo de material</button>' : '') +
                '<button type="button" class="pl-btn2 pl-tm__close" data-dlg-close>Cerrar</button></div>'
        });
        var el = h.el;
        function load() {
            return fetchJson(cfg.urls.materialTypes).then(function (res) {
                types = (res.ok && res.data && res.data.types) || [];
                draw();
            });
        }
        function draw() {
            var act = types.filter(function (t) { return t.is_active; }).length;
            el.querySelector('[data-t-count]').textContent = plural(act, 'tipo activo', 'tipos activos') + ' de ' + types.length;
            el.querySelector('[data-t-rows]').innerHTML = types.map(function (t) {
                return '<tr class="' + (t.is_active ? '' : 'is-off') + '"><td class="pl-tm__code">' + esc(t.code) + '</td>' +
                    '<td class="pl-tm__name">' + esc(t.name) + (t.is_standard ? '<span class="pl-tm__std" title="Tipo estándar: solo se edita la descripción y no se desactiva">estándar</span>' : '') + '</td>' +
                    '<td class="pl-tm__desc">' + esc(t.description || '') + '</td>' +
                    '<td class="pl-tm__num">' + intf.format(t.products) + '</td>' +
                    '<td><span class="pl-tm__st">' + (t.is_active ? 'Activo' : 'Inactivo') + '</span></td>' +
                    '<td class="pl-tm__acts">' + (cfg.canEdit ? '<button type="button" class="pl-btn2" data-t-edit="' + t.id + '">Editar</button> ' +
                        (t.is_standard ? '' : '<button type="button" class="pl-btn2" data-t-toggle="' + t.id + '">' + (t.is_active ? 'Desactivar' : 'Activar') + '</button>') : '') + '</td></tr>';
            }).join('');
            var formBox = el.querySelector('[data-t-form]');
            var addBtn = el.querySelector('[data-t-new]');
            if (addBtn) addBtn.hidden = !!editing;
            if (!editing) { formBox.innerHTML = ''; return; }
            var std = !!editing.is_standard;
            formBox.innerHTML = '<div class="pl-tmf"><b>' + (editing.id ? 'Editar «' + esc(editing.code) + '»' : 'Nuevo tipo de material') + '</b>' +
                '<div class="pl-tmf__row">' +
                '<label class="pl-tmf__code">Código *<input type="text" data-t-code maxlength="6" placeholder="Ej. HERR" value="' + esc(editing.code || '') + '"' + (editing.id ? ' disabled' : '') + '></label>' +
                '<label class="pl-tmf__name">Nombre *<input type="text" data-t-name maxlength="60" placeholder="Ej. Herramienta" value="' + esc(editing.name || '') + '"' + (std ? ' disabled' : '') + '></label>' +
                '<label class="pl-tmf__desc">Descripción<input type="text" data-t-desc maxlength="255" placeholder="Para qué se usa" value="' + esc(editing.description || '') + '"></label>' +
                (std ? '' : '<label class="pl-tmf__act"><input type="checkbox" data-t-active' + (editing.is_active !== false ? ' checked' : '') + '>Activo</label>') +
                '</div>' +
                (err ? '<span role="alert" class="pl-err">' + esc(err) + '</span>' : '') +
                '<div class="pl-tmf__btns"><button type="button" class="pl-btn2" data-t-cancel>Cancelar</button><button type="button" class="pl-btnp" data-t-save>Guardar tipo</button></div></div>';
            var first = formBox.querySelector(editing.id ? (std ? '[data-t-desc]' : '[data-t-name]') : '[data-t-code]');
            if (first) setTimeout(function () { first.focus(); }, 0);
        }
        el.addEventListener('click', function (e) {
            var ed = e.target.closest('[data-t-edit]'), tg = e.target.closest('[data-t-toggle]');
            if (ed) { err = ''; editing = types.filter(function (t) { return t.id === +ed.getAttribute('data-t-edit'); })[0]; draw(); return; }
            if (e.target.closest('[data-t-new]')) { err = ''; editing = { is_active: true }; draw(); return; }
            if (tg) {
                var t = types.filter(function (x) { return x.id === +tg.getAttribute('data-t-toggle'); })[0];
                fetchJson(cfg.urls.materialTypes + '/' + tg.getAttribute('data-t-toggle') + '/estatus', { method: 'POST' }).then(function (res) {
                    if (!res.ok) { status((res.data && res.data.message) || 'No se pudo cambiar el estatus.', 'bad'); return; }
                    status('Tipo «' + (t ? t.code : '') + '» ' + (t && t.is_active ? 'desactivado: ya no aparece en Crear' : 'activado'), 'ok');
                    load(); reloadTypeOptions();
                });
                return;
            }
            if (e.target.closest('[data-t-cancel]')) { editing = null; err = ''; draw(); return; }
            if (e.target.closest('[data-t-save]')) save();
        });
        el.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.closest('.pl-tmf') && e.target.tagName === 'INPUT') { e.preventDefault(); save(); } });
        function save() {
            var body = { description: el.querySelector('[data-t-desc]').value.trim() };
            if (!editing.is_standard) {
                body.name = el.querySelector('[data-t-name]').value.trim();
                var act = el.querySelector('[data-t-active]'); if (act) body.is_active = act.checked;
                if (!editing.id) body.code = el.querySelector('[data-t-code]').value.trim().toUpperCase();
                if (!body.name || (!editing.id && !body.code)) { err = 'Código y Nombre son obligatorios.'; keepValues(body); draw(); return; }
            }
            var req = editing.id
                ? fetchJson(cfg.urls.materialTypes + '/' + editing.id, { method: 'PUT', body: body })
                : fetchJson(cfg.urls.materialTypes, { method: 'POST', body: body });
            req.then(function (res) {
                if (!res.ok) {
                    var errs = res.data && res.data.errors;
                    err = errs ? errs[Object.keys(errs)[0]][0] : ((res.data && res.data.message) || 'No se guardó.');
                    keepValues(body); draw();
                    return;
                }
                status('Tipo de material «' + (body.code || editing.code) + '» guardado', 'ok');
                editing = null; err = '';
                load();
                reloadTypeOptions();
            });
        }
        function keepValues(body) { editing = Object.assign({}, editing, body.code !== undefined ? { code: body.code } : {}, body.name !== undefined ? { name: body.name } : {}, { description: body.description }); }
        load();
    }
    function reloadTypeOptions() {
        var c = grid.col('material_type_id');
        if (!c) return;
        fetchJson(cfg.urls.materialTypes).then(function (res) {
            if (!res.ok) return;
            c.options = res.data.types.map(function (t) { return { value: String(t.id), label: t.name, code: t.code, inactive: !t.is_active }; });
            var dl = document.getElementById('sapdl-material_type_id'); if (dl) dl.remove();
            grid.reload();
        });
    }

    // ── Acciones de la barra SAP ──────────────────────────────────────────
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        var ids = grid.checkedIds();
        var one = ids.length === 1 ? grid.rowById(ids[0]) : null;
        switch (id) {
            case 'view': if (ids.length === 1) go(showUrl(ids[0], false)); break;
            case 'edit': if (ids.length === 1) go(showUrl(ids[0], true)); break;
            case 'copy': if (one) copyProduct(one); break;
            case 'save': grid.commitEditor(); grid.save(); break;
            case 'discard':
                if (!grid.editCount()) break;
                SAP.confirm({ title: 'Descartar cambios', message: 'Se perderán ' + plural(grid.editCount(), 'cambio', 'cambios') + ' sin guardar de la hoja.', confirmLabel: 'Descartar', danger: true })
                    .then(function (ok) { if (ok) { var n = grid.editCount(); grid.discard(); status('Se descartaron ' + plural(n, 'cambio', 'cambios') + ' de la hoja', 'info'); } });
                break;
            case 'undo': grid.undo(); break;
            case 'redo': grid.redo(); break;
            case 'search': openSearch(); break;
            case 'refresh': window.SAP_LIST.reload(); status('Datos actualizados · ' + (SAP.util ? SAP.util.hhmm() : ''), 'ok'); break;
            case 'print': window.print(); break;
            case 'preview':
                if (one && one.slug) window.open('/producto/' + one.slug, '_blank', 'noopener');
                else window.print();
                break;
            case 'material-types': openMaterialTypes(); break;
        }
    });

    // Ctrl+S / Ctrl+Z / Ctrl+Y dentro de la hoja también funcionan aunque el shell ignore el foco.
    grid.focusEl.addEventListener('keydown', function (e) {
        if (!(e.ctrlKey || e.metaKey) || e.target.closest('.sap-grid__editor')) return;
        var k = e.key.toLowerCase();
        if (k === 's') { e.preventDefault(); e.stopPropagation(); grid.save(); }
        else if (k === 'z' && !e.shiftKey) { e.preventDefault(); e.stopPropagation(); grid.undo(); }
        else if (k === 'y') { e.preventDefault(); e.stopPropagation(); grid.redo(); }
    });

    // ── Arranque ──────────────────────────────────────────────────────────
    (function initKpiFromQuery() {
        var q = cfg.initialQuery || {};
        if (q.status === 'active') kpiOn = 'active';
        else if (q.stock === 'out_of_stock') kpiOn = 'out';
        else if (q.stock === 'low') kpiOn = 'low';
        if (kpiOn) kpi(kpiOn).setAttribute('aria-pressed', 'true');
    })();
    syncEditState();
    syncAlvPressed();
    renderChips();
    loadKpis();
    loadLayouts().then(function (ls) {
        var def = ls.filter(function (l) { return l.is_default; })[0];
        if (def) applyVariant(def.id, true);
        var iq = cfg.initialQuery || {};
        // La URL solo manda si trae filtros distintos a los guardados (un enlace compartido); recargar la hoja los conserva.
        var saved = readSavedFilters();
        var differs = saved && QKEYS.some(function (k) {
            var u = iq[k] === undefined || iq[k] === null ? '' : String(iq[k]);
            var v = saved.q && saved.q[k] !== undefined && saved.q[k] !== null ? String(saved.q[k]) : '';
            return u !== v && u !== '';
        });
        if (differs) saved = null;
        var restored = saved ? restoreSavedFilters(saved) : 0;
        if (restored) renderChips();
        return grid.load().then(function () {
            restoringFilters = false;
            saveFilters();
            if (restored) status('Se aplicaron tus filtros guardados · «Quitar todos» los limpia', 'info');
        });
    });
})();
