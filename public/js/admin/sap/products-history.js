/*
 * Productos v2 (vista SAP) — «Historial de cambios» de un producto.
 *
 * - SAP_HISTORY.mount(container, {productId, compact}) dibuja el historial (página completa o panel).
 * - SAP_HISTORY.openPanel(productId) abre el panel lateral.
 * - Escucha la acción `history` (evento `sap:action`): en el listado usa la fila elegida
 *   (SAP.selection); en la Ficha, el producto de la página ([data-sap-product-id] o SAP_FICHA.productId).
 * Solo lectura. «Restaurar» queda para una fase posterior.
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
    var MONTHS = ['ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function dayKey(iso) { var d = new Date(iso); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function dayLabel(iso) {
        var d = new Date(iso);
        var today = new Date();
        var y = new Date(); y.setDate(y.getDate() - 1);
        var base = d.getDate() + ' ' + MONTHS[d.getMonth()] + ' ' + d.getFullYear();
        if (dayKey(d.toISOString()) === dayKey(today.toISOString())) return 'HOY · ' + base;
        if (dayKey(d.toISOString()) === dayKey(y.toISOString())) return 'AYER · ' + base;
        return base;
    }
    function hhmm(iso) { var d = new Date(iso); return pad(d.getHours()) + ':' + pad(d.getMinutes()); }
    function fullDate(iso) { var d = new Date(iso); return d.getDate() + ' ' + MONTHS[d.getMonth()].toLowerCase() + ' ' + d.getFullYear() + ', ' + hhmm(iso); }

    function mount(container, opts) {
        var productId = opts.productId;
        var st = { tab: (new URLSearchParams(location.search)).get('tab') || 'todas', user: '', source: '', q: '', group: 'dia', data: null, selected: null, follow: false };
        container.innerHTML = '';
        container.classList.add('sap-hist');
        if (opts.compact) container.classList.add('sap-hist--compact');

        var bar = el('div', { class: 'sap-hist__summary', 'data-h-summary': '1' }, 'Cargando historial…');
        var tabs = el('div', { class: 'sap-hist__tabs', role: 'tablist', 'aria-label': 'Filtrar por pestaña' });
        var filters = el('div', { class: 'sap-hist__filters' });
        var q = el('input', { type: 'search', class: 'sap-hist__q', placeholder: 'Buscar campo, valor o nota…', 'aria-label': 'Buscar en el historial' });
        var userSel = el('select', { 'aria-label': 'Usuario' });
        var srcSel = el('select', { 'aria-label': 'Origen' });
        var groupSel = el('select', { 'aria-label': 'Agrupar por' }, '<option value="dia">Por día</option><option value="tab">Por pestaña</option>');
        var clear = el('button', { type: 'button', class: 'sap-hist__clear' }, 'Quitar filtros');
        var csv = el('a', { class: 'sap-hist__csv', href: '#' }, 'Exportar CSV');
        filters.appendChild(q);
        filters.appendChild(userSel);
        filters.appendChild(srcSel);
        filters.appendChild(el('label', { class: 'sap-hist__glabel', text: 'Agrupar' }));
        filters.appendChild(groupSel);
        filters.appendChild(clear);
        filters.appendChild(csv);

        var body = el('div', { class: 'sap-hist__body' });
        var list = el('div', { class: 'sap-hist__list', tabindex: '0', role: 'listbox', 'aria-label': 'Cambios' });
        var detail = el('div', { class: 'sap-hist__detail' });
        body.appendChild(list);
        body.appendChild(detail);
        var foot = el('div', { class: 'sap-hist__foot' });

        container.appendChild(bar);
        container.appendChild(tabs);
        container.appendChild(filters);
        container.appendChild(body);
        container.appendChild(foot);

        var timer = null;
        q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { st.q = q.value; load(); }, 250); });
        userSel.addEventListener('change', function () { st.user = userSel.value; load(); });
        srcSel.addEventListener('change', function () { st.source = srcSel.value; load(); });
        groupSel.addEventListener('change', function () { st.group = groupSel.value; renderList(); });
        clear.addEventListener('click', function () { st.tab = 'todas'; st.user = ''; st.source = ''; st.q = ''; q.value = ''; load(); });
        list.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
            e.preventDefault();
            move(e.key === 'ArrowDown' ? 1 : -1);
        });

        function params() {
            var p = new URLSearchParams();
            if (st.tab && st.tab !== 'todas') p.set('tab', st.tab);
            if (st.user) p.set('user', st.user);
            if (st.source) p.set('source', st.source);
            if (st.q) p.set('q', st.q);
            return p.toString();
        }

        function load() {
            var u = urlFor('data', productId);
            var qs = params();
            csv.href = urlFor('csv', productId) + (qs ? '?' + qs : '');
            getJson(u + (qs ? '?' + qs : '')).then(function (r) {
                if (!r.ok || !r.data) { bar.textContent = 'No se pudo cargar el historial.'; return; }
                st.data = r.data;
                if (st.selected && !r.data.entries.some(function (e) { return e.id === st.selected; })) st.selected = null;
                if (!st.selected && r.data.entries.length) st.selected = r.data.entries[0].id;
                renderAll();
            });
        }

        function renderAll() {
            var d = st.data;
            var s = d.summary;
            bar.innerHTML = s.total
                ? '<span><b>Último:</b> ' + esc(hhmm(s.last_at)) + ' · ' + esc(s.last_by || 'Sistema') + '</span>' +
                  '<span>' + s.total + ' cambios · ' + s.users + ' usuario' + (s.users === 1 ? '' : 's') + ' · desde ' + esc(fullDate(s.first_at).split(',')[0]) + '</span>' +
                  (s.truncated ? '<span class="sap-hist__warn">Se muestran los 2,000 registros más recientes.</span>' : '') +
                  (d.audit_url ? '<a class="sap-hist__audit" href="' + esc(d.audit_url) + '">Ver en Auditoría</a>' : '')
                : '<span>Este producto aún no tiene cambios registrados.</span>' + (d.audit_url ? '<a class="sap-hist__audit" href="' + esc(d.audit_url) + '">Ver en Auditoría</a>' : '');

            tabs.innerHTML = '';
            var allCount = d.tabs.reduce(function (a, t) { return a + t.count; }, 0);
            [{ key: 'todas', label: 'Todas', count: allCount }].concat(d.tabs).forEach(function (t) {
                if (t.key === 'otros' && !t.count) return;
                var b = el('button', { type: 'button', role: 'tab', class: 'sap-hist__tab' + (st.tab === t.key ? ' is-active' : ''), 'aria-selected': st.tab === t.key ? 'true' : 'false', disabled: !t.count && t.key !== 'todas' && st.tab !== t.key });
                b.innerHTML = esc(t.label) + ' <span class="sap-hist__count">' + t.count + '</span>';
                b.addEventListener('click', function () { st.tab = t.key; load(); });
                tabs.appendChild(b);
            });

            fillSelect(userSel, [['', 'Todos los usuarios']].concat(d.users.map(function (u) { return [String(u.id), u.name]; })), st.user);
            fillSelect(srcSel, [['', 'Todos los orígenes']].concat(d.sources.map(function (s) { return [s.key, s.label]; })), st.source);
            groupSel.value = st.group;
            foot.innerHTML = '<span>' + d.entries.length + ' cambios de ' + s.total + '</span><span>Solo lectura · más recientes primero · ↑ ↓ cambian de registro</span>';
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
                list.appendChild(el('div', { class: 'sap-hist__empty', text: d.summary.total ? 'Ningún cambio cumple los filtros.' : 'Sin cambios todavía.' }));
                detail.innerHTML = '';
                return;
            }
            var groups = [];
            var idx = {};
            d.entries.forEach(function (e) {
                var key = st.group === 'tab' ? e.tab : dayKey(e.performed_at);
                if (!(key in idx)) {
                    idx[key] = groups.length;
                    groups.push({ key: key, label: st.group === 'tab' ? e.tab_label.toUpperCase() : dayLabel(e.performed_at), items: [] });
                }
                groups[idx[key]].items.push(e);
            });
            groups.forEach(function (g) {
                list.appendChild(el('div', { class: 'sap-hist__ghead', text: g.label + ' · ' + g.items.length + ' cambio' + (g.items.length === 1 ? '' : 's') }));
                g.items.forEach(function (e) {
                    var row = el('div', { class: 'sap-hist__row' + (st.selected === e.id ? ' is-active' : ''), role: 'option', 'aria-selected': st.selected === e.id ? 'true' : 'false', 'data-id': e.id });
                    row.innerHTML =
                        '<span class="sap-hist__time">' + esc(hhmm(e.performed_at)) + '</span>' +
                        '<span class="sap-hist__user"><span class="sap-hist__avatar">' + esc(e.user_initials) + '</span>' + esc(e.user_name || 'Sistema') + '</span>' +
                        '<span class="sap-hist__field"><b>' + esc(e.label) + '</b><small>' + esc(e.tab_label) + '</small></span>' +
                        '<span class="sap-hist__vals">' + (e.type === 'event' ? '<b>' + esc(e.new_display) + '</b>' : '<s>' + esc(e.old_display) + '</s> → <b>' + esc(e.new_display) + '</b>') + '</span>' +
                        '<span class="sap-hist__src">' + esc(e.source_label) + '</span>';
                    row.addEventListener('click', function () { st.selected = e.id; renderList(); list.focus(); });
                    list.appendChild(row);
                });
            });
            renderDetail();
        }

        function move(dir) {
            var es = st.data ? st.data.entries : [];
            if (!es.length) return;
            var i = es.findIndex(function (e) { return e.id === st.selected; });
            i = Math.max(0, Math.min(es.length - 1, i + dir));
            st.selected = es[i].id;
            renderList();
            var r = list.querySelector('.sap-hist__row.is-active');
            if (r && r.scrollIntoView) r.scrollIntoView({ block: 'nearest' });
        }

        function renderDetail() {
            var es = st.data.entries;
            var i = es.findIndex(function (e) { return e.id === st.selected; });
            if (i < 0) { detail.innerHTML = ''; return; }
            var e = es[i];
            var same = es.filter(function (x) { return x.group === e.group && x.id !== e.id; });
            var html = '<div class="sap-hist__dpos">' + (i + 1) + ' de ' + es.length + '</div>' +
                '<h3 class="sap-hist__dtitle">' + esc(e.label) + '</h3>' +
                '<div class="sap-hist__dmeta">' + esc(e.user_name || 'Sistema') + ' · ' + esc(fullDate(e.performed_at)) + ' · ' + esc(e.source_label) + '</div>';
            if (e.type !== 'event') {
                html += '<div class="sap-hist__dvals"><div><span>ANTES</span><div class="sap-hist__dbox">' + esc(e.old_display) + '</div></div>' +
                    '<div><span>DESPUÉS</span><div class="sap-hist__dbox sap-hist__dbox--new">' + esc(e.new_display) + '</div></div></div>';
            }
            if (e.delta) html += '<div class="sap-hist__delta sap-hist__delta--' + (e.delta.diff >= 0 ? 'up' : 'down') + '">' + esc(e.delta.label) + '</div>';
            if (e.note) html += '<div class="sap-hist__note">' + esc(e.note) + '</div>';
            html += '<dl class="sap-hist__dl"><dt>Pestaña</dt><dd>' + esc(e.tab_label) + '</dd><dt>Campo en BD</dt><dd class="sap-mono">' + esc(e.column) + '</dd><dt>Acción</dt><dd>' + esc(e.action_label) + '</dd>' +
                (e.ip ? '<dt>IP</dt><dd class="sap-mono">' + esc(e.ip) + '</dd>' : '') + '</dl>';
            if (same.length) {
                html += '<div class="sap-hist__same"><div class="sap-hist__samehead">EN EL MISMO GUARDADO</div>';
                same.forEach(function (x) { html += '<button type="button" class="sap-hist__samebtn" data-goto="' + esc(x.id) + '">' + esc(x.label) + ': <s>' + esc(x.old_display) + '</s> → <b>' + esc(x.new_display) + '</b></button>'; });
                html += '</div>';
            }
            var canR = e.restorable && st.data.restore && st.data.restore.available && st.data.restore.url;
            html += '<div class="sap-hist__dactions"><button type="button" class="sap-btn sap-btn--ghost" data-h-restore' + (canR ? '' : ' disabled') + ' title="' + esc(canR ? 'Regresa «' + e.label + '» a ' + e.old_display : (e.restore_reason || 'Este cambio no se restaura desde aquí.')) + '">Restaurar este valor</button>';
            if (opts.fichaUrl) html += '<a class="sap-hist__open" href="' + esc(opts.fichaUrl + (opts.fichaUrl.indexOf('?') === -1 ? '?' : '&') + 'tab=' + e.tab) + '">Abrir en ' + esc(e.tab_label) + ' →</a>';
            html += '</div>';
            detail.innerHTML = html;
            Array.prototype.forEach.call(detail.querySelectorAll('[data-goto]'), function (b) {
                b.addEventListener('click', function () { st.selected = b.getAttribute('data-goto'); renderList(); });
            });
            var rb = detail.querySelector('[data-h-restore]');
            if (rb && !rb.disabled) rb.addEventListener('click', function () { restoreEntry(e, rb); });
        }

        function restoreEntry(e, btn) {
            var go = function () {
                btn.disabled = true;
                var token = document.querySelector('meta[name="csrf-token"]');
                fetch(st.data.restore.url, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '' },
                    body: JSON.stringify({ log_id: e.log_id, field: e.field })
                }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }, function () { return { ok: false, data: null }; }); })
                    .then(function (r) {
                        var msg = (r.data && r.data.message) || (r.ok ? 'Valor restaurado.' : 'No se pudo restaurar.');
                        if (window.SAP && SAP.status) SAP.status(msg, r.ok ? 'ok' : 'bad'); else if (!r.ok) window.alert(msg);
                        if (window.SAP && SAP.toast && r.ok) SAP.toast(msg, { tone: 'ok', timeout: 5000 });
                        if (r.ok) {
                            st.selected = null;
                            if (window.SAP_FICHA && typeof window.SAP_FICHA.reload === 'function') window.SAP_FICHA.reload();
                            if (window.SAP_LIST && typeof window.SAP_LIST.reload === 'function') window.SAP_LIST.reload();
                        }
                        load();
                    });
            };
            var q = { title: '¿Restaurar «' + e.label + '»?', message: 'Pasa de «' + e.new_display + '» a «' + e.old_display + '». El cambio queda en el historial.', confirmLabel: 'Restaurar' };
            if (window.SAP && SAP.confirm) SAP.confirm(q).then(function (yes) { if (yes) go(); });
            else if (window.confirm(q.title)) go();
        }

        load();
        return { reload: load };
    }

    // ---------- panel lateral ----------
    var panel = null;
    function openPanel(productId) {
        if (!cfg()) return;
        closePanel();
        var back = el('div', { class: 'sap-hist-panel__back' });
        var aside = el('aside', { class: 'sap-hist-panel', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Historial de cambios' });
        var head = el('div', { class: 'sap-hist-panel__head' });
        head.innerHTML = '<h2>Historial de cambios</h2>';
        var page = el('a', { class: 'sap-hist-panel__page', href: urlFor('page', productId) }, 'Pantalla completa');
        var x = el('button', { type: 'button', class: 'sap-hist-panel__x', 'aria-label': 'Cerrar' }, '&times;');
        head.appendChild(page);
        head.appendChild(x);
        var content = el('div', { class: 'sap-hist-panel__content' });
        aside.appendChild(head);
        aside.appendChild(content);
        back.appendChild(aside);
        document.body.appendChild(back);
        x.addEventListener('click', closePanel);
        back.addEventListener('mousedown', function (e) { if (e.target === back) closePanel(); });
        aside.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closePanel(); } });
        panel = back;
        mount(content, { productId: productId, compact: true, fichaUrl: fichaUrl(productId) });
        setTimeout(function () { try { x.focus(); } catch (e) {} }, 0);
    }
    function closePanel() {
        if (panel && panel.parentNode) panel.parentNode.removeChild(panel);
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
        var id = currentProductId();
        if (!id) {
            if (window.SAP && SAP.status) SAP.status('Elige un producto para ver su historial.', 'warn');
            return;
        }
        openPanel(id);
    });

    document.addEventListener('DOMContentLoaded', function () {
        var holder = document.querySelector('[data-sap-history-page]');
        if (holder) mount(holder, { productId: holder.getAttribute('data-sap-history-page'), compact: false, fichaUrl: holder.getAttribute('data-ficha-url') || null });
    });

    window.SAP_HISTORY = { mount: mount, openPanel: openPanel, closePanel: closePanel };
})();
