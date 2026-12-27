/*
 * Ficha de Ecommerce › Inicio - Secciones y de sus slides, encima de logistics-ficha.js. Datos en #hsData.
 *  - Tipo y página deciden pestañas, campos, tipos y orígenes disponibles.
 *  - Destinos de enlace con LinkPicker (campos ocultos name[type|id|url|new_tab]), imágenes con la Galería, listas
 *    ordenadas de productos y categorías, fichas del carrusel y «Productos que mostrará» en vivo.
 *  - Slides: reordenar arrastrando o con flechas; se guarda al momento.
 * Los campos ya vienen llenos del servidor: si no se toca nada, se manda exactamente lo guardado.
 */
(function () {
    'use strict';
    var SAP = window.SAP, form = document.getElementById('lgxForm');
    if (!SAP || !form) return;
    var el = document.getElementById('hsData'), D = el ? JSON.parse(el.textContent) : null;
    var EDITING = document.getElementById('lgxRoot').getAttribute('data-mode') !== 'ver';
    function $(s, r) { return (r || form).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || form).querySelectorAll(s)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function field(n) { return form.querySelector('[name="' + n + '"]:not([type=hidden])') || form.querySelector('[name="' + n + '"]'); }
    function dirty() { if (SAP.dirty) SAP.dirty.set(true); }

    // Con el selector de enlaces o la galería abiertos, Esc cierra eso y no la ficha.
    window.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && document.querySelector('.admin-link-picker.is-open, .user-manager-modal.active, #imagePickerModal.active')) e.preventDefault();
    }, true);

    // ── Imágenes ──────────────────────────────────────────────────────────
    function paintImg(box, url) {
        var im = box.tagName === 'IMG' ? box : box.querySelector('img');
        if (url && im.getAttribute('src') !== url) im.src = url;
        box.hidden = !url;
    }
    $$('[data-hs-preview]').forEach(function (b) {
        b.querySelector('img').addEventListener('error', function () { b.hidden = true; });
        var i = field(b.getAttribute('data-hs-preview'));
        if (i && EDITING) i.addEventListener('input', function () { paintImg(b, i.value.trim()); });
    });

    // ── Slides: reordenar ─────────────────────────────────────────────────
    var tbl = $('[data-hs-slides]');
    if (tbl) {
        var body = tbl.tBodies[0], row = null, before = '', say = $('[data-hs-slides-msg]');
        var ids = function () { return $$('tr', body).map(function (t) { return +t.getAttribute('data-id'); }); };
        var number = function () { $$('[data-n]', body).forEach(function (n, i) { n.textContent = i + 1; }); };
        var restore = function (order) { order.split(',').forEach(function (id) { body.appendChild(body.querySelector('tr[data-id="' + id + '"]')); }); number(); };
        var saveOrder = function (old) {
            number();
            say.textContent = 'Guardando el orden…';
            var fail = function (m) { restore(old); say.textContent = m; SAP.status(m, 'bad'); };
            SAP.fetchJson(tbl.getAttribute('data-hs-slides'), { method: 'POST', body: { order: ids() } }).then(function (r) {
                if (!r.ok) { fail((r.data && r.data.message) || 'No se pudo guardar el orden.'); return; }
                say.textContent = r.data.message; SAP.status(r.data.message, 'ok');
            }, function () { fail('No se pudo guardar el orden: revisa tu conexión.'); });
        };
        body.addEventListener('dragstart', function (e) { row = e.target.closest('tr'); before = ids().join(); row.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); });
        body.addEventListener('dragover', function (e) {
            if (!row) return;
            e.preventDefault();
            var t = e.target.closest('tr');
            if (t && t !== row) { var r = t.getBoundingClientRect(); body.insertBefore(row, e.clientY < r.top + r.height / 2 ? t : t.nextSibling); }
        });
        body.addEventListener('drop', function (e) { e.preventDefault(); });
        body.addEventListener('dragend', function () { if (!row) return; row.classList.remove('is-drag'); row = null; if (before !== ids().join()) saveOrder(before); });
        body.addEventListener('click', function (e) {
            var b = e.target.closest('[data-mv]');
            if (!b) return;
            var t = b.closest('tr'), up = b.getAttribute('data-mv') === '-1', to = up ? t.previousElementSibling : t.nextElementSibling;
            if (!to) return;
            var old = ids().join();
            body.insertBefore(t, up ? to : to.nextSibling); b.focus(); saveOrder(old);
        });
    }
    if (!D || !EDITING) return;

    // ── Tipo y página ─────────────────────────────────────────────────────
    var type = field('type'), page = field('page'), zone = field('zone'), pos = field('position'), posTouched = false;
    function tab(key, on) { var t = document.querySelector('[data-sap-tab="' + key + '"]'); if (t) t.hidden = !on; }
    function fixTab() {
        var cur = document.querySelector('[data-sap-tab][aria-selected="true"]');
        if (cur && cur.hidden && SAP.tabs) SAP.tabs.show('general');
    }
    document.addEventListener('sap:tab', fixTab);
    /** Oculta las opciones que no aplican a la página; la elegida se conserva hasta que cambie la página. */
    function limit(sel, allowed, fallback, keep) {
        Array.prototype.forEach.call(sel.options, function (o) {
            var on = allowed.indexOf(o.value) >= 0 || (keep && o.value === sel.value);
            o.hidden = !on; o.disabled = !on;
        });
        if (!keep && allowed.indexOf(sel.value) < 0) sel.value = fallback;
        if (sel.__sapF4) sel.__sapF4.refresh();
    }
    function sync(first) {
        var p = page.value;
        limit(type, D.types[p] || [], 'product_carousel', first);
        ['source', 'pcb_source'].forEach(function (n) { limit(field(n), D.sources[p] || [], 'featured', first); });
        var t = type.value, hero = t === 'hero_slider';
        tab('config', !hero); tab('slides', hero); fixTab();
        $$('[data-hs-config]').forEach(function (b) { b.hidden = b.getAttribute('data-hs-config') !== t; });
        $$('[data-hs-pages]').forEach(function (b) {
            b.hidden = b.getAttribute('data-hs-pages').split(' ').indexOf(p) < 0 && !(first && !b.hidden);
        });
        $$('[data-hs-when]').forEach(function (b) { b.hidden = field(b.getAttribute('data-hs-when')).value !== b.getAttribute('data-is'); });
        // El carrusel de fichas solo va en la barra lateral.
        var stack = zone.querySelector('option[value="stack"]');
        stack.disabled = stack.hidden = t === 'card_carousel';
        if (t === 'card_carousel') zone.value = 'sidebar';
        var note = $('[data-hs-type-note]'); if (note) note.hidden = D.create || t === D.type;
    }
    form.addEventListener('change', function (e) {
        var t = e.target;
        if (t === page) {
            sync(false);
            var n = D.sizes[page.value], last = n === undefined ? 0 : (page.value === D.page && !D.create ? n : n + 1);
            if (last && (!posTouched || !D.create)) pos.value = last;
            var h = pos.closest('.pyf-fld').querySelector('.pyf-fld__hint');
            if (h && last) h.textContent = 'de ' + last;
        } else if (t === type || /source$/.test(t.name || '')) sync(true);
        preview();
    });
    form.addEventListener('input', function (e) { if (e.target === pos) posTouched = true; if (/(^|_)(limit|tag)$/.test(e.target.name || '')) preview(); });

    // ── Enlaces ───────────────────────────────────────────────────────────
    function mountLinks(root) {
        $$('[data-hs-link]', root).forEach(function (b) {
            if (b.__on || b.closest('template')) return;
            var ui = $('[data-hs-link-ui]', b), get = function (k) { return $('[data-k="' + k + '"]', b); };
            if (!window.LinkPicker) { ui.innerHTML = '<span class="pyf-fld__hint">El selector de enlaces no cargó. Recarga la página para cambiar el destino.</span>'; return; }
            b.__on = true;
            window.LinkPicker.mountField(ui, {
                value: get('type').value ? { type: get('type').value, id: get('id').value, url: get('url').value, new_tab: get('new_tab').value === '1' } : null,
                onChange: function (v) {
                    get('type').value = v ? v.type : ''; get('id').value = v && v.id != null ? v.id : '';
                    get('url').value = (v && v.url) || ''; get('new_tab').value = v && v.new_tab ? '1' : '0';
                    dirty();
                }
            });
        });
    }

    // ── Listas de productos y categorías ──────────────────────────────────
    function rowHtml(name, r, single, sort) {
        return '<li class="lgx-list__i"' + (sort ? ' draggable="true"' : '') + ' data-id="' + esc(r.id) + '"><input type="hidden" name="' + name + (single ? '' : '[]') + '" value="' + esc(r.id) + '">' +
            (sort ? '<span class="lgx-list__grip" aria-hidden="true">⠿</span>' : '') + '<span class="lgx-list__m"><b>' + esc(r.name) + '</b>' + (r.sku ? '<small>' + esc(r.sku) + '</small>' : '') + '</span>' +
            (!sort ? '' : '<button type="button" class="lgx-ib" data-mv="-1" aria-label="Subir ' + esc(r.name) + '">↑</button><button type="button" class="lgx-ib" data-mv="1" aria-label="Bajar ' + esc(r.name) + '">↓</button>') +
            '<button type="button" class="lgx-ib lgx-ib--bad" data-rm aria-label="Quitar ' + esc(r.name) + '">✕</button></li>';
    }
    $$('[data-hs-list]').forEach(function (box) {
        var name = box.getAttribute('data-name'), single = box.hasAttribute('data-single'), sort = box.hasAttribute('data-sortable'), rows = $('[data-hs-rows]', box), empty = $('[data-hs-empty]', box), drag = null;
        var has = function (id) { return !!rows.querySelector('li[data-id="' + id + '"]'); };
        var changed = function () { if (empty) empty.hidden = !!rows.children.length; dirty(); preview(); };
        var add = function (r) { if (single) rows.innerHTML = ''; if (!has(r.id)) { rows.insertAdjacentHTML('beforeend', rowHtml(name, r, single, sort)); changed(); } };
        rows.addEventListener('click', function (e) {
            var b = e.target.closest('button'), li = b && b.closest('li');
            if (!li) return;
            if (b.hasAttribute('data-rm')) { li.remove(); changed(); return; }
            var up = b.getAttribute('data-mv') === '-1', to = up ? li.previousElementSibling : li.nextElementSibling;
            if (to) { rows.insertBefore(li, up ? to : to.nextSibling); b.focus(); changed(); }
        });
        rows.addEventListener('dragstart', function (e) { drag = e.target.closest('li'); if (drag) { drag.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); } });
        rows.addEventListener('dragover', function (e) {
            if (!drag) return;
            e.preventDefault();
            var li = e.target.closest('li');
            if (li && li !== drag) { var r = li.getBoundingClientRect(); rows.insertBefore(drag, e.clientY < r.top + r.height / 2 ? li : li.nextSibling); }
        });
        rows.addEventListener('drop', function (e) { e.preventDefault(); });
        rows.addEventListener('dragend', function () { if (drag) { drag.classList.remove('is-drag'); drag = null; changed(); } });

        var sel = $('[data-hs-add]', box);
        if (sel) sel.addEventListener('change', function (e) {
            e.stopPropagation();
            var o = sel.options[sel.selectedIndex];
            if (o && o.value) add({ id: o.value, name: o.textContent.replace(/^[—\s]+/, '') });
            sel.value = '';
        });
        var q = $('[data-hs-search]', box), res = $('[data-hs-results]', box), found = [], timer = null, seq = 0;
        if (!q) return;
        // Buscar no es un cambio de la ficha.
        ['input', 'change'].forEach(function (ev) { q.addEventListener(ev, function (e) { e.stopPropagation(); }); });
        var show = function (html) { res.innerHTML = html; res.hidden = false; };
        q.addEventListener('input', function () {
            clearTimeout(timer);
            var t = q.value.trim(), my = ++seq;
            if (t.length < 2) { res.hidden = true; return; }
            timer = setTimeout(function () {
                SAP.fetchJson(D.searchUrl + '?q=' + encodeURIComponent(t)).then(function (r) {
                    if (my !== seq) return;
                    found = (r.ok && Array.isArray(r.data) ? r.data : []).filter(function (p) { return !has(p.id); });
                    show(found.map(function (p, i) { return '<button type="button" role="option" data-add="' + i + '"><b>' + esc(p.name) + '</b><small>' + esc(p.sku || '—') + '</small></button>'; }).join('') || '<p>' + (r.ok ? 'Sin resultados que no estén ya en la lista.' : 'No se pudo buscar.') + '</p>');
                }, function () { if (my === seq) show('<p>No se pudo buscar: revisa tu conexión.</p>'); });
            }, 250);
        });
        q.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !res.hidden) { e.preventDefault(); e.stopPropagation(); res.hidden = true; }
            if (e.key === 'ArrowDown' && !res.hidden && $('button', res)) { e.preventDefault(); $('button', res).focus(); }
            if (e.key === 'Enter') { e.preventDefault(); if (!res.hidden && found.length === 1) $('button', res).click(); }
        });
        res.addEventListener('click', function (e) {
            var b = e.target.closest('[data-add]');
            if (!b) return;
            add(found[+b.getAttribute('data-add')]);
            res.hidden = true; q.value = ''; q.focus();
        });
        document.addEventListener('click', function (e) { if (!box.contains(e.target)) res.hidden = true; });
    });

    // ── Etiquetas ─────────────────────────────────────────────────────────
    var tags = document.getElementById('hsTags'), tt = null;
    $$('[data-hs-tag] input').forEach(function (i) {
        i.setAttribute('list', 'hsTags');
        var load = function () {
            clearTimeout(tt);
            tt = setTimeout(function () {
                SAP.fetchJson(D.tagsUrl + '?q=' + encodeURIComponent(i.value.trim())).then(function (r) {
                    if (r.ok && Array.isArray(r.data)) tags.innerHTML = r.data.map(function (t) { return '<option value="' + esc(t) + '"></option>'; }).join('');
                }, function () {});
            }, 200);
        };
        i.addEventListener('focus', load); i.addEventListener('input', load);
    });

    // ── Fichas del carrusel ───────────────────────────────────────────────
    var cards = $('[data-hs-cards]'), addCard = $('[data-hs-card-add]'), tpl = $('[data-hs-card-tpl]'), cs = 1000;
    if (cards) {
        var renum = function () { $$('[data-hs-card-n]', cards).forEach(function (n, i) { n.textContent = 'Ficha ' + (i + 1); }); addCard.disabled = cards.children.length >= +cards.getAttribute('data-max'); };
        addCard.addEventListener('click', function () {
            cards.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__I__/g, cs++));
            mountLinks(cards); renum(); dirty(); $('[data-hs-img]', cards.lastElementChild).focus();
        });
        cards.addEventListener('click', function (e) {
            var b = e.target.closest('button'), c = b && b.closest('[data-hs-card]');
            if (!c) return;
            if (b.hasAttribute('data-hs-gallery')) { window.openImagePicker($('[data-hs-img]', c).id); return; }
            if (b.hasAttribute('data-card-rm')) { c.remove(); renum(); dirty(); return; }
            var mv = b.getAttribute('data-card-mv');
            if (!mv) return;
            var to = mv === '-1' ? c.previousElementSibling : c.nextElementSibling;
            if (to) { cards.insertBefore(c, mv === '-1' ? to : to.nextSibling); b.focus(); renum(); dirty(); }
        });
        cards.addEventListener('input', function (e) { if (e.target.hasAttribute('data-hs-img')) paintImg($('[data-hs-thumb]', e.target.closest('[data-hs-card]')), e.target.value.trim()); });
        renum();
    }

    // ── Productos que mostrará ────────────────────────────────────────────
    var side = $('[data-hs-products]'), pt = null, ps = 0;
    function preview() {
        clearTimeout(pt);
        var on = ['product_carousel', 'product_carousel_banner', 'pool_calculator'].indexOf(type.value) >= 0;
        side.hidden = !on;
        if (!on) return;
        pt = setTimeout(function () {
            var my = ++ps, fd = new FormData(form);
            fd.delete('_method');
            if (!D.create) fd.append('section_id', JSON.parse(document.getElementById('lgxConfig').textContent).id);
            SAP.fetchJson(D.previewUrl, { method: 'POST', body: fd }).then(function (r) {
                if (my !== ps) return;
                var d = r.ok && r.data ? r.data : { items: [], note: 'No se pudo calcular: revisa la configuración.' };
                $('[data-hs-products-n]').textContent = d.items.length;
                $('[data-hs-products-list]').innerHTML = d.items.map(function (p) { return '<li class="lgx-list__i"><span class="lgx-list__m"><a class="pyf-lnk" href="' + esc(p.url) + '">' + esc(p.name) + '</a><small>' + esc(p.sub) + '</small></span></li>'; }).join('');
                var e = $('[data-hs-products-empty]'), n = $('[data-hs-products-note]');
                e.hidden = d.items.length > 0; e.textContent = d.note && !d.items.length ? d.note : 'Con este origen no hay productos publicados: la sección no se vería.';
                n.hidden = !d.items.length || !d.note; n.textContent = d.note || '';
            }, function () {});
        }, 350);
    }

    sync(true);
    if (window.LinkPicker || document.readyState === 'complete') mountLinks(form);
    else window.addEventListener('load', function () { mountLinks(form); });
})();
