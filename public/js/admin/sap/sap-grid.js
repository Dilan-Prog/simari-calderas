/*
 * SAP.Grid — hoja estilo ALV (Excel) para la vista SAP (Productos v2 y siguientes).
 * Porta la «Hoja» de ProductosVistaGeneral.dc.html: encabezado de fila «Fila» gris con el
 * número, columna clave (SKU) fija en azul claro, fila de la celda activa en amarillo,
 * celda activa con borde oscuro, rango en azul, Σ por columna y subtotales por categoría
 * como filas amarillas, marca naranja en la esquina de la celda cambiada.
 *
 * Datos del servidor (paginación, orden y filtros por columna del lado del servidor),
 * selección de celda/rango con Shift (las filas del rango son la selección de SAP.selection;
 * Ctrl+clic en el número de fila agrega o quita filas sueltas), Ctrl+C como TSV para Excel,
 * edición en celda (F2, doble clic o teclear) que acumula cambios hasta Guardar,
 * deshacer/rehacer, columnas configurables con ancho 36–600 px; ↓ en la última fila
 * pasa a la página siguiente.
 *
 * new SAP.Grid(container, {
 *   columns:[{key,label,title,type:'text'|'int'|'money'|'date'|'enum'|'fav', editable, required, sum, frozen,
 *             link, width, sortable, filterable, visible, options:[{value,label,code,inactive}], labelKey}],
 *   dataUrl, saveUrl, favoriteUrl, query:{}, perPage, canEdit, initialActiveKey,
 *   onLink(row), onStatus(msg,tone), onChange(), onData(resp), onCheck(ids), onSelectionInfo(txt),
 *   onFiltersChange(filters), onLayoutChange(), onContextMenu(row, x, y), emptyHtml()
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
    function plural(n, one, many) { return fmtInt.format(n) + ' ' + (n === 1 ? one : many); }
    var fmtMoney = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    var fmtInt = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 });

    // Íconos del diseño (lucide, stroke 2).
    var SVG = function (w, d, attrs) {
        return '<svg width="' + w + '" height="' + w + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' + (attrs || '') + '><path d="' + d + '"></path></svg>';
    };
    var I_UP = 'm5 12 7-7 7 7M12 19V5';
    var I_DOWN = 'M12 5v14M19 12l-7 7-7-7';
    var I_FILTER = 'M10 20a1 1 0 0 0 .553.895l2 1A1 1 0 0 0 14 21v-7a2 2 0 0 1 .517-1.341L21.74 4.67A1 1 0 0 0 21 3H3a1 1 0 0 0-.742 1.67l7.225 7.989A2 2 0 0 1 10 14z';
    var I_STAR = 'M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z';
    var ROWHEAD_W = 34;
    var ROW_H = 22;

    function Grid(container, cfg) {
        this.el = container;
        this.cfg = cfg;
        this.allColumns = cfg.columns.map(function (c) { return Object.assign({ defaultWidth: c.width || 120 }, c, { visible: c.visible !== false }); });
        this.defaultVisible = {};
        var dv = this.defaultVisible;
        this.allColumns.forEach(function (c) { dv[c.key] = c.visible; });
        this.rows = [];
        this.total = 0;
        this.page = 1;
        this.lastPage = 1;
        this.perPage = cfg.perPage || 20;
        this.sort = { col: '', dir: 'asc' };
        this.filters = {};
        this.query = Object.assign({}, cfg.query || {});
        this.sums = [];        // claves de columna con Σ (vacío = sin filas de total)
        this.subtotals = false;
        this.serverTotals = {};
        this.edits = {};       // "id|key" -> {id,key,orig,value,error}
        this.undoStack = [];
        this.redoStack = [];
        this.active = null;    // {r,c} índices en filas de datos y columnas visibles
        this.anchor = null;
        this.checked = {};     // id -> true (filas seleccionadas)
        this.loading = false;
        this.loadedOnce = false;
        this.pendingActive = null;
        this.seq = 0;
        this.defaultLayout = this.layoutSnapshot();
        this.build();
        var self = this;
        window.addEventListener('pagehide', function () { self.rememberPlace(); });
    }

    // ── Volver de la ficha a la misma fila ─────────────────────────────────
    // Al salir se guarda (solo en esta pestaña) dónde iba la hoja; se repone únicamente si se regresa de una
    // pantalla de esta lista (/clientes-v2/109 → /clientes-v2) o con «atrás». Entrar por el menú abre desde arriba.
    Grid.prototype.placeKey = function () { return 'sap-grid-place:' + window.location.pathname + '|' + String(this.cfg.dataUrl).split('?')[0]; };

    Grid.prototype.rememberPlace = function () {
        if (!this.loadedOnce) return;
        var row = this.active && this.rows[this.active.r], col = this.active && this.visibleColumns()[this.active.c];
        try {
            sessionStorage.setItem(this.placeKey(), JSON.stringify({
                search: window.location.search, query: this.query, layout: this.layoutSnapshot(), page: this.page,
                id: row ? row.id : null, r: this.active ? this.active.r : 0, col: col ? col.key : '',
                top: this.scroll.scrollTop, left: this.scroll.scrollLeft
            }));
        } catch (x) {}
    };

    Grid.prototype.placeToRestore = function () {
        try {
            var here = window.location, nav = (performance.getEntriesByType('navigation')[0] || {}).type;
            var from = document.referrer ? new URL(document.referrer) : null;
            var child = from && from.origin === here.origin && from.pathname.indexOf(here.pathname.replace(/\/$/, '') + '/') === 0;
            if (nav === 'reload' || (nav !== 'back_forward' && !child)) return null;
            var p = JSON.parse(sessionStorage.getItem(this.placeKey()) || 'null');
            // Un enlace que ya trae sus propios filtros manda sobre lo recordado.
            return p && p.layout && (!here.search || here.search === p.search) ? p : null;
        } catch (x) { return null; }
    };

    /** Antes de la primera carga: mismos filtros, orden, columnas y página de cuando se salió. */
    Grid.prototype.restorePlace = function () {
        var p = this.placeToRestore();
        if (!p) return;
        var was = JSON.stringify(this.layoutSnapshot());
        this.query = Object.assign({}, p.query);
        this.applyLayout(Object.assign({}, p.layout, { subtotals: this.subtotals }), true);
        this.perPage = p.layout.perPage;
        if (SAP._perSync) SAP._perSync(this.perPage);
        this.page = p.page || 1;
        this.pendingPlace = p;
        if (this.cfg.onLayoutChange && JSON.stringify(this.layoutSnapshot()) !== was) this.cfg.onLayoutChange();
    };

    Grid.prototype.visibleColumns = function () {
        return this.allColumns.filter(function (c) { return c.visible; });
    };

    Grid.prototype.col = function (key) {
        for (var i = 0; i < this.allColumns.length; i++) if (this.allColumns[i].key === key) return this.allColumns[i];
        return null;
    };

    Grid.prototype.width = function (c) { return c.width || c.defaultWidth; };
    Grid.prototype.isNum = function (c) { return c.type === 'money' || c.type === 'int'; };

    // ── Estructura ─────────────────────────────────────────────────────────
    Grid.prototype.build = function () {
        var self = this;
        this.el.classList.add('sap-grid');
        this.el.innerHTML =
            '<div class="sap-grid__scroll sh-wrap">' +
            '<table class="sap-grid__table" role="grid" tabindex="0" aria-multiselectable="true" aria-label="Hoja de productos: flechas para moverte, Shift para seleccionar un rango, F2 o doble clic para editar">' +
            '<colgroup></colgroup><thead></thead><tbody></tbody><tfoot></tfoot></table>' +
            '<div class="sap-grid__empty" hidden></div>' +
            '<div class="sap-grid__loading" hidden>Cargando…</div>' +
            '</div>';
        this.scroll = this.el.querySelector('.sap-grid__scroll');
        this.table = this.el.querySelector('table');
        this.focusEl = this.table;
        this.thead = this.table.tHead;
        this.tbody = this.table.tBodies[0];
        this.tfoot = this.table.tFoot;

        this.scroll.addEventListener('mousedown', function (e) { self.onMouseDown(e); });
        this.scroll.addEventListener('mouseover', function (e) { if (self.dragging) self.onDragOver(e); });
        document.addEventListener('mouseup', function () { self.dragging = false; });
        this.scroll.addEventListener('dblclick', function (e) { self.onDblClick(e); });
        this.table.addEventListener('keydown', function (e) { self.onKey(e); });
        this.scroll.addEventListener('click', function (e) { self.onClick(e); });
        this.scroll.addEventListener('contextmenu', function (e) { self.onContext(e); });
        this.table.addEventListener('copy', function (e) { self.onCopy(e); });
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
        if (!this.placeTried) { this.placeTried = true; this.restorePlace(); }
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
            var place = self.pendingPlace;
            self.pendingPlace = null;
            // La última página se quedó sin filas (se borró la que estaba abierta): se abre la anterior.
            if (place && !self.rows.length && self.page > self.lastPage) { self.page = self.lastPage; self.pendingActive = { r: 'last' }; return self.load(); }
            if (place) {
                var ri = self.rows.map(function (r) { return String(r.id); }).indexOf(String(place.id));
                var ci = self.visibleColumns().map(function (c) { return c.key; }).indexOf(place.col);
                self.pendingActive = { r: ri < 0 ? place.r : ri, c: ci < 0 ? null : ci };
            }
            self.serverTotals = d.totals || {};
            self.placeActiveAfterLoad();
            self.render();
            if (place) { self.scroll.scrollTop = place.top || 0; self.scroll.scrollLeft = place.left || 0; self.ensureVisible(); }
            self.syncSelectionFromRange();
            self.reportSelection();
            if (self.cfg.onData) self.cfg.onData(d);
        }).catch(function (err) {
            if (window.console) console.error('SAP.Grid load', err);
            self.loading = false;
            self.el.querySelector('.sap-grid__loading').hidden = true;
            self.status('No se pudieron cargar los productos: revisa tu conexión.', 'bad');
        });
    };

    /** La celda activa se queda en la hoja (como el diseño: siempre hay una celda activa). */
    Grid.prototype.placeActiveAfterLoad = function () {
        var nr = this.rows.length, nc = this.visibleColumns().length;
        if (!nr || !nc) { this.active = this.anchor = null; return; }
        var c = this.active ? Math.min(this.active.c, nc - 1) : this.initialCol();
        var r;
        if (this.pendingActive) {
            r = this.pendingActive.r === 'last' ? nr - 1 : this.pendingActive.r;
            if (this.pendingActive.c != null) c = this.pendingActive.c;
            this.pendingActive = null;
        } else if (this.active && this.loadedOnce) {
            r = Math.min(this.active.r, nr - 1);
        } else {
            r = 0;
        }
        this.loadedOnce = true;
        this.active = { r: Math.max(0, Math.min(nr - 1, r)), c: Math.max(0, Math.min(nc - 1, c)) };
        this.anchor = { r: this.active.r, c: this.active.c };
    };

    Grid.prototype.initialCol = function () {
        var key = this.cfg.initialActiveKey || 'name';
        var i = this.visibleColumns().map(function (c) { return c.key; }).indexOf(key);
        return i < 0 ? 0 : i;
    };

    Grid.prototype.reload = function () { return this.load(); };

    Grid.prototype.setQuery = function (patch, keepPage) {
        var q = this.query;
        Object.keys(patch).forEach(function (k) { if (patch[k] === null || patch[k] === '' || patch[k] === undefined) delete q[k]; else q[k] = patch[k]; });
        if (!keepPage) { this.page = 1; this.pendingActive = { r: 0 }; }
        return this.load();
    };

    Grid.prototype.goPage = function (n, rowPos) {
        n = Math.max(1, Math.min(this.lastPage, n | 0));
        if (n === this.page) return Promise.resolve();
        this.commitEditor();
        this.page = n;
        this.pendingActive = { r: rowPos === undefined ? 0 : rowPos, c: this.active ? this.active.c : null };
        return this.load();
    };

    Grid.prototype.setPerPage = function (n) {
        this.perPage = n;
        this.page = 1;
        this.pendingActive = { r: 0 };
        return this.load();
    };

    // ── Valores ────────────────────────────────────────────────────────────
    Grid.prototype.cellValue = function (row, col) {
        var e = this.edits[row.id + '|' + col.key];
        return e ? e.value : row[col.valueKey || col.key];
    };

    /**
     * Columna de varias opciones (type 'multi'): el valor es la lista de ids «3,8» en row[valueKey]; el texto de la celda viene
     * en row[key], los nombres en row[namesKey] {id: nombre} y lo que no se puede quitar aquí en row[fixedKey] [nombres].
     */
    Grid.prototype.multiText = function (row, col, value) {
        if (!row) return '';
        if (String(value == null ? '' : value) === String(row[col.valueKey] || '')) return row[col.key] || '';
        var names = Object.assign({}, row[col.namesKey] || {}, (this.multiNames || {})[col.key] || {});
        return String(value || '').split(',').filter(Boolean).map(function (id) { return names[id] || '#' + id; })
            .concat(row[col.fixedKey] || []).sort(function (a, b) { return a.localeCompare(b); }).join(', ');
    };

    /** Ventana F4 con casillas para una columna 'multi': queda como cambio pendiente de la hoja. */
    Grid.prototype.openMultiHelp = function (row, col) {
        if (!(window.SAP && SAP.f4 && SAP.f4.open)) return;
        var self = this, label = col.title || col.label;
        var apply = function (ids) {
            var before = self.display(row, col, self.cellValue(row, col));
            var value = ids.map(Number).sort(function (a, b) { return a - b; }).join(',');
            if (self.setEdit(row, col, value)) self.status(row.sku + ' · ' + label + ': ' + (before || '(vacío)') + ' → ' + (self.display(row, col, value) || '(vacío)') + ' (sin guardar)', 'ok');
        };
        var fixed = row[col.fixedKey] || [], foot = null;
        if (fixed.length) {
            foot = document.createElement('small');
            foot.style.cssText = 'color:#6b7280;font-size:12px;max-width:230px;line-height:1.35';
            foot.textContent = (col.fixedLabel || 'También en') + ': ' + fixed.join(', ');
        }
        SAP.f4.open({
            title: 'Seleccionar ' + label.charAt(0).toLowerCase() + label.slice(1) + (row.sku ? ' · ' + row.sku : ''),
            url: col.f4Url,
            multi: true,
            selected: String(this.cellValue(row, col) || '').split(',').filter(Boolean),
            footExtra: foot,
            clearLabel: 'Dejar vacío',
            onClear: function () { apply([]); },
            onSelect: function (picked) {
                self.multiNames = self.multiNames || {};
                var names = self.multiNames[col.key] = self.multiNames[col.key] || {};
                (picked || []).forEach(function (r) { if (r.label !== r.id) names[r.id] = r.label; });
                apply((picked || []).map(function (r) { return r.id; }));
            },
            onClose: function () { try { self.focusEl.focus({ preventScroll: true }); } catch (e) {} }
        });
    };

    Grid.prototype.display = function (row, col, value) {
        if (col.type === 'multi') return this.multiText(row, col, value);
        if (value === null || value === undefined || value === '') return '';
        switch (col.type) {
            case 'money': return fmtMoney.format(+value);
            case 'int': return fmtInt.format(+value);
            case 'fav': return value ? '★' : '';
            case 'enum':
                var opt = this.option(col, value);
                if (opt) return opt.label;
                return col.labelKey && row && !this.edits[row.id + '|' + col.key] ? (row[col.labelKey] || String(value)) : String(value);
            default:
                if (col.longText) return String(value).replace(/<br\s*\/?>|<\/(p|li|div|h\d)>/gi, ' ').replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
                return String(value);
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
            var exact = opts.filter(function (o) { return norm(o.label) === n || norm(o.value) === n || (o.code && norm(o.code) === n); });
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
        var prev = this.edits[k] ? this.edits[k].value : row[col.valueKey || col.key];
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
        var orig = this.edits[k] ? this.edits[k].orig : (row ? row[(this.col(key) || {}).valueKey || key] : null);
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
            var c = { id: e.id, field: e.key, value: v };
            // Con lo que había al abrir, el servidor agrega y quita solo lo que cambió aquí.
            if ((self.col(e.key) || {}).type === 'multi') c.from = e.orig;
            return c;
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
                self.status('Edición masiva: ' + plural(good, 'cambio guardado', 'cambios guardados') + ' · ' + (SAP.util ? SAP.util.hhmm() : ''), 'ok');
            }
            self.changed();
            return self.load().then(function () { return bad === 0; });
        });
    };

    // ── Render ─────────────────────────────────────────────────────────────
    Grid.prototype.frozenLefts = function (cols) {
        var self = this, acc = ROWHEAD_W, out = [];
        cols.forEach(function (c) { if (c.frozen) { out.push(acc); acc += self.width(c); } else out.push(null); });
        return out;
    };

    Grid.prototype.render = function () {
        var self = this;
        var cols = this.visibleColumns();
        var lefts = this.frozenLefts(cols);
        var nr = this.rows.length;
        var html;

        // colgroup + ancho de la tabla
        var tw = ROWHEAD_W;
        html = '<col style="width:' + ROWHEAD_W + 'px">';
        cols.forEach(function (c) { html += '<col style="width:' + self.width(c) + 'px">'; tw += self.width(c); });
        this.table.querySelector('colgroup').innerHTML = html;
        this.table.style.width = tw + 'px';

        var rng = this.range();
        var multi = !!rng && (rng.r2 > rng.r1 || rng.c2 > rng.c1);
        var fullCol = !!rng && nr > 0 && rng.r1 === 0 && rng.r2 === nr - 1;
        var nChecked = this.checkedIds().length;
        this.table.classList.toggle('is-multi', multi);

        // encabezado
        html = '<tr><th scope="col" class="sap-grid__th sap-grid__rh"><span class="sap-sr">Fila</span></th>';
        cols.forEach(function (c, ci) {
            var sorted = self.sort.col === c.key;
            var cls = ['sap-grid__th'];
            if (c.frozen) cls.push('is-key');
            if (self.isNum(c)) cls.push('is-num');
            if (rng && ci >= rng.c1 && ci <= rng.c2) cls.push(fullCol ? 'is-colfull' : 'is-colsel');
            var style = lefts[ci] !== null ? ' style="left:' + lefts[ci] + 'px"' : '';
            var tip = c.sortable ? 'Ordenar por ' + (c.title || c.label) + (sorted ? (self.sort.dir === 'asc' ? ' (ahora ↑)' : ' (ahora ↓)') : '') + ' · arrastra el borde derecho para cambiar el ancho' : (c.title || c.label);
            html += '<th scope="col" class="' + cls.join(' ') + '" data-ci="' + ci + '"' + style +
                ' aria-sort="' + (sorted ? (self.sort.dir === 'asc' ? 'ascending' : 'descending') : 'none') + '"' +
                (c.sortable ? ' data-sort="' + c.key + '"' : '') + ' title="' + esc(tip) + '">' +
                '<span class="sap-grid__hb">' +
                (self.sums.indexOf(c.key) >= 0 ? '<span class="sap-grid__sigma" aria-label="con total">Σ</span>' : '') +
                '<span class="sap-grid__thlabel">' + esc(c.label) + '</span>' +
                (self.filters[c.key] && !self.cfg.headerFilters ? '<svg width="10" height="10" viewBox="0 0 24 24" fill="#1d4ed8" stroke="#1d4ed8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="filtrada" style="flex-shrink:0"><path d="' + I_FILTER + '"></path></svg>' : '') +
                (sorted ? '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#c2410c" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex-shrink:0"><path d="' + (self.sort.dir === 'asc' ? I_UP : I_DOWN) + '"></path></svg>' : '') +
                // cfg.headerFilters: embudo a la derecha de cada encabezado → menú ordenar / buscar / marcar varios.
                (self.cfg.headerFilters && (c.filterable || c.sortable)
                    ? '<button type="button" class="sap-grid__thf' + (self.filters[c.key] ? ' is-on' : '') + '" data-thf="' + esc(c.key) + '" tabindex="-1"' +
                      ' title="' + esc((self.filters[c.key] ? 'Filtrada · ' : '') + 'Ordenar y filtrar ' + (c.title || c.label)) + '" aria-label="Ordenar y filtrar ' + esc(c.title || c.label) + '">' +
                      '<svg width="11" height="11" viewBox="0 0 24 24" fill="' + (self.filters[c.key] ? 'currentColor' : 'none') + '" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + I_FILTER + '"></path></svg></button>'
                    : '') +
                '</span>' +
                '<span class="sap-grid__resize" role="separator" aria-orientation="vertical" data-resize="' + c.key + '" aria-label="Cambiar ancho de ' + esc(c.title || c.label) + '" title="Arrastra para cambiar el ancho · doble clic restablece"></span></th>';
        });
        html += '</tr>';
        this.thead.innerHTML = html;

        // cuerpo (con subtotales por categoría si están activos)
        html = '';
        var groupKey = null, groupRows = [];
        var groupCount = {};
        if (this.subtotals) this.rows.forEach(function (r) { var g = r.category_label || 'Sin categoría'; groupCount[g] = (groupCount[g] || 0) + 1; });
        var flush = function () {
            if (!self.subtotals || groupKey === null) return;
            html += self.sumRow('Subtotal', groupKey + ' · ' + plural(groupRows.length, 'producto', 'productos'), groupRows, cols, lefts, false, null);
        };
        var offset = (this.page - 1) * (this.perPage === 'all' ? 0 : this.perPage);
        this.rows.forEach(function (row, ri) {
            if (self.subtotals) {
                var gk = row.category_label || 'Sin categoría';
                if (groupKey !== null && gk !== groupKey) { flush(); groupRows = []; }
                groupKey = gk;
                groupRows.push(row);
            }
            var actR = !!self.active && self.active.r === ri;
            var inRange = !!rng && ri >= rng.r1 && ri <= rng.r2;
            var picked = !!self.checked[row.id];
            var rhCls = actR ? ' is-act' : ((inRange && multi) || (picked && nChecked > 1) ? ' is-sel' : '');
            // cfg.rowClass(row) → clases extra de la fila (p. ej. «sap-row-late» = vencida, ver sap.css).
            var trCls = (actR ? 'is-actrow' : '') + (self.cfg.rowClass ? ' ' + (self.cfg.rowClass(row) || '') : '');
            html += '<tr data-ri="' + ri + '" aria-selected="' + (picked ? 'true' : 'false') + '"' + (trCls.trim() ? ' class="' + esc(trCls.trim()) + '"' : '') + '>' +
                '<th scope="row" class="sap-grid__rh' + rhCls + '" data-rh="' + ri + '"><button type="button" class="sap-grid__rn" tabindex="-1" aria-label="Seleccionar fila ' + (offset + ri + 1) + ': ' + esc(row.name) + '">' + (offset + ri + 1) + '</button></th>';
            cols.forEach(function (c, ci) {
                var v = self.cellValue(row, c);
                var e = self.edits[row.id + '|' + c.key];
                var cls = ['sap-grid__td'];
                if (self.isNum(c)) cls.push('sap-grid__num');
                if (c.frozen) cls.push('is-key');
                if (c.editable && self.cfg.canEdit) cls.push('is-editable');
                if (c.tone && row[c.key]) cls.push('is-tone-' + c.tone);
                if (actR) cls.push('is-actrow');
                if ((inRange && multi && ci >= rng.c1 && ci <= rng.c2) || (!inRange && picked && nChecked > 1)) cls.push('is-selected');
                if (self.active && self.active.r === ri && self.active.c === ci) cls.push('is-active');
                if (e) cls.push(e.error ? 'is-error' : 'is-changed');
                if (c.key === 'stock') {
                    if (+v <= 0) cls.push('sap-grid__stock--out');
                    else if (row.reorder_point != null && +v <= row.reorder_point) cls.push('sap-grid__stock--low');
                }
                if (c.key === 'is_active') cls.push(String(v) === '1' ? 'sap-grid__st--on' : 'sap-grid__st--off');
                if (c.key === 'sku') cls.push('sap-grid__mono');
                var title = '';
                if (e) title = e.error ? e.error : 'Antes: ' + self.display(row, c, e.orig) + ' · ahora: ' + self.display(row, c, e.value) + ' (sin guardar)';
                else if (c.key === 'stock' && row.reorder_point != null) title = (+v <= 0 ? 'Sin existencia' : (+v <= row.reorder_point ? 'Bajo mínimo' : 'Existencia')) + ' · mínimo ' + row.reorder_point;
                else if (c.key === 'name' || c.key === 'category_id') title = self.display(row, c, v);
                var style = lefts[ci] !== null ? ' style="left:' + lefts[ci] + 'px"' : '';
                var content;
                if (c.type === 'fav') {
                    content = '<button type="button" class="sap-grid__star' + (row.fav ? ' is-on' : '') + '" data-fav="' + row.id + '" aria-pressed="' + (row.fav ? 'true' : 'false') + '" aria-label="' + (row.fav ? 'Quitar de favoritos' : 'Agregar a favoritos') + '">' +
                        '<svg width="13" height="13" viewBox="0 0 24 24" fill="' + (row.fav ? '#f59e0b' : 'none') + '" stroke="' + (row.fav ? '#f59e0b' : '#9ca3af') + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + I_STAR + '"></path></svg></button>';
                } else {
                    content = esc(self.display(row, c, v));
                    if (c.link) content = '<a href="' + esc(row.url) + '" data-link="' + row.id + '" class="sap-grid__link" tabindex="-1">' + content + '</a>';
                    else content = '<span>' + content + '</span>';
                }
                if (e && !e.error) content += '<span class="sap-grid__chg" aria-label="cambio sin guardar"></span>';
                html += '<td role="gridcell" class="' + cls.join(' ') + '" data-ci="' + ci + '"' + style + (title ? ' title="' + esc(title) + '"' : '') +
                    ' aria-readonly="' + (c.editable ? 'false' : 'true') + '">' + content + '</td>';
            });
            html += '</tr>';
        });
        flush();
        this.tbody.innerHTML = html;
        var empty = this.el.querySelector('.sap-grid__empty');
        empty.hidden = nr > 0 || this.loading;
        if (!empty.hidden) empty.innerHTML = this.cfg.emptyHtml ? this.cfg.emptyHtml() : 'Ninguna fila cumple los filtros.';

        // Σ: «Total página» + «Total» (del total filtrado) fijas abajo; con una sola página, solo «Total».
        html = '';
        if (this.sums.length && nr) {
            if (this.lastPage > 1) {
                html += this.sumRow('Total página', 'De la página ' + this.page + ' · ' + plural(nr, 'fila', 'filas'), this.rows, cols, lefts, true, ROW_H);
                html += this.sumRow('Total', 'Del total · ' + plural(this.serverTotals.count || this.total, 'fila', 'filas'), null, cols, lefts, true, 0);
            } else {
                html += this.sumRow('Total', plural(nr, 'fila', 'filas'), this.rows, cols, lefts, true, 0);
            }
        }
        this.tfoot.innerHTML = html;
    };

    /** Fila Σ (subtotal o total). rows=null usa los totales del servidor (todo lo filtrado). */
    Grid.prototype.sumRow = function (label, label2, rows, cols, lefts, isTotal, bottom) {
        var self = this, t = this.serverTotals;
        var labelCol = cols.map(function (c) { return c.key; }).indexOf('sku');
        if (labelCol < 0) labelCol = 0;
        var label2Col = cols.map(function (c) { return c.key; }).indexOf('name');
        var pos = isTotal ? ' style="bottom:' + bottom + 'px"' : '';
        var html = '<tr class="sap-grid__sum' + (isTotal ? ' sap-grid__sum--total' : '') + '"><th scope="row" class="sap-grid__rh"' + pos + '>Σ</th>';
        cols.forEach(function (c, ci) {
            var v = '';
            if (ci === labelCol) v = label;
            else if (ci === label2Col) v = label2;
            else if (self.sums.indexOf(c.key) >= 0) {
                var s;
                if (rows) { s = 0; rows.forEach(function (r) { var x = self.cellValue(r, c); if (x != null && x !== '') s += +x; }); }
                else s = t[c.key];
                if (s !== undefined && s !== null) v = self.display(null, c, c.type === 'int' ? s : Math.round(s * 100) / 100);
            }
            var st = [];
            if (lefts[ci] !== null) st.push('left:' + lefts[ci] + 'px');
            if (isTotal) st.push('bottom:' + bottom + 'px');
            html += '<td class="' + (self.isNum(c) ? 'sap-grid__num' : '') + (lefts[ci] !== null ? ' is-key' : '') + '"' + (st.length ? ' style="' + st.join(';') + '"' : '') + '>' + esc(v) + '</td>';
        });
        return html + '</tr>';
    };

    // ── Selección de celdas y filas ────────────────────────────────────────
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
        if (!nr || !nc) return;
        cell = { r: Math.max(0, Math.min(nr - 1, cell.r)), c: Math.max(0, Math.min(nc - 1, cell.c)) };
        if (!extend || !this.anchor) this.anchor = cell;
        this.active = cell;
        this.syncSelectionFromRange();
        this.render();
        this.ensureVisible();
        this.reportSelection();
    };

    /** Selecciona filas completas (clic en el número de fila; Shift extiende). */
    Grid.prototype.selectRows = function (r, extend) {
        var nc = this.visibleColumns().length;
        if (!nc) return;
        var from = extend && this.anchor ? this.anchor.r : r;
        this.anchor = { r: from, c: 0 };
        this.active = { r: r, c: nc - 1 };
        this.syncSelectionFromRange();
        this.render();
        this.reportSelection();
    };

    /** Las filas del rango son la selección (Ver, Editar, Copiar, Eliminar, lote…). */
    Grid.prototype.syncSelectionFromRange = function (keepExtras) {
        var rng = this.range();
        var next = {};
        if (keepExtras) {
            var self = this;
            this.rows.forEach(function (r) { if (self.checked[r.id]) next[r.id] = true; });
        }
        if (rng) for (var r = rng.r1; r <= rng.r2; r++) if (this.rows[r]) next[this.rows[r].id] = true;
        var before = this.checkedIds().sort().join(',');
        this.checked = next;
        if (this.checkedIds().sort().join(',') !== before) this.emitSelection();
    };

    Grid.prototype.ensureVisible = function () {
        if (!this.active) return;
        var tr = this.tbody.querySelector('tr[data-ri="' + this.active.r + '"]');
        var td = tr && tr.querySelector('td[data-ci="' + this.active.c + '"]');
        if (td && td.scrollIntoView) td.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    };

    /** Pie: «Nombre (texto breve) · fila 3 de 40 (SKU) · F2 para editar» o la suma del rango. */
    Grid.prototype.reportSelection = function () {
        if (!this.cfg.onSelectionInfo) return;
        var rng = this.range();
        var cols = this.visibleColumns();
        if (!rng || !this.rows.length || !cols.length) { this.cfg.onSelectionInfo(''); return; }
        var self = this;
        var multi = rng.r2 > rng.r1 || rng.c2 > rng.c1;
        if (multi) {
            var cs = cols.slice(rng.c1, rng.c2 + 1);
            var nRows = rng.r2 - rng.r1 + 1;
            var same = cs.every(function (c) { return self.isNum(c) && c.type === cs[0].type; });
            var txt = 'Selección ' + nRows + ' × ' + cs.length + ' · ';
            if (same) {
                var sum = 0;
                for (var r = rng.r1; r <= rng.r2; r++) cs.forEach(function (c) { var v = self.cellValue(self.rows[r], c); if (v != null && v !== '') sum += +v; });
                txt += 'Suma: ' + self.display(null, cs[0], cs[0].type === 'int' ? sum : Math.round(sum * 100) / 100);
            } else {
                txt += 'Recuento: ' + fmtInt.format(nRows * cs.length);
            }
            this.cfg.onSelectionInfo(txt);
            return;
        }
        var col = cols[this.active.c], row = this.rows[this.active.r];
        var n = (this.page - 1) * (this.perPage === 'all' ? 0 : this.perPage) + this.active.r + 1;
        var ro = !(col.editable && this.cfg.canEdit);
        // Columnas de aviso (p. ej. «PDF roto» en Productos): al seleccionar una celda con valor, el aviso sale en la barra de estado.
        if (col.notice && row[col.key]) this.status(col.notice.replace('{v}', String(row[col.key]).replace(/^⚠\s*/, '')), 'bad');
        this.cfg.onSelectionInfo((col.title || col.label) + ' · fila ' + fmtInt.format(n) + ' de ' + fmtInt.format(this.total) + (function (t) { return t ? ' (' + t + ')' : ''; })(row.sku || row.label || row.name) + (ro ? ' · solo lectura' : ' · F2 para editar'));
    };

    Grid.prototype.onMouseDown = function (e) {
        var rz = e.target.closest('[data-resize]');
        if (rz) { this.startResize(e, rz.getAttribute('data-resize')); return; }
        if (e.button !== 0) return;
        var rh = e.target.closest('th[data-rh]');
        if (rh) {
            e.preventDefault();
            this.focusEl.focus({ preventScroll: true });
            if (!this.commitEditor()) return;
            var ri = +rh.getAttribute('data-rh');
            if (e.ctrlKey || e.metaKey) { this.toggleRow(ri); return; }
            this.selectRows(ri, e.shiftKey);
            return;
        }
        if (e.target.closest('input,button,a,.sap-grid__editor')) return;
        var cell = this.cellFromEvent(e);
        if (!cell) return;
        e.preventDefault();
        this.focusEl.focus({ preventScroll: true });
        if (this.editor && this.editor.cell.r === cell.r && this.editor.cell.c === cell.c) return;
        if (!this.commitEditor()) return;
        // Segundo clic de un doble clic: la celda ya está activa. Si se vuelve a dibujar aquí, el navegador
        // pierde el elemento presionado y nunca manda el «dblclick» (abrir la ficha o editar la celda).
        var second = e.detail > 1 && !e.shiftKey && [this.active, this.anchor].every(function (p) { return p && p.r === cell.r && p.c === cell.c; });
        if (!second) this.setActive(cell, e.shiftKey);
        this.dragging = true;
    };

    /** Ctrl+clic en el número de fila: agrega o quita una fila suelta de la selección. */
    Grid.prototype.toggleRow = function (ri) {
        var row = this.rows[ri];
        if (!row) return;
        if (this.checked[row.id]) delete this.checked[row.id]; else this.checked[row.id] = true;
        this.render();
        this.emitSelection();
    };

    Grid.prototype.onDragOver = function (e) {
        var cell = this.cellFromEvent(e);
        if (cell && this.active && (cell.r !== this.active.r || cell.c !== this.active.c)) this.setActive(cell, true);
    };

    Grid.prototype.onClick = function (e) {
        var self = this;
        var thf = e.target.closest('[data-thf]');
        if (thf) { e.preventDefault(); e.stopPropagation(); this.openHeadMenu(thf.getAttribute('data-thf'), thf); return; }
        var th = e.target.closest('th[data-sort]');
        if (th && !e.target.closest('[data-resize]')) {
            var key = th.getAttribute('data-sort');
            this.sortBy(key, this.sort.col === key && this.sort.dir === 'asc' ? 'desc' : 'asc');
            this.layoutChanged();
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

    Grid.prototype.onContext = function (e) {
        if (!this.cfg.onContextMenu) return;
        var cell = this.cellFromEvent(e);
        var rh = e.target.closest('th[data-rh]');
        var r = cell ? cell.r : (rh ? +rh.getAttribute('data-rh') : -1);
        var row = this.rows[r];
        if (!row) return;
        e.preventDefault();
        if (!this.checked[row.id]) {
            if (cell) this.setActive(cell); else this.selectRows(r, false);
        }
        this.cfg.onContextMenu(row, e.clientX, e.clientY);
    };

    Grid.prototype.checkedIds = function () {
        return Object.keys(this.checked).map(function (k) { return +k; });
    };

    /** Fija la selección desde fuera (p. ej. «Quitar selección»): la hoja conserva la celda activa. */
    Grid.prototype.setChecked = function (ids) {
        var self = this;
        this.checked = {};
        (ids || []).forEach(function (id) { self.checked[id] = true; });
        if (!ids || !ids.length) { if (this.active) this.anchor = { r: this.active.r, c: this.active.c }; }
        this.render();
        this.reportSelection();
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
        this.pendingActive = { r: 0 };
        var c = this.col(key);
        if (c) this.status('Hoja ordenada por ' + (c.title || c.label) + (this.sort.dir === 'asc' ? ' ↑ ascendente' : ' ↓ descendente'), 'info');
        return this.load();
    };

    Grid.prototype.setFilter = function (key, expr) {
        if (expr === null || expr === undefined || String(expr).trim() === '') delete this.filters[key];
        else this.filters[key] = String(expr).trim();
        this.page = 1;
        this.pendingActive = { r: 0 };
        if (this.cfg.onFiltersChange) this.cfg.onFiltersChange(this.filters);
        return this.load();
    };

    // ── Menú del encabezado (embudo): ordenar, buscar y marcar varios ──────
    Grid.prototype.closeHeadMenu = function () {
        var m = this.headMenu;
        if (!m) return;
        this.headMenu = null;
        m.el.remove();
        document.removeEventListener('mousedown', m.outside, true);
        window.removeEventListener('resize', m.close);
        this.scroll.removeEventListener('scroll', m.close);
    };

    Grid.prototype.openHeadMenu = function (key, anchor) {
        var self = this, c = this.col(key);
        if (!c) return;
        var reopen = this.headMenu && this.headMenu.key === key;
        this.closeHeadMenu();
        if (reopen) return;
        if (!this.commitEditor()) return;
        var label = c.title || c.label;
        var isEnum = c.type === 'enum', isNum = this.isNum(c), isDate = c.type === 'date';
        var cur = this.filters[key] || '';
        var el = document.createElement('div');
        el.className = 'sap-grid__hm';
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-label', 'Ordenar y filtrar ' + label);
        var lo = isNum ? 'de menor a mayor' : isDate ? 'de la más antigua a la más reciente' : 'de la A a la Z';
        var hi = isNum ? 'de mayor a menor' : isDate ? 'de la más reciente a la más antigua' : 'de la Z a la A';
        var sorted = this.sort.col === key ? this.sort.dir : '';
        var h = '<div class="sap-grid__hm-t">' + esc(label) + '</div>';
        if (c.sortable) {
            h += '<button type="button" class="sap-grid__hm-i' + (sorted === 'asc' ? ' is-on' : '') + '" data-hm-sort="asc">' +
                '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + I_UP + '"></path></svg>Ordenar ' + lo + '</button>' +
                '<button type="button" class="sap-grid__hm-i' + (sorted === 'desc' ? ' is-on' : '') + '" data-hm-sort="desc">' +
                '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + I_DOWN + '"></path></svg>Ordenar ' + hi + '</button>';
        }
        var opts = [];
        if (c.filterable) {
            if (c.sortable) h += '<div class="sap-grid__hm-sep"></div>';
            if (isEnum) {
                opts = (c.options || []).map(function (o) { return { v: String(o.value), t: o.label, off: !!o.inactive }; });
                if (!c.required) opts.push({ v: '__null__', t: '(vacío)' });
                var picked = String(cur).split(',').filter(function (v) { return v !== ''; });
                var all = !picked.length;
                h += '<input type="search" class="sap-grid__hm-q" data-hm-q placeholder="Buscar en ' + esc(label.toLowerCase()) + '…" autocomplete="off">' +
                    '<label class="sap-grid__hm-c is-all"><input type="checkbox" data-hm-all' + (all ? ' checked' : '') + '> (Seleccionar todo)</label>' +
                    '<div class="sap-grid__hm-list" data-hm-list>' + opts.map(function (o, i) {
                        return '<label class="sap-grid__hm-c" data-hm-row="' + i + '"><input type="checkbox" data-hm-v="' + esc(o.v) + '"' +
                            (all || picked.indexOf(o.v) >= 0 ? ' checked' : '') + '> <span>' + esc(o.t) + (o.off ? ' <i>(inactivo)</i>' : '') + '</span></label>';
                    }).join('') + '</div>';
            } else {
                var ph = isNum ? 'Ej. >10, <=5 o 10-20' : isDate ? 'Ej. >=01/11/2026 o 01/11/2026..30/11/2026' : 'Buscar texto…';
                var hint = isNum ? 'Número, >, <, >=, <= o rango a-b' : isDate ? 'Fecha DD/MM/AAAA, >=, <= o rango a..b' : 'Contiene el texto';
                h += '<label class="sap-grid__hm-l">' + esc(hint) + '<input type="text" class="sap-grid__hm-q" data-hm-text value="' + esc(cur) + '" placeholder="' + esc(ph) + '" autocomplete="off"></label>';
            }
            h += '<div class="sap-grid__hm-b"><button type="button" class="sap-grid__hm-btn" data-hm-clear' + (cur ? '' : ' disabled') + '>Quitar filtro</button>' +
                '<button type="button" class="sap-grid__hm-btn is-pri" data-hm-apply>Aplicar</button></div>';
        } else {
            h += '<div class="sap-grid__hm-note">Esta columna se calcula: se ordena, pero no se filtra.</div>';
        }
        el.innerHTML = h;
        document.body.appendChild(el);
        // Posición: bajo el embudo, alineado a la derecha del encabezado, sin salirse de la ventana.
        var r = anchor.getBoundingClientRect();
        var w = el.offsetWidth, vh = window.innerHeight;
        el.style.left = Math.max(6, Math.min(window.innerWidth - w - 6, r.right - w)) + 'px';
        el.style.top = Math.min(r.bottom + 3, Math.max(6, vh - el.offsetHeight - 6)) + 'px';

        var m = { key: key, el: el };
        m.close = function () { self.closeHeadMenu(); };
        m.outside = function (ev) { if (!el.contains(ev.target) && !(ev.target.closest && ev.target.closest('[data-thf="' + key + '"]'))) self.closeHeadMenu(); };
        document.addEventListener('mousedown', m.outside, true);
        window.addEventListener('resize', m.close);
        this.scroll.addEventListener('scroll', m.close);
        this.headMenu = m;

        var boxes = function () { return Array.prototype.slice.call(el.querySelectorAll('[data-hm-v]')); };
        var allBox = el.querySelector('[data-hm-all]');
        var syncAll = function () {
            if (!allBox) return;
            var vis = boxes().filter(function (b) { return !b.closest('[data-hm-row]').hidden; });
            var on = vis.filter(function (b) { return b.checked; }).length;
            allBox.checked = vis.length > 0 && on === vis.length;
            allBox.indeterminate = on > 0 && on < vis.length;
        };
        if (allBox) {
            allBox.addEventListener('change', function () {
                boxes().forEach(function (b) { if (!b.closest('[data-hm-row]').hidden) b.checked = allBox.checked; });
                syncAll();
            });
            el.querySelector('[data-hm-list]').addEventListener('change', syncAll);
            var q = el.querySelector('[data-hm-q]');
            q.addEventListener('input', function () {
                var t = q.value.trim().toLowerCase();
                el.querySelectorAll('[data-hm-row]').forEach(function (row) { row.hidden = t !== '' && row.textContent.toLowerCase().indexOf(t) < 0; });
                syncAll();
            });
            syncAll();
        }
        var done = function (msg, tone) { self.closeHeadMenu(); self.layoutChanged(); if (msg) self.status(msg, tone || 'info'); try { self.focusEl.focus({ preventScroll: true }); } catch (e) {} };
        var apply = function () {
            var val = '';
            if (isEnum) {
                var q = el.querySelector('[data-hm-q]');
                var searching = q && q.value.trim() !== '';
                var on = boxes().filter(function (b) { return b.checked && !(searching && b.closest('[data-hm-row]').hidden); }).map(function (b) { return b.getAttribute('data-hm-v'); });
                if (!on.length) { self.status('Marca al menos una opción de «' + label + '» o usa «Quitar filtro».', 'warn'); return; }
                val = on.length === opts.length ? '' : on.join(',');
            } else {
                val = String(el.querySelector('[data-hm-text]').value || '').trim();
                if (val && isNum && !/^(>=|<=|>|<|=)?\s*-?[\d,.$]+$|^-?[\d.]+\s*-\s*-?[\d.]+$/.test(val)) {
                    self.status('Filtro no válido para «' + label + '». Usa >, <, >=, <=, = o un rango a-b.', 'bad');
                    return;
                }
            }
            done();
            self.setFilter(key, val).then(function () {
                self.status(val ? 'Filtro en ' + label + ': ' + plural(self.total, 'fila', 'filas') : 'Filtro de ' + label + ' quitado', val && !self.total ? 'warn' : (val ? 'ok' : 'info'));
            });
        };
        el.addEventListener('click', function (ev) {
            var s = ev.target.closest('[data-hm-sort]');
            if (s) { done(); self.sortBy(key, s.getAttribute('data-hm-sort')); return; }
            if (ev.target.closest('[data-hm-apply]')) { apply(); return; }
            if (ev.target.closest('[data-hm-clear]')) { done(); self.setFilter(key, null).then(function () { self.status('Filtro de ' + label + ' quitado', 'info'); }); }
        });
        el.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); done(); return; }
            if (ev.key === 'Enter' && ev.target.matches('input[type=text],input[type=search]')) { ev.preventDefault(); apply(); }
        });
        var first = el.querySelector('[data-hm-q],[data-hm-text]') || el.querySelector('button');
        if (first) setTimeout(function () { try { first.focus(); if (first.select) first.select(); } catch (e) {} }, 0);
    };

    Grid.prototype.clearFilters = function () {
        this.filters = {};
        this.page = 1;
        this.pendingActive = { r: 0 };
        if (this.cfg.onFiltersChange) this.cfg.onFiltersChange(this.filters);
        return this.load();
    };

    // ── Teclado ────────────────────────────────────────────────────────────
    Grid.prototype.onKey = function (e) {
        if (e.target.closest('.sap-grid__editor')) return; // el editor maneja sus teclas
        if (e.target !== this.table && (e.target.tagName === 'INPUT' || e.target.tagName === 'BUTTON' || e.target.tagName === 'A')) return;
        var a = this.active;
        var nr = this.rows.length, nc = this.visibleColumns().length;
        var ctrl = e.ctrlKey || e.metaKey;
        if (ctrl && (e.key === 'a' || e.key === 'A')) {
            e.preventDefault();
            if (!nr) return;
            this.anchor = { r: 0, c: 0 };
            this.active = { r: nr - 1, c: nc - 1 };
            this.syncSelectionFromRange();
            this.render(); this.reportSelection();
            return;
        }
        // Ctrl+C: copia el rango al portapapeles (texto con tabulaciones: se pega directo en Excel).
        if (ctrl && (e.key === 'c' || e.key === 'C')) { if (!e.target.closest('.sap-grid__editor') && this.range()) { e.preventDefault(); this.copyCells(); } return; }
        if (!a) {
            if (nr && ['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight', 'Enter', 'Tab'].indexOf(e.key) >= 0) { e.preventDefault(); this.setActive({ r: 0, c: this.initialCol() }); }
            return;
        }
        var move = null;
        if (e.altKey && e.key === 'ArrowDown') { e.preventDefault(); this.openEditor(a, null, true); return; }
        switch (e.key) {
            case 'ArrowDown':
                if (!ctrl && !e.shiftKey && a.r === nr - 1 && this.page < this.lastPage) { e.preventDefault(); this.goPage(this.page + 1, 0); return; }
                move = { r: ctrl ? nr - 1 : a.r + 1, c: a.c }; break;
            case 'ArrowUp':
                if (!ctrl && !e.shiftKey && a.r === 0 && this.page > 1) { e.preventDefault(); this.goPage(this.page - 1, 'last'); return; }
                move = { r: ctrl ? 0 : a.r - 1, c: a.c }; break;
            case 'ArrowRight': move = { r: a.r, c: ctrl ? nc - 1 : a.c + 1 }; break;
            case 'ArrowLeft': move = { r: a.r, c: ctrl ? 0 : a.c - 1 }; break;
            case 'Home': move = { r: ctrl ? 0 : a.r, c: 0 }; break;
            case 'End': move = { r: ctrl ? nr - 1 : a.r, c: nc - 1 }; break;
            case 'PageDown':
                e.preventDefault();
                if (this.page < this.lastPage) this.goPage(ctrl ? this.lastPage : this.page + 1, 0);
                else this.setActive({ r: nr - 1, c: a.c });
                return;
            case 'PageUp':
                e.preventDefault();
                if (this.page > 1) this.goPage(ctrl ? 1 : this.page - 1, 0);
                else this.setActive({ r: 0, c: a.c });
                return;
            case 'Enter': e.preventDefault(); this.setActive({ r: a.r + (e.shiftKey ? -1 : 1), c: a.c }); return;
            case 'Tab': e.preventDefault(); this.setActive({ r: a.r, c: a.c + (e.shiftKey ? -1 : 1) }); return;
            case 'Escape': this.anchor = { r: a.r, c: a.c }; this.syncSelectionFromRange(); this.render(); this.reportSelection(); return;
            case 'F2': e.preventDefault(); this.openEditor(a, null); return;
            case 'F4': e.preventDefault(); this.openEditor(a, null, true); return;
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

    /** Texto del rango seleccionado (filas con saltos de línea, celdas con tabulador) y número de celdas. */
    Grid.prototype.copyText = function () {
        var rng = this.range();
        if (!rng) return null;
        var cols = this.visibleColumns(), lines = [];
        for (var r = rng.r1; r <= rng.r2; r++) {
            var cells = [];
            for (var c = rng.c1; c <= rng.c2; c++) {
                var col = cols[c], v = this.cellValue(this.rows[r], col);
                cells.push(this.isNum(col) ? (v == null ? '' : String(v)) : String(this.display(this.rows[r], col, v) == null ? '' : this.display(this.rows[r], col, v)).replace(/[\t\n]/g, ' '));
            }
            lines.push(cells.join('\t'));
        }
        return { text: lines.join('\n'), n: (rng.r2 - rng.r1 + 1) * (rng.c2 - rng.c1 + 1) };
    };

    /** Copiar celdas (Ctrl+C o menú contextual). Usa el portapapeles del navegador; si no está, el método clásico. */
    Grid.prototype.copyCells = function () {
        var t = this.copyText(), self = this;
        if (!t) { this.status('Elige una celda o un rango para copiar', 'warn'); return; }
        var ok = function () { self.status('Copiado: ' + plural(t.n, 'celda', 'celdas') + ' · pégalas en Excel', 'ok'); };
        var legacy = function () {
            var ta = document.createElement('textarea');
            ta.value = t.text; ta.setAttribute('readonly', ''); ta.style.cssText = 'position:fixed;left:-9999px;top:0;opacity:0';
            document.body.appendChild(ta); ta.select();
            var done = false; try { done = document.execCommand('copy'); } catch (e) {}
            ta.remove();
            try { (self.focusEl || self.table).focus({ preventScroll: true }); } catch (e) {}
            if (done) ok(); else self.status('No se pudo copiar: el navegador bloqueó el portapapeles', 'bad');
        };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(t.text).then(ok, legacy);
        else legacy();
    };

    Grid.prototype.onCopy = function (e) {
        if (e.target.closest && e.target.closest('.sap-grid__editor')) return;
        var t = this.copyText();
        if (!t) return;
        e.clipboardData.setData('text/plain', t.text);
        e.preventDefault();
        this.status('Copiado: ' + plural(t.n, 'celda', 'celdas') + ' · pégalas en Excel', 'ok');
    };

    // ── Editor en celda ────────────────────────────────────────────────────
    (function lupaCss() {
        if (document.getElementById('sap-grid-f4-css')) return;
        var st = document.createElement('style');
        st.id = 'sap-grid-f4-css';
        st.textContent = '.sap-grid__editor.sap-grid__editor--f4{padding-right:22px}' +
            '.sap-grid__lupa{position:absolute;top:2px;right:2px;bottom:2px;width:18px;border:0;border-left:1px solid #e6e8eb;background:#f8f9fa;color:#4b5563;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;z-index:2}' +
            '.sap-grid__lupa:hover{color:#c2410c;background:#fff4ec}' +
            '.sap-grid__lt{position:fixed;inset:0;background:rgba(17,24,39,.35);z-index:1200;display:flex;align-items:center;justify-content:center}' +
            '.sap-grid__lt-dlg{background:#fff;border:1px solid #d1d5db;border-radius:6px;box-shadow:0 12px 40px rgba(0,0,0,.25);width:min(860px,92vw);display:flex;flex-direction:column;max-height:86vh}' +
            '.sap-grid__lt-hd{padding:10px 14px;border-bottom:1px solid #e6e8eb;display:flex;gap:10px;align-items:baseline;font-size:13px}.sap-grid__lt-hd span{color:#6b7280;font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
            '.sap-grid__lt-ta{margin:12px 14px;min-height:320px;flex:1;resize:vertical;font-size:13px;line-height:1.5;font-family:inherit;padding:8px 10px;border:1px solid #cbd5e1;border-radius:4px}' +
            '.sap-grid__lt-ta:focus{outline:2px solid #c2410c33;border-color:#c2410c}' +
            '.sap-grid__lt-ft{padding:10px 14px;border-top:1px solid #e6e8eb;display:flex;gap:8px;align-items:center}.sap-grid__lt-ft small{flex:1;color:#6b7280}' +
            '.sap-grid__lt-btn{border:1px solid #cbd5e1;background:#fff;border-radius:4px;padding:5px 14px;font-size:13px;cursor:pointer}.sap-grid__lt-btn.is-primary{background:#c2410c;border-color:#c2410c;color:#fff}.sap-grid__lt-btn:disabled{opacity:.5;cursor:default}';
        (document.head || document.documentElement).appendChild(st);
    })();

    Grid.prototype.onDblClick = function (e) {
        var rz = e.target.closest('[data-resize]');
        if (rz) { var c = this.col(rz.getAttribute('data-resize')); c.width = c.defaultWidth; this.render(); this.layoutChanged(); return; }
        var cell = this.cellFromEvent(e);
        if (cell) this.openEditor(cell, null);
    };

    Grid.prototype.openEditor = function (cell, initial, help) {
        var col = this.visibleColumns()[cell.c], row = this.rows[cell.r];
        if (!col || !row) return;
        if (!this.cfg.canEdit) { this.status(this.cfg.readonlyMsg || 'Tu rol no puede editar productos.', 'warn'); return; }
        if (!col.editable) { this.status('«' + (col.title || col.label) + '» no se edita en la hoja.' + (col.lockReason ? ' ' + col.lockReason : ''), 'warn'); return; }
        this.commitEditor();
        if (!this.active || this.active.r !== cell.r || this.active.c !== cell.c) this.setActive(cell);
        if (col.longText) { this.openLongEditor(row, col); return; }
        if (col.type === 'multi') { this.openMultiHelp(row, col); return; }
        var tr = this.tbody.querySelector('tr[data-ri="' + cell.r + '"]');
        var td = tr && tr.querySelector('td[data-ci="' + cell.c + '"]');
        if (!td) return;
        var self = this;
        var current = this.cellValue(row, col);
        var input = document.createElement('input');
        input.className = 'sap-grid__editor';
        input.type = 'text';
        input.setAttribute('aria-label', 'Editar ' + (col.title || col.label));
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
        var chg = td.querySelector('.sap-grid__chg');
        if (chg) chg.remove();
        td.appendChild(input);
        td.classList.add('is-editing');
        input.focus();
        if (initial == null) input.select(); else input.setSelectionRange(input.value.length, input.value.length);
        this.editor = { input: input, cell: cell, row: row, col: col };
        var openHelp = null;
        if (col.type === 'enum' && window.SAP && SAP.f4 && SAP.f4.open) {
            // Lupa F4 (capa SAP compartida): misma ayuda de búsqueda que los <select> con lupa. Escribir sigue igual.
            var lupa = document.createElement('button');
            lupa.type = 'button';
            lupa.className = 'sap-grid__lupa';
            lupa.tabIndex = -1;
            lupa.title = 'Ayuda de búsqueda (F4 o Alt+↓)';
            lupa.setAttribute('aria-label', 'Buscar ' + (col.title || col.label) + ' (F4)');
            lupa.innerHTML = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3"/></svg>';
            td.appendChild(lupa);
            input.classList.add('sap-grid__editor--f4');
            this.editor.lupa = lupa;
            openHelp = function () { self.openEnumHelp(); };
            lupa.addEventListener('mousedown', function (ev) { ev.preventDefault(); ev.stopPropagation(); });
            lupa.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); openHelp(); });
        }

        input.addEventListener('keydown', function (ev) {
            if (self.editor && self.editor.f4Open) { ev.preventDefault(); return; } // la ayuda F4 atiende sus teclas
            if (openHelp && (ev.key === 'F4' || (ev.altKey && ev.key === 'ArrowDown'))) { ev.preventDefault(); ev.stopPropagation(); openHelp(); return; }
            if (ev.key === 'Escape') { ev.preventDefault(); self.editor = null; self.render(); self.focusEl.focus(); return; }
            if (ev.key === 'Enter' || ev.key === 'Tab') {
                ev.preventDefault();
                if (!self.commitEditor()) return;
                var next = ev.key === 'Enter' ? { r: cell.r + (ev.shiftKey ? -1 : 1), c: cell.c } : { r: cell.r, c: cell.c + (ev.shiftKey ? -1 : 1) };
                self.focusEl.focus();
                self.setActive(next);
            }
        });
        input.addEventListener('blur', function () { setTimeout(function () { if (self.editor && self.editor.input === input && !self.editor.f4Open) self.commitEditor(true); }, 0); });
        // Columnas de lista (Marca, Categoría, Proveedor, UM, Moneda…): F2 o doble clic abren de una vez el menú
        // seleccionable (ayuda F4). Si empiezan a teclear, se escribe y la lista del navegador sugiere.
        if (openHelp && (help || initial == null)) openHelp();
        else if (help && col.type !== 'enum') this.status('«' + (col.title || col.label) + '» no tiene ayuda de búsqueda: escribe el valor', 'info');
    };

    /** Editor grande para texto largo (Descripción completa): trae el texto completo, se edita en un área amplia y
     *  queda como cambio pendiente de la hoja (Guardar / Descartar / Deshacer igual que cualquier celda). */
    Grid.prototype.openLongEditor = function (row, col) {
        var self = this, label = col.title || col.label, k = row.id + '|' + col.key;
        var pending = this.edits[k];
        var box = document.createElement('div');
        box.className = 'sap-grid__lt';
        box.innerHTML = '<div class="sap-grid__lt-dlg" role="dialog" aria-modal="true" aria-label="' + esc(label) + '">' +
            '<div class="sap-grid__lt-hd"><b>' + esc(label) + '</b><span>' + esc(row.sku || '') + (row.name ? ' · ' + esc(row.name) : '') + '</span></div>' +
            '<textarea class="sap-grid__lt-ta" spellcheck="true" placeholder="Cargando…" disabled></textarea>' +
            '<div class="sap-grid__lt-ft"><small>Acepta HTML. Ctrl+Enter aplica · Esc cancela. Se guarda con «Guardar».</small>' +
            '<button type="button" class="sap-grid__lt-btn" data-lt-cancel>Cancelar</button>' +
            '<button type="button" class="sap-grid__lt-btn is-primary" data-lt-ok disabled>Aplicar</button></div></div>';
        document.body.appendChild(box);
        var ta = box.querySelector('textarea'), ok = box.querySelector('[data-lt-ok]'), full = null;
        var close = function () { box.remove(); document.removeEventListener('keydown', onKey, true); try { self.focusEl.focus({ preventScroll: true }); } catch (e) {} };
        var apply = function () {
            if (full === null) return;
            var v = ta.value;
            close();
            if (v === full && !pending) return;
            // El valor original de la fila es un resumen: se guarda el texto completo como «orig» para que
            // Descartar/Deshacer y la comparación de cambios trabajen con el texto real.
            if (!self.edits[k]) row[col.key] = full;
            if (self.setEdit(row, col, v)) self.status((row.sku || '') + ' · ' + label + ' editada (sin guardar)', 'ok');
            else self.render();
        };
        var onKey = function (ev) {
            if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); close(); }
            else if (ev.key === 'Enter' && (ev.ctrlKey || ev.metaKey)) { ev.preventDefault(); ev.stopPropagation(); apply(); }
        };
        document.addEventListener('keydown', onKey, true);
        box.addEventListener('mousedown', function (ev) { if (ev.target === box) close(); });
        box.querySelector('[data-lt-cancel]').addEventListener('click', close);
        ok.addEventListener('click', apply);
        var ready = function (text) {
            if (full === null) full = text == null ? '' : String(text);
            ta.value = pending ? String(pending.value == null ? '' : pending.value) : full;
            ta.disabled = false; ok.disabled = false; ta.placeholder = '';
            ta.focus(); ta.setSelectionRange(0, 0); ta.scrollTop = 0;
        };
        if (pending) { full = String(pending.orig == null ? '' : pending.orig); ready(full); return; }
        if (!this.cfg.cellTextUrl) { ready(row[col.key]); return; }
        fetch(this.cfg.cellTextUrl + '?id=' + encodeURIComponent(row.id) + '&key=' + encodeURIComponent(col.key), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) { ready(d.value); })
            .catch(function () { close(); self.status('No se pudo cargar el texto completo de «' + label + '»', 'bad'); });
    };

    /** Ayuda de búsqueda F4 (SAP.f4.open con lista fija) para el editor abierto de una columna de lista. */
    Grid.prototype.openEnumHelp = function () {
        var self = this, ed = this.editor;
        if (!ed || ed.col.type !== 'enum' || !(window.SAP && SAP.f4 && SAP.f4.open)) return;
        var col = ed.col, label = col.title || col.label;
        var opts = (col.options || []).filter(function (o) { return !o.inactive; });
        var typed = this.parse(col, ed.input.value);
        var cur = typed.ok && typed.value != null ? typed.value : this.cellValue(ed.row, col);
        var sel = [];
        var rows = opts.map(function (o, i) { if (String(o.value) === String(cur)) sel.push('\u0001' + i); return { id: '\u0001' + i, value: o.value, label: o.label, code: o.code || '' }; });
        var hasCode = opts.some(function (o) { return o.code; });
        var cols = hasCode ? [{ key: 'code', label: 'Código', width: '90px' }, { key: 'label', label: label }] : [{ key: 'label', label: label }];
        ed.f4Open = true;
        var done = function () { if (self.editor === ed) { ed.f4Open = false; try { ed.input.focus(); } catch (e) {} } };
        SAP.f4.open({
            title: 'Seleccionar ' + label.charAt(0).toLowerCase() + label.slice(1),
            data: { columns: cols, rows: rows, meta: { noun: ['opción', 'opciones'], placeholder: 'Buscar en ' + label.toLowerCase() + '…' } },
            selected: sel,
            clearLabel: col.required ? null : 'Dejar vacío',
            onClear: col.required ? null : function () { if (self.editor !== ed) return; ed.f4Open = false; ed.input.value = ''; self.commitEditor(); self.focusEl.focus(); },
            onSelect: function (picked) {
                var r = picked && picked[0];
                if (!r || self.editor !== ed) return;
                var o = opts[parseInt(String(r.id).slice(1), 10)];
                if (!o) return;
                ed.f4Open = false;
                ed.input.value = o.label;
                if (self.commitEditor()) self.focusEl.focus();
            },
            onClose: done
        });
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
        var before = this.cellValue(ed.row, ed.col);
        if (this.setEdit(ed.row, ed.col, res.value)) {
            this.status(ed.row.sku + ' · ' + (ed.col.title || ed.col.label) + ': ' + (this.display(ed.row, ed.col, before) || '(vacío)') + ' → ' + (this.display(ed.row, ed.col, res.value) || '(vacío)') + ' (sin guardar)', 'ok');
        } else {
            this.render();
        }
        return true;
    };

    // ── Columnas ───────────────────────────────────────────────────────────
    Grid.prototype.startResize = function (e, key) {
        e.preventDefault();
        var self = this, col = this.col(key), x0 = e.clientX, w0 = this.width(col);
        var move = function (ev) {
            col.width = Math.max(36, Math.min(600, Math.round(w0 + ev.clientX - x0)));
            var idx = self.visibleColumns().indexOf(col);
            var colEl = self.table.querySelectorAll('colgroup col')[idx + 1];
            if (colEl) colEl.style.width = col.width + 'px';
        };
        var up = function () {
            document.removeEventListener('mousemove', move);
            document.removeEventListener('mouseup', up);
            self.render();
            self.layoutChanged();
            self.status('Ancho de «' + (col.title || col.label) + '»: ' + col.width + ' px · guárdalo con «Guardar layout como variante»', 'info');
        };
        document.addEventListener('mousemove', move);
        document.addEventListener('mouseup', up);
    };

    Grid.prototype.layoutChanged = function () { if (this.cfg.onLayoutChange) this.cfg.onLayoutChange(); };

    Grid.prototype.layoutSnapshot = function () {
        var self = this;
        return {
            columns: this.allColumns.map(function (c) { return { key: c.key, visible: !!c.visible, width: self.width(c) }; }),
            sort: this.sort ? { col: this.sort.col, dir: this.sort.dir } : { col: '', dir: 'asc' },
            filters: Object.assign({}, this.filters || {}),
            sums: (this.sums || []).slice(),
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
                c.width = lc.width ? Math.max(36, Math.min(600, +lc.width)) : c.defaultWidth;
                ordered.push(c);
                delete byKey[lc.key];
            });
            // columnas nuevas que el layout no conocía: al final, con su visibilidad por defecto
            Object.keys(byKey).forEach(function (k) { byKey[k].visible = self.defaultVisible[k] !== false; ordered.push(byKey[k]); });
            // las claves fijas siempre primero
            ordered.sort(function (a, b) { return (b.frozen ? 1 : 0) - (a.frozen ? 1 : 0); });
            this.allColumns = ordered;
        }
        this.sort = cfg.sort ? { col: cfg.sort.col || '', dir: cfg.sort.dir || 'asc' } : { col: '', dir: 'asc' };
        var filters = {};
        Object.keys(cfg.filters || {}).forEach(function (k) { if (self.col(k)) filters[k] = cfg.filters[k]; });
        this.filters = filters;
        // Σ: lista de columnas; las variantes viejas guardaban true/false.
        if (Array.isArray(cfg.sums)) this.sums = cfg.sums.filter(function (k) { var c = self.col(k); return c && c.sum; });
        else if (cfg.sums === true) this.sums = this.allColumns.filter(function (c) { return c.sum && c.key !== 'inventory_value'; }).map(function (c) { return c.key; });
        else this.sums = [];
        this.subtotals = !!cfg.subtotals;
        // «Por defecto» de Mostrar (18 dic 2026): si el usuario fijó sus filas, ganan sobre las que traiga la variante.
        var pin = SAP._perPinned ? SAP._perPinned() : null;
        if (pin !== null && pin !== undefined) this.perPage = pin === 'all' ? 'all' : parseInt(pin, 10);
        else if (cfg.perPage) this.perPage = cfg.perPage;
        if (pin !== null && pin !== undefined && SAP._perSync) SAP._perSync(this.perPage);
        this.page = 1;
        this.pendingActive = { r: 0 };
        if (this.cfg.onFiltersChange) this.cfg.onFiltersChange(this.filters);
        if (!noLoad) return this.load();
        this.render();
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

    /** Σ Total de la columna activa (Existencia, Precio, Costo, Valor inv.): clic de nuevo lo quita. */
    Grid.prototype.toggleSum = function () {
        var c = this.activeColumn();
        if (!c || !c.sum) { this.status('Σ Total: primero elige una celda de Existencia, Precio o Costo', 'warn'); return false; }
        var i = this.sums.indexOf(c.key);
        if (i >= 0) { this.sums.splice(i, 1); this.status('Se quitó el total de ' + (c.title || c.label), 'info'); }
        else {
            this.sums.push(c.key);
            var t = this.serverTotals[c.key];
            this.status('Total de ' + (c.title || c.label) + (this.lastPage > 1 ? ' (del total)' : '') + (t !== undefined ? ': ' + this.display(null, c, t) : ''), 'info');
        }
        this.render(); this.layoutChanged();
        return true;
    };
    Grid.prototype.toggleSubtotals = function () {
        this.subtotals = !this.subtotals;
        if (this.subtotals && !this.sums.length && this.col('stock')) this.sums = ['stock'];
        this.status(this.subtotals ? 'Subtotales por categoría' : 'Sin subtotales', 'info');
        this.page = 1;
        this.pendingActive = { r: 0 };
        this.layoutChanged();
        return this.load();
    };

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
        var self = this, cols = this.visibleColumns().filter(function (c) { return c.type !== 'fav'; });
        var q = function (s) { s = String(s == null ? '' : s); return /[",\n;]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; };
        var lines = [cols.map(function (c) { return q(c.title || c.label); }).join(',')];
        this.rows.forEach(function (r) {
            lines.push(cols.map(function (c) {
                var v = self.cellValue(r, c);
                return q(self.isNum(c) ? (v == null ? '' : v) : self.display(r, c, v));
            }).join(','));
        });
        return '﻿' + lines.join('\r\n');
    };

    Grid.prototype.status = function (msg, tone) {
        if (this.cfg.onStatus) this.cfg.onStatus(msg, tone);
        else if (SAP.status) SAP.status(msg, tone);
    };

    /**
     * «Vista por defecto» en «Elegir columnas y layout» (18 dic 2026): una casilla junto al selector de Layout que marca
     * la variante elegida como la que abre siempre esta hoja (sap_grid_layouts.is_default, por usuario y por hoja).
     * Con «Estándar» (o la primera variante de fábrica) marcada, se quita la predeterminada y la hoja abre en su layout base.
     * opts: { layouts: () => arreglo de variantes guardadas {id, name, is_default}, url: id => URL PUT de esa variante }.
     */
    SAP.layoutDefault = function (sel, opts) {
        if (!sel || !opts || sel.__sapLayDef) return;
        sel.__sapLayDef = true;
        var host = sel.closest("label") || sel;
        var box = document.createElement("label");
        box.className = "pl-chk sap-laydef";
        box.style.cssText = "font-size:12.5px;font-weight:600;color:#374151;white-space:nowrap";
        box.innerHTML = "<input type=\"checkbox\" data-c-default> Vista por defecto";
        host.insertAdjacentElement("afterend", box);
        var chk = box.querySelector("input");
        var busy = false;
        function saved() { return (opts.layouts() || []).filter(function (l) { return l && /^\d+$/.test(String(l.id)); }); }
        function cur() { var v = String(sel.value || ""); return saved().filter(function (l) { return String(l.id) === v; })[0] || null; }
        function isBase() { var first = sel.options[0]; return !cur() && (!first || String(sel.value || "") === String(first.value)); }
        function relabel() {
            var byId = {};
            saved().forEach(function (l) { byId[String(l.id)] = l; });
            Array.prototype.forEach.call(sel.options, function (o) {
                var l = byId[o.value];
                if (!l) return;
                var t = o.textContent.replace(/ \(predeterminada\)$/, "");
                o.textContent = t + (l.is_default ? " (predeterminada)" : "");
            });
        }
        function sync() {
            var c = cur(), anyDef = saved().some(function (l) { return l.is_default; });
            chk.checked = c ? !!c.is_default : (isBase() && !anyDef);
            chk.disabled = busy || (!c && !isBase());
            box.title = chk.disabled && !busy ? "Guarda esta vista como variante para poder hacerla la vista por defecto"
                : "Al abrir esta hoja, aparece siempre con este layout";
        }
        sel.addEventListener("change", function () { setTimeout(sync, 0); });
        new MutationObserver(function () { setTimeout(sync, 0); }).observe(sel, { childList: true });
        chk.addEventListener("change", function () {
            var c = cur(), want = chk.checked;
            var target = c ? c : (want ? saved().filter(function (l) { return l.is_default; })[0] : null);
            if (!c && !want) { sync(); return; }
            if (!target) { sync(); return; }
            var body = c ? { is_default: want } : { is_default: false };
            busy = true; sync();
            SAP.fetchJson(opts.url(target.id), { method: "PUT", body: body }).then(function (res) {
                busy = false;
                if (!res || !res.ok) { sync(); if (SAP.status) SAP.status("No se pudo cambiar la vista por defecto", "bad"); return; }
                saved().forEach(function (l) { l.is_default = c ? (want && String(l.id) === String(c.id)) : false; });
                relabel(); sync();
                var name = c ? c.name : ((sel.options[sel.selectedIndex] || {}).textContent || "Estándar");
                if (SAP.status) SAP.status(want ? "«" + name + "» queda como tu vista por defecto de esta hoja" : "Se quitó la vista por defecto de esta hoja", "ok");
            });
        });
        sync();
    };

    /**
     * «Por defecto» junto a «Mostrar:» (18 dic 2026): guarda las filas por página elegidas como las de siempre de esta
     * hoja, por usuario (user_preferences «grid.perpage.<hoja>», ver App\\Support\\SapGridPrefs). Desmarcar vuelve a
     * las de fábrica. cfg: { perPageDefault, perPageSaved, perPageFactory, perPagePrefUrl } del config de la hoja.
     */
    SAP.perPageDefault = function (sel, cfg) {
        if (!sel || !cfg || !cfg.perPagePrefUrl || sel.__sapPerDef) return;
        sel.__sapPerDef = true;
        var saved = cfg.perPageSaved === undefined ? null : cfg.perPageSaved;
        var factory = cfg.perPageFactory || 20;
        function ensure(v) {
            v = String(v);
            if (v === "all" || !/^\d+$/.test(v) || sel.querySelector("option[value=\"" + v + "\"]")) return;
            var o = document.createElement("option"); o.value = v; o.textContent = v;
            var before = Array.prototype.filter.call(sel.options, function (x) { return /^\d+$/.test(x.value) && +x.value > +v; })[0] || sel.querySelector("option[value=\"all\"]");
            sel.insertBefore(o, before || null);
        }
        if (saved !== null) { ensure(saved); if (sel.value !== String(saved) && !sel.__sapPerTouched) sel.value = String(saved); }
        SAP._perPinned = function () { return saved; };
        SAP._perSync = function (v) { ensure(v); sel.value = String(v); };
        var busy = false, pendingOther = false;
        function effective() { return String(saved !== null ? saved : factory); }
        function txtOf(v) { return v === "all" ? "todas las filas" : v + " filas"; }
        function current() { var v = String(sel.value || ""); return v === "all" || /^\d+$/.test(v) ? v : ""; }
        function save(value) {
            if (busy) return;
            busy = true;
            SAP.fetchJson(cfg.perPagePrefUrl, { method: "PUT", body: { per_page: value } }).then(function (res) {
                busy = false;
                if (!res || !res.ok) { if (SAP.status) SAP.status((res && res.data && res.data.message) || "No se pudo guardar las filas por defecto", "bad"); return; }
                saved = value;
                cfg.perPageSaved = value;
                cfg.perPageDefault = value === null ? factory : value;
                if (SAP.status) SAP.status(value === null ? "Esta hoja vuelve a abrir con " + factory + " filas" : "Esta hoja abrirá siempre con " + txtOf(String(value)), "ok");
            });
        }
        // «Otro…»: la casilla marcada guarda el número que se escriba después.
        sel.addEventListener("change", function () {
            if (!pendingOther) return;
            setTimeout(function () { var v = current(); if (v === "") return; pendingOther = false; if (v !== effective() || saved === null) save(v === "all" ? "all" : parseInt(v, 10)); }, 0);
        });
        // La casilla vive en el pie de la ventana «Seleccionar mostrar» (lupa F4), junto a Cancelar / Seleccionar.
        sel.__sapF4Foot = function () {
            var box = document.createElement("label");
            box.className = "sap-perdef";
            box.style.cssText = "display:inline-flex;align-items:center;gap:6px;font:600 12.5px Inter,sans-serif;color:#374151;white-space:nowrap;cursor:pointer;margin-right:auto";
            var isDef = current() !== "" && current() === effective();
            box.innerHTML = "<input type=\"checkbox\" data-per-default" + (isDef && saved !== null ? " checked" : "") + " style=\"width:15px;height:15px;accent-color:#f26722;cursor:pointer\"> Por defecto" +
                "<span style=\"font-weight:500;color:#6b7280\">· esta hoja abre con " + txtOf(effective()) + "</span>";
            box.title = "Marca y elige: esta hoja abrirá siempre con esas filas (solo para ti). Desmarca y elige la misma para volver a " + factory + ".";
            var chk = box.querySelector("input");
            return {
                el: box,
                onSelect: function (value) {
                    var v = String(value);
                    if (chk.checked) {
                        if (v === "other") { pendingOther = true; return; }
                        if (v !== "all" && !/^\d+$/.test(v)) return;
                        if (saved === null || v !== String(saved)) save(v === "all" ? "all" : parseInt(v, 10));
                    } else if (saved !== null && v === String(saved)) {
                        save(null);
                    }
                }
            };
        };
    };

    SAP.Grid = Grid;
})();
