/*
 * Cuentas por pagar v2 · Ficha (Crear / Ver / Editar) — porte de la ficha de Finanzas-payables.dc.html.
 *
 *  - Ver: Registrar pago (diálogo compartido SAP.payablesPayment de payables-payment.js: fecha, monto ≤ saldo,
 *    método de pago F4, cuenta / banco F4, referencia y comprobante con SAP.files.picker), Cancelar documento
 *    (confirmación), Eliminar (window.SAP.payablesDelete.open → SAP.deleteDialog), Actualizar, Imprimir.
 *  - Todos los modos: «Factura del proveedor» (tabla XML / PDF: FinanceAttachment cfdi_xml / cfdi_pdf; adjuntar con
 *    SAP.files.upload a payables-v2.cfdi.store, que llena los campos del CFDI desde el XML; Ver / Quitar con SAP.files;
 *    validación del total del XML) y «Archivos» (subir / ver / descargar / eliminar con SAP.files, kind otro). Subir y
 *    quitar solo con payables·edit (C.canFiles); sin él, las tablas son de consulta.
 *  - Crear / Editar: cambios sin guardar, Deshacer / Rehacer, encabezado y «Saldo del documento» en vivo, AVANCE (Crear),
 *    validación con los mensajes de M.validate («No se guardó: …», «Ir al error →», «Siguiente error», contador rojo en
 *    la pestaña), aviso de total del CFDI / XML distinto, Guardar (Ctrl+S), «Guardar y crear otra» (Ctrl+Shift+S),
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
    // Mismos patrones que CfdiXml::UUID_PATTERN / RFC_PATTERN (FinanceCfdi::rules).
    var UUID_RE = /^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/i;
    var RFC_RE = /^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/i;
    var PV = ['pv_uuid', 'pv_series_folio', 'pv_issue_date', 'pv_issuer_rfc', 'pv_total'];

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

    // ---------- Registrar pago: diálogo compartido con la Vista general (payables-payment.js) ----------
    function payDialog() {
        SAP.payablesPayment.open({
            url: C.payUrl, title: 'Registrar pago · ' + C.number,
            sub: C.supplierName + ' · saldo ' + money(C.balance) + ' ' + C.currency + (C.daysOver > 0 && C.open ? ' · vencida hace ' + C.daysOver + ' días' : ''),
            balance: C.balance, currency: C.currency, today: C.today, methods: C.methods || [], methodsUrl: C.methodsUrl || null, accounts: C.accounts || [],
            onDone: function (d) { flash(d.message, 'ok'); go(d.redirect); }
        });
    }

    // ==================================================================== Factura del proveedor y Archivos
    // Filas de FinanceAttachmentService::rows (PYF_CONFIG.cfRows / docRows). En Crear no hay documento: tablas vacías.
    var FILES = { cf: (C.cfRows || []).slice(), docs: (C.docRows || []).slice() };
    var picked = { cf: null, docs: null };
    var liveTotal = function () { return Number(C.total) || 0; };
    var fillCfdi = function (v) {
        // Ver: los campos son de solo lectura (sin name); se actualiza lo que se ve.
        PV.forEach(function (k) {
            if (v[k] === undefined) return;
            var i = document.getElementById('fld-' + k); if (!i) return;
            i.value = k === 'pv_issue_date' ? (v[k] ? dmy(v[k]) : '') : (v[k] == null ? '' : v[k]);
        });
        cfdiWarn();
    };
    var XML_TOL = 0.01; // CfdiXml::TOLERANCE

    function pvTotal() { var i = document.getElementById('fld-' + 'pv_total'); return i ? String(i.value || '').trim() : ''; }
    function lastXml() { for (var i = FILES.cf.length - 1; i >= 0; i--) { if (FILES.cf[i].kind === 'cfdi_xml' && FILES.cf[i].cfdi_total != null) return FILES.cf[i]; } return null; }
    /** Aviso del diseño: total del XML distinto (CfdiXml::totalWarning) y total capturado distinto (cfdiMismatch). */
    function cfdiWarn() {
        var tot = liveTotal(), x = lastXml(), out = [], xmlMsg = '';
        if (x && Math.abs(Number(x.cfdi_total) - tot) > XML_TOL + 1e-9) {
            xmlMsg = 'El total del XML (' + money(x.cfdi_total) + ') no coincide con el total de la cuenta por pagar (' + money(tot) + '): diferencia ' + money(Math.abs(Number(x.cfdi_total) - tot)) + '.';
            out.push(xmlMsg);
        }
        var raw = pvTotal(), ft = num(raw);
        if (raw !== '' && !isNaN(ft) && Math.abs(ft - tot) > 0.005) out.push('El total capturado del CFDI (' + money(ft) + ') no coincide con el de la cuenta por pagar (' + money(tot) + ').');
        var w = document.getElementById('pyfCfdiWarn'), wt = document.getElementById('pyfCfdiWarnText');
        if (w) { w.hidden = !out.length; if (wt) wt.textContent = out.join(' '); }
        var note = $('[data-pyf-files="cf"] [data-pyf-xmlnote]');
        if (note) { note.hidden = !xmlMsg; note.textContent = xmlMsg ? '⚠ ' + out.join(' ') : ''; }
        renderFiles('cf');
    }

    function badge(tab, n) {
        var b = document.querySelector('[data-sap-tab="' + tab + '"] [data-sap-tab-badge]');
        if (!b) return;
        b.hidden = !n; b.setAttribute('data-type', 'count'); b.textContent = n ? String(n) : '';
    }
    function pill(text, tone) {
        var t = { ok: ['#15803d', '#e6f4ea'], bad: ['#b91c1c', '#fde8e8'] }[tone];
        return '<span class="pyf-pill" style="color: ' + t[0] + '; background: ' + t[1] + ';">' + esc(text) + '</span>';
    }
    function renderFiles(key) {
        var sec = $('[data-pyf-files="' + key + '"]'); if (!sec) return;
        var list = FILES[key], tb = $('[data-pyf-rows]', sec), tot = liveTotal();
        if (picked[key] && !list.some(function (r) { return r.id === picked[key]; })) picked[key] = null;
        tb.innerHTML = list.map(function (r) {
            var name = '<button type="button" class="pyf-fname" data-pyf-open tabindex="-1">' + esc(r.name) + '</button>' + (r.payment ? ' <span class="pyf-fld__hint">· pago ' + esc(r.payment) + '</span>' : '');
            var cells = key === 'cf'
                ? [name, esc(r.type), r.cfdi_total != null ? money(r.cfdi_total) : '', r.cfdi_total != null ? (Math.abs(Number(r.cfdi_total) - tot) > XML_TOL + 1e-9 ? pill('No coincide', 'bad') : pill('Coincide', 'ok')) : '—', esc(r.date || ''), esc(r.by || '—'), esc(r.size)]
                : [name, esc(r.type), esc(r.date || ''), esc(r.by || '—'), esc(r.size)];
            var right = key === 'cf' ? [2, 6] : [4];
            return '<tr data-id="' + r.id + '" tabindex="0" aria-selected="' + (picked[key] === r.id) + '">' + cells.map(function (c, i) { return '<td' + (right.indexOf(i) >= 0 ? ' class="is-r"' : '') + '>' + c + '</td>'; }).join('') + '</tr>';
        }).join('');
        $('.pyf-tbl-wrap', sec).hidden = !list.length;
        $('[data-pyf-empty]', sec).hidden = !!list.length;
        badge(key === 'cf' ? 'factura' : 'archivos', list.length);
    }
    function rowOf(key, id) { return FILES[key].filter(function (r) { return r.id === id; })[0] || null; }
    function chosen(key) {
        var r = picked[key] ? rowOf(key, picked[key]) : (FILES[key].length === 1 ? FILES[key][0] : null);
        if (!r) status(key === 'cf' ? 'Primero elige un archivo' : 'Primero elige un documento', 'warn');
        return r;
    }
    function fileAdd(key) {
        if (!C.canFiles) return;
        if (key === 'cf') {
            if (!C.cfdiUrl) return;
            SAP.files.upload({
                title: 'Adjuntar XML / PDF de la factura', lead: 'El XML llena los datos del CFDI y valida su total contra la cuenta por pagar',
                url: C.cfdiUrl, data: {}, accept: '.xml,.pdf', help: 'XML timbrado o PDF · máx. 10 MB', okLabel: 'Adjuntar',
                onDone: function (att, res) {
                    FILES.cf = (res && res.rows) || FILES.cf.concat([att]);
                    picked.cf = att ? att.id : null;
                    if (res && res.cfdi && att && att.kind === 'cfdi_xml') fillCfdi(res.cfdi); else cfdiWarn();
                    if (res && res.message) setTimeout(function () { status(res.message, res.tone || 'ok'); }, 0);
                }
            });
            return;
        }
        SAP.files.upload({
            title: 'Subir documento', lead: (C.number || 'Cuenta por pagar') + ' · PDF, JPG, PNG, XML o XLSX · máx. 10 MB',
            url: C.filesUrl, data: { attachable_type: 'payable', attachable_id: C.id, kind: 'otro' },
            accept: '.pdf,.jpg,.jpeg,.png,.xml,.xlsx', help: 'PDF, JPG, PNG, XML o XLSX · máx. 10 MB', okLabel: 'Subir',
            onDone: function (att) {
                if (!att) return;
                FILES.docs.push(att); picked.docs = att.id; renderFiles('docs');
                setTimeout(function () { status('Documento subido: ' + att.name, 'ok'); }, 0);
            }
        });
    }
    function fileRemove(key, r) {
        if (!C.canFiles || !r) return;
        SAP.files.remove(r, {
            title: key === 'cf' ? '¿Quitar el archivo de la factura?' : '¿Eliminar el documento?',
            onDone: function () {
                FILES[key] = FILES[key].filter(function (x) { return x.id !== r.id; });
                if (key === 'cf') cfdiWarn(); else renderFiles(key);
                status((key === 'cf' ? 'Archivo quitado: ' : 'Documento eliminado: ') + r.name + (key === 'cf' ? ' · los datos capturados del CFDI se conservan' : ''), 'ok');
            }
        });
    }
    $$('[data-pyf-files]').forEach(function (sec) {
        var key = sec.getAttribute('data-pyf-files');
        sec.addEventListener('click', function (e) {
            var tool = e.target.closest('[data-pyf-ftool]');
            if (tool) {
                e.preventDefault();
                if (tool.disabled) return;
                var k = tool.getAttribute('data-pyf-ftool'), r;
                if (k === 'add') fileAdd(key);
                else if (k === 'view') { r = chosen(key); if (r) SAP.files.view(r); }
                else if (k === 'download') { r = chosen(key); if (r) { window.location.href = r.download_url; status('Descargando: ' + r.name, 'info'); } }
                else if (k === 'remove') { r = chosen(key); if (r) fileRemove(key, r); }
                return;
            }
            var tr = e.target.closest('tr[data-id]'); if (!tr) return;
            picked[key] = +tr.getAttribute('data-id');
            $('tr[data-id]', sec).forEach(function (x) { x.setAttribute('aria-selected', String(x === tr)); });
            if (e.target.closest('[data-pyf-open]')) SAP.files.view(rowOf(key, picked[key]));
        });
        sec.addEventListener('dblclick', function (e) { var tr = e.target.closest('tr[data-id]'); if (tr) SAP.files.view(rowOf(key, +tr.getAttribute('data-id'))); });
        sec.addEventListener('keydown', function (e) {
            var tr = e.target.closest && e.target.closest('tr[data-id]'); if (!tr) return;
            var r = rowOf(key, +tr.getAttribute('data-id'));
            if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); picked[key] = r.id; SAP.files.view(r); }
            else if (e.key === 'Delete' && C.canFiles) { e.preventDefault(); e.stopPropagation(); fileRemove(key, r); }
            else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); var n = e.key === 'ArrowDown' ? tr.nextElementSibling : tr.previousElementSibling; if (n) { n.focus(); n.click(); } }
        });
    });
    // «Próximamente» de la pestaña Programación de pago: insignia compartida .sap-soon.
    $$('[data-sap-tab-badge][data-type="soon"]').forEach(function (b) { b.classList.add('sap-soon'); });
    renderFiles('docs');
    cfdiWarn();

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
        // Aviso de total del XML / del CFDI capturado distinto (Factura del proveedor) y validación de la tabla XML / PDF.
        cfdiWarn();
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
        var u = val('pv_uuid').trim(); if (u && !UUID_RE.test(u)) add('pv_uuid', 'El folio fiscal (UUID) debe tener 36 caracteres: 8-4-4-4-12.');
        if (val('pv_series_folio').length > 60) add('pv_series_folio', 'La serie y folio admiten hasta 60 caracteres.');
        if (!val('pv_issue_date') && shown('pv_issue_date')) add('pv_issue_date', 'Fecha de emisión del CFDI: «' + shown('pv_issue_date') + '» no es una fecha válida DD/MM/AAAA.');
        var rf = val('pv_issuer_rfc').trim(); if (rf && !RFC_RE.test(rf)) add('pv_issuer_rfc', 'RFC emisor: «' + rf + '» no tiene el formato de RFC (12 o 13 caracteres).');
        var ct = val('pv_total').trim(); if (ct !== '' && (isNaN(num(ct)) || num(ct) <= 0 || num(ct) > 99999999)) add('pv_total', 'El total del CFDI debe ser un número mayor a 0.');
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
        ['subtotal', 'tax_total', 'total', 'exchange_rate', 'pv_total'].forEach(function (k) { if (o[k] != null && String(o[k]).trim() !== '') o[k] = String(num(o[k])); });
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

    // El XML adjunto llena los campos del CFDI en el formulario (como cambio deshacible).
    liveTotal = function () { return total() || 0; };
    fillCfdi = function (v) {
        PV.forEach(function (k) {
            if (v[k] === undefined) return;
            var i = ctl(k); if (!i) return;
            var x = v[k] == null ? '' : String(v[k]);
            if (i.hasAttribute('data-dp-value')) { var w = i.closest('[data-sap-dp]'); if (w && SAP.date.set) SAP.date.set(w, x, true); else i.value = x; }
            else i.value = x;
        });
        changed('pv-xml');
    };

    refresh();
    if (CREATE) showTab('resumen');
    if (CREATE && C.copyOf) status('Copia creada desde ' + C.copyOf + ': revisa y guarda', 'info');
    else if (CREATE && C.prefillNote) status(C.prefillNote, 'info');
    else status(CREATE ? 'Nueva cuenta por pagar: llena los campos obligatorios (*) y guarda' : 'Modo editar: cada cambio queda en el historial de ' + C.number, 'info');
})();
