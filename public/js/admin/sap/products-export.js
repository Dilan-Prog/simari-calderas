/*
 * Panel «Exportar productos» (vista SAP). Se abre con la acción `export`
 * (sap:action) o Ctrl+Shift+E. Alcance: todos / filtrados (query string del
 * listado) / seleccionados (SAP.selection). El servidor vuelve a revisar las
 * columnas (Costo solo con «Ver costos»). Plantillas guardadas e historial de
 * 7 días. Marcado y textos: ProductosExportar.dc.html. ES2017, sin dependencias.
 */
(function () {
    'use strict';
    var panel = document.getElementById('sapExportPanel');
    if (!panel) return;
    var cfg = JSON.parse(document.getElementById('sapExportConfig').textContent);
    var SAP = window.SAP || {};
    var $ = function (s) { return panel.querySelector(s); };
    var $$ = function (s) { return Array.prototype.slice.call(panel.querySelectorAll(s)); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; };
    var today = function () { var d = new Date(); var p = function (n) { return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); };
    var fmtInt = function (n) { return Number(n || 0).toLocaleString('es-MX'); };
    var norm = function (s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };

    // Íconos del diseño (trazos de 24×24).
    var I = {
        ok: 'M20 6 9 17l-5-5',
        bookmark: 'M19 21l-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16z',
        warn: 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z',
        lock: 'M7 11V7a5 5 0 0 1 10 0v4M5 11h14a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2Z',
        info: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        grip: 'M9 5h.01M9 12h.01M9 19h.01M15 5h.01M15 12h.01M15 19h.01',
        up: 'm18 15-6-6-6 6', down: 'm6 9 6 6 6-6', x: 'M18 6 6 18M6 6l12 12',
        sheet: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h8M8 17h8M10 9H8',
        csv: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2',
        print: 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z',
        download: 'M12 15V3M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5',
        refresh: 'M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8M21 3v5h-5M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16M8 16H3v5'
    };
    function svg(d, size, sw, stroke, style) {
        return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="' + (stroke || 'currentColor') + '" stroke-width="' + (sw || 2) +
            '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' + (style ? ' style="' + style + '"' : '') + '><path d="' + d + '"></path></svg>';
    }

    var meta = null;           // {groups, columns, can_see_costs, counts}
    var byId = {};
    var st = { scope: 'all', format: 'xlsx', resubible: false, lang: 'es', order: [], search: '', tab: 'config', tplSel: null, tplSig: null, running: null, saving: false };
    var templates = [];        // plantillas propias y compartidas
    var hist = null;           // historial (7 días)
    var freshFile = null;      // nombre del último archivo exportado en esta sesión
    var dragId = null;

    function api(url, method, body) {
        return fetch(url, {
            method: method || 'GET', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined,
        }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, status: r.status, data: d }; }); });
    }
    function firstError(res) {
        var d = res.data || {};
        if (d.errors) { var k = Object.keys(d.errors)[0]; if (k) return [].concat(d.errors[k])[0]; }
        return d.message || ('Error ' + res.status);
    }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone, opts); }
    function selection() {
        if (SAP.selection && SAP.selection.get) return SAP.selection.get();
        if (window.SAP_LIST && window.SAP_LIST.selectedIds) return window.SAP_LIST.selectedIds();
        return [];
    }
    function selectionNames(ids) {
        var grid = window.SAP_LIST && window.SAP_LIST.grid;
        if (!grid || !grid.rows || !ids.length) return [];
        var want = ids.map(String);
        return grid.rows.filter(function (r) { return r && want.indexOf(String(r.id)) > -1; }).map(function (r) { return r.name || r.sku; }).filter(Boolean);
    }
    // Filtros de la URL (búsqueda, KPI, favoritos) + filtros por columna de la hoja (cf[…], p. ej. varias marcas).
    function filtersQuery() {
        var p = new URLSearchParams(window.location.search);
        var g = window.SAP_LIST && window.SAP_LIST.grid;
        var f = g && g.filters ? g.filters : {};
        Object.keys(f).forEach(function (k) { if (f[k] !== '' && f[k] != null) p.set('cf[' + k + ']', f[k]); });
        return p.toString();
    }
    function cfLabel(k) {
        var key = k.replace(/^cf\[|\]$/g, '');
        var g = window.SAP_LIST && window.SAP_LIST.grid, c = g && g.col ? g.col(key) : null;
        return c ? (c.title || c.label) : key;
    }
    function cfValue(k, v) {
        var key = k.replace(/^cf\[|\]$/g, '');
        var g = window.SAP_LIST && window.SAP_LIST.grid, c = g && g.col ? g.col(key) : null;
        if (!c || c.type !== 'enum' || !g.option) return v;
        return String(v).split(',').map(function (x) { var o = g.option(c, x); return o ? o.label : (x === '__null__' ? '(vacío)' : x); }).join(', ');
    }
    function filterChips() {
        var chips = [];
        new URLSearchParams(filtersQuery()).forEach(function (v, k) {
            if (v !== '' && ['page', 'per_page', 'sort', 'view', 'variant', 'layout', 'clasica'].indexOf(k) === -1) chips.push(/^cf\[/.test(k) ? cfLabel(k) + ': ' + cfValue(k, v) : k.replace(/\[\]$/, '') + ': ' + v);
        });
        return chips;
    }
    function listSentence(names) {
        if (names.length <= 1) return names.join('');
        if (names.length > 3) return names.slice(0, 3).join(', ') + ' y ' + (names.length - 3) + ' más.';
        return names.slice(0, -1).join(', ') + ' y ' + names[names.length - 1] + '.';
    }

    // El panel ocupa del borde inferior de la barra de acciones a la barra de estado.
    function place() {
        var bar = document.querySelector('.sap-actionbar');
        var sb = document.querySelector('[data-sap-statusbar]');
        var top = bar ? Math.max(0, Math.round(bar.getBoundingClientRect().bottom)) : 108;
        var bottom = sb ? Math.max(0, Math.round(window.innerHeight - sb.getBoundingClientRect().top)) : 28;
        panel.style.setProperty('--io-exp-top', top + 'px');
        panel.style.setProperty('--io-exp-bottom', bottom + 'px');
    }

    function open(tab) {
        place();
        panel.hidden = false;
        if (!$('[data-exp-filename]').value) $('[data-exp-filename]').value = 'productos_' + today();
        var q = filtersQuery();
        // Si cambiaron los filtros de la hoja, se vuelven a pedir los conteos (filtrados) sin perder el orden de columnas.
        var load = meta && meta.__q === q ? Promise.resolve() : fetch(cfg.routes.columns + '?filters=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                d.__q = q;
                if (meta) { meta.counts = d.counts; meta.__q = q; return; }
                meta = d;
                d.columns.forEach(function (c) { byId[c.id] = c; });
                st.order = d.columns.filter(function (c) { return c.allowed; }).map(function (c) { return c.id; });
            });
        if (cfg.routes.templates) loadTemplates();
        if (cfg.routes.history) loadHistory();
        load.then(function () {
            var sel = selection();
            var chips = filterChips();
            st.scope = sel.length > 1 ? 'selected' : (chips.length ? 'filtered' : 'all');
            $('[data-exp-count-all]').textContent = fmtInt(meta.counts.all);
            $('[data-exp-count-filtered]').textContent = meta.counts.filtered != null ? fmtInt(meta.counts.filtered) : '—';
            $('[data-exp-count-selected]').textContent = fmtInt(sel.length);
            $('[data-exp-chips]').innerHTML = chips.map(function (c) { return '<span>' + esc(c) + '</span>'; }).join('');
            $('[data-exp-chips]').hidden = !chips.length;
            $('[data-exp-filtered-sub]').textContent = chips.length ? 'Lo que muestra ahora el listado, con estos filtros:' : 'No hay filtros activos en el listado.';
            var names = selectionNames(sel);
            $('[data-exp-selected-sub]').textContent = sel.length ? (names.length ? listSentence(names) : sel.length + ' productos marcados en el listado.') : 'Marca filas en el listado para exportarlas.';
            panel.querySelector('input[name="sapExpScope"][value="filtered"]').disabled = !chips.length;
            panel.querySelector('input[name="sapExpScope"][value="selected"]').disabled = !sel.length;
            showTab(tab || 'config');
            render();
            if (st.tab === 'config') { var first = panel.querySelector('input[name="sapExpScope"]:checked'); if (first) first.focus(); }
            status(st.tab === 'hist' ? 'Historial de exportaciones de Productos' : 'Configura la exportación y pulsa Exportar', 'info');
        });
    }
    function close() {
        if (st.running) st.running.abort();
        panel.hidden = true;
        st.saving = false;
    }

    function rowCount() {
        if (!meta) return 0;
        if (st.scope === 'selected') return selection().length;
        if (st.scope === 'filtered') return meta.counts.filtered || 0;
        return meta.counts.all;
    }
    function resubOn() { return st.resubible && st.format !== 'pdf'; }
    function effectiveOrder() {
        if (!resubOn()) return st.order.slice();
        var keep = st.order.filter(function (id) { return byId[id] && byId[id].resubible; });
        ['sku', 'nombre'].forEach(function (k) { if (keep.indexOf(k) === -1) keep.unshift(k); });
        return keep;
    }
    function ext() { return st.format === 'pdf' ? '.pdf' : (st.format === 'csv' ? '.csv' : '.xlsx'); }
    function fmtLabel() { return (st.format === 'pdf' ? 'PDF' : (st.format === 'csv' ? 'CSV' : 'Excel')) + (resubOn() ? ' · re-subible' : ''); }
    function fileName() { return (($('[data-exp-filename]').value || '').trim() || 'productos') + ext(); }
    function colLabel(c) { return st.lang === 'en' && !resubOn() ? c.en : c.es; }
    function signature() {
        return JSON.stringify({ c: effectiveOrder(), f: st.format, r: resubOn(), h: $('[data-exp-headings]').checked, l: resubOn() ? 'es' : st.lang, s: $('[data-exp-split]').checked && !resubOn() });
    }

    function render() {
        if (!meta) return;
        var resub = resubOn(), pdf = st.format === 'pdf';
        var order = effectiveOrder();
        var rows = rowCount();

        // Encabezado
        $('[data-exp-headsub]').textContent = 'Ecommerce › Productos · ' + fmtInt(rows) + ' filas · ' + fmtLabel();

        // Alcance
        $$('input[name="sapExpScope"]').forEach(function (r) {
            r.checked = r.value === st.scope;
            var card = r.closest('.io-xopt');
            card.classList.toggle('is-on', r.checked);
            card.classList.toggle('is-off', r.disabled);
        });

        // Formato
        $$('[data-exp-format] .io-fmt').forEach(function (l) {
            var on = l.getAttribute('data-v') === st.format;
            l.classList.toggle('is-on', on);
            l.querySelector('input').checked = on;
        });
        var rs = $('[data-exp-resubible]');
        rs.disabled = pdf; rs.checked = resub;
        $('[data-exp-resub-card]').classList.toggle('is-on', resub);
        $('[data-exp-resub-card]').classList.toggle('is-pdf', pdf);
        $('[data-exp-resub-help]').textContent = pdf ? 'No disponible en PDF: elige Excel o CSV para volver a subirlo.'
            : 'Plantilla compatible con Importar › Actualizar productos: hoja «Productos», listas de categorías y encabezados en español.';

        // Opciones
        $('[data-exp-ext]').textContent = ext();
        var hd = $('[data-exp-headings]'), sp = $('[data-exp-split]'), lg = $('[data-exp-lang]');
        hd.disabled = resub; if (resub) hd.checked = true;
        sp.disabled = resub; if (resub) sp.checked = false;
        lg.disabled = resub; lg.value = resub ? 'es' : st.lang;
        $('[data-exp-split-help]').textContent = sp.checked ? 'Una columna por categoría adicional (Adicional 1, 2, 3…).' : 'Todas en una celda, separadas con « | » (formato que lee Importar).';

        // Columnas por grupo
        var q = norm(st.search).trim();
        var anyShown = false;
        $('[data-exp-groups]').innerHTML = Object.keys(meta.groups).map(function (g) {
            var all = meta.columns.filter(function (c) { return c.group === g; });
            var avail = all.filter(function (c) { return c.allowed && (!resub || c.resubible); });
            var nOn = all.filter(function (c) { return order.indexOf(c.id) > -1; }).length;
            var allOn = avail.length > 0 && avail.every(function (c) { return order.indexOf(c.id) > -1; });
            var cols = all.filter(function (c) { return !q || norm(c.es + ' ' + c.en).indexOf(q) > -1; });
            if (!cols.length) return '';
            anyShown = true;
            return '<div role="group" aria-label="' + esc(meta.groups[g]) + '"><div class="io-grp__h"><b>' + esc(meta.groups[g]) + '</b><span>' + nOn + ' de ' + all.length + '</span>' +
                (avail.length ? '<button type="button" class="io-xlink" data-g-bulk="' + g + '" data-on="' + (allOn ? '1' : '0') + '">' + (allOn ? 'Quitar todas' : 'Marcar todas') + '</button>' : '') + '</div>' +
                cols.map(function (c) {
                    var noPerm = !c.allowed, noResub = resub && !c.resubible;
                    var fixed = resub && (c.id === 'sku' || c.id === 'nombre');
                    var locked = noPerm || noResub || fixed;
                    var note = noPerm ? 'Sin permiso' : (noResub ? 'No re-subible' : (fixed || c.key ? 'Llave' : ''));
                    return '<label class="io-xcol' + (locked ? ' is-locked' : '') + '"><input type="checkbox" data-col="' + esc(c.id) + '"' +
                        (order.indexOf(c.id) > -1 ? ' checked' : '') + (locked ? ' disabled' : '') + '>' +
                        '<span class="io-xcol__n">' + esc(colLabel(c)) + '</span>' +
                        (c.sensitive ? '<span class="io-xtag io-xtag--sens" title="Dato sensible">' + svg(I.lock, 11, 2.4) + 'Sensible</span>' : '') +
                        (c.new ? '<span class="io-xtag io-xtag--new" title="Aún no está en la exportación clásica">Nueva</span>' : '') +
                        (note ? '<span class="io-xcol__note">' + note + '</span>' : '') + '</label>';
                }).join('') + '</div>';
        }).join('') + (q && !anyShown ? '<p class="io-nomatch">Ninguna columna coincide con «' + esc(st.search) + '».</p>' : '');

        // Orden en el archivo
        $('[data-exp-order]').innerHTML = order.length ? order.map(function (id, i) {
            var c = byId[id] || { es: id, en: id };
            var fixed = resub && (id === 'sku' || id === 'nombre');
            var sub = id === 'categorias_adicionales' && $('[data-exp-split]').checked && !resub ? 'Se separa en columnas: Adicional 1, 2, 3…' : (st.lang === 'en' && !resub ? c.es : '');
            return '<li draggable="true" data-o="' + esc(id) + '">' + svg(I.grip, 14, 2.4, '#9ca3af') +
                '<span class="io-ord__pos">' + (i + 1) + '</span>' +
                '<span class="io-ord__txt"><b>' + esc(colLabel(c)) + '</b>' + (sub ? '<span>' + esc(sub) + '</span>' : '') + '</span>' +
                '<button type="button" class="io-xmini" data-up="' + i + '"' + (i === 0 ? ' disabled' : '') + ' aria-label="Subir ' + esc(c.es) + '">' + svg(I.up, 14, 2.2) + '</button>' +
                '<button type="button" class="io-xmini" data-down="' + i + '"' + (i === order.length - 1 ? ' disabled' : '') + ' aria-label="Bajar ' + esc(c.es) + '">' + svg(I.down, 14, 2.2) + '</button>' +
                '<button type="button" class="io-xmini" data-rm="' + esc(id) + '"' + (fixed ? ' disabled' : '') + ' aria-label="Quitar ' + esc(c.es) + '">' + svg(I.x, 14, 2.2) + '</button></li>';
        }).join('') : '<li class="io-ord__empty">Sin columnas. Marca al menos una a la izquierda.</li>';

        // Avisos
        var notes = [];
        if (meta.can_see_costs && order.indexOf('costo') > -1) {
            notes.push('<div role="note" class="io-note io-note--warn">' + svg(I.warn, 16, 2.2, '#a16207') + '<span><b>Incluyes Costo, un dato sensible.</b> Solo los roles con permiso «Ver costos» pueden exportarlo. El archivo quedará marcado «Confidencial» en el historial.</span>' +
                '<button type="button" class="io-btn" data-drop-cost>Quitar Costo</button></div>');
        }
        if (!meta.can_see_costs) notes.push('<div role="note" class="io-note io-note--neu">' + svg(I.lock, 16) + '<span>Costo no se exporta: tu rol no tiene el permiso «Ver costos».</span></div>');
        if (resub) notes.push('<div role="note" class="io-note io-note--info">' + svg(I.info, 16, 2, '#1d4ed8') + '<span>Modo re-subible: Nombre y SKU van siempre (son la llave para actualizar). Las columnas que Importar aún no lee se omiten.</span></div>');
        if (pdf && order.length > 8) notes.push('<div role="note" class="io-note io-note--warn">' + svg(I.warn, 16, 2.2, '#a16207') + '<span>El PDF (carta horizontal) se lee bien hasta 8 columnas; llevas ' + order.length + '. Quita algunas o usa Excel.</span></div>');
        $('[data-exp-warn]').innerHTML = notes.join('');
        $('[data-exp-warn]').hidden = !notes.length;

        renderTemplates();

        $('[data-exp-colcount]').textContent = order.length + ' de ' + meta.columns.length;
        var name = ($('[data-exp-filename]').value || '').trim();
        $('[data-exp-summary]').innerHTML = '<b>' + fmtInt(rows) + ' filas × ' + order.length + ' columnas</b> · ' + esc(fileName()) +
            ($('[data-exp-headings]').checked ? '' : ' · sin encabezados') + (st.lang === 'en' && !resub ? ' · encabezados en inglés' : '');
        $('[data-exp-run]').disabled = !order.length || !name || rows === 0 || !!st.running;
        renderFoot();
    }
    function renderFoot() {
        var running = !!st.running;
        $('[data-exp-running]').hidden = !running;
        $('[data-exp-foot-config]').hidden = running || st.tab !== 'config';
        $('[data-exp-foot-hist]').hidden = running || st.tab !== 'hist';
    }

    // ── eventos ─────────────────────────────────────────────────
    panel.addEventListener('change', function (e) {
        var t = e.target;
        if (t.name === 'sapExpScope') st.scope = t.value;
        else if (t.name === 'sapExpFmt') st.format = t.value;
        else if (t.hasAttribute('data-exp-resubible')) st.resubible = t.checked;
        else if (t.hasAttribute('data-exp-lang')) st.lang = t.value;
        else if (t.hasAttribute('data-exp-tpl-shared')) return;
        else if (t.hasAttribute('data-col')) {
            var id = t.getAttribute('data-col');
            if (t.checked && st.order.indexOf(id) === -1) st.order.push(id);
            if (!t.checked) st.order = st.order.filter(function (x) { return x !== id; });
        }
        render();
    });
    panel.addEventListener('input', function (e) {
        if (e.target.hasAttribute('data-exp-search')) {
            st.search = e.target.value; render();
            var s = $('[data-exp-search]'); s.focus(); s.setSelectionRange(s.value.length, s.value.length);
        }
        if (e.target.hasAttribute('data-exp-filename')) {
            var v = e.target.value.replace(/\.(xlsx|csv|pdf)$/i, '');
            if (v !== e.target.value) e.target.value = v;
            render();
        }
        if (e.target.hasAttribute('data-exp-tpl-name')) $('[data-exp-tpl-save]').disabled = !e.target.value.trim();
    });
    panel.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.hasAttribute('data-exp-tpl-name')) { e.preventDefault(); saveTemplate(); }
    });
    panel.addEventListener('click', function (e) {
        if (e.target === panel) { close(); status('Listo', 'info'); return; } // clic en el fondo oscuro
        var t = e.target.closest('button');
        if (!t || t.disabled) return;
        if (t.hasAttribute('data-exp-close')) { close(); status('Listo', 'info'); return; }
        if (t.hasAttribute('data-exp-tab')) return showTab(t.getAttribute('data-exp-tab'));
        if (t.hasAttribute('data-tpl')) return applyTemplate(Number(t.getAttribute('data-tpl')));
        if (t.hasAttribute('data-exp-tpl-new')) { st.saving = true; renderTemplates(); $('[data-exp-tpl-name]').focus(); return; }
        if (t.hasAttribute('data-exp-tpl-cancel')) { st.saving = false; renderTemplates(); return; }
        if (t.hasAttribute('data-exp-tpl-save')) return saveTemplate();
        if (t.hasAttribute('data-exp-tpl-update')) return updateTemplate();
        if (t.hasAttribute('data-exp-tpl-delete')) return deleteTemplate();
        if (t.hasAttribute('data-hist-again')) return runAgain(Number(t.getAttribute('data-hist-again')));
        if (t.hasAttribute('data-hist-dl')) return downloadHistory(Number(t.getAttribute('data-hist-dl')));
        if (t.hasAttribute('data-exp-cancelrun')) { if (st.running) st.running.abort(); return; }
        if (!meta) return;
        var allowed = meta.columns.filter(function (c) { return c.allowed; });
        if (t.hasAttribute('data-drop-cost')) { st.order = st.order.filter(function (x) { return x !== 'costo'; }); return render(); }
        if (t.hasAttribute('data-exp-all')) { allowed.forEach(function (c) { if (st.order.indexOf(c.id) === -1) st.order.push(c.id); }); return render(); }
        if (t.hasAttribute('data-exp-none')) { st.order = []; return render(); }
        if (t.hasAttribute('data-exp-visible')) { useVisible(); return render(); }
        if (t.hasAttribute('data-g-bulk')) {
            var g = t.getAttribute('data-g-bulk');
            if (t.getAttribute('data-on') === '1') {
                var keep = resubOn() ? ['sku', 'nombre'] : [];
                st.order = st.order.filter(function (id) { return !byId[id] || byId[id].group !== g || keep.indexOf(id) > -1; });
            } else {
                allowed.forEach(function (c) { if (c.group === g && (!resubOn() || c.resubible) && st.order.indexOf(c.id) === -1) st.order.push(c.id); });
            }
            return render();
        }
        if (t.hasAttribute('data-up') || t.hasAttribute('data-down')) {
            var ord = effectiveOrder();
            var i = Number(t.getAttribute('data-up') || t.getAttribute('data-down'));
            var j = t.hasAttribute('data-up') ? i - 1 : i + 1;
            if (j < 0 || j >= ord.length) return;
            var tmp = ord[i]; ord[i] = ord[j]; ord[j] = tmp;
            st.order = ord;
            return render();
        }
        if (t.hasAttribute('data-rm')) {
            var rm = t.getAttribute('data-rm');
            st.order = st.order.filter(function (x) { return x !== rm; });
            return render();
        }
        if (t.hasAttribute('data-exp-run')) return run();
    });

    // Arrastrar para ordenar.
    function clearOver() { $$('[data-o].is-over').forEach(function (li) { li.classList.remove('is-over'); }); }
    panel.addEventListener('dragstart', function (e) {
        var li = e.target.closest && e.target.closest('[data-o]');
        if (!li) return;
        dragId = li.getAttribute('data-o');
        li.classList.add('is-drag');
        try { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', dragId); } catch (err) { /* nada */ }
    });
    panel.addEventListener('dragover', function (e) {
        var li = e.target.closest && e.target.closest('[data-o]');
        if (!dragId || !li) return;
        e.preventDefault();
        clearOver();
        if (li.getAttribute('data-o') !== dragId) li.classList.add('is-over');
    });
    panel.addEventListener('dragend', function () { dragId = null; clearOver(); $$('[data-o].is-drag').forEach(function (li) { li.classList.remove('is-drag'); }); });
    panel.addEventListener('drop', function (e) {
        var li = e.target.closest && e.target.closest('[data-o]');
        if (!dragId || !li) return;
        e.preventDefault();
        var ord = effectiveOrder().filter(function (x) { return x !== dragId; });
        ord.splice(ord.indexOf(li.getAttribute('data-o')), 0, dragId);
        st.order = ord; dragId = null;
        render();
    });

    function useVisible() {
        var grid = window.SAP_LIST && window.SAP_LIST.grid;
        if (!grid || !grid.visibleColumns) return;
        var ids = [];
        grid.visibleColumns().forEach(function (c) {
            var id = cfg.gridMap[c.key];
            if (id && byId[id] && byId[id].allowed && ids.indexOf(id) === -1) ids.push(id);
        });
        if (ids.length) { st.order = ids; status('Columnas de la tabla: ' + ids.length, 'info'); }
    }

    function run(override) {
        override = override || {};
        var order = effectiveOrder();
        var body = new FormData();
        body.append('scope', st.scope);
        body.append('format', st.format);
        body.append('filters', override.filters != null ? override.filters : filtersQuery());
        if (st.tplSel) body.append('template_id', st.tplSel);
        body.append('resubible', resubOn() ? '1' : '0');
        body.append('filename', $('[data-exp-filename]').value.trim());
        body.append('headings', $('[data-exp-headings]').checked ? '1' : '0');
        body.append('lang', st.lang);
        body.append('split_additional', $('[data-exp-split]').checked ? '1' : '0');
        if (st.scope === 'selected') body.append('ids', (override.ids || selection()).join(','));
        order.forEach(function (id) { body.append('columns[]', id); });

        var ctrl = window.AbortController ? new AbortController() : { abort: function () {}, signal: undefined };
        st.running = ctrl;
        $('[data-exp-runtext]').textContent = 'Generando ' + fileName() + ' · ' + fmtInt(rowCount()) + ' filas';
        render();
        status('Generando el archivo…', 'info');
        fetch(cfg.routes.export, { method: 'POST', body: body, credentials: 'same-origin', signal: ctrl.signal, headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                if (!r.ok) return r.json().catch(function () { return {}; }).then(function (d) { throw new Error(d.message || ('Error ' + r.status)); });
                var cd = r.headers.get('Content-Disposition') || '';
                var m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd);
                var name = m ? decodeURIComponent(m[1]) : fileName();
                return r.blob().then(function (blob) { return { blob: blob, name: name }; });
            })
            .then(function (f) {
                var url = URL.createObjectURL(f.blob);
                var download = function () { var a = document.createElement('a'); a.href = url; a.download = f.name; document.body.appendChild(a); a.click(); a.remove(); };
                download();
                st.running = null;
                close();
                freshFile = f.name;
                hist = null;
                if (cfg.routes.history) loadHistory();
                status('Exportación lista · ' + f.name + ' · ' + fmtInt(rowCount()) + ' filas', 'ok', {
                    actions: [{ label: 'Descargar', onClick: download }].concat(cfg.routes.history ? [{ label: 'Historial de exportaciones', onClick: function () { open('hist'); } }] : []),
                    timeout: 15000
                });
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') { status('Exportación cancelada', 'warning'); return; }
                status(err.message, 'error'); if (SAP.toast) SAP.toast(err.message, 'error');
            })
            .then(function () { st.running = null; render(); });
    }

    // ── pestañas ────────────────────────────────────────────────
    function showTab(tab) {
        if (tab === 'hist' && !cfg.routes.history) tab = 'config';
        st.tab = tab;
        $$('[role="tab"][data-exp-tab]').forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-exp-tab') === tab ? 'true' : 'false'); });
        $$('[data-exp-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-exp-pane') !== tab; });
        renderFoot();
        if (tab === 'hist') loadHistory(true);
    }

    // ── plantillas ──────────────────────────────────────────────
    function loadTemplates() {
        return api(cfg.routes.templates).then(function (res) { if (res.ok) { templates = res.data.templates || []; renderTemplates(); } });
    }
    function currentTemplate() { return templates.filter(function (t) { return t.id === st.tplSel; })[0] || null; }
    function renderTemplates() {
        var box = $('[data-exp-tpls]');
        if (!box) return;
        box.innerHTML = templates.length ? templates.map(function (t) {
            var on = t.id === st.tplSel;
            var who = t.mine ? (t.shared ? '' : 'privada') : (t.owner ? 'de ' + t.owner : '');
            return '<button type="button" class="io-tplchip" aria-pressed="' + (on ? 'true' : 'false') + '" data-tpl="' + t.id + '">' + svg(on ? I.ok : I.bookmark, 13) + esc(t.name) +
                (who ? ' <small>· ' + esc(who) + '</small>' : '') + '</button>';
        }).join('') : '<span class="io-muted" style="font-size:12px">Aún no hay plantillas. Configura la exportación y guárdala.</span>';
        var cur = currentTemplate();
        var changed = !!cur && !!meta && st.tplSig !== null && signature() !== st.tplSig;
        $('[data-exp-tpl-changed]').hidden = !(changed && cur.can_edit);
        $('[data-exp-tpl-selname]').textContent = cur ? cur.name : '';
        $('[data-exp-tpl-delete]').hidden = !(cur && cur.can_edit) || st.saving;
        $('[data-exp-tpl-delname]').textContent = cur ? cur.name : '';
        $('[data-exp-tpl-form]').hidden = !st.saving;
        $('[data-exp-tpl-new]').hidden = st.saving;
        $('[data-exp-tpl-save]').disabled = !($('[data-exp-tpl-name]').value || '').trim();
    }
    function applyConfig(columns, format, options) {
        options = options || {};
        st.format = format || 'xlsx';
        st.resubible = !!options.resubible;
        st.lang = options.lang || 'es';
        $('[data-exp-headings]').checked = options.headings !== false;
        $('[data-exp-split]').checked = !!options.split_additional;
        var skipped = [];
        st.order = (columns || []).filter(function (id) {
            var ok = byId[id] && byId[id].allowed;
            if (!ok) skipped.push(byId[id] ? byId[id].es : id);
            return ok;
        });
        return skipped;
    }
    function applyTemplate(id) {
        var t = templates.filter(function (x) { return x.id === id; })[0];
        if (!t || !meta) return;
        if (st.tplSel === id) { st.tplSel = null; st.tplSig = null; render(); return; }
        st.tplSel = id;
        var skipped = applyConfig(t.columns, t.format, t.options);
        st.tplSig = signature();
        render();
        status('Plantilla «' + t.name + '» aplicada' + (skipped.length ? '. Se omitieron: ' + skipped.join(', ') : ''), skipped.length ? 'warning' : 'info');
    }
    function templateBody(name, shared) {
        return {
            name: name, shared: !!shared, columns: effectiveOrder(), format: st.format,
            options: { resubible: resubOn(), headings: $('[data-exp-headings]').checked, lang: st.lang, split_additional: $('[data-exp-split]').checked },
        };
    }
    function saveTemplate() {
        var name = $('[data-exp-tpl-name]').value.trim();
        if (!name) { status('Escribe un nombre para la plantilla.', 'error'); $('[data-exp-tpl-name]').focus(); return; }
        api(cfg.routes.templates, 'POST', templateBody(name, $('[data-exp-tpl-shared]').checked)).then(function (res) {
            if (!res.ok) { status(firstError(res), 'error'); return; }
            templates.push(res.data.template);
            templates.sort(function (a, b) { return a.name.localeCompare(b.name); });
            st.tplSel = res.data.template.id;
            st.tplSig = signature();
            st.saving = false;
            $('[data-exp-tpl-name]').value = ''; $('[data-exp-tpl-shared]').checked = false;
            render();
            status(res.data.message || ('Plantilla «' + name + '» guardada'), 'ok');
        });
    }
    function updateTemplate() {
        var cur = currentTemplate();
        if (!cur) return;
        api(cfg.routes.templateItem.replace('__ID__', cur.id), 'PUT', templateBody(cur.name, cur.shared)).then(function (res) {
            if (!res.ok) { status(firstError(res), 'error'); return; }
            templates = templates.map(function (t) { return t.id === cur.id ? res.data.template : t; });
            st.tplSig = signature();
            render();
            status(res.data.message || ('Plantilla «' + cur.name + '» actualizada'), 'ok');
        });
    }
    function deleteTemplate() {
        var cur = currentTemplate();
        if (!cur) return;
        var ask = SAP.confirm ? SAP.confirm({ title: '¿Eliminar la plantilla «' + cur.name + '»?', message: cur.shared ? 'Es compartida: los demás tampoco la verán.' : 'No se borra ningún archivo exportado.', confirmLabel: 'Eliminar', danger: true }) : Promise.resolve(window.confirm('¿Eliminar la plantilla?'));
        ask.then(function (ok) {
            if (!ok) return;
            api(cfg.routes.templateItem.replace('__ID__', cur.id), 'DELETE').then(function (res) {
                if (!res.ok) { status(firstError(res), 'error'); return; }
                templates = templates.filter(function (t) { return t.id !== cur.id; });
                st.tplSel = null; st.tplSig = null;
                render();
                status(res.data.message || 'Plantilla eliminada', 'ok');
            });
        });
    }

    // ── historial (7 días) ──────────────────────────────────────
    function p2(n) { return (n < 10 ? '0' : '') + n; }
    function fmtDate(iso) {
        if (!iso) return '';
        var d = new Date(iso);
        return fmtDay(iso) + ' ' + p2(d.getHours()) + ':' + p2(d.getMinutes());
    }
    function untilInfo(h) {
        if (!h.available) return ['Expiró' + (h.expires_at && new Date(h.expires_at) < new Date() ? ' el ' + fmtDay(h.expires_at) : ''), 'exp'];
        var exp = new Date(h.expires_at), now = new Date();
        var tomorrow = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
        if (exp.toDateString() === now.toDateString()) return ['Hoy, ' + p2(exp.getHours()) + ':' + p2(exp.getMinutes()), 'soon'];
        if (exp.toDateString() === tomorrow.toDateString()) return ['Mañana, ' + p2(exp.getDate()) + '/' + p2(exp.getMonth() + 1), 'soon'];
        return [fmtDay(h.expires_at), 'ok'];
    }
    function fmtDay(iso) { var d = new Date(iso); return p2(d.getDate()) + '/' + p2(d.getMonth() + 1) + '/' + d.getFullYear(); } // DD/MM/AAAA
    function loadHistory(renderList) {
        var p = hist ? Promise.resolve() : api(cfg.routes.history).then(function (res) { hist = res.ok ? (res.data.runs || []) : []; });
        return p.then(function () {
            var badge = $('[data-exp-histcount]');
            if (badge) { badge.textContent = hist.length; badge.hidden = !hist.length; }
            if (renderList || st.tab === 'hist') renderHistory();
        });
    }
    function renderHistory() {
        var tb = $('[data-exp-hist]');
        if (!tb) return;
        tb.innerHTML = hist.length ? hist.map(function (h) {
            var fmt = String(h.format || '').toLowerCase();
            var o = h.options || {};
            var isPdf = fmt === 'pdf', isCsv = fmt === 'csv';
            var exp = !h.available;
            var fresh = freshFile && h.file_name === freshFile;
            var u = untilInfo(h);
            var cols = (h.columns || []).length;
            var metaTxt = (isPdf ? 'PDF' : (isCsv ? 'CSV' : 'Excel')) + (o.resubible ? ' · re-subible' : '') + ' · ' + cols + ' columnas' + (h.template ? ' · Plantilla «' + h.template + '»' : '');
            return '<tr' + (fresh ? ' class="is-fresh"' : '') + '><td><div class="io-hist__file">' +
                '<span class="io-hist__ic' + (exp ? ' io-hist__ic--exp' : (isPdf ? ' io-hist__ic--pdf' : '')) + '">' + svg(isPdf ? I.print : (isCsv ? I.csv : I.sheet)) + '</span>' +
                '<span class="io-hist__txt"><span class="io-hist__name"><b' + (exp ? ' class="is-exp"' : '') + '>' + esc(h.file_name) + '</b>' +
                (fresh ? '<span class="io-xbadge io-xbadge--new">Nuevo</span>' : '') +
                (h.confidential && !exp ? '<span class="io-xbadge io-xbadge--conf">Confidencial</span>' : '') + '</span>' +
                '<span class="io-hist__meta">' + esc(metaTxt) + '</span></span></div></td>' +
                '<td>' + esc(fmtDate(h.created_at)) + '</td>' +
                '<td>' + esc(cfg.userName || 'Tú') + '</td>' +
                '<td style="text-align:right;font-variant-numeric:tabular-nums">' + fmtInt(h.rows) + '</td>' +
                '<td><span class="io-until io-until--' + u[1] + '"><i></i>' + esc(u[0]) + '</span></td>' +
                '<td class="io-hist__acts">' + (exp
                    ? '<button type="button" class="io-btn" data-hist-again="' + h.id + '">' + svg(I.refresh, 14) + 'Exportar de nuevo</button>'
                    : '<button type="button" class="io-btn" data-hist-dl="' + h.id + '">' + svg(I.download, 14) + 'Volver a descargar</button>') + '</td></tr>';
        }).join('') : '<tr><td colspan="6" style="padding:20px 14px;font-size:12.5px;color:#4b5563">No has exportado nada en los últimos 7 días.</td></tr>';
        $('[data-exp-histsum]').textContent = hist.length + ' ' + (hist.length === 1 ? 'archivo' : 'archivos') + ' · se borran solos a los 7 días';
    }
    function downloadHistory(id) {
        var h = (hist || []).filter(function (x) { return x.id === id; })[0];
        if (!h) return;
        status('Descargando ' + h.file_name + '…', 'ok', { timeout: 4000 });
        var a = document.createElement('a'); a.href = h.download_url; a.download = h.file_name || '';
        document.body.appendChild(a); a.click(); a.remove();
    }
    function runAgain(id) {
        var h = (hist || []).filter(function (x) { return x.id === id; })[0];
        if (!h || !meta) return;
        var o = h.options || {};
        st.tplSel = null; st.tplSig = null;
        var skipped = applyConfig(h.columns, h.format, o);
        st.scope = o.scope || 'all';
        var name = (h.file_name || '').replace(/\.(xlsx|csv|pdf)$/i, '');
        $('[data-exp-filename]').value = name || ('productos_' + today());
        showTab('config');
        render();
        if (skipped.length) { status('Se omitieron columnas sin permiso: ' + skipped.join(', '), 'warning'); }
        run({ filters: o.filters || '', ids: o.ids || [] });
    }

    document.addEventListener('sap:action', function (e) {
        if (e.detail && e.detail.id === 'export') { if (!panel.hidden && st.tab === 'config') { close(); status('Listo', 'info'); } else open('config'); }
        if (e.detail && e.detail.id === 'export-history') open('hist');
    });
    document.addEventListener('keydown', function (e) {
        if (e.ctrlKey && e.shiftKey && (e.key === 'E' || e.key === 'e') && !e.defaultPrevented) {
            if (document.querySelector('[data-sap-action="export"]')) return; // el shell ya lo convierte en sap:action
            e.preventDefault(); open('config');
        }
        if (e.key === 'Escape' && !panel.hidden && !document.querySelector('.sap-dialog')) close();
    });
    window.addEventListener('resize', function () { if (!panel.hidden) place(); });
    window.SAP_EXPORT = { open: open, close: close, history: function () { open('hist'); } };
})();
