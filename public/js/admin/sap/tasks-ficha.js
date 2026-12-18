/*
 * Tareas v2 · Ficha (Ver / Crear / Editar) — porte de TareaVer.dc.html y de la ficha de VentasCRM-tasks.dc.html.
 *
 *  - Ver: Completar (Ctrl+Enter) / Reabrir, Reasignar (F4 de responsables), Posponer (+1 día / +3 días / +1 semana),
 *    Agregar nota (pestaña Notas: contador 0/2000, «Guardar nota», la nueva arriba con «Nueva»), Eliminar
 *    (TasksDelete.open de tasks-delete.js), Restaurar (eliminadas), Actualizar, Imprimir. Indicadores con clic.
 *  - Crear / Editar: cambios sin guardar, Deshacer / Rehacer, encabezado en vivo, AVANCE (Crear), validación con los
 *    mensajes del diseño («No se guardó: …», «Ir al error →», «Siguiente error», borde rojo), Guardar (Ctrl+S),
 *    «Guardar y crear otra» (Ctrl+Shift+S), Cancelar (Esc, «¿Salir sin guardar?»), 409 del control optimista.
 */
(function () {
    'use strict';
    var C = window.TV2F_CONFIG;
    if (!C || !window.SAP) return;
    var SAP = window.SAP;
    var root = document.getElementById('tv2fRoot');
    if (!root) return;

    var MODE = C.mode, EDITING = MODE !== 'ver', CREATE = MODE === 'crear';
    var STATUS = {
        open: ['#1d4ed8', '#e8effd', '#2563eb'], pending: ['#a16207', '#fef3c7', '#f59e0b'], in_progress: ['#c2410c', '#fff4ec', '#f97316'],
        in_review: ['#1d4ed8', '#e8effd', '#2563eb'], closed: ['#15803d', '#e6f4ea', '#16a34a']
    };
    var PRIO = { alta: '#b91c1c', media: '#a16207', baja: '#4b5563' };
    var TIME_RE = /^([01]\d|2[0-3]):[0-5]\d$/;
    var KEY2FID = {
        title: 'title', type: 'type', priority: 'priority', due_date: 'dueD', due_time: 'dueH', assigned_to: 'owner', status: 'status',
        related: 'rel', related_reference: 'ref', description: 'desc', remind_offset: 'remind', remind_via: 'via', note: 'note'
    };

    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function fmtDate(s) {
        if (SAP.date && SAP.date.format) return SAP.date.format(s);
        var m = /^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}:\d{2}))?/.exec(String(s || ''));
        return m ? m[3] + '/' + m[2] + '/' + m[1] + (m[4] ? ' ' + m[4] : '') : String(s || '');
    }
    function ini(name) { return String(name || '?').trim().split(/\s+/).slice(0, 2).map(function (x) { return x.charAt(0); }).join('').toUpperCase() || '?'; }
    function flashAndReload(msg, tone) {
        try { sessionStorage.setItem('tv2f-flash', JSON.stringify({ msg: msg, tone: tone || 'ok' })); } catch (er) {}
        if (SAP.dirty) SAP.dirty.set(false);
        window.location.reload();
    }
    function showTab(key) { if (SAP.tabs && key) SAP.tabs.show(key); }

    // Mensaje que dejó la pantalla anterior (acción, guardado, «Guardar y crear otra»).
    try {
        var flash = sessionStorage.getItem('tv2f-flash');
        if (flash) {
            sessionStorage.removeItem('tv2f-flash');
            flash = JSON.parse(flash);
            if (flash.other && CREATE) setTimeout(function () { showOk('«' + flash.other + '» se creó. Este es un formulario nuevo para la siguiente.', null); }, 0);
            if (flash.msg) status(flash.msg, flash.tone || 'ok', { timeout: 9000 });
        }
    } catch (er) {}

    // Indicadores y ligas que saltan de pestaña (?tab=…).
    document.addEventListener('click', function (e) {
        var t = e.target.closest && e.target.closest('[data-tv2f-tab]');
        if (t) { e.preventDefault(); showTab(t.getAttribute('data-tv2f-tab')); return; }
        var a = e.target.closest && e.target.closest('[data-tv2f-act]');
        if (a) { e.preventDefault(); act(a.getAttribute('data-tv2f-act')); }
    });

    // ==================================================================== Ver
    function post(url, body, okTone) {
        return SAP.fetchJson(url, { method: 'POST', body: body || {} }).then(function (r) {
            if (!r.ok) { status((r.data && r.data.message) || 'No se pudo completar la acción (' + r.status + ').', 'bad'); return null; }
            return r.data;
        });
    }
    function reassign() {
        if (!SAP.f4 || !C.urls) return;
        SAP.f4.open({
            title: 'Reasignar ' + C.folio, entity: 'users', url: C.f4Url.replace('__ENTITY__', 'users'),
            selected: C.ownerId ? [String(C.ownerId)] : [], clearLabel: 'Sin asignar',
            onSelect: function (rows) {
                var row = rows && rows[0]; if (!row) return;
                post(C.urls.reassign, { user_id: row.id }).then(function (d) { if (d) flashAndReload(d.message, d.changed ? 'ok' : 'info'); });
            },
            onClear: function () { post(C.urls.reassign, { user_id: null }).then(function (d) { if (d) flashAndReload(d.message, d.changed ? 'ok' : 'info'); }); }
        });
    }
    function openDelete() {
        if (!window.TasksDelete) { status('Eliminar no está disponible en esta pantalla.', 'warn'); return; }
        window.TasksDelete.open({
            id: C.taskId, folio: C.folio, title: C.title,
            onDone: function (res) {
                if (!res) return;
                if (res.kind === 'deleted') {
                    try { sessionStorage.setItem('tv2f-flash', JSON.stringify({ msg: res.message || (C.folio + ' eliminada'), tone: 'ok' })); } catch (er) {}
                    window.location.href = C.showUrl;
                } else flashAndReload(res.message || 'Listo', 'ok');
            }
        });
    }
    function act(id, menuId) {
        if (id === 'complete') post(C.urls.complete).then(function (d) { if (d) flashAndReload(d.message, d.changed ? 'ok' : 'info'); });
        else if (id === 'reopen') post(C.urls.reopen).then(function (d) { if (d) flashAndReload(d.message, d.changed ? 'ok' : 'info'); });
        else if (id === 'reassign') reassign();
        else if (id === 'postpone') {
            if (!menuId) return;
            post(C.urls.postpone, { by: menuId }).then(function (d) { if (d) flashAndReload(d.message, 'ok'); });
        } else if (id === 'note') {
            showTab('notas');
            setTimeout(function () { var t = $('#tv2fNoteText'); if (t) t.focus(); }, 60);
            status('Escribe la nota en «Agregar nota»', 'info');
        } else if (id === 'delete') openDelete();
        else if (id === 'restore') post(C.urls.restore).then(function (d) { if (d) flashAndReload(d.message, 'ok'); });
        else if (id === 'refresh') { if (SAP.dirty) SAP.dirty.set(false); window.location.reload(); }
        else if (id === 'print') window.print();
    }

    document.addEventListener('sap:action', function (e) {
        var id = e.detail.id;
        if (['complete', 'reopen', 'reassign', 'postpone', 'note', 'delete', 'restore', 'refresh', 'print'].indexOf(id) >= 0) {
            e.preventDefault();
            act(id, e.detail.menuId);
        } else if (id === 'save') { e.preventDefault(); if (EDITING) save(false); }
        else if (id === 'save-new') { e.preventDefault(); if (CREATE) save(true); }
        else if (id === 'cancel') { e.preventDefault(); cancel(); }
        else if (id === 'edit-close') { e.preventDefault(); if (EDITING && !CREATE) toggleClose(); }
        else if (id === 'undo') { e.preventDefault(); undo(); }
        else if (id === 'redo') { e.preventDefault(); redo(); }
    });

    // ---------- Agregar nota (Ver · pestaña Notas) ----------
    var noteText = $('#tv2fNoteText'), noteBtn = $('#tv2fNoteSave'), noteN = $('#tv2fNoteN');
    if (noteText && noteBtn) {
        if (SAP.dirty && SAP.dirty.onLeave) {
            SAP.dirty.onLeave(function () { return { title: '¿Salir sin guardar la nota?', message: 'La nota que escribiste en «Agregar nota» todavía no se guarda.' }; });
        }
        var syncNote = function () {
            if (noteText.value.length > 2000) noteText.value = noteText.value.slice(0, 2000);
            noteN.textContent = String(noteText.value.length);
            noteBtn.disabled = !noteText.value.trim();
            if (SAP.dirty) SAP.dirty.set(!!noteText.value.trim());
        };
        noteText.addEventListener('input', syncNote);
        noteText.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); noteBtn.click(); }
        });
        noteBtn.addEventListener('click', function () {
            var body = noteText.value.trim();
            if (!body || noteBtn.disabled) return;
            noteBtn.disabled = true;
            SAP.fetchJson(C.urls.note, { method: 'POST', body: { body: body } }).then(function (r) {
                if (!r.ok) { noteBtn.disabled = false; status((r.data && r.data.message) || 'No se pudo guardar la nota.', 'bad'); return; }
                var n = r.data.note;
                var list = $('#tv2fNotes');
                var empty = $('#tv2fNotesEmpty'); if (empty) empty.remove();
                var li = document.createElement('li');
                li.className = 'tv2f-note';
                li.innerHTML = '<span class="tv2f-note__av" aria-hidden="true">' + esc(ini(n.who)) + '</span><div class="tv2f-note__body"><div class="tv2f-note__top"><b>' + esc(n.who) +
                    '</b><span>' + esc(n.when) + '</span><span class="tv2f-new">Nueva</span></div><p>' + esc(n.body) + '</p></div>';
                list.insertBefore(li, list.firstChild);
                var cnt = r.data.notes_count;
                var nEl = $('#tv2fNotesN'); if (nEl) nEl.textContent = String(cnt);
                if (SAP.tabs) SAP.tabs.setBadge('notas', { type: 'count', value: cnt });
                // Registro: el movimiento «Nota agregada» arriba.
                var ev = $('#tv2fEvents');
                if (ev && r.data.event) {
                    $$('.tv2f-alv__r.is-cur', ev).forEach(function (x) { x.classList.remove('is-cur'); });
                    var row = document.createElement('div');
                    row.className = 'tv2f-alv__r tv2f-alv--events is-cur';
                    row.setAttribute('role', 'row');
                    row.innerHTML = '<span role="cell" class="tv2f-ell">' + esc(r.data.event.when) + '</span><span role="cell" class="tv2f-ell">' + esc(r.data.event.who) + '</span><span role="cell" class="tv2f-ev">' + esc(r.data.event.what) + '</span>';
                    ev.insertBefore(row, ev.firstChild);
                    var evN = $$('.tv2f-alv__r', ev).length;
                    var evEl = $('#tv2fEventsN'); if (evEl) evEl.textContent = String(evN);
                    if (SAP.tabs) SAP.tabs.setBadge('registro', { type: 'count', value: evN });
                }
                noteText.value = '';
                syncNote();
                status(r.data.message, 'ok', { timeout: 8000 });
            });
        });
    }

    if (!EDITING) return;

    // ==================================================================== Crear / Editar
    var form = document.getElementById('tv2fForm');
    if (!form) return;
    var hist = [], fut = [], lastK = '', errors = [], errIdx = 0, saving = false, done = false;

    function fld(fid) { return root.querySelector('.tv2f-fld[data-fid="' + fid + '"]'); }
    function f4w(fid) { var f = fld(fid); return f && f.querySelector('[data-sap-f4]'); }
    function f4get(fid) { var w = f4w(fid); return w ? (SAP.f4.field.get(w)[0] || null) : null; }
    // Fecha (data-sap-date): el valor vive en el hidden aaaa-mm-dd; el visible DD/MM/AAAA también lleva .tv2f-in.
    function inputOf(fid) { var f = fld(fid); return f && (f.querySelector('input[data-dp-value]') || f.querySelector('input.tv2f-in, textarea.tv2f-in')); }
    function val(fid) {
        var f = fld(fid); if (!f) return '';
        if (f.querySelector('[data-sap-f4]')) { var r = f4get(fid); return r ? String(r.id) : ''; }
        if (fid === 'via') { var c = f.querySelector('input[type="radio"]:checked'); return c ? c.value : ''; }
        var i = inputOf(fid); return i ? i.value : '';
    }

    function snapshot() {
        var s = { v: {}, f: {} };
        $$('.tv2f-fld', form).forEach(function (f) {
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
            if (fid === 'via') {
                var r = fld('via') && fld('via').querySelector('input[type="radio"][value="' + s.v[fid] + '"]');
                if (r) r.checked = true;
                return;
            }
            var i = inputOf(fid); if (i) i.value = s.v[fid];
        });
        refresh();
    }
    // Copia (Ctrl+D en la vista general): el formulario llega lleno pero sin guardar → cuenta como cambios.
    var initial = C.copyOf ? '' : JSON.stringify(snapshot());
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
        if (SAP.dirty) SAP.dirty.set(dirty);
        SAP.actions.setEnabled('undo', hist.length > 0);
        SAP.actions.setEnabled('redo', fut.length > 0);
        if (!dirtyChip) {
            var crumbs = $('.sap-actionbar__crumbs');
            if (crumbs) { dirtyChip = document.createElement('span'); dirtyChip.className = 'tv2f-dirty'; dirtyChip.textContent = 'Cambios sin guardar'; crumbs.insertBefore(dirtyChip, crumbs.firstChild); }
        }
        if (dirtyChip) dirtyChip.hidden = !dirty;
        var sub = $('#tv2fEditSub');
        if (sub) sub.textContent = dirty ? 'Cambios sin guardar · «Guardar» los aplica, «Cancelar» los descarta' : 'Sin cambios todavía · «Guardar» registra cada cambio en el historial';
        var cnt = $('[data-count-for="fld-note"]'); if (cnt) cnt.textContent = (val('note') || '').length + ' / 2000';
        header();
        progress();
    }

    function header() {
        var t = function (id, v) { var el = document.getElementById(id); if (el) el.textContent = v; };
        t('tv2fHName', val('title').trim() || 'Nueva tarea');
        var o = f4get('owner'); t('tv2fHOwner', o ? o.label : 'Sin asignar');
        // DD/MM/AAAA (SAP.date de sap-datepicker.js), con la hora si ya es válida.
        var d = val('dueD'), h = val('dueH').trim();
        var isoD = /^\d{4}-\d{2}-\d{2}$/.test(d);
        t('tv2fHDue', isoD ? fmtDate(d + (TIME_RE.test(h) ? ' ' + h : '')) : '—');
        var r = f4get('rel'); t('tv2fHRel', r ? r.label : (val('ref').trim() || '—'));
        var ty = f4get('type'); t('tv2fHType', ty ? ty.label : '—');
        var p = f4get('priority'); var pe = $('#tv2fHPrio');
        if (pe) { pe.textContent = p ? p.label : '—'; pe.style.color = PRIO[p ? p.id : ''] || '#17191c'; }
        if (!CREATE) {
            var st = f4get('status'); var chip = $('#tv2fHStatus');
            if (st && chip) {
                var S = STATUS[st.id] || STATUS.open;
                chip.style.color = S[0]; chip.style.background = S[1]; chip.querySelector('.tv2f-chip__dot').style.background = S[2]; chip.querySelector('[data-t]').textContent = st.label;
            }
        }
    }

    // AVANCE (Crear): una sección obligatoria (General: Título y Responsable).
    function progress() {
        if (!CREATE) return;
        var miss = [];
        $$('.tv2f-fld[data-req="1"]', form).forEach(function (f) { if (!String(val(f.getAttribute('data-fid'))).trim()) miss.push(f.getAttribute('data-label')); });
        var errN = errors.length;
        var ok = !miss.length && !errN;
        if (!errN && SAP.tabs) SAP.tabs.setBadge('general', ok ? { type: 'ok', title: 'Sección completa' } : { type: 'pending', title: 'Faltan: ' + miss.join(', ') });
        var txt = $('#tv2fProgText'); if (txt) txt.textContent = (ok ? 1 : 0) + ' de 1';
        var right = $('#tv2fProgRight');
        if (right) { right.textContent = ok ? 'Listo para guardar' : 'Faltan 1'; right.classList.toggle('is-ok', ok); }
        var seg = $('#tv2fProgSeg0'); if (seg) seg.classList.toggle('is-done', ok);
    }

    // ---------- validación (cfg/tasks.js · validate) ----------
    function check() {
        var out = [];
        var add = function (fid, msg) { out.push({ fid: fid, tab: 'general', msg: msg }); };
        if (!val('title').trim()) add('title', 'El título de la tarea es obligatorio.');
        if (!val('owner')) add('owner', 'Elige un responsable (F4).');
        var h = val('dueH').trim();
        if (h && !TIME_RE.test(h)) add('dueH', 'La hora debe ir en formato 24 h, de 00:00 a 23:59.');
        else if (h && !val('dueD')) add('dueD', 'Indica la fecha de vencimiento para esa hora.');
        if (val('remind') && !val('dueD')) add('remind', 'Para programar un recordatorio indica la fecha de vencimiento.');
        if (val('note').length > 2000) add('note', 'La nota admite hasta 2000 caracteres.');
        return out;
    }
    function paint(list) {
        errors = list;
        $$('.tv2f-fld', form).forEach(function (f) {
            var fid = f.getAttribute('data-fid');
            var e = list.filter(function (x) { return x.fid === fid; })[0];
            f.classList.toggle('is-err', !!e);
            var m = f.querySelector('.tv2f-fld__msg');
            if (m) { m.hidden = !e; m.textContent = e ? e.msg : ''; }
            var ctl = f.querySelector('input.tv2f-in, textarea.tv2f-in, .sap-f4__display');
            if (ctl) { ctl.setAttribute('aria-invalid', e ? 'true' : 'false'); if (e) ctl.setAttribute('aria-describedby', 'msg-' + fid); }
        });
        $$('.tv2f-terr').forEach(function (b) { b.remove(); });
        if (list.length) {
            var btn = document.querySelector('[data-sap-tab="general"]');
            if (btn) { var s = document.createElement('span'); s.className = 'tv2f-terr'; s.setAttribute('role', 'img'); s.setAttribute('aria-label', list.length === 1 ? '1 error' : list.length + ' errores'); s.textContent = list.length; btn.appendChild(s); }
            if (SAP.tabs) SAP.tabs.setBadge('general', null);
        }
        progress();
        var box = $('#tv2fErr');
        if (!list.length) { box.hidden = true; return; }
        var text = list.length === 1 ? 'No se guardó: 1 error en la pestaña General — ' + list[0].msg : 'No se guardó: ' + list.length + ' errores en General. Guardar revisa todos los campos.';
        $('#tv2fErrText').textContent = text;
        $('#tv2fErrGo').hidden = false;
        $('#tv2fErrNext').hidden = list.length < 2;
        $('#tv2fErrReload').hidden = true;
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
        showTab(e.tab);
        var f = fld(e.fid); if (!f) return;
        setTimeout(function () {
            var ctl = f.querySelector('input.tv2f-in, textarea.tv2f-in, .sap-f4__display, input[type="radio"]');
            f.scrollIntoView({ block: 'center', behavior: 'smooth' });
            if (ctl) try { ctl.focus({ preventScroll: true }); } catch (er) { ctl.focus(); }
            f.classList.add('is-flash');
            setTimeout(function () { f.classList.remove('is-flash'); }, 1600);
        }, 80);
    }
    $('#tv2fErrGo').addEventListener('click', function () { goTo(errIdx); });
    $('#tv2fErrNext').addEventListener('click', function () { goTo((errIdx + 1) % errors.length); });
    $('#tv2fErrReload').addEventListener('click', function () { if (SAP.dirty) SAP.dirty.set(false); window.location.reload(); });

    // ---------- guardar ----------
    function payload() {
        var fd = new FormData(form);
        var o = {};
        fd.forEach(function (v, k) { o[k] = v; });
        if (!CREATE) o._method = 'PUT';
        return o;
    }
    function save(another) {
        if (saving || done) return Promise.resolve(false);
        // Fecha mal escrita (DD/MM/AAAA): el datepicker pinta el error debajo y enfoca el campo.
        if (SAP.date && SAP.date.check && SAP.date.check(form)) { status('No se guardó: revisa la fecha (DD/MM/AAAA)', 'bad'); return Promise.resolve(false); }
        if (!validate(true)) { status('No se guardó', 'bad'); return Promise.resolve(false); }
        saving = true;
        SAP.actions.setEnabled('save', false);
        status('Guardando…', 'info');
        return SAP.fetchJson(C.saveUrl, { method: 'POST', body: payload() }).then(function (r) {
            saving = false;
            SAP.actions.setEnabled('save', true);
            if (r.status === 422 && r.data && r.data.errors) {
                var list = [];
                Object.keys(r.data.errors).forEach(function (k) { list.push({ fid: KEY2FID[k] || 'title', tab: 'general', msg: r.data.errors[k][0] }); });
                paint(list); goTo(0);
                return false;
            }
            if (r.status === 409) {
                $('#tv2fErrText').textContent = r.data.message;
                $('#tv2fErrGo').hidden = true; $('#tv2fErrNext').hidden = true; $('#tv2fErrReload').hidden = false;
                $('#tv2fErr').hidden = false;
                status(r.data.message, 'bad');
                return false;
            }
            if (!r.ok) { status((r.data && r.data.message) || 'No se pudo guardar (' + r.status + ').', 'bad'); return false; }

            paint([]);
            var t = r.data.task || {};
            done = true; if (SAP.dirty) SAP.dirty.set(false);
            if (!CREATE) {
                try { sessionStorage.setItem('tv2f-flash', JSON.stringify({ msg: r.data.message, tone: 'ok' })); } catch (er) {}
                window.location.href = r.data.redirect;
                return true;
            }
            if (another) {
                try { sessionStorage.setItem('tv2f-flash', JSON.stringify({ other: t.folio + ' · ' + t.title, msg: r.data.message + ' · formulario listo para otra', tone: 'ok' })); } catch (er) {}
                window.location.href = C.createUrl;
                return true;
            }
            // Crear → Guardar: aviso del diseño con «Ver ficha →» y «Crear otra tarea».
            if (dirtyChip) dirtyChip.hidden = true;
            showOk(r.data.message + ' · ' + SAP.util.hhmm(), r.data.redirect);
            $$('input, textarea, button', form).forEach(function (el) { if (el.type !== 'hidden') el.disabled = true; });
            $$('[data-sap-f4]', form).forEach(function (w) { SAP.f4.field.setDisabled(w, true); });
            ['save', 'save-new', 'undo', 'redo'].forEach(function (id) { SAP.actions.setEnabled(id, false); });
            status(r.data.message, 'ok');
            return true;
        });
    }
    function showOk(text, verUrl) {
        var box = $('#tv2fOk'); if (!box) return;
        $('#tv2fOkText').textContent = text;
        var ver = $('#tv2fOkVer'), other = $('#tv2fOkOther');
        if (verUrl) { ver.href = verUrl; ver.hidden = false; other.hidden = false; } else { ver.hidden = true; other.hidden = true; }
        box.hidden = false;
    }
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return save(false); });

    // ---------- Completar / Reabrir (Editar, junto a Cancelar) ----------
    // Se aplica al momento (como el diseño: cambia el Estado guardado); los demás cambios del formulario se conservan
    // y el control optimista toma la nueva fecha de modificación para que «Guardar» no choque con este cierre.
    function toggleClose() {
        if (!C.urls || saving) return;
        var closing = !C.closed;
        SAP.actions.setEnabled('edit-close', false);
        post(closing ? C.urls.complete : C.urls.reopen).then(function (d) {
            SAP.actions.setEnabled('edit-close', true);
            if (!d) return;
            C.closed = closing;
            var exp = form.querySelector('input[name="expected_updated_at"]');
            if (exp && d.updated_at) exp.value = d.updated_at;
            var w = f4w('status');
            if (w) {
                var v = closing ? 'closed' : 'open';
                SAP.f4.field.set(w, [{ id: v, label: (C.statuses && C.statuses[v]) || (closing ? 'Cerrada' : 'Abierto') }], true);
                var rows = SAP.f4.field.get(w);
                var fix = function (s) { if (s && s.f) s.f.status = rows; return s; };
                if (initial) initial = JSON.stringify(fix(JSON.parse(initial)));
                hist.forEach(fix); fut.forEach(fix);
                current = snapshot();
            }
            SAP.actions.setLabel('edit-close', closing ? 'Reabrir' : 'Completar');
            refresh();
            status(d.message, d.changed ? 'ok' : 'info', { timeout: 9000 });
        });
    }

    function leave() {
        if (SAP.dirty) SAP.dirty.set(false);
        done = true;
        window.location.href = CREATE ? C.indexUrl : C.showUrl;
    }
    function cancel() {
        if (!isDirty()) { leave(); return; }
        SAP.confirm({ title: '¿Salir sin guardar?', message: 'Se pierden los cambios de la tarea.', cancelLabel: 'Seguir editando', confirmLabel: 'Salir sin guardar', danger: true })
            .then(function (ok) { if (ok) leave(); });
    }

    form.addEventListener('sap:f4-change', function (e) {
        var f = e.target.closest('.tv2f-fld'); if (!f) return;
        changed(f.getAttribute('data-fid'));
    });
    form.addEventListener('input', function (e) {
        var f = e.target.closest('.tv2f-fld'); if (!f || e.target.closest('[data-sap-f4]')) return;
        if (f.getAttribute('data-fid') === 'dueH') {
            // 1630 → 16:30 al teclear (24 h).
            var v = e.target.value.replace(/[^\d:]/g, '');
            if (/^\d{3,4}$/.test(v)) v = v.slice(0, v.length - 2) + ':' + v.slice(-2);
            if (v !== e.target.value && v.length <= 5) e.target.value = v;
        }
        changed(f.getAttribute('data-fid'));
    });
    form.addEventListener('change', function (e) {
        var f = e.target.closest('.tv2f-fld'); if (!f || e.target.closest('[data-sap-f4]')) return;
        if (f.getAttribute('data-fid') === 'dueH') {
            var m = /^(\d{1,2}):?(\d{2})$/.exec(e.target.value.trim());
            if (m) e.target.value = pad(+m[1]) + ':' + m[2];
        }
        changed(f.getAttribute('data-fid'));
    });

    // Teclado: Ctrl+Shift+S (Guardar y crear otra) y Esc (Cancelar) cuando no hay diálogo abierto.
    document.addEventListener('keydown', function (e) {
        if (document.querySelector('.sap-backdrop')) return;
        if ((e.ctrlKey || e.metaKey) && e.shiftKey && (e.key === 'S' || e.key === 's')) {
            if (CREATE) { e.preventDefault(); e.stopPropagation(); save(true); }
        } else if (e.key === 'Escape' && !e.defaultPrevented) {
            e.preventDefault(); cancel();
        }
    }, true);

    refresh();
    if (CREATE) {
        showTab('general');
        var first = inputOf('title'); if (first) setTimeout(function () { first.focus(); }, 50);
    }
    if (CREATE && C.copyOf) status('Copia creada desde ' + C.copyOf + ': revisa y guarda', 'info');
    else status(CREATE ? 'Nueva tarea: llena los campos obligatorios (*) y guarda' : 'Modo editar: cada cambio queda en el historial de ' + C.folio, 'info');
})();
