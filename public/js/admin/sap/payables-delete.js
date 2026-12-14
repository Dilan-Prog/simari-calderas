/*
 * Cuentas por pagar v2 — Diálogo Eliminar (diseño M.eliminar: modo «cancelar», alternativa «Eliminar definitivamente»).
 * window.SAP.payablesDelete.open({ ids: [..], onDone: function (res) {} })  →  res = {deleted: [ids], cancelled: [ids]}
 * Lo usan el listado y la ficha. Pide «Dónde se usa» al servidor (pagos aplicados bloquean; orden de compra y saldo
 * son avisos). Opciones: «Cancelar cuenta por pagar» (queda Cancelada, conserva folio) o «Eliminar definitivamente».
 * Pie en una línea · Esc cancela · Enter confirma · ↑↓ cambia de opción.
 * Pequeño y aislado a propósito: se reemplaza por el diálogo compartido SAP.deleteDialog cuando se integre.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.payablesDelete) return;

    var OPTS = {
        cancel: { n: 'Cancelar cuenta por pagar', desc: 'Los documentos no se borran: queda con estatus «Cancelada» y conserva su folio y su historial.', ok: 'Cancelar cuenta por pagar' },
        del: { n: 'Eliminar definitivamente', desc: 'Solo si el documento no tiene pagos aplicados. Se desliga de la orden de compra. Queda registrado en Auditoría.', ok: 'Eliminar definitivamente' }
    };
    var TONES = { ok: ['#15803d', '#e6f4ea'], bad: ['#b91c1c', '#fde8e8'], warn: ['#a16207', '#fef3c7'], neu: ['#4b5563', '#f0f1f3'] };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function say(m, t, o) { if (SAP.status) SAP.status(m, t || 'info', o); }
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }
    function fetchJson(url, o) {
        if (SAP.fetchJson) return SAP.fetchJson(url, o);
        o = o || {};
        return fetch(url, { method: o.method || 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body: o.body ? JSON.stringify(o.body) : undefined })
            .then(function (r) { return r.text().then(function (t) { var d = null; try { d = t ? JSON.parse(t) : null; } catch (e) { d = { message: t }; } return { ok: r.ok, status: r.status, data: d }; }); });
    }
    function conf() {
        var el = document.querySelector('[data-payables-delete]');
        var g = function (k, d) { return el ? el.getAttribute(k) : d; };
        return {
            deps: g('data-url-deps', '/admin/cuentas-por-pagar-v2/eliminar/dependencias'),
            destroy: g('data-url-destroy', '/admin/cuentas-por-pagar-v2/eliminar'),
            cancel: g('data-url-cancel', '/admin/cuentas-por-pagar-v2/lote/cancelar'),
            canEdit: g('data-can-edit', '1') === '1',
            canDelete: g('data-can-delete', '1') === '1'
        };
    }

    function open(o) {
        o = o || {};
        var ids = (o.ids || []).map(Number).filter(Boolean);
        if (!ids.length) return;
        var C = conf();
        var st = { items: [], opt: '', busy: false };
        var prev = document.activeElement;
        var back = document.createElement('div');
        back.className = 'pvd-back';
        back.innerHTML = '<section class="pvd" role="alertdialog" aria-modal="true" aria-labelledby="pvd-t">' +
            '<div class="pvd-head"><h2 id="pvd-t" data-t>Eliminar</h2><span class="pvd-sub" data-sub>Antes de confirmar, el sistema revisó dónde se usa.</span></div>' +
            '<div class="pvd-body" data-body><p class="pvd-note">Revisando dónde se usa…</p></div>' +
            '<div class="pvd-foot"><span class="pvd-foot__t" data-foot></span><button type="button" class="pvd-btn" data-close>Cancelar</button>' +
            '<button type="button" class="pvd-ok" data-ok disabled>Eliminar</button></div></section>';
        document.body.appendChild(back);
        var $ = function (s) { return back.querySelector(s); };

        function close(silent) {
            back.remove();
            document.removeEventListener('keydown', onKey, true);
            if (!silent) say('No se eliminó nada', 'info');
            if (prev && prev.focus) prev.focus();
        }
        function avail(k) {
            var ok = st.items.filter(function (it) { return k === 'del' ? it.can_delete : it.can_cancel; });
            return (k === 'del' ? C.canDelete : C.canEdit) ? ok : [];
        }
        function cur() {
            if (st.opt) return st.opt;
            return avail('del').length ? 'del' : 'cancel';
        }
        function onKey(e) {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); return; }
            if (e.key === 'Enter' && !e.shiftKey && e.target.tagName !== 'A' && !(e.target.tagName === 'BUTTON' && !e.target.hasAttribute('data-ok'))) {
                e.preventDefault(); e.stopPropagation(); confirm(); return;
            }
            if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && st.items.length) {
                e.preventDefault(); st.opt = cur() === 'del' ? 'cancel' : 'del'; render(); return;
            }
            if (e.key === 'Tab') {
                var f = Array.prototype.slice.call(back.querySelectorAll('button:not([disabled]),a[href]')).filter(function (x) { return x.offsetParent !== null; });
                if (!f.length) return;
                if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
                else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
            }
        }
        document.addEventListener('keydown', onKey, true);
        back.addEventListener('mousedown', function (e) { if (e.target === back) close(); });
        back.addEventListener('click', function (e) {
            if (e.target.closest('[data-close]')) { close(); return; }
            if (e.target.closest('[data-ok]')) { confirm(); return; }
            var r = e.target.closest('[data-opt]');
            if (r && !r.disabled) { st.opt = r.getAttribute('data-opt'); render(); }
        });

        function depsHtml(it) {
            var deps = it.blockers.map(function (b) { return [b, true]; }).concat(it.warnings.map(function (w) { return [w, false]; }));
            if (!deps.length) return '<p class="pvd-note">Sin dependencias.</p>';
            return '<ul class="pvd-deps">' + deps.map(function (d) {
                return '<li class="pvd-dep' + (d[1] ? ' is-block' : '') + '"><span class="pvd-kind">' + (d[1] ? 'Bloquea' : 'Aviso') + '</span><span>' + esc(d[0].label) + '</span>' +
                    (d[0].url ? '<a class="pvd-link" href="' + esc(d[0].url) + '">Ver →</a>' : '') + '</li>';
            }).join('') + '</ul>';
        }
        function render() {
            var many = st.items.length > 1, it = st.items[0];
            var opt = cur(), O = OPTS[opt];
            var okIds = avail(opt).map(function (x) { return x.id; });
            var n = st.items.length;
            $('[data-t]').textContent = many ? O.n + ' ' + okIds.length + ' de ' + n : '¿' + (opt === 'del' ? 'Eliminar definitivamente' : 'Cancelar') + ' «' + it.label + '»?';
            var body = '';
            if (!many) {
                var t = TONES[it.status[1]] || TONES.neu;
                body += '<div class="pvd-rec"><b>' + esc(it.label) + '</b><span class="pvd-pill" style="color:' + t[0] + ';background:' + t[1] + '">' + esc(it.status[0]) + '</span>' +
                    '<span class="pvd-meta">' + esc(it.meta) + '</span></div>';
                var nb = it.blockers.length, nw = it.warnings.length;
                body += '<div class="pvd-sec"><b>Dónde se usa</b><span>' + (nb + nw ? nb + ' bloquea' + (nb === 1 ? '' : 'n') + ' · ' + nw + ' aviso' + (nw === 1 ? '' : 's') : 'Sin dependencias') + '</span></div>' + depsHtml(it);
            } else {
                body += '<ul class="pvd-list">' + st.items.map(function (x) {
                    var why = x.blockers.length ? x.blockers[0].label : (opt === 'cancel' && !x.can_cancel ? 'Ya está cancelada' : '');
                    return '<li class="' + (why ? 'is-bad' : '') + '"><b>' + esc(x.label) + '</b><span>' + esc(why || x.meta) + '</span></li>';
                }).join('') + '</ul>';
            }
            body += '<div class="pvd-opts" role="radiogroup" aria-label="Qué hacer">' + ['cancel', 'del'].map(function (k) {
                var dis = !avail(k).length;
                var why = dis ? (k === 'del' && !C.canDelete ? 'Tu rol no puede eliminar cuentas por pagar.' : (k === 'cancel' && !C.canEdit ? 'Tu rol no puede cancelar cuentas por pagar.' : 'No se puede: tiene pagos aplicados' + (k === 'cancel' ? ' o ya está cancelada' : '') + '.')) : '';
                return '<button type="button" role="radio" class="pvd-opt" data-opt="' + k + '" aria-checked="' + (opt === k) + '"' + (dis ? ' disabled' : '') + '>' +
                    '<span class="pvd-dot"></span><span><b>' + esc(OPTS[k].n) + '</b><span>' + esc(why || OPTS[k].desc) + '</span></span></button>';
            }).join('') + '</div>';
            $('[data-body]').innerHTML = body;
            var ok = $('[data-ok]');
            ok.textContent = many ? O.ok + ' (' + okIds.length + ')' : O.ok;
            ok.disabled = st.busy || !okIds.length;
            $('[data-foot]').textContent = (opt === 'del' ? 'No se puede deshacer · ' : '') + 'Esc cancela · Enter confirma «' + ok.textContent + '» · ↑↓ cambia de opción';
        }
        function confirm() {
            if (st.busy || !st.items.length) return;
            var opt = cur(), okIds = avail(opt).map(function (x) { return x.id; });
            if (!okIds.length) return;
            st.busy = true; render();
            var req = opt === 'del'
                ? fetchJson(C.destroy, { method: 'DELETE', body: { ids: okIds } })
                : fetchJson(C.cancel, { method: 'POST', body: { ids: okIds } });
            req.then(function (res) {
                var d = res.data || {};
                if (!res.ok) { st.busy = false; render(); say(d.message || 'No se pudo completar.', 'bad'); return; }
                close(true);
                say(d.message || 'Listo', 'ok');
                if (o.onDone) o.onDone(opt === 'del' ? { deleted: d.deleted || [], cancelled: [] } : { deleted: [], cancelled: d.cancelled || [] });
            });
        }

        fetchJson(C.deps, { method: 'POST', body: { ids: ids } }).then(function (res) {
            if (!res.ok || !res.data) { close(true); say((res.data && res.data.message) || 'No se pudo revisar dónde se usa.', 'bad'); return; }
            st.items = res.data.items || [];
            if (!st.items.length) { close(true); say('Las cuentas por pagar ya no existen.', 'warn'); return; }
            render();
            var f = back.querySelector('[data-ok]:not([disabled])') || back.querySelector('[data-close]');
            if (f) f.focus();
        });
    }

    SAP.payablesDelete = { open: open };
})();
