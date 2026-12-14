/*
 * Cuentas por pagar v2 · Ficha (Crear / Ver / Editar) — porte de la ficha de Finanzas-payables.dc.html.
 *
 *  - Ver: Registrar pago (diálogo «Registrar pago · CXP-…», espejo de «Registrar cobro» de CxC: fecha, monto ≤ saldo,
 *    método de pago F4, cuenta / banco F4, referencia y comprobante), Cancelar documento (confirmación), Eliminar
 *    (window.SAP.payablesDelete.open de payables-delete.js), Actualizar, Imprimir.
 *  - Crear / Editar: cambios sin guardar, Deshacer / Rehacer, encabezado y «Saldo del documento» en vivo, AVANCE (Crear),
 *    validación con los mensajes de M.validate («No se guardó: …», «Ir al error →», «Siguiente error», contador rojo en
 *    la pestaña), aviso de total del CFDI distinto, Guardar (Ctrl+S), «Guardar y crear otra» (Ctrl+Shift+S),
 *    Cancelar (Esc, «¿Salir sin guardar?»), 409 del control optimista.
 */
(function () {
    'use strict';
    var C = window.PYF_CONFIG;
    if (!C || !window.SAP) return;
    var SAP = window.SAP;
    var root = document.getElementById('pyfRoot');
    if (!root) return;

    var MODE = C.mode, EDITING = MODE !== 'ver', CREATE = MODE === 'crear';
    var TAB_LABEL = { resumen: 'Resumen', factura: 'Factura del proveedor' };
    var UUID_RE = /^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/i;
    var RFC_RE = /^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/i;

    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function money(n) { return '$' + Number(n || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
    function num(t) { var x = String(t == null ? '' : t).replace(/[$,\s]/g, ''); return x === '' || isNaN(Number(x)) ? NaN : Number(x); }
    function dmy(iso) { return /^\d{4}-\d{2}-\d{2}$/.test(iso || '') ? iso.slice(8, 10) + '/' + iso.slice(5, 7) + '/' + iso.slice(0, 4) : '—'; }
    function addDays(iso, n) { var d = new Date(iso + 'T00:00:00'); d.setDate(d.getDate() + n); var p = function (x) { return (x < 10 ? '0' : '') + x; }; return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); }
    function showTab(key) { if (SAP.tabs && key) SAP.tabs.show(key); }
    function flash(msg, tone) { try { sessionStorage.setItem('pyf-flash', JSON.stringify({ msg: msg, tone: tone || 'ok' })); } catch (er) {} }
    function go(url) { if (SAP.dirty) SAP.dirty.set(false); window.location.href = url; }

    try {
        var fl = sessionStorage.getItem('pyf-flash');
        if (fl) {
            sessionStorage.removeItem('pyf-flash');
            fl = JSON.parse(fl);
            if (fl.other && CREATE) setTimeout(function () { showOk('«' + fl.other + '» se creó. Este es un formulario nuevo para la siguiente.', null); }, 0);
            if (fl.msg) status(fl.msg, fl.tone || 'ok', { timeout: 9000 });
        }
    } catch (er) {}

    // ==================================================================== Ver: acciones
    function openPay() {
        if (!C.id || !C.payUrl) { status('Guarda la cuenta por pagar para registrar pagos', 'warn'); return; }
        if (!C.open || !(C.balance > 0)) { status(C.number + (C.status === 'cancelada' ? ' está cancelada: no admite pagos' : ' no tiene saldo pendiente'), 'warn'); return; }
        payDialog();
    }
    function cancelDoc() {
        if (!C.cancelUrl || C.status === 'cancelada') return;
        if (C.hasPayments) { status('Primero desaplica los pagos de este documento.', 'bad'); return; }
        SAP.confirm({
            title: '¿Cancelar ' + C.number + '?',
            message: 'La cuenta por pagar queda cancelada (saldo en cero): sale de la antigüedad de saldos y del estado de cuenta del proveedor. Queda registrado en Auditoría.',
            cancelLabel: 'No cancelar', confirmLabel: 'Cancelar documento', danger: true
        }).then(function (ok) {
            if (!ok) return;
            SAP.fetchJson(C.cancelUrl, { method: 'POST', body: { _method: 'PATCH' } }).then(function (r) {
                if (!r.ok) { status((r.data && r.data.message) || 'No se pudo cancelar (' + r.status + ').', 'bad'); return; }
                flash(r.data.message, 'ok');
                go(C.showUrl);
            });
        });
    }
    function openDelete() {
        var api = SAP.payablesDelete;
        if (!api || !api.open) { status('Eliminar no está disponible todavía en esta pantalla.', 'warn'); return; }
        api.open({
            ids: [C.id],
            onDone: function (res) {
                if (!res) return;
                if (res.deleted && res.deleted.length) { flash(C.number + ' eliminada', 'ok'); go(C.indexUrl); }
                else { flash((res.message) || (C.number + ' cancelada'), 'ok'); go(C.showUrl); }
            }
        });
    }

    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('[data-pyf-act]');
        if (!a) return;
        e.preventDefault();
        if (a.getAttribute('data-pyf-act') === 'pay') openPay();
    });
    document.addEventListener('sap:action', function (e) {
        var id = e.detail.id;
        if (id === 'pay') { e.preventDefault(); openPay(); }
        else if (id === 'cancel-doc') { e.preventDefault(); cancelDoc(); }
        else if (id === 'delete') { e.preventDefault(); openDelete(); }
        else if (id === 'refresh') { e.preventDefault(); go(window.location.href); }
        else if (id === 'print') { e.preventDefault(); window.print(); }
        else if (id === 'save') { e.preventDefault(); if (EDITING) save(false); }
        else if (id === 'save-new') { e.preventDefault(); if (CREATE) save(true); }
        else if (id === 'cancel') { e.preventDefault(); if (EDITING) cancel(); }
        else if (id === 'undo') { e.preventDefault(); if (EDITING) undo(); }
        else if (id === 'redo') { e.preventDefault(); if (EDITING) redo(); }
    });

    // ---------- Registrar pago ----------
    function opts(list, ph) {
        return '<option value="">' + esc(ph) + '</option>' + list.map(function (o) { return '<option value="' + esc(o.id) + '">' + esc(o.label) + '</option>'; }).join('');
    }
    function payDialog() {
        var methods = C.methods || [], accounts = (C.accounts || []).map(function (a) { return { id: a, label: a }; });
        var sub = C.supplierName + ' · saldo ' + money(C.balance) + ' ' + C.currency + (C.daysOver > 0 && C.open ? ' · vencida hace ' + C.daysOver + ' días' : '');
        var f = function (fid, label, req, ctl, hint, full) {
            return '<div class="pyf-fld' + (full ? ' is-full' : '') + '" data-pfid="' + fid + '"><label class="pyf-fld__l" for="pay-' + fid + '">' + esc(label) +
                (req ? '<span class="pyf-req">&nbsp;*</span>' : '') + '</label>' + ctl + (hint ? '<span class="pyf-fld__hint">' + esc(hint) + '</span>' : '') +
                '<span class="pyf-fld__msg" role="alert" hidden></span></div>';
        };
        var html = '<form class="pyf-dlg" novalidate onsubmit="return false"><p class="pyf-dlg__sub">' + esc(sub) + '</p><div class="pyf-grid">' +
            f('payment_date', 'Fecha del pago', true, '<input id="pay-payment_date" name="payment_date" type="date" class="pyf-in" data-sap-date data-title="Fecha del pago" value="' + esc(C.today) + '">', 'DD/MM/AAAA · F4 abre el calendario') +
            f('amount', 'Monto (' + C.currency + ')', true, '<input id="pay-amount" name="amount" class="pyf-in pyf-mono" inputmode="decimal" autocomplete="off" value="' + Number(C.balance).toFixed(2) + '">', 'Mayor a 0 y hasta ' + money(C.balance)) +
            f('payment_method_id', 'Método de pago', methods.length > 0, '<select id="pay-payment_method_id" name="payment_method_id" class="pyf-in" data-f4 data-f4-block aria-label="Método de pago">' + opts(methods, methods.length ? 'Elige el método…' : 'Sin métodos en el catálogo') + '</select>') +
            f('account', 'Cuenta / banco', accounts.length > 0, '<select id="pay-account" name="account" class="pyf-in" data-f4 data-f4-block aria-label="Cuenta / banco">' + opts(accounts, accounts.length ? 'Elige la cuenta…' : 'Sin cuentas con datos bancarios') + '</select>') +
            f('reference', 'Referencia', false, '<input id="pay-reference" name="reference" class="pyf-in" maxlength="120" autocomplete="off" placeholder="Folio SPEI, número de cheque o autorización">', '', true) +
            f('proof', 'Comprobante', false, '<label class="pyf-file" data-pyf-drop><input id="pay-proof" name="proof" type="file" accept=".pdf,.jpg,.jpeg,.png,.xml"><span data-pyf-fname>Arrastra el archivo aquí o elige uno · PDF, JPG, PNG o XML · máx. 10 MB</span></label>', '', true) +
            '</div></form>';
        var h = SAP.dialog.open({
            title: 'Registrar pago · ' + C.number, content: html, width: '560px', hint: 'Esc cancela · Enter guarda',
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Guardar pago', primary: true, onClick: function (hd) { return submitPay(hd); } }
            ]
        });
        var body = h.body;
        if (SAP.date && SAP.date.enhanceIn) SAP.date.enhanceIn(body);
        if (SAP.f4 && SAP.f4.enhance) SAP.f4.enhance(body);
        if (methods.length === 1) { var ms = $('#pay-payment_method_id', body); ms.value = methods[0].id; }
        if (accounts.length === 1) { var as = $('#pay-account', body); as.value = accounts[0].id; }
        var file = $('#pay-proof', body), drop = $('[data-pyf-drop]', body);
        file.addEventListener('change', function () { $('[data-pyf-fname]', body).textContent = file.files[0] ? file.files[0].name : 'Sin archivo'; });
        ['dragover', 'dragenter'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
        ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function () { drop.classList.remove('is-over'); }); });
        drop.addEventListener('drop', function (e) {
            e.preventDefault();
            if (e.dataTransfer && e.dataTransfer.files.length) { try { file.files = e.dataTransfer.files; } catch (er) {} file.dispatchEvent(new Event('change')); }
        });
        body.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'file') { e.preventDefault(); h.buttons.ok.click(); } });
    }
    function payErrors(body, errs) {
        $$('[data-pfid]', body).forEach(function (w) {
            var m = errs[w.getAttribute('data-pfid')];
            w.classList.toggle('is-err', !!m);
            var el = $('.pyf-fld__msg', w); el.hidden = !m; el.textContent = m || '';
        });
    }
    function payCheck(body) {
        var e = {};
        var dp = $('#pay-payment_date', body);
        var dw = dp && dp.closest('[data-sap-dp]');
        var shown = dw ? ($('[data-dp-display]', dw) || {}).value : '';
        var iso = dp ? dp.value : '';
        if (!iso) e.payment_date = String(shown || '').trim() ? 'La fecha del pago: «' + String(shown).trim() + '» no tiene el formato DD/MM/AAAA.' : 'La fecha del pago es obligatoria.';
        else if (iso > C.today) e.payment_date = 'La fecha del pago no puede ser posterior a hoy (' + dmy(C.today) + ').';
        var raw = $('#pay-amount', body).value, m = num(raw), bal = Math.round((C.balance || 0) * 100) / 100;
        if (isNaN(m)) e.amount = String(raw || '').trim() ? 'Monto: «' + raw + '» no es un número.' : 'El monto es obligatorio.';
        else if (!(m > 0)) e.amount = 'El monto debe ser mayor a 0.';
        else if (m > bal + 0.001) e.amount = 'El monto no puede ser mayor al saldo (' + money(bal) + ').';
        if ((C.methods || []).length && !$('#pay-payment_method_id', body).value) e.payment_method_id = 'Elige el método de pago (F4).';
        if ((C.accounts || []).length && !$('#pay-account', body).value) e.account = 'Elige la cuenta o banco (F4).';
        var fl = $('#pay-proof', body).files[0];
        if (fl) {
            var ext = (fl.name.split('.').pop() || '').toLowerCase();
            if (['pdf', 'jpg', 'jpeg', 'png', 'xml'].indexOf(ext) < 0) e.proof = '«' + fl.name + '»: tipo no permitido. Usa PDF, JPG, PNG, XML.';
            else if (!(fl.size > 0)) e.proof = '«' + fl.name + '» está vacío.';
            else if (fl.size > 10 * 1024 * 1024) e.proof = '«' + fl.name + '» pesa ' + (fl.size / 1048576).toFixed(1) + ' MB: el máximo es 10 MB.';
        }
        return e;
    }
    function submitPay(h) {
        var body = h.body, errs = payCheck(body);
        payErrors(body, errs);
        var n = Object.keys(errs).length;
        if (n) { status('Revisa el pago: ' + n + ' campo(s) con error', 'bad'); return false; }
        var fd = new FormData($('form', body));
        fd.set('amount', String(num(fd.get('amount'))));
        status('Guardando pago…', 'info');
        return SAP.fetchJson(C.payUrl, { method: 'POST', body: fd }).then(function (r) {
            if (r.status === 422 && r.data && r.data.errors) {
                var e2 = {}; Object.keys(r.data.errors).forEach(function (k) { e2[k] = r.data.errors[k][0]; });
                payErrors(body, e2); status(r.data.message, 'bad'); return false;
            }
            if (!r.ok) { status((r.data && r.data.message) || 'No se pudo registrar el pago (' + r.status + ').', 'bad'); return false; }
            flash(r.data.message, 'ok');
            go(r.data.redirect);
            return true;
        });
    }

    if (!EDITING) return;

    // ==================================================================== Crear / Editar
    var form = document.getElementById('pyfForm');
    if (!form) return;
    var hist = [], fut = [], lastK = '', errors = [], errIdx = 0, saving = false, done = false;

    function fld(fid) { return form.querySelector('.pyf-fld[data-fid="' + fid + '"]'); }
    function ctl(fid) { var f = fld(fid); return f && (f.querySelector('input[data-dp-value]') || f.querySelector('select, input.pyf-in, textarea.pyf-in')); }
    function val(fid) { var i = ctl(fid); return i ? String(i.value == null ? '' : i.value) : ''; }
    function shown(fid) { var f = fld(fid); var d = f && f.querySelector('[data-dp-display]'); return d ? d.value.trim() : val(fid).trim(); }
    function optLabel(fid) { var s = ctl(fid); return s && s.tagName === 'SELECT' && s.selectedIndex >= 0 ? s.options[s.selectedIndex].textContent.trim() : ''; }
    function total() { var t = val('total').trim(); return t !== '' ? num(t) : num(val('subtotal')) + (num(val('tax_total')) || 0); }

    function snapshot() { var s = {}; $$('.pyf-fld', form).forEach(function (f) { var k = f.getAttribute('data-fid'); s[k] = val(k); }); return s; }
    function applySnap(s) {
        Object.keys(s).forEach(function (k) {
            var i = ctl(k); if (!i) return;
            if (i.hasAttribute('data-dp-value')) { var w = i.closest('[data-sap-dp]'); if (w && SAP.date.set) SAP.date.set(w, s[k], true); else i.value = s[k]; }
            else i.value = s[k];
        });
        refresh();
    }
    var initial = C.copyOf ? '' : JSON.stringify(snapshot());
    var current = snapshot();

    function changed(k) {
        var s = snapshot();
        if (JSON.stringify(s) === JSON.stringify(current)) return;
        if (k !== lastK || !hist.length) hist.push(current);
        fut = []; lastK = k; current = s;
        refresh();
        if (errors.length) validate(false);
    }
    function undo() { if (!hist.length) return; fut.push(current); current = hist.pop(); lastK = ''; applySnap(current); if (errors.length) validate(false); }
    function redo() { if (!fut.length) return; hist.push(current); current = fut.pop(); lastK = ''; applySnap(current); if (errors.length) validate(false); }
    function isDirty() { return !done && JSON.stringify(current) !== initial; }

    var dirtyChip = null;
    function refresh() {
        var dirty = isDirty();
        if (SAP.dirty) SAP.dirty.set(dirty);
        SAP.actions.setEnabled('undo', hist.length > 0);
        SAP.actions.setEnabled('redo', fut.length > 0);
        if (!dirtyChip) {
            var crumbs = $('.sap-actionbar__crumbs');
            if (crumbs) { dirtyChip = document.createElement('span'); dirtyChip.className = 'pyf-dirty'; dirtyChip.textContent = 'Cambios sin guardar'; crumbs.insertBefore(dirtyChip, crumbs.firstChild); }
        }
        if (dirtyChip) dirtyChip.hidden = !dirty;
        var sub = $('#pyfEditSub');
        if (sub) sub.textContent = dirty ? 'Cambios sin guardar · «Guardar» los aplica, «Cancelar» los descarta' : 'Sin cambios todavía · los campos están habilitados en todas las pestañas';
        header();
        progress();
    }

    function header() {
        var t = function (id, v) { var el = document.getElementById(id); if (el) el.textContent = v; };
        var tot = total() || 0, cur = val('currency') || 'MXN';
        var bal = C.status === 'cancelada' ? 0 : tot - (C.paid || 0);
        t('pyfHSup', val('supplier_id') ? optLabel('supplier_id') : '—');
        t('pyfH-total', money(tot) + ' ' + cur);
        t('pyfH-balance', money(bal));
        var iss = val('issue_date'), due = val('due_date'), cd = num(val('credit_days'));
        if (!due && iss) due = addDays(iss, isNaN(cd) ? 0 : Math.round(cd));
        t('pyfH-due', dmy(due) + (C.open && C.daysOver > 0 ? ' (vencida hace ' + C.daysOver + ' d)' : ''));
        t('pyfBal-total', money(tot) + ' ' + cur);
        var be = $('#pyfBal-balance'); if (be) { be.textContent = money(bal); be.style.color = bal > 0 ? '#b91c1c' : '#15803d'; }
        t('pyfBal-mxn', cur === 'USD' ? money(bal * (num(val('exchange_rate')) || 0)) : '—');
        // Aviso de total del CFDI distinto (Factura del proveedor).
        var ft = num(val('cfdi_total')), w = $('#pyfCfdiWarn');
        var bad = val('cfdi_total').trim() !== '' && !isNaN(ft) && Math.abs(ft - tot) > 0.005;
        if (w) { w.hidden = !bad; t('pyfCfdiWarnText', bad ? 'El total capturado del CFDI (' + money(ft) + ') no coincide con el de la cuenta por pagar (' + money(tot) + ').' : ''); }
        var tc = fld('exchange_rate'); if (tc) tc.style.opacity = cur === 'USD' ? '1' : '0.6';
    }

    // AVANCE (Crear): Proveedor y origen (proveedor) · Fechas e importes (emisión, moneda, subtotal).
    function progress() {
        if (!CREATE) return;
        var s0 = !!val('supplier_id'), s1 = !!val('issue_date') && !!val('currency') && val('subtotal').trim() !== '';
        var n = (s0 ? 1 : 0) + (s1 ? 1 : 0);
        var txt = $('#pyfProgText'); if (txt) txt.textContent = n + ' de 2';
        var right = $('#pyfProgRight'); if (right) { right.textContent = n === 2 ? 'Listo para guardar' : 'Faltan ' + (2 - n); right.classList.toggle('is-ok', n === 2); }
        var a = $('#pyfProgSeg0'), b = $('#pyfProgSeg1'); if (a) a.classList.toggle('is-done', s0); if (b) b.classList.toggle('is-done', s1);
    }

    // ---------- M.validate ----------
    function check() {
        var out = [], add = function (fid, msg) { out.push({ fid: fid, tab: fld(fid) ? fld(fid).getAttribute('data-tab') : 'resumen', msg: msg }); };
        var t = total(), cd = num(val('credit_days')), paid = C.paid || 0;
        if (!val('supplier_id')) add('supplier_id', 'Selecciona un proveedor.');
        else if (C.hasPayments && C.origSupplier && val('supplier_id') !== C.origSupplier) add('supplier_id', 'No se puede cambiar el proveedor con pagos aplicados.');
        if (val('supplier_invoice').length > 60) add('supplier_invoice', 'El folio de factura admite hasta 60 caracteres.');
        if (!val('issue_date')) add('issue_date', shown('issue_date') ? 'Fecha de emisión: «' + shown('issue_date') + '» no es una fecha válida DD/MM/AAAA.' : 'La fecha de emisión es obligatoria (DD/MM/AAAA).');
        if (val('credit_days').trim() !== '' && (isNaN(cd) || cd < 0 || cd > 3650 || cd % 1 !== 0)) add('credit_days', 'Los días de crédito deben ser un entero entre 0 y 3650.');
        if (!val('due_date') && shown('due_date')) add('due_date', 'Vencimiento: «' + shown('due_date') + '» no es una fecha válida DD/MM/AAAA.');
        else if (val('due_date') && val('issue_date') && val('due_date') < val('issue_date')) add('due_date', 'El vencimiento debe ser una fecha igual o posterior a la emisión.');
        if (C.hasPayments && C.origCurrency && val('currency') !== C.origCurrency) add('currency', 'No se puede cambiar la moneda de un documento con pagos aplicados.');
        if (val('currency') === 'USD' && !(num(val('exchange_rate')) > 0)) add('exchange_rate', 'Captura el tipo de cambio para operar en USD.');
        if (val('subtotal').trim() === '' || isNaN(num(val('subtotal'))) || num(val('subtotal')) < 0) add('subtotal', 'El subtotal es obligatorio y no puede ser negativo.');
        if (!(t > 0)) add('total', 'El total debe ser mayor a cero.');
        else if (t < paid) add('total', 'El total no puede ser menor a lo ya pagado (' + money(paid) + ').');
        if (!val('cfdi_date') && shown('cfdi_date')) add('cfdi_date', 'Fecha de emisión del CFDI: «' + shown('cfdi_date') + '» no es una fecha válida DD/MM/AAAA.');
        var u = val('cfdi_uuid').trim(); if (u && !UUID_RE.test(u)) add('cfdi_uuid', 'El folio fiscal (UUID) debe tener 36 caracteres: 8-4-4-4-12.');
        var rf = val('cfdi_rfc_emisor').trim(); if (rf && !RFC_RE.test(rf)) add('cfdi_rfc_emisor', 'RFC emisor: «' + rf + '» no tiene el formato de RFC (12 o 13 caracteres).');
        var ct = val('cfdi_total').trim(); if (ct !== '' && (isNaN(num(ct)) || num(ct) <= 0)) add('cfdi_total', 'El total del CFDI debe ser un número mayor a 0.');
        return out;
    }
    function paint(list) {
        errors = list;
        $$('.pyf-fld', form).forEach(function (f) {
            var fid = f.getAttribute('data-fid');
            var e = list.filter(function (x) { return x.fid === fid; })[0];
            f.classList.toggle('is-err', !!e);
            var m = f.querySelector('.pyf-fld__msg'); if (m) { m.hidden = !e; m.textContent = e ? e.msg : ''; }
            var c = f.querySelector('.pyf-in'); if (c) c.setAttribute('aria-invalid', e ? 'true' : 'false');
        });
        $$('.pyf-terr').forEach(function (b) { b.remove(); });
        var byTab = {};
        list.forEach(function (e) { byTab[e.tab] = (byTab[e.tab] || 0) + 1; });
        Object.keys(byTab).forEach(function (tab) {
            var btn = document.querySelector('[data-sap-tab="' + tab + '"]');
            if (btn) { var s = document.createElement('span'); s.className = 'pyf-terr'; s.setAttribute('role', 'img'); s.setAttribute('aria-label', byTab[tab] === 1 ? '1 error' : byTab[tab] + ' errores'); s.textContent = byTab[tab]; btn.appendChild(s); }
        });
        var box = $('#pyfErr');
        if (!list.length) { box.hidden = true; return; }
        var tabs = Object.keys(byTab).map(function (k) { return TAB_LABEL[k] || k; });
        var text = list.length === 1 ? 'No se guardó: 1 error en la pestaña ' + tabs[0] + ' — ' + list[0].msg : 'No se guardó: ' + list.length + ' errores en ' + tabs.join(' y ') + '. Guardar revisa todas las pestañas.';
        $('#pyfErrText').textContent = text;
        $('#pyfErrGo').hidden = false; $('#pyfErrNext').hidden = list.length < 2; $('#pyfErrReload').hidden = true;
        box.hidden = false;
        status(text, 'bad');
    }
    function validate(goFirst) { var list = check(); paint(list); if (goFirst && list.length) goTo(0); return !list.length; }
    function goTo(i) {
        var e = errors[i]; if (!e) return;
        errIdx = i; showTab(e.tab);
        var f = fld(e.fid); if (!f) return;
        setTimeout(function () {
            var c = f.querySelector('[data-dp-display], .sap-f4s__disp, .pyf-in');
            f.scrollIntoView({ block: 'center', behavior: 'smooth' });
            if (c) try { c.focus({ preventScroll: true }); } catch (er) { c.focus(); }
            f.classList.add('is-flash'); setTimeout(function () { f.classList.remove('is-flash'); }, 1600);
        }, 80);
    }
    $('#pyfErrGo').addEventListener('click', function () { goTo(errIdx); });
    $('#pyfErrNext').addEventListener('click', function () { goTo((errIdx + 1) % errors.length); });
    $('#pyfErrReload').addEventListener('click', function () { go(window.location.href); });

    // ---------- guardar ----------
    function payload() {
        var o = {};
        new FormData(form).forEach(function (v, k) { o[k] = v; });
        ['subtotal', 'tax_total', 'total', 'exchange_rate', 'cfdi_total'].forEach(function (k) { if (o[k] != null && String(o[k]).trim() !== '') o[k] = String(num(o[k])); });
        if (!CREATE) o._method = 'PUT';
        return o;
    }
    function save(another) {
        if (saving || done) return Promise.resolve(false);
        var bad = SAP.date && SAP.date.check ? SAP.date.check(form, false) : null;
        if (!validate(true) || bad) { status($('#pyfErrText').textContent || 'No se guardó', 'bad'); return Promise.resolve(false); }
        saving = true;
        SAP.actions.setEnabled('save', false);
        status('Guardando…', 'info');
        return SAP.fetchJson(C.saveUrl, { method: 'POST', body: payload() }).then(function (r) {
            saving = false;
            SAP.actions.setEnabled('save', true);
            if (r.status === 422 && r.data && r.data.errors) {
                var list = [];
                Object.keys(r.data.errors).forEach(function (k) { var f = fld(k); list.push({ fid: k, tab: f ? f.getAttribute('data-tab') : 'resumen', msg: r.data.errors[k][0] }); });
                paint(list); goTo(0);
                return false;
            }
            if (r.status === 409 || (r.status === 422 && r.data)) {
                $('#pyfErrText').textContent = r.data.message;
                $('#pyfErrGo').hidden = true; $('#pyfErrNext').hidden = true; $('#pyfErrReload').hidden = r.status !== 409;
                $('#pyfErr').hidden = false;
                status(r.data.message, 'bad');
                return false;
            }
            if (!r.ok) { status((r.data && r.data.message) || 'No se pudo guardar (' + r.status + ').', 'bad'); return false; }
            paint([]);
            done = true; if (SAP.dirty) SAP.dirty.set(false);
            var p = r.data.payable || {};
            if (!CREATE) { flash(r.data.message, 'ok'); window.location.href = r.data.redirect; return true; }
            if (another) {
                try { sessionStorage.setItem('pyf-flash', JSON.stringify({ other: p.number, msg: r.data.message + ' · formulario listo para otra', tone: 'ok' })); } catch (er) {}
                window.location.href = C.createUrl; return true;
            }
            if (dirtyChip) dirtyChip.hidden = true;
            showOk(r.data.message + ' · ' + SAP.util.hhmm(), r.data.redirect);
            $$('input, textarea, select, button', form).forEach(function (el) { if (el.type !== 'hidden') el.disabled = true; });
            ['save', 'save-new', 'undo', 'redo'].forEach(function (id) { SAP.actions.setEnabled(id, false); });
            status(r.data.message, 'ok');
            return true;
        });
    }
    function showOk(text, verUrl) {
        var box = $('#pyfOk'); if (!box) return;
        $('#pyfOkText').textContent = text;
        var ver = $('#pyfOkVer'), other = $('#pyfOkOther');
        if (verUrl) { ver.href = verUrl; ver.hidden = false; other.hidden = false; } else { ver.hidden = true; other.hidden = true; }
        box.hidden = false;
    }
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return save(false); });

    function leave() { done = true; go(CREATE ? C.indexUrl : C.showUrl); }
    function cancel() {
        if (!isDirty()) { leave(); return; }
        SAP.confirm({ title: '¿Salir sin guardar?', message: 'Se pierden los cambios de la cuenta por pagar.', cancelLabel: 'Seguir editando', confirmLabel: 'Salir sin guardar', danger: true })
            .then(function (ok) { if (ok) leave(); });
    }

    // Orden de compra elegida en Crear → su proveedor (si no hay uno elegido distinto).
    function onPoChange() {
        var po = val('purchase_order_id'), party = po && C.poParty ? C.poParty[po] : null;
        var s = ctl('supplier_id');
        if (party && s && !val('supplier_id')) s.value = String(party);
    }
    function onEvent(e) {
        var f = e.target.closest && e.target.closest('.pyf-fld'); if (!f) return;
        if (f.getAttribute('data-fid') === 'purchase_order_id' && e.type === 'change') onPoChange();
        changed(f.getAttribute('data-fid'));
    }
    form.addEventListener('input', onEvent);
    form.addEventListener('change', onEvent);
    form.addEventListener('sap:date-change', onEvent);

    document.addEventListener('keydown', function (e) {
        if (document.querySelector('.sap-backdrop')) return;
        if ((e.ctrlKey || e.metaKey) && e.shiftKey && (e.key === 'S' || e.key === 's')) {
            if (CREATE) { e.preventDefault(); e.stopPropagation(); save(true); }
        } else if (e.key === 'Escape' && !e.defaultPrevented) { e.preventDefault(); cancel(); }
    }, true);

    refresh();
    if (CREATE) showTab('resumen');
    if (CREATE && C.copyOf) status('Copia creada desde ' + C.copyOf + ': revisa y guarda', 'info');
    else if (CREATE && C.prefillNote) status(C.prefillNote, 'info');
    else status(CREATE ? 'Nueva cuenta por pagar: llena los campos obligatorios (*) y guarda' : 'Modo editar: cada cambio queda en el historial de ' + C.number, 'info');
})();
