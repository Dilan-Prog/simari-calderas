/*
 * Traspasos de almacén v2 · Ficha — Logistica-warehouse-transfers.dc.html. Config en #trfConfig (ficha.blade.php).
 * Crear / Editar: hoja de partidas (SKU escrito o con lupa F4 de producto con su saldo en el origen; «+ Agregar
 * producto» abre la lupa con selección múltiple), «Disponible en origen» se recalcula al cambiar el almacén origen.
 * Guardar (Ctrl+S) manda JSON; los errores del servidor (M.validate) se pintan junto al campo y en la franja roja.
 * Ver: Enviar, Confirmar recepción (pestaña Recepción, con cantidades recibidas y nota obligatoria si hay
 * diferencias), Cancelar traspaso y Eliminar (SAP.stockDocsDelete). Todo el stock lo mueve el servidor.
 */
(function () {
    'use strict';

    function boot() {
        var cfgEl = document.getElementById('trfConfig');
        var root = document.getElementById('trfRoot');
        if (!cfgEl || !root || !window.SAP) return;
        var C = JSON.parse(cfgEl.textContent);
        var U = C.urls;
        var SAP = window.SAP;
        var $$ = function (s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); };
        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function say(m, t, o) { if (SAP.status) SAP.status(m, t || 'info', o); }
        function go(url) { if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }
        function fld(id) { return document.getElementById('fld-' + id); }
        function reload() { window.location.reload(); }
        var LUPA = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14ZM20 20l-3.5-3.5"></path></svg>';

        // ── Crear / Editar ─────────────────────────────────────────────────
        if (C.mode !== 'ver') {
            var body = document.getElementById('trfLines');
            var fromSel = fld('from_warehouse_id');
            var rows = (C.lines || []).map(function (l) { return { product_id: l.product_id, sku: l.sku, name: l.name, available: l.available, quantity: String(l.quantity) }; });
            if (!rows.length) rows.push(blank());
            function blank() { return { product_id: null, sku: '', name: '', available: null, quantity: '' }; }
            function filled() { return rows.filter(function (r) { return r.product_id || r.sku || r.quantity; }); }

            function draw() {
                body.innerHTML = rows.map(function (r, i) {
                    var over = r.product_id && r.available !== null && +r.quantity > r.available;
                    return '<tr>' +
                        '<td class="ivd-n">' + (i + 1) + '</td>' +
                        '<td class="ivd-sku"><input data-f="sku" data-i="' + i + '" value="' + esc(r.sku) + '" aria-label="SKU de la partida ' + (i + 1) + '" title="Escribe el SKU, o doble clic / F4 / lupa para buscarlo">' +
                        '<button type="button" class="ivd-lupa" data-lupa="' + i + '" tabindex="-1" aria-label="Buscar producto (F4)" title="Buscar producto (F4)">' + LUPA + '</button></td>' +
                        '<td class="ivd-txt" title="' + esc(r.name) + '">' + (r.name ? esc(r.name) : '<span class="sdf-muted">' + (r.sku && !r.product_id ? 'SKU no encontrado · usa la lupa (F4)' : '—') + '</span>') + '</td>' +
                        '<td class="ivd-txt is-r' + (over ? ' sdf-over' : '') + '" title="' + (over ? 'La cantidad supera lo disponible: el envío no procederá' : '') + '">' + (r.available === null ? '—' : r.available) + '</td>' +
                        '<td style="width:120px"><input class="is-num" inputmode="numeric" data-f="quantity" data-i="' + i + '" value="' + esc(r.quantity) + '" aria-label="Cantidad de la partida ' + (i + 1) + '"></td>' +
                        '<td class="ivd-x"><button type="button" class="ivd-del" data-del="' + i + '" aria-label="Quitar partida ' + (i + 1) + '" title="Quitar partida">×</button></td>' +
                        '</tr>';
                }).join('');
                var f = filled().filter(function (r) { return r.product_id; });
                var pz = f.reduce(function (a, r) { return a + (parseInt(r.quantity, 10) || 0); }, 0);
                document.getElementById('trfLinesMeta').textContent = f.length + ' ' + (f.length === 1 ? 'producto' : 'productos') + ' · ' + pz + ' ' + (pz === 1 ? 'pieza' : 'piezas');
                var chip = document.getElementById('trfChipLines'); if (chip) chip.textContent = String(f.length);
                if (SAP.tabs && SAP.tabs.setCount) SAP.tabs.setCount('partidas', f.length);
            }
            function setProduct(i, p) {
                rows[i] = { product_id: +p.id, sku: p.sku, name: p.name, available: +p.available || 0, quantity: rows[i] && rows[i].quantity ? rows[i].quantity : '1' };
            }
            function openHelp(i, multi) {
                if (!SAP.f4 || !SAP.f4.open) return;
                SAP.f4.open({
                    title: 'Producto (disponible en ' + (fromSel.options[fromSel.selectedIndex] ? fromSel.options[fromSel.selectedIndex].text : 'origen') + ')',
                    url: U.products, params: { warehouse_id: fromSel.value }, multi: !!multi,
                    onSelect: function (sel) {
                        if (!sel || !sel.length) return;
                        if (multi) {
                            rows = rows.filter(function (r) { return r.product_id || r.sku || r.quantity; });
                            sel.forEach(function (p) {
                                var at = rows.map(function (r) { return r.product_id; }).indexOf(+p.id);
                                if (at < 0) { rows.push(blank()); setProduct(rows.length - 1, p); }
                            });
                        } else {
                            setProduct(i, sel[0]);
                        }
                        draw();
                        var q = body.querySelector('[data-f="quantity"][data-i="' + (multi ? rows.length - 1 : i) + '"]'); if (q) { q.focus(); q.select(); }
                    }
                });
            }
            function resolveSku(i) {
                var sku = String(rows[i].sku || '').trim();
                if (!sku) { rows[i] = Object.assign(blank(), { quantity: rows[i].quantity }); draw(); return; }
                SAP.fetchJson(U.products + '?q=' + encodeURIComponent(sku) + '&warehouse_id=' + encodeURIComponent(fromSel.value)).then(function (res) {
                    var list = (res.ok && res.data && res.data.rows) || [];
                    var hit = list.filter(function (p) { return String(p.sku).toLowerCase() === sku.toLowerCase(); })[0];
                    if (hit) setProduct(i, hit); else { rows[i].product_id = null; rows[i].name = ''; rows[i].available = null; say('SKU «' + sku + '» no encontrado: búscalo con la lupa (F4)', 'warn'); }
                    draw();
                });
            }
            function refreshBalances() {
                var ids = rows.filter(function (r) { return r.product_id; }).map(function (r) { return r.product_id; });
                if (!ids.length) return;
                var qs = 'warehouse_id=' + encodeURIComponent(fromSel.value) + ids.map(function (id) { return '&ids[]=' + id; }).join('');
                SAP.fetchJson(U.balances + '?' + qs).then(function (res) {
                    var b = (res.ok && res.data && res.data.balances) || {};
                    rows.forEach(function (r) { if (r.product_id) r.available = +(b[r.product_id] || 0); });
                    draw();
                });
            }
            body.addEventListener('input', function (e) {
                var t = e.target, i = +t.getAttribute('data-i');
                if (!t.hasAttribute('data-f')) return;
                rows[i][t.getAttribute('data-f')] = t.value;
                if (t.getAttribute('data-f') === 'sku') rows[i].product_id = null;
                if (SAP.dirty && SAP.dirty.mark) SAP.dirty.mark();
            });
            body.addEventListener('change', function (e) {
                var t = e.target;
                if (t.getAttribute('data-f') === 'sku') resolveSku(+t.getAttribute('data-i'));
                if (t.getAttribute('data-f') === 'quantity') draw();
            });
            body.addEventListener('keydown', function (e) {
                var t = e.target;
                if (t.getAttribute('data-f') === 'sku' && (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown'))) { e.preventDefault(); openHelp(+t.getAttribute('data-i')); }
                if (t.getAttribute('data-f') === 'quantity' && e.key === 'Enter') {
                    e.preventDefault();
                    var i = +t.getAttribute('data-i');
                    if (i === rows.length - 1) { rows.push(blank()); draw(); }
                    var n = body.querySelector('[data-f="sku"][data-i="' + (i + 1) + '"]'); if (n) n.focus();
                }
            });
            body.addEventListener('dblclick', function (e) { var t = e.target; if (t.getAttribute('data-f') === 'sku') openHelp(+t.getAttribute('data-i')); });
            body.addEventListener('click', function (e) {
                var l = e.target.closest('[data-lupa]'); if (l) { openHelp(+l.getAttribute('data-lupa')); return; }
                var d = e.target.closest('[data-del]');
                if (d) { rows.splice(+d.getAttribute('data-del'), 1); if (!rows.length) rows.push(blank()); draw(); }
            });
            document.getElementById('trfAdd').addEventListener('click', function () { openHelp(rows.length, true); });
            fromSel.addEventListener('change', function () { refreshBalances(); syncHead(); });
            fld('to_warehouse_id').addEventListener('change', syncHead);
            function syncHead() {
                var t = function (s) { var o = s.options[s.selectedIndex]; return o && s.value ? o.text.replace(/^\d+ · /, '') : '—'; };
                document.getElementById('trfHeadName').textContent = t(fromSel) + ' → ' + t(fld('to_warehouse_id'));
            }
            syncHead();
            draw();

            // Errores (M.validate): junto al campo y franja roja con «Ir al error».
            var errOrder = [];
            var TAB = { from_warehouse_id: 'general', to_warehouse_id: 'general', notes: 'general', lines: 'partidas' };
            function clearErrors() {
                $$('.pyf-fld__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
                $$('.pyf-fld.is-err').forEach(function (f) { f.classList.remove('is-err'); });
                document.getElementById('trfErr').hidden = true;
                errOrder = [];
            }
            function showErrors(errors, message) {
                Object.keys(errors || {}).forEach(function (k) {
                    var text = errors[k][0];
                    var box = document.getElementById('msg-' + k);
                    if (box) { box.textContent = text; box.hidden = false; var f = box.closest('.pyf-fld'); if (f) f.classList.add('is-err'); }
                    errOrder.push({ key: k, tab: TAB[k] || 'general', text: text });
                });
                document.getElementById('trfErrText').textContent = message + (errOrder.length ? ' · ' + errOrder[0].text : '');
                document.getElementById('trfErr').hidden = false;
                say(message + (errOrder.length ? ' · ' + errOrder[0].text : ''), 'bad');
            }
            document.getElementById('trfErrGo').addEventListener('click', function () {
                var e = errOrder[0];
                if (!e) return;
                if (SAP.tabs && SAP.tabs.show) SAP.tabs.show(e.tab);
                var i = fld(e.key) || body.querySelector('input');
                if (i && i.focus) setTimeout(function () { i.focus(); }, 30);
            });

            var saving = false;
            function save() {
                if (saving) return;
                clearErrors();
                // Validación del diseño en el cliente (la misma vuelve a correr en el servidor).
                var local = {};
                if (!fromSel.value) local.from_warehouse_id = ['Selecciona el almacén origen.'];
                if (fromSel.value && fromSel.value === fld('to_warehouse_id').value) local.to_warehouse_id = ['El almacén destino debe ser distinto al de origen.'];
                if (!filled().length) local.lines = ['Agrega al menos una partida.'];
                if (Object.keys(local).length) { showErrors(local, 'Revisa el traspaso'); return; }
                var payload = {
                    from_warehouse_id: fromSel.value, to_warehouse_id: fld('to_warehouse_id').value, notes: fld('notes').value,
                    lines: filled().map(function (r) { return { product_id: r.product_id || '', quantity: r.quantity }; })
                };
                saving = true;
                say('Guardando el traspaso…', 'info');
                SAP.fetchJson(U.save, { method: C.mode === 'crear' ? 'POST' : 'PUT', body: payload }).then(function (res) {
                    saving = false;
                    var d = res.data || {};
                    if (!res.ok) { showErrors(d.errors || {}, d.message || 'No se pudo guardar el traspaso.'); return; }
                    say(d.message, 'ok');
                    if (SAP.dirty && SAP.dirty.clear) SAP.dirty.clear();
                    go(d.redirect);
                }, function () { saving = false; say('No se pudo guardar: revisa la conexión.', 'bad'); });
            }
            document.addEventListener('sap:action', function (e) { if (e.detail && e.detail.id === 'save') save(); });
            return;
        }

        // ── Ver ────────────────────────────────────────────────────────────
        function post(url, body, busy) {
            say(busy, 'info');
            return SAP.fetchJson(url, { method: 'POST', body: body || {} }).then(function (res) {
                var d = res.data || {};
                if (!res.ok) {
                    var first = d.errors ? d.errors[Object.keys(d.errors)[0]][0] : null;
                    say(first || d.message || 'No se pudo completar la acción.', 'bad', { timeout: 10000 });
                    return false;
                }
                say(d.message, 'ok');
                reload();
                return true;
            });
        }
        function ship() {
            SAP.confirm({ title: 'Enviar ' + C.number, message: C.texts.shipMsg, confirmLabel: 'Enviar' })
                .then(function (yes) { if (yes) post(U.ship, {}, 'Enviando…'); });
        }
        function cancelDoc() {
            SAP.confirm({ title: 'Cancelar ' + C.number, message: C.texts.cancelMsg, confirmLabel: 'Cancelar traspaso', danger: true })
                .then(function (yes) { if (yes) post(U.cancel, {}, 'Cancelando…'); });
        }

        // Recepción: diferencia por partida y nota obligatoria si hay diferencias.
        function rcvInputs() { return $$('[data-rcv]'); }
        function syncDiffs() {
            var any = false;
            rcvInputs().forEach(function (i) {
                var sent = +i.getAttribute('data-sent'), v = String(i.value).trim(), cell = root.querySelector('[data-rcv-diff="' + i.getAttribute('data-rcv') + '"]');
                var ok = /^\d+$/.test(v) && +v <= sent;
                i.classList.toggle('sdf-bad', !ok);
                if (!ok) { cell.innerHTML = '<span class="sdl-tone sdl-tone--bad">0–' + sent + '</span>'; any = true; return; }
                var d = +v - sent;
                if (d) any = true;
                cell.innerHTML = d ? '<span class="sdl-tone sdl-tone--bad">−' + Math.abs(d) + '</span>' : '0';
            });
            var lbl = root.querySelector('[data-fid="receipt_notes"] .pyf-req');
            var l = root.querySelector('label[for="fld-receipt_notes"]');
            if (l && any && !lbl) l.insertAdjacentHTML('beforeend', '<span class="pyf-req">&nbsp;*</span>');
            if (lbl && !any) lbl.remove();
            return any;
        }
        rcvInputs().forEach(function (i) { i.addEventListener('input', syncDiffs); });
        function receive() {
            var btn = document.getElementById('trfReceive');
            if (!btn) { if (SAP.tabs) SAP.tabs.show('recepcion'); return; }
            if (SAP.tabs && SAP.tabs.current && SAP.tabs.current() !== 'recepcion') { SAP.tabs.show('recepcion'); say('Revisa lo recibido y confirma con «Confirmar recepción».', 'info'); return; }
            var bad = rcvInputs().filter(function (i) { var v = String(i.value).trim(); return !/^\d+$/.test(v) || +v > +i.getAttribute('data-sent'); })[0];
            if (bad) { bad.focus(); say('La cantidad recibida debe ser un entero entre 0 y lo enviado.', 'bad'); return; }
            var hasDiff = syncDiffs();
            var note = fld('receipt_notes');
            var msg = document.getElementById('msg-receipt_notes');
            msg.hidden = true; note.closest('.pyf-fld').classList.remove('is-err');
            if (hasDiff && !note.value.trim()) {
                msg.textContent = 'Hay diferencias entre lo enviado y lo recibido: la nota de recepción es obligatoria.'; msg.hidden = false;
                note.closest('.pyf-fld').classList.add('is-err'); note.focus();
                say(msg.textContent, 'bad');
                return;
            }
            var received = {};
            rcvInputs().forEach(function (i) { received[i.getAttribute('data-rcv')] = String(i.value).trim(); });
            SAP.confirm({
                title: 'Confirmar recepción de ' + C.number,
                message: (hasDiff ? 'Se recibe con diferencias: lo faltante queda fuera del inventario y se justifica con la nota. ' : 'Se recibe completo. ') + 'El stock entra al almacén ' + C.texts.to + '.',
                confirmLabel: 'Confirmar recepción'
            }).then(function (yes) { if (yes) post(U.receive, { received: received, receipt_notes: note.value }, 'Confirmando recepción…'); });
        }
        var rb = document.getElementById('trfReceive');
        if (rb) rb.addEventListener('click', receive);

        document.addEventListener('sap:action', function (e) {
            switch (e.detail && e.detail.id) {
                case 'ship': ship(); break;
                case 'receive': receive(); break;
                case 'cancel-doc': cancelDoc(); break;
                case 'delete':
                    if (!SAP.stockDocsDelete) return;
                    SAP.stockDocsDelete.open({ ids: [C.id], deps: U.deleteDeps, destroy: U.deleteDestroy, noun: { one: 'traspaso', many: 'traspasos' }, canDelete: C.canDelete,
                        onDone: function () { go(U.index); } });
                    break;
                case 'refresh': reload(); break;
                case 'print': window.print(); break;
            }
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
