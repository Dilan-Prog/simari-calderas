/*
 * Pipelines v2 — Ficha Ver / Crear / Editar (VentasCRM-pipeline.dc.html; mismo motor que clients-ficha.js).
 * Datos generales (Nombre, Tipo, Pipeline predeterminado, Activo), Etapas (tabla con arrastrar y ↑ ↓ para
 * reordenar, «+ Agregar etapa», quitar con etapa destino si tiene negocios, y «Etapa seleccionada»: Nombre,
 * Probabilidad (%), Límite WIP, Tipo de cierre, Campos obligatorios para entrar), Vista previa del embudo y
 * Validaciones en vivo. Guardar manda {name, channel, is_default, is_active, stages[], removed[]} al servidor
 * (PipelineService::createPipeline / updatePipeline); Deshacer / Rehacer por instantáneas; Vista previa
 * «Kanban de negocios»; Copiar (duplicar), Eliminar (PipelinesDelete) y Plantillas.
 */
(function () {
    'use strict';
    var C = window.PIPELINES_FICHA;
    var SAP = window.SAP = window.SAP || {};
    if (!C) return;

    var $ = function (id) { return document.getElementById(id); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var hhmm = function () { var d = new Date(); return d.getHours() + ':' + String(d.getMinutes()).padStart(2, '0'); };
    var intf = new Intl.NumberFormat('es-MX');
    var MODE = C.mode;
    var EDITING = MODE !== 'ver';
    var form = $('pvfForm');
    var TAB_ORDER = ['general', 'etapas', 'embudo', 'validaciones'];
    var IC = {
        grip: 'M9 12h.01M9 5h.01M9 19h.01M15 12h.01M15 5h.01M15 19h.01',
        up: 'm18 15-6-6-6 6',
        down: 'm6 9 6 6 6-6',
        x: 'M18 6 6 18M6 6l12 12'
    };
    function svg(d, w, sw) { return '<svg width="' + w + '" height="' + w + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>'; }
    function plural(n, one, many) { return intf.format(n) + ' ' + (n === 1 ? one : many); }
    function chip(text, tone) {
        var t = C.tones[tone] || C.tones.neu;
        return '<span class="sap-mt__chip" style="background:' + t[1] + ';color:' + t[0] + '"><span class="sap-mt__dot" style="background:' + t[2] + '" aria-hidden="true"></span>' + esc(text) + '</span>';
    }
    function kindLabel(k) { return (C.kinds[k] || C.kinds.open).label; }
    function kindTone(k) { return (C.kinds[k] || C.kinds.open).tone; }
    function fieldsLabel(list) { return (list || []).map(function (k) { return C.fields[k] || k; }).join(', '); }
    function f4w(k) { return $('fld-' + k); }
    function fieldBox(k) { return form && form.querySelector('.pvf-f[data-field="' + k + '"]'); }

    // ---------- estado ----------
    var uid = 0;
    function norm(s) {
        return {
            key: 'k' + (++uid), id: s.id || null, name: s.name || '', probability: s.probability == null ? '' : String(s.probability),
            kind: s.kind || 'open', wip_limit: s.wip_limit == null ? '' : String(s.wip_limit), required_fields: (s.required_fields || []).slice(),
            deals: +s.deals || 0, trashed: +s.trashed || 0
        };
    }
    var vals = { name: C.values.name || '', channel: C.values.channel || 'deals', is_default: !!C.values.is_default, is_active: !!C.values.is_active };
    var stages = (C.stages || []).map(norm);
    var removed = [];      // [{id, name, n, target_id, target_label}]
    var sel = stages.length ? 0 : -1;
    // «Aplicar plantilla»: las etapas actuales que no quedan en la lista se quitan al guardar.
    if (MODE === 'editar') {
        var keep = stages.map(function (s) { return s.id; }).filter(Boolean);
        (C.current || []).forEach(function (s) {
            if (keep.indexOf(s.id) === -1) removed.push({ id: s.id, name: s.name, n: (+s.deals || 0) + (+s.trashed || 0), target_id: null, target_label: null });
        });
    }

    function read() {
        return {
            name: vals.name, channel: vals.channel, is_default: vals.is_default, is_active: vals.is_active,
            stages: stages.map(function (s) { return Object.assign({}, s, { required_fields: s.required_fields.slice() }); }),
            removed: removed.map(function (r) { return Object.assign({}, r); }), sel: sel
        };
    }
    function key(v) {
        return JSON.stringify({ n: v.name.trim(), c: v.channel, d: v.is_default, a: v.is_active, r: v.removed.map(function (r) { return [r.id, r.target_id]; }),
            s: v.stages.map(function (s) { return [s.id, s.name, s.probability, s.kind, s.wip_limit, s.required_fields.join(',')]; }) });
    }
    function write(v) {
        vals = { name: v.name, channel: v.channel, is_default: v.is_default, is_active: v.is_active };
        stages = v.stages.map(function (s) { return Object.assign({}, s, { required_fields: s.required_fields.slice() }); });
        removed = v.removed.map(function (r) { return Object.assign({}, r); });
        sel = Math.min(v.sel, stages.length - 1);
        paintGeneral();
        renderAll();
        afterChange(true);
    }

    // ---------- Datos generales ----------
    function paintGeneral() {
        var n = $('fld-name'); if (n && n.value !== vals.name) n.value = vals.name;
        setSwitch('is_default', vals.is_default);
        setSwitch('is_active', vals.is_active);
        var ch = f4w('channel');
        if (ch && ch.hasAttribute('data-sap-f4') && SAP.f4 && SAP.f4.field) {
            SAP.f4.field.set(ch, [{ id: vals.channel, label: C.channels[vals.channel] || vals.channel }], true);
        }
    }
    function setSwitch(k, on) {
        var b = $('fld-' + k);
        if (!b) return;
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        var l = b.querySelector('[data-sw-label]');
        if (l) l.textContent = on ? b.getAttribute('data-on') : b.getAttribute('data-off');
    }
    if (EDITING && form) {
        var nameIn = $('fld-name');
        if (nameIn) nameIn.addEventListener('input', function () { vals.name = nameIn.value; afterChange(); });
        ['is_default', 'is_active'].forEach(function (k) {
            var b = $('fld-' + k);
            if (b) b.addEventListener('click', function () { vals[k] = !vals[k]; setSwitch(k, vals[k]); afterChange(); });
        });
        var chW = f4w('channel');
        if (chW) chW.addEventListener('sap:f4-change', function (e) {
            var r = e.detail && e.detail.rows && e.detail.rows[0];
            vals.channel = r ? String(r.id) : 'deals';
            afterChange();
        });
    }

    // ---------- Etapas: tabla ----------
    var body = $('pvfStagesBody');
    function stageErrors(i) { return errors.filter(function (e) { return e.si === i; }); }
    function renderStages() {
        if (!body) return;
        body.innerHTML = stages.map(function (s, i) {
            var hasErr = stageErrors(i).length > 0;
            return '<tr class="sap-mt__tr pvf-st' + (i === sel ? ' is-sel' : '') + (hasErr ? ' has-err' : '') + '" data-si="' + i + '" aria-selected="' + (i === sel) + '"' + (EDITING ? ' draggable="true"' : '') + '>' +
                (EDITING ? '<td class="pvf-st__grip" title="Arrastra para reordenar">' + svg(IC.grip, 14) + '</td>' : '') +
                '<td class="is-right is-mono">' + (i + 1) + '</td>' +
                '<td class="is-bold">' + esc(s.name || '(sin nombre)') + (s.id ? '' : ' <span class="pvf-st__new">nueva</span>') + '</td>' +
                '<td class="is-right is-mono">' + esc(s.probability === '' ? '—' : s.probability + ' %') + '</td>' +
                '<td>' + chip(kindLabel(s.kind), kindTone(s.kind)) + '</td>' +
                '<td class="is-right is-mono">' + esc(s.wip_limit === '' ? '—' : s.wip_limit) + '</td>' +
                '<td class="is-right is-mono">' + intf.format(s.deals) + '</td>' +
                (EDITING ? '<td class="pvf-st__acts">' +
                    '<button type="button" class="pvf-st__btn" data-st-up="' + i + '" aria-label="Subir «' + esc(s.name) + '»"' + (i === 0 ? ' disabled' : '') + '>' + svg(IC.up, 14) + '</button>' +
                    '<button type="button" class="pvf-st__btn" data-st-down="' + i + '" aria-label="Bajar «' + esc(s.name) + '»"' + (i === stages.length - 1 ? ' disabled' : '') + '>' + svg(IC.down, 14) + '</button>' +
                    '<button type="button" class="pvf-st__btn is-danger" data-st-del="' + i + '" aria-label="Quitar «' + esc(s.name) + '»" title="Quitar etapa">' + svg(IC.x, 14) + '</button></td>' : '') +
                '</tr>';
        }).join('');
        var empty = $('pvfStagesEmpty'); if (empty) empty.hidden = stages.length > 0;
        var cnt = $('pvfStagesCount'); if (cnt) cnt.textContent = plural(stages.length, 'etapa', 'etapas') + (removed.length ? ' · ' + plural(removed.length, 'por quitar al guardar', 'por quitar al guardar') : '');
        var s = stages[sel];
        var sl = $('pvfStagesSel'); if (sl) sl.textContent = s ? 'Seleccionada: ' + (sel + 1) + ' · ' + (s.name || '(sin nombre)') : '';
        renderRemoved();
    }
    /** «Se quitan al guardar»: con negocios, eligen la etapa destino (F4); «Conservar» la regresa a la tabla. */
    var remBox = $('pvfRemoved');
    function renderRemoved() {
        if (!remBox) return;
        remBox.hidden = !removed.length;
        if (!removed.length) { remBox.innerHTML = ''; return; }
        remBox.innerHTML = '<div class="pvf-removed__h"><b>Se quitan al guardar</b><span>' + plural(removed.length, 'etapa', 'etapas') + '</span></div><ul>' + removed.map(function (r, i) {
            var need = r.n > 0;
            var bad = need && !r.target_id;
            return '<li class="pvf-removed__row' + (bad ? ' is-bad' : '') + '"><span class="pvf-removed__t"><b>' + esc(r.name) + '</b>' +
                '<span>' + (need ? plural(r.n, 'negocio', 'negocios') + (r.target_id ? ' pasan a «' + esc(r.target_label) + '»' : ': elige a qué etapa moverlos') : 'Sin negocios') + '</span></span>' +
                (need ? '<button type="button" class="pvf-removed__btn" data-rm-target="' + i + '">' + (r.target_id ? 'Cambiar destino' : 'Elegir etapa destino (F4)') + '</button>' : '') +
                '<button type="button" class="pvf-removed__btn is-ghost" data-rm-keep="' + i + '">Conservar</button></li>';
        }).join('') + '</ul>';
    }
    function pickRemovedTarget(r, cb) {
        var exclude = removed.map(function (x) { return x.id; });
        SAP.f4.open({
            title: 'Mover ' + plural(r.n, 'negocio', 'negocios') + ' de «' + r.name + '» a',
            url: C.f4.replace('__ENTITY__', 'stages'),
            params: { pipeline_id: C.id, exclude: exclude },
            multi: false,
            onSelect: function (rows) { var x = rows && rows[0]; if (x) cb({ id: +x.id, label: x.label || x.name }); }
        });
    }
    if (remBox) remBox.addEventListener('click', function (e) {
        var t = e.target.closest('[data-rm-target]'), k = e.target.closest('[data-rm-keep]');
        if (t) {
            var r = removed[+t.getAttribute('data-rm-target')];
            pickRemovedTarget(r, function (tg) { r.target_id = tg.id; r.target_label = tg.label; renderRemoved(); afterChange(); });
        } else if (k) {
            var i = +k.getAttribute('data-rm-keep');
            var back = removed.splice(i, 1)[0];
            var orig = (C.current || []).filter(function (s) { return s.id === back.id; })[0];
            stages.push(norm(orig || { id: back.id, name: back.name, probability: 0 }));
            sel = stages.length - 1;
            renderAll(); afterChange();
            SAP.status('«' + back.name + '» se conserva (quedó al final: muévela a su lugar)', 'info');
        }
    });
    function select(i, focusForm) {
        sel = i;
        renderStages();
        paintSide();
        if (focusForm && EDITING) { var n = $('fld-sName'); if (n) n.focus(); }
    }
    if (body) {
        body.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (b && EDITING) {
                if (b.hasAttribute('data-st-up')) { move(+b.getAttribute('data-st-up'), -1); return; }
                if (b.hasAttribute('data-st-down')) { move(+b.getAttribute('data-st-down'), 1); return; }
                if (b.hasAttribute('data-st-del')) { removeStage(+b.getAttribute('data-st-del')); return; }
            }
            var tr = e.target.closest('tr[data-si]');
            if (tr) select(+tr.getAttribute('data-si'));
        });
        body.addEventListener('dblclick', function (e) { var tr = e.target.closest('tr[data-si]'); if (tr) select(+tr.getAttribute('data-si'), true); });
        // Arrastrar para reordenar
        var dragFrom = -1;
        body.addEventListener('dragstart', function (e) {
            var tr = e.target.closest('tr[data-si]'); if (!tr || !EDITING) return;
            dragFrom = +tr.getAttribute('data-si');
            tr.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', String(dragFrom)); } catch (x) {}
        });
        body.addEventListener('dragover', function (e) {
            if (dragFrom < 0) return;
            e.preventDefault();
            var tr = e.target.closest('tr[data-si]');
            Array.prototype.forEach.call(body.querySelectorAll('.is-drop-before,.is-drop-after'), function (x) { x.classList.remove('is-drop-before', 'is-drop-after'); });
            if (!tr) return;
            var r = tr.getBoundingClientRect();
            tr.classList.add(e.clientY < r.top + r.height / 2 ? 'is-drop-before' : 'is-drop-after');
        });
        body.addEventListener('drop', function (e) {
            if (dragFrom < 0) return;
            e.preventDefault();
            var tr = e.target.closest('tr[data-si]');
            var from = dragFrom; dragFrom = -1;
            if (!tr) { renderStages(); return; }
            var to = +tr.getAttribute('data-si');
            var r = tr.getBoundingClientRect();
            if (e.clientY >= r.top + r.height / 2) to += 1;
            if (to > from) to -= 1;
            if (to === from) { renderStages(); return; }
            var it = stages.splice(from, 1)[0];
            stages.splice(to, 0, it);
            sel = to;
            renderAll(); afterChange();
            SAP.status('«' + it.name + '» pasó al lugar ' + (to + 1), 'info');
        });
        body.addEventListener('dragend', function () { dragFrom = -1; renderStages(); });
    }
    function move(i, d) {
        var j = i + d;
        if (j < 0 || j >= stages.length) return;
        var t = stages[i]; stages[i] = stages[j]; stages[j] = t;
        sel = j;
        renderAll(); afterChange();
        var b = body.querySelector('[data-st-' + (d < 0 ? 'up' : 'down') + '="' + j + '"]'); if (b && !b.disabled) b.focus();
    }
    var addBtn = $('pvfAddStage');
    if (addBtn) addBtn.addEventListener('click', function () {
        // La nueva etapa entra antes de las de cierre (ganada/perdida), como el diseño («Nuevo» al 10 %).
        var at = stages.length;
        while (at > 0 && stages[at - 1].kind !== 'open') at--;
        stages.splice(at, 0, norm({ name: 'Nuevo', probability: 10, kind: 'open' }));
        select(at, true);
        var n = $('fld-sName'); if (n) n.select();
        renderAll(); afterChange();
        SAP.status('Etapa agregada en el lugar ' + (at + 1) + ': ponle nombre y probabilidad', 'info');
    });
    function removeStage(i) {
        var s = stages[i];
        if (!s) return;
        var n = s.deals + s.trashed;
        var done = function (target) {
            stages.splice(i, 1);
            if (s.id) removed.push({ id: s.id, name: s.name, n: n, target_id: target ? target.id : null, target_label: target ? target.label : null });
            sel = Math.min(i, stages.length - 1);
            renderAll(); afterChange();
            SAP.status('Se quitará «' + s.name + '» al guardar' + (target ? '; sus ' + plural(n, 'negocio pasa', 'negocios pasan') + ' a «' + target.label + '»' : ''), 'info');
        };
        if (!s.id || n === 0) { done(null); return; }
        var keepIds = stages.filter(function (x, j) { return j !== i && x.id; }).map(function (x) { return x.id; });
        if (!keepIds.length) { SAP.status('«' + s.name + '» tiene ' + plural(n, 'negocio', 'negocios') + ': deja al menos otra etapa guardada para moverlos.', 'bad'); return; }
        var exclude = removed.map(function (r) { return r.id; }).concat([s.id]);
        SAP.f4.open({
            title: 'Mover ' + plural(n, 'negocio', 'negocios') + ' de «' + s.name + '» a',
            url: C.f4.replace('__ENTITY__', 'stages'),
            params: { pipeline_id: C.id, exclude: exclude },
            multi: false,
            onSelect: function (rows) {
                var r = rows && rows[0];
                if (!r) return;
                done({ id: +r.id, label: r.label || r.name });
            }
        });
        SAP.status('«' + s.name + '» tiene ' + plural(n, 'negocio', 'negocios') + (s.trashed ? ' (' + s.trashed + ' en la papelera)' : '') + ': elige la etapa que los recibe', 'warn');
    }

    // ---------- Etapa seleccionada ----------
    var side = { name: $('fld-sName'), prob: $('fld-sProb'), wip: $('fld-sWip') };
    function paintSide() {
        var s = stages[sel];
        var none = $('pvfStageNone');
        var formBox = document.querySelector('#pvfStageForm .pvf-form');
        if (none) none.hidden = !!s;
        if (formBox) formBox.hidden = !s;
        var no = $('pvfStageNo'); if (no) no.textContent = s ? 'Etapa ' + (sel + 1) + ' de ' + stages.length : '';
        if (!s) return;
        if (side.name) side.name.value = s.name;
        if (side.prob) side.prob.value = s.probability;
        if (side.wip) side.wip.value = s.wip_limit;
        var tw = f4w('sType'), rw = f4w('sReq');
        if (tw) {
            if (tw.hasAttribute('data-sap-f4')) SAP.f4.field.set(tw, [{ id: s.kind, label: kindLabel(s.kind) }], true);
            else tw.value = kindLabel(s.kind);
        }
        if (rw) {
            if (rw.hasAttribute('data-sap-f4')) SAP.f4.field.set(rw, s.required_fields.map(function (k) { return { id: k, label: C.fields[k] || k }; }), true);
            else rw.value = fieldsLabel(s.required_fields) || '—';
        }
        paintErrors();
    }
    if (EDITING) {
        var bind = function (el, prop) {
            if (!el) return;
            el.addEventListener('input', function () {
                var s = stages[sel]; if (!s) return;
                s[prop] = el.value;
                renderStages(); renderFunnel(); renderChecks(); afterChange();
            });
        };
        bind(side.name, 'name'); bind(side.prob, 'probability'); bind(side.wip, 'wip_limit');
        var tw = f4w('sType'), rw = f4w('sReq');
        if (tw) tw.addEventListener('sap:f4-change', function (e) {
            var s = stages[sel]; if (!s) return;
            var r = e.detail && e.detail.rows && e.detail.rows[0];
            s.kind = r ? String(r.id) : 'open';
            if (s.kind === 'won' && (s.probability === '' || +s.probability < 100)) { s.probability = '100'; if (side.prob) side.prob.value = '100'; }
            if (s.kind === 'lost') { s.probability = '0'; if (side.prob) side.prob.value = '0'; }
            renderAll(); afterChange();
        });
        if (rw) rw.addEventListener('sap:f4-change', function (e) {
            var s = stages[sel]; if (!s) return;
            s.required_fields = ((e.detail && e.detail.rows) || []).map(function (r) { return String(r.id); });
            renderAll(); afterChange();
        });
    }

    // ---------- Vista previa del embudo ----------
    function renderFunnel() {
        var ul = $('pvfFunnel'); if (!ul) return;
        if (!stages.length) { ul.innerHTML = '<li class="pvf-sec__empty">Sin etapas todavía.</li>'; return; }
        ul.innerHTML = stages.map(function (s, i) {
            return '<li class="pvf-list__row"><span class="pvf-list__n">' + (i + 1) + '</span><span class="pvf-list__main">' +
                '<span class="pvf-list__t">' + esc(s.name || '(sin nombre)') + '</span>' +
                '<span class="pvf-list__sub">' + esc(plural(s.deals, 'negocio', 'negocios') + ' · ' + (s.probability === '' ? '—' : s.probability) + ' %') + '</span></span>' +
                chip(kindLabel(s.kind), kindTone(s.kind)) +
                (s.wip_limit !== '' ? '<span class="pvf-list__right">WIP ' + esc(s.wip_limit) + '</span>' : '') + '</li>';
        }).join('');
    }

    // ---------- Validaciones (en vivo) ----------
    function checks() {
        var ok = '#15803d', warn = '#a16207', bad = '#b91c1c';
        var won = stages.filter(function (s) { return s.kind === 'won'; }).length;
        var lost = stages.filter(function (s) { return s.kind === 'lost'; }).length;
        var open = stages.filter(function (s) { return s.kind === 'open'; });
        var desc = null;
        for (var i = 1; i < open.length; i++) {
            if (+open[i].probability < +open[i - 1].probability) { desc = open[i - 1]; break; }
        }
        return [
            ['Nombre del pipeline', vals.name.trim() ? 'Correcto' : 'El nombre es obligatorio.', vals.name.trim() ? ok : bad],
            ['Al menos una etapa', stages.length ? 'Correcto' : 'Agrega una etapa', stages.length ? ok : bad],
            ['Una etapa ganada', won === 1 ? 'Correcto' : (won ? 'Hay ' + won + ' etapas ganadas' : 'Falta una etapa Ganada'), won === 1 ? ok : warn],
            ['Una etapa perdida', lost === 1 ? 'Correcto' : (lost ? 'Hay ' + lost + ' etapas perdidas' : 'Falta una etapa Perdida'), lost === 1 ? ok : warn],
            ['Probabilidades ascendentes', desc ? 'Revisar «' + desc.name + '» (' + desc.probability + ' %)' : 'Correcto', desc ? warn : ok]
        ];
    }
    function renderChecks() {
        var box = $('pvfChecks'); if (!box) return;
        box.innerHTML = checks().map(function (r) {
            return '<div class="pvf-kv__row"><span class="pvf-kv__k">' + esc(r[0]) + '</span><span class="pvf-kv__v" style="color:' + r[2] + '">' + esc(r[1]) + '</span></div>';
        }).join('');
    }

    // ---------- Encabezado y avance ----------
    function paintHeader() {
        var set = function (id, t) { var el = $(id); if (el) el.textContent = t; };
        set('pvfHeadTitle', vals.name.trim() || 'Nuevo pipeline');
        set('pvfHeadEyebrow', 'PIPELINE · ' + (vals.channel === 'whatsapp' ? 'CHATS' : 'NEGOCIOS'));
        set('pvfHeadTipo', vals.channel === 'whatsapp' ? 'Chats (Embudo de Venta)' : 'Negocios');
        set('pvfHeadDef', vals.is_default ? 'Sí' : 'No');
        set('pvfHeadStages', String(stages.length));
        if (MODE !== 'crear') {
            var pill = $('pvfHeadStatus');
            if (pill) {
                var t = C.tones[vals.is_active ? 'ok' : 'neu'];
                pill.style.color = t[0]; pill.style.background = t[1];
                var d = pill.querySelector('.pvf-pill__dot'); if (d) d.style.background = t[2];
                var tx = pill.querySelector('[data-text]'); if (tx) tx.textContent = vals.is_active ? 'Activo' : 'Inactivo';
            }
        }
        var c = document.querySelector('[data-sap-tab="etapas"] [data-tab-count]');
        if (c) { c.textContent = stages.length; c.hidden = !stages.length; }
    }
    function paintProgress() {
        if (MODE !== 'crear') return;
        var gOk = !!vals.name.trim() && !errors.some(function (e) { return e.tab === 'general'; });
        var sOk = stages.length > 0 && !errors.some(function (e) { return e.tab === 'etapas'; }) && stages.every(function (s) { return s.name.trim() && s.probability !== ''; });
        var segs = { general: gOk, etapas: sOk };
        Object.keys(segs).forEach(function (k) {
            var seg = document.querySelector('#pvfProg [data-seg="' + k + '"]');
            if (seg) { seg.classList.toggle('is-done', segs[k]); seg.title = C.tabNames[k] + (segs[k] ? ': completa' : ': faltan obligatorios'); }
            var done = document.querySelector('[data-sap-tab="' + k + '"] [data-tab-done]');
            var dot = document.querySelector('[data-sap-tab="' + k + '"] [data-tab-dot]');
            if (done) done.hidden = !segs[k];
            if (dot) { dot.hidden = segs[k]; dot.setAttribute('aria-label', 'Faltan obligatorios'); }
        });
        var n = (gOk ? 1 : 0) + (sOk ? 1 : 0);
        var t = $('pvfProgText'); if (t) t.textContent = n + ' de 2';
        var r = $('pvfProgRight'); if (r) { r.textContent = n === 2 ? 'Listo para guardar' : 'Faltan ' + (2 - n); r.classList.toggle('is-done', n === 2); }
    }

    function renderAll() { renderStages(); paintSide(); renderFunnel(); renderChecks(); paintHeader(); }

    // ---------- validación (mensajes del diseño) ----------
    var errors = [];
    var errIdx = 0;
    function validate() {
        var e = [];
        if (!vals.name.trim()) e.push({ k: 'name', tab: 'general', msg: 'El nombre es obligatorio.' });
        stages.forEach(function (s, i) {
            if (!s.name.trim()) e.push({ k: 'sName', si: i, tab: 'etapas', msg: 'La etapa necesita nombre.' });
            var p = String(s.probability).trim();
            if (!/^\d+$/.test(p) || +p > 100) e.push({ k: 'sProb', si: i, tab: 'etapas', msg: 'La probabilidad debe estar entre 0 y 100 %.' });
            var w = String(s.wip_limit).trim();
            if (w !== '' && (!/^\d+$/.test(w) || +w < 1)) e.push({ k: 'sWip', si: i, tab: 'etapas', msg: 'El límite WIP debe ser un número mayor que 0 o quedar vacío.' });
        });
        return e;
    }
    function paintErrors() {
        if (!form) return;
        form.querySelectorAll('.pvf-f.has-err').forEach(function (f) { f.classList.remove('has-err'); });
        form.querySelectorAll('.pvf-f__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
        errors.forEach(function (er) {
            if (er.si !== undefined && er.si !== sel) return;
            var f = fieldBox(er.k);
            if (!f) return;
            f.classList.add('has-err');
            var m = $('msg-' + er.k);
            if (m) { m.textContent = er.msg; m.hidden = false; }
        });
        TAB_ORDER.forEach(function (slug) {
            var b = document.querySelector('[data-sap-tab="' + slug + '"] [data-tab-err]');
            if (!b) return;
            var n = errors.filter(function (x) { return x.tab === slug; }).length;
            b.hidden = !n; b.textContent = n || '';
            b.setAttribute('aria-label', n + (n === 1 ? ' error' : ' errores'));
        });
        var box = $('pvfErr');
        if (!box) return;
        if (!errors.length) { box.hidden = true; return; }
        var tabs = [];
        errors.forEach(function (x) { var n = C.tabNames[x.tab]; if (tabs.indexOf(n) === -1) tabs.push(n); });
        $('pvfErrText').textContent = errors.length === 1
            ? 'No se guardó: 1 error en la pestaña ' + C.tabNames[errors[0].tab] + ' — ' + errors[0].msg
            : 'No se guardó: ' + errors.length + ' errores en ' + (tabs.length < 2 ? tabs.join('') : tabs.slice(0, -1).join(', ') + ' y ' + tabs[tabs.length - 1]) + '. Guardar revisa todas las pestañas.';
        $('pvfErrNext').hidden = errors.length < 2;
        box.hidden = false;
    }
    function goError(i) {
        if (!errors.length) return;
        errIdx = i % errors.length;
        var er = errors[errIdx];
        if (SAP.tabs && SAP.tabs.show) SAP.tabs.show(er.tab);
        if (er.si !== undefined && er.si !== sel) { sel = er.si; renderStages(); paintSide(); }
        var f = fieldBox(er.k);
        if (!f) return;
        f.scrollIntoView({ block: 'center', behavior: 'smooth' });
        var inp = f.querySelector('input:not([type=hidden]),textarea,button');
        if (inp) try { inp.focus({ preventScroll: true }); } catch (x) {}
        f.classList.add('is-flash');
        setTimeout(function () { f.classList.remove('is-flash'); }, 1600);
    }
    var goBtn = $('pvfErrGo'); if (goBtn) goBtn.addEventListener('click', function () { goError(errIdx); });
    var nextBtn = $('pvfErrNext'); if (nextBtn) nextBtn.addEventListener('click', function () { goError(errIdx + 1); });

    // ---------- cambios, deshacer / rehacer ----------
    var base = read();
    // Base de «sin cambios»: lo guardado en el servidor (con plantilla aplicada, la ficha ya nace con cambios).
    var baseKey = MODE === 'editar' && C.current
        ? key({ name: C.values.name || '', channel: C.values.channel, is_default: !!C.values.is_default, is_active: !!C.values.is_active, removed: [], stages: C.current.map(norm) })
        : key(base);
    var past = [], future = [], lastSnap = JSON.stringify(base), tSnap = null;
    function isDirty() { return EDITING && key(read()) !== baseKey; }
    function afterChange(fromHistory) {
        if (!EDITING) return;
        if (errors.length) { errors = validate(); paintErrors(); renderStages(); }
        paintProgress();
        paintHeader();
        renderFunnel(); renderChecks();
        var d = isDirty();
        if (SAP.dirty) SAP.dirty.set(d);
        var sub = $('pvfEditSub');
        if (sub) sub.textContent = d ? 'Cambios sin guardar · «Guardar» los aplica, «Cancelar» los descarta' : 'Sin cambios todavía · los campos están habilitados en todas las pestañas';
        if (!fromHistory) {
            clearTimeout(tSnap);
            tSnap = setTimeout(function () {
                var s = JSON.stringify(read());
                if (s !== lastSnap) { past.push(lastSnap); future = []; lastSnap = s; paintHistory(); }
            }, 350);
        }
    }
    function paintHistory() { if (SAP.actions) { SAP.actions.setEnabled('undo', past.length > 0); SAP.actions.setEnabled('redo', future.length > 0); } }
    function undo() { if (!past.length) return; future.push(lastSnap); lastSnap = past.pop(); write(JSON.parse(lastSnap)); paintHistory(); SAP.status('Se deshizo el último cambio', 'info'); }
    function redo() { if (!future.length) return; past.push(lastSnap); lastSnap = future.pop(); write(JSON.parse(lastSnap)); paintHistory(); SAP.status('Se rehízo el cambio', 'info'); }

    // ---------- guardar ----------
    function payload() {
        var p = {
            name: vals.name.trim(), is_default: vals.is_default, is_active: vals.is_active,
            stages: stages.map(function (s) {
                var o = { name: s.name.trim(), probability: String(s.probability).trim() === '' ? null : +s.probability, kind: s.kind,
                    wip_limit: String(s.wip_limit).trim() === '' ? null : +s.wip_limit, required_fields: s.required_fields };
                if (s.id) o.id = s.id;
                return o;
            }),
            removed: removed.map(function (r) { return { id: r.id, target_id: r.target_id }; })
        };
        if (MODE === 'crear') p.channel = vals.channel;
        return p;
    }
    var saving = false;
    function save(opts) {
        opts = opts || {};
        if (saving || !EDITING) return Promise.resolve(false);
        errors = validate();
        paintErrors(); renderStages(); paintProgress();
        if (errors.length) {
            $('pvfOk').hidden = true;
            SAP.status('No se guardó: corrige los campos marcados', 'bad');
            goError(0);
            return Promise.resolve(false);
        }
        saving = true;
        SAP.status('Guardando…', 'info');
        var isNew = MODE === 'crear';
        return SAP.fetchJson(isNew ? C.storeUrl : C.updateUrl, { method: isNew ? 'POST' : 'PUT', body: payload() }).then(function (r) {
            saving = false;
            if (r.status === 422 && r.data) {
                errors = [];
                var other = [];
                Object.keys(r.data.errors || {}).forEach(function (k) {
                    var m = r.data.errors[k][0];
                    var sm = /^stages\.(\d+)\.(name|probability|wip_limit|kind|required_fields)/.exec(k);
                    if (k === 'name') errors.push({ k: 'name', tab: 'general', msg: m });
                    else if (sm) errors.push({ k: { name: 'sName', probability: 'sProb', wip_limit: 'sWip', kind: 'sType', required_fields: 'sReq' }[sm[2]], si: +sm[1], tab: 'etapas', msg: m });
                    else other.push(m);
                });
                paintErrors(); renderStages();
                if (errors.length) goError(0);
                SAP.status(other.length ? 'No se guardó: ' + other[0] : 'No se guardó: corrige los campos marcados', 'bad');
                if (!errors.length && other.length && SAP.tabs) SAP.tabs.show('etapas');
                return false;
            }
            if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo guardar el pipeline.', 'bad'); return false; }
            var d = r.data;
            if (SAP.dirty) SAP.dirty.set(false);
            if (isNew && opts.another) { location.href = C.createUrl; return true; }
            // Las etapas nuevas reciben id: la ficha se vuelve a abrir (Ver tras crear; Editar tras guardar).
            try { sessionStorage.setItem('pvf-saved', JSON.stringify({ id: d.id, text: (isNew ? 'Pipeline creado: «' : 'Pipeline guardado: «') + d.name + '» · ' + hhmm() })); } catch (x) {}
            location.href = isNew ? d.url : C.editUrl;
            return true;
        }, function () { saving = false; SAP.status('Sin conexión: no se guardó.', 'bad'); return false; });
    }
    function showOk(text, url) {
        var box = $('pvfOk'); if (!box) return;
        $('pvfOkText').textContent = text;
        var ver = $('pvfOkVer');
        ver.hidden = !url; ver.onclick = function () { location.href = url; };
        box.hidden = false;
        $('pvfErr').hidden = true;
    }
    try {
        var saved = JSON.parse(sessionStorage.getItem('pvf-saved') || 'null');
        if (saved && saved.id === C.id) {
            sessionStorage.removeItem('pvf-saved');
            showOk(saved.text, MODE === 'editar' ? C.showUrl : null);
            setTimeout(function () { SAP.status(saved.text, 'ok'); }, 0);
        }
    } catch (x) {}

    // ---------- descartar / salir ----------
    function askLeave() {
        return SAP.confirm({ title: '¿Salir sin guardar?', message: 'Se pierden los cambios de todas las pestañas.', confirmLabel: 'Salir sin guardar', cancelLabel: 'Seguir editando', danger: true });
    }
    function leave(url) {
        if (!isDirty()) { location.href = url; return; }
        askLeave().then(function (ok) { if (ok) { SAP.dirty.set(false); location.href = url; } });
    }
    if (EDITING) {
        ['view', 'back', 'search', 'create'].forEach(function (id) {
            document.querySelectorAll('[data-sap-action="' + id + '"][data-sap-href]').forEach(function (b) {
                b.setAttribute('data-pvf-href', b.getAttribute('data-sap-href'));
                b.removeAttribute('data-sap-href');
            });
        });
    }
    function hrefOf(id) { var b = document.querySelector('[data-sap-action="' + id + '"]'); return b && (b.getAttribute('data-pvf-href') || b.getAttribute('data-sap-href')); }

    // ---------- Copiar, Eliminar, Plantillas, Vista previa ----------
    function duplicate() {
        if (!C.duplicateUrl) return;
        SAP.fetchJson(C.duplicateUrl, { method: 'POST', body: {} }).then(function (r) {
            if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo copiar el pipeline.', 'bad'); return; }
            SAP.status(r.data.message, 'ok');
            location.href = r.data.url;
        });
    }
    function openDelete() {
        if (!C.id) return;
        if (!window.PipelinesDelete) { SAP.status('El diálogo Eliminar no está disponible.', 'warn'); return; }
        window.PipelinesDelete.open({
            ids: [C.id],
            onDone: function (res) {
                if (res && res.deleted && res.deleted.length) { location.href = C.listUrl; return; }
                location.reload();
            }
        });
    }
    function pickTemplate() {
        SAP.f4.open({
            title: 'Plantillas de pipeline',
            url: C.f4.replace('__ENTITY__', 'templates'),
            multi: false,
            onSelect: function (rows) {
                var t = rows && rows[0]; if (!t) return;
                var url = C.createUrl + '?plantilla=' + encodeURIComponent(t.id);
                if (!isDirty()) { location.href = url; return; }
                askLeave().then(function (ok) { if (ok) { SAP.dirty.set(false); location.href = url; } });
            }
        });
    }
    /** Vista previa «Kanban de negocios» (M.preview): título, «N etapas · N negocios» y las 4 primeras etapas. */
    function openPreview() {
        var tints = ['#e8effd', '#ffedd5', '#e6f4ea', '#fef3c7'];
        var list = stages.length ? stages : [norm({ name: 'Nuevo', probability: 10 })];
        var nDeals = stages.reduce(function (a, s) { return a + s.deals; }, 0);
        var wrap = document.createElement('div');
        wrap.className = 'pvf-pv';
        wrap.innerHTML = '<div class="pvf-pv__stage"><div class="pvf-pv__win">' +
            '<div class="pvf-pv__bar"><span class="pvf-pv__b"></span><span class="pvf-pv__b"></span><span class="pvf-pv__url">panel › negocios › kanban</span></div>' +
            '<div class="pvf-pv__body"><img src="/images/logo/logo_SVG.svg" alt="Equiterm Industries" class="pvf-pv__logo" onerror="this.style.display=\'none\'">' +
            '<span class="pvf-pv__eyebrow">PIPELINE</span><span class="pvf-pv__title">' + esc(vals.name.trim() || 'Nuevo pipeline') + '</span>' +
            '<span class="pvf-pv__text">' + stages.length + ' etapas · ' + nDeals + ' negocios</span>' +
            '<div class="pvf-pv__cards">' + list.slice(0, 4).map(function (s, i) {
                return '<div class="pvf-pv__card"><span class="pvf-pv__tint" style="background:' + tints[i] + '"></span><span class="pvf-pv__ct">' + esc(s.name) + '</span><span class="pvf-pv__cs">' + s.deals + ' negocios</span></div>';
            }).join('') + '</div></div></div></div>';
        SAP.dialog.open({
            title: 'Vista previa · Kanban de negocios', hint: 'Así se ve en el sitio público', width: 860, className: 'pvf-pv-dlg',
            content: wrap,
            buttons: [
                { id: 'close', label: 'Cerrar' },
                { id: 'open', label: 'Abrir en el sitio', primary: true, onClick: function () { if (C.kanbanUrl) window.open(C.kanbanUrl, '_blank', 'noopener'); else SAP.status('Guarda el pipeline para verlo en el Kanban de Negocios', 'info'); } }
            ]
        });
    }

    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        switch (id) {
            case 'save': save(); break;
            case 'save-new': save({ another: true }); break;
            case 'undo': undo(); break;
            case 'redo': redo(); break;
            case 'cancel': leave(MODE === 'editar' ? C.showUrl : C.listUrl); break;
            case 'back': leave(hrefOf('back') || (MODE === 'editar' ? C.showUrl : C.listUrl)); break;
            case 'view': leave(hrefOf('view') || C.showUrl); break;
            case 'search': leave(hrefOf('search') || C.listUrl); break;
            case 'create': leave(C.createUrl); break;
            case 'copy': if (C.id) duplicate(); break;
            case 'templates': pickTemplate(); break;
            case 'refresh': if (isDirty()) askLeave().then(function (ok) { if (ok) { SAP.dirty.set(false); location.reload(); } }); else location.reload(); break;
            case 'print': window.print(); break;
            case 'more': if (e.detail.menuId === 'print') window.print(); break;
            case 'preview': openPreview(); break;
            case 'delete': openDelete(); break;
        }
    });
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return save(); });
    document.addEventListener('keydown', function (e) {
        if (!EDITING || document.querySelector('.sap-backdrop')) return;
        if (e.key === 'Escape') { e.preventDefault(); SAP.actions.trigger('cancel'); }
    });

    // ---------- arranque ----------
    if (sel < 0 && stages.length) sel = 0;
    paintGeneral();
    renderAll();
    paintProgress();
    paintHistory();
    if (EDITING) afterChange(true);
    if (C.openPreview) setTimeout(openPreview, 60);
    if (SAP.statusHint) SAP.statusHint(EDITING ? 'Etapas: arrastra una fila o usa ↑ ↓ para reordenar · clic en una fila para editarla' : 'Ficha en modo ver · Editar (Ctrl+E) para cambiar datos');
})();
