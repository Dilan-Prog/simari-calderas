/*
 * Papelera de Negocios — vista SAP (v2). Lista los negocios en la papelera, Restaurar (uno, varios o
 * todos) y «Eliminar definitivamente» (DealsV2.openPurge de deals-delete.js: revisa «Dónde se usa» y
 * pide escribir el folio; en lote, «ELIMINAR»). Los días restantes son informativos.
 * Depende de sap-shell.js (window.SAP). Configuración: [data-deals-trash] (trash.blade.php).
 */
(function () {
    'use strict';
    var root = document.querySelector('[data-deals-trash]');
    if (!root || !window.SAP) return;

    var cfg = {
        data: root.getAttribute('data-data-url'),
        restore: root.getAttribute('data-restore-url'),
        days: parseInt(root.getAttribute('data-days') || '30', 10),
        canRestore: root.getAttribute('data-can-restore') === '1',
        canPurge: root.getAttribute('data-can-purge') === '1'
    };
    var esc = SAP.util.esc;
    var tbody = root.querySelector('[data-rows]');
    var foot = root.querySelector('[data-foot]');
    var search = root.querySelector('[data-search]');
    var find = root.querySelector('[data-find]');
    var empty = root.querySelector('[data-empty]');
    var wrap = root.querySelector('[data-wrap]');
    var rows = [];
    var selected = {};
    var timer = null;
    var MES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    var RESTORE = 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5';

    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
    function day(d) { return (d.getDate() < 10 ? '0' : '') + d.getDate() + ' ' + MES[d.getMonth()] + ' ' + d.getFullYear(); }
    function hm(d) { return d.getHours() + ':' + (d.getMinutes() < 10 ? '0' : '') + d.getMinutes(); }
    function fmtWhen(iso) {
        if (!iso) return '—';
        var d = new Date(iso);
        return (d.toDateString() === new Date().toDateString() ? 'Hoy' : day(d)) + ' · ' + hm(d);
    }
    function shortName(n) {
        if (!n) return '—';
        var p = String(n).trim().split(/\s+/);
        return p.length > 1 ? p[0] + ' ' + p[1].charAt(0) + '.' : p[0];
    }
    function money(v, cur) {
        if (v === null || v === undefined) return '—';
        var s;
        try { s = Number(v).toLocaleString('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 2 }); } catch (e) { s = String(v); }
        return '$' + s + (cur && cur !== 'MXN' ? ' ' + cur : '');
    }
    function leftTxt(r) { return r.days_left <= 0 ? 'Vencido' : (r.days_left === 1 ? '1 día' : r.days_left + ' días'); }
    function fresh(r) { return r.deleted_at && (Date.now() - new Date(r.deleted_at).getTime()) < 15 * 60 * 1000; }
    function selIds() { return Object.keys(selected).map(Number); }
    function byId(id) { return rows.filter(function (r) { return r.id === id; })[0]; }
    function syncSelection() {
        SAP.selection.set(selIds());
        Array.prototype.forEach.call(tbody.querySelectorAll('tr[data-id]'), function (tr) {
            var on = !!selected[tr.getAttribute('data-id')];
            tr.classList.toggle('is-selected', on);
            tr.setAttribute('aria-selected', on ? 'true' : 'false');
        });
    }

    function load() {
        var q = search.value.trim();
        SAP.fetchJson(cfg.data + (q ? '?q=' + encodeURIComponent(q) : '')).then(function (r) {
            if (!r.ok || !r.data) {
                rows = [];
                empty.textContent = 'No se pudo cargar la papelera.';
                empty.hidden = false; wrap.hidden = true;
                return;
            }
            rows = r.data.rows || [];
            var keep = {};
            rows.forEach(function (x) { if (selected[x.id]) keep[x.id] = 1; });
            selected = keep;
            render(r.data.total);
        });
    }

    function render(total) {
        empty.hidden = rows.length > 0;
        wrap.hidden = rows.length === 0;
        empty.textContent = search.value.trim() ? 'Nada coincide con la búsqueda.' : 'La papelera está vacía.';
        tbody.innerHTML = rows.map(function (r, i) {
            var extra = [r.pipeline, r.stage, r.status_label, r.quotes_count ? plural(r.quotes_count, 'cotización', 'cotizaciones') : ''].filter(Boolean).join(' · ');
            return '<tr data-id="' + r.id + '"' + (fresh(r) ? ' class="is-fresh"' : '') + '>' +
                '<th scope="row" title="Marcar fila (Ctrl+clic suma)">' + (i + 1) + '</th>' +
                '<td class="dvt-folio">' + esc(r.folio) + '</td>' +
                '<td class="dvt-name" title="' + esc(extra) + '"><b>' + esc(r.name) + '</b><span> · ' + esc(extra) + '</span></td>' +
                '<td title="' + esc(r.customer || '') + '">' + esc(r.customer || '—') + '</td>' +
                '<td class="dvt-num">' + esc(money(r.amount, r.currency)) + '</td>' +
                '<td>' + esc(fmtWhen(r.deleted_at)) + '</td>' +
                '<td title="' + esc(r.deleted_by || '') + '">' + esc(shortName(r.deleted_by)) + '</td>' +
                '<td class="dvt-left' + (r.days_left <= 3 ? ' dvt-left--soon' : '') + '" title="Se guarda hasta el ' + esc(r.keep_until ? day(new Date(r.keep_until + 'T12:00:00')) : '') + '">' + esc(leftTxt(r)) + '</td>' +
                '<td><span class="dvt-acts">' +
                (cfg.canRestore ? '<button type="button" class="dvt-btn" data-restore="' + r.id + '"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + RESTORE + '"></path></svg>Restaurar</button>' : '') +
                (cfg.canPurge ? '<button type="button" class="dvt-btn dvt-btn--red" data-purge="' + r.id + '">Eliminar definitivamente</button>' : '') +
                '</span></td></tr>';
        }).join('');
        var n = total || 0;
        foot.textContent = plural(n, 'negocio', 'negocios') + ' en la papelera · «Eliminar definitivamente» pide escribir el folio';
        SAP.status('Papelera: ' + plural(n, 'negocio', 'negocios') + ' · se guardan ' + cfg.days + ' días', 'info');
        if (SAP.actions && SAP.actions.setBadge) SAP.actions.setBadge('trash', String(n));
        syncSelection();
        if (SAP.actions && SAP.actions.setEnabled) SAP.actions.setEnabled('restore-all', !!(n && cfg.canRestore));
    }

    function restore(ids, all) {
        var body = all ? { all: 1 } : { ids: ids };
        return SAP.fetchJson(cfg.restore, { method: 'POST', body: body }).then(function (r) {
            SAP.status((r.data && r.data.message) || (r.ok ? 'Restaurado.' : 'No se pudo restaurar.'), r.ok ? 'ok' : 'bad');
            ((r.data && r.data.ids) || []).forEach(function (id) { delete selected[id]; });
            load();
        });
    }

    function purge(ids) {
        if (!window.DealsV2 || typeof window.DealsV2.openPurge !== 'function') {
            SAP.status('No se pudo abrir «Eliminar definitivamente».', 'bad');
            return;
        }
        window.DealsV2.openPurge(ids, {
            onDone: function (res) {
                (res.ids || []).forEach(function (id) { delete selected[id]; });
                load();
            }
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
        if (!tr) return;
        var id = tr.getAttribute('data-id');
        var on = !!selected[id];
        if (!(e.ctrlKey || e.metaKey)) selected = {};
        if (on && (e.ctrlKey || e.metaKey || selIds().length === 0)) delete selected[id]; else selected[id] = 1;
        syncSelection();
    });
    search.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 250); });
    search.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { search.value = ''; find.hidden = true; load(); }
    });

    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        if (id === 'restore' && selIds().length) restore(selIds());
        else if (id === 'restore-all') {
            SAP.confirm({ title: '¿Restaurar todo?', message: 'Todos los negocios de la papelera regresan a Negocios tal como estaban.', confirmLabel: 'Restaurar todo' })
                .then(function (yes) { if (yes) restore([], true); });
        } else if (id === 'purge' && selIds().length) purge(selIds());
        else if (id === 'search') { find.hidden = false; search.focus(); }
        else if (id === 'refresh') load();
    });

    window.DealsV2 = window.DealsV2 || {};
    window.DealsV2.trash = { reload: load };
    load();
})();
