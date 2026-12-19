/*
 * Logística v2 — diálogo «Eliminar» de Envíos, Recolecciones y Paqueterías (M.eliminar de Logistica-*.dc.html).
 * SAP.logisticsDelete.open({ ids, deps, destroy, noun: {one, many}, onDone(res) })
 *  1. POST deps {ids} → { items: [{id, label, meta, blockers: [texto], warnings: [texto]}], note, confirm, alternative }
 *     - blockers: lo que impide eliminar esa fila (p. ej. estatus «Incidencia», «34 envíos usan esta paquetería»).
 *     - confirm: texto que hay que escribir para confirmar (p. ej. el código de la paquetería; solo con una fila).
 *     - alternative: {label, url, body, message} acción en su lugar (Cancelar la recolección, Desactivar la paquetería).
 *  2. DELETE destroy {ids, confirm} → { deleted: [ids], skipped: [{id, label, reason}], message }.
 * Con varias filas se eliminan las que se pueden y se reportan las bloqueadas; si todas están bloqueadas, la acción
 * queda deshabilitada. Estilos del diálogo compartido (sap-del__*). Enter confirma · Esc cancela.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.logisticsDelete) return;

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function say(m, t, o) { if (SAP.status) SAP.status(m, t || 'info', o); }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

    function open(o) {
        o = o || {};
        var ids = (o.ids || []).map(Number).filter(Boolean);
        var N = o.noun || { one: 'registro', many: 'registros' };
        if (!ids.length || !SAP.fetchJson || !SAP.dialog) return;

        SAP.fetchJson(o.deps, { method: 'POST', body: { ids: ids } }).then(function (res) {
            if (!res.ok || !res.data) { say((res.data && res.data.message) || 'No se pudo revisar las dependencias.', 'bad'); return; }
            var d = res.data, items = d.items || [];
            if (!items.length) { say('Los registros ya no existen.', 'warn'); return; }
            var ok = items.filter(function (x) { return !(x.blockers || []).length; });
            var blocked = items.filter(function (x) { return (x.blockers || []).length; });
            var many = items.length > 1;
            var title = many ? 'Eliminar ' + plural(items.length, N.one, N.many) : '¿Eliminar «' + items[0].label + '»?';
            var lead = many
                ? (ok.length ? plural(ok.length, 'se elimina', 'se eliminan') + ' definitivamente' : 'Ninguno se puede eliminar') + (blocked.length ? '; ' + plural(blocked.length, 'queda', 'quedan') + ' sin eliminar por lo que bloquea' : '') + '.'
                : (blocked.length ? 'No se puede eliminar «' + items[0].label + '».' : 'Se eliminará definitivamente «' + items[0].label + '». No se puede deshacer.');

            var html = '<p class="sap-del__lead">' + esc(lead) + '</p>';
            if (many) {
                html += '<ul class="sap-del__list" aria-label="Registros a eliminar">' + items.map(function (x) {
                    return '<li>' + esc(x.label) + (x.meta ? ' <span>· ' + esc(x.meta) + '</span>' : '') + ((x.blockers || []).length ? ' <span class="lgx-del__no">· no se elimina: ' + esc(x.blockers[0]) + '</span>' : '') + '</li>';
                }).join('') + '</ul>';
            }
            var deps = [];
            if (!many) {
                (items[0].blockers || []).forEach(function (t) { deps.push({ t: t, block: true }); });
                (items[0].warnings || []).forEach(function (t) { deps.push({ t: t, block: false }); });
            } else {
                var seen = {};
                ok.forEach(function (x) { (x.warnings || []).forEach(function (t) { var k = t.replace(/^\d+\s/, '#'); if (!seen[k]) { seen[k] = 1; deps.push({ t: t, block: false }); } }); });
            }
            if (deps.length) {
                html += '<ul class="sap-del__deps">' + deps.map(function (x) {
                    return '<li class="sap-del__dep' + (x.block ? ' sap-del__dep--block' : '') + '"><b>' + (x.block ? 'Bloquea' : 'Aviso') + '</b><span>' + esc(x.t) + '</span></li>';
                }).join('') + '</ul>';
            }
            if (d.note) html += '<p class="sap-del__note">' + esc(d.note) + '</p>';
            var needConfirm = !many && d.confirm && ok.length;
            if (needConfirm) {
                html += '<label class="sap-label" for="lgx-del-confirm">Escribe «' + esc(d.confirm) + '» para confirmar</label>' +
                    '<input id="lgx-del-confirm" type="text" class="sap-input sap-confirm__input" autocomplete="off" data-del-confirm>';
            }
            var wrap = document.createElement('div');
            wrap.innerHTML = html;
            var input = wrap.querySelector('[data-del-confirm]');
            var alt = d.alternative;
            var done = false;
            var buttons = [];
            if (alt && !many) {
                buttons.push({ id: 'alt', label: alt.label, left: true, onClick: function () {
                    return SAP.fetchJson(alt.url, { method: alt.method || 'POST', body: alt.body || {} }).then(function (r) {
                        var rd = r.data || {};
                        if (!r.ok) { say(rd.message || 'No se pudo completar la acción.', 'bad'); return false; }
                        done = true;
                        say(rd.message || alt.message || 'Listo', 'ok');
                        if (o.onDone) o.onDone({ deleted: [], alternative: true });
                        return true;
                    });
                } });
            }
            buttons.push({ id: 'cancel', label: 'Cancelar' });
            buttons.push({ id: 'ok', label: many ? 'Eliminar (' + ok.length + ')' : 'Eliminar', primary: true, danger: true, disabled: !ok.length || !!needConfirm, onClick: function () {
                return SAP.fetchJson(o.destroy, { method: 'DELETE', body: { ids: ok.map(function (x) { return x.id; }), confirm: input ? input.value.trim() : null } }).then(function (r) {
                    var rd = r.data || {};
                    if (!r.ok) { say(rd.message || 'No se pudo eliminar.', 'bad'); return false; }
                    done = true;
                    var skipped = (rd.skipped || []).length + blocked.length;
                    say((rd.message || 'Eliminado') + (skipped ? ' · ' + plural(skipped, 'quedó', 'quedaron') + ' sin eliminar' : ''), skipped ? 'warn' : 'ok', { timeout: 9000 });
                    if (o.onDone) o.onDone({ deleted: rd.deleted || [] });
                    return true;
                });
            } });
            var h = SAP.dialog.open({
                title: title, content: wrap, layer: 'confirm', className: 'sap-dialog--delete', buttons: buttons,
                onClose: function () { if (!done) say('No se eliminó nada', 'info'); }
            });
            var left = h.footer && h.footer.querySelector('.sap-dialog__foot-left');
            if (left && !alt) {
                var hs = document.createElement('span');
                hs.className = 'sap-del__help';
                hs.textContent = ok.length ? 'Enter confirma · Esc cancela' : 'Resuelve lo que bloquea para poder continuar · Esc cierra';
                left.appendChild(hs);
            }
            if (!ok.length) h.buttons.ok.title = 'No se puede: ' + blocked.map(function (x) { return x.blockers[0]; }).join(' · ');
            if (input) {
                input.addEventListener('input', function () { h.buttons.ok.disabled = input.value.trim() !== String(d.confirm); });
                setTimeout(function () { input.focus(); }, 20);
            } else {
                setTimeout(function () { try { (ok.length ? h.buttons.ok : h.buttons.cancel).focus(); } catch (e) {} }, 20);
            }
            h.el.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter' || e.shiftKey || e.ctrlKey || e.altKey || e.defaultPrevented) return;
                if (e.target.tagName === 'BUTTON' && e.target !== h.buttons.ok) return;
                if (h.buttons.ok.disabled) return;
                e.preventDefault();
                h.buttons.ok.click();
            });
        });
    }

    SAP.logisticsDelete = { open: open };
})();
