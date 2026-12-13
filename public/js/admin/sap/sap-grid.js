/*
 * SAP.Grid — grid estilo ALV para la vista SAP (Productos v2 y siguientes).
 *
 * Datos del servidor (paginación, orden y filtros por columna del lado del servidor),
 * selección de celda/rango con Shift, Ctrl+C como TSV para Excel, edición en celda
 * (F2, doble clic o teclear) que acumula cambios hasta Guardar, deshacer/rehacer,
 * marca de celda cambiada, Σ y subtotales, columnas configurables con ancho
 * 36–600 px, filas «Total página» y «Total» fijas abajo, y casillas de fila que
 * alimentan SAP.selection.
 *
 * new SAP.Grid(container, {
 *   columns:[{key,label,type:'text'|'int'|'money'|'date'|'enum', editable, required, sum, frozen,
 *             link, width, sortable, filterable, options:[{value,label,inactive}], labelKey}],
 *   dataUrl, saveUrl, favoriteUrl, query:{}, perPage, canEdit,
 *   onLink(row), onStatus(msg,tone), onChange(), onData(resp)
 * })
 * Sin dependencias; ES2017; usa window.SAP (sap-shell.js) si existe.
 */
(function () {
    'use strict';

    var SAP = window.SAP = window.SAP || {};

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function norm(s) {
        return String(s == null ? '' : s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    }
    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }
    function fetchJson(url, opts) {
        if (SAP.fetchJson) return SAP.fetchJson(url, opts);
        opts = opts || {};
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() };
        var body = opts.body;
        if (body && typeof body !== 'string') { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
        return fetch(url, { method: opts.method || 'GET', headers: headers, body: body, credentials: 'same-origin' })
            .then(function (r) { return r.text().then(function (t) { var d = null; try { d = t ? JSON.parse(t) : null; } catch (e) { d = { message: t }; } return { ok: r.ok, status: r.status, data: d }; }); });
    }
    var fmtMoney = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    var fmtInt = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 });

    function Grid(container, cfg) {
        this.el = container;
        this.cfg = cfg;
        this.allColumns = cfg.columns.map(function (c) { return Object.assign({ visible: c.visible !== false, defaultWidth: c.width || 120 }, c); });
        this.defaultLayout = this.layoutSnapshot();
        this.rows = [];
        this.total = 0;
        this.page = 1;
        this.lastPage = 1;
        this.perPage = cfg.perPage || 20;
        this.sort = { col: '', dir: 'asc' };
        this.filters = {};
        this.query = Object.assign({}, cfg.query || {});
        this.sums = true;
        this.subtotals = false;
        this.serverTotals = {};
        this.edits = {};       // "id|key" -> {id,key,orig,value,error}
        this.undoStack = [];
        this.redoStack = [];
        this.active = null;    // {r,c} índices en filas de datos y columnas visibles
        this.anchor = null;
        this.checked = {};     // id -> true
        this.loading = false;
        this.seq = 0;
        this.build();
    }

    Grid.prototype.visibleColumns = function () {
        return this.allColumns.filter(function (c) { return c.visible; });
    };

    Grid.prototype.col = function (key) {
        for (var i = 0; i < this.allColumns.length; i++) if (this.allColumns[i].key === key) return this.allColumns[i];
        return null;
    };

    // ── Estructura ─────────────────────────────────────────────────────────
    Grid.prototype.build = function () {
        var self = this;
        this.el.classList.add('sap-grid');
        this.el.innerHTML =
            '<div class="sap-grid__scroll" tabindex="0" role="grid" aria-multiselectable="true">' +
            '<table class="sap-grid__table"><colgroup></colgroup><thead></thead><tbody></tbody><tfoot></tfoot></table>' +
            '<div class="sap-grid__empty" hidden>Ninguna fila cumple los filtros.</div>' +
            '<div class="sap-grid__loading" hidden>Cargando…</div>' +
            '</div>';
        this.scroll = this.el.querySelector('.sap-grid__scroll');
        this.table = this.el.querySelector('table');
        this.thead = this.table.tHead;
        this.tbody = this.table.tBodies[0];
        this.tfoot = this.table.tFoot;

        this.scroll.addEventListener('mousedown', function (e) { self.onMouseDown(e); });
        this.scroll.addEventListener('mouseover', function (e) { if (self.dragging) self.onDragOver(e); });
        document.addEventListener('mouseup', function () { self.dragging = false; });
        this.scroll.addEventListener('dblclick', function (e) { self.onDblClick(e); });
        this.scroll.addEventListener('keydown', function (e) { self.onKey(e); });
        this.scroll.addEventListener('click', function (e) { self.onClick(e); });
        this.scroll.addEventListener('change', function (e) { self.onCheck(e); });
        this.scroll.addEventListener('copy', function (e) { self.onCopy(e); });
    };

    // ── Datos ──────────────────────────────────────────────────────────────
    Grid.prototype.params = function () {
        var p = new URLSearchParams();
        var q = this.query;
        Object.keys(q).forEach(function (k) {
            var v = q[k];
            if (v === null || v === undefined || v === '') return;
            if (Array.isArray(v)) v.forEach(function (x) { p.append(k + '[]', x); });
            else p.append(k, v);
        });
        var f = this.filters;
        Object.keys(f).forEach(function (k) { if (f[k] !== '' && f[k] != null) p.append('cf[' + k + ']', f[k]); });
        var sortCol = this.subtotals ? 'category_id' : this.sort.col;
        if (sortCol) { p.append('sort_col', sortCol); p.append('sort_dir', this.subtotals && this.sort.col !== 'category_id' ? 'asc' : this.sort.dir); }
        p.append('page', this.page);
        p.append('per_page', this.perPage);
        return p;
    };

    Grid.prototype.load = function () {
        var self = this;
        var my = ++this.seq;
        this.loading = true;
        this.el.querySelector('.sap-grid__loading').hidden = false;
        return fetchJson(this.cfg.dataUrl + '?' + this.params().toString()).then(function (res) {
            if (my !== self.seq) return;
            self.loading = false;
            self.el.querySelector('.sap-grid__loading').hidden = true;
            if (!res.ok || !res.data) {
                self.status('No se pudieron cargar los productos (' + res.status + ').', 'bad');
                return;
            }
            var d = res.data;
            self.rows = d.rows || [];
            self.total = d.total || 0;
            self.page = d.page || 1;
            self.lastPage = d.last_page || 1;
            self.serverTotals = d.totals || {};
            // Las casillas solo marcan filas que existen en la página cargada o seleccionadas antes.
            if (self.active && self.active.r >= self.rows.length) self.active = null;
            self.render();
            if (self.cfg.onData) self.cfg.onData(d);
        }).catch(function () {
            self.loading = false;
            self.el.querySelector('.sap-grid__loading').hidden = true;
            self.status('No se pudieron cargar los productos: revisa tu conexión.', 'bad');
        });
    };

    Grid.prototype.reload = function () { return this.load(); };

    Grid.prototype.setQuery = function (patch, keepPage) {
        var q = this.query;
        Object.keys(patch).forEach(function (k) { if (patch[k] === null || patch[k] === '' || patch[k] === undefined) delete q[k]; else q[k] = patch[k]; });
        if (!keepPage) this.page = 1;
        return this.load();
    };

    Grid.prototype.goPage = function (n) {
        n = Math.max(1, Math.min(this.lastPage, n | 0));
        if (n === this.page) return Promise.resolve();
        this.page = n;
        return this.load();
    };

    Grid.prototype.setPerPage = function (n) {
        this.perPage = n;
        this.page = 1;
        return this.load();
    };

    // ── Valores ────────────────────────────────────────────────────────────
    Grid.prototype.cellValue = function (row, col) {
        var e = this.edits[row.id + '|' + col.key];
        return e ? e.value : row[col.key];
    };

    Grid.prototype.display = function (row, col, value) {
        if (value === null || value === undefined || value === '') return '';
        switch (col.type) {
            case 'money': return fmtMoney.format(+value);
            case 'int': return fmtInt.format(+value);
            case 'enum':
                var opt = this.option(col, value);
                if (opt) return opt.label;
                return col.labelKey && row && !this.edits[row.id + '|' + col.key] ? (row[col.labelKey] || String(value)) : String(value);
            default: return String(value);
        }
    };

    Grid.prototype.option = function (col, value) {
        var o = col.options || [];
        for (var i = 0; i < o.length; i++) if (String(o[i].value) === String(value)) return o[i];
        return null;
    };

    /** Convierte el texto tecleado al valor de la columna. Devuelve {ok, value, error}. */
    Grid.prototype.parse = function (col, text) {
        var t = String(text == null ? '' : text).trim();
        if (t === '') {
            if (col.required) return { ok: false, error: col.label + ': no puede quedar vacío' };
            return { ok: true, value: null };
        }
        if (col.type === 'int') {
            var c = t.replace(/[,\s]/g, '');
            if (!/^\d+$/.test(c)) return { ok: false, error: col.label + ': escribe un número entero (0 o más)' };
            return { ok: true, value: parseInt(c, 10) };
        }
        if (col.type === 'money') {
            var m = t.replace(/[$,\s]|MXN|USD/gi, '');
            if (!/^\d+(\.\d{1,2})?$/.test(m)) return { ok: false, error: col.label + ': escribe un importe válido (hasta 2 decimales)' };
            return { ok: true, value: parseFloat(m) };
        }
        if (col.type === 'enum') {
            var opts = (col.options || []).filter(function (o) { return !o.inactive; });
            var n = norm(t);
            var exact = opts.filter(function (o) { return norm(o.label) === n || norm(o.value) === n; });
            if (exact.length === 1) return { ok: true, value: exact[0].value };
            var pref = opts.filter(function (o) { return norm(o.label).indexOf(n) === 0; });
            if (pref.length === 1) return { ok: true, value: pref[0].value };
            var some = opts.slice(0, 4).map(function (o) { return o.label; }).join(', ');
            return { ok: false, error: col.label + ': elige ' + some + (opts.length > 4 ? '…' : '') };
        }
        return { ok: true, value: t };
    };

    // ── Ediciones ──────────────────────────────────────────────────────────
    Grid.prototype.setEdit = function (row, col, value, record) {
        var k = row.id + '|' + col.key;
        var prev = this.edits[k] ? this.edits[k].value : row[col.key];
        if (String(prev == null ? '' : prev) === String(value == null ? '' : value)) return false;
        this.applyEdit(row.id, col.key, value, row);
        if (record !== false) {
            this.undoStack.push([{ id: row.id, key: col.key, before: prev, after: value }]);
            this.redoStack = [];
        }
        return true;
    };

    Grid.prototype.applyEdit = function (id, key, value, row) {
        var k = id + '|' + key;
        row = row || this.rowById(id);
        var orig = this.edits[k] ? this.edits[k].orig : (row ? row[key] : null);
        if (String(orig == null ? '' : orig) === String(value == null ? '' : value)) {
            delete this.edits[k];
        } else {
            this.edits[k] = { id: id, key: key, orig: orig, value: value, error: null };
        }
        this.changed();
    };

    Grid.prototype.rowById = function (id) {
        for (var i = 0; i < this.rows.length; i++) if (this.rows[i].id === id) return this.rows[i];
        return null;
    };

    Grid.prototype.editCount = function () { return Object.keys(this.edits).length; };

    Grid.prototype.changed = function () {
        this.render();
        if (this.cfg.onChange) this.cfg.onChange();
    };

    Grid.prototype.undo = function () {
        var op = this.undoStack.pop();
        if (!op) return;
        var self = this;
        op.forEach(function (o) { self.applyEdit(o.id, o.key, o.before); });
        this.redoStack.push(op);
        this.status('Se deshizo el último cambio.', 'info');
    };

    Grid.prototype.redo = function () {
        var op = this.redoStack.pop();
        if (!op) return;
        var self = this;
        op.forEach(function (o) { self.applyEdit(o.id, o.key, o.after); });
        this.undoStack.push(op);
        this.status('Se rehízo el cambio.', 'info');
    };

    Grid.prototype.discard = function () {
        this.edits = {};
        this.undoStack = [];
        this.redoStack = [];
        this.changed();
    };

    /** Guarda los cambios con la ruta del editor en lote. Devuelve Promise<boolean>. */
    Grid.prototype.save = function () {
        var self = this;
        var keys = Object.keys(this.edits);
        if (!keys.length) return Promise.resolve(true);
        var changes = keys.map(function (k) {
            var e = self.edits[k];
            var v = e.value;
            if (e.key === 'is_active') v = String(v) === '1' ? 1 : 0;
            return { id: e.id, field: e.key, value: v };
        });
        this.status('Guardando ' + changes.length + ' cambio(s)…', 'info');
        return fetchJson(this.cfg.saveUrl, { method: 'POST', body: { changes: changes } }).then(function (res) {
            if (res.status === 422 && res.data && res.data.errors) {
                var first = Object.keys(res.data.errors)[0];
                self.status('No se guardó: ' + (res.data.errors[first][0] || res.data.message), 'bad');
                return false;
            }
            if (!res.ok || !res.data) {
                self.status('No se guardó (' + res.status + '). Intenta de nuevo.', 'bad');
                return false;
            }
            var bad = 0, good = 0;
            (res.data.results || []).forEach(function (r) {
                var k = r.id + '|' + r.field;
                if (!self.edits[k]) return;
                if (r.ok) { delete self.edits[k]; good++; }
                else { self.edits[k].error = r.error || 'No se guardó'; bad++; }
            });
            self.undoStack = [];
            self.redoStack = [];
            if (bad) {
                self.status(good + ' cambio(s) guardados · ' + bad + ' con error: pasa el mouse sobre las celdas en rojo.', 'warn');
            } else {
                self.status('Cambios guardados · ' + good + ' celda(s) · ' + (SAP.util ? SAP.util.hhmm() : ''), 'ok');
            }
            self.changed();
            return self.load().then(function () { return bad === 0; });
        });
    };

    // ── Render ─────────────────────────────────────────────────────────────
    Grid.prototype.render = function () {
        var self = this;
        var cols = this.visibleColumns();
        var html;

        // colgroup
        html = '<col style="width:34px"><col style="width:30px"><col style="width:42px">';
        cols.forEach(function (c) { html += '<col style="width:' + (c.width || c.defaultWidth) + 'px">'; });
        this.table.querySelector('colgroup').innerHTML = html;

        // encabezado
        var allChecked = this.rows.length > 0 && this.rows.every(function (r) { return self.checked[r.id]; });
        html = '<tr>' +
            '<th class="sap-grid__th sap-grid__th--check sap-grid__frozen" style="left:0"><input type="checkbox" data-check-all aria-label="Seleccionar todas las filas de la página"' + (allChecked ? ' checked' : '') + '></th>' +
            '<th class="sap-grid__th sap-grid__th--fav sap-grid__frozen" style="left:34px" title="Favoritos">★</th>' +
            '<th class="sap-grid__th sap-grid__th--num sap-grid__frozen" style="left:64px">Fila</th>';
        var left = 106;
        cols.forEach(function (c, ci) {
            var sorted = self.sort.col === c.key;
            var frozen = c.frozen ? ' sap-grid__frozen' : '';
            var style = c.frozen ? ' style="left:' + left + 'px"' : '';
            if (c.frozen) left += (c.width || c.defaultWidth);
            var num = (c.type === 'money' || c.type === 'int') ? ' sap-grid__num' : '';
            html += '<th class="sap-grid__th' + frozen + num + (sorted ? ' is-sorted' : '') + (self.filters[c.key] ? ' is-filtered' : '') + '" data-ci="' + ci + '"' + style +
                ' aria-sort="' + (sorted ? (self.sort.dir === 'asc' ? 'ascending' : 'descending') : 'none') + '"' +
                (c.sortable ? ' data-sort="' + c.key + '"' : '') + ' title="' + esc(c.label) + (c.sortable ? ' · clic para ordenar' : '') + '">' +
                '<span class="sap-grid__thlabel">' + esc(c.label) + '</span>' +
                (sorted ? '<span class="sap-grid__sortmark">' + (self.sort.dir === 'asc' ? '▲' : '▼') + '</span>' : '') +
                (self.filters[c.key] ? '<span class="sap-grid__filtmark" title="Filtro: ' + esc(self.filters[c.key]) + '">⧩</span>' : '') +
                '<span class="sap-grid__resize" data-resize="' + c.key + '" title="Arrastra para cambiar el ancho; doble clic lo restablece"></span></th>';
        });
        html += '</tr>';
        this.thead.innerHTML = html;

        // cuerpo (con subtotales por categoría si están activos)
        var rng = this.range();
        html = '';
        var groupKey = null, groupRows = [];
        var flush = function () {
            if (!self.subtotals || groupKey === null) return;
            html += self.totalRow('Subtotal · ' + (groupKey || 'Sin categoría') + ' (' + groupRows.length + ')', groupRows, cols, 'sap-grid__subtotal');
        };
        this.rows.forEach(function (row, ri) {
            if (self.subtotals) {
                var gk = row.category_label || '';
                if (groupKey !== null && gk !== groupKey) { flush(); groupRows = []; }
                groupKey = gk;
                groupRows.push(row);
            }
            var checked = !!self.checked[row.id];
            html += '<tr data-ri="' + ri + '" class="' + (checked ? 'is-checked' : '') + '">' +
                '<td class="sap-grid__frozen sap-grid__check" style="left:0"><input type="checkbox" data-check="' + row.id + '" aria-label="Seleccionar ' + esc(row.sku) + '"' + (checked ? ' checked' : '') + '></td>' +
                '<td class="sap-grid__frozen sap-grid__fav" style="left:34px"><button type="button" class="sap-grid__star' + (row.fav ? ' is-on' : '') + '" data-fav="' + row.id + '" aria-pressed="' + (row.fav ? 'true' : 'false') + '" title="' + (row.fav ? 'Quitar de favoritos' : 'Agregar a favoritos') + '">' + (row.fav ? '★' : '☆') + '</button></td>' +
                '<td class="sap-grid__frozen sap-grid__num sap-grid__rownum" style="left:64px">' + ((self.page - 1) * self.perPage + ri + 1) + '</td>';
            var leftb = 106;
            cols.forEach(function (c, ci) {
                var v = self.cellValue(row, c);
                var e = self.edits[row.id + '|' + c.key];
                var cls = ['sap-grid__td'];
                if (c.type === 'money' || c.type === 'int') cls.push('sap-grid__num');
                if (c.frozen) cls.push('sap-grid__frozen');
                if (c.editable && self.cfg.canEdit) cls.push('is-editable');
                if (e) cls.push(e.error ? 'is-error' : 'is-changed');
                if (rng && ri >= rng.r1 && ri <= rng.r2 && ci >= rng.c1 && ci <= rng.c2) cls.push('is-selected');
                if (self.active && self.active.r === ri && self.active.c === ci) cls.push('is-active');
                if (c.key === 'stock') {
                    if (+v <= 0) cls.push('sap-grid__stock--out');
                    else if (row.reorder_point != null && +v <= row.reorder_point) cls.push('sap-grid__stock--low');
                }
                var title = '';
                if (e) title = e.error ? e.error : 'Antes: ' + self.display(row, c, e.orig) + ' · ahora: ' + self.display(row, c, e.value) + ' (sin guardar)';
                else if (c.key === 'stock' && row.reorder_point != null) title = (+v <= 0 ? 'Sin existencia' : (+v <= row.reorder_point ? 'Bajo mínimo' : '')) + ' · reorden en ' + row.reorder_point;
                var style = c.frozen ? ' style="left:' + leftb + 'px"' : '';
                if (c.frozen) leftb += (c.width || c.defaultWidth);
                var content = esc(self.display(row, c, v));
                if (c.link) content = '<a href="' + esc(row.url) + '" data-link="' + row.id + '" class="sap-grid__link">' + content + '</a>';
                html += '<td class="' + cls.join(' ') + '" data-ci="' + ci + '"' + style + (title ? ' title="' + esc(title) + '"' : '') + '>' + content + '</td>';
            });
            html += '</tr>';
        });
        flush();
        this.tbody.innerHTML = html;
        this.el.querySelector('.sap-grid__empty').hidden = this.rows.length > 0 || this.loading;

        // pie: Total página y Total
        html = '';
        if (this.sums && this.rows.length) {
            html += this.totalRow('Total página', this.rows, cols, 'sap-grid__total');
            html += this.serverTotalRow(cols);
        }
        this.tfoot.innerHTML = html;
    };

    Grid.prototype.totalRow = function (label, rows, cols, cls) {
        var self = this;
        var html = '<tr class="' + cls + '"><td class="sap-grid__frozen" style="left:0" colspan="3">' + esc(label) + '</td>';
        cols.forEach(function (c) {
            if (c.sum) {
                var s = 0;
                rows.forEach(function (r) { var v = self.cellValue(r, c); if (v != null && v !== '') s += +v; });
                html += '<td class="sap-grid__num">' + esc(self.display(null, c, c.type === 'int' ? s : Math.round(s * 100) / 100)) + '</td>';
            } else html += '<td></td>';
        });
        return html + '</tr>';
    };

    Grid.prototype.serverTotalRow = function (cols) {
        var self = this, t = this.serverTotals;
        var html = '<tr class="sap-grid__total sap-grid__total--all"><td class="sap-grid__frozen" style="left:0" colspan="3">Total (' + fmtInt.format(t.count || 0) + ')</td>';
        cols.forEach(function (c) {
            html += c.sum && t[c.key] !== undefined ? '<td class="sap-grid__num">' + esc(self.display(null, c, t[c.key])) + '</td>' : '<td></td>';
        });
        return html + '</tr>';
    };

    // ── Selección de celdas ────────────────────────────────────────────────
    Grid.prototype.range = function () {
        if (!this.active) return null;
        var a = this.anchor || this.active;
        return {
            r1: Math.min(a.r, this.active.r), r2: Math.max(a.r, this.active.r),
            c1: Math.min(a.c, this.active.c), c2: Math.max(a.c, this.active.c)
        };
    };

    Grid.prototype.cellFromEvent = function (e) {
        var td = e.target.closest('td[data-ci]');
        if (!td) return null;
        var tr = td.parentNode;
        if (!tr.hasAttribute('data-ri')) return null;
        return { r: +tr.getAttribute('data-ri'), c: +td.getAttribute('data-ci') };
    };

    Grid.prototype.setActive = function (cell, extend) {
        if (!cell) return;
        var nr = this.rows.length, nc = this.visibleColumns().length;
        cell = { r: Math.max(0, Math.min(nr - 1, cell.r)), c: Math.max(0, Math.min(nc - 1, cell.c)) };
        if (!extend) this.anchor = cell;
        this.active = cell;
        this.render();
        this.ensureVisible();
        this.reportSelection();
    };

    Grid.prototype.ensureVisible = function () {
        if (!this.active) return;
        var tr = this.tbody.querySelector('tr[data-ri="' + this.active.r + '"]');
        var td = tr && tr.querySelector('td[data-ci="' + this.active.c + '"]');
        if (td && td.scrollIntoView) td.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    };

    Grid.prototype.reportSelection = function () {
        if (!this.cfg.onSelectionInfo) return;
        var rng = this.range();
        if (!rng) { this.cfg.onSelectionInfo(''); return; }
        var cols = this.visibleColumns();
        var cells = (rng.r2 - rng.r1 + 1) * (rng.c2 - rng.c1 + 1);
        var numeric = true, sum = 0, any = false;
        for (var c = rng.c1; c <= rng.c2; c++) if (['int', 'money'].indexOf(cols[c].type) < 0) numeric = false;
        if (numeric && cells > 1) {
            for (var r = rng.r1; r <= rng.r2; r++) for (var c2 = rng.c1; c2 <= rng.c2; c2++) {
                var v = this.cellValue(this.rows[r], cols[c2]);
                if (v != null && v !== '') { sum += +v; any = true; }
            }
            this.cfg.onSelectionInfo('Σ selección: ' + (any ? fmtMoney.format(Math.round(sum * 100) / 100) : '0') + ' · ' + cells + ' celdas');
        } else {
            this.cfg.onSelectionInfo(cells > 1 ? cells + ' celdas seleccionadas' : '');
        }
    };

    Grid.prototype.onMouseDown = function (e) {
        var rz = e.target.closest('[data-resize]');
        if (rz) { this.startResize(e, rz.getAttribute('data-resize')); return; }
        if (e.target.closest('input,button,a,.sap-grid__editor')) return;
        var cell = this.cellFromEvent(e);
        if (!cell) return;
        e.preventDefault();
        this.scroll.focus({ preventScroll: true });
        this.commitEditor();
        this.setActive(cell, e.shiftKey);
        this.dragging = true;
    };

    Grid.prototype.onDragOver = function (e) {
        var cell = this.cellFromEvent(e);
        if (cell && this.active && (cell.r !== this.active.r || cell.c !== this.active.c)) this.setActive(cell, true);
    };

    Grid.prototype.onClick = function (e) {
        var self = this;
        var th = e.target.closest('th[data-sort]');
        if (th && !e.target.closest('[data-resize]')) {
            var key = th.getAttribute('data-sort');
            this.sortBy(key, this.sort.col === key && this.sort.dir === 'asc' ? 'desc' : 'asc');
            return;
        }
        var star = e.target.closest('[data-fav]');
        if (star) { this.toggleFav(+star.getAttribute('data-fav')); return; }
        var link = e.target.closest('[data-link]');
        if (link && this.cfg.onLink && !e.ctrlKey && !e.metaKey && e.button === 0) {
            e.preventDefault();
            var row = this.rowById(+link.getAttribute('data-link'));
            if (row) self.cfg.onLink(row);
        }
    };

    Grid.prototype.onCheck = function (e) {
        var t = e.target;
        var self = this;
        if (t.hasAttribute('data-check-all')) {
            this.rows.forEach(function (r) { if (t.checked) self.checked[r.id] = true; else delete self.checked[r.id]; });
        } else if (t.hasAttribute('data-check')) {
            var id = +t.getAttribute('data-check');
            if (t.checked) this.checked[id] = true; else delete this.checked[id];
        } else return;
        this.render();
        this.emitSelection();
    };

    Grid.prototype.checkedIds = function () {
        return Object.keys(this.checked).map(function (k) { return +k; });
    };

    Grid.prototype.setChecked = function (ids) {
        var self = this;
        this.checked = {};
        (ids || []).forEach(function (id) { self.checked[id] = true; });
        this.render();
        this.emitSelection();
    };

    Grid.prototype.emitSelection = function () {
        var ids = this.checkedIds();
        if (SAP.selection && SAP.selection.set) SAP.selection.set(ids);
        if (this.cfg.onCheck) this.cfg.onCheck(ids);
    };

    Grid.prototype.toggleFav = function (id) {
        var self = this, row = this.rowById(id);
        if (!row || !this.cfg.favoriteUrl) return;
        var want = !row.fav;
        row.fav = want;
        this.render();
        fetchJson(this.cfg.favoriteUrl, { method: 'POST', body: { id: id, fav: want } }).then(function (res) {
            if (!res.ok) { row.fav = !want; self.render(); self.status('No se pudo cambiar el favorito.', 'bad'); return; }
            self.status(want ? 'Agregado a favoritos' : 'Quitado de favoritos', 'ok');
        });
    };

    Grid.prototype.sortBy = function (key, dir) {
        this.sort = { col: key || '', dir: dir === 'desc' ? 'desc' : 'asc' };
        this.page = 1;
        return this.load();
    };

    Grid.prototype.setFilter = function (key, expr) {
        if (expr === null || expr === undefined || String(expr).trim() === '') delete this.filters[key];
        else this.filters[key] = String(expr).trim();
        this.page = 1;
        if (this.cfg.onFiltersChange) this.cfg.onFiltersChange(this.filters);
        return this.load();
    };

    Grid.prototype.clearFilters = function () {
        this.filters = {};
        this.page = 1;
        if (this.cfg.onFiltersChange) this.cfg.onFiltersChange(this.filters);
        return this.load();
    };

    // ── Teclado ────────────────────────────────────────────────────────────
    Grid.prototype.onKey = function (e) {
        if (e.target.closest('.sap-grid__editor')) return; // el editor maneja sus teclas
        if (e.target.tagName === 'INPUT' || e.target.tagName === 'BUTTON' || e.target.tagName === 'A') return;
        var a = this.active;
        var nr = this.rows.length, nc = this.visibleColumns().length;
        var ctrl = e.ctrlKey || e.metaKey;
        if (ctrl && (e.key === 'a' || e.key === 'A')) {
            e.preventDefault();
            if (!nr) return;
            this.anchor = { r: 0, c: 0 };
            this.active = { r: nr - 1, c: nc - 1 };
            this.render(); this.reportSelection();
            return;
        }
        if (ctrl && (e.key === 'c' || e.key === 'C')) return; // lo atiende onCopy
        if (!a) {
            if (nr && ['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight', 'Enter', 'Tab'].indexOf(e.key) >= 0) { e.preventDefault(); this.setActive({ r: 0, c: 0 }); }
            return;
        }
        var move = null;
        switch (e.key) {
            case 'ArrowDown': move = { r: ctrl ? nr - 1 : a.r + 1, c: a.c }; break;
            case 'ArrowUp': move = { r: ctrl ? 0 : a.r - 1, c: a.c }; break;
            case 'ArrowRight': move = { r: a.r, c: ctrl ? nc - 1 : a.c + 1 }; break;
            case 'ArrowLeft': move = { r: a.r, c: ctrl ? 0 : a.c - 1 }; break;
            case 'Home': move = { r: ctrl ? 0 : a.r, c: 0 }; break;
            case 'End': move = { r: ctrl ? nr - 1 : a.r, c: nc - 1 }; break;
            case 'PageDown': move = { r: a.r + 10, c: a.c }; break;
            case 'PageUp': move = { r: a.r - 10, c: a.c }; break;
            case 'Enter': e.preventDefault(); this.setActive({ r: a.r + (e.shiftKey ? -1 : 1), c: a.c }); return;
            case 'Tab': e.preventDefault(); this.setActive({ r: a.r, c: a.c + (e.shiftKey ? -1 : 1) }); return;
            case 'Escape': this.anchor = this.active; this.render(); this.reportSelection(); return;
            case 'F2': e.preventDefault(); this.openEditor(a, null); return;
            case 'Delete': case 'Backspace':
                if (!ctrl && this.clearRange()) e.preventDefault();
                return;
        }
        if (move) {
            e.preventDefault();
            this.setActive(move, e.shiftKey);
            return;
        }
        if (!ctrl && !e.altKey && e.key.length === 1) {
            e.preventDefault();
            this.openEditor(a, e.key);
        }
    };

    Grid.prototype.clearRange = function () {
        var rng = this.range(); if (!rng || !this.cfg.canEdit) return false;
        var cols = this.visibleColumns(), ops = [], err = '';
        for (var r = rng.r1; r <= rng.r2; r++) for (var c = rng.c1; c <= rng.c2; c++) {
            var col = cols[c], row = this.rows[r];
            if (!col.editable) continue;
            if (col.required) { err = col.label + ': no puede quedar vacío'; continue; }
            var before = this.cellValue(row, col);
            if (before === null || before === '') continue;
            this.applyEdit(row.id, col.key, null, row);
            ops.push({ id: row.id, key: col.key, before: before, after: null });
        }
        if (ops.length) { this.undoStack.push(ops); this.redoStack = []; }
        if (err) this.status(err, 'warn');
        return ops.length > 0 || !!err;
    };

    Grid.prototype.onCopy = function (e) {
        var rng = this.range();
        if (!rng || e.target.closest('.sap-grid__editor')) return;
        var cols = this.visibleColumns(), lines = [];
        for (var r = rng.r1; r <= rng.r2; r++) {
            var cells = [];
            for (var c = rng.c1; c <= rng.c2; c++) {
                var col = cols[c], v = this.cellValue(this.rows[r], col);
                cells.push(col.type === 'money' || col.type === 'int' ? (v == null ? '' : String(v)) : this.display(this.rows[r], col, v).replace(/[\t\n]/g, ' '));
            }
            lines.push(cells.join('\t'));
        }
        e.clipboardData.setData('text/plain', lines.join('\n'));
        e.preventDefault();
        var n = (rng.r2 - rng.r1 + 1) * (rng.c2 - rng.c1 + 1);
        this.status('Copiado: ' + n + ' celda(s). Pégalas en Excel.', 'ok');
    };

    // ── Editor en celda ────────────────────────────────────────────────────
    Grid.prototype.onDblClick = function (e) {
        var rz = e.target.closest('[data-resize]');
        if (rz) { var c = this.col(rz.getAttribute('data-resize')); c.width = c.defaultWidth; this.render(); this.layoutChanged(); return; }
        var cell = this.cellFromEvent(e);
        if (cell) this.openEditor(cell, null);
    };

    Grid.prototype.openEditor = function (cell, initial) {
        var col = this.visibleColumns()[cell.c], row = this.rows[cell.r];
        if (!col || !row) return;
        if (!this.cfg.canEdit) { this.status('Tu rol no puede editar productos.', 'warn'); return; }
        if (!col.editable) { this.status('«' + col.label + '» no se edita en la hoja.', 'warn'); return; }
        this.commitEditor();
        var tr = this.tbody.querySelector('tr[data-ri="' + cell.r + '"]');
        var td = tr && tr.querySelector('td[data-ci="' + cell.c + '"]');
        if (!td) return;
        var self = this;
        var current = this.cellValue(row, col);
        var input = document.createElement('input');
        input.className = 'sap-grid__editor';
        input.type = 'text';
        input.setAttribute('aria-label', col.label);
        if (col.type === 'enum') {
            var listId = 'sapdl-' + col.key;
            if (!document.getElementById(listId)) {
                var dl = document.createElement('datalist');
                dl.id = listId;
                dl.innerHTML = (col.options || []).filter(function (o) { return !o.inactive; }).map(function (o) { return '<option value="' + esc(o.label) + '">'; }).join('');
                document.body.appendChild(dl);
            }
            input.setAttribute('list', listId);
            input.value = initial != null ? initial : this.display(row, col, current);
        } else if (col.type === 'money') {
            input.value = initial != null ? initial : (current == null ? '' : (+current).toFixed(2));
        } else {
            input.value = initial != null ? initial : (current == null ? '' : String(current));
        }
        td.textContent = '';
        td.appendChild(input);
        td.classList.add('is-editing');
        input.focus();
        if (initial == null) input.select(); else input.setSelectionRange(input.value.length, input.value.length);
        this.editor = { input: input, cell: cell, row: row, col: col };

        input.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') { ev.preventDefault(); self.editor = null; self.render(); self.scroll.focus(); return; }
            if (ev.key === 'Enter' || ev.key === 'Tab') {
                ev.preventDefault();
                if (!self.commitEditor()) return;
                var next = ev.key === 'Enter' ? { r: cell.r + (ev.shiftKey ? -1 : 1), c: cell.c } : { r: cell.r, c: cell.c + (ev.shiftKey ? -1 : 1) };
                self.scroll.focus();
                self.setActive(next);
            }
        });
        input.addEventListener('blur', function () { setTimeout(function () { if (self.editor && self.editor.input === input) self.commitEditor(true); }, 0); });
    };

    /** Aplica el valor del editor abierto. Devuelve false si el valor no es válido. */
    Grid.prototype.commitEditor = function (silentRevert) {
        var ed = this.editor;
        if (!ed) return true;
        var res = this.parse(ed.col, ed.input.value);
        if (!res.ok) {
            this.status(res.error, 'bad');
            if (silentRevert) { this.editor = null; this.render(); }
            else ed.input.focus();
            return false;
        }
        this.editor = null;
        if (!this.setEdit(ed.row, ed.col, res.value)) this.render();
        return true;
    };

    // ── Columnas ───────────────────────────────────────────────────────────
    Grid.prototype.startResize = function (e, key) {
        e.preventDefault();
        var self = this, col = this.col(key), x0 = e.clientX, w0 = col.width || col.defaultWidth;
        var move = function (ev) {
            col.width = Math.max(36, Math.min(600, Math.round(w0 + ev.clientX - x0)));
            var idx = self.visibleColumns().indexOf(col);
            var colEl = self.table.querySelectorAll('colgroup col')[idx + 3];
            if (colEl) colEl.style.width = col.width + 'px';
        };
        var up = function () {
            document.removeEventListener('mousemove', move);
            document.removeEventListener('mouseup', up);
            self.render();
            self.layoutChanged();
        };
        document.addEventListener('mousemove', move);
        document.addEventListener('mouseup', up);
    };

    Grid.prototype.layoutChanged = function () { if (this.cfg.onLayoutChange) this.cfg.onLayoutChange(); };

    Grid.prototype.layoutSnapshot = function () {
        return {
            columns: this.allColumns.map(function (c) { return { key: c.key, visible: !!c.visible, width: c.width || c.defaultWidth }; }),
            sort: this.sort ? { col: this.sort.col, dir: this.sort.dir } : { col: '', dir: 'asc' },
            filters: Object.assign({}, this.filters || {}),
            sums: this.sums !== false,
            subtotals: !!this.subtotals,
            perPage: this.perPage || 20
        };
    };

    Grid.prototype.applyLayout = function (cfg, noLoad) {
        cfg = cfg || this.defaultLayout;
        var self = this;
        if (cfg.columns && cfg.columns.length) {
            var byKey = {};
            this.allColumns.forEach(function (c) { byKey[c.key] = c; });
            var ordered = [];
            cfg.columns.forEach(function (lc) {
                var c = byKey[lc.key];
                if (!c) return;
                c.visible = c.frozen ? true : lc.visible !== false;
                if (lc.width) c.width = Math.max(36, Math.min(600, +lc.width));
                ordered.push(c);
                delete byKey[lc.key];
            });
            // columnas nuevas que el layout no conocía: al final, visibles
            Object.keys(byKey).forEach(function (k) { ordered.push(byKey[k]); });
            // las claves fijas siempre primero
            ordered.sort(function (a, b) { return (b.frozen ? 1 : 0) - (a.frozen ? 1 : 0); });
            this.allColumns = ordered;
        }
        this.sort = cfg.sort ? { col: cfg.sort.col || '', dir: cfg.sort.dir || 'asc' } : { col: '', dir: 'asc' };
        var filters = {};
        Object.keys(cfg.filters || {}).forEach(function (k) { if (self.col(k)) filters[k] = cfg.filters[k]; });
        this.filters = filters;
        this.sums = cfg.sums !== false;
        this.subtotals = !!cfg.subtotals;
        if (cfg.perPage) this.perPage = cfg.perPage;
        this.page = 1;
        if (this.cfg.onFiltersChange) this.cfg.onFiltersChange(this.filters);
        if (!noLoad) return this.load();
        return Promise.resolve();
    };

    Grid.prototype.moveColumn = function (key, delta) {
        var i = -1;
        for (var k = 0; k < this.allColumns.length; k++) if (this.allColumns[k].key === key) i = k;
        var j = i + delta;
        if (i < 0 || j < 0 || j >= this.allColumns.length) return;
        if (this.allColumns[i].frozen || this.allColumns[j].frozen) return;
        var t = this.allColumns[i]; this.allColumns[i] = this.allColumns[j]; this.allColumns[j] = t;
        this.render();
        this.layoutChanged();
    };

    Grid.prototype.toggleSums = function () { this.sums = !this.sums; this.render(); this.layoutChanged(); };
    Grid.prototype.toggleSubtotals = function () { this.subtotals = !this.subtotals; this.page = 1; this.layoutChanged(); return this.load(); };

    /** Columna activa (para Ordenar/Filtrar desde la barra del ALV). */
    Grid.prototype.activeColumn = function () {
        if (!this.active) return null;
        return this.visibleColumns()[this.active.c] || null;
    };
    Grid.prototype.activeRow = function () {
        if (!this.active) return null;
        return this.rows[this.active.r] || null;
    };

    /** CSV (UTF-8 con BOM, separado por comas) de las filas cargadas y columnas visibles. */
    Grid.prototype.toCsv = function () {
        var self = this, cols = this.visibleColumns();
        var q = function (s) { s = String(s == null ? '' : s); return /[",\n;]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; };
        var lines = [cols.map(function (c) { return q(c.label); }).join(',')];
        this.rows.forEach(function (r) {
            lines.push(cols.map(function (c) {
                var v = self.cellValue(r, c);
                return q(c.type === 'money' || c.type === 'int' ? (v == null ? '' : v) : self.display(r, c, v));
            }).join(','));
        });
        return '﻿' + lines.join('\r\n');
    };

    Grid.prototype.status = function (msg, tone) {
        if (this.cfg.onStatus) this.cfg.onStatus(msg, tone);
        else if (SAP.status) SAP.status(msg, tone);
    };

    SAP.Grid = Grid;
})();
