/*
 * Órdenes v2 — diálogo «Cambiar estatus» / «Cancelar orden» (Ecommerce-orders-ver.dc.html), en la hoja y en la ficha.
 *  SAP.storeOrderStatus.open({ config, ids, row, to, onDone }) — config = OrderCatalog::dialogConfig(); row = la orden
 *  (null en lote). Los estatus que no aplican salen apagados con su razón; «Cancelado» pide motivo (F4) y regresar un
 *  paso pide nota. El servidor vuelve a revisar todo (ListController::status).
 */
(function () {
    'use strict';
    var SAP = window.SAP;
    if (!SAP) return;
    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

    function reason(S, row, v) {
        if (!row) return '';
        if (v === row.status) return 'Es el estatus actual';
        if (row.next.indexOf(v) >= 0) return '';
        if (!row.next.length) return 'Esta orden ya no cambia de estatus';
        if (v === 'reembolsado') return 'Solo después de cancelar';
        if (v === 'pago_parcial') return 'Solo desde Pendiente de pago';
        if (v === 'cancelado') return 'Ya se envió: no se puede cancelar';
        return 'No se puede desde «' + row.status_label + '»';
    }

    function open(o) {
        var S = o.config, row = o.row, ids = o.ids, cancelling = o.to === 'cancelado';
        if (row && !row.next.length) { SAP.status(row.name + ': en «' + row.status_label + '» ya no cambia de estatus.', 'warn'); return; }
        if (row && cancelling && row.next.indexOf('cancelado') < 0) { SAP.status(row.name + ': en «' + row.status_label + '» ya no se puede cancelar.', 'warn'); return; }
        var to = o.to || '';
        var box = document.createElement('div');
        box.className = 'sto-dlg';
        box.innerHTML = '<p class="sto-info">' + (row ? '<b>' + esc(row.name) + '</b> · estatus actual: ' + esc(row.status_label) : '<b>' + ids.length + ' órdenes</b>. Solo cambian las que admiten el nuevo estatus.') + '</p>' +
            (cancelling ? '<p class="sto-info">Las órdenes no se eliminan: quedan como «Cancelado» con su motivo.</p>' :
                '<fieldset class="sto-opts" aria-label="Nuevo estatus">' + S.options.map(function (x) {
                    var r = reason(S, row, x.value);
                    return '<label class="sto-opt' + (r ? ' is-off' : '') + '"><input type="radio" name="sto_status" value="' + esc(x.value) + '"' + (r ? ' disabled' : '') + '>' +
                        '<span class="sto-opt__dot" style="background:' + esc(x.color) + '"></span><span><span class="sto-opt__t">' + esc(x.label) + '</span><span class="sto-opt__d">' + esc(r || x.desc) + '</span></span></label>';
                }).join('') + '</fieldset>') +
            '<div data-motivo hidden><label class="sap-label">Motivo de cancelación *</label><select class="sap-input lgx-dlg__in" data-f4 data-f4-block name="motivo" aria-label="Motivo de cancelación"><option value="">Elige un motivo</option>' +
                S.motivos.map(function (m) { return '<option value="' + esc(m.value) + '">' + esc(m.label) + '</option>'; }).join('') + '</select></div>' +
            '<div data-warns></div>' +
            '<label class="sap-label" data-note-l>Nota interna</label><textarea class="sap-input lgx-dlg__area" name="note" rows="2" maxlength="2000" aria-label="Nota interna"></textarea>' +
            '<p class="sto-info" data-mail hidden></p><span class="lgx-dlg__err" role="alert" hidden></span>';
        var q = function (s) { return box.querySelector(s); };
        var err = q('.lgx-dlg__err');
        function fail(m) { err.textContent = m; err.hidden = false; return false; }
        function back() { return !!row && S.flow.indexOf(row.status) >= 0 && S.flow.indexOf(to) >= 0 && S.flow.indexOf(to) < S.flow.indexOf(row.status); }
        function sync() {
            err.hidden = true;
            Array.prototype.forEach.call(box.querySelectorAll('.sto-opt'), function (l) { l.classList.toggle('is-on', l.querySelector('input').checked); });
            q('[data-motivo]').hidden = to !== 'cancelado';
            q('[data-note-l]').textContent = back() ? 'Nota interna * (por qué se regresa)' : 'Nota interna';
            q('[data-warns]').innerHTML = to !== 'cancelado' ? '' : (row ? (row.cancel_notes || []) : ['Cancelar no devuelve cobros ya aprobados: devuélvelos tú y después pásalas a «Reembolsado».'])
                .map(function (t) { return '<p class="sto-warn">' + esc(t) + '</p>'; }).join('');
            var mail = q('[data-mail]');
            mail.hidden = !to;
            mail.textContent = S.mails.indexOf(to) >= 0 ? 'Al cambiar se le avisa al cliente por correo (si no se le había mandado ya).' : 'Este cambio no manda correo al cliente.';
        }
        box.addEventListener('change', function (e) { if (e.target.name === 'sto_status') to = e.target.value; sync(); });
        sync();
        SAP.dialog.open({
            title: cancelling ? 'Cancelar orden' : 'Cambiar estatus', content: box, layer: 'confirm', width: 520,
            buttons: [
                { id: 'cancel', label: cancelling ? 'No cancelar' : 'Cerrar' },
                { id: 'ok', label: cancelling ? 'Cancelar orden' : 'Cambiar estatus', primary: true, danger: cancelling, onClick: function () {
                    var note = q('[name="note"]').value.trim(), motivo = q('[name="motivo"]').value;
                    if (!to) return fail('Elige el nuevo estatus.');
                    if (to === 'cancelado' && !motivo) return fail('Elige el motivo de cancelación.');
                    if (back() && !note) return fail('Escribe en la nota por qué se regresa el estatus.');
                    return SAP.fetchJson(S.url, { method: 'POST', body: { ids: ids, status: to, motivo: to === 'cancelado' ? motivo : null, note: note || null, from: row ? row.status : null } }).then(function (r) {
                        var d = r.data || {}, e = d.errors;
                        if (!r.ok) return fail(e ? e[Object.keys(e)[0]][0] : (d.message || 'No se pudo cambiar el estatus.'));
                        o.onDone(d);
                        return true;
                    }, function () { return fail('No se pudo cambiar el estatus: revisa tu conexión.'); });
                } }
            ]
        });
    }
    SAP.storeOrderStatus = { open: open };

    // ── Ficha ─────────────────────────────────────────────────────────────
    var el = document.getElementById('lgxConfig');
    if (!el) return;
    var C = JSON.parse(el.textContent);
    if (!C.orderStatus) return;
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        if (id !== 'order-status' && id !== 'order-cancel') return;
        e.preventDefault();
        open({ config: C.orderStatus, ids: [C.id], row: C.row, to: id === 'order-cancel' ? 'cancelado' : '', onDone: function (d) {
            try { sessionStorage.setItem('lgx-flash', JSON.stringify({ msg: d.message, tone: 'ok' })); } catch (x) {}
            window.location.reload();
        } });
    });
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-sto-tab]');
        if (b && SAP.tabs) SAP.tabs.show(b.getAttribute('data-sto-tab'));
    });
})();
