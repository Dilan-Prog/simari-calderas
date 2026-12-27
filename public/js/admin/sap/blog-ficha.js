/*
 * Blog v2 — ficha (Crear / Editar), encima de logistics-ficha.js: slug automático, contadores y vista previa de Google,
 * portada, cuerpo con Quill (el editor del proyecto) y productos relacionados con lupa y orden.
 */
(function () {
    'use strict';
    var SAP = window.SAP, form = document.getElementById('lgxForm'), cfgEl = document.getElementById('lgxConfig');
    if (!SAP || !form || !cfgEl) return;
    var C = JSON.parse(cfgEl.textContent);
    function $(s, r) { return (r || form).querySelector(s); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function val(n) { return String($('[name="' + n + '"]').value || '').trim(); }
    function slugify(s) { return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 220); }
    function dirty() { SAP.dirty.set(true); }

    // La galería abierta atiende su propio Esc: la ficha no debe salirse.
    window.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.querySelector('#imagePickerModal.active')) e.preventDefault(); }, true);

    // ── Slug, contadores, Google y portada ────────────────────────────────
    var slug = $('[name="slug"]'), auto = C.mode === 'crear' && !slug.value;
    function hint(n, t, long) { var f = $('.pyf-fld[data-fid="' + n + '"]'); $('.pyf-fld__hint', f).textContent = t; f.classList.toggle('is-long', !!long); }
    function paint() {
        var s = slugify(val('slug') || val('title')) || '…', t = val('seo_title'), d = val('seo_description'), dd = d || val('excerpt');
        hint('slug', window.location.hostname + '/blog/' + s);
        hint('seo_title', t.length + ' / 60', t.length > 60);
        hint('seo_description', d.length + ' / 160', d.length > 160);
        $('[data-goo-u]').textContent = window.location.hostname + ' › blog › ' + s;
        $('[data-goo-t]').textContent = t || val('title') || C.label;
        $('[data-goo-d]').textContent = dd ? (dd.length > 160 ? dd.slice(0, 157) + '…' : dd) : 'Sin descripción: Google elegirá un texto de la página.';
        var box = $('[data-blx-cover]'), im = $('img', box), u = val('cover_image_url');
        if (u && !/^(https?:\/\/|\/)/i.test(u)) u = '/media/' + u;
        box.hidden = !u;
        if (u && im.getAttribute('src') !== u) im.src = u;
    }
    var coverImg = $('[data-blx-cover] img');
    function badCover() { coverImg.parentNode.hidden = true; }
    coverImg.addEventListener('error', badCover);
    if (coverImg.getAttribute('src') && coverImg.complete && !coverImg.naturalWidth) badCover();
    form.addEventListener('input', function (e) {
        if (e.target === slug) auto = slug.value.trim() === '';
        if (e.target.name === 'title' && auto) slug.value = slugify(e.target.value);
        paint();
    });
    form.addEventListener('change', paint);
    slug.addEventListener('blur', function () { slug.value = slugify(slug.value); paint(); });
    paint();

    // ── Cuerpo ────────────────────────────────────────────────────────────
    var area = $('textarea[name="content"]');
    if (window.Quill) {
        var Delta = window.Quill.import('delta'), pick = $('#blx-body-img'), at = 0;
        var quill = new window.Quill($('[data-blx-editor]'), {
            theme: 'snow', placeholder: 'Escribe el artículo…',
            formats: ['header', 'bold', 'italic', 'underline', 'strike', 'script', 'list', 'indent', 'blockquote', 'code-block', 'align', 'link', 'image', 'alt', 'width', 'height'],
            modules: {
                toolbar: { container: $('[data-blx-toolbar]'), handlers: { image: function () {
                    var r = quill.getSelection(true);
                    at = r ? r.index : quill.getLength() - 1;
                    pick.value = '';
                    window.openImagePicker('blx-body-img');
                } } },
                // Una imagen pegada o arrastrada quedaría incrustada en el texto: se pide subirla a la Galería.
                uploader: { handler: function () { SAP.status('Para agregar una imagen usa el botón Imagen de la barra: se guarda en la Galería.', 'warn'); } }
            }
        });
        quill.clipboard.addMatcher('IMG', function (node, delta) { return /^(https?:\/\/|\/)/i.test(node.getAttribute('src') || '') ? delta : new Delta(); });
        if (area.value.trim()) quill.clipboard.dangerouslyPasteHTML(area.value, 'silent');
        quill.history.clear();
        quill.root.setAttribute('aria-labelledby', 'blx-body-l');
        quill.on('text-change', function () { area.value = html(); dirty(); });
        pick.addEventListener('change', function (e) {
            e.stopPropagation();
            var url = pick.value;
            if (!url) return;
            pick.value = '';
            var box = document.createElement('div');
            box.innerHTML = '<label class="sap-label" for="blx-alt">Describe la imagen</label><input id="blx-alt" class="sap-input" type="text" maxlength="255" autocomplete="off">';
            SAP.dialog.open({
                title: 'Texto ALT de la imagen', content: box, layer: 'confirm', width: 440,
                buttons: [{ id: 'cancel', label: 'Cancelar' }, { id: 'ok', label: 'Insertar imagen', primary: true, onClick: function () {
                    quill.insertEmbed(at, 'image', url, 'user');
                    quill.formatText(at, 1, 'alt', box.querySelector('input').value.trim(), 'user');
                    quill.setSelection(at + 1, 0);
                    return true;
                } }]
            });
            setTimeout(function () { box.querySelector('input').focus(); }, 30);
        });
    }
    // Quill guarda las viñetas como <ol><li data-list="bullet">: se convierten en listas de verdad.
    function html() {
        var tmp = document.createElement('div');
        tmp.innerHTML = quill.root.innerHTML;
        tmp.querySelectorAll('.ql-ui').forEach(function (n) { n.remove(); });
        tmp.querySelectorAll('ol').forEach(function (ol) {
            var frag = document.createDocumentFragment(), cur = null, type = null;
            Array.prototype.slice.call(ol.children).forEach(function (li) {
                var t = li.getAttribute('data-list') === 'bullet' ? 'ul' : 'ol';
                if (t !== type) { cur = document.createElement(t); frag.appendChild(cur); type = t; }
                li.removeAttribute('data-list');
                cur.appendChild(li);
            });
            ol.replaceWith(frag);
        });
        return tmp.textContent.trim() === '' && !tmp.querySelector('img') ? '' : tmp.innerHTML;
    }

    // ── Productos relacionados ────────────────────────────────────────────
    var prods = C.products || [], list = $('[data-blx-products]'), drag = null;
    function draw() {
        list.innerHTML = prods.map(function (p, i) {
            return '<li class="lgx-list__i" draggable="true" data-id="' + p.id + '"><input type="hidden" name="product_ids[]" value="' + p.id + '"><span class="lgx-list__grip" aria-hidden="true">⠿</span><span class="blx-n">' + (i + 1) + '</span>' +
                '<span class="lgx-list__m"><b>' + esc(p.name) + '</b><small>' + esc(p.sku) + (p.brand !== '—' ? ' · ' + esc(p.brand) : '') + ' · ' + esc(p.price) + '</small></span>' +
                '<span class="pv-pill pv-pill--' + esc(p.st[1]) + '">' + esc(p.st[0]) + '</span>' +
                '<button type="button" class="lgx-ib" data-mv="-1" aria-label="Subir ' + esc(p.name) + '">↑</button><button type="button" class="lgx-ib" data-mv="1" aria-label="Bajar ' + esc(p.name) + '">↓</button>' +
                '<button type="button" class="lgx-ib lgx-ib--bad" data-rm aria-label="Quitar ' + esc(p.name) + '">✕</button></li>';
        }).join('');
        $('[data-blx-empty]').hidden = prods.length > 0;
        if (SAP.tabs && SAP.tabs.setCount) SAP.tabs.setCount('productos', prods.length);
    }
    function index(li) { return prods.findIndex(function (p) { return String(p.id) === li.getAttribute('data-id'); }); }
    list.addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (!b) return;
        var i = index(b.closest('li')), mv = +b.getAttribute('data-mv');
        if (b.hasAttribute('data-rm')) prods.splice(i, 1);
        else if (prods[i + mv]) prods.splice(i + mv, 0, prods.splice(i, 1)[0]);
        else return;
        draw(); dirty();
        if (mv) $('[data-mv="' + mv + '"]', list.children[i + mv]).focus();
    });
    list.addEventListener('dragstart', function (e) { drag = e.target.closest('li'); if (drag) { drag.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); } });
    list.addEventListener('dragover', function (e) {
        var li = e.target.closest('li');
        if (!drag) return;
        e.preventDefault();
        if (li && li !== drag) { var r = li.getBoundingClientRect(); list.insertBefore(drag, e.clientY < r.top + r.height / 2 ? li : li.nextSibling); }
    });
    list.addEventListener('drop', function (e) { e.preventDefault(); });
    list.addEventListener('dragend', function () {
        if (!drag) return;
        drag = null;
        prods = Array.prototype.map.call(list.children, function (li) { return prods[index(li)]; });
        draw(); dirty();
    });
    $('[data-blx-add]').addEventListener('click', function () {
        SAP.f4.open({
            title: 'Seleccionar productos relacionados', url: C.productsUrl, multi: true, selected: prods.map(function (p) { return p.id; }),
            onSelect: function (rows) {
                var ids = rows.map(function (r) { return String(r.id); });
                var keep = prods.filter(function (p) { return ids.indexOf(String(p.id)) >= 0; });
                var add = ids.filter(function (id) { return !keep.some(function (p) { return String(p.id) === id; }); });
                if (keep.length + add.length > C.maxProducts) { SAP.status('Máximo ' + C.maxProducts + ' productos relacionados.', 'warn'); return; }
                var changed = add.length > 0 || keep.length !== prods.length;
                function apply(extra) { prods = keep.concat(extra); draw(); if (changed) dirty(); }
                if (!add.length) { apply([]); return; }
                // Se piden al servidor: los marcados en una búsqueda anterior ya no vienen completos en la lupa.
                SAP.fetchJson(C.productsUrl + '?' + add.map(function (id) { return 'ids[]=' + encodeURIComponent(id); }).join('&')).then(function (r) {
                    if (!r.ok) { SAP.status('No se pudieron agregar los productos.', 'bad'); return; }
                    apply(add.map(function (id) { return r.data.rows.filter(function (x) { return String(x.id) === id; })[0]; }).filter(Boolean));
                });
            }
        });
    });
    draw();
})();
