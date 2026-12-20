/*
 * Capa SAP — ayuda de valores F4 («lupa»). Diálogo ALV con búsqueda, columna
 * Fila, orden por encabezado, teclado, selección simple o múltiple y alta
 * rápida en línea. En pantallas angostas se pinta como hoja inferior.
 *
 * SAP.f4.open({title, entity, url, multi, selected, params, allowCreate,
 *              clearLabel, onSelect(rows), onClear()})
 * La lista puede traer además: createUrl (alta en otra ruta), deleteUrl (botón
 * Eliminar con confirmación en dos pasos) y serverSearch (la búsqueda se manda
 * al servidor como ?q= para catálogos grandes). Cotizaciones v2, 13 dic 2026.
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

    // Íconos del diseño (24×24, trazo 2)
    var IC = {
        search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        plus: 'M5 12h14M12 5v14',
        pencil: 'M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497zM15 5l4 4',
        power: 'M12 2v10M18.4 6.6a9 9 0 1 1-12.77.04',
        checkAll: 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11',
        square: 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z',
        eraser: 'M21 21H8a2 2 0 0 1-1.42-.587l-3.994-3.999a2 2 0 0 1 0-2.828l10-10a2 2 0 0 1 2.829 0l5.999 6a2 2 0 0 1 0 2.828L12.834 21M5.082 11.09l8.828 8.828',
        x: 'M18 6 6 18M6 6l12 12',
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        check: 'M20 6 9 17l-5-5',
        up: 'm18 15-6-6-6 6',
        down: 'm6 9 6 6 6-6'
    };
    function svg(d, w, sw, color) {
        return '<svg width="' + (w || 16) + '" height="' + (w || 16) + '" viewBox="0 0 24 24" fill="none" stroke="' + (color || 'currentColor') + '" stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>';
    }
    function tipHtml(title, text, pos) {
        return '<span class="sap-vh__tip' + (pos ? ' sap-vh__tip--' + pos : '') + '" role="tooltip">' +
            (text ? '<span class="sap-vh__tip-t">' + esc(title) + '</span><span class="sap-vh__tip-d">' + esc(text) + '</span>' : esc(title)) + '</span>';
    }
    function isActiveStatus(row) { return !row.inactive; }

    function open(o) {
        o = o || {};
        var url = o.data ? null : (o.url || baseUrl(o.entity));
        var multi = !!o.multi;
        var selected = (o.selected || []).map(String);
        var marked = {}; selected.forEach(function (id) { marked[id] = true; });
        var state = { columns: [], rows: [], view: [], active: 0, sortKey: null, sortDir: 1, q: '', createFields: null, meta: {}, editUrl: null, toggleUrl: null, editFields: null, formMode: null, createUrl: null, deleteUrl: null, serverSearch: false, pendingDelete: null, allowCreate: false };

        var wrap = document.createElement('div');
        wrap.className = 'sap-vh__wrap';
        wrap.innerHTML =
            '<div class="sap-vh__search"><span class="sap-vh__qwrap"><span class="sap-vh__qicon">' + svg(IC.search, 15, 2, '#6b7280') + '</span>' +
            '<input type="search" class="sap-vh__q" placeholder="Buscar…" autocomplete="off" aria-label="Buscar" data-vh-q></span></div>' +
            '<div class="sap-vh__form" data-vh-form role="group" hidden></div>' +
            '<div class="sap-vh__alv">' +
            '  <div class="sap-vh__tb" role="toolbar" aria-label="Barra de la lista (ALV)" data-vh-tb></div>' +
            '  <div class="sap-vh__scroll" data-vh-body><div class="sap-vh__empty">Cargando…</div></div>' +
            '  <div class="sap-vh__foot"><span class="sap-vh__count" role="status" data-vh-count></span><span class="sap-vh__foothint" data-vh-hint>Clic en un encabezado ordena</span></div>' +
            '</div>';

        var handle = SAP.dialog.open({
            title: o.title || 'Ayuda para entrada',
            hint: '↑ ↓ mover · Enter o doble clic elige · Esc cierra',
            content: wrap,
            layer: 'f4',
            className: 'sap-vh',
            width: o.width || null,
            // o.okLabel: texto del botón principal (p. ej. «Abrir en Editar» en Directorios › Editar).
            buttons: [
                { id: 'clear', label: o.clearLabel || 'Limpiar', left: true, onClick: function () { return clearOrDefault(); } },
                { id: 'cancel', label: 'Cancelar', onClick: function () {} },
                { id: 'ok', label: multi ? 'Aplicar (0)' : (o.okLabel || 'Seleccionar'), primary: true, onClick: function () { return choose(); } }
            ],
            onClose: o.onClose
        });
        var B = handle.buttons;
        // o.footExtra: nodo extra en el pie, a la izquierda (p. ej. casilla «Por defecto» de Mostrar).
        if (o.footExtra) {
            var fl = handle.el && handle.el.querySelector('.sap-dialog__foot-left');
            if (fl) fl.appendChild(o.footExtra); else if (B.cancel && B.cancel.parentNode) B.cancel.parentNode.insertBefore(o.footExtra, B.cancel);
        }
        /** Predeterminado: el del campo (data-default) manda; si no, el que manda la lista (meta.default). */
        function defInfo() {
            // «Usar sugerido» (p. ej. Tipo de material sugerido por la categoría) manda sobre el predeterminado.
            if (o.suggestId) return { id: String(o.suggestId), label: 'Usar sugerido', tip: 'Usa el sugerido' + (o.suggestLabel ? ': ' + o.suggestLabel : '') + '.' };
            if (o.defaultId != null && o.defaultId !== '') return { id: String(o.defaultId), label: o.clearLabel || 'Usar predeterminada' };
            return state.meta.default || null;
        }
        function paintFootButtons() {
            var def = defInfo();
            var clearTxt = def ? def.label : (o.clearLabel || 'Limpiar');
            var clearTip = def && def.tip ? def.tip : def ? 'Vuelve al valor predeterminado (' + (def.label.replace(/^.*\(|\)$/g, '')) + ').' : 'Deja el campo vacío.';
            B.clear.className = 'sap-vh__btn sap-vh__btn--clear';
            B.clear.innerHTML = svg(IC.eraser, 15) + esc(clearTxt) + tipHtml(clearTip, '', 'bl');
            B.clear.hidden = !(def || o.onClear != null);
            B.cancel.className = 'sap-vh__btn sap-vh__btn--neutral';
            B.cancel.innerHTML = svg(IC.x, 15) + 'Cancelar' + tipHtml('Cerrar sin cambios (Esc)', '', 'br');
            B.ok.className = 'sap-vh__btn sap-vh__btn--pri';
            var n = Object.keys(marked).filter(function (k) { return marked[k]; }).length;
            var row = state.view[state.active];
            var okTip = multi ? 'Aplica ' + n + ' ' + plural(n) + ' marcadas.' : (row ? 'Elegir «' + (row.label || row.id) + '» (Enter)' : 'Elige una fila.');
            B.ok.innerHTML = svg(IC.check, 15, 2.4) + (multi ? 'Aplicar (' + n + ')' : (o.okLabel || 'Seleccionar')) + tipHtml(okTip, '', 'br');
        }
        paintFootButtons();

        var qInput = wrap.querySelector('[data-vh-q]');
        var body = wrap.querySelector('[data-vh-body]');
        var form = wrap.querySelector('[data-vh-form]');
        var tb = wrap.querySelector('[data-vh-tb]');
        var countEl = wrap.querySelector('[data-vh-count]');
        var msgEl = null;
        setTimeout(function () { qInput.focus(); }, 0);

        function noun() { return (state.meta.noun || ['registro', 'registros']); }
        function plural(n) { var w = noun(); return n === 1 ? w[0] : w[1]; }
        function say(tone, text) { if (msgEl) { msgEl.textContent = text || ''; msgEl.title = text || ''; msgEl.setAttribute('data-tone', tone || 'info'); } }
        function serverSide() { return !!(state.serverSearch || (state.meta && state.meta.server_search)); }
        // El alta la habilita el campo (allow-create) o el servidor (allowCreate, según los permisos del usuario).
        function canCreate() { return !!((o.allowCreate || state.allowCreate) && state.createFields && state.createFields.length); }
        // o.onCreate: el alta la hace quien abrió la ayuda (p. ej. la ficha completa de Nuevo producto); la ayuda se cierra.
        function customCreate() {
            if (state.meta && state.meta.createPage) { openPage(state.meta.createPage, 'Crear ' + noun()[0], true); return true; }
            if (!o.onCreate) return false; handle.close(); o.onCreate(state.q || ''); return true;
        }
        // meta.createPage / meta.editPage (con __ID__): la forma completa en una ventana de casi toda la pantalla
        // (iframe). La página guardada avisa con postMessage {type:'sap:record-saved', id}; la lista se recarga y
        // el registro nuevo queda elegido.
        function openPage(url, title, isNew) {
            var frame = document.createElement('iframe');
            frame.className = 'sap-vh-page__frame';
            frame.title = title;
            frame.src = url;
            var saved = false;
            function onMsg(e) {
                if (e.source !== frame.contentWindow || e.origin !== window.location.origin) return;
                var d = e.data || {};
                if (d.type !== 'sap:record-saved' || d.id == null) return;
                saved = true;
                ph.close();
                var id = String(d.id);
                afterLoad = function () {
                    var i = state.view.findIndex(function (r) { return r.id === id; });
                    if (i < 0) { say('ok', 'Guardado · ' + (d.label || id)); return; }
                    state.active = i; render();
                    if (isNew && !multi) { if (choose()) handle.close(); }
                    else say('ok', 'Guardado · ' + (d.label || id));
                };
                load(id);
            }
            window.addEventListener('message', onMsg);
            var ph = SAP.dialog.open({
                title: title, hint: 'Al guardar regresa a la lista · Esc cierra', content: frame,
                className: 'sap-vh-page', layer: 'confirm',
                onClose: function () { window.removeEventListener('message', onMsg); if (!saved) say('info', 'Sin cambios'); }
            });
        }
        var afterLoad = null;

        function load(keepId) {
            // La lista es grande y la busca el servidor (?q=), no solo las filas cargadas: meta.server_search
            // (Negocios) o serverSearch en la raíz de la respuesta (Cotizaciones); las dos valen.
            var params = Object.assign({}, o.params || {});
            if (serverSide() && state.q) params.q = state.q;
            // o.data: lista fija ya armada ({columns, rows, meta}), sin pedirla al servidor (p. ej. un <select>).
            var req = o.data ? Promise.resolve({ ok: true, status: 200, data: o.data }) : SAP.fetchJson(url + qs(params));
            req.then(function (r) {
                if (!r.ok) { body.innerHTML = '<div class="sap-vh__empty">No se pudo cargar la lista (' + r.status + ').</div>'; return; }
                state.columns = r.data.columns || [];
                state.rows = (r.data.rows || []).map(function (row) { row.id = String(row.id); return row; });
                state.createFields = r.data.createFields || null;
                state.editUrl = r.data.editUrl || null;
                state.toggleUrl = r.data.toggleUrl || null;
                state.editFields = r.data.editFields || null;
                state.createUrl = r.data.createUrl || null;
                state.deleteUrl = r.data.deleteUrl || null;
                state.allowCreate = !!r.data.allowCreate;
                state.serverSearch = !!r.data.serverSearch;
                state.meta = r.data.meta || {};
                var m = state.meta;
                // Se escribió antes de que llegara la primera carga: se vuelve a pedir ya con ?q=.
                if (serverSide() && (state.q || '') !== (params.q || '')) { load(keepId); return; }
                if (m.title && !/^Seleccionar/i.test(o.title || '')) { var t = handle.el.querySelector('.sap-dialog__title'); if (t) t.textContent = m.title; }
                if (m.placeholder) { qInput.placeholder = m.placeholder; qInput.setAttribute('aria-label', m.placeholder); }
                if (m.width && !o.width) handle.el.style.width = m.width;
                paintToolbar();
                applyView();
                var id = keepId || null;
                var cur = id ? state.view.findIndex(function (row) { return row.id === id; }) : state.view.findIndex(function (row) { return marked[row.id]; });
                state.active = Math.max(0, cur);
                render();
                if (afterLoad) { var fn = afterLoad; afterLoad = null; fn(); }
            });
        }

        function paintToolbar() {
            // Como el diseño: + ✎ | ⏻ siempre a la vista; se apagan (con el motivo en el tooltip) donde la lista no lo permite.
            var btns = [];
var lk = (state.meta && state.meta.locked) || {};
            function why(k) { return lk[k] || 'Esta lista no se edita desde aquí.'; }
            var mp = state.meta || {};
            btns.push(mp.createPage ? ['new', 'Crear ' + noun()[0], 'Abre la forma completa en una ventana grande; al guardar queda elegido.', IC.plus] : o.onCreate ? ['new', o.createLabel || ('Crear ' + noun()[0]), o.createTip || 'Abre el alta completa.', IC.plus]
                : canCreate() ? ['new', 'Crear ' + noun()[0], 'Alta rápida: se agrega a la lista y queda elegida.', IC.plus]
                : ['new', 'Crear ' + noun()[0], why('new'), IC.plus, false, true]);
            btns.push(mp.editPage ? ['edit', 'Editar ' + noun()[0], 'Abre la forma completa del registro activo en una ventana grande.', IC.pencil] : (state.editUrl && state.editFields) ? ['edit', 'Editar ' + noun()[0], 'Edita la fila activa.', IC.pencil]
                : ['edit', 'Editar ' + noun()[0], why('edit'), IC.pencil, false, true]);
            btns.push(state.toggleUrl ? ['toggle', 'Activar o desactivar', 'Desactivada se ve en gris y no se ofrece al elegir.', IC.power, true]
                : ['toggle', 'Activar o desactivar', why('toggle'), IC.power, true, true]);
            if (state.deleteUrl) btns.push(['delete', 'Eliminar ' + noun()[0], 'Dos pasos: clic y luego otra vez para confirmar la eliminación. Si está en uso se desactiva.', IC.trash]);
            if (multi) {
                btns.push(['markall', 'Marcar visibles', 'Marca todas las filas que se ven con el filtro actual.', IC.checkAll, true]);
                btns.push(['unmark', 'Desmarcar todo', 'Quita todas las marcas.', IC.square]);
            }
            var h = '';
            btns.forEach(function (b) {
                if (b[4] && h) h += '<span class="sap-vh__tbsep" aria-hidden="true"></span>';
                h += '<button type="button" class="sap-vh__tbbtn" data-vh-act="' + b[0] + '" aria-label="' + esc(b[1]) + '"' + (b[5] ? ' aria-disabled="true" data-vh-off' : '') + '>' + svg(b[3], 16) + tipHtml(b[1], b[2]) + '</button>';
            });
            h += '<span class="sap-vh__msg" role="status" aria-live="polite" data-vh-msg></span>';
            tb.innerHTML = h;
            msgEl = tb.querySelector('[data-vh-msg]');
        }

        function applyView() {
            var q = (state.meta && state.meta.server_search) ? "" : norm(state.q);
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
            var total = state.rows.length, n = state.view.length;
            countEl.textContent = (n === total ? n : n + ' de ' + total) + ' ' + plural(total);
            paintFootButtons();
            var act = state.view[state.active];
            tb.querySelectorAll('[data-vh-act="edit"],[data-vh-act="toggle"]').forEach(function (b) { b.disabled = !act; });
            var tg = tb.querySelector('[data-vh-act="toggle"]');
            if (tg && act) tg.setAttribute('aria-label', act.inactive ? 'Activar' : 'Desactivar');
            if (!n) {
                body.innerHTML = '<div class="sap-vh__empty">' + (total ? 'Sin resultados para «' + esc(state.q) + '».' : 'No hay registros.') +
                    (canCreate() && state.q ? '<button type="button" class="sap-vh__btn sap-vh__btn--neutral sap-vh__btn--sm" data-vh-create-q>Crear «' + esc(state.q) + '»</button>' : '') + '</div>';
                var cq = body.querySelector('[data-vh-create-q]');
                if (cq) cq.addEventListener('click', function () { showForm('new', state.q); });
                return;
            }
            var h = '<table class="sap-vh__grid" role="grid" tabindex="0" aria-label="' + esc(noun()[1]) + ': flechas para moverte, Enter o doble clic para elegir"' + (multi ? ' aria-multiselectable="true"' : '') + '><colgroup><col style="width:34px">' + (multi ? '<col style="width:30px">' : '');
            cols.forEach(function (c) { h += '<col' + (c.width ? ' style="width:' + esc(c.width) + '"' : '') + '>'; });
            h += '</colgroup><thead><tr><th scope="col" class="sap-vh__rnh"><span class="sap-sr-only">Fila</span></th>';
            if (multi) h += '<th scope="col" class="sap-vh__ckh"><span class="sap-sr-only">Marcar</span></th>';
            cols.forEach(function (c) {
                var on = state.sortKey === c.key;
                h += '<th scope="col" aria-sort="' + (on ? (state.sortDir > 0 ? 'ascending' : 'descending') : 'none') + '" class="' + (on ? 'is-sorted' : '') + '">' +
                    '<button type="button" class="sap-vh__hb' + (c.type === 'number' ? ' is-num' : '') + '" data-sort="' + esc(c.key) + '" title="Ordenar por ' + esc(c.label) + '"><span>' + esc(c.label) + '</span>' +
                    (on ? svg(state.sortDir > 0 ? IC.up : IC.down, 11, 2.6, '#c2410c') : '') + '</button></th>';
            });
            h += '</tr></thead><tbody>';
            // «Actual» va en la columna del nombre (la primera que no es código), como el diseño.
            var curCol = 0;
            for (var cc = 0; cc < cols.length; cc++) { if (!cols[cc].mono && !cols[cc].status && cols[cc].type !== 'number') { curCol = cc; break; } }
            state.view.forEach(function (row, i) {
                var on = i === state.active, cur = selected.indexOf(row.id) !== -1;
                var cls = (on ? ' is-active' : '') + (cur ? ' is-current' : '') + (row.inactive ? ' is-inactive' : '');
                h += '<tr data-i="' + i + '" class="' + cls.trim() + '" aria-selected="' + (multi ? !!marked[row.id] : on) + '"' + (row.inactive ? ' aria-disabled="true"' : '') + '>';
                h += '<th scope="row" class="sap-vh__rn">' + (i + 1) + '</th>';
                if (multi) h += '<td class="sap-vh__ck"><input type="checkbox" tabindex="-1" aria-label="Marcar ' + esc(row.label || row.id) + '" ' + (marked[row.id] ? 'checked' : '') + (row.inactive ? ' disabled' : '') + '></td>';
                cols.forEach(function (c, ci) {
                    var v = row[c.key];
                    var txt = (v == null || v === '') ? '—' : v;
                    var tdc = (ci === 0 ? 'is-first' : '') + (c.type === 'number' ? ' is-num' : '') + (c.mono ? ' is-mono' : '');
                    var inner;
                    if (c.status) {
                        inner = '<span class="sap-vh__pill' + (isActiveStatus(row) ? '' : ' is-off') + '">' + esc(txt) + '</span>';
                    } else {
                        inner = (c.dot && row.dot ? '<span class="sap-vh__dot" style="background:' + esc(row.dot) + '"></span>' : '') + esc(txt) +
                            (ci === curCol && cur && !multi ? '<span class="sap-vh__cur">Actual</span>' : '');
                    }
                    h += '<td role="gridcell" class="' + tdc.trim() + '" title="' + esc(txt) + '">' + inner + '</td>';
                });
                h += '</tr>';
            });
            h += '</tbody></table>';
            // Si el foco estaba en la tabla (clic o flechas), vuelve a la tabla nueva: si no, cae en <body> y Enter/flechas/Esc dejan de responder.
            var hadFocus = body.contains(document.activeElement);
            body.innerHTML = h;
            if (hadFocus) { var g = body.querySelector('.sap-vh__grid'); if (g) g.focus({ preventScroll: true }); }
            var a = body.querySelector('tr.is-active');
            if (a && a.scrollIntoView) a.scrollIntoView({ block: 'nearest' });
        }

        function rowStatusMsg(row) {
            say('warn', '«' + (row.label || row.id) + '» está inactiva: actívala para poder elegirla.');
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

        function clearOrDefault() {
            var def = defInfo();
            if (def) {
                var row = state.rows.find(function (r) { return r.id === String(def.id); });
                if (row && o.onSelect) { o.onSelect([row]); return true; }
            }
            if (o.onClear) o.onClear();
            return true;
        }

        var lastClick = null;
        body.addEventListener('click', function (e) {
            var hb = e.target.closest('[data-sort]');
            if (hb) {
                var k = hb.getAttribute('data-sort');
                if (state.sortKey === k) state.sortDir = -state.sortDir; else { state.sortKey = k; state.sortDir = 1; }
                var keep = state.view[state.active];
                applyView();
                if (keep) state.active = Math.max(0, state.view.indexOf(keep));
                render(); return;
            }
            var tr = e.target.closest('tr[data-i]');
            if (!tr) return;
            var i = +tr.getAttribute('data-i'), now = Date.now();
            state.active = i;
            var row = state.view[state.active];
            if (multi) { toggle(row); return; }
            // Doble clic: render() reemplaza las filas tras el primer clic, así que el segundo cae en otro nodo y el
            // navegador no dispara «dblclick». Se reconoce aquí: segundo clic en la misma fila en menos de 450 ms.
            var again = lastClick && lastClick.i === i && now - lastClick.t < 450;
            lastClick = { i: i, t: now };
            if (again || e.detail >= 2) { lastClick = null; if (choose()) handle.close('select'); return; }
            render();
        });
        body.addEventListener('dblclick', function (e) {
            var tr = e.target.closest('tr[data-i]');
            if (!tr || !handle.el.isConnected) return;
            state.active = +tr.getAttribute('data-i');
            if (!multi && choose()) handle.close('select');
        });

        qInput.addEventListener('input', function () {
            state.q = qInput.value; state.active = 0;
            if (serverSide()) {
                clearTimeout(state.qTimer);
                state.qTimer = setTimeout(function () { load(); }, 250);
                return;
            }
            applyView(); render();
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
                    if (e.target === qInput && !n && canCreate() && state.q) { showForm('new', state.q); return; }
                    if (state.view[state.active]) toggle(state.view[state.active]);
                    return;
                }
                if (!n && canCreate() && state.q) { showForm('new', state.q); return; }
                if (choose()) handle.close('select');
            }
        });

        tb.addEventListener('click', function (e) {
            var b = e.target.closest('[data-vh-act]');
            if (b && b.hasAttribute('data-vh-off')) { e.preventDefault(); return; }
            if (!b || b.disabled) return;
            var a = b.getAttribute('data-vh-act');
            var row = state.view[state.active];
            if (a === 'new') { if (!customCreate()) showForm('new', state.q); }
            else if (a === 'edit' && row && state.meta && state.meta.editPage) openPage(state.meta.editPage.replace('__ID__', encodeURIComponent(row.id)), 'Editar ' + noun()[0] + ' · ' + (row.label || row.id), false);
            else if (a === 'edit' && row) showForm('edit', null, row);
            else if (a === 'toggle' && row) toggleActive(row);
            else if (a === 'delete' && row) deleteRow(row, b);
            else if (a === 'markall') { state.view.forEach(function (r) { if (!r.inactive) marked[r.id] = true; }); render(); }
            else if (a === 'unmark') { marked = {}; render(); }
        });

        // ----- alta / edición en línea (mini formulario naranja del diseño) -----
        function hideForm() { form.hidden = true; form.innerHTML = ''; state.formMode = null; qInput.focus(); }
        function showForm(mode, prefill, row) {
            var f = (mode === 'edit' ? state.editFields : state.createFields) || [];
            state.formMode = { mode: mode, row: row || null };
            var std = !!(row && row.standard);
            var title = mode === 'edit' ? 'Editar «' + (row.label || row.id) + '»' : 'Crear ' + noun()[0];   // «Crear etiqueta», igual que el botón (no «Nuevo etiqueta»)
            var narrowFirst = f.length && f[0].key === 'code';
            var h = '<span class="sap-vh__ftitle">' + esc(title) + '</span><div class="sap-vh__fgrid' + (narrowFirst ? ' is-code' : '') + '">';
            f.forEach(function (fd, i) {
                var ro = fd.readonly || (std && fd.standardReadonly);
                var val = mode === 'edit' ? (row[fd.key] == null ? '' : row[fd.key]) : (i === (narrowFirst ? 1 : 0) && prefill && !fd.options ? prefill : '');
                var wide = (fd.key === 'description') || (!narrowFirst && f.length % 2 === 1 && i === f.length - 1 && f.length > 1);
                h += '<label class="sap-vh__ffield' + (wide ? ' is-wide' : '') + '"><span class="sap-vh__flabel">' + esc(fd.label) +
                    (fd.required ? ' <span class="sap-vh__freq" aria-hidden="true">*</span>' : (mode === 'new' || !ro ? '' : '')) +
                    (!fd.required && !ro ? ' <span class="sap-vh__fopt">opcional</span>' : '') + '</span>' +
                    (fd.options ? '<select class="sap-vh__finput" data-key="' + esc(fd.key) + '"' + (ro ? ' disabled' : '') + '>' +
                        fd.options.filter(function (op) { return !(mode === 'edit' && row && String(op.v) === String(row.id)); }).map(function (op) {
                            return '<option value="' + esc(op.v) + '"' + (String(op.v) === String(val) ? ' selected' : '') + '>' + esc(op.t) + '</option>';
                        }).join('') + '</select></label>' : '') +
                    (fd.options ? '' : '<input class="sap-vh__finput' + (fd.key === 'code' ? ' is-mono' : '') + '" data-key="' + esc(fd.key) + '"' + (fd.maxlength ? ' maxlength="' + fd.maxlength + '"' : '') +
                    (fd.numeric ? ' inputmode="numeric" data-vh-num' : '') + (ro ? ' readonly' : '') + (fd.required ? ' aria-required="true"' : '') + ' value="' + esc(val) + '"></label>');
            });
            var hint = std && mode === 'edit' ? 'Estándar del sistema: la clave no cambia.' : (mode === 'edit' ? 'Enter guarda · Esc cancela' : 'Queda activo y elegido al guardar.');
            h += '</div><div class="sap-vh__factions"><span class="sap-vh__fhint" data-vh-err>' + esc(hint) + '</span>' +
                '<button type="button" class="sap-vh__fbtn" data-vh-cancel>Cancelar</button>' +
                '<button type="button" class="sap-vh__fbtn sap-vh__fbtn--pri" data-vh-save>' + (mode === 'edit' ? 'Guardar cambios' : 'Guardar ' + noun()[0]) + '</button></div>';
            form.innerHTML = h;
            form.hidden = false;
            var first = form.querySelector('input:not([readonly]), select:not([disabled])'); if (first) { first.focus(); try { first.setSelectionRange(first.value.length, first.value.length); } catch (er) {} }
            form.querySelector('[data-vh-cancel]').addEventListener('click', hideForm);
            form.querySelector('[data-vh-save]').addEventListener('click', submitForm);
            // Campos numéricos (fd.numeric, p. ej. Anticipo %): solo dígitos.
            form.querySelectorAll('[data-vh-num]').forEach(function (i) { i.addEventListener('input', function () { var v = i.value.replace(/[^0-9]/g, ''); if (v !== i.value) i.value = v; }); });
            form.onkeydown = function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); submitForm(); } };
        }
        function errMsg(r) {
            return (r.data && r.data.errors) ? Object.keys(r.data.errors).map(function (k) { return r.data.errors[k][0]; }).join(' ') : ((r.data && r.data.message) || 'No se pudo guardar.');
        }
        function submitForm() {
            var fm = state.formMode || { mode: 'new' };
            var payload = {};
            form.querySelectorAll('[data-key]').forEach(function (i) { if ((!i.readOnly && !i.disabled) || fm.mode === 'new') payload[i.getAttribute('data-key')] = i.value.trim(); });
            var err = form.querySelector('[data-vh-err]');
            err.classList.remove('is-bad');
            if (fm.mode === 'edit') {
                var editUrl = state.editUrl.replace(/\/0(?=\/|$)/, '/' + encodeURIComponent(fm.row.id));
                SAP.fetchJson(editUrl, { method: 'PUT', body: payload }).then(function (r) {
                    if (!r.ok) { err.textContent = errMsg(r); err.classList.add('is-bad'); return; }
                    hideForm();
                    say('ok', 'Se guardó «' + (payload.name || fm.row.label) + '».');
                    load(fm.row.id);
                });
                return;
            }
            SAP.fetchJson(state.createUrl || url, { method: 'POST', body: payload }).then(function (r) {
                if (!r.ok) { err.textContent = errMsg(r); err.classList.add('is-bad'); return; }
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
                say('ok', 'Se creó «' + (row.label || row.id) + '».');
                SAP.status && SAP.status('Se creó «' + (row.label || row.id) + '».', 'ok');
            });
        }
        function deleteRow(row, btn) {
            // En uso (tiene productos o subcategorías): no se arma la confirmación, se explica por qué.
            if (row.inUse) { say('warn', row.inUse); return; }
            // Dos pasos, como el diseño: el primer clic pide «Confirmar eliminación» (4 s).
            if (state.pendingDelete !== row.id) {
                state.pendingDelete = row.id;
                say('warn', '¿Eliminar «' + (row.label || row.id) + '»? Clic otra vez en Eliminar para confirmar la eliminación.');
                if (btn) btn.classList.add('is-armed');
                setTimeout(function () { if (state.pendingDelete === row.id) { state.pendingDelete = null; if (btn) btn.classList.remove('is-armed'); } }, 4000);
                return;
            }
            state.pendingDelete = null;
            var dUrl = state.deleteUrl.replace(/\/0(?=\/|$)/, '/' + encodeURIComponent(row.id));
            SAP.fetchJson(dUrl, { method: 'DELETE' }).then(function (r) {
                if (!r.ok) { say('bad', errMsg(r)); return; }
                say(r.data && r.data.deleted === false ? 'warn' : 'ok', (r.data && r.data.message) || 'Se eliminó.');
                if (r.data && r.data.deleted && marked[row.id]) delete marked[row.id];
                load();
            });
        }

        function toggleActive(row) {
            var tUrl = state.toggleUrl.replace(/\/0(?=\/|$)/, '/' + encodeURIComponent(row.id));
            SAP.fetchJson(tUrl, { method: 'POST' }).then(function (r) {
                if (!r.ok) { say('bad', errMsg(r)); return; }
                say('ok', '«' + (row.label || row.id) + '» ' + (row.inactive ? 'activado.' : 'desactivado.'));
                load(row.id);
            });
        }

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
        w.setAttribute('data-sap-f4-rows', JSON.stringify(rows.map(function (r) {
            var x = { id: r.id, label: r.label };
            if (r.dot) x.dot = r.dot;
            if (r.description) x.description = r.description;
            return x;
        })));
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
            // Vista «rica»: punto de color · nombre · descripción · «Predeterminado»
            var rich = w.querySelector('[data-f4-rich]');
            // Solo las listas con punto de color (Disponibilidad) usan la vista rica, como el diseño.
            var isRich = !!(r0 && r0.dot);
            var ctl = w.querySelector('.sap-f4__control');
            if (ctl) ctl.classList.toggle('is-rich', isRich);
            if (rich) {
                var def = w.getAttribute('data-default');
                rich.hidden = !isRich;
                rich.innerHTML = isRich ? (r0.dot ? '<span class="sap-f4__dot" style="background:' + esc(r0.dot) + '"></span>' : '') +
                    '<span class="sap-f4__rlabel">' + esc(r0.label) + '</span>' +
                    (r0.description ? '<span class="sap-f4__rdesc">' + esc(r0.description) + '</span>' : '') +
                    (def != null && String(def) === String(r0.id) ? '<span class="sap-f4__rdef">Predeterminado</span>' : '') : '';
            }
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
            defaultId: w.getAttribute('data-default'),
            suggestId: w.getAttribute('data-suggest') || '',
            suggestLabel: w.getAttribute('data-suggest-label') || '',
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

    /* ---------- <select> con lupa (SAP.f4.select) — 13 dic 2026 ----------
     * Pone la ayuda F4 sobre un <select> nativo sin cambiar el código que lo usa: el <select> queda
     * oculto dentro del envoltorio y sigue siendo la fuente del valor (.value, 'change', FormData).
     * Un botón con el texto elegido y la lupa abre SAP.f4.open con la lista fija de sus <option>.
     * Teclado: F4, Alt+↓, Enter o Espacio abren; ↑/↓ cambian a la opción anterior/siguiente; Supr vuelve a la
     * opción vacía si la hay. Modo automático solo en páginas con <meta name="sap-f4-selects" content="1">
     * (Clientes v2 y Productos v2); en las demás, opt-in con <select data-f4> o <select data-f4-select>.
     * data-no-f4 o data-f4-off lo excluyen. */
    var selCssDone = false;
    function selCss() {
        if (selCssDone) return; selCssDone = true;
        var st = document.createElement('style');
        st.setAttribute('data-sap-f4-select-css', '');
        st.textContent =
            '.sap-f4s{position:relative;display:inline-flex;vertical-align:middle;max-width:100%;min-width:0}' +
            '.sap-f4s>select{display:none!important}' +
            '.sap-f4s__disp{position:relative;display:flex;align-items:center;width:100%;min-width:64px;text-align:left;cursor:pointer;padding-right:34px!important;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;-webkit-appearance:none;appearance:none;background-image:none!important}' +
            '.sap-f4s__txt{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1 1 auto;min-width:0}' +
            '.sap-f4s__txt.is-ph{color:#9ca3af}' +
            '.sap-f4s__lupa{position:absolute;right:1px;top:1px;bottom:1px;width:28px;display:flex;align-items:center;justify-content:center;border-left:1px solid #e6e8eb;border-radius:0 6px 6px 0;background:#f8f9fa;color:#4b5563;pointer-events:none}' +
            '.sap-f4s__disp:hover .sap-f4s__lupa{color:#c2410c}' +
            '.sap-f4s__disp:disabled{cursor:not-allowed;opacity:.6}' +
            '.sap-f4s.is-block{display:flex;width:100%}';
        document.head.appendChild(st);
    }
    function selLabel(sel) {
        var t = sel.getAttribute('aria-label') || sel.getAttribute('data-f4-label') || '';
        if (!t && sel.getAttribute('aria-labelledby')) {
            t = sel.getAttribute('aria-labelledby').split(/\s+/).map(function (id) { var x = document.getElementById(id); return x ? x.textContent : ''; }).join(' ');
        }
        if (!t && sel.labels && sel.labels[0]) {
            var c = sel.labels[0].cloneNode(true);
            Array.prototype.forEach.call(c.querySelectorAll('select,.sap-f4s,[data-msg],.clf-f__msg,.clf-f__req,.sap-label__req'), function (n) { n.remove(); });
            t = c.textContent;
        }
        return String(t || '').replace(/\s+/g, ' ').replace(/[\s:*]+$/, '').trim();
    }
    var proto = window.HTMLSelectElement && HTMLSelectElement.prototype;
    var dVal = proto && Object.getOwnPropertyDescriptor(proto, 'value');
    var dIdx = proto && Object.getOwnPropertyDescriptor(proto, 'selectedIndex');
    function enhanceSelect(sel, opts) {
        if (!sel || sel.tagName !== 'SELECT' || sel.multiple || sel.__sapF4) return sel && sel.__sapF4;
        opts = opts || {};
        selCss();
        var wrap = document.createElement('span');
        wrap.className = 'sap-f4s';
        wrap.setAttribute('data-sap-f4-select', '');
        var btn = document.createElement('button');
        btn.type = 'button';
        // El botón toma las clases del <select> para verse como los demás campos del módulo.
        btn.className = (sel.className ? sel.className + ' ' : '') + 'sap-f4s__disp';
        btn.innerHTML = '<span class="sap-f4s__txt"></span><span class="sap-f4s__lupa">' + svg(IC.search, 14, 2.2) + '</span>';
        var w0 = sel.style.width || '';
        if (w0) wrap.style.width = w0;
        if (/(^|\s)(fld|io-fld)(\s|$)/.test(sel.className) || sel.hasAttribute('data-f4-block')) wrap.classList.add('is-block');
        sel.parentNode.insertBefore(wrap, sel);
        // El <select> va primero: un <label> que lo envuelve (o con for=) lo sigue apuntando a él, no al botón.
        wrap.appendChild(sel);
        wrap.appendChild(btn);
        var txt = btn.querySelector('.sap-f4s__txt');

        function current() { return sel.options[sel.selectedIndex] || null; }
        function emptyOpt() {
            for (var i = 0; i < sel.options.length; i++) if (sel.options[i].value === '') return sel.options[i];
            return null;
        }
        function paint() {
            var o = current();
            var label = selLabel(sel);
            var t = o ? o.textContent.trim() : '';
            var ph = !o || (o.value === '' && !t);
            txt.textContent = ph ? (sel.getAttribute('data-placeholder') || 'Seleccionar… (F4)') : t;
            txt.classList.toggle('is-ph', ph || (o && o.value === ''));
            btn.disabled = !!sel.disabled;
            btn.title = (label ? label + ': ' : '') + (t || 'sin elegir') + ' · F4 abre la ayuda';
            btn.setAttribute('aria-label', (label || 'Campo') + ': ' + (t || 'sin elegir') + '. F4 o Enter abre la ayuda de valores.');
            btn.setAttribute('aria-haspopup', 'dialog');
            ['is-off', 'is-dup', 'is-err', 'has-err'].forEach(function (c) { btn.classList.toggle(c, sel.classList.contains(c)); });
        }
        function choose(value) {
            if (dVal.get.call(sel) === value) { paint(); return; }
            dVal.set.call(sel, value);
            paint();
            sel.dispatchEvent(new Event('input', { bubbles: true }));
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
        function rowsData() {
            var rows = [], hasGroup = false, empty = emptyOpt();
            Array.prototype.forEach.call(sel.options, function (o) {
                if (o === empty || o.hidden) return;
                var g = o.parentNode && o.parentNode.tagName === 'OPTGROUP' ? o.parentNode.label : '';
                if (g) hasGroup = true;
                rows.push({ id: '\u0001' + o.index, value: o.value, label: o.textContent.trim(), group: g, inactive: !!(o.disabled || (g && o.parentNode.disabled)) });
            });
            var label = selLabel(sel) || 'Opción';
            var cols = [{ key: 'label', label: label }];
            if (hasGroup) cols.push({ key: 'group', label: 'Grupo', width: '160px' });
            // data-f4-locked: por qué esta lista no se edita (tooltip de + ✎ ⏻), en vez del texto genérico.
            var why = sel.getAttribute('data-f4-locked');
            var meta = { noun: ['opción', 'opciones'], placeholder: 'Buscar en ' + label.toLowerCase() + '…' };
            if (why) meta.locked = { 'new': why, edit: why, toggle: why };
            return { columns: cols, rows: rows, meta: meta };
        }
        function openHelp() {
            if (sel.disabled) return;
            var data = rowsData();
            var o = current();
            var empty = emptyOpt();
            var label = selLabel(sel);
            // sel.__sapF4Foot(): extra del pie ({el, onSelect(value)}); lo usa «Por defecto» de Mostrar.
            var foot = typeof sel.__sapF4Foot === 'function' ? sel.__sapF4Foot() : null;
            // data-f4-url (19 dic 2026): catálogo editable del servidor (Crear / Editar / Activar / Eliminar en la barra).
            // Las filas usan como id el valor que guarda el <select>; si eligen una opción nueva, se agrega al <select>.
            var srv = sel.getAttribute('data-f4-url');
            if (srv) {
                open({
                    url: srv,
                    title: opts.title || sel.getAttribute('data-f4-title') || ('Seleccionar ' + (label ? label.charAt(0).toLowerCase() + label.slice(1) : 'opción')),
                    selected: o && o !== empty ? [String(o.value)] : [],
                    clearLabel: empty ? (empty.textContent.trim() ? 'Usar «' + empty.textContent.trim() + '»' : 'Limpiar') : null,
                    onClear: empty ? function () { choose(''); } : null,
                    onSelect: function (rows) {
                        var r = rows && rows[0];
                        if (!r) return;
                        var v = String(r.id), opt = null;
                        for (var i = 0; i < sel.options.length; i++) if (sel.options[i].value === v) { opt = sel.options[i]; break; }
                        if (!opt) { opt = document.createElement('option'); opt.value = v; sel.appendChild(opt); }
                        if (r.label) opt.textContent = r.label;
                        // dataAttrs del servidor (p. ej. {base:'out'} del tipo de pago) → data-* del <option>.
                        if (r.dataAttrs) Object.keys(r.dataAttrs).forEach(function (k) { opt.setAttribute('data-' + k, String(r.dataAttrs[k])); });
                        choose(v);
                    },
                    onClose: function () { try { btn.focus(); } catch (e) {} }
                });
                return;
            }
            open({
                footExtra: foot && foot.el,
                title: opts.title || sel.getAttribute('data-f4-title') || ('Seleccionar ' + (label ? label.charAt(0).toLowerCase() + label.slice(1) : 'opción')),
                data: data,
                selected: o && o !== empty ? ['\u0001' + o.index] : [],
                clearLabel: empty ? (empty.textContent.trim() ? 'Usar «' + empty.textContent.trim() + '»' : 'Limpiar') : null,
                onClear: empty ? function () { choose(''); } : null,
                onSelect: function (rows) {
                    var r = rows && rows[0];
                    if (!r) return;
                    var idx = parseInt(String(r.id).slice(1), 10);
                    var opt = sel.options[idx];
                    if (opt) choose(opt.value);
                    if (opt && foot && foot.onSelect) foot.onSelect(opt.value);
                },
                onClose: function () { try { btn.focus(); } catch (e) {} }
            });
        }
        function step(d) {
            var i = sel.selectedIndex;
            for (var k = i + d; k >= 0 && k < sel.options.length; k += d) {
                var o = sel.options[k];
                if (!o.disabled && !o.hidden) { choose(o.value); return; }
            }
        }
        btn.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); openHelp(); });
        btn.addEventListener('keydown', function (e) {
            if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown') || e.key === 'Enter' || e.key === ' ') { e.preventDefault(); e.stopPropagation(); openHelp(); return; }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); step(e.key === 'ArrowDown' ? 1 : -1); return; }
            if ((e.key === 'Delete' || e.key === 'Backspace') && emptyOpt()) { e.preventDefault(); choose(''); }
        });
        // Si el código cambia .value / .selectedIndex / las opciones, el botón se repinta solo.
        try {
            if (dVal) Object.defineProperty(sel, 'value', { configurable: true, get: function () { return dVal.get.call(sel); }, set: function (v) { dVal.set.call(sel, v); paint(); } });
            if (dIdx) Object.defineProperty(sel, 'selectedIndex', { configurable: true, get: function () { return dIdx.get.call(sel); }, set: function (v) { dIdx.set.call(sel, v); paint(); } });
        } catch (e) {}
        sel.focus = function () { try { btn.focus(); } catch (e) {} };
        sel.addEventListener('change', paint);
        if (window.MutationObserver) {
            new MutationObserver(paint).observe(sel, { childList: true, subtree: true, attributes: true, characterData: true, attributeFilter: ['disabled', 'class', 'selected', 'label'] });
        }
        var api = { el: wrap, button: btn, select: sel, open: openHelp, refresh: paint };
        sel.__sapF4 = api;
        paint();
        return api;
    }
    function autoOn() { return !!document.querySelector('meta[name="sap-f4-selects"][content="1"]'); }
    function enhanceIn(root) {
        if (!root || !root.querySelectorAll) return;
        var sels = root.tagName === 'SELECT' ? [root] : root.querySelectorAll('select');
        var auto = autoOn();
        Array.prototype.forEach.call(sels, function (s) {
            if (s.__sapF4 || s.multiple || s.hasAttribute('data-no-f4') || s.hasAttribute('data-f4-off') || s.closest('[data-no-f4]')) return;
            // data-f4-select: marcado de Cotizaciones y Pedidos v2 (13 dic 2026); vale igual que data-f4.
            if (auto || s.hasAttribute('data-f4') || s.hasAttribute('data-f4-select')) enhanceSelect(s);
        });
    }
    SAP.f4.select = enhanceSelect;
    SAP.f4.enhance = enhanceIn;
    function bootSelects() {
        enhanceIn(document);
        if (!window.MutationObserver || !document.body) return;
        new MutationObserver(function (muts) {
            muts.forEach(function (m) {
                Array.prototype.forEach.call(m.addedNodes, function (n) { if (n.nodeType === 1 && !(n.classList && n.classList.contains('sap-f4s'))) enhanceIn(n); });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bootSelects); else bootSelects();
})();
