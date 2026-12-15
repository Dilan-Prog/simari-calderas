/*
 * Panel «Exportar negocios» — vista SAP de Negocios (v2). Diseño: VentasCRM-deals.dc.html, pantalla
 * «exportar» (panel lateral). Cambios aprobados: CSV (el del diseño) + Excel, columnas extra apagadas
 * por omisión, sin pestaña «Historial» (diferida).
 *
 *   DealsV2.openExport({scope: 'todos'|'filtrados'|'seleccionados', ids: [...], filters: {...}, format?: 'csv'|'xlsx'})
 *
 * Ctrl+Enter exporta, Esc cierra. Depende de sap-shell.js (window.SAP). Markup: partials/export-panel.
 */
(function () {
    'use strict';
    // Los parciales se dibujan antes que <x-sap.page>, así que este script puede cargar antes que sap-shell.js:
    // si SAP aún no existe, se arranca cuando termina de cargar la página.
    function boot() {
        window.DealsV2 = window.DealsV2 || {};
        if (window.DealsV2.openExport) return;

        var root = document.querySelector('[data-dv2-export]');
        if (!root || !window.SAP) return;

        var esc = SAP.util.esc;
        var urls = { columns: root.getAttribute('data-columns-url'), exp: root.getAttribute('data-export-url') };
        var $ = function (sel) { return root.querySelector(sel); };
        var ui = {
            headsub: $('[data-ex-headsub]'), scopes: $('[data-ex-scopes]'), formats: $('[data-ex-formats]'),
            name: $('[data-ex-name]'), ext: $('[data-ex-ext]'), colcount: $('[data-ex-colcount]'), q: $('[data-ex-q]'),
            groups: $('[data-ex-groups]'), running: $('[data-ex-running]'), idle: $('[data-ex-idle]'), runtext: $('[data-ex-runtext]'),
            pct: $('[data-ex-pct]'), bar: $('[data-ex-bar]'), summain: $('[data-ex-summain]'), sumsub: $('[data-ex-sumsub]'),
            err: $('[data-ex-err]'), go: $('[data-ex-go]')
        };
        var SCOPE_IN = { todos: 'todos', all: 'todos', filtrados: 'filtrados', filtered: 'filtrados', filt: 'filtrados', seleccionados: 'seleccionados', selected: 'seleccionados', sel: 'seleccionados' };
        var FORMATS = [
            { id: 'csv', label: 'CSV', ext: '.csv', help: 'Texto separado por comas (UTF-8)' },
            { id: 'xlsx', label: 'Excel', ext: '.xlsx', help: 'Libro de Excel' }
        ];

        var st = null;          // estado del panel abierto
        var catalog = null;     // {groups, columns, filename}
        var prevFocus = null;
        var lastFile = null;

        function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
        function nrm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
        function hasFilters(f) {
            return Object.keys(f || {}).some(function (k) { var v = f[k]; return v !== null && v !== undefined && v !== '' && v !== false && v !== 0 && v !== '0' && !(Array.isArray(v) && !v.length); });
        }
        function filtersQuery(f) {
            var p = [];
            Object.keys(f || {}).forEach(function (k) {
                var v = f[k];
                if (v === null || v === undefined || v === '' || v === false) return;
                p.push('filters[' + encodeURIComponent(k) + ']=' + encodeURIComponent(v === true ? '1' : v));
            });
            return p.join('&');
        }
        function fmt() { return FORMATS.filter(function (f) { return f.id === st.format; })[0] || FORMATS[0]; }
        function scopeCount() {
            if (st.scope === 'seleccionados') return st.ids.length;
            if (st.scope === 'filtrados') return st.counts.filtered || 0;
            return st.counts.all || 0;
        }
        function fileName() { return (ui.name.value.trim() || catalog.filename) + fmt().ext; }

        /** Las barras del diseño quedan visibles: el panel empieza bajo la barra de acciones y termina sobre la barra de estado. */
        function place() {
            var bar = document.querySelector('.sap-actionbar');
            var status = document.querySelector('.sap-statusbar');
            var top = bar ? Math.max(0, Math.round(bar.getBoundingClientRect().bottom)) : 108;
            var bottom = status ? Math.max(0, Math.round(window.innerHeight - status.getBoundingClientRect().top)) : 28;
            root.style.setProperty('--dv2-ex-top', top + 'px');
            root.style.setProperty('--dv2-ex-bottom', bottom + 'px');
        }

        // ── Render ──────────────────────────────────────────────────────────────

        function radioDot() { return '<span class="dv2-ex__dot" aria-hidden="true"><span></span></span>'; }

        function renderScopes() {
            var filt = st.counts.filtered;
            var list = [
                ['todos', 'Todos', st.counts.all || 0, 'Todo el listado, sin filtros', false],
                ['filtrados', 'Filtrados', filt || 0, st.filtered ? 'Con los filtros activos del listado' : 'No hay filtros activos en el listado', !st.filtered || !filt],
                ['seleccionados', 'Seleccionados', st.ids.length, st.ids.length ? 'Las filas marcadas en la tabla' : 'Marca filas en la tabla', !st.ids.length]
            ];
            ui.scopes.innerHTML = list.map(function (s) {
                return '<button type="button" role="radio" class="dv2-ex__scope" data-scope="' + s[0] + '" aria-checked="' + (st.scope === s[0]) + '"' + (s[4] ? ' disabled' : '') + '>' +
                    radioDot() + '<span class="dv2-ex__scopebody"><span class="dv2-ex__scopetop"><b>' + s[1] + '</b><span class="dv2-ex__count">' + s[2] + '</span></span>' +
                    '<span class="dv2-ex__scopesub">' + esc(s[3]) + '</span></span></button>';
            }).join('');
        }

        function renderFormats() {
            ui.formats.innerHTML = FORMATS.map(function (f) {
                return '<button type="button" role="radio" class="dv2-ex__fmt" data-format="' + f.id + '" aria-checked="' + (st.format === f.id) + '" title="' + esc(f.help) + '">' +
                    esc(f.label) + ' <span>' + esc(f.ext) + '</span></button>';
            }).join('');
            ui.ext.textContent = fmt().ext;
        }

        function renderGroups() {
            var q = nrm(ui.q.value.trim());
            var any = false;
            ui.groups.innerHTML = catalog.groups.map(function (g) {
                var cols = catalog.columns.filter(function (c) { return c.group === g.id; });
                var shown = cols.filter(function (c) { return !q || nrm(c.label).indexOf(q) >= 0; });
                if (shown.length) any = true;
                var n = cols.filter(function (c) { return st.cols[c.id]; }).length;
                var allOn = n === cols.length;
                return '<div class="dv2-ex__group"' + (shown.length ? '' : ' hidden') + '>' +
                    '<div class="dv2-ex__ghead"><b>' + esc(g.label) + '</b><span>' + n + ' de ' + cols.length + '</span>' +
                    '<button type="button" class="dv2-ex__gbtn" data-group="' + g.id + '" data-on="' + (allOn ? '0' : '1') + '">' + (allOn ? 'Ninguna' : 'Todas') + '</button></div>' +
                    '<div class="dv2-ex__gcols">' + shown.map(function (c) {
                        return '<label class="dv2-ex__c"><input type="checkbox" data-col="' + c.id + '"' + (st.cols[c.id] ? ' checked' : '') + '>' + esc(c.label) + '</label>';
                    }).join('') + '</div></div>';
            }).join('') + '<div class="dv2-ex__nomatch"' + (q && !any ? '' : ' hidden') + '>Ninguna columna coincide con «' + esc(ui.q.value.trim()) + '».</div>';
        }

        function selectedCols() { return catalog.columns.filter(function (c) { return st.cols[c.id]; }).map(function (c) { return c.id; }); }

        function renderSummary() {
            var n = scopeCount();
            var c = selectedCols().length;
            ui.colcount.textContent = c + ' de ' + catalog.columns.length + ' columnas';
            ui.headsub.textContent = plural(n, 'registro', 'registros') + ' · ' + plural(c, 'columna', 'columnas') + ' · ' + fmt().label;
            ui.summain.textContent = plural(n, 'registro', 'registros') + ' · ' + plural(c, 'columna', 'columnas');
            ui.sumsub.textContent = fileName();
            ui.go.disabled = !c || !n || st.running;
        }

        function renderAll() { renderScopes(); renderFormats(); renderGroups(); renderSummary(); }

        // ── Abrir / cerrar ──────────────────────────────────────────────────────

        function loadCatalog(filters) {
            var q = filtersQuery(filters);
            return SAP.fetchJson(urls.columns + (q ? '?' + q : '')).then(function (r) {
                if (!r.ok || !r.data) throw new Error((r.data && r.data.message) || 'No se pudo preparar la exportación.');
                return r.data;
            });
        }

        function open(o) {
            o = o || {};
            prevFocus = document.activeElement;
            var filters = o.filters || {};
            st = {
                scope: SCOPE_IN[o.scope] || 'todos',
                ids: (o.ids || []).map(Number).filter(Boolean),
                filters: filters,
                filtered: hasFilters(filters),
                counts: { all: 0, filtered: null },
                format: o.format || (st && st.format) || 'csv',
                cols: null,
                running: false,
                ctrl: null
            };
            place();
            root.hidden = false;
            ui.headsub.textContent = 'Contando registros…';
            ui.err.hidden = true;
            SAP.status('Exportar negocios: elige alcance, formato y columnas', 'info');
            loadCatalog(filters).then(function (data) {
                var keep = catalog && catalog._cols;
                catalog = data;
                catalog._cols = keep;
                st.counts = data.counts || st.counts;
                // La configuración de columnas se conserva entre aperturas; la primera vez, la del diseño.
                st.cols = {};
                data.columns.forEach(function (c) { st.cols[c.id] = keep ? !!keep[c.id] : !!c.default; });
                if (!ui.name.value.trim() || ui.name.getAttribute('data-auto') === '1') { ui.name.value = data.filename; ui.name.setAttribute('data-auto', '1'); }
                if (st.scope === 'seleccionados' && !st.ids.length) st.scope = 'todos';
                if (st.scope === 'filtrados' && !(st.filtered && st.counts.filtered)) st.scope = 'todos';
                renderAll();
                var first = ui.scopes.querySelector('[aria-checked="true"]') || ui.scopes.querySelector('button:not([disabled])');
                if (first) first.focus();
            }).catch(function (e) {
                ui.headsub.textContent = '';
                ui.err.textContent = e.message;
                ui.err.hidden = false;
            });
        }

        function close(msg) {
            if (!st) return;
            if (st.ctrl) st.ctrl.abort();
            if (catalog && st.cols) catalog._cols = st.cols;
            st = null;
            root.hidden = true;
            SAP.status(msg || 'Regresaste a Negocios', 'info');
            if (prevFocus && prevFocus.focus) { try { prevFocus.focus(); } catch (e) {} }
        }

        // ── Exportar ────────────────────────────────────────────────────────────

        function setRunning(on, file) {
            st.running = on;
            ui.running.hidden = !on;
            ui.idle.hidden = on;
            if (on) {
                ui.runtext.textContent = 'Generando ' + file + '…';
                ui.pct.textContent = '60 %';
                ui.bar.style.width = '60%';
            }
            renderSummary();
        }

        function doExport() {
            if (!st || st.running || !catalog) return;
            var cols = selectedCols();
            if (!cols.length || !scopeCount()) return;
            var file = fileName();
            var body = { scope: st.scope, format: st.format, columns: cols, filename: ui.name.value.trim() || catalog.filename };
            if (st.scope === 'seleccionados') body.ids = st.ids;
            if (st.scope === 'filtrados') body.filters = st.filters;
            var ctrl = window.AbortController ? new AbortController() : null;
            st.ctrl = ctrl;
            ui.err.hidden = true;
            setRunning(true, file);
            SAP.status('Exportando ' + plural(scopeCount(), 'registro', 'registros') + '… 60 %', 'info');

            fetch(urls.exp, {
                method: 'POST', credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined,
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': SAP.util.csrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json' },
                body: JSON.stringify(body)
            }).then(function (r) {
                var type = r.headers.get('Content-Type') || '';
                if (!r.ok || type.indexOf('application/json') >= 0) {
                    return r.text().then(function (t) {
                        var m = 'No se pudo exportar.';
                        try { m = JSON.parse(t).message || m; } catch (e) {}
                        throw new Error(m);
                    });
                }
                var cd = r.headers.get('Content-Disposition') || '';
                var m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd);
                var name = m ? decodeURIComponent(m[1]) : file;
                return r.blob().then(function (blob) { return { blob: blob, name: name }; });
            }).then(function (f) {
                if (lastFile && lastFile.url) URL.revokeObjectURL(lastFile.url);
                lastFile = { url: URL.createObjectURL(f.blob), name: f.name };
                var download = function () { var a = document.createElement('a'); a.href = lastFile.url; a.download = lastFile.name; document.body.appendChild(a); a.click(); a.remove(); };
                ui.pct.textContent = '100 %';
                ui.bar.style.width = '100%';
                download();
                if (st) { setRunning(false); close('Exportación lista · ' + f.name); }
                SAP.status('Exportación lista · ' + f.name, 'ok', { actions: [{ label: 'Descargar', onClick: download }] });
            }).catch(function (e) {
                if (!st) return;
                setRunning(false);
                if (e && e.name === 'AbortError') { SAP.status('Exportación cancelada', 'warn'); return; }
                ui.err.textContent = e.message || 'No se pudo exportar.';
                ui.err.hidden = false;
                SAP.status(e.message || 'No se pudo exportar.', 'bad');
            });
        }

        // ── Eventos ─────────────────────────────────────────────────────────────

        root.addEventListener('mousedown', function (e) { if (e.target === root && st && !st.running) close(); });
        root.addEventListener('click', function (e) {
            if (!st) return;
            var t = e.target.closest('button');
            if (!t) return;
            if (t.hasAttribute('data-ex-close')) return close();
            if (t.hasAttribute('data-ex-go')) return doExport();
            if (t.hasAttribute('data-ex-cancelrun')) { if (st.ctrl) st.ctrl.abort(); return; }
            if (!catalog || !st.cols) return;
            if (t.hasAttribute('data-scope') && !t.disabled) { st.scope = t.getAttribute('data-scope'); renderScopes(); renderSummary(); return; }
            if (t.hasAttribute('data-format')) { st.format = t.getAttribute('data-format'); renderFormats(); renderSummary(); return; }
            if (t.hasAttribute('data-ex-all') || t.hasAttribute('data-ex-none')) {
                var on = t.hasAttribute('data-ex-all');
                catalog.columns.forEach(function (c) { st.cols[c.id] = on; });
                renderGroups(); renderSummary(); return;
            }
            if (t.hasAttribute('data-group')) {
                var g = t.getAttribute('data-group'), v = t.getAttribute('data-on') === '1';
                catalog.columns.forEach(function (c) { if (c.group === g) st.cols[c.id] = v; });
                renderGroups(); renderSummary();
            }
        });
        root.addEventListener('change', function (e) {
            var c = e.target.closest('[data-col]');
            if (!c || !st || !st.cols) return;
            st.cols[c.getAttribute('data-col')] = c.checked;
            renderGroups(); renderSummary();
            var again = root.querySelector('[data-col="' + c.getAttribute('data-col') + '"]');
            if (again) again.focus();
        });
        ui.q.addEventListener('input', function () { if (st && st.cols) renderGroups(); });
        ui.name.addEventListener('input', function () { ui.name.setAttribute('data-auto', '0'); if (st && catalog) renderSummary(); });
        document.addEventListener('keydown', function (e) {
            if (!st || root.hidden) return;
            if (SAP.dialog && SAP.dialog.top && SAP.dialog.top()) return;
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); e.stopPropagation(); doExport(); return; }
            if (e.key === 'Escape') {
                e.preventDefault(); e.stopPropagation();
                if (st.running && st.ctrl) st.ctrl.abort(); else close();
                return;
            }
            if (e.key === 'Tab') {
                var f = Array.prototype.slice.call(root.querySelectorAll('button:not([disabled]), input:not([disabled])')).filter(function (n) { return n.offsetParent !== null; });
                if (!f.length) return;
                if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
                else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
            }
        }, true);
        window.addEventListener('resize', function () { if (st) place(); });

        window.DealsV2.openExport = open;
        window.DealsV2.closeExport = function () { close(); };
    }
    if (window.SAP || document.readyState !== 'loading') boot(); else document.addEventListener('DOMContentLoaded', boot);
})();
