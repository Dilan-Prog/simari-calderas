/*
 * Fichas de Ecommerce › Categorías, Marcas y Colecciones: lo propio encima de logistics-ficha.js.
 *  - Slug automático desde el nombre al crear, URL y vista previa de Google al escribir, contadores 60 / 160.
 *  - Categorías: padres según el nivel, orden de subcategorías, FAQ, tabla de filtros técnicos (se refresca al guardar el
 *    editor de filtros, evento «category-filters:saved») y «Ir a editor en vivo» al crear (guarda inactiva y lo abre).
 *  - Marcas: vista previa del logotipo.
 */
(function () {
    'use strict';
    var SAP = window.SAP, form = document.getElementById('lgxForm'), cfgEl = document.getElementById('lgxConfig');
    if (!SAP || !form || !cfgEl) return;
    var C = JSON.parse(cfgEl.textContent);
    var EDITING = C.mode !== 'ver', BASE = C.urlBase || 'catalogo', MAX = C.seoMax || [60, 160];
    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function fld(n) { return form.querySelector('.pyf-fld[data-fid="' + n + '"] [name="' + n + '"]:not([type=hidden])'); }
    function val(n) { var e = fld(n); return e ? String(e.value || '').trim() : ''; }
    function dirty() { if (SAP.dirty) SAP.dirty.set(true); }
    function slugify(s) { return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''); }

    // Un diálogo clásico abierto (galería, filtros) atiende su propio Esc: la ficha no debe salirse.
    window.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && $('.user-manager-modal.active, #imagePickerModal.active, #categoryFiltersModal.active')) e.preventDefault();
    }, true);

    // ── Nivel → padres posibles ───────────────────────────────────────────
    var lvl = fld('level'), par = fld('parent_id');
    function parentSlug() {
        var p = (C.parents || []).filter(function (x) { return String(x.id) === val('parent_id'); })[0];
        return p && val('level') !== '1' ? p.slug + '/' : '';
    }
    function drawParents() {
        if (!lvl || !par) return;
        var n = +lvl.value, cur = par.value;
        var list = (C.parents || []).filter(function (p) { return p.level === n - 1; });
        par.innerHTML = '<option value="">' + (n === 1 ? 'Ninguna (categoría principal)' : 'Elige la categoría padre…') + '</option>' + list.map(function (p) { return '<option value="' + p.id + '">' + esc(p.path) + '</option>'; }).join('');
        par.value = list.some(function (p) { return String(p.id) === cur; }) ? cur : '';
        par.disabled = n === 1;
    }

    // ── Vistas previas ────────────────────────────────────────────────────
    function hint(name, text) { var h = $('.pyf-fld[data-fid="' + name + '"] .pyf-fld__hint', form); if (h) h.textContent = text; }
    function setImg(box, url) {
        if (!box) return;
        var im = $('img', box);
        if (url) { if (im.getAttribute('src') !== url) im.src = url; box.hidden = false; } else { box.hidden = true; }
    }
    function paint() {
        var slug = parentSlug() + (slugify(val('slug').split('/').pop()) || '…');
        var brand = !lvl && !C.urlBase;
        if (!brand) hint('slug', window.location.hostname + '/' + BASE + '/' + slug);
        var t = val('seo_title'), d = val('seo_description');
        hint('seo_title', t.length + ' / ' + MAX[0]); hint('seo_description', d.length + ' / ' + MAX[1]);
        if (fld('seo_title')) fld('seo_title').closest('.pyf-fld').classList.toggle('is-long', t.length > MAX[0]);
        if (fld('seo_description')) fld('seo_description').closest('.pyf-fld').classList.toggle('is-long', d.length > MAX[1]);
        var g = $('[data-goo]');
        if (g) {
            $('[data-goo-u]', g).textContent = window.location.hostname + ' › ' + BASE + ' › ' + slug;
            $('[data-goo-t]', g).textContent = t || val('name') || C.label;
            var dd = d || val('description');
            $('[data-goo-d]', g).textContent = dd ? (dd.length > 160 ? dd.slice(0, 157) + '…' : dd) : 'Sin descripción: Google elegirá un texto de la página.';
        }
        $$('[data-img-preview]').forEach(function (b) { setImg(b, val(b.getAttribute('data-img-preview'))); });
        var ln = $('[data-logo-name]'); if (ln) ln.textContent = val('name') || 'Logo';
        var la = $('[data-logo-alt]'); if (la) la.textContent = val('logo_alt') ? 'ALT: ' + val('logo_alt') : 'Sin ALT';
    }
    if (EDITING) {
        var slugTouched = C.mode !== 'crear' || val('slug') !== '';
        form.addEventListener('input', function (e) {
            if (e.target.name === 'slug') slugTouched = val('slug') !== '';
            if (e.target.name === 'name' && !slugTouched && fld('slug')) fld('slug').value = slugify(e.target.value);
            paint();
        });
        form.addEventListener('change', function (e) { if (e.target === lvl) drawParents(); paint(); });
        if (fld('slug')) fld('slug').addEventListener('blur', function () { if (this.value.trim()) { this.value = slugify(this.value.split('/').pop()); paint(); } });
        if (par && lvl) par.disabled = lvl.value === '1';
        paint();
    }
    $$('[data-img-preview] img').forEach(function (im) { im.addEventListener('error', function () { im.parentNode.hidden = true; }); });

    // ── Orden de las subcategorías ────────────────────────────────────────
    var list = $('[data-sort-list]', form), drag = null;
    if (list) {
        list.addEventListener('dragstart', function (e) { drag = e.target.closest('li'); if (drag) { drag.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); } });
        list.addEventListener('dragover', function (e) {
            var li = e.target.closest('li');
            if (!drag) return;
            e.preventDefault();
            if (!li || li === drag) return;
            var r = li.getBoundingClientRect();
            list.insertBefore(drag, e.clientY < r.top + r.height / 2 ? li : li.nextSibling);
            dirty();
        });
        list.addEventListener('drop', function (e) { e.preventDefault(); });
        list.addEventListener('dragend', function () { if (drag) drag.classList.remove('is-drag'); drag = null; });
        list.addEventListener('click', function (e) {
            var b = e.target.closest('[data-sort]');
            if (!b) return;
            var li = b.closest('li'), up = b.getAttribute('data-sort') === '-1';
            var to = up ? li.previousElementSibling : li.nextElementSibling;
            if (!to) return;
            list.insertBefore(li, up ? to : to.nextSibling);
            b.focus(); dirty();
        });
    }

    // ── FAQ ───────────────────────────────────────────────────────────────
    var faqs = $('[data-faq-list]', form), tpl = $('[data-faq-tpl]', form);
    if (faqs && tpl) {
        var seq = 1000;
        var empty = function () { $('[data-faq-empty]', form).hidden = !!faqs.children.length; };
        form.addEventListener('click', function (e) {
            if (e.target.closest('[data-faq-add]')) {
                faqs.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__I__/g, seq++));
                empty(); dirty();
                faqs.lastElementChild.querySelector('input').focus();
            }
            var del = e.target.closest('[data-faq-del]');
            if (del) { del.closest('[data-faq]').remove(); empty(); dirty(); }
        });
    }

    // ── Filtros técnicos ──────────────────────────────────────────────────
    function drawFilters(d) {
        var box = $('[data-filters-table]');
        if (!box || !d) return;
        var rows = (d.groups || []).map(function (g) { return { g: g, from: '' }; });
        (d.inherited || []).forEach(function (i) { i.groups.forEach(function (g) { rows.push({ g: g, from: i.category_name }); }); });
        box.innerHTML = rows.length ? '<div class="pyf-tbl-wrap"><table class="pyf-tbl"><thead><tr><th>Grupo</th><th>Opciones (etiquetas)</th><th>Origen</th><th>Estatus</th><th class="is-r">Orden</th></tr></thead><tbody>' + rows.map(function (r) {
            return '<tr><td><b>' + esc(r.g.name) + '</b></td><td class="is-wrap">' + r.g.options.map(function (o) { return esc(o.label) + (o.is_active ? '' : ' (oculta)'); }).join(' · ') + '</td>' +
                '<td>' + (r.from ? 'Heredado de ' + esc(r.from) : 'Propio') + '</td><td><span class="pv-pill pv-pill--' + (r.g.is_active ? 'ok">Activo' : 'neu">Inactivo') + '</span></td><td class="is-r">' + (r.g.sort_order + 1) + '</td></tr>';
        }).join('') + '</tbody></table></div>' : '<p class="pyf-empty">Sin grupos de filtros: el catálogo muestra solo marca y precio.</p>';
        var tags = $('[data-filters-tags]');
        tags.innerHTML = (d.tag_suggestions || []).slice(0, 20).map(function (t) { return '<span class="lgx-chip">' + esc(t.tag) + ' <b>' + t.count + '</b></span>'; }).join('') || '<p class="pyf-empty">Sin etiquetas por sugerir.</p>';
        if (SAP.tabs && SAP.tabs.setCount) SAP.tabs.setCount('filtros', (d.groups || []).length);
    }
    var fEl = document.getElementById('catFilters');
    if (fEl) drawFilters(JSON.parse(fEl.textContent));
    document.addEventListener('category-filters:saved', function (e) { drawFilters(e.detail); });

    // ── «Ir a editor en vivo» ─────────────────────────────────────────────
    function liveCreate() {
        var then = form.querySelector('[name="then"]');
        then.value = 'editor';
        Promise.resolve(SAP.dirty.save()).then(function (ok) { if (!ok) then.value = ''; }, function () { then.value = ''; });
    }
    document.addEventListener('sap:action', function (e) { if (e.detail && e.detail.id === 'live-create') { e.preventDefault(); liveCreate(); } });
    form.addEventListener('click', function (e) {
        if (e.target.closest('[data-live-create]')) liveCreate();
    });
})();
