/*
 * Clientes v2 · Ficha (Ver / Editar / Crear). Porte de la lógica de VentasCRM-clients.dc.html:
 * validación de todas las pestañas al Guardar, aviso rojo con «Ir al error →» / «Siguiente error»,
 * contadores rojos por pestaña, avance de Crear, banda «Editando…», Deshacer/Rehacer, diálogos
 * «¿Descartar los cambios sin guardar?» / «¿Salir sin guardar?», contactos y usuarios del portal,
 * Vista previa del portal y «Leer constancia SAT». Usa la capa SAP (sap-shell, sap-tabs, sap-f4, sap-minitable).
 */
(function () {
    'use strict';
    var C = window.CLIENTS_FICHA;
    var SAP = window.SAP;
    if (!C || !SAP) return;

    var MODE = C.mode;                 // ver | editar | crear
    var EDITING = MODE !== 'ver';
    var form = document.getElementById('clfForm');
    var $ = function (id) { return document.getElementById(id); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var hhmm = function () { var d = new Date(); return d.getHours() + ':' + String(d.getMinutes()).padStart(2, '0'); };

    var TAB_ORDER = Object.keys(C.tabNames || {});
    var FIELDS = Object.keys(C.tabOf || {});
    var F4 = ['tipo', 'doc', 'channel', 'status', 'tags'];
    var REQ = { name: 1, status: 1 };

    function f4w(k) { return form && form.querySelector('[data-sap-f4][data-name="' + k + '"]'); }
    function fieldBox(k) { return form && form.querySelector('.clf-f[data-field="' + k + '"]'); }

    // ---------- leer / escribir valores ----------
    function read() {
        var v = {};
        FIELDS.forEach(function (k) {
            if (F4.indexOf(k) !== -1) {
                var w = f4w(k);
                var rows = w ? SAP.f4.field.get(w) : [];
                v[k] = k === 'tags' ? rows.map(function (r) { return { id: r.id, label: r.label }; }) : (rows[0] ? String(rows[0].id) : '');
                if (k !== 'tags') v['_' + k] = rows[0] ? rows[0].label : '';
                return;
            }
            if (k === 'same') { var h = form.querySelector('input[type=hidden][name="same"]'); v.same = h ? h.value === '1' : true; return; }
            var el = form.querySelector('[name="' + k + '"]');
            v[k] = el ? el.value : '';
        });
        return v;
    }
    function write(v) {
        FIELDS.forEach(function (k) {
            if (!(k in v)) return;
            if (F4.indexOf(k) !== -1) {
                var w = f4w(k);
                if (!w) return;
                var rows = k === 'tags' ? v.tags : (v[k] !== '' ? [{ id: v[k], label: v['_' + k] || v[k] }] : []);
                SAP.f4.field.set(w, rows, true);
                return;
            }
            if (k === 'same') { setSwitch(v.same); return; }
            var el = form.querySelector('[name="' + k + '"]');
            if (el) el.value = v[k];
        });
        afterChange(true);
    }
    function key(v) { var o = {}; FIELDS.forEach(function (k) { o[k] = k === 'tags' ? (v.tags || []).map(function (t) { return String(t.id); }).sort() : v[k]; }); return JSON.stringify(o); }
    function payload(v) {
        var p = {};
        FIELDS.forEach(function (k) { p[k] = k === 'tags' ? v.tags.map(function (t) { return t.id; }) : v[k]; });
        if (C.updatedAt) p.updated_at = C.updatedAt;
        return p;
    }

    // ---------- interruptor «Misma que fiscal» ----------
    function setSwitch(on) {
        var b = $('fld-same');
        if (!b) return;
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        var l = b.querySelector('[data-sw-label]');
        if (l) l.textContent = on ? b.getAttribute('data-on') : b.getAttribute('data-off');
        var h = form.querySelector('input[type=hidden][name="same"]');
        if (h) h.value = on ? '1' : '0';
        ['sStreet', 'sCity', 'sZip', 'sRef'].forEach(function (k) { var f = fieldBox(k); if (f) f.hidden = !!on; });
    }

    // ---------- validación (espejo de ClientV2Form) ----------
    function validate(v) {
        var e = [];
        var add = function (k, msg) { e.push({ k: k, tab: C.tabOf[k], msg: msg }); };
        if (!v.name.trim()) add('name', 'El nombre completo es obligatorio.');
        if (v.email.trim() && !/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test(v.email.trim())) add('email', 'El correo no es válido: falta el dominio completo (ej. @empresa.com.mx).');
        if (v.phone.trim() && v.phone.replace(/\D/g, '').length < 10) add('phone', 'El teléfono debe tener 10 dígitos.');
        if (v.rfc.trim() && !/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/i.test(v.rfc.trim())) add('rfc', 'El RFC debe tener 12 (moral) o 13 (física) caracteres.');
        if (!v.status) add('status', 'Estado del cliente es obligatorio.');
        if (v.fZip.trim() && !/^\d{5}$/.test(v.fZip.trim())) add('fZip', 'El código postal fiscal debe tener 5 dígitos.');
        e.sort(function (a, b) {
            var t = TAB_ORDER.indexOf(a.tab) - TAB_ORDER.indexOf(b.tab);
            return t || FIELDS.indexOf(a.k) - FIELDS.indexOf(b.k);
        });
        return e;
    }
    function missing(v) { return Object.keys(REQ).filter(function (k) { return !String(v[k] || '').trim(); }); }

    // ---------- estado ----------
    var base = EDITING ? read() : null;
    var baseKey = base ? key(base) : null;
    var errors = [];
    var errIdx = 0;
    var past = [], future = [], lastSnap = base ? JSON.stringify(base) : null;
    var tSnap = null;

    function isDirty() { return EDITING && key(read()) !== baseKey; }

    function paintErrors() {
        form.querySelectorAll('.clf-f.has-err').forEach(function (f) { f.classList.remove('has-err'); });
        form.querySelectorAll('.clf-f__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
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
        var box = $('clfErr');
        if (!box) return;
        if (!errors.length) { box.hidden = true; return; }
        var tabsWith = [];
        errors.forEach(function (x) { var n = C.tabNames[x.tab]; if (tabsWith.indexOf(n) === -1) tabsWith.push(n); });
        $('clfErrText').textContent = errors.length === 1
            ? 'No se guardó: 1 error en la pestaña ' + C.tabNames[errors[0].tab] + ' — ' + errors[0].msg
            : 'No se guardó: ' + errors.length + ' errores en ' + joinY(tabsWith) + '. Guardar revisa todas las pestañas.';
        $('clfErrNext').hidden = errors.length < 2;
        box.hidden = false;
    }
    function joinY(a) { return a.length < 2 ? a.join('') : a.slice(0, -1).join(', ') + ' y ' + a[a.length - 1]; }
    function goError(i) {
        if (!errors.length) return;
        errIdx = i % errors.length;
        var er = errors[errIdx];
        if (SAP.tabs && SAP.tabs.show) SAP.tabs.show(er.tab);
        var f = fieldBox(er.k);
        if (!f) return;
        f.scrollIntoView({ block: 'center', behavior: 'smooth' });
        var inp = f.querySelector('input:not([type=hidden]),textarea,button');
        if (inp) try { inp.focus({ preventScroll: true }); } catch (x) {}
        f.classList.add('is-flash');
        setTimeout(function () { f.classList.remove('is-flash'); }, 1600);
    }

    function paintProgress(v) {
        if (MODE !== 'crear') return;
        var miss = missing(v);
        var ok = !miss.length && !errors.some(function (e) { return e.tab === 'general'; });
        var seg = document.querySelector('#clfProg [data-seg="general"]');
        if (seg) { seg.classList.toggle('is-done', ok); seg.title = 'General' + (ok ? ': completa' : ': faltan obligatorios'); }
        var t = $('clfProgText'); if (t) t.textContent = (ok ? 1 : 0) + ' de 1';
        var r = $('clfProgRight'); if (r) { r.textContent = ok ? 'Listo para guardar' : 'Faltan 1'; r.classList.toggle('is-done', ok); }
        var done = document.querySelector('[data-sap-tab="general"] [data-tab-done]');
        var dot = document.querySelector('[data-sap-tab="general"] [data-tab-dot]');
        if (done) done.hidden = !ok;
        if (dot) { dot.hidden = ok; dot.setAttribute('aria-label', 'Faltan ' + miss.length + ' obligatorios'); }
    }

    function paintHeader(v) {
        var set = function (id, t) { var el = $(id); if (el) el.textContent = t; };
        set('clfHeadTitle', v.company.trim() || v.name.trim() || 'Nuevo cliente');
        set('clfHeadRfc', v.rfc.trim().toUpperCase() || '—');
        set('clfHeadName', v.name.trim() || '—');
        set('clfHeadPhone', v.phone.trim() || '—');
        set('clfHeadSrc', v._channel || '—');
        set('clfHeadEyebrow', 'CLIENTE · ' + (v.tipo === 'fisica' ? 'PERSONA FÍSICA' : v.tipo === 'moral' ? 'PERSONA MORAL' : 'SIN ESPECIFICAR'));
        var pill = $('clfHeadStatus');
        if (pill && v.status && C.labels.status[v.status]) {
            var tone = C.labels.toneColors[C.labels.tones[v.status]] || C.labels.toneColors.neu;
            pill.style.color = tone[0]; pill.style.background = tone[1];
            var d = pill.querySelector('.clf-pill__dot'); if (d) d.style.background = tone[2];
            var tx = pill.querySelector('[data-text]'); if (tx) tx.textContent = C.labels.status[v.status];
        }
    }

    function afterChange(fromHistory) {
        if (!EDITING) return;
        var v = read();
        if (errors.length) { errors = validate(v); paintErrors(); }
        paintProgress(v);
        paintHeader(v);
        var d = key(v) !== baseKey;
        SAP.dirty.set(d);
        var sub = $('clfEditSub');
        if (sub) sub.textContent = d ? 'Cambios sin guardar · «Guardar» los aplica, «Cancelar» los descarta' : 'Sin cambios todavía · los campos están habilitados en todas las pestañas';
        if (MODE === 'editar') SAP.actions.setEnabled('discard', d);
        if (!fromHistory) {
            clearTimeout(tSnap);
            tSnap = setTimeout(function () {
                var s = JSON.stringify(read());
                if (s !== lastSnap) { past.push(lastSnap); future = []; lastSnap = s; paintHistory(); }
            }, 350);
        }
    }
    function paintHistory() { SAP.actions.setEnabled('undo', past.length > 0); SAP.actions.setEnabled('redo', future.length > 0); }
    function undo() { if (!past.length) return; future.push(lastSnap); lastSnap = past.pop(); write(JSON.parse(lastSnap)); paintHistory(); }
    function redo() { if (!future.length) return; past.push(lastSnap); lastSnap = future.pop(); write(JSON.parse(lastSnap)); paintHistory(); }

    // ---------- guardar ----------
    var saving = false;
    function save(opts) {
        opts = opts || {};
        if (saving || !EDITING) return Promise.resolve(false);
        var v = read();
        errors = validate(v);
        paintErrors();
        paintProgress(v);
        if (errors.length) {
            $('clfOk').hidden = true;
            SAP.status('No se guardó: corrige los campos marcados', 'bad');
            goError(0);
            return Promise.resolve(false);
        }
        saving = true;
        SAP.status('Guardando…', 'info');
        var isNew = MODE === 'crear';
        return SAP.fetchJson(isNew ? C.storeUrl : C.updateUrl, { method: isNew ? 'POST' : 'PUT', body: payload(v) }).then(function (r) {
            saving = false;
            if (r.status === 422 && r.data && r.data.errors) {
                errors = [];
                Object.keys(r.data.errors).forEach(function (k) {
                    var fk = k.split('.')[0];
                    errors.push({ k: fk, tab: C.tabOf[fk] || 'general', msg: r.data.errors[k][0] });
                });
                paintErrors(); goError(0);
                SAP.status('No se guardó: corrige los campos marcados', 'bad');
                return false;
            }
            if (r.status === 409) {
                SAP.dialog.open({
                    title: 'No se guardó', width: 460,
                    content: '<p class="clf-dlgnote" style="font-size:13.5px;color:#374151">' + esc(r.data.message) + '</p>',
                    buttons: [
                        { id: 'keep', label: 'Seguir editando' },
                        { id: 'reload', label: 'Recargar la ficha', primary: true, onClick: function () { SAP.dirty.set(false); location.reload(); } }
                    ]
                });
                SAP.status(r.data.message, 'bad');
                return false;
            }
            if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo guardar el cliente.', 'bad'); return false; }

            var d = r.data;
            C.updatedAt = d.updated_at;
            SAP.dirty.set(false);
            if (isNew) {
                if (opts.another) {
                    // «Guardar y crear otro»: formulario limpio con el aviso del diseño.
                    write(blank());
                    base = read(); baseKey = key(base); past = []; future = []; lastSnap = JSON.stringify(base); paintHistory();
                    errors = []; paintErrors(); afterChange(true);
                    showOk('«' + d.company + '» se creó. Este es un formulario nuevo para el siguiente.', d.url, false);
                    SAP.status('Cliente creado: «' + d.company + '» · ' + hhmm(), 'ok');
                    if (SAP.tabs && SAP.tabs.show) SAP.tabs.show('general');
                    var n = $('fld-name'); if (n) n.focus();
                    return true;
                }
                showOk('Cliente creado: «' + d.company + '» · ' + hhmm(), d.url, true);
                SAP.status('Cliente creado: «' + d.company + '» · ' + hhmm(), 'ok', { actions: [{ label: 'Ver ficha', onClick: function () { location.href = d.url; } }] });
                // La ficha ya existe: se abre en modo ver (como el diseño tras «Ver ficha →»).
                C.storeUrl = null; MODE = 'creado';
                base = read(); baseKey = key(base);
                return true;
            }
            base = read(); baseKey = key(base);
            afterChange(true);
            SAP.status('Cliente guardado · ' + hhmm(), 'ok');
            showOk('Cliente guardado · ' + hhmm(), null, false);
            return true;
        }, function () { saving = false; SAP.status('Sin conexión: no se guardó.', 'bad'); return false; });
    }
    function blank() {
        var v = { tags: [], same: true, fCountry: 'México', status: 'active', _status: C.labels.status.active };
        FIELDS.forEach(function (k) { if (!(k in v)) v[k] = ''; });
        return v;
    }
    function showOk(text, url, withOther) {
        var box = $('clfOk'); if (!box) return;
        $('clfOkText').textContent = text;
        var ver = $('clfOkVer'), otro = $('clfOkOtro');
        ver.hidden = !url; ver.onclick = function () { location.href = url; };
        otro.hidden = !withOther; otro.onclick = function () { location.href = C.createUrl; };
        box.hidden = false;
        $('clfErr').hidden = true;
    }

    // ---------- descartar / salir ----------
    function askDiscard() {
        return SAP.confirm({
            title: '¿Descartar los cambios sin guardar?',
            message: 'Todas las pestañas regresarán a como estaban la última vez que se guardó.',
            confirmLabel: 'Descartar cambios', cancelLabel: 'Seguir editando', danger: true
        });
    }
    function askLeave() {
        return SAP.confirm({
            title: '¿Salir sin guardar?',
            message: 'Se pierden los cambios de todas las pestañas.',
            confirmLabel: 'Salir sin guardar', cancelLabel: 'Seguir editando', danger: true
        });
    }
    function leave(url) {
        if (!isDirty()) { location.href = url; return; }
        askLeave().then(function (ok) { if (ok) { SAP.dirty.set(false); location.href = url; } });
    }
    function discard() {
        if (!isDirty()) return;
        askDiscard().then(function (ok) {
            if (!ok) return;
            write(base); errors = []; paintErrors();
            past = []; future = []; lastSnap = JSON.stringify(base); paintHistory();
            SAP.status('Cambios descartados', 'info');
        });
    }

    // ---------- acciones de la barra ----------
    if (EDITING) {
        // Ver / Atrás / Buscar en Editar y Crear usan «¿Salir sin guardar?» del diseño.
        ['view', 'back', 'search', 'create', 'copy'].forEach(function (id) {
            document.querySelectorAll('[data-sap-action="' + id + '"][data-sap-href]').forEach(function (b) {
                b.setAttribute('data-clf-href', b.getAttribute('data-sap-href'));
                b.removeAttribute('data-sap-href');
            });
        });
    }
    function hrefOf(id) { var b = document.querySelector('[data-sap-action="' + id + '"]'); return b && (b.getAttribute('data-clf-href') || b.getAttribute('data-sap-href')); }

    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        switch (id) {
            case 'save': e.preventDefault && e.preventDefault(); save(); break;
            case 'save-new': save({ another: true }); break;
            case 'undo': undo(); break;
            case 'redo': redo(); break;
            case 'discard': discard(); break;
            case 'cancel':
                if (MODE === 'editar') leave(C.showUrl); else leave(C.listUrl);
                break;
            case 'back': leave(hrefOf('back') || (MODE === 'editar' ? C.showUrl : C.listUrl)); break;
            case 'view': leave(hrefOf('view') || C.showUrl); break;
            case 'search': leave(hrefOf('search') || C.listUrl); break;
            case 'create': leave(C.createUrl); break;
            case 'copy': if (C.id) leave(hrefOf('copy')); break;
            case 'refresh': if (isDirty()) askLeave().then(function (ok) { if (ok) { SAP.dirty.set(false); location.reload(); } }); else location.reload(); break;
            case 'print': window.print(); break;
            case 'more': if (e.detail.menuId === 'print') window.print(); break;
            case 'preview': openPreview(); break;
            case 'delete': openDelete(); break;
            case 'constancia': openConstancia(); break;
        }
    });
    SAP.dirty.onSave(function () { return save(); });

    document.addEventListener('keydown', function (e) {
        if (!EDITING || document.querySelector('.sap-backdrop')) return;
        if (e.key === 'Escape') { e.preventDefault(); SAP.actions.trigger('cancel'); }
    });

    // ---------- Eliminar (diálogo compartido del listado) ----------
    function openDelete() {
        if (!C.id) return;
        if (!window.ClientsDelete || !window.ClientsDelete.open) { SAP.status('El diálogo Eliminar no está disponible.', 'warn'); return; }
        window.ClientsDelete.open({
            ids: [C.id],
            onDone: function (res) {
                if (res && res.deleted && res.deleted.length) { location.href = C.listUrl; return; }
                location.reload();
            }
        });
    }

    // ---------- Vista previa · Portal del cliente ----------
    function openPreview() {
        var tpl = $('clfTplPreview');
        if (!tpl) return;
        SAP.dialog.open({
            title: 'Vista previa · Portal del cliente', hint: 'Así se ve en el sitio público', width: 860, className: 'clf-pv-dlg',
            content: tpl.content.cloneNode(true),
            buttons: [
                { id: 'close', label: 'Cerrar' },
                { id: 'open', label: 'Abrir en el sitio', primary: true, onClick: function () { window.open('https://equiterm.mx/portal', '_blank', 'noopener'); } }
            ]
        });
    }

    // ---------- Leer constancia SAT (Crear) ----------
    function openConstancia() {
        var tpl = $('clfTplConstancia');
        if (!tpl || !C.parseCfdiUrl) return;
        var frag = tpl.content.cloneNode(true);
        var h = SAP.dialog.open({
            title: 'Leer constancia SAT', width: 520, content: frag,
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'read', label: 'Leer y llenar', primary: true, onClick: function (dh) {
                    var input = dh.body.querySelector('input[type=file]');
                    var msg = dh.body.querySelector('[data-msg="cfdi_pdf"]');
                    var file = input && input.files && input.files[0];
                    if (!file) { msg.textContent = 'Elige el PDF de la constancia.'; msg.hidden = false; return false; }
                    var fd = new FormData(); fd.append('cfdi_pdf', file);
                    return SAP.fetchJson(C.parseCfdiUrl, { method: 'POST', body: fd }).then(function (r) {
                        if (!r.ok) {
                            msg.textContent = (r.data && (r.data.error || r.data.message)) || 'No se pudo leer la constancia.';
                            msg.hidden = false;
                            return false;
                        }
                        fillFromCfdi(r.data || {});
                        return true;
                    });
                } }
            ]
        });
        return h;
    }
    function fillFromCfdi(d) {
        var v = read();
        if (d.rfc) v.rfc = d.rfc;
        if (d.company || d.full_name) v.company = d.company || d.full_name;
        if (!v.name && d.full_name) v.name = d.full_name;
        if (d.address_line1) v.fStreet = d.address_line1;
        if (d.city) v.fCity = d.city;
        if (d.state) v.fState = d.state;
        if (d.postal_code) v.fZip = d.postal_code;
        if (d.country) v.fCountry = d.country;
        if (d.rfc) { v.tipo = String(d.rfc).length === 12 ? 'moral' : 'fisica'; v._tipo = v.tipo === 'moral' ? 'Persona moral' : 'Persona física'; }
        write(v);
        afterChange(false);
        SAP.status('Constancia leída: revisa RFC, razón social y dirección fiscal', 'ok');
    }

    // ---------- Contactos (Editar) ----------
    function dlgForm(tplId) { var t = $(tplId); return t ? t.content.cloneNode(true) : document.createElement('div'); }
    function showFieldErrors(body, errs) {
        body.querySelectorAll('.clf-f.has-err').forEach(function (f) { f.classList.remove('has-err'); });
        body.querySelectorAll('[data-msg]').forEach(function (m) { m.hidden = true; m.textContent = ''; });
        Object.keys(errs || {}).forEach(function (k) {
            var m = body.querySelector('[data-msg="' + k + '"]');
            if (!m) return;
            m.textContent = errs[k][0]; m.hidden = false;
            var f = m.closest('.clf-f'); if (f) f.classList.add('has-err');
        });
    }
    function contactDialog(contact) {
        var isNew = !contact;
        var frag = dlgForm('clfTplContact');
        var buttons = [];
        if (!isNew && !contact.is_primary) {
            buttons.push({ id: 'del', label: 'Eliminar', danger: true, left: true, onClick: function () {
                SAP.confirm({ title: '¿Eliminar el contacto?', message: 'Se elimina «' + contact.name + '». Las cotizaciones y negocios que lo usan se quedan sin contacto.', confirmLabel: 'Eliminar', danger: true })
                    .then(function (ok) {
                        if (!ok) return;
                        SAP.fetchJson(C.contactsUrl + '/' + contact.id, { method: 'DELETE' }).then(function (r) {
                            if (r.ok) { SAP.toast && SAP.toast(r.data.message, 'ok'); location.reload(); }
                            else SAP.status((r.data && r.data.message) || 'No se pudo eliminar.', 'bad');
                        });
                    });
            } });
        }
        buttons.push({ id: 'cancel', label: 'Cancelar' });
        buttons.push({ id: 'ok', label: isNew ? 'Agregar' : 'Guardar', primary: true, onClick: function (dh) {
            var f = dh.body.querySelector('form');
            var body = { name: f.name.value, position: f.position.value, email: f.email.value, phone: f.phone.value, is_primary: f.is_primary.checked };
            var errs = {};
            if (!body.name.trim()) errs.name = ['El nombre del contacto es obligatorio.'];
            if (body.email.trim() && !/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test(body.email.trim())) errs.email = ['El correo no es válido: falta el dominio completo (ej. @empresa.com.mx).'];
            if (Object.keys(errs).length) { showFieldErrors(dh.body, errs); return false; }
            return SAP.fetchJson(isNew ? C.contactsUrl : C.contactsUrl + '/' + contact.id, { method: isNew ? 'POST' : 'PUT', body: body }).then(function (r) {
                if (r.status === 422) { showFieldErrors(dh.body, (r.data && r.data.errors) || {}); if (r.data && !r.data.errors) SAP.status(r.data.message, 'bad'); return false; }
                if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo guardar el contacto.', 'bad'); return false; }
                SAP.dirty.set(false);
                location.reload();
                return true;
            });
        } });
        var h = SAP.dialog.open({ title: isNew ? 'Agregar contacto' : 'Contacto · ' + contact.name, width: 560, content: frag, buttons: buttons });
        var f = h.body.querySelector('form');
        if (contact) {
            f.name.value = contact.name || ''; f.position.value = contact.position || ''; f.email.value = contact.email || ''; f.phone.value = contact.phone || '';
            f.is_primary.checked = !!contact.is_primary;
            if (contact.is_primary) { f.is_primary.disabled = true; h.body.querySelector('[data-primary-note]').hidden = false; }
        }
        setTimeout(function () { f.name.focus(); }, 30);
    }

    // ---------- Usuarios del portal (Editar) ----------
    function portalUserDialog() {
        var frag = dlgForm('clfTplPortalUser');
        var h = SAP.dialog.open({
            title: 'Nuevo usuario del portal', width: 560, content: frag,
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Crear usuario', primary: true, onClick: function (dh) {
                    var f = dh.body.querySelector('form');
                    var body = {};
                    ['first_name', 'last_name', 'email', 'phone', 'role_id', 'password', 'password_confirmation'].forEach(function (k) { body[k] = f[k].value; });
                    var errs = {};
                    if (!body.first_name.trim()) errs.first_name = ['El nombre es obligatorio.'];
                    if (!/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test(body.email.trim())) errs.email = ['El correo no es válido: falta el dominio completo (ej. @empresa.com.mx).'];
                    if (body.password.length < 8) errs.password = ['La contraseña debe tener al menos 8 caracteres.'];
                    else if (body.password !== body.password_confirmation) errs.password = ['Las contraseñas no coinciden.'];
                    if (Object.keys(errs).length) { showFieldErrors(dh.body, errs); return false; }
                    return SAP.fetchJson(C.portalUserUrl, { method: 'POST', body: body }).then(function (r) {
                        if (r.status === 422) { showFieldErrors(dh.body, (r.data && r.data.errors) || {}); return false; }
                        if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo crear el usuario.', 'bad'); return false; }
                        location.reload();
                        return true;
                    });
                } }
            ]
        });
        var sel = h.body.querySelector('[data-roles]');
        (C.roles || []).forEach(function (r) { var o = document.createElement('option'); o.value = r.id; o.textContent = r.name; sel.appendChild(o); });
        setTimeout(function () { h.body.querySelector('[name=first_name]').focus(); }, 30);
    }
    // Acceso del titular: se aplica al momento y sin recargar, para no perder lo que se esté editando.
    function portalSaved(d) {
        // Si nadie más guardó en medio, la ficha sigue vigente y «Guardar» no debe marcar conflicto.
        if (d.updated_at && d.previous_updated_at === C.updatedAt) C.updatedAt = d.updated_at;
        var acc = C.portalAccess;
        var set = function (sel, text, color) {
            var el = document.querySelector(sel);
            if (el) { el.textContent = text; if (color) el.style.color = color; }
        };
        set('[data-portal-state]', acc.enabled ? 'Encendido' : 'Apagado', acc.enabled ? '#15803d' : '#4b5563');
        set('[data-portal-pass]', acc.hasPassword ? 'Asignada' : 'Sin asignar');
        set('[data-portal-toggle]', acc.enabled ? 'Desactivar portal' : 'Activar portal');
        set('[data-portal-password]', acc.hasPassword ? 'Cambiar contraseña' : 'Asignar contraseña');
        SAP.status(d.message, 'ok');
    }
    function portalToggle() {
        var acc = C.portalAccess, enable = !acc.enabled;
        if (enable && !C.savedEmail) { SAP.status('El cliente no tiene correo. Captúralo en General y guarda; con ese correo entra al portal.', 'bad'); return; }
        SAP.confirm({
            title: enable ? '¿Activar el portal?' : '¿Desactivar el portal?',
            message: enable
                ? 'El cliente podrá entrar al portal con ' + C.savedEmail + ' y se le enviará un correo de aviso.'
                : 'El titular y los usuarios de su equipo ya no podrán entrar al portal.',
            confirmLabel: enable ? 'Activar portal' : 'Desactivar portal', danger: !enable
        }).then(function (ok) {
            if (!ok) return;
            return SAP.fetchJson(C.portalAccessUrl, { method: 'PATCH', body: { enabled: enable } }).then(function (r) {
                if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo cambiar el acceso al portal.', 'bad'); return; }
                acc.enabled = !!r.data.portal_access;
                portalSaved(r.data);
                if (acc.enabled && !acc.hasPassword) portalPasswordDialog();
            });
        });
    }
    function portalPasswordDialog() {
        var acc = C.portalAccess;
        var h = SAP.dialog.open({
            title: (acc.hasPassword ? 'Cambiar' : 'Asignar') + ' contraseña del titular', width: 560, content: dlgForm('clfTplPortalPassword'),
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Guardar contraseña', primary: true, onClick: function (dh) {
                    var f = dh.body.querySelector('form');
                    var body = { password: f.password.value, password_confirmation: f.password_confirmation.value };
                    if (body.password.length < 8) { showFieldErrors(dh.body, { password: ['La contraseña debe tener al menos 8 caracteres.'] }); return false; }
                    if (body.password !== body.password_confirmation) { showFieldErrors(dh.body, { password: ['Las contraseñas no coinciden.'] }); return false; }
                    return SAP.fetchJson(C.portalPasswordUrl, { method: 'POST', body: body }).then(function (r) {
                        if (r.status === 422) { showFieldErrors(dh.body, (r.data && r.data.errors) || {}); return false; }
                        if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo guardar la contraseña.', 'bad'); return false; }
                        acc.hasPassword = true;
                        portalSaved(r.data);
                        return true;
                    });
                } }
            ]
        });
        h.body.querySelector('[data-portal-note]').textContent = 'Mínimo 8 caracteres. '
            + (C.savedEmail ? 'El cliente entra con ' + C.savedEmail + ' y esta contraseña.' : 'El cliente aún no tiene correo; lo necesita para entrar.')
            + (acc.hasPassword ? ' Reemplaza la contraseña actual.' : '');
        setTimeout(function () { h.body.querySelector('[name=password]').focus(); }, 30);
    }
    function portalMemberDialog(m) {
        // Activar / desactivar, cambiar contraseña y eliminar usan las rutas existentes del panel (responden con redirección).
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        var send = function (url, method, data) {
            var fd = new FormData(); fd.append('_token', csrf); fd.append('_method', method);
            Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
            return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf } })
                .then(function (r) { return r.ok || r.redirected || r.status === 302; });
        };
        var urlBase = C.portalUsersBase + '/' + m.id;
        var content = document.createElement('div');
        content.className = 'clf-dlgform';
        content.innerHTML = '<div class="clf-kv" style="grid-column:1/-1;padding:0">'
            + '<div class="clf-kv__row"><span class="clf-kv__k">Correo</span><span class="clf-kv__v">' + esc(m.email) + '</span></div>'
            + '<div class="clf-kv__row"><span class="clf-kv__k">Rol</span><span class="clf-kv__v">' + esc(m.role || '—') + '</span></div>'
            + '<div class="clf-kv__row"><span class="clf-kv__k">Estado</span><span class="clf-kv__v">' + (m.active ? 'Activo' : 'Inactivo') + '</span></div></div>'
            + '<label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Nueva contraseña</span><span class="clf-f__opt">(opcional)</span></span><input class="fld clf-in" type="password" name="password" autocomplete="new-password"><span class="clf-f__msg" data-msg="password" hidden></span></label>'
            + '<label class="clf-f"><span class="clf-f__l"><span class="clf-f__lt">Confirmar contraseña</span></span><input class="fld clf-in" type="password" name="password_confirmation" autocomplete="new-password"></label>';
        SAP.dialog.open({
            title: 'Usuario del portal · ' + m.name, width: 560, content: content,
            buttons: [
                { id: 'del', label: 'Eliminar', danger: true, left: true, onClick: function () {
                    SAP.confirm({ title: '¿Eliminar el usuario del portal?', message: '«' + m.name + '» ya no podrá entrar al portal.', confirmLabel: 'Eliminar', danger: true })
                        .then(function (ok) { if (ok) send(urlBase, 'DELETE').then(function () { location.reload(); }); });
                } },
                { id: 'toggle', label: m.active ? 'Desactivar' : 'Activar', onClick: function () { return send(urlBase + '/estado', 'PATCH').then(function () { location.reload(); return true; }); } },
                { id: 'pw', label: 'Cambiar contraseña', primary: true, onClick: function (dh) {
                    var p = dh.body.querySelector('[name=password]').value, c = dh.body.querySelector('[name=password_confirmation]').value;
                    if (p.length < 8) { showFieldErrors(dh.body, { password: ['La contraseña debe tener al menos 8 caracteres.'] }); return false; }
                    if (p !== c) { showFieldErrors(dh.body, { password: ['Las contraseñas no coinciden.'] }); return false; }
                    return send(urlBase + '/contrasena', 'PUT', { password: p, password_confirmation: c }).then(function (ok) {
                        SAP.status(ok ? 'Contraseña actualizada: ' + m.name : 'No se pudo cambiar la contraseña.', ok ? 'ok' : 'bad');
                        return ok;
                    });
                } }
            ]
        });
    }

    // Filas de las tablas: #contacto-{id} / #usuario-portal-{id} (solo en Editar).
    function onHash() {
        var h = location.hash || '';
        var m;
        if ((m = /^#contacto-(\d+)$/.exec(h))) {
            var c = (C.contacts || []).filter(function (x) { return String(x.id) === m[1]; })[0];
            if (c && MODE === 'editar') contactDialog(c);
        } else if ((m = /^#usuario-portal-(\d+)$/.exec(h))) {
            var u = (C.members || []).filter(function (x) { return String(x.id) === m[1]; })[0];
            if (u && MODE === 'editar') portalMemberDialog(u);
        } else return;
        history.replaceState(null, '', location.pathname + location.search);
    }
    window.addEventListener('hashchange', onHash);
    document.addEventListener('click', function (e) {
        if (MODE !== 'editar' || !e.target.closest) return;
        if (e.target.closest('[data-portal-toggle]')) portalToggle();
        else if (e.target.closest('[data-portal-password]')) portalPasswordDialog();
    });
    document.addEventListener('sap:minitable-action', function (e) {
        if (MODE !== 'editar') return;
        if (e.detail.event === 'contact-add') contactDialog(null);
        if (e.detail.event === 'portal-user-add') portalUserDialog();
    });

    // ---------- enlaces de cambio ----------
    if (EDITING && form) {
        form.addEventListener('input', function () { afterChange(false); });
        form.addEventListener('change', function () { afterChange(false); });
        form.addEventListener('sap:f4-change', function () { afterChange(false); });
        var sw = $('fld-same');
        if (sw) sw.addEventListener('click', function () { setSwitch(sw.getAttribute('aria-checked') !== 'true'); afterChange(false); });
    }
    var errGo = $('clfErrGo'); if (errGo) errGo.addEventListener('click', function () { goError(0); });
    var errNext = $('clfErrNext'); if (errNext) errNext.addEventListener('click', function () { goError(errIdx + 1); });

    // ---------- logo del cliente (se guarda al elegirlo) ----------
    var logoPick = $('clfLogoPick');
    if (logoPick) {
        var logoBox = $('clfLogo');
        var sendLogo = function (opts) {
            logoBox.classList.add('is-busy');
            SAP.fetchJson(logoPick.dataset.url, opts).then(function (r) {
                if (!r.ok) {
                    var errs = r.data && r.data.errors;
                    SAP.status(errs ? errs[Object.keys(errs)[0]][0] : 'No se pudo guardar el logo.', 'bad');
                    return;
                }
                if (r.data.url) $('clfLogoImg').src = r.data.url; else $('clfLogoImg').removeAttribute('src');
                logoBox.classList.toggle('has-logo', !!r.data.url);
                SAP.status(r.data.message, 'ok');
            }).catch(function () { SAP.status('No se pudo guardar el logo: revisa tu conexión.', 'bad'); }).then(function () {
                logoBox.classList.remove('is-busy');
            });
        };
        // Selector compartido: biblioteca, «Subir desde tu equipo» y «Usar una URL».
        logoPick.addEventListener('click', function () {
            if (!window.openImagePicker) { SAP.status('El selector de imágenes no está disponible. Recarga la página.', 'warn'); return; }
            window.openImagePicker(null, { onSelect: function (url) {
                var fd = new FormData(); fd.append('url', url);
                sendLogo({ method: 'POST', body: fd });
            } });
        });
        $('clfLogoDel').addEventListener('click', function () {
            SAP.confirm({ title: '¿Quitar el logo?', message: 'Este cliente se queda sin logo. Si la imagen está en la Galería, ahí se conserva.', confirmLabel: 'Quitar', danger: true })
                .then(function (ok) { if (ok) sendLogo({ method: 'DELETE' }); });
        });
    }

    // ---------- arranque ----------
    var sameH = form && form.querySelector('input[type=hidden][name="same"]');
    setSwitch(sameH ? sameH.value === '1' : true);
    if (EDITING) { paintProgress(read()); paintHistory(); SAP.dirty.set(false); }
    if (MODE === 'editar') SAP.actions.setEnabled('discard', false);
    if (C.copiedFrom) SAP.status('Copia de «' + C.copiedFrom + '»: revisa y guarda', 'info');
    if (C.openPreview) setTimeout(openPreview, 60);
    if (C.openConstancia && MODE === 'crear') setTimeout(openConstancia, 60);
    if (location.hash) onHash();
})();
