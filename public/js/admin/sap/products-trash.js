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
    var find = root.querySelector('[data-find]');
    var empty = root.querySelector('[data-empty]');
    var wrap = root.querySelector('[data-wrap]');
    var rows = [];
    var selected = {};
    var timer = null;
    var RESTORE = 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5';

    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
    function day(d) { return (d.getDate() < 10 ? '0' : '') + d.getDate() + '/' + (d.getMonth() < 9 ? '0' : '') + (d.getMonth() + 1) + '/' + d.getFullYear(); } // DD/MM/AAAA
    function hm(d) { return (d.getHours() < 10 ? '0' : '') + d.getHours() + ':' + (d.getMinutes() < 10 ? '0' : '') + d.getMinutes(); }
    /** «Hoy · 10:48» o «12/11/2026 16:05». */
    function fmtWhen(iso) {
        if (!iso) return '—';
        var d = new Date(iso);
        return d.toDateString() === new Date().toDateString() ? 'Hoy · ' + hm(d) : day(d) + ' ' + hm(d);
    }
    /** «Mariana R.» */
    function shortName(n) {
        if (!n) return '—';
        var p = String(n).trim().split(/\s+/);
        return p.length > 1 ? p[0] + ' ' + p[1].charAt(0) + '.' : p[0];
    }
    function filesTxt(f) {
        var out = [];
        if (f && f.images) out.push(plural(f.images, 'imagen', 'imágenes'));
        if (f && f.documents) out.push(plural(f.documents, 'documento', 'documentos'));
        return out.join(' y ') || 'sin archivos';
    }
    function soon(p) { return p.days_left <= 3; }
    function purgeTxt(p) {
        var date = p.purge_at ? day(new Date(p.purge_at)) : '';
        return soon(p) ? (p.purge_label + (date ? ' · ' + date : '')) : (date || p.purge_label);
    }
    function fresh(p) { return p.deleted_at && (Date.now() - new Date(p.deleted_at).getTime()) < 15 * 60 * 1000; }
    function selIds() { return Object.keys(selected).map(Number); }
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
            rows.forEach(function (p) { if (selected[p.id]) keep[p.id] = 1; });
            selected = keep;
            render(r.data.total);
        });
    }

    function render(total) {
        empty.hidden = rows.length > 0;
        wrap.hidden = rows.length === 0;
        empty.textContent = search.value.trim() ? 'Nada coincide con la búsqueda.' : 'La papelera está vacía.';
        tbody.innerHTML = rows.map(function (p, i) {
            var extra = [p.category, filesTxt(p.files), 'estatus al eliminar: ' + (p.status || '—')].filter(Boolean).join(' · ');
            return '<tr data-id="' + p.id + '"' + (fresh(p) ? ' class="is-fresh"' : '') + '>' +
                '<th scope="row" title="Marcar fila (Ctrl+clic suma)">' + (i + 1) + '</th>' +
                '<td class="ptr-sku">' + esc(p.sku) + '</td>' +
                '<td class="ptr-name" title="' + esc(extra) + '"><a href="' + esc(cfg.history.replace('999999999', p.id)) + '" title="Ver su historial"><b>' + esc(p.name) + '</b></a><span> · ' + esc(extra) + '</span></td>' +
                '<td>' + esc(fmtWhen(p.deleted_at)) + '</td>' +
                '<td title="' + esc(p.deleted_by || '') + '">' + esc(shortName(p.deleted_by)) + '</td>' +
                '<td class="ptr-purge' + (soon(p) ? ' ptr-purge--soon' : '') + '">' + esc(purgeTxt(p)) + '</td>' +
                '<td><span class="ptr-acts">' +
                (cfg.canRestore ? '<button type="button" class="ptr-btn" data-restore="' + p.id + '"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + RESTORE + '"></path></svg>Restaurar</button>' : '') +
                (cfg.canPurge ? '<button type="button" class="ptr-btn ptr-btn--red" data-purge="' + p.id + '">Eliminar definitivamente</button>' : '') +
                '</span></td></tr>';
        }).join('');
        var n = total || 0;
        foot.textContent = plural(n, 'producto', 'productos') + ' en la papelera · «Eliminar definitivamente» pide escribir el SKU';
        SAP.status('Papelera: ' + plural(n, 'producto', 'productos') + ' · se borran solos a los ' + cfg.days + ' días', 'info');
        var badge = document.querySelector('[data-sap-action="trash"] .sap-btn__badge');
        if (badge) badge.textContent = String(n);
        syncSelection();
        SAP.actions && SAP.actions.setEnabled && SAP.actions.setEnabled('restore-all', !!(n && cfg.canRestore));
    }

    function byId(id) { return rows.filter(function (p) { return p.id === id; })[0]; }

    function restore(ids, all) {
        var one = !all && ids.length === 1 ? byId(ids[0]) : null;
        var body = all ? { all: 1 } : { ids: ids };
        return SAP.fetchJson(cfg.restore, { method: 'POST', body: body }).then(function (r) {
            var msg = (r.data && r.data.message) || (r.ok ? 'Restaurado.' : 'No se pudo restaurar.');
            if (r.ok && one) msg = 'Restaurado: ' + one.name + ' · regresa al catálogo como ' + (one.status || 'estaba');
            else if (r.ok && all) msg = plural(r.data.count || 0, 'producto restaurado', 'productos restaurados') + ' al catálogo';
            SAP.status(msg, r.ok ? 'ok' : 'bad');
            (r.data && r.data.ids || []).forEach(function (id) { delete selected[id]; });
            load();
        });
    }

    function runPurge(ids) {
        return SAP.fetchJson(cfg.purge, { method: 'POST', body: { ids: ids } }).then(function (r) {
            var data = r.data || {};
            var tone = data.skipped && data.skipped.length ? (data.deleted && data.deleted.length ? 'warn' : 'bad') : 'bad';
            var one = ids.length === 1 ? byId(ids[0]) : null;
            var msg = r.ok && one && data.deleted && data.deleted.length
                ? 'Eliminado definitivamente: ' + one.name + ' (' + one.sku + ') · no se puede restaurar'
                : (data.message || 'No se pudo eliminar.');
            SAP.status(msg, tone);
            (data.deleted || []).forEach(function (d) { delete selected[d.id]; });
            load();
            return true;
        });
    }

    /** Diálogo del diseño «¿Eliminar definitivamente «X»?»: escribe el SKU para confirmar. */
    function purgeOne(p) {
        var body = document.createElement('div');
        body.innerHTML =
            '<p class="ptr-pg-p" id="ptr-pg-d"><b>No se puede deshacer.</b> Se borran también ' + esc(filesTxt(p.files)) + '. El historial de cambios conserva solo el registro de que existió.</p>' +
            '<label class="ptr-pg-l"><span>Escribe el SKU <b>' + esc(p.sku) + '</b> para confirmar</span>' +
            '<input class="ptr-pg-in" autocomplete="off" spellcheck="false" aria-describedby="ptr-pg-h" autofocus>' +
            '<span class="ptr-pg-h" id="ptr-pg-h">Distingue el producto exacto; no se puede deshacer.</span></label>';
        var h = SAP.dialog.open({
            title: '¿Eliminar definitivamente «' + p.name + '»?',
            content: body, layer: 'confirm', className: 'ptr-purge-dlg',
            buttons: [
                { id: 'cancel', label: 'Cancelar', onClick: function () { SAP.status('Cancelado: sigue en la papelera', 'info'); } },
                { id: 'ok', label: 'Eliminar definitivamente', disabled: true, onClick: function () { return match() ? runPurge([p.id]) : false; } }
            ]
        });
        h.el.setAttribute('aria-describedby', 'ptr-pg-d');
        var ok = h.buttons.ok;
        ok.className = 'sap-btn ptr-pg-ok';
        var input = body.querySelector('input');
        var hint = body.querySelector('.ptr-pg-h');
        function match() { return input.value.trim().toUpperCase() === String(p.sku).toUpperCase(); }
        input.addEventListener('input', function () {
            var m = match(), started = input.value.trim().length > 0;
            ok.disabled = !m;
            input.classList.toggle('is-match', m);
            hint.classList.toggle('is-match', m);
            hint.classList.toggle('is-started', !m && started);
            hint.textContent = m ? 'El SKU coincide.' : (started ? 'Aún no coincide: escribe ' + p.sku + ' completo.' : 'Distingue el producto exacto; no se puede deshacer.');
        });
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && match()) { e.preventDefault(); ok.click(); } });
    }

    function purge(ids) {
        if (ids.length === 1 && byId(ids[0])) return purgeOne(byId(ids[0]));
        SAP.confirm({
            title: '¿Eliminar definitivamente ' + plural(ids.length, 'producto', 'productos') + '?',
            message: 'No se puede deshacer: se borran con sus imágenes y documentos.',
            confirmLabel: 'Eliminar definitivamente',
            danger: true,
            requireText: 'ELIMINAR'
        }).then(function (yes) {
            if (!yes) { SAP.status('Cancelado: siguen en la papelera', 'info'); return; }
            runPurge(ids);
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
            SAP.confirm({ title: '¿Restaurar todo?', message: 'Todos los productos de la papelera regresan al catálogo con el estatus que tenían.', confirmLabel: 'Restaurar todo' })
                .then(function (yes) { if (yes) restore([], true); });
        } else if (id === 'purge' && selIds().length) purge(selIds());
        else if (id === 'search') { find.hidden = false; search.focus(); }
        else if (id === 'refresh') load();
    });

    window.SAP_TRASH = { reload: load };
    load();
})();
