/*
 * Capa SAP — ayuda de valores F4 («lupa»). Diálogo ALV con búsqueda, columna
 * Fila, orden por encabezado, teclado, selección simple o múltiple y alta
 * rápida en línea. En pantallas angostas se pinta como hoja inferior.
 *
 * SAP.f4.open({title, entity, url, multi, selected, params, allowCreate,
 *              clearLabel, onSelect(rows), onClear()})
 * Campos <x-sap.f4-field> se conectan solos (data-sap-f4).
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.f4) return;
    var U = SAP.util || {};
    var esc = U.esc || function (s) { return String(s == null ? '' : s); };

    function norm(s) {
        return String(s == null ? '' : s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    }
    function baseUrl(entity) {
        var meta = document.querySelector('meta[name="sap-f4-url"]');
        var tpl = (meta && meta.getAttribute('content')) || '/admin/productos-v2/f4/__ENTITY__';
        return tpl.replace('__ENTITY__', encodeURIComponent(entity));
    }
    function qs(params) {
        var parts = [];
        Object.keys(params || {}).forEach(function (k) {
            var v = params[k];
            if (v == null || v === '') return;
            if (Array.isArray(v)) v.forEach(function (x) { parts.push(encodeURIComponent(k + '[]') + '=' + encodeURIComponent(x)); });
            else parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v));
        });
        return parts.length ? '?' + parts.join('&') : '';
    }

    function open(o) {
        o = o || {};
        var url = o.url || baseUrl(o.entity);
        var multi = !!o.multi;
        var selected = (o.selected || []).map(String);
        var marked = {}; selected.forEach(function (id) { marked[id] = true; });
        var state = { columns: [], rows: [], view: [], active: 0, sortKey: null, sortDir: 1, q: '', createFields: null };

        var wrap = document.createElement('div');
        wrap.className = 'sap-vh__wrap';
        wrap.innerHTML =
            '<div class="sap-vh__search">' +
            '  <input type="search" class="sap-input" placeholder="Buscar…" autocomplete="off" aria-label="Buscar" data-vh-q>' +
            '  <div class="sap-vh__toolbar">' +
            (multi ? '<button type="button" class="sap-btn sap-btn--ghost" data-vh-markall>Marcar visibles</button><button type="button" class="sap-btn sap-btn--ghost" data-vh-unmark>Desmarcar todo</button>' : '') +
            '    <button type="button" class="sap-btn sap-btn--ghost" data-vh-new hidden>+ Nuevo</button>' +
            '  </div>' +
            '</div>' +
            '<div class="sap-vh__form" data-vh-form hidden></div>' +
            '<div class="sap-vh__body" data-vh-body><div class="sap-vh__empty">Cargando…</div></div>';

        var handle = SAP.dialog.open({
            title: o.title || 'Ayuda para entrada',
            hint: '↑ ↓ mover · Enter o doble clic elige · Esc cierra',
            content: wrap,
            layer: 'f4',
            className: 'sap-vh',
            width: o.width || null,
            buttons: [
                { id: 'clear', label: o.clearLabel || 'Limpiar', left: true, onClick: function () { if (o.onClear) o.onClear(); } },
                { id: 'count', label: '', left: true, disabled: true },
                { id: 'cancel', label: 'Cancelar', onClick: function () {} },
                { id: 'ok', label: multi ? 'Aplicar (0)' : 'Seleccionar', primary: true, onClick: function () { return choose(); } }
            ],
            onClose: o.onClose
        });
        // El botón de conteo es solo texto
        var countBtn = handle.buttons.count;
        countBtn.className = 'sap-vh__count';
        countBtn.style.border = '0'; countBtn.style.background = 'none';
        if (o.onClear == null) handle.buttons.clear.style.display = 'none';

        var qInput = wrap.querySelector('[data-vh-q]');
        var body = wrap.querySelector('[data-vh-body]');
        var form = wrap.querySelector('[data-vh-form]');
        var newBtn = wrap.querySelector('[data-vh-new]');
        setTimeout(function () { qInput.focus(); }, 0);

        function load() {
            SAP.fetchJson(url + qs(o.params || {})).then(function (r) {
                if (!r.ok) { body.innerHTML = '<div class="sap-vh__empty">No se pudo cargar la lista (' + r.status + ').</div>'; return; }
                state.columns = r.data.columns || [];
                state.rows = (r.data.rows || []).map(function (row) { row.id = String(row.id); return row; });
                state.createFields = r.data.createFields || null;
                newBtn.hidden = !(o.allowCreate && state.createFields && state.createFields.length);
                var cur = state.rows.findIndex(function (row) { return marked[row.id]; });
                applyView();
                state.active = Math.max(0, state.view.indexOf(state.rows[cur]));
                render();
            });
        }

        function applyView() {
            var q = norm(state.q);
            var rows = state.rows.filter(function (row) {
                if (!q) return true;
                var hay = [row.label].concat(state.columns.map(function (c) { return row[c.key]; })).map(norm).join(' ');
                return q.split(/\s+/).every(function (t) { return hay.indexOf(t) !== -1; });
            });
            if (state.sortKey) {
                var k = state.sortKey, d = state.sortDir;
                rows = rows.slice().sort(function (a, b) {
                    var x = a[k], y = b[k];
                    var nx = parseFloat(String(x).replace(/[^0-9.\-]/g, '')), ny = parseFloat(String(y).replace(/[^0-9.\-]/g, ''));
                    if (!isNaN(nx) && !isNaN(ny) && /^[\s$\d.,\-%]+$/.test(String(x)) && /^[\s$\d.,\-%]+$/.test(String(y))) return (nx - ny) * d;
                    return norm(x).localeCompare(norm(y)) * d;
                });
            }
            state.view = rows;
            if (state.active >= rows.length) state.active = Math.max(0, rows.length - 1);
        }

        function render() {
            var cols = state.columns;
            var inactiveCount = state.rows.filter(function (r) { return r.inactive; }).length;
            var markedCount = Object.keys(marked).filter(function (k) { return marked[k]; }).length;
            countBtn.textContent = state.view.length + ' de ' + state.rows.length + (inactiveCount ? ' · ' + inactiveCount + ' inactivas' : '');
            if (multi) handle.buttons.ok.textContent = 'Aplicar (' + markedCount + ')';
            if (!state.view.length) {
                body.innerHTML = '<div class="sap-vh__empty">' + (state.rows.length ? 'Nada coincide con «' + esc(state.q) + '».' : 'No hay registros.') +
                    (o.allowCreate && state.createFields && state.q ? ' <button type="button" class="sap-btn sap-btn--ghost" data-vh-create-q>Crear «' + esc(state.q) + '»</button>' : '') + '</div>';
                var cq = body.querySelector('[data-vh-create-q]');
                if (cq) cq.addEventListener('click', function () { showForm(state.q); });
                return;
            }
            var h = '<table class="sap-table" role="grid"><thead><tr>';
            if (multi) h += '<th class="sap-col-check"><span class="sr-only">Marcar</span></th>';
            h += '<th class="sap-col-row">Fila</th>';
            cols.forEach(function (c) {
                var s = state.sortKey === c.key ? '<span class="sap-sort">' + (state.sortDir > 0 ? '▲' : '▼') + '</span>' : '';
                h += '<th data-sort="' + esc(c.key) + '"' + (c.type === 'number' ? ' class="is-num"' : '') + '>' + esc(c.label) + s + '</th>';
            });
            h += '</tr></thead><tbody>';
            state.view.forEach(function (row, i) {
                var cls = (i === state.active ? 'is-active' : '') + (row.inactive ? ' is-inactive' : '');
                h += '<tr data-i="' + i + '" class="' + cls + '" aria-selected="' + (i === state.active) + '">';
                if (multi) h += '<td class="sap-col-check"><input type="checkbox" tabindex="-1" ' + (marked[row.id] ? 'checked' : '') + (row.inactive ? ' disabled' : '') + '></td>';
                h += '<td class="sap-col-row">' + (i + 1) + '</td>';
                cols.forEach(function (c, ci) {
                    var v = row[c.key];
                    var tag = '';
                    if (ci === 0 && !multi && selected.indexOf(row.id) !== -1) tag = '<span class="sap-tag sap-tag--current">Actual</span>';
                    h += '<td' + (c.type === 'number' ? ' class="is-num"' : '') + ' title="' + esc(v) + '">' + esc(v) + tag + '</td>';
                });
                h += '</tr>';
            });
            h += '</tbody></table>';
            body.innerHTML = h;
            var act = body.querySelector('tr.is-active');
            if (act && act.scrollIntoView) act.scrollIntoView({ block: 'nearest' });
        }

        function rowStatusMsg(row) {
            SAP.status && SAP.status('«' + (row.label || row.id) + '» está inactiva: actívala para poder elegirla.', 'warn');
        }

        function toggle(row) {
            if (row.inactive) { rowStatusMsg(row); return; }
            marked[row.id] = !marked[row.id];
            render();
        }

        function choose() {
            if (multi) {
                var ids = Object.keys(marked).filter(function (k) { return marked[k]; });
                var rows = ids.map(function (id) {
                    return state.rows.find(function (r) { return r.id === id; }) || { id: id, label: id };
                });
                o.onSelect && o.onSelect(rows);
                return true;
            }
            var row = state.view[state.active];
            if (!row) return false;
            if (row.inactive) { rowStatusMsg(row); return false; }
            o.onSelect && o.onSelect([row]);
            return true;
        }

        body.addEventListener('click', function (e) {
            var th = e.target.closest('th[data-sort]');
            if (th) {
                var k = th.getAttribute('data-sort');
                if (state.sortKey === k) state.sortDir = -state.sortDir; else { state.sortKey = k; state.sortDir = 1; }
                applyView(); render(); return;
            }
            var tr = e.target.closest('tr[data-i]');
            if (!tr) return;
            state.active = +tr.getAttribute('data-i');
            var row = state.view[state.active];
            if (multi) toggle(row); else render();
        });
        body.addEventListener('dblclick', function (e) {
            var tr = e.target.closest('tr[data-i]');
            if (!tr) return;
            state.active = +tr.getAttribute('data-i');
            if (!multi && choose()) handle.close('select');
        });

        qInput.addEventListener('input', function () {
            state.q = qInput.value; state.active = 0; applyView(); render();
        });

        handle.el.addEventListener('keydown', function (e) {
            if (!form.hidden && form.contains(e.target)) {
                if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); hideForm(); }
                return;
            }
            var n = state.view.length;
            if (e.key === 'ArrowDown') { e.preventDefault(); state.active = Math.min(n - 1, state.active + 1); render(); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); state.active = Math.max(0, state.active - 1); render(); }
            else if (e.key === 'Home' && e.target !== qInput) { e.preventDefault(); state.active = 0; render(); }
            else if (e.key === 'End' && e.target !== qInput) { e.preventDefault(); state.active = Math.max(0, n - 1); render(); }
            else if (e.key === ' ' && multi && e.target !== qInput) { e.preventDefault(); if (state.view[state.active]) toggle(state.view[state.active]); }
            else if (e.key === 'Enter') {
                if (e.target.tagName === 'BUTTON') return;
                e.preventDefault();
                if (multi && !(e.ctrlKey || e.metaKey)) {
                    if (e.target === qInput && !n && o.allowCreate && state.createFields && state.q) { showForm(state.q); return; }
                    if (state.view[state.active]) toggle(state.view[state.active]);
                    return;
                }
                if (!n && o.allowCreate && state.createFields && state.q) { showForm(state.q); return; }
                if (choose()) handle.close('select');
            }
        });

        if (multi) {
            wrap.querySelector('[data-vh-markall]').addEventListener('click', function () {
                state.view.forEach(function (r) { if (!r.inactive) marked[r.id] = true; }); render();
            });
            wrap.querySelector('[data-vh-unmark]').addEventListener('click', function () { marked = {}; render(); });
        }

        // ----- alta rápida -----
        function hideForm() { form.hidden = true; form.innerHTML = ''; qInput.focus(); }
        function showForm(prefill) {
            var f = state.createFields || [];
            var h = '';
            f.forEach(function (fd, i) {
                h += '<label class="sap-field" style="margin:0"><span class="sap-label">' + esc(fd.label) + (fd.required ? '<span class="sap-label__req">*</span>' : '') + '</span>' +
                    '<input class="sap-input" data-key="' + esc(fd.key) + '"' + (fd.maxlength ? ' maxlength="' + fd.maxlength + '"' : '') +
                    (i === 0 && prefill ? ' value="' + esc(prefill) + '"' : '') + '></label>';
            });
            h += '<div class="sap-vh__form-actions"><button type="button" class="sap-btn sap-btn--primary" data-vh-save>Guardar</button><button type="button" class="sap-btn sap-btn--ghost" data-vh-cancel>Cancelar</button></div><div class="sap-vh__error" data-vh-err></div>';
            form.innerHTML = h;
            form.hidden = false;
            var first = form.querySelector('input'); if (first) first.focus();
            form.querySelector('[data-vh-cancel]').addEventListener('click', hideForm);
            form.querySelector('[data-vh-save]').addEventListener('click', submitForm);
            form.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); submitForm(); } });
        }
        function submitForm() {
            var payload = {};
            form.querySelectorAll('input[data-key]').forEach(function (i) { payload[i.getAttribute('data-key')] = i.value.trim(); });
            var err = form.querySelector('[data-vh-err]');
            err.textContent = '';
            SAP.fetchJson(url, { method: 'POST', body: payload }).then(function (r) {
                if (!r.ok) {
                    var msg = (r.data && r.data.errors) ? Object.keys(r.data.errors).map(function (k) { return r.data.errors[k][0]; }).join(' ') : ((r.data && r.data.message) || 'No se pudo guardar.');
                    err.textContent = msg; return;
                }
                var row = r.data.row || r.data;
                row.id = String(row.id);
                var exists = state.rows.findIndex(function (x) { return x.id === row.id; });
                if (exists === -1) state.rows.unshift(row); else state.rows[exists] = row;
                hideForm();
                state.q = ''; qInput.value = '';
                applyView();
                state.active = Math.max(0, state.view.indexOf(row));
                if (multi) marked[row.id] = true;
                render();
                SAP.status && SAP.status('Se creó «' + (row.label || row.id) + '».', 'ok');
            });
        }
        newBtn.addEventListener('click', function () { showForm(state.q); });

        load();
        return handle;
    }

    SAP.f4 = { open: open };

    // ---------- campos <x-sap.f4-field> ----------
    function fieldRows(w) {
        try { return JSON.parse(w.getAttribute('data-sap-f4-rows') || '[]'); } catch (e) { return []; }
    }
    function renderField(w, rows) {
        var multi = w.getAttribute('data-multi') === '1';
        var name = w.getAttribute('data-name');
        var hidden = w.querySelector('[data-f4-hidden]');
        var display = w.querySelector('[data-f4-display]');
        var chips = w.querySelector('[data-f4-chips]');
        w.setAttribute('data-sap-f4-rows', JSON.stringify(rows.map(function (r) { return { id: r.id, label: r.label }; })));
        if (multi) {
            hidden.innerHTML = '';
            rows.forEach(function (r) {
                var i = document.createElement('input');
                i.type = 'hidden'; i.name = name + '[]'; i.value = r.id;
                hidden.appendChild(i);
            });
            if (!rows.length) { // permite mandar "vacío" explícito
                var e = document.createElement('input'); e.type = 'hidden'; e.name = name + '_present'; e.value = '1'; hidden.appendChild(e);
            }
            var max = parseInt(w.getAttribute('data-max-chips') || '5', 10);
            var h = '';
            var fixed = w.getAttribute('data-fixed-chip');
            if (fixed) h += '<span class="sap-chip sap-chip--fixed"><span class="sap-chip__label">' + esc(fixed) + '</span></span>';
            rows.slice(0, max).forEach(function (r) {
                h += '<span class="sap-chip" data-id="' + esc(r.id) + '"><span class="sap-chip__label" title="' + esc(r.label) + '">' + esc(r.label) + '</span>' +
                    (w.classList.contains('sap-f4--disabled') ? '' : '<button type="button" class="sap-chip__x" aria-label="Quitar ' + esc(r.label) + '" data-f4-remove="' + esc(r.id) + '">×</button>') + '</span>';
            });
            if (rows.length > max) h += '<span class="sap-chip sap-chip--more">+' + (rows.length - max) + '</span>';
            if (!rows.length && !fixed) h += '<span class="sap-f4__placeholder" style="color:var(--sap-text-faint)">' + esc(w.getAttribute('data-placeholder') || 'Sin elegir') + '</span>';
            chips.innerHTML = h;
        } else {
            var r0 = rows[0];
            hidden.querySelector('input').value = r0 ? r0.id : '';
            display.value = r0 ? r0.label : '';
        }
    }
    function setField(w, rows, silent) {
        renderField(w, rows);
        if (silent) return;
        var first = w.querySelector('[data-f4-hidden] input');
        if (first) first.dispatchEvent(new Event('change', { bubbles: true }));
        w.dispatchEvent(new CustomEvent('sap:f4-change', { bubbles: true, detail: { rows: rows } }));
    }
    function openField(w) {
        if (w.classList.contains('sap-f4--disabled')) return;
        var multi = w.getAttribute('data-multi') === '1';
        var params = {};
        try { params = JSON.parse(w.getAttribute('data-params') || '{}'); } catch (e) { params = {}; }
        var current = fieldRows(w);
        open({
            title: w.getAttribute('data-title') || w.getAttribute('data-label') || 'Ayuda para entrada',
            entity: w.getAttribute('data-entity'),
            url: w.getAttribute('data-url') || null,
            multi: multi,
            selected: current.map(function (r) { return String(r.id); }),
            params: params,
            allowCreate: w.getAttribute('data-allow-create') === '1',
            clearLabel: w.getAttribute('data-clear-label') || ('Limpiar ' + (w.getAttribute('data-label') || '').toLowerCase()),
            onSelect: function (rows) { setField(w, rows); },
            onClear: function () { setField(w, []); },
            onClose: function () {
                var f = w.querySelector('[data-f4-display]') || w.querySelector('[data-f4-chips]');
                if (f) try { f.focus(); } catch (e) {}
            }
        });
    }
    SAP.f4.field = {
        set: function (w, rows, silent) { setField(typeof w === 'string' ? document.querySelector(w) : w, rows || [], silent); },
        get: function (w) { return fieldRows(typeof w === 'string' ? document.querySelector(w) : w); },
        open: function (w) { openField(typeof w === 'string' ? document.querySelector(w) : w); },
        setDisabled: function (w, on) {
            w = typeof w === 'string' ? document.querySelector(w) : w;
            w.classList.toggle('sap-f4--disabled', !!on);
            renderField(w, fieldRows(w));
        }
    };

    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('[data-sap-f4] [data-f4-open]');
        if (btn) { e.preventDefault(); openField(btn.closest('[data-sap-f4]')); return; }
        var rm = e.target.closest && e.target.closest('[data-sap-f4] [data-f4-remove]');
        if (rm) {
            e.preventDefault();
            var w = rm.closest('[data-sap-f4]');
            var id = rm.getAttribute('data-f4-remove');
            setField(w, fieldRows(w).filter(function (r) { return String(r.id) !== id; }));
        }
    });
    document.addEventListener('dblclick', function (e) {
        var c = e.target.closest && e.target.closest('[data-sap-f4] .sap-f4__control');
        if (c) openField(c.closest('[data-sap-f4]'));
    });
    document.addEventListener('keydown', function (e) {
        var w = e.target.closest && e.target.closest('[data-sap-f4]');
        if (!w || document.querySelector('.sap-backdrop--f4')) return;
        if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); openField(w); return; }
        if ((e.key === 'Delete' || e.key === 'Backspace') && !w.classList.contains('sap-f4--disabled')) {
            if (e.target.tagName === 'INPUT' && e.target.getAttribute('data-f4-display') == null && e.target.getAttribute('data-f4-chips') == null) return;
            e.preventDefault();
            var rows = fieldRows(w);
            if (w.getAttribute('data-multi') === '1') { if (rows.length) setField(w, rows.slice(0, -1)); }
            else if (rows.length) setField(w, []);
        }
    });
})();
