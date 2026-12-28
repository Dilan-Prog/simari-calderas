/*
 * Bandeja de leads v2 — Ficha Ver / Crear / Editar (VentasCRM-leads-inbox.dc.html; mismo motor que pipelines-ficha.js).
 * Pestañas: Conversación (bitácora + nota interna + switch «Conversación»), Contacto (Nombre*, Cargo, Empresa,
 * Teléfono, WhatsApp, Correo, Sitio web + Coincidencias), Lead (Estado, Responsable, Origen + Atribución), Negocio,
 * Notas y Tareas. Guardar manda {name, position, company, phone, wa, email, web, status, owner, src, note, closed}
 * (POST crear / PUT editar; el servidor usa LeadService). Deshacer / Rehacer por instantáneas; salir con cambios
 * abre el modal propio (SAP.dirty.onLeave). Copiar → crear?copiar=id; Eliminar → LeadsV2Delete (cerrar conversación).
 */
(function () {
    'use strict';
    var C = window.LEADS_FICHA;
    var SAP = window.SAP = window.SAP || {};
    if (!C) return;

    var $ = function (id) { return document.getElementById(id); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var hhmm = function () { var d = new Date(); return d.getHours() + ':' + String(d.getMinutes()).padStart(2, '0'); };
    var MODE = C.mode;
    var EDITING = MODE !== 'ver';
    var form = $('lvfForm');
    var TAB_ORDER = ['conversacion', 'contacto', 'lead'];
    var TEXT = ['name', 'position', 'company', 'phone', 'wa', 'email', 'web', 'note'];
    var SELECT = ['status', 'owner', 'src', 'channel'];
    var TAB_OF = { name: 'contacto', position: 'contacto', company: 'contacto', phone: 'contacto', wa: 'contacto', email: 'contacto', web: 'contacto',
        status: 'lead', owner: 'lead', src: 'lead', channel: 'lead', note: 'conversacion', closed: 'conversacion' };
    var LEAVE = { title: '¿Salir sin guardar?', message: 'Se pierden los cambios de todas las pestañas.' };

    function fieldBox(k) { return form && form.querySelector('.lvf-f[data-field="' + k + '"]'); }

    // ---------- estado ----------
    var vals = {};
    TEXT.concat(SELECT).forEach(function (k) { vals[k] = C.values[k] == null ? '' : String(C.values[k]); });
    vals.closed = !!C.values.closed;

    function read() { return JSON.parse(JSON.stringify(vals)); }
    function key(v) {
        var o = {};
        Object.keys(v).sort().forEach(function (k) { o[k] = typeof v[k] === 'string' ? v[k].trim() : v[k]; });
        return JSON.stringify(o);
    }
    function setSwitch(k, on) {
        var b = $('fld-' + k);
        if (!b) return;
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        var l = b.querySelector('[data-sw-label]');
        if (l) l.textContent = on ? b.getAttribute('data-on') : b.getAttribute('data-off');
    }
    function paint() {
        TEXT.concat(SELECT).forEach(function (k) {
            var el = $('fld-' + k);
            if (el && !el.readOnly && el.value !== vals[k]) el.value = vals[k];
        });
        setSwitch('closed', vals.closed);
    }
    function write(v) { vals = JSON.parse(JSON.stringify(v)); paint(); afterChange(true); }

    if (EDITING && form) {
        TEXT.concat(SELECT).forEach(function (k) {
            var el = $('fld-' + k);
            if (!el || el.readOnly) return;
            el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', function () { vals[k] = el.value; afterChange(); });
        });
        var sw = $('fld-closed');
        if (sw && !sw.disabled) sw.addEventListener('click', function () { vals.closed = !vals.closed; setSwitch('closed', vals.closed); afterChange(); });
    }

    // ---------- encabezado y avance ----------
    function paintHeader() {
        var set = function (id, t) { var el = $(id); if (el) el.textContent = t; };
        set('lvfHeadTitle', vals.name.trim() || (MODE === 'crear' ? 'Nuevo lead' : '—'));
        set('lvfHeadEyebrow', 'LEAD · ' + String(C.sources[vals.src] || vals.src || 'Manual').toUpperCase());
        set('lvfHeadPhone', vals.phone.trim() || '—');
        set('lvfHeadCompany', vals.company.trim() || '—');
        set('lvfHeadOwner', vals.owner ? (C.owners[vals.owner] || 'Sin asignar') : 'Sin asignar');
        set('lvfHeadClosed', vals.closed ? 'Cerrada' : 'Abierta');
        var pill = $('lvfHeadStatus');
        if (pill) {
            var t = C.tones[C.statusTones[vals.status] || 'neu'] || C.tones.neu;
            pill.style.color = t[0]; pill.style.background = t[1];
            var d = pill.querySelector('.lvf-pill__dot'); if (d) d.style.background = t[2];
            var tx = pill.querySelector('[data-text]'); if (tx) tx.textContent = C.statuses[vals.status] || vals.status;
        }
    }
    function paintProgress() {
        if (MODE !== 'crear') return;
        var ok = !!vals.name.trim() && (!!vals.phone.trim() || !!vals.email.trim()) && !errors.some(function (e) { return e.tab === 'contacto'; });
        var seg = document.querySelector('#lvfProg [data-seg="contacto"]');
        if (seg) { seg.classList.toggle('is-done', ok); seg.title = 'Contacto' + (ok ? ': completa' : ': faltan obligatorios'); }
        var done = document.querySelector('[data-sap-tab="contacto"] [data-tab-done]');
        var dot = document.querySelector('[data-sap-tab="contacto"] [data-tab-dot]');
        if (done) done.hidden = !ok;
        if (dot) { dot.hidden = ok; dot.setAttribute('aria-label', 'Faltan obligatorios'); }
        var t = $('lvfProgText'); if (t) t.textContent = (ok ? 1 : 0) + ' de 1';
        var r = $('lvfProgRight'); if (r) { r.textContent = ok ? 'Listo para guardar' : 'Faltan 1'; r.classList.toggle('is-done', ok); }
    }

    // ---------- validación (mensajes del diseño, M.validate) ----------
    var errors = [];
    var errIdx = 0;
    function phoneOk(v) {
        var d = String(v).replace(/\D+/g, '');
        if (d.length === 10) return true;
        if (d.length === 12 && d.indexOf('52') === 0) return true;
        if (d.length === 13 && d.indexOf('521') === 0) return true;
        return /^\+/.test(String(v).trim()) && d.length >= 10 && d.length <= 15;
    }
    function validate() {
        var e = [];
        var name = vals.name.trim(), phone = vals.phone.trim(), wa = vals.wa.trim(), email = vals.email.trim(), web = vals.web.trim();
        if (!name) e.push({ k: 'name', msg: 'El nombre del contacto es obligatorio.' });
        if (phone && !phoneOk(phone)) e.push({ k: 'phone', msg: 'El teléfono debe tener 10 dígitos (sin lada se asume México +52).' });
        else if (!phone && !email) e.push({ k: 'phone', msg: 'Captura al menos teléfono o correo.' });
        if (wa && !phoneOk(wa)) e.push({ k: 'wa', msg: 'El WhatsApp debe tener 10 dígitos (sin lada se asume México +52).' });
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) e.push({ k: 'email', msg: 'El correo no es válido.' });
        if (web && !/^(https?:\/\/)?[^\s.]+\.[^\s]{2,}$/i.test(web)) e.push({ k: 'web', msg: 'El sitio web no es válido.' });
        e.forEach(function (x) { x.tab = TAB_OF[x.k] || 'contacto'; });
        return e;
    }
    function paintErrors() {
        if (!form) return;
        form.querySelectorAll('.lvf-f.has-err').forEach(function (f) { f.classList.remove('has-err'); });
        form.querySelectorAll('.lvf-f__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
        errors.forEach(function (er) {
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
        var box = $('lvfErr');
        if (!box) return;
        if (!errors.length) { box.hidden = true; return; }
        var tabs = [];
        errors.forEach(function (x) { var n = C.tabNames[x.tab]; if (tabs.indexOf(n) === -1) tabs.push(n); });
        $('lvfErrText').textContent = errors.length === 1
            ? 'No se guardó: 1 error en la pestaña ' + C.tabNames[errors[0].tab] + ' — ' + errors[0].msg
            : 'No se guardó: ' + errors.length + ' errores en ' + (tabs.length < 2 ? tabs.join('') : tabs.slice(0, -1).join(', ') + ' y ' + tabs[tabs.length - 1]) + '. Guardar revisa todas las pestañas.';
        $('lvfErrNext').hidden = errors.length < 2;
        box.hidden = false;
    }
    function goError(i) {
        if (!errors.length) return;
        errIdx = i % errors.length;
        var er = errors[errIdx];
        if (SAP.tabs && SAP.tabs.show) SAP.tabs.show(er.tab);
        var f = fieldBox(er.k);
        if (!f) return;
        f.scrollIntoView({ block: 'center', behavior: 'smooth' });
        var inp = f.querySelector('input:not([type=hidden]),textarea,select,button');
        if (inp) try { inp.focus({ preventScroll: true }); } catch (x) {}
        f.classList.add('is-flash');
        setTimeout(function () { f.classList.remove('is-flash'); }, 1600);
    }
    var goBtn = $('lvfErrGo'); if (goBtn) goBtn.addEventListener('click', function () { goError(errIdx); });
    var nextBtn = $('lvfErrNext'); if (nextBtn) nextBtn.addEventListener('click', function () { goError(errIdx + 1); });

    // ---------- cambios, deshacer / rehacer ----------
    var baseKey = key(read());
    // Copiar nace con cambios (los datos vienen de otro lead).
    if (MODE === 'crear' && /[?&]copiar=/.test(location.search)) baseKey = '';
    var past = [], future = [], lastSnap = JSON.stringify(read()), tSnap = null;
    function isDirty() { return EDITING && key(read()) !== baseKey; }
    function afterChange(fromHistory) {
        if (!EDITING) return;
        if (errors.length) { errors = validate(); paintErrors(); }
        paintProgress();
        paintHeader();
        var d = isDirty();
        if (SAP.dirty) SAP.dirty.set(d);
        var sub = $('lvfEditSub');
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
        var p = {};
        TEXT.forEach(function (k) { p[k] = vals[k].trim(); });
        p.status = vals.status || 'nuevo';
        p.owner = vals.owner ? +vals.owner : null;
        p.src = vals.src || null;
        if (vals.channel !== String(C.values.channel || '')) p.channel = vals.channel || null;
        p.closed = vals.closed;
        return p;
    }
    var saving = false;
    function save(opts) {
        opts = opts || {};
        if (saving || !EDITING) return Promise.resolve(false);
        errors = validate();
        paintErrors(); paintProgress();
        if (errors.length) {
            $('lvfOk').hidden = true;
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
                    if (TAB_OF[k]) errors.push({ k: k, tab: TAB_OF[k], msg: m }); else other.push(m);
                });
                paintErrors();
                if (errors.length) goError(0);
                SAP.status(other.length ? 'No se guardó: ' + other[0] : 'No se guardó: corrige los campos marcados', 'bad');
                return false;
            }
            if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo guardar el lead.', 'bad'); return false; }
            var d = r.data;
            if (SAP.dirty) SAP.dirty.set(false);
            baseKey = key(read());
            if (isNew && opts.another) {
                try { sessionStorage.setItem('lvf-saved-new', d.message + ' · ' + hhmm()); } catch (x) {}
                location.href = C.createUrl;
                return true;
            }
            try { sessionStorage.setItem('lvf-saved', JSON.stringify({ id: d.id, text: d.message + ' · ' + hhmm() })); } catch (x) {}
            location.href = isNew ? d.url : C.editUrl;
            return true;
        }, function () { saving = false; SAP.status('Sin conexión: no se guardó.', 'bad'); return false; });
    }
    function showOk(text, url, another) {
        var box = $('lvfOk'); if (!box) return;
        $('lvfOkText').textContent = text;
        var ver = $('lvfOkVer');
        ver.hidden = !url; ver.onclick = function () { location.href = url; };
        var otro = $('lvfOkOtro');
        if (otro) { otro.hidden = !another; otro.onclick = function () { location.href = C.createUrl; }; }
        box.hidden = false;
        $('lvfErr').hidden = true;
    }
    try {
        var saved = JSON.parse(sessionStorage.getItem('lvf-saved') || 'null');
        if (saved && saved.id === C.id) {
            sessionStorage.removeItem('lvf-saved');
            showOk(saved.text, MODE === 'editar' ? C.showUrl : null, MODE === 'ver' && C.canCreate);
            setTimeout(function () { SAP.status(saved.text, 'ok'); }, 0);
        }
        var savedNew = sessionStorage.getItem('lvf-saved-new');
        if (savedNew && MODE === 'crear') {
            sessionStorage.removeItem('lvf-saved-new');
            showOk(savedNew, null, false);
            setTimeout(function () { SAP.status(savedNew, 'ok'); }, 0);
        }
    } catch (x) {}

    // ---------- salir ----------
    function leave(url) {
        if (!url) return;
        if (!isDirty()) { location.href = url; return; }
        var ask = SAP.confirmLeave ? SAP.confirmLeave(LEAVE) : Promise.resolve(window.confirm(LEAVE.title));
        ask.then(function (ok) { if (ok) { SAP.dirty.set(false); location.href = url; } });
    }
    if (EDITING) {
        ['view', 'back', 'search', 'create'].forEach(function (id) {
            document.querySelectorAll('[data-sap-action="' + id + '"][data-sap-href]').forEach(function (b) {
                b.setAttribute('data-lvf-href', b.getAttribute('data-sap-href'));
                b.removeAttribute('data-sap-href');
            });
        });
    }
    function hrefOf(id) { var b = document.querySelector('[data-sap-action="' + id + '"]'); return b && (b.getAttribute('data-lvf-href') || b.getAttribute('data-sap-href')); }

    // ---------- nota interna (modo ver), convertir, tarea ----------
    var addNote = $('lvfAddNote');
    if (addNote) addNote.addEventListener('click', function () {
        var ta = $('fld-quicknote'), msg = $('msg-quicknote'), box = fieldBox('quicknote');
        var body = ta ? ta.value.trim() : '';
        if (!body) { if (msg) { msg.textContent = 'Escribe la nota.'; msg.hidden = false; } if (box) box.classList.add('has-err'); return; }
        addNote.disabled = true;
        SAP.fetchJson(C.noteUrl, { method: 'POST', body: { body: body } }).then(function (r) {
            addNote.disabled = false;
            if (!r.ok) { SAP.status((r.data && (r.data.errors && r.data.errors.body ? r.data.errors.body[0] : r.data.message)) || 'No se pudo agregar la nota.', 'bad'); return; }
            ta.value = ''; if (msg) msg.hidden = true; if (box) box.classList.remove('has-err');
            var n = r.data.note;
            var ul = $('lvfNotes'), empty = $('lvfNotesEmpty');
            if (ul && n) {
                var li = document.createElement('li');
                li.className = 'lvf-list__row';
                li.innerHTML = '<span class="lvf-list__main"><span class="lvf-list__t">' + esc(n.t) + '</span><span class="lvf-list__sub">' + esc(n.sub) + '</span></span>';
                ul.insertBefore(li, ul.firstChild); ul.hidden = false; if (empty) empty.hidden = true;
                var c = document.querySelector('[data-sap-tab="notas"] [data-tab-count]');
                if (c) { c.textContent = ul.children.length; c.hidden = false; }
            }
            SAP.status(r.data.message || 'Nota agregada', 'ok');
        }, function () { addNote.disabled = false; SAP.status('Sin conexión: no se agregó la nota.', 'bad'); });
    });

    function convert() {
        if (!C.convertUrl) return;
        SAP.confirm({ title: 'Convertir a negocio', message: 'Se crea un negocio en el pipeline de Negocios con los datos de este lead y el lead pasa a «Calificado».', confirmLabel: 'Convertir a negocio', cancelLabel: 'Cancelar' }).then(function (ok) {
            if (!ok) return;
            SAP.fetchJson(C.convertUrl, { method: 'POST', body: {} }).then(function (r) {
                if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo crear el negocio.', 'bad'); return; }
                try { sessionStorage.setItem('lvf-saved', JSON.stringify({ id: C.id, text: r.data.message + ' · ' + hhmm() })); } catch (x) {}
                location.href = C.showUrl + (C.showUrl.indexOf('?') === -1 ? '?' : '&') + 'tab=negocio';
            });
        });
    }
    var convBtn = $('lvfConvert'); if (convBtn) convBtn.addEventListener('click', convert);

    /** «+ Crear tarea»: Título, Vence y Responsable; lo guarda la ruta clásica admin.leads-inbox.task.store. */
    function addTask() {
        if (!C.taskUrl) return;
        var wrap = document.createElement('div');
        wrap.className = 'lvf-dlgform';
        var opts = Object.keys(C.owners).map(function (id) { return '<option value="' + esc(id) + '"' + (+id === +(vals.owner || C.me) ? ' selected' : '') + '>' + esc(C.owners[id]) + '</option>'; }).join('');
        wrap.innerHTML = '<label class="lvf-f is-full"><span class="lvf-f__l"><span class="lvf-f__lt">Título<span class="lvf-f__req"> *</span></span></span><span class="lvf-f__wrap"><input class="fld lvf-in" id="lvfTaskTitle" maxlength="255"></span><span class="lvf-f__msg" id="lvfTaskMsg" hidden></span></label>' +
            '<label class="lvf-f"><span class="lvf-f__l"><span class="lvf-f__lt">Vence</span></span><span class="lvf-f__wrap" style="display: flex; gap: 6px;"><span style="flex: 1 1 auto; min-width: 0;"><input class="fld lvf-in" data-sap-date data-title="Vence" id="lvfTaskDue"></span><input class="fld lvf-in" id="lvfTaskTime" aria-label="Hora (HH:MM, 24 h)" title="Hora · HH:MM, 24 h" placeholder="HH:MM" maxlength="5" inputmode="numeric" autocomplete="off" style="flex: 0 0 76px; text-align: center;"></span></label>' +
            '<label class="lvf-f"><span class="lvf-f__l"><span class="lvf-f__lt">Responsable<span class="lvf-f__req"> *</span></span></span><span class="lvf-f__wrap"><select data-f4-select class="fld lvf-in" id="lvfTaskOwner">' + opts + '</select></span></label>';
        var h = SAP.dialog.open({
            title: 'Crear tarea', hint: 'Se liga a este lead', width: 520, content: wrap,
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Crear tarea', primary: true, onClick: function () {
                    var t = $('lvfTaskTitle').value.trim(), m = $('lvfTaskMsg');
                    if (!t) { m.textContent = 'Escribe el título de la tarea.'; m.hidden = false; return false; }
                    var fd = new FormData();
                    fd.append('title', t);
                    // Vence: fecha del calendario SAP (aaaa-mm-dd) + hora HH:MM (24 h; vacía = 10:00).
                    if (SAP.date && SAP.date.check && SAP.date.check(wrap)) return false;
                    var hm = $('lvfTaskTime').value.trim().replace(/^(\d{1,2})(\d{2})$/, '$1:$2'), tm = /^(\d{1,2}):(\d{2})$/.exec(hm);
                    if (hm && (!tm || +tm[1] > 23 || +tm[2] > 59)) { m.textContent = 'Hora no válida: escribe HH:MM en 24 h (p. ej. 16:30).'; m.hidden = false; return false; }
                    if ($('lvfTaskDue').value) fd.append('due_at', $('lvfTaskDue').value + ' ' + (tm ? String(tm[1]).padStart(2, '0') + ':' + tm[2] : '10:00'));
                    fd.append('assigned_to', $('lvfTaskOwner').value);
                    var tok = document.querySelector('meta[name="csrf-token"]');
                    // La ruta clásica responde con redirect: se trata como éxito (redirect manual) y se recarga la ficha.
                    fetch(C.taskUrl, { method: 'POST', body: fd, redirect: 'manual', credentials: 'same-origin',
                        headers: { 'X-CSRF-TOKEN': tok ? tok.content : '', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                        .then(function (res) {
                            if (res.type === 'opaqueredirect' || res.ok) {
                                try { sessionStorage.setItem('lvf-saved', JSON.stringify({ id: C.id, text: 'Tarea creada: ' + t + ' · ' + hhmm() })); } catch (x) {}
                                location.href = C.showUrl + (C.showUrl.indexOf('?') === -1 ? '?' : '&') + 'tab=tareas';
                                return;
                            }
                            return res.json().then(function (d) {
                                var e = d && d.errors ? d.errors[Object.keys(d.errors)[0]][0] : (d && d.message) || 'No se pudo crear la tarea.';
                                m.textContent = e; m.hidden = false;
                            });
                        })
                        .catch(function () { m.textContent = 'Sin conexión: no se creó la tarea.'; m.hidden = false; });
                    return false;
                } }
            ]
        });
        setTimeout(function () { var i = $('lvfTaskTitle'); if (i) i.focus(); }, 30);
        return h;
    }
    var taskBtn = $('lvfAddTask'); if (taskBtn) taskBtn.addEventListener('click', addTask);

    document.addEventListener('leads:quote-needs-customer', function () {
        SAP.status('Para cotizar, primero vincula este lead con un cliente (Convertir a negocio o desde Ventas › Clientes).', 'warn');
    });

    // ---------- Copiar, Eliminar, Vista previa ----------
    function openDelete() {
        if (!C.id) return;
        if (!window.LeadsV2Delete) { SAP.status('El diálogo Eliminar no está disponible.', 'warn'); return; }
        window.LeadsV2Delete.open([C.id], { onDone: function () { location.reload(); } });
    }
    /** Vista previa «Ficha del lead en la bandeja» (M.preview). */
    function openPreview() {
        var src = String(C.sources[vals.src] || vals.src || 'Manual').toUpperCase();
        var cards = [
            ['Llamar', vals.phone.trim() || '—', '#e8effd'],
            ['WhatsApp', vals.wa.trim() || vals.phone.trim() || '—', '#e6f4ea'],
            ['Correo', vals.email.trim() || '—', '#ffedd5'],
            ['Responsable', vals.owner ? (C.owners[vals.owner] || 'Sin asignar') : 'Sin asignar', '#fef3c7']
        ];
        var wrap = document.createElement('div');
        wrap.className = 'lvf-pv';
        wrap.innerHTML = '<div class="lvf-pv__stage"><div class="lvf-pv__win">' +
            '<div class="lvf-pv__bar"><span class="lvf-pv__b"></span><span class="lvf-pv__b"></span><span class="lvf-pv__url">panel › bandeja-de-leads › ' + esc(C.id || 'nuevo') + '</span></div>' +
            '<div class="lvf-pv__body"><img src="/images/logo/logo_SVG.svg" alt="Equiterm Industries" class="lvf-pv__logo" onerror="this.style.display=\'none\'">' +
            '<span class="lvf-pv__eyebrow">' + esc(src + (C.preview.last ? ' · ' + C.preview.last : '')) + '</span>' +
            '<span class="lvf-pv__title">' + esc(vals.name.trim() || 'Nuevo lead') + '</span>' +
            '<span class="lvf-pv__text">' + esc((vals.company.trim() || 'Sin empresa') + ' · ' + (vals.phone.trim() || 'sin número')) + '</span>' +
            '<div class="lvf-pv__cards">' + cards.map(function (c) {
                return '<div class="lvf-pv__card"><span class="lvf-pv__tint" style="background:' + c[2] + '"></span><span class="lvf-pv__ct">' + esc(c[0]) + '</span><span class="lvf-pv__cs">' + esc(c[1]) + '</span></div>';
            }).join('') + '</div></div></div></div>';
        SAP.dialog.open({
            title: 'Vista previa · Ficha del lead en la bandeja', hint: 'Así lo ve el equipo en la bandeja', width: 860, className: 'lvf-pv-dlg',
            content: wrap,
            buttons: [{ id: 'close', label: 'Cerrar', primary: true }]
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
            case 'copy': if (C.copyUrl) leave(C.copyUrl); break;
            case 'refresh': if (isDirty()) leave(location.href); else location.reload(); break;
            case 'print': window.print(); break;
            case 'more': if (e.detail.menuId === 'print') window.print(); break;
            case 'preview': openPreview(); break;
            case 'delete': openDelete(); break;
        }
    });
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return save(); });
    if (SAP.dirty && SAP.dirty.onLeave) SAP.dirty.onLeave(function () { return isDirty() ? LEAVE : null; });
    document.addEventListener('keydown', function (e) {
        if (!EDITING || document.querySelector('.sap-backdrop')) return;
        if (e.key === 'Escape') { e.preventDefault(); if (SAP.actions) SAP.actions.trigger('cancel'); }
    });

    // ---------- arranque ----------
    paint();
    paintHeader();
    paintProgress();
    paintHistory();
    if (EDITING) afterChange(true);
    if (C.openPreview) setTimeout(openPreview, 60);
    if (SAP.statusHint) SAP.statusHint(EDITING ? 'Guardar revisa todas las pestañas · Esc cancela' : 'Ficha en modo ver · Editar (Ctrl+E) para cambiar datos');
})();
