/*
 * Negocios v2 · Ficha (Ver / Crear / Editar) — porte del motor de VentasCRM-deals.dc.html.
 *
 *  - Ver: Crear cotización (enlace), Agendar tarea (DealsV2.openTaskDialog), Ganado / Perdido (DealsV2.openClose,
 *    de LIST), Eliminar (DealsV2.openDelete, de DEL), Actualizar, Imprimir; completar / reabrir tareas.
 *  - Crear / Editar: cambios sin guardar, Deshacer / Rehacer, encabezado en vivo, validación con los mensajes del
 *    diseño («No se guardó: …», «Ir al error →», «Siguiente error», borde rojo), Guardar (Ctrl+S), «Guardar y crear
 *    otro» (Ctrl+Shift+S), Cancelar (Esc, «¿Salir sin guardar?»), 409 del control optimista.
 *  - Pipeline ↔ Etapa ↔ Estado se mantienen coherentes en pantalla; el servidor (DealService) decide al guardar.
 */
(function () {
    'use strict';
    var C = window.DV2F_CONFIG;
    if (!C || !window.SAP) return;
    var SAP = window.SAP;
    var root = document.getElementById('dv2fRoot');
    var form = document.getElementById('dv2fForm');
    if (!root || !form) return;

    var MODE = C.mode, EDITING = MODE !== 'ver', CREATE = MODE === 'crear';
    var STATUS = { open: ['Abierto', '#1d4ed8', '#e8effd', '#2563eb'], won: ['Ganado', '#15803d', '#e6f4ea', '#16a34a'], lost: ['Perdido', '#b91c1c', '#fde8e8', '#dc2626'] };
    var TONE = { ok: ['#15803d', '#e6f4ea'], bad: ['#b91c1c', '#fde8e8'], warn: ['#a16207', '#fef3c7'], info: ['#1d4ed8', '#e8effd'], neu: ['#4b5563', '#f0f1f3'] };
    // Campo del servidor → id del campo del diseño
    var KEY2FID = {
        name: 'name', pipeline_id: 'pipe', pipeline_stage_id: 'stage', amount: 'amount', currency: 'cur', expected_close_date: 'close',
        owner_id: 'owner', source: 'origin', status: 'est', lost_reason: 'lost', notes: 'notes', customer_id: 'customer', contact_id: 'contact',
        company_snapshot: 'cCompany', contact_snapshot_name: 'cName', contact_snapshot_email: 'cEmail', contact_snapshot_phone: 'cPhone',
        register_customer: 'register', lead_id: 'name'
    };

    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function f4url(entity) { return C.f4Url.replace('__ENTITY__', entity); }
    function money(n) { return '$' + Math.round(Number(n) || 0).toLocaleString('en-US'); }
    // DD/MM/AAAA de la capa SAP (sap-datepicker.js).
    function shortDate(iso) { return iso && SAP.date ? SAP.date.format(iso, { time: false }) : (iso || '—'); }
    function hhmm() { var d = new Date(); return (d.getHours() < 10 ? '0' : '') + d.getHours() + ':' + (d.getMinutes() < 10 ? '0' : '') + d.getMinutes(); }
    function fld(fid) { return root.querySelector('.dv2f-fld[data-fid="' + fid + '"]'); }
    function f4w(fid) { var f = fld(fid); return f && f.querySelector('[data-sap-f4]'); }
    function f4get(fid) { var w = f4w(fid); return w ? (SAP.f4.field.get(w)[0] || null) : null; }
    function f4set(fid, row, silent) { var w = f4w(fid); if (w) SAP.f4.field.set(w, row ? [row] : [], silent); }
    function f4params(fid, params) { var w = f4w(fid); if (w) w.setAttribute('data-params', JSON.stringify(params || {})); }
    function inputOf(fid) { var f = fld(fid); return f && f.querySelector('input.dv2f-in, textarea.dv2f-in'); }
    function val(fid) {
        var f = fld(fid); if (!f) return '';
        if (f.querySelector('[data-sap-f4]')) { var r = f4get(fid); return r ? String(r.id) : ''; }
        var sw = f.querySelector('.dv2f-switch'); if (sw) return sw.getAttribute('aria-checked') === 'true';
        var i = inputOf(fid); return i ? i.value : '';
    }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function stageById(id) { for (var i = 0; i < (C.stages || []).length; i++) if (String(C.stages[i].id) === String(id)) return C.stages[i]; return null; }

    // ==================================================================== Ver
    function reload() { window.location.reload(); }
    function openTask() {
        if (window.DealsV2 && typeof DealsV2.openTaskDialog === 'function') {
            DealsV2.openTaskDialog(C.dealId, { onDone: function (task) { addTaskRow(task); } });
        } else status('Agendar tarea no está disponible en esta pantalla.', 'warn');
    }
    function addTaskRow(t) {
        if (!t) return;
        var list = $('#dv2fTasks'); if (!list) return;
        var empty = list.querySelector('.dv2f-list__empty'); if (empty) empty.remove();
        var tone = TONE[t.chip[1]] || TONE.neu;
        var li = document.createElement('li');
        li.className = 'dv2f-list__i' + (t.closed ? ' is-done' : '');
        li.setAttribute('data-task-id', t.id);
        li.innerHTML = '<button type="button" class="dv2f-check" role="checkbox" aria-checked="' + (t.closed ? 'true' : 'false') + '" data-task-toggle="' + esc(t.toggle_url) + '" title="' + (t.closed ? 'Reabrir la tarea' : 'Marcar como completada') + '" aria-label="' + (t.closed ? 'Reabrir' : 'Completar') + ' «' + esc(t.title) + '»"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg></button>' +
            '<span class="dv2f-list__txt">' + (t.url ? '<a class="dv2f-list__t" href="' + esc(t.url) + '">' + esc(t.title) + '</a>' : '<span class="dv2f-list__t">' + esc(t.title) + '</span>') + '<span class="dv2f-list__sub">' + esc(t.sub) + '</span></span>' +
            '<span class="dv2f-list__chip" style="color:' + tone[0] + ';background:' + tone[1] + '">' + esc(t.chip[0]) + '</span>' +
            '<span class="dv2f-list__right">' + (t.priority ? 'Prioridad ' + esc(String(t.priority).toLowerCase()) : '') + '</span>';
        var old = list.querySelector('[data-task-id="' + t.id + '"]');
        if (old) list.replaceChild(li, old); else list.insertBefore(li, list.firstChild);
        recountTasks();
    }
    function recountTasks() {
        var n = $$('#dv2fTasks .dv2f-list__i:not(.is-done)').length;
        var m = $('#dv2fTasksMeta'); if (m) m.textContent = n ? n + (n === 1 ? ' abierta' : ' abiertas') : '';
        var h = $('#dv2fHTasks'); if (h) h.textContent = String(n);
        if (SAP.tabs && !CREATE) SAP.tabs.setBadge('tareas', n ? { type: 'count', value: n } : null);
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-task-toggle]');
        if (!b) return;
        e.preventDefault();
        b.disabled = true;
        SAP.fetchJson(b.getAttribute('data-task-toggle'), { method: 'POST' }).then(function (r) {
            b.disabled = false;
            if (!r.ok) { status((r.data && r.data.message) || 'No se pudo actualizar la tarea.', 'bad'); return; }
            addTaskRow(r.data.task);
            status(r.data.message, 'ok', { timeout: 6000 });
        });
    });
    // «+ Nueva cotización» en Crear (el diseño la muestra siempre): primero hay que guardar el negocio.
    document.addEventListener('sap:minitable-action', function (e) {
        if (e.detail && e.detail.event === 'dv2-quote-unsaved') status('Guarda el negocio para ligarle cotizaciones.', 'warn');
    });
    var newTask = $('#dv2fNewTask');
    if (newTask) newTask.addEventListener('click', openTask);

    document.addEventListener('sap:action', function (e) {
        var id = e.detail.id;
        if (id === 'more') {
            // Menú «Más» de la ficha (diseño): Exportar a Excel / CSV e Imprimir.
            var mid = e.detail.menuId;
            if (mid === 'print') { e.preventDefault(); window.print(); }
            else if (mid === 'export-xlsx' || mid === 'export-csv') {
                e.preventDefault();
                if (window.DealsV2 && typeof DealsV2.openExport === 'function') DealsV2.openExport({ scope: 'seleccionados', ids: [C.dealId], format: mid === 'export-xlsx' ? 'xlsx' : 'csv' });
                else status('Exportar no está disponible en esta pantalla.', 'warn');
            }
            return;
        }
        if (id === 'task') { e.preventDefault(); openTask(); }
        else if (id === 'won' || id === 'lost') {
            e.preventDefault();
            if (window.DealsV2 && typeof DealsV2.openClose === 'function') DealsV2.openClose(id, [C.dealId], { deals: [{ id: C.dealId, folio: C.folio, name: C.name, amount: C.amount }], onDone: function (res) { if (res) reload(); } });
            else if (C.canEdit && C.editUrl) {
                // Sin el diálogo de cierre (LIST) todavía: Editar con el Estado ya elegido.
                window.location.href = C.editUrl + '?estado=' + id;
            }
        } else if (id === 'delete') {
            e.preventDefault();
            if (window.DealsV2 && typeof DealsV2.openDelete === 'function') DealsV2.openDelete([C.dealId], { onDone: function (res) { if (res && res.kind === 'deleted') window.location.href = C.indexUrl; else reload(); } });
            else status('Eliminar todavía no está disponible en esta pantalla.', 'warn');
        } else if (id === 'refresh') { e.preventDefault(); reload(); }
        else if (id === 'print') { e.preventDefault(); window.print(); }
        else if (id === 'save') { e.preventDefault(); if (EDITING) save(false); }
        else if (id === 'save-new') { e.preventDefault(); if (CREATE) save(true); }
        else if (id === 'cancel') { e.preventDefault(); cancel(); }
        else if (id === 'undo') { e.preventDefault(); undo(); }
        else if (id === 'redo') { e.preventDefault(); redo(); }
    });

    // Mensaje que dejó la pantalla anterior (guardado en Editar, «Guardar y crear otro»).
    try {
        var flash = sessionStorage.getItem('dv2f-flash');
        if (flash) {
            sessionStorage.removeItem('dv2f-flash');
            flash = JSON.parse(flash);
            if (flash.other && CREATE) showOk('«' + flash.other + '» se creó. Este es un formulario nuevo para el siguiente.', null);
            if (flash.msg) status(flash.msg, flash.tone || 'ok', { timeout: 8000 });
        }
    } catch (er) {}

    if (!EDITING) return;

    // ==================================================================== Crear / Editar
    var hist = [], fut = [], lastK = '', errors = [], errIdx = 0, saving = false, done = false;

    function snapshot() {
        var s = { v: {}, f: {} };
        $$('.dv2f-fld', root).forEach(function (f) {
            var fid = f.getAttribute('data-fid');
            var w = f.querySelector('[data-sap-f4]');
            if (w) s.f[fid] = SAP.f4.field.get(w);
            else s.v[fid] = val(fid);
        });
        return s;
    }
    function applySnap(s) {
        Object.keys(s.f).forEach(function (fid) { var w = f4w(fid); if (w) SAP.f4.field.set(w, s.f[fid], true); });
        Object.keys(s.v).forEach(function (fid) {
            var f = fld(fid); var sw = f && f.querySelector('.dv2f-switch');
            if (sw) setSwitch(sw, !!s.v[fid]);
            else { var i = inputOf(fid); if (i) i.value = s.v[fid]; }
        });
        f4params('stage', { pipeline_id: (s.f.pipe && s.f.pipe[0]) ? s.f.pipe[0].id : '' });
        f4params('contact', { customer_id: (s.f.customer && s.f.customer[0]) ? s.f.customer[0].id : '' });
        refresh();
    }
    var initial = JSON.stringify(snapshot());
    var current = snapshot();

    function changed(k) {
        var s = snapshot();
        if (JSON.stringify(s) === JSON.stringify(current)) return;
        if (k !== lastK || !hist.length) hist.push(current);
        fut = [];
        lastK = k;
        current = s;
        refresh();
        if (errors.length) validate(false);
    }
    function undo() { if (!hist.length) return; fut.push(current); current = hist.pop(); lastK = ''; applySnap(current); if (errors.length) validate(false); }
    function redo() { if (!fut.length) return; hist.push(current); current = fut.pop(); lastK = ''; applySnap(current); if (errors.length) validate(false); }

    function isDirty() { return !done && JSON.stringify(current) !== initial; }

    var dirtyChip = null;
    function refresh() {
        var dirty = isDirty();
        SAP.dirty && SAP.dirty.set(dirty);
        SAP.actions.setEnabled('undo', hist.length > 0);
        SAP.actions.setEnabled('redo', fut.length > 0);
        if (!dirtyChip) {
            var crumbs = $('.sap-actionbar__crumbs');
            if (crumbs) { dirtyChip = document.createElement('span'); dirtyChip.className = 'dv2f-dirty'; dirtyChip.textContent = 'Cambios sin guardar'; crumbs.insertBefore(dirtyChip, crumbs.firstChild); }
        }
        if (dirtyChip) dirtyChip.hidden = !dirty;
        var sub = $('#dv2fEditSub');
        if (sub) sub.textContent = dirty ? 'Cambios sin guardar · «Guardar» los aplica, «Cancelar» los descarta' : 'Sin cambios todavía · los campos están habilitados en todas las pestañas';
        header();
        progress();
        var lostReq = $('.dv2f-fld[data-fid="lost"] .dv2f-req'); if (lostReq) lostReq.hidden = val('est') !== 'lost';
    }

    function header() {
        var t = function (id, v) { var el = document.getElementById(id); if (el) el.textContent = v; };
        t('dv2fHName', val('name').trim() || 'Nuevo negocio');
        var p = f4get('pipe');
        t('dv2fHEyebrow', 'NEGOCIO · ' + (p ? String(p.label).toUpperCase() : 'PIPELINE'));
        var st = stageById(val('stage'));
        var sr = f4get('stage');
        var prob = st ? st.prob : 0;
        t('dv2fHStage', st ? st.name + ' · ' + st.prob + ' %' : (sr ? sr.label : '—'));
        var c = f4get('customer');
        t('dv2fHCustomer', c ? c.label : (val('cCompany').trim() || '—'));
        var o = f4get('owner');
        t('dv2fHOwner', o ? o.label : 'Sin asignar');
        t('dv2fHClose', val('close') ? shortDate(val('close')) : '—');
        var a = Number(String(val('amount')).replace(/[$,\s]/g, '')) || 0;
        var est = val('est') || 'open';
        t('dv2fHAmount', money(a));
        t('dv2fHWeighted', money(est === 'won' ? a : (est === 'lost' ? 0 : a * prob / 100)));
        if (!CREATE) {
            var S = STATUS[est] || STATUS.open; var chip = $('#dv2fHStatus');
            if (chip) { chip.style.color = S[1]; chip.style.background = S[2]; chip.querySelector('.dv2f-chip__dot').style.background = S[3]; chip.querySelector('[data-t]').textContent = S[0]; }
        }
    }

    // AVANCE (Crear): secciones con campos obligatorios (*) → Detalle (Nombre, Pipeline).
    function progress() {
        if (!CREATE) return;
        var reqTabs = {};
        $$('.dv2f-fld[data-req="1"]', root).forEach(function (f) {
            var tab = f.getAttribute('data-tab');
            if (f.getAttribute('data-fid') === 'lost') return; // condicional
            (reqTabs[tab] = reqTabs[tab] || { miss: [] });
            if (!String(val(f.getAttribute('data-fid'))).trim()) reqTabs[tab].miss.push(f.getAttribute('data-label'));
        });
        var keys = Object.keys(reqTabs), doneN = 0;
        keys.forEach(function (tab) {
            var errN = errors.filter(function (e) { return e.tab === tab; }).length;
            var ok = !reqTabs[tab].miss.length && !errN;
            if (ok) doneN++;
            if (!errN) SAP.tabs.setBadge(tab, ok ? { type: 'ok', title: 'Sección completa' } : { type: 'pending', title: 'Faltan: ' + reqTabs[tab].miss.join(', ') });
        });
        var txt = $('#dv2fProgText'); if (txt) txt.textContent = doneN + ' de ' + keys.length;
        var right = $('#dv2fProgRight');
        if (right) { right.textContent = doneN === keys.length ? 'Listo para guardar' : 'Faltan ' + (keys.length - doneN); right.classList.toggle('is-ok', doneN === keys.length); }
        var seg = $('#dv2fProgSeg0'); if (seg) seg.classList.toggle('is-done', doneN === keys.length);
    }

    // ---------- validación (mensajes del diseño) ----------
    function tabName(key) { return (C.tabs && C.tabs[key]) || key; }
    function check() {
        var out = [];
        var add = function (fid, msg) { var f = fld(fid); out.push({ fid: fid, tab: f ? f.getAttribute('data-tab') : 'detalle', msg: msg }); };
        if (!val('name').trim()) add('name', 'El nombre del negocio es obligatorio.');
        if (!val('pipe')) add('pipe', 'Selecciona un pipeline.');
        var amt = String(val('amount')).replace(/[$,\s]/g, '');
        if (amt !== '' && !(Number(amt) >= 0)) add('amount', 'El monto no puede ser negativo ni llevar letras.');
        if (val('est') === 'lost' && !val('lost')) add('lost', 'Si el estado es Perdido, indica el motivo de pérdida.');
        if (!val('customer') && !val('cCompany').trim() && !val('cName').trim()) add('cName', 'Sin cliente registrado: captura al menos el nombre de contacto o la empresa.');
        var em = val('cEmail').trim();
        if (em && !/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test(em)) add('cEmail', 'El email de contacto no es válido.');
        return sortErr(out);
    }
    function sortErr(list) {
        var order = Object.keys(C.tabs || {});
        return list.sort(function (a, b) { return order.indexOf(a.tab) - order.indexOf(b.tab); });
    }
    function paint(list) {
        errors = list;
        $$('.dv2f-fld', root).forEach(function (f) {
            var fid = f.getAttribute('data-fid');
            var e = list.filter(function (x) { return x.fid === fid; })[0];
            f.classList.toggle('is-err', !!e);
            var m = f.querySelector('.dv2f-fld__msg');
            if (m) { m.hidden = !e; m.textContent = e ? e.msg : ''; }
            var ctl = f.querySelector('input.dv2f-in, textarea.dv2f-in, .sap-f4__display');
            if (ctl) { ctl.setAttribute('aria-invalid', e ? 'true' : 'false'); if (e) ctl.setAttribute('aria-describedby', 'msg-' + fid); }
        });
        $$('.dv2f-terr').forEach(function (b) { b.remove(); });
        var tabs = [];
        list.forEach(function (e) { if (tabs.indexOf(e.tab) < 0) tabs.push(e.tab); });
        tabs.forEach(function (tab) {
            var n = list.filter(function (e) { return e.tab === tab; }).length;
            var btn = document.querySelector('[data-sap-tab="' + tab + '"]');
            if (btn) { var s = document.createElement('span'); s.className = 'dv2f-terr'; s.setAttribute('role', 'img'); s.setAttribute('aria-label', n === 1 ? '1 error' : n + ' errores'); s.textContent = n; btn.appendChild(s); }
            if (SAP.tabs) SAP.tabs.setBadge(tab, null);
        });
        progress();
        var box = $('#dv2fErr');
        if (!list.length) { box.hidden = true; return; }
        var names = tabs.map(tabName);
        var text = list.length === 1
            ? 'No se guardó: 1 error en la pestaña ' + names[0] + ' — ' + list[0].msg
            : 'No se guardó: ' + list.length + ' errores en ' + names.join(' y ') + '. Guardar revisa todas las pestañas.';
        $('#dv2fErrText').textContent = text;
        $('#dv2fErrGo').hidden = false;
        $('#dv2fErrNext').hidden = list.length < 2;
        $('#dv2fErrReload').hidden = true;
        box.hidden = false;
        status(text, 'bad');
    }
    function validate(go) {
        var list = check();
        paint(list);
        if (go && list.length) goTo(0);
        return list.length === 0;
    }
    function goTo(i) {
        var e = errors[i]; if (!e) return;
        errIdx = i;
        if (SAP.tabs) SAP.tabs.show(e.tab);
        var f = fld(e.fid); if (!f) return;
        setTimeout(function () {
            var ctl = f.querySelector('input.dv2f-in, textarea.dv2f-in, .sap-f4__display, .dv2f-switch');
            f.scrollIntoView({ block: 'center', behavior: 'smooth' });
            if (ctl) try { ctl.focus({ preventScroll: true }); } catch (er) { ctl.focus(); }
            f.classList.add('is-flash');
            setTimeout(function () { f.classList.remove('is-flash'); }, 1600);
        }, 80);
    }
    $('#dv2fErrGo').addEventListener('click', function () { goTo(errIdx); });
    $('#dv2fErrNext').addEventListener('click', function () { goTo((errIdx + 1) % errors.length); });
    $('#dv2fErrReload').addEventListener('click', function () { SAP.dirty.set(false); reload(); });

    // ---------- guardar ----------
    function payload() {
        var fd = new FormData(form);
        var o = {};
        fd.forEach(function (v, k) { o[k] = v; });
        o.amount = String(o.amount || '').replace(/[$,\s]/g, '');
        o.register_customer = val('register') ? '1' : '0';
        if (!CREATE) o._method = 'PUT';
        return o;
    }
    function save(another) {
        if (saving || done) return Promise.resolve(false);
        // Fecha estimada de cierre: campo de fecha SAP (DD/MM/AAAA); un texto que no es fecha no se guarda.
        if (SAP.date && SAP.date.check && SAP.date.check(form)) { SAP.tabs && SAP.tabs.show('detalle'); status('No se guardó: revisa la fecha (DD/MM/AAAA)', 'bad'); return Promise.resolve(false); }
        if (!validate(true)) { status('No se guardó', 'bad'); return Promise.resolve(false); }
        saving = true;
        SAP.actions.setEnabled('save', false);
        status('Guardando…', 'info');
        var body = payload();
        return SAP.fetchJson(C.saveUrl, { method: 'POST', body: body }).then(function (r) {
            saving = false;
            SAP.actions.setEnabled('save', true);
            if (r.status === 422 && r.data && r.data.errors) {
                var list = [];
                Object.keys(r.data.errors).forEach(function (k) {
                    var fid = KEY2FID[k] || 'name'; var f = fld(fid);
                    list.push({ fid: fid, tab: f ? f.getAttribute('data-tab') : 'detalle', msg: r.data.errors[k][0] });
                });
                paint(sortErr(list)); goTo(0);
                return false;
            }
            if (r.status === 409) {
                var box = $('#dv2fErr');
                $('#dv2fErrText').textContent = r.data.message;
                $('#dv2fErrGo').hidden = true; $('#dv2fErrNext').hidden = true; $('#dv2fErrReload').hidden = false;
                box.hidden = false;
                status(r.data.message, 'bad');
                return false;
            }
            if (!r.ok) { status((r.data && r.data.message) || 'No se pudo guardar (' + r.status + ').', 'bad'); return false; }

            paint([]);
            var d = r.data.deal || {};
            if (!CREATE) {
                done = true; SAP.dirty.set(false);
                try { sessionStorage.setItem('dv2f-flash', JSON.stringify({ msg: r.data.message, tone: 'ok' })); } catch (er) {}
                window.location.href = r.data.redirect;
                return true;
            }
            if (another) {
                done = true; SAP.dirty.set(false);
                try { sessionStorage.setItem('dv2f-flash', JSON.stringify({ other: d.name, msg: 'Negocio creado: «' + d.name + '» · formulario listo para otro', tone: 'ok' })); } catch (er) {}
                window.location.href = C.createUrl;
                return true;
            }
            // Crear → Guardar: aviso del diseño con «Ver ficha →» y «Crear otro negocio»; la ficha ya existe.
            done = true; SAP.dirty.set(false);
            if (dirtyChip) dirtyChip.hidden = true;
            var folio = $('#dv2fHFolio'); if (folio) folio.textContent = d.folio || '';
            var stc = $('#dv2fHStatus');
            var S = STATUS[d.status] || STATUS.open;
            if (stc) { stc.style.color = S[1]; stc.style.background = S[2]; stc.querySelector('.dv2f-chip__dot').style.background = S[3]; stc.querySelector('[data-t]').textContent = S[0]; }
            showOk('Negocio creado: «' + d.name + '» · ' + hhmm(), r.data.redirect);
            $$('input, textarea, button', form).forEach(function (el) { if (el.type !== 'hidden') el.disabled = true; });
            $$('[data-sap-f4]', form).forEach(function (w) { SAP.f4.field.setDisabled(w, true); });
            ['save', 'save-new', 'undo', 'redo'].forEach(function (id) { SAP.actions.setEnabled(id, false); });
            status(r.data.message, 'ok');
            return true;
        });
    }
    function showOk(text, verUrl) {
        var box = $('#dv2fOk'); if (!box) return;
        $('#dv2fOkText').textContent = text;
        var ver = $('#dv2fOkVer'), other = $('#dv2fOkOther');
        if (verUrl) { ver.href = verUrl; ver.hidden = false; other.hidden = false; } else { ver.hidden = true; other.hidden = true; }
        box.hidden = false;
    }
    SAP.dirty && SAP.dirty.onSave && SAP.dirty.onSave(function () { return save(false); });

    function leave() {
        SAP.dirty.set(false); done = true;
        window.location.href = CREATE ? C.indexUrl : C.showUrl;
    }
    function cancel() {
        if (!isDirty()) { leave(); return; }
        SAP.confirm({ title: '¿Salir sin guardar?', message: 'Se pierden los cambios de todas las pestañas.', cancelLabel: 'Seguir editando', confirmLabel: 'Salir sin guardar', danger: true })
            .then(function (ok) { if (ok) leave(); });
    }

    // ---------- coherencia Pipeline / Etapa / Estado / Cliente / Contacto ----------
    function loadStages(pipelineId) {
        if (!pipelineId) { C.stages = []; return Promise.resolve([]); }
        return SAP.fetchJson(f4url('stages') + '?pipeline_id=' + encodeURIComponent(pipelineId)).then(function (r) {
            C.stages = (r.ok && r.data && r.data.rows) || [];
            return C.stages;
        });
    }
    function stageFor(kind) {
        var list = C.stages || [];
        for (var i = 0; i < list.length; i++) if (list[i].kind === kind) return list[i];
        return null;
    }
    var STATUS_ROWS = { open: { id: 'open', label: 'Abierto' }, won: { id: 'won', label: 'Ganado' }, lost: { id: 'lost', label: 'Perdido' } };

    root.addEventListener('sap:f4-change', function (e) {
        var f = e.target.closest('.dv2f-fld'); if (!f) return;
        var fid = f.getAttribute('data-fid');
        var row = (e.detail.rows || [])[0] || null;
        if (fid === 'pipe') {
            f4params('stage', { pipeline_id: row ? row.id : '' });
            loadStages(row ? row.id : null).then(function () {
                var kind = val('est') || 'open';
                var st = stageFor(kind) || stageFor('open');
                f4set('stage', st ? { id: st.id, label: st.label } : null, true);
                changed('pipe');
            });
            return;
        }
        if (fid === 'stage' && row) {
            var st = stageById(row.id) || row;
            if (st.kind && st.kind !== val('est')) f4set('est', STATUS_ROWS[st.kind], true);
        }
        if (fid === 'est' && row) {
            var cur = stageById(val('stage'));
            if (!cur || cur.kind !== row.id) {
                var target = stageFor(row.id);
                if (target) f4set('stage', { id: target.id, label: target.label }, true);
            }
        }
        if (fid === 'customer') {
            f4params('contact', { customer_id: row ? row.id : '' });
            f4set('contact', null, true);
            if (row && row.linked) status('Se ligó al cliente existente «' + row.label + '» (mismo correo o teléfono): no se duplicó.', 'info', { timeout: 8000 });
        }
        changed(fid);
    });
    root.addEventListener('input', function (e) {
        var f = e.target.closest('.dv2f-fld'); if (!f || e.target.closest('[data-sap-f4]')) return;
        changed(f.getAttribute('data-fid'));
    });
    root.addEventListener('change', function (e) {
        var f = e.target.closest('.dv2f-fld'); if (!f || e.target.closest('[data-sap-f4]')) return;
        changed(f.getAttribute('data-fid'));
    });
    function setSwitch(sw, on) {
        sw.setAttribute('aria-checked', on ? 'true' : 'false');
        sw.querySelector('[data-t]').textContent = on ? sw.getAttribute('data-on') : sw.getAttribute('data-off');
        var h = sw.parentNode.querySelector('input[type="hidden"]'); if (h) h.value = on ? '1' : '0';
    }
    $$('.dv2f-switch', root).forEach(function (sw) {
        sw.addEventListener('click', function () { if (sw.disabled) return; setSwitch(sw, sw.getAttribute('aria-checked') !== 'true'); changed(sw.closest('.dv2f-fld').getAttribute('data-fid')); });
    });

    // Teclado: Ctrl+Shift+S (Guardar y crear otro) y Esc (Cancelar) cuando no hay diálogo abierto.
    document.addEventListener('keydown', function (e) {
        if (document.querySelector('.sap-backdrop')) return;
        if ((e.ctrlKey || e.metaKey) && e.shiftKey && (e.key === 'S' || e.key === 's')) {
            if (CREATE) { e.preventDefault(); e.stopPropagation(); save(true); }
        } else if (e.key === 'Escape' && !e.defaultPrevented) {
            e.preventDefault(); cancel();
        }
    }, true);

    // ?estado=won|lost (desde Ver sin el diálogo de cierre): Estado ya elegido.
    try {
        var want = new URL(window.location.href).searchParams.get('estado');
        if (!CREATE && STATUS_ROWS[want] && want !== val('est')) {
            var target = stageFor(want);
            f4set('est', STATUS_ROWS[want], true);
            if (target) f4set('stage', { id: target.id, label: target.label }, true);
            changed('est');
            if (want === 'lost') { SAP.tabs && SAP.tabs.show('detalle'); status('Elige el motivo de pérdida y guarda.', 'warn'); }
        }
    } catch (er) {}

    refresh();
    if (CREATE && SAP.tabs) SAP.tabs.show('detalle', { silentUrl: true });
    status(CREATE ? (C.copyOf ? 'Copia creada desde ' + C.copyOf + ': revisa y guarda' : 'Nuevo negocio: llena los campos obligatorios (*) y guarda') : 'Modo editar: campos habilitados en todas las pestañas', 'info');
})();
