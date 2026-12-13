/*
 * Papelera de productos — vista SAP (v2), fase 6. Lista los productos en la papelera, Restaurar
 * (uno, varios o todos) y «Eliminar definitivamente» (pide escribir el SKU; en lote, «ELIMINAR»).
 * Depende de sap-shell.js (window.SAP). Configuración: [data-products-trash] (trash.blade.php).
 */
(function () {
    'use strict';
    var root = document.querySelector('[data-products-trash]');
    if (!root || !window.SAP) return;

    var cfg = {
        data: root.getAttribute('data-data-url'),
        restore: root.getAttribute('data-restore-url'),
        purge: root.getAttribute('data-purge-url'),
        history: root.getAttribute('data-history-url'),
        days: parseInt(root.getAttribute('data-days') || '30', 10),
        canRestore: root.getAttribute('data-can-restore') === '1',
        canPurge: root.getAttribute('data-can-purge') === '1'
    };
    var esc = SAP.util.esc;
    var tbody = root.querySelector('[data-rows]');
    var foot = root.querySelector('[data-foot]');
    var search = root.querySelector('[data-search]');
    var checkAll = root.querySelector('[data-check-all]');
    var rows = [];
    var selected = {};
    var timer = null;

    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
    function fmtDate(iso) {
        if (!iso) return '—';
        var d = new Date(iso);
        var p = function (n) { return (n < 10 ? '0' : '') + n; };
        return p(d.getDate()) + '/' + p(d.getMonth() + 1) + '/' + d.getFullYear() + ' ' + p(d.getHours()) + ':' + p(d.getMinutes());
    }
    function selIds() { return Object.keys(selected).map(Number); }
    function syncSelection() {
        var ids = selIds();
        SAP.selection.set(ids);
        Array.prototype.forEach.call(tbody.querySelectorAll('tr[data-id]'), function (tr) {
            var on = !!selected[tr.getAttribute('data-id')];
            tr.classList.toggle('is-selected', on);
            var cb = tr.querySelector('input[type=checkbox]');
            if (cb) cb.checked = on;
        });
        checkAll.checked = rows.length > 0 && ids.length === rows.length;
        checkAll.indeterminate = ids.length > 0 && ids.length < rows.length;
    }

    function load() {
        var q = search.value.trim();
        SAP.fetchJson(cfg.data + (q ? '?q=' + encodeURIComponent(q) : '')).then(function (r) {
            if (!r.ok || !r.data) {
                tbody.innerHTML = '<tr><td colspan="8" class="ptr-empty">No se pudo cargar la papelera.</td></tr>';
                return;
            }
            rows = r.data.rows || [];
            var keep = {};
            rows.forEach(function (p) { if (selected[p.id]) keep[p.id] = 1; });
            selected = keep;
            render(r.data.total);
        });
    }

    function render(total) {
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="ptr-empty">' + (search.value.trim() ? 'Nada coincide con la búsqueda.' : 'La papelera está vacía.') + '</td></tr>';
        } else {
            tbody.innerHTML = rows.map(function (p, i) {
                var left = p.days_left <= 3 ? ' ptr-left--soon' : '';
                return '<tr data-id="' + p.id + '">' +
                    '<td><input type="checkbox" aria-label="Elegir ' + esc(p.sku) + '"></td>' +
                    '<td class="ptr-num">' + (i + 1) + '</td>' +
                    '<td class="ptr-sku">' + esc(p.sku) + '</td>' +
                    '<td class="ptr-name"><a href="' + esc(cfg.history.replace('999999999', p.id)) + '" title="Ver su historial">' + esc(p.name) + '</a></td>' +
                    '<td>' + esc(fmtDate(p.deleted_at)) + '</td>' +
                    '<td>' + esc(p.deleted_by || '—') + '</td>' +
                    '<td class="' + left + '">' + esc(p.purge_label) + '</td>' +
                    '<td><div class="ptr-acts">' +
                    (cfg.canRestore ? '<button type="button" class="sap-btn sap-btn--ghost" data-restore="' + p.id + '">Restaurar</button>' : '') +
                    (cfg.canPurge ? '<button type="button" class="sap-btn sap-btn--ghost sap-btn--danger" data-purge="' + p.id + '">Eliminar definitivamente</button>' : '') +
                    '</div></td></tr>';
            }).join('');
        }
        foot.textContent = plural(total || 0, 'producto', 'productos') + ' en la papelera · se borran solos a los ' + cfg.days + ' días';
        SAP.status('Papelera: ' + plural(total || 0, 'producto', 'productos') + ' · se borran solos a los ' + cfg.days + ' días', 'info');
        syncSelection();
        SAP.actions && SAP.actions.setEnabled && SAP.actions.setEnabled('restore-all', !!(total && cfg.canRestore));
    }

    function byId(id) { return rows.filter(function (p) { return p.id === id; })[0]; }

    function restore(ids, all) {
        var body = all ? { all: 1 } : { ids: ids };
        return SAP.fetchJson(cfg.restore, { method: 'POST', body: body }).then(function (r) {
            var msg = (r.data && r.data.message) || (r.ok ? 'Restaurado.' : 'No se pudo restaurar.');
            SAP.status(msg, r.ok ? 'ok' : 'bad');
            if (r.ok) SAP.toast(msg, { tone: 'ok', timeout: 5000 });
            (r.data && r.data.ids || []).forEach(function (id) { delete selected[id]; });
            load();
        });
    }

    function purge(ids) {
        var one = ids.length === 1 ? byId(ids[0]) : null;
        SAP.confirm({
            title: one ? '¿Eliminar definitivamente «' + one.name + '»?' : '¿Eliminar definitivamente ' + plural(ids.length, 'producto', 'productos') + '?',
            message: 'No se puede deshacer: se borra con sus imágenes y documentos.',
            confirmLabel: 'Eliminar definitivamente',
            danger: true,
            requireText: one ? one.sku : 'ELIMINAR'
        }).then(function (yes) {
            if (!yes) { SAP.status('Cancelado: sigue en la papelera', 'info'); return; }
            SAP.fetchJson(cfg.purge, { method: 'POST', body: { ids: ids } }).then(function (r) {
                var data = r.data || {};
                var tone = data.skipped && data.skipped.length ? (data.deleted && data.deleted.length ? 'warn' : 'bad') : (r.ok ? 'ok' : 'bad');
                SAP.status(data.message || 'No se pudo eliminar.', tone);
                SAP.toast(data.message || 'No se pudo eliminar.', { tone: tone, timeout: 6000 });
                (data.deleted || []).forEach(function (d) { delete selected[d.id]; });
                load();
            });
        });
    }

    tbody.addEventListener('click', function (e) {
        var b = e.target.closest('[data-restore],[data-purge]');
        if (b) {
            if (b.hasAttribute('data-restore')) restore([+b.getAttribute('data-restore')]);
            else purge([+b.getAttribute('data-purge')]);
            return;
        }
        var tr = e.target.closest('tr[data-id]');
        if (!tr || e.target.closest('a')) return;
        var id = tr.getAttribute('data-id');
        if (selected[id]) delete selected[id]; else selected[id] = 1;
        syncSelection();
    });
    checkAll.addEventListener('change', function () {
        selected = {};
        if (checkAll.checked) rows.forEach(function (p) { selected[p.id] = 1; });
        syncSelection();
    });
    search.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 250); });

    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        if (id === 'restore' && selIds().length) restore(selIds());
        else if (id === 'restore-all') {
            SAP.confirm({ title: '¿Restaurar todos?', message: 'Todos los productos de la papelera regresan al catálogo con el estatus que tenían.', confirmLabel: 'Restaurar todos' })
                .then(function (yes) { if (yes) restore([], true); });
        } else if (id === 'purge' && selIds().length) purge(selIds());
        else if (id === 'search') search.focus();
        else if (id === 'refresh') load();
    });

    window.SAP_TRASH = { reload: load };
    load();
})();
