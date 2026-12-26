/*
 * Ficha de Ecommerce › Colecciones (Crear / Editar), encima de logistics-ficha.js y catalog-ficha.js. Datos en #colData.
 *  - Las pestañas Condiciones y Productos aparecen según el tipo y el contenido de la página.
 *  - Condiciones por grupos (groups[g][match], groups[g][rules][r][field|operator|value]) con conteo en vivo, el mismo del
 *    editor en vivo. Solo se mandan a guardar si se tocaron (conditions_touched).
 *  - Manual: buscar, agregar, quitar y ordenar productos (product_ids[]; products_touched).
 */
(function () {
    'use strict';
    var SAP = window.SAP, form = document.getElementById('lgxForm'), el = document.getElementById('colData');
    if (!SAP || !form || !el) return;
    var D = JSON.parse(el.textContent);
    function $(s, r) { return (r || form).querySelector(s); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function touch(name) { $('[name="' + name + '"]').value = '1'; SAP.dirty.set(true); }
    var type = $('select[name="type"]'), shows = $('select[name="show_products"]');
    var FIELDS = [['tag', 'Etiqueta'], ['category_id', 'Categoría'], ['brand_id', 'Marca'], ['price', 'Precio']];
    var OPS = [['equals', 'es igual a'], ['greater_than', 'mayor que'], ['less_than', 'menor que']];

    // ── Pestañas según tipo y contenido ───────────────────────────────────
    function tab(key, on) { var t = document.querySelector('[data-sap-tab="' + key + '"]'); if (t) t.hidden = !on; }
    // La pestaña recordada (se restaura al terminar de cargar) o la abierta puede no aplicar a este tipo.
    function fixTab() {
        var cur = document.querySelector('[data-sap-tab][aria-selected="true"]');
        if (cur && cur.hidden && SAP.tabs) SAP.tabs.show('general');
    }
    document.addEventListener('sap:tab', fixTab);
    function tabs() {
        var auto = type.value === 'automatic';
        tab('condiciones', auto);
        tab('productos', !shows || shows.value === '1');
        $('[data-manual]').hidden = auto;
        $('[data-matching]').hidden = !auto;
        var eb = document.querySelector('.pyf-head__eyebrow'); if (eb) eb.textContent = 'COLECCIÓN ' + (auto ? 'AUTOMÁTICA' : 'MANUAL');
        fixTab();
        if (auto && !groups.length) { groups.push({ match: 'all', rules: [rule()] }); draw(); }
        if (auto) count();
    }

    // ── Condiciones ───────────────────────────────────────────────────────
    var groups = D.groups || [], box = $('[data-groups]');
    function rule() { return { field: 'tag', operator: 'equals', value: '' }; }
    function opts(list, cur) { return list.map(function (o) { return '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(cur) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join(''); }
    function select(name, label, list, cur, attr) { return '<select class="pyf-in" data-f4 data-f4-block aria-label="' + label + '" name="' + name + '" ' + attr + '>' + opts(list, cur) + '</select>'; }
    function valueHtml(r, name) {
        if (r.field === 'category_id' || r.field === 'brand_id') {
            var cat = r.field === 'category_id';
            var list = [['', cat ? 'Elegir categoría…' : 'Elegir marca…']].concat((cat ? D.categories : D.brands).map(function (o) { return [o.id, o.name]; }));
            return select(name, cat ? 'Categoría' : 'Marca', list, r.value, 'data-r="value"');
        }
        if (r.field === 'price') return '<input class="pyf-in" type="text" inputmode="decimal" name="' + name + '" data-r="value" aria-label="Precio" placeholder="0.00 MXN" maxlength="12" autocomplete="off" value="' + esc(r.value) + '">';
        return '<span class="cox-tag"><input class="pyf-in" type="text" name="' + name + '" data-r="value" aria-label="Etiqueta" placeholder="Etiqueta exacta" maxlength="255" autocomplete="off" value="' + esc(r.value) + '">' +
            '<button type="button" class="lgx-ib" data-tag title="Elegir etiqueta (F4)" aria-label="Elegir etiqueta (F4)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3"></path></svg></button></span>';
    }
    function draw() {
        var many = groups.length > 1, join = $('[name="match_type"]').value === 'any' ? 'O' : 'Y';
        box.innerHTML = groups.map(function (g, gi) {
            var p = 'groups[' + gi + ']';
            return (gi ? '<div class="cox-join">' + join + '</div>' : '') + '<div class="cox-group" data-g="' + gi + '"><div class="cox-group__h"><b>Grupo ' + (gi + 1) + '</b>' +
                select(p + '[match]', 'Coincidencia del grupo ' + (gi + 1), [['all', 'Cumplir todas las condiciones'], ['any', 'Cumplir cualquiera de las condiciones']], g.match, 'data-match') +
                (many ? '<button type="button" class="lgx-ib lgx-ib--bad" data-group-del aria-label="Quitar el grupo ' + (gi + 1) + '">✕</button>' : '') + '</div>' +
                g.rules.map(function (r, ri) {
                    var q = p + '[rules][' + ri + ']';
                    return '<div class="cox-rule" data-i="' + ri + '"><span class="cox-rule__n">' + (ri + 1) + '</span>' + select(q + '[field]', 'Campo', FIELDS, r.field, 'data-r="field"') +
                        select(q + '[operator]', 'Operador', r.field === 'price' ? OPS : OPS.slice(0, 1), r.operator, 'data-r="operator"') + valueHtml(r, q + '[value]') +
                        '<button type="button" class="lgx-ib lgx-ib--bad" data-rule-del aria-label="Quitar la condición ' + (ri + 1) + '">✕</button></div>';
                }).join('') + '<div class="cox-group__f"><button type="button" class="lgx-btn" data-rule-add>+ Agregar condición</button></div></div>';
        }).join('');
        $('[data-between]').hidden = !many;
        var add = $('[data-group-add]'); if (add) add.hidden = !D.supportsGroups && groups.length > 0;
        if (SAP.f4 && SAP.f4.enhance) SAP.f4.enhance(box);
    }
    function changed(redraw) { touch('conditions_touched'); if (redraw) draw(); count(); }
    function at(t) {
        var g = t.closest('[data-g]'), r = t.closest('[data-i]');
        return g ? { gi: +g.getAttribute('data-g'), g: groups[+g.getAttribute('data-g')], ri: r ? +r.getAttribute('data-i') : -1, r: r ? groups[+g.getAttribute('data-g')].rules[+r.getAttribute('data-i')] : null } : null;
    }
    form.addEventListener('change', function (e) {
        var t = e.target;
        if (t === type || t === shows) { tabs(); return; }
        if (t.name === 'match_type') { changed(true); return; }
        var w = box.contains(t) && at(t);
        if (!w) return;
        if (t.hasAttribute('data-match')) { w.g.match = t.value; changed(false); return; }
        var k = t.getAttribute('data-r');
        if (!w.r || !k) return;
        w.r[k] = t.value;
        if (k === 'field') { w.r.value = ''; w.r.operator = 'equals'; }
        changed(k === 'field');
    });
    form.addEventListener('input', function (e) {
        var w = box.contains(e.target) && e.target.tagName === 'INPUT' && at(e.target);
        if (w && w.r) { w.r.value = e.target.value; changed(false); }
    });
    function openTags(input) {
        SAP.f4.open({
            title: 'Seleccionar etiqueta', url: D.tagsUrl, selected: input.value ? [input.value] : [],
            onSelect: function (rows) { if (rows && rows[0]) { input.value = String(rows[0].id); input.dispatchEvent(new Event('change', { bubbles: true })); } },
            onClose: function () { input.focus(); }
        });
    }
    box.addEventListener('keydown', function (e) { if (e.key === 'F4' && e.target.closest('.cox-tag')) { e.preventDefault(); e.stopPropagation(); openTags(e.target.closest('.cox-tag').querySelector('input')); } });
    form.addEventListener('click', function (e) {
        var t = e.target.closest('button');
        if (!t) return;
        if (t.hasAttribute('data-group-add')) { groups.push({ match: 'all', rules: [rule()] }); changed(true); return; }
        var w = box.contains(t) && at(t);
        if (!w) return;
        if (t.hasAttribute('data-tag')) openTags(t.parentNode.querySelector('input'));
        if (t.hasAttribute('data-rule-add')) { w.g.rules.push(rule()); changed(true); }
        if (t.hasAttribute('data-rule-del')) { w.g.rules.splice(w.ri, 1); if (!w.g.rules.length && groups.length > 1) groups.splice(w.gi, 1); changed(true); }
        if (t.hasAttribute('data-group-del')) { groups.splice(w.gi, 1); changed(true); }
    });

    // Conteo en vivo (sin guardar).
    var timer = null, seq = 0, out = $('[data-count]');
    function count() {
        clearTimeout(timer);
        timer = setTimeout(function () {
            var my = ++seq;
            var clean = groups.map(function (g) { return { match: g.match, rules: g.rules.filter(function (r) { return String(r.value).trim() !== '' && (r.field !== 'price' || !isNaN(+r.value)); }) }; }).filter(function (g) { return g.rules.length; });
            if (!clean.length) { out.textContent = '—'; return; }
            out.textContent = '…';
            SAP.fetchJson(D.countUrl, { method: 'POST', body: { match_type: $('[name="match_type"]').value, groups: clean, include_ids: D.include, exclude_ids: D.exclude } }).then(function (r) {
                if (my === seq) out.textContent = r.ok ? r.data.count : 'No se pudo calcular';
            }, function () { if (my === seq) out.textContent = 'No se pudo calcular'; });
        }, 350);
    }

    // ── Productos de una manual ───────────────────────────────────────────
    var prods = D.products || [], list = $('[data-prod-list]'), q = $('[data-prod-search]'), res = $('[data-prod-results]'), drag = null;
    function drawProds() {
        list.innerHTML = prods.map(function (p, i) {
            return '<li class="lgx-list__i" draggable="true" data-id="' + p.id + '"><input type="hidden" name="product_ids[]" value="' + p.id + '"><span class="lgx-list__grip" aria-hidden="true">⠿</span><span class="cox-rule__n">' + (i + 1) + '</span>' +
                '<span class="lgx-list__m"><b>' + esc(p.name) + '</b><small>' + esc(p.sku || '—') + (p.brand && p.brand !== '—' ? ' · ' + esc(p.brand) : '') + ' · ' + esc(p.price) + '</small></span>' +
                (p.st ? '<span class="pv-pill pv-pill--' + p.st[1] + '">' + esc(p.st[0]) + '</span>' : '') +
                '<button type="button" class="lgx-ib" data-mv="-1" aria-label="Subir ' + esc(p.name) + '">↑</button><button type="button" class="lgx-ib" data-mv="1" aria-label="Bajar ' + esc(p.name) + '">↓</button>' +
                '<button type="button" class="lgx-ib lgx-ib--bad" data-rm aria-label="Quitar ' + esc(p.name) + '">✕</button></li>';
        }).join('');
        $('[data-prod-empty]').hidden = prods.length > 0;
        if (type.value !== 'automatic' && SAP.tabs && SAP.tabs.setCount) SAP.tabs.setCount('productos', prods.length);
    }
    list.addEventListener('click', function (e) {
        var b = e.target.closest('button'), li = b && b.closest('li');
        if (!li) return;
        var i = prods.findIndex(function (p) { return String(p.id) === li.getAttribute('data-id'); }), mv = +b.getAttribute('data-mv');
        if (b.hasAttribute('data-rm')) prods.splice(i, 1);
        else if (mv && prods[i + mv]) prods.splice(i + mv, 0, prods.splice(i, 1)[0]);
        else return;
        drawProds(); touch('products_touched');
        if (mv) { var x = list.children[i + mv]; if (x) x.querySelector('[data-mv="' + mv + '"]').focus(); }
    });
    list.addEventListener('dragstart', function (e) { drag = e.target.closest('li'); if (drag) { drag.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); } });
    list.addEventListener('dragover', function (e) {
        if (!drag) return;
        e.preventDefault();
        var li = e.target.closest('li');
        if (li && li !== drag) { var r = li.getBoundingClientRect(); list.insertBefore(drag, e.clientY < r.top + r.height / 2 ? li : li.nextSibling); }
    });
    list.addEventListener('drop', function (e) { e.preventDefault(); });
    list.addEventListener('dragend', function () {
        if (!drag) return;
        drag = null;
        var before = prods.map(function (p) { return p.id; }).join();
        prods = Array.prototype.map.call(list.children, function (li) { return prods.filter(function (p) { return String(p.id) === li.getAttribute('data-id'); })[0]; });
        drawProds();
        if (before !== prods.map(function (p) { return p.id; }).join()) touch('products_touched');
    });
    var st = null, sseq = 0, found = [];
    // Buscar no es un cambio de la ficha.
    ['input', 'change'].forEach(function (ev) { q.addEventListener(ev, function (e) { e.stopPropagation(); }); });
    q.addEventListener('input', function () {
        clearTimeout(st);
        var t = q.value.trim(), my = ++sseq;
        if (t.length < 2) { res.hidden = true; return; }
        st = setTimeout(function () {
            SAP.fetchJson(D.searchUrl + '?q=' + encodeURIComponent(t)).then(function (r) {
                if (my !== sseq) return;
                found = (r.ok && Array.isArray(r.data) ? r.data : []).filter(function (p) { return !prods.some(function (x) { return String(x.id) === String(p.id); }); });
                res.innerHTML = found.map(function (p, i) { return '<button type="button" role="option" data-add="' + i + '"><b>' + esc(p.name) + '</b><small>' + esc(p.sku || '—') + '</small></button>'; }).join('') || '<p>' + (r.ok ? 'Sin resultados que no estén ya en la colección.' : 'No se pudo buscar.') + '</p>';
                res.hidden = false;
            }, function () { if (my === sseq) { res.innerHTML = '<p>No se pudo buscar: revisa tu conexión.</p>'; res.hidden = false; } });
        }, 250);
    });
    q.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !res.hidden) { e.preventDefault(); e.stopPropagation(); res.hidden = true; }
        if (e.key === 'ArrowDown' && !res.hidden && res.querySelector('button')) { e.preventDefault(); res.querySelector('button').focus(); }
        if (e.key === 'Enter' && !res.hidden && found.length === 1) { e.preventDefault(); res.querySelector('button').click(); }
    });
    res.addEventListener('click', function (e) {
        var b = e.target.closest('[data-add]');
        if (!b) return;
        var p = found[+b.getAttribute('data-add')];
        prods.push({ id: p.id, name: p.name, sku: p.sku, price: '$' + (+p.price || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) });
        res.hidden = true; q.value = ''; q.focus();
        drawProds(); touch('products_touched');
    });
    document.addEventListener('click', function (e) { if (!e.target.closest('.cox-search')) res.hidden = true; });

    draw(); drawProds(); tabs();
})();
