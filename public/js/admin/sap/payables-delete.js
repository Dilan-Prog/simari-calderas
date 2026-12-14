/*
 * Cuentas por pagar v2 — Eliminar definitivamente, con el diálogo compartido SAP.deleteDialog (sap-finance.js).
 * window.SAP.payablesDelete.open({ ids: [..], onDone: function (res) {} })  →  res = {deleted: [ids], cancelled: []}
 * Lo usan el listado y la ficha. Pide «Dónde se usa» al servidor: los pagos aplicados (y su conciliación) bloquean;
 * la orden de compra ligada y el saldo son avisos. SAP.deleteDialog tiene una sola acción, así que aquí solo se
 * elimina: «Cancelar cuenta por pagar» (queda Cancelada y conserva su folio) es una acción aparte — «Cancelar documento»
 * en la ficha y «Cancelar» en el lote del listado. Pie en una línea · Enter confirma · Esc cancela.
 * URLs y permiso: data-* de [data-payables-delete] (partials/delete-dialog.blade.php).
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.payablesDelete) return;

    function say(m, t, o) { if (SAP.status) SAP.status(m, t || 'info', o); }
    function conf() {
        var el = document.querySelector('[data-payables-delete]');
        var g = function (k, d) { return el && el.getAttribute(k) !== null ? el.getAttribute(k) : d; };
        return {
            deps: g('data-url-deps', '/admin/cuentas-por-pagar-v2/eliminar/dependencias'),
            destroy: g('data-url-destroy', '/admin/cuentas-por-pagar-v2/eliminar'),
            canDelete: g('data-can-delete', '1') === '1'
        };
    }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

    function open(o) {
        o = o || {};
        var ids = (o.ids || []).map(Number).filter(Boolean);
        if (!ids.length) return;
        if (!SAP.deleteDialog || !SAP.fetchJson) { say('El diálogo de eliminar no está disponible.', 'bad'); return; }
        var C = conf();
        if (!C.canDelete) { say('Tu rol no puede eliminar cuentas por pagar.', 'warn'); return; }

        SAP.fetchJson(C.deps, { method: 'POST', body: { ids: ids } }).then(function (res) {
            if (!res.ok || !res.data) { say((res.data && res.data.message) || 'No se pudo revisar dónde se usa.', 'bad'); return; }
            var items = res.data.items || [];
            if (!items.length) { say('Las cuentas por pagar ya no existen.', 'warn'); return; }
            var okIds = items.filter(function (x) { return x.can_delete; }).map(function (x) { return x.id; });
            var blocked = items.filter(function (x) { return !x.can_delete; });
            var many = items.length > 1;
            var deps = [];

            if (!many) {
                var it = items[0];
                it.blockers.forEach(function (b) { deps.push({ t: b.label, block: true }); });
                it.warnings.forEach(function (w) { deps.push({ t: w.label, block: false }); });
            } else {
                if (!okIds.length) deps.push({ t: 'Ninguna se puede eliminar: todas tienen pagos aplicados (hay que desaplicarlos antes).', block: true });
                else if (blocked.length) {
                    deps.push({ t: blocked.length + ' con pagos aplicados no se ' + (blocked.length === 1 ? 'elimina' : 'eliminan') + ': ' +
                        blocked.slice(0, 4).map(function (x) { return x.label; }).join(', ') + (blocked.length > 4 ? '…' : ''), block: false });
                }
                var wPo = items.filter(function (x) { return x.can_delete && x.warnings.some(function (w) { return w.key === 'po'; }); }).length;
                var wBal = items.filter(function (x) { return x.can_delete && x.warnings.some(function (w) { return w.key === 'balance'; }); }).length;
                if (wPo) deps.push({ t: plural(wPo, 'está ligada', 'están ligadas') + ' a una orden de compra: se desligan del flujo de documentos (la OC no cambia).', block: false });
                if (wBal) deps.push({ t: plural(wBal, 'tiene', 'tienen') + ' saldo: sale de la antigüedad de saldos y del estado de cuenta del proveedor.', block: false });
            }

            var first = items[0];
            SAP.deleteDialog({
                title: many ? 'Eliminar ' + plural(okIds.length, 'cuenta por pagar', 'cuentas por pagar') + ' de ' + items.length : '¿Eliminar definitivamente «' + first.label + '»?',
                lead: many
                    ? 'Se eliminarán definitivamente las cuentas por pagar sin pagos aplicados.'
                    : 'Se eliminará definitivamente ' + first.label + '. Si necesitas conservar el folio y su historial, usa «Cancelar documento».',
                items: items.map(function (x) { return { t: x.label, s: x.can_delete ? x.meta : (x.blockers[0] ? x.blockers[0].label : x.meta) }; }),
                deps: deps,
                note: 'No se puede deshacer. Queda registrado en Auditoría.',
                okLabel: many ? 'Eliminar (' + okIds.length + ')' : 'Eliminar definitivamente',
                onConfirm: function () {
                    return SAP.fetchJson(C.destroy, { method: 'DELETE', body: { ids: okIds } }).then(function (r) {
                        var d = r.data || {};
                        if (!r.ok) { say(d.message || 'No se pudo eliminar.', 'bad'); return false; }
                        say(d.message || 'Listo', 'ok');
                        if (o.onDone) o.onDone({ deleted: d.deleted || [], cancelled: [] });
                        return true;
                    });
                }
            }).then(function (done) { if (!done) say('No se eliminó nada', 'info'); });
        });
    }

    SAP.payablesDelete = { open: open };
})();
