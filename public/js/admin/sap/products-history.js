/*
 * Productos v2 (vista SAP) — «Historial de cambios» de un producto.
 *
 * Port literal de los diseños:
 * - Página completa: ProductoHistorial.dc.html (encabezado con resumen y pestañas de la Ficha como
 *   filtro; lista de cambios a la izquierda y «Detalle del cambio» a la derecha, con «Restaurar valor
 *   anterior» y confirmación en línea).
 * - Panel lateral: «HISTORIAL DE CAMBIOS (panel lateral)» de ProductoEditarLote.dc.html (chips por
 *   pestaña, «Seguir la pestaña abierta en la ficha», lista por día, Exportar CSV).
 *
 * - SAP_HISTORY.mount(container, {productId, fichaUrl}) dibuja la página completa.
 * - SAP_HISTORY.openPanel(productId) abre el panel lateral.
 * - Escucha la acción `history` (evento `sap:action`): en el listado usa la fila elegida
 *   (SAP.selection); en la Ficha, el producto de la página ([data-sap-product-id] o SAP_FICHA.productId).
 */
(function () {
    'use strict';
    if (window.SAP_HISTORY) return;

    function cfg() { return document.getElementById('sapHistoryConfig'); }
    function urlFor(kind, id) {
        var c = cfg();
        if (!c) return null;
        var tpl = c.dataset[kind + 'Url'];
        return tpl ? tpl.replace(c.dataset.placeholder, String(id)) : null;
    }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function el(tag, attrs, html) {
        var n = document.createElement(tag);
        if (attrs) Object.keys(attrs).forEach(function (k) {
            if (attrs[k] === null || attrs[k] === undefined || attrs[k] === false) return;
            if (k === 'text') n.textContent = attrs[k]; else n.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
        });
        if (html != null) n.innerHTML = html;
        return n;
    }
    function getJson(url) {
        return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }, function () { return { ok: false, data: null }; }); });
    }
    function status(msg, tone) { if (window.SAP && SAP.status) SAP.status(msg, tone || 'info'); }

    // ---------- fechas ----------
    var MONTHS = ['ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function dayKey(iso) { var d = new Date(iso); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function dayLabel(iso) {
        var d = new Date(iso);
        var y = new Date(); y.setDate(y.getDate() - 1);
        var base = d.getDate() + ' ' + MONTHS[d.getMonth()] + ' ' + d.getFullYear();
        if (dayKey(iso) === dayKey(new Date().toISOString())) return 'HOY · ' + base;
        if (dayKey(iso) === dayKey(y.toISOString())) return 'AYER · ' + base;
        return base;
    }
    function hhmm(iso) { var d = new Date(iso); return d.getHours() + ':' + pad(d.getMinutes()); }
    function shortDate(iso) { var d = new Date(iso); return d.getDate() + ' ' + MONTHS[d.getMonth()].toLowerCase() + ' ' + d.getFullYear(); }
    function whenTxt(iso) {
        var l = dayLabel(iso);
        return (l.indexOf('HOY') === 0 ? 'Hoy · ' : (l.indexOf('AYER') === 0 ? 'Ayer · ' : '')) + shortDate(iso) + ' · ' + hhmm(iso);
    }

    // ---------- colores e íconos del diseño ----------
    var I = {
        informacion: 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.3 7l8.7 5 8.7-5',
        imagenes: 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM21 15l-3.09-3.09a2 2 0 0 0-2.82 0L6 21',
        precio: 'M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6',
        organizacion: 'M20 10a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-2.5a1 1 0 0 1-.8-.4l-.9-1.2A1 1 0 0 0 15 3h-2a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM20 21a1 1 0 0 0 1-1v-3a1 1 0 0 0-1-1h-2.9a1 1 0 0 1-.88-.55l-.42-.85a1 1 0 0 0-.92-.6H13a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM3 5a2 2 0 0 0 2 2h3M3 3v13a2 2 0 0 0 2 2h3',
        especificaciones: 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
        bloques: 'M3 3h7v9H3ZM14 3h7v5h-7ZM14 12h7v9h-7ZM3 16h7v5H3Z',
        otros: 'M12 20h9M16.38 3.62a1 1 0 0 1 3 3L7.37 18.64a2 2 0 0 1-.86.51l-2.87.84a.5.5 0 0 1-.62-.62l.84-2.87a2 2 0 0 1 .51-.86z',
        todas: 'M3 12h18M3 6h18M3 18h18',
        x: 'M18 6 6 18M6 6l12 12',
        lupa: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35',
        arrow: 'M5 12h14M12 5l7 7-7 7',
        up: 'm18 15-6-6-6 6',
        down: 'm6 9 6 6 6-6',
        note: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        restore: 'M9 14 4 9l5-5M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5 5.5 5.5 0 0 1-5.5 5.5H11'
    };
    var TAB_COLOR = { informacion: '#c2410c', imagenes: '#2563eb', precio: '#15803d', organizacion: '#7c3aed', especificaciones: '#0e7490', bloques: '#a16207', otros: '#6b7280' };
    var TAB_SHORT = { informacion: 'Información', imagenes: 'Imágenes', precio: 'Precio', organizacion: 'Organización', especificaciones: 'Especificaciones', bloques: 'Bloques', otros: 'Otros' };
    var SRC = {
        ficha: ['#4b5563', '#f0f1f3'], lote: ['#c2410c', '#ffedd5'], 'lote-deshacer': ['#c2410c', '#ffedd5'], inventario: ['#1d4ed8', '#e8effd'],
        restaurado: ['#15803d', '#e6f4ea'], importacion: ['#6d28d9', '#f1ebfd'], papelera: ['#b91c1c', '#fde8e8'], app: ['#0e7490', '#e0f2f7'], api: ['#0e7490', '#e0f2f7'], sistema: ['#4b5563', '#f0f1f3']
    };
    var AVATAR = [['#ffedd5', '#c2410c'], ['#e8effd', '#1d4ed8'], ['#ede9fe', '#6d28d9'], ['#e6f4ea', '#15803d'], ['#e0f2f7', '#0e7490']];
    function svg(d, size, sw) {
        return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) +
            '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>';
    }
    function avatar(e, cls) {
        var c = e.user_id ? AVATAR[Math.abs(Number(e.user_id)) % AVATAR.length] : ['#f0f1f3', '#4b5563'];
        return '<span class="' + cls + '" aria-hidden="true" style="background:' + c[0] + ';color:' + c[1] + '">' + esc(e.user_initials || 'SI') + '</span>';
    }
    function srcPill(e, cls) {
        var c = SRC[e.source] || SRC.ficha;
        return '<span class="' + cls + '" style="color:' + c[0] + ';background:' + c[1] + '">' + esc(e.source_label) + '</span>';
    }
    function emptyOld(e) { return e.old_display == null || e.old_display === '' || e.old_display === '—'; }

    // =====================================================================
    // Página completa (ProductoHistorial.dc.html)
    // =====================================================================
    function mount(container, opts) {
        var productId = opts.productId;
        var st = { tab: (new URLSearchParams(location.search)).get('tab') || 'todas', user: '', source: '', q: '', group: 'dia', data: null, selected: null, confirm: false };
        if (st.tab === 'todas' || !TAB_SHORT[st.tab]) st.tab = 'todas';
        var tabsBox = document.querySelector('[data-h-tabs]');
        var sumLast = document.querySelector('[data-h-last]');
        var sumCount = document.querySelector('[data-h-count]');
        var sumMix = document.querySelector('[data-h-mix]');

        container.innerHTML = '';
        container.classList.add('ph-main');

        var listSec = el('section', { class: 'ph-list', 'aria-label': 'Cambios' });
        var search = el('div', { class: 'ph-filters', role: 'search' });
        var qWrap = el('span', { class: 'ph-q' }, '<span class="ph-q__ico">' + svg(I.lupa, 14) + '</span>');
        var q = el('input', { type: 'text', class: 'ph-fld', placeholder: 'Buscar campo o valor…', 'aria-label': 'Buscar en el historial' });
        qWrap.appendChild(q);
        var userSel = el('select', { class: 'ph-fld ph-sel', 'aria-label': 'Usuario' });
        var srcSel = el('select', { class: 'ph-fld ph-sel', 'aria-label': 'Origen' });
        var grp = el('div', { class: 'ph-grp', role: 'group', 'aria-label': 'Agrupar por' });
        var clear = el('button', { type: 'button', class: 'ph-lnk', text: 'Quitar filtros' });
        search.appendChild(qWrap); search.appendChild(userSel); search.appendChild(srcSel); search.appendChild(grp); search.appendChild(clear);
        var colhead = el('div', { class: 'ph-cols', role: 'row', 'aria-hidden': 'true' }, '<span>HORA</span><span>USUARIO</span><span>CAMPO · PESTAÑA</span><span>ANTES → DESPUÉS</span><span>ORIGEN</span>');
        var list = el('div', { class: 'ph-rows', tabindex: '0' });
        var foot = el('div', { class: 'ph-lfoot' });
        var countEl = el('span', { class: 'ph-lfoot__n', role: 'status' });
        var csv = el('a', { class: 'ph-sbtn', href: '#', text: 'Exportar CSV' });
        foot.appendChild(countEl);
        foot.appendChild(el('span', { class: 'ph-lfoot__hint', text: 'Solo lectura · más recientes primero · ↑ ↓ cambian de registro' }));
        foot.appendChild(csv);
        listSec.appendChild(search); listSec.appendChild(colhead); listSec.appendChild(list); listSec.appendChild(foot);

        var detail = el('aside', { class: 'ph-detail', 'aria-label': 'Detalle del cambio' });
        container.appendChild(listSec);
        container.appendChild(detail);

        var timer = null;
        q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { st.q = q.value; load(); }, 250); });
        userSel.addEventListener('change', function () { st.user = userSel.value; load(); });
        srcSel.addEventListener('change', function () { st.source = srcSel.value; load(); });
        clear.addEventListener('click', clearFilters);
        listSec.addEventListener('keydown', function (e) {
            if (e.target === q || e.target.tagName === 'SELECT') return;
            if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
            e.preventDefault();
            move(e.key === 'ArrowDown' ? 1 : -1);
        });
        function clearFilters() { st.tab = 'todas'; st.user = ''; st.source = ''; st.q = ''; q.value = ''; status('Filtros quitados'); load(); }

        function params() {
            var p = new URLSearchParams();
            if (st.tab && st.tab !== 'todas') p.set('tab', st.tab);
            if (st.user) p.set('user', st.user);
            if (st.source) p.set('source', st.source);
            if (st.q) p.set('q', st.q);
            return p.toString();
        }

        function load() {
            var qs = params();
            csv.href = urlFor('csv', productId) + (qs ? '?' + qs : '');
            getJson(urlFor('data', productId) + (qs ? '?' + qs : '')).then(function (r) {
                if (!r.ok || !r.data) { if (sumLast) sumLast.textContent = 'No se pudo cargar el historial.'; return; }
                st.data = r.data;
                if (st.selected && !r.data.entries.some(function (e) { return e.id === st.selected; })) st.selected = null;
                if (!st.selected && r.data.entries.length) st.selected = r.data.entries[0].id;
                st.confirm = false;
                renderAll();
            });
        }

        function renderAll() {
            var d = st.data;
            var s = d.summary;
            // Resumen
            if (sumLast) sumLast.textContent = s.total ? 'Último: ' + (dayLabel(s.last_at).indexOf('HOY') === 0 ? 'hoy ' : shortDate(s.last_at) + ' ') + hhmm(s.last_at) + ' · ' + (s.last_by || 'Sistema') : 'Sin cambios';
            if (sumCount) sumCount.innerHTML = s.total
                ? '<span class="ph-sum__big">' + s.total + ' cambios</span> · ' + s.users + (s.users === 1 ? ' usuario' : ' usuarios') + ' · desde el ' + esc(shortDate(s.first_at)) +
                  (s.truncated ? ' <span class="ph-sum__warn">(se muestran los 2,000 más recientes)</span>' : '')
                : 'Este producto aún no tiene cambios registrados.';
            if (sumMix) {
                sumMix.innerHTML = d.tabs.filter(function (t) { return t.count > 0; }).map(function (t) {
                    return '<span title="' + esc(t.label + ': ' + t.count) + '" style="flex:' + t.count + ' 1 0;background:' + (TAB_COLOR[t.key] || '#6b7280') + '"></span>';
                }).join('');
            }
            // Pestañas
            if (tabsBox) {
                tabsBox.innerHTML = '';
                var allCount = d.tabs.reduce(function (a, t) { return a + t.count; }, 0);
                [{ key: 'todas', label: 'Todas', count: allCount }].concat(d.tabs).forEach(function (t) {
                    if (t.key === 'otros' && !t.count && st.tab !== 'otros') return;
                    var on = st.tab === t.key;
                    var dis = !t.count && !on;
                    var b = el('button', { type: 'button', role: 'tab', class: 'ph-tab' + (on ? ' is-on' : ''), 'aria-selected': on ? 'true' : 'false', 'aria-label': t.label + ': ' + t.count + ' cambios', disabled: dis });
                    b.innerHTML = svg(I[t.key] || I.otros, 15) + ' ' + esc(t.label) + ' <span class="ph-tab__n">' + t.count + '</span>';
                    b.addEventListener('click', function () {
                        st.tab = t.key;
                        status(t.key === 'todas' ? 'Todas las pestañas · ' + t.count + ' cambios' : 'Pestaña ' + t.label + ' · ' + t.count + (t.count === 1 ? ' cambio' : ' cambios'));
                        load();
                    });
                    tabsBox.appendChild(b);
                });
            }
            // Filtros
            fillSelect(userSel, [['', 'Usuario: todos']].concat(d.users.map(function (u) { return [String(u.id), u.name]; })), st.user);
            fillSelect(srcSel, [['', 'Origen: todos']].concat(d.sources.map(function (x) { return [x.key, x.label]; })), st.source);
            grp.innerHTML = '';
            [['dia', 'Por día'], ['tab', 'Por pestaña']].forEach(function (o) {
                var on = st.group === o[0];
                var b = el('button', { type: 'button', class: 'ph-grp__b' + (on ? ' is-on' : ''), 'aria-pressed': on ? 'true' : 'false', text: o[1] });
                b.addEventListener('click', function () { st.group = o[0]; status('Agrupado ' + o[1].toLowerCase()); renderAll(); });
                grp.appendChild(b);
            });
            clear.hidden = !(st.tab !== 'todas' || st.user || st.source || st.q);
            countEl.textContent = d.entries.length + (d.entries.length === 1 ? ' cambio' : ' cambios') + (d.entries.length !== s.total ? ' de ' + s.total : '');
            renderList();
        }

        function fillSelect(sel, opts, val) {
            sel.innerHTML = '';
            opts.forEach(function (o) { var op = el('option', { value: o[0] }); op.textContent = o[1]; if (o[0] === val) op.selected = true; sel.appendChild(op); });
        }

        function renderList() {
            var d = st.data;
            list.innerHTML = '';
            if (!d.entries.length) {
                var em = el('div', { class: 'ph-empty' }, d.summary.total ? 'Sin cambios con estos filtros. ' : 'Sin cambios todavía.');
                if (d.summary.total) {
                    var b = el('button', { type: 'button', class: 'ph-lnk', text: 'Quitar filtros' });
                    b.addEventListener('click', clearFilters);
                    em.appendChild(b);
                }
                list.appendChild(em);
                renderDetail();
                return;
            }
            var groups = [];
            var idx = {};
            d.entries.forEach(function (e) {
                var key = st.group === 'tab' ? e.tab : dayKey(e.performed_at);
                if (!(key in idx)) {
                    idx[key] = groups.length;
                    groups.push({ key: key, tab: st.group === 'tab' ? e.tab : null, label: st.group === 'tab' ? e.tab_label.toUpperCase() : dayLabel(e.performed_at), items: [] });
                }
                groups[idx[key]].items.push(e);
            });
            groups.forEach(function (g) {
                list.appendChild(el('div', { class: 'ph-ghead' }, (g.tab ? svg(I[g.tab] || I.otros, 13) : '') + '<span>' + esc(g.label) + '</span><span class="ph-ghead__n">' +
                    g.items.length + (g.items.length === 1 ? ' cambio' : ' cambios') + '</span>'));
                g.items.forEach(function (e) {
                    var on = st.selected === e.id;
                    var row = el('button', { type: 'button', class: 'ph-row' + (on ? ' is-on' : ''), 'aria-pressed': on ? 'true' : 'false', 'data-id': e.id,
                        'aria-label': hhmm(e.performed_at) + ' · ' + (e.user_name || 'Sistema') + ' · ' + e.label + ': ' + e.old_display + ' → ' + e.new_display });
                    row.innerHTML =
                        '<span class="ph-row__t">' + esc(hhmm(e.performed_at)) + '</span>' +
                        '<span class="ph-row__u">' + avatar(e, 'ph-av') + '<span>' + esc(e.user_name || 'Sistema') + '</span></span>' +
                        '<span class="ph-row__f"><b title="' + esc(e.label) + '">' + esc(e.label) + '</b><span>' + esc(e.tab_label) + '</span></span>' +
                        '<span class="ph-row__d" title="' + esc(e.old_display + ' → ' + e.new_display) + '">' +
                        (e.type === 'event' ? '' : '<span class="ph-a' + (emptyOld(e) ? ' is-empty' : '') + '">' + esc(e.old_display) + '</span>' + svg(I.arrow, 13)) +
                        '<span class="ph-b">' + esc(e.new_display) + '</span></span>' +
                        srcPill(e, 'ph-src');
                    row.addEventListener('click', function () { pick(e.id); });
                    list.appendChild(row);
                });
            });
            renderDetail();
        }

        function pick(id) { st.selected = id; st.confirm = false; renderList(); var r = list.querySelector('.ph-row.is-on'); if (r) r.focus(); }

        function move(dir) {
            var es = st.data ? st.data.entries : [];
            if (!es.length) return;
            var i = es.findIndex(function (e) { return e.id === st.selected; });
            i = Math.max(0, Math.min(es.length - 1, i + dir));
            pick(es[i].id);
            var r = list.querySelector('.ph-row.is-on');
            if (r && r.scrollIntoView) r.scrollIntoView({ block: 'nearest' });
        }

        function renderDetail() {
            var es = st.data.entries;
            var i = es.findIndex(function (e) { return e.id === st.selected; });
            if (i < 0) {
                detail.innerHTML = '<div class="ph-dempty">Elige un cambio de la lista para ver el antes y el después.</div>';
                return;
            }
            var e = es[i];
            var same = es.filter(function (x) { return x.group === e.group && x.id !== e.id; });
            var restore = st.data.restore || {};
            var canR = e.restorable && restore.available && restore.url;
            var restTip = canR
                ? 'Vuelve a poner «' + e.old_display + '» en ' + e.label + '. Se registra como un cambio nuevo; no borra este.'
                : (e.restore_reason || restore.reason || (e.action === 'created' ? 'La creación del producto no se restaura.' : 'Este cambio no se restaura desde aquí.'));
            var html =
                '<div class="ph-dhead">' +
                '<div class="ph-dhead__top"><span class="ph-dhead__lbl">DETALLE DEL CAMBIO</span><span class="ph-dhead__pos">' + (i + 1) + ' / ' + es.length + '</span>' +
                '<button type="button" class="ph-nav" data-h-prev aria-label="Cambio anterior (↑)"' + (i === 0 ? ' disabled' : '') + '>' + svg(I.up, 14) + '</button>' +
                '<button type="button" class="ph-nav" data-h-next aria-label="Cambio siguiente (↓)"' + (i === es.length - 1 ? ' disabled' : '') + '>' + svg(I.down, 14) + '</button></div>' +
                '<h2 class="ph-dtitle">' + esc(e.label) + '</h2>' +
                '<div class="ph-dwho">' + avatar(e, 'ph-av ph-av--sm') + '<b>' + esc(e.user_name || 'Sistema') + '</b><span>' + esc(whenTxt(e.performed_at)) + '</span>' + srcPill(e, 'ph-src') + '</div>' +
                '</div><div class="ph-dbody">';
            if (e.type !== 'event') {
                html += '<div class="ph-box"><div class="ph-box__l">ANTES</div><div class="ph-box__v' + (emptyOld(e) ? ' is-empty' : '') + '">' + esc(e.old_display) + '</div></div>';
            }
            html += '<div class="ph-box ph-box--new"><div class="ph-box__l">DESPUÉS</div><div class="ph-box__v">' + esc(e.new_display) + '</div></div>';
            if (e.delta) html += '<div class="ph-delta ' + (e.delta.diff >= 0 ? 'is-up' : 'is-down') + '">' + esc(e.delta.label) + '</div>';
            if (e.note) html += '<div class="ph-note">' + svg(I.note, 14) + '<span>' + esc(e.note) + '</span></div>';
            html += '<dl class="ph-dl"><dt>Pestaña</dt><dd><b>' + esc(e.tab_label) + '</b></dd><dt>Campo en BD</dt><dd class="ph-mono">' + esc(e.column) + '</dd>' +
                '<dt>Acción</dt><dd>' + esc(e.action_label) + '</dd><dt>IP</dt><dd class="ph-num">' + esc(e.ip || '—') + '</dd></dl>';
            if (same.length) {
                html += '<div class="ph-rel"><span class="ph-rel__h">EN EL MISMO GUARDADO</span>';
                same.forEach(function (x) { html += '<button type="button" class="ph-rel__b" data-goto="' + esc(x.id) + '"><b>' + esc(x.label) + '</b><span>' + esc(x.old_display + ' → ' + x.new_display) + '</span></button>'; });
                html += '</div>';
            }
            if (st.confirm && canR) {
                html += '<div class="ph-confirm" role="alertdialog" aria-label="Confirmar restauración"><span>Se pondrá «' + esc(e.old_display) + '» en ' + esc(e.label) +
                    ' (hoy: «' + esc(e.new_display) + '»). Queda como un cambio nuevo a tu nombre.</span>' +
                    '<span class="ph-confirm__b"><button type="button" class="ph-cbtn" data-h-cancel>Cancelar</button><button type="button" class="ph-cbtn ph-cbtn--pri" data-h-do>Restaurar</button></span></div>';
            }
            html += '</div><div class="ph-dfoot">' +
                '<button type="button" class="ph-restore" data-h-restore' + (canR ? '' : ' disabled') + ' title="' + esc(restTip) + '" aria-label="Restaurar valor anterior">' + svg(I.restore, 15) + ' Restaurar valor anterior</button>' +
                (opts.fichaUrl ? '<a class="ph-open" href="' + esc(opts.fichaUrl + (opts.fichaUrl.indexOf('?') === -1 ? '?' : '&') + 'tab=' + e.tab) + '">Abrir en ' + esc(TAB_SHORT[e.tab] || e.tab_label) + ' →</a>' : '') +
                '</div>';
            detail.innerHTML = html;

            Array.prototype.forEach.call(detail.querySelectorAll('[data-goto]'), function (b) {
                b.addEventListener('click', function () { pick(b.getAttribute('data-goto')); });
            });
            var prev = detail.querySelector('[data-h-prev]'); if (prev) prev.addEventListener('click', function () { move(-1); });
            var next = detail.querySelector('[data-h-next]'); if (next) next.addEventListener('click', function () { move(1); });
            var rb = detail.querySelector('[data-h-restore]');
            if (rb && canR) rb.addEventListener('click', function () {
                st.confirm = true;
                status('¿Restaurar ' + e.label + ' a «' + e.old_display + '»?', 'warn');
                renderDetail();
                var d = detail.querySelector('[data-h-do]'); if (d) d.focus();
            });
            var cb = detail.querySelector('[data-h-cancel]');
            if (cb) cb.addEventListener('click', function () { st.confirm = false; status('Restauración cancelada'); renderDetail(); });
            var db = detail.querySelector('[data-h-do]');
            if (db) db.addEventListener('click', function () { restoreEntry(e, db); });
        }

        function restoreEntry(e, btn) {
            btn.disabled = true;
            var token = document.querySelector('meta[name="csrf-token"]');
            fetch(st.data.restore.url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '' },
                body: JSON.stringify({ log_id: e.log_id, field: e.field })
            }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }, function () { return { ok: false, data: null }; }); })
                .then(function (r) {
                    var msg = r.ok ? e.label + ' restaurado a «' + e.old_display + '» · quedó como un cambio nuevo en el historial'
                        : ((r.data && r.data.message) || 'No se pudo restaurar.');
                    if (window.SAP && SAP.status) SAP.status(msg, r.ok ? 'ok' : 'bad'); else if (!r.ok) window.alert(msg);
                    if (r.ok) {
                        st.selected = null;
                        if (window.SAP_FICHA && typeof window.SAP_FICHA.reload === 'function') window.SAP_FICHA.reload();
                        if (window.SAP_LIST && typeof window.SAP_LIST.reload === 'function') window.SAP_LIST.reload();
                    }
                    load();
                });
        }

        load();
        return { reload: load };
    }

    // =====================================================================
    // Panel lateral (ProductoEditarLote.dc.html · «HISTORIAL DE CAMBIOS (panel lateral)»)
    // =====================================================================
    var panel = null;
    function currentFichaTab() {
        var t = (new URLSearchParams(location.search)).get('tab');
        var on = document.querySelector('[role="tab"][aria-selected="true"][data-tab], [data-sap-tab].is-active');
        if (on) t = on.getAttribute('data-tab') || on.getAttribute('data-sap-tab') || t;
        return TAB_SHORT[t] ? t : null;
    }
    function openPanel(productId) {
        if (!cfg()) return;
        closePanel();
        var st = { tab: 'todas', follow: false, data: null };
        var aside = el('aside', { class: 'sap-hist-panel', role: 'dialog', 'aria-labelledby': 'hl-t' });
        aside.innerHTML =
            '<div class="hl-head"><div class="hl-head__top"><div class="hl-head__titles"><span class="hl-kicker">HISTORIAL DE CAMBIOS</span>' +
            '<h2 id="hl-t">Cargando…</h2><span class="hl-sub" data-hl-sub></span></div>' +
            '<button type="button" class="hl-x" aria-label="Cerrar historial de cambios">' + svg(I.x, 18) + '</button></div>' +
            '<div class="hl-chips" role="group" aria-label="Filtrar por pestaña" data-hl-chips></div>' +
            (document.querySelector('[data-sap-ficha], .sap-tabs, [data-sap-tabs]') ? '<label class="hl-follow"><input type="checkbox" data-hl-follow>Seguir la pestaña abierta en la ficha</label>' : '') +
            '</div><div class="hl-body" data-hl-body></div>' +
            '<div class="hl-foot"><span>Solo lectura · <a href="' + esc(urlFor('page', productId)) + '">ver detalle y restaurar</a></span>' +
            '<a class="hl-csv" href="' + esc(urlFor('csv', productId)) + '" data-hl-csv>Exportar CSV</a></div>';
        document.body.appendChild(aside);
        panel = aside;
        var body = aside.querySelector('[data-hl-body]');
        var chips = aside.querySelector('[data-hl-chips]');
        var follow = aside.querySelector('[data-hl-follow]');
        aside.querySelector('.hl-x').addEventListener('click', closePanel);
        aside.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closePanel(); } });
        if (follow) follow.addEventListener('change', function () {
            st.follow = follow.checked;
            var t = currentFichaTab();
            if (st.follow && t) st.tab = t;
            status(st.follow ? 'El historial sigue la pestaña abierta' + (t ? ': ' + TAB_SHORT[t] : '') : 'El historial ya no sigue la pestaña');
            render();
        });
        document.addEventListener('sap:tab', onTab);

        function load() {
            getJson(urlFor('data', productId)).then(function (r) {
                if (!panel) return;
                if (!r.ok || !r.data) { body.innerHTML = '<p class="hl-empty">No se pudo cargar el historial.</p>'; return; }
                st.data = r.data;
                aside.querySelector('#hl-t').textContent = r.data.product ? r.data.product.name : '';
                aside.querySelector('[data-hl-sub]').textContent = r.data.summary.total + ' cambios · más recientes primero';
                render();
            });
        }
        function render() {
            var d = st.data;
            if (!d) return;
            chips.innerHTML = '';
            var all = d.entries;
            [{ key: 'todas', label: 'Todas', count: all.length }].concat(d.tabs.map(function (t) { return { key: t.key, label: TAB_SHORT[t.key] || t.label, count: t.count }; })).forEach(function (t) {
                if (t.key === 'otros' && !t.count) return;
                var on = st.tab === t.key;
                var b = el('button', { type: 'button', class: 'hl-chip' + (on ? ' is-on' : ''), 'aria-pressed': on ? 'true' : 'false', disabled: !t.count && !on });
                b.innerHTML = esc(t.label) + '<span>' + t.count + '</span>';
                b.addEventListener('click', function () { st.tab = t.key; st.follow = false; if (follow) follow.checked = false; render(); });
                chips.appendChild(b);
            });
            var list = all.filter(function (e) { return st.tab === 'todas' || e.tab === st.tab; });
            if (!list.length) { body.innerHTML = '<p class="hl-empty">Sin cambios registrados en esta pestaña.</p>'; return; }
            var html = '';
            var cur = null;
            list.forEach(function (e) {
                var k = dayKey(e.performed_at);
                if (k !== cur) {
                    if (cur !== null) html += '</ol>';
                    html += '<div class="hl-day">' + esc(dayLabel(e.performed_at)) + '</div><ol class="hl-list">';
                    cur = k;
                }
                html += '<li class="hl-item">' + avatar(e, 'hl-av') + '<div class="hl-item__b">' +
                    '<div class="hl-item__who"><b>' + esc(e.user_name || 'Sistema') + '</b><span>' + esc(hhmm(e.performed_at)) + '</span>' + srcPill(e, 'hl-src') + '</div>' +
                    '<div class="hl-item__f"><span>' + esc(e.label) + '</span>' +
                    '<button type="button" class="hl-tabbtn" data-hl-tab="' + esc(e.tab) + '" title="Abrir la pestaña ' + esc(TAB_SHORT[e.tab] || e.tab_label) + '">' + esc(TAB_SHORT[e.tab] || e.tab_label) + '</button></div>' +
                    '<div class="hl-item__d">' + (e.type === 'event' ? '' : '<span class="hl-a' + (emptyOld(e) ? ' is-empty' : '') + '">' + esc(e.old_display) + '</span>' + svg(I.arrow, 14)) +
                    '<span class="hl-b">' + esc(e.new_display) + '</span></div>' +
                    (e.note ? '<span class="hl-note">' + esc(e.note) + '</span>' : '') +
                    '</div></li>';
            });
            html += '</ol>';
            body.innerHTML = html;
            Array.prototype.forEach.call(body.querySelectorAll('[data-hl-tab]'), function (b) {
                b.addEventListener('click', function () { goTab(b.getAttribute('data-hl-tab')); });
            });
        }
        function goTab(key) {
            if (window.SAP && SAP.tabs && typeof SAP.tabs.select === 'function') { SAP.tabs.select(key); return; }
            var t = document.querySelector('[role="tab"][data-tab="' + key + '"], [data-sap-tab="' + key + '"]');
            if (t) { t.click(); return; }
            var f = fichaUrl(productId);
            if (f) window.location.href = f + '?tab=' + encodeURIComponent(key);
        }
        function onTab(ev) {
            if (!panel || !st.follow || !ev.detail || !TAB_SHORT[ev.detail.key]) return;
            st.tab = ev.detail.key;
            render();
        }
        aside._cleanup = function () { document.removeEventListener('sap:tab', onTab); };
        load();
        setTimeout(function () { try { aside.querySelector('.hl-x').focus(); } catch (e) {} }, 0);
    }
    function closePanel() {
        if (panel) {
            if (panel._cleanup) panel._cleanup();
            if (panel.parentNode) panel.parentNode.removeChild(panel);
        }
        panel = null;
    }
    function fichaUrl(id) {
        var c = cfg();
        if (!c || !c.dataset.pageUrl) return null;
        // /admin/productos-v2/{id}/historial → /admin/productos-v2/{id}
        return urlFor('page', id).replace(/\/historial(\?.*)?$/, '');
    }

    function currentProductId() {
        var sel = window.SAP && SAP.selection ? SAP.selection.get() : [];
        if (sel && sel.length === 1) return sel[0];
        var holder = document.querySelector('[data-sap-product-id]');
        if (holder && holder.getAttribute('data-sap-product-id')) return holder.getAttribute('data-sap-product-id');
        if (window.SAP_FICHA && SAP_FICHA.productId) return SAP_FICHA.productId;
        return null;
    }

    document.addEventListener('sap:action', function (e) {
        if (!e.detail || e.detail.id !== 'history') return;
        if (document.querySelector('[data-sap-history-page]')) return; // ya estamos en la página
        if (panel) { closePanel(); return; }
        var id = currentProductId();
        if (!id) {
            status('Elige un producto para ver su historial.', 'warn');
            return;
        }
        openPanel(id);
    });

    document.addEventListener('DOMContentLoaded', function () {
        var holder = document.querySelector('[data-sap-history-page]');
        if (holder) mount(holder, { productId: holder.getAttribute('data-sap-history-page'), fichaUrl: holder.getAttribute('data-ficha-url') || null });
    });

    window.SAP_HISTORY = { mount: mount, openPanel: openPanel, closePanel: closePanel };
})();
