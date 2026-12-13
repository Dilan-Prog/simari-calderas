/*
 * Panel «Exportar productos» (vista SAP). Se abre con la acción `export`
 * (sap:action) o Ctrl+Shift+E. Alcance: todos / filtrados (query string del
 * listado) / seleccionados (SAP.selection). El servidor vuelve a revisar las
 * columnas (Costo solo con «Ver costos»). ES2017, sin dependencias.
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

    var meta = null;           // {groups, columns, can_see_costs, counts}
    var byId = {};
    var st = { scope: 'all', format: 'xlsx', resubible: false, lang: 'es', order: [], search: '', tab: 'config', tplSel: null };
    var templates = [];        // plantillas propias y compartidas
    var hist = null;           // historial (7 días), se carga al abrir la pestaña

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
    function filtersQuery() { return window.location.search.replace(/^\?/, ''); }
    function filterChips() {
        var chips = [];
        new URLSearchParams(filtersQuery()).forEach(function (v, k) {
            if (v !== '' && ['page', 'per_page', 'sort', 'view', 'variant', 'layout'].indexOf(k) === -1) chips.push(k.replace(/\[\]$/, '') + ': ' + v);
        });
        return chips;
    }

    function open() {
        panel.hidden = false;
        if (!$('[data-exp-filename]').value) $('[data-exp-filename]').value = 'productos_' + today();
        var load = meta ? Promise.resolve() : fetch(cfg.routes.columns + '?filters=' + encodeURIComponent(filtersQuery()), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                meta = d;
                d.columns.forEach(function (c) { byId[c.id] = c; });
                st.order = d.columns.filter(function (c) { return c.allowed; }).map(function (c) { return c.id; });
            });
        if (cfg.routes.templates) loadTemplates();
        if (cfg.routes.history) loadHistory();
        load.then(function () {
            var sel = selection();
            var chips = filterChips();
            st.scope = sel.length ? 'selected' : (chips.length ? 'filtered' : 'all');
            $('[data-exp-count-all]').textContent = '(' + meta.counts.all + ')';
            $('[data-exp-count-filtered]').textContent = meta.counts.filtered != null ? '(' + meta.counts.filtered + ')' : '(sin filtros)';
            $('[data-exp-count-selected]').textContent = '(' + sel.length + ')';
            $('[data-exp-chips]').innerHTML = chips.map(function (c) { return '<span>' + esc(c) + '</span>'; }).join('');
            panel.querySelector('input[name="sapExpScope"][value="filtered"]').disabled = !chips.length;
            panel.querySelector('input[name="sapExpScope"][value="selected"]').disabled = !sel.length;
            render();
            var first = panel.querySelector('input[name="sapExpScope"]:checked');
            if (first) first.focus();
        });
    }
    function close() { panel.hidden = true; }

    function rowCount() {
        if (!meta) return 0;
        if (st.scope === 'selected') return selection().length;
        if (st.scope === 'filtered') return meta.counts.filtered || 0;
        return meta.counts.all;
    }
    function effectiveOrder() {
        if (!st.resubible || st.format === 'pdf') return st.order.slice();
        var keep = st.order.filter(function (id) { return byId[id] && byId[id].resubible; });
        ['sku', 'nombre'].forEach(function (k) { if (keep.indexOf(k) === -1) keep.unshift(k); });
        return keep;
    }

    function render() {
        if (!meta) return;
        $$('input[name="sapExpScope"]').forEach(function (r) { r.checked = r.value === st.scope; });
        var resub = st.resubible && st.format !== 'pdf';
        $$('[data-exp-format] button').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-v') === st.format); });
        $$('[data-exp-lang] button').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-v') === (resub ? 'es' : st.lang)); b.disabled = resub; });
        $('[data-exp-resubible]').disabled = st.format === 'pdf';
        $('[data-exp-resubible]').checked = resub;
        $('[data-exp-headings]').disabled = resub; if (resub) $('[data-exp-headings]').checked = true;
        $('[data-exp-split]').disabled = resub; if (resub) $('[data-exp-split]').checked = false;

        var order = effectiveOrder();
        var q = st.search.toLowerCase();
        $('[data-exp-groups]').innerHTML = Object.keys(meta.groups).map(function (g) {
            var cols = meta.columns.filter(function (c) { return c.group === g && (!q || (c.es + ' ' + c.en).toLowerCase().indexOf(q) > -1); });
            if (!cols.length) return '';
            return '<div class="sap-exp__group"><div class="sap-exp__group-head"><span>' + esc(meta.groups[g]) + '</span>' +
                '<button type="button" class="sap-exp__mini" data-g-all="' + g + '">Marcar todas</button><button type="button" class="sap-exp__mini" data-g-none="' + g + '">Quitar todas</button></div>' +
                cols.map(function (c) {
                    var locked = !c.allowed || (resub && !c.resubible) || (resub && (c.id === 'sku' || c.id === 'nombre'));
                    var tags = '';
                    if (c.key) tags += ' <span class="sap-exp__tag sap-exp__tag--key">Llave</span>';
                    if (c.sensitive) tags += ' <span class="sap-exp__tag sap-exp__tag--sens">Sensible</span>';
                    if (c.new) tags += ' <span class="sap-exp__tag sap-exp__tag--new">Nueva</span>';
                    if (!c.allowed) tags += ' <span class="sap-exp__tag">Sin permiso</span>';
                    if (!c.resubible) tags += ' <span class="sap-exp__tag">No re-subible</span>';
                    return '<label class="sap-exp__col"' + (locked ? ' aria-disabled="true"' : '') + '><input type="checkbox" data-col="' + c.id + '"' +
                        (order.indexOf(c.id) > -1 ? ' checked' : '') + (locked ? ' disabled' : '') + '> ' + esc(st.lang === 'en' && !resub ? c.en : c.es) + tags + '</label>';
                }).join('') + '</div>';
        }).join('');

        $('[data-exp-order]').innerHTML = order.map(function (id, i) {
            return '<li draggable="true" data-o="' + id + '"><span>' + esc(byId[id] ? byId[id].es : id) + '</span>' +
                '<button type="button" class="sap-exp__mini" data-up="' + i + '" aria-label="Subir">↑</button>' +
                '<button type="button" class="sap-exp__mini" data-down="' + i + '" aria-label="Bajar">↓</button>' +
                '<button type="button" class="sap-exp__mini" data-rm="' + id + '" aria-label="Quitar">×</button></li>';
        }).join('');

        var warn = [];
        if (!meta.can_see_costs) warn.push('Costo no se exporta: tu rol no tiene el permiso «Ver costos».');
        if (st.format === 'pdf' && order.length > 8) warn.push('El PDF con más de 8 columnas puede quedar apretado; considera Excel.');
        $('[data-exp-warn]').innerHTML = warn.map(function (w) { return '<div class="sap-exp__warn">' + esc(w) + '</div>'; }).join('');

        if (order.indexOf('costo') > -1) warn.push('Incluyes Costo, un dato sensible. Solo los roles con permiso «Ver costos» pueden exportarlo. El archivo quedará marcado «Confidencial» en el historial.');
        $('[data-exp-warn]').innerHTML = warn.map(function (w) { return '<div class="sap-exp__warn">' + esc(w) + '</div>'; }).join('');
        renderTemplates();

        $('[data-exp-colcount]').textContent = '(' + order.length + ' de ' + meta.columns.length + ')';
        var name = ($('[data-exp-filename]').value || '').trim();
        $('[data-exp-summary]').textContent = rowCount() + ' filas × ' + order.length + ' columnas · ' + (name || '—') + '.' + st.format;
        $('[data-exp-run]').disabled = !order.length || !name || rowCount() === 0;
    }

    // ── eventos ─────────────────────────────────────────────────
    panel.addEventListener('change', function (e) {
        var t = e.target;
        if (t.name === 'sapExpScope') st.scope = t.value;
        else if (t.hasAttribute('data-exp-resubible')) st.resubible = t.checked;
        else if (t.hasAttribute('data-col')) {
            var id = t.getAttribute('data-col');
            if (t.checked && st.order.indexOf(id) === -1) st.order.push(id);
            if (!t.checked) st.order = st.order.filter(function (x) { return x !== id; });
        }
        render();
    });
    panel.addEventListener('input', function (e) {
        if (e.target.hasAttribute('data-exp-search')) { st.search = e.target.value; render(); }
        if (e.target.hasAttribute('data-exp-filename')) render();
    });
    panel.addEventListener('click', function (e) {
        var t = e.target.closest('button,[data-exp-close]');
        if (!t) return;
        if (t.hasAttribute('data-exp-close')) return close();
        if (t.hasAttribute('data-exp-tab')) return showTab(t.getAttribute('data-exp-tab'));
        if (t.hasAttribute('data-tpl')) return applyTemplate(Number(t.getAttribute('data-tpl')));
        if (t.hasAttribute('data-exp-tpl-new')) { $('[data-exp-tpl-form]').hidden = false; $('[data-exp-tpl-name]').focus(); return; }
        if (t.hasAttribute('data-exp-tpl-cancel')) { $('[data-exp-tpl-form]').hidden = true; return; }
        if (t.hasAttribute('data-exp-tpl-save')) return saveTemplate();
        if (t.hasAttribute('data-exp-tpl-update')) return updateTemplate();
        if (t.hasAttribute('data-exp-tpl-delete')) return deleteTemplate();
        if (t.hasAttribute('data-hist-again')) return runAgain(Number(t.getAttribute('data-hist-again')));
        if (t.closest('[data-exp-format]')) { st.format = t.getAttribute('data-v'); return render(); }
        if (t.closest('[data-exp-lang]')) { st.lang = t.getAttribute('data-v'); return render(); }
        var allowed = meta.columns.filter(function (c) { return c.allowed; });
        if (t.hasAttribute('data-exp-all')) { st.order = allowed.map(function (c) { return c.id; }); return render(); }
        if (t.hasAttribute('data-exp-none')) { st.order = []; return render(); }
        if (t.hasAttribute('data-exp-visible')) { useVisible(); return render(); }
        if (t.hasAttribute('data-g-all')) {
            var g = t.getAttribute('data-g-all');
            allowed.forEach(function (c) { if (c.group === g && st.order.indexOf(c.id) === -1) st.order.push(c.id); });
            return render();
        }
        if (t.hasAttribute('data-g-none')) {
            var gn = t.getAttribute('data-g-none');
            st.order = st.order.filter(function (id) { return !byId[id] || byId[id].group !== gn; });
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
    var dragId = null;
    panel.addEventListener('dragstart', function (e) { var li = e.target.closest('[data-o]'); if (li) { dragId = li.getAttribute('data-o'); e.dataTransfer.effectAllowed = 'move'; } });
    panel.addEventListener('dragover', function (e) { if (dragId && e.target.closest('[data-o]')) e.preventDefault(); });
    panel.addEventListener('drop', function (e) {
        var li = e.target.closest('[data-o]');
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
        if (ids.length) st.order = ids;
    }

    function run(override) {
        override = override || {};
        var order = effectiveOrder();
        var body = new FormData();
        body.append('scope', st.scope);
        body.append('format', st.format);
        body.append('filters', override.filters != null ? override.filters : filtersQuery());
        if (st.tplSel) body.append('template_id', st.tplSel);
        body.append('resubible', st.resubible && st.format !== 'pdf' ? '1' : '0');
        body.append('filename', $('[data-exp-filename]').value.trim());
        body.append('headings', $('[data-exp-headings]').checked ? '1' : '0');
        body.append('lang', st.lang);
        body.append('split_additional', $('[data-exp-split]').checked ? '1' : '0');
        if (st.scope === 'selected') body.append('ids', (override.ids || selection()).join(','));
        order.forEach(function (id) { body.append('columns[]', id); });

        var btn = $('[data-exp-run]');
        btn.disabled = true; btn.textContent = 'Exportando…';
        status('Generando el archivo…', 'info');
        fetch(cfg.routes.export, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                if (!r.ok) return r.json().catch(function () { return {}; }).then(function (d) { throw new Error(d.message || ('Error ' + r.status)); });
                var cd = r.headers.get('Content-Disposition') || '';
                var m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd);
                var name = m ? decodeURIComponent(m[1]) : ($('[data-exp-filename]').value.trim() + '.' + st.format);
                return r.blob().then(function (blob) { return { blob: blob, name: name }; });
            })
            .then(function (f) {
                var url = URL.createObjectURL(f.blob);
                var download = function () { var a = document.createElement('a'); a.href = url; a.download = f.name; document.body.appendChild(a); a.click(); a.remove(); };
                download();
                close();
                hist = null;
                if (cfg.routes.history) loadHistory();
                status('Exportación lista: ' + f.name, 'ok', { actions: [{ label: 'Descargar', onClick: download }], timeout: 15000 });
            })
            .catch(function (err) { status(err.message, 'error'); if (SAP.toast) SAP.toast(err.message, 'error'); })
            .then(function () { btn.textContent = 'Exportar'; render(); });
    }

    // ── pestañas ────────────────────────────────────────────────
    function showTab(tab) {
        st.tab = tab;
        $$('[data-exp-tab]').forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-exp-tab') === tab ? 'true' : 'false'); });
        $$('[data-exp-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-exp-pane') !== tab; });
        var foot = $('[data-exp-foot]'); if (foot) foot.hidden = tab !== 'config';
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
            var who = t.mine ? (t.shared ? 'compartida' : 'privada') : (t.owner ? 'de ' + t.owner : 'compartida');
            return '<button type="button" class="sap-exp__tpl' + (t.id === st.tplSel ? ' is-on' : '') + '" data-tpl="' + t.id + '">' + esc(t.name) + '<small>' + esc(who) + '</small></button>';
        }).join('') : '<small style="color:#6b7280">Aún no hay plantillas. Configura la exportación y guárdala.</small>';
        var cur = currentTemplate();
        $('[data-exp-tpl-update]').hidden = !(cur && cur.can_edit);
        $('[data-exp-tpl-delete]').hidden = !(cur && cur.can_edit);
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
        if (st.tplSel === id) { st.tplSel = null; render(); return; }
        st.tplSel = id;
        var skipped = applyConfig(t.columns, t.format, t.options);
        render();
        status('Plantilla «' + t.name + '» aplicada' + (skipped.length ? '. Se omitieron: ' + skipped.join(', ') : ''), skipped.length ? 'warning' : 'info');
    }
    function templateBody(name, shared) {
        return {
            name: name, shared: !!shared, columns: effectiveOrder(), format: st.format,
            options: { resubible: st.resubible && st.format !== 'pdf', headings: $('[data-exp-headings]').checked, lang: st.lang, split_additional: $('[data-exp-split]').checked },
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
            $('[data-exp-tpl-form]').hidden = true; $('[data-exp-tpl-name]').value = ''; $('[data-exp-tpl-shared]').checked = false;
            render();
            status(res.data.message, 'ok');
        });
    }
    function updateTemplate() {
        var cur = currentTemplate();
        if (!cur) return;
        api(cfg.routes.templateItem.replace('__ID__', cur.id), 'PUT', templateBody(cur.name, cur.shared)).then(function (res) {
            if (!res.ok) { status(firstError(res), 'error'); return; }
            templates = templates.map(function (t) { return t.id === cur.id ? res.data.template : t; });
            render();
            status(res.data.message, 'ok');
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
                st.tplSel = null;
                render();
                status(res.data.message, 'ok');
            });
        });
    }

    // ── historial (7 días) ──────────────────────────────────────
    function fmtDate(iso) {
        if (!iso) return '';
        var d = new Date(iso);
        return d.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' }) + ' ' + d.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
    }
    function loadHistory(renderList) {
        var p = hist ? Promise.resolve() : api(cfg.routes.history).then(function (res) { hist = res.ok ? (res.data.runs || []) : []; });
        return p.then(function () {
            var badge = $('[data-exp-histcount]');
            if (badge) { badge.textContent = hist.length; badge.hidden = !hist.length; }
            if (renderList) renderHistory();
        });
    }
    function renderHistory() {
        var ul = $('[data-exp-hist]');
        if (!ul) return;
        ul.innerHTML = hist.length ? hist.map(function (h) {
            var metaTxt = h.format.toUpperCase() + ' · ' + h.rows + ' filas · ' + h.columns.length + ' columnas' + (h.template ? ' · Plantilla «' + h.template + '»' : '');
            return '<li><div><b>' + esc(h.file_name) + (h.confidential ? ' <span class="sap-exp__tag sap-exp__tag--sens">Confidencial</span>' : '') + '</b>' +
                '<small>' + esc(fmtDate(h.created_at)) + ' · ' + esc(metaTxt) + (h.available ? '' : ' · archivo vencido') + '</small></div>' +
                (h.available ? '<a class="sap-exp__mini" href="' + esc(h.download_url) + '">Descargar</a>' : '') +
                '<button type="button" class="sap-exp__mini" data-hist-again="' + h.id + '">Exportar otra vez</button></li>';
        }).join('') : '<li><div><small>No has exportado nada en los últimos 7 días.</small></div></li>';
        $('[data-exp-histnote]').textContent = hist.length + ' archivos · se borran solos a los 7 días. Después hay que exportar de nuevo (la configuración se conserva).';
    }
    function runAgain(id) {
        var h = (hist || []).filter(function (x) { return x.id === id; })[0];
        if (!h || !meta) return;
        var o = h.options || {};
        st.tplSel = null;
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
        if (e.detail && e.detail.id === 'export') open();
    });
    document.addEventListener('keydown', function (e) {
        if (e.ctrlKey && e.shiftKey && (e.key === 'E' || e.key === 'e') && !e.defaultPrevented) {
            if (document.querySelector('[data-sap-action="export"]')) return; // el shell ya lo convierte en sap:action
            e.preventDefault(); open();
        }
        if (e.key === 'Escape' && !panel.hidden && !document.querySelector('.sap-dialog')) close();
    });
    window.SAP_EXPORT = { open: open, close: close, history: function () { open(); showTab('hist'); } };
})();
