/*
 * Fichas de Ecommerce › Menús (menú y elemento), encima de logistics-ficha.js.
 *  - Árbol [data-mnx-sort]: reordenar dentro del mismo nivel arrastrando o con las flechas; se guarda al momento.
 *  - Elemento (Crear / Editar): «Tipo de destino» muestra solo su campo, cambia el catálogo de la lupa F4 y pinta la
 *    URL ya resuelta. Datos en #mnxLink.
 */
(function () {
    'use strict';
    var SAP = window.SAP, form = document.getElementById('lgxForm');
    if (!SAP || !form) return;

    // ── Árbol ─────────────────────────────────────────────────────────────
    function nodes(ul) { return Array.prototype.filter.call(ul.children, function (x) { return x.classList.contains('mnx-node'); }); }
    function ids(ul) { return nodes(ul).map(function (li) { return +li.getAttribute('data-id'); }); }
    function restore(ul, order) {
        order.forEach(function (id) { ul.appendChild(nodes(ul).filter(function (li) { return +li.getAttribute('data-id') === id; })[0]); });
    }
    // Un guardado a la vez por lista: si se mueve otra vez mientras guarda, al terminar se manda el último orden.
    function save(ul) {
        if (ul.__busy) { ul.__again = true; return; }
        var order = ids(ul);
        if (order.join() === ul.__saved.join()) return;
        ul.__busy = true;
        SAP.fetchJson(ul.getAttribute('data-mnx-sort'), { method: 'POST', body: { order: order } }).then(function (r) {
            ul.__busy = false;
            var d = r.data || {};
            if (r.ok) { ul.__saved = order; SAP.status(d.message || 'Orden guardado.', 'ok'); }
            else { ul.__again = false; restore(ul, ul.__saved); SAP.status(d.message || 'No se pudo guardar el orden.', 'bad'); }
            if (ul.__again) { ul.__again = false; save(ul); }
        }, function () { ul.__busy = false; ul.__again = false; restore(ul, ul.__saved); SAP.status('No se guardó el orden: revisa tu conexión.', 'bad'); });
    }
    Array.prototype.forEach.call(form.querySelectorAll('[data-mnx-sort]'), function (ul) {
        var drag = null;
        ul.__saved = ids(ul);
        ul.addEventListener('dragstart', function (e) {
            var li = e.target.closest && e.target.closest('.mnx-node');
            if (!li || li.parentNode !== ul) return; // es de una lista anidada: la atiende ella
            e.stopPropagation();
            drag = li; li.classList.add('is-drag');
            e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', '');
        });
        ul.addEventListener('dragover', function (e) {
            if (!drag) return;
            e.preventDefault();
            var li = e.target.closest('.mnx-node');
            while (li && li.parentNode !== ul) li = li.parentNode.closest('.mnx-node');
            if (li && li !== drag) { var r = li.getBoundingClientRect(); ul.insertBefore(drag, e.clientY < r.top + r.height / 2 ? li : li.nextSibling); }
        });
        ul.addEventListener('drop', function (e) { if (drag) e.preventDefault(); });
        ul.addEventListener('dragend', function () { if (!drag) return; drag.classList.remove('is-drag'); drag = null; save(ul); });
        ul.addEventListener('click', function (e) {
            var b = e.target.closest('[data-mnx-mv]'), li = b && b.closest('.mnx-node');
            if (!li || li.parentNode !== ul) return;
            var list = nodes(ul), i = list.indexOf(li), up = b.getAttribute('data-mnx-mv') === '-1';
            var other = list[i + (up ? -1 : 1)];
            if (!other) return;
            ul.insertBefore(up ? li : other, up ? other : li);
            b.focus();
            save(ul);
        });
    });

    // ── Tipo de destino ───────────────────────────────────────────────────
    var el = document.getElementById('mnxLink');
    if (!el) return;
    var D = JSON.parse(el.textContent);
    var type = form.querySelector('select[name="link_type"]');
    var ent = form.querySelector('select[name="linked_entity_id"]');
    var page = form.querySelector('select[name="static_page_route"]');
    var url = document.getElementById('fld-resolved_url'), purl = document.getElementById('fld-static_url');
    var fld = ent.closest('.pyf-fld'), lab = fld.querySelector('.pyf-fld__l').firstChild;
    var boxes = Array.prototype.slice.call(form.querySelectorAll('[data-link-box]'));
    // Qué falta lo decide el servidor según el tipo elegido, no la revisión previa de la ficha.
    boxes.forEach(function (b) { Array.prototype.forEach.call(b.querySelectorAll('.pyf-fld'), function (f) { f.removeAttribute('data-req'); }); });
    if (ent.value && ent.options[ent.selectedIndex]) ent.options[ent.selectedIndex].setAttribute('data-url', D.url);

    function paintUrl() {
        var o = ent.options[ent.selectedIndex];
        url.value = (ent.value && o && o.getAttribute('data-url')) || '';
        purl.value = D.pages[page.value] || '';
    }
    function paint() {
        var t = type.value, name = D.labels[t];
        boxes.forEach(function (b) {
            var k = b.getAttribute('data-link-box');
            b.style.display = (k === 'entity' ? !!name : k === t) ? 'contents' : 'none';
        });
        if (name) {
            lab.nodeValue = name;
            fld.setAttribute('data-label', name);
            ent.setAttribute('aria-label', name);
            ent.setAttribute('data-f4-title', 'Seleccionar ' + name.toLowerCase());
            ent.setAttribute('data-f4-url', D.targets.replace('__TYPE__', t));
        }
        paintUrl();
    }
    type.addEventListener('change', function () {
        // Otro tipo, otro catálogo: el registro elegido ya no sirve.
        Array.prototype.slice.call(ent.options).forEach(function (o) { if (o.value !== '') o.remove(); });
        ent.value = '';
        paint();
    });
    ent.addEventListener('change', paintUrl);
    page.addEventListener('change', paintUrl);
    paint();
})();
