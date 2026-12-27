/*
 * Carritos abandonados v2 — diálogo «Descartar» (Ecommerce-abandoned-carts-eliminar.dc.html), en la hoja y en la ficha.
 *  SAP.abandonedCartDismiss.open({ config, ids, row, onDone }) — config = CartCatalog::dialogConfig(); row = el carrito
 *  (null en lote). No borra nada: el servidor lo quita de la lista (DismissController) y salta los que ya no aplican.
 */
(function () {
    'use strict';
    var SAP = window.SAP;
    if (!SAP) return;
    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    var money = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function open(o) {
        var S = o.config, ids = o.ids, row = o.row, n = ids.length, done = false;
        var label = row ? row.name + ' · $' + money.format(+row.value || 0) : '';
        var box = document.createElement('div');
        box.innerHTML = '<p class="sap-del__lead">' + (row ? 'El carrito #' + esc(row.id) + ' deja de aparecer en la lista.' : 'Dejan de aparecer en la lista. Los que ya se compraron o el cliente retomó se quedan igual.') + '</p>' +
            '<ul class="sap-del__deps">' + ((row ? row.notes : null) || S.notes).map(function (t) {
                return '<li class="sap-del__dep"><b>Aviso</b><span>' + esc(t) + '</span></li>';
            }).join('') + '</ul><p class="sap-del__note">' + esc(S.note) + '</p><span class="lgx-dlg__err" role="alert" hidden></span>';
        var err = box.querySelector('.lgx-dlg__err');
        function fail(m) { err.textContent = m; err.hidden = false; return false; }
        var h = SAP.dialog.open({
            title: row ? '¿Descartar «' + label + '»?' : 'Descartar ' + n + (n === 1 ? ' carrito' : ' carritos'),
            content: box, layer: 'confirm', className: 'sap-dialog--delete',
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: n > 1 ? 'Descartar (' + n + ')' : 'Descartar', primary: true, danger: true, onClick: function () {
                    return SAP.fetchJson(S.url, { method: 'POST', body: { ids: ids } }).then(function (r) {
                        var d = r.data || {}, e = d.errors;
                        if (!r.ok) return fail(e ? e[Object.keys(e)[0]][0] : (d.message || 'No se pudo descartar.'));
                        done = true;
                        o.onDone(d);
                        return true;
                    }, function () { return fail('No se pudo descartar: revisa tu conexión.'); });
                } }
            ],
            onClose: function () { if (!done) SAP.status('No se descartó nada', 'info'); }
        });
        setTimeout(function () { try { h.buttons.ok.focus(); } catch (x) {} }, 20);
    }
    SAP.abandonedCartDismiss = { open: open };

    // ── Ficha ─────────────────────────────────────────────────────────────
    var el = document.getElementById('lgxConfig');
    if (!el) return;
    var C = JSON.parse(el.textContent);
    if (!C.cartDismiss) return;
    document.addEventListener('sap:action', function (e) {
        if (!e.detail || e.detail.id !== 'cart-dismiss') return;
        e.preventDefault();
        open({ config: C.cartDismiss, ids: [C.id], row: C.row, onDone: function (d) {
            try { sessionStorage.setItem('lgx-flash', JSON.stringify({ msg: d.message, tone: 'ok' })); } catch (x) {}
            window.location.reload(); // la ficha queda como «Descartado»; el aviso lo pinta logistics-ficha.js
        } });
    });
})();
