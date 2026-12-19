/*
 * Logística v2 — Eliminar (Traspasos de almacén / Conteos físicos) con el diálogo compartido SAP.deleteDialog
 * (sap-finance.js). Diseño M.eliminar, modo «definitivo»: el servidor dice por documento qué bloquea (estado, movimientos
 * de inventario ligados) y qué se borra en cascada (partidas / líneas). Con varios documentos se eliminan los que se
 * pueden y los bloqueados se quedan; si ninguno se puede, la acción queda bloqueada.
 * SAP.stockDocsDelete.open({ ids, deps, destroy, noun: {one, many}, canDelete, onDone(res) })
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.stockDocsDelete) return;

    function say(m, t, o) { if (SAP.status) SAP.status(m, t || 'info', o); }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

    function open(o) {
        o = o || {};
        var ids = (o.ids || []).map(Number).filter(Boolean);
        var N = o.noun || { one: 'documento', many: 'documentos' };
        if (!ids.length) return;
        if (!SAP.deleteDialog || !SAP.fetchJson) { say('El diálogo de eliminar no está disponible.', 'bad'); return; }
        if (o.canDelete === false) { say('Tu rol no puede eliminar ' + N.many + '.', 'warn'); return; }

        SAP.fetchJson(o.deps, { method: 'POST', body: { ids: ids } }).then(function (res) {
            if (!res.ok || !res.data) { say((res.data && res.data.message) || 'No se pudo revisar las dependencias.', 'bad'); return; }
            var items = res.data.items || [];
            if (!items.length) { say('Ya no existen.', 'warn'); return; }
            var ok = items.filter(function (x) { return x.deletable; });
            var many = items.length > 1;
            var deps = [];
            var title, lead, okLabel;

            if (!many) {
                var it = items[0];
                (it.blockers || []).forEach(function (b) { deps.push({ t: b, block: true }); });
                (it.warnings || []).forEach(function (w) { deps.push({ t: w, block: false }); });
                title = '¿Eliminar «' + it.label + '»?';
                lead = it.deletable ? 'Se eliminará definitivamente ' + it.label + '.' : it.label + ' no se puede eliminar.';
                if (it.alternative) lead += ' ' + it.alternative;
                okLabel = 'Eliminar definitivamente';
            } else {
                var bad = items.length - ok.length;
                title = 'Eliminar ' + plural(items.length, N.one, N.many);
                lead = ok.length ? plural(ok.length, 'se elimina', 'se eliminan') + ' definitivamente' + (bad ? '; ' + plural(bad, 'queda', 'quedan') + ' sin cambio (no se pueden eliminar)' : '') + '.'
                    : 'Ninguno de los elegidos se puede eliminar.';
                if (!ok.length) deps.push({ t: 'Ninguno de los ' + N.many + ' elegidos se puede eliminar', block: true });
                var nw = ok.reduce(function (s, x) { return s + (x.warnings || []).length; }, 0);
                if (nw) deps.push({ t: 'Sus partidas / líneas se borran en cascada', block: false });
                okLabel = 'Eliminar (' + ok.length + ')';
            }

            SAP.deleteDialog({
                title: title,
                lead: lead,
                items: many ? items.map(function (x) { return { t: x.label + (x.deletable ? ' · se elimina' : ' · no se puede'), s: x.deletable ? x.meta : (x.blockers || [])[0] }; }) : [{ t: items[0].label, s: items[0].meta }],
                deps: deps,
                note: res.data.note || 'Queda registrado en Auditoría.',
                okLabel: okLabel,
                onConfirm: function () {
                    return SAP.fetchJson(o.destroy, { method: 'DELETE', body: { ids: ok.map(function (x) { return x.id; }) } }).then(function (r) {
                        var d = r.data || {};
                        if (!r.ok) { say(d.message || 'No se pudo eliminar.', 'bad'); return false; }
                        say(d.message || 'Listo', 'ok');
                        if (o.onDone) o.onDone(d);
                        return true;
                    });
                }
            }).then(function (done) { if (!done) say('No se eliminó nada', 'info'); });
        });
    }

    SAP.stockDocsDelete = { open: open };
})();
