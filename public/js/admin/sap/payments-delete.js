/*
 * Pagos v2 — Eliminar, con el diálogo compartido SAP.deleteDialog (sap-finance.js). Diseño M.eliminar: modo «cancelar»
 * con la alternativa «Eliminar definitivamente: solo un pago pendiente o ya cancelado, sin aplicaciones».
 * window.SAP.paymentsDelete.open({ ids: [..], onDone: function (res) {} })  →  res = {deleted: [ids], cancelled: [ids]}
 * Pide «Dónde se usa» al servidor: los pagos con aplicaciones se cancelan (avisos: documentos que se desaplican,
 * conciliación que se quita, comprobante que se conserva, no se revierte); los demás se eliminan definitivamente.
 * Lo usan el listado y la ficha. Pie en una línea · Enter confirma · Esc cancela.
 * URLs y permiso: data-* de [data-payments-delete] (admin/payments-v2/delete-dialog.blade.php).
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.paymentsDelete) return;

    function say(m, t, o) { if (SAP.status) SAP.status(m, t || 'info', o); }
    function conf() {
        var el = document.querySelector('[data-payments-delete]');
        var g = function (k, d) { return el && el.getAttribute(k) !== null ? el.getAttribute(k) : d; };
        return {
            deps: g('data-url-deps', '/admin/pagos-v2/eliminar/dependencias'),
            destroy: g('data-url-destroy', '/admin/pagos-v2/eliminar'),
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
        if (!C.canDelete) { say('Tu rol no puede eliminar pagos.', 'warn'); return; }

        SAP.fetchJson(C.deps, { method: 'POST', body: { ids: ids } }).then(function (res) {
            if (!res.ok || !res.data) { say((res.data && res.data.message) || 'No se pudo revisar dónde se usa.', 'bad'); return; }
            var items = res.data.items || [];
            if (!items.length) { say('Los pagos ya no existen.', 'warn'); return; }
            var del = items.filter(function (x) { return x.mode === 'eliminar'; });
            var can = items.filter(function (x) { return x.mode === 'cancelar'; });
            var many = items.length > 1;
            var deps = [];
            var title, lead, okLabel;

            if (!many) {
                var it = items[0];
                it.warnings.forEach(function (w) { deps.push({ t: w.label, block: false }); });
                if (it.mode === 'eliminar') {
                    title = '¿Eliminar definitivamente «' + it.label + '»?';
                    lead = 'Se eliminará definitivamente ' + it.label + ' (' + (it.status_key === 'cancelado' ? 'ya cancelado' : 'pendiente, sin aplicaciones') + ').';
                    okLabel = 'Eliminar definitivamente';
                } else {
                    title = '¿Cancelar el pago «' + it.label + '»?';
                    lead = it.label + ' tiene documentos aplicados, así que no se elimina: se cancela. Solo un pago pendiente o ya cancelado, sin aplicaciones, se elimina definitivamente.';
                    okLabel = 'Cancelar pago';
                }
            } else {
                title = 'Eliminar ' + plural(items.length, 'pago', 'pagos');
                lead = [del.length ? plural(del.length, 'se elimina', 'se eliminan') + ' definitivamente (pendientes o cancelados sin aplicaciones)' : '',
                    can.length ? plural(can.length, 'tiene', 'tienen') + ' aplicaciones y se ' + (can.length === 1 ? 'cancela' : 'cancelan') : ''].filter(Boolean).join('; ') + '.';
                var nApps = can.filter(function (x) { return x.warnings.some(function (w) { return w.key === 'apps'; }); }).length;
                var nRec = can.filter(function (x) { return x.warnings.some(function (w) { return w.key === 'rec'; }); }).length;
                if (nApps) deps.push({ t: plural(nApps, 'pago se desaplica', 'pagos se desaplican') + ' de sus documentos, que recuperan su saldo.', block: false });
                if (nRec) deps.push({ t: plural(nRec, 'está conciliado', 'están conciliados') + ': primero se quita la conciliación.', block: false });
                if (can.length) deps.push({ t: 'La cancelación no se puede revertir; los comprobantes se conservan en el historial.', block: false });
                okLabel = del.length && can.length ? 'Eliminar y cancelar (' + items.length + ')' : (del.length ? 'Eliminar (' + del.length + ')' : 'Cancelar (' + can.length + ')');
            }

            SAP.deleteDialog({
                title: title,
                lead: lead,
                items: items.map(function (x) { return { t: x.label + (many ? (x.mode === 'eliminar' ? ' · se elimina' : ' · se cancela') : ''), s: x.meta }; }),
                deps: deps,
                note: 'Solo se elimina un pago cancelado o pendiente sin aplicaciones (cancelarlo desaplica sus documentos y les regresa el saldo). Queda registrado en Auditoría.',
                okLabel: okLabel,
                onConfirm: function () {
                    return SAP.fetchJson(C.destroy, { method: 'DELETE', body: { ids: items.map(function (x) { return x.id; }) } }).then(function (r) {
                        var d = r.data || {};
                        if (!r.ok) { say(d.message || 'No se pudo eliminar.', 'bad'); return false; }
                        say(d.message || 'Listo', 'ok');
                        if (o.onDone) o.onDone({ deleted: d.deleted || [], cancelled: d.cancelled || [] });
                        return true;
                    });
                }
            }).then(function (done) { if (!done) say('No se eliminó nada', 'info'); });
        });
    }

    SAP.paymentsDelete = { open: open };
})();
