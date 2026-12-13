/*
 * Negocios v2 — «Marcar como ganado / perdido» (Negocios-vista.dc.html, modal won|lost).
 * DealsV2.openClose(kind, ids, { deals:[{id, folio, name, amount}], onDone(res), onUndo() })
 *   kind 'won'  → Notas opcionales, CTA verde «Marcar ganado».
 *   kind 'lost' → «Motivo de pérdida *» obligatorio + Notas, CTA rojo «Marcar perdido».
 * POST deals-v2.close → la barra de estado muestra el mensaje con «Deshacer» (regresa cada negocio
 * a su etapa anterior con deals-v2.move). Parcial: admin/deals-v2/partials/close-dialog.blade.php.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-deals-close]');
    var DV = window.DealsV2 = window.DealsV2 || {};
    if (!root) return;

    var I_WON = 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM9 12l2 2 4-4';
    var I_LOST = 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6';
    var $ = function (s) { return root.querySelector(s); };
    var money = function (n) { return '$' + Math.round(+n || 0).toLocaleString('es-MX'); };
    var state = null;
    var prevFocus = null;

    function status(msg, tone, opts) { if (window.SAP && SAP.status) SAP.status(msg, tone || 'info', opts); }
    function fetchJson(url, opts) {
        if (window.SAP && SAP.fetchJson) return SAP.fetchJson(url, opts);
        var m = document.querySelector('meta[name="csrf-token"]');
        return fetch(url, { method: opts.method, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': m ? m.content : '' }, body: JSON.stringify(opts.body) })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, status: r.status, data: d }; }); });
    }

    function sync() {
        var lost = state.kind === 'lost';
        var dis = lost && !$('[data-dc-reason]').value;
        var ok = $('[data-dc-ok]');
        ok.disabled = dis || state.busy;
        ok.style.opacity = dis ? '0.5' : '1';
        ok.style.cursor = dis ? 'not-allowed' : 'pointer';
        $('[data-dc-reason]').classList.toggle('is-missing', dis);
    }

    function open(kind, ids, opts) {
        opts = opts || {};
        ids = (ids || []).map(Number).filter(Boolean);
        if (!ids.length) { status('Selecciona negocios o abre uno', 'warn'); return; }
        state = { kind: kind === 'lost' ? 'lost' : 'won', ids: ids, opts: opts, busy: false };
        var lost = state.kind === 'lost';
        var L = (opts.deals || []).filter(function (d) { return ids.indexOf(+d.id) >= 0; });
        var names = L.length === 1 ? L[0].folio + ' · ' + L[0].name : (L.length ? L.map(function (d) { return d.folio; }).join(', ') : ids.length + ' negocios');
        var sum = L.reduce(function (s, d) { return s + (+d.amount > 0 ? +d.amount : 0); }, 0);
        $('[data-dc-title]').textContent = (lost ? 'Marcar como perdido' : 'Marcar como ganado') + (ids.length > 1 ? ' · ' + ids.length + ' negocios' : '');
        $('[data-dc-sub]').textContent = names + (L.length ? ' · ' + money(sum) : '');
        $('[data-dc-icon]').className = 'dv2-mdl__icon ' + (lost ? 'is-bad' : 'is-ok');
        $('[data-dc-icon-path]').setAttribute('d', lost ? I_LOST : I_WON);
        $('[data-dc-lost]').hidden = !lost;
        $('[data-dc-reason]').value = '';
        $('[data-dc-notes]').value = '';
        $('[data-dc-notes]').placeholder = lost ? '¿Qué pasó? Ej.: eligieron un equipo de menor capacidad' : 'Ej.: firmaron contrato, anticipo del 40 % el 15 dic';
        $('[data-dc-err]').hidden = true;
        var ok = $('[data-dc-ok]');
        ok.textContent = lost ? 'Marcar perdido' : 'Marcar ganado';
        ok.className = 'dv2-mdl__ok ' + (lost ? 'is-bad' : 'is-ok');
        sync();
        prevFocus = document.activeElement;
        root.hidden = false;
        setTimeout(function () { (lost ? $('[data-dc-reason]') : $('[data-dc-notes]')).focus(); }, 0);
    }

    function close(cancelled) {
        if (!state) return;
        root.hidden = true;
        var o = state.opts;
        state = null;
        if (prevFocus && prevFocus.focus) { try { prevFocus.focus(); } catch (e) { /* nada */ } }
        if (cancelled) {
            status('Cancelado · el negocio se queda en su etapa', 'info');
            if (o.onCancel) o.onCancel();
        }
    }

    function undo(previous, o) {
        var moveUrl = root.getAttribute('data-move-url');
        var ids = Object.keys(previous || {});
        if (!ids.length) return;
        Promise.all(ids.map(function (id) {
            return fetchJson(moveUrl.replace('__ID__', id), { method: 'POST', body: { to_stage_id: previous[id] } });
        })).then(function (rs) {
            var bad = rs.filter(function (r) { return !r.ok; });
            if (bad.length) status((bad[0].data && bad[0].data.message) || 'No se pudo deshacer.', 'bad');
            else status(o.kind === 'won' ? 'Se deshizo «Ganado»' : 'Se deshizo «Perdido»', 'info');
            if (o.onUndo) o.onUndo(); else if (o.onDone) o.onDone(null);
        });
    }

    function submit() {
        if (!state || state.busy) return;
        var lost = state.kind === 'lost';
        var reason = $('[data-dc-reason]').value;
        if (lost && !reason) { sync(); return; }
        state.busy = true; sync();
        var s = state;
        fetchJson(root.getAttribute('data-url'), { method: 'POST', body: { ids: s.ids, result: s.kind, lost_reason: lost ? reason : null, notes: $('[data-dc-notes]').value } })
            .then(function (res) {
                s.busy = false;
                if (!res.ok) {
                    var msg = (res.data && res.data.message) || 'No se pudo cerrar el negocio.';
                    var err = $('[data-dc-err]'); err.textContent = msg; err.hidden = false;
                    if (state) sync();
                    status(msg, 'bad');
                    return;
                }
                var d = res.data || {};
                var info = { kind: s.kind, onUndo: s.opts.onUndo, onDone: s.opts.onDone };
                close(false);
                status(d.message, d.tone === 'warn' ? 'warn' : (d.tone === 'info' ? 'info' : 'ok'),
                    d.closed ? { actions: [{ label: 'Deshacer', onClick: function () { undo(d.previous, info); } }] } : {});
                d.ids = d.ids || (d.deals || []).map(function (x) { return x.id; });
                if (s.opts.onDone) s.opts.onDone(d);
                try { window.dispatchEvent(new CustomEvent('deals-v2:changed', { detail: { kind: d.closed ? s.kind : 'none', ids: d.ids } })); } catch (x) { /* nada */ }
            });
    }

    $('[data-dc-reason]').addEventListener('change', sync);
    $('[data-dc-ok]').addEventListener('click', submit);
    $('[data-dc-cancel]').addEventListener('click', function () { close(true); });
    root.addEventListener('mousedown', function (e) { if (e.target === root) close(true); });
    root.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(true); }
        else if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); submit(); }
    });

    DV.openClose = open;
    DV.closeDialogOpen = function () { return !!state; };
})();
