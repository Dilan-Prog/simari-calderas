/*
 * Negocios v2 · «Agendar tarea» — DealsV2.openTaskDialog(dealId, {onDone(task)}).
 * Diálogo SAP (SAP.dialog) con Título *, Vence (fecha + hora), Prioridad (Baja | Media | Alta), Responsable
 * (F4 de usuarios, por omisión quien agenda) y Descripción. Guarda en admin.deals-v2.tasks.store; la tarea queda
 * en el módulo Tareas ligada al negocio. Configuración: window.DV2_TASK_CONFIG (partials/task-dialog.blade.php).
 */
(function () {
    'use strict';
    var DV = window.DealsV2 = window.DealsV2 || {};
    if (DV.openTaskDialog) return;

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    var LUPA = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3"></path></svg>';

    function open(dealId, opts) {
        opts = opts || {};
        var C = window.DV2_TASK_CONFIG || {};
        var SAP = window.SAP;
        if (!SAP || !SAP.dialog || !C.storeUrl) return null;
        var owner = C.me ? { id: C.me.id, label: C.me.label } : null;
        var prio = 'media';
        var pr = C.priorities || { baja: 'Baja', media: 'Media', alta: 'Alta' };

        var wrap = document.createElement('div');
        wrap.className = 'dv2t';
        wrap.innerHTML =
            '<div class="dv2t__f"><label class="dv2t__l" for="dv2tTitle">Título<span class="dv2t__req"> *</span></label>' +
            '<input id="dv2tTitle" class="dv2t__in" maxlength="255" autocomplete="off" autofocus placeholder="Ej. Llamar para confirmar recepción de la propuesta">' +
            '<span class="dv2t__msg" data-msg="title" hidden></span></div>' +
            '<div class="dv2t__f"><span class="dv2t__l">Vence</span><div class="dv2t__row">' +
            '<input type="date" class="dv2t__in" id="dv2tDate" aria-label="Fecha de vencimiento" data-sap-date data-title="Vence"><input type="time" class="dv2t__in" id="dv2tTime" aria-label="Hora" value="09:00"></div>' +
            '<span class="dv2t__msg" data-msg="due_date" hidden></span></div>' +
            '<div class="dv2t__f"><span class="dv2t__l" id="dv2tPrioL">Prioridad</span><div class="dv2t__seg" role="radiogroup" aria-labelledby="dv2tPrioL">' +
            Object.keys(pr).map(function (k) { return '<button type="button" role="radio" data-prio="' + esc(k) + '" aria-checked="' + (k === prio ? 'true' : 'false') + '">' + esc(pr[k]) + '</button>'; }).join('') +
            '</div></div>' +
            '<div class="dv2t__f"><label class="dv2t__l" for="dv2tOwner">Responsable</label><span class="dv2t__owner">' +
            '<input id="dv2tOwner" class="dv2t__in" readonly placeholder="Sin asignar (F4)" value="' + esc(owner ? owner.label : '') + '" title="Clic, doble clic o F4 para buscar responsable">' +
            '<button type="button" tabindex="-1" aria-label="Buscar responsable (F4)" title="Buscar responsable (F4)" data-owner-open>' + LUPA + '</button></span>' +
            '<span class="dv2t__msg" data-msg="assigned_to" hidden></span></div>' +
            '<div class="dv2t__f"><label class="dv2t__l" for="dv2tDesc">Descripción</label><textarea id="dv2tDesc" class="dv2t__in" rows="3"></textarea></div>';

        var ownerIn = wrap.querySelector('#dv2tOwner');
        function pickOwner() {
            SAP.f4.open({
                title: 'Seleccionar responsable', entity: 'owners', url: C.ownersUrl,
                selected: owner ? [String(owner.id)] : [], clearLabel: 'Sin asignar',
                onSelect: function (rows) { owner = rows[0] ? { id: rows[0].id, label: rows[0].label } : null; ownerIn.value = owner ? owner.label : ''; },
                onClear: function () { owner = null; ownerIn.value = ''; },
                onClose: function () { try { ownerIn.focus(); } catch (e) {} }
            });
        }
        ownerIn.addEventListener('click', pickOwner);
        ownerIn.addEventListener('dblclick', pickOwner);
        ownerIn.addEventListener('keydown', function (e) {
            if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown') || e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); pickOwner(); }
            else if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); owner = null; ownerIn.value = ''; }
        });
        wrap.querySelector('[data-owner-open]').addEventListener('click', pickOwner);
        wrap.querySelectorAll('[data-prio]').forEach(function (b) {
            b.addEventListener('click', function () {
                prio = b.getAttribute('data-prio');
                wrap.querySelectorAll('[data-prio]').forEach(function (x) { x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
            });
        });

        function showErrors(errors) {
            wrap.querySelectorAll('[data-msg]').forEach(function (m) { m.hidden = true; m.textContent = ''; });
            wrap.querySelectorAll('.dv2t__in').forEach(function (i) { i.classList.remove('is-err'); });
            Object.keys(errors || {}).forEach(function (k) {
                var m = wrap.querySelector('[data-msg="' + (k === 'due_time' ? 'due_date' : k) + '"]');
                if (m) { m.hidden = false; m.textContent = errors[k][0]; }
                if (k === 'title') wrap.querySelector('#dv2tTitle').classList.add('is-err');
            });
        }

        var h = SAP.dialog.open({
            title: 'Agendar tarea',
            hint: 'Queda en Tareas, ligada al negocio',
            content: wrap,
            width: '520px',
            buttons: [
                { id: 'cancel', label: 'Cancelar', onClick: function () {} },
                { id: 'ok', label: 'Agendar tarea', primary: true, onClick: function () {
                    var title = wrap.querySelector('#dv2tTitle').value.trim();
                    if (!title) { showErrors({ title: ['Escribe el título de la tarea.'] }); wrap.querySelector('#dv2tTitle').focus(); return false; }
                    // Fecha SAP (DD/MM/AAAA, sap-datepicker.js): un texto inválido no se envía.
                    if (SAP.date && SAP.date.check && SAP.date.check(wrap)) return false;
                    var date = wrap.querySelector('#dv2tDate').value, time = wrap.querySelector('#dv2tTime').value;
                    var body = { title: title, priority: prio, description: wrap.querySelector('#dv2tDesc').value, assigned_to: owner ? owner.id : '' };
                    if (date) { body.due_date = date; if (time) body.due_time = time; }
                    return SAP.fetchJson(C.storeUrl.replace('__ID__', encodeURIComponent(dealId)), { method: 'POST', body: body }).then(function (r) {
                        if (r.status === 422) { showErrors(r.data && r.data.errors); return false; }
                        if (!r.ok) { if (SAP.status) SAP.status((r.data && r.data.message) || 'No se pudo agendar la tarea.', 'bad'); return false; }
                        if (SAP.status) SAP.status(r.data.message, 'ok', { timeout: 8000 });
                        if (SAP.util && SAP.util.emit) SAP.util.emit('deals-v2:changed', { kind: 'task', ids: [dealId] });
                        if (typeof opts.onDone === 'function') opts.onDone(r.data.task);
                        return true;
                    });
                } }
            ]
        });
        wrap.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); h.buttons.ok.click(); }
        });
        return h;
    }

    DV.openTaskDialog = open;
})();
