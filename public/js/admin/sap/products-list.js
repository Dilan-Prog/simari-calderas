/*
 * Productos v2 — Vista general (List Report). Conecta la página con SAP.Grid:
 * KPI clicables, «Mostrar» filas, búsqueda, «Mis favoritos», variantes (layouts),
 * barra del ALV (detalle, orden, filtro, Σ, subtotales, columnas, guardar layout,
 * hoja CSV, imprimir), acciones de la barra SAP y «Administrar tipos de material».
 * Expone window.SAP_LIST = { grid, reload(), selectedIds() } para los diálogos de
 * otros módulos (lote, eliminar, exportar, historial).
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

    // ── Grid ───────────────────────────────────────────────────────────────
    var grid = new SAP.Grid($('[data-grid]'), {
        columns: cfg.columns,
        dataUrl: cfg.urls.data,
        saveUrl: cfg.urls.save,
        favoriteUrl: cfg.urls.favorite,
        perPage: cfg.perPageDefault,
        canEdit: cfg.canEdit,
        query: Object.assign({}, cfg.initialQuery || {}),
        onLink: function (row) { go(row.url); },
        onStatus: function (m, t) { status(m, t); },
        onChange: syncEditState,
        onData: function (d) { renderFooter(d); },
        onCheck: function (ids) { renderSelectionCount(ids); },
        onSelectionInfo: function (txt) { $('[data-sel-info]').textContent = txt; },
        onFiltersChange: renderChips,
        onLayoutChange: function () { markVariantDirty(); }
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
            SAP.actions.setLabel('save', n > 0 ? n + ' cambio' + (n === 1 ? '' : 's') + ' · Guardar' : 'Guardar');
        }
        if (SAP.dirty) SAP.dirty.set(n > 0);
        $('[data-changes]').textContent = n > 0 ? n + ' cambio' + (n === 1 ? '' : 's') + ' sin guardar' : '';
    }
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return grid.save(); });

    // ── KPI ───────────────────────────────────────────────────────────────
    function loadKpis() {
        return fetchJson(cfg.urls.kpis).then(function (res) {
            if (!res.ok || !res.data) return;
            var k = res.data;
            $('[data-kpi="total"] .sap-kpi__value').textContent = intf.format(k.total);
            $('[data-kpi="active"] .sap-kpi__value').textContent = intf.format(k.active);
            $('[data-kpi="active"] .sap-kpi__sub').textContent = k.published_pct + ' % publicados en tienda';
            $('[data-kpi="out"] .sap-kpi__value').textContent = intf.format(k.out_of_stock);
            $('[data-kpi="low"] .sap-kpi__value').textContent = intf.format(k.low);
            $('[data-kpi="value"] .sap-kpi__value').textContent = money.format(k.inventory_value);
        });
    }
    $$('[data-kpi]').forEach(function (card) {
        card.addEventListener('click', function () {
            var kind = card.getAttribute('data-kpi');
            var on = !card.classList.contains('is-on');
            $$('[data-kpi]').forEach(function (c) { c.classList.remove('is-on'); c.setAttribute('aria-pressed', 'false'); });
            if (on) { card.classList.add('is-on'); card.setAttribute('aria-pressed', 'true'); }
            var patch = { status: null, stock: null };
            if (on && kind === 'active') patch.status = 'active';
            if (on && kind === 'out') patch.stock = 'out_of_stock';
            if (on && kind === 'low') patch.stock = 'low';
            if (kind === 'value' && on) { grid.sort = { col: 'inventory_value', dir: 'desc' }; }
            else if (grid.sort.col === 'inventory_value') { grid.sort = { col: '', dir: 'asc' }; }
            grid.setQuery(patch);
        });
    });

    // ── Barra superior: búsqueda, favoritos, Mostrar, variantes ───────────
    var search = $('[data-search]');
    var searchTimer;
    search.value = (cfg.initialQuery || {}).search || '';
    search.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () { grid.setQuery({ search: search.value.trim() }); }, 300);
    });
    search.addEventListener('keydown', function (e) { if (e.key === 'Enter') { clearTimeout(searchTimer); grid.setQuery({ search: search.value.trim() }); } });

    var favBtn = $('[data-fav-filter]');
    if ((cfg.initialQuery || {}).fav) favBtn.setAttribute('aria-pressed', 'true');
    favBtn.addEventListener('click', function () {
        var on = favBtn.getAttribute('aria-pressed') !== 'true';
        favBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        grid.setQuery({ fav: on ? 1 : null });
    });

    var perSel = $('[data-per-page]');
    perSel.addEventListener('change', function () {
        var v = perSel.value;
        if (v === 'other') {
            var n = window.prompt('¿Cuántas filas por página? (1 a 9999)', String(grid.perPage));
            n = parseInt(n, 10);
            if (!n || n < 1 || n > 9999) { perSel.value = String(grid.perPage); status('Escribe un número entero de 1 a 9999.', 'warn'); return; }
            ensurePerOption(n);
            perSel.value = String(n);
            grid.setPerPage(n);
        } else if (v === 'all') {
            grid.setPerPage('all');
        } else {
            grid.setPerPage(parseInt(v, 10));
        }
        markVariantDirty();
    });
    function ensurePerOption(n) {
        if (!perSel.querySelector('option[value="' + n + '"]')) {
            var o = document.createElement('option'); o.value = String(n); o.textContent = String(n);
            perSel.insertBefore(o, perSel.querySelector('option[value="all"]'));
        }
    }

    // Variantes
    var layouts = [];
    var variantSel = $('[data-variant]');
    var currentVariant = '';
    function loadLayouts(selectId) {
        return fetchJson(cfg.urls.layouts).then(function (res) {
            layouts = (res.ok && res.data && res.data.layouts) || [];
            variantSel.innerHTML = '<option value="">Estándar</option>' + layouts.map(function (l) {
                return '<option value="' + l.id + '">' + esc(l.name) + (l.is_default ? ' (predeterminada)' : '') + '</option>';
            }).join('');
            if (selectId !== undefined) variantSel.value = selectId ? String(selectId) : '';
            return layouts;
        });
    }
    function applyVariant(id) {
        currentVariant = id ? String(id) : '';
        var l = layouts.filter(function (x) { return String(x.id) === currentVariant; })[0];
        var conf = l ? l.config : null;
        if (conf && conf.perPage) { ensurePerOption(conf.perPage); perSel.value = String(conf.perPage); }
        else perSel.value = String(cfg.perPageDefault);
        variantSel.classList.remove('is-dirty');
        return grid.applyLayout(conf);
    }
    variantSel.addEventListener('change', function () { applyVariant(variantSel.value); });
    function markVariantDirty() { variantSel.classList.add('is-dirty'); variantSel.title = 'La variante tiene cambios sin guardar'; }

    // ── Barra del ALV ─────────────────────────────────────────────────────
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-alv]');
        if (!b) return;
        var cmd = b.getAttribute('data-alv');
        var col = grid.activeColumn();
        switch (cmd) {
            case 'detail':
                var row = grid.activeRow() || (grid.checkedIds().length === 1 ? grid.rowById(grid.checkedIds()[0]) : null);
                if (!row) { status('Elige una celda o una fila para ver su detalle.', 'warn'); return; }
                go(row.url); return;
            case 'sort-asc': case 'sort-desc':
                if (!col || !col.sortable) { status('Elige una celda de la columna que quieres ordenar.', 'warn'); return; }
                grid.sortBy(col.key, cmd === 'sort-asc' ? 'asc' : 'desc'); markVariantDirty(); return;
            case 'filter': openFilterDialog(col); return;
            case 'sums': grid.toggleSums(); b.setAttribute('aria-pressed', grid.sums ? 'true' : 'false'); return;
            case 'subtotals': grid.toggleSubtotals(); b.setAttribute('aria-pressed', grid.subtotals ? 'true' : 'false'); return;
            case 'columns': openColumnsDialog(); return;
            case 'save-layout': openSaveLayoutDialog(); return;
            case 'csv': downloadCsv(); return;
            case 'print': window.print(); return;
            case 'help': openHelp(); return;
            case 'material-types': openMaterialTypes(); return;
            case 'clear-filters': grid.clearFilters(); markVariantDirty(); return;
        }
    });

    function renderChips(filters) {
        var box = $('[data-chips]');
        var keys = Object.keys(filters || {});
        if (!keys.length) { box.hidden = true; box.innerHTML = ''; return; }
        box.hidden = false;
        box.innerHTML = keys.map(function (k) {
            var c = grid.col(k);
            var label = c ? c.label : k;
            var val = filters[k];
            if (c && c.type === 'enum') {
                val = String(val).split(',').map(function (v) { var o = grid.option(c, v); return o ? o.label : (v === '__null__' ? '(vacío)' : v); }).join(', ');
            }
            return '<span class="sap-chip">' + esc(label) + ': ' + esc(val) + '<button type="button" data-chip-remove="' + esc(k) + '" aria-label="Quitar filtro de ' + esc(label) + '">×</button></span>';
        }).join('') + '<button type="button" class="sap-linkbtn" data-alv="clear-filters">Quitar todos</button>';
    }
    root.addEventListener('click', function (e) {
        var x = e.target.closest('[data-chip-remove]');
        if (x) { grid.setFilter(x.getAttribute('data-chip-remove'), null); markVariantDirty(); }
    });

    function renderFooter(d) {
        var from = d.total ? (d.page - 1) * d.per_page + 1 : 0;
        var to = Math.min(d.total, d.page * d.per_page);
        $('[data-count]').textContent = intf.format(d.total) + ' producto' + (d.total === 1 ? '' : 's');
        var t = d.totals || {};
        $('[data-foot-totals]').textContent = 'Existencia ' + intf.format(t.stock || 0) + ' · Valor de inventario ' + money.format(t.inventory_value || 0);
        $('[data-page-info]').textContent = 'Filas ' + intf.format(from) + '–' + intf.format(to) + ' de ' + intf.format(d.total);
        var pageInput = $('[data-page]');
        pageInput.value = d.page;
        pageInput.max = d.last_page;
        $('[data-last-page]').textContent = d.last_page;
        $('[data-pg="first"]').disabled = $('[data-pg="prev"]').disabled = d.page <= 1;
        $('[data-pg="next"]').disabled = $('[data-pg="last"]').disabled = d.page >= d.last_page;
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-pg]');
        if (!b) return;
        var to = { first: 1, prev: grid.page - 1, next: grid.page + 1, last: grid.lastPage }[b.getAttribute('data-pg')];
        grid.goPage(to);
    });
    $('[data-page]').addEventListener('change', function () { grid.goPage(parseInt(this.value, 10) || 1); });

    function renderSelectionCount(ids) {
        $('[data-checked-info]').textContent = ids.length ? ids.length + ' seleccionado' + (ids.length === 1 ? '' : 's') : '';
        if (SAP.actions) SAP.actions.setBadge('bulk-edit', ids.length > 1 ? String(ids.length) : null);
    }

    // ── Diálogos ──────────────────────────────────────────────────────────
    function openDialog(o) {
        return SAP.dialog.open(o);
    }

    function openFilterDialog(col) {
        var cols = grid.allColumns.filter(function (c) { return c.filterable; });
        if (!col || !col.filterable) col = cols[0];
        var wrap = document.createElement('div');
        wrap.className = 'sap-form';
        wrap.innerHTML =
            '<label class="sap-field"><span>Columna</span><select data-f-col>' + cols.map(function (c) {
                return '<option value="' + c.key + '"' + (c.key === col.key ? ' selected' : '') + '>' + esc(c.label) + '</option>';
            }).join('') + '</select></label>' +
            '<div data-f-value></div>' +
            '<p class="sap-help" data-f-help></p>';
        var colSel = wrap.querySelector('[data-f-col]');
        function renderValue() {
            var c = grid.col(colSel.value);
            var cur = grid.filters[c.key] || '';
            var box = wrap.querySelector('[data-f-value]');
            var help = wrap.querySelector('[data-f-help]');
            if (c.type === 'enum') {
                var selected = String(cur).split(',');
                box.innerHTML = '<div class="sap-checklist">' + (c.options || []).map(function (o) {
                    return '<label><input type="checkbox" value="' + esc(o.value) + '"' + (selected.indexOf(String(o.value)) >= 0 ? ' checked' : '') + '> ' + esc(o.label) + '</label>';
                }).join('') + '</div>';
                help.textContent = 'Marca uno o varios valores.';
            } else {
                box.innerHTML = '<label class="sap-field"><span>Valor</span><input type="text" data-f-input value="' + esc(cur) + '" autocomplete="off"></label>';
                help.textContent = c.type === 'text' ? 'Muestra las filas que contienen el texto.'
                    : c.type === 'date' ? 'Ejemplos: 2026-12-01, >=2026-11-01, 2026-11-01..2026-11-30.'
                        : 'Ejemplos: >10, <=5, =3, 10-20 (rango).';
                setTimeout(function () { var i = box.querySelector('input'); if (i) i.focus(); }, 0);
            }
        }
        colSel.addEventListener('change', renderValue);
        renderValue();
        var apply = function () {
            var c = grid.col(colSel.value), val;
            if (c.type === 'enum') {
                val = $$('input:checked', wrap).map(function (i) { return i.value; }).join(',');
            } else {
                val = wrap.querySelector('[data-f-input]').value.trim();
                if (val && c.type !== 'text' && c.type !== 'date' && !/^(>=|<=|>|<|=)?\s*-?[\d,.$]+$|^-?[\d.]+\s*-\s*-?[\d.]+$/.test(val)) {
                    status('Filtro no válido para «' + c.label + '». Usa >, <, >=, <=, = o un rango a-b.', 'bad');
                    return false;
                }
            }
            grid.setFilter(c.key, val);
            markVariantDirty();
        };
        wrap.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('[data-f-input]')) { e.preventDefault(); if (apply() !== false) h.close(); } });
        var h = openDialog({
            title: 'Filtrar por columna', content: wrap, width: 420,
            buttons: [
                { label: 'Quitar filtro', onClick: function () { grid.setFilter(colSel.value, null); markVariantDirty(); } },
                { label: 'Cancelar' },
                { label: 'Aplicar', primary: true, onClick: apply }
            ]
        });
    }

    function openColumnsDialog() {
        var wrap = document.createElement('div');
        function draw() {
            wrap.innerHTML = '<p class="sap-help">Marca las columnas visibles y cambia su orden con las flechas. SKU es la clave y queda fija.</p>' +
                '<table class="sap-mini-table"><thead><tr><th>Visible</th><th>Columna</th><th>Ancho</th><th>Orden</th></tr></thead><tbody>' +
                grid.allColumns.map(function (c, i) {
                    return '<tr><td><input type="checkbox" data-c-vis="' + c.key + '"' + (c.visible ? ' checked' : '') + (c.frozen ? ' disabled' : '') + ' aria-label="Mostrar ' + esc(c.label) + '"></td>' +
                        '<td>' + esc(c.label) + (c.frozen ? ' <span class="sap-tag">Clave · fija</span>' : '') + '</td>' +
                        '<td>' + (c.width || c.defaultWidth) + ' px</td>' +
                        '<td>' + (c.frozen ? '' : '<button type="button" class="sap-iconbtn" data-c-up="' + c.key + '" aria-label="Subir"' + (i === 0 || grid.allColumns[i - 1].frozen ? ' disabled' : '') + '>▲</button>' +
                            '<button type="button" class="sap-iconbtn" data-c-down="' + c.key + '" aria-label="Bajar"' + (i === grid.allColumns.length - 1 ? ' disabled' : '') + '>▼</button>') + '</td></tr>';
                }).join('') + '</tbody></table>';
        }
        draw();
        wrap.addEventListener('change', function (e) {
            var k = e.target.getAttribute('data-c-vis');
            if (!k) return;
            var c = grid.col(k);
            c.visible = e.target.checked;
            if (!grid.visibleColumns().length) { c.visible = true; e.target.checked = true; return; }
            grid.render(); markVariantDirty();
        });
        wrap.addEventListener('click', function (e) {
            var up = e.target.closest('[data-c-up]'), down = e.target.closest('[data-c-down]');
            if (up) { grid.moveColumn(up.getAttribute('data-c-up'), -1); draw(); }
            if (down) { grid.moveColumn(down.getAttribute('data-c-down'), 1); draw(); }
        });
        openDialog({
            title: 'Elegir columnas y layout', content: wrap, width: 520,
            buttons: [
                { label: 'Restablecer layout', onClick: function () { grid.applyLayout(null); perSel.value = String(cfg.perPageDefault); markVariantDirty(); draw(); return false; } },
                { label: 'Guardar como variante…', onClick: function () { openSaveLayoutDialog(); } },
                { label: 'Listo', primary: true }
            ]
        });
    }

    function openSaveLayoutDialog() {
        var cur = layouts.filter(function (l) { return String(l.id) === currentVariant; })[0];
        var wrap = document.createElement('div');
        wrap.className = 'sap-form';
        wrap.innerHTML = '<label class="sap-field"><span>Nombre de la variante *</span><input type="text" maxlength="60" data-l-name value="' + esc(cur ? cur.name : '') + '"></label>' +
            '<label class="sap-check"><input type="checkbox" data-l-default' + (cur && cur.is_default ? ' checked' : '') + '> Usar como predeterminada</label>' +
            '<p class="sap-help">Guarda columnas, orden, anchos, orden de filas, filtros, Σ, subtotales y filas por página.</p>' +
            '<p class="sap-error" data-l-error hidden></p>';
        setTimeout(function () { wrap.querySelector('[data-l-name]').focus(); }, 0);
        var save = function () {
            var name = wrap.querySelector('[data-l-name]').value.trim();
            var err = wrap.querySelector('[data-l-error]');
            if (!name) { err.textContent = 'Escribe un nombre para la variante.'; err.hidden = false; return false; }
            var body = { name: name, is_default: wrap.querySelector('[data-l-default]').checked, config: grid.layoutSnapshot() };
            var same = layouts.filter(function (l) { return l.name.toLowerCase() === name.toLowerCase(); })[0];
            var req = same
                ? fetchJson(cfg.urls.layouts + '/' + same.id, { method: 'PUT', body: body })
                : fetchJson(cfg.urls.layouts, { method: 'POST', body: body });
            req.then(function (res) {
                if (!res.ok) { status((res.data && res.data.message) || 'No se guardó la variante.', 'bad'); return; }
                var id = same ? same.id : res.data.id;
                loadLayouts(id).then(function () { currentVariant = String(id); variantSel.classList.remove('is-dirty'); });
                status('Variante «' + name + '» guardada.', 'ok');
            });
        };
        openDialog({ title: 'Guardar layout como variante', content: wrap, width: 420, buttons: [{ label: 'Cancelar' }, { label: 'Guardar', primary: true, onClick: save }] });
    }

    function downloadCsv() {
        var blob = new Blob([grid.toCsv()], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a');
        var d = new Date();
        a.href = URL.createObjectURL(blob);
        a.download = 'Productos_hoja_' + d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0') + '.csv';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
        status('Hoja descargada: filas de esta página con las columnas visibles. Para todo el catálogo usa Exportar.', 'ok');
    }

    function openHelp() {
        var wrap = document.createElement('div');
        wrap.innerHTML = '<ul class="sap-help-list">' +
            '<li><b>Editar:</b> doble clic, F2 o empieza a teclear. Enter baja, Tab avanza, Esc cancela.</li>' +
            '<li><b>Seleccionar:</b> clic y Shift+clic o Shift+flechas para un rango; Ctrl+A toda la página.</li>' +
            '<li><b>Copiar:</b> Ctrl+C copia la selección para pegarla en Excel.</li>' +
            '<li><b>Guardar:</b> Ctrl+S guarda todos los cambios marcados. Ctrl+Z / Ctrl+Y deshacen y rehacen.</li>' +
            '<li>Las celdas cambiadas llevan una marca en la esquina; pasa el mouse para ver el valor anterior.</li>' +
            '<li>SKU, Últ. modif., Valor inv. y Modificado por no se editan en la hoja.</li></ul>';
        openDialog({ title: 'Edición en celda', content: wrap, width: 460, buttons: [{ label: 'Entendido', primary: true }] });
    }

    // ── Tipos de material ─────────────────────────────────────────────────
    function openMaterialTypes() {
        if (!cfg.materialTypes) { status('Los tipos de material aún no están disponibles.', 'warn'); return; }
        var wrap = document.createElement('div');
        var types = [];
        var editing = null; // null | {id?:..}
        function load() {
            return fetchJson(cfg.urls.materialTypes).then(function (res) {
                types = (res.ok && res.data && res.data.types) || [];
                draw();
            });
        }
        function draw() {
            var form = '';
            if (editing) {
                var std = !!editing.is_standard;
                form = '<div class="sap-inline-form">' +
                    '<label class="sap-field"><span>Código *</span><input data-t-code maxlength="6" value="' + esc(editing.code || '') + '"' + (editing.id ? ' disabled' : '') + '></label>' +
                    '<label class="sap-field"><span>Nombre *</span><input data-t-name maxlength="60" value="' + esc(editing.name || '') + '"' + (std ? ' disabled' : '') + '></label>' +
                    '<label class="sap-field sap-field--wide"><span>Descripción</span><input data-t-desc maxlength="255" value="' + esc(editing.description || '') + '"></label>' +
                    (std ? '' : '<label class="sap-check"><input type="checkbox" data-t-active' + (editing.is_active !== false ? ' checked' : '') + '> Activo</label>') +
                    '<p class="sap-error" data-t-error hidden></p>' +
                    '<div class="sap-inline-form__btns"><button type="button" class="sap-btn" data-t-cancel>Cancelar</button><button type="button" class="sap-btn sap-btn--primary" data-t-save>Guardar</button></div>' +
                    (std ? '<p class="sap-help">Tipo estándar: solo se edita la descripción.</p>' : '') +
                    '</div>';
            }
            wrap.innerHTML = '<p class="sap-help">Desactivar un tipo lo quita de Crear; los productos que ya lo tienen lo conservan. Los tipos estándar no se desactivan.</p>' +
                '<table class="sap-mini-table"><thead><tr><th>Código</th><th>Nombre</th><th>Descripción</th><th class="sap-num">Productos</th><th>Estatus</th><th></th></tr></thead><tbody>' +
                types.map(function (t) {
                    return '<tr class="' + (t.is_active ? '' : 'is-inactive') + '"><td><b>' + esc(t.code) + '</b></td><td>' + esc(t.name) + (t.is_standard ? ' <span class="sap-tag">Estándar</span>' : '') + '</td><td>' + esc(t.description || '') + '</td>' +
                        '<td class="sap-num">' + intf.format(t.products) + '</td><td>' + (t.is_active ? 'Activo' : 'Inactivo') + '</td>' +
                        '<td class="sap-nowrap">' + (cfg.canEdit ? '<button type="button" class="sap-linkbtn" data-t-edit="' + t.id + '">Editar</button>' +
                            (t.is_standard ? '' : ' · <button type="button" class="sap-linkbtn" data-t-toggle="' + t.id + '">' + (t.is_active ? 'Desactivar' : 'Activar') + '</button>') : '') + '</td></tr>';
                }).join('') + '</tbody></table>' + form;
        }
        wrap.addEventListener('click', function (e) {
            var ed = e.target.closest('[data-t-edit]'), tg = e.target.closest('[data-t-toggle]');
            if (ed) { editing = types.filter(function (t) { return t.id === +ed.getAttribute('data-t-edit'); })[0]; draw(); return; }
            if (tg) {
                fetchJson(cfg.urls.materialTypes + '/' + tg.getAttribute('data-t-toggle') + '/estatus', { method: 'POST' }).then(function (res) {
                    if (!res.ok) { status((res.data && res.data.message) || 'No se pudo cambiar el estatus.', 'bad'); return; }
                    load();
                });
                return;
            }
            if (e.target.closest('[data-t-cancel]')) { editing = null; draw(); return; }
            if (e.target.closest('[data-t-save]')) {
                var body = { description: wrap.querySelector('[data-t-desc]').value.trim() };
                if (!editing.is_standard) {
                    body.name = wrap.querySelector('[data-t-name]').value.trim();
                    var act = wrap.querySelector('[data-t-active]'); if (act) body.is_active = act.checked;
                    if (!editing.id) body.code = wrap.querySelector('[data-t-code]').value.trim().toUpperCase();
                    if (!body.name || (!editing.id && !body.code)) { showErr('Código y Nombre son obligatorios.'); return; }
                }
                var req = editing.id
                    ? fetchJson(cfg.urls.materialTypes + '/' + editing.id, { method: 'PUT', body: body })
                    : fetchJson(cfg.urls.materialTypes, { method: 'POST', body: body });
                req.then(function (res) {
                    if (!res.ok) {
                        var errs = res.data && res.data.errors;
                        showErr(errs ? errs[Object.keys(errs)[0]][0] : ((res.data && res.data.message) || 'No se guardó.'));
                        return;
                    }
                    status('Tipo de material guardado.', 'ok');
                    editing = null;
                    load();
                    reloadTypeOptions();
                });
            }
        });
        function showErr(m) { var p = wrap.querySelector('[data-t-error]'); if (p) { p.textContent = m; p.hidden = false; } }
        load();
        var buttons = [{ label: 'Cerrar' }];
        if (cfg.canEdit) buttons.unshift({ label: 'Agregar tipo', onClick: function () { editing = { is_active: true }; draw(); return false; } });
        openDialog({ title: 'Administrar tipos de material', content: wrap, width: 760, buttons: buttons });
    }
    function reloadTypeOptions() {
        var c = grid.col('material_type_id');
        if (!c) return;
        fetchJson(cfg.urls.materialTypes).then(function (res) {
            if (!res.ok) return;
            c.options = res.data.types.map(function (t) { return { value: String(t.id), label: t.code + ' · ' + t.name, inactive: !t.is_active }; });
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
            case 'copy':
                if (ids.length !== 1) break;
                SAP.confirm({ title: 'Copiar producto', message: 'Se creará una copia de «' + (one ? one.name : 'el producto') + '» como Borrador (inactiva), con SKU nuevo, existencia 0 y sin imágenes.', confirmLabel: 'Copiar' })
                    .then(function (ok) {
                        if (!ok) return;
                        fetchJson(cfg.urls.copy, { method: 'POST', body: { id: ids[0] } }).then(function (res) {
                            if (!res.ok) { status((res.data && res.data.message) || 'No se pudo copiar.', 'bad'); return; }
                            status('Copia creada: ' + res.data.sku, 'ok');
                            go(res.data.redirect);
                        });
                    });
                break;
            case 'save': grid.commitEditor(); grid.save(); break;
            case 'discard':
                if (!grid.editCount()) break;
                SAP.confirm({ title: 'Descartar cambios', message: 'Se perderán ' + grid.editCount() + ' cambio(s) sin guardar de la hoja.', confirmLabel: 'Descartar', danger: true })
                    .then(function (ok) { if (ok) { grid.discard(); status('Cambios descartados.', 'info'); } });
                break;
            case 'undo': grid.undo(); break;
            case 'redo': grid.redo(); break;
            case 'search': search.focus(); search.select(); break;
            case 'refresh': window.SAP_LIST.reload(); status('Lista actualizada · ' + (SAP.util ? SAP.util.hhmm() : ''), 'ok'); break;
            case 'print': window.print(); break;
            case 'preview':
                if (one && one.slug) window.open('/producto/' + one.slug, '_blank', 'noopener');
                else window.print();
                break;
            case 'material-types': openMaterialTypes(); break;
        }
    });

    // Ctrl+S / Ctrl+Z / Ctrl+Y dentro del grid también funcionan aunque el shell ignore el foco.
    $('[data-grid]').addEventListener('keydown', function (e) {
        if (!(e.ctrlKey || e.metaKey) || e.target.closest('.sap-grid__editor')) return;
        var k = e.key.toLowerCase();
        if (k === 's') { e.preventDefault(); e.stopPropagation(); grid.save(); }
        else if (k === 'z' && !e.shiftKey) { e.preventDefault(); e.stopPropagation(); grid.undo(); }
        else if (k === 'y') { e.preventDefault(); e.stopPropagation(); grid.redo(); }
    });

    // ── Arranque ──────────────────────────────────────────────────────────
    syncEditState();
    loadKpis();
    loadLayouts().then(function (ls) {
        var def = ls.filter(function (l) { return l.is_default; })[0];
        if (def) { variantSel.value = String(def.id); return applyVariant(def.id); }
        return grid.load();
    });
})();
