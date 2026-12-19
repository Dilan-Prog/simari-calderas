/*
 * Conteos físicos v2 · Ficha — Logistica-stock-counts.dc.html. Config en #scfConfig (ficha.blade.php).
 * Crear: almacén (lupa F4), «Qué productos contar» muestra Categoría (lupa F4) o Productos (lupa F4 de selección
 * múltiple, como etiquetas); Guardar (Ctrl+S) manda JSON y pinta los errores de M.validate junto al campo.
 * Ver: Captura (guarda cada cantidad al salir de la celda con PATCH a StockCountService::saveLine, recalcula diferencia,
 * valor y avance; filtro Pendientes / Con diferencia y búsqueda), Cerrar conteo, Generar ajustes (motivo obligatorio si
 * hay diferencias), Exportar diferencias (enlace) y Eliminar (SAP.stockDocsDelete).
 */
(function () {
    'use strict';

    function boot() {
        var cfgEl = document.getElementById('scfConfig');
        var root = document.getElementById('scfRoot');
        if (!cfgEl || !root || !window.SAP) return;
        var C = JSON.parse(cfgEl.textContent);
        var U = C.urls;
        var SAP = window.SAP;
        var $ = function (s, c) { return (c || root).querySelector(s); };
        var $$ = function (s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); };
        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function say(m, t, o) { if (SAP.status) SAP.status(m, t || 'info', o); }
        function go(url) { if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }
        function fld(id) { return document.getElementById('fld-' + id); }
        var mx = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        function money(n) { n = +n || 0; return (n < 0 ? '−$' : '$') + mx.format(Math.abs(n)); }
        function signed(d) { return d > 0 ? '+' + d : '−' + Math.abs(d); }

        // ── Crear ──────────────────────────────────────────────────────────
        if (C.mode === 'crear') {
            var modeSel = fld('mode');
            var prods = [];
            function syncMode() {
                $$('[data-when]').forEach(function (b) { b.hidden = b.getAttribute('data-when') !== modeSel.value; });
            }
            function drawProds() {
                var box = document.getElementById('scfProds');
                var add = document.getElementById('scfProdsAdd');
                $$('.scf-prod', box).forEach(function (x) { x.remove(); });
                prods.forEach(function (p, i) {
                    var s = document.createElement('span');
                    s.className = 'scf-prod';
                    s.innerHTML = '<b class="pyf-mono">' + esc(p.sku) + '</b> ' + esc(p.name) + '<button type="button" data-prod-del="' + i + '" aria-label="Quitar ' + esc(p.sku) + '">×</button>';
                    box.insertBefore(s, add);
                });
            }
            document.getElementById('scfProdsAdd').addEventListener('click', function () {
                if (!SAP.f4 || !SAP.f4.open) return;
                SAP.f4.open({
                    title: 'Productos a contar', url: U.products, params: { warehouse_id: fld('warehouse_id').value }, multi: true,
                    selected: prods.map(function (p) { return String(p.id); }),
                    onSelect: function (sel) {
                        prods = (sel || []).map(function (p) { return { id: +p.id, sku: p.sku, name: p.name }; });
                        drawProds();
                    }
                });
            });
            document.getElementById('scfProds').addEventListener('click', function (e) {
                var d = e.target.closest('[data-prod-del]');
                if (d) { prods.splice(+d.getAttribute('data-prod-del'), 1); drawProds(); }
            });
            modeSel.addEventListener('change', syncMode);
            fld('warehouse_id').addEventListener('change', function () {
                var s = fld('warehouse_id'), o = s.options[s.selectedIndex];
                document.getElementById('scfHeadName').textContent = o && s.value ? o.text.replace(/^\d+ · /, '') : 'Nuevo conteo';
            });
            syncMode();

            var errOrder = [];
            function clearErrors() {
                $$('.pyf-fld__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
                $$('.pyf-fld.is-err').forEach(function (f) { f.classList.remove('is-err'); });
                document.getElementById('scfErr').hidden = true;
                errOrder = [];
            }
            function showErrors(errors, message) {
                Object.keys(errors || {}).forEach(function (k) {
                    var text = errors[k][0];
                    var box = document.getElementById('msg-' + k);
                    if (box) { box.textContent = text; box.hidden = false; var f = box.closest('.pyf-fld'); if (f) f.classList.add('is-err'); }
                    errOrder.push({ key: k, text: text });
                });
                document.getElementById('scfErrText').textContent = message + (errOrder.length ? ' · ' + errOrder[0].text : '');
                document.getElementById('scfErr').hidden = false;
                say(message + (errOrder.length ? ' · ' + errOrder[0].text : ''), 'bad');
            }
            document.getElementById('scfErrGo').addEventListener('click', function () {
                var e = errOrder[0];
                if (!e) return;
                if (SAP.tabs && SAP.tabs.show) SAP.tabs.show('general');
                var i = fld(e.key) || document.getElementById('scfProdsAdd');
                if (i && i.focus) setTimeout(function () { i.focus(); }, 30);
            });
            var saving = false;
            function save() {
                if (saving) return;
                clearErrors();
                var m = modeSel.value, local = {};
                if (!fld('warehouse_id').value) local.warehouse_id = ['Selecciona el almacén a contar.'];
                if (m === 'category' && !fld('category_id').value) local.category_id = ['Elegiste contar una categoría: selecciona cuál.'];
                if (m === 'products' && !prods.length) local.product_ids = ['Agrega al menos un producto a contar.'];
                if (Object.keys(local).length) { showErrors(local, 'Revisa el conteo'); return; }
                saving = true;
                say('Creando el conteo: tomando la foto del stock…', 'info');
                SAP.fetchJson(U.store, { method: 'POST', body: {
                    warehouse_id: fld('warehouse_id').value, mode: m, category_id: m === 'category' ? fld('category_id').value : null,
                    product_ids: m === 'products' ? prods.map(function (p) { return p.id; }) : [], notes: fld('notes').value
                } }).then(function (res) {
                    saving = false;
                    var d = res.data || {};
                    if (!res.ok) { showErrors(d.errors || {}, d.message || 'No se pudo crear el conteo.'); return; }
                    say(d.message, 'ok');
                    if (SAP.dirty && SAP.dirty.clear) SAP.dirty.clear();
                    go(d.redirect);
                }, function () { saving = false; say('No se pudo crear: revisa la conexión.', 'bad'); });
            }
            document.addEventListener('sap:action', function (e) { if (e.detail && e.detail.id === 'save') save(); });
            return;
        }

        // ── Ver: Captura ───────────────────────────────────────────────────
        var filter = 'all';
        var search = $('#scfSearch');
        function applyFilter() {
            var q = String(search ? search.value : '').trim().toLowerCase();
            $$('#scfLines tr').forEach(function (tr) {
                var ok = (!q || tr.getAttribute('data-q').indexOf(q) >= 0) &&
                    (filter === 'all' || (filter === 'pending' && tr.getAttribute('data-counted') === '0') || (filter === 'diff' && tr.getAttribute('data-diff') === '1'));
                tr.classList.toggle('scf-row-hidden', !ok);
            });
        }
        if (search) search.addEventListener('input', applyFilter);
        $$('[data-scf-filter]').forEach(function (b) {
            b.addEventListener('click', function () {
                filter = b.getAttribute('data-scf-filter');
                $$('[data-scf-filter]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
                applyFilter();
            });
        });

        function paintProgress(d) {
            C.done = d.counted; C.total = d.total; C.diffs = d.diffs;
            $('#scfProg').textContent = d.counted + ' de ' + d.total + ' contados';
            var hp = document.getElementById('scfHeadProg'); if (hp) hp.textContent = d.counted + ' de ' + d.total;
            var cd = document.getElementById('scfChipDiffs'); if (cd) { cd.textContent = String(d.diffs); cd.style.color = d.diffs ? '#a16207' : '#15803d'; }
            if (SAP.tabs && SAP.tabs.setCount) SAP.tabs.setCount('diferencias', d.diffs);
        }
        function saveLine(inp) {
            var tr = inp.closest('tr');
            var v = String(inp.value).trim();
            if (v === (inp.hasAttribute('data-saved') ? inp.getAttribute('data-saved') : inp.defaultValue)) return;
            if (v !== '' && !/^\d+$/.test(v)) { inp.classList.add('sdf-bad'); say('La cantidad contada debe ser un entero mayor o igual a cero.', 'bad'); return; }
            inp.classList.remove('sdf-bad');
            SAP.fetchJson(U.line.replace('__LINE__', inp.getAttribute('data-count')), { method: 'PATCH', body: { counted_quantity: v } }).then(function (res) {
                var d = res.data || {};
                if (!res.ok) { inp.classList.add('sdf-bad'); say(d.message || 'No se guardó la cantidad.', 'bad'); return; }
                inp.setAttribute('data-saved', v);
                var diff = d.difference;
                tr.setAttribute('data-counted', v === '' ? '0' : '1');
                tr.setAttribute('data-diff', diff ? '1' : '0');
                tr.querySelector('[data-diff-cell]').innerHTML = diff === null || diff === undefined ? '—' : (diff === 0 ? '0' : '<span class="sdl-tone sdl-tone--' + (diff < 0 ? 'bad' : 'info') + '">' + signed(diff) + '</span>');
                tr.querySelector('[data-val-cell]').textContent = diff ? money(d.value) : '—';
                paintProgress(d);
                if (d.status && d.status !== C.status) { C.status = d.status; }
                say('Guardado: ' + (tr.querySelector('.pyf-mono') || {}).textContent + ' · ' + (v === '' ? 'pendiente' : 'contado ' + v + (diff ? ' (' + signed(diff) + ')' : '')), 'ok');
            });
        }
        var lines = document.getElementById('scfLines');
        if (lines) {
            lines.addEventListener('change', function (e) { if (e.target.hasAttribute('data-count')) saveLine(e.target); });
            lines.addEventListener('keydown', function (e) {
                if (!e.target.hasAttribute('data-count') || e.key !== 'Enter') return;
                e.preventDefault();
                var all = $$('[data-count]', lines).filter(function (i) { return !i.closest('tr').classList.contains('scf-row-hidden'); });
                var n = all[all.indexOf(e.target) + (e.shiftKey ? -1 : 1)];
                saveLine(e.target);
                if (n) { n.focus(); n.select(); }
            });
        }

        function post(url, body, busy) {
            say(busy, 'info');
            return SAP.fetchJson(url, { method: 'POST', body: body || {} }).then(function (res) {
                var d = res.data || {};
                if (!res.ok) {
                    var first = d.errors ? d.errors[Object.keys(d.errors)[0]][0] : null;
                    if (d.errors && d.errors.adj_note) {
                        var m = document.getElementById('msg-adj_note');
                        if (m) { m.textContent = first; m.hidden = false; m.closest('.pyf-fld').classList.add('is-err'); }
                    }
                    say(first || d.message || 'No se pudo completar la acción.', 'bad', { timeout: 10000 });
                    return false;
                }
                say(d.message, 'ok');
                window.location.reload();
                return true;
            });
        }
        function closeCount() {
            if (!C.done) { say('Captura al menos una cantidad antes de cerrar el conteo.', 'warn'); return; }
            SAP.confirm({
                title: 'Cerrar ' + C.number,
                message: 'Ya no se podrá capturar. Se contaron ' + C.done + ' de ' + C.total + ' productos; los no contados no generan ajuste. Después revisa las diferencias y genera los ajustes.',
                confirmLabel: 'Cerrar conteo'
            }).then(function (yes) { if (yes) post(U.close, {}, 'Cerrando el conteo…'); });
        }
        function adjust() {
            if (SAP.tabs && SAP.tabs.current && SAP.tabs.current() !== 'diferencias') { SAP.tabs.show('diferencias'); say('Revisa las diferencias, escribe el motivo y genera los ajustes.', 'info'); return; }
            var note = fld('adj_note');
            var msg = document.getElementById('msg-adj_note');
            if (msg) { msg.hidden = true; note.closest('.pyf-fld').classList.remove('is-err'); }
            if (C.diffs > 0 && note && !note.value.trim()) {
                msg.textContent = 'Hay ' + C.diffs + ' ' + (C.diffs === 1 ? 'diferencia' : 'diferencias') + ': escribe el motivo antes de generar los ajustes.';
                msg.hidden = false; note.closest('.pyf-fld').classList.add('is-err'); note.focus();
                say(msg.textContent, 'bad');
                return;
            }
            SAP.confirm({
                title: 'Generar ajustes de ' + C.number,
                message: C.diffs ? 'Se generan ' + C.diffs + ' movimientos de ajuste: el stock del almacén queda igual a lo contado. No se revierte.' : 'No hay diferencias: el conteo queda como ajustado sin mover stock.',
                confirmLabel: 'Generar ajustes'
            }).then(function (yes) { if (yes) post(U.adjust, { adj_note: note ? note.value : '' }, 'Generando ajustes…'); });
        }
        var ab = document.getElementById('scfAdjust');
        if (ab) ab.addEventListener('click', adjust);

        document.addEventListener('sap:action', function (e) {
            switch (e.detail && e.detail.id) {
                case 'capture':
                    if (SAP.tabs) SAP.tabs.show('captura');
                    setTimeout(function () { var i = $$('[data-count]').filter(function (x) { return x.value === ''; })[0] || $('[data-count]'); if (i) i.focus(); }, 30);
                    break;
                case 'close-count': closeCount(); break;
                case 'adjust': adjust(); break;
                case 'delete':
                    if (!SAP.stockDocsDelete) return;
                    SAP.stockDocsDelete.open({ ids: [C.id], deps: U.deleteDeps, destroy: U.deleteDestroy, noun: { one: 'conteo', many: 'conteos' }, canDelete: C.canDelete,
                        onDone: function () { go(U.index); } });
                    break;
                case 'refresh': window.location.reload(); break;
                case 'print': window.print(); break;
            }
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
