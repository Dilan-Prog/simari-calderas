/*
 * Pagos v2 · Ficha (Crear / Ver) — Finanzas-payments.dc.html. Config en window.PMF_CONFIG (ficha/show.blade.php).
 * Crear: Tipo cambia Cliente ↔ Proveedor y el eyebrow; Moneda USD habilita el tipo de cambio; «Distribuir
 * automáticamente» (FIFO) o montos por documento en «Aplicación» (documentos abiertos de la contraparte, se piden al
 * elegirla); comprobante con SAP.files.picker. Guardar (Ctrl+S) manda todo con FormData; los errores del servidor
 * (M.validate) se pintan junto a cada campo y en la franja roja con «Ir al error».
 * Ver: Aplicar montos / Distribuir FIFO / Desaplicar, Conciliar / Quitar conciliación, Cancelar pago, Eliminar
 * (SAP.paymentsDelete) y Comprobante (SAP.files.upload / view / remove con attachable payment). Arranca con
 * DOMContentLoaded: los scripts de la página cargan después de la capa SAP.
 */
(function () {
    'use strict';

    function boot() {
        var C = window.PMF_CONFIG;
        var root = document.getElementById('pmfRoot');
        var form = document.getElementById('pmfForm');
        if (!C || !root || !form || !window.SAP) return;
        var SAP = window.SAP;
        var $ = function (s, c) { return (c || root).querySelector(s); };
        var $$ = function (s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); };
        var money = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        function fmt$(n) { return '$' + money.format(+n || 0); }
        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function say(m, t) { if (SAP.status) SAP.status(m, t || 'info'); }
        function go(url) { if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }
        function fld(id) { return document.getElementById('fld-' + id); }
        function num(v) { v = String(v == null ? '' : v).replace(/[$,\s]/g, ''); return v === '' ? NaN : Number(v); }

        // ── Crear ──────────────────────────────────────────────────────────
        if (C.mode === 'crear') {
            var dirSel = fld('direction'), cur = fld('currency'), rate = fld('exchange_rate'), fifo = fld('fifo'), amount = fld('amount');
            var picker = SAP.files && SAP.files.picker ? SAP.files.picker({ accept: '.jpg,.jpeg,.png,.webp,.pdf', exts: ['jpg', 'jpeg', 'png', 'webp', 'pdf'], help: 'JPG, PNG, WEBP o PDF · máx. 5 MB' }) : null;
            if (picker) document.getElementById('pmfProofPicker').appendChild(picker.el);
            var docs = [];
            // El <option> del tipo trae data-base = in|out (tipos creados en la lupa: Anticipo, Devolución…).
            var dir = function () {
                var o = dirSel.options[dirSel.selectedIndex];
                var b = (o && o.getAttribute('data-base')) || dirSel.value;
                return b === 'out' ? 'out' : 'in';
            };
            var partySel = function () { return fld(dir() === 'in' ? 'customer_id' : 'supplier_id'); };

            var syncDir = function () {
                var d = dir();
                $$('[data-pmf-party]').forEach(function (b) { b.hidden = b.getAttribute('data-pmf-party') !== d; });
                document.getElementById('pmfEyebrow').textContent = (d === 'in' ? 'COBRO DE CLIENTE' : 'PAGO A PROVEEDOR') + ' · FIN4 · APLICACIÓN Y CONCILIACIÓN';
                document.getElementById('pmfPartyL').textContent = d === 'in' ? 'Cliente' : 'Proveedor';
                loadDocs();
            };
            var syncCur = function () {
                var usd = cur.value === 'USD';
                rate.disabled = !usd;
                if (!usd) rate.value = '';
                rate.closest('.pyf-fld').classList.toggle('is-off', !usd);
                syncHead();
            };
            var syncFifo = function () {
                document.getElementById('pmfFifoText').textContent = fifo.checked
                    ? 'Sí: FIFO, primero el vencimiento más antiguo, al guardar'
                    : 'No: capturo los montos en «Aplicación»';
                $$('.pmf-alloc').forEach(function (i) { i.disabled = fifo.checked; });
            };
            var syncHead = function () {
                var a = num(amount.value);
                var sel = partySel();
                var opt = sel && sel.options[sel.selectedIndex];
                document.getElementById('pmfParty').textContent = opt && sel.value ? opt.text : '—';
                document.getElementById('pmfH-amount').textContent = fmt$(isNaN(a) ? 0 : a) + ' ' + cur.value;
                document.getElementById('pmfH-unapplied').textContent = fmt$(isNaN(a) ? 0 : a);
                var d = fld('payment_date').value;
                document.getElementById('pmfH-date').textContent = /^\d{4}-\d{2}-\d{2}$/.test(d) ? d.split('-').reverse().join('/') : '—';
                var side = document.getElementById('pmfSide-amount'); if (side) side.textContent = fmt$(isNaN(a) ? 0 : a) + ' ' + cur.value;
                var un = document.getElementById('pmfSide-unapplied'); if (un) un.textContent = fmt$(isNaN(a) ? 0 : a);
                var mx = document.getElementById('pmfSide-mxn'); if (mx) { var r = cur.value === 'USD' ? num(rate.value) : 1; mx.textContent = isNaN(a) || isNaN(r) ? '—' : fmt$(a * r); }
            };

            var loadSeq = 0;
            function loadDocs() {
                var sel = partySel(), body = document.getElementById('pmfOpenBody');
                var opt = sel && sel.options[sel.selectedIndex];
                document.getElementById('pmfOpenParty').textContent = opt && sel.value ? opt.text : 'la contraparte';
                syncHead();
                if (!sel || !sel.value) {
                    docs = [];
                    body.innerHTML = '<tr><td colspan="5" class="pyf-empty">Elige ' + (dir() === 'in' ? 'el cliente' : 'el proveedor') + ' en Resumen para ver sus documentos abiertos.</td></tr>';
                    return;
                }
                var seq = ++loadSeq;
                body.innerHTML = '<tr><td colspan="5" class="pyf-empty">Cargando documentos abiertos…</td></tr>';
                SAP.fetchJson(C.openDocsUrl + '?direction=' + dir() + '&party=' + encodeURIComponent(sel.value)).then(function (res) {
                    if (seq !== loadSeq) return;
                    docs = (res.ok && res.data && res.data.docs) || [];
                    if (!docs.length) { body.innerHTML = '<tr><td colspan="5" class="pyf-empty">Sin documentos abiertos: el pago queda «Pendiente» (sin aplicar).</td></tr>'; return; }
                    body.innerHTML = docs.map(function (d) {
                        return '<tr' + (d.late ? ' class="pmf-late"' : '') + '><td class="pyf-mono">' + (d.url ? '<a class="pyf-lnk" href="' + esc(d.url) + '" target="_blank" rel="noopener">' + esc(d.number) + '</a>' : esc(d.number)) + '</td>' +
                            '<td>' + esc(d.due) + (d.late ? ' <span class="pmf-overdue">vencido ' + d.days_overdue + ' d</span>' : '') + '</td><td>' + esc(d.currency) + '</td>' +
                            '<td class="is-r">' + fmt$(d.balance) + '</td>' +
                            '<td class="is-r"><input class="pyf-in pyf-mono pmf-alloc" type="text" inputmode="decimal" name="alloc[' + d.id + ']" data-balance="' + d.balance + '" data-doc="' + d.id + '" placeholder="0.00" aria-label="Aplicar a ' + esc(d.number) + '"></td></tr>';
                    }).join('');
                    if (C.prefillDoc) {
                        var inp = body.querySelector('[data-doc="' + C.prefillDoc + '"]');
                        var doc = docs.filter(function (x) { return String(x.id) === String(C.prefillDoc); })[0];
                        if (inp && doc) {
                            fifo.checked = false;
                            inp.value = doc.balance.toFixed(2);
                            if (!amount.value) { amount.value = doc.balance.toFixed(2); if (doc.currency !== cur.value) { cur.value = doc.currency; cur.dispatchEvent(new Event('change')); } }
                            say('Registrar pago de ' + doc.number + ': monto y aplicación con su saldo (' + fmt$(doc.balance) + ' ' + doc.currency + ')', 'info');
                        }
                        C.prefillDoc = null;
                    }
                    syncFifo();
                });
            }

            dirSel.addEventListener('change', syncDir);
            fld('customer_id').addEventListener('change', loadDocs);
            fld('supplier_id').addEventListener('change', loadDocs);
            cur.addEventListener('change', syncCur);
            fifo.addEventListener('change', syncFifo);
            [amount, rate, fld('payment_date')].forEach(function (i) { i.addEventListener('input', syncHead); i.addEventListener('change', syncHead); });
            syncCur(); syncFifo();
            if (partySel().value) loadDocs(); else syncHead();

            var errOrder = [];
            function clearErrors() {
                $$('.pyf-fld__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
                $$('.pyf-fld.is-err').forEach(function (f) { f.classList.remove('is-err'); });
                document.getElementById('pmfErr').hidden = true;
                errOrder = [];
            }
            function showErrors(errors, message) {
                var map = { alloc: 'aplicacion', proof: 'comprobante' };
                Object.keys(errors || {}).forEach(function (k) {
                    var text = errors[k][0];
                    var box = document.getElementById('msg-' + k);
                    if (box) { box.textContent = text; box.hidden = false; var f = box.closest('.pyf-fld'); if (f) f.classList.add('is-err'); }
                    errOrder.push({ key: k, tab: map[k] || 'resumen', text: text });
                });
                if (errors && errors.alloc) { var ob = document.getElementById('pmfOpenMeta'); ob.textContent = errors.alloc[0]; ob.classList.add('pmf-err'); }
                document.getElementById('pmfErrText').textContent = message + (errOrder.length ? ' · ' + errOrder[0].text : '');
                document.getElementById('pmfErr').hidden = false;
                say(message, 'bad');
            }
            document.getElementById('pmfErrGo').addEventListener('click', function () {
                var e = errOrder[0];
                if (!e) return;
                if (SAP.tabs && SAP.tabs.show) SAP.tabs.show(e.tab);
                var i = fld(e.key) || document.getElementById('pmfOpenBody');
                if (i && i.focus) setTimeout(function () { i.focus(); }, 30);
            });

            var saving = false;
            function save() {
                if (saving) return;
                clearErrors();
                var fd = new FormData(form);
                if (!fifo.checked) fd.delete('fifo');
                fd.delete(dir() === 'in' ? 'supplier_id' : 'customer_id');
                var f = picker && picker.file();
                if (f) fd.append('proof', f);
                saving = true;
                say('Registrando el pago…', 'info');
                SAP.fetchJson(C.storeUrl, { method: 'POST', body: fd }).then(function (res) {
                    saving = false;
                    var d = res.data || {};
                    if (!res.ok) { showErrors(d.errors || {}, d.message || 'No se pudo registrar el pago.'); return; }
                    say(d.message, 'ok');
                    if (SAP.dirty && SAP.dirty.clear) SAP.dirty.clear();
                    go(d.redirect);
                }, function () { saving = false; say('No se pudo registrar el pago: revisa la conexión.', 'bad'); });
            }
            document.addEventListener('sap:action', function (e) {
                var id = e.detail && e.detail.id;
                if (id === 'save') { e.preventDefault && e.preventDefault(); save(); }
            });
            return;
        }

        // ── Ver ────────────────────────────────────────────────────────────
        function post(url, method, body, busy) {
            say(busy, 'info');
            return SAP.fetchJson(url, { method: method, body: body || {} }).then(function (res) {
                var d = res.data || {};
                if (!res.ok) { say(d.message || 'No se pudo completar la acción.', 'bad'); return; }
                say(d.message, 'ok');
                go(d.redirect || window.location.href);
            });
        }
        function applyAmounts() {
            var alloc = {}, n = 0, bad = null;
            $$('.pmf-alloc').forEach(function (i) {
                var v = String(i.value || '').trim();
                if (v === '') return;
                var x = num(v);
                if (isNaN(x) || x < 0) { bad = bad || i; return; }
                if (x > +i.getAttribute('data-balance') + 0.001) { bad = bad || i; return; }
                if (x > 0) { alloc[i.name.replace(/^alloc\[|\]$/g, '')] = x.toFixed(2); n++; }
            });
            if (bad) { bad.focus(); say('Revisa el monto: debe ser un número positivo y no mayor al saldo del documento.', 'bad'); return; }
            if (!n) { say('Captura al menos un monto a aplicar.', 'warn'); return; }
            post(C.applyUrl, 'POST', { alloc: alloc }, 'Aplicando…');
        }
        function cancelPay() {
            SAP.confirm({
                title: 'Cancelar el pago ' + C.number,
                message: 'Se desaplica de sus documentos, que recuperan su saldo' + (C.status === 'conciliado' ? ' (primero se quita la conciliación)' : '') + '. Conserva su folio, su comprobante y su historial; la cancelación no se revierte.',
                confirmLabel: 'Cancelar pago', danger: true
            }).then(function (yes) {
                if (!yes) return;
                SAP.fetchJson(C.bulkUrl, { method: 'POST', body: { action: 'cancelar', ids: [C.id] } }).then(function (res) {
                    var d = res.data || {};
                    if (!res.ok || !(d.done && d.done.length)) { say((d.skipped && d.skipped[0] && d.skipped[0].reason) || d.message || 'No se pudo cancelar.', 'bad'); return; }
                    say(d.message, 'ok');
                    go(C.showUrl);
                });
            });
        }
        function askDelete() {
            if (!SAP.paymentsDelete) { say('El diálogo de eliminar no está disponible.', 'bad'); return; }
            SAP.paymentsDelete.open({ ids: [C.id], onDone: function (r) { go(r.deleted && r.deleted.length ? C.indexUrl : C.showUrl); } });
        }

        root.addEventListener('click', function (e) {
            var u = e.target.closest('[data-pmf-unapply]');
            if (u && !u.disabled) {
                SAP.confirm({ title: 'Desaplicar ' + u.getAttribute('data-doc'), message: 'Se quita la aplicación: el documento recupera su saldo y el monto vuelve a quedar sin aplicar en el pago.', confirmLabel: 'Desaplicar' })
                    .then(function (yes) { if (yes) post(u.getAttribute('data-pmf-unapply'), 'DELETE', {}, 'Desaplicando…'); });
                return;
            }
            var b = e.target.closest('[data-pmf-act]');
            if (!b || b.disabled) return;
            switch (b.getAttribute('data-pmf-act')) {
                case 'apply': applyAmounts(); break;
                case 'fifo': post(C.applyUrl, 'POST', { fifo: 1 }, 'Distribuyendo FIFO…'); break;
                case 'reconcile': post(C.reconcileUrl, 'PATCH', {}, 'Conciliando…'); break;
                case 'unreconcile': post(C.unreconcileUrl, 'PATCH', {}, 'Quitando la conciliación…'); break;
                case 'upload': upload(); break;
            }
        });

        // Comprobante: archivos compartidos de Finanzas (attachable payment).
        var files = (C.files || []).slice();
        function drawFiles() {
            var body = document.getElementById('pmfFilesBody');
            if (!body) return;
            $$('tr[data-file]', body).forEach(function (tr) { tr.remove(); });
            body.insertAdjacentHTML('beforeend', files.map(function (f, i) {
                return '<tr data-file="' + i + '"><td><a href="#" class="pyf-lnk" data-file-view="' + i + '">' + esc(f.name) + '</a></td><td>' + esc(f.source || 'Pago') + '</td><td>' + esc(f.type) + '</td><td>' + esc(f.date || '') + '</td><td>' + esc(f.by) + '</td><td class="is-r">' + esc(f.size) + '</td>' +
                    '<td class="is-r"><a class="pyf-act" href="' + esc(f.download_url) + '">Descargar</a>' + (f.can_delete ? ' <button type="button" class="pyf-act" data-file-rm="' + i + '">Quitar</button>' : '') + '</td></tr>';
            }).join(''));
            var empty = document.getElementById('pmfFilesEmpty');
            if (empty) empty.hidden = body.querySelectorAll('tr').length > 0;
        }
        drawFiles();
        root.addEventListener('click', function (e) {
            var v = e.target.closest('[data-file-view]');
            if (v) { e.preventDefault(); SAP.files.view(files[+v.getAttribute('data-file-view')]); return; }
            var r = e.target.closest('[data-file-rm]');
            if (r) {
                var f = files[+r.getAttribute('data-file-rm')];
                SAP.files.remove(f, { onDone: function () { files = files.filter(function (x) { return x !== f; }); drawFiles(); } });
            }
        });
        function upload() {
            if (!C.canFiles) { say('Tu rol no puede subir archivos a pagos.', 'warn'); return; }
            SAP.files.upload({
                title: 'Subir comprobante · ' + C.number, url: C.filesUrl,
                data: { attachable_type: 'payment', attachable_id: C.id, kind: 'comprobante', payment_id: C.id },
                accept: '.pdf,.jpg,.jpeg,.png,.xml', help: 'PDF, JPG, PNG o XML · máx. 10 MB',
                onDone: function (att) { att.source = 'Pago'; att.can_delete = true; files.unshift(att); drawFiles(); }
            });
        }

        document.addEventListener('sap:action', function (e) {
            switch (e.detail && e.detail.id) {
                case 'apply': if (SAP.tabs && SAP.tabs.show) SAP.tabs.show('aplicacion'); var i = $('.pmf-alloc'); if (i) setTimeout(function () { i.focus(); }, 30); break;
                case 'reconcile': post(C.status === 'conciliado' ? C.unreconcileUrl : C.reconcileUrl, 'PATCH', {}, C.status === 'conciliado' ? 'Quitando la conciliación…' : 'Conciliando…'); break;
                case 'cancel-pay': cancelPay(); break;
                case 'delete': askDelete(); break;
                case 'refresh': window.location.reload(); break;
                case 'print': window.print(); break;
            }
        });
    }

    if (document.readyState !== 'loading') boot(); else document.addEventListener('DOMContentLoaded', boot);
})();
