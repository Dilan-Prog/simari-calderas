/*
 * Cuentas por pagar v2 · diálogo «Registrar pago» (espejo de «Registrar cobro» de CxC). Lo usan la ficha (una cuenta)
 * y la Vista general (lote: un pago al proveedor aplicado a varias cuentas, la más antigua primero).
 *
 *   SAP.payablesPayment.open({
 *     url,                 // payables-v2.payments.store (una) o payables-v2.payments.batch (lote)
 *     ids,                 // lote: ids de las cuentas (se mandan como ids[])
 *     title, sub,          // «Registrar pago · CXP-…» y la línea de contexto
 *     docs,                // lote: [{ id, number, balance, due }] ya en orden de aplicación (vista previa del reparto)
 *     balance, currency, today, methods: [{id,label}], accounts: [label],
 *     proofHint, onDone(data)   // data = respuesta 201 del servidor
 *   })
 *
 * Fecha con calendario (SapDate), monto > 0 y ≤ saldo (o suma de saldos), método y cuenta con F4, referencia y
 * comprobante con SAP.files.picker. Errores en línea (también los 422 del servidor). Enter guarda, Esc cancela.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};

    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone) { if (SAP.status) SAP.status(msg, tone || 'info'); }
    function money(n) { return '$' + Number(n || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
    function num(t) { var x = String(t == null ? '' : t).replace(/[$,\s]/g, ''); return x === '' || isNaN(Number(x)) ? NaN : Number(x); }
    function dmy(iso) { return /^\d{4}-\d{2}-\d{2}$/.test(iso || '') ? iso.slice(8, 10) + '/' + iso.slice(5, 7) + '/' + iso.slice(0, 4) : '—'; }
    function r2(n) { return Math.round((Number(n) || 0) * 100) / 100; }
    function opts(list, ph) {
        return '<option value="">' + esc(ph) + '</option>' + list.map(function (o) { return '<option value="' + esc(o.id) + '">' + esc(o.label) + '</option>'; }).join('');
    }

    /** Reparto del monto, la más antigua primero (igual que PaymentController::storeBatch). */
    function split(docs, amount) {
        var left = r2(amount);
        return docs.map(function (d) {
            var part = left > 0.004 ? r2(Math.min(left, r2(d.balance))) : 0;
            left = r2(left - part);
            return { d: d, part: part, rest: r2(d.balance - part) };
        });
    }

    function open(o) {
        var methods = o.methods || [], accounts = (o.accounts || []).map(function (a) { return { id: a, label: a }; });
        var balance = r2(o.balance), docs = o.docs || [], many = docs.length > 1;
        var f = function (fid, label, req, ctl, hint, full) {
            return '<div class="pyp-fld' + (full ? ' is-full' : '') + '" data-pfid="' + fid + '"><label class="pyp-fld__l" for="pay-' + fid + '">' + esc(label) +
                (req ? '<span class="pyp-req">&nbsp;*</span>' : '') + '</label>' + ctl + (hint ? '<span class="pyp-fld__hint">' + esc(hint) + '</span>' : '') +
                '<span class="pyp-fld__msg" role="alert" hidden></span></div>';
        };
        var html = '<form class="pyp-dlg" novalidate onsubmit="return false"><p class="pyp-dlg__sub">' + esc(o.sub || '') + '</p><div class="pyp-grid">' +
            f('payment_date', 'Fecha del pago', true, '<input id="pay-payment_date" name="payment_date" type="date" class="pyp-in" data-sap-date data-title="Fecha del pago" value="' + esc(o.today) + '">', 'DD/MM/AAAA · F4 abre el calendario') +
            f('amount', 'Monto (' + (o.currency || 'MXN') + ')', true, '<input id="pay-amount" name="amount" class="pyp-in pyp-mono" inputmode="decimal" autocomplete="off" value="' + balance.toFixed(2) + '">',
                'Mayor a 0 y hasta ' + money(balance) + (many ? ' (suma de los saldos)' : '')) +
            f('payment_method_id', 'Método de pago', methods.length > 0, '<select id="pay-payment_method_id" name="payment_method_id" class="pyp-in" data-f4 data-f4-block aria-label="Método de pago"' + (o.methodsUrl ? ' data-f4-url="' + esc(o.methodsUrl) + '"' : '') + '>' + opts(methods, methods.length ? 'Elige el método…' : 'Sin métodos en el catálogo') + '</select>') +
            f('account', 'Cuenta / banco', accounts.length > 0, '<select id="pay-account" name="account" class="pyp-in" data-f4 data-f4-block aria-label="Cuenta / banco">' + opts(accounts, accounts.length ? 'Elige la cuenta…' : 'Sin cuentas con datos bancarios') + '</select>') +
            f('reference', 'Referencia', false, '<input id="pay-reference" name="reference" class="pyp-in" maxlength="120" autocomplete="off" placeholder="Folio SPEI, número de cheque o autorización">', '', true) +
            f('proof', 'Comprobante', false, '<div data-pyp-proof></div>', o.proofHint || 'Queda en «Archivos», ligado a este pago', true) +
            '</div>' +
            (many ? '<div class="pyp-split"><div class="pyp-split__h">Aplicación · la más antigua primero</div><table class="pyp-split__t"><thead><tr><th>Cuenta</th><th>Vence</th><th class="is-num">Saldo</th><th class="is-num">Se aplica</th><th class="is-num">Queda</th></tr></thead><tbody data-pyp-split></tbody></table></div>' : '') +
            '</form>';
        var h = SAP.dialog.open({
            title: o.title || 'Registrar pago', content: html, width: many ? '640px' : '560px', hint: 'Esc cancela · Enter guarda',
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Guardar pago', primary: true, onClick: function (hd) { return submit(hd); } }
            ]
        });
        var body = h.body;
        if (SAP.date && SAP.date.enhanceIn) SAP.date.enhanceIn(body);
        if (SAP.f4 && SAP.f4.enhance) SAP.f4.enhance(body);
        if (methods.length === 1) $('#pay-payment_method_id', body).value = methods[0].id;
        if (accounts.length === 1) $('#pay-account', body).value = accounts[0].id;
        h.proof = SAP.files.picker({ accept: '.pdf,.jpg,.jpeg,.png,.xml', help: 'PDF, JPG, PNG o XML · máx. 10 MB' });
        $('[data-pyp-proof]', body).appendChild(h.proof.el);
        body.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'file') { e.preventDefault(); h.buttons.ok.click(); } });

        function renderSplit() {
            var tb = $('[data-pyp-split]', body);
            if (!tb) return;
            var m = num($('#pay-amount', body).value);
            tb.innerHTML = split(docs, isNaN(m) ? 0 : Math.min(Math.max(m, 0), balance)).map(function (x) {
                return '<tr' + (x.part > 0 ? '' : ' class="is-off"') + '><td>' + esc(x.d.number) + '</td><td>' + esc(x.d.due || '—') + '</td><td class="is-num">' + money(x.d.balance) +
                    '</td><td class="is-num">' + (x.part > 0 ? money(x.part) : '—') + '</td><td class="is-num">' + (x.rest <= 0 ? 'Pagada' : money(x.rest)) + '</td></tr>';
            }).join('');
        }
        renderSplit();
        $('#pay-amount', body).addEventListener('input', renderSplit);

        function errors(map) {
            $$('[data-pfid]', body).forEach(function (w) {
                var k = w.getAttribute('data-pfid'), m = map[k];
                w.classList.toggle('is-err', !!m);
                if (k === 'proof') { h.proof.error(m || ''); return; }
                var el = $('.pyp-fld__msg', w); el.hidden = !m; el.textContent = m || '';
            });
        }
        function check() {
            var e = {};
            var dp = $('#pay-payment_date', body);
            var dw = dp && dp.closest('[data-sap-dp]');
            var shown = dw ? ($('[data-dp-display]', dw) || {}).value : '';
            var iso = dp ? dp.value : '';
            if (!iso) e.payment_date = String(shown || '').trim() ? 'La fecha del pago: «' + String(shown).trim() + '» no tiene el formato DD/MM/AAAA.' : 'La fecha del pago es obligatoria.';
            else if (iso > o.today) e.payment_date = 'La fecha del pago no puede ser posterior a hoy (' + dmy(o.today) + ').';
            var raw = $('#pay-amount', body).value, m = num(raw);
            if (isNaN(m)) e.amount = String(raw || '').trim() ? 'Monto: «' + raw + '» no es un número.' : 'El monto es obligatorio.';
            else if (!(m > 0)) e.amount = 'El monto debe ser mayor a 0.';
            else if (m > balance + 0.001) e.amount = many ? 'El monto no puede ser mayor a la suma de los saldos (' + money(balance) + ').' : 'El monto no puede ser mayor al saldo (' + money(balance) + ').';
            if (methods.length && !$('#pay-payment_method_id', body).value) e.payment_method_id = 'Elige el método de pago (F4).';
            if (accounts.length && !$('#pay-account', body).value) e.account = 'Elige la cuenta o banco (F4).';
            var fl = h.proof.file();
            if (fl && !(fl.size > 0)) e.proof = '«' + fl.name + '» está vacío.';
            return e;
        }
        function submit() {
            var errs = check();
            errors(errs);
            var n = Object.keys(errs).length;
            if (n) { status('Revisa el pago: ' + n + ' campo(s) con error', 'bad'); return false; }
            var fd = new FormData($('form', body));
            fd.set('amount', String(num(fd.get('amount'))));
            (o.ids || []).forEach(function (id) { fd.append('ids[]', id); });
            if (h.proof.file()) fd.set('proof', h.proof.file());
            status('Guardando pago…', 'info');
            return SAP.fetchJson(o.url, { method: 'POST', body: fd }).then(function (r) {
                if (r.status === 422 && r.data && r.data.errors) {
                    var e2 = {}; Object.keys(r.data.errors).forEach(function (k) { e2[k] = r.data.errors[k][0]; });
                    errors(e2); status(r.data.message, 'bad'); return false;
                }
                if (!r.ok) { status((r.data && r.data.message) || 'No se pudo registrar el pago (' + r.status + ').', 'bad'); return false; }
                if (o.onDone) o.onDone(r.data);
                return true;
            });
        }
        return h;
    }

    SAP.payablesPayment = { open: open, split: split };
})();
