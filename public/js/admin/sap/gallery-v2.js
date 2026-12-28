/*
 * Galería v2 (Ecommerce-gallery.dc.html). Se carga con «defer», después de logistics-list.js / logistics-ficha.js.
 *  - Lista: vista previa a la derecha de la hoja (como el panel de vista previa de Windows): sigue a la fila activa,
 *    divisor que se arrastra (← → con teclado, doble clic restablece), ajustar / tamaño real, «Vista previa» para
 *    mostrarla u ocultarla. El ancho y el encendido se recuerdan en este navegador.
 *  - «Copiar URL» en la fila, en lote y en la ficha.
 *  - Subir: elegir o arrastrar varias imágenes, con miniatura y quitar antes de subir.
 */
(function () {
    'use strict';
    var SAP = window.SAP;
    if (!SAP) return;
    function $(s, r) { return (r || document).querySelector(s); }
    function status(m, t) { if (SAP.status) SAP.status(m, t || 'info'); }
    function abs(u) { return new URL(u, window.location.origin).href; }
    function mem(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) {} return null; }

    function copy(urls) {
        urls = urls.filter(Boolean).map(abs);
        if (!urls.length) { status('Selecciona al menos una imagen.', 'warn'); return; }
        var text = urls.join('\n');
        var done = function () { status(urls.length === 1 ? 'URL copiada: ' + text : urls.length + ' direcciones copiadas', 'ok'); };
        var old = function () {
            var ta = document.createElement('textarea');
            ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            var ok = false; try { ok = document.execCommand('copy'); } catch (e) {}
            ta.remove();
            if (ok) done(); else status('El navegador no dejó copiar. Dirección: ' + text, 'warn');
        };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, old); else old();
    }

    // ── Lista ─────────────────────────────────────────────────────────────
    var root = $('[data-lgx-list]');
    if (root && window.SAP_LIST) {
        var grid = window.SAP_LIST.grid;
        var cfg = JSON.parse($('[data-lgx-config]', root).textContent);
        var gridEl = $('[data-grid]', root);
        var icon = function (d) { return '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>'; };
        var FIT = 'M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3';
        var UNFIT = 'M8 3v3a2 2 0 0 1-2 2H3M21 8h-3a2 2 0 0 1-2-2V3M3 16h3a2 2 0 0 1 2 2v3M16 21v-3a2 2 0 0 1 2-2h3';

        var wrap = document.createElement('div');
        wrap.className = 'gv-wrap';
        gridEl.parentNode.insertBefore(wrap, gridEl);
        var list = document.createElement('div');
        list.className = 'gv-list';
        list.appendChild(gridEl);
        wrap.appendChild(list);
        var div = document.createElement('div');
        div.className = 'gv-div'; div.tabIndex = 0;
        div.setAttribute('role', 'separator'); div.setAttribute('aria-orientation', 'vertical'); div.setAttribute('aria-label', 'Ancho de la vista previa');
        div.title = 'Arrastra para cambiar el ancho · doble clic restablece';
        div.innerHTML = '<span aria-hidden="true"></span>';
        wrap.appendChild(div);
        var pane = document.createElement('aside');
        pane.className = 'gv-pane';
        pane.setAttribute('aria-label', 'Vista previa de la imagen');
        pane.innerHTML = '<div class="gv-bar"><span role="status" class="gv-pos">0 de 0</span>' +
            '<button type="button" class="gv-nb" data-gv="prev" aria-label="Imagen anterior (↑)" title="Imagen anterior (↑)">' + icon('m18 15-6-6-6 6') + '</button>' +
            '<button type="button" class="gv-nb" data-gv="next" aria-label="Imagen siguiente (↓)" title="Imagen siguiente (↓)">' + icon('m6 9 6 6 6-6') + '</button>' +
            '<span class="gv-sep" aria-hidden="true"></span><button type="button" class="gv-nb" data-gv="zoom" aria-pressed="false"></button></div>' +
            '<div class="gv-view" role="group" tabindex="0" aria-label="Imagen · ↑ y ↓ cambian de imagen"><img alt="" hidden><p class="gv-msg"></p></div>' +
            '<div class="gv-data" hidden><div class="gv-name"><b></b><span class="pv-pill"></span></div><div class="gv-alt" hidden><b>Texto ALT:</b> <span></span></div><div class="gv-kv"></div></div>';
        wrap.appendChild(pane);

        var view = $('.gv-view', pane), img = $('img', view), msg = $('.gv-msg', view), data = $('.gv-data', pane);
        var zoomBtn = $('[data-gv="zoom"]', pane), kv = $('.gv-kv', pane);
        var on = mem('gv-preview') !== '0', real = false, shown = null, sizes = {}, timer = null;

        var toggle = document.createElement('button');
        toggle.type = 'button'; toggle.className = 'gv-toggle';
        toggle.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM14 3v18"></path></svg> Vista previa';
        $('.pl-alv__right', root).appendChild(toggle);

        var setKv = function (label, v) {
            var el = kv.querySelector('[data-k="' + label + '"]');
            if (!el) {
                var d = document.createElement('div'), s = document.createElement('span');
                s.textContent = label; el = document.createElement('b'); el.setAttribute('data-k', label);
                d.appendChild(s); d.appendChild(el); kv.appendChild(d);
            }
            el.textContent = v || '—';
        };
        var message = function (t) { msg.textContent = t; msg.hidden = !t; img.hidden = !!t; };
        var applyZoom = function () {
            pane.classList.toggle('is-real', real);
            zoomBtn.setAttribute('aria-pressed', String(real));
            zoomBtn.title = real ? 'Ajustar al panel' : 'Ampliar a tamaño real (100 %)';
            zoomBtn.setAttribute('aria-label', zoomBtn.title);
            zoomBtn.innerHTML = icon(real ? UNFIT : FIT);
        };
        var showSize = function (path) {
            clearTimeout(timer);
            if (sizes[path] !== undefined) { setKv('Tamaño', sizes[path]); return; }
            // Con las flechas se pasa rápido por muchas filas: solo se pide el peso donde uno se detiene.
            timer = setTimeout(function () {
                SAP.fetchJson(cfg.gallery.detail + '?path=' + encodeURIComponent(path)).then(function (r) {
                    if (!r.ok) return;
                    sizes[path] = (r.data && r.data.size) || '—';
                    if (shown === path) setKv('Tamaño', sizes[path]);
                }, function () {});
            }, 200);
        };
        var absRow = function () { return (grid.page - 1) * (grid.perPage === 'all' ? 0 : grid.perPage) + grid.active.r; };
        var draw = function () {
            var row = on ? grid.activeRow() : null;
            if (!on) return;
            var n = row ? absRow() : -1;
            $('.gv-pos', pane).textContent = row ? (n + 1).toLocaleString('es-MX') + ' de ' + (+grid.total).toLocaleString('es-MX') : '0 de 0';
            $('[data-gv="prev"]', pane).disabled = !row || n <= 0;
            $('[data-gv="next"]', pane).disabled = !row || n >= grid.total - 1;
            zoomBtn.disabled = !row;
            data.hidden = !row;
            if (!row) { shown = null; img.removeAttribute('src'); message('Selecciona una imagen de la lista para verla aquí.'); return; }
            if (shown === row.path) return;
            shown = row.path;
            message('Cargando…');
            view.scrollTop = view.scrollLeft = 0;
            img.alt = row.alt || row.name;
            img.src = row.img;
            $('.gv-name b', data).textContent = row.name;
            var pill = $('.gv-name .pv-pill', data);
            pill.className = 'pv-pill pv-pill--' + row.est_tone; pill.textContent = row.est_label;
            $('.gv-alt', data).hidden = !row.alt; $('.gv-alt span', data).textContent = row.alt || '';
            setKv('Dimensiones', '—'); setKv('Tamaño', '—'); setKv('Origen', row.src);
            setKv('Uso', row.used ? row.uso : 'Sin uso'); setKv('Subida por', row.who); setKv('Fecha', row.date);
            kv.querySelector('[data-k="Uso"]').title = row.uso_title || '';
            showSize(row.path);
        };
        img.addEventListener('load', function () {
            message('');
            setKv('Dimensiones', img.naturalWidth ? img.naturalWidth + ' × ' + img.naturalHeight + ' px' : '—');
        });
        img.addEventListener('error', function () { if (shown) message('No se pudo cargar la imagen: el archivo ya no está en su dirección.'); });

        var move = function (d) {
            if (!grid.active || grid.loading) return;
            var r = grid.active.r + d;
            if (r < 0) { if (grid.page > 1) grid.goPage(grid.page - 1, 'last'); return; }
            if (r >= grid.rows.length) { if (grid.page < grid.lastPage) grid.goPage(grid.page + 1, 0); return; }
            grid.setActive({ r: r, c: grid.active.c });
        };
        pane.addEventListener('click', function (e) {
            var b = e.target.closest('[data-gv]');
            if (!b) return;
            var k = b.getAttribute('data-gv');
            if (k === 'zoom') { real = !real; applyZoom(); } else move(k === 'next' ? 1 : -1);
        });
        view.addEventListener('keydown', function (e) {
            if (real || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
            e.preventDefault(); move(e.key === 'ArrowDown' ? 1 : -1);
        });

        // Divisor
        var setW = function (w) {
            w = Math.round(Math.max(280, Math.min(Math.max(280, wrap.clientWidth - 308), w)));
            pane.style.width = w + 'px'; mem('gv-width', w);
        };
        var drag = null;
        div.addEventListener('pointerdown', function (e) { e.preventDefault(); div.focus(); try { div.setPointerCapture(e.pointerId); } catch (x) {} drag = { x: e.clientX, w: pane.offsetWidth }; });
        div.addEventListener('pointermove', function (e) { if (drag) setW(drag.w - (e.clientX - drag.x)); });
        ['pointerup', 'pointercancel'].forEach(function (n) { div.addEventListener(n, function () { drag = null; }); });
        div.addEventListener('dblclick', function () { pane.style.width = ''; mem('gv-width', null); });
        div.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            e.preventDefault(); setW(pane.offsetWidth + (e.key === 'ArrowLeft' ? 24 : -24));
        });
        var w0 = parseInt(mem('gv-width'), 10);
        if (w0 >= 280) pane.style.width = w0 + 'px';

        var applyOn = function () {
            wrap.classList.toggle('is-off', !on);
            toggle.setAttribute('aria-pressed', String(on));
            toggle.title = on ? 'Oculta el panel de la derecha' : 'Muestra a la derecha la imagen de la fila activa';
            shown = null; draw();
        };
        toggle.addEventListener('click', function () {
            on = !on; mem('gv-preview', on ? '1' : '0'); applyOn();
            status(on ? 'Vista previa visible: muestra la imagen de la fila activa' : 'Vista previa oculta: la hoja usa todo el ancho');
        });

        var base = grid.render;
        grid.render = function () { base.apply(this, arguments); draw(); };
        applyZoom(); applyOn();

        // Copiar URL: menú de la fila (la liga lleva la dirección) y lote.
        document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('.pv-rowmenu a[data-rm]');
            if (a && a.textContent === 'Copiar URL') {
                e.preventDefault(); e.stopPropagation();
                copy([a.getAttribute('href')]);
                document.body.dispatchEvent(new MouseEvent('mousedown', { bubbles: true })); // cierra el menú
                return;
            }
            var b = e.target.closest && e.target.closest('[data-batch-act="copy-url"]');
            if (b) {
                var ids = {};
                window.SAP_LIST.selectedIds().forEach(function (id) { ids[id] = 1; });
                copy(grid.rows.filter(function (r) { return ids[r.id]; }).map(function (r) { return r.img; }));
            }
        }, true);
    }

    // ── Ficha ─────────────────────────────────────────────────────────────
    document.addEventListener('sap:action', function (e) {
        if (!e.detail || e.detail.id !== 'gal-copy') return;
        e.preventDefault();
        copy([JSON.parse($('#lgxConfig').textContent).testTrackUrl]);
    });
    var full = $('[data-gv-img]');
    if (full) {
        var ready = function () {
            if (full.naturalWidth) { $('[data-gv-dim]').value = full.naturalWidth + ' × ' + full.naturalHeight + ' px'; return; }
            full.hidden = true; $('.gv-broken').hidden = false;
        };
        if (full.complete) ready(); else { full.addEventListener('load', ready); full.addEventListener('error', ready); }
    }

    // ── Subir ─────────────────────────────────────────────────────────────
    var input = $('[data-gv-files]');
    if (input) {
        var ul = $('[data-gv-list]'), drop = $('[data-gv-drop]'), max = +input.getAttribute('data-max');
        var files = [], MB8 = 8 * 1024 * 1024;
        var sync = function () {
            var dt = new DataTransfer();
            files.forEach(function (f) { dt.items.add(f); });
            input.files = dt.files;
            Array.prototype.forEach.call(ul.querySelectorAll('img'), function (i) { URL.revokeObjectURL(i.src); });
            ul.innerHTML = '';
            files.forEach(function (f, i) {
                var li = document.createElement('li'), im = document.createElement('img'), b = document.createElement('b'), s = document.createElement('span'), x = document.createElement('button');
                im.src = URL.createObjectURL(f); im.alt = '';
                b.textContent = f.name;
                s.textContent = f.size >= 1048576 ? (f.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB';
                x.type = 'button'; x.className = 'lgx-btn'; x.textContent = 'Quitar'; x.setAttribute('aria-label', 'Quitar ' + f.name);
                x.addEventListener('click', function () { files.splice(i, 1); sync(); });
                [im, b, s, x].forEach(function (n) { li.appendChild(n); });
                ul.appendChild(li);
            });
            $('[data-gv-count]').textContent = files.length ? files.length + (files.length === 1 ? ' imagen lista' : ' imágenes listas') : 'Hasta ' + max + ' por vez';
            if (SAP.dirty) SAP.dirty.set(files.length > 0 || !!$('[name="url"]').value);
        };
        var add = function (fl) {
            var out = [];
            Array.prototype.forEach.call(fl, function (f) {
                if (!/\.(jpe?g|png|webp|svg|gif|bmp)$/i.test(f.name)) out.push(f.name + ' no es una imagen admitida');
                else if (f.size > MB8) out.push(f.name + ' pesa más de 8 MB');
                else if (files.length >= max) out.push(f.name + ' queda fuera: son hasta ' + max + ' por vez');
                else if (!files.some(function (g) { return g.name === f.name && g.size === f.size; })) files.push(f);
            });
            sync();
            if (out.length) status(out[0] + (out.length > 1 ? ' (y ' + (out.length - 1) + ' más)' : ''), 'warn');
        };
        input.addEventListener('change', function () { add(Array.prototype.slice.call(input.files)); });
        ['dragenter', 'dragover'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
        ['dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
        drop.addEventListener('drop', function (e) { add(e.dataTransfer.files); });
    }
})();
