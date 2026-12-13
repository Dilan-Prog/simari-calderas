/*
 * Eliminar — Tareas v2. Diálogo del diseño (VentasCRM-tasks.dc.html, pantalla «eliminar»: modo papelera, alternativa
 * «Completar en su lugar», dependencias que solo avisan). Lo usan la ficha y la vista general (LIST).
 *
 *   window.TasksDelete.open({id, folio, title, onDone})
 *     · GET  dependencias  → tarjeta de la tarea, «Dónde se usa» (avisos; nada bloquea) y dos opciones:
 *         «Completar en su lugar» (recomendada y preseleccionada si la tarea está abierta) → POST completar;
 *         «Eliminar» (borrado lógico, queda en «Todas» como «Eliminada por …») → DELETE.
 *     · Al eliminar: barra de estado + toast con «Deshacer» → POST restaurar.
 *     · onDone({kind: 'deleted'|'restored'|'completed', id, message, task?}).
 *
 * Depende de sap-shell.js (window.SAP). Configuración: #tasksV2DeleteConfig (partial tasks-v2/partials/delete-dialog).
 * Estilos: deals-io.css (clases dv2-del del diálogo de eliminar del sistema).
 */
(function () {
    'use strict';
    if (window.TasksDelete && window.TasksDelete.open) return;

    var cfgEl = document.getElementById('tasksV2DeleteConfig');
    if (!cfgEl || !window.SAP || !SAP.dialog) return;

    var tpl = function (attr, id) { return String(cfgEl.getAttribute(attr) || '').replace('__ID__', encodeURIComponent(id)); };
    var esc = SAP.util.esc;
    var el = SAP.util.el;

    var I = {
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        x: 'M18 6 6 18M6 6l12 12',
        task: 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11',
        warn: 'm21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3ZM12 9v4M12 17h.01'
    };
    var TONE = { open: 'info', pending: 'warn', in_progress: 'warn', in_review: 'info', closed: 'ok' };

    function svg(d, size, sw) {
        return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) +
            '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>';
    }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
    function finish(o, res) {
        SAP.util.emit('tasks-v2:changed', res);
        if (o && typeof o.onDone === 'function') o.onDone(res);
    }

    /** Cabecera del diseño sobre el diálogo genérico: ícono rojo, título + subtítulo y ✕. */
    function dress(h) {
        var head = h.el.querySelector('.sap-dialog__head');
        var title = h.el.querySelector('.sap-dialog__title');
        var ico = el('span', { class: 'dv2-del__ico' });
        ico.innerHTML = svg(I.trash, 18);
        head.insertBefore(ico, head.firstChild);
        var wrap = el('div', { class: 'dv2-del__titles' });
        head.insertBefore(wrap, title);
        wrap.appendChild(title);
        var sub = el('span', { class: 'dv2-del__sub' });
        wrap.appendChild(sub);
        var x = h.el.querySelector('.sap-dialog__x');
        x.innerHTML = svg(I.x, 18);
        x.setAttribute('aria-label', 'Cerrar sin eliminar');
        var foot = el('span', { class: 'dv2-del__foot' });
        h.el.querySelector('.sap-dialog__foot-left').appendChild(foot);
        return { title: title, sub: sub, foot: foot };
    }

    function depItem(d) {
        return '<li class="dv2-del__dep"><span class="dv2-del__depico">' + svg(I.warn, 15) + '</span><div class="dv2-del__depbody">' +
            '<div class="dv2-del__deptop"><b>' + esc(d.label) + '</b><span class="dv2-del__kind">Aviso</span></div>' +
            '<span class="dv2-del__effect">' + esc(d.effect || 'No impide; se conserva como está.') + '</span></div></li>';
    }
    function radio(id, checked, disabled, title, text, extra, why) {
        return '<button type="button" role="radio" class="dv2-del__opt" data-opt="' + id + '" aria-checked="' + (checked ? 'true' : 'false') + '"' + (disabled ? ' disabled' : '') + '>' +
            '<span class="dv2-del__dot" aria-hidden="true"><span></span></span>' +
            '<span class="dv2-del__optbody"><span class="dv2-del__opttop"><b>' + esc(title) + '</b>' + (extra || '') + '</span>' +
            '<span class="dv2-del__opttext">' + esc(text) + '</span>' + (why || '') + '</span></button>';
    }

    function announceDeleted(message, id, undoUrl, o) {
        var undo = function () {
            SAP.fetchJson(undoUrl || tpl('data-restore-url', id), { method: 'POST', body: {} }).then(function (r) {
                if (!r.ok) { SAP.status((r.data && r.data.message) || 'Ya no se puede deshacer.', 'bad'); return; }
                SAP.status((r.data && r.data.message) || 'Tarea restaurada', 'ok');
                finish(o, { kind: 'restored', id: id, message: r.data && r.data.message, task: r.data && r.data.task });
            });
        };
        SAP.status(message + ' · Deshacer', 'ok', { actions: [{ label: 'Deshacer', onClick: undo }] });
        if (SAP.toast) SAP.toast(message, { tone: 'ok', title: 'Eliminada', timeout: 8000, action: { label: 'Deshacer', onClick: undo } });
    }

    function open(o) {
        o = o || {};
        var id = Number(o.id);
        if (!id) { SAP.status('Eliminar: elige una tarea', 'warn'); return; }

        var acted = false;
        var h = SAP.dialog.open({
            title: '¿Eliminar?', className: 'dv2-del', layer: 'dialog',
            content: '<div class="dv2-del__loading">Revisando qué se afecta…</div>',
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Eliminar', disabled: true, onClick: function () { return false; } }
            ],
            onClose: function () { if (!acted) SAP.status('No se eliminó nada', 'info'); }
        });
        h.el.setAttribute('role', 'alertdialog');
        var p = dress(h);
        var ok = h.buttons.ok;
        ok.className = 'sap-btn dv2-del__ok dv2-del__ok--del';
        var st = { data: null, opt: 'del' };
        p.title.textContent = '¿Eliminar «' + (o.folio ? o.folio + ' · ' : '') + (o.title || '') + '»?';
        p.sub.textContent = 'Antes de confirmar, el sistema revisó qué se afecta.';

        SAP.fetchJson(tpl('data-dependencies-url', id)).then(function (r) {
            if (!r.ok || !r.data) {
                h.body.innerHTML = '<div class="dv2-del__error">' + esc(r.status === 404 ? 'Ya no existe o alguien más la eliminó.' : ((r.data && r.data.message) || 'No se pudo revisar qué se afecta.')) + '</div>';
                return;
            }
            st.data = r.data;
            st.opt = r.data.alternative && r.data.alternative.available ? 'alt' : 'del';
            render();
        });

        function render() {
            var d = st.data, t = d.task, alt = d.alternative || {};
            var n = (d.warnings || []).length;
            p.title.textContent = '¿Eliminar «' + t.label + '»?';
            p.foot.textContent = 'Esc cancela · Enter confirma la opción elegida';
            var card = '<div class="dv2-del__card"><span class="dv2-del__thumb" aria-hidden="true">' + svg(I.task, 20, 1.6) + '</span>' +
                '<div class="dv2-del__cardbody"><div class="dv2-del__cardtop"><b>' + esc(t.label) + '</b>' +
                '<span class="dv2-del__st dv2-del__st--' + (TONE[t.status] || 'info') + '"><span></span>' + esc(t.status_label) + '</span></div>' +
                '<span class="dv2-del__meta">' + esc(t.meta) + '</span></div></div>';
            var deps = '<div class="dv2-del__sec"><div class="dv2-del__sechead"><span class="dv2-del__sect">Qué se afecta</span><span class="dv2-del__secsum">' +
                (n ? '0 bloquean · ' + plural(n, 'aviso', 'avisos') : 'Sin dependencias') + '</span></div>' +
                (n ? '<ul class="dv2-del__deps">' + d.warnings.map(depItem).join('') + '</ul>' : '<div class="dv2-del__none">No tiene dependencias.</div>') + '</div>';
            var opts = '<div class="dv2-del__opts" role="radiogroup" aria-label="Qué hacer con la tarea"><span class="dv2-del__sect">¿Qué quieres hacer?</span>' +
                radio('alt', st.opt === 'alt', !alt.available, alt.label || 'Completar en su lugar',
                    'Pasa la tarea a «Cerrada» y conserva su historial. Se puede reabrir cuando quieras.',
                    '<span class="dv2-del__rec">Recomendado</span>', !alt.available ? '<span class="dv2-del__why">' + esc(alt.why || 'No aplica.') + '</span>' : '') +
                radio('del', st.opt === 'del', false, 'Eliminar', d.note || 'Borrado lógico: queda en la vista «Todas» como «Eliminada por …»; «Deshacer» la regresa.') +
                '</div>';
            h.body.innerHTML = card + deps + opts;
            ok.disabled = false;
            if (st.opt === 'alt') { ok.textContent = alt.label || 'Completar en su lugar'; ok.className = 'sap-btn dv2-del__ok dv2-del__ok--alt'; }
            else { ok.textContent = 'Eliminar'; ok.className = 'sap-btn dv2-del__ok dv2-del__ok--del'; }
        }

        h.body.addEventListener('click', function (e) {
            var b = e.target.closest('[data-opt]');
            if (!b || b.disabled || !st.data) return;
            st.opt = b.getAttribute('data-opt');
            render();
            var again = h.body.querySelector('[data-opt="' + st.opt + '"]');
            if (again) again.focus();
        });
        h.el.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || e.defaultPrevented) return;
            var t = e.target;
            if (t && (t.tagName === 'A' || t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || (t.tagName === 'BUTTON' && t !== ok && !t.hasAttribute('data-opt')))) return;
            if (ok.disabled) return;
            e.preventDefault();
            ok.click();
        });

        ok.onclick = function () {
            if (ok.disabled || !st.data) return;
            ok.disabled = true;
            if (st.opt === 'alt') {
                var url = (st.data.alternative && st.data.alternative.url) || tpl('data-complete-url', id);
                SAP.fetchJson(url, { method: 'POST', body: {} }).then(function (r) {
                    if (!r.ok) { ok.disabled = false; SAP.status((r.data && r.data.message) || 'No se pudo completar.', 'bad'); return; }
                    acted = true;
                    h.close('done');
                    SAP.status(r.data.message, 'ok', { timeout: 8000 });
                    finish(o, { kind: 'completed', id: id, message: r.data.message, task: r.data.task });
                });
                return;
            }
            SAP.fetchJson(tpl('data-destroy-url', id), { method: 'DELETE' }).then(function (r) {
                if (!r.ok) { ok.disabled = false; SAP.status((r.data && r.data.message) || 'No se pudo eliminar.', 'bad'); return; }
                acted = true;
                h.close('done');
                announceDeleted(r.data.message, id, r.data.undo_url, o);
                finish(o, { kind: 'deleted', id: id, message: r.data.message, undo_url: r.data.undo_url });
            });
        };
    }

    window.TasksDelete = { open: open };
})();
