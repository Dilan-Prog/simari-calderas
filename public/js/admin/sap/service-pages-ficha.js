/*
 * Páginas de Servicio v2 — ficha, encima de logistics-ficha.js y catalog-ficha.js:
 *  - General: URL y vista de Google según tipo y categoría; un hub o una categoría no eligen «Pertenece a».
 *  - Imágenes: agregar, quitar y ordenar (arrastre o flechas). La primera es la portada (campo «Imagen de portada»).
 *  - Rating: campos «A mano» solo en ese modo; hoja de reseñas asociadas (mostrar u ocultar, quitar, orden) y ventana
 *    «Asociar reseñas». Lo de las reseñas se guarda al momento y no cuenta como cambio sin guardar de la ficha.
 */
(function () {
    'use strict';
    var SAP = window.SAP, form = document.getElementById('lgxForm'), dEl = document.getElementById('spData');
    if (!SAP || !form || !dEl) return;
    var D = JSON.parse(dEl.textContent), U = D.urls, EDITING = JSON.parse(document.getElementById('lgxConfig').textContent).mode !== 'ver';
    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function fld(n) { return form.querySelector('.pyf-fld[data-fid="' + n + '"] [name="' + n + '"]:not([type=hidden])'); }
    function val(n) { var e = fld(n); return e ? String(e.value || '').trim() : ''; }
    function dirty() { if (SAP.dirty) SAP.dirty.set(true); }
    function status(m, t) { SAP.status(m, t || 'info'); }
    function norm(s) { return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }

    if (EDITING) { general(); images(); }
    if (U) reviews();

    // ── General ───────────────────────────────────────────────────────────
    function general() {
        var type = fld('page_type'), par = fld('parent_id'), src = fld('rating_source');
        function path() {
            var slug = val('slug').split('/').pop().trim() || '…';
            if (type.value === 'hub') return '/servicios';
            if (type.value === 'category') return '/servicios/' + slug;
            return par.value && D.cats[par.value] ? '/servicios/' + D.cats[par.value] + '/' + slug : '/servicio/' + slug;
        }
        function paint() {
            var u = path();
            var h = $('.pyf-fld[data-fid="slug"] .pyf-fld__hint'); if (h) h.textContent = window.location.hostname + u;
            var g = $('[data-goo-u]'); if (g) g.textContent = window.location.hostname + u.replace(/\//g, ' › ');
            var d = val('seo_description') || val('short_description'), gd = $('[data-goo-d]');
            if (gd) gd.textContent = d ? (d.length > 160 ? d.slice(0, 157) + '…' : d) : 'Sin descripción: Google elegirá un texto de la página.';
        }
        function modes() {
            var svc = type.value === 'service';
            if (!svc) par.value = '';
            par.disabled = !svc;
            var hint = $('.pyf-fld[data-fid="parent_id"] .pyf-fld__hint');
            if (hint) hint.textContent = svc ? 'Un servicio va dentro de una categoría' : (type.value === 'category' && D.hub ? 'Las categorías cuelgan de «' + D.hub + '»' : 'No lleva página padre');
            var man = src.value === 'manual';
            $('[data-manual]').hidden = !man; $('[data-note-manual]').hidden = !man; $('[data-note-auto]').hidden = man;
        }
        form.addEventListener('input', paint);
        form.addEventListener('change', function () { modes(); paint(); });
        modes(); paint();
    }

    // ── Imágenes ──────────────────────────────────────────────────────────
    function images() {
        var list = $('[data-img-list]'), pick = $('[data-img-pick]'), touched = form.querySelector('[name="images_touched"]'), cover = fld('cover_image_url'), tpl = $('[data-img-tpl]');
        var seq = 1000, drag = null;
        function first() { return $('[data-img]', list); }
        function url(li) { return li ? $('[data-img-url]', li).value : ''; }
        function sync() {
            touched.value = '1';
            cover.value = url(first());
            after(); dirty();
        }
        function after() {
            var f = first(), box = $('[data-cover]');
            $('[data-img-empty]').hidden = !!f;
            box.hidden = !f;
            if (f) $('img', box).src = $('img', f).src;
            if (SAP.tabs && SAP.tabs.setCount) SAP.tabs.setCount('imagenes', $$('[data-img]', list).length);
        }
        function add(u, front) {
            var box = document.createElement('div');
            box.innerHTML = tpl.innerHTML.replace(/__I__/g, seq++);
            var li = box.firstElementChild;
            $('[data-img-url]', li).value = u; $('img', li).src = u;
            list.insertBefore(li, front ? list.firstChild : null);
        }
        $('[data-img-add]').addEventListener('click', function () { pick.value = ''; window.openImagePicker('spImgPick'); });
        pick.addEventListener('change', function () {
            var u = pick.value.trim(); pick.value = '';
            if (!u) return;
            if ($$('[data-img]', list).some(function (li) { return url(li) === u; })) { status('Esa imagen ya está en la galería.', 'warn'); return; }
            add(u); sync();
        });
        cover.addEventListener('change', function () {
            var u = cover.value.trim();
            if (u === url(first())) return;
            if (!u) { cover.value = url(first()); status('La portada es la primera imagen: quítala en la pestaña Imágenes.', 'warn'); return; }
            var li = $$('[data-img]', list).filter(function (x) { return url(x) === u; })[0];
            if (li) list.insertBefore(li, list.firstChild); else add(u, true);
            sync();
        });
        list.addEventListener('click', function (e) {
            var li = e.target.closest('[data-img]'), mv = e.target.closest('[data-img-move]');
            if (mv) {
                var to = mv.getAttribute('data-img-move') === '-1' ? li.previousElementSibling : li.nextElementSibling;
                if (!to) return;
                list.insertBefore(li, mv.getAttribute('data-img-move') === '-1' ? to : to.nextSibling);
                mv.focus(); sync();
            } else if (e.target.closest('[data-img-del]')) { li.remove(); sync(); $('[data-img-add]').focus(); }
        });
        list.addEventListener('input', function () { touched.value = '1'; });
        list.addEventListener('dragstart', function (e) { drag = e.target.closest('[data-img]'); if (drag) { drag.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); } });
        list.addEventListener('dragover', function (e) {
            if (!drag) return;
            e.preventDefault();
            var li = e.target.closest('[data-img]');
            if (!li || li === drag) return;
            var r = li.getBoundingClientRect();
            list.insertBefore(drag, e.clientX < r.left + r.width / 2 ? li : li.nextSibling);
        });
        list.addEventListener('drop', function (e) { e.preventDefault(); });
        list.addEventListener('dragend', function () { if (!drag) return; drag.classList.remove('is-drag'); drag = null; sync(); });
    }

    // ── Reseñas asociadas ─────────────────────────────────────────────────
    function reviews() {
        var box = $('[data-rv-box]'), CAN = D.canEdit, busy = false;
        function text(m) {
            return String(m || '').replace('Tu rol no puede editar productos.', 'Las reseñas no se editan en la hoja: usa los botones de arriba.')
                .replace(/ no se edita en la hoja\./, ' no se edita en la hoja.').replace(/los productos/g, 'las reseñas').replace(/productos/g, 'reseñas').replace(/producto/g, 'reseña');
        }
        var grid = new SAP.Grid($('[data-rv-grid]'), {
            columns: D.columns, dataUrl: U.data, perPage: 'all', canEdit: false, initialActiveKey: 'who',
            onStatus: function (m, t) { status(text(m), t); },
            onData: function (d) { summary(d); sortable(); },
            onSelectionInfo: function (t) { $('[data-rv-sel]').textContent = text(t); },
            onFiltersChange: function () { sortable(); },
            rowClass: function (r) { return r.row_class || ''; },
            emptyHtml: function () { return '<p class="pyf-empty">' + (Object.keys(grid.filters).length ? 'No hay reseñas con ese filtro.' : 'Este servicio todavía no tiene reseñas.' + (CAN ? ' Agrégalas con «+ Asociar reseñas».' : '')) + '</p>'; }
        });
        grid.table.setAttribute('aria-label', 'Reseñas asociadas: flechas para moverte, Shift para elegir varias' + (CAN ? ', Alt+flechas para cambiar el orden en la página' : ''));
        grid.onDblClick = function (e) { if (e.target.closest('[data-resize]')) SAP.Grid.prototype.onDblClick.call(this, e); };
        var base = grid.render;
        grid.render = function () {
            base.apply(this, arguments);
            var cols = grid.visibleColumns();
            $$('tr[data-ri]', grid.tbody).forEach(function (tr) {
                var row = grid.rows[+tr.getAttribute('data-ri')];
                $$('td[data-ci]', tr).forEach(function (td) {
                    var c = cols[+td.getAttribute('data-ci')], sp = td.querySelector('span') || td;
                    if (c.bold) td.classList.add('lgx-bold');
                    if (c.mono) td.classList.add('lgx-mono');
                    if (c.titleKey) td.title = row[c.titleKey];
                    if (c.render === 'pill') sp.innerHTML = '<span class="pv-pill pv-pill--' + esc(row[c.key + '_tone']) + '">' + esc(row[c.key + '_label']) + '</span>';
                    if (c.render === 'stars') sp.innerHTML = stars(row.stars);
                });
            });
        };
        function stars(n) { return '<span class="lgx-stars" role="img" aria-label="' + n + ' de 5 estrellas"><span class="lgx-stars__on">' + '★★★★★'.slice(0, n) + '</span>' + '★★★★★'.slice(0, 5 - n) + '</span>'; }
        function pageOrder() { return !grid.sort.col && !Object.keys(grid.filters).length; }
        function sortable() { box.classList.toggle('is-sortable', CAN && pageOrder()); }
        function summary(d) {
            if (d.stat !== undefined) $('[data-rating-stat]').innerHTML = d.stat;
            if (d.count === undefined) return;
            if (SAP.tabs && SAP.tabs.setCount) SAP.tabs.setCount('rating', d.count);
            $('[data-rv-rows]').textContent = d.count + (d.count === 1 ? ' reseña' : ' reseñas');
            $$('.pyf-kpi').forEach(function (k) {
                var l = k.querySelector('.pyf-kpi__l').textContent.trim(), v = k.querySelector('.pyf-kpi__v');
                if (l === 'RESEÑAS') v.textContent = d.count;
                if (l === 'CALIFICACIÓN' && d.average !== null && d.average !== undefined) v.textContent = d.average;
            });
        }
        function post(url, body) {
            if (busy) return Promise.resolve(false);
            busy = true;
            return SAP.fetchJson(url, { method: 'POST', body: body }).then(function (r) {
                busy = false;
                var d = r.data || {};
                if (!r.ok) { var e = d.errors; status(e ? e[Object.keys(e)[0]][0] : d.message || 'No se pudo guardar.', 'bad'); if (r.status === 404 || r.status === 422) grid.reload(); return false; }
                return grid.reload().then(function () { status(d.message, 'ok'); return true; });
            }, function () { busy = false; status('No se pudo guardar: revisa tu conexión.', 'bad'); return false; });
        }
        function chosen() {
            var ids = grid.checkedIds().filter(function (id) { return grid.rowById(id); });
            if (!ids.length && grid.activeRow()) ids = [grid.activeRow().id];
            if (!ids.length) status('Elige una reseña de la hoja.', 'warn');
            return ids;
        }

        // Orden: mover la fila `from` al lugar `to` (índices de la hoja en el orden de la página).
        function move(from, to) {
            if (!CAN || busy) return;
            if (!pageOrder()) { status('Quita el orden y los filtros de la hoja para cambiar el orden en la página.', 'warn'); return; }
            var rows = grid.rows, last = rows.filter(function (r) { return r.id > 0; }).length - 1;
            if (!rows[from]) return;
            if (rows[from].id < 0) { status('Esa reseña todavía no se publica: muéstrala en el sitio para darle un lugar.', 'warn'); return; }
            to = Math.max(0, Math.min(last, to));
            if (to === from) return;
            var ids = rows.filter(function (r) { return r.id > 0; }).map(function (r) { return r.id; });
            ids.splice(to, 0, ids.splice(from, 1)[0]);
            if (grid.active) grid.active = grid.anchor = { r: to, c: grid.active.c };
            post(U.order, { order: ids });
        }

        var ACT = {
            asc: function () { var c = grid.activeColumn(); if (c) grid.sortBy(c.key, 'asc').then(sortable); },
            desc: function () { var c = grid.activeColumn(); if (c) grid.sortBy(c.key, 'desc').then(sortable); },
            clear: function () { grid.sort = { col: '', dir: 'asc' }; grid.clearFilters(); status('La hoja muestra el orden de la página', 'info'); },
            refresh: function () { grid.reload().then(function () { status('Reseñas actualizadas', 'ok'); }); },
            vis: function () {
                var ids = chosen(); if (!ids.length) return;
                var hide = ids.every(function (id) { return grid.rowById(id).vis === 'on'; });
                post(U.visibility, { ids: ids, visible: !hide });
            },
            off: function () { var ids = chosen(); if (ids.length) post(U.detach, { ids: ids }); },
            up: function () { if (grid.active) move(grid.active.r, grid.active.r - 1); },
            down: function () { if (grid.active) move(grid.active.r, grid.active.r + 1); },
            excel: excel, add: openPicker
        };
        form.addEventListener('click', function (e) { var b = e.target.closest('[data-rv]'); if (b) ACT[b.getAttribute('data-rv')](); });

        // La hoja vive dentro del formulario: sus filtros y teclas no son cambios de la ficha.
        ['input', 'change'].forEach(function (t) { box.addEventListener(t, function (e) { e.stopPropagation(); }); });
        box.addEventListener('keydown', function (e) {
            if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) { e.preventDefault(); e.stopPropagation(); ACT[e.key === 'ArrowUp' ? 'up' : 'down'](); }
        }, true);
        box.addEventListener('keydown', function (e) { if (e.key === 'Escape') e.preventDefault(); if (e.key === 'Delete') e.stopPropagation(); });

        // Arrastre por el número de fila.
        var dr = null;
        function row(e) { var el = document.elementFromPoint(e.clientX, e.clientY), tr = el && el.closest('tr[data-ri]'); return tr && box.contains(tr) ? tr : null; }
        function unmark() { $$('.is-drop-up,.is-drop-down', box).forEach(function (t) { t.classList.remove('is-drop-up', 'is-drop-down'); }); }
        box.addEventListener('mousedown', function (e) {
            var h = e.target.closest('th[data-rh]');
            if (h && CAN && e.button === 0 && !e.shiftKey && !e.ctrlKey && !e.metaKey) dr = { from: +h.getAttribute('data-rh'), y: e.clientY, on: false };
        }, true);
        document.addEventListener('mousemove', function (e) {
            if (!dr || (!dr.on && Math.abs(e.clientY - dr.y) < 5)) return;
            dr.on = true; unmark();
            var tr = row(e); dr.to = tr ? +tr.getAttribute('data-ri') : null;
            if (tr && dr.to !== dr.from) tr.classList.add(dr.to < dr.from ? 'is-drop-up' : 'is-drop-down');
        });
        document.addEventListener('mouseup', function () {
            var d = dr; dr = null; unmark();
            if (d && d.on && d.to !== null && d.to !== undefined) move(d.from, d.to);
        });

        function excel() {
            var cols = grid.visibleColumns(), f = document.createElement('form');
            if (!grid.rows.length) { status('No hay reseñas que exportar.', 'warn'); return; }
            var rows = grid.rows.map(function (r) { return cols.map(function (c) { return String(r[c.key + '_label'] !== undefined ? r[c.key + '_label'] : r[c.key]); }); });
            f.method = 'POST'; f.action = D.tableExport; f.hidden = true;
            [['_token', $('meta[name="csrf-token"]').content], ['title', 'Reseñas de ' + D.page], ['payload', JSON.stringify({ columns: cols.map(function (c) { return c.label; }), rows: rows })]].forEach(function (p) {
                var i = document.createElement('input'); i.type = 'hidden'; i.name = p[0]; i.value = p[1]; f.appendChild(i);
            });
            document.body.appendChild(f); f.submit(); f.remove();
            status('Exportando las reseñas a Excel', 'ok');
        }

        // ── Ventana «Asociar reseñas» ─────────────────────────────────────
        function openPicker() {
            SAP.fetchJson(U.available).then(function (r) {
                if (!r.ok || !r.data) { status('No se pudieron leer las reseñas.', 'bad'); return; }
                picker(r.data.rows, r.data.more);
            }, function () { status('No se pudieron leer las reseñas: revisa tu conexión.', 'bad'); });
        }
        function picker(all, more) {
            var sel = {}, tab = 'none', q = '';
            var el = document.createElement('div'); el.className = 'spx-dlg';
            el.innerHTML = '<div class="spx-dlg__top"><input type="search" class="pyf-in" data-q autofocus placeholder="Buscar por cliente, folio o comentario…" aria-label="Buscar por cliente, folio o comentario" autocomplete="off">' +
                '<div class="spx-dlg__tabs" role="group" aria-label="Qué reseñas ver">' + [['none', 'Sin servicio'], ['other', 'De otro servicio'], ['all', 'Todas']].map(function (t) { return '<button type="button" data-t="' + t[0] + '">' + t[1] + ' <span></span></button>'; }).join('') + '</div></div>' +
                '<div class="spx-dlg__list" tabindex="-1"></div>' + (more ? '<p class="spx-dlg__note">Se muestran las ' + all.length + ' más recientes.</p>' : '') +
                '<p class="spx-dlg__warn" role="status" hidden></p>' +
                '<p class="spx-dlg__note">Al asociar una respuesta de encuesta se publican en la página el nombre del cliente, sus estrellas y su comentario (hasta 240 caracteres). La encuesta no le pide permiso para publicarla: confirma con el cliente si hace falta.</p>';
            var list = $('.spx-dlg__list', el), warn = $('.spx-dlg__warn', el);
            function inTab(r, t) { return t === 'all' || (t === 'none') === !r.page_id; }
            function match(r) { var h = norm(r.who + ' ' + r.folio + ' ' + r.text); return norm(q).split(/\s+/).every(function (w) { return h.indexOf(w) >= 0; }); }
            function shown() { return all.filter(function (r) { return inTab(r, tab) && match(r); }); }
            function picked() { return all.filter(function (r) { return sel[r.id]; }); }
            function draw() {
                var rows = shown();
                $$('[data-t]', el).forEach(function (b) {
                    var t = b.getAttribute('data-t'); b.setAttribute('aria-pressed', String(t === tab));
                    $('span', b).textContent = '(' + all.filter(function (r) { return inTab(r, t) && match(r); }).length + ')';
                });
                list.innerHTML = rows.length ? '<table class="pyf-tbl"><thead><tr><th><input type="checkbox" data-all aria-label="Elegir todas las de la lista"></th><th>Cliente</th><th>Calificación</th><th>Comentario</th><th>Fecha</th><th>Origen</th><th>Folio</th><th>Servicio actual</th></tr></thead><tbody>' + rows.map(function (r) {
                    return '<tr data-id="' + r.id + '"><td><input type="checkbox" aria-label="Elegir la reseña de ' + esc(r.who) + '"></td><td><b>' + esc(r.who) + '</b></td><td>' + stars(r.stars) + '</td><td class="is-txt">' + esc(r.text) + '</td><td>' + esc(r.date) + '</td><td><span class="pv-pill pv-pill--' + (r.src === 'Encuesta' ? 'info' : 'neu') + '">' + esc(r.src) + '</span></td><td class="pyf-mono">' + esc(r.folio) + '</td><td>' + esc(r.page) + '</td></tr>';
                }).join('') + '</tbody></table>' : '<p class="pyf-empty">No hay reseñas con ese filtro.</p>';
                mark();
            }
            function mark() {
                var rows = shown(), on = rows.filter(function (r) { return sel[r.id]; }).length, n = picked().length, moved = picked().filter(function (r) { return r.page_id; }).length;
                $$('tr[data-id]', list).forEach(function (tr) { var s = !!sel[tr.getAttribute('data-id')]; tr.classList.toggle('is-on', s); $('input', tr).checked = s; });
                var a = $('[data-all]', list); if (a) { a.checked = on > 0 && on === rows.length; a.indeterminate = on > 0 && on < rows.length; }
                warn.hidden = !moved;
                warn.textContent = moved === 1 ? '1 reseña se quita de su servicio actual y pasa a este.' : moved + ' reseñas se quitan de su servicio actual y pasan a este.';
                dlg.buttons.ok.disabled = !n;
                dlg.buttons.ok.textContent = n ? 'Asociar ' + n + (n === 1 ? ' reseña' : ' reseñas') : 'Asociar';
                $('.sap-dialog__foot-left', dlg.el).textContent = n + (n === 1 ? ' elegida' : ' elegidas');
            }
            var dlg = SAP.dialog.open({
                title: 'Asociar reseñas', hint: 'Servicio: ' + D.page, width: 980, content: el,
                buttons: [
                    { id: 'no', label: 'Cancelar' },
                    { id: 'ok', label: 'Asociar', primary: true, disabled: true, onClick: function () { return post(U.attach, { ids: picked().map(function (r) { return r.id; }) }); } }
                ]
            });
            $('[data-q]', el).addEventListener('input', function () { q = this.value.trim(); draw(); });
            el.addEventListener('click', function (e) {
                var t = e.target.closest('[data-t]'), tr = e.target.closest('tr[data-id]');
                if (t) { tab = t.getAttribute('data-t'); draw(); return; }
                if (e.target.closest('[data-all]')) { var v = e.target.checked; shown().forEach(function (r) { sel[r.id] = v; }); mark(); return; }
                if (tr) { var id = tr.getAttribute('data-id'); sel[id] = !sel[id]; mark(); }
            });
            draw();
        }

        grid.load();
    }
})();
