/*
 * Tareas v2 — Vista general (VentasCRM-tasks.dc.html): Lista (hoja ALV, SAP.Grid) y Tablero por estado
 * (tasks-board.js), chips rápidos con conteo, búsqueda y «Más filtros», acciones en lote (Completar,
 * Reasignar, Posponer, Cambiar prioridad, Eliminar con Deshacer), menú de fila, layouts guardados
 * (sap_grid_layouts, grid=tasks-v2) y panel «Exportar tareas» (Ctrl+Shift+E).
 * Datos: GET tasks-v2.data (filtros, orden y paginación del servidor). Acciones: POST tasks-v2.bulk.
 * Usa window.TasksDelete.open (tasks-delete.js de la ficha) para eliminar una sola tarea si está cargado.
 * Expone window.SAP_LIST = { grid, reload(), selectedIds(), clearSelection() }.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-tasks-list]');
    if (!root || !window.SAP || !SAP.Grid) return;
    var cfg = JSON.parse(root.querySelector('[data-tasks-config]').textContent);
    var U = cfg.urls;
    var GRID = cfg.gridKey || 'tasks-v2';
    var QKEYS = ['view', 'q', 'est', 'pr', 'owner', 'ori', 'relT'];
    var FKEYS = ['est', 'pr', 'owner', 'ori', 'relT'];

    // ── Utilidades ─────────────────────────────────────────────────────────
    var $ = function (s, c) { return (c || root).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function fetchJson(url, opts) { return SAP.fetchJson(url, opts); }
    var intf = new Intl.NumberFormat('es-MX');
    function plural(n, one, many) { return intf.format(n) + ' ' + (n === 1 ? one : many); }
    function svg(d, size, sw) { return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>'; }
    function tpl(u, id) { return u ? u.replace('__ID__', id) : null; }
    function go(url) { if (!url) return; if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }
    function withQuery(url, q) {
        var qs = Object.keys(q || {}).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(q[k]); }).join('&');
        return qs ? url + (url.indexOf('?') >= 0 ? '&' : '?') + qs : url;
    }
    var I = {
        x: 'M18 6 6 18M6 6l12 12', up: 'm18 15-6-6-6 6', down: 'm6 9 6 6 6-6',
        empty: 'm13.5 8.5-5 5M8.5 8.5l5 5M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        reassign: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM19 8v6M22 11h-6',
        postpone: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2'
    };

    var TONES = {
        ok: ['#15803d', '#e6f4ea', '#16a34a'], bad: ['#b91c1c', '#fde8e8', '#dc2626'], warn: ['#a16207', '#fef3c7', '#f59e0b'],
        info: ['#1d4ed8', '#e8effd', '#2563eb'], neu: ['#4b5563', '#f0f1f3', '#9ca3af'], brand: ['#c2410c', '#ffedd5', '#f97316']
    };
    var ST_TONE = { open: 'info', pending: 'warn', in_progress: 'brand', in_review: 'info', closed: 'ok' };
    var PR_TONE = { alta: 'bad', media: 'warn', baja: 'neu' };
    function pill(text, tone, dot) {
        var t = TONES[tone] || TONES.neu;
        return '<span class="tl-pill" style="color:' + t[0] + ';background:' + t[1] + '">' + (dot ? '<span class="tl-pill__dot" style="background:' + t[2] + '"></span>' : '') + esc(text) + '</span>';
    }
    var VIEWS = {};
    (cfg.views || []).forEach(function (v) { VIEWS[v.key] = v; });
    var FIELDS = cfg.filters || [];
    function field(k) { return FIELDS.filter(function (f) { return f.key === k; })[0] || null; }
    function optLabel(f, v) { var o = (f.options || []).filter(function (x) { return String(x.value) === String(v); })[0]; return o ? o.label : v; }

    var S = { mode: cfg.initialMode === 'tablero' ? 'tablero' : 'lista', boardSel: {}, boardRows: [], boardSeq: 0, counts: null };

    // ── Hoja (SAP.Grid) ────────────────────────────────────────────────────
    var grid = new SAP.Grid($('[data-grid]'), {
        columns: cfg.columns,
        dataUrl: U.data,
        perPage: cfg.perPageDefault,
        canEdit: false,
        initialActiveKey: 'title',
        query: Object.assign({ view: 'todas' }, cfg.initialQuery || {}),
        onLink: function (row) { openTask(row); },
        onStatus: function (m, t) { status(gridText(m), t); },
        onData: function (d) { renderFooter(d); renderCounts(d.counts); syncUrl(); },
        onCheck: function (ids) { if (S.mode === 'lista') renderBulk(ids); renderToolTips(); },
        onSelectionInfo: function (txt) { $('[data-sel-info]').textContent = gridText(txt); renderToolTips(); },
        onFiltersChange: function () { renderChips(); },
        onLayoutChange: function () { markVariantDirty(); },
        onContextMenu: function (row, x, y) { openRowMenu(row, { x: x, y: y }); },
        emptyHtml: emptyHtml
    });
    grid.table.setAttribute('aria-label', 'Hoja de tareas: flechas para moverte, Shift para seleccionar un rango, Enter o doble clic abre la ficha');

    /** El motor nació en Productos: sus mensajes se traducen al vocabulario de Tareas. */
    function gridText(m) {
        return String(m || '')
            .replace('Tu rol no puede editar productos.', 'La hoja es de solo lectura: doble clic o Enter abre la ficha de la tarea.')
            .replace(/ no se edita en la hoja\./, ' se cambia en la ficha (doble clic).')
            .replace(/No se pudieron cargar los productos/g, 'No se pudieron cargar las tareas')
            .replace(/productos/g, 'tareas').replace(/producto/g, 'tarea');
    }

    // Doble clic abre la ficha (la hoja no edita en celda).
    grid.onDblClick = function (e) {
        if (e.target.closest('[data-resize]')) return SAP.Grid.prototype.onDblClick.call(this, e);
        var cell = this.cellFromEvent(e);
        var row = cell && this.rows[cell.r];
        if (row) openTask(row);
    };
    var baseRender = grid.render;
    grid.render = function () { baseRender.apply(this, arguments); decorate(); };

    /** Celdas del diseño: estado y prioridad como píldora, relacionado con liga, origen con distintivo, vence en color. */
    function decorate() {
        var cols = grid.visibleColumns();
        $$('tr[data-ri]', grid.tbody).forEach(function (tr) {
            var row = grid.rows[+tr.getAttribute('data-ri')];
            if (!row) return;
            tr.classList.toggle('tl-row--deleted', !!row.deleted);
            $$('td[data-ci]', tr).forEach(function (td) {
                var c = cols[+td.getAttribute('data-ci')];
                if (!c) return;
                td.classList.add('tl-c-' + c.key);
                var sp = td.querySelector('span') || td;
                switch (c.key) {
                    case 'status': sp.innerHTML = pill(row.status_label, ST_TONE[row.status], true); break;
                    case 'priority': if (row.priority) sp.innerHTML = pill(row.priority_label, PR_TONE[row.priority], false); break;
                    case 'title':
                        if (row.deleted) { sp.innerHTML = '<span>' + esc(row.title) + '</span><span class="tl-del">' + esc(row.deleted_label) + '</span>'; td.title = row.title + ' · ' + row.deleted_label; }
                        else td.title = row.title;
                        break;
                    case 'related_text':
                        if (row.related && row.related.url && row.related_text) sp.innerHTML = '<a class="tl-rel" href="' + esc(row.related.url) + '" tabindex="-1" data-rel-link="' + row.id + '">' + esc(row.related_text) + '</a>';
                        if (row.related_text) td.title = row.related_text + (row.related && row.related.sub ? ' · ' + row.related.sub : '');
                        break;
                    case 'origin_label':
                        if (row.origin_key !== 'manual') sp.innerHTML = '<span class="tl-ori' + (row.origin_key === 'correo' ? ' tl-ori--correo' : '') + '">' + (row.origin_key === 'correo' ? 'Correo' : 'Auto') + '</span>' + esc(row.origin_key === 'correo' ? 'N8N' : row.origin_label.replace(/^Automatización · /, ''));
                        td.title = row.origin_label;
                        break;
                    case 'owner_label': td.classList.toggle('is-none', !row.owner); break;
                    case 'due_text':
                        td.classList.add(row.due_state === 'overdue' ? 'tl-due--bad' : (row.due_state === 'today' ? 'tl-due--warn' : (row.due_state === 'closed' ? 'tl-due--closed' : 'tl-due')));
                        if (!row.due_text) sp.textContent = '—';
                        break;
                }
            });
        });
    }
    // Clic en la liga de «Relacionado con» abre el registro (no selecciona la celda).
    grid.scroll.addEventListener('click', function (e) {
        var a = e.target.closest('[data-rel-link]');
        if (!a || e.ctrlKey || e.metaKey || e.button !== 0) return;
        e.preventDefault();
        go(a.getAttribute('href'));
    });

    window.SAP_LIST = {
        grid: grid,
        reload: function () { return reload(); },
        selectedIds: function () { return targetIds(); },
        clearSelection: function () { clearSel(); }
    };

    // ── Abrir ficha, registro relacionado ──────────────────────────────────
    function showUrl(id, q) { return withQuery(tpl(U.show, id), q || {}); }
    function openTask(row, mode) {
        if (!row) return;
        if (mode === 'editar' && !row.deleted) go(tpl(U.edit, row.id));
        else go(showUrl(row.id));
    }
    /** Copiar (Ctrl+D): «Nueva tarea» con los datos de la fila (título + « (copia)», estado Abierto). */
    function copyTask(row) {
        if (!row) { status('Copiar: selecciona una sola tarea', 'warn'); return; }
        go(withQuery(U.create, { copy: row.id }));
    }
    function openRelated(row) {
        if (!row) return;
        if (row.related && row.related.url) go(row.related.url);
        else status(row.related_text ? '«' + row.related_text + '» no tiene liga: es un registro borrado o una referencia libre.' : 'La tarea ' + row.folio + ' no está relacionada con ningún registro.', 'warn');
    }

    // ── Selección (hoja o tablero) ─────────────────────────────────────────
    function rowById(id) {
        var r = grid.rowById(id);
        if (r) return r;
        for (var i = 0; i < S.boardRows.length; i++) if (S.boardRows[i].id === id) return S.boardRows[i];
        return null;
    }
    function selectedIds() {
        if (S.mode === 'tablero') return Object.keys(S.boardSel).map(Number);
        return grid.checkedIds();
    }
    /** Filas sobre las que actúa la barra: las seleccionadas o la activa. */
    function targetIds() {
        var ids = selectedIds();
        if (!ids.length && S.mode === 'lista' && grid.activeRow()) ids = [grid.activeRow().id];
        return ids;
    }
    function targetRows() { return targetIds().map(rowById).filter(Boolean); }
    function curRow() { var t = targetIds(); return t.length === 1 ? rowById(t[0]) : null; }
    function clearSel() {
        S.boardSel = {};
        if (S.mode === 'tablero') { if (board) board.render(); if (SAP.selection) SAP.selection.set([]); renderBulk([]); }
        else grid.setChecked([]);
    }

    // ── Chips, búsqueda y «Más filtros» ────────────────────────────────────
    function setQuery(patch) {
        var p = grid.setQuery(patch);
        if (S.mode === 'tablero') loadBoard();
        syncFilterUi();
        markVariantDirty();
        return p;
    }
    function renderCounts(counts) {
        if (!counts) return;
        S.counts = counts;
        Object.keys(counts).forEach(function (k) { var n = $('[data-view-n="' + k + '"]'); if (n) n.textContent = intf.format(counts[k]); });
    }
    function syncFilterUi() {
        var q = grid.query;
        var view = q.view || 'todas';
        $$('[data-view]').forEach(function (b) { b.setAttribute('aria-checked', b.getAttribute('data-view') === view ? 'true' : 'false'); });
        var qi = $('[data-q]');
        if (document.activeElement !== qi) qi.value = q.q || '';
        var n = 0;
        FKEYS.forEach(function (k) { var s = $('[data-fl="' + k + '"]'); if (s) s.value = q[k] || ''; if (q[k]) n++; });
        var advN = $('[data-adv-n]');
        advN.hidden = !n; advN.textContent = n;
        $('[data-clear-all]').hidden = !(n || q.q);
        $('[data-list-title]').textContent = view === 'todas' ? 'Todas las tareas' : (VIEWS[view] ? VIEWS[view].name : 'Tareas');
        renderChips();
        var fb = alvBtn('filter'); if (fb) fb.setAttribute('aria-pressed', n || !$('[data-adv]').hidden ? 'true' : 'false');
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-view]');
        if (!b) return;
        var v = b.getAttribute('data-view');
        clearSel();
        setQuery({ view: v }).then(function () {
            status((VIEWS[v] ? VIEWS[v].name : v) + ': ' + plural(grid.total, 'tarea', 'tareas'), grid.total ? 'info' : 'warn');
        });
    });
    var qTimer = null;
    $('[data-q]').addEventListener('input', function () {
        var v = this.value.trim();
        clearTimeout(qTimer);
        qTimer = setTimeout(function () { setQuery({ q: v || null }); }, 300);
    });
    $('[data-q]').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); clearTimeout(qTimer); setQuery({ q: this.value.trim() || null }); }
        if (e.key === 'Escape' && this.value) { e.preventDefault(); this.value = ''; clearTimeout(qTimer); setQuery({ q: null }); }
    });
    $$('[data-fl]').forEach(function (s) {
        s.addEventListener('change', function () {
            var patch = {}; patch[s.getAttribute('data-fl')] = s.value || null;
            setQuery(patch).then(function () { status('Filtro aplicado: ' + plural(grid.total, 'tarea', 'tareas'), grid.total ? 'ok' : 'warn'); });
        });
    });
    function toggleAdv(force) {
        var adv = $('[data-adv]');
        var open = force !== undefined ? force : adv.hidden;
        adv.hidden = !open;
        $('[data-adv-toggle]').setAttribute('aria-expanded', open ? 'true' : 'false');
        syncFilterUi();
        if (open) { var f = adv.querySelector('select'); if (f) f.focus(); }
    }
    $('[data-adv-toggle]').addEventListener('click', function () { toggleAdv(); });
    function clearFilters() {
        var patch = { q: null };
        FKEYS.forEach(function (k) { patch[k] = null; });
        $('[data-q]').value = '';
        setQuery(patch).then(function () { status('Se quitaron los filtros', 'info'); });
    }
    /** Restablecer (estado vacío): chip «Todas» y sin filtros ni búsqueda. */
    function resetView() {
        var patch = { q: null, view: 'todas' };
        FKEYS.forEach(function (k) { patch[k] = null; });
        $('[data-q]').value = '';
        clearSel();
        setQuery(patch).then(function () { status('Vista restablecida: Todas · ' + plural(grid.total, 'tarea', 'tareas'), 'info'); });
    }
    $('[data-clear-all]').addEventListener('click', clearFilters);
    $('[data-clear-adv]').addEventListener('click', clearFilters);

    var XS = svg(I.x, 11, 2.4);
    function renderChips() {
        var box = $('[data-chips]');
        var chips = [];
        if (grid.query.q) chips.push(['q', 'Buscar contiene «' + grid.query.q + '»']);
        FKEYS.forEach(function (k) { var f = field(k); if (grid.query[k] && f) chips.push([k, f.label + ': ' + optLabel(f, grid.query[k])]); });
        if (!chips.length) { box.hidden = true; box.innerHTML = ''; return; }
        box.hidden = false;
        box.innerHTML = '<span class="pl-chips__l">Filtros:</span>' + chips.map(function (c) {
            return '<span class="pl-chip">' + esc(c[1]) + '<button type="button" data-chip-remove="' + esc(c[0]) + '" aria-label="Quitar filtro ' + esc(c[1]) + '">' + XS + '</button></span>';
        }).join('') + '<button type="button" class="pl-crumb pl-chips__clear" data-alv="clear-all">Quitar todos</button>';
    }
    root.addEventListener('click', function (e) {
        var x = e.target.closest('[data-chip-remove]');
        if (!x) return;
        var patch = {}; patch[x.getAttribute('data-chip-remove')] = null;
        setQuery(patch);
    });

    function emptyHtml() {
        var n = (grid.query.q ? 1 : 0) + FKEYS.filter(function (k) { return grid.query[k]; }).length;
        var v = grid.query.view || 'todas';
        if (!n) {
            var msg = { todas: 'Aún no hay tareas. Créalas con «Crear» o deja que las automatizaciones las generen.', mias: 'No tienes tareas abiertas asignadas.', vencidas: 'Sin tareas vencidas. Todo al día.',
                hoy: 'Nada vence hoy.', semana: 'Nada vence en los próximos 7 días.', sinasignar: 'Todas las tareas abiertas tienen responsable.', completadas: 'Aún no hay tareas completadas.' }[v];
            return esc(msg || 'Sin tareas.');
        }
        return '<div class="pl-noresults"><span class="pl-noresults__ic">' + svg(I.empty, 28, 1.8) + '</span>' +
            '<h3>Sin resultados con estos filtros</h3>' +
            '<p>Ninguna tarea cumple con ' + esc(plural(n, 'filtro activo', 'filtros activos')) + (v !== 'todas' ? ' en «' + esc(VIEWS[v].name) + '»' : '') + '.</p>' +
            '<div class="pl-noresults__btns"><button type="button" class="pl-btn2" data-alv="clear-all">Quitar todos los filtros</button>' +
            '<button type="button" class="pl-btn2" data-alv="reset-view" title="Vuelve a «Todas» sin filtros">Restablecer</button></div></div>';
    }

    // ── Pie, paginación y barra estándar ───────────────────────────────────
    var perSel = $('[data-per-page]');
    if (window.SAP && window.SAP.perPageDefault) window.SAP.perPageDefault(perSel, cfg);
    perSel.addEventListener('change', function () {
        var v = perSel.value === 'all' ? 'all' : parseInt(perSel.value, 10);
        grid.setPerPage(v);
        markVariantDirty();
        status(v === 'all' ? 'Mostrando todas las filas' : 'Mostrando ' + plural(v, 'fila', 'filas') + ' por página', 'info');
    });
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
        $('[data-foot-rows]').textContent = plural(d.total, 'tarea', 'tareas') + (d.last_page > 1 ? ' en total' : '');
        var deleted = (d.rows || []).filter(function (r) { return r.deleted; }).length;
        $('[data-foot-note]').textContent = (d.view === 'todas' ? 'Vista «Todas»: incluye las eliminadas' + (deleted ? ' (' + deleted + ' en esta página)' : '') : 'Vista «' + (VIEWS[d.view] ? VIEWS[d.view].name : d.view) + '»') + ' · actualizado ' + (d.generated_at || '');
        if (S.mode === 'lista' && SAP.stb && SAP.stb.setPositions) {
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

    if (SAP.statusHint) SAP.statusHint('Hoja de tareas · clic en una celda; Shift+clic selecciona un rango; doble clic o Enter abre la ficha; clic derecho, acciones de la fila');
    function syncStatusMeta() {
        var v = grid.query.view || 'todas';
        if (SAP.statusMeta) SAP.statusMeta((S.mode === 'tablero' ? 'Tablero' : 'Hoja') + ' · ' + (VIEWS[v] ? VIEWS[v].name : v) + ' · Variante «' + variantName() + '»' + (variantDirty ? ' (modificada)' : ''));
    }
    function syncUrl() {
        if (!window.history || !history.replaceState) return;
        var p = new URLSearchParams();
        QKEYS.forEach(function (k) { var v = grid.query[k]; if (v !== undefined && v !== null && v !== '' && !(k === 'view' && v === 'todas')) p.set(k, v); });
        if (S.mode === 'tablero') p.set('vista', 'tablero');
        var qs = p.toString();
        var url = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
        if (url !== window.location.pathname + window.location.search + window.location.hash) history.replaceState(history.state, '', url);
    }

    // ── Barra de la hoja (ALV) ─────────────────────────────────────────────
    function alvBtn(id) { return $('[data-alv="' + id + '"]'); }
    function renderToolTips() {
        var col = grid.activeColumn(), row = grid.activeRow();
        var colName = col ? '«' + (col.title || col.label) + '»' : 'la columna activa';
        var setTip = function (id, txt) { var b = alvBtn(id), d = b && b.querySelector('[data-tip-d]'); if (d) d.textContent = txt; };
        setTip('sort-asc', 'Orden ascendente por ' + colName);
        setTip('sort-desc', 'Orden descendente por ' + colName);
        setTip('row-menu', row ? 'Acciones de ' + row.folio + ' · ' + row.title : 'Acciones de la fila activa');
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-alv]');
        if (!b) return;
        var cmd = b.getAttribute('data-alv');
        var col = grid.activeColumn();
        switch (cmd) {
            case 'detail':
                if (!grid.activeRow()) { status('Elige una fila para abrir su ficha.', 'warn'); return; }
                openTask(grid.activeRow()); return;
            case 'sort-asc': case 'sort-desc':
                if (!col || !col.sortable) { status('Elige una celda de la columna que quieres ordenar.', 'warn'); return; }
                grid.sortBy(col.key, cmd === 'sort-asc' ? 'asc' : 'desc'); markVariantDirty(); return;
            case 'filter': toggleAdv(); return;
            case 'columns': openColumnsDialog(); return;
            case 'save-layout': openSaveLayoutDialog(); return;
            case 'excel': exportSheet(); return;
            case 'print': window.print(); return;
            case 'row-menu':
                if (rowMenu && rowMenu.inBar) { closeRowMenu(); return; }
                if (!grid.activeRow()) { status('Elige una fila para ver sus acciones.', 'warn'); return; }
                openRowMenu(grid.activeRow(), null); return;
            case 'clear-all': clearFilters(); return;
            case 'reset-view': resetView(); return;
        }
    });

    // Enter abre la ficha; Mayús+F10 o la tecla de menú abren el menú de la fila.
    grid.focusEl.addEventListener('keydown', function (e) {
        if ((e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) && grid.activeRow()) {
            e.preventDefault();
            var td = grid.tbody.querySelector('tr[data-ri="' + grid.active.r + '"] td[data-ci="' + grid.active.c + '"]');
            var r = td ? td.getBoundingClientRect() : { left: 100, bottom: 100 };
            openRowMenu(grid.activeRow(), { x: r.left, y: r.bottom });
            return;
        }
        if (e.key === 'Enter' && !e.shiftKey && !e.ctrlKey && e.target === grid.table && grid.activeRow()) {
            e.preventDefault(); e.stopImmediatePropagation();
            openTask(grid.activeRow());
        }
        if (e.key === 'F2') { e.preventDefault(); e.stopImmediatePropagation(); if (grid.activeRow()) openTask(grid.activeRow(), 'editar'); }
    }, true);

    // ── Menú de la fila (clic derecho, barra ALV y Tablero) ────────────────
    var rowMenu = null;
    function closeRowMenu() {
        if (!rowMenu) return;
        rowMenu.el.remove(); rowMenu = null;
        document.removeEventListener('mousedown', outsideRowMenu, true);
        var b = alvBtn('row-menu'); if (b) b.setAttribute('aria-pressed', 'false');
    }
    function outsideRowMenu(e) { if (rowMenu && !rowMenu.el.contains(e.target) && !(rowMenu.inBar && alvBtn('row-menu').contains(e.target))) closeRowMenu(); }
    /** Orden del diseño: Completar, Reasignar…, Posponer 1 día, Abrir registro relacionado, Agregar nota. */
    function rowItems(row) {
        if (row.deleted) {
            return [['view', 'Ver ficha'], ['restore', 'Restaurar']];
        }
        var closed = row.status === 'closed';
        return [
            ['complete', 'Completar', closed ? 'Ya está cerrada' : null],
            ['reassign', 'Reasignar…'],
            ['postpone', 'Posponer 1 día', closed ? 'Las cerradas no se posponen' : null],
            ['related', 'Abrir registro relacionado', row.related && row.related.url ? null : 'Sin registro ligado'],
            ['note', 'Agregar nota'],
            ['-'],
            ['view', 'Ver ficha'],
            ['edit', 'Editar'],
            ['delete', 'Eliminar', null, true]
        ];
    }
    function openRowMenu(row, pos) {
        closeRowMenu();
        var el = document.createElement('div');
        el.className = 'pl-menu tl-rowmenu' + (pos ? ' pl-menu--row' : '');
        el.setAttribute('role', 'menu');
        el.setAttribute('aria-label', 'Acciones de ' + row.folio);
        el.innerHTML = rowItems(row).map(function (it) {
            if (it[0] === '-') return '<div class="tl-rowmenu__sep" role="separator"></div>';
            return '<button type="button" role="menuitem" class="pl-mi' + (it[3] ? ' pl-mi--danger' : '') + '" data-rm="' + it[0] + '"' + (it[2] ? ' disabled title="' + esc(it[2]) + '"' : '') + '>' + esc(it[1]) + '</button>';
        }).join('');
        if (pos) {
            document.body.appendChild(el);
            var w = el.offsetWidth, h = el.offsetHeight;
            el.style.left = Math.min(pos.x, window.innerWidth - w - 8) + 'px';
            el.style.top = (pos.y + h > window.innerHeight - 8 ? Math.max(8, pos.y - h) : pos.y) + 'px';
        } else {
            $('[data-rowmenu-wrap]').appendChild(el);
            alvBtn('row-menu').setAttribute('aria-pressed', 'true');
        }
        rowMenu = { el: el, inBar: !pos };
        el.addEventListener('click', function (e) {
            var it = e.target.closest('[data-rm]');
            if (!it || it.disabled) return;
            closeRowMenu();
            switch (it.getAttribute('data-rm')) {
                case 'complete': runBulk('complete', [row.id]); break;
                case 'reassign': reassign([row.id]); break;
                case 'postpone': runBulk('postpone', [row.id], { by: '1d' }); break;
                case 'related': openRelated(row); break;
                case 'note': go(showUrl(row.id, { tab: 'notas' })); break;
                case 'view': openTask(row); break;
                case 'edit': openTask(row, 'editar'); break;
                case 'delete': askDelete([row.id]); break;
                case 'restore': runBulk('restore', [row.id]); break;
            }
        });
        el.addEventListener('keydown', function (e) {
            var items = $$('.pl-mi:not([disabled])', el), i = items.indexOf(document.activeElement);
            if (e.key === 'Escape') { e.preventDefault(); closeRowMenu(); if (S.mode === 'lista') grid.focusEl.focus(); }
            if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
        });
        var first = el.querySelector('.pl-mi:not([disabled])'); if (first) first.focus();
        document.addEventListener('mousedown', outsideRowMenu, true);
    }

    // ── Acciones (lote, menú, barra, Tablero) con «Deshacer» ───────────────
    var UNDO = { complete: 'status', status: 'status', reassign: 'reassign', postpone: 'due', priority: 'priority' };
    function undoAction(fn) { return { actions: [{ label: 'Deshacer', onClick: fn }] }; }
    function reload() {
        var p = grid.reload();
        if (S.mode === 'tablero') loadBoard();
        return p;
    }
    function runBulk(action, ids, extra, opts) {
        opts = opts || {};
        ids = (ids || []).filter(Boolean);
        if (!ids.length) { status('Selecciona al menos una tarea.', 'warn'); return Promise.resolve(null); }
        return fetchJson(U.bulk, { method: 'POST', body: Object.assign({ action: action, ids: ids }, extra || {}) }).then(function (res) {
            var r = res.data || {};
            if (!res.ok) {
                var errs = r.errors;
                status(errs ? errs[Object.keys(errs)[0]][0] : (r.message || 'No se pudo completar la acción.'), 'bad');
                return null;
            }
            var undo = null;
            var prev = r.previous || {};
            var changed = Object.keys(prev).map(Number);
            if (!opts.noUndo) {
                if (action === 'delete' && r.updated) undo = function () { runBulk('restore', ids, {}, { noUndo: true, msg: 'Eliminación deshecha' }); };
                else if (UNDO[action] && changed.length) undo = function () { runBulk(UNDO[action], changed, { values: prev }, { noUndo: true, msg: 'Acción deshecha' }); };
            }
            status(opts.msg || r.message, r.updated ? 'ok' : 'warn', undo ? undoAction(undo) : {});
            if (action === 'delete' || action === 'restore') clearSel();
            reload();
            return r;
        });
    }

    /** Reasignar: F4 de usuarios de la ficha (forma sap-f4); si no está, una lista sencilla. */
    function ownerOptions() { var f = field('owner'); return f ? f.options.filter(function (o) { return o.value !== 'sin'; }) : []; }
    function pickUser(title, cb) {
        if (SAP.f4 && U.f4Users) {
            SAP.f4.open({
                title: title, url: U.f4Users, multi: false, clearLabel: 'Sin asignar',
                onSelect: function (rows) { var u = rows && rows[0]; if (u) cb(+u.id, u.label || u.name); },
                onClear: function () { cb(null, 'Sin asignar'); }
            });
            return;
        }
        var opts = ownerOptions();
        var h = modal({
            labelId: 'tl-ra-t', width: 420, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="tl-ra-t" class="pl-dlg__title">' + esc(title) + '</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>Responsable</span><select data-f4 class="pl-in" data-ra-user autofocus>' +
                '<option value="">Sin asignar</option>' + opts.map(function (o) { return '<option value="' + esc(o.value) + '">' + esc(o.label) + '</option>'; }).join('') +
                '</select></label></div><div class="pl-dlg__foot"><button type="button" class="pl-btn2 pl-btn2--lg" data-dlg-close>Cancelar</button>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-ra-ok>Reasignar</button></div>'
        });
        h.el.querySelector('[data-ra-ok]').addEventListener('click', function () {
            var s = h.el.querySelector('[data-ra-user]');
            h.close();
            cb(s.value ? +s.value : null, s.value ? s.options[s.selectedIndex].text : 'Sin asignar');
        });
    }
    function reassign(ids) {
        ids = liveIds(ids);
        if (!ids.length) { status('Reasignar: selecciona tareas que no estén eliminadas.', 'warn'); return; }
        pickUser(ids.length === 1 ? 'Reasignar ' + (rowById(ids[0]) ? rowById(ids[0]).folio : 'tarea') : 'Reasignar ' + plural(ids.length, 'tarea', 'tareas'), function (uid) {
            runBulk('reassign', ids, { user_id: uid });
        });
    }
    function liveIds(ids) { return (ids || []).filter(function (id) { var r = rowById(id); return !r || !r.deleted; }); }

    /** Eliminar: una sola → diálogo de la ficha (dependencias + Deshacer); varias → confirmación y lote con Deshacer. */
    function askDelete(ids) {
        ids = liveIds(ids);
        if (!ids.length) { status('Eliminar: selecciona tareas que no estén eliminadas.', 'warn'); return; }
        if (ids.length === 1 && window.TasksDelete && window.TasksDelete.open) {
            var r = rowById(ids[0]) || { id: ids[0], folio: '', title: '' };
            window.TasksDelete.open({ id: r.id, folio: r.folio, title: r.title, onDone: function () { clearSel(); reload(); } });
            return;
        }
        var open = ids.map(rowById).filter(function (r) { return r && r.status !== 'closed'; }).length;
        SAP.confirm({
            title: ids.length === 1 ? 'Eliminar tarea' : 'Eliminar ' + plural(ids.length, 'tarea', 'tareas'),
            message: 'Borrado lógico: ' + (ids.length === 1 ? 'la tarea no se destruye, queda' : 'no se destruyen, quedan') + ' en la vista «Todas» como «Eliminada por …» y su historial se conserva.' +
                (open ? ' Si ya están hechas, mejor usa «Completar» en su lugar.' : ''),
            confirmLabel: 'Eliminar', danger: true
        }).then(function (ok) { if (ok) runBulk('delete', ids); });
    }

    // ── Barra de lote ──────────────────────────────────────────────────────
    function renderBulk(ids) {
        var show = ids.length > 1;
        $('[data-bulk]').hidden = !show;
        $('[data-bulk-n]').textContent = plural(ids.length, 'seleccionada', 'seleccionadas');
    }
    $('[data-bulk]').addEventListener('click', function (e) {
        var b = e.target.closest('[data-b]');
        if (!b) return;
        var ids = selectedIds();
        switch (b.getAttribute('data-b')) {
            case 'complete': runBulk('complete', liveIds(ids)); break;
            case 'reassign': reassign(ids); break;
            case 'delete': askDelete(ids); break;
            case 'clear': clearSel(); status('Selección quitada', 'info'); break;
        }
    });
    $('[data-b-postpone]').addEventListener('change', function () {
        var v = this.value; this.value = '';
        if (v) runBulk('postpone', liveIds(selectedIds()), { by: v });
    });
    $('[data-b-priority]').addEventListener('change', function () {
        var v = this.value; this.value = '';
        if (v) runBulk('priority', liveIds(selectedIds()), { priority: v });
    });

    // ── Tablero ────────────────────────────────────────────────────────────
    var board = window.TasksBoard ? new window.TasksBoard($('[data-board]'), {
        columns: (cfg.statuses || []).map(function (s) { return { value: s.value, label: s.label, tone: ST_TONE[s.value] }; }),
        isSelected: function (id) { return !!S.boardSel[id]; },
        onToggle: function (id) {
            if (S.boardSel[id]) delete S.boardSel[id]; else S.boardSel[id] = true;
            board.render();
            var ids = selectedIds();
            if (SAP.selection) SAP.selection.set(ids);
            renderBulk(ids);
        },
        onOpen: function (row) { openTask(row); },
        onOpenRel: function (row) { openRelated(row); },
        onMenu: function (row, x, y) { openRowMenu(row, { x: x, y: y }); },
        onMove: function (id, to) {
            var r = rowById(id);
            var label = (cfg.statuses || []).filter(function (s) { return s.value === to; })[0];
            if (r) { r.status = to; board.render(); }
            runBulk('status', [id], { status: to }, { msg: (r ? r.folio : 'Tarea') + ' → «' + (label ? label.label : to) + '» · queda en el historial' });
        }
    }) : null;
    function loadBoard() {
        if (!board) return Promise.resolve();
        var my = ++S.boardSeq;
        var p = grid.params();
        p.set('page', 1); p.set('per_page', 'all');
        $('[data-board-note]').textContent = 'Cargando…';
        return fetchJson(U.data + '?' + p.toString()).then(function (res) {
            if (my !== S.boardSeq) return;
            if (!res.ok || !res.data) { status('No se pudo cargar el tablero.', 'bad'); return; }
            var all = res.data.rows || [];
            S.boardRows = all.filter(function (r) { return !r.deleted; });
            var gone = all.length - S.boardRows.length;
            Object.keys(S.boardSel).forEach(function (id) { if (!S.boardRows.some(function (r) { return r.id === +id; })) delete S.boardSel[id]; });
            board.render(S.boardRows);
            renderCounts(res.data.counts);
            $('[data-board-note]').textContent = plural(S.boardRows.length, 'tarea', 'tareas') + ' · arrastra una tarjeta a otra columna para cambiar su estado' +
                (gone ? ' · ' + plural(gone, 'eliminada no se muestra', 'eliminadas no se muestran') + ' en el tablero (están en la Lista)' : '') +
                (res.data.total > all.length ? ' · se muestran las primeras ' + intf.format(all.length) : '');
            var ids = selectedIds();
            if (SAP.selection) SAP.selection.set(ids);
            renderBulk(ids);
        });
    }
    function setMode(m, boot) {
        if (m === 'tablero' && !board) { status('El tablero no está disponible.', 'bad'); return; }
        S.mode = m;
        $('[data-list]').hidden = m !== 'lista';
        $('[data-board-wrap]').hidden = m !== 'tablero';
        $$('[data-sap-action="view-lista"],[data-sap-action="view-tablero"]', document).forEach(function (b) {
            b.setAttribute('aria-checked', b.getAttribute('data-sap-action') === 'view-' + m ? 'true' : 'false');
        });
        closeRowMenu();
        if (m === 'tablero') {
            if (SAP.stb && SAP.stb.setPositions) SAP.stb.setPositions(null);
            loadBoard();
        } else {
            S.boardSel = {};
            var ids = grid.checkedIds();
            if (SAP.selection) SAP.selection.set(ids);
            renderBulk(ids);
            if (!boot) grid.reload();
        }
        syncUrl();
        syncStatusMeta();
    }

    // ── Layouts (variantes) ────────────────────────────────────────────────
    var layouts = [];
    var currentVariant = '';
    var variantDirty = false;
    function layoutsUrl(id) { return U.layouts + (id ? '/' + id : '') + '?grid=' + encodeURIComponent(GRID); }
    function loadLayouts() {
        return fetchJson(layoutsUrl()).then(function (res) { layouts = (res.ok && res.data && res.data.layouts) || []; return layouts; });
    }
    function curLayout() { return layouts.filter(function (l) { return String(l.id) === String(currentVariant); })[0] || null; }
    function variantName() { var l = curLayout(); return l ? l.name : 'Estándar'; }
    function markVariantDirty() { if (!variantDirty) { variantDirty = true; syncStatusMeta(); } }
    function applyVariant(id) {
        currentVariant = String(id || '');
        var l = curLayout();
        var conf = l ? l.config || {} : null;
        grid.query = Object.assign({ view: 'todas' }, conf && conf.query ? conf.query : {});
        if (conf && conf.perPage) perSel.value = String(conf.perPage); else { perSel.value = String(cfg.perPageDefault); grid.perPage = cfg.perPageDefault; }
        var p = grid.applyLayout(conf);
        variantDirty = false;
        syncFilterUi();
        syncStatusMeta();
        if (S.mode === 'tablero') loadBoard();
        if (l) status('Layout «' + l.name + '» aplicado', 'info');
        return p;
    }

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

    function openColumnsDialog() {
        var h = modal({
            labelId: 'tl-shc-t', width: 580, top: 120,
            html: '<div class="pl-dlg__head"><div class="pl-dlg__titles"><h2 id="tl-shc-t" class="pl-dlg__title">Elegir columnas y layout</h2>' +
                '<span class="pl-dlg__sub">Folio es la columna clave: siempre visible y fija a la izquierda.</span></div>' +
                '<button type="button" class="pl-dlg__x" data-dlg-close aria-label="Cerrar elegir columnas">' + svg(I.x, 18) + '</button></div>' +
                '<div class="pl-cols__bar"><label>Layout <select data-f4 data-c-lay></select></label><span class="pl-cols__count" data-c-count></span></div>' +
                '<ul class="pl-cols" data-c-list></ul>' +
                '<div class="pl-dlg__foot pl-dlg__foot--split"><div><button type="button" class="pl-btn2 pl-btn2--lg" data-c-reset>Restablecer layout</button>' +
                '<button type="button" class="pl-btn2 pl-btn2--lg" data-c-save>Guardar como variante…</button></div>' +
                '<button type="button" class="pl-btnp pl-btnp--lg" data-dlg-close>Listo</button></div>'
        });
        var el = h.el;
        var laySel = el.querySelector('[data-c-lay]');
        if (window.SAP && window.SAP.layoutDefault) window.SAP.layoutDefault(laySel, { layouts: function () { return layouts; }, url: function (id) { return layoutsUrl(id); } });
        function drawLay() {
            laySel.innerHTML = '<option value="">Estándar</option>' + layouts.map(function (l) {
                return '<option value="' + l.id + '">' + esc(l.name) + (l.is_default ? ' (predeterminada)' : '') + '</option>';
            }).join('');
            laySel.value = currentVariant;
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

    function openSaveLayoutDialog() {
        var cur = curLayout();
        var v = grid.query.view || 'todas';
        var h = modal({
            labelId: 'tl-sl-t', width: 460, top: 160,
            html: '<div class="pl-dlg__head"><h2 id="tl-sl-t" class="pl-dlg__title">Guardar layout como variante</h2></div>' +
                '<div class="pl-dlg__body"><label class="pl-lbl"><span>Nombre del layout</span>' +
                '<input class="pl-in" type="text" maxlength="60" data-l-name autofocus placeholder="Ej. Mis vencidas" value="' + esc(cur ? cur.name : '') + '"></label>' +
                '<label class="pl-chk"><input type="checkbox" data-l-default' + (cur && cur.is_default ? ' checked' : '') + '> Usar como predeterminada al abrir Tareas</label>' +
                '<p class="pl-note">Se guarda: columnas visibles, orden y anchos, el chip «' + esc(VIEWS[v] ? VIEWS[v].name : v) + '», los filtros y las filas por página.</p>' +
                '<span class="pl-err" data-l-error hidden></span></div>' +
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
            QKEYS.forEach(function (k) { if (grid.query[k]) conf.query[k] = grid.query[k]; });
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
                loadLayouts().then(function () { currentVariant = String(id); variantDirty = false; syncStatusMeta(); });
                status('Layout «' + n + '» guardado como variante', 'ok');
            });
        };
        name.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
        saveBtn.addEventListener('click', save);
    }

    // Excel de la barra ALV: todas las filas filtradas con las columnas visibles (exportación compartida de la capa SAP).
    function cellText(r, c) {
        switch (c.key) {
            case 'status': return r.status_label + (r.deleted ? ' · ' + r.deleted_label : '');
            case 'priority': return r.priority_label || '';
            case 'type': return r.type_label || '';
            default: return r[c.key] == null ? '' : String(r[c.key]);
        }
    }
    function exportSheet() {
        if (!U.tableExport) { openExport(); return; }
        var p = grid.params();
        p.set('page', 1); p.set('per_page', 'all');
        var cols = grid.visibleColumns();
        fetchJson(U.data + '?' + p.toString()).then(function (res) {
            if (!res.ok || !res.data) { status('No se pudo exportar la hoja.', 'bad'); return; }
            var rows = res.data.rows.map(function (r) { return cols.map(function (c) { return cellText(r, c); }); });
            var f = document.createElement('form');
            f.method = 'POST'; f.action = U.tableExport; f.style.display = 'none';
            var add = function (n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
            var m = document.querySelector('meta[name="csrf-token"]');
            add('_token', m ? m.getAttribute('content') : '');
            add('title', 'Tareas hoja');
            add('payload', JSON.stringify({ columns: cols.map(function (c) { return c.title || c.label; }), rows: rows }));
            document.body.appendChild(f); f.submit(); f.remove();
            status('Exportando ' + plural(rows.length, 'fila', 'filas') + ' × ' + plural(cols.length, 'columna', 'columnas') + ' a Excel', 'ok');
        });
    }

    // ── Panel «Exportar tareas» (mismo motor que Negocios v2) ──────────────
    var EX = (function () {
        var box = document.querySelector('[data-tl-export]');
        if (!box) return null;
        var X = function (s) { return box.querySelector(s); };
        var ui = {
            headsub: X('[data-ex-headsub]'), scopes: X('[data-ex-scopes]'), formats: X('[data-ex-formats]'), name: X('[data-ex-name]'), ext: X('[data-ex-ext]'),
            colcount: X('[data-ex-colcount]'), q: X('[data-ex-q]'), groups: X('[data-ex-groups]'), running: X('[data-ex-running]'), idle: X('[data-ex-idle]'),
            runtext: X('[data-ex-runtext]'), pct: X('[data-ex-pct]'), bar: X('[data-ex-bar]'), summain: X('[data-ex-summain]'), sumsub: X('[data-ex-sumsub]'),
            err: X('[data-ex-err]'), go: X('[data-ex-go]')
        };
        var urls = { columns: box.getAttribute('data-columns-url'), exp: box.getAttribute('data-export-url') };
        var st = null, catalog = null, prevFocus = null, lastFile = null, keepCols = null, keepFormat = 'xlsx';
        function nrm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
        function fmt() { return (catalog && catalog.formats || []).filter(function (f) { return f.id === st.format; })[0] || { id: 'xlsx', label: 'Excel', ext: '.xlsx' }; }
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
                ['todos', 'Todas', st.counts.all || 0, 'Todas las tareas (sin las eliminadas)', false],
                ['filtrados', 'Filtradas', st.counts.filtered || 0, st.filtered ? 'El chip y los filtros activos de la hoja' : 'No hay chip ni filtros activos', !st.filtered || !st.counts.filtered],
                ['seleccionados', 'Seleccionadas', st.ids.length, st.ids.length ? 'Las tareas marcadas' : 'Marca filas o tarjetas', !st.ids.length]
            ];
            ui.scopes.innerHTML = list.map(function (s) {
                return '<button type="button" role="radio" class="dv2-ex__scope" data-scope="' + s[0] + '" aria-checked="' + (st.scope === s[0]) + '"' + (s[4] ? ' disabled' : '') + '>' + dot() +
                    '<span class="dv2-ex__scopebody"><span class="dv2-ex__scopetop"><b>' + s[1] + '</b><span class="dv2-ex__count">' + s[2] + '</span></span><span class="dv2-ex__scopesub">' + esc(s[3]) + '</span></span></button>';
            }).join('');
        }
        function renderFormats() {
            ui.formats.innerHTML = catalog.formats.map(function (f) {
                return '<button type="button" role="radio" class="dv2-ex__fmt" data-format="' + f.id + '" aria-checked="' + (st.format === f.id) + '" title="' + esc(f.help) + '">' + esc(f.label) + ' <span>' + esc(f.ext) + '</span></button>';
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
            ui.headsub.textContent = plural(n, 'tarea', 'tareas') + ' · ' + plural(c, 'columna', 'columnas') + ' · ' + fmt().label;
            ui.summain.textContent = plural(n, 'tarea', 'tareas') + ' · ' + plural(c, 'columna', 'columnas');
            ui.sumsub.textContent = fileName();
            ui.go.disabled = !c || !n || st.running;
        }
        function renderAll() { renderScopes(); renderFormats(); renderGroups(); renderSummary(); }
        function filtersQuery(f) {
            return Object.keys(f).filter(function (k) { return f[k] !== null && f[k] !== undefined && f[k] !== ''; })
                .map(function (k) { return 'filters[' + encodeURIComponent(k) + ']=' + encodeURIComponent(f[k]); }).join('&');
        }
        function open(o) {
            prevFocus = document.activeElement;
            var f = {};
            QKEYS.forEach(function (k) { if (grid.query[k]) f[k] = grid.query[k]; });
            var filtered = Object.keys(f).some(function (k) { return !(k === 'view' && f[k] === 'todas'); });
            st = { scope: o.scope, ids: o.ids || [], filters: f, filtered: filtered, counts: { all: 0, filtered: null }, format: keepFormat, cols: null, running: false, ctrl: null };
            place();
            box.hidden = false;
            ui.headsub.textContent = 'Contando tareas…';
            ui.err.hidden = true;
            status('Exportar tareas: elige alcance, formato y columnas', 'info');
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
            keepFormat = st.format;
            st = null;
            box.hidden = true;
            status(msg || 'Regresaste a Tareas', 'info');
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
            var body = { scope: st.scope, format: st.format, columns: c, filename: ui.name.value.trim() || catalog.filename };
            if (st.scope === 'seleccionados') body.ids = st.ids;
            if (st.scope === 'filtrados') body.filters = st.filters;
            var ctrl = window.AbortController ? new AbortController() : null;
            st.ctrl = ctrl;
            ui.err.hidden = true;
            setRunning(true, file);
            var m = document.querySelector('meta[name="csrf-token"]');
            fetch(urls.exp, {
                method: 'POST', credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined,
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': m ? m.getAttribute('content') : '', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json' },
                body: JSON.stringify(body)
            }).then(function (r) {
                var type = r.headers.get('Content-Type') || '';
                if (!r.ok || type.indexOf('application/json') >= 0) {
                    return r.text().then(function (t) { var msg = 'No se pudo exportar.'; try { msg = JSON.parse(t).message || msg; } catch (e) { /* nada */ } throw new Error(msg); });
                }
                var cd = r.headers.get('Content-Disposition') || '';
                var mm = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd);
                var name = mm ? decodeURIComponent(mm[1]) : file;
                return r.blob().then(function (blob) { return { blob: blob, name: name }; });
            }).then(function (f) {
                if (lastFile && lastFile.url) URL.revokeObjectURL(lastFile.url);
                lastFile = { url: URL.createObjectURL(f.blob), name: f.name };
                var download = function () { var a = document.createElement('a'); a.href = lastFile.url; a.download = lastFile.name; document.body.appendChild(a); a.click(); a.remove(); };
                download();
                if (st) { setRunning(false); close('Exportación lista · ' + f.name); }
                status('Exportación lista · ' + f.name, 'ok', { actions: [{ label: 'Descargar', onClick: download }] });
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
            if (t.hasAttribute('data-format')) { st.format = t.getAttribute('data-format'); renderFormats(); renderSummary(); return; }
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
        var ids = selectedIds();
        EX.open({ scope: ids.length ? 'seleccionados' : 'filtrados', ids: ids });
    }

    // ── Barra SAP ──────────────────────────────────────────────────────────
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        var one = curRow();
        switch (id) {
            case 'view': if (one) openTask(one); else status('Ver: selecciona una sola tarea', 'warn'); break;
            case 'edit': if (one) openTask(one, 'editar'); else status('Editar: selecciona una sola tarea', 'warn'); break;
            case 'copy': copyTask(one); break;
            case 'complete': runBulk('complete', liveIds(targetIds())); break;
            case 'reassign': reassign(targetIds()); break;
            case 'postpone':
                var by = e.detail.menuId || '1d';
                runBulk('postpone', liveIds(targetIds()), { by: by });
                break;
            case 'delete': askDelete(targetIds()); break;
            case 'export': openExport(); break;
            case 'refresh': reload(); status('Datos actualizados · ' + (SAP.util && SAP.util.hhmm ? SAP.util.hhmm() : ''), 'ok'); break;
            case 'print': window.print(); break;
            case 'view-lista': setMode('lista'); break;
            case 'view-tablero': setMode('tablero'); break;
        }
    });

    // ── Arranque: layout predeterminado del usuario salvo que la URL traiga filtros ──
    syncFilterUi();
    loadLayouts().then(function (ls) {
        var fromUrl = Object.keys(cfg.initialQuery || {}).length > 0;
        var def = ls.filter(function (l) { return l.is_default; })[0];
        if (def && !fromUrl) return applyVariant(def.id);
        return grid.load();
    }).then(function () { setMode(S.mode, true); });
})();
