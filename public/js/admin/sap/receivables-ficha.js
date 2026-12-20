/*
 * Cuentas por Cobrar v2 — ficha (Ver / Crear / Editar). Vista: admin/receivables-v2/ficha.blade.php.
 *  - Guardar (Ctrl+S) / Cancelar; «Cotización de origen» (solo Aceptadas) prellena cliente, moneda, subtotal, IVA y total.
 *  - Registrar cobro: diálogo (fecha sin futuro, monto > 0 y ≤ saldo, método F4, cuenta/banco F4, referencia, comprobante).
 *  - Comprobantes (SAP.files), gestiones de cobranza, Factura (CFDI: XML que llena los campos, PDF, REP en PPD).
 *  - Eliminar: SAP.deleteDialog con dependencias.
 * Los <select> llevan lupa F4 (x-sap.page f4Selects) y las fechas el calendario SAP (sapDates).
 */
(function () {
    'use strict';
    var root = document.getElementById('rfRoot');
    if (!root) return;
    var SAP = window.SAP = window.SAP || {};
    var cfg = JSON.parse(root.getAttribute('data-config'));
    var mode = cfg.mode;
    var editing = mode !== 'ver';
    var $ = function (s, c) { return (c || root).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function say(m, t) { if (SAP.status) SAP.status(m, t || 'info', { timeout: 7000 }); }
    function go(u) { if (SAP.navigate) SAP.navigate(u); else window.location.href = u; }
    function money(n, cur) { return '$' + Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ((cur || cfg.currency) !== 'MXN' ? ' ' + (cur || cfg.currency) : ''); }
    function reloadTab(tab) {
        var u = new URL(window.location.href);
        u.searchParams.delete('cobro');
        if (tab) u.searchParams.set('tab', tab);
        window.location.href = u.toString();
    }
    function today() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function setDate(inp, iso) { if (!inp) return; if (inp.__sapDp) inp.__sapDp.set(iso || ''); else inp.value = iso || ''; }
    function getDate(inp) { if (!inp) return ''; return inp.__sapDp ? inp.__sapDp.get() : inp.value; }
    function setSelect(sel, v) { if (!sel) return; sel.value = v == null ? '' : String(v); sel.dispatchEvent(new Event('change', { bubbles: true })); }

    /** Errores en línea: {campo: [msg]} dentro de un contenedor con [data-f]/[data-err]. */
    function showErrors(box, errs) {
        $$('[data-err]', box).forEach(function (e) { e.textContent = ''; });
        $$('.sap-field.is-invalid', box).forEach(function (f) { f.classList.remove('is-invalid'); });
        var first = null;
        Object.keys(errs || {}).forEach(function (k) {
            var e = box.querySelector('[data-err="' + k + '"]');
            var msg = [].concat(errs[k])[0];
            if (e) { e.textContent = msg; var fl = e.closest('.sap-field'); if (fl) fl.classList.add('is-invalid'); if (!first) first = fl; }
        });
        return first;
    }
    /** Al corregir un campo se borra su error (input/change o fecha/F4 elegidos). */
    function clearOnEdit(box) {
        var clr = function (e) {
            var fl = e.target.closest && e.target.closest('.sap-field');
            if (!fl || !fl.classList.contains('is-invalid')) return;
            fl.classList.remove('is-invalid');
            var er = fl.querySelector('[data-err]'); if (er) er.textContent = '';
        };
        box.addEventListener('input', clr); box.addEventListener('change', clr); box.addEventListener('sap:date-change', clr);
    }
    function firstError(errs) { var k = Object.keys(errs || {})[0]; return k ? [].concat(errs[k])[0] : ''; }

    // ── Formulario del documento ──────────────────────────────────────────
    var form = document.getElementById('rfForm');
    var F = function (n) { return form ? form.elements[n] : null; };
    var dirty = false;
    function markDirty() { if (!editing || dirty) return; dirty = true; if (SAP.dirty) SAP.dirty.set(true); }
    if (form && editing) {
        clearOnEdit(form);
        form.addEventListener('input', markDirty);
        form.addEventListener('change', markDirty);

        var cur = F('currency'), rateBox = $('[data-f="exchange_rate"]');
        cur.addEventListener('change', function () { rateBox.hidden = cur.value !== 'USD'; paintHead(); });

        // Días de crédito ↔ vencimiento
        var issue = F('issue_date'), days = F('credit_days'), due = F('due_date');
        function addDays(iso, n) { var p = iso.split('-'); var d = new Date(+p[0], +p[1] - 1, +p[2] + n); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
        function diff(a, b) { var pa = a.split('-'), pb = b.split('-'); return Math.round((new Date(+pb[0], +pb[1] - 1, +pb[2]) - new Date(+pa[0], +pa[1] - 1, +pa[2])) / 864e5); }
        function recalcDue() { var i = getDate(issue); var n = parseInt(days.value, 10); if (/^\d{4}-\d{2}-\d{2}$/.test(i) && n >= 0) setDate(due, addDays(i, n)); paintHead(); }
        // Encabezado (Emisión, Vencimiento, Moneda) al día con lo capturado, como Cliente.
        function dmy(iso) { return /^\d{4}-\d{2}-\d{2}$/.test(iso || '') ? iso.slice(8, 10) + '/' + iso.slice(5, 7) + '/' + iso.slice(0, 4) : '—'; }
        function paintHead() {
            var hi = document.querySelector('[data-head-issue]'), hd = document.querySelector('[data-head-due]'), hc = document.querySelector('[data-head-currency]');
            if (hi) hi.textContent = dmy(getDate(issue));
            if (hd) hd.textContent = dmy(getDate(due));
            if (hc && cur.value) hc.textContent = cur.value;
        }
        days.addEventListener('input', recalcDue);
        root.addEventListener('sap:date-change', function (e) {
            var n = e.detail && e.detail.name;
            if (n === 'issue_date' && e.target.closest('#rfForm')) recalcDue();
            if (n === 'due_date' && e.target.closest('#rfForm')) {
                var i = getDate(issue), d = getDate(due);
                if (i && d) { var k = diff(i, d); if (k >= 0) days.value = k; }
            }
            if (e.target.closest('#rfForm')) paintHead();
        });
        if (cfg.isNew && !getDate(due)) setTimeout(recalcDue, 0);

        // Subtotal / IVA → total
        var sub = F('subtotal'), tax = F('tax_total'), tot = F('total');
        var totTouched = !!tot.value;
        tot.addEventListener('input', function () { totTouched = tot.value !== ''; });
        function recalcTotal() { if (totTouched) return; var s = parseFloat(sub.value) || 0, t = parseFloat(tax.value) || 0; tot.placeholder = (s + t).toFixed(2); }
        sub.addEventListener('input', recalcTotal); tax.addEventListener('input', recalcTotal); recalcTotal();
        var iva = $('[data-iva16]');
        if (iva) iva.addEventListener('click', function () {
            var s = parseFloat(sub.value);
            if (!(s >= 0)) { say('Captura primero el subtotal', 'warn'); sub.focus(); return; }
            tax.value = (Math.round(s * 16) / 100).toFixed(2);
            if (!totTouched) tot.value = ''; recalcTotal(); markDirty();
        });

        // Cotización de origen (solo Aceptadas): prellena cliente, moneda, subtotal, IVA y total.
        var quote = F('quote_id'), cust = F('customer_id');
        quote.addEventListener('change', function () {
            var q = cfg.quotes.filter(function (x) { return String(x.id) === quote.value; })[0];
            if (!q) return;
            if (q.customer_id && cust.getAttribute('data-locked') !== '1') setSelect(cust, q.customer_id);
            setSelect(cur, q.currency);
            rateBox.hidden = q.currency !== 'USD';
            if (q.currency === 'USD') F('exchange_rate').value = q.exchange_rate;
            sub.value = q.subtotal.toFixed(2);
            tax.value = q.tax_total.toFixed(2);
            tot.value = q.total.toFixed(2); totTouched = true;
            var h = document.querySelector('[data-head-customer]'); if (h && q.customer) h.textContent = q.customer;
            say('Cotización ' + q.number + ': se llenaron cliente, moneda, subtotal, IVA y total (' + money(q.total, q.currency) + ')', 'ok');
        });
        cust.addEventListener('change', function () {
            var h = document.querySelector('[data-head-customer]');
            if (h) h.textContent = cust.value ? cust.options[cust.selectedIndex].text : '—';
            // Una cotización de otro cliente deja de valer.
            var q = cfg.quotes.filter(function (x) { return String(x.id) === quote.value; })[0];
            if (q && q.customer_id && String(q.customer_id) !== cust.value) { setSelect(quote, ''); say('Se quitó la cotización de origen: es de otro cliente', 'warn'); }
        });
    }

    function validateDoc() {
        var e = {};
        if (!F('customer_id').value) e.customer_id = 'Selecciona un cliente.';
        if (!getDate(F('issue_date'))) e.issue_date = 'La fecha de emisión es obligatoria (DD/MM/AAAA).';
        var i = getDate(F('issue_date')), d = getDate(F('due_date'));
        if (i && d && d < i) e.due_date = 'El vencimiento debe ser una fecha igual o posterior a la emisión.';
        var dd = F('credit_days').value;
        if (dd !== '' && !(parseInt(dd, 10) >= 0 && parseInt(dd, 10) <= 3650 && /^\d+$/.test(dd))) e.credit_days = 'Los días de crédito deben ser un entero entre 0 y 3650.';
        if (F('currency').value === 'USD' && !(parseFloat(F('exchange_rate').value) > 0)) e.exchange_rate = 'Captura el tipo de cambio para operar en USD.';
        var s = F('subtotal').value;
        if (s === '' || !(parseFloat(s) >= 0)) e.subtotal = 'El subtotal es obligatorio y no puede ser negativo.';
        if (F('tax_total').value !== '' && !(parseFloat(F('tax_total').value) >= 0)) e.tax_total = 'El IVA no puede ser negativo.';
        var t = F('total').value !== '' ? parseFloat(F('total').value) : (parseFloat(s) || 0) + (parseFloat(F('tax_total').value) || 0);
        if (!(t > 0)) e.total = 'El total debe ser mayor a cero.';
        else if (!cfg.isNew && t + 0.01 < cfg.amounts.paid) e.total = 'El total no puede ser menor a lo ya pagado (' + money(cfg.amounts.paid) + ').';
        return e;
    }

    var saving = false;
    function save() {
        if (!form || !editing || saving) return Promise.resolve(false);
        var errs = validateDoc();
        if (Object.keys(errs).length) {
            if (SAP.tabs) SAP.tabs.show('resumen');
            var f = showErrors(form, errs);
            if (f) { var i = f.querySelector('input:not([type=hidden]),select,textarea,button'); if (i) i.focus(); }
            say('Revisa ' + Object.keys(errs).length + ' campo(s): ' + firstError(errs), 'bad');
            return Promise.resolve(false);
        }
        showErrors(form, {});
        var body = {};
        ['customer_id', 'quote_id', 'credit_days', 'currency', 'exchange_rate', 'subtotal', 'tax_total', 'total', 'notes'].forEach(function (k) { body[k] = F(k).value; });
        body.issue_date = getDate(F('issue_date'));
        body.due_date = getDate(F('due_date'));
        if (body.currency !== 'USD') delete body.exchange_rate;
        saving = true;
        return SAP.fetchJson(cfg.isNew ? cfg.urls.store : cfg.urls.update, { method: cfg.isNew ? 'POST' : 'PUT', body: body }).then(function (res) {
            saving = false;
            if (!res.ok) {
                var e = (res.data && res.data.errors) || {};
                var fl = showErrors(form, e);
                if (fl) { var i = fl.querySelector('input:not([type=hidden]),select,textarea,button'); if (i) i.focus(); }
                say(firstError(e) || (res.data && res.data.message) || 'No se pudo guardar.', 'bad');
                return false;
            }
            dirty = false; if (SAP.dirty) SAP.dirty.set(false);
            try { sessionStorage.setItem('rf-flash', res.data.message); } catch (x) {}
            go(res.data.redirect);
            return true;
        });
    }
    if (SAP.dirty && SAP.dirty.onSave && editing) SAP.dirty.onSave(save);
    try { var fl = sessionStorage.getItem('rf-flash'); if (fl) { sessionStorage.removeItem('rf-flash'); setTimeout(function () { say(fl, 'ok'); }, 50); } } catch (x) {}

    // ── Registrar cobro ───────────────────────────────────────────────────
    function payDialog() {
        if (cfg.isNew) { say('Guarda la cuenta por cobrar para registrar cobros', 'warn'); return; }
        if (!cfg.canPay) { say('Esta cuenta por cobrar no tiene saldo por cobrar', 'warn'); return; }
        var bal = cfg.amounts.balance;
        var box = document.createElement('div');
        box.className = 'rf-dlg';
        box.innerHTML =
            '<p class="rf-dlg__lead">' + esc(cfg.number) + ' · saldo <b>' + esc(money(bal)) + '</b></p>' +
            '<div class="rf-grid rf-grid--dlg">' +
            '<div class="sap-field rf-f"><label class="sap-label" for="rc-date">Fecha del cobro<span class="sap-label__req">*</span></label>' +
            '<input type="date" id="rc-date" name="payment_date" class="sap-input" max="' + today() + '" value="' + today() + '" data-title="Fecha del cobro"><div class="rf-err" data-err="payment_date"></div></div>' +
            '<div class="sap-field rf-f"><label class="sap-label" for="rc-amount">Monto (' + esc(cfg.currency) + ')<span class="sap-label__req">*</span></label>' +
            '<input type="number" id="rc-amount" name="amount" class="sap-input rf-num-in" min="0.01" step="0.01" max="' + bal + '" value="' + bal.toFixed(2) + '">' +
            '<div class="sap-help">Máximo: el saldo (' + esc(money(bal)) + ')</div><div class="rf-err" data-err="amount"></div></div>' +
            '<div class="sap-field rf-f"><label class="sap-label" for="rc-method">Método de pago<span class="sap-label__req">*</span></label>' +
            '<select id="rc-method" name="method" class="sap-input"' + (cfg.catalogUrls ? ' data-f4-url="' + esc(cfg.catalogUrls.methods) + '"' : '') + '><option value="">Sin elegir</option>' +
            Object.keys(cfg.methods).map(function (k) { return '<option value="' + esc(k) + '">' + esc(cfg.methods[k]) + '</option>'; }).join('') +
            '</select><div class="rf-err" data-err="method"></div></div>' +
            '<div class="sap-field rf-f"><label class="sap-label" for="rc-acct">Cuenta / banco que recibe</label>' +
            '<select id="rc-acct" name="payment_method_id" class="sap-input"' + (cfg.catalogUrls ? ' data-f4-url="' + esc(cfg.catalogUrls.accounts) + '"' : '') + '><option value="">Sin cuenta</option>' +
            cfg.accounts.map(function (a) { return '<option value="' + a.id + '">' + esc(a.label) + '</option>'; }).join('') +
            '</select><div class="rf-err" data-err="payment_method_id"></div></div>' +
            '<div class="sap-field rf-f rf-f--full"><label class="sap-label" for="rc-ref">Referencia</label>' +
            '<input type="text" id="rc-ref" name="reference" class="sap-input" maxlength="120" placeholder="Ej. folio SPEI, número de cheque"><div class="rf-err" data-err="reference"></div></div>' +
            '<div class="sap-field rf-f rf-f--full" data-proof><span class="sap-label">Comprobante <span class="rf-opt">(opcional)</span></span><div class="rf-err" data-err="proof"></div></div>' +
            '</div>';
        clearOnEdit(box);
        var pk = SAP.files.picker({ help: 'PDF, JPG, PNG o XML · hasta 10 MB' });
        box.querySelector('[data-proof]').insertBefore(pk.el, box.querySelector('[data-err="proof"]'));
        var h = SAP.dialog.open({
            title: 'Registrar cobro', content: box, width: 620, className: 'rf-dialog',
            hint: 'Actualiza el saldo y el estatus (Parcial / Pagada)',
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Registrar cobro', primary: true, onClick: function () { return submit(); } }
            ]
        });
        setTimeout(function () { var a = box.querySelector('#rc-amount'); if (a) { a.focus(); a.select(); } }, 30);
        function submit() {
            var d = box.querySelector('[name="payment_date"]');
            var e = {};
            var iso = getDate(d);
            var amt = parseFloat(box.querySelector('#rc-amount').value);
            if (!iso) e.payment_date = 'La fecha del cobro es obligatoria (DD/MM/AAAA).';
            else if (iso > today()) e.payment_date = 'La fecha del cobro no puede ser futura.';
            if (!(amt > 0)) e.amount = 'El monto debe ser mayor a 0.';
            else if (amt > bal + 0.009) e.amount = 'El monto no puede ser mayor al saldo (' + money(bal) + ').';
            if (!box.querySelector('#rc-method').value) e.method = 'Elige el método de pago.';
            if (pk.file() && SAP.files.check(pk.file())) e.proof = SAP.files.check(pk.file());
            if (Object.keys(e).length) { showErrors(box, e); return false; }
            var fd = new FormData();
            fd.append('payment_date', iso);
            fd.append('amount', amt.toFixed(2));
            fd.append('method', box.querySelector('#rc-method').value);
            if (box.querySelector('#rc-acct').value) fd.append('payment_method_id', box.querySelector('#rc-acct').value);
            if (box.querySelector('#rc-ref').value.trim()) fd.append('reference', box.querySelector('#rc-ref').value.trim());
            if (pk.file()) fd.append('proof', pk.file());
            return SAP.fetchJson(cfg.urls.cobro, { method: 'POST', body: fd }).then(function (res) {
                if (!res.ok) { var er = (res.data && res.data.errors) || { amount: [(res.data && res.data.message) || 'No se pudo registrar el cobro.'] }; showErrors(box, er); return false; }
                try { sessionStorage.setItem('rf-flash', res.data.message); } catch (x) {}
                reloadTab('cobros');
                return true;
            });
        }
        return h;
    }

    // ── Gestión de cobranza ───────────────────────────────────────────────
    function gestionDialog(g) {
        var bal = cfg.amounts.balance;
        var box = document.createElement('div');
        box.className = 'rf-dlg';
        box.innerHTML =
            '<div class="rf-grid rf-grid--dlg">' +
            '<div class="sap-field rf-f"><label class="sap-label" for="rg-date">Fecha<span class="sap-label__req">*</span></label>' +
            '<input type="date" id="rg-date" name="activity_date" class="sap-input" max="' + today() + '" value="' + esc(g ? g.iso : today()) + '" data-title="Fecha de la gestión"><div class="rf-err" data-err="activity_date"></div></div>' +
            '<div class="sap-field rf-f"><label class="sap-label" for="rg-type">Tipo<span class="sap-label__req">*</span></label><select id="rg-type" name="type" class="sap-input"><option value="">Sin elegir</option>' +
            Object.keys(cfg.gestionTypes).map(function (k) { return '<option value="' + k + '"' + (g && g.type === k ? ' selected' : '') + '>' + esc(cfg.gestionTypes[k]) + '</option>'; }).join('') +
            '</select><div class="rf-err" data-err="type"></div></div>' +
            '<div class="sap-field rf-f rf-f--full"><label class="sap-label" for="rg-contact">Contacto</label><input type="text" id="rg-contact" name="contact" class="sap-input" maxlength="150" value="' + esc(g ? g.contact : '') + '" placeholder="Con quién se habló"><div class="rf-err" data-err="contact"></div></div>' +
            '<div class="sap-field rf-f rf-f--full"><label class="sap-label" for="rg-result">Resultado<span class="sap-label__req">*</span></label><textarea id="rg-result" name="result" class="sap-textarea" rows="2" maxlength="2000">' + esc(g ? g.result : '') + '</textarea><div class="rf-err" data-err="result"></div></div>' +
            '<div class="sap-field rf-f"><label class="sap-label" for="rg-pdate">Promesa de pago <span class="rf-opt">(opcional)</span></label><input type="date" id="rg-pdate" name="promise_date" class="sap-input" value="' + esc(g && g.promise_iso ? g.promise_iso : '') + '" data-title="Promesa de pago"><div class="rf-err" data-err="promise_date"></div></div>' +
            '<div class="sap-field rf-f"><label class="sap-label" for="rg-pamt">Monto prometido</label><input type="number" id="rg-pamt" name="promise_amount" class="sap-input rf-num-in" min="0.01" step="0.01" max="' + bal + '" value="' + (g && g.promise_amount != null ? g.promise_amount : '') + '"><div class="sap-help">Hasta el saldo (' + esc(money(bal)) + ')</div><div class="rf-err" data-err="promise_amount"></div></div>' +
            '</div>';
        clearOnEdit(box);
        var buttons = [{ id: 'cancel', label: 'Cancelar' }, { id: 'ok', label: g ? 'Guardar gestión' : 'Registrar gestión', primary: true, onClick: function () { return submit(); } }];
        if (g) buttons.unshift({ id: 'del', label: 'Eliminar', danger: true, left: true, onClick: function () {
            SAP.deleteDialog({ title: 'Eliminar gestión', lead: 'Se eliminará la gestión:', items: [{ t: g.date + ' · ' + g.type_label, s: g.result }], okLabel: 'Eliminar', help: 'Enter elimina · Esc cancela',
                onConfirm: function () { return SAP.fetchJson(cfg.urls.gestion.replace('__G__', g.id), { method: 'DELETE' }).then(function (r) { if (!r.ok) { say((r.data && r.data.message) || 'No se pudo eliminar.', 'bad'); return false; } reloadTab('cobranza'); return true; }); } });
            return false;
        } });
        SAP.dialog.open({ title: g ? 'Gestión de cobranza' : 'Registrar gestión de cobranza', content: box, width: 620, className: 'rf-dialog', buttons: buttons });
        setTimeout(function () { var t = box.querySelector('#rg-type'); if (t && t.__sapF4) t.__sapF4.button.focus(); else if (t) t.focus(); }, 30);
        function submit() {
            var e = {}, d = getDate(box.querySelector('[name="activity_date"]')), pd = getDate(box.querySelector('[name="promise_date"]'));
            var pa = box.querySelector('#rg-pamt').value;
            if (!d) e.activity_date = 'La fecha de la gestión es obligatoria (DD/MM/AAAA).';
            else if (d > today()) e.activity_date = 'La fecha de la gestión no puede ser futura.';
            if (!box.querySelector('#rg-type').value) e.type = 'Elige el tipo de gestión.';
            if (!box.querySelector('#rg-result').value.trim()) e.result = 'Anota el resultado de la gestión.';
            if (pd && d && pd < d) e.promise_date = 'La promesa de pago no puede ser anterior a la gestión.';
            if (pd && pa === '') e.promise_amount = 'Captura el monto prometido.';
            if (pa !== '' && !(parseFloat(pa) > 0)) e.promise_amount = 'El monto prometido debe ser mayor a 0.';
            else if (pa !== '' && parseFloat(pa) > bal + 0.009) e.promise_amount = 'El monto prometido no puede ser mayor al saldo (' + money(bal) + ').';
            if (Object.keys(e).length) { showErrors(box, e); return false; }
            var body = { activity_date: d, type: box.querySelector('#rg-type').value, contact: box.querySelector('#rg-contact').value.trim(), result: box.querySelector('#rg-result').value.trim(), promise_date: pd || null, promise_amount: pa === '' ? null : pa };
            return SAP.fetchJson(g ? cfg.urls.gestion.replace('__G__', g.id) : cfg.urls.gestiones, { method: g ? 'PUT' : 'POST', body: body }).then(function (res) {
                if (!res.ok) { showErrors(box, (res.data && res.data.errors) || { result: [(res.data && res.data.message) || 'No se pudo guardar.'] }); return false; }
                try { sessionStorage.setItem('rf-flash', res.data.message); } catch (x) {}
                reloadTab('cobranza');
                return true;
            });
        }
    }

    // ── Archivos: comprobantes y CFDI ─────────────────────────────────────
    function uploadProof() {
        var pays = cfg.payments || [];
        var lead = pays.length ? 'Se liga a la cuenta por cobrar. Para ligarlo a un cobro, elige el cobro:' : 'Se liga a la cuenta por cobrar ' + cfg.number + '.';
        var data = { attachable_type: 'receivable', attachable_id: cfg.id, kind: 'comprobante', payment_id: '' };
        var h = SAP.files.upload({
            title: 'Subir comprobante', url: cfg.urls.attach, lead: lead, help: 'PDF, JPG, PNG o XML · hasta 10 MB',
            data: data,   // se lee al enviar: payment_id cambia con el selector de cobro
            onDone: function () { try { sessionStorage.setItem('rf-flash', 'Comprobante subido.'); } catch (x) {} reloadTab('comprobantes'); }
        });
        if (pays.length && h && h.body) {
            var w = document.createElement('div');
            w.className = 'sap-field rf-f';
            w.innerHTML = '<label class="sap-label" for="rp-pay">Cobro ligado <span class="rf-opt">(opcional)</span></label><select id="rp-pay" class="sap-input"><option value="">Sin cobro</option>' +
                pays.map(function (p) { return '<option value="' + p.id + '">' + esc(p.number + ' · ' + p.date + ' · ' + money(p.amount)) + '</option>'; }).join('') + '</select>';
            var lp = h.body.querySelector('.sap-del__lead');
            if (lp && lp.parentNode) lp.parentNode.insertBefore(w, lp.nextSibling); else h.body.appendChild(w);
            w.querySelector('select').addEventListener('change', function (e) { data.payment_id = e.target.value; });
        }
    }
    function uploadCfdi(kind) {
        SAP.files.upload({
            title: kind === 'xml' ? 'Adjuntar XML del CFDI' : 'Adjuntar PDF de la factura', url: cfg.urls.cfdiFile,
            accept: kind === 'xml' ? '.xml' : '.pdf', exts: kind === 'xml' ? ['xml'] : ['pdf'],
            lead: kind === 'xml' ? 'Se lee el CFDI 4.0 y se llenan UUID, serie y folio, fecha, RFC, uso, método, forma de pago y total.' : 'Representación impresa (PDF) de la factura.',
            help: (kind === 'xml' ? 'XML timbrado' : 'PDF') + ' · hasta 10 MB',
            onDone: function (att, data) { try { sessionStorage.setItem('rf-flash', (data && data.message) || 'Archivo adjunto.'); } catch (x) {} reloadTab('factura'); }
        });
    }
    function saveCfdi() {
        var fm = document.getElementById('rfCfdi');
        if (!fm) return;
        var body = {}, e = {};
        ['uuid', 'series_folio', 'receiver_rfc', 'cfdi_use', 'payment_method', 'payment_form', 'total'].forEach(function (k) { body[k] = (fm.elements[k].value || '').trim(); });
        body.issue_date = getDate(fm.elements.issue_date);
        if (body.uuid && !/^[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{12}$/.test(body.uuid)) e.uuid = 'El UUID debe tener el formato XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX.';
        if (body.receiver_rfc && !/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/i.test(body.receiver_rfc)) e.receiver_rfc = 'El RFC receptor no tiene un formato válido (12 o 13 caracteres).';
        if (body.total !== '' && !(parseFloat(body.total) >= 0)) e.total = 'El total no puede ser negativo.';
        if (Object.keys(e).length) { showErrors(fm, e); say(firstError(e), 'bad'); return; }
        SAP.fetchJson(cfg.urls.cfdi, { method: 'POST', body: body }).then(function (res) {
            if (!res.ok) { var er = (res.data && res.data.errors) || {}; showErrors(fm, er); say(firstError(er) || (res.data && res.data.message) || 'No se guardó el CFDI.', 'bad'); return; }
            try { sessionStorage.setItem('rf-flash', res.data.message); } catch (x) {}
            reloadTab('factura');
        });
    }
    root.addEventListener('click', function (e) {
        var a = e.target.closest('[data-act]');
        if (!a) return;
        var k = a.getAttribute('data-act');
        if (k === 'pay') payDialog();
        if (k === 'cfdi-xml') uploadCfdi('xml');
        if (k === 'cfdi-pdf') uploadCfdi('pdf');
        if (k === 'cfdi-save') saveCfdi();
    });
    if (document.getElementById('rfCfdi')) clearOnEdit(document.getElementById('rfCfdi'));
    var cfdiTotal = document.getElementById('rf-cfdi-total');
    if (cfdiTotal) cfdiTotal.addEventListener('change', function () {
        var w = root.querySelector('[data-cfdi-warn]'), v = parseFloat(cfdiTotal.value);
        if (!w) return;
        if (v >= 0 && Math.abs(v - cfg.amounts.total) > 0.005) { w.hidden = false; w.querySelector('span').textContent = 'El total del CFDI (' + money(v) + ') no coincide con el de la cuenta por cobrar (' + money(cfg.amounts.total) + ').'; }
        else w.hidden = true;
    });

    // ── Tablas (x-sap.mini-table): abrir = vista previa / editar gestión; Ver y Eliminar en la barra ──
    var tableRows = {
        cobros: function (i) { var p = cfg.payments[i]; return p && p.proof; },
        comprobantes: function (i) { return cfg.attachments[i]; },
        'cfdi-files': function (i) { return cfg.cfdi.files[i]; }
    };
    function selIndex(sec) { var tr = sec.querySelector('tr.sap-mt__tr[aria-selected="true"]'); return tr ? +tr.getAttribute('data-ri') : -1; }
    $$('[data-sap-mt]').forEach(function (sec) {
        var id = sec.getAttribute('data-sap-mt');
        function openRow(i) {
            if (id === 'gestiones') { var g = cfg.activities[i]; if (g && cfg.canEdit) gestionDialog(g); return; }
            var row = tableRows[id] ? tableRows[id](i) : null;
            if (row) SAP.files.view(row);
            else if (id === 'cobros') say('Este cobro no tiene comprobante. Súbelo en Comprobantes y lígalo al cobro.', 'info');
        }
        sec.addEventListener('click', function (e) {
            var a = e.target.closest('.sap-mt__a');
            if (a) { e.preventDefault(); e.stopPropagation(); openRow(+a.closest('tr').getAttribute('data-ri')); return; }
            var d = e.target.closest('[data-mt="detail"]');
            if (d) { e.preventDefault(); e.stopPropagation(); var i = selIndex(sec); if (i < 0) say('Primero elige una fila', 'warn'); else openRow(i); }
        }, true);
        sec.addEventListener('dblclick', function (e) {
            var tr = e.target.closest('tr.sap-mt__tr');
            if (!tr) return;
            e.preventDefault(); e.stopPropagation();
            openRow(+tr.getAttribute('data-ri'));
        }, true);
        if ((id === 'comprobantes' || id === 'cfdi-files') && (tableRows[id](0))) {
            var bar = sec.querySelector('.sap-mt__bar');
            var view = document.createElement('button');
            view.type = 'button'; view.className = 'sap-mt__act rf-mt-btn'; view.textContent = 'Ver';
            view.addEventListener('click', function () { var i = selIndex(sec); if (i < 0) { say('Elige un archivo para verlo', 'warn'); return; } openRow(i); });
            bar.appendChild(view);
            if (cfg.canEdit) {
                var del = document.createElement('button');
                del.type = 'button'; del.className = 'sap-mt__act rf-mt-btn rf-mt-btn--danger'; del.textContent = 'Eliminar';
                del.addEventListener('click', function () {
                    var i = selIndex(sec), row = i >= 0 ? tableRows[id](i) : null;
                    if (!row) { say('Elige un archivo para eliminarlo', 'warn'); return; }
                    SAP.files.remove(row, { onDone: function () { try { sessionStorage.setItem('rf-flash', 'Archivo eliminado.'); } catch (x) {} reloadTab(id === 'comprobantes' ? 'comprobantes' : 'factura'); } });
                });
                bar.appendChild(del);
            }
        }
    });
    document.addEventListener('sap:minitable-action', function (e) {
        var ev = e.detail && e.detail.event;
        if (ev === 'pay') payDialog();
        if (ev === 'upload') uploadProof();
        if (ev === 'gestion') gestionDialog(null);
    });

    // ── Eliminar ──────────────────────────────────────────────────────────
    function askDelete() {
        if (cfg.isNew) return;
        SAP.fetchJson(cfg.urls.deps, { method: 'POST', body: { ids: [cfg.id] } }).then(function (res) {
            if (!res.ok) { say((res.data && res.data.message) || 'No se pudieron revisar las dependencias.', 'bad'); return; }
            var it = (res.data.items || [])[0];
            if (!it) return;
            SAP.deleteDialog({
                title: 'Eliminar cuenta por cobrar', lead: 'Se eliminará la cuenta por cobrar:',
                items: [{ t: it.number, s: it.customer + ' · ' + money(it.total) }], deps: it.deps,
                note: 'No se puede deshacer. Para conservar el historial, mejor cancela el documento.',
                help: 'Enter elimina · Esc cancela', okLabel: 'Eliminar',
                onConfirm: function () {
                    return SAP.fetchJson(cfg.urls.destroy, { method: 'DELETE' }).then(function (r) {
                        if (!r.ok) { say((r.data && r.data.message) || 'No se pudo eliminar.', 'bad'); return false; }
                        try { sessionStorage.setItem('rf-flash', r.data.message); } catch (x) {}
                        go(cfg.urls.index);
                        return true;
                    });
                }
            });
        });
    }

    // ── Barra SAP ─────────────────────────────────────────────────────────
    document.addEventListener('sap:action', function (e) {
        switch (e.detail && e.detail.id) {
            case 'save': save(); break;
            case 'cancel': go(cfg.isNew ? cfg.urls.index : cfg.urls.show); break;
            case 'pay': payDialog(); break;
            case 'remind': say('Enviar recordatorio de cobranza: próximamente', 'info'); break;
            case 'delete': askDelete(); break;
            case 'refresh': window.location.reload(); break;
            case 'print': window.print(); break;
        }
    });
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && editing && !document.querySelector('.sap-backdrop')) { e.preventDefault(); save(); }
    });

    // ?cobro=1 abre Registrar cobro (desde la hoja o el menú de la fila).
    if (/[?&]cobro=1\b/.test(window.location.search) && cfg.canPay) setTimeout(payDialog, 150);
})();
